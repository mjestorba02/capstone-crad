<?php
/*
|--------------------------------------------------------------------------
| CRAD upgrade to the revised system scope (CRADRevised.pdf)
|--------------------------------------------------------------------------
| Usage (from the project folder):   php sql/upgrade.php
|
| 1. Applies sql/2026_11b_revised_scope.sql (safe to run more than once)
| 2. Backfills existing records: group members, status history, revision
|    requests, milestones, assignment history, document versions,
|    and sample funding opportunities (marked as sample data).
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this script from the command line.');
}

require __DIR__ . '/../db.php';

$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);

function out(string $message): void
{
    fwrite(STDOUT, $message . PHP_EOL);
}

/* 1. Schema ------------------------------------------------------------ */
$sql = file_get_contents(__DIR__ . '/2026_11b_revised_scope.sql');
$sql = preg_replace('/^\s*--.*$/m', '', $sql);
$statements = array_filter(array_map('trim', preg_split('/;\s*(\r?\n|$)/', $sql)));
foreach ($statements as $statement) {
    try {
        $pdo->exec($statement);
    } catch (PDOException $exception) {
        out('FAILED: ' . substr(preg_replace('/\s+/', ' ', $statement), 0, 160));
        out('  ' . $exception->getMessage());
        exit(1);
    }
}
out('Schema applied (' . count($statements) . ' statements).');

