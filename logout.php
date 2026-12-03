<?php

require_once 'db.php';

$timedOut = ($_GET['reason'] ?? '') === 'timeout';

if (!empty($_SESSION['user_id'])) {
    crad_audit(
        $timedOut ? 'session.timeout' : 'logout',
        'auth',
        $timedOut ? 'Signed out after ' . SESSION_IDLE_TIMEOUT . ' seconds of inactivity.' : 'Signed out.'
    );
}

crad_destroy_session();

header('Location: login.php?' . ($timedOut ? 'timeout=1' : 'logged_out=1'));
exit;
