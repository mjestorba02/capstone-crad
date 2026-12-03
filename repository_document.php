<?php
/* MODULE 4 – Repository document: metadata, access level, version history and activity (PDF 4.1, 4.2). */
require_once 'db.php';
require_once 'includes/layout.php';
require_once 'includes/repository.php';

$id = crad_get_int('id') ?: crad_post_int('document_id');
$document = crad_repository_document($id);
if (!$document) {
    crad_forbidden('This document does not exist or is not available to your account.', 'Document not available');
}
$user = crad_current_user();
$canManage = can('documents.manage');
$canEdit = $canManage || (can('documents.upload') && (int) $document['created_by'] === (int) $user['id']);
$back = 'repository_document.php?id=' . $id;
$programs = crad_programs();
$terms = crad_terms();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    crad_require_post_token($back);
    $action = (string) ($_POST['form_action'] ?? '');
    if ($action === 'update_metadata' && $canEdit) {
        $title = crad_post_str('title', 255);
        $category = crad_post_str('category', 40);
        $access = $canManage ? crad_post_str('access_level', 20) : $document['access_level'];
        if ($title === '' || !in_array($category, crad_repository_categories(), true) || !isset(crad_access_levels()[$access])) {
            crad_flash('error', 'Enter the title, category and access level.');
            crad_redirect($back);
        }
        $programId = crad_post_int('program_id') ?: null;
        $pdo->prepare(
            'UPDATE repository_documents SET title = ?, category = ?, authors = ?, abstract = ?, keywords = ?, access_level = ?, program_id = ?, department_id = ?, academic_term_id = ? WHERE id = ?'
        )->execute([
            $title, $category, crad_post_str('authors', 500) ?: null, crad_post_str('abstract', 10000) ?: null, crad_post_str('keywords', 500) ?: null,
            $access, $programId, $programId ? ($programs[$programId]['department_id'] ?? null) : null, crad_post_int('academic_term_id') ?: null, $id,
        ]);
        crad_document_activity($id, 'Metadata updated', $access !== $document['access_level'] ? 'Access: ' . $document['access_level'] . ' → ' . $access : null);
        crad_flash('success', 'Document details saved.');
    } elseif ($action === 'new_version' && $canEdit && $document['status'] === 'Active') {
        $stored = crad_store_upload($_FILES['document'] ?? null, 'repository', 'repository');
        if (!$stored['ok']) {
            crad_flash('error', $stored['error']);
            crad_redirect($back);
        }
        $notes = crad_post_str('change_notes', 400);
        $version = crad_repository_add_version($id, $stored, $notes);
        crad_document_activity($id, 'New version', 'Version ' . $version . ($notes !== '' ? ': ' . $notes : ''));
        if ($document['proposal_id']) {
            crad_notify(crad_proposal_audience((int) $document['proposal_id'], ['group', 'adviser']), 'Document', 'Document updated: ' . crad_truncate($document['title'], 70),
                'Version ' . $version . ' of "' . $document['title'] . '" was uploaded.', $back, 'documents');
        }
        crad_flash('success', 'Version ' . $version . ' uploaded. Earlier versions are preserved.');
    } elseif (in_array($action, ['archive', 'restore'], true) && $canManage) {
        $archive = $action === 'archive';
        $pdo->prepare('UPDATE repository_documents SET status = ?, archived_at = ?, archived_by = ? WHERE id = ?')
            ->execute([$archive ? 'Archived' : 'Active', $archive ? date('Y-m-d H:i:s') : null, $archive ? $user['id'] : null, $id]);
        crad_document_activity($id, $archive ? 'Archived' : 'Restored');
        crad_flash('success', $archive ? 'Document archived.' : 'Document restored.');
    } else {
        crad_flash('error', 'Your account is not allowed to do that on this document.');
    }
    crad_audit('repository.' . preg_replace('/[^a-z_]/', '', $action), 'documents', 'Document #' . $id);
    crad_redirect($back);
}

$versions = crad_repository_versions($id);
$activity = $pdo->prepare('SELECT * FROM document_activity WHERE document_id = ? ORDER BY created_at DESC, id DESC LIMIT 100');
$activity->execute([$id]);
$activity = $activity->fetchAll(PDO::FETCH_ASSOC);

crad_page_start($document['title']);
?>
<div class="crad-page-head">
    <div>
        <div class="crad-breadcrumb"><a href="documentation_publication.php" style="color:inherit">Core Module 4 · Documentation</a> › <?= e($document['category']) ?></div>
        <h1><?= e($document['title']) ?></h1>
        <p><?= crad_badge($document['access_level']) ?> <?= crad_badge($document['status']) ?>
            <?php if ($document['reference_no']): ?><span class="crad-muted">Research: <a href="research_project.php?id=<?= (int) $document['proposal_id'] ?>"><?= e($document['reference_no']) ?></a></span><?php endif; ?></p>
    </div>
    <div class="crad-head-actions">
        <a class="crad-btn" href="download_document.php?id=<?= $id ?>">Download latest</a>
        <?php if ($canEdit): ?><button class="crad-btn secondary" data-open="metaDialog" data-reset="false">Edit details</button><?php endif; ?>
        <?php if ($canManage): ?>
            <form method="post" class="crad-inline-form" data-confirm="<?= $document['status'] === 'Active' ? 'Archive this document?' : 'Restore this document?' ?>">
                <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="<?= $document['status'] === 'Active' ? 'archive' : 'restore' ?>"><input type="hidden" name="document_id" value="<?= $id ?>">
                <button class="crad-btn secondary"><?= $document['status'] === 'Active' ? 'Archive' : 'Restore' ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>
