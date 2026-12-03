<?php

require_once 'db.php';
require_once __DIR__ . '/includes/otp.php';
require_once __DIR__ . '/includes/login_loading.php';

if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit;
}

$error = "";
$notice = "";

if (isset($_GET['timeout'])) {
    $notice = "You were signed out after " . (int) round(SESSION_IDLE_TIMEOUT / 60) . " minutes of inactivity. Please sign in again.";
} elseif (isset($_GET['disabled'])) {
    $error = "Your account is not active. Please contact the CRAD administrator.";
} elseif (isset($_GET['logged_out'])) {
    $notice = "You have been signed out.";
} elseif (isset($_GET['reset'])) {
    $notice = "Your password was changed. Sign in with your new password.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // A new sign-in attempt cancels any pending OTP verification.
    crad_otp_clear();

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare(
        "SELECT * FROM users WHERE username = ?"
    );

    $stmt->execute([$username]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user['password'])) {

        if (($user['status'] ?? 'Active') !== 'Active') {

            crad_audit('login.blocked', 'auth', 'Account status: ' . $user['status'], $user);
            $error = "Your account is " . strtolower($user['status']) . ". Please contact the CRAD administrator.";

        } elseif (crad_otp_enabled()) {

            [$sent, $otpError] = crad_otp_issue($user);
            if ($sent) {
                header("Location: verify_otp.php");
                exit;
            }
            $error = $otpError;

        } else {

            crad_complete_login($user);
            crad_render_login_loading($_SESSION['username']);

        }

    } else {

        crad_audit('login.failed', 'auth', 'Invalid credentials for "' . mb_substr($username, 0, 100) . '"', ['username' => mb_substr($username, 0, 100)]);
        $error = "Invalid username or password.";

    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width, initial-scale=1.0">

<meta name="theme-color" content="#173b78">

<title>Sign in | CRAD Research Management System</title>
<link rel="icon" type="image/png" href="logo.png">

<link rel="stylesheet"
href="assets/style.css?v=crad-login">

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

            <p class="login-kicker">WELCOME BACK</p>
            <h1>Sign in to your account</h1>
            <p class="login-intro">Research proposals, adviser and panel assignments, funding, documents, analytics and defenses in one secure workspace.</p>

        <?php if ($notice): ?>

            <div class="login-notice" role="status" aria-live="polite">
                <?= e($notice) ?>
            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="error-message" role="alert" aria-live="assertive">
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <form method="POST" class="login-form">

            <label for="username">
                Username
            </label>

            <input
                type="text"
                id="username"
                name="username"
                placeholder="Enter your username"
                value="<?= e($username ?? '') ?>"
                autocomplete="username"
                autocapitalize="none"
                spellcheck="false"
                required
            >

            <label for="password">
                Password
            </label>

            <div class="password-box">

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    required
                >

                <button
                    type="button"
                    class="password-toggle"
                    onclick="togglePassword()"
                    aria-label="Show password"
                    aria-controls="password"
                >
                    <span aria-hidden="true">Show</span>
                </button>

            </div>

            <p style="margin:-4px 0 14px;text-align:right;font-size:14px"><a href="forgot_password.php">Forgot password?</a></p>

            <button
                type="submit"
                class="login-button"
            >
                <span>Sign in securely</span>
                <span aria-hidden="true">→</span>
            </button>

        </form>
            <div class="login-security-note">
                <span class="login-security-icon" aria-hidden="true">✓</span>
                <p><strong>Authorized users only</strong><br>Use the account credentials provided by your CRAD administrator.</p>
            </div>
            <p class="login-footer">CRAD Research Management System <span aria-hidden="true">·</span> Bestlink College of the Philippines</p>
        </div>
    </div>

    <div class="login-right">

        <div class="circle circle1"></div>
        <div class="circle circle2"></div>
        <div class="circle circle3"></div>

        <div class="login-hero">
            <span class="login-hero-label"><span></span> RESEARCH ADMINISTRATION</span>
            <h2>Research<br>review, made<br><span>organized.</span></h2>
            <p class="login-hero-copy">A clearer view of the work behind every successful defense.</p>
            <div class="login-feature-card">
                <div class="login-feature-heading">
                    <span class="login-feature-icon" aria-hidden="true">⌘</span>
                    <span><strong>Your CRAD workspace</strong><small>Everything in one place</small></span>
                    <span class="login-feature-status"><span></span> READY</span>
                </div>
                <div class="login-feature-list">
                    <span><i aria-hidden="true">✓</i> AI-based document tracking</span>
                    <span><i aria-hidden="true">✓</i> AI-based adviser recommendation</span>
                    <span><i aria-hidden="true">✓</i> AI-based research analytics</span>
                </div>
            </div>
            <p class="login-hero-caption">SMART RESEARCH MANAGEMENT · BCP</p>
        </div>

    </div>

</div>

<script src="assets/app.js?v=crad-login"></script>

</body>
</html>