<?php

// Database: environment variables in production (HostForge injects these when a
// managed database is attached), local XAMPP defaults otherwise.
function crad_env(string $key, string $default = ''): string
{
    $value = getenv($key);

    return ($value === false || $value === '') ? $default : $value;
}

define('DB_HOST', crad_env('DB_HOST', 'localhost'));
define('DB_PORT', crad_env('DB_PORT', '3306'));
define('DB_NAME', crad_env('DB_DATABASE', 'student_management'));
define('DB_USER', crad_env('DB_USERNAME', 'root'));
define('DB_PASS', crad_env('DB_PASSWORD', ''));

// Philippine time for timestamps, reports and exports.
date_default_timezone_set('Asia/Manila');

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}
