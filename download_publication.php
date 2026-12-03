<?php

require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    exit('Please sign in to access publication documents.');
}

$documentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$documentId || $documentId < 1) {
    http_response_code(400);
    exit('Invalid publication document request.');
}

$statement = $pdo->prepare(
    'SELECT original_filename, stored_filename
     FROM publication_documents
     WHERE id = ?
     LIMIT 1'
);
$statement->execute([$documentId]);
$document = $statement->fetch(PDO::FETCH_ASSOC);

if (!$document) {
    http_response_code(404);
    exit('Publication document not found.');
}

$storedFilename = (string) $document['stored_filename'];
if (!preg_match('/^[a-f0-9]{32}\.pdf$/', $storedFilename)) {
    error_log('Invalid stored filename for publication document ID ' . $documentId);
    http_response_code(404);
    exit('Publication document not found.');
}

$storageDirectory = realpath(
    __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'publication_documents'
);
$filePath = $storageDirectory
    ? realpath($storageDirectory . DIRECTORY_SEPARATOR . $storedFilename)
    : false;
if (!$storageDirectory || !$filePath || !is_file($filePath) || dirname($filePath) !== $storageDirectory) {
    http_response_code(404);
    exit('Publication document is no longer available.');
}

$safeFilename = preg_replace('/[\r\n"\\\\]/', '_', basename((string) $document['original_filename']));
header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($filePath));
header('Content-Disposition: attachment; filename="' . ($safeFilename ?: 'publication-document.pdf') . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
readfile($filePath);
exit;
