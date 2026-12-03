<?php
/** Shared page shell: sidebar, top bar (title, notifications, user) and assets. */

function crad_page_start(string $title, array $options = []): void
{
    $user = crad_current_user();
    $unread = $user ? crad_unread_count((int) $user['id']) : 0;
    $latest = $user ? crad_latest_notifications((int) $user['id'], 6) : [];
    $types = crad_notification_types();
    if ($user) {
        crad_notifications_sweep();
    }
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> | CRAD Research Management System</title>
    <link rel="icon" type="image/png" href="logo.png">
    <link rel="stylesheet" href="assets/style.css?v=crad3">
    <link rel="stylesheet" href="assets/crad-modules.css?v=2">
    <?php foreach ($options['head'] ?? [] as $headTag): ?>
        <?= $headTag ?>
    <?php endforeach; ?>
</head>
<body class="crad-app">
<?php include __DIR__ . '/sidebar.php'; ?>
<main class="main">
    <header class="crad-topbar">
        <button type="button" class="crad-icon-btn" onclick="toggleSidebar()" aria-label="Toggle navigation">☰</button>
        <div class="crad-topbar-title"><?= e($title) ?></div>
        <?php if ($user): ?>
            <div class="crad-topbar-right">
                <div class="crad-bell" data-crad-bell>
                    <button type="button" class="crad-icon-btn crad-bell-btn" aria-haspopup="true" aria-expanded="false"
                            aria-label="Notifications<?= $unread ? ', ' . $unread . ' unread' : '' ?>">
                        🔔<?php if ($unread): ?><span class="crad-bell-count"><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?>
                    </button>
                    <div class="crad-bell-menu" hidden>
                        <div class="crad-bell-head">
                            <strong>Notifications</strong>
                            <a href="notifications.php">View all</a>
                        </div>
                        <?php if (!$latest): ?>
                            <p class="crad-bell-empty">You have no notifications yet.</p>
                        <?php endif; ?>
                        <?php foreach ($latest as $item): ?>
                            <a class="crad-bell-item<?= $item['is_read'] ? '' : ' unread' ?>"
                               href="notifications.php?open=<?= (int) $item['id'] ?>">
                                <span aria-hidden="true"><?= $types[$item['notification_type']] ?? '🔔' ?></span>
                                <span>
                                    <strong><?= e($item['title']) ?></strong>
                                    <small><?= e(crad_truncate($item['message'], 90)) ?></small>
                                    <em><?= e(crad_datetime($item['notification_date'])) ?></em>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <a class="crad-user-chip" href="account.php" title="My account">
                    <span class="crad-avatar"><?= e(crad_initials((string) $user['full_name'])) ?></span>
                    <span class="crad-user-chip-text">
                        <strong><?= e($user['full_name']) ?></strong>
                        <small><?= e($user['role']) ?><?= crad_user_unit_label() !== '' ? ' · ' . e(crad_user_unit_label()) : '' ?></small>
                    </span>
                </a>
            </div>
        <?php endif; ?>
    </header>
    <section class="crad-page">
    <?= crad_flash_render() ?>
    <?php
}

function crad_page_end(array $scripts = []): void
{
    ?>
    </section>
    <footer class="crad-footer">CRAD Research Management System · Bestlink College of the Philippines</footer>
</main>
<script src="assets/app.js"></script>
<script src="assets/crad-ui.js?v=2"></script>
<?php foreach ($scripts as $script): ?>
    <?= $script ?>
<?php endforeach; ?>
</body>
</html>
    <?php
}

function crad_pager(int $page, int $totalPages, array $query): string
{
    if ($totalPages <= 1) {
        return '';
    }
    $html = '<nav class="crad-pager" aria-label="Pagination">';
    $start = max(1, $page - 3);
    $end = min($totalPages, $page + 3);
    if ($page > 1) {
        $html .= '<a href="?' . e(http_build_query(['page' => $page - 1] + $query)) . '">‹ Prev</a>';
    }
    for ($i = $start; $i <= $end; $i++) {
        $html .= $i === $page
            ? '<span class="current" aria-current="page">' . $i . '</span>'
            : '<a href="?' . e(http_build_query(['page' => $i] + $query)) . '">' . $i . '</a>';
    }
    if ($page < $totalPages) {
        $html .= '<a href="?' . e(http_build_query(['page' => $page + 1] + $query)) . '">Next ›</a>';
    }

    return $html . '</nav>';
}
