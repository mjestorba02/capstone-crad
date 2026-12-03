<?php

require_once 'db.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/mailer.php';

require_permission('settings.manage');

$message = '';
$error = '';
$mailConfig = crad_mail_config();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'test_email') {
    if (!crad_csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Refresh the page and try again.';
    } else {
        $to = trim((string) ($_POST['test_to'] ?? ''));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address for the test.';
        } else {
            [$sent, $mailError] = crad_send_mail(
                $to,
                '',
                'CRAD SMTP test',
                '<p>This is a test message from the CRAD Research Management System. SMTP is working.</p>',
                'This is a test message from the CRAD Research Management System. SMTP is working.'
            );
            crad_audit($sent ? 'settings.smtp_test_ok' : 'settings.smtp_test_failed', 'settings', $sent ? 'Test email sent to ' . $to : $mailError);
            $sent ? $message = 'Test email sent to ' . $to . '.' : $error = 'SMTP test failed: ' . $mailError;
        }
    }
}

$settings = [
    ['Session timeout (inactivity)', (SESSION_IDLE_TIMEOUT / 60) . ' minutes', 'Active', 'good',
        'Users are signed out after ' . (SESSION_IDLE_TIMEOUT / 60) . ' minutes without keyboard or mouse activity. A warning appears ' . SESSION_IDLE_WARNING . ' seconds before.'],
    ['One-time password (OTP)', (OTP_TTL / 60) . ' minutes', crad_otp_enabled() ? 'Active' : 'Pending credentials', crad_otp_enabled() ? 'good' : 'warn',
        crad_otp_enabled()
            ? 'A 6-digit code is emailed after the password step. ' . OTP_MAX_ATTEMPTS . ' attempts allowed; resend after ' . OTP_RESEND_COOLDOWN . ' seconds.'
            : 'Turns on automatically once SMTP credentials are added to config/mail.php. Until then users sign in with password only.'],
    ['Email verification', (EMAIL_VERIFICATION_TTL / 60) . ' minutes', 'On hold', 'info',
        'Awaiting client confirmation before implementation.'],
    ['Role-based access control', count(crad_roles()) . ' user types', 'Active', 'good',
        'Every page, form submission and export is checked against the user type permission matrix.'],
    ['Audit logging', 'All events', 'Active', 'good',
        'Sign-ins, failures, timeouts, OTP checks, blocked access, record changes and exports are recorded.'],
];

crad_page_start('Security Settings');
?>
        <div class="crad-page-head">
            <div>
                <div class="crad-breadcrumb">Administration</div>
                <h1>Security Settings</h1>
                <p>Status of sign-in protection and email delivery. Values are set in <code>config/security.php</code> and <code>config/mail.php</code>.</p>
            </div>
        </div>

        <?php if ($message): ?><div class="crad-alert good" role="status"><?= e($message) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="crad-alert bad" role="alert"><?= e($error) ?></div><?php endif; ?>

        <div class="crad-card">
            <h2>Protection overview</h2>
            <p class="crad-sub">Current security controls.</p>
            <div class="crad-table-wrap">
                <table class="crad-table">
                    <thead><tr><th>Control</th><th>Setting</th><th>Status</th><th>Details</th></tr></thead>
                    <tbody>
                    <?php foreach ($settings as [$label, $value, $status, $class, $detail]): ?>
                        <tr>
                            <td><strong><?= e($label) ?></strong></td>
                            <td style="white-space:nowrap"><?= e($value) ?></td>
                            <td><span class="crad-badge <?= $class ?>"><?= e($status) ?></span></td>
                            <td><?= e($detail) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="crad-card">
            <h2>SMTP email (OTP delivery)</h2>
            <p class="crad-sub">Credentials are kept in <code>config/mail.php</code>, which is blocked from web access. The password is never shown here.</p>
            <div class="crad-table-wrap">
                <table class="crad-table">
                    <tbody>
                    <tr><th>Host</th><td><?= e($mailConfig['host'] ?? '') ?: '<span class="crad-badge warn">Not set</span>' ?></td></tr>
                    <tr><th>Port / encryption</th><td><?= e(($mailConfig['port'] ?? '') . ' / ' . strtoupper((string) ($mailConfig['encryption'] ?? ''))) ?></td></tr>
                    <tr><th>Username</th><td><?= e($mailConfig['username'] ?? '') ?: '<span class="crad-badge warn">Not set</span>' ?></td></tr>
                    <tr><th>Password</th><td><?= !empty($mailConfig['password']) ? '<span class="crad-badge good">Set</span>' : '<span class="crad-badge warn">Not set</span>' ?></td></tr>
                    <tr><th>Sender</th><td><?= e(($mailConfig['from_name'] ?? '') . ' <' . (($mailConfig['from_email'] ?? '') ?: ($mailConfig['username'] ?? '')) . '>') ?></td></tr>
                    </tbody>
                </table>
            </div>

            <?php if (crad_mail_configured()): ?>
                <form method="POST" class="crad-grid" style="margin-top:14px">
                    <input type="hidden" name="csrf_token" value="<?= e(crad_csrf_token()) ?>">
                    <input type="hidden" name="action" value="test_email">
                    <label class="crad-field">Send a test email to
                        <input type="email" name="test_to" required value="<?= e(crad_current_user()['email'] ?? '') ?>">
                    </label>
                    <div><button class="crad-btn" type="submit">Send test email</button></div>
                </form>
            <?php else: ?>
                <div class="crad-alert warn" style="margin-top:14px">
                    Pending: add the SMTP host, username and password to <code>config/mail.php</code>. OTP sign-in will turn on automatically.
                </div>
            <?php endif; ?>
        </div>
<?php
crad_page_end();