/* 2. Backfill ---------------------------------------------------------- */
$proposals = $pdo->query('SELECT * FROM research_proposal_submissions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$revisionDays = crad_setting_int('revision_days', 14);
$manuscriptType = $pdo->query("SELECT id FROM requirement_types WHERE applies_to = 'Proposal' AND name = 'Research Proposal Manuscript'")->fetchColumn();

foreach ($proposals as $p) {
    $id = (int) $p['id'];

    // Group members from the free-text team list (leader = principal investigator).
    $hasMembers = $pdo->prepare('SELECT COUNT(*) FROM research_group_members WHERE proposal_id = ?');
    $hasMembers->execute([$id]);
    if ((int) $hasMembers->fetchColumn() === 0) {
        $names = array_filter(array_map('trim', explode(',', (string) $p['research_team'])));
        $members = [['name' => $p['principal_investigator'], 'role' => 'Leader']];
        foreach ($names as $name) {
            $members[] = ['name' => $name, 'role' => 'Member'];
        }
        crad_save_members($id, $members);
        out("  #$id members: " . count(crad_proposal_members($id)));
    }

    // Status history.
    $hasHistory = $pdo->prepare('SELECT COUNT(*) FROM proposal_status_history WHERE proposal_id = ?');
    $hasHistory->execute([$id]);
    if ((int) $hasHistory->fetchColumn() === 0 && $p['submitted_at']) {
        $insert = $pdo->prepare(
            'INSERT INTO proposal_status_history (proposal_id, from_status, to_status, action, remarks, changed_by, changed_by_name, changed_by_role, changed_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $owner = $pdo->prepare('SELECT full_name, role FROM users WHERE id = ?');
        $owner->execute([(int) $p['user_id']]);
        $ownerRow = $owner->fetch(PDO::FETCH_ASSOC) ?: ['full_name' => $p['principal_investigator'], 'role' => 'Student'];
        $insert->execute([$id, 'Draft', 'Submitted', 'Proposal submitted', null, $p['user_id'], $ownerRow['full_name'], $ownerRow['role'], $p['submitted_at']]);
        if ($p['status'] !== 'Submitted') {
            $reviewer = null;
            if ($p['reviewed_by']) {
                $owner->execute([(int) $p['reviewed_by']]);
                $reviewer = $owner->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            $insert->execute([
                $id, 'Submitted', $p['status'], 'Status recorded before the revised workflow',
                $p['review_notes'], $p['reviewed_by'], $reviewer['full_name'] ?? 'CRAD Office', $reviewer['role'] ?? null,
                $p['reviewed_at'] ?: $p['submitted_at'],
            ]);
        }
    }

    // Revision request for proposals returned for revision.
    if ($p['status'] === 'For Revision') {
        $hasRevision = $pdo->prepare('SELECT COUNT(*) FROM proposal_revisions WHERE proposal_id = ?');
        $hasRevision->execute([$id]);
        if ((int) $hasRevision->fetchColumn() === 0) {
            $base = $p['reviewed_at'] ?: date('Y-m-d');
            $pdo->prepare(
                'INSERT INTO proposal_revisions (proposal_id, source, title, instructions, deadline, requested_by, requested_at)
                 VALUES (?, "Review", ?, ?, ?, ?, ?)'
            )->execute([
                $id, 'Revise and resubmit the proposal',
                $p['review_notes'] ?: 'Address the reviewers\' comments, upload the revised manuscript and resubmit.',
                date('Y-m-d', strtotime(substr($base, 0, 10) . " +$revisionDays days")),
                $p['reviewed_by'], $p['reviewed_at'] ?: date('Y-m-d H:i:s'),
            ]);
            out("  #$id revision request created");
        }
    }

    // Legacy single PDF -> document version 1 of the proposal manuscript.
    if ($p['stored_filename'] && $manuscriptType) {
        $hasDoc = $pdo->prepare('SELECT COUNT(*) FROM proposal_documents WHERE proposal_id = ?');
        $hasDoc->execute([$id]);
        $legacy = dirname(__DIR__) . '/uploads/research_proposals/' . basename($p['stored_filename']);
        if ((int) $hasDoc->fetchColumn() === 0 && is_file($legacy)) {
            $stored = bin2hex(random_bytes(16)) . '.pdf';
            copy($legacy, crad_upload_dir('research_documents') . DIRECTORY_SEPARATOR . $stored);
            $pdo->prepare(
                'INSERT INTO proposal_documents (proposal_id, requirement_type_id, title, version_no, original_filename, stored_filename, file_size, mime_type, change_notes, uploaded_by, uploaded_at)
                 VALUES (?, ?, ?, 1, ?, ?, ?, "application/pdf", "Migrated from the original submission", ?, ?)'
            )->execute([$id, $manuscriptType, 'Research Proposal Manuscript', $p['original_filename'] ?: 'proposal.pdf', $stored, filesize($legacy), $p['user_id'], $p['submitted_at']]);
            out("  #$id legacy manuscript migrated");
        }
    }

    crad_ensure_milestones($id);
    crad_sync_milestones($id);
}
out('Projects backfilled: ' . count($proposals));

// Assignment history from existing assignments.
$pdo->exec(
    "INSERT INTO assignment_history (proposal_id, adviser_id, adviser_name, assignment_role, action, remarks, performed_by, performed_at)
     SELECT rpa.proposal_id, a.id, a.name, 'Adviser', 'Assigned', 'Recorded before the revised workflow', rpa.assigned_by, rpa.assigned_at
     FROM research_proposal_advisers rpa JOIN advisers a ON a.id = rpa.adviser_id
     WHERE NOT EXISTS (SELECT 1 FROM assignment_history h WHERE h.proposal_id = rpa.proposal_id AND h.adviser_id = rpa.adviser_id AND h.assignment_role = 'Adviser')"
);
$pdo->exec(
    "INSERT INTO assignment_history (proposal_id, adviser_id, adviser_name, assignment_role, action, remarks, performed_by, performed_at)
     SELECT rpp.proposal_id, a.id, a.name, IF(rpp.panel_role = 'Chairperson', 'Panel Chairperson', 'Panel Member'), 'Assigned',
            'Recorded before the revised workflow', rpp.assigned_by, rpp.assigned_at
     FROM research_proposal_panelists rpp JOIN advisers a ON a.id = rpp.adviser_id
     WHERE NOT EXISTS (SELECT 1 FROM assignment_history h WHERE h.proposal_id = rpp.proposal_id AND h.adviser_id = rpp.adviser_id AND h.assignment_role <> 'Adviser')"
);
out('Assignment history recorded.');

// Sample funding opportunities (identified as sample data, PDF section 7).
if ((int) $pdo->query('SELECT COUNT(*) FROM funding_opportunities')->fetchColumn() === 0) {
    $insert = $pdo->prepare(
        'INSERT INTO funding_opportunities (title, sponsor, description, guidelines, eligibility, max_amount, total_budget, open_date, deadline, status, is_sample)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
    );
    $samples = [
        ['Undergraduate Research Grant', 'DOST-SEI (sample)', 'Support for undergraduate thesis and capstone projects in science and technology.',
            "Submit the request letter, budget proposal and approved proposal.\nFunds are released by the funding agency, not by CRAD.",
            'Approved research proposal; enrolled student group with an assigned adviser.', 150000, 1500000, '2026-08-01', '2026-12-15', 'Open'],
        ['Institutional Research Grant', 'CHED (sample)', 'Grant for faculty-led and student research with institutional impact.',
            'Proposals must align with the institutional research agenda.', 'Faculty adviser endorsement required.', 200000, 2000000, '2026-09-01', '2027-01-31', 'Open'],
        ['Research Council Grant', 'NRCP (sample)', 'Support for research with national development relevance.',
            'Follow the council\'s proposal format.', 'Approved proposal and ethics clearance when applicable.', 100000, 800000, '2027-01-15', '2027-03-31', 'Upcoming'],
        ['BCP Research Development Fund', 'Bestlink College of the Philippines (sample)', 'Internal fund for student and faculty research.',
            'Requests are evaluated by the CRAD Office and the research committee.', 'Open to registered research projects of BCP.', 75000, 600000, '2026-06-01', '2026-10-31', 'Closed'],
        ['Industry-Academe Collaboration Grant', 'DOST-PCIEERD (sample)', 'Research done in partnership with an industry partner.',
            'Include a memorandum of agreement with the partner.', 'Industry partner letter of support required.', 250000, 2500000, '2026-10-01', '2027-02-28', 'Open'],
    ];
    foreach ($samples as $sample) {
        $insert->execute($sample);
    }
    out('Sample funding opportunities added: ' . count($samples));
}

out('Upgrade complete.');
