<?php

require_once __DIR__ . '/config.php';

try {

    $pdo = new PDO(
        "mysql:host=" . DB_HOST .
        ";port=" . DB_PORT .
        ";dbname=" . DB_NAME .
        ";charset=utf8mb4",
        DB_USER,
        DB_PASS
    );

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    // Philippine time for NOW()/CURRENT_TIMESTAMP (managed MySQL servers run on UTC).
    $pdo->exec("SET time_zone = '+08:00'");

} catch (PDOException $e) {

    die("Database connection failed: " . $e->getMessage());

}

function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function requireLogin()
{
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit;
    }
}

/*
|--------------------------------------------------------------------------
| ACCESS CONTROL
|--------------------------------------------------------------------------
| Every page that loads db.php is checked here: login, 3-minute inactivity
| timeout, module access by user type, and write (POST) permission.
| See includes/auth.php for the permission matrix.
*/

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/research.php';
require_once __DIR__ . '/includes/ui.php';
require_once __DIR__ . '/includes/export_buttons.php';

crad_guard_request();
