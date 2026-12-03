<?php
/* MODULE 3 – Funding request record: documents, requirement checklist, status history and decision (PDF 3.2, 3.3). */
require_once 'db.php';
require_once 'includes/layout.php';
require_once 'includes/funding.php';

$id = crad_get_int('id') ?: crad_post_int('application_id');
$application = crad_funding_access($id);
if (!$application) {
    crad_forbidden('This funding request does not exist or is not available to your account.', 'Funding request not available');
}
$can = $application['can'];
$back = 'funding_application.php?id=' . $id;
$user = crad_current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    crad_require_post_token($back);
    $action = (string) ($_POST['form_action'] ?? '');
    $deny = static function () use ($back) {
        crad_flash('error', 'Your account is not allowed to do that on this funding request.');
        crad_redirect($back);
    };

    switch ($action) {
        case 'update_request':
            if (!$can['edit']) $deny();
            $amount = crad_post_money('requested_amount');
            $justification = crad_post_str('justification', 10000);
            if ($amount === null || $amount <= 0 || $justification === '') {
                crad_flash('error', 'Enter the requested amount and the justification.');
                crad_redirect($back);
            }
            if ($application['max_amount'] !== null && $amount > (float) $application['max_amount']) {
                crad_flash('error', 'The maximum for this program is ' . crad_money((float) $application['max_amount']) . '.');
                crad_redirect($back);
            }
            $pdo->prepare('UPDATE funding_applications SET requested_amount = ?, justification = ? WHERE id = ?')->execute([$amount, $justification, $id]);
            crad_flash('success', 'Funding request updated.');
            break;

        case 'upload':
            if (!$can['upload']) $deny();
            $requirementId = crad_post_int('requirement_type_id');
            $title = crad_post_str('title', 200);
            if ($requirementId) {
                $find = $pdo->prepare("SELECT name FROM requirement_types WHERE id = ? AND applies_to = 'Funding'");
                $find->execute([$requirementId]);
                $title = (string) $find->fetchColumn();
                if ($title === '') {
                    crad_flash('error', 'Choose a valid requirement.');
                    crad_redirect($back);
                }
            } elseif ($title === '') {
                crad_flash('error', 'Enter a title for the supporting document.');
                crad_redirect($back);
            }
            $stored = crad_store_upload($_FILES['document'] ?? null, 'funding_documents', 'funding');
            if (!$stored['ok']) {
                crad_flash('error', $stored['error']);
                crad_redirect($back);
            }
            $pdo->prepare(
                'INSERT INTO funding_application_documents (application_id, requirement_type_id, title, original_filename, stored_filename, file_size, mime_type, uploaded_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$id, $requirementId ?: null, $title, $stored['original'], $stored['stored'], $stored['size'], $stored['mime'], $user['id']]);
            $pdo->prepare('UPDATE funding_applications SET updated_at = NOW() WHERE id = ?')->execute([$id]);
            crad_audit('funding.upload', 'grants', $application['reference_no'] . ': ' . $title);
            crad_flash('success', $title . ' uploaded.');
            break;

        case 'submit':
            if (!$can['submit']) $deny();
            $missing = array_filter(crad_funding_checklist($id), static fn($r) => (int) $r['is_required'] && !$r['document_id']);
            if ($missing) {
                crad_flash('error', 'Upload the required documents first: ' . implode(', ', array_column($missing, 'name')) . '.');
                crad_redirect($back);
            }
            if ($application['opportunity_status'] !== 'Open' || ($application['opportunity_deadline'] && $application['opportunity_deadline'] < date('Y-m-d'))) {
                crad_flash('error', 'The funding program is no longer accepting applications.');
                crad_redirect($back);
            }
            crad_funding_change_status($id, 'Submitted', $application['status'] === 'For Compliance' ? 'Resubmitted after compliance' : 'Funding request submitted', ['submitted_at' => date('Y-m-d H:i:s')]);
            crad_flash('success', 'Funding request submitted. CRAD will review it.');
            break;

        case 'withdraw':
            if (!$can['withdraw']) $deny();
            crad_funding_change_status($id, 'Withdrawn', crad_post_str('remarks', 1000) ?: 'Withdrawn by the applicant');
            crad_flash('success', 'Funding request withdrawn.');
            break;

        case 'review':
            $next = crad_post_str('next', 20);
            $remarks = crad_post_str('remarks', 5000);
            if ($next === 'Under Review' && $can['review'] && $application['status'] === 'Submitted') {
                crad_funding_change_status($id, 'Under Review', $remarks ?: 'Review started');
            } elseif ($next === 'For Compliance' && ($can['review'] || $can['decide'])) {
                if ($remarks === '') {
                    crad_flash('error', 'List the requirements the applicant must comply with.');
                    crad_redirect($back);
                }
                crad_funding_change_status($id, 'For Compliance', $remarks);
            } else {
                $deny();
            }
            crad_flash('success', 'Funding request updated.');
            break;

        case 'decide':
            if (!$can['decide']) $deny();
            $decision = crad_post_str('decision', 20);
            $remarks = crad_post_str('remarks', 5000);
            if ($decision === 'Approved') {
                $amount = crad_post_money('approved_amount');
                if ($amount === null || $amount <= 0 || $amount > (float) $application['requested_amount']) {
                    crad_flash('error', 'Enter an approved amount greater than zero and not more than the requested amount.');
                    crad_redirect($back);
                }
                crad_funding_change_status($id, 'Approved', $remarks ?: null, ['approved_amount' => $amount, 'decision_remarks' => $remarks ?: null, 'decided_by' => $user['id'], 'decided_at' => date('Y-m-d H:i:s')]);
            } elseif ($decision === 'Not Approved') {
                if ($remarks === '') {
                    crad_flash('error', 'Record the reason for the decision.');
                    crad_redirect($back);
                }
                crad_funding_change_status($id, 'Not Approved', $remarks, ['approved_amount' => null, 'decision_remarks' => $remarks, 'decided_by' => $user['id'], 'decided_at' => date('Y-m-d H:i:s')]);
            } else {
                $deny();
            }
            crad_flash('success', 'Funding decision recorded.');
            break;

        default:
            crad_flash('error', 'Unknown action.');
    }
    crad_redirect($back);
}

