<?php
/*
|--------------------------------------------------------------------------
| EXPORT DATASETS (PDF / spreadsheet) – CRADRevised.pdf 5.4
|--------------------------------------------------------------------------
| Each dataset declares who may export it and how to build its rows.
| Rows always follow the same record-level scope as the screen
| (own / assigned / department), and the page's filters.
*/

require_once __DIR__ . '/ai_analytics.php';
require_once __DIR__ . '/funding.php';
require_once __DIR__ . '/repository.php';
require_once __DIR__ . '/defense.php';

function crad_filter(array $filters, string $key, int $max = 150): string
{
    $value = $filters[$key] ?? '';

    return is_string($value) ? mb_substr(trim($value), 0, $max) : '';
}

function crad_filter_int(array $filters, string $key): int
{
    $value = filter_var($filters[$key] ?? null, FILTER_VALIDATE_INT);

    return $value ? (int) $value : 0;
}

function crad_filter_date(array $filters, string $key): string
{
    $value = crad_filter($filters, $key, 10);

    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
}

function crad_fetch_all(string $sql, array $params = []): array
{
    global $pdo;
    $statement = $pdo->prepare($sql);
    $statement->execute($params);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function crad_where(array $where): string
{
    return $where ? ' WHERE ' . implode(' AND ', $where) : '';
}

/** Filters shared by the analytics reports (year, term, program, department). */
function crad_analytics_filters(array $f): array
{
    return array_filter([
        'year' => preg_match('/^\d{4}-\d{4}$/', crad_filter($f, 'year', 9)) ? crad_filter($f, 'year', 9) : '',
        'term' => crad_filter_int($f, 'term'),
        'program' => crad_filter_int($f, 'program'),
        'department' => crad_filter_int($f, 'department'),
    ]);
}

function crad_analytics_meta(array $filters): array
{
    $meta = ['Scope' => crad_user_unit_label() ?: 'School-wide (your access)'];
    if (!empty($filters['year'])) $meta['Academic year'] = $filters['year'];
    if (!empty($filters['term'])) $meta['Term'] = crad_terms()[$filters['term']]['label'] ?? '';
    if (!empty($filters['program'])) $meta['Program'] = crad_programs(false)[$filters['program']]['code'] ?? '';
    if (!empty($filters['department'])) $meta['Department'] = crad_departments(false)[$filters['department']]['name'] ?? '';

    return $meta;
}

function crad_export_datasets(): array
{
    $analyticsPerms = ['analytics.view'];

    return [

        /* ---------------- MODULE 1 ---------------- */
        'proposals' => [
            'title' => 'Research Proposals Report',
            'perms' => ['research.view_all', 'research.view_own', 'research.view_assigned', 'research.create'],
            'build' => function (array $f): array {
                [$scope, $params] = crad_research_scope('p');
                $where = [$scope];
                $meta = [];
                if (($q = crad_filter($f, 'q')) !== '') {
                    $where[] = '(p.project_title LIKE ? OR p.reference_no LIKE ? OR p.principal_investigator LIKE ? OR p.keywords LIKE ?)';
                    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
                    $meta['Search'] = $q;
                }
                if (in_array($status = crad_filter($f, 'status'), crad_proposal_statuses(), true)) {
                    $where[] = 'p.status = ?';
                    $params[] = $status;
                    $meta['Status'] = $status;
                }
                foreach (['program' => 'p.program_id', 'term' => 'p.academic_term_id'] as $key => $column) {
                    if ($value = crad_filter_int($f, $key)) {
                        $where[] = "$column = ?";
                        $params[] = $value;
                    }
                }
                if (($category = crad_filter($f, 'category')) !== '') {
                    $where[] = 'p.category = ?';
                    $params[] = $category;
                    $meta['Category'] = $category;
                }
                $projects = crad_fetch_all(
                    "SELECT p.*, ap.code AS program_code, CONCAT(t.academic_year, ' ', t.semester) AS term_label, adv.name AS adviser_name
                     FROM research_proposal_submissions p LEFT JOIN academic_programs ap ON ap.id = p.program_id
                     LEFT JOIN academic_terms t ON t.id = p.academic_term_id
                     LEFT JOIN research_proposal_advisers rpa ON rpa.proposal_id = p.id LEFT JOIN advisers adv ON adv.id = rpa.adviser_id"
                    . crad_where($where) . ' ORDER BY p.reference_no IS NULL, p.reference_no', $params);
                $tracking = crad_ai_track_many($projects);
                $risk = crad_filter($f, 'risk');
                $rows = [];
                foreach ($projects as $p) {
                    $ai = $tracking[(int) $p['id']] ?? ['progress' => 0, 'risk' => '', 'flags' => []];
                    if ($risk !== '' && $ai['risk'] !== $risk) {
                        continue;
                    }
                    $rows[] = [$p['reference_no'] ?: 'Draft', $p['project_title'], $p['principal_investigator'], $p['research_team'], $p['category'], $p['program_code'], $p['term_label'],
                        $p['status'], $p['adviser_name'] ?: 'Not assigned', crad_date($p['submitted_at']), $ai['progress'] . '%', $ai['risk'], count($ai['flags'])];
                }
                if ($risk !== '') $meta['AI assessment'] = $risk;

                return [
                    'headers' => ['Reference', 'Title', 'Leader', 'Group', 'Category', 'Program', 'Term', 'Status', 'Adviser', 'Submitted', 'Progress (AI)', 'AI assessment', 'Flags'],
                    'rows' => $rows,
                    'meta' => $meta,
                    'summary' => ['Projects' => count($rows)] + array_count_values(array_column($rows, 7)),
                ];
            },
        ],

        /* ---------------- MODULE 2 ---------------- */
        'assignments' => [
            'title' => 'Adviser and Panel Assignments',
            'perms' => ['assignments.view', 'assignments.view_own', 'assignments.view_assigned'],
            'build' => function (array $f): array {
                [$scope, $params] = crad_research_scope('p');
                $rows = crad_fetch_all(
                    "SELECT p.reference_no, p.project_title, p.principal_investigator, ap.code, p.status, adv.name AS adviser,
                            (SELECT GROUP_CONCAT(CONCAT(a2.name, ' (', rpp.panel_role, ')') ORDER BY rpp.panel_role, a2.name SEPARATOR '; ')
                               FROM research_proposal_panelists rpp JOIN advisers a2 ON a2.id = rpp.adviser_id WHERE rpp.proposal_id = p.id) AS panel,
                            DATE_FORMAT(rpa.assigned_at, '%Y-%m-%d') AS assigned
                     FROM research_proposal_submissions p LEFT JOIN academic_programs ap ON ap.id = p.program_id
                     LEFT JOIN research_proposal_advisers rpa ON rpa.proposal_id = p.id LEFT JOIN advisers adv ON adv.id = rpa.adviser_id
                     WHERE $scope AND p.status <> 'Draft' ORDER BY p.reference_no", $params);
                $filter = crad_filter($f, 'filter');
                if ($filter === 'unassigned') {
                    $rows = array_values(array_filter($rows, static fn($r) => !$r['adviser'] && $r['status'] !== 'Completed'));
                } elseif ($filter === 'nopanel') {
                    $rows = array_values(array_filter($rows, static fn($r) => !$r['panel'] && in_array($r['status'], ['Approved', 'Under Review'], true)));
                }

                return [
                    'headers' => ['Reference', 'Research', 'Leader', 'Program', 'Status', 'Adviser', 'Panel', 'Adviser assigned'],
                    'rows' => array_map('array_values', $rows),
                    'meta' => $filter ? ['Show' => $filter === 'unassigned' ? 'Without adviser' : 'Without panel'] : [],
                    'summary' => ['Projects' => count($rows), 'Without adviser' => count(array_filter($rows, static fn($r) => !$r['adviser']))],
                ];
            },
        ],
        'advisers' => [
            'title' => 'Adviser and Panelist Profiles',
            'perms' => ['assignments.view', 'advisers.manage'],
            'build' => function (array $f): array {
                $loads = crad_adviser_workloads();
                $rows = [];
                foreach (crad_fetch_all('SELECT a.*, d.name AS dept FROM advisers a LEFT JOIN departments d ON d.id = a.department_id ORDER BY a.status, a.name') as $a) {
                    $l = $loads[(int) $a['id']] ?? [];
                    $rows[] = [$a['name'], $a['dept'] ?: $a['department'], $a['academic_program'], $a['expertise'], $a['specialization'], $a['years_experience'],
                        $a['availability_status'], ($l['advisees'] ?? 0) . '/' . $a['max_advisees'], ($l['panels'] ?? 0) . '/' . $a['max_panels'], $a['status']];
                }

                return ['headers' => ['Name', 'Department', 'Program', 'Expertise', 'Specialization', 'Years', 'Availability', 'Advisees', 'Panels', 'Status'], 'rows' => $rows];
            },
        ],
        'workload' => [
            'title' => 'Adviser and Panel Workload Report',
            'perms' => ['assignments.view', 'analytics.view'],
            'build' => function (array $f): array {
                $data = crad_analytics_data(crad_analytics_filters($f));
                $rows = [];
                foreach ($data['workload'] as $a) {
                    $rows[] = [$a['name'], $a['department'], $a['advisees'], $a['max_advisees'], (int) round($a['advisees'] / max(1, $a['max_advisees']) * 100) . '%',
                        $a['panels'], $a['max_panels'], $a['defenses'], $a['completed_advised'], $a['availability_status']];
                }
                $loads = array_column($rows, 2);

                return [
                    'headers' => ['Adviser', 'Department', 'Advisees', 'Max advisees', 'Advising capacity used', 'Panels', 'Max panels', 'Upcoming defenses', 'Completed advised', 'Availability'],
                    'rows' => $rows,
                    'meta' => crad_analytics_meta(crad_analytics_filters($f)),
                    'summary' => $loads ? ['Advisers' => count($rows), 'Total advisees' => array_sum($loads), 'Highest load' => max($loads), 'Lowest load' => min($loads)] : [],
                ];
            },
        ],

        /* ---------------- MODULE 3 ---------------- */
        'funding_opportunities' => [
            'title' => 'Funding Opportunities',
            'perms' => ['grants.view'],
            'build' => function (array $f): array {
                $rows = crad_fetch_all(
                    "SELECT title, sponsor, max_amount, total_budget, open_date, deadline, status, IF(is_sample, 'Sample data', '') FROM funding_opportunities"
                    . (can('grants.manage') ? '' : " WHERE status <> 'Archived'") . ' ORDER BY deadline');

                return ['headers' => ['Funding program', 'Sponsor', 'Max per request (PHP)', 'Total budget (PHP)', 'Opens', 'Deadline', 'Status', 'Note'], 'rows' => array_map('array_values', $rows)];
            },
        ],
        'funding' => [
            'title' => 'Funding Requests Report',
            'perms' => ['grants.view'],
            'build' => fn(array $f): array => crad_export_funding($f),
        ],
        'report_funding' => [
            'title' => 'Funding Report',
            'perms' => ['analytics.view', 'grants.manage', 'grants.decide'],
            'build' => fn(array $f): array => crad_export_funding($f, true),
        ],

        /* ---------------- MODULE 4 ---------------- */
        'documents' => [
            'title' => 'Research Document Repository',
            'perms' => ['documents.view'],
            'build' => function (array $f): array {
                [$scope, $params] = crad_repository_scope('r');
                $where = [$scope, crad_filter($f, 'archived') === '1' ? "r.status = 'Archived'" : "r.status = 'Active'"];
                if (($q = crad_filter($f, 'q')) !== '') {
                    $where[] = '(r.title LIKE ? OR r.authors LIKE ? OR r.abstract LIKE ? OR r.keywords LIKE ?)';
                    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
                }
                foreach (['category' => 'r.category', 'access' => 'r.access_level'] as $key => $column) {
                    if (($value = crad_filter($f, $key)) !== '') {
                        $where[] = "$column = ?";
                        $params[] = $value;
                    }
                }
                foreach (['program' => 'r.program_id', 'term' => 'r.academic_term_id'] as $key => $column) {
                    if ($value = crad_filter_int($f, $key)) {
                        $where[] = "$column = ?";
                        $params[] = $value;
                    }
                }
                $rows = crad_fetch_all(
                    "SELECT r.title, r.category, r.authors, p.reference_no, ap.code, r.access_level, r.status,
                            (SELECT MAX(version_no) FROM repository_document_versions v WHERE v.document_id = r.id) AS versions, DATE_FORMAT(r.updated_at, '%Y-%m-%d') AS updated
                     FROM repository_documents r LEFT JOIN research_proposal_submissions p ON p.id = r.proposal_id LEFT JOIN academic_programs ap ON ap.id = r.program_id"
                    . crad_where($where) . ' ORDER BY r.updated_at DESC', $params);

                return ['headers' => ['Title', 'Category', 'Authors', 'Research', 'Program', 'Access', 'Status', 'Latest version', 'Updated'], 'rows' => array_map('array_values', $rows)];
            },
        ],
        'completed' => [
            'title' => 'Completed Research',
            'perms' => ['documents.view'],
            'build' => function (array $f): array {
                [$scope, $params] = crad_research_scope('p');
                $rows = crad_fetch_all(
                    "SELECT p.reference_no, p.project_title, p.research_team, ap.code, CONCAT(t.academic_year, ' ', t.semester), adv.name, p.completion_date,
                            (SELECT COUNT(*) FROM publications pub WHERE pub.proposal_id = p.id), IF(p.archived_at IS NULL, 'Active', 'Archived')
                     FROM research_proposal_submissions p LEFT JOIN academic_programs ap ON ap.id = p.program_id LEFT JOIN academic_terms t ON t.id = p.academic_term_id
                     LEFT JOIN research_proposal_advisers rpa ON rpa.proposal_id = p.id LEFT JOIN advisers adv ON adv.id = rpa.adviser_id
                     WHERE $scope AND p.status = 'Completed' ORDER BY p.completion_date DESC", $params);

                return ['headers' => ['Reference', 'Research', 'Authors', 'Program', 'Term', 'Adviser', 'Completed', 'Publications', 'Record'], 'rows' => array_map('array_values', $rows)];
            },
        ],
        'publications' => [
            'title' => 'Publication Report',
            'perms' => ['documents.view'],
            'build' => function (array $f): array {
                $status = crad_filter($f, 'status');
                $rows = crad_fetch_all(
                    "SELECT pub.title, pub.authors, pub.venue_type, pub.venue_name, pub.publication_date, pub.status, pub.doi_or_link, p.reference_no, ap.code
                     FROM publications pub LEFT JOIN research_proposal_submissions p ON p.id = pub.proposal_id LEFT JOIN academic_programs ap ON ap.id = p.program_id
                     WHERE (? = '' OR pub.status = ?) ORDER BY pub.publication_date DESC", [$status, $status]);

                return [
                    'headers' => ['Title', 'Authors', 'Type', 'Journal / conference', 'Date', 'Status', 'DOI / link', 'Research', 'Program'],
                    'rows' => array_map('array_values', $rows),
                    'meta' => $status ? ['Status' => $status] : [],
                    'summary' => array_count_values(array_column($rows, 'status')),
                ];
            },
        ],

        /* ---------------- MODULE 5 REPORTS ---------------- */
        'report_status' => [
            'title' => 'Research Status and Progress Report',
            'perms' => $analyticsPerms,
            'build' => function (array $f): array {
                $filters = crad_analytics_filters($f);
                $data = crad_analytics_data($filters);
                $milestones = [];
                foreach (crad_fetch_all('SELECT proposal_id, SUM(completed_at IS NOT NULL) AS done, COUNT(*) AS total FROM research_milestones GROUP BY proposal_id') as $m) {
                    $milestones[(int) $m['proposal_id']] = $m['done'] . '/' . $m['total'];
                }
                $adviserNames = crad_db()->query('SELECT id, name FROM advisers')->fetchAll(PDO::FETCH_KEY_PAIR);
                $rows = [];
                foreach ($data['projects'] as $p) {
                    $ai = $data['tracking'][(int) $p['id']] ?? ['progress' => 0, 'risk' => '', 'flags' => []];
                    $rows[] = [$p['reference_no'], $p['project_title'], $p['program_code'], $p['department_name'], $p['term_label'], $p['status'],
                        $milestones[(int) $p['id']] ?? '—', $ai['progress'] . '%', $ai['risk'], $adviserNames[$p['adviser_id']] ?? 'Not assigned', crad_date($p['last_activity_at'])];
                }

                return [
                    'headers' => ['Reference', 'Research', 'Program', 'Department', 'Term', 'Status', 'Milestones done', 'Progress (AI)', 'AI assessment', 'Adviser', 'Last activity'],
                    'rows' => $rows,
                    'meta' => crad_analytics_meta($filters),
                    'summary' => ['Total' => $data['total'], 'Active' => $data['active'], 'Pending decision' => $data['pending'], 'Completed' => $data['completed'], 'Delayed' => $data['delayed'], 'At risk' => $data['at_risk']],
                ];
            },
        ],
        'report_program' => [
            'title' => 'Program and Department Report',
            'perms' => $analyticsPerms,
            'build' => function (array $f): array {
                $filters = crad_analytics_filters($f);
                $data = crad_analytics_data($filters);
                $rows = [];
                foreach (['by_department' => 'Department', 'by_program' => 'Program', 'by_term' => 'Academic term'] as $key => $label) {
                    foreach ($data[$key] as $r) {
                        $rows[] = [$label, $r['name'], $r['total'], $r['active'], $r['for_revision'], $r['approved'], $r['completed'], $r['delayed'],
                            ($r['total'] ? (int) round($r['completed'] / $r['total'] * 100) : 0) . '%'];
                    }
                }

                return [
                    'headers' => ['Grouping', 'Name', 'Total', 'Active', 'For revision', 'Approved', 'Completed', 'Delayed', 'Completion'],
                    'rows' => $rows,
                    'meta' => crad_analytics_meta($filters),
                ];
            },
        ],
        'report_delays' => [
            'title' => 'Delayed and Pending Activity Report',
            'perms' => $analyticsPerms,
            'build' => function (array $f): array {
                $filters = crad_analytics_filters($f);
                $data = crad_analytics_data($filters);
                $rows = [];
                foreach ($data['projects'] as $p) {
                    foreach ($data['tracking'][(int) $p['id']]['flags'] ?? [] as $flag) {
                        $rows[] = [ucfirst($flag['level']), $p['reference_no'], $p['project_title'], $p['program_code'], $flag['title'], $flag['detail']];
                    }
                }
                $order = ['Critical' => 0, 'Warning' => 1, 'Info' => 2];
                usort($rows, static fn($a, $b) => ($order[$a[0]] ?? 3) <=> ($order[$b[0]] ?? 3));

                return [
                    'headers' => ['Level', 'Reference', 'Research', 'Program', 'Flag', 'Details'],
                    'rows' => $rows,
                    'meta' => crad_analytics_meta($filters) + ['Source' => 'AI-based document tracking (validate before official use)'],
                    'summary' => array_count_values(array_column($rows, 0)),
                ];
            },
        ],
        'report_ai' => [
            'title' => 'AI-Based Research Analytics',
            'perms' => $analyticsPerms,
            'build' => function (array $f): array {
                $filters = crad_analytics_filters($f);
                $ai = crad_ai_research_insights(crad_analytics_data($filters));
                $rows = [['Summary', 'Analytical summary', $ai['summary']]];
                foreach ($ai['insights'] as $insight) {
                    $rows[] = [ucfirst($insight['level']), $insight['title'], $insight['detail']];
                }

                return [
                    'headers' => ['Level', 'Insight', 'Details'],
                    'rows' => $rows,
                    'meta' => crad_analytics_meta($filters) + ['Note' => 'Generated from recorded data; review before official use'],
                ];
            },
        ],

        /* ---------------- MODULE 6 ---------------- */
        'defense' => [
            'title' => 'Research Defense Schedule',
            'perms' => ['defense.view_all', 'defense.view_own', 'defense.view_assigned'],
            'build' => function (array $f): array {
                [$scope, $params] = crad_defense_scope('ds');
                $where = [$scope];
                $status = crad_filter($f, 'status');
                if ($status === 'upcoming') {
                    $where[] = "ds.status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled') AND ds.defense_date >= CURDATE()";
                } elseif ($status === 'overdue') {
                    $where[] = "ds.status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled') AND ds.defense_date < CURDATE()";
                } elseif ($status === 'noresult') {
                    $where[] = "ds.status = 'Completed' AND r.id IS NULL";
                } elseif ($status !== '') {
                    $where[] = 'ds.status = ?';
                    $params[] = $status;
                }
                if (in_array($type = crad_filter($f, 'type'), ['Proposal', 'Final'], true)) {
                    $where[] = 'ds.defense_type = ?';
                    $params[] = $type;
                }
                $rows = crad_fetch_all(
                    "SELECT ds.defense_date, CONCAT(TIME_FORMAT(ds.start_time, '%h:%i %p'), ' - ', TIME_FORMAT(ds.end_time, '%h:%i %p')), p.reference_no, ds.research_title,
                            ds.researcher_name, ds.defense_type, ds.defense_room, ds.adviser_name,
                            (SELECT GROUP_CONCAT(CONCAT(dp.panelist_name, ' (', dp.panelist_role, ', ', dp.availability_status, ')') SEPARATOR '; ') FROM defense_panelists dp WHERE dp.defense_id = ds.id),
                            ds.status, r.outcome
                     FROM defense_schedules ds LEFT JOIN research_proposal_submissions p ON p.id = ds.proposal_id LEFT JOIN defense_results r ON r.defense_id = ds.id"
                    . crad_where($where) . ' ORDER BY ds.defense_date, ds.start_time', $params);

                return [
                    'headers' => ['Date', 'Time', 'Reference', 'Research', 'Group', 'Type', 'Venue', 'Adviser', 'Participants', 'Status', 'Result'],
                    'rows' => array_map('array_values', $rows),
                    'summary' => array_count_values(array_column(array_map('array_values', $rows), 9)),
                ];
            },
        ],

        /* ---------------- SUPPORTING SERVICES ---------------- */
        'users' => [
            'title' => 'User Accounts Report',
            'perms' => ['users.manage'],
            'build' => function (array $f): array {
                $where = [];
                $params = [];
                $meta = [];
                foreach (['role' => 'Role', 'status' => 'Status'] as $key => $label) {
                    if (($value = crad_filter($f, $key)) !== '') {
                        $where[] = "u.$key = ?";
                        $params[] = $value;
                        $meta[$label] = $value;
                    }
                }
                if (($q = crad_filter($f, 'q')) !== '') {
                    $where[] = '(u.username LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR u.student_id LIKE ?)';
                    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
                    $meta['Search'] = $q;
                }
                $rows = crad_fetch_all(
                    "SELECT u.username, u.full_name, u.email, u.role, d.name, ap.code, u.status, u.student_id,
                            DATE_FORMAT(u.last_login_at, '%Y-%m-%d %H:%i') AS last_login, DATE_FORMAT(u.created_at, '%Y-%m-%d') AS created
                     FROM users u LEFT JOIN departments d ON d.id = u.department_id LEFT JOIN academic_programs ap ON ap.id = u.program_id"
                    . crad_where($where) . " ORDER BY FIELD(u.role,'Super Admin','Admin','Coordinator','Staff','Academic Staff','Panelist','Student'), u.full_name",
                    $params);

                return [
                    'headers' => ['Username', 'Full Name', 'Email', 'User Role', 'Department', 'Program', 'Status', 'Student ID', 'Last Login', 'Created'],
                    'rows' => array_map('array_values', $rows),
                    'meta' => $meta,
                    'summary' => array_count_values(array_column($rows, 'role')),
                ];
            },
        ],
        'audit' => [
            'title' => 'System Audit Log',
            'perms' => ['audit.view'],
            'build' => function (array $f): array {
                [$where, $params, $meta] = crad_audit_filters($f);
                $rows = crad_fetch_all(
                    "SELECT DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s') AS created, username, role, action, module, details, ip_address
                     FROM audit_logs" . crad_where($where) . ' ORDER BY id DESC LIMIT 10000', $params);

                return [
                    'headers' => ['Date / Time', 'User', 'User Role', 'Action', 'Module', 'Details', 'IP Address'],
                    'rows' => array_map('array_values', $rows),
                    'meta' => $meta,
                ];
            },
        ],
        'dashboard' => [
            'title' => 'CRAD Dashboard Summary',
            'perms' => ['dashboard.view'],
            'build' => function (array $f): array {
                $rows = [];
                if (can('analytics.view')) {
                    $data = crad_analytics_data();
                    $ai = crad_ai_research_insights($data);
                    foreach ([
                        'Research projects' => $data['total'], 'Active' => $data['active'], 'Pending decision' => $data['pending'],
                        'Completed' => $data['completed'], 'Delayed (AI)' => $data['delayed'], 'At risk (AI)' => $data['at_risk'],
                        'Approval rate' => $data['approval_rate'] === null ? '—' : $data['approval_rate'] . '%',
                        'Average days to first decision' => $data['avg_review_days'] ?? '—',
                        'Open revisions' => (int) $data['revisions']['open'], 'Overdue revisions' => (int) $data['revisions']['overdue'],
                        'Upcoming defenses' => (int) $data['defenses']['upcoming'], 'Funding approved (PHP)' => number_format((float) $data['funding']['approved_amount'], 2),
                        'Published outputs' => (int) ($data['publications']['Published'] ?? 0),
                    ] as $label => $value) {
                        $rows[] = ['Indicator', $label, (string) $value, ''];
                    }
                    $rows[] = ['AI summary', 'Analytical summary', '', $ai['summary']];
                    foreach ($ai['insights'] as $insight) {
                        $rows[] = ['AI insight (' . $insight['level'] . ')', $insight['title'], '', $insight['detail']];
                    }
                } else {
                    [$scope, $params] = crad_research_scope('p');
                    $projects = crad_fetch_all("SELECT p.* FROM research_proposal_submissions p WHERE $scope", $params);
                    $tracking = crad_ai_track_many($projects);
                    foreach ($projects as $p) {
                        $ai = $tracking[(int) $p['id']];
                        $rows[] = ['Research', ($p['reference_no'] ?: 'Draft') . ' – ' . $p['project_title'], $p['status'] . ' · ' . $ai['progress'] . '%', $ai['summary']];
                    }
                }

                return ['headers' => ['Section', 'Item', 'Value', 'Notes'], 'rows' => $rows, 'meta' => ['As of' => date('F j, Y g:i A')]];
            },
        ],
    ];
}

/** Funding requests in the user's funding scope (optionally limited by the analytics filters). */
function crad_export_funding(array $f, bool $analytics = false): array
{
    [$scope, $params] = crad_funding_scope('fa', 'p');
    $where = ['(' . $scope . ")", "(fa.status <> 'Draft' OR fa.applicant_id = " . (int) $_SESSION['user_id'] . ')'];
    $meta = [];
    if (in_array($status = crad_filter($f, 'status'), crad_funding_statuses(), true)) {
        $where[] = 'fa.status = ?';
        $params[] = $status;
        $meta['Status'] = $status;
    }
    if ($opportunity = crad_filter_int($f, 'opportunity')) {
        $where[] = 'fa.opportunity_id = ?';
        $params[] = $opportunity;
    }
    if ($analytics) {
        $filters = crad_analytics_filters($f);
        foreach (['term' => 'p.academic_term_id', 'program' => 'p.program_id', 'department' => 'p.department_id'] as $key => $column) {
            if (!empty($filters[$key])) {
                $where[] = "$column = ?";
                $params[] = $filters[$key];
            }
        }
        $meta += crad_analytics_meta($filters);
    }
    $rows = crad_fetch_all(
        "SELECT fa.reference_no, fo.title, fo.sponsor, p.reference_no AS project, p.project_title, ap.code, fa.requested_amount, fa.approved_amount, fa.status,
                DATE_FORMAT(fa.submitted_at, '%Y-%m-%d'), DATE_FORMAT(fa.decided_at, '%Y-%m-%d'), fa.decision_remarks
         FROM funding_applications fa JOIN funding_opportunities fo ON fo.id = fa.opportunity_id
         JOIN research_proposal_submissions p ON p.id = fa.proposal_id LEFT JOIN academic_programs ap ON ap.id = p.program_id"
        . crad_where($where) . ' ORDER BY fa.reference_no', $params);
    $approved = array_sum(array_map(static fn($r) => $r['status'] === 'Approved' ? (float) $r['approved_amount'] : 0, $rows));

    return [
        'headers' => ['Reference', 'Funding program', 'Sponsor', 'Research', 'Title', 'Program', 'Requested (PHP)', 'Approved (PHP)', 'Status', 'Submitted', 'Decided', 'Remarks'],
        'rows' => array_map('array_values', $rows),
        'meta' => $meta + ['Note' => 'Records only – fund release and accounting are handled by the finance office'],
        'summary' => ['Requests' => count($rows), 'Total requested (PHP)' => number_format(array_sum(array_column($rows, 'requested_amount')), 2), 'Total approved (PHP)' => number_format($approved, 2)]
            + array_count_values(array_column($rows, 'status')),
    ];
}

function crad_audit_filters(array $f): array
{
    $where = [];
    $params = [];
    $meta = [];
    if (($q = crad_filter($f, 'q')) !== '') {
        $where[] = '(username LIKE ? OR details LIKE ? OR ip_address LIKE ?)';
        array_push($params, "%$q%", "%$q%", "%$q%");
        $meta['Search'] = $q;
    }
    foreach (['action' => 'Action', 'module' => 'Module', 'role' => 'User role'] as $key => $label) {
        if (($value = crad_filter($f, $key)) !== '') {
            if (str_ends_with($value, '.*')) {
                $where[] = "$key LIKE ?";
                $params[] = substr($value, 0, -1) . '%';
            } else {
                $where[] = "$key = ?";
                $params[] = $value;
            }
            $meta[$label] = $value;
        }
    }
    if (($from = crad_filter_date($f, 'start_date')) !== '') {
        $where[] = 'created_at >= ?';
        $params[] = $from . ' 00:00:00';
    }
    if (($to = crad_filter_date($f, 'end_date')) !== '') {
        $where[] = 'created_at <= ?';
        $params[] = $to . ' 23:59:59';
    }
    if ($from || $to) {
        $meta['Period'] = ($from ?: 'start') . ' to ' . ($to ?: 'today');
    }

    return [$where, $params, $meta];
}
