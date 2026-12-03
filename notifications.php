<?php
/* Notification & Communication Service – notification center with read/unread status and history (PDF 4.2). */
require_once 'db.php';
require_once 'includes/layout.php';

$userId = (int) $_SESSION['user_id'];

// Opening a notification marks it read and follows its link.
$openId = crad_get_int('open');
if ($openId) {
    $row = $pdo->prepare('SELECT link FROM notifications WHERE id = ? AND user_id = ?');
    $row->execute([$openId, $userId]);
    $link = $row->fetchColumn();
    $pdo->prepare('UPDATE notifications SET is_read = 1, read_at = COALESCE(read_at, NOW()) WHERE id = ? AND user_id = ?')->execute([$openId, $userId]);
    $safe = is_string($link) && preg_match('#^[a-z_]+\.php(\?[^\s<>"]*)?$#i', $link) ? $link : 'notifications.php';
    crad_redirect($safe);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    crad_require_post_token('notifications.php');
    $action = (string) ($_POST['form_action'] ?? '');
    if ($action === 'read_all') {
        $pdo->prepare('UPDATE notifications SET is_read = 1, read_at = COALESCE(read_at, NOW()) WHERE user_id = ? AND is_read = 0')->execute([$userId]);
        crad_flash('success', 'All notifications marked as read.');
    } elseif ($action === 'toggle') {
        $pdo->prepare('UPDATE notifications SET is_read = 1 - is_read, read_at = IF(is_read = 1, NULL, NOW()) WHERE id = ? AND user_id = ?')
            ->execute([crad_post_int('notification_id'), $userId]);
    }
    crad_redirect('notifications.php?' . http_build_query(array_filter(['filter' => crad_post_str('filter', 10), 'type' => crad_post_str('type', 30)])));
}

$filter = in_array(crad_get_str('filter', 10), ['unread', 'read'], true) ? crad_get_str('filter', 10) : '';
$type = crad_get_str('type', 30);
$where = ['user_id = ?'];
$params = [$userId];
if ($filter !== '') {
    $where[] = 'is_read = ?';
    $params[] = $filter === 'read' ? 1 : 0;
}
if ($type !== '') {
    $where[] = 'notification_type = ?';
    $params[] = $type;
}
$perPage = 25;
$page = max(1, crad_get_int('page'));
$total = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE ' . implode(' AND ', $where));
$total->execute($params);
$total = (int) $total->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$rows = $pdo->prepare('SELECT * FROM notifications WHERE ' . implode(' AND ', $where) . ' ORDER BY notification_date DESC, id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage));
$rows->execute($params);
$rows = $rows->fetchAll(PDO::FETCH_ASSOC);
$types = $pdo->prepare('SELECT notification_type, COUNT(*) FROM notifications WHERE user_id = ? GROUP BY notification_type ORDER BY notification_type');
$types->execute([$userId]);
$typeCounts = $types->fetchAll(PDO::FETCH_KEY_PAIR);
$unread = crad_unread_count($userId);
$icons = crad_notification_types();
$emailOn = crad_email_notifications_enabled();

crad_page_start('Notifications');
echo crad_page_header('Supporting service', 'Notification center', 'Proposal, requirement, revision, assignment, funding, document, completion and defense notifications, plus deadline reminders.',
    $unread ? '<form method="post" class="crad-inline-form">' . crad_csrf_field() . '<input type="hidden" name="form_action" value="read_all"><button class="crad-btn secondary">Mark all as read</button></form>' : '');
?>
<div class="crad-stats">
    <?= crad_stat('Unread', $unread, '', '?filter=unread', $unread ? 'info' : 'good') ?>
    <?= crad_stat('All notifications', array_sum($typeCounts), 'History', '?') ?>
    <?= crad_stat('Email copies', $emailOn ? 'On' : 'Off', $emailOn ? 'Sent through SMTP' : 'SMTP not configured', null, $emailOn ? 'good' : '') ?>
</div>
<section class="crad-card">
    <form method="get" class="crad-filters">
        <label class="crad-field">Show<select name="filter" data-autosubmit><?= crad_options(['' => 'All', 'unread' => 'Unread', 'read' => 'Read'], $filter, true) ?></select></label>
        <label class="crad-field">Type<select name="type" data-autosubmit><?= crad_options(array_combine(array_keys($typeCounts), array_map(static fn($k, $v) => $k . ' (' . $v . ')', array_keys($typeCounts), $typeCounts)), $type, true, 'All types') ?></select></label>
    </form>
    <?php if (!$rows): ?><?= crad_empty('No notifications', 'You will be notified about activity on your research records, assignments and deadlines.', '🔔') ?><?php endif; ?>
    <?php foreach ($rows as $row): ?>
        <div class="crad-note-row<?= $row['is_read'] ? '' : ' unread' ?>">
            <div class="crad-note-icon" aria-hidden="true"><?= $icons[$row['notification_type']] ?? '🔔' ?></div>
            <div class="crad-note-body">
                <div class="crad-note-title"><?= $row['is_read'] ? '' : '<span class="crad-badge info">New</span> ' ?><?= e($row['title']) ?></div>
                <div class="crad-note-text"><?= e($row['message']) ?></div>
                <div class="crad-note-meta"><?= e($row['notification_type']) ?> · <?= e(crad_datetime($row['notification_date'])) ?><?= $row['read_at'] ? ' · read ' . e(crad_datetime($row['read_at'])) : '' ?><?= $row['email_status'] === 'sent' ? ' · emailed' : '' ?></div>
            </div>
            <div style="display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end">
                <?php if ($row['link']): ?><a class="crad-btn small" href="?open=<?= (int) $row['id'] ?>">Open</a><?php endif; ?>
                <form method="post" class="crad-inline-form"><?= crad_csrf_field() ?><input type="hidden" name="form_action" value="toggle"><input type="hidden" name="notification_id" value="<?= (int) $row['id'] ?>"><input type="hidden" name="filter" value="<?= e($filter) ?>"><input type="hidden" name="type" value="<?= e($type) ?>">
                    <button class="crad-btn secondary small"><?= $row['is_read'] ? 'Mark unread' : 'Mark read' ?></button></form>
            </div>
        </div>
    <?php endforeach; ?>
    <?= crad_pager($page, $pages, array_filter(['filter' => $filter, 'type' => $type])) ?>
</section>
<?php
crad_page_end();