$checklist = crad_funding_checklist($id);
$documents = $pdo->prepare('SELECT d.*, u.full_name AS uploader FROM funding_application_documents d LEFT JOIN users u ON u.id = d.uploaded_by WHERE d.application_id = ? ORDER BY d.uploaded_at DESC');
$documents->execute([$id]);
$documents = $documents->fetchAll(PDO::FETCH_ASSOC);
$history = $pdo->prepare('SELECT * FROM funding_status_history WHERE application_id = ? ORDER BY changed_at DESC, id DESC');
$history->execute([$id]);
$history = $history->fetchAll(PDO::FETCH_ASSOC);
$missing = array_filter($checklist, static fn($r) => (int) $r['is_required'] && !$r['document_id']);

crad_page_start($application['reference_no'] . ' · Funding request');
?>
<div class="crad-page-head">
    <div>
        <div class="crad-breadcrumb"><a href="research_grants.php?tab=applications" style="color:inherit">Core Module 3 · Grants & Funding</a> › <?= e($application['reference_no']) ?></div>
        <h1><?= e($application['opportunity_title']) ?></h1>
        <p><?= crad_badge($application['status']) ?> <span class="crad-muted">for <a href="research_project.php?id=<?= (int) $application['proposal_id'] ?>"><?= e($application['project_reference']) ?></a> · <?= e($application['project_title']) ?></span>
            <?= (int) $application['is_sample'] ? '<span class="crad-sample">Sample program</span>' : '' ?></p>
    </div>
    <div class="crad-head-actions">
        <?php if ($can['edit']): ?><button class="crad-btn secondary" data-open="editDialog" data-reset="false">Edit request</button><?php endif; ?>
        <?php if ($can['submit']): ?>
            <form method="post" class="crad-inline-form" data-confirm="Submit this funding request to CRAD?"><?= crad_csrf_field() ?><input type="hidden" name="form_action" value="submit"><input type="hidden" name="application_id" value="<?= $id ?>">
                <button class="crad-btn"<?= $missing ? ' disabled title="Upload the required documents first"' : '' ?>><?= $application['status'] === 'For Compliance' ? 'Resubmit' : 'Submit request' ?></button></form>
        <?php endif; ?>
        <?php if ($can['review'] && $application['status'] === 'Submitted'): ?>
            <form method="post" class="crad-inline-form"><?= crad_csrf_field() ?><input type="hidden" name="form_action" value="review"><input type="hidden" name="next" value="Under Review"><input type="hidden" name="application_id" value="<?= $id ?>"><button class="crad-btn secondary">Start review</button></form>
        <?php endif; ?>
        <?php if ($can['review'] || $can['decide']): ?><button class="crad-btn warn" data-open="complianceDialog">For compliance</button><?php endif; ?>
        <?php if ($can['decide']): ?><button class="crad-btn good" data-open="decisionDialog">Record decision</button><?php endif; ?>
        <?php if ($can['withdraw']): ?><button class="crad-btn danger" data-open="withdrawDialog">Withdraw</button><?php endif; ?>
    </div>
