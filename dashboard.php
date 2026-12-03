<?php
/*
| CRAD dashboard – research-focused overview for every role.
| Office roles: clickable KPIs, scorecard, graphs, AI insights from the three AI capabilities,
| tasks, upcoming defenses and deadlines. Panelists/Academic Staff: assignments and reviews.
| Students: their own research progress, revisions, defenses and next steps.
*/
require_once 'db.php';
require_once 'includes/layout.php';
require_once 'includes/ai_analytics.php';

$user = crad_current_user();
$userId = (int) $user['id'];
$role = $user['role'];
$isOffice = can('research.view_all');
$isStudent = can('research.view_own') && !$isOffice;
$today = date('Y-m-d');

[$scopeSql, $scopeParams] = crad_research_scope('p');
$projectsStatement = $pdo->prepare(
    "SELECT p.*, ap.code AS program_code, adv.name AS adviser_name FROM research_proposal_submissions p
     LEFT JOIN academic_programs ap ON ap.id = p.program_id
     LEFT JOIN research_proposal_advisers rpa ON rpa.proposal_id = p.id LEFT JOIN advisers adv ON adv.id = rpa.adviser_id
     WHERE $scopeSql ORDER BY COALESCE(p.last_activity_at, p.created_at) DESC"
);
$projectsStatement->execute($scopeParams);
$projects = $projectsStatement->fetchAll(PDO::FETCH_ASSOC);
$tracking = crad_ai_track_many($projects);
$byStatus = array_count_values(array_column($projects, 'status'));
$riskCounts = array_count_values(array_map(static fn($t) => $t['risk'], $tracking));

[$defenseScope, $defenseParams] = crad_defense_scope_for_dashboard();
$upcoming = $pdo->prepare(
    "SELECT ds.id, ds.research_title, ds.defense_type, ds.defense_date, ds.start_time, ds.defense_room, ds.status
     FROM defense_schedules ds WHERE $defenseScope AND ds.status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled') AND ds.defense_date >= CURDATE()
     ORDER BY ds.defense_date, ds.start_time LIMIT 6"
);
$upcoming->execute($defenseParams);
$upcomingDefenses = $upcoming->fetchAll(PDO::FETCH_ASSOC);

$ids = crad_int_list(array_column($projects, 'id'));
$deadlines = $projects ? $pdo->query(
    "SELECT 'Revision' AS kind, r.title AS label, r.deadline AS due, r.proposal_id, p.reference_no FROM proposal_revisions r
       JOIN research_proposal_submissions p ON p.id = r.proposal_id WHERE r.proposal_id IN ($ids) AND r.status = 'Open' AND r.deadline IS NOT NULL
     UNION ALL
     SELECT 'Milestone', m.label, m.due_date, m.proposal_id, p.reference_no FROM research_milestones m
       JOIN research_proposal_submissions p ON p.id = m.proposal_id WHERE m.proposal_id IN ($ids) AND m.completed_at IS NULL AND m.due_date IS NOT NULL
       AND p.status NOT IN ('Draft', 'Completed') AND m.due_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
     ORDER BY due LIMIT 8"
)->fetchAll(PDO::FETCH_ASSOC) : [];

