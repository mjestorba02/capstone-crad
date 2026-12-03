<?php
/*
|--------------------------------------------------------------------------
| First-boot database initializer (runs from docker/entrypoint.sh)
|--------------------------------------------------------------------------
| HostForge provisions an empty managed database and never runs migrations,
| so the container loads docker/seed/crad_seed.sql itself — but ONLY when the
| database has no `users` table yet. Existing data is never touched, so
| redeploys are safe.
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

function init_log(string $message): void
{
    fwrite(STDERR, '[init-db] ' . $message . PHP_EOL);
}

$host = getenv('DB_HOST') ?: '';
$port = (int) (getenv('DB_PORT') ?: 3306);
$name = getenv('DB_DATABASE') ?: '';
$user = getenv('DB_USERNAME') ?: '';
$pass = getenv('DB_PASSWORD') ?: '';

if ($host === '' || $name === '' || $user === '') {
    init_log('DB_HOST / DB_DATABASE / DB_USERNAME not set - skipping.');
    exit(0);
}

mysqli_report(MYSQLI_REPORT_OFF);
$db = null;
for ($attempt = 1; $attempt <= 30; $attempt++) {
    $db = @new mysqli($host, $user, $pass, $name, $port);
    if (!$db->connect_errno) {
        break;
    }
    init_log("Waiting for database ({$attempt}/30): " . $db->connect_error);
    $db = null;
    sleep(2);
}
if ($db === null) {
    init_log('Database unreachable - the app will start anyway.');
    exit(0);
}
$db->set_charset('utf8mb4');

$exists = $db->query("SHOW TABLES LIKE 'users'");
if ($exists && $exists->num_rows > 0) {
    init_log('Schema already present - nothing to do.');
    exit(0);
}

$seed = __DIR__ . '/seed/crad_seed.sql';
$sql = file_get_contents($seed);
if ($sql === false) {
    init_log('Seed file missing: ' . $seed);
    exit(0);
}

init_log('Empty database - importing seed...');
$count = 0;
if ($db->multi_query($sql)) {
    do {
        $count++;
        if ($result = $db->store_result()) {
            $result->free();
        }
    } while ($db->more_results() && $db->next_result());
}
if ($db->errno) {
    init_log("Import FAILED after {$count} statements: [{$db->errno}] {$db->error}");
    exit(0);
}

$tables = $db->query('SHOW TABLES')->num_rows;
init_log("Import complete: {$count} statements, {$tables} tables.");
