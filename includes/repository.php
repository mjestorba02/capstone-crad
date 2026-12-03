<?php
/*
|--------------------------------------------------------------------------
| MODULE 4 helpers – research document repository, versions, completed
| research registration, publications and archiving.
|--------------------------------------------------------------------------
| Access levels (PDF 4.1 security note, 5.1):
|   Public     – every signed-in user
|   Internal   – CRAD personnel (Super Admin, Admin, Staff, Coordinator, Academic Staff)
|   Restricted – administrators and document managers, plus the linked project's
|                group, adviser and panel
| Department/program restrictions of the user also apply to Internal/Restricted files.
*/

function crad_repository_categories(): array
{
    return ['Research Proposal', 'Final Manuscript', 'Journal Article', 'Conference Paper', 'Poster / Presentation', 'Dataset', 'Form / Template', 'Other'];
}

function crad_access_levels(): array
{
    return [
        'Public' => 'Public – all signed-in users',
        'Internal' => 'Internal – CRAD personnel only',
        'Restricted' => 'Restricted – managers and the project\'s group, adviser and panel',
    ];
}

/** WHERE condition for repository documents the current user may retrieve. */
function crad_repository_scope(string $alias = 'r'): array
{
    $role = crad_current_role();
    $unit = crad_user_unit();
    $unitSql = '1=1';
    $unitParams = [];
    if ($unit['program_id']) {
        $unitSql = "($alias.program_id IS NULL OR $alias.program_id = ?)";
        $unitParams = [$unit['program_id']];
    } elseif ($unit['department_id']) {
        $unitSql = "($alias.department_id IS NULL OR $alias.department_id = ?)";
        $unitParams = [$unit['department_id']];
    }
    $personnel = in_array($role, crad_personnel_roles(), true);

    $parts = ["($alias.access_level = 'Public'" . ($personnel ? '' : " AND $alias.status = 'Active'") . ')'];
    $params = [];
    if ($personnel) {
        $parts[] = "($alias.access_level = 'Internal' AND $unitSql)";
        $params = array_merge($params, $unitParams);
    }
    if (can('documents.manage')) {
        $parts[] = "($alias.access_level = 'Restricted' AND $unitSql)";
        $params = array_merge($params, $unitParams);
    }
    [$ownSql, $ownParams] = crad_own_research_sql();
    [$assignedSql, $assignedParams] = crad_assigned_research_sql();
    $parts[] = "($alias.proposal_id IS NOT NULL AND ($alias.proposal_id IN ($ownSql) OR $alias.proposal_id IN ($assignedSql)))";
    $params = array_merge($params, $ownParams, $assignedParams);

    return ['(' . implode(' OR ', $parts) . ')', $params];
}

function crad_repository_document(int $documentId): ?array
{
    [$scopeSql, $scopeParams] = crad_repository_scope('r');
    $statement = crad_db()->prepare(
        "SELECT r.*, p.reference_no, p.project_title, ap.code AS program_code, ap.name AS program_name, d.name AS department_name,
                CONCAT(t.academic_year, ' · ', t.semester) AS term_label, u.full_name AS created_by_name, au.full_name AS archived_by_name
         FROM repository_documents r
         LEFT JOIN research_proposal_submissions p ON p.id = r.proposal_id
         LEFT JOIN academic_programs ap ON ap.id = r.program_id
         LEFT JOIN departments d ON d.id = r.department_id
         LEFT JOIN academic_terms t ON t.id = r.academic_term_id
         LEFT JOIN users u ON u.id = r.created_by
         LEFT JOIN users au ON au.id = r.archived_by
         WHERE r.id = ? AND $scopeSql"
    );
    $statement->execute(array_merge([$documentId], $scopeParams));

    return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
}

