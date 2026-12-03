<?php
/* Downloads a research project document version after checking record-level access (PDF 4.1 security note). */
require_once 'db.php';

$documentId = crad_get_int('id');
$document = $pdo->prepare('SELECT * FROM proposal_documents WHERE id = ?');
$document->execute([$documentId]);
$row = $document->fetch(PDO::FETCH_ASSOC);

if (!$row || !crad_proposal_access((int) $row['proposal_id'])) {
    crad_forbidden('This document does not exist or is not available to your account.', 'Document not available');
}

crad_audit('document.download', 'proposals', 'Project #' . $row['proposal_id'] . ': ' . $row['title'] . ' v' . $row['version_no']);
crad_stream_file(
    crad_upload_path('research_documents', $row['stored_filename']),
    $row['original_filename'],
    $row['mime_type'],
    crad_get_str('inline', 1) === '1'
);
