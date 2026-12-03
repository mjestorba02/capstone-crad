<?php
/*
|--------------------------------------------------------------------------
| MODULE 5 data + AI CAPABILITY 3 – AI-BASED RESEARCH ANALYTICS & REPORTING
|--------------------------------------------------------------------------
| CRADRevised.pdf, Module 5 and section 6:
| - Analyze available research records and performance data
| - Identify research patterns and trends across programs or academic periods
| - Generate analytical summaries based on recorded information
| - Identify possible research delays and workload imbalances
| - Provide data-based insights to support authorized personnel
|
| Every figure comes from recorded data in the user's scope. Results must be
| reviewed and interpreted by authorized personnel before official use.
*/

require_once __DIR__ . '/ai_tracking.php';
require_once __DIR__ . '/ai_recommend.php';

/** Collects all analytics for the current user's scope and filters (term, program, department). */
function crad_analytics_data(array $filters = []): array
{
    $pdo = crad_db();
    [$scopeSql, $scopeParams] = crad_research_scope('p');
    $where = [$scopeSql, "p.status <> 'Draft'"];
    $params = $scopeParams;
    foreach (['term' => 'p.academic_term_id', 'program' => 'p.program_id', 'department' => 'p.department_id'] as $key => $column) {
        if (!empty($filters[$key])) {
            $where[] = "$column = ?";
            $params[] = (int) $filters[$key];
        }
    }
    if (!empty($filters['year'])) {
        $where[] = 'p.academic_term_id IN (SELECT id FROM academic_terms WHERE academic_year = ?)';
        $params[] = (string) $filters['year'];
    }
    $statement = $pdo->prepare(
        "SELECT p.id, p.reference_no, p.project_title, p.status, p.category, p.program_id, p.department_id, p.academic_term_id,
                p.created_at, p.submitted_at, p.approved_at, p.completed_at, p.completion_date, p.last_activity_at, p.archived_at,
                COALESCE(ap.code, 'No program') AS program_code, COALESCE(ap.name, 'No program') AS program_name,
                COALESCE(d.name, 'No department') AS department_name,
                COALESCE(CONCAT(t.academic_year, ' · ', t.semester), 'No term') AS term_label, t.start_date AS term_start, t.academic_year,
                rpa.adviser_id
         FROM research_proposal_submissions p
         LEFT JOIN academic_programs ap ON ap.id = p.program_id
         LEFT JOIN departments d ON d.id = p.department_id
         LEFT JOIN academic_terms t ON t.id = p.academic_term_id
         LEFT JOIN research_proposal_advisers rpa ON rpa.proposal_id = p.id
         WHERE " . implode(' AND ', $where)
    );
    $statement->execute($params);
    $projects = $statement->fetchAll(PDO::FETCH_ASSOC);
    $ids = crad_int_list(array_column($projects, 'id'));
    $tracking = crad_ai_track_many($projects);

    $activeStatuses = ['Submitted', 'Under Review', 'For Revision', 'Resubmitted', 'Approved'];
    $pendingStatuses = ['Submitted', 'Under Review', 'Resubmitted'];
    $data = [
        'filters' => $filters,
        'projects' => $projects,
        'tracking' => $tracking,
        'total' => count($projects),
        'by_status' => array_count_values(array_column($projects, 'status')),
        'active' => 0, 'pending' => 0, 'completed' => 0, 'delayed' => 0, 'at_risk' => 0,
    ];
    foreach ($projects as $project) {
        $data['active'] += in_array($project['status'], $activeStatuses, true) ? 1 : 0;
        $data['pending'] += in_array($project['status'], $pendingStatuses, true) ? 1 : 0;
        $data['completed'] += $project['status'] === 'Completed' ? 1 : 0;
        $risk = $tracking[(int) $project['id']]['risk'] ?? '';
        $data['delayed'] += $risk === 'Delayed' ? 1 : 0;
        $data['at_risk'] += $risk === 'At risk' ? 1 : 0;
    }

    // Delay causes (from AI tracking flags).
    $causes = [];
    foreach ($tracking as $analysis) {
        foreach ($analysis['flags'] as $flag) {
            if (in_array($flag['level'], ['critical', 'warning'], true)) {
                $causes[$flag['code']] = ($causes[$flag['code']] ?? 0) + 1;
            }
        }
    }
    arsort($causes);
    $data['delay_causes'] = $causes;

    // Monthly trend for the last 12 months.
    $months = [];
    for ($i = 11; $i >= 0; $i--) {
        $key = date('Y-m', strtotime("first day of -$i month"));
        $months[$key] = ['label' => date('M Y', strtotime($key . '-01')), 'submitted' => 0, 'approved' => 0, 'completed' => 0];
    }
    foreach ($projects as $project) {
        foreach (['submitted' => 'submitted_at', 'approved' => 'approved_at', 'completed' => 'completed_at'] as $key => $column) {
            $month = $project[$column] ? substr($project[$column], 0, 7) : null;
            if ($month && isset($months[$month])) {
                $months[$month][$key]++;
            }
        }
    }
    $data['months'] = $months;

    // Processing times (from status history).
    $durations = ['review' => [], 'approval' => [], 'completion' => []];
    $returns = [];
    $projectsById = array_column($projects, null, 'id');
    if ($projects) {
        foreach ($pdo->query(
            "SELECT h.proposal_id, MIN(CASE WHEN h.to_status IN ('Approved', 'For Revision') AND h.from_status <> h.to_status THEN h.changed_at END) AS first_decision,
                    SUM(h.to_status = 'For Revision' AND h.from_status <> 'For Revision') AS returns
             FROM proposal_status_history h WHERE h.proposal_id IN ($ids) GROUP BY h.proposal_id"
        ) as $row) {
            $returns[(int) $row['proposal_id']] = (int) $row['returns'];
            $project = $projectsById[$row['proposal_id']] ?? null;
            if ($project && $project['submitted_at'] && $row['first_decision']) {
                $durations['review'][] = max(0, crad_days_between($project['submitted_at'], $row['first_decision']));
            }
        }
    }
    foreach ($projects as $project) {
        if ($project['submitted_at'] && $project['approved_at']) {
            $durations['approval'][] = max(0, crad_days_between($project['submitted_at'], $project['approved_at']));
        }
        if ($project['approved_at'] && $project['completed_at']) {
            $durations['completion'][] = max(0, crad_days_between($project['approved_at'], $project['completed_at']));
        }
    }
    $avg = static fn(array $values) => $values ? round(array_sum($values) / count($values), 1) : null;
    $data['avg_review_days'] = $avg($durations['review']);
    $data['avg_approval_days'] = $avg($durations['approval']);
    $data['avg_completion_days'] = $avg($durations['completion']);
    $data['returns'] = $returns;

    // Approval rate among decided projects.
    $decided = array_filter($projects, static fn($p) => $p['approved_at'] || in_array($p['status'], ['For Revision', 'Resubmitted'], true));
    $approved = array_filter($projects, static fn($p) => in_array($p['status'], ['Approved', 'Completed'], true));
    $data['approval_rate'] = $decided ? (int) round(count($approved) / count($decided) * 100) : null;

    // Grouped monitoring (program, department, term).
    $group = static function (string $key, string $label) use ($projects, $tracking, $activeStatuses) {
        $rows = [];
        foreach ($projects as $project) {
            $name = $project[$label];
            $rows[$name] ??= ['name' => $name, 'sort' => $project[$key] ?? '', 'total' => 0, 'active' => 0, 'approved' => 0, 'completed' => 0, 'delayed' => 0, 'for_revision' => 0, 'submitted' => 0];
            $rows[$name]['total']++;
            $rows[$name]['submitted'] += $project['submitted_at'] ? 1 : 0;
            $rows[$name]['active'] += in_array($project['status'], $activeStatuses, true) ? 1 : 0;
            $rows[$name]['approved'] += in_array($project['status'], ['Approved', 'Completed'], true) ? 1 : 0;
            $rows[$name]['completed'] += $project['status'] === 'Completed' ? 1 : 0;
            $rows[$name]['for_revision'] += $project['status'] === 'For Revision' ? 1 : 0;
            $rows[$name]['delayed'] += ($tracking[(int) $project['id']]['risk'] ?? '') === 'Delayed' ? 1 : 0;
        }
        return array_values($rows);
    };
    $data['by_program'] = $group('program_code', 'program_code');
    $data['by_department'] = $group('department_name', 'department_name');
    $data['by_term'] = $group('term_start', 'term_label');
    usort($data['by_term'], static fn($a, $b) => strcmp((string) $a['sort'], (string) $b['sort']));

    // Milestones.
    $data['milestones'] = $projects ? $pdo->query(
        "SELECT milestone_key, label, sort_order, SUM(completed_at IS NOT NULL) AS done,
                SUM(completed_at IS NULL AND due_date < CURDATE()) AS overdue,
                SUM(completed_at IS NULL AND (due_date IS NULL OR due_date >= CURDATE())) AS pending
         FROM research_milestones WHERE proposal_id IN ($ids) GROUP BY milestone_key, label, sort_order ORDER BY sort_order"
    )->fetchAll(PDO::FETCH_ASSOC) : [];

    // Revisions.
    $data['revisions'] = $projects ? $pdo->query(
        "SELECT COUNT(*) AS total, SUM(status = 'Open') AS open, SUM(status = 'Open' AND deadline < CURDATE()) AS overdue,
                SUM(status = 'Submitted') AS awaiting, SUM(status = 'Accepted') AS accepted, SUM(source = 'Defense') AS from_defense,
                AVG(CASE WHEN submitted_at IS NOT NULL THEN DATEDIFF(submitted_at, requested_at) END) AS avg_days
         FROM proposal_revisions WHERE proposal_id IN ($ids) AND status <> 'Cancelled'"
    )->fetch(PDO::FETCH_ASSOC) : ['total' => 0, 'open' => 0, 'overdue' => 0, 'awaiting' => 0, 'accepted' => 0, 'from_defense' => 0, 'avg_days' => null];

    // Adviser and panel workload (limited to the user's department when one is assigned).
    $unit = crad_user_unit();
    $adviserSql = "SELECT a.id, a.name, a.max_advisees, a.max_panels, a.availability_status, COALESCE(d.name, a.department, '—') AS department
                   FROM advisers a LEFT JOIN departments d ON d.id = a.department_id WHERE a.status = 'Active'";
    $adviserParams = [];
    if ($unit['department_id']) {
        $adviserSql .= ' AND (a.department_id IS NULL OR a.department_id = ?)';
        $adviserParams[] = $unit['department_id'];
    }
    $advisers = $pdo->prepare($adviserSql . ' ORDER BY a.name');
    $advisers->execute($adviserParams);
    $loads = crad_adviser_workloads();
    $workload = [];
    foreach ($advisers->fetchAll(PDO::FETCH_ASSOC) as $adviser) {
        $load = $loads[(int) $adviser['id']] ?? [];
        $workload[] = $adviser + [
            'advisees' => (int) ($load['advisees'] ?? 0), 'panels' => (int) ($load['panels'] ?? 0),
            'defenses' => (int) ($load['defenses'] ?? 0), 'completed_advised' => (int) ($load['completed'] ?? 0),
        ];
    }
    $data['workload'] = $workload;

    // Funding and publications (linked to projects in scope).
    $data['funding'] = $projects ? $pdo->query(
        "SELECT COUNT(*) AS requests, SUM(status = 'Approved') AS approved, SUM(status = 'Not Approved') AS not_approved,
                SUM(status IN ('Submitted', 'Under Review', 'For Compliance')) AS pending,
                COALESCE(SUM(requested_amount), 0) AS requested, COALESCE(SUM(IF(status = 'Approved', approved_amount, 0)), 0) AS approved_amount
         FROM funding_applications WHERE proposal_id IN ($ids) AND status <> 'Draft'"
    )->fetch(PDO::FETCH_ASSOC) : ['requests' => 0, 'approved' => 0, 'not_approved' => 0, 'pending' => 0, 'requested' => 0, 'approved_amount' => 0];
    $data['publications'] = $projects ? $pdo->query(
        "SELECT pub.status, COUNT(*) AS total FROM publications pub WHERE pub.proposal_id IN ($ids) GROUP BY pub.status"
    )->fetchAll(PDO::FETCH_KEY_PAIR) : [];
    $data['publications_by_program'] = $projects ? $pdo->query(
        "SELECT COALESCE(ap.code, 'No program') AS program, COUNT(*) AS total FROM publications pub
         JOIN research_proposal_submissions p ON p.id = pub.proposal_id LEFT JOIN academic_programs ap ON ap.id = p.program_id
         WHERE pub.proposal_id IN ($ids) AND pub.status = 'Published' GROUP BY program"
    )->fetchAll(PDO::FETCH_KEY_PAIR) : [];

    // Defenses.
    $data['defenses'] = $projects ? $pdo->query(
        "SELECT COUNT(*) AS total, SUM(ds.status = 'Completed') AS completed,
                SUM(ds.status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled') AND ds.defense_date >= CURDATE()) AS upcoming,
                SUM(r.outcome IN ('Passed', 'Passed with Minor Revisions', 'Passed with Major Revisions')) AS passed,
                SUM(r.outcome = 'Re-defense Required') AS redefense, SUM(ds.status = 'Completed' AND r.id IS NULL) AS no_result
         FROM defense_schedules ds LEFT JOIN defense_results r ON r.defense_id = ds.id WHERE ds.proposal_id IN ($ids)"
    )->fetch(PDO::FETCH_ASSOC) : ['total' => 0, 'completed' => 0, 'upcoming' => 0, 'passed' => 0, 'redefense' => 0, 'no_result' => 0];

    return $data;
}

/** Plain-language labels for tracking flag codes. */
function crad_delay_cause_label(string $code): string
{
    return [
        'missing' => 'missing required documents', 'returned' => 'requirements returned for revision',
        'revision_overdue' => 'overdue revisions', 'revision_due' => 'revisions due soon', 'revision_without_version' => 'revisions without a new document version',
        'revision_waiting' => 'submitted revisions waiting for acceptance', 'review_delay' => 'slow review decisions', 'review_overdue' => 'overdue reviews',
        'no_adviser' => 'no adviser assigned', 'milestone_overdue' => 'overdue milestones', 'defense_no_result' => 'defenses without recorded results',
    ][$code] ?? str_replace('_', ' ', $code);
}

/**
 * AI-based analytical insights: patterns, trends, delays and workload imbalances.
 * @return array{summary: string, insights: array}
 */
function crad_ai_research_insights(array $data): array
{
    $insights = [];
    $add = static function (string $level, string $title, string $detail, string $recommendation = '', ?string $url = null, string $action = 'Open') use (&$insights) {
        $insights[] = ['level' => $level, 'title' => $title, 'detail' => $detail . ($recommendation !== '' ? ' Suggested action: ' . $recommendation : ''), 'url' => $url, 'action' => $action];
    };
    $reviewTarget = crad_setting_int('review_days', 14);

    if ($data['total'] === 0) {
        return ['summary' => 'There are no submitted research records for the selected scope and filters yet, so no analysis can be generated.', 'insights' => []];
    }

    // 1. Submission trend (last 3 months vs the 3 before) and a simple forecast.
    $months = array_values($data['months']);
    $recent = array_sum(array_column(array_slice($months, -3), 'submitted'));
    $previous = array_sum(array_column(array_slice($months, -6, 3), 'submitted'));
    if ($recent + $previous > 0) {
        if ($previous === 0) {
            $add('info', 'Submissions started recently', $recent . ' submission(s) in the last 3 months and none in the 3 months before.', 'Prepare reviewer capacity for the new submission period.', 'research_proposals.php');
        } else {
            $change = (int) round(($recent - $previous) / $previous * 100);
            $add(abs($change) >= 30 ? 'warning' : 'info', 'Submissions ' . ($change >= 0 ? 'up' : 'down') . ' ' . abs($change) . '% over the last 3 months',
                $recent . ' submission(s) in the last 3 months vs ' . $previous . ' in the previous 3 months.',
                $change >= 30 ? 'Assign more reviewers and advisers ahead of the next deadlines.' : '', 'research_proposals.php');
        }
        $last3 = array_column(array_slice($months, -3), 'submitted');
        $forecast = round(($last3[0] * 1 + $last3[1] * 2 + $last3[2] * 3) / 6, 1);
        $add('info', 'Next month forecast: about ' . $forecast . ' submission(s)', 'Weighted average of the last three months (' . implode(', ', $last3) . ').', 'Use this to plan review assignments.');
    }

    // 2. Delays and their most common causes.
    if ($data['delayed'] > 0 || $data['at_risk'] > 0) {
        $active = max(1, $data['active']);
        $share = (int) round($data['delayed'] / $active * 100);
        $topCauses = array_slice($data['delay_causes'], 0, 3, true);
        $causeText = $topCauses ? implode(', ', array_map(static fn($code, $count) => crad_delay_cause_label($code) . ' (' . $count . ')', array_keys($topCauses), $topCauses)) : 'no single cause';
        $add($share >= 25 ? 'critical' : 'warning', $data['delayed'] . ' delayed and ' . $data['at_risk'] . ' at-risk project(s)',
            $share . '% of active projects are delayed. Most common causes: ' . $causeText . '.',
            'Follow up the delayed projects first; the AI document tracking list shows each item.', 'research_proposals.php?tab=tracking', 'Open tracking');
    } else {
        $add('success', 'No delayed research activity detected', 'All active projects in scope are on track based on recorded deadlines.');
    }

    // 3. Program comparison: delays and approval patterns.
    $programs = array_filter($data['by_program'], static fn($row) => $row['active'] >= 2);
    if (count($programs) >= 2) {
        $overallRate = $data['delayed'] / max(1, $data['active']);
        foreach ($programs as $row) {
            $rate = $row['delayed'] / max(1, $row['active']);
            if ($row['delayed'] >= 2 && $rate >= max(0.34, $overallRate * 1.5)) {
                $add('warning', $row['name'] . ' has a higher delay rate', $row['delayed'] . ' of ' . $row['active'] . ' active projects (' . (int) round($rate * 100) . '%) are delayed vs ' . (int) round($overallRate * 100) . '% overall.',
                    'Check the program\'s milestone deadlines and adviser availability.', 'research_analytics.php?tab=programs');
            }
        }
        $withRevision = array_filter($data['by_program'], static fn($row) => $row['for_revision'] >= 2);
        foreach ($withRevision as $row) {
            $add('info', $row['name'] . ': ' . $row['for_revision'] . ' proposals returned for revision', 'Revision requests are concentrated in this program.', 'Consider a proposal-writing orientation for the program.');
        }
    }

    // 4. Review processing time.
    if ($data['avg_review_days'] !== null) {
        $late = $data['avg_review_days'] > $reviewTarget;
        $add($late ? 'warning' : 'success', 'Average time to first decision: ' . $data['avg_review_days'] . ' days',
            'Target: ' . $reviewTarget . ' days.' . ($data['avg_approval_days'] !== null ? ' Average submission-to-approval: ' . $data['avg_approval_days'] . ' days.' : ''),
            $late ? 'Assign reviewers earlier and follow up overdue reviews.' : '', 'research_proposals.php?status=Under+Review');
    }

    // 5. Revision cycles.
    $multi = array_filter($data['returns'], static fn($count) => $count >= 2);
    if ($multi) {
        $add('info', count($multi) . ' project(s) returned for revision two or more times', 'Repeated revision cycles lengthen processing time.', 'Hold a consultation with the group and adviser to clarify reviewer expectations.');
    }
    if ((int) $data['revisions']['overdue'] > 0) {
        $add('critical', (int) $data['revisions']['overdue'] . ' revision request(s) past their deadline', 'Open revisions with deadlines that have passed.', 'Remind the groups or extend deadlines with remarks.', 'research_proposals.php?tab=tracking', 'Open tracking');
    }

    // 6. Workload imbalance among advisers.
    $loads = array_column($data['workload'], 'advisees');
    if (count($loads) >= 3 && array_sum($loads) > 0) {
        $mean = array_sum($loads) / count($loads);
        $variance = array_sum(array_map(static fn($v) => ($v - $mean) ** 2, $loads)) / count($loads);
        $cv = $mean > 0 ? sqrt($variance) / $mean : 0;
        $over = array_filter($data['workload'], static fn($a) => $a['advisees'] >= $a['max_advisees'] || $a['panels'] >= $a['max_panels']);
        $idle = array_filter($data['workload'], static fn($a) => $a['advisees'] === 0 && $a['availability_status'] === 'Available');
        if ($cv >= 0.6 || $over) {
            $add($over ? 'warning' : 'info', 'Adviser workload is unevenly distributed',
                'Advisees per adviser range from ' . min($loads) . ' to ' . max($loads) . ' (variation ' . round($cv, 2) . ').'
                . ($over ? ' At or over capacity: ' . implode(', ', array_column($over, 'name')) . '.' : '')
                . ($idle ? ' Available with no advisees: ' . implode(', ', array_slice(array_column($idle, 'name'), 0, 5)) . '.' : ''),
                'Use the AI adviser recommendation with the "Balance workload" focus for new assignments.', 'adviser_panel_assignment.php?tab=workload', 'Open workload');
        } else {
            $add('success', 'Adviser workload is balanced', 'Advisees per adviser range from ' . min($loads) . ' to ' . max($loads) . '.');
        }
    }
    $unassigned = count(array_filter($data['projects'], static fn($p) => !$p['adviser_id'] && in_array($p['status'], ['Submitted', 'Under Review', 'Resubmitted', 'Approved'], true)));
    if ($unassigned) {
        $add('warning', $unassigned . ' active project(s) without an adviser', 'Projects under review or approved still have no adviser recorded.', 'Assign advisers in Module 2.', 'adviser_panel_assignment.php?tab=assignments&filter=unassigned', 'Assign advisers');
    }

    // 7. Academic period comparison.
    $terms = array_values(array_filter($data['by_term'], static fn($t) => $t['name'] !== 'No term'));
    if (count($terms) >= 2) {
        [$prev, $curr] = array_slice($terms, -2);
        $add('info', 'Term comparison: ' . $curr['name'] . ' vs ' . $prev['name'],
            $curr['total'] . ' vs ' . $prev['total'] . ' projects; ' . $curr['completed'] . ' vs ' . $prev['completed'] . ' completed; ' . $curr['delayed'] . ' vs ' . $prev['delayed'] . ' delayed.');
    }

    // 8. Funding and publication output.
    $funding = $data['funding'];
    $decided = (int) $funding['approved'] + (int) $funding['not_approved'];
    if ((int) $funding['requests'] > 0) {
        $add('info', 'Funding: ' . (int) $funding['approved'] . ' approved of ' . (int) $funding['requests'] . ' request(s)',
            ($decided ? 'Approval rate ' . (int) round($funding['approved'] / $decided * 100) . '%. ' : '') . crad_money((float) $funding['approved_amount']) . ' approved of ' . crad_money((float) $funding['requested']) . ' requested.'
            . ((int) $funding['pending'] ? ' ' . (int) $funding['pending'] . ' request(s) still pending.' : ''), '', 'research_grants.php?tab=reports', 'Funding reports');
    }
    $published = (int) ($data['publications']['Published'] ?? 0);
    if ($data['completed'] > 0) {
        $rate = (int) round($published / $data['completed'] * 100);
        $add($rate < 30 ? 'info' : 'success', 'Publication output: ' . $published . ' published from ' . $data['completed'] . ' completed project(s)',
            'Publication rate ' . $rate . '%.' . ($data['publications_by_program'] ? ' By program: ' . implode(', ', array_map(static fn($k, $v) => $k . ' ' . $v, array_keys($data['publications_by_program']), $data['publications_by_program'])) . '.' : ''),
            $rate < 30 ? 'Encourage completed groups to submit to journals or conferences.' : '', 'documentation_publication.php?tab=publications', 'Publications');
    }

    // 9. Defense outcomes.
    $defenses = $data['defenses'];
    if ((int) $defenses['no_result'] > 0) {
        $add('warning', (int) $defenses['no_result'] . ' completed defense(s) without a recorded result', 'Outcomes are needed to forward revisions and update milestones.', 'Record the results in Module 6.', 'defense_scheduling.php?tab=schedules', 'Open defenses');
    }
    if ((int) $defenses['redefense'] > 0) {
        $add('info', (int) $defenses['redefense'] . ' re-defense(s) required', 'Groups that must defend again.', 'Schedule follow-up consultations with their advisers.');
    }

    $order = ['critical' => 0, 'warning' => 1, 'info' => 2, 'success' => 3];
    usort($insights, static fn($a, $b) => ($order[$a['level']] ?? 4) <=> ($order[$b['level']] ?? 4));

    // Analytical summary.
    $topCause = $data['delay_causes'] ? crad_delay_cause_label((string) array_key_first($data['delay_causes'])) : null;
    $summary = sprintf(
        'In the selected scope there are %d research project(s): %d active, %d pending a review decision and %d completed. %s %s %d project(s) are delayed and %d are at risk%s. %s',
        $data['total'], $data['active'], $data['pending'], $data['completed'],
        $data['approval_rate'] !== null ? 'The approval rate of decided proposals is ' . $data['approval_rate'] . '%.' : '',
        $data['avg_review_days'] !== null ? 'The first review decision takes ' . $data['avg_review_days'] . ' days on average (target ' . $reviewTarget . ').' : '',
        $data['delayed'], $data['at_risk'], $topCause ? ', most often because of ' . $topCause : '',
        (int) $data['funding']['approved'] ? (int) $data['funding']['approved'] . ' funding request(s) were approved (' . crad_money((float) $data['funding']['approved_amount']) . ').' : ''
    );

    return ['summary' => trim(preg_replace('/\s+/', ' ', $summary)), 'insights' => $insights];
}
