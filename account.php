<?php
/* User & Access Management – My account: profile updating, password change and recent sign-in activity (PDF 4.1). */
require_once 'db.php';
require_once 'includes/layout.php';

$user = crad_current_user();
$userId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    crad_require_post_token('account.php');
    $action = (string) ($_POST['form_action'] ?? '');
    $stored = $pdo->prepare('SELECT password FROM users WHERE id = ?');
    $stored->execute([$userId]);
    $hash = (string) $stored->fetchColumn();
    $current = (string) ($_POST['current_password'] ?? '');

    if (!password_verify($current, $hash)) {
        crad_audit('account.wrong_password', 'account', 'Wrong current password on ' . $action);
        crad_flash('error', 'Your current password is incorrect.');
        crad_redirect('account.php');
    }

    if ($action === 'update_profile') {
        $name = crad_post_str('full_name', 150);
        $email = crad_post_str('email', 150);
        if ($name === '') {
            crad_flash('error', 'Enter your full name.');
            crad_redirect('account.php');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            crad_flash('error', 'Enter a valid email address.');
            crad_redirect('account.php');
        }
        $initials = crad_initials($name);
        $pdo->prepare('UPDATE users SET full_name = ?, email = ?, avatar_initials = ? WHERE id = ?')->execute([$name, $email ?: null, $initials, $userId]);
        crad_audit('account.profile', 'account', 'Profile updated' . ($email !== (string) $user['email'] ? ' (email changed)' : ''));
        crad_flash('success', 'Your profile was updated.');
    } elseif ($action === 'change_password') {
        $password = (string) ($_POST['password'] ?? '');
        if (strlen($password) < 8) {
            crad_flash('error', 'The new password must be at least 8 characters.');
        } elseif ($password !== (string) ($_POST['password_confirm'] ?? '')) {
            crad_flash('error', 'The new passwords do not match.');
        } elseif (password_verify($password, $hash)) {
            crad_flash('error', 'Choose a password different from your current one.');
        } else {
            $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
            session_regenerate_id(true);
            crad_audit('account.password', 'account', 'Password changed');
            crad_notify([$userId], 'System', 'Password changed', 'Your CRAD password was changed on ' . date('M j, Y g:i A') . '.', 'account.php', 'account', null, true);
            crad_flash('success', 'Your password was changed.');
        }
    }
    crad_redirect('account.php');
}

$details = $pdo->prepare('SELECT last_login_at, last_login_ip, created_at, student_id FROM users WHERE id = ?');
$details->execute([$userId]);
$details = $details->fetch(PDO::FETCH_ASSOC);
$activity = $pdo->prepare(
    "SELECT action, details, ip_address, created_at FROM audit_logs
     WHERE (user_id = ? OR (user_id IS NULL AND username = ?)) AND (action LIKE 'login.%' OR action LIKE 'logout%' OR action LIKE 'session.%' OR action LIKE 'otp.%' OR action LIKE 'password.%' OR action LIKE 'account.%')
     ORDER BY created_at DESC LIMIT 12"
);
$activity->execute([$userId, $user['username']]);
$activity = $activity->fetchAll(PDO::FETCH_ASSOC);
$departments = crad_departments(false);
$programs = crad_programs(false);

crad_page_start('My Account');
echo crad_page_header('Supporting service · User & Access Management', 'My account', 'Your profile, password and recent sign-in activity.');
?>
<div class="crad-layout">
    <div>
        <section class="crad-card">
            <h2>Profile</h2>
            <form method="post" class="crad-mt">
                <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="update_profile">
                <div class="crad-form-grid">
                    <label class="crad-field">Full name<input type="text" name="full_name" maxlength="150" required value="<?= e($user['full_name']) ?>"></label>
                    <label class="crad-field">Email (for sign-in codes and notifications)<input type="email" name="email" maxlength="150" value="<?= e($user['email']) ?>"></label>
                    <label class="crad-field">Current password (to confirm)<input type="password" name="current_password" required autocomplete="current-password"></label>
                </div>
                <div class="crad-form-actions"><button class="crad-btn">Save profile</button></div>
            </form>
        </section>
        <section class="crad-card">
            <h2>Change password</h2>
            <form method="post" class="crad-mt">
                <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="change_password">
                <div class="crad-form-grid">
                    <label class="crad-field">Current password<input type="password" name="current_password" required autocomplete="current-password"></label>
                    <label class="crad-field">New password (min. 8 characters)<input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
                    <label class="crad-field">Confirm new password<input type="password" name="password_confirm" minlength="8" required autocomplete="new-password"></label>
                </div>
                <div class="crad-form-actions"><button class="crad-btn">Change password</button></div>
            </form>
        </section>
    </div>
    <aside>
        <section class="crad-card">
            <h2>Account</h2>
            <dl class="crad-kv crad-mt" style="grid-template-columns:1fr">
                <div><dt>Username</dt><dd><?= e($user['username']) ?></dd></div>
                <div><dt>User role</dt><dd><?= crad_badge($user['role'], 'info') ?><div class="crad-small crad-muted" style="margin-top:4px"><?= e(crad_roles()[$user['role']] ?? '') ?></div></dd></div>
                <?php if ($details['student_id']): ?><div><dt>Student no.</dt><dd><?= e($details['student_id']) ?></dd></div><?php endif; ?>
                <div><dt>Department</dt><dd><?= e($user['department_id'] ? ($departments[$user['department_id']]['name'] ?? '—') : 'Not assigned') ?></dd></div>
                <div><dt>Academic program</dt><dd><?= e($user['program_id'] ? ($programs[$user['program_id']]['name'] ?? '—') : 'Not assigned') ?></dd></div>
                <div><dt>Last sign-in</dt><dd><?= e(crad_datetime($details['last_login_at'])) ?><?= $details['last_login_ip'] ? ' · ' . e($details['last_login_ip']) : '' ?></dd></div>
                <div><dt>Account created</dt><dd><?= e(crad_date($details['created_at'])) ?></dd></div>
            </dl>
            <?php if (can('advisers.self')): ?><p class="crad-small crad-mt"><a href="adviser_panel_assignment.php?tab=mine">Update my adviser profile and availability →</a></p><?php endif; ?>
        </section>
        <section class="crad-card">
            <h2>Recent sign-in activity</h2>
            <?php if (!$activity): ?><p class="crad-muted crad-small">No recorded activity.</p><?php endif; ?>
            <ul class="crad-timeline crad-mt">
                <?php foreach ($activity as $row): ?>
                    <li class="<?= str_contains($row['action'], 'fail') || str_contains($row['action'], 'wrong') || str_contains($row['action'], 'locked') ? 'bad' : (str_starts_with($row['action'], 'login.success') ? 'good' : '') ?>">
                        <div class="crad-timeline-title"><?= e($row['action']) ?></div>
                        <div class="crad-timeline-meta"><?= e(crad_datetime($row['created_at'])) ?> · <?= e($row['ip_address'] ?: '') ?></div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    </aside>
</div>
<?php
crad_page_end();
