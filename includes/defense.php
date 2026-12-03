<?php
/*
|--------------------------------------------------------------------------
| MODULE 6 helpers – Research Defense Scheduling System (PDF 6.1 – 6.5)
|--------------------------------------------------------------------------
| Requests and eligibility, schedules and participants, venue and schedule
| conflicts, results, panel comments and forwarding of revisions to Module 1.
| No automatic schedule optimization (scope limitation).
*/

const CRAD_DEFENSE_ACTIVE = ['Pending', 'Scheduled', 'Confirmed', 'Rescheduled'];
const CRAD_PASSED_OUTCOMES = ['Passed', 'Passed with Minor Revisions', 'Passed with Major Revisions'];

/** WHERE condition for defense schedules the current user may see. */
function crad_defense_scope(string $ds = 'ds'): array
{
    $user = crad_current_user();
    $userId = (int) ($user['id'] ?? 0);
    $parts = [];
    $params = [];
    if (can('defense.view_all')) {
        [$unitSql, $unitParams] = crad_unit_condition('dp_scope');
        $parts[] = $unitSql === '1=1'
            ? '1=1'
            : "($ds.proposal_id IS NULL OR $ds.proposal_id IN (SELECT dp_scope.id FROM research_proposal_submissions dp_scope WHERE $unitSql))";
        $params = array_merge($params, $unitParams);
    }
    if (can('defense.view_own')) {
        [$ownSql, $ownParams] = crad_own_research_sql();
        $parts[] = "($ds.proposal_id IN ($ownSql) OR ($ds.proposal_id IS NULL AND ($ds.user_id = ? OR $ds.researcher_name = ?)))";
        $params = array_merge($params, $ownParams, [$userId, (string) ($user['full_name'] ?? '')]);
    }
    if (can('defense.view_assigned')) {
        $adviserIds = crad_int_list(crad_user_adviser_ids());
        [$assignedSql, $assignedParams] = crad_assigned_research_sql();
        $parts[] = "($ds.id IN (SELECT defense_id FROM defense_panelists WHERE user_id = ? OR adviser_id IN ($adviserIds)) OR $ds.proposal_id IN ($assignedSql))";
        $params = array_merge($params, [$userId], $assignedParams);
    }

    return $parts ? ['(' . implode(' OR ', $parts) . ')', $params] : ['0=1', []];
}

function crad_defense_access(int $defenseId): ?array
{
    [$scopeSql, $scopeParams] = crad_defense_scope('ds');
    $statement = crad_db()->prepare(
        "SELECT ds.*, v.name AS venue_name, v.venue_type, p.reference_no, p.project_title, p.status AS project_status, p.department_id,
                u.full_name AS scheduled_by_name, r.outcome, r.score, r.summary AS result_summary, r.revision_deadline, r.recorded_at AS result_recorded_at,
                ru.full_name AS result_recorded_by
         FROM defense_schedules ds
         LEFT JOIN defense_venues v ON v.id = ds.venue_id
         LEFT JOIN research_proposal_submissions p ON p.id = ds.proposal_id
         LEFT JOIN users u ON u.id = ds.scheduled_by
         LEFT JOIN defense_results r ON r.defense_id = ds.id
         LEFT JOIN users ru ON ru.id = r.recorded_by
         WHERE ds.id = ? AND $scopeSql"
    );
    $statement->execute(array_merge([$defenseId], $scopeParams));
    $defense = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$defense) {
        return null;
    }
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $adviserIds = crad_user_adviser_ids();
    $participant = crad_db()->prepare('SELECT id FROM defense_panelists WHERE defense_id = ? AND (user_id = ? OR adviser_id IN (' . crad_int_list($adviserIds) . ')) LIMIT 1');
    $participant->execute([$defenseId, $userId]);
    $participantId = (int) $participant->fetchColumn();
    $active = in_array($defense['status'], CRAD_DEFENSE_ACTIVE, true);
    $defense['participant_id'] = $participantId;
    $defense['can'] = [
        'manage' => can('defense.manage') && $active,
        'decide' => can('defense.decide') && in_array($defense['status'], array_merge(CRAD_DEFENSE_ACTIVE, ['Completed']), true),
        'comment' => can('defense.comment') && ($participantId > 0 || can('defense.decide')) && $defense['status'] !== 'Cancelled',
        'respond' => $participantId > 0 && $active,
    ];

    return $defense;
}

