<?php
/*
| MODULE 5 – Research Analytics & Reporting (CRADRevised.pdf 5.1 – 5.4)
| Dashboard and statistics, program/department monitoring, workload and performance,
| report generation (PDF / CSV) and AI-Based Research Analytics & Reporting.
| School-wide analytics are restricted to authorized personnel (analytics.view);
| coordinators/staff with an assigned department only see that department.
*/
require_once 'db.php';
require_once 'includes/layout.php';
require_once 'includes/ai_analytics.php';

$filters = array_filter([
    'year' => crad_get_str('year', 20),
    'term' => crad_get_int('term'),
    'program' => crad_get_int('program'),
    'department' => crad_get_int('department'),
]);
$data = crad_analytics_data($filters);
$ai = crad_ai_research_insights($data);
$terms = crad_terms();
$programs = crad_programs();
$departments = crad_departments();
$years = array_values(array_unique(array_column($terms, 'academic_year')));
$tabs = ['overview' => 'Dashboard & statistics', 'programs' => 'Program & department', 'workload' => 'Workload & performance', 'reports' => 'Report generation', 'ai' => 'AI analytics'];
$tab = crad_active_tab($tabs, 'overview');
$query = array_merge($filters, ['tab' => $tab]);
$pct = static fn($part, $total) => $total ? (int) round($part / $total * 100) : 0;

crad_page_start('Research Analytics & Reporting', ['head' => ['<script src="assets/vendor/chart.umd.min.js"></script>']]);
echo crad_module_header('analytics', 'Research statistics, monitoring summaries, workload and performance, reports and AI-based analysis'
    . (crad_user_unit_label() !== '' ? ' for ' . crad_user_unit_label() : ' (school-wide)') . '.');
?>
<form method="get" class="crad-card crad-filters" style="padding:14px">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <label class="crad-field">Academic year<select name="year"><?= crad_options($years, $filters['year'] ?? '', false, 'All years') ?></select></label>
    <label class="crad-field">Semester / term<select name="term"><?= crad_options(array_map(static fn($t) => $t['label'], $terms), $filters['term'] ?? '', true, 'All terms') ?></select></label>
    <label class="crad-field">Department<select name="department"><?= crad_options(array_map(static fn($d) => $d['name'], $departments), $filters['department'] ?? '', true, 'All departments') ?></select></label>
    <label class="crad-field">Program<select name="program"><?= crad_options(array_map(static fn($p) => $p['code'], $programs), $filters['program'] ?? '', true, 'All programs') ?></select></label>
    <div style="display:flex;gap:8px"><button class="crad-btn">Apply</button><a class="crad-btn secondary" href="?tab=<?= e($tab) ?>">Reset</a></div>
</form>
<?= crad_tabs($tabs, $tab, $filters) ?>

