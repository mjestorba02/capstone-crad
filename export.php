<?php
/*
|--------------------------------------------------------------------------
| CSV / PDF EXPORT ENDPOINT
|--------------------------------------------------------------------------
| GET  export.php?dataset=payments&format=pdf&status=Paid ...
| POST export.php?dataset=table&format=csv   (on-screen tables: grants, analytics)
*/

require_once 'db.php';
require_once __DIR__ . '/includes/export.php';
require_once __DIR__ . '/includes/export_datasets.php';

$format = ($_GET['format'] ?? 'csv') === 'pdf' ? 'pdf' : 'csv';
$datasetKey = is_string($_GET['dataset'] ?? null) ? $_GET['dataset'] : '';

/* ---------------- ON-SCREEN TABLE EXPORT ---------------- */

if ($datasetKey === 'table') {
    $tableSources = [
        'grants' => ['perm' => 'grants.view', 'module' => 'grants'],
        'analytics' => ['perm' => 'analytics.view', 'module' => 'analytics'],
        'defense' => ['perm' => 'defense.view_all', 'module' => 'defense'],
    ];
    $source = (string) ($_POST['source'] ?? '');

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !isset($tableSources[$source])) {
        http_response_code(400);
        exit('Invalid export request.');
    }
    if (!crad_csrf_valid($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Your session expired. Refresh the page and try again.');
    }
    require_permission($tableSources[$source]['perm']);

    $payload = json_decode((string) ($_POST['payload'] ?? ''), true);
    $headers = array_slice(array_map('strval', (array) ($payload['headers'] ?? [])), 0, 40);
    $rows = [];
    foreach (array_slice((array) ($payload['rows'] ?? []), 0, 5000) as $row) {
        $rows[] = array_slice(array_map(static fn($cell) => mb_substr((string) $cell, 0, 2000), (array) $row), 0, count($headers) ?: 40);
    }
    $title = mb_substr(trim((string) ($payload['title'] ?? 'CRAD Report')), 0, 120) ?: 'CRAD Report';

    crad_audit('export.' . $format, $tableSources[$source]['module'], $title . ' (' . count($rows) . ' rows)');

    $format === 'pdf'
        ? crad_export_pdf($title, $headers, $rows)
        : crad_export_csv($title, $headers, $rows);
}

/* ---------------- DATASET EXPORT ---------------- */

$datasets = crad_export_datasets();
if (!isset($datasets[$datasetKey])) {
    http_response_code(404);
    exit('Unknown export.');
}

$dataset = $datasets[$datasetKey];
require_permission($dataset['perms']);

try {
    $result = $dataset['build']($_GET);
} catch (PDOException $exception) {
    error_log('Export failed (' . $datasetKey . '): ' . $exception->getMessage());
    http_response_code(500);
    exit('The export could not be generated. Confirm the database schema is up to date.');
}

crad_audit('export.' . $format, $datasetKey, $dataset['title'] . ' (' . count($result['rows']) . ' rows)');

if ($format === 'pdf') {
    crad_export_pdf($dataset['title'], $result['headers'], $result['rows'], $result['meta'] ?? [], $result['summary'] ?? []);
}

crad_export_csv($dataset['title'], $result['headers'], $result['rows'], $result['summary'] ?? []);
