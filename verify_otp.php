<?php

require_once 'db.php';
require_once __DIR__ . '/includes/otp.php';
require_once __DIR__ . '/includes/login_loading.php';

if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

// No pending login: back to the sign-in page.
if (empty($_SESSION['pending_user_id']) || empty($_SESSION['otp_hash'])) {
    header('Location: login.php');
    exit;
}

$error = '';
$notice = '';

function crad_pending_user(PDO $pdo): ?array
{
    $statement = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $statement->execute([(int) $_SESSION['pending_user_id']]);

    return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? 'verify';
    $pendingUser = crad_pending_user($pdo);

    if (!$pendingUser || $pendingUser['status'] !== 'Active') {
        crad_otp_clear();
        header('Location: login.php?disabled=1');
        exit;
    }

    if ($action === 'resend') {

        $wait = OTP_RESEND_COOLDOWN - (time() - (int) ($_SESSION['otp_last_sent'] ?? 0));
        if ($wait > 0) {
            $error = 'Please wait ' . $wait . ' seconds before requesting a new code.';
        } else {
            [$sent, $otpError] = crad_otp_issue($pendingUser);
            $sent ? $notice = 'A new code was sent to ' . ($_SESSION['otp_email_masked'] ?? 'your email') . '.' : $error = $otpError;
        }

    } else {

        [$status, $message] = crad_otp_verify((string) ($_POST['otp'] ?? ''));

        if ($status === 'ok') {
            crad_otp_clear();
            crad_complete_login($pendingUser);
            crad_render_login_loading($_SESSION['username']);
        }

        crad_audit('otp.' . $status, 'auth', $message, $pendingUser);

        if ($status === 'locked' || ($status === 'expired' && empty($_SESSION['otp_hash']))) {
            crad_otp_clear();
            header('Location: login.php');
            exit;
        }

        $error = $message;
    }
}

$secondsLeft = max(0, (int) ($_SESSION['otp_expires'] ?? 0) - time());
$resendWait = max(0, OTP_RESEND_COOLDOWN - (time() - (int) ($_SESSION['otp_last_sent'] ?? 0)));
$maskedEmail = $_SESSION['otp_email_masked'] ?? 'your registered email';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#173b78">
    <title>Verify sign-in | CRAD Research Management System</title>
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
                    <span class="login-eyebrow">CRAD OFFICE PORTAL</span>
                    <span class="login-brand-subtitle">College Registrar &amp; Admissions</span>
                </div>
            </div>

            <p class="login-kicker">TWO-STEP VERIFICATION</p>
            <h1>Enter your sign-in code</h1>
            <p class="login-intro">We sent a 6-digit code to <strong><?= e($maskedEmail) ?></strong>.</p>

            <?php if ($notice): ?>
                <div class="login-notice" role="status" aria-live="polite"><?= e($notice) ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="error-message" role="alert" aria-live="assertive"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST" class="login-form" autocomplete="off">
                <input type="hidden" name="action" value="verify">
                <label for="otp">One-time code</label>
                <input type="text" id="otp" name="otp" class="otp-input"
                       inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
                       autocomplete="one-time-code" placeholder="••••••" required autofocus>

                <p class="otp-timer" id="otpTimer" data-seconds="<?= $secondsLeft ?>" aria-live="polite">
                    Code expires in <strong id="otpCountdown"><?= sprintf('%d:%02d', intdiv($secondsLeft, 60), $secondsLeft % 60) ?></strong>
                </p>

                <button type="submit" class="login-button">
                    <span>Verify and sign in</span>
                    <span aria-hidden="true">→</span>
                </button>
            </form>

            <form method="POST" class="otp-resend">
                <input type="hidden" name="action" value="resend">
                <button type="submit" id="resendBtn" class="otp-resend-btn" data-wait="<?= $resendWait ?>" <?= $resendWait > 0 ? 'disabled' : '' ?>>
                    Resend code<?= $resendWait > 0 ? ' (' . $resendWait . 's)' : '' ?>
                </button>
                <a href="login.php" class="otp-back">Use a different account</a>
            </form>

            <div class="login-security-note">
                <span class="login-security-icon" aria-hidden="true">✓</span>
                <p><strong>Never share this code</strong><br>CRAD staff will never ask for your sign-in code.</p>
            </div>
        </div>
    </div>

    <div class="login-right">
        <div class="circle circle1"></div>
        <div class="circle circle2"></div>
        <div class="circle circle3"></div>

        <div class="login-hero">
            <span class="login-hero-label"><span></span> SECURE ACCESS</span>
            <h2>One more<br>step to<br><span>verify.</span></h2>
            <p class="login-hero-copy">Codes are valid for <?= (int) round(OTP_TTL / 60) ?> minutes and can only be used once.</p>
        </div>
    </div>
</div>

<script>
(function () {
    const timer = document.getElementById('otpTimer');
    const countdown = document.getElementById('otpCountdown');
    let seconds = parseInt(timer.dataset.seconds, 10) || 0;
    const tick = () => {
        if (seconds <= 0) {
            timer.innerHTML = '<strong>The code has expired.</strong> Request a new code below.';
            timer.classList.add('is-expired');
            return;
        }
        countdown.textContent = Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
        seconds--;
        setTimeout(tick, 1000);
    };
    tick();

    const resend = document.getElementById('resendBtn');
    let wait = parseInt(resend.dataset.wait, 10) || 0;
    const resendTick = () => {
        if (wait <= 0) {
            resend.disabled = false;
            resend.textContent = 'Resend code';
            return;
        }
        resend.textContent = 'Resend code (' + wait + 's)';
        wait--;
        setTimeout(resendTick, 1000);
    };
    resendTick();

    document.getElementById('otp').addEventListener('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 6);
    });
})();
</script>

</body>
</html>