function crad_repository_versions(int $documentId): array
{
    $statement = crad_db()->prepare(
        'SELECT v.*, u.full_name AS uploader_name FROM repository_document_versions v
         LEFT JOIN users u ON u.id = v.uploaded_by WHERE v.document_id = ? ORDER BY v.version_no DESC'
    );
    $statement->execute([$documentId]);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function crad_document_activity(int $documentId, string $action, ?string $details = null): void
{
    $actor = crad_actor();
    crad_db()->prepare(
        'INSERT INTO document_activity (document_id, action, details, user_id, user_name) VALUES (?, ?, ?, ?, ?)'
    )->execute([$documentId, mb_substr($action, 0, 60), $details !== null ? mb_substr($details, 0, 500) : null, $actor['id'], $actor['name']]);
}

/** Adds a new file version to a repository document. Returns the version number. */
function crad_repository_add_version(int $documentId, array $stored, ?string $notes): int
{
    $pdo = crad_db();
    $next = $pdo->prepare('SELECT COALESCE(MAX(version_no), 0) + 1 FROM repository_document_versions WHERE document_id = ?');
    $next->execute([$documentId]);
    $version = (int) $next->fetchColumn();
    $pdo->prepare(
        'INSERT INTO repository_document_versions (document_id, version_no, original_filename, stored_filename, file_size, mime_type, change_notes, uploaded_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$documentId, $version, $stored['original'], $stored['stored'], $stored['size'], $stored['mime'], $notes !== '' ? $notes : null, $_SESSION['user_id'] ?? null]);
    $pdo->prepare('UPDATE repository_documents SET updated_at = NOW() WHERE id = ?')->execute([$documentId]);

    return $version;
}

/**
 * Registers a research project as completed (PDF 4.3): stores the final manuscript in the
 * repository, records the completion date, and sets the official status to Completed.
 * @return array{0: bool, 1: string}
 */
function crad_register_completion(int $proposalId, string $completionDate, string $accessLevel): array
{
    $pdo = crad_db();
    $project = $pdo->prepare('SELECT * FROM research_proposal_submissions WHERE id = ?');
    $project->execute([$proposalId]);
    $p = $project->fetch(PDO::FETCH_ASSOC);
    if (!$p) {
        return [false, 'The research record was not found.'];
    }
    if ($p['status'] !== 'Approved') {
        return [false, 'Only approved research can be registered as completed.'];
    }
    $problems = crad_completion_problems($proposalId);
    if ($problems) {
        return [false, implode(' ', $problems)];
    }
    if (!isset(crad_access_levels()[$accessLevel])) {
        $accessLevel = 'Internal';
    }

    $manuscript = $pdo->prepare(
        "SELECT d.* FROM proposal_documents d JOIN requirement_types rt ON rt.id = d.requirement_type_id
         WHERE d.proposal_id = ? AND rt.applies_to = 'Final' AND rt.name = 'Final Manuscript'
         ORDER BY d.version_no DESC, d.id DESC LIMIT 1"
    );
    $manuscript->execute([$proposalId]);
    $file = $manuscript->fetch(PDO::FETCH_ASSOC);
    if (!$file) {
        return [false, 'Upload the Final Manuscript before registering the research as completed.'];
    }
    $source = crad_upload_path('research_documents', $file['stored_filename']);
    if (!is_file($source)) {
        return [false, 'The Final Manuscript file is missing from the server. Upload it again.'];
    }
    $ext = strtolower(pathinfo($file['stored_filename'], PATHINFO_EXTENSION)) ?: 'pdf';
    $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!copy($source, crad_upload_dir('repository') . DIRECTORY_SEPARATOR . $storedName)) {
        return [false, 'The final manuscript could not be copied to the repository.'];
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            "INSERT INTO repository_documents (title, category, proposal_id, authors, abstract, keywords, access_level, department_id, program_id, academic_term_id, created_by)
             VALUES (?, 'Final Manuscript', ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $p['project_title'], $proposalId, $p['research_team'] ?: $p['principal_investigator'], $p['abstract'], $p['keywords'],
            $accessLevel, $p['department_id'], $p['program_id'], $p['academic_term_id'], $_SESSION['user_id'] ?? null,
        ]);
        $documentId = (int) $pdo->lastInsertId();
        crad_repository_add_version($documentId, [
            'original' => $file['original_filename'], 'stored' => $storedName, 'size' => $file['file_size'], 'mime' => $file['mime_type'],
        ], 'Final manuscript (version ' . $file['version_no'] . ' of the project documents)');
        crad_document_activity($documentId, 'Registered', 'Completed research registered from ' . ($p['reference_no'] ?: 'project #' . $proposalId) . '.');
        $pdo->prepare('UPDATE research_proposal_submissions SET final_document_id = ?, completion_date = ? WHERE id = ?')
            ->execute([$documentId, $completionDate, $proposalId]);
        [$ok, $error] = crad_change_status($proposalId, 'Completed', 'Registered as completed research', 'Completion date: ' . date('M j, Y', strtotime($completionDate)));
        if (!$ok) {
            throw new RuntimeException($error);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        crad_remove_upload('repository', $storedName);

        return [false, $exception instanceof RuntimeException ? $exception->getMessage() : 'The completion could not be registered.'];
    }
    crad_audit('research.completed', 'documents', 'Project #' . $proposalId . ' registered as completed; repository document #' . $documentId);

    return [true, ''];
}
