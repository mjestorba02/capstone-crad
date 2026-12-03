<?php
/*
|--------------------------------------------------------------------------
| SMTP SETTINGS (OTP sign-in, password recovery, email notifications)
|--------------------------------------------------------------------------
| Gmail SMTP with an App Password (Google Account → Security → App passwords).
| OTP login is active while host, username and password are set and
| 'otp_enabled' is true.
|
| Secrets are never committed:
|   - Production (HostForge): set MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_EMAIL
|     (and optionally MAIL_HOST, MAIL_PORT, MAIL_ENCRYPTION, MAIL_FROM_NAME,
|     OTP_ENABLED=0|1) as application environment variables.
|   - Local XAMPP: put the values in config/mail.local.php (git-ignored),
|     which returns the same array shape as below.
*/

$local = is_file(__DIR__ . '/mail.local.php') ? (array) require __DIR__ . '/mail.local.php' : [];

$env = static function (string $key, $default) {
    $value = getenv($key);

    return ($value === false || $value === '') ? $default : $value;
};

return [
    'otp_enabled' => filter_var($env('OTP_ENABLED', $local['otp_enabled'] ?? true), FILTER_VALIDATE_BOOLEAN),

    'host'       => $env('MAIL_HOST', $local['host'] ?? 'smtp.gmail.com'),
    'port'       => (int) $env('MAIL_PORT', $local['port'] ?? 587),   // 587 for TLS, 465 for SSL
    'encryption' => $env('MAIL_ENCRYPTION', $local['encryption'] ?? 'tls'),
    'username'   => $env('MAIL_USERNAME', $local['username'] ?? ''),
    'password'   => $env('MAIL_PASSWORD', $local['password'] ?? ''),

    'from_email' => $env('MAIL_FROM_EMAIL', $local['from_email'] ?? ''),
    'from_name'  => $env('MAIL_FROM_NAME', $local['from_name'] ?? 'CRAD'),
];
