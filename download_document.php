<?php
/* Downloads a repository document (latest or a specific version) after checking its access level. */
require_once 'db.php';
require_once 'includes/repository.php';

$documentId = crad_get_int('id');
$document = crad_repository_document($documentId);
if (!$document) {
    crad_forbidden('This document does not exist or is not available to your account.', 'Document not available');
}
$versionId = crad_get_int('version');
$version = $pdo->prepare(
    'SELECT * FROM repository_document_versions WHERE document_id = ?' . ($versionId ? ' AND id = ?' : '') . ' ORDER BY version_no DESC LIMIT 1'
);
$version->execute($versionId ? [$documentId, $versionId] : [$documentId]);
$row = $version->fetch(PDO::FETCH_ASSOC);
if (!$row) {
    crad_forbidden('No file is stored for this document.', 'File not available');
}
crad_document_activity($documentId, 'Downloaded', 'Version ' . $row['version_no']);
crad_audit('document.download', 'documents', 'Repository document #' . $documentId . ' v' . $row['version_no']);
crad_stream_file(crad_upload_path('repository', $row['stored_filename']), $row['original_filename'], $row['mime_type']);