<?php if ($tab === 'overview'): ?>
    <div class="crad-stats">
        <?= crad_stat('Total research projects', $data['total'], 'Submitted records', 'research_proposals.php') ?>
        <?= crad_stat('Active', $data['active'], 'In progress', 'research_proposals.php', 'info') ?>
        <?= crad_stat('Pending decision', $data['pending'], 'Submitted / under review', 'research_proposals.php?status=Under+Review', 'warn') ?>
        <?= crad_stat('Completed', $data['completed'], 'Registered completions', 'documentation_publication.php?tab=completed', 'good') ?>
        <?= crad_stat('Delayed', $data['delayed'], $data['at_risk'] . ' more at risk', 'research_proposals.php?tab=tracking', $data['delayed'] ? 'bad' : 'good') ?>
        <?= crad_stat('Approval rate', $data['approval_rate'] === null ? '—' : $data['approval_rate'] . '%', 'Of decided proposals', null, 'info') ?>
        <?= crad_stat('Avg. first decision', $data['avg_review_days'] === null ? '—' : $data['avg_review_days'] . ' d', 'Target ' . crad_setting_int('review_days', 14) . ' days') ?>
    </div>
    <div class="crad-chart-grid">
        <section class="crad-chart-card"><h3>Submissions, approvals and completions</h3><p class="crad-muted crad-small">Last 12 months</p><canvas id="trendChart" height="220"></canvas></section>
        <section class="crad-chart-card"><h3>Research status summary</h3><p class="crad-muted crad-small">Current status of projects in scope</p><canvas id="statusChart" height="220"></canvas></section>
    </div>
    <div class="crad-two-col crad-mt">
        <section class="crad-card">
            <h2>Delayed research activity</h2>
            <p class="crad-sub">Causes flagged by AI document tracking (warnings and critical items).</p>
            <?php if (!$data['delay_causes']): ?><p class="crad-muted">No delays recorded.</p><?php endif; ?>
            <div class="crad-bars">
                <?php $maxCause = max($data['delay_causes'] ?: [1]); foreach (array_slice($data['delay_causes'], 0, 8, true) as $code => $count): ?>
                    <div class="crad-bar-row"><span class="crad-bar-label"><?= e(ucfirst(crad_delay_cause_label($code))) ?></span><?= crad_progress((int) round($count / $maxCause * 100), 'warn') ?><strong><?= (int) $count ?></strong></div>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="crad-card">
            <h2>Funding and publication summary</h2>
            <dl class="crad-kv crad-mt">
                <div><dt>Funding requests</dt><dd><?= (int) $data['funding']['requests'] ?> (<?= (int) $data['funding']['pending'] ?> pending)</dd></div>
                <div><dt>Approved / not approved</dt><dd><?= (int) $data['funding']['approved'] ?> / <?= (int) $data['funding']['not_approved'] ?></dd></div>
                <div><dt>Approved amount</dt><dd><?= e(crad_money((float) $data['funding']['approved_amount'])) ?></dd></div>
                <div><dt>Requested amount</dt><dd><?= e(crad_money((float) $data['funding']['requested'])) ?></dd></div>
                <?php foreach (['Published', 'Accepted', 'Submitted', 'In Preparation'] as $status): ?>
                    <div><dt>Publications – <?= e($status) ?></dt><dd><?= (int) ($data['publications'][$status] ?? 0) ?></dd></div>
                <?php endforeach; ?>
                <div><dt>Defenses completed</dt><dd><?= (int) $data['defenses']['completed'] ?> (<?= (int) $data['defenses']['upcoming'] ?> upcoming)</dd></div>
            </dl>
        </section>
    </div>
    <script>
        (function () {
            if (!window.Chart) return;
            const months = <?= json_encode(array_values($data['months'])) ?>;
            new Chart(document.getElementById('trendChart'), {
                type: 'line',
                data: {
                    labels: months.map(m => m.label),
                    datasets: [
                        {label: 'Submitted', data: months.map(m => m.submitted), borderColor: '#2459b8', backgroundColor: 'rgba(36,89,184,.12)', fill: true, tension: .3},
                        {label: 'Approved', data: months.map(m => m.approved), borderColor: '#1f8a5b', tension: .3},
                        {label: 'Completed', data: months.map(m => m.completed), borderColor: '#6b3fb8', tension: .3}
                    ]
                },
                options: {responsive: true, plugins: {legend: {position: 'bottom'}}, scales: {y: {beginAtZero: true, ticks: {precision: 0}}}}
            });
            const status = <?= json_encode($data['by_status']) ?>;
            const colors = {'Submitted': '#5b8def', 'Under Review': '#2459b8', 'For Revision': '#e3a21a', 'Resubmitted': '#8fb0f0', 'Approved': '#1f8a5b', 'Completed': '#6b3fb8'};
            new Chart(document.getElementById('statusChart'), {
                type: 'doughnut',
                data: {labels: Object.keys(status), datasets: [{data: Object.values(status), backgroundColor: Object.keys(status).map(k => colors[k] || '#9aa6b5')}]},
                options: {responsive: true, plugins: {legend: {position: 'bottom'}}}
            });
        })();
    </script>

