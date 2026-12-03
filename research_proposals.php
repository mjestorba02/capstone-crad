<?php
/*
| MODULE 1 – Research Proposal Submission & Tracking
| List, research registry, AI document tracking portfolio, milestones and registration.
| Project details and the workflow are in research_project.php.
*/
require_once 'db.php';
require_once 'includes/layout.php';
require_once 'includes/ai_tracking.php';

$user = crad_current_user();
$userId = (int) $user['id'];
$canCreate = can('research.create') || can('research.manage');
$canRegistry = can('research.view_all');
$programs = crad_programs();
$terms = crad_terms();
$activeTerm = crad_active_term();
$categories = crad_categories();

/* ---------- Registration (POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'register_project') {
    crad_require_post_token('research_proposals.php?tab=new');
    if (!$canCreate) {
        crad_forbidden('Your account cannot register research projects.');
    }
    $title = crad_post_str('project_title', 255);
    $category = crad_post_str('category', 100);
    $programId = crad_post_int('program_id');
    $termId = crad_post_int('academic_term_id');
    $abstract = crad_post_str('abstract', 10000);
    $objectives = crad_post_str('objectives', 5000);
    $keywords = crad_post_str('keywords', 500);
    $leaderAccountId = can('research.manage') ? crad_post_int('owner_user_id') : 0;
    $members = [];
    foreach ((array) ($_POST['members'] ?? []) as $member) {
        if (is_array($member) && trim((string) ($member['name'] ?? '')) !== '') {
            $members[] = [
                'name' => mb_substr(trim((string) $member['name']), 0, 150),
                'student_no' => mb_substr(trim((string) ($member['student_no'] ?? '')), 0, 50),
                'email' => mb_substr(trim((string) ($member['email'] ?? '')), 0, 150),
                'role' => ($member['role'] ?? '') === 'Leader' ? 'Leader' : 'Member',
            ];
        }
    }

    $errors = [];
    if ($title === '') $errors[] = 'Enter the research title.';
    if (!in_array($category, $categories, true)) $errors[] = 'Choose a research category.';
    if (!isset($programs[$programId])) $errors[] = 'Choose the academic program.';
    if (!isset($terms[$termId])) $errors[] = 'Choose the academic year and semester.';
    if ($abstract === '') $errors[] = 'Enter the abstract.';
    if ($objectives === '') $errors[] = 'Enter the research objectives.';
    if (!$members) $errors[] = 'Add at least one group member.';
    foreach ($members as $member) {
        if ($member['email'] !== '' && !filter_var($member['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Check the email address of ' . $member['name'] . '.';
        }
    }

    $ownerId = $userId;
    if ($leaderAccountId > 0) {
        $owner = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'Student' AND status = 'Active'");
        $owner->execute([$leaderAccountId]);
        if (!$owner->fetchColumn()) {
            $errors[] = 'The selected group leader account is not an active student.';
        } else {
            $ownerId = $leaderAccountId;
        }
    }

    if ($errors) {
        $_SESSION['register_old'] = $_POST;
        foreach ($errors as $error) {
            crad_flash('error', $error);
        }
        crad_redirect('research_proposals.php?tab=new');
    }

    $leader = null;
    foreach ($members as $member) {
        if ($member['role'] === 'Leader') {
            $leader = $member['name'];
            break;
        }
    }
    $leader = $leader ?? $members[0]['name'];

    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            "INSERT INTO research_proposal_submissions
                (user_id, project_title, principal_investigator, category, department_id, program_id, academic_term_id,
                 abstract, objectives, keywords, status, created_at, last_activity_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Draft', NOW(), NOW())"
        )->execute([
            $ownerId, $title, $leader, $category, $programs[$programId]['department_id'], $programId, $termId,
            $abstract, $objectives, $keywords !== '' ? $keywords : null,
        ]);
        $projectId = (int) $pdo->lastInsertId();
        crad_save_members($projectId, $members);
        crad_record_history($projectId, null, 'Draft', 'Research project registered');
        crad_ensure_milestones($projectId);
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        error_log('Project registration failed: ' . $exception->getMessage());
        crad_flash('error', 'The research project could not be saved. Please try again.');
        crad_redirect('research_proposals.php?tab=new');
    }
    unset($_SESSION['register_old']);
    crad_audit('research.register', 'proposals', 'Registered project #' . $projectId . ': ' . $title);
    crad_flash('success', 'Research project registered as a draft. Upload the required documents, then submit it for review.');
    crad_redirect('research_project.php?id=' . $projectId . '&tab=documents');
}

/* ---------- Tabs ---------- */
$tabs = ['list' => can('research.view_all') ? 'Research projects' : 'My research'];
if ($canRegistry) {
    $tabs['registry'] = 'Research registry';
}
$tabs['tracking'] = 'AI document tracking';
$tabs['milestones'] = 'Milestones & periods';
if ($canCreate) {
    $tabs['new'] = '+ Register research';
}
$tab = crad_active_tab($tabs, 'list');

