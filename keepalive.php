<?php
/*
| Called by assets/session-timeout.js while the user is active.
| db.php already refreshed last_activity (or returned 401 if the session expired).
*/

require_once 'db.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

echo json_encode([
    'ok' => true,
    'timeout' => SESSION_IDLE_TIMEOUT,
    'remaining' => SESSION_IDLE_TIMEOUT,
]);