<?php elseif ($tab === 'programs'): ?>
    <?php foreach (['by_department' => 'Department', 'by_program' => 'Academic program', 'by_term' => 'Academic year and semester'] as $key => $label): ?>
        <section class="crad-card">
            <h2>Monitoring by <?= e(strtolower($label)) ?></h2>
            <?php if (!$data[$key]): ?><?= crad_empty('No data for the selected filters') ?><?php else: ?>
            <div class="crad-table-wrap"><table class="crad-table">
                <thead><tr><th><?= e($label) ?></th><th>Total</th><th>Active</th><th>For revision</th><th>Approved</th><th>Completed</th><th>Delayed</th><th style="width:22%">Completion</th></tr></thead>
                <tbody>
                <?php foreach ($data[$key] as $row): ?>
                    <tr>
                        <td><strong><?= e($row['name']) ?></strong></td><td><?= (int) $row['total'] ?></td><td><?= (int) $row['active'] ?></td><td><?= (int) $row['for_revision'] ?></td>
                        <td><?= (int) $row['approved'] ?></td><td><?= (int) $row['completed'] ?></td><td><?= (int) $row['delayed'] ? crad_badge((string) (int) $row['delayed'], 'bad') : '0' ?></td>
                        <td><div style="display:flex;gap:8px;align-items:center"><?= crad_progress($pct($row['completed'], $row['total']), 'good') ?><span class="crad-small"><?= $pct($row['completed'], $row['total']) ?>%</span></div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
    <section class="crad-card">
        <h2>Milestones and pending activities</h2>
        <div class="crad-table-wrap"><table class="crad-table">
            <thead><tr><th>Milestone</th><th>Completed</th><th>Pending</th><th>Overdue</th></tr></thead>
            <tbody><?php foreach ($data['milestones'] as $row): ?>
                <tr><td><?= e($row['label']) ?></td><td><?= (int) $row['done'] ?></td><td><?= (int) $row['pending'] ?></td><td><?= (int) $row['overdue'] ? crad_badge((string) (int) $row['overdue'], 'bad') : '0' ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </section>