/* ---------- Scoped projects ---------- */
[$scopeSql, $scopeParams] = crad_research_scope('p');
$filters = [
    'q' => crad_get_str('q', 120),
    'status' => crad_get_str('status', 30),
    'program' => crad_get_int('program'),
    'term' => crad_get_int('term'),
    'category' => crad_get_str('category', 100),
    'risk' => crad_get_str('risk', 20),
];
$where = [$scopeSql];
$params = $scopeParams;
if ($filters['q'] !== '') {
    $where[] = '(p.project_title LIKE ? OR p.reference_no LIKE ? OR p.principal_investigator LIKE ? OR p.keywords LIKE ? OR p.research_team LIKE ?)';
    $like = '%' . $filters['q'] . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if (in_array($filters['status'], crad_proposal_statuses(), true)) {
    $where[] = 'p.status = ?';
    $params[] = $filters['status'];
}
if ($filters['program'] > 0) {
    $where[] = 'p.program_id = ?';
    $params[] = $filters['program'];
}
if ($filters['term'] > 0) {
    $where[] = 'p.academic_term_id = ?';
    $params[] = $filters['term'];
}
if ($filters['category'] !== '') {
    $where[] = 'p.category = ?';
    $params[] = $filters['category'];
}
$statement = $pdo->prepare(
    "SELECT p.id, p.reference_no, p.project_title, p.principal_investigator, p.category, p.status, p.program_id,
            p.department_id, p.academic_term_id, p.submitted_at, p.completed_at, p.last_activity_at, p.created_at, p.user_id,
            ap.code AS program_code, ap.name AS program_name, d.name AS department_name,
            CONCAT(t.academic_year, ' · ', t.semester) AS term_label, t.academic_year, t.semester,
            adv.name AS adviser_name
     FROM research_proposal_submissions p
     LEFT JOIN academic_programs ap ON ap.id = p.program_id
     LEFT JOIN departments d ON d.id = p.department_id
     LEFT JOIN academic_terms t ON t.id = p.academic_term_id
     LEFT JOIN research_proposal_advisers rpa ON rpa.proposal_id = p.id
     LEFT JOIN advisers adv ON adv.id = rpa.adviser_id
     WHERE " . implode(' AND ', $where) . '
     ORDER BY COALESCE(p.last_activity_at, p.created_at) DESC, p.id DESC
     LIMIT 1000'
);
$statement->execute($params);
$projects = $statement->fetchAll(PDO::FETCH_ASSOC);
$tracking = crad_ai_track_many($projects);
if (in_array($filters['risk'], ['On track', 'At risk', 'Delayed', 'Completed'], true)) {
    $projects = array_values(array_filter($projects, static fn($p) => ($tracking[(int) $p['id']]['risk'] ?? '') === $filters['risk']));
}

// Counts for the stat cards (whole scope, not the filters).
$countStatement = $pdo->prepare("SELECT p.status, COUNT(*) FROM research_proposal_submissions p WHERE $scopeSql GROUP BY p.status");
$countStatement->execute($scopeParams);
$statusCounts = $countStatement->fetchAll(PDO::FETCH_KEY_PAIR);
$scopeTotal = array_sum($statusCounts);
$riskCounts = array_count_values(array_map(static fn($t) => $t['risk'], $tracking));

$subtitle = 'Registration, submission, review, revision, approval and completion of research proposals.';
if (crad_user_unit_label() !== '' && can('research.view_all')) {
    $subtitle .= ' Showing records of ' . crad_user_unit_label() . '.';
}

crad_page_start('Research Proposals');
echo crad_module_header('proposals', $subtitle,
    ($canCreate ? '<a class="crad-btn" href="research_proposals.php?tab=new">+ Register research</a>' : '')
);
?>
<div class="crad-stats">
    <?= crad_stat('Total projects', $scopeTotal, can('research.view_all') ? 'In your scope' : 'Your group\'s records', '?tab=list') ?>
    <?= crad_stat('Waiting for review', (int) ($statusCounts['Submitted'] ?? 0) + (int) ($statusCounts['Resubmitted'] ?? 0), 'Submitted or resubmitted', '?tab=list&status=Submitted', 'info') ?>
    <?= crad_stat('Under review', (int) ($statusCounts['Under Review'] ?? 0), 'Reviewers assigned', '?tab=list&status=Under+Review', 'info') ?>
    <?= crad_stat('For revision', (int) ($statusCounts['For Revision'] ?? 0), 'Returned to the group', '?tab=list&status=For+Revision', 'warn') ?>
    <?= crad_stat('Approved', (int) ($statusCounts['Approved'] ?? 0), 'Ongoing research', '?tab=list&status=Approved', 'good') ?>
    <?= crad_stat('Completed', (int) ($statusCounts['Completed'] ?? 0), 'Registered as completed', '?tab=list&status=Completed', 'good') ?>
    <?= crad_stat('Delayed (AI)', (int) ($riskCounts['Delayed'] ?? 0), 'Overdue deadlines', '?tab=tracking', ($riskCounts['Delayed'] ?? 0) ? 'bad' : 'good') ?>
</div>

<?= crad_tabs($tabs, $tab) ?>

<?php if ($tab === 'list'): ?>
    <section class="crad-card">
        <div class="crad-card-head">
            <div>
                <h2><?= e($tabs['list']) ?></h2>
                <p><?= count($projects) ?> record(s) match the filters. Progress and risk are estimated by AI document tracking.</p>
            </div>
            <?= crad_export_buttons('proposals', array_filter($filters), 'Export') ?>
        </div>
        <form method="get" class="crad-filters">
            <input type="hidden" name="tab" value="list">
            <label class="crad-field">Search
                <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Title, reference no., member, keyword">
            </label>
            <label class="crad-field">Status
                <select name="status"><?= crad_options(crad_proposal_statuses(), $filters['status'], false, 'All statuses') ?></select>
            </label>
            <label class="crad-field">Program
                <select name="program"><?= crad_options(array_map(static fn($p) => $p['code'] . ' – ' . $p['name'], $programs), $filters['program'] ?: '', true, 'All programs') ?></select>
            </label>
            <label class="crad-field">Academic term
                <select name="term"><?= crad_options(array_map(static fn($t) => $t['label'], $terms), $filters['term'] ?: '', true, 'All terms') ?></select>
            </label>
            <label class="crad-field">Category
                <select name="category"><?= crad_options($categories, $filters['category'], false, 'All categories') ?></select>
            </label>
            <label class="crad-field">AI assessment
                <select name="risk"><?= crad_options(['On track', 'At risk', 'Delayed', 'Completed'], $filters['risk'], false, 'Any') ?></select>
            </label>
            <div style="display:flex;gap:8px">
                <button class="crad-btn" type="submit">Filter</button>
                <a class="crad-btn secondary" href="research_proposals.php">Reset</a>
            </div>
        </form>

        <?php if (!$projects): ?>
            <?= crad_empty('No research records found', $canCreate && !can('research.view_all') ? 'Register your group\'s research to start the submission process.' : 'Try different filters.') ?>
        <?php else: ?>
            <div class="crad-table-wrap">
                <table class="crad-table">
                    <thead>
                    <tr>
                        <th>Reference</th><th>Research title</th><th>Program / Term</th><th>Status</th>
                        <th>Adviser</th><th>Progress (AI)</th><th>Last activity</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($projects as $project): $ai = $tracking[(int) $project['id']] ?? null; ?>
                        <tr>
                            <td class="crad-nowrap"><a href="research_project.php?id=<?= (int) $project['id'] ?>"><strong><?= e($project['reference_no'] ?: 'Draft') ?></strong></a></td>
                            <td>
                                <a href="research_project.php?id=<?= (int) $project['id'] ?>" style="color:inherit;text-decoration:none"><strong><?= e($project['project_title']) ?></strong></a>
                                <div class="crad-muted crad-small"><?= e($project['principal_investigator']) ?> · <?= e($project['category']) ?></div>
                            </td>
                            <td class="crad-small"><?= e($project['program_code'] ?: '—') ?><div class="crad-muted"><?= e($project['term_label'] ?: '—') ?></div></td>
                            <td><?= crad_badge($project['status']) ?></td>
                            <td class="crad-small"><?= $project['adviser_name'] ? e($project['adviser_name']) : '<span class="crad-muted">Not assigned</span>' ?></td>
                            <td style="min-width:150px">
                                <?php if ($ai): ?>
                                    <div style="display:flex;gap:8px;align-items:center"><?= crad_progress($ai['progress']) ?><span class="crad-small"><?= (int) $ai['progress'] ?>%</span></div>
                                    <div style="margin-top:4px"><?= crad_badge($ai['risk'], $ai['risk_tone']) ?>
                                        <?php if ($ai['flags']): ?><span class="crad-muted crad-small"><?= count($ai['flags']) ?> flag(s)</span><?php endif; ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="crad-small crad-nowrap"><?= e(crad_date($project['last_activity_at'] ?: $project['created_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

<?php elseif ($tab === 'registry' && $canRegistry): ?>
    <?php
    $registryTerm = $filters['term'];
    $registryWhere = [$scopeSql, "p.status <> 'Draft'"];
    $registryParams = $scopeParams;
    if ($registryTerm > 0) {
        $registryWhere[] = 'p.academic_term_id = ?';
        $registryParams[] = $registryTerm;
    }
    $registry = $pdo->prepare(
        "SELECT COALESCE(d.name, 'No department') AS department, COALESCE(ap.code, '—') AS program_code, COALESCE(ap.name, 'No program') AS program,
                p.status, COUNT(*) AS total
         FROM research_proposal_submissions p
         LEFT JOIN departments d ON d.id = p.department_id
         LEFT JOIN academic_programs ap ON ap.id = p.program_id
         WHERE " . implode(' AND ', $registryWhere) . '
         GROUP BY department, program_code, program, p.status ORDER BY department, program'
    );
    $registry->execute($registryParams);
    $matrix = [];
    foreach ($registry->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $key = $row['department'] . '|' . $row['program_code'] . '|' . $row['program'];
        $matrix[$key][$row['status']] = (int) $row['total'];
    }
    $registryStatuses = array_values(array_diff(crad_proposal_statuses(), ['Draft']));
    $byTerm = $pdo->prepare(
        "SELECT p.id, p.reference_no, p.project_title, p.status, ap.code AS program_code, d.name AS department,
                COALESCE(CONCAT(t.academic_year, ' · ', t.semester), 'No term') AS term_label, t.start_date
         FROM research_proposal_submissions p
         LEFT JOIN academic_programs ap ON ap.id = p.program_id
         LEFT JOIN departments d ON d.id = p.department_id
         LEFT JOIN academic_terms t ON t.id = p.academic_term_id
         WHERE " . implode(' AND ', $registryWhere) . '
         ORDER BY t.start_date DESC, ap.code, p.reference_no'
    );
    $byTerm->execute($registryParams);
    $grouped = [];
    foreach ($byTerm->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $grouped[$row['term_label']][] = $row;
    }
    ?>
    <section class="crad-card">
        <div class="crad-card-head">
            <div>
                <h2>Research registry</h2>
                <p>Centralized research records classified by department, academic program, academic year and semester. Drafts are not included.</p>
            </div>
            <form method="get" style="display:flex;gap:8px;align-items:end">
                <input type="hidden" name="tab" value="registry">
                <label class="crad-field">Academic term
                    <select name="term" data-autosubmit><?= crad_options(array_map(static fn($t) => $t['label'], $terms), $registryTerm ?: '', true, 'All terms') ?></select>
                </label>
            </form>
        </div>
        <?php if (!$matrix): ?>
            <?= crad_empty('No registered research for this selection') ?>
        <?php else: ?>
            <div class="crad-table-wrap">
                <table class="crad-table crad-matrix">
                    <thead><tr><th>Department / Program</th><?php foreach ($registryStatuses as $s): ?><th><?= e($s) ?></th><?php endforeach; ?><th>Total</th></tr></thead>
                    <tbody>
                    <?php $columnTotals = []; foreach ($matrix as $key => $counts): [$department, $code, $program] = explode('|', $key); ?>
                        <tr>
                            <td><strong><?= e($code) ?></strong> <?= e($program) ?><div class="crad-muted crad-small"><?= e($department) ?></div></td>
                            <?php foreach ($registryStatuses as $s): $columnTotals[$s] = ($columnTotals[$s] ?? 0) + ($counts[$s] ?? 0); ?>
                                <td><?= (int) ($counts[$s] ?? 0) ?: '<span class="crad-no">0</span>' ?></td>
                            <?php endforeach; ?>
                            <td><strong><?= array_sum($counts) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr><td><strong>All programs</strong></td><?php foreach ($registryStatuses as $s): ?><td><strong><?= (int) ($columnTotals[$s] ?? 0) ?></strong></td><?php endforeach; ?><td><strong><?= array_sum($columnTotals) ?></strong></td></tr>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <?php foreach ($grouped as $termLabel => $rows): ?>
        <details class="crad-details" open>
            <summary><?= e($termLabel) ?> <span class="crad-badge info"><?= count($rows) ?> record(s)</span></summary>
            <div class="crad-details-body crad-table-wrap">
                <table class="crad-table">
                    <thead><tr><th>Reference</th><th>Title</th><th>Program</th><th>Department</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td><a href="research_project.php?id=<?= (int) $row['id'] ?>"><?= e($row['reference_no']) ?></a></td>
                            <td><?= e($row['project_title']) ?></td>
                            <td><?= e($row['program_code'] ?: '—') ?></td>
                            <td><?= e($row['department'] ?: '—') ?></td>
                            <td><?= crad_badge($row['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
    <?php endforeach; ?>

<?php elseif ($tab === 'tracking'): ?>
    <?php
    $allFlags = [];
    foreach ($projects as $project) {
        foreach ($tracking[(int) $project['id']]['flags'] ?? [] as $flag) {
            $flag['project'] = $project;
            $allFlags[] = $flag;
        }
    }
    $order = ['critical' => 0, 'warning' => 1, 'info' => 2];
    usort($allFlags, static fn($a, $b) => ($order[$a['level']] ?? 3) <=> ($order[$b['level']] ?? 3));
    $levelCounts = array_count_values(array_column($allFlags, 'level'));
    ?>
    <section class="crad-card crad-ai-panel">
        <div class="crad-card-head">
            <div>
                <h2>AI-based document tracking</h2>
                <p>Monitors status and progress, missing or incomplete requirements, revisions, document versions and possible delays across <?= count($projects) ?> project(s).</p>
            </div>
            <span class="crad-ai-tag">✦ AI capability 1 of 3</span>
        </div>
        <?= crad_ai_note('Findings are generated from recorded proposal, document, review and deadline data. They flag items for review only; authorized CRAD personnel validate them and remain responsible for official review, approval and status decisions.') ?>
        <div class="crad-stats">
            <?= crad_stat('On track', (int) ($riskCounts['On track'] ?? 0), 'No warnings', '?tab=list&risk=On+track', 'good') ?>
            <?= crad_stat('At risk', (int) ($riskCounts['At risk'] ?? 0), 'Warnings to check', '?tab=list&risk=At+risk', 'warn') ?>
            <?= crad_stat('Delayed', (int) ($riskCounts['Delayed'] ?? 0), 'Overdue revision or milestone', '?tab=list&risk=Delayed', 'bad') ?>
            <?= crad_stat('Critical flags', (int) ($levelCounts['critical'] ?? 0), '', null, 'bad') ?>
            <?= crad_stat('Warnings', (int) ($levelCounts['warning'] ?? 0), '', null, 'warn') ?>
        </div>
    </section>
    <section class="crad-card">
        <h2>Flagged items</h2>
        <p class="crad-sub">Most urgent first. Open an item to see the project's full tracking summary.</p>
        <?php if (!$allFlags): ?>
            <?= crad_insight_list([], 'Nothing is flagged. All projects in your scope are on track.') ?>
        <?php else: ?>
            <div class="crad-insights">
                <?php foreach (array_slice($allFlags, 0, 80) as $flag): ?>
                    <div class="crad-insight <?= e($flag['level']) ?>">
                        <span class="crad-insight-icon" aria-hidden="true"><?= ['critical' => '⛔', 'warning' => '⚠️', 'info' => '💡'][$flag['level']] ?? '💡' ?></span>
                        <div class="crad-insight-body">
                            <div class="crad-insight-title"><?= e($flag['title']) ?></div>
                            <div class="crad-insight-detail"><strong><?= e($flag['project']['reference_no'] ?: 'Draft') ?></strong> · <?= e($flag['project']['project_title']) ?> — <?= e($flag['detail']) ?></div>
                        </div>
                        <a href="<?= e($flag['url']) ?>"><?= e($flag['action']) ?> →</a>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if (count($allFlags) > 80): ?><p class="crad-muted crad-small">Showing the first 80 of <?= count($allFlags) ?> items. Use the filters on the list to narrow down.</p><?php endif; ?>
        <?php endif; ?>
    </section>

<?php elseif ($tab === 'milestones'): ?>
    <?php
    $milestoneTerm = $filters['term'] ?: (int) ($activeTerm['id'] ?? 0);
    $periods = $pdo->prepare(
        'SELECT sp.*, CONCAT(t.academic_year, " · ", t.semester) AS term_label FROM submission_periods sp
         JOIN academic_terms t ON t.id = sp.academic_term_id
         WHERE t.academic_year = (SELECT academic_year FROM academic_terms WHERE id = ?)
         ORDER BY sp.deadline'
    );
    $periods->execute([$milestoneTerm]);
    $periodRows = $periods->fetchAll(PDO::FETCH_ASSOC);
    $stats = $pdo->prepare(
        "SELECT m.milestone_key, m.label, m.sort_order,
                SUM(m.completed_at IS NOT NULL) AS done,
                SUM(m.completed_at IS NULL AND m.due_date < CURDATE()) AS overdue,
                SUM(m.completed_at IS NULL AND (m.due_date IS NULL OR m.due_date >= CURDATE())) AS pending
         FROM research_milestones m JOIN research_proposal_submissions p ON p.id = m.proposal_id
         WHERE $scopeSql AND p.status <> 'Draft' AND (? = 0 OR p.academic_term_id = ?)
         GROUP BY m.milestone_key, m.label, m.sort_order ORDER BY m.sort_order"
    );
    $stats->execute(array_merge($scopeParams, [$filters['term'], $filters['term']]));
    $milestoneStats = $stats->fetchAll(PDO::FETCH_ASSOC);
    $today = date('Y-m-d');
    ?>
    <section class="crad-card">
        <div class="crad-card-head">
            <div>
                <h2>Submission periods</h2>
                <p>Milestone deadlines set for the academic year (managed in System Configuration).</p>
            </div>
            <form method="get" style="display:flex;gap:8px;align-items:end">
                <input type="hidden" name="tab" value="milestones">
                <label class="crad-field">Academic term
                    <select name="term" data-autosubmit><?= crad_options(array_map(static fn($t) => $t['label'], $terms), $milestoneTerm ?: '', true) ?></select>
                </label>
            </form>
        </div>
        <?php if (!$periodRows): ?>
            <?= crad_empty('No submission periods set for this academic year', can('config.manage') ? 'Add them in System Configuration → Submission periods.' : 'Ask the CRAD Office to set the submission periods.') ?>
        <?php else: ?>
            <ol class="crad-steps">
                <?php foreach ($periodRows as $period):
                    $periodClass = $period['deadline'] < $today ? 'done' : (($period['start_date'] && $period['start_date'] <= $today) ? 'pending' : ''); ?>
                    <li class="crad-step <?= $periodClass ?>">
                        <div class="crad-step-label"><?= e($period['label']) ?></div>
                        <div class="crad-step-meta"><?= e($period['term_label']) ?></div>
                        <div class="crad-step-meta"><?= $period['start_date'] ? e(crad_date($period['start_date'])) . ' – ' : '' ?><strong><?= e(crad_date($period['deadline'])) ?></strong></div>
                        <div class="crad-step-meta">
                            <?php if ($period['deadline'] < $today): ?>Closed
                            <?php elseif ($period['start_date'] && $period['start_date'] <= $today): ?><span class="crad-badge info">Open now</span> closes <?= e(crad_relative_days($period['deadline'])) ?>
                            <?php else: ?>Opens <?= e(crad_relative_days($period['start_date'] ?: $period['deadline'])) ?><?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
    <section class="crad-card">
        <h2>Milestone monitoring</h2>
        <p class="crad-sub">Completion of each research milestone across the projects in your scope<?= $filters['term'] ? ' for the selected term' : '' ?>.</p>
        <?php if (!$milestoneStats): ?>
            <?= crad_empty('No milestone records yet') ?>
        <?php else: ?>
            <div class="crad-table-wrap">
                <table class="crad-table">
                    <thead><tr><th>Milestone</th><th>Completed</th><th>Pending</th><th>Overdue</th><th style="width:30%">Completion</th></tr></thead>
                    <tbody>
                    <?php foreach ($milestoneStats as $row): $total = max(1, $row['done'] + $row['pending'] + $row['overdue']); ?>
                        <tr>
                            <td><strong><?= e($row['label']) ?></strong></td>
                            <td><?= (int) $row['done'] ?></td>
                            <td><?= (int) $row['pending'] ?></td>
                            <td><?= (int) $row['overdue'] ? crad_badge((string) (int) $row['overdue'], 'bad') : '0' ?></td>
                            <td><div style="display:flex;gap:8px;align-items:center"><?= crad_progress((int) round($row['done'] / $total * 100)) ?><span class="crad-small"><?= (int) round($row['done'] / $total * 100) ?>%</span></div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

<?php elseif ($tab === 'new' && $canCreate): ?>
    <?php
    $old = $_SESSION['register_old'] ?? [];
    unset($_SESSION['register_old']);
    $defaultProgram = $old['program_id'] ?? ($user['program_id'] ?? '');
    $defaultTerm = $old['academic_term_id'] ?? ($activeTerm['id'] ?? '');
    $oldMembers = array_values(array_filter((array) ($old['members'] ?? []), 'is_array'));
    if (!$oldMembers && $user['role'] === ROLE_STUDENT) {
        $oldMembers = [['name' => $user['full_name'], 'student_no' => $user['student_id'] ?? '', 'email' => $user['email'] ?? '', 'role' => 'Leader']];
    }
    $students = can('research.manage')
        ? $pdo->query("SELECT id, full_name, student_id FROM users WHERE role = 'Student' AND status = 'Active' ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC)
        : [];
    ?>
    <section class="crad-card">
        <h2>Register a research project</h2>
        <p class="crad-sub">Creates the project record as a <strong>draft</strong>. After saving, upload the required documents and submit the proposal. A reference number is generated on submission.</p>
        <form method="post" class="crad-form">
            <?= crad_csrf_field() ?>
            <input type="hidden" name="form_action" value="register_project">
            <div class="crad-form-grid">
                <label class="crad-field full">Research title <span class="req">*</span>
                    <input type="text" name="project_title" maxlength="255" required value="<?= e($old['project_title'] ?? '') ?>">
                </label>
                <label class="crad-field">Category <span class="req">*</span>
                    <select name="category" required><?= crad_options($categories, $old['category'] ?? '', false, 'Choose a category') ?></select>
                </label>
                <label class="crad-field">Academic program <span class="req">*</span>
                    <select name="program_id" required><?= crad_options(array_map(static fn($p) => $p['code'] . ' – ' . $p['name'], $programs), $defaultProgram, true, 'Choose a program') ?></select>
                </label>
                <label class="crad-field">Academic year and semester <span class="req">*</span>
                    <select name="academic_term_id" required><?= crad_options(array_map(static fn($t) => $t['label'], $terms), $defaultTerm, true, 'Choose a term') ?></select>
                </label>
                <?php if ($students): ?>
                    <label class="crad-field">Group leader account
                        <select name="owner_user_id"><?= crad_options(array_column(array_map(static fn($s) => ['id' => $s['id'], 'label' => $s['full_name'] . ($s['student_id'] ? ' (' . $s['student_id'] . ')' : '')], $students), 'label', 'id'), $old['owner_user_id'] ?? '', true, 'Registered by the CRAD Office') ?></select>
                        <span class="crad-hint">The group leader's account becomes the record owner.</span>
                    </label>
                <?php endif; ?>
                <label class="crad-field full">Abstract <span class="req">*</span>
                    <textarea name="abstract" rows="5" maxlength="10000" required><?= e($old['abstract'] ?? '') ?></textarea>
                </label>
                <label class="crad-field full">Objectives <span class="req">*</span>
                    <textarea name="objectives" rows="4" maxlength="5000" required placeholder="General objective and specific objectives"><?= e($old['objectives'] ?? '') ?></textarea>
                </label>
                <label class="crad-field full">Keywords
                    <input type="text" name="keywords" maxlength="500" value="<?= e($old['keywords'] ?? '') ?>" placeholder="e.g. machine learning, enrollment forecasting, dashboards">
                    <span class="crad-hint">Used by the AI adviser recommendation to match advisers' expertise.</span>
                </label>
            </div>

            <h3 style="margin:20px 0 6px;font-size:15px">Research group members <span class="req" style="color:var(--crad-bad)">*</span></h3>
            <p class="crad-hint" style="margin:0 0 10px">Members with a CRAD student account (matched by student number, email or name) can view and update the group's records.</p>
            <div class="crad-members" data-rows="members">
                <?php foreach ($oldMembers as $index => $member): ?>
                    <div class="crad-member-row" data-row>
                        <input type="text" name="members[<?= $index ?>][name]" data-key="name" placeholder="Full name" value="<?= e($member['name'] ?? '') ?>" aria-label="Member name">
                        <input type="text" name="members[<?= $index ?>][student_no]" data-key="student_no" placeholder="Student no." value="<?= e($member['student_no'] ?? '') ?>" aria-label="Student number">
                        <input type="email" name="members[<?= $index ?>][email]" data-key="email" placeholder="Email" value="<?= e($member['email'] ?? '') ?>" aria-label="Email">
                        <select name="members[<?= $index ?>][role]" data-key="role" aria-label="Role"><?= crad_options(['Member', 'Leader'], $member['role'] ?? 'Member') ?></select>
                        <button type="button" data-remove-row aria-label="Remove member">✕</button>
                    </div>
                <?php endforeach; ?>
            </div>
            <template data-row-template="members">
                <div class="crad-member-row" data-row>
                    <input type="text" name="members[__i__][name]" data-key="name" placeholder="Full name" aria-label="Member name">
                    <input type="text" name="members[__i__][student_no]" data-key="student_no" placeholder="Student no." aria-label="Student number">
                    <input type="email" name="members[__i__][email]" data-key="email" placeholder="Email" aria-label="Email">
                    <select name="members[__i__][role]" data-key="role" aria-label="Role"><option>Member</option><option>Leader</option></select>
                    <button type="button" data-remove-row aria-label="Remove member">✕</button>
                </div>
            </template>
            <button type="button" class="crad-btn secondary small crad-mt" data-add-row="members">+ Add member</button>

            <div class="crad-form-actions">
                <a class="crad-btn secondary" href="research_proposals.php">Cancel</a>
                <button type="submit" class="crad-btn">Save as draft</button>
            </div>
        </form>
    </section>
<?php endif; ?>
<?php
crad_page_end();
