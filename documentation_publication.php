<?php
/*
| MODULE 4 – Documentation & Publication Management (CRADRevised.pdf 4.1 – 4.4)
| Research document repository, completed research, publication records and archiving.
| Module 1 keeps the submission/review workflow; this module keeps organized outputs.
*/
require_once 'db.php';
require_once 'includes/layout.php';
require_once 'includes/repository.php';

$user = crad_current_user();
$userId = (int) $user['id'];
$canUpload = can('documents.upload');
$canManage = can('documents.manage');
$isPersonnel = in_array($user['role'], crad_personnel_roles(), true);
$back = 'documentation_publication.php';
$programs = crad_programs();
$terms = crad_terms();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['form_action'] ?? '');
    $tabBack = preg_match('/^[a-z]+$/', (string) ($_POST['return_tab'] ?? '')) ? $_POST['return_tab'] : 'repository';
    crad_require_post_token($back . '?tab=' . $tabBack);

    if ($action === 'upload_document') {
        if (!$canUpload) {
            crad_forbidden('Your account cannot add documents to the repository.');
        }
        $title = crad_post_str('title', 255);
        $category = crad_post_str('category', 40);
        $access = crad_post_str('access_level', 20);
        $proposalId = crad_post_int('proposal_id');
        if ($title === '' || !in_array($category, crad_repository_categories(), true) || !isset(crad_access_levels()[$access])) {
            crad_flash('error', 'Enter the title, category and access level.');
            crad_redirect($back . '?tab=upload');
        }
        $project = $proposalId ? crad_proposal_access($proposalId) : null;
        if ($proposalId && !$project) {
            crad_flash('error', 'Choose a research project you have access to.');
            crad_redirect($back . '?tab=upload');
        }
        $stored = crad_store_upload($_FILES['document'] ?? null, 'repository', 'repository');
        if (!$stored['ok']) {
            crad_flash('error', $stored['error']);
            crad_redirect($back . '?tab=upload');
        }
        $programId = crad_post_int('program_id') ?: ($project['program_id'] ?? null);
        $pdo->prepare(
            'INSERT INTO repository_documents (title, category, proposal_id, authors, abstract, keywords, access_level, department_id, program_id, academic_term_id, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $title, $category, $proposalId ?: null, crad_post_str('authors', 500) ?: ($project['research_team'] ?? null),
            crad_post_str('abstract', 10000) ?: null, crad_post_str('keywords', 500) ?: null, $access,
            $programId ? ($programs[$programId]['department_id'] ?? null) : null, $programId ?: null,
            crad_post_int('academic_term_id') ?: ($project['academic_term_id'] ?? null), $userId,
        ]);
        $documentId = (int) $pdo->lastInsertId();
        crad_repository_add_version($documentId, $stored, crad_post_str('change_notes', 500));
        crad_document_activity($documentId, 'Uploaded', $category . ' · ' . $access);
        if ($proposalId) {
            crad_notify(crad_proposal_audience($proposalId, ['group', 'adviser']), 'Document', 'Document added to the repository',
                '"' . $title . '" was added for "' . $project['project_title'] . '".', 'repository_document.php?id=' . $documentId, 'documents');
        }
        crad_audit('repository.upload', 'documents', 'Document #' . $documentId . ': ' . $title);
        crad_flash('success', 'Document added to the repository.');
        crad_redirect('repository_document.php?id=' . $documentId);
    }

    if ($action === 'register_completion') {
        if (!$canManage || !can('research.decide') && !can('research.manage')) {
            crad_forbidden('Only authorized CRAD personnel can register completed research.');
        }
        $proposalId = crad_post_int('proposal_id');
        if (!crad_proposal_access($proposalId)) {
            crad_forbidden('This research record is not available to your account.');
        }
        [$ok, $error] = crad_register_completion($proposalId, crad_clean_date($_POST['completion_date'] ?? '') ?? date('Y-m-d'), crad_post_str('access_level', 20));
        crad_flash($ok ? 'success' : 'error', $ok ? 'Research registered as completed and its final manuscript stored in the repository.' : $error);
        crad_redirect($back . '?tab=completed');
    }

    if ($action === 'save_publication') {
        if (!$canManage) {
            crad_forbidden('Only document managers can record publications.');
        }
        $publicationId = crad_post_int('publication_id');
        $data = [
            'title' => crad_post_str('title', 255),
            'authors' => crad_post_str('authors', 500),
            'venue_type' => in_array(crad_post_str('venue_type', 20), ['Journal', 'Conference', 'Book / Chapter', 'Other'], true) ? crad_post_str('venue_type', 20) : 'Journal',
            'venue_name' => crad_post_str('venue_name', 255),
            'publication_date' => crad_clean_date($_POST['publication_date'] ?? ''),
            'status' => in_array(crad_post_str('status', 20), ['In Preparation', 'Submitted', 'Accepted', 'Published'], true) ? crad_post_str('status', 20) : 'In Preparation',
            'doi_or_link' => crad_post_str('doi_or_link', 500) ?: null,
            'notes' => crad_post_str('notes', 500) ?: null,
            'proposal_id' => crad_post_int('proposal_id') ?: null,
        ];
        if ($data['title'] === '' || $data['authors'] === '' || $data['venue_name'] === '') {
            crad_flash('error', 'Enter the publication title, authors and journal or conference.');
            crad_redirect($back . '?tab=publications');
        }
        if ($data['status'] === 'Published' && !$data['publication_date']) {
            crad_flash('error', 'Enter the publication date of a published output.');
            crad_redirect($back . '?tab=publications');
        }
        if ($data['proposal_id'] && !crad_proposal_access((int) $data['proposal_id'])) {
            $data['proposal_id'] = null;
        }
        if ($publicationId) {
            $sets = implode(', ', array_map(static fn($k) => "`$k` = ?", array_keys($data)));
            $pdo->prepare("UPDATE publications SET $sets WHERE id = ?")->execute(array_merge(array_values($data), [$publicationId]));
        } else {
            $data['created_by'] = $userId;
            $pdo->prepare('INSERT INTO publications (' . implode(', ', array_map(static fn($k) => "`$k`", array_keys($data))) . ') VALUES (' . implode(', ', array_fill(0, count($data), '?')) . ')')
                ->execute(array_values($data));
            if ($data['proposal_id']) {
                crad_notify(crad_proposal_audience((int) $data['proposal_id'], ['group', 'adviser']), 'Document', 'Publication recorded',
                    '"' . $data['title'] . '" (' . $data['venue_name'] . ') was recorded as ' . strtolower($data['status']) . '.', $back . '?tab=publications', 'documents');
            }
        }
        crad_audit('publication.save', 'documents', ($publicationId ? 'Updated' : 'Recorded') . ' publication: ' . $data['title']);
        crad_flash('success', 'Publication record saved.');
        crad_redirect($back . '?tab=publications');
    }

    if ($action === 'archive_research' || $action === 'restore_research') {
        if (!$canManage) {
            crad_forbidden('Only document managers can archive research.');
        }
        $proposalId = crad_post_int('proposal_id');
        $project = crad_proposal_access($proposalId);
        if (!$project || $project['status'] !== 'Completed') {
            crad_flash('error', 'Only completed research can be archived.');
            crad_redirect($back . '?tab=completed');
        }
        $archive = $action === 'archive_research';
        $pdo->prepare('UPDATE research_proposal_submissions SET archived_at = ?, archived_by = ? WHERE id = ?')
            ->execute([$archive ? date('Y-m-d H:i:s') : null, $archive ? $userId : null, $proposalId]);
        $docs = $pdo->prepare('SELECT id FROM repository_documents WHERE proposal_id = ?');
        $docs->execute([$proposalId]);
        foreach ($docs->fetchAll(PDO::FETCH_COLUMN) as $documentId) {
            $pdo->prepare('UPDATE repository_documents SET status = ?, archived_at = ?, archived_by = ? WHERE id = ?')
                ->execute([$archive ? 'Archived' : 'Active', $archive ? date('Y-m-d H:i:s') : null, $archive ? $userId : null, $documentId]);
            crad_document_activity((int) $documentId, $archive ? 'Archived' : 'Restored', 'With research ' . $project['reference_no']);
        }
        crad_record_history($proposalId, 'Completed', 'Completed', $archive ? 'Research archived' : 'Research restored from archive');
        crad_audit($archive ? 'research.archive' : 'research.restore', 'documents', 'Project #' . $proposalId);
        crad_flash('success', $archive ? 'Research archived. Its history and files are preserved and can be retrieved by authorized users.' : 'Research restored from the archive.');
        crad_redirect($back . '?tab=' . ($archive ? 'archive' : 'completed'));
    }

    crad_flash('error', 'Unknown action.');
    crad_redirect($back);
}

