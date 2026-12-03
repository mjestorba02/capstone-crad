<?php
/*
| Password recovery (CRADRevised.pdf 4.1 – User & Access Management).
| 1. The user enters a username or email. If an active account with an email exists,
|    a 6-digit code is emailed through SMTP (valid OTP_TTL seconds, limited attempts).
| 2. The user enters the code and a new password.
| Responses never reveal whether an account exists.
*/
require_once 'db.php';
require_once __DIR__ . '/includes/mailer.php';

if (isset($_SESSION['user_id'])) {
    header('Location: account.php');
    exit;
}

const CRAD_RESET_MAX_ATTEMPTS = 5;

function crad_reset_secret(): string
{
    $secret = crad_setting('app_secret');
    if (!$secret) {
        $secret = bin2hex(random_bytes(32));
        crad_setting_save('app_secret', $secret);
    }

    return $secret;
}

function crad_reset_hash(int $userId, string $code): string
{
    return hash_hmac('sha256', $userId . '|' . $code, crad_reset_secret());
}

$step = !empty($_SESSION['reset_user_id']) ? 'verify' : 'request';
$error = '';
$notice = '';
$mailReady = crad_mail_configured();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!crad_csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Please try again.';
    } elseif (($_POST['action'] ?? '') === 'restart') {
        unset($_SESSION['reset_user_id'], $_SESSION['reset_sent_at'], $_SESSION['reset_masked']);
        $step = 'request';
    } elseif (($_POST['action'] ?? '') === 'request') {
        $identity = trim((string) ($_POST['identity'] ?? ''));
        $lastSent = (int) ($_SESSION['reset_last_request'] ?? 0);
        if (!$mailReady) {
            $error = 'Password recovery by email is not available yet. Please ask the CRAD administrator to reset your password.';
        } elseif ($identity === '') {
            $error = 'Enter your username or email address.';
        } elseif (time() - $lastSent < OTP_RESEND_COOLDOWN) {
            $error = 'Please wait ' . (OTP_RESEND_COOLDOWN - (time() - $lastSent)) . ' seconds before requesting another code.';
        } else {
            $_SESSION['reset_last_request'] = time();
            $find = $pdo->prepare("SELECT * FROM users WHERE (username = ? OR email = ?) AND status = 'Active' LIMIT 1");
            $find->execute([$identity, $identity]);
            $account = $find->fetch(PDO::FETCH_ASSOC);
            if ($account && filter_var((string) $account['email'], FILTER_VALIDATE_EMAIL)) {
                $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$account['id']]);
                $pdo->prepare('INSERT INTO password_resets (user_id, code_hash, expires_at, ip_address) VALUES (?, ?, ?, ?)')
                    ->execute([$account['id'], crad_reset_hash((int) $account['id'], $code), date('Y-m-d H:i:s', time() + OTP_TTL), substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]);
                $minutes = (int) round(OTP_TTL / 60);
                $html = '<div style="font-family:Arial,sans-serif;color:#1f2a3d"><h2 style="color:#173b78">Password reset code</h2>'
                    . '<p>Use this code to reset your CRAD password. It expires in ' . $minutes . ' minutes.</p>'
                    . '<p style="font-size:28px;font-weight:bold;letter-spacing:6px">' . $code . '</p>'
                    . '<p style="color:#5b6779">If you did not request a password reset, ignore this email. Your password stays the same.</p></div>';
                [$sent] = crad_send_mail($account['email'], $account['full_name'], 'CRAD password reset code', $html,
                    "Your CRAD password reset code is $code. It expires in $minutes minutes.");
                crad_audit($sent ? 'password.reset_requested' : 'password.reset_mail_failed', 'auth', 'Password reset code ' . ($sent ? 'sent' : 'could not be sent'), $account);
                $_SESSION['reset_user_id'] = (int) $account['id'];
                $_SESSION['reset_masked'] = 'the email address on file';
            } else {
                crad_audit('password.reset_unknown', 'auth', 'Reset requested for an unknown or inactive account: ' . mb_substr($identity, 0, 100), ['username' => mb_substr($identity, 0, 100)]);
                $_SESSION['reset_user_id'] = -1;
                $_SESSION['reset_masked'] = 'the email address on file';
            }
            $_SESSION['reset_sent_at'] = time();
            $step = 'verify';
            $notice = 'If an active account matches, a 6-digit code was sent to ' . $_SESSION['reset_masked'] . '. It expires in ' . (int) round(OTP_TTL / 60) . ' minutes.';
        }
    } elseif (($_POST['action'] ?? '') === 'reset' && $step === 'verify') {
        $userId = (int) $_SESSION['reset_user_id'];
        $code = preg_replace('/\D/', '', (string) ($_POST['code'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        $reset = null;
        if ($userId > 0) {
            $latest = $pdo->prepare('SELECT * FROM password_resets WHERE user_id = ? AND used_at IS NULL ORDER BY id DESC LIMIT 1');
            $latest->execute([$userId]);
            $reset = $latest->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if (strlen($password) < 8) {
            $error = 'The new password must be at least 8 characters.';
        } elseif ($password !== $confirm) {
            $error = 'The passwords do not match.';
        } elseif (!$reset || strtotime($reset['expires_at']) < time()) {
            $error = 'The code has expired. Request a new one.';
        } elseif ((int) $reset['attempts'] >= CRAD_RESET_MAX_ATTEMPTS) {
            $error = 'Too many incorrect attempts. Request a new code.';
        } elseif (!hash_equals($reset['code_hash'], crad_reset_hash($userId, $code))) {
            $pdo->prepare('UPDATE password_resets SET attempts = attempts + 1 WHERE id = ?')->execute([$reset['id']]);
            $left = CRAD_RESET_MAX_ATTEMPTS - (int) $reset['attempts'] - 1;
            $error = 'Incorrect code.' . ($left > 0 ? ' ' . $left . ' attempt(s) left.' : ' Request a new code.');
        } else {
            $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?')->execute([$reset['id']]);
            crad_audit('password.reset', 'auth', 'Password reset with an emailed code', ['id' => $userId]);
            crad_notify([$userId], 'System', 'Password changed', 'Your CRAD password was reset on ' . date('M j, Y g:i A') . '. If this was not you, contact the CRAD administrator.', 'account.php', 'account', null, true);
            unset($_SESSION['reset_user_id'], $_SESSION['reset_sent_at'], $_SESSION['reset_masked']);
            header('Location: login.php?reset=1');
            exit;
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#173b78">
    <title>Reset password | CRAD Research Management System</title>
    <link rel="icon" type="image/png" href="logo.png">
    <link rel="stylesheet" href="assets/style.css?v=crad-login">
</head>
<body class="login-page">
<div class="login-container">
    <div class="login-left">
        <div class="login-form-wrap">
            <div class="login-brand">
                <img src="logo.png" alt="CRAD Logo" class="login-logo">
                <div>
                    <span class="login-eyebrow">CRAD RESEARCH MANAGEMENT SYSTEM</span>
                    <span class="login-brand-subtitle">Bestlink College of the Philippines</span>
                </div>
            </div>
            <p class="login-kicker">ACCOUNT RECOVERY</p>
            <h1><?= $step === 'verify' ? 'Enter your reset code' : 'Reset your password' ?></h1>
            <p class="login-intro"><?= $step === 'verify'
                ? 'Enter the 6-digit code from your email and choose a new password.'
                : 'Enter your username or email. We will email you a one-time code to set a new password.' ?></p>

            <?php if (!$mailReady && $step === 'request'): ?>
                <div class="login-notice" role="status">Email delivery is not configured yet, so password recovery by email is unavailable. Please ask the CRAD administrator to reset your password in User Management.</div>
            <?php endif; ?>
            <?php if ($notice): ?><div class="login-notice" role="status"><?= e($notice) ?></div><?php endif; ?>
            <?php if ($error): ?><div class="error-message" role="alert"><?= e($error) ?></div><?php endif; ?>

            <?php if ($step === 'request'): ?>
                <form method="POST" class="login-form">
                    <input type="hidden" name="csrf_token" value="<?= e(crad_csrf_token()) ?>">
                    <input type="hidden" name="action" value="request">
                    <label for="identity">Username or email</label>
                    <input type="text" id="identity" name="identity" autocomplete="username" autocapitalize="none" spellcheck="false" required>
                    <button type="submit" class="login-button"<?= $mailReady ? '' : ' disabled' ?>><span>Send reset code</span><span aria-hidden="true">→</span></button>
                </form>
            <?php else: ?>
                <form method="POST" class="login-form">
                    <input type="hidden" name="csrf_token" value="<?= e(crad_csrf_token()) ?>">
                    <input type="hidden" name="action" value="reset">
                    <label for="code">6-digit code</label>
                    <input type="text" id="code" name="code" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code" required class="otp-input">
                    <label for="password">New password (at least 8 characters)</label>
                    <input type="password" id="password" name="password" minlength="8" autocomplete="new-password" required>
                    <label for="password_confirm">Confirm new password</label>
                    <input type="password" id="password_confirm" name="password_confirm" minlength="8" autocomplete="new-password" required>
                    <button type="submit" class="login-button"><span>Set new password</span><span aria-hidden="true">→</span></button>
                </form>
                <form method="POST" style="margin-top:10px">
                    <input type="hidden" name="csrf_token" value="<?= e(crad_csrf_token()) ?>">
                    <input type="hidden" name="action" value="restart">
                    <button type="submit" class="otp-resend-btn">Use a different account or request a new code</button>
                </form>
            <?php endif; ?>
            <p style="margin-top:18px"><a href="login.php" class="otp-back">← Back to sign in</a></p>
        </div>
    </div>
    <div class="login-right">
        <div class="circle circle1"></div><div class="circle circle2"></div><div class="circle circle3"></div>
        <div class="login-hero">
            <span class="login-hero-label"><span></span> SECURE ACCESS</span>
            <h2>Recover<br>your account<br><span>safely.</span></h2>
            <p class="login-hero-copy">Codes expire after <?= (int) round(OTP_TTL / 60) ?> minutes and can only be used once.</p>
        </div>
    </div>
</div>
</body>
</html>