/* ---------- Tasks for the signed-in user ---------- */
$tasks = [];
$myReviews = $pdo->prepare(
    "SELECT r.proposal_id, r.due_date, p.reference_no, p.project_title FROM proposal_reviews r JOIN research_proposal_submissions p ON p.id = r.proposal_id
     WHERE r.reviewer_id = ? AND r.status IN ('Pending', 'In Progress') ORDER BY r.due_date"
);
$myReviews->execute([$userId]);
foreach ($myReviews->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $tasks[] = ['Review ' . $row['reference_no'], crad_truncate($row['project_title'], 70) . ' · due ' . crad_date($row['due_date']), 'research_project.php?id=' . $row['proposal_id'] . '&tab=reviews', $row['due_date'] && $row['due_date'] < $today ? 'bad' : 'info'];
}
if (can('research.decide')) {
    foreach ($projects as $project) {
        if (in_array($project['status'], ['Submitted', 'Resubmitted'], true)) {
            $tasks[] = ['Start review: ' . $project['reference_no'], crad_truncate($project['project_title'], 70) . ' · ' . $project['status'], 'research_project.php?id=' . $project['id'] . '&tab=reviews', 'warn'];
        }
    }
}
if (can('research.manage')) {
    $verify = $projects ? (int) $pdo->query("SELECT COUNT(*) FROM proposal_requirements WHERE proposal_id IN ($ids) AND status = 'Submitted'")->fetchColumn() : 0;
    $unverifiedDocs = $projects ? (int) $pdo->query(
        "SELECT COUNT(DISTINCT d.proposal_id, d.requirement_type_id) FROM proposal_documents d
         LEFT JOIN proposal_requirements pr ON pr.proposal_id = d.proposal_id AND pr.requirement_type_id = d.requirement_type_id
         JOIN research_proposal_submissions p ON p.id = d.proposal_id
         WHERE d.proposal_id IN ($ids) AND d.requirement_type_id IS NOT NULL AND p.status <> 'Draft' AND (pr.status IS NULL OR pr.status = 'Submitted')"
    )->fetchColumn() : 0;
    if ($unverifiedDocs) {
        $tasks[] = ['Verify ' . $unverifiedDocs . ' submitted requirement(s)', 'Check uploaded documents against the requirement checklist.', 'research_proposals.php?tab=tracking', 'info'];
    }
}
if (can('defense.manage') || can('defense.decide')) {
    $openRequests = $projects ? (int) $pdo->query("SELECT COUNT(*) FROM defense_requests WHERE proposal_id IN ($ids) AND status IN ('Submitted', 'Under Evaluation', 'Approved')")->fetchColumn() : 0;
    if ($openRequests) {
        $tasks[] = [$openRequests . ' defense request(s) to evaluate or schedule', 'Module 6 · Defense requests', 'defense_scheduling.php?tab=requests', 'warn'];
    }
    $noResult = $pdo->prepare("SELECT COUNT(*) FROM defense_schedules ds WHERE $defenseScope AND ((ds.status = 'Completed' AND NOT EXISTS (SELECT 1 FROM defense_results r WHERE r.defense_id = ds.id)) OR (ds.status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled') AND ds.defense_date < CURDATE()))");
    $noResult->execute($defenseParams);
    if ($count = (int) $noResult->fetchColumn()) {
        $tasks[] = [$count . ' defense(s) need a result', 'Past defenses without a recorded outcome.', 'defense_scheduling.php?tab=schedules&status=overdue', 'bad'];
    }
}
if (can('grants.manage')) {
    $funding = $pdo->query("SELECT COUNT(*) FROM funding_applications WHERE status IN ('Submitted', 'Under Review')")->fetchColumn();
    if ((int) $funding) {
        $tasks[] = [(int) $funding . ' funding request(s) in review', 'Module 3 · Funding requests', 'research_grants.php?tab=applications&status=Submitted', 'info'];
    }
}
if (can('assignments.manage')) {
    $noAdviser = count(array_filter($projects, static fn($p) => !$p['adviser_name'] && in_array($p['status'], ['Submitted', 'Under Review', 'Resubmitted', 'Approved'], true)));
    if ($noAdviser) {
        $tasks[] = [$noAdviser . ' project(s) need an adviser', 'Use the AI adviser recommendation in Module 2.', 'adviser_panel_assignment.php?tab=assignments&filter=unassigned', 'warn'];
    }
}
$myAdviserIds = crad_user_adviser_ids();
if ($myAdviserIds) {
    $myDefenses = $pdo->prepare("SELECT ds.id, ds.research_title, ds.defense_date FROM defense_panelists dp JOIN defense_schedules ds ON ds.id = dp.defense_id
        WHERE (dp.user_id = ? OR dp.adviser_id IN (" . crad_int_list($myAdviserIds) . ")) AND dp.availability_status IN ('Checking') AND ds.status IN ('Scheduled', 'Rescheduled', 'Confirmed') AND ds.defense_date >= CURDATE()");
    $myDefenses->execute([$userId]);
    foreach ($myDefenses->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $tasks[] = ['Confirm attendance: ' . crad_date($row['defense_date']), crad_truncate($row['research_title'], 70), 'defense_view.php?id=' . $row['id'], 'warn'];
    }
}
if ($isStudent) {
    foreach ($projects as $project) {
        $ai = $tracking[(int) $project['id']] ?? null;
        if ($ai && $ai['next_steps'] && $project['status'] !== 'Completed') {
            $tasks[] = [($project['reference_no'] ?: 'Draft') . ': next step', $ai['next_steps'][0], 'research_project.php?id=' . $project['id'], $ai['risk_tone']];
        }
    }
}

/* ---------- Office analytics, scorecard and AI ---------- */
$analytics = null;
$insights = null;
$scorecard = [];
if (can('analytics.view')) {
    $analytics = crad_analytics_data();
    $insights = crad_ai_research_insights($analytics);
    $reviewTarget = crad_setting_int('review_days', 14);
    $active = array_filter($projects, static fn($p) => in_array($p['status'], ['Submitted', 'Under Review', 'Resubmitted', 'Approved'], true));
    $withAdviser = array_filter($active, static fn($p) => $p['adviser_name']);
    $revisionTotal = (int) $analytics['revisions']['open'];
    $revisionLate = (int) $analytics['revisions']['overdue'];
    $pastDefenses = (int) $analytics['defenses']['completed'] + (int) $pdo->query("SELECT COUNT(*) FROM defense_schedules WHERE status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled') AND defense_date < CURDATE()")->fetchColumn();
    $fundingDecided = (int) $analytics['funding']['approved'] + (int) $analytics['funding']['not_approved'];
    $score = static function (string $label, ?int $value, int $target, string $note, string $url, bool $lowerIsBetter = false, string $suffix = '%') {
        if ($value === null) {
            return ['label' => $label, 'value' => '—', 'pct' => 0, 'tone' => '', 'status' => 'No data', 'note' => $note, 'target' => ($lowerIsBetter ? '≤ ' : '≥ ') . $target . $suffix, 'url' => $url];
        }
        $good = $lowerIsBetter ? $value <= $target : $value >= $target;
        $warn = $lowerIsBetter ? $value <= $target * 1.5 : $value >= $target * 0.75;
        return ['label' => $label, 'value' => $value . $suffix, 'pct' => $lowerIsBetter ? (int) min(100, $value ? $target / $value * 100 : 100) : min(100, $value),
            'tone' => $good ? 'good' : ($warn ? 'warn' : 'bad'), 'status' => $good ? 'On target' : ($warn ? 'Watch' : 'Action'), 'note' => $note,
            'target' => ($lowerIsBetter ? '≤ ' : '≥ ') . $target . $suffix, 'url' => $url];
    };
    $scorecard = [
        $score('Proposal approval rate', $analytics['approval_rate'], 70, 'Approved of decided proposals', 'research_proposals.php?status=Approved'),
        $score('Average review time', $analytics['avg_review_days'] === null ? null : (int) round($analytics['avg_review_days']), $reviewTarget, 'Submission to first decision', 'research_analytics.php?tab=workload', true, ' d'),
        $score('Projects on track', $active ? (int) round(count(array_filter($active, static fn($p) => ($tracking[(int) $p['id']]['risk'] ?? '') === 'On track')) / count($active) * 100) : null, 70, 'Active projects without warnings (AI)', 'research_proposals.php?tab=tracking'),
        $score('Adviser coverage', $active ? (int) round(count($withAdviser) / count($active) * 100) : null, 95, 'Active projects with an adviser', 'adviser_panel_assignment.php?tab=assignments'),
        $score('Revisions on time', $revisionTotal ? (int) round(($revisionTotal - $revisionLate) / $revisionTotal * 100) : null, 85, $revisionLate . ' open revision(s) overdue', 'research_proposals.php?tab=tracking'),
        $score('Defenses closed', $pastDefenses ? (int) round(((int) $analytics['defenses']['completed'] - (int) $analytics['defenses']['no_result']) / $pastDefenses * 100) : null, 90, 'Past defenses with a recorded result', 'defense_scheduling.php?tab=schedules&status=overdue'),
        $score('Funding decisions', (int) $analytics['funding']['requests'] ? (int) round($fundingDecided / (int) $analytics['funding']['requests'] * 100) : null, 60, (int) $analytics['funding']['pending'] . ' request(s) pending', 'research_grants.php?tab=reports'),
        $score('Completion rate', count($projects) ? (int) round(($byStatus['Completed'] ?? 0) / max(1, count(array_filter($projects, static fn($p) => $p['status'] !== 'Draft'))) * 100) : null, 25, 'Completed of submitted research', 'documentation_publication.php?tab=completed'),
    ];
}

/** Defense scope helper (Module 6 helpers are optional on this page). */
function crad_defense_scope_for_dashboard(): array
{
    require_once __DIR__ . '/includes/defense.php';

    return crad_defense_scope('ds');
}

$greeting = (int) date('G') < 12 ? 'Good morning' : ((int) date('G') < 18 ? 'Good afternoon' : 'Good evening');
crad_page_start('Dashboard', ['head' => ['<script src="assets/vendor/chart.umd.min.js"></script>']]);
echo crad_page_header(date('l, F j, Y'), $greeting . ', ' . explode(' ', trim(preg_replace('/^(Dr\.|Prof\.)\s*/', '', $user['full_name'])))[0],
    $isOffice ? 'Research overview' . (crad_user_unit_label() !== '' ? ' for ' . crad_user_unit_label() : ' across BCP') . ' – click any card to open its module.' : ($isStudent ? 'Your research group\'s progress and next steps.' : 'Your adviser, panel and review assignments.'),
    $isOffice ? crad_export_buttons('dashboard', [], 'Export summary') : '');
?>

<?php if ($isOffice): ?>
    <div class="crad-stats">
        <?= crad_stat('Research projects', count(array_filter($projects, static fn($p) => $p['status'] !== 'Draft')), 'Submitted records', 'research_proposals.php') ?>
        <?= crad_stat('Waiting for review', (int) ($byStatus['Submitted'] ?? 0) + (int) ($byStatus['Resubmitted'] ?? 0), 'Submitted / resubmitted', 'research_proposals.php?status=Submitted', 'warn') ?>
        <?= crad_stat('Under review', (int) ($byStatus['Under Review'] ?? 0), 'Reviewers assigned', 'research_proposals.php?status=Under+Review', 'info') ?>
        <?= crad_stat('For revision', (int) ($byStatus['For Revision'] ?? 0), 'Returned to groups', 'research_proposals.php?status=For+Revision', 'warn') ?>
        <?= crad_stat('Approved (ongoing)', (int) ($byStatus['Approved'] ?? 0), 'Defenses and final stage', 'research_proposals.php?status=Approved', 'good') ?>
        <?= crad_stat('Completed', (int) ($byStatus['Completed'] ?? 0), 'Registered outputs', 'documentation_publication.php?tab=completed', 'good') ?>
        <?= crad_stat('Delayed (AI)', (int) ($riskCounts['Delayed'] ?? 0), (int) ($riskCounts['At risk'] ?? 0) . ' more at risk', 'research_proposals.php?tab=tracking', ($riskCounts['Delayed'] ?? 0) ? 'bad' : 'good') ?>
        <?= crad_stat('Upcoming defenses', count($upcomingDefenses), 'Scheduled from today', 'defense_scheduling.php?tab=schedules&status=upcoming', 'info') ?>
    </div>
<?php elseif ($isStudent): ?>
    <div class="crad-stats">
        <?= crad_stat('My research', count($projects), 'Group records', 'research_proposals.php') ?>
        <?= crad_stat('Open revisions', $projects ? (int) $pdo->query("SELECT COUNT(*) FROM proposal_revisions WHERE proposal_id IN ($ids) AND status = 'Open'")->fetchColumn() : 0, 'Need your response', 'research_proposals.php', 'warn') ?>
        <?= crad_stat('Upcoming defenses', count($upcomingDefenses), '', 'defense_scheduling.php', 'info') ?>
        <?= crad_stat('Unread notifications', crad_unread_count($userId), '', 'notifications.php', 'info') ?>
    </div>
<?php else: ?>
    <div class="crad-stats">
        <?= crad_stat('Assigned research', count($projects), 'As adviser, panelist or reviewer', 'adviser_panel_assignment.php?tab=mine') ?>
        <?= crad_stat('Pending reviews', $myReviews->rowCount(), 'Assigned to you', 'research_proposals.php', $myReviews->rowCount() ? 'warn' : 'good') ?>
        <?= crad_stat('Upcoming defenses', count($upcomingDefenses), 'You are a participant', 'defense_scheduling.php', 'info') ?>
        <?= crad_stat('Delayed (AI)', (int) ($riskCounts['Delayed'] ?? 0), 'Among your assignments', 'research_proposals.php?tab=tracking', ($riskCounts['Delayed'] ?? 0) ? 'bad' : 'good') ?>
    </div>
<?php endif; ?>

<div class="crad-layout">
    <div>
        <?php if ($isStudent): ?>
            <section class="crad-card">
                <div class="crad-card-head"><div><h2>Your research progress</h2><p>Tracked by AI document tracking from your recorded documents and deadlines.</p></div>
                    <?php if (can('research.create')): ?><a class="crad-btn small" href="research_proposals.php?tab=new">+ Register research</a><?php endif; ?></div>
                <?php if (!$projects): ?><?= crad_empty('No research registered yet', 'Register your group\'s research to start the proposal submission process.', '📄') ?><?php endif; ?>
                <?php foreach ($projects as $project): $ai = $tracking[(int) $project['id']] ?? null; ?>
                    <article class="crad-comment">
                        <div class="crad-card-head" style="margin-bottom:6px">
                            <div><a href="research_project.php?id=<?= (int) $project['id'] ?>"><strong><?= e($project['reference_no'] ?: 'Draft') ?></strong></a> · <?= e($project['project_title']) ?>
                                <div class="crad-muted crad-small">Adviser: <?= e($project['adviser_name'] ?: 'not assigned yet') ?></div></div>
                            <div><?= crad_badge($project['status']) ?> <?= $ai ? crad_badge($ai['risk'], $ai['risk_tone']) : '' ?></div>
                        </div>
                        <?php if ($ai): ?>
                            <div style="display:flex;gap:10px;align-items:center"><?= crad_progress($ai['progress']) ?><strong><?= (int) $ai['progress'] ?>%</strong></div>
                            <p class="crad-small" style="line-height:1.5"><?= e($ai['summary']) ?></p>
                            <?php if ($ai['flags']): ?><?= crad_insight_list(array_slice($ai['flags'], 0, 3)) ?><?php endif; ?>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <?php if ($scorecard): ?>
            <section class="crad-dash-section">
                <div class="crad-dash-head"><div><h2>Performance scorecard</h2><p>Key research indicators against CRAD targets. Green = on target, amber = watch, red = action needed.</p></div></div>
                <div class="crad-score-grid">
                    <?php foreach ($scorecard as $item): ?>
                        <a class="crad-score <?= e($item['tone']) ?>" href="<?= e($item['url']) ?>">
                            <div class="crad-score-top"><span class="crad-score-label"><?= e($item['label']) ?></span><?= crad_badge($item['status'], $item['tone'] ?: 'neutral') ?></div>
                            <div class="crad-score-value"><?= e($item['value']) ?></div>
                            <div class="crad-score-track"><span style="width:<?= (int) $item['pct'] ?>%"></span></div>
                            <div class="crad-score-meta"><span><?= e($item['note']) ?></span><span>Target <?= e($item['target']) ?></span></div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($analytics): ?>
            <section class="crad-dash-section">
                <div class="crad-dash-head"><div><h2>Graphs</h2><p>Research activity over the last 12 months and the current status mix.</p></div><a class="crad-btn secondary small" href="research_analytics.php">Open analytics →</a></div>
                <div class="crad-chart-grid">
                    <section class="crad-chart-card"><h3>Submissions, approvals and completions</h3><canvas id="trendChart" height="210"></canvas></section>
                    <section class="crad-chart-card"><h3>Research by status</h3><canvas id="statusChart" height="210"></canvas></section>
                    <section class="crad-chart-card"><h3>Projects by program</h3><canvas id="programChart" height="210"></canvas></section>
                </div>
            </section>
            <section class="crad-dash-section">
                <div class="crad-dash-head"><div><h2>AI insights <span class="crad-ai-tag">✦ AI</span></h2><p>From the three AI capabilities: document tracking, adviser workload and research analytics.</p></div><a class="crad-btn secondary small" href="research_analytics.php?tab=ai">All insights →</a></div>
                <div class="crad-ai-summary"><?= e($insights['summary']) ?></div>
                <?= crad_insight_list(array_slice($insights['insights'], 0, 6)) ?>
                <?= crad_ai_note('Generated from recorded data. Authorized personnel review and interpret results before official use.') ?>
            </section>
            <script>
                (function () {
                    if (!window.Chart) return;
                    const months = <?= json_encode(array_values($analytics['months'])) ?>;
                    new Chart(document.getElementById('trendChart'), {type: 'line', data: {labels: months.map(m => m.label.replace(/ \d{4}$/, '')), datasets: [
                        {label: 'Submitted', data: months.map(m => m.submitted), borderColor: '#2459b8', backgroundColor: 'rgba(36,89,184,.12)', fill: true, tension: .3},
                        {label: 'Approved', data: months.map(m => m.approved), borderColor: '#1f8a5b', tension: .3},
                        {label: 'Completed', data: months.map(m => m.completed), borderColor: '#6b3fb8', tension: .3}]},
                        options: {plugins: {legend: {position: 'bottom'}}, scales: {y: {beginAtZero: true, ticks: {precision: 0}}}}});
                    const status = <?= json_encode($analytics['by_status']) ?>;
                    const colors = {'Submitted': '#5b8def', 'Under Review': '#2459b8', 'For Revision': '#e3a21a', 'Resubmitted': '#8fb0f0', 'Approved': '#1f8a5b', 'Completed': '#6b3fb8'};
                    new Chart(document.getElementById('statusChart'), {type: 'doughnut', data: {labels: Object.keys(status), datasets: [{data: Object.values(status), backgroundColor: Object.keys(status).map(k => colors[k] || '#9aa6b5')}]},
                        options: {plugins: {legend: {position: 'bottom'}}}});
                    const programs = <?= json_encode(array_map(static fn($r) => ['name' => $r['name'], 'active' => $r['active'], 'completed' => $r['completed'], 'delayed' => $r['delayed']], $analytics['by_program'])) ?>;
                    new Chart(document.getElementById('programChart'), {type: 'bar', data: {labels: programs.map(p => p.name), datasets: [
                        {label: 'Active', data: programs.map(p => p.active), backgroundColor: '#2459b8'},
                        {label: 'Delayed', data: programs.map(p => p.delayed), backgroundColor: '#c2333f'},
                        {label: 'Completed', data: programs.map(p => p.completed), backgroundColor: '#1f8a5b'}]},
                        options: {plugins: {legend: {position: 'bottom'}}, scales: {y: {beginAtZero: true, ticks: {precision: 0}}}}});
                })();
            </script>
        <?php elseif (!$isStudent): ?>
            <section class="crad-card">
                <h2>Assigned research</h2>
                <p class="crad-sub">Projects where you are adviser, panelist or reviewer, with AI tracking status.</p>
                <?php if (!$projects): ?><?= crad_empty('No assignments yet') ?><?php endif; ?>
                <?php foreach (array_slice($projects, 0, 10) as $project): $ai = $tracking[(int) $project['id']] ?? null; ?>
                    <div class="crad-list-row">
                        <div><div class="crad-list-title"><a href="research_project.php?id=<?= (int) $project['id'] ?>"><?= e($project['reference_no']) ?></a> · <?= e($project['project_title']) ?></div>
                            <div class="crad-list-meta"><?= e($ai['summary'] ?? '') ?></div></div>
                        <div><?= crad_badge($project['status']) ?><?= $ai ? '<div style="margin-top:4px">' . crad_badge($ai['risk'], $ai['risk_tone']) . '</div>' : '' ?></div>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </div>

    <aside>
        <section class="crad-card">
            <h2>Your tasks</h2>
            <?php if (!$tasks): ?><p class="crad-muted crad-small">Nothing needs your action right now. ✅</p><?php endif; ?>
            <?php foreach (array_slice($tasks, 0, 10) as [$title, $detail, $url, $tone]): ?>
                <a class="crad-list-row" href="<?= e($url) ?>" style="text-decoration:none;color:inherit">
                    <div><div class="crad-list-title"><?= e($title) ?></div><div class="crad-list-meta"><?= e($detail) ?></div></div>
                    <span class="crad-badge <?= e($tone) ?>">Open</span>
                </a>
            <?php endforeach; ?>
        </section>
        <section class="crad-card">
            <h2>Upcoming defenses</h2>
            <?php if (!$upcomingDefenses): ?><p class="crad-muted crad-small">No upcoming defenses.</p><?php endif; ?>
            <?php foreach ($upcomingDefenses as $defense): ?>
                <a class="crad-list-row" href="defense_view.php?id=<?= (int) $defense['id'] ?>" style="text-decoration:none;color:inherit">
                    <div><div class="crad-list-title"><?= e(crad_truncate($defense['research_title'], 50)) ?></div>
                        <div class="crad-list-meta"><?= e($defense['defense_type']) ?> · <?= e(crad_date($defense['defense_date'], 'D, M j')) ?> <?= e(date('g:i A', strtotime($defense['start_time']))) ?> · <?= e($defense['defense_room']) ?></div></div>
                    <?= crad_badge($defense['status']) ?>
                </a>
            <?php endforeach; ?>
        </section>
        <section class="crad-card">
            <h2>Deadlines</h2>
            <p class="crad-sub">Open revisions and milestones due within 30 days.</p>
            <?php if (!$deadlines): ?><p class="crad-muted crad-small">No upcoming deadlines.</p><?php endif; ?>
            <?php foreach ($deadlines as $deadline): $late = $deadline['due'] < $today; ?>
                <a class="crad-list-row" href="research_project.php?id=<?= (int) $deadline['proposal_id'] ?>&tab=<?= $deadline['kind'] === 'Revision' ? 'revisions' : 'milestones' ?>" style="text-decoration:none;color:inherit">
                    <div><div class="crad-list-title"><?= e(crad_truncate($deadline['label'], 50)) ?></div><div class="crad-list-meta"><?= e($deadline['kind']) ?> · <?= e($deadline['reference_no'] ?: 'Draft') ?></div></div>
                    <span class="crad-badge <?= $late ? 'bad' : 'info' ?>"><?= e(crad_date($deadline['due'], 'M j')) ?></span>
                </a>
            <?php endforeach; ?>
        </section>
    </aside>
</div>
<?php
crad_page_end();