</div>
<?php if ($missing && $can['upload'] && in_array($application['status'], ['Draft', 'For Compliance'], true)): ?>
    <div class="crad-alert warn">Upload the required documents before submitting: <?= e(implode(', ', array_column($missing, 'name'))) ?>.</div>
<?php endif; ?>

<div class="crad-layout">
    <div>
        <section class="crad-card">
            <h2>Funding request</h2>
            <dl class="crad-kv crad-mt">
                <div><dt>Reference no.</dt><dd><?= e($application['reference_no']) ?></dd></div>
                <div><dt>Funding program</dt><dd><?= e($application['opportunity_title']) ?><div class="crad-muted crad-small"><?= e($application['sponsor']) ?></div></dd></div>
                <div><dt>Requested amount</dt><dd><strong><?= e(crad_money((float) $application['requested_amount'])) ?></strong><?= $application['max_amount'] !== null ? '<div class="crad-muted crad-small">Program maximum ' . e(crad_money((float) $application['max_amount'])) . '</div>' : '' ?></dd></div>
                <div><dt>Approved amount</dt><dd><?= $application['approved_amount'] !== null ? '<strong>' . e(crad_money((float) $application['approved_amount'])) . '</strong>' : '—' ?></dd></div>
                <div><dt>Applicant</dt><dd><?= e($application['applicant_name'] ?: '—') ?></dd></div>
                <div><dt>Submitted</dt><dd><?= e(crad_datetime($application['submitted_at'])) ?></dd></div>
                <?php if ($application['decided_at']): ?><div><dt>Decision</dt><dd><?= e($application['decided_by_name'] ?: '—') ?> · <?= e(crad_datetime($application['decided_at'])) ?></dd></div><?php endif; ?>
            </dl>
            <h3 class="crad-mt" style="font-size:14px">Justification</h3>
            <p class="crad-prose"><?= e($application['justification']) ?></p>
            <?php if ($application['decision_remarks']): ?><div class="crad-timeline-body"><strong>Decision remarks:</strong><br><?= e($application['decision_remarks']) ?></div><?php endif; ?>
        </section>

        <section class="crad-card">
            <h2>Requirement checklist</h2>
            <div class="crad-checklist crad-mt">
                <?php foreach ($checklist as $item): ?>
                    <div class="crad-check-item">
                        <div class="crad-check-icon" aria-hidden="true"><?= $item['document_id'] ? '📄' : ((int) $item['is_required'] ? '⛔' : '○') ?></div>
                        <div><div class="crad-check-name"><?= e($item['name']) ?> <?= (int) $item['is_required'] ? '' : '<span class="crad-muted crad-small">(optional)</span>' ?></div><div class="crad-check-meta"><?= e($item['description']) ?></div></div>
                        <div class="crad-check-actions"><?= $item['document_id'] ? crad_badge('Submitted', 'good') : crad_badge('Missing', (int) $item['is_required'] ? 'bad' : 'neutral') ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="crad-card">
            <h2>Supporting documents</h2>
            <?php if (!$documents): ?><p class="crad-muted crad-small">No documents uploaded yet.</p><?php else: ?>
            <div class="crad-table-wrap"><table class="crad-table">
                <thead><tr><th>Document</th><th>File</th><th>Uploaded</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($documents as $document): ?>
                    <tr><td><strong><?= e($document['title']) ?></strong></td><td class="crad-small"><?= e($document['original_filename']) ?> · <?= e(crad_file_size_label((int) $document['file_size'])) ?></td>
                        <td class="crad-small"><?= e($document['uploader'] ?: '—') ?><div class="crad-muted"><?= e(crad_datetime($document['uploaded_at'])) ?></div></td>
                        <td><a class="crad-btn secondary small" href="download_funding_document.php?id=<?= (int) $document['id'] ?>">Download</a></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
            <?php if ($can['upload']): ?>
                <form method="post" enctype="multipart/form-data" class="crad-filters crad-mt">
                    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="upload"><input type="hidden" name="application_id" value="<?= $id ?>">
                    <label class="crad-field">Requirement<select name="requirement_type_id"><?= crad_options(array_column($checklist, 'name', 'id'), '', true) ?><option value="0">Other supporting document</option></select></label>
                    <label class="crad-field">Title (other documents)<input type="text" name="title" maxlength="200"></label>
                    <label class="crad-field">File<input type="file" name="document" required accept="<?= e(crad_upload_accept('funding')) ?>"></label>
                    <button class="crad-btn">Upload</button>
                </form>
            <?php endif; ?>
        </section>
    </div>
    <aside>
        <section class="crad-card">
            <h2>Status history</h2>
            <ul class="crad-timeline crad-mt">
                <?php foreach ($history as $row): ?>
                    <li class="<?= e(crad_status_tone($row['to_status'])) ?>">
                        <div class="crad-timeline-title"><?= e(($row['from_status'] ? $row['from_status'] . ' → ' : '') . $row['to_status']) ?></div>
                        <div class="crad-timeline-meta"><?= e($row['changed_by_name'] ?: 'System') ?> · <?= e(crad_datetime($row['changed_at'])) ?></div>
                        <?php if ($row['remarks']): ?><div class="crad-timeline-body"><?= e($row['remarks']) ?></div><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    </aside>