<div class="crad-layout">
    <div>
        <section class="crad-card">
            <h2>Document details</h2>
            <dl class="crad-kv crad-mt">
                <div><dt>Category</dt><dd><?= e($document['category']) ?></dd></div>
                <div><dt>Authors</dt><dd><?= e($document['authors'] ?: '—') ?></dd></div>
                <div><dt>Program</dt><dd><?= e($document['program_name'] ?: '—') ?></dd></div>
                <div><dt>Department</dt><dd><?= e($document['department_name'] ?: '—') ?></dd></div>
                <div><dt>Academic term</dt><dd><?= e($document['term_label'] ?: '—') ?></dd></div>
                <div><dt>Added by</dt><dd><?= e($document['created_by_name'] ?: '—') ?> · <?= e(crad_date($document['created_at'])) ?></dd></div>
                <div><dt>Access level</dt><dd><?= e(crad_access_levels()[$document['access_level']] ?? $document['access_level']) ?></dd></div>
                <?php if ($document['archived_at']): ?><div><dt>Archived</dt><dd><?= e(crad_date($document['archived_at'])) ?> by <?= e($document['archived_by_name'] ?: '—') ?></dd></div><?php endif; ?>
            </dl>
            <?php if ($document['abstract']): ?><h3 class="crad-mt" style="font-size:14px">Abstract</h3><p class="crad-prose"><?= e($document['abstract']) ?></p><?php endif; ?>
            <?php if ($document['keywords']): ?><div class="crad-chips crad-mt"><?php foreach (array_filter(array_map('trim', explode(',', $document['keywords']))) as $keyword): ?><span class="crad-chip"><?= e($keyword) ?></span><?php endforeach; ?></div><?php endif; ?>
        </section>
        <section class="crad-card">
            <h2>Version history</h2>
            <p class="crad-sub">Previous versions are preserved. The latest version is marked.</p>
            <div class="crad-table-wrap"><table class="crad-table">
                <thead><tr><th>Version</th><th>File</th><th>Uploaded by</th><th>Date</th><th>Notes</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($versions as $index => $version): ?>
                    <tr>
                        <td class="crad-nowrap">v<?= (int) $version['version_no'] ?> <?= $index === 0 ? crad_badge('Latest', 'good') : '' ?></td>
                        <td class="crad-small"><?= e($version['original_filename']) ?> · <?= e(crad_file_size_label((int) $version['file_size'])) ?></td>
                        <td class="crad-small"><?= e($version['uploader_name'] ?: '—') ?></td>
                        <td class="crad-small crad-nowrap"><?= e(crad_datetime($version['uploaded_at'])) ?></td>
                        <td class="crad-small"><?= e($version['change_notes'] ?: '—') ?></td>
                        <td><a class="crad-btn secondary small" href="download_document.php?id=<?= $id ?>&version=<?= (int) $version['id'] ?>">Download</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php if ($canEdit && $document['status'] === 'Active'): ?>
                <form method="post" enctype="multipart/form-data" class="crad-filters crad-mt">
                    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="new_version"><input type="hidden" name="document_id" value="<?= $id ?>">
                    <label class="crad-field">New version<input type="file" name="document" required accept="<?= e(crad_upload_accept('repository')) ?>"></label>
                    <label class="crad-field">What changed?<input type="text" name="change_notes" maxlength="500"></label>
                    <button class="crad-btn">Upload version</button>
                </form>
            <?php endif; ?>
        </section>
    </div>
    <aside>
        <section class="crad-card">
            <h2>Activity history</h2>
            <ul class="crad-timeline crad-mt">
                <?php foreach ($activity as $row): ?>
                    <li class="<?= in_array($row['action'], ['Archived'], true) ? 'warn' : ($row['action'] === 'Downloaded' ? '' : 'good') ?>">
                        <div class="crad-timeline-title"><?= e($row['action']) ?></div>
                        <div class="crad-timeline-meta"><?= e($row['user_name'] ?: 'System') ?> · <?= e(crad_datetime($row['created_at'])) ?></div>
                        <?php if ($row['details']): ?><div class="crad-timeline-body"><?= e($row['details']) ?></div><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    </aside>
</div>
<?php if ($canEdit): ?>
<dialog class="crad-dialog wide" id="metaDialog"><form method="post">
    <h2>Document details</h2>
    <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="update_metadata"><input type="hidden" name="document_id" value="<?= $id ?>">
    <div class="crad-dialog-body crad-form-grid">
        <label class="crad-field full">Title<input type="text" name="title" maxlength="255" required value="<?= e($document['title']) ?>"></label>
        <label class="crad-field">Category<select name="category"><?= crad_options(crad_repository_categories(), $document['category']) ?></select></label>
        <label class="crad-field">Access level<select name="access_level"<?= $canManage ? '' : ' disabled' ?>><?= crad_options(crad_access_levels(), $document['access_level'], true) ?></select></label>
        <label class="crad-field">Academic program<select name="program_id"><?= crad_options(array_map(static fn($p) => $p['code'] . ' – ' . $p['name'], $programs), $document['program_id'] ?? '', true, '—') ?></select></label>
        <label class="crad-field">Academic term<select name="academic_term_id"><?= crad_options(array_map(static fn($t) => $t['label'], $terms), $document['academic_term_id'] ?? '', true, '—') ?></select></label>
        <label class="crad-field full">Authors<input type="text" name="authors" maxlength="500" value="<?= e($document['authors']) ?>"></label>
        <label class="crad-field full">Abstract<textarea name="abstract" rows="4"><?= e($document['abstract']) ?></textarea></label>
        <label class="crad-field full">Keywords<input type="text" name="keywords" maxlength="500" value="<?= e($document['keywords']) ?>"></label>
    </div>
    <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save</button></div>
</form></dialog>
<?php endif; ?>
<?php
crad_page_end();
