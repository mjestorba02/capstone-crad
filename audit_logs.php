<?php

require_once 'db.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/export_datasets.php';

require_permission('audit.view');

$filters = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'action' => (string) ($_GET['action'] ?? ''),
    'module' => (string) ($_GET['module'] ?? ''),
    'role' => (string) ($_GET['role'] ?? ''),
    'start_date' => (string) ($_GET['start_date'] ?? ''),
    'end_date' => (string) ($_GET['end_date'] ?? ''),
];

[$where, $params] = crad_audit_filters($filters);
$whereSql = crad_where($where);

$countStatement = $pdo->prepare('SELECT COUNT(*) FROM audit_logs' . $whereSql);
$countStatement->execute($params);
$total = (int) $countStatement->fetchColumn();
$perPage = 25;
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min(max(1, (int) ($_GET['page'] ?? 1)), $totalPages);

$statement = $pdo->prepare(
    "SELECT * FROM audit_logs{$whereSql} ORDER BY id DESC LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage)
);
$statement->execute($params);
$logs = $statement->fetchAll(PDO::FETCH_ASSOC);

$actions = $pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
$modules = $pdo->query('SELECT DISTINCT module FROM audit_logs WHERE module IS NOT NULL ORDER BY module')->fetchAll(PDO::FETCH_COLUMN);

$summary = [
    'Sign-ins (24h)' => (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'login.success' AND created_at >= NOW() - INTERVAL 1 DAY")->fetchColumn(),
    'Failed sign-ins (24h)' => (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action IN ('login.failed','otp.invalid','otp.locked') AND created_at >= NOW() - INTERVAL 1 DAY")->fetchColumn(),
    'Timeouts (24h)' => (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'session.timeout' AND created_at >= NOW() - INTERVAL 1 DAY")->fetchColumn(),
    'Blocked access (24h)' => (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'access.denied' AND created_at >= NOW() - INTERVAL 1 DAY")->fetchColumn(),
    'Exports (24h)' => (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'export.%' AND created_at >= NOW() - INTERVAL 1 DAY")->fetchColumn(),
];
$summaryLinks = [
    'Sign-ins (24h)' => ['action' => 'login.success'],
    'Failed sign-ins (24h)' => ['action' => 'login.failed'],
    'Timeouts (24h)' => ['action' => 'session.timeout'],
    'Blocked access (24h)' => ['action' => 'access.denied'],
    'Exports (24h)' => ['action' => 'export.*'],
];

function crad_action_class(string $action): string
{
    if (in_array($action, ['login.failed', 'access.denied', 'otp.locked', 'otp.send_failed', 'login.blocked', 'session.revoked'], true)) {
        return 'bad';
    }
    if (in_array($action, ['otp.invalid', 'otp.expired', 'session.timeout'], true)) {
        return 'warn';
    }
    if (in_array($action, ['login.success', 'otp.ok', 'user.create'], true)) {
        return 'good';
    }

    return 'info';
}

$filterQuery = array_filter($filters);

crad_page_start('Audit Logs');
?>
        <div class="crad-page-head">
            <div>
                <div class="crad-breadcrumb">Administration</div>
                <h1>Audit Logs</h1>
                <p>Sign-ins, timeouts, OTP checks, blocked access, record changes and exports.</p>
            </div>
            <?= crad_export_buttons('audit', $filterQuery) ?>
        </div>

        <div class="crad-analytics-grid" style="margin-bottom:18px">
            <?php foreach ($summary as $label => $value): ?>
                <a class="crad-metric" href="?<?= e(http_build_query(array_filter($summaryLinks[$label]) + ['start_date' => date('Y-m-d', strtotime('-1 day'))])) ?>">
                    <div class="crad-metric-label"><?= e($label) ?></div>
                    <div class="crad-metric-value"><?= number_format($value) ?></div>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="crad-card">
            <form method="GET" class="crad-grid" style="margin-bottom:14px">
                <label class="crad-field">Search
                    <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="User, details or IP">
                </label>
                <label class="crad-field">Action
                    <select name="action">
                        <option value="">All actions</option>
                        <?php foreach ($actions as $action): ?>
                            <option <?= $filters['action'] === $action ? 'selected' : '' ?>><?= e($action) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="crad-field">Module
                    <select name="module">
                        <option value="">All modules</option>
                        <?php foreach ($modules as $module): ?>
                            <option <?= $filters['module'] === $module ? 'selected' : '' ?>><?= e($module) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="crad-field">User type
                    <select name="role">
                        <option value="">All user types</option>
                        <?php foreach (array_keys(crad_roles()) as $role): ?>
                            <option <?= $filters['role'] === $role ? 'selected' : '' ?>><?= e($role) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="crad-field">From<input type="date" name="start_date" value="<?= e($filters['start_date']) ?>"></label>
                <label class="crad-field">To<input type="date" name="end_date" value="<?= e($filters['end_date']) ?>"></label>
                <div style="display:flex;gap:8px">
                    <button class="crad-btn" type="submit">Filter</button>
                    <a class="crad-btn secondary" href="audit_logs.php">Reset</a>
                </div>
            </form>

            <p class="crad-sub"><?= number_format($total) ?> event<?= $total === 1 ? '' : 's' ?></p>

            <div class="crad-table-wrap">
                <table class="crad-table">
                    <thead><tr><th>Date / time</th><th>User</th><th>Action</th><th>Module</th><th>Details</th><th>IP address</th></tr></thead>
                    <tbody>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td style="white-space:nowrap"><?= e(date('M j, Y g:i:s A', strtotime($log['created_at']))) ?></td>
                            <td><strong><?= e($log['username'] ?: '—') ?></strong><?php if ($log['role']): ?><div class="crad-list-meta"><?= e($log['role']) ?></div><?php endif; ?></td>
                            <td><span class="crad-badge <?= crad_action_class($log['action']) ?>"><?= e($log['action']) ?></span></td>
                            <td><?= e($log['module'] ?? '') ?></td>
                            <td style="max-width:420px"><?= e($log['details'] ?? '') ?></td>
                            <td style="white-space:nowrap"><?= e($log['ip_address'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$logs): ?>
                        <tr><td colspan="6" style="text-align:center;color:#7a8794;padding:24px">No events match these filters.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?= crad_pager($page, $totalPages, $filterQuery) ?>
        </div>
<?php
crad_page_end();