</div>

<?php if ($can['edit']): ?>
<dialog class="crad-dialog" id="editDialog"><form method="post">
    <h2>Edit funding request</h2>
    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="update_request"><input type="hidden" name="application_id" value="<?= $id ?>">
    <div class="crad-form-grid">
        <label class="crad-field">Requested amount (₱)<input type="number" name="requested_amount" min="1" step="0.01" required value="<?= e($application['requested_amount']) ?>"></label>
        <label class="crad-field full">Justification<textarea name="justification" rows="6" required><?= e($application['justification']) ?></textarea></label>
    </div>
    <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save</button></div>
</form></dialog>
<?php endif; ?>
<?php if ($can['review'] || $can['decide']): ?>
<dialog class="crad-dialog" id="complianceDialog"><form method="post">
    <h2>Return for compliance</h2>
    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="review"><input type="hidden" name="next" value="For Compliance"><input type="hidden" name="application_id" value="<?= $id ?>">
    <label class="crad-field">Requirements to comply with <span class="req">*</span><textarea name="remarks" rows="5" required></textarea></label>
    <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn warn">Send</button></div>
</form></dialog>
<?php endif; ?>
<?php if ($can['decide']): ?>
<dialog class="crad-dialog" id="decisionDialog"><form method="post">
    <h2>Record funding decision</h2>
    <p class="crad-sub">Records the funding body's decision. Fund release and accounting stay with the finance office.</p>
    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="decide"><input type="hidden" name="application_id" value="<?= $id ?>">
    <div class="crad-form-grid">
        <label class="crad-field">Decision<select name="decision"><option value="Approved">Approved</option><option value="Not Approved">Not approved</option></select></label>
        <label class="crad-field">Approved amount (₱)<input type="number" name="approved_amount" min="1" step="0.01" max="<?= e($application['requested_amount']) ?>" value="<?= e($application['requested_amount']) ?>"></label>
        <label class="crad-field full">Remarks (required when not approved)<textarea name="remarks" rows="4"></textarea></label>
    </div>
    <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Record decision</button></div>
</form></dialog>
<?php endif; ?>
<?php if ($can['withdraw']): ?>
<dialog class="crad-dialog" id="withdrawDialog"><form method="post">
    <h2>Withdraw funding request</h2>
    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="withdraw"><input type="hidden" name="application_id" value="<?= $id ?>">
    <label class="crad-field">Reason<textarea name="remarks" rows="3"></textarea></label>
    <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn danger">Withdraw</button></div>
</form></dialog>
<?php endif; ?>
<?php
crad_page_end();