function crad_defense_participants(int $defenseId): array
{
    $statement = crad_db()->prepare(
        "SELECT dp.*, a.availability_status AS profile_availability FROM defense_panelists dp LEFT JOIN advisers a ON a.id = dp.adviser_id
         WHERE dp.defense_id = ? ORDER BY FIELD(dp.panelist_role, 'Panel Chair', 'Adviser', 'Panel Member', 'External Panelist'), dp.panelist_name"
    );
    $statement->execute([$defenseId]);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function crad_defense_history(int $defenseId, string $type, ?string $details = null, ?string $reason = null): void
{
    $actor = crad_actor();
    crad_db()->prepare(
        'INSERT INTO defense_schedule_history (defense_id, change_type, details, reason, changed_by, changed_by_name) VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([$defenseId, $type, $details, $reason, $actor['id'], $actor['name']]);
}

/**
 * Eligibility of a project for a defense (PDF 6.1). Each check: [label, passed, blocking].
 */
function crad_defense_eligibility(int $proposalId, string $type): array
{
    $pdo = crad_db();
    $project = $pdo->prepare('SELECT p.*, rpa.adviser_id FROM research_proposal_submissions p LEFT JOIN research_proposal_advisers rpa ON rpa.proposal_id = p.id WHERE p.id = ?');
    $project->execute([$proposalId]);
    $p = $project->fetch(PDO::FETCH_ASSOC);
    if (!$p) {
        return [['The research record exists', false, true]];
    }
    $checks = [];
    $checks[] = ['Proposal approved by CRAD', in_array($p['status'], ['Approved'], true), true];
    $checks[] = ['Research adviser assigned', (bool) $p['adviser_id'], true];
    $panel = $pdo->prepare('SELECT COUNT(*) FROM research_proposal_panelists WHERE proposal_id = ?');
    $panel->execute([$proposalId]);
    $checks[] = ['Panel members assigned', (int) $panel->fetchColumn() > 0, false];

    if ($type === 'Proposal') {
        $summary = crad_checklist_summary(crad_proposal_checklist($proposalId, 'Proposal'));
        $checks[] = ['Required proposal documents complete' . ($summary['missing'] ? ' (missing: ' . implode(', ', $summary['missing']) . ')' : ''), !$summary['missing'], true];
        $passed = $pdo->prepare("SELECT COUNT(*) FROM defense_schedules ds JOIN defense_results r ON r.defense_id = ds.id WHERE ds.proposal_id = ? AND ds.defense_type = 'Proposal' AND r.outcome IN ('Passed', 'Passed with Minor Revisions', 'Passed with Major Revisions')");
        $passed->execute([$proposalId]);
        $checks[] = ['Proposal defense not yet passed', (int) $passed->fetchColumn() === 0, true];
    } else {
        $passed = $pdo->prepare("SELECT COUNT(*) FROM defense_schedules ds JOIN defense_results r ON r.defense_id = ds.id WHERE ds.proposal_id = ? AND ds.defense_type = 'Proposal' AND r.outcome IN ('Passed', 'Passed with Minor Revisions', 'Passed with Major Revisions')");
        $passed->execute([$proposalId]);
        $checks[] = ['Proposal defense passed', (int) $passed->fetchColumn() > 0, true];
        $summary = crad_checklist_summary(crad_proposal_checklist($proposalId, 'Final'));
        $checks[] = ['Required final documents complete' . ($summary['missing'] ? ' (missing: ' . implode(', ', $summary['missing']) . ')' : ''), !$summary['missing'], true];
    }
    $openRevisions = $pdo->prepare("SELECT COUNT(*) FROM proposal_revisions WHERE proposal_id = ? AND status = 'Open'");
    $openRevisions->execute([$proposalId]);
    $checks[] = ['No open revision requests', (int) $openRevisions->fetchColumn() === 0, false];
    $active = $pdo->prepare("SELECT COUNT(*) FROM defense_schedules WHERE proposal_id = ? AND defense_type = ? AND status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled')");
    $active->execute([$proposalId, $type]);
    $pending = $pdo->prepare("SELECT COUNT(*) FROM defense_requests WHERE proposal_id = ? AND defense_type = ? AND status IN ('Submitted', 'Under Evaluation', 'Approved')");
    $pending->execute([$proposalId, $type]);
    $checks[] = ['No other active ' . strtolower($type) . ' defense request or schedule', (int) $active->fetchColumn() === 0 && (int) $pending->fetchColumn() === 0, true];

    return $checks;
}

function crad_eligibility_blockers(array $checks): array
{
    return array_values(array_map(static fn($c) => $c[0], array_filter($checks, static fn($c) => $c[2] && !$c[1])));
}

/**
 * Venue and participant conflicts for a proposed slot (PDF 6.2, 6.3).
 * @return array{venue: string[], people: string[]}
 */
function crad_defense_conflicts(string $date, string $start, string $end, ?int $venueId, array $adviserIds, int $ignoreDefenseId = 0): array
{
    $pdo = crad_db();
    $venue = [];
    if ($venueId) {
        $venueType = $pdo->prepare('SELECT venue_type FROM defense_venues WHERE id = ?');
        $venueType->execute([$venueId]);
        if ($venueType->fetchColumn() === 'Room') {
            $clash = $pdo->prepare(
                "SELECT research_title, start_time, end_time FROM defense_schedules
                 WHERE venue_id = ? AND defense_date = ? AND id <> ? AND status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled')
                   AND start_time < ? AND end_time > ?"
            );
            $clash->execute([$venueId, $date, $ignoreDefenseId, $end, $start]);
            foreach ($clash->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $venue[] = 'The venue is booked ' . date('g:i A', strtotime($row['start_time'])) . '–' . date('g:i A', strtotime($row['end_time'])) . ' for "' . $row['research_title'] . '".';
            }
        }
    }
    $people = [];
    $adviserIds = array_values(array_filter(array_map('intval', $adviserIds)));
    if ($adviserIds) {
        $ids = crad_int_list($adviserIds);
        $busy = $pdo->prepare(
            "SELECT dp.panelist_name, ds.research_title, ds.start_time, ds.end_time FROM defense_panelists dp JOIN defense_schedules ds ON ds.id = dp.defense_id
             WHERE dp.adviser_id IN ($ids) AND ds.defense_date = ? AND ds.id <> ? AND ds.status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled')
               AND ds.start_time < ? AND ds.end_time > ?"
        );
        $busy->execute([$date, $ignoreDefenseId, $end, $start]);
        foreach ($busy->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $people[] = $row['panelist_name'] . ' has another defense at the same time ("' . $row['research_title'] . '").';
        }
        $away = $pdo->prepare("SELECT a.name, u.reason FROM adviser_unavailability u JOIN advisers a ON a.id = u.adviser_id WHERE u.adviser_id IN ($ids) AND ? BETWEEN u.date_from AND u.date_to");
        $away->execute([$date]);
        foreach ($away->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $people[] = $row['name'] . ' is unavailable on this date' . ($row['reason'] ? ' (' . $row['reason'] . ')' : '') . '.';
        }
        $status = $pdo->query("SELECT name, availability_status FROM advisers WHERE id IN ($ids) AND availability_status IN ('On Leave', 'Unavailable')");
        foreach ($status->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $people[] = $row['name'] . ' is marked "' . $row['availability_status'] . '".';
        }
    }

    return ['venue' => $venue, 'people' => $people];
}

/** Participants proposed from the project's assignment (adviser + panel). */
function crad_project_participants(int $proposalId): array
{
    $pdo = crad_db();
    $rows = [];
    $adviser = $pdo->prepare('SELECT a.id, a.name, a.email, a.user_id FROM research_proposal_advisers rpa JOIN advisers a ON a.id = rpa.adviser_id WHERE rpa.proposal_id = ?');
    $adviser->execute([$proposalId]);
    foreach ($adviser->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $rows[(int) $row['id']] = $row + ['role' => 'Adviser'];
    }
    foreach (crad_proposal_panel($proposalId) as $row) {
        $rows[(int) $row['id']] = $row + ['role' => $row['panel_role'] === 'Chairperson' ? 'Panel Chair' : 'Panel Member'];
    }

    return $rows;
}

/** Users to notify about a defense: participants with accounts + research group + adviser. */
function crad_defense_audience(int $defenseId, ?int $proposalId): array
{
    $statement = crad_db()->prepare(
        'SELECT COALESCE(dp.user_id, a.user_id) FROM defense_panelists dp LEFT JOIN advisers a ON a.id = dp.adviser_id WHERE dp.defense_id = ?'
    );
    $statement->execute([$defenseId]);
    $ids = array_filter(array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN)));
    if ($proposalId) {
        $ids = array_merge($ids, crad_proposal_audience($proposalId, ['group', 'adviser']));
    }

    return array_values(array_unique($ids));
}