/* ---------- Data ---------- */
$tabs = ['repository' => 'Research repository', 'completed' => 'Completed research', 'publications' => 'Publications'];
if ($isPersonnel) {
    $tabs['archive'] = 'Archive';
}
if ($canUpload) {
    $tabs['upload'] = '+ Add document';
}
$tab = crad_active_tab($tabs, 'repository');

[$repoScope, $repoParams] = crad_repository_scope('r');
[$researchScope, $researchParams] = crad_research_scope('p');
$counts = $pdo->prepare("SELECT r.status, COUNT(*) FROM repository_documents r WHERE $repoScope GROUP BY r.status");
$counts->execute($repoParams);
$docCounts = $counts->fetchAll(PDO::FETCH_KEY_PAIR);
$completedCount = $pdo->prepare("SELECT COUNT(*) FROM research_proposal_submissions p WHERE $researchScope AND p.status = 'Completed' AND p.archived_at IS NULL");
$completedCount->execute($researchParams);
$publicationCounts = $pdo->query('SELECT status, COUNT(*) FROM publications GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$archivedCount = $pdo->prepare("SELECT COUNT(*) FROM research_proposal_submissions p WHERE $researchScope AND p.archived_at IS NOT NULL");
$archivedCount->execute($researchParams);

crad_page_start('Documentation & Publication');
echo crad_module_header('documents', 'Organized research document repository, completed research outputs, publication records and archiving.',
    $canUpload ? '<a class="crad-btn" href="?tab=upload">+ Add document</a>' : '');
?>
<div class="crad-stats">
    <?= crad_stat('Repository documents', (int) ($docCounts['Active'] ?? 0), 'Available to you', '?tab=repository') ?>
    <?= crad_stat('Completed research', (int) $completedCount->fetchColumn(), 'Registered outputs', '?tab=completed', 'good') ?>
    <?= crad_stat('Published outputs', (int) ($publicationCounts['Published'] ?? 0), 'Journal / conference', '?tab=publications', 'info') ?>
    <?= crad_stat('In the pipeline', (int) ($publicationCounts['Submitted'] ?? 0) + (int) ($publicationCounts['Accepted'] ?? 0) + (int) ($publicationCounts['In Preparation'] ?? 0), 'Being published', '?tab=publications') ?>
    <?php if ($isPersonnel): ?><?= crad_stat('Archived research', (int) $archivedCount->fetchColumn(), 'Preserved records', '?tab=archive', '') ?><?php endif; ?>
</div>
<?= crad_tabs($tabs, $tab) ?>

<?php if ($tab === 'repository' || $tab === 'archive'): ?>
    <?php
    $archive = $tab === 'archive';
    $filters = ['q' => crad_get_str('q', 120), 'category' => crad_get_str('category', 40), 'program' => crad_get_int('program'), 'term' => crad_get_int('term'), 'access' => crad_get_str('access', 20)];
    $where = [$repoScope, $archive ? "r.status = 'Archived'" : "r.status = 'Active'"];
    $params = $repoParams;
    if ($filters['q'] !== '') {
        $where[] = '(r.title LIKE ? OR r.authors LIKE ? OR r.abstract LIKE ? OR r.keywords LIKE ? OR p.reference_no LIKE ?)';
        $like = '%' . $filters['q'] . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }
    if (in_array($filters['category'], crad_repository_categories(), true)) {
        $where[] = 'r.category = ?';
        $params[] = $filters['category'];
    }
    if ($filters['program']) {
        $where[] = 'r.program_id = ?';
        $params[] = $filters['program'];
    }
    if ($filters['term']) {
        $where[] = 'r.academic_term_id = ?';
        $params[] = $filters['term'];
    }
    if (isset(crad_access_levels()[$filters['access']])) {
        $where[] = 'r.access_level = ?';
        $params[] = $filters['access'];
    }
    $documents = $pdo->prepare(
        "SELECT r.*, p.reference_no, ap.code AS program_code, CONCAT(t.academic_year, ' · ', t.semester) AS term_label,
                v.version_no, v.uploaded_at AS version_at, u.full_name AS created_by_name
         FROM repository_documents r
         LEFT JOIN research_proposal_submissions p ON p.id = r.proposal_id
         LEFT JOIN academic_programs ap ON ap.id = r.program_id
         LEFT JOIN academic_terms t ON t.id = r.academic_term_id
         LEFT JOIN users u ON u.id = r.created_by
         LEFT JOIN repository_document_versions v ON v.id = (SELECT id FROM repository_document_versions WHERE document_id = r.id ORDER BY version_no DESC LIMIT 1)
         WHERE " . implode(' AND ', $where) . ' ORDER BY r.updated_at DESC LIMIT 500'
    );
    $documents->execute($params);
    $documents = $documents->fetchAll(PDO::FETCH_ASSOC);
    ?>
    <?php if ($archive): ?>
        <?php
        $archivedResearch = $pdo->prepare(
            "SELECT p.id, p.reference_no, p.project_title, p.completion_date, p.archived_at, ap.code AS program_code, u.full_name AS archived_by_name
             FROM research_proposal_submissions p LEFT JOIN academic_programs ap ON ap.id = p.program_id LEFT JOIN users u ON u.id = p.archived_by
             WHERE $researchScope AND p.archived_at IS NOT NULL ORDER BY p.archived_at DESC"
        );
        $archivedResearch->execute($researchParams);
        $archivedRows = $archivedResearch->fetchAll(PDO::FETCH_ASSOC);
        ?>
        <section class="crad-card">
            <h2>Archived research records</h2>
            <p class="crad-sub">Completed research moved to the archive. Full history and files are preserved for authorized retrieval.</p>
            <?php if (!$archivedRows): ?><?= crad_empty('No archived research') ?><?php else: ?>
            <div class="crad-table-wrap"><table class="crad-table">
                <thead><tr><th>Reference</th><th>Research</th><th>Program</th><th>Completed</th><th>Archived</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($archivedRows as $row): ?>
                    <tr><td><a href="research_project.php?id=<?= (int) $row['id'] ?>"><?= e($row['reference_no']) ?></a></td><td><?= e($row['project_title']) ?></td><td><?= e($row['program_code'] ?: '—') ?></td>
                        <td class="crad-small"><?= e(crad_date($row['completion_date'])) ?></td><td class="crad-small"><?= e(crad_date($row['archived_at'])) ?><div class="crad-muted">by <?= e($row['archived_by_name'] ?: '—') ?></div></td>
                        <td><?php if ($canManage): ?><form method="post" class="crad-inline-form"><?= crad_csrf_field() ?><input type="hidden" name="form_action" value="restore_research"><input type="hidden" name="proposal_id" value="<?= (int) $row['id'] ?>"><button class="crad-btn secondary small">Restore</button></form><?php endif; ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <section class="crad-card">
        <div class="crad-card-head">
            <div><h2><?= $archive ? 'Archived documents' : 'Research document repository' ?></h2>
                <p><?= $archive ? 'Documents preserved in the archive.' : 'Centralized storage of authorized research documents. Access follows each document\'s access level and your role.' ?></p></div>
            <?= crad_export_buttons('documents', array_filter($filters + ['archived' => $archive ? '1' : '']), 'Export') ?>
        </div>
        <form method="get" class="crad-filters">
            <input type="hidden" name="tab" value="<?= e($tab) ?>">
            <label class="crad-field">Search<input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Title, author, keyword, abstract"></label>
            <label class="crad-field">Category<select name="category"><?= crad_options(crad_repository_categories(), $filters['category'], false, 'All categories') ?></select></label>
            <label class="crad-field">Program<select name="program"><?= crad_options(array_map(static fn($p) => $p['code'], $programs), $filters['program'] ?: '', true, 'All programs') ?></select></label>
            <label class="crad-field">Academic term<select name="term"><?= crad_options(array_map(static fn($t) => $t['label'], $terms), $filters['term'] ?: '', true, 'All terms') ?></select></label>
            <label class="crad-field">Access<select name="access"><?= crad_options(array_combine(array_keys(crad_access_levels()), array_keys(crad_access_levels())), $filters['access'], true, 'Any') ?></select></label>
            <div style="display:flex;gap:8px"><button class="crad-btn">Search</button><a class="crad-btn secondary" href="?tab=<?= e($tab) ?>">Reset</a></div>
        </form>
        <?php if (!$documents): ?><?= crad_empty('No documents found', $canUpload && !$archive ? 'Add research documents with "+ Add document".' : '') ?><?php else: ?>
        <div class="crad-table-wrap"><table class="crad-table">
            <thead><tr><th>Document</th><th>Category</th><th>Research</th><th>Program / Term</th><th>Access</th><th>Latest version</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($documents as $document): ?>
                <tr>
                    <td><a href="repository_document.php?id=<?= (int) $document['id'] ?>" style="color:inherit"><strong><?= e($document['title']) ?></strong></a><div class="crad-muted crad-small"><?= e(crad_truncate($document['authors'] ?: '', 80)) ?></div></td>
                    <td class="crad-small"><?= e($document['category']) ?></td>
                    <td class="crad-small"><?= $document['reference_no'] ? '<a href="research_project.php?id=' . (int) $document['proposal_id'] . '">' . e($document['reference_no']) . '</a>' : '—' ?></td>
                    <td class="crad-small"><?= e($document['program_code'] ?: '—') ?><div class="crad-muted"><?= e($document['term_label'] ?: '') ?></div></td>
                    <td><?= crad_badge($document['access_level']) ?></td>
                    <td class="crad-small crad-nowrap">v<?= (int) $document['version_no'] ?> · <?= e(crad_date($document['version_at'])) ?></td>
                    <td class="crad-nowrap"><a class="crad-btn secondary small" href="download_document.php?id=<?= (int) $document['id'] ?>">Download</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section>

<?php elseif ($tab === 'completed'): ?>
    <?php
    $completed = $pdo->prepare(
        "SELECT p.id, p.reference_no, p.project_title, p.research_team, p.completion_date, p.final_document_id, ap.code AS program_code,
                CONCAT(t.academic_year, ' · ', t.semester) AS term_label, adv.name AS adviser_name,
                (SELECT COUNT(*) FROM publications pub WHERE pub.proposal_id = p.id) AS publications
         FROM research_proposal_submissions p
         LEFT JOIN academic_programs ap ON ap.id = p.program_id LEFT JOIN academic_terms t ON t.id = p.academic_term_id
         LEFT JOIN research_proposal_advisers rpa ON rpa.proposal_id = p.id LEFT JOIN advisers adv ON adv.id = rpa.adviser_id
         WHERE $researchScope AND p.status = 'Completed' AND p.archived_at IS NULL ORDER BY p.completion_date DESC"
    );
    $completed->execute($researchParams);
    $completedRows = $completed->fetchAll(PDO::FETCH_ASSOC);
    $eligible = [];
    if ($canManage && (can('research.decide') || can('research.manage'))) {
        $ready = $pdo->prepare("SELECT p.id, p.reference_no, p.project_title FROM research_proposal_submissions p WHERE $researchScope AND p.status = 'Approved' ORDER BY p.project_title");
        $ready->execute($researchParams);
        foreach ($ready->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row['problems'] = crad_completion_problems((int) $row['id']);
            $eligible[] = $row;
        }
    }
    ?>
    <section class="crad-card">
        <div class="crad-card-head">
            <div><h2>Completed research</h2><p>Registered completed projects, final manuscripts, completion dates and outputs.</p></div>
            <?= crad_export_buttons('completed', [], 'Export') ?>
        </div>
        <?php if (!$completedRows): ?><?= crad_empty('No completed research registered yet') ?><?php else: ?>
        <div class="crad-table-wrap"><table class="crad-table">
            <thead><tr><th>Reference</th><th>Research</th><th>Program / Term</th><th>Adviser</th><th>Completed</th><th>Outputs</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($completedRows as $row): ?>
                <tr>
                    <td class="crad-nowrap"><a href="research_project.php?id=<?= (int) $row['id'] ?>"><?= e($row['reference_no']) ?></a></td>
                    <td><strong><?= e($row['project_title']) ?></strong><div class="crad-muted crad-small"><?= e(crad_truncate($row['research_team'], 90)) ?></div></td>
                    <td class="crad-small"><?= e($row['program_code'] ?: '—') ?><div class="crad-muted"><?= e($row['term_label'] ?: '') ?></div></td>
                    <td class="crad-small"><?= e($row['adviser_name'] ?: '—') ?></td>
                    <td class="crad-small crad-nowrap"><?= e(crad_date($row['completion_date'])) ?></td>
                    <td class="crad-small"><?= $row['final_document_id'] ? '<a href="repository_document.php?id=' . (int) $row['final_document_id'] . '">Final manuscript</a>' : '—' ?><?= (int) $row['publications'] ? '<div>' . (int) $row['publications'] . ' publication(s)</div>' : '' ?></td>
                    <td><?php if ($canManage): ?><form method="post" class="crad-inline-form" data-confirm="Archive this research? It stays retrievable by authorized users."><?= crad_csrf_field() ?><input type="hidden" name="form_action" value="archive_research"><input type="hidden" name="return_tab" value="completed"><input type="hidden" name="proposal_id" value="<?= (int) $row['id'] ?>"><button class="crad-btn secondary small">Archive</button></form><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section>
    <?php if ($eligible): ?>
    <section class="crad-card">
        <h2>Register completed research</h2>
        <p class="crad-sub">Approved research ready for completion. Registration requires the final requirements (including the Final Manuscript) and no open revisions.</p>
        <?php foreach ($eligible as $row): ?>
            <div class="crad-list-row">
                <div><div class="crad-list-title"><a href="research_project.php?id=<?= (int) $row['id'] ?>"><?= e($row['reference_no']) ?></a> · <?= e($row['project_title']) ?></div>
                    <div class="crad-list-meta"><?= $row['problems'] ? '⚠ ' . e(implode(' ', $row['problems'])) : '✅ Ready to register' ?></div></div>
                <?php if (!$row['problems']): ?><button class="crad-btn small good" data-open="completionDialog" data-fill='<?= e(json_encode(['proposal_id' => $row['id'], 'project_label' => $row['reference_no'] . ' · ' . $row['project_title']])) ?>'>Register</button><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </section>
    <dialog class="crad-dialog" id="completionDialog"><form method="post">
        <h2>Register completed research</h2>
        <p class="crad-sub" data-text="project_label"></p>
        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="register_completion"><input type="hidden" name="return_tab" value="completed"><input type="hidden" name="proposal_id">
        <div class="crad-form-grid">
            <label class="crad-field">Completion date<input type="date" name="completion_date" required max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>"></label>
            <label class="crad-field">Repository access<select name="access_level"><?= crad_options(crad_access_levels(), 'Internal', true) ?></select></label>
        </div>
        <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn good">Register</button></div>
    </form></dialog>
    <?php endif; ?>

<?php elseif ($tab === 'publications'): ?>
    <?php
    $publicationFilter = crad_get_str('status', 20);
    $publications = $pdo->prepare(
        "SELECT pub.*, p.reference_no FROM publications pub LEFT JOIN research_proposal_submissions p ON p.id = pub.proposal_id
         WHERE (? = '' OR pub.status = ?) ORDER BY COALESCE(pub.publication_date, pub.created_at) DESC"
    );
    $publications->execute([$publicationFilter, $publicationFilter]);
    $publicationRows = $publications->fetchAll(PDO::FETCH_ASSOC);
    $linkable = $canManage ? $pdo->prepare("SELECT p.id, p.reference_no, p.project_title FROM research_proposal_submissions p WHERE $researchScope AND p.status IN ('Approved', 'Completed') ORDER BY p.project_title") : null;
    if ($linkable) {
        $linkable->execute($researchParams);
        $linkable = $linkable->fetchAll(PDO::FETCH_ASSOC);
    }
    ?>
    <section class="crad-card">
        <div class="crad-card-head">
            <div><h2>Publication records</h2><p>Publication title, authors, journal or conference, date, status and link or identifier.</p></div>
            <div class="crad-head-actions">
                <form method="get"><input type="hidden" name="tab" value="publications"><select name="status" data-autosubmit aria-label="Status" style="padding:8px;border-radius:8px;border:1px solid #cfd8e3"><?= crad_options(['In Preparation', 'Submitted', 'Accepted', 'Published'], $publicationFilter, false, 'All statuses') ?></select></form>
                <?= crad_export_buttons('publications', array_filter(['status' => $publicationFilter]), 'Export') ?>
                <?php if ($canManage): ?><button class="crad-btn" data-open="publicationDialog" data-fill='<?= e(json_encode(['publication_id' => 0, 'status' => 'In Preparation', 'venue_type' => 'Journal'])) ?>'>+ Record publication</button><?php endif; ?>
            </div>
        </div>
        <?php if (!$publicationRows): ?><?= crad_empty('No publications recorded yet') ?><?php else: ?>
        <div class="crad-table-wrap"><table class="crad-table">
            <thead><tr><th>Publication</th><th>Journal / conference</th><th>Date</th><th>Status</th><th>Link / DOI</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($publicationRows as $row): ?>
                <tr>
                    <td><strong><?= e($row['title']) ?></strong><div class="crad-muted crad-small"><?= e($row['authors']) ?><?= $row['reference_no'] ? ' · <a href="research_project.php?id=' . (int) $row['proposal_id'] . '">' . e($row['reference_no']) . '</a>' : '' ?></div></td>
                    <td class="crad-small"><?= e($row['venue_name']) ?><div class="crad-muted"><?= e($row['venue_type']) ?></div></td>
                    <td class="crad-small crad-nowrap"><?= e(crad_date($row['publication_date'])) ?></td>
                    <td><?= crad_badge($row['status'], ['Published' => 'good', 'Accepted' => 'info', 'Submitted' => 'warn'][$row['status']] ?? 'neutral') ?></td>
                    <td class="crad-small"><?php if ($row['doi_or_link']):
                        $isUrl = (bool) preg_match('#^https?://#i', $row['doi_or_link']);
                        $href = $isUrl ? $row['doi_or_link'] : (preg_match('#^10\.\d{4,}/#', $row['doi_or_link']) ? 'https://doi.org/' . $row['doi_or_link'] : null); ?>
                        <?= $href ? '<a href="' . e($href) . '" target="_blank" rel="noopener noreferrer">' . e(crad_truncate($row['doi_or_link'], 40)) . '</a>' : e($row['doi_or_link']) ?>
                    <?php else: ?>—<?php endif; ?></td>
                    <td><?php if ($canManage): ?><button class="crad-btn secondary small" data-open="publicationDialog" data-fill='<?= e(json_encode(array_intersect_key($row, array_flip(['title', 'authors', 'venue_type', 'venue_name', 'publication_date', 'status', 'doi_or_link', 'notes', 'proposal_id'])) + ['publication_id' => $row['id']])) ?>'>Edit</button><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section>
    <?php if ($canManage): ?>
    <dialog class="crad-dialog wide" id="publicationDialog"><form method="post">
        <h2>Publication record</h2>
        <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="save_publication"><input type="hidden" name="return_tab" value="publications"><input type="hidden" name="publication_id">
        <div class="crad-dialog-body crad-form-grid">
            <label class="crad-field full">Publication title <span class="req">*</span><input type="text" name="title" maxlength="255" required></label>
            <label class="crad-field full">Authors <span class="req">*</span><input type="text" name="authors" maxlength="500" required></label>
            <label class="crad-field">Type<select name="venue_type"><?= crad_options(['Journal', 'Conference', 'Book / Chapter', 'Other'], 'Journal') ?></select></label>
            <label class="crad-field">Journal / conference name <span class="req">*</span><input type="text" name="venue_name" maxlength="255" required></label>
            <label class="crad-field">Status<select name="status"><?= crad_options(['In Preparation', 'Submitted', 'Accepted', 'Published'], 'In Preparation') ?></select></label>
            <label class="crad-field">Publication date<input type="date" name="publication_date"></label>
            <label class="crad-field full">DOI or link<input type="text" name="doi_or_link" maxlength="500" placeholder="10.xxxx/… or https://…"></label>
            <label class="crad-field full">Related research<select name="proposal_id"><option value="0">— None —</option><?php foreach ($linkable ?: [] as $row): ?><option value="<?= (int) $row['id'] ?>"><?= e($row['reference_no'] . ' – ' . crad_truncate($row['project_title'], 70)) ?></option><?php endforeach; ?></select></label>
            <label class="crad-field full">Notes<input type="text" name="notes" maxlength="500"></label>
        </div>
        <div class="crad-dialog-actions"><button class="crad-btn secondary" data-close>Cancel</button><button class="crad-btn">Save</button></div>
    </form></dialog>
    <?php endif; ?>

<?php elseif ($tab === 'upload' && $canUpload): ?>
    <?php
    $linkProjects = $pdo->prepare("SELECT p.id, p.reference_no, p.project_title FROM research_proposal_submissions p WHERE $researchScope AND p.status <> 'Draft' ORDER BY p.project_title");
    $linkProjects->execute($researchParams);
    ?>
    <section class="crad-card">
        <h2>Add a document to the repository</h2>
        <p class="crad-sub">For organized research outputs (manuscripts, articles, posters, datasets, forms). Proposal submissions and revisions are handled in Module 1.</p>
        <form method="post" enctype="multipart/form-data">
            <?= crad_csrf_field() ?><input type="hidden" name="form_action" value="upload_document"><input type="hidden" name="return_tab" value="upload">
            <div class="crad-form-grid">
                <label class="crad-field full">Title <span class="req">*</span><input type="text" name="title" maxlength="255" required></label>
                <label class="crad-field">Category <span class="req">*</span><select name="category" required><?= crad_options(crad_repository_categories(), '', false, 'Choose') ?></select></label>
                <label class="crad-field">Access level <span class="req">*</span><select name="access_level" required><?= crad_options(crad_access_levels(), 'Internal', true) ?></select></label>
                <label class="crad-field">Related research<select name="proposal_id"><option value="0">— None —</option><?php foreach ($linkProjects->fetchAll(PDO::FETCH_ASSOC) as $row): ?><option value="<?= (int) $row['id'] ?>"><?= e($row['reference_no'] . ' – ' . crad_truncate($row['project_title'], 70)) ?></option><?php endforeach; ?></select></label>
                <label class="crad-field">Academic program<select name="program_id"><?= crad_options(array_map(static fn($p) => $p['code'] . ' – ' . $p['name'], $programs), '', true, 'Same as research / none') ?></select></label>
                <label class="crad-field">Academic term<select name="academic_term_id"><?= crad_options(array_map(static fn($t) => $t['label'], $terms), '', true, 'Same as research / none') ?></select></label>
                <label class="crad-field full">Authors<input type="text" name="authors" maxlength="500" placeholder="Defaults to the research group"></label>
                <label class="crad-field full">Abstract / description<textarea name="abstract" rows="4"></textarea></label>
                <label class="crad-field full">Keywords<input type="text" name="keywords" maxlength="500"></label>
                <label class="crad-field">File <span class="req">*</span><input type="file" name="document" required accept="<?= e(crad_upload_accept('repository')) ?>"></label>
                <label class="crad-field">Notes<input type="text" name="change_notes" maxlength="500"></label>
            </div>
            <div class="crad-form-actions"><button class="crad-btn">Add to repository</button></div>
        </form>
    </section>
<?php endif; ?>
<?php
crad_page_end();
