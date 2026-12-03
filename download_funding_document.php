<?php
/* Downloads a funding request document after checking access to the funding request. */
require_once 'db.php';
require_once 'includes/funding.php';

$document = $pdo->prepare('SELECT * FROM funding_application_documents WHERE id = ?');
$document->execute([crad_get_int('id')]);
$row = $document->fetch(PDO::FETCH_ASSOC);
if (!$row || !crad_funding_access((int) $row['application_id'])) {
    crad_forbidden('This document does not exist or is not available to your account.', 'Document not available');
}
crad_audit('document.download', 'grants', 'Funding request #' . $row['application_id'] . ': ' . $row['title']);
crad_stream_file(crad_upload_path('funding_documents', $row['stored_filename']), $row['original_filename'], $row['mime_type']);
