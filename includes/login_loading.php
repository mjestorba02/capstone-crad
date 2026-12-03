<?php
/** "Preparing your workspace" screen shown after a successful sign-in. */
function crad_render_login_loading(string $username): void
{
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="theme-color" content="#173b78">
        <meta http-equiv="refresh" content="3;url=dashboard.php">
        <title>Preparing your workspace | CRAD</title>
        <link rel="stylesheet" href="assets/style.css?v=crad-login">
    </head>
    <body class="login-page login-loading-page">
        <main class="overlay login-loading" id="loadingOverlay" role="status" aria-live="polite" aria-label="Signing in to CRAD">
            <section class="login-loading-card">
                <div class="login-brand login-loading-brand">
                    <img src="logo.png" alt="" class="login-loading-logo">
                    <div>
                        <span class="login-eyebrow">CRAD OFFICE PORTAL</span>
                        <span class="login-brand-subtitle">College Registrar &amp; Admissions</span>
                    </div>
                </div>

                <div class="login-loading-indicator" aria-hidden="true"><span class="spinner"></span></div>
                <p class="login-kicker">SECURE SIGN-IN</p>
                <h1>Preparing your workspace</h1>
                <p class="login-loading-copy">Your account is verified. We’re opening the CRAD office dashboard.</p>

                <div class="login-loading-account">
                    <span class="login-account-icon" aria-hidden="true"><?= e(strtoupper(substr($username, 0, 1))) ?></span>
                    <span class="login-account-details">
                        <span class="login-account-label">Signed in as</span>
                        <strong><?= e($username) ?></strong>
                    </span>
                    <span class="login-account-ready">Verified</span>
                </div>

                <div class="login-progress-track" aria-hidden="true"><span></span></div>
                <ol class="login-loading-steps" aria-label="Sign-in progress">
                    <li class="is-complete" aria-current="step"><span>1</span>Account verified</li>
                    <li><span>2</span>Secure session created</li>
                    <li><span>3</span>Dashboard ready</li>
                </ol>
                <p class="login-loading-footnote"><span aria-hidden="true">🔒</span> Your sign-in is protected by a secure session.</p>
            </section>
        </main>
        <script>
            const loadingSteps = document.querySelectorAll('.login-loading-steps li');
            [700, 1550].forEach((delay, completedIndex) => {
                window.setTimeout(() => {
                    loadingSteps[completedIndex].classList.remove('is-complete');
                    loadingSteps[completedIndex].classList.add('is-done');
                    loadingSteps[completedIndex].removeAttribute('aria-current');
                    loadingSteps[completedIndex + 1].classList.add('is-complete');
                    loadingSteps[completedIndex + 1].setAttribute('aria-current', 'step');
                }, delay);
            });
            window.setTimeout(() => {
                loadingSteps[2].classList.remove('is-complete');
                loadingSteps[2].classList.add('is-done');
                loadingSteps[2].removeAttribute('aria-current');
            }, 2450);
            window.setTimeout(() => window.location.replace('dashboard.php'), 2900);
        </script>
    </body>
    </html>
    <?php
    exit;
}
