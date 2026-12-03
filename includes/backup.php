<?php
/*
| Database and research-document backup and recovery (CRADRevised.pdf 4.1).
| Backups are stored outside public access (storage/backups, web access denied)
| and are restricted to the Super Admin (backup.manage).
*/

const CRAD_BACKUP_MARKER = "\n-- @@CRAD@@\n";

function crad_backup_dir(): string
{
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    foreach ([dirname($dir), $dir] as $protect) {
        if (!is_file($protect . DIRECTORY_SEPARATOR . '.htaccess')) {
            file_put_contents($protect . DIRECTORY_SEPARATOR . '.htaccess', "Require all denied\n");
        }
    }

    return $dir;
}

function crad_backup_files(): array
{
    $files = [];
    foreach (glob(crad_backup_dir() . DIRECTORY_SEPARATOR . 'crad-*.{sql,zip}', GLOB_BRACE) ?: [] as $path) {
        $files[] = [
            'name' => basename($path),
            'type' => str_ends_with($path, '.zip') ? 'Documents' : 'Database',
            'size' => filesize($path),
            'time' => filemtime($path),
        ];
    }
    usort($files, static fn($a, $b) => $b['time'] <=> $a['time']);

    return $files;
}

function crad_backup_path(string $name): ?string
{
    if (!preg_match('/^crad-(db|files)-[0-9]{8}-[0-9]{6}(-[a-z]+)?\.(sql|zip)$/', $name)) {
        return null;
    }
    $path = crad_backup_dir() . DIRECTORY_SEPARATOR . $name;

    return is_file($path) ? $path : null;
}

/** Writes a full SQL dump of the CRAD database. Returns the file name. */
function crad_backup_database(string $suffix = ''): string
{
    $pdo = crad_db();
    $name = 'crad-db-' . date('Ymd-His') . ($suffix !== '' ? '-' . $suffix : '') . '.sql';
    $path = crad_backup_dir() . DIRECTORY_SEPARATOR . $name;
    $out = fopen($path, 'wb');
    if (!$out) {
        throw new RuntimeException('The backup file could not be created.');
    }
    $write = static function (string $statement) use ($out) {
        fwrite($out, CRAD_BACKUP_MARKER . rtrim($statement, "; \n") . ";\n");
    };
    fwrite($out, "-- CRAD database backup\n-- Database: " . DB_NAME . "\n-- Created: " . date('Y-m-d H:i:s') . "\n-- Restore only through Backup & Recovery or the mysql client.\n");
    $write('SET NAMES utf8mb4');
    $write('SET FOREIGN_KEY_CHECKS = 0');

    $objects = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
    $tables = array_column(array_filter($objects, static fn($o) => $o[1] === 'BASE TABLE'), 0);
    $views = array_column(array_filter($objects, static fn($o) => $o[1] === 'VIEW'), 0);

    foreach ($tables as $table) {
        $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '', $table) . '`')->fetch(PDO::FETCH_NUM)[1];
        $write('DROP TABLE IF EXISTS `' . $table . '`');
        $write($create);
        $rows = $pdo->query('SELECT * FROM `' . str_replace('`', '', $table) . '`', PDO::FETCH_ASSOC);
        $batch = [];
        $columns = null;
        foreach ($rows as $row) {
            $columns ??= '(`' . implode('`, `', array_keys($row)) . '`)';
            $batch[] = '(' . implode(', ', array_map(static fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)) . ')';
            if (count($batch) >= 200) {
                $write('INSERT INTO `' . $table . '` ' . $columns . ' VALUES ' . implode(",\n", $batch));
                $batch = [];
            }
        }
        if ($batch) {
            $write('INSERT INTO `' . $table . '` ' . $columns . ' VALUES ' . implode(",\n", $batch));
        }
    }
    foreach ($views as $view) {
        $create = $pdo->query('SHOW CREATE VIEW `' . str_replace('`', '', $view) . '`')->fetch(PDO::FETCH_NUM)[1];
        $create = preg_replace('/\sDEFINER=`[^`]+`@`[^`]+`/', '', $create);
        $create = preg_replace('/\sSQL SECURITY DEFINER/', '', $create);
        $write('DROP VIEW IF EXISTS `' . $view . '`');
        $write($create);
    }
    $write('SET FOREIGN_KEY_CHECKS = 1');
    fclose($out);

    return $name;
}

/** Zips the uploaded research documents. Returns the file name. */
function crad_backup_documents(string $suffix = ''): string
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('The PHP zip extension is required for document backups.');
    }
    $name = 'crad-files-' . date('Ymd-His') . ($suffix !== '' ? '-' . $suffix : '') . '.zip';
    $zip = new ZipArchive();
    if ($zip->open(crad_backup_dir() . DIRECTORY_SEPARATOR . $name, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('The document backup could not be created.');
    }
    $root = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
    if (is_dir($root)) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $relative = 'uploads/' . str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                $zip->addFile($file->getPathname(), $relative);
            }
        }
    }
    $zip->setArchiveComment('CRAD research documents backup ' . date('Y-m-d H:i:s'));
    $zip->close();

    return $name;
}

/** Restores a CRAD SQL backup. A safety backup of the current data is taken first. */
function crad_restore_database(string $path): array
{
    $sql = file_get_contents($path);
    if ($sql === false || !str_starts_with($sql, '-- CRAD database backup')) {
        throw new RuntimeException('This file is not a CRAD database backup.');
    }
    $safety = crad_backup_database('before-restore');
    $pdo = crad_db();
    $count = 0;
    foreach (explode(CRAD_BACKUP_MARKER, $sql) as $index => $chunk) {
        if ($index === 0) {
            continue; // header comments
        }
        $statement = trim($chunk);
        if ($statement === '') {
            continue;
        }
        $pdo->exec(rtrim($statement, ';'));
        $count++;
    }

    return [$count, $safety];
}

/** Restores research documents from a CRAD document backup (files are added or overwritten). */
function crad_restore_documents(string $path): int
{
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('The document backup could not be opened.');
    }
    crad_backup_documents('before-restore');
    $root = dirname(__DIR__);
    $restored = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = $zip->getNameIndex($i);
        // Only plain files inside uploads/ – no absolute paths or parent directory tricks.
        if (!preg_match('#^uploads/[A-Za-z0-9_./-]+$#', $entry) || str_contains($entry, '..') || preg_match('/\.(php[0-9]?|phtml|phar)$/i', $entry)) {
            continue;
        }
        $target = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $entry);
        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0750, true);
        }
        $stream = $zip->getStream($entry);
        if ($stream) {
            file_put_contents($target, $stream);
            fclose($stream);
            $restored++;
        }
    }
    $zip->close();

    return $restored;
}