<?php elseif ($tab === 'workload'): ?>
    <div class="crad-stats">
        <?= crad_stat('Avg. first decision', $data['avg_review_days'] === null ? '—' : $data['avg_review_days'] . ' days') ?>
        <?= crad_stat('Avg. submission → approval', $data['avg_approval_days'] === null ? '—' : $data['avg_approval_days'] . ' days') ?>
        <?= crad_stat('Avg. approval → completion', $data['avg_completion_days'] === null ? '—' : $data['avg_completion_days'] . ' days') ?>
        <?= crad_stat('Revision requests', (int) $data['revisions']['total'], (int) $data['revisions']['open'] . ' open · ' . (int) $data['revisions']['overdue'] . ' overdue', null, (int) $data['revisions']['overdue'] ? 'bad' : '') ?>
        <?= crad_stat('Avg. days to revise', $data['revisions']['avg_days'] === null ? '—' : round((float) $data['revisions']['avg_days'], 1) . ' days') ?>
        <?= crad_stat('Defense revisions', (int) $data['revisions']['from_defense'], 'Forwarded from Module 6') ?>
    </div>
    <section class="crad-card">
        <div class="crad-card-head"><div><h2>Adviser and panel workload summary</h2><p>Active advisees and panel seats against each adviser's capacity.</p></div><?= crad_export_buttons('workload', [], 'Export') ?></div>
        <div class="crad-table-wrap"><table class="crad-table">
            <thead><tr><th>Adviser</th><th>Department</th><th style="width:22%">Advisees</th><th style="width:22%">Panels</th><th>Upcoming defenses</th><th>Completed advised</th><th>Availability</th></tr></thead>
            <tbody>
            <?php foreach ($data['workload'] as $row): $a = $pct($row['advisees'], $row['max_advisees']); $p = $pct($row['panels'], $row['max_panels']); ?>
                <tr>
                    <td><strong><?= e($row['name']) ?></strong></td><td class="crad-small"><?= e($row['department']) ?></td>
                    <td><?= crad_progress(min(100, $a), $a >= 100 ? 'bad' : ($a >= 80 ? 'warn' : 'good')) ?><span class="crad-small"><?= (int) $row['advisees'] ?>/<?= (int) $row['max_advisees'] ?></span></td>
                    <td><?= crad_progress(min(100, $p), $p >= 100 ? 'bad' : ($p >= 80 ? 'warn' : 'good')) ?><span class="crad-small"><?= (int) $row['panels'] ?>/<?= (int) $row['max_panels'] ?></span></td>
                    <td><?= (int) $row['defenses'] ?></td><td><?= (int) $row['completed_advised'] ?></td><td><?= crad_badge($row['availability_status']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
    <section class="crad-card">
        <h2>Research activity and publication output</h2>
        <div class="crad-table-wrap"><table class="crad-table">
            <thead><tr><th>Program</th><th>Projects</th><th>Completed</th><th>Published outputs</th></tr></thead>
            <tbody><?php foreach ($data['by_program'] as $row): ?>
                <tr><td><?= e($row['name']) ?></td><td><?= (int) $row['total'] ?></td><td><?= (int) $row['completed'] ?></td><td><?= (int) ($data['publications_by_program'][$row['name']] ?? 0) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </section>

<?php elseif ($tab === 'reports'): ?>
    <section class="crad-card">
        <h2>Report generation</h2>
        <p class="crad-sub">Each report uses the filters above and your access scope. Download as PDF or spreadsheet (CSV, opens in Excel). Every export is recorded in the audit log.</p>
        <?php
        $reports = [
            'report_status' => ['Research status and progress report', 'Every project with status, milestone progress, AI risk assessment, adviser and last activity.'],
            'report_program' => ['Program and department report', 'Totals, active, approved, completed and delayed projects per department and academic program.'],
            'workload' => ['Adviser and panel workload report', 'Advisees, panel seats, capacity, upcoming defenses and availability per adviser.'],
            'report_funding' => ['Funding report', 'Funding requests with requested and approved amounts and decisions.'],
            'publications' => ['Publication report', 'Publication records with venue, date, status and DOI/link.'],
            'report_delays' => ['Delayed and pending activity report', 'Every item flagged by AI document tracking, most urgent first.'],
        ];
        foreach ($reports as $dataset => [$title, $description]): ?>
            <div class="crad-list-row" style="align-items:center">
                <div><div class="crad-list-title"><?= e($title) ?></div><div class="crad-list-meta"><?= e($description) ?></div></div>
                <?= crad_export_buttons($dataset, $filters, '') ?>
            </div>
        <?php endforeach; ?>
    </section>

<?php elseif ($tab === 'ai'): ?>
    <section class="crad-card crad-ai-panel">
        <div class="crad-card-head">
            <div><h2>AI-based research analytics</h2><p>Patterns, trends, delays and workload imbalances found in the recorded research data.</p></div>
            <span class="crad-ai-tag">✦ AI capability 3 of 3</span>
        </div>
        <div class="crad-ai-summary"><strong>Analytical summary.</strong> <?= e($ai['summary']) ?></div>
        <?= crad_ai_note('This analysis is generated only from available and recorded data. Authorized personnel should review and interpret the results before using them for official decisions.') ?>
        <?= crad_insight_list($ai['insights']) ?>
        <div class="crad-form-actions"><?= crad_export_buttons('report_ai', $filters, 'Export analysis') ?></div>
    </section>
<?php endif; ?>
<?php
crad_page_end();
