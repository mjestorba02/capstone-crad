<?php
/* Old download link (single proposal PDF): forwards to the latest manuscript version of the project. */
require_once 'db.php';

$proposalId = crad_get_int('id');
if (!crad_proposal_access($proposalId)) {
    crad_forbidden('This research record is not available to your account.', 'Document not available');
}
$latest = $pdo->prepare('SELECT id FROM proposal_documents WHERE proposal_id = ? ORDER BY requirement_type_id IS NULL, uploaded_at DESC, id DESC LIMIT 1');
$latest->execute([$proposalId]);
$documentId = $latest->fetchColumn();
crad_redirect($documentId ? 'download_research_document.php?id=' . (int) $documentId : 'research_project.php?id=' . $proposalId . '&tab=documents');
