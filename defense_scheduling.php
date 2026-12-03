<?php
/*
| MODULE 6 – Research Defense Scheduling System (CRADRevised.pdf 6.1 – 6.5)
| Defense requests and eligibility, schedules and participants, venues and conflicts,
| calendar, and defense period / completion monitoring. Results and panel comments
| are recorded on each defense (defense_view.php).
*/
require_once 'db.php';
require_once 'includes/layout.php';
require_once 'includes/defense.php';

$user = crad_current_user();
$userId = (int) $user['id'];
$canManage = can('defense.manage');
$canDecide = can('defense.decide');
$canRequest = can('defense.request');
$back = 'defense_scheduling.php';
$venues = crad_db()->query("SELECT * FROM defense_venues ORDER BY status, name")->fetchAll(PDO::FETCH_ASSOC);
$activeVenues = array_values(array_filter($venues, static fn($v) => $v['status'] === 'Active'));

/* =========================================================
   ACTIONS
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['form_action'] ?? '');
    $tabBack = preg_match('/^[a-z]+$/', (string) ($_POST['return_tab'] ?? '')) ? $_POST['return_tab'] : 'schedules';
    crad_require_post_token($back . '?tab=' . $tabBack);

    if ($action === 'create_request') {
        $proposalId = crad_post_int('proposal_id');
        $type = crad_post_str('defense_type', 10) === 'Final' ? 'Final' : 'Proposal';
        $project = crad_proposal_access($proposalId);
        if (!$canRequest || !$project || !$project['rel']['group']) {
            crad_forbidden('Only the research group can request a defense for its own research.');
        }
        $checks = crad_defense_eligibility($proposalId, $type);
        $blockers = crad_eligibility_blockers($checks);
        if ($blockers) {
            crad_flash('error', 'The ' . strtolower($type) . ' defense cannot be requested yet: ' . implode('; ', $blockers) . '.');
            crad_redirect($back . '?tab=requests&new=' . $proposalId);
        }
        $preferred = crad_clean_date($_POST['preferred_date'] ?? '');
        $alternate = crad_clean_date($_POST['alternate_date'] ?? '');
        if (($preferred && $preferred < date('Y-m-d')) || ($alternate && $alternate < date('Y-m-d'))) {
            crad_flash('error', 'Preferred dates must be today or later.');
            crad_redirect($back . '?tab=requests&new=' . $proposalId);
        }
        $pdo->prepare(
            'INSERT INTO defense_requests (reference_no, proposal_id, defense_type, requested_by, preferred_date, alternate_date, preferred_time, notes, eligibility_json)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            crad_next_reference('DR', 'defense_requests'), $proposalId, $type, $userId, $preferred, $alternate,
            crad_post_str('preferred_time', 30) ?: null, crad_post_str('notes', 2000) ?: null, json_encode($checks),
        ]);
        crad_record_history($proposalId, $project['status'], $project['status'], $type . ' defense requested');
        crad_notify(crad_proposal_audience($proposalId, ['office', 'adviser']), 'Defense', $type . ' defense requested',
            '"' . $project['project_title'] . '" requested a ' . strtolower($type) . ' defense.', $back . '?tab=requests', 'defense');
        crad_audit('defense.request', 'defense', 'Project #' . $proposalId . ' requested a ' . $type . ' defense');
        crad_flash('success', 'Defense request submitted. CRAD will evaluate it and notify you.');
        crad_redirect($back . '?tab=requests');
    }

    if ($action === 'request_decision') {
        $requestId = crad_post_int('request_id');
        $decision = crad_post_str('decision', 20);
        $remarks = crad_post_str('remarks', 2000);
        [$scopeSql, $scopeParams] = crad_research_scope('p');
        $request = $pdo->prepare("SELECT r.*, p.project_title FROM defense_requests r JOIN research_proposal_submissions p ON p.id = r.proposal_id WHERE r.id = ? AND $scopeSql");
        $request->execute(array_merge([$requestId], $scopeParams));
        $row = $request->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            crad_forbidden('This defense request is not available to your account.');
        }
        $allowed = [
            'evaluate' => $canManage && $row['status'] === 'Submitted',
            'approve' => $canDecide && in_array($row['status'], ['Submitted', 'Under Evaluation'], true),
            'return' => $canDecide && in_array($row['status'], ['Submitted', 'Under Evaluation', 'Approved'], true),
            'cancel' => ((int) $row['requested_by'] === $userId || $canManage) && in_array($row['status'], ['Submitted', 'Under Evaluation', 'Approved'], true),
        ];
        if (empty($allowed[$decision])) {
            crad_flash('error', 'That action is not available for this request.');
            crad_redirect($back . '?tab=requests');
        }
        if ($decision === 'return' && $remarks === '') {
            crad_flash('error', 'Explain why the request is returned.');
            crad_redirect($back . '?tab=requests');
        }
        $newStatus = ['evaluate' => 'Under Evaluation', 'approve' => 'Approved', 'return' => 'Returned', 'cancel' => 'Cancelled'][$decision];
        if ($decision === 'approve') {
            $blockers = crad_eligibility_blockers(array_filter(crad_defense_eligibility((int) $row['proposal_id'], $row['defense_type']),
                static fn($c) => !str_starts_with($c[0], 'No other active')));
            if ($blockers) {
                crad_flash('error', 'Approval blocked – eligibility no longer met: ' . implode('; ', $blockers) . '.');
                crad_redirect($back . '?tab=requests');
            }
        }
        $pdo->prepare('UPDATE defense_requests SET status = ?, decision_remarks = ?, decided_by = ?, decided_at = NOW() WHERE id = ?')
            ->execute([$newStatus, $remarks ?: null, $userId, $requestId]);
        crad_notify(crad_proposal_audience((int) $row['proposal_id'], ['group', 'adviser']), 'Defense', 'Defense request ' . strtolower($newStatus),
            $row['reference_no'] . ' (' . strtolower($row['defense_type']) . ' defense) for "' . $row['project_title'] . '" is now ' . $newStatus . ($remarks ? ': ' . crad_truncate($remarks, 140) : '.'),
            $back . '?tab=requests', 'defense');
        crad_audit('defense.request_' . $decision, 'defense', $row['reference_no'] . ' → ' . $newStatus);
        crad_flash('success', 'Request ' . strtolower($newStatus) . '.' . ($decision === 'approve' ? ' You can now schedule the defense.' : ''));
        crad_redirect($back . '?tab=requests');
    }

    if ($action === 'create_schedule') {
        if (!$canManage) {
            crad_forbidden('Only CRAD personnel can schedule defenses.');
        }
        $proposalId = crad_post_int('proposal_id');
        $requestId = crad_post_int('request_id');
        $project = crad_proposal_access($proposalId);
        $type = crad_post_str('defense_type', 10) === 'Final' ? 'Final' : 'Proposal';
        $date = crad_clean_date($_POST['defense_date'] ?? '');
        $start = preg_match('/^\d{2}:\d{2}$/', (string) ($_POST['start_time'] ?? '')) ? $_POST['start_time'] . ':00' : '';
        $end = preg_match('/^\d{2}:\d{2}$/', (string) ($_POST['end_time'] ?? '')) ? $_POST['end_time'] . ':00' : '';
        $venueId = crad_post_int('venue_id');
        $venue = array_values(array_filter($activeVenues, static fn($v) => (int) $v['id'] === $venueId))[0] ?? null;
        $link = crad_post_str('meeting_link', 500);
        $participants = [];
        foreach ((array) ($_POST['participants'] ?? []) as $adviserId => $role) {
            if (in_array($role, ['Adviser', 'Panel Chair', 'Panel Member'], true)) {
                $participants[(int) $adviserId] = $role;
            }
        }
        $retry = $back . '?tab=schedule&proposal_id=' . $proposalId . ($requestId ? '&request_id=' . $requestId : '');
        $errors = [];
        if (!$project || !in_array($project['status'], ['Approved'], true)) $errors[] = 'Choose an approved research project.';
        if (!$date || $date < date('Y-m-d')) $errors[] = 'Choose a defense date that is today or later.';
        if (!$start || !$end || $end <= $start) $errors[] = 'Enter a valid start and end time.';
        if (!$venue) $errors[] = 'Choose a venue.';
        if ($venue && $venue['venue_type'] !== 'Room' && $link !== '' && !preg_match('#^https://#i', $link)) $errors[] = 'The meeting link must start with https://.';
        if (!$participants) $errors[] = 'Add at least one participant (adviser or panelist).';
        if (count(array_keys($participants, 'Panel Chair', true)) > 1) $errors[] = 'Only one panel chair is allowed.';
        if ($errors) {
            $_SESSION['schedule_old'] = $_POST;
            foreach ($errors as $error) {
                crad_flash('error', $error);
            }
            crad_redirect($retry);
        }
        $blockers = crad_eligibility_blockers(crad_defense_eligibility($proposalId, $type));
        $requestRow = null;
        if ($requestId) {
            $request = $pdo->prepare("SELECT * FROM defense_requests WHERE id = ? AND proposal_id = ? AND status = 'Approved'");
            $request->execute([$requestId, $proposalId]);
            $requestRow = $request->fetch(PDO::FETCH_ASSOC) ?: null;
            $blockers = array_values(array_filter($blockers, static fn($b) => !str_starts_with($b, 'No other active')));
        }
        $override = crad_post_str('override_reason', 500);
        if ($blockers && !($canDecide && $override !== '')) {
            $_SESSION['schedule_old'] = $_POST;
            crad_flash('error', 'Eligibility not met: ' . implode('; ', $blockers) . '. An authorized decision-maker may schedule anyway by giving a reason.');
            crad_redirect($retry);
        }
        $conflicts = crad_defense_conflicts($date, $start, $end, $venueId, array_keys($participants));
        if ($conflicts['venue']) {
            $_SESSION['schedule_old'] = $_POST;
            crad_flash('error', 'Venue conflict: ' . implode(' ', $conflicts['venue']));
            crad_redirect($retry);
        }
        if ($conflicts['people'] && ($_POST['confirm_conflicts'] ?? '') !== '1') {
            $_SESSION['schedule_old'] = $_POST;
            $_SESSION['schedule_conflicts'] = $conflicts['people'];
            crad_flash('warning', 'Participant availability concerns found. Review them and confirm to schedule anyway.');
            crad_redirect($retry);
        }
        $profiles = $pdo->query('SELECT id, name, email, user_id FROM advisers WHERE id IN (' . crad_int_list(array_keys($participants)) . ')')->fetchAll(PDO::FETCH_ASSOC);
        $profiles = array_column($profiles, null, 'id');
        $leader = $pdo->prepare("SELECT member_name FROM research_group_members WHERE proposal_id = ? AND member_role = 'Leader' LIMIT 1");
        $leader->execute([$proposalId]);
        $adviserName = '';
        $panelNames = [];
        foreach ($participants as $adviserId => $role) {
            if ($role === 'Adviser') {
                $adviserName = $profiles[$adviserId]['name'] ?? '';
            } else {
                $panelNames[] = $profiles[$adviserId]['name'] ?? '';
            }
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                "INSERT INTO defense_schedules (user_id, proposal_id, request_id, academic_term_id, panel, research_title, researcher_name, research_proposal, course,
                    defense_type, defense_date, start_time, end_time, defense_room, venue_id, meeting_link, defense_description, status, scheduled_by, scheduled_at,
                    adviser_name, semester, defense_mode)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Scheduled', ?, NOW(), ?, ?, ?)"
            )->execute([
                $project['user_id'], $proposalId, $requestRow['id'] ?? null, $project['academic_term_id'], implode(', ', $panelNames), $project['project_title'],
                $leader->fetchColumn() ?: $project['principal_investigator'], $project['reference_no'], $project['program_name'],
                $type, $date, $start, $end, $venue['name'], $venueId, $link ?: null, crad_post_str('notes', 2000) ?: null, $userId,
                $adviserName ?: null, $project['term_label'], $venue['venue_type'] === 'Room' ? 'Face-to-face' : $venue['venue_type'],
            ]);
            $defenseId = (int) $pdo->lastInsertId();
            $insert = $pdo->prepare(
                "INSERT INTO defense_panelists (defense_id, adviser_id, user_id, panelist_name, panelist_role, email, availability_status) VALUES (?, ?, ?, ?, ?, ?, 'Checking')"
            );
            foreach ($participants as $adviserId => $role) {
                $profile = $profiles[$adviserId];
                $insert->execute([$defenseId, $adviserId, $profile['user_id'], $profile['name'], $role, $profile['email']]);
            }
            if ($requestRow) {
                $pdo->prepare("UPDATE defense_requests SET status = 'Scheduled' WHERE id = ?")->execute([$requestRow['id']]);
            }
            crad_defense_history($defenseId, 'Scheduled', $type . ' defense on ' . date('M j, Y', strtotime($date)) . ' ' . date('g:i A', strtotime($start)) . '–' . date('g:i A', strtotime($end)) . ', ' . $venue['name'],
                trim(($override ? 'Eligibility override: ' . $override . '. ' : '') . ($conflicts['people'] ? 'Concerns reviewed: ' . implode(' ', $conflicts['people']) : '')) ?: null);
            crad_record_history($proposalId, $project['status'], $project['status'], $type . ' defense scheduled', date('M j, Y g:i A', strtotime($date . ' ' . $start)) . ' – ' . $venue['name']);
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            error_log('Defense scheduling failed: ' . $exception->getMessage());
            crad_flash('error', 'The defense could not be scheduled. Please try again.');
            crad_redirect($retry);
        }
        unset($_SESSION['schedule_old'], $_SESSION['schedule_conflicts']);
        crad_notify(crad_defense_audience($defenseId, $proposalId), 'Defense', $type . ' defense scheduled',
            '"' . $project['project_title'] . '" – ' . date('M j, Y', strtotime($date)) . ', ' . date('g:i A', strtotime($start)) . ' at ' . $venue['name'] . '.',
            'defense_view.php?id=' . $defenseId, 'defense');
        crad_audit('defense.schedule', 'defense', 'Defense #' . $defenseId . ' scheduled for project #' . $proposalId);
        crad_flash('success', 'Defense scheduled and participants notified.');
        crad_redirect('defense_view.php?id=' . $defenseId);
    }

    if ($action === 'save_venue') {
        if (!$canManage) {
            crad_forbidden('Only CRAD personnel can manage venues.');
        }
        $venueId = crad_post_int('venue_id');
        $name = crad_post_str('name', 150);
        if ($name === '') {
            crad_flash('error', 'Enter the venue name.');
            crad_redirect($back . '?tab=venues');
        }
        $values = [$name, crad_post_str('building', 150) ?: null, ($_POST['capacity'] ?? '') === '' ? null : max(1, crad_post_int('capacity')),
            in_array(crad_post_str('venue_type', 10), ['Room', 'Online', 'Hybrid'], true) ? crad_post_str('venue_type', 10) : 'Room',
            crad_post_str('status', 10) === 'Inactive' ? 'Inactive' : 'Active', crad_post_str('notes', 255) ?: null];
        try {
            if ($venueId) {
                $pdo->prepare('UPDATE defense_venues SET name = ?, building = ?, capacity = ?, venue_type = ?, status = ?, notes = ? WHERE id = ?')->execute(array_merge($values, [$venueId]));
            } else {
                $pdo->prepare('INSERT INTO defense_venues (name, building, capacity, venue_type, status, notes) VALUES (?, ?, ?, ?, ?, ?)')->execute($values);
            }
        } catch (PDOException $exception) {
            crad_flash('error', 'A venue with that name already exists.');
            crad_redirect($back . '?tab=venues');
        }
        crad_audit('defense.venue', 'defense', 'Venue saved: ' . $name);
        crad_flash('success', 'Venue saved.');
        crad_redirect($back . '?tab=venues');
    }

    crad_flash('error', 'Unknown action.');
    crad_redirect($back);
}

/* =========================================================
   DATA
========================================================= */
$tabs = ['schedules' => 'Defense schedules', 'requests' => 'Defense requests', 'calendar' => 'Calendar'];
if ($canManage) {
    $tabs['schedule'] = '+ Schedule defense';
    $tabs['venues'] = 'Venues & rooms';
}
if (can('defense.view_all')) {
    $tabs['monitoring'] = 'Defense monitoring';
}
$tab = crad_active_tab($tabs, 'schedules');
[$defenseScope, $defenseParams] = crad_defense_scope('ds');
$stats = $pdo->prepare(
    "SELECT SUM(ds.status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled') AND ds.defense_date >= CURDATE()) AS upcoming,
            SUM(ds.status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled') AND ds.defense_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)) AS week,
            SUM(ds.status = 'Completed') AS completed,
            SUM(ds.status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled') AND ds.defense_date < CURDATE()) AS overdue,
            SUM(ds.status = 'Completed' AND NOT EXISTS (SELECT 1 FROM defense_results r WHERE r.defense_id = ds.id)) AS no_result
     FROM defense_schedules ds WHERE $defenseScope"
);
$stats->execute($defenseParams);
$stats = $stats->fetch(PDO::FETCH_ASSOC);
[$researchScope, $researchParams] = crad_research_scope('p');
$requestCount = $pdo->prepare("SELECT COUNT(*) FROM defense_requests r JOIN research_proposal_submissions p ON p.id = r.proposal_id WHERE $researchScope AND r.status IN ('Submitted', 'Under Evaluation', 'Approved')");
$requestCount->execute($researchParams);
$openRequests = (int) $requestCount->fetchColumn();

crad_page_start('Research Defense Scheduling');
echo crad_module_header('defense', 'Defense requests, schedules, participants, venues, results and the defense calendar.',
    ($canRequest ? '<a class="crad-btn secondary" href="?tab=requests&new=1">Request a defense</a>' : '') . ($canManage ? '<a class="crad-btn" href="?tab=schedule">+ Schedule defense</a>' : ''));
?>
<div class="crad-stats">
    <?= crad_stat('Open requests', $openRequests, 'Waiting for evaluation or scheduling', '?tab=requests', $openRequests ? 'warn' : '') ?>
    <?= crad_stat('Upcoming defenses', (int) $stats['upcoming'], (int) $stats['week'] . ' within 7 days', '?tab=schedules&status=upcoming', 'info') ?>
    <?= crad_stat('Completed', (int) $stats['completed'], 'Defenses held', '?tab=schedules&status=Completed', 'good') ?>
    <?= crad_stat('Past date, not closed', (int) $stats['overdue'], 'Record the result or reschedule', '?tab=schedules&status=overdue', (int) $stats['overdue'] ? 'bad' : 'good') ?>
    <?= crad_stat('Without result', (int) $stats['no_result'], 'Completed without outcome', '?tab=schedules&status=noresult', (int) $stats['no_result'] ? 'warn' : 'good') ?>
</div>
<?= crad_tabs($tabs, $tab) ?>

<?php if ($tab === 'schedules'): ?>
    <?php
    $statusFilter = crad_get_str('status', 20);
    $typeFilter = crad_get_str('type', 10);
    $where = [$defenseScope];
    $params = $defenseParams;
    if ($statusFilter === 'upcoming') {
        $where[] = "ds.status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled') AND ds.defense_date >= CURDATE()";
    } elseif ($statusFilter === 'overdue') {
        $where[] = "ds.status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled') AND ds.defense_date < CURDATE()";
    } elseif ($statusFilter === 'noresult') {
        $where[] = "ds.status = 'Completed' AND r.id IS NULL";
    } elseif (in_array($statusFilter, ['Pending', 'Scheduled', 'Confirmed', 'Completed', 'Cancelled', 'Rescheduled'], true)) {
        $where[] = 'ds.status = ?';
        $params[] = $statusFilter;
    }
    if (in_array($typeFilter, ['Proposal', 'Final'], true)) {
        $where[] = 'ds.defense_type = ?';
        $params[] = $typeFilter;
    }
    $rows = $pdo->prepare(
        "SELECT ds.*, r.outcome, p.reference_no, (SELECT COUNT(*) FROM defense_panelists dp WHERE dp.defense_id = ds.id) AS participants,
                (SELECT COUNT(*) FROM defense_panelists dp WHERE dp.defense_id = ds.id AND dp.availability_status = 'Confirmed') AS confirmed
         FROM defense_schedules ds LEFT JOIN defense_results r ON r.defense_id = ds.id LEFT JOIN research_proposal_submissions p ON p.id = ds.proposal_id
         WHERE " . implode(' AND ', $where) . " ORDER BY (ds.defense_date >= CURDATE()) DESC, IF(ds.defense_date >= CURDATE(), ds.defense_date, NULL) ASC, ds.defense_date DESC, ds.start_time"
    );
    $rows->execute($params);
    $rows = $rows->fetchAll(PDO::FETCH_ASSOC);
    ?>
    <section class="crad-card">
        <div class="crad-card-head">
            <div><h2>Defense schedules</h2><p>Upcoming defenses first. Open a defense for participants, change history, results and panel comments.</p></div>
            <div class="crad-head-actions">
                <form method="get" style="display:flex;gap:8px">
                    <input type="hidden" name="tab" value="schedules">
                    <select name="status" data-autosubmit aria-label="Status" style="padding:8px;border-radius:8px;border:1px solid #cfd8e3"><?= crad_options(['upcoming' => 'Upcoming', 'overdue' => 'Past date, not closed', 'noresult' => 'Completed without result', 'Scheduled' => 'Scheduled', 'Confirmed' => 'Confirmed', 'Rescheduled' => 'Rescheduled', 'Completed' => 'Completed', 'Cancelled' => 'Cancelled'], $statusFilter, true, 'All statuses') ?></select>
                    <select name="type" data-autosubmit aria-label="Type" style="padding:8px;border-radius:8px;border:1px solid #cfd8e3"><?= crad_options(['Proposal' => 'Proposal defense', 'Final' => 'Final defense'], $typeFilter, true, 'All types') ?></select>
                </form>
                <?= crad_export_buttons('defense', array_filter(['status' => $statusFilter, 'type' => $typeFilter]), 'Export') ?>
            </div>
        </div>
        <?php if (!$rows): ?><?= crad_empty('No defenses found') ?><?php else: ?>
        <div class="crad-table-wrap"><table class="crad-table">
            <thead><tr><th>Date & time</th><th>Research</th><th>Type</th><th>Venue</th><th>Participants</th><th>Status</th><th>Result</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $row): $late = in_array($row['status'], CRAD_DEFENSE_ACTIVE, true) && $row['defense_date'] < date('Y-m-d'); ?>
                <tr>
                    <td class="crad-nowrap"><a href="defense_view.php?id=<?= (int) $row['id'] ?>"><strong><?= e(crad_date($row['defense_date'], 'D, M j, Y')) ?></strong></a><div class="crad-muted crad-small"><?= e(date('g:i A', strtotime($row['start_time']))) ?> – <?= e(date('g:i A', strtotime($row['end_time']))) ?></div></td>
                    <td><strong><?= e($row['research_title']) ?></strong><div class="crad-muted crad-small"><?= $row['reference_no'] ? e($row['reference_no']) . ' · ' : '<span class="crad-sample">Not linked to a registered project</span> ' ?><?= e($row['researcher_name']) ?></div></td>
                    <td class="crad-small"><?= e($row['defense_type']) ?></td>
                    <td class="crad-small"><?= e($row['defense_room']) ?></td>
                    <td class="crad-small"><?= (int) $row['participants'] ?> (<?= (int) $row['confirmed'] ?> confirmed)</td>
                    <td><?= crad_badge($row['status']) ?><?= $late ? '<div>' . crad_badge('Past date', 'bad') . '</div>' : '' ?></td>
                    <td><?= $row['outcome'] ? crad_badge($row['outcome']) : '<span class="crad-muted crad-small">—</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section>

<?php elseif ($tab === 'requests'): ?>
    <?php
    $requests = $pdo->prepare(
        "SELECT r.*, p.reference_no AS project_reference, p.project_title, u.full_name AS requested_by_name, du.full_name AS decided_by_name
         FROM defense_requests r JOIN research_proposal_submissions p ON p.id = r.proposal_id
         LEFT JOIN users u ON u.id = r.requested_by LEFT JOIN users du ON du.id = r.decided_by
         WHERE $researchScope ORDER BY FIELD(r.status, 'Submitted', 'Under Evaluation', 'Approved', 'Returned', 'Scheduled', 'Cancelled'), r.created_at DESC"
    );
    $requests->execute($researchParams);
    $requests = $requests->fetchAll(PDO::FETCH_ASSOC);
    $ownProjects = [];
    if ($canRequest) {
        [$ownSql, $ownParams] = crad_own_research_sql();
        $own = $pdo->prepare("SELECT id, reference_no, project_title, status FROM research_proposal_submissions WHERE id IN ($ownSql) AND status = 'Approved' ORDER BY project_title");
        $own->execute($ownParams);
        $ownProjects = $own->fetchAll(PDO::FETCH_ASSOC);
    }
    $newFor = crad_get_int('new');
    $newType = crad_get_str('type', 10) === 'Final' ? 'Final' : 'Proposal';
    ?>
    <?php if ($canRequest): ?>
    <section class="crad-card">
        <h2>Request a defense</h2>
        <p class="crad-sub">Defense requests are checked against the defense requirements and eligibility records before CRAD evaluates them.</p>
        <?php if (!$ownProjects): ?>
            <p class="crad-muted">Defense requests are available once your research proposal is approved.</p>
        <?php else: ?>
            <form method="get" class="crad-filters">
                <input type="hidden" name="tab" value="requests">
                <label class="crad-field">Research<select name="new" data-autosubmit><?= crad_options(array_map(static fn($p) => $p['reference_no'] . ' – ' . $p['project_title'], array_column($ownProjects, null, 'id')), $newFor, true, 'Choose your research') ?></select></label>
                <label class="crad-field">Defense type<select name="type" data-autosubmit><?= crad_options(['Proposal' => 'Proposal defense', 'Final' => 'Final defense'], $newType, true) ?></select></label>
            </form>
            <?php if ($newFor && in_array($newFor, array_map('intval', array_column($ownProjects, 'id')), true)):
                $checks = crad_defense_eligibility($newFor, $newType);
                $blockers = crad_eligibility_blockers($checks); ?>
                <div class="crad-checklist">
                    <?php foreach ($checks as [$label, $passed, $blocking]): ?>
                        <div class="crad-check-item"><div class="crad-check-icon"><?= $passed ? '✅' : ($blocking ? '⛔' : '⚠️') ?></div><div class="crad-check-name"><?= e($label) ?></div><div class="crad-check-actions"><?= $passed ? crad_badge('Met', 'good') : crad_badge($blocking ? 'Required' : 'Advisory', $blocking ? 'bad' : 'warn') ?></div></div>
                    <?php endforeach; ?>
                </div>
                <?php if (!$blockers): ?>
                <form method="post" class="crad-mt">
                    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="create_request"><input type="hidden" name="return_tab" value="requests">
                    <input type="hidden" name="proposal_id" value="<?= $newFor ?>"><input type="hidden" name="defense_type" value="<?= e($newType) ?>">
                    <div class="crad-form-grid">
                        <label class="crad-field">Preferred date<input type="date" name="preferred_date" min="<?= date('Y-m-d') ?>"></label>
                        <label class="crad-field">Alternate date<input type="date" name="alternate_date" min="<?= date('Y-m-d') ?>"></label>
                        <label class="crad-field">Preferred time<select name="preferred_time"><?= crad_options(['Morning (8 AM – 12 PM)', 'Afternoon (1 PM – 5 PM)', 'Any time'], 'Any time') ?></select></label>
                        <label class="crad-field full">Notes for CRAD<textarea name="notes" rows="3" maxlength="2000"></textarea></label>
                    </div>
                    <div class="crad-form-actions"><button class="crad-btn">Submit <?= e(strtolower($newType)) ?> defense request</button></div>
                </form>
                <?php else: ?>
                    <div class="crad-alert warn crad-mt">Complete the required items above before requesting the <?= e(strtolower($newType)) ?> defense.</div>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <section class="crad-card">
        <h2>Defense requests</h2>
        <p class="crad-sub">Request status, eligibility records and authorized decisions.</p>
        <?php if (!$requests): ?><?= crad_empty('No defense requests') ?><?php endif; ?>
        <?php foreach ($requests as $request): $checks = json_decode((string) $request['eligibility_json'], true) ?: []; ?>
            <details class="crad-details" <?= in_array($request['status'], ['Submitted', 'Under Evaluation', 'Approved'], true) ? 'open' : '' ?>>
                <summary>
                    <span><?= e($request['reference_no']) ?> · <?= e($request['defense_type']) ?> defense · <a href="research_project.php?id=<?= (int) $request['proposal_id'] ?>"><?= e($request['project_reference']) ?></a> <?= e(crad_truncate($request['project_title'], 60)) ?></span>
                    <?= crad_badge($request['status']) ?>
                </summary>
                <div class="crad-details-body">
                    <dl class="crad-kv">
                        <div><dt>Requested by</dt><dd><?= e($request['requested_by_name'] ?: '—') ?> · <?= e(crad_datetime($request['created_at'])) ?></dd></div>
                        <div><dt>Preferred dates</dt><dd><?= e(crad_date($request['preferred_date'])) ?> / <?= e(crad_date($request['alternate_date'])) ?></dd></div>
                        <div><dt>Preferred time</dt><dd><?= e($request['preferred_time'] ?: '—') ?></dd></div>
                        <?php if ($request['decided_at']): ?><div><dt>Decision</dt><dd><?= e($request['decided_by_name'] ?: '—') ?> · <?= e(crad_datetime($request['decided_at'])) ?></dd></div><?php endif; ?>
                    </dl>
                    <?php if ($request['notes']): ?><p class="crad-prose crad-small crad-mt"><?= e($request['notes']) ?></p><?php endif; ?>
                    <?php if ($checks): ?>
                        <p class="crad-small crad-mt"><strong>Eligibility at request time:</strong>
                            <?php foreach ($checks as [$label, $passed]): ?><span class="crad-chip"><?= $passed ? '✅' : '⛔' ?> <?= e($label) ?></span><?php endforeach; ?></p>
                    <?php endif; ?>
                    <?php if ($request['decision_remarks']): ?><div class="crad-timeline-body"><strong>Remarks:</strong> <?= e($request['decision_remarks']) ?></div><?php endif; ?>
                    <div class="crad-form-actions">
                        <?php foreach (['evaluate' => ['Start evaluation', 'secondary', $canManage && $request['status'] === 'Submitted'],
                                        'approve' => ['Approve request', 'good', $canDecide && in_array($request['status'], ['Submitted', 'Under Evaluation'], true)],
                                        'return' => ['Return', 'warn', $canDecide && in_array($request['status'], ['Submitted', 'Under Evaluation', 'Approved'], true)],
                                        'cancel' => ['Cancel request', 'danger', ((int) $request['requested_by'] === $userId || $canManage) && in_array($request['status'], ['Submitted', 'Under Evaluation', 'Approved'], true)]] as $decision => [$label, $style, $show]): ?>
                            <?php if ($show): ?>
                                <button class="crad-btn <?= $style ?> small" data-open="requestDialog" data-fill='<?= e(json_encode(['request_id' => $request['id'], 'decision' => $decision, 'request_label' => $label . ' – ' . $request['reference_no']])) ?>'><?= e($label) ?></button>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <?php if ($canManage && $request['status'] === 'Approved'): ?><a class="crad-btn small" href="?tab=schedule&proposal_id=<?= (int) $request['proposal_id'] ?>&request_id=<?= (int) $request['id'] ?>">Schedule defense</a><?php endif; ?>
                    </div>
                </div>
            </details>
        <?php endforeach; ?>
    </section>
    <dialog class="crad-dialog" id="requestDialog"><form method="post">
        <h2 data-text="request_label"></h2>
        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="request_decision"><input type="hidden" name="return_tab" value="requests">
        <input type="hidden" name="request_id"><input type="hidden" name="decision">
        <label class="crad-field">Remarks (required when returning)<textarea name="remarks" rows="4" maxlength="2000"></textarea></label>
        <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Close</button><button class="crad-btn">Confirm</button></div>
    </form></dialog>

<?php elseif ($tab === 'schedule' && $canManage): ?>
    <?php
    $old = $_SESSION['schedule_old'] ?? [];
    $pendingConflicts = $_SESSION['schedule_conflicts'] ?? [];
    unset($_SESSION['schedule_old'], $_SESSION['schedule_conflicts']);
    $proposalId = crad_get_int('proposal_id') ?: (int) ($old['proposal_id'] ?? 0);
    $requestId = crad_get_int('request_id') ?: (int) ($old['request_id'] ?? 0);
    $approvedProjects = $pdo->prepare("SELECT p.id, p.reference_no, p.project_title FROM research_proposal_submissions p WHERE $researchScope AND p.status = 'Approved' ORDER BY p.project_title");
    $approvedProjects->execute($researchParams);
    $approvedProjects = $approvedProjects->fetchAll(PDO::FETCH_ASSOC);
    $project = $proposalId ? crad_proposal_access($proposalId) : null;
    $request = null;
    if ($requestId && $project) {
        $find = $pdo->prepare("SELECT * FROM defense_requests WHERE id = ? AND proposal_id = ? AND status = 'Approved'");
        $find->execute([$requestId, $proposalId]);
        $request = $find->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    $type = $old['defense_type'] ?? ($request['defense_type'] ?? crad_get_str('type', 10)) ?: 'Proposal';
    $proposed = $project ? crad_project_participants($proposalId) : [];
    $allAdvisers = $pdo->query("SELECT id, name, availability_status FROM advisers WHERE status = 'Active' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    $chosen = isset($old['participants']) ? array_map('strval', (array) $old['participants']) : array_map(static fn($p) => $p['role'], $proposed);
    ?>
    <section class="crad-card">
        <form method="get" class="crad-filters" style="margin:0">
            <input type="hidden" name="tab" value="schedule">
            <label class="crad-field" style="grid-column:span 2">Approved research
                <select name="proposal_id" data-autosubmit><?= crad_options(array_map(static fn($p) => $p['reference_no'] . ' – ' . $p['project_title'], array_column($approvedProjects, null, 'id')), $proposalId ?: '', true, 'Choose a project') ?></select>
            </label>
            <label class="crad-field">Defense type<select name="type" data-autosubmit><?= crad_options(['Proposal' => 'Proposal defense', 'Final' => 'Final defense'], $type, true) ?></select></label>
        </form>
    </section>
    <?php if ($project): $checks = crad_defense_eligibility($proposalId, $type); ?>
    <div class="crad-layout">
        <section class="crad-card">
            <h2>Schedule the <?= e(strtolower($type)) ?> defense</h2>
            <p class="crad-sub"><?= e($project['reference_no']) ?> · <?= e($project['project_title']) ?><?= $request ? ' · from request ' . e($request['reference_no']) . ' (preferred ' . e(crad_date($request['preferred_date'])) . ', ' . e($request['preferred_time'] ?: 'any time') . ')' : '' ?></p>
            <?php if ($pendingConflicts): ?>
                <div class="crad-alert warn crad-small"><strong>Participant concerns:</strong><ul style="margin:4px 0 0;padding-left:16px"><?php foreach ($pendingConflicts as $conflict): ?><li><?= e($conflict) ?></li><?php endforeach; ?></ul></div>
            <?php endif; ?>
            <form method="post">
                <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="create_schedule"><input type="hidden" name="return_tab" value="schedule">
                <input type="hidden" name="proposal_id" value="<?= $proposalId ?>"><input type="hidden" name="request_id" value="<?= (int) ($request['id'] ?? 0) ?>"><input type="hidden" name="defense_type" value="<?= e($type) ?>">
                <div class="crad-form-grid">
                    <label class="crad-field">Date <span class="req">*</span><input type="date" name="defense_date" required min="<?= date('Y-m-d') ?>" value="<?= e($old['defense_date'] ?? ($request['preferred_date'] ?? '')) ?>"></label>
                    <label class="crad-field">Start <span class="req">*</span><input type="time" name="start_time" required value="<?= e($old['start_time'] ?? '09:00') ?>"></label>
                    <label class="crad-field">End <span class="req">*</span><input type="time" name="end_time" required value="<?= e($old['end_time'] ?? '10:30') ?>"></label>
                    <label class="crad-field">Venue <span class="req">*</span><select name="venue_id" required><?= crad_options(array_map(static fn($v) => $v['name'] . ' (' . $v['venue_type'] . ($v['capacity'] ? ', ' . $v['capacity'] . ' seats' : '') . ')', array_column($activeVenues, null, 'id')), $old['venue_id'] ?? '', true, 'Choose a venue') ?></select></label>
                    <label class="crad-field full">Meeting link (online / hybrid)<input type="url" name="meeting_link" maxlength="500" placeholder="https://" value="<?= e($old['meeting_link'] ?? '') ?>"></label>
                    <label class="crad-field full">Notes<textarea name="notes" rows="2"><?= e($old['notes'] ?? '') ?></textarea></label>
                </div>
                <h3 class="crad-mt" style="font-size:14px">Participants</h3>
                <p class="crad-hint">Pre-filled from the project's adviser and panel (Module 2). Choose a role to include a person.</p>
                <div class="crad-table-wrap"><table class="crad-table">
                    <thead><tr><th>Person</th><th>Availability</th><th>Role in this defense</th></tr></thead>
                    <tbody>
                    <?php foreach ($allAdvisers as $adviser): $selectedRole = $chosen[$adviser['id']] ?? ''; ?>
                        <tr<?= $selectedRole ? ' style="background:#f5f9ff"' : '' ?>>
                            <td><?= e($adviser['name']) ?><?= isset($proposed[(int) $adviser['id']]) ? ' ' . crad_badge('Assigned', 'info') : '' ?></td>
                            <td><?= crad_badge($adviser['availability_status']) ?></td>
                            <td><select name="participants[<?= (int) $adviser['id'] ?>]" aria-label="Role of <?= e($adviser['name']) ?>"><?= crad_options(['' => '— Not included —', 'Adviser' => 'Adviser', 'Panel Chair' => 'Panel chair', 'Panel Member' => 'Panel member'], $selectedRole, true) ?></select></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
                <?php if (crad_eligibility_blockers($checks) && !$request && $canDecide): ?>
                    <label class="crad-field crad-mt">Reason for scheduling despite unmet eligibility<input type="text" name="override_reason" maxlength="500" placeholder="Required only when eligibility items are unmet"></label>
                <?php endif; ?>
                <?php if ($pendingConflicts): ?><label class="crad-check crad-mt"><input type="checkbox" name="confirm_conflicts" value="1" required> I reviewed the participant concerns and want to schedule anyway.</label><?php endif; ?>
                <div class="crad-form-actions"><button class="crad-btn">Check conflicts and schedule</button></div>
            </form>
        </section>
        <aside>
            <section class="crad-card">
                <h2>Eligibility check</h2>
                <div class="crad-checklist crad-mt">
                    <?php foreach ($checks as [$label, $passed, $blocking]): ?>
                        <div class="crad-check-item" style="grid-template-columns:24px 1fr"><div><?= $passed ? '✅' : ($blocking ? '⛔' : '⚠️') ?></div><div class="crad-small"><?= e($label) ?></div></div>
                    <?php endforeach; ?>
                </div>
            </section>
            <section class="crad-card">
                <h2>Room availability</h2>
                <p class="crad-sub">Booked slots in the next 14 days.</p>
                <?php
                $booked = $pdo->query("SELECT ds.defense_date, ds.start_time, ds.end_time, ds.defense_room FROM defense_schedules ds WHERE ds.status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled') AND ds.defense_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 14 DAY) ORDER BY ds.defense_date, ds.start_time")->fetchAll(PDO::FETCH_ASSOC);
                if (!$booked): ?><p class="crad-muted crad-small">All rooms are free in the next 14 days.</p><?php endif;
                foreach ($booked as $slot): ?>
                    <div class="crad-list-row crad-small"><span><?= e(crad_date($slot['defense_date'], 'D, M j')) ?> · <?= e(date('g:i A', strtotime($slot['start_time']))) ?>–<?= e(date('g:i A', strtotime($slot['end_time']))) ?></span><strong><?= e($slot['defense_room']) ?></strong></div>
                <?php endforeach; ?>
            </section>
        </aside>
    </div>
    <?php else: ?>
        <?= crad_empty('Choose an approved research project', 'Defenses are scheduled for approved research. Approved defense requests can be scheduled from the Defense requests tab.', '📆') ?>
    <?php endif; ?>

<?php elseif ($tab === 'calendar'): ?>
    <?php
    $month = preg_match('/^\d{4}-\d{2}$/', crad_get_str('month', 7)) ? crad_get_str('month', 7) : date('Y-m');
    $first = new DateTimeImmutable($month . '-01');
    $gridStart = $first->modify('-' . (int) $first->format('w') . ' days');
    $gridEnd = $gridStart->modify('+41 days');
    $events = $pdo->prepare("SELECT ds.id, ds.defense_date, ds.start_time, ds.research_title, ds.defense_type, ds.status FROM defense_schedules ds WHERE $defenseScope AND ds.defense_date BETWEEN ? AND ? ORDER BY ds.start_time");
    $events->execute(array_merge($defenseParams, [$gridStart->format('Y-m-d'), $gridEnd->format('Y-m-d')]));
    $byDay = [];
    foreach ($events->fetchAll(PDO::FETCH_ASSOC) as $event) {
        $byDay[$event['defense_date']][] = $event;
    }
    $periods = $pdo->prepare("SELECT label, start_date, deadline FROM submission_periods WHERE milestone_key IN ('proposal_defense', 'final_defense') AND deadline >= ? AND COALESCE(start_date, deadline) <= ?");
    $periods->execute([$gridStart->format('Y-m-d'), $gridEnd->format('Y-m-d')]);
    $periodRows = $periods->fetchAll(PDO::FETCH_ASSOC);
    ?>
    <section class="crad-card">
        <div class="crad-cal-head">
            <a class="crad-btn secondary small" href="?tab=calendar&month=<?= e($first->modify('-1 month')->format('Y-m')) ?>">‹ Previous</a>
            <h2 style="margin:0"><?= e($first->format('F Y')) ?></h2>
            <div style="display:flex;gap:8px"><a class="crad-btn secondary small" href="?tab=calendar">Today</a><a class="crad-btn secondary small" href="?tab=calendar&month=<?= e($first->modify('+1 month')->format('Y-m')) ?>">Next ›</a></div>
        </div>
        <?php if ($periodRows): ?><p class="crad-small crad-muted">Defense periods: <?php foreach ($periodRows as $period): ?><span class="crad-chip">📌 <?= e($period['label']) ?>: <?= e(crad_date($period['start_date'])) ?> – <?= e(crad_date($period['deadline'])) ?></span><?php endforeach; ?></p><?php endif; ?>
        <div class="crad-calendar" role="grid" aria-label="Defense calendar">
            <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $dow): ?><div class="crad-cal-dow"><?= $dow ?></div><?php endforeach; ?>
            <?php for ($day = $gridStart; $day <= $gridEnd; $day = $day->modify('+1 day')):
                $key = $day->format('Y-m-d');
                $inPeriod = (bool) array_filter($periodRows, static fn($p) => $key >= ($p['start_date'] ?: $p['deadline']) && $key <= $p['deadline']); ?>
                <div class="crad-cal-day<?= $day->format('Y-m') !== $month ? ' other' : '' ?><?= $key === date('Y-m-d') ? ' today' : '' ?>"<?= $inPeriod ? ' style="background:#fbf8ff"' : '' ?>>
                    <div class="crad-cal-num"><?= (int) $day->format('j') ?></div>
                    <?php foreach ($byDay[$key] ?? [] as $event): ?>
                        <a class="crad-cal-event <?= e(crad_status_tone($event['status'])) ?>" href="defense_view.php?id=<?= (int) $event['id'] ?>" title="<?= e($event['research_title']) ?>"><?= e(date('g:ia', strtotime($event['start_time']))) ?> <?= e($event['defense_type'][0]) ?> · <?= e(crad_truncate($event['research_title'], 40)) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endfor; ?>
        </div>
        <p class="crad-small crad-muted crad-mt">P = proposal defense, F = final defense. Shaded days fall within a defense period.</p>
    </section>

<?php elseif ($tab === 'venues' && $canManage): ?>
    <section class="crad-card">
        <div class="crad-card-head"><div><h2>Defense venues and rooms</h2><p>Rooms used for defenses, their capacity and upcoming bookings.</p></div>
            <button class="crad-btn" data-open="venueDialog" data-fill='<?= e(json_encode(['venue_id' => 0, 'venue_type' => 'Room', 'status' => 'Active'])) ?>'>+ Add venue</button></div>
        <div class="crad-table-wrap"><table class="crad-table">
            <thead><tr><th>Venue</th><th>Type</th><th>Capacity</th><th>Upcoming bookings</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php
            $bookings = $pdo->query("SELECT venue_id, COUNT(*) FROM defense_schedules WHERE status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled') AND defense_date >= CURDATE() GROUP BY venue_id")->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach ($venues as $venue): ?>
                <tr>
                    <td><strong><?= e($venue['name']) ?></strong><div class="crad-muted crad-small"><?= e($venue['building'] ?: '') ?> <?= e($venue['notes'] ?: '') ?></div></td>
                    <td><?= e($venue['venue_type']) ?></td><td><?= $venue['capacity'] ? (int) $venue['capacity'] : '—' ?></td>
                    <td><?= (int) ($bookings[$venue['id']] ?? 0) ?></td><td><?= crad_badge($venue['status']) ?></td>
                    <td><button class="crad-btn secondary small" data-open="venueDialog" data-fill='<?= e(json_encode(['venue_id' => $venue['id'], 'name' => $venue['name'], 'building' => $venue['building'], 'capacity' => $venue['capacity'], 'venue_type' => $venue['venue_type'], 'status' => $venue['status'], 'notes' => $venue['notes']])) ?>'>Edit</button></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
    <dialog class="crad-dialog" id="venueDialog"><form method="post">
        <h2>Venue</h2>
        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="save_venue"><input type="hidden" name="venue_id">
        <div class="crad-form-grid">
            <label class="crad-field">Name <span class="req">*</span><input type="text" name="name" maxlength="150" required></label>
            <label class="crad-field">Building<input type="text" name="building" maxlength="150"></label>
            <label class="crad-field">Type<select name="venue_type"><?= crad_options(['Room', 'Online', 'Hybrid'], 'Room') ?></select></label>
            <label class="crad-field">Capacity<input type="number" name="capacity" min="1"></label>
            <label class="crad-field">Status<select name="status"><option>Active</option><option>Inactive</option></select></label>
            <label class="crad-field full">Notes<input type="text" name="notes" maxlength="255"></label>
        </div>
        <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save</button></div>
    </form></dialog>

<?php elseif ($tab === 'monitoring' && can('defense.view_all')): ?>
    <?php
    $monitor = $pdo->prepare(
        "SELECT COALESCE(ap.code, 'No program') AS program,
                SUM(p.status = 'Approved') AS approved,
                SUM(EXISTS (SELECT 1 FROM defense_schedules ds JOIN defense_results r ON r.defense_id = ds.id WHERE ds.proposal_id = p.id AND ds.defense_type = 'Proposal' AND r.outcome IN ('Passed', 'Passed with Minor Revisions', 'Passed with Major Revisions'))) AS proposal_passed,
                SUM(EXISTS (SELECT 1 FROM defense_schedules ds JOIN defense_results r ON r.defense_id = ds.id WHERE ds.proposal_id = p.id AND ds.defense_type = 'Final' AND r.outcome IN ('Passed', 'Passed with Minor Revisions', 'Passed with Major Revisions'))) AS final_passed,
                SUM(EXISTS (SELECT 1 FROM defense_schedules ds WHERE ds.proposal_id = p.id AND ds.status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled'))) AS scheduled,
                SUM(p.status = 'Approved' AND NOT EXISTS (SELECT 1 FROM defense_schedules ds WHERE ds.proposal_id = p.id AND ds.defense_type = 'Proposal') AND NOT EXISTS (SELECT 1 FROM defense_requests dr WHERE dr.proposal_id = p.id AND dr.status NOT IN ('Cancelled', 'Returned'))) AS awaiting_request
         FROM research_proposal_submissions p LEFT JOIN academic_programs ap ON ap.id = p.program_id
         WHERE $researchScope AND p.status IN ('Approved', 'Completed') GROUP BY program ORDER BY program"
    );
    $monitor->execute($researchParams);
    $periods = $pdo->query("SELECT sp.label, sp.start_date, sp.deadline, CONCAT(t.academic_year, ' · ', t.semester) AS term FROM submission_periods sp JOIN academic_terms t ON t.id = sp.academic_term_id WHERE sp.milestone_key IN ('proposal_defense', 'final_defense') ORDER BY sp.deadline DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
    ?>
    <section class="crad-card">
        <h2>Defense periods</h2>
        <?php if (!$periods): ?><p class="crad-muted">No defense periods configured.</p><?php endif; ?>
        <?php foreach ($periods as $period): $open = (!$period['start_date'] || $period['start_date'] <= date('Y-m-d')) && $period['deadline'] >= date('Y-m-d'); ?>
            <div class="crad-list-row"><div><div class="crad-list-title"><?= e($period['label']) ?></div><div class="crad-list-meta"><?= e($period['term']) ?> · <?= e(crad_date($period['start_date'])) ?> – <?= e(crad_date($period['deadline'])) ?></div></div>
                <?= $open ? crad_badge('Open now', 'info') : ($period['deadline'] < date('Y-m-d') ? crad_badge('Closed', 'neutral') : crad_badge('Upcoming', 'neutral')) ?></div>
        <?php endforeach; ?>
    </section>
    <section class="crad-card">
        <h2>Defense completion monitoring</h2>
        <p class="crad-sub">Approved and completed research by program and defense stage.</p>
        <div class="crad-table-wrap"><table class="crad-table">
            <thead><tr><th>Program</th><th>Approved (ongoing)</th><th>Awaiting proposal-defense request</th><th>Defense scheduled</th><th>Proposal defense passed</th><th>Final defense passed</th></tr></thead>
            <tbody><?php foreach ($monitor->fetchAll(PDO::FETCH_ASSOC) as $row): ?>
                <tr><td><strong><?= e($row['program']) ?></strong></td><td><?= (int) $row['approved'] ?></td><td><?= (int) $row['awaiting_request'] ? crad_badge((string) (int) $row['awaiting_request'], 'warn') : '0' ?></td>
                    <td><?= (int) $row['scheduled'] ?></td><td><?= (int) $row['proposal_passed'] ?></td><td><?= (int) $row['final_passed'] ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </section>
<?php endif; ?>
<?php
crad_page_end();
