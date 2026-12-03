<?php
/*
|--------------------------------------------------------------------------
| ONE-TIME PASSWORD (email, 5-minute expiry)
|--------------------------------------------------------------------------
| The code is never stored in plain text: only an HMAC is kept in the session.
*/

require_once __DIR__ . '/mailer.php';

function crad_otp_hash(string $code, int $userId): string
{
    if (empty($_SESSION['otp_key'])) {
        $_SESSION['otp_key'] = bin2hex(random_bytes(32));
    }

    return hash_hmac('sha256', $userId . '|' . $code, $_SESSION['otp_key']);
}

function crad_mask_email(string $email): string
{
    [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
    $visible = mb_substr($name, 0, min(2, mb_strlen($name)));

    return $visible . str_repeat('•', max(2, mb_strlen($name) - 2)) . '@' . $domain;
}

/** Creates a new code, emails it and stores the pending login. @return array{0: bool, 1: string} */
function crad_otp_issue(array $user): array
{
    $email = trim((string) ($user['email'] ?? ''));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return [false, 'Your account has no valid email address for verification. Please contact the CRAD administrator.'];
    }

    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $minutes = (int) round(OTP_TTL / 60);
    $name = (string) ($user['full_name'] ?? $user['username'] ?? '');
    $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');

    $html = '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;color:#1f2a3d">'
        . '<h2 style="color:#173b78;margin-bottom:4px">CRAD Research Management System</h2>'
        . '<p>Hello ' . $safeName . ',</p>'
        . '<p>Use this one-time code to finish signing in:</p>'
        . '<p style="font-size:32px;font-weight:bold;letter-spacing:8px;background:#eef3fb;padding:14px 18px;border-radius:8px;text-align:center;color:#173b78">' . $code . '</p>'
        . '<p>The code expires in <b>' . $minutes . ' minutes</b>. If you did not try to sign in, change your password and inform the administrator.</p>'
        . '<p style="color:#7a8794;font-size:12px">This is an automated message. Do not share this code with anyone.</p></div>';
    $text = "CRAD Research Management System\n\nYour one-time sign-in code is: {$code}\nIt expires in {$minutes} minutes.\n\nIf you did not try to sign in, inform the administrator.";

    [$sent, $error] = crad_send_mail($email, $name, 'Your CRAD sign-in code: ' . $code, $html, $text);
    if (!$sent) {
        crad_audit('otp.send_failed', 'auth', $error, $user);

        return [false, 'We could not send the verification code right now. Please try again or contact the administrator.'];
    }

    $_SESSION['pending_user_id'] = (int) $user['id'];
    $_SESSION['pending_username'] = (string) $user['username'];
    $_SESSION['otp_hash'] = crad_otp_hash($code, (int) $user['id']);
    $_SESSION['otp_expires'] = time() + OTP_TTL;
    $_SESSION['otp_attempts'] = 0;
    $_SESSION['otp_last_sent'] = time();
    $_SESSION['otp_email_masked'] = crad_mask_email($email);

    crad_audit('otp.sent', 'auth', 'Code sent to ' . crad_mask_email($email), $user);

    return [true, ''];
}

function crad_otp_clear(): void
{
    unset(
        $_SESSION['pending_user_id'], $_SESSION['pending_username'], $_SESSION['otp_hash'],
        $_SESSION['otp_expires'], $_SESSION['otp_attempts'], $_SESSION['otp_last_sent'], $_SESSION['otp_email_masked']
    );
}

/** @return array{0: string, 1: string} [status: ok|invalid|expired|locked, message] */
function crad_otp_verify(string $input): array
{
    $userId = (int) ($_SESSION['pending_user_id'] ?? 0);
    if ($userId < 1 || empty($_SESSION['otp_hash'])) {
        return ['expired', 'Your verification session ended. Please sign in again.'];
    }
    if (time() > (int) ($_SESSION['otp_expires'] ?? 0)) {
        return ['expired', 'The code has expired. Request a new code or sign in again.'];
    }
    if ((int) ($_SESSION['otp_attempts'] ?? 0) >= OTP_MAX_ATTEMPTS) {
        return ['locked', 'Too many incorrect attempts. Please sign in again.'];
    }

    $input = preg_replace('/\D/', '', $input);
    if (strlen($input) === 6 && hash_equals((string) $_SESSION['otp_hash'], crad_otp_hash($input, $userId))) {
        return ['ok', ''];
    }

    $_SESSION['otp_attempts'] = (int) ($_SESSION['otp_attempts'] ?? 0) + 1;
    $left = OTP_MAX_ATTEMPTS - $_SESSION['otp_attempts'];
    if ($left <= 0) {
        return ['locked', 'Too many incorrect attempts. Please sign in again.'];
    }

    return ['invalid', 'Incorrect code. ' . $left . ' attempt' . ($left === 1 ? '' : 's') . ' left.'];
}
