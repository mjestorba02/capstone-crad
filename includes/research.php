<?php
/*
|--------------------------------------------------------------------------
| CRAD RESEARCH DOMAIN LAYER
|--------------------------------------------------------------------------
| Shared logic for the six core modules (CRADRevised.pdf):
| settings and academic configuration, reference numbers, secure uploads,
| record-level access (own / assigned / department), the proposal workflow,
| status history, requirement checklists, revisions and milestones.
*/

require_once __DIR__ . '/notify.php';

const CRAD_UPLOAD_MAX_BYTES = 20 * 1024 * 1024;

function crad_db(): PDO
{
    global $pdo;

    return $pdo;
}

/* =========================================================
   SETTINGS + ACADEMIC CONFIGURATION (4.1)
========================================================= */

function crad_settings(bool $refresh = false): array
{
    static $settings = null;
    if ($settings === null || $refresh) {
        $settings = [];
        try {
            foreach (crad_db()->query('SELECT setting_key, setting_value FROM system_settings') as $row) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }
        } catch (PDOException $exception) {
            $settings = [];
        }
    }

    return $settings;
}

function crad_setting(string $key, ?string $default = null): ?string
{
    $settings = crad_settings();

    return array_key_exists($key, $settings) ? $settings[$key] : $default;
}

function crad_setting_int(string $key, int $default): int
{
    $value = crad_setting($key);

    return is_numeric($value) ? (int) $value : $default;
}

function crad_setting_save(string $key, string $value): void
{
    crad_db()->prepare(
        'INSERT INTO system_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
    )->execute([$key, $value, $_SESSION['user_id'] ?? null]);
    crad_settings(true);
}

function crad_departments(bool $activeOnly = true): array
{
    $rows = crad_db()->query(
        'SELECT id, code, name, status FROM departments' . ($activeOnly ? " WHERE status = 'Active'" : '') . ' ORDER BY name'
    )->fetchAll(PDO::FETCH_ASSOC);

    return array_column($rows, null, 'id');
}

function crad_programs(bool $activeOnly = true): array
{
    $rows = crad_db()->query(
        'SELECT ap.id, ap.code, ap.name, ap.department_id, ap.status, d.name AS department_name
         FROM academic_programs ap LEFT JOIN departments d ON d.id = ap.department_id'
        . ($activeOnly ? " WHERE ap.status = 'Active'" : '') . ' ORDER BY ap.name'
    )->fetchAll(PDO::FETCH_ASSOC);

    return array_column($rows, null, 'id');
}

function crad_categories(): array
{
    return crad_db()->query(
        "SELECT name FROM research_categories WHERE status = 'Active' ORDER BY sort_order, name"
    )->fetchAll(PDO::FETCH_COLUMN);
}

function crad_term_label(?array $term): string
{
    return $term ? $term['academic_year'] . ' · ' . $term['semester'] : '—';
}

function crad_terms(): array
{
    $rows = crad_db()->query(
        "SELECT id, academic_year, semester, start_date, end_date, status FROM academic_terms
         ORDER BY academic_year DESC, FIELD(semester, 'Summer', 'Second Semester', 'First Semester')"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        $row['label'] = crad_term_label($row);
    }

    return array_column($rows, null, 'id');
}

function crad_active_term(): ?array
{
    foreach (crad_terms() as $term) {
        if ($term['status'] === 'Active') {
            return $term;
        }
    }
    $today = date('Y-m-d');
    foreach (crad_terms() as $term) {
        if ($term['start_date'] && $term['end_date'] && $term['start_date'] <= $today && $term['end_date'] >= $today) {
            return $term;
        }
    }

    return null;
}

/* =========================================================
   STATUSES
========================================================= */

function crad_proposal_statuses(): array
{
    return ['Draft', 'Submitted', 'Under Review', 'For Revision', 'Resubmitted', 'Approved', 'Completed'];
}

/** Badge tone used across all modules. */
function crad_status_tone(?string $status): string
{
    return [
        'Draft' => 'neutral', 'Submitted' => 'info', 'Under Review' => 'info', 'For Revision' => 'warn',
        'Resubmitted' => 'info', 'Approved' => 'good', 'Completed' => 'good',
        'Missing' => 'bad', 'Verified' => 'good', 'Needs Revision' => 'warn', 'Waived' => 'neutral',
        'Open' => 'warn', 'Accepted' => 'good', 'Cancelled' => 'neutral',
        'Pending' => 'warn', 'In Progress' => 'info',
        'Upcoming' => 'info', 'Closed' => 'neutral', 'Archived' => 'neutral', 'Active' => 'good', 'Inactive' => 'neutral',
        'For Compliance' => 'warn', 'Not Approved' => 'bad', 'Withdrawn' => 'neutral',
        'Under Evaluation' => 'info', 'Returned' => 'warn', 'Scheduled' => 'info', 'Confirmed' => 'good',
        'Rescheduled' => 'warn',
        'Passed' => 'good', 'Passed with Minor Revisions' => 'good', 'Passed with Major Revisions' => 'warn',
        'Re-defense Required' => 'bad', 'Deferred' => 'neutral',
        'Public' => 'good', 'Internal' => 'info', 'Restricted' => 'warn',
        'Published' => 'good', 'In Preparation' => 'neutral',
        'Available' => 'good', 'Limited' => 'warn', 'On Leave' => 'bad', 'Unavailable' => 'bad',
    ][(string) $status] ?? 'neutral';
}

function crad_status_explanation(string $status): string
{
    return [
        'Draft' => 'The group is still preparing the research record. It is not yet visible to CRAD reviewers.',
        'Submitted' => 'The proposal was submitted and is waiting for CRAD to start the review.',
        'Under Review' => 'Assigned reviewers are evaluating the proposal and its documents.',
        'For Revision' => 'The proposal was returned for revision. The group must address the revision requests and resubmit.',
        'Resubmitted' => 'The group submitted the requested revisions. CRAD will check them and continue the review.',
        'Approved' => 'The proposal was approved by authorized CRAD personnel. Next: defenses, final requirements and completion.',
        'Completed' => 'The research was completed and registered. Its final outputs are kept in the repository.',
    ][$status] ?? '';
}

/* =========================================================
   REFERENCE NUMBERS
========================================================= */

function crad_next_reference(string $prefix, string $table, string $column = 'reference_no'): string
{
    if (!preg_match('/^[a-z_]+$/', $table) || !preg_match('/^[a-z_]+$/', $column)) {
        throw new InvalidArgumentException('Invalid reference table.');
    }
    $base = $prefix . '-' . date('Y') . '-';
    $statement = crad_db()->prepare(
        "SELECT MAX(CAST(SUBSTRING(`$column`, ?) AS UNSIGNED)) FROM `$table` WHERE `$column` LIKE ?"
    );
    $statement->execute([strlen($base) + 1, $base . '%']);
    $next = (int) $statement->fetchColumn() + 1;

    return $base . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

/* =========================================================
   SECURE UPLOADS
========================================================= */

function crad_upload_profiles(): array
{
    $office = [
        'application/zip', 'application/octet-stream', 'application/x-zip-compressed',
    ];

    return [
        'research' => [
            'pdf' => ['application/pdf'],
            'doc' => ['application/msword', 'application/octet-stream'],
            'docx' => array_merge(['application/vnd.openxmlformats-officedocument.wordprocessingml.document'], $office),
        ],
        'funding' => [
            'pdf' => ['application/pdf'],
            'doc' => ['application/msword', 'application/octet-stream'],
            'docx' => array_merge(['application/vnd.openxmlformats-officedocument.wordprocessingml.document'], $office),
            'xls' => ['application/vnd.ms-excel', 'application/octet-stream'],
            'xlsx' => array_merge(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'], $office),
            'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
        ],
        'repository' => [
            'pdf' => ['application/pdf'],
            'doc' => ['application/msword', 'application/octet-stream'],
            'docx' => array_merge(['application/vnd.openxmlformats-officedocument.wordprocessingml.document'], $office),
            'ppt' => ['application/vnd.ms-powerpoint', 'application/octet-stream'],
            'pptx' => array_merge(['application/vnd.openxmlformats-officedocument.presentationml.presentation'], $office),
            'xls' => ['application/vnd.ms-excel', 'application/octet-stream'],
            'xlsx' => array_merge(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'], $office),
            'csv' => ['text/csv', 'text/plain', 'application/csv'],
            'zip' => ['application/zip', 'application/x-zip-compressed'],
            'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
        ],
    ];
}

function crad_upload_accept(string $profile): string
{
    return implode(',', array_map(static fn($ext) => '.' . $ext, array_keys(crad_upload_profiles()[$profile] ?? [])));
}

function crad_upload_dir(string $folder): string
{
    if (!preg_match('/^[a-z_]+$/', $folder)) {
        throw new InvalidArgumentException('Invalid upload folder.');
    }
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $folder;
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    if (!is_file($dir . DIRECTORY_SEPARATOR . '.htaccess')) {
        file_put_contents($dir . DIRECTORY_SEPARATOR . '.htaccess', "Require all denied\n");
    }

    return $dir;
}

/**
 * Validates and stores an uploaded file outside public access.
 * @return array{ok: bool, error?: string, original?: string, stored?: string, size?: int, mime?: string}
 */
function crad_store_upload(?array $file, string $folder, string $profile, bool $required = true): array
{
    if (!$file || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return $required ? ['ok' => false, 'error' => 'Choose a file to upload.'] : ['ok' => true, 'stored' => null];
    }
    if (is_array($file['error'])) {
        return ['ok' => false, 'error' => 'Upload one file at a time.'];
    }
    $errors = [
        UPLOAD_ERR_INI_SIZE => 'The file is larger than the server allows.',
        UPLOAD_ERR_FORM_SIZE => 'The file is too large.',
        UPLOAD_ERR_PARTIAL => 'The file was only partially uploaded. Try again.',
        UPLOAD_ERR_NO_TMP_DIR => 'The server has no temporary folder for uploads.',
        UPLOAD_ERR_CANT_WRITE => 'The server could not write the file.',
        UPLOAD_ERR_EXTENSION => 'The upload was blocked by the server.',
    ];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => $errors[$file['error']] ?? 'The upload failed.'];
    }
    $size = (int) $file['size'];
    if ($size < 1 || $size > CRAD_UPLOAD_MAX_BYTES) {
        return ['ok' => false, 'error' => 'Files must be between 1 byte and 20 MB.'];
    }

    $allowed = crad_upload_profiles()[$profile] ?? [];
    $original = basename(str_replace('\\', '/', (string) $file['name']));
    $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    if (!isset($allowed[$ext])) {
        return ['ok' => false, 'error' => 'Allowed file types: ' . strtoupper(implode(', ', array_keys($allowed))) . '.'];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: 'application/octet-stream';
    if (!in_array($mime, $allowed[$ext], true)) {
        return ['ok' => false, 'error' => 'The file content does not match its .' . $ext . ' extension.'];
    }
    if ($ext === 'pdf') {
        $handle = fopen($file['tmp_name'], 'rb');
        $signature = $handle ? fread($handle, 5) : '';
        if ($handle) {
            fclose($handle);
        }
        if ($signature !== '%PDF-') {
            return ['ok' => false, 'error' => 'The uploaded file is not a valid PDF.'];
        }
    }

    $stored = bin2hex(random_bytes(16)) . '.' . $ext;
    $destination = crad_upload_dir($folder) . DIRECTORY_SEPARATOR . $stored;
    $moved = is_uploaded_file($file['tmp_name'])
        ? move_uploaded_file($file['tmp_name'], $destination)
        : (PHP_SAPI === 'cli' && copy($file['tmp_name'], $destination));
    if (!$moved) {
        return ['ok' => false, 'error' => 'The server could not store the file.'];
    }

    return [
        'ok' => true,
        'original' => mb_substr($original, 0, 255),
        'stored' => $stored,
        'size' => $size,
        'mime' => $mime,
    ];
}

function crad_upload_path(string $folder, string $stored): string
{
    return crad_upload_dir($folder) . DIRECTORY_SEPARATOR . basename($stored);
}

function crad_remove_upload(string $folder, ?string $stored): void
{
    if ($stored) {
        $path = crad_upload_path($folder, $stored);
        if (is_file($path)) {
            unlink($path);
        }
    }
}

function crad_stream_file(string $path, string $downloadName, ?string $mime, bool $inline = false): void
{
    if (!is_file($path)) {
        http_response_code(404);
        echo 'The file is no longer available on the server.';
        exit;
    }
    $mime = $mime ?: 'application/octet-stream';
    $safeName = str_replace(['"', "\r", "\n"], '', $downloadName);
    $disposition = ($inline && in_array($mime, ['application/pdf', 'image/png', 'image/jpeg'], true)) ? 'inline' : 'attachment';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . $disposition . '; filename="' . $safeName . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

function crad_file_size_label(?int $bytes): string
{
    if (!$bytes) {
        return '—';
    }
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1) . ' MB';
    }

    return number_format(max(1, $bytes / 1024)) . ' KB';
}

/* =========================================================
   PEOPLE
========================================================= */

function crad_actor(): array
{
    $user = crad_current_user();

    return [
        'id' => isset($user['id']) ? (int) $user['id'] : null,
        'name' => (string) ($user['full_name'] ?? 'System'),
        'role' => (string) ($user['role'] ?? 'System'),
    ];
}

/** Adviser/panelist profile IDs that belong to a user account. */
function crad_user_adviser_ids(?array $user = null): array
{
    static $cache = [];
    $user = $user ?? crad_current_user();
    if (!$user) {
        return [];
    }
    $key = (int) $user['id'];
    if (!isset($cache[$key])) {
        $statement = crad_db()->prepare(
            'SELECT id FROM advisers
             WHERE user_id = ?
                OR (user_id IS NULL AND ((email IS NOT NULL AND email <> "" AND email = ?) OR LOWER(TRIM(name)) = LOWER(TRIM(?))))'
        );
        $statement->execute([$key, (string) ($user['email'] ?? ''), (string) ($user['full_name'] ?? '')]);
        $cache[$key] = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    return $cache[$key];
}

/** Department / program restriction for non-administrator personnel (PDF 4.1, 5.1). */
function crad_user_unit(): array
{
    $user = crad_current_user();
    if (!$user || in_array($user['role'], [ROLE_SUPER_ADMIN, ROLE_ADMIN], true)) {
        return ['department_id' => null, 'program_id' => null];
    }

    return [
        'department_id' => $user['department_id'] ? (int) $user['department_id'] : null,
        'program_id' => $user['program_id'] ? (int) $user['program_id'] : null,
    ];
}

function crad_user_unit_label(): string
{
    $unit = crad_user_unit();
    if ($unit['program_id']) {
        return (crad_programs(false)[$unit['program_id']]['name'] ?? 'Assigned program');
    }
    if ($unit['department_id']) {
        return (crad_departments(false)[$unit['department_id']]['name'] ?? 'Assigned department') . ' department';
    }

    return '';
}

/** SQL condition restricting rows to the user's department/program (columns on $alias). */
function crad_unit_condition(string $alias): array
{
    $unit = crad_user_unit();
    if ($unit['program_id']) {
        return ["$alias.program_id = ?", [$unit['program_id']]];
    }
    if ($unit['department_id']) {
        return ["$alias.department_id = ?", [$unit['department_id']]];
    }

    return ['1=1', []];
}

/** Active user IDs with one of the roles; optionally limited to a department (users without one are included). */
function crad_user_ids_by_roles(array $roles, ?int $departmentId = null): array
{
    if (!$roles) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($roles), '?'));
    $sql = "SELECT id FROM users WHERE status = 'Active' AND role IN ($placeholders)";
    $params = $roles;
    if ($departmentId) {
        $sql .= ' AND (department_id IS NULL OR department_id = ?)';
        $params[] = $departmentId;
    }
    $statement = crad_db()->prepare($sql);
    $statement->execute($params);

    return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
}

/* =========================================================
   RECORD-LEVEL ACCESS (5.1)
========================================================= */

function crad_int_list(array $ids): string
{
    $ids = array_values(array_filter(array_map('intval', $ids), static fn($id) => $id > 0));

    return $ids ? implode(',', $ids) : '0';
}

/** Projects the current user belongs to (creator or group member). */
function crad_own_research_sql(): array
{
    $userId = (int) ($_SESSION['user_id'] ?? 0);

    return [
        'SELECT id FROM research_proposal_submissions WHERE user_id = ?
         UNION SELECT proposal_id FROM research_group_members WHERE user_id = ?',
        [$userId, $userId],
    ];
}

/** Projects assigned to the current user as adviser, panelist, reviewer or defense participant. */
function crad_assigned_research_sql(): array
{
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $adviserIds = crad_int_list(crad_user_adviser_ids());

    return [
        "SELECT proposal_id FROM research_proposal_advisers WHERE adviser_id IN ($adviserIds)
         UNION SELECT proposal_id FROM research_proposal_panelists WHERE adviser_id IN ($adviserIds)
         UNION SELECT proposal_id FROM proposal_reviews WHERE reviewer_id = ? AND status <> 'Cancelled'
         UNION SELECT ds.proposal_id FROM defense_panelists dp JOIN defense_schedules ds ON ds.id = dp.defense_id
               WHERE ds.proposal_id IS NOT NULL AND (dp.user_id = ? OR dp.adviser_id IN ($adviserIds))",
        [$userId, $userId],
    ];
}

/**
 * WHERE condition for research projects the current user may see.
 * Drafts stay private to their group until they are submitted.
 */
function crad_research_scope(string $alias = 'p'): array
{
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $parts = [];
    $params = [];

    if (can('research.view_all')) {
        [$unitSql, $unitParams] = crad_unit_condition($alias);
        $parts[] = "($unitSql AND ($alias.status <> 'Draft' OR $alias.user_id = ?))";
        $params = array_merge($params, $unitParams, [$userId]);
    }
    if (can('research.view_own') || can('research.create')) {
        [$ownSql, $ownParams] = crad_own_research_sql();
        $parts[] = "$alias.id IN ($ownSql)";
        $params = array_merge($params, $ownParams);
    }
    if (can('research.view_assigned') || can('research.review')) {
        [$assignedSql, $assignedParams] = crad_assigned_research_sql();
        $parts[] = "($alias.status <> 'Draft' AND $alias.id IN ($assignedSql))";
        $params = array_merge($params, $assignedParams);
    }

    return $parts ? ['(' . implode(' OR ', $parts) . ')', $params] : ['0=1', []];
}

/** Proposal row (with names) if the current user may see it, plus relationship flags and capabilities. */
function crad_proposal_access(int $proposalId): ?array
{
    if ($proposalId < 1) {
        return null;
    }
    [$scopeSql, $scopeParams] = crad_research_scope('p');
    $statement = crad_db()->prepare(
        "SELECT p.*, d.name AS department_name, ap.name AS program_name, ap.code AS program_code,
                CONCAT(t.academic_year, ' · ', t.semester) AS term_label,
                owner.full_name AS owner_name, owner.email AS owner_email,
                adv.id AS adviser_id, adv.name AS adviser_name, adv.user_id AS adviser_user_id
         FROM research_proposal_submissions p
         LEFT JOIN departments d ON d.id = p.department_id
         LEFT JOIN academic_programs ap ON ap.id = p.program_id
         LEFT JOIN academic_terms t ON t.id = p.academic_term_id
         LEFT JOIN users owner ON owner.id = p.user_id
         LEFT JOIN research_proposal_advisers rpa ON rpa.proposal_id = p.id
         LEFT JOIN advisers adv ON adv.id = rpa.adviser_id
         WHERE p.id = ? AND $scopeSql
         LIMIT 1"
    );
    $statement->execute(array_merge([$proposalId], $scopeParams));
    $proposal = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$proposal) {
        return null;
    }

    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $adviserIds = crad_user_adviser_ids();
    $memberCheck = crad_db()->prepare('SELECT COUNT(*) FROM research_group_members WHERE proposal_id = ? AND user_id = ?');
    $memberCheck->execute([$proposalId, $userId]);
    $panelIds = crad_db()->prepare('SELECT adviser_id FROM research_proposal_panelists WHERE proposal_id = ?');
    $panelIds->execute([$proposalId]);
    $reviewCheck = crad_db()->prepare("SELECT COUNT(*) FROM proposal_reviews WHERE proposal_id = ? AND reviewer_id = ? AND status <> 'Cancelled'");
    $reviewCheck->execute([$proposalId, $userId]);

    $isGroup = (int) $proposal['user_id'] === $userId || (int) $memberCheck->fetchColumn() > 0;
    $isAdviser = $proposal['adviser_id'] && in_array((int) $proposal['adviser_id'], $adviserIds, true);
    $isPanel = (bool) array_intersect(array_map('intval', $panelIds->fetchAll(PDO::FETCH_COLUMN)), $adviserIds);
    $isReviewer = (int) $reviewCheck->fetchColumn() > 0;
    $isOffice = can('research.view_all');
    $status = $proposal['status'];
    $open = $status !== 'Completed' && empty($proposal['archived_at']);
    $groupCanAct = $isGroup && can('research.create') && $open;

    $proposal['rel'] = [
        'group' => $isGroup,
        'adviser' => (bool) $isAdviser,
        'panel' => $isPanel,
        'reviewer' => $isReviewer,
        'office' => $isOffice,
    ];
    $proposal['can'] = [
        'edit' => ($groupCanAct && in_array($status, ['Draft', 'For Revision'], true)) || (can('research.manage') && $open),
        'members' => ($groupCanAct && in_array($status, ['Draft', 'For Revision'], true)) || (can('research.manage') && $open),
        'submit' => $groupCanAct && $status === 'Draft',
        'upload' => $groupCanAct || (can('research.manage') && $open),
        'respond' => $groupCanAct,
        'review' => $open && can('research.review') && ($isOffice || $isReviewer || $isAdviser || $isPanel),
        'decide' => $open && can('research.decide'),
        'verify' => $open && (can('research.manage') || can('research.decide')),
        'manage' => can('research.manage'),
        'internal' => !$isGroup && ($isOffice || $isReviewer || $isAdviser || $isPanel),
        'delete_draft' => $isGroup && $status === 'Draft' && can('research.create'),
    ];

    return $proposal;
}

/* =========================================================
   PROPOSAL DATA
========================================================= */

function crad_proposal_members(int $proposalId): array
{
    $statement = crad_db()->prepare(
        "SELECT m.*, u.username, u.role AS account_role
         FROM research_group_members m LEFT JOIN users u ON u.id = m.user_id
         WHERE m.proposal_id = ? ORDER BY FIELD(m.member_role, 'Leader', 'Member'), m.member_name"
    );
    $statement->execute([$proposalId]);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

/** Replaces the member list. Members are linked to student accounts by student number, email or exact name. */
function crad_save_members(int $proposalId, array $members): void
{
    $pdo = crad_db();
    $clean = [];
    foreach ($members as $member) {
        $name = trim((string) ($member['name'] ?? ''));
        if ($name === '') {
            continue;
        }
        $key = mb_strtolower($name);
        if (isset($clean[$key])) {
            continue;
        }
        $clean[$key] = [
            'name' => mb_substr($name, 0, 150),
            'student_no' => mb_substr(trim((string) ($member['student_no'] ?? '')), 0, 50),
            'email' => mb_substr(trim((string) ($member['email'] ?? '')), 0, 150),
            'role' => ($member['role'] ?? '') === 'Leader' ? 'Leader' : 'Member',
        ];
    }

    $pdo->prepare('DELETE FROM research_group_members WHERE proposal_id = ?')->execute([$proposalId]);
    $find = $pdo->prepare(
        "SELECT id FROM users WHERE role = 'Student' AND status = 'Active' AND (
            (? <> '' AND student_id = ?) OR (? <> '' AND email = ?) OR LOWER(TRIM(full_name)) = LOWER(TRIM(?))
         ) ORDER BY (student_id = ?) DESC LIMIT 1"
    );
    $insert = $pdo->prepare(
        'INSERT INTO research_group_members (proposal_id, user_id, member_name, student_no, email, member_role)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $hasLeader = false;
    foreach ($clean as $member) {
        $find->execute([$member['student_no'], $member['student_no'], $member['email'], $member['email'], $member['name'], $member['student_no']]);
        $userId = $find->fetchColumn() ?: null;
        $role = $member['role'] === 'Leader' && !$hasLeader ? 'Leader' : 'Member';
        $hasLeader = $hasLeader || $role === 'Leader';
        $insert->execute([
            $proposalId, $userId, $member['name'],
            $member['student_no'] !== '' ? $member['student_no'] : null,
            $member['email'] !== '' ? $member['email'] : null,
            $role,
        ]);
    }
    if (!$hasLeader) {
        $pdo->prepare('UPDATE research_group_members SET member_role = "Leader" WHERE proposal_id = ? ORDER BY id LIMIT 1')
            ->execute([$proposalId]);
    }
    $names = array_column($clean, 'name');
    $pdo->prepare('UPDATE research_proposal_submissions SET research_team = ? WHERE id = ?')
        ->execute([mb_substr(implode(', ', $names), 0, 1000), $proposalId]);
}

function crad_requirement_types(string $appliesTo, bool $activeOnly = true): array
{
    $statement = crad_db()->prepare(
        'SELECT * FROM requirement_types WHERE applies_to = ?' . ($activeOnly ? " AND status = 'Active'" : '')
        . ' ORDER BY sort_order, name'
    );
    $statement->execute([$appliesTo]);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

/** All document versions of a project, newest first. */
function crad_proposal_documents(int $proposalId): array
{
    $statement = crad_db()->prepare(
        'SELECT d.*, rt.name AS requirement_name, rt.applies_to, u.full_name AS uploader_name
         FROM proposal_documents d
         LEFT JOIN requirement_types rt ON rt.id = d.requirement_type_id
         LEFT JOIN users u ON u.id = d.uploaded_by
         WHERE d.proposal_id = ?
         ORDER BY d.uploaded_at DESC, d.id DESC'
    );
    $statement->execute([$proposalId]);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Requirement checklist of a project for one stage (Proposal or Final).
 * Status is "Submitted" once a file exists, unless CRAD verified/returned/waived it.
 */
function crad_proposal_checklist(int $proposalId, string $stage): array
{
    $statement = crad_db()->prepare(
        "SELECT rt.id, rt.name, rt.description, rt.is_required, rt.applies_to,
                pr.status AS recorded_status, pr.remarks, pr.verified_at, v.full_name AS verified_by_name,
                latest.id AS document_id, latest.version_no, latest.original_filename, latest.uploaded_at,
                (SELECT COUNT(*) FROM proposal_documents c WHERE c.proposal_id = ? AND c.requirement_type_id = rt.id) AS version_count
         FROM requirement_types rt
         LEFT JOIN proposal_requirements pr ON pr.requirement_type_id = rt.id AND pr.proposal_id = ?
         LEFT JOIN users v ON v.id = pr.verified_by
         LEFT JOIN proposal_documents latest ON latest.id = (
             SELECT d.id FROM proposal_documents d WHERE d.proposal_id = ? AND d.requirement_type_id = rt.id
             ORDER BY d.version_no DESC, d.id DESC LIMIT 1
         )
         WHERE rt.applies_to = ? AND (rt.status = 'Active' OR pr.status IS NOT NULL)
         ORDER BY rt.sort_order, rt.name"
    );
    $statement->execute([$proposalId, $proposalId, $proposalId, $stage]);
    $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        $recorded = $row['recorded_status'];
        if (in_array($recorded, ['Verified', 'Needs Revision', 'Waived'], true)) {
            $row['status'] = $recorded;
        } else {
            $row['status'] = $row['document_id'] ? 'Submitted' : 'Missing';
        }
        $row['complete'] = in_array($row['status'], ['Submitted', 'Verified', 'Waived'], true);
    }

    return $rows;
}

function crad_checklist_summary(array $checklist): array
{
    $required = array_filter($checklist, static fn($row) => (int) $row['is_required'] === 1);
    $complete = array_filter($required, static fn($row) => $row['complete']);
    $verified = array_filter($required, static fn($row) => in_array($row['status'], ['Verified', 'Waived'], true));
    $missing = array_filter($required, static fn($row) => !$row['complete']);

    return [
        'required' => count($required),
        'complete' => count($complete),
        'verified' => count($verified),
        'missing' => array_values(array_map(static fn($row) => $row['name'], $missing)),
        'needs_revision' => array_values(array_map(
            static fn($row) => $row['name'],
            array_filter($checklist, static fn($row) => $row['status'] === 'Needs Revision')
        )),
    ];
}

/** Stage whose requirements apply now: Final once the proposal is approved. */
function crad_requirement_stage(array $proposal): string
{
    return in_array($proposal['status'], ['Approved', 'Completed'], true) ? 'Final' : 'Proposal';
}

function crad_proposal_history(int $proposalId): array
{
    $statement = crad_db()->prepare('SELECT * FROM proposal_status_history WHERE proposal_id = ? ORDER BY changed_at DESC, id DESC');
    $statement->execute([$proposalId]);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function crad_proposal_reviews(int $proposalId): array
{
    $statement = crad_db()->prepare(
        "SELECT r.*, u.full_name AS reviewer_name, u.role AS reviewer_role, a.full_name AS assigned_by_name
         FROM proposal_reviews r
         JOIN users u ON u.id = r.reviewer_id
         LEFT JOIN users a ON a.id = r.assigned_by
         WHERE r.proposal_id = ?
         ORDER BY FIELD(r.status, 'Pending', 'In Progress', 'Completed', 'Cancelled'), r.assigned_at"
    );
    $statement->execute([$proposalId]);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function crad_proposal_comments(int $proposalId, bool $includeInternal): array
{
    $statement = crad_db()->prepare(
        'SELECT * FROM proposal_comments WHERE proposal_id = ?' . ($includeInternal ? '' : " AND visibility = 'Group'")
        . ' ORDER BY created_at DESC, id DESC'
    );
    $statement->execute([$proposalId]);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function crad_proposal_revisions(int $proposalId): array
{
    $statement = crad_db()->prepare(
        "SELECT r.*, rq.full_name AS requested_by_name, sb.full_name AS submitted_by_name, rv.full_name AS reviewed_by_name
         FROM proposal_revisions r
         LEFT JOIN users rq ON rq.id = r.requested_by
         LEFT JOIN users sb ON sb.id = r.submitted_by
         LEFT JOIN users rv ON rv.id = r.reviewed_by
         WHERE r.proposal_id = ?
         ORDER BY FIELD(r.status, 'Open', 'Submitted', 'Accepted', 'Cancelled'), r.requested_at DESC"
    );
    $statement->execute([$proposalId]);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function crad_proposal_panel(int $proposalId): array
{
    $statement = crad_db()->prepare(
        "SELECT a.id, a.name, a.user_id, a.email, rpp.panel_role
         FROM research_proposal_panelists rpp JOIN advisers a ON a.id = rpp.adviser_id
         WHERE rpp.proposal_id = ? ORDER BY FIELD(rpp.panel_role, 'Chairperson', 'Member'), a.name"
    );
    $statement->execute([$proposalId]);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function crad_proposal_defenses(int $proposalId): array
{
    $statement = crad_db()->prepare(
        'SELECT ds.*, r.outcome, r.recorded_at AS result_recorded_at
         FROM defense_schedules ds LEFT JOIN defense_results r ON r.defense_id = ds.id
         WHERE ds.proposal_id = ? ORDER BY ds.defense_date DESC, ds.start_time DESC'
    );
    $statement->execute([$proposalId]);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

/* =========================================================
   WORKFLOW + HISTORY
========================================================= */

function crad_record_history(int $proposalId, ?string $from, string $to, string $action, ?string $remarks = null): void
{
    $actor = crad_actor();
    crad_db()->prepare(
        'INSERT INTO proposal_status_history (proposal_id, from_status, to_status, action, remarks, changed_by, changed_by_name, changed_by_role)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$proposalId, $from, $to, mb_substr($action, 0, 60), $remarks !== '' ? $remarks : null, $actor['id'], $actor['name'], $actor['role']]);
}

function crad_touch_proposal(int $proposalId): void
{
    crad_db()->prepare('UPDATE research_proposal_submissions SET last_activity_at = NOW() WHERE id = ?')->execute([$proposalId]);
}

/** Allowed status changes. Rejection is not part of the submission workflow (PDF 4.2). */
function crad_status_transitions(): array
{
    return [
        'Draft' => ['Submitted'],
        'Submitted' => ['Under Review', 'For Revision', 'Approved'],
        'Under Review' => ['For Revision', 'Approved'],
        'For Revision' => ['Resubmitted'],
        'Resubmitted' => ['Under Review', 'For Revision', 'Approved'],
        'Approved' => ['Completed'],
        'Completed' => [],
    ];
}

/** Problems that block a group from submitting (required fields, members, documents). */
function crad_submission_problems(array $proposal): array
{
    $problems = [];
    foreach (['project_title' => 'research title', 'abstract' => 'abstract', 'objectives' => 'objectives', 'category' => 'category'] as $field => $label) {
        if (trim((string) ($proposal[$field] ?? '')) === '') {
            $problems[] = 'Add the ' . $label . '.';
        }
    }
    if (empty($proposal['program_id'])) {
        $problems[] = 'Choose the academic program.';
    }
    if (!crad_proposal_members((int) $proposal['id'])) {
        $problems[] = 'Add the research group members.';
    }
    $summary = crad_checklist_summary(crad_proposal_checklist((int) $proposal['id'], 'Proposal'));
    foreach ($summary['missing'] as $name) {
        $problems[] = 'Upload the required document: ' . $name . '.';
    }

    return $problems;
}

/** Problems that block approval. */
function crad_approval_problems(int $proposalId): array
{
    $problems = [];
    $summary = crad_checklist_summary(crad_proposal_checklist($proposalId, 'Proposal'));
    foreach ($summary['missing'] as $name) {
        $problems[] = 'Required document missing: ' . $name . '.';
    }
    foreach ($summary['needs_revision'] as $name) {
        $problems[] = 'Requirement returned for revision: ' . $name . '.';
    }
    $open = crad_db()->prepare("SELECT COUNT(*) FROM proposal_revisions WHERE proposal_id = ? AND status IN ('Open', 'Submitted') AND source <> 'Defense'");
    $open->execute([$proposalId]);
    if ((int) $open->fetchColumn() > 0) {
        $problems[] = 'There are revision requests that are not yet accepted.';
    }

    return $problems;
}

/** Problems that block registering the research as completed. */
function crad_completion_problems(int $proposalId): array
{
    $problems = [];
    $summary = crad_checklist_summary(crad_proposal_checklist($proposalId, 'Final'));
    foreach ($summary['missing'] as $name) {
        $problems[] = 'Final requirement missing: ' . $name . '.';
    }
    foreach ($summary['needs_revision'] as $name) {
        $problems[] = 'Final requirement returned for revision: ' . $name . '.';
    }
    $open = crad_db()->prepare("SELECT COUNT(*) FROM proposal_revisions WHERE proposal_id = ? AND status IN ('Open', 'Submitted')");
    $open->execute([$proposalId]);
    if ((int) $open->fetchColumn() > 0) {
        $problems[] = 'There are revision requests (including defense revisions) that are not yet accepted.';
    }

    return $problems;
}

/**
 * Changes a project's official status, records history, syncs milestones and notifies.
 * @return array{0: bool, 1: string}
 */
function crad_change_status(int $proposalId, string $to, string $action, ?string $remarks = null): array
{
    $pdo = crad_db();
    $statement = $pdo->prepare('SELECT * FROM research_proposal_submissions WHERE id = ? FOR UPDATE');
    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }
    try {
        $statement->execute([$proposalId]);
        $proposal = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$proposal) {
            throw new RuntimeException('The research record was not found.');
        }
        $from = $proposal['status'];
        if (!in_array($to, crad_status_transitions()[$from] ?? [], true)) {
            throw new RuntimeException('A project that is "' . $from . '" cannot be changed to "' . $to . '".');
        }

        $sets = ['status = ?', 'last_activity_at = NOW()'];
        $params = [$to];
        if ($to === 'Submitted') {
            $sets[] = 'submitted_at = NOW()';
            if (empty($proposal['reference_no'])) {
                $sets[] = 'reference_no = ?';
                $params[] = crad_next_reference('RP', 'research_proposal_submissions');
            }
        }
        if (in_array($to, ['Approved', 'For Revision'], true)) {
            $sets[] = 'reviewed_by = ?';
            $sets[] = 'reviewed_at = NOW()';
            $params[] = $_SESSION['user_id'] ?? null;
            if ($remarks !== null && $remarks !== '') {
                $sets[] = 'review_notes = ?';
                $params[] = $remarks;
            }
        }
        if ($to === 'Approved') {
            $sets[] = 'approved_at = NOW()';
        }
        if ($to === 'Completed') {
            $sets[] = 'completed_at = NOW()';
            $sets[] = 'completion_date = COALESCE(completion_date, CURDATE())';
        }
        $params[] = $proposalId;
        $pdo->prepare('UPDATE research_proposal_submissions SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
        crad_record_history($proposalId, $from, $to, $action, $remarks);
        if ($ownTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $exception) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        return [false, $exception instanceof RuntimeException ? $exception->getMessage() : 'The status could not be changed.'];
    }

    crad_ensure_milestones($proposalId);
    crad_sync_milestones($proposalId);
    crad_audit('research.status', 'proposals', 'Project #' . $proposalId . ': ' . $from . ' → ' . $to . ' (' . $action . ')');

    // Notifications (4.2): follow the workflow and the user's role.
    $title = (string) $proposal['project_title'];
    $link = 'research_project.php?id=' . $proposalId;
    $messages = [
        'Submitted' => ['Submission', 'Research proposal submitted', '"' . $title . '" was submitted and is waiting for CRAD review.'],
        'Under Review' => ['Status', 'Proposal under review', '"' . $title . '" is now under review.'],
        'For Revision' => ['Revision', 'Proposal returned for revision', '"' . $title . '" was returned for revision. Check the revision requests and deadlines.'],
        'Resubmitted' => ['Revision', 'Revision resubmitted', 'The group resubmitted "' . $title . '" after revision.'],
        'Approved' => ['Status', 'Proposal approved', '"' . $title . '" was approved by CRAD.'],
        'Completed' => ['Completion', 'Research completed', '"' . $title . '" was registered as completed research.'],
    ];
    if (isset($messages[$to])) {
        [$type, $subject, $body] = $messages[$to];
        $audience = in_array($to, ['Submitted', 'Resubmitted'], true)
            ? crad_proposal_audience($proposalId, ['office', 'adviser', 'reviewers', 'group'])
            : crad_proposal_audience($proposalId, ['group', 'adviser', 'reviewers']);
        crad_notify($audience, $type, $subject, $body, $link, 'proposals');
    }

    return [true, ''];
}

function crad_create_revision(int $proposalId, string $source, ?int $sourceId, string $title, string $instructions, ?string $deadline, bool $notify = true): int
{
    $pdo = crad_db();
    $pdo->prepare(
        'INSERT INTO proposal_revisions (proposal_id, source, source_id, title, instructions, deadline, requested_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([$proposalId, $source, $sourceId, mb_substr($title, 0, 200), $instructions, $deadline ?: null, $_SESSION['user_id'] ?? null]);
    $revisionId = (int) $pdo->lastInsertId();
    crad_touch_proposal($proposalId);
    if (!$notify) {
        return $revisionId;
    }

    $proposalTitle = crad_db()->prepare('SELECT project_title FROM research_proposal_submissions WHERE id = ?');
    $proposalTitle->execute([$proposalId]);
    crad_notify(
        crad_proposal_audience($proposalId, ['group', 'adviser']),
        'Revision',
        'Revision required: ' . mb_substr($title, 0, 80),
        '"' . $proposalTitle->fetchColumn() . '" has a new revision request'
            . ($deadline ? ' due ' . date('M j, Y', strtotime($deadline)) : '') . '.',
        'research_project.php?id=' . $proposalId . '&tab=revisions',
        'proposals'
    );

    return $revisionId;
}

/* =========================================================
   MILESTONES (1.6)
========================================================= */

function crad_milestone_definitions(): array
{
    return [
        'proposal_submission' => ['label' => 'Proposal submission', 'sort' => 1],
        'proposal_approval' => ['label' => 'Proposal review and approval', 'sort' => 2],
        'proposal_defense' => ['label' => 'Proposal defense', 'sort' => 3],
        'final_manuscript' => ['label' => 'Final manuscript submission', 'sort' => 4],
        'final_defense' => ['label' => 'Final defense', 'sort' => 5],
        'completion' => ['label' => 'Research completion', 'sort' => 6],
    ];
}

/** Milestone deadline: the period set for the project's term, else the next term that defines it. */
function crad_milestone_deadline(?int $termId, string $key): ?string
{
    if (!$termId) {
        return null;
    }
    $statement = crad_db()->prepare(
        'SELECT sp.deadline FROM submission_periods sp
         JOIN academic_terms t ON t.id = sp.academic_term_id
         JOIN academic_terms base ON base.id = ?
         WHERE sp.milestone_key = ? AND COALESCE(t.start_date, "9999-12-31") >= COALESCE(base.start_date, "0000-01-01")
         ORDER BY t.start_date ASC LIMIT 1'
    );
    $statement->execute([$termId, $key]);

    return $statement->fetchColumn() ?: null;
}

function crad_ensure_milestones(int $proposalId): void
{
    $pdo = crad_db();
    $term = $pdo->prepare('SELECT academic_term_id FROM research_proposal_submissions WHERE id = ?');
    $term->execute([$proposalId]);
    $termId = $term->fetchColumn();
    $insert = $pdo->prepare(
        'INSERT IGNORE INTO research_milestones (proposal_id, milestone_key, label, sort_order, due_date) VALUES (?, ?, ?, ?, ?)'
    );
    foreach (crad_milestone_definitions() as $key => $definition) {
        $insert->execute([$proposalId, $key, $definition['label'], $definition['sort'], crad_milestone_deadline($termId ? (int) $termId : null, $key)]);
    }
}

/** Marks milestones complete from recorded data (submission, approval, defense results, final manuscript, completion). */
function crad_sync_milestones(int $proposalId): void
{
    $pdo = crad_db();
    $proposal = $pdo->prepare('SELECT submitted_at, approved_at, completed_at, status FROM research_proposal_submissions WHERE id = ?');
    $proposal->execute([$proposalId]);
    $row = $proposal->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return;
    }
    $defense = $pdo->prepare(
        "SELECT MAX(COALESCE(ds.completed_at, CONCAT(ds.defense_date, ' ', ds.end_time))) FROM defense_schedules ds
         JOIN defense_results r ON r.defense_id = ds.id
         WHERE ds.proposal_id = ? AND ds.defense_type = ? AND ds.status = 'Completed'
           AND r.outcome IN ('Passed', 'Passed with Minor Revisions', 'Passed with Major Revisions')"
    );
    $defense->execute([$proposalId, 'Proposal']);
    $proposalDefense = $defense->fetchColumn() ?: null;
    $defense->execute([$proposalId, 'Final']);
    $finalDefense = $defense->fetchColumn() ?: null;
    $manuscript = $pdo->prepare(
        "SELECT MIN(d.uploaded_at) FROM proposal_documents d JOIN requirement_types rt ON rt.id = d.requirement_type_id
         WHERE d.proposal_id = ? AND rt.applies_to = 'Final' AND rt.name = 'Final Manuscript'"
    );
    $manuscript->execute([$proposalId]);
    $finalManuscript = $manuscript->fetchColumn() ?: null;

    $done = [
        'proposal_submission' => $row['submitted_at'],
        'proposal_approval' => in_array($row['status'], ['Approved', 'Completed'], true) ? ($row['approved_at'] ?: date('Y-m-d H:i:s')) : null,
        'proposal_defense' => $proposalDefense,
        'final_manuscript' => $finalManuscript,
        'final_defense' => $finalDefense,
        'completion' => $row['status'] === 'Completed' ? ($row['completed_at'] ?: date('Y-m-d H:i:s')) : null,
    ];
    $complete = $pdo->prepare(
        'UPDATE research_milestones SET completed_at = ? WHERE proposal_id = ? AND milestone_key = ? AND completed_at IS NULL'
    );
    $reopen = $pdo->prepare(
        'UPDATE research_milestones SET completed_at = NULL WHERE proposal_id = ? AND milestone_key = ? AND completed_by IS NULL'
    );
    foreach ($done as $key => $when) {
        if ($when) {
            $complete->execute([$when, $proposalId, $key]);
        } elseif (in_array($key, ['proposal_approval', 'completion'], true)) {
            $reopen->execute([$proposalId, $key]);
        }
    }
}

function crad_proposal_milestones(int $proposalId): array
{
    $statement = crad_db()->prepare(
        'SELECT m.*, u.full_name AS completed_by_name FROM research_milestones m
         LEFT JOIN users u ON u.id = m.completed_by
         WHERE m.proposal_id = ? ORDER BY m.sort_order'
    );
    $statement->execute([$proposalId]);
    $today = date('Y-m-d');
    $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        $row['state'] = $row['completed_at'] ? 'done' : (($row['due_date'] && $row['due_date'] < $today) ? 'overdue' : 'pending');
    }

    return $rows;
}

/* =========================================================
   GENERIC HELPERS
========================================================= */

function crad_date(?string $value, string $format = 'M j, Y'): string
{
    if (!$value || str_starts_with($value, '0000')) {
        return '—';
    }
    $time = strtotime($value);

    return $time ? date($format, $time) : '—';
}

function crad_datetime(?string $value): string
{
    return crad_date($value, 'M j, Y g:i A');
}

function crad_days_between(?string $from, ?string $to = null): ?int
{
    if (!$from) {
        return null;
    }
    $start = new DateTimeImmutable(substr($from, 0, 10));
    $end = new DateTimeImmutable($to ? substr($to, 0, 10) : 'today');

    return (int) $start->diff($end)->format('%r%a');
}

function crad_relative_days(?string $date): string
{
    if (!$date) {
        return '';
    }
    $days = crad_days_between(date('Y-m-d'), $date);
    if ($days === 0) {
        return 'today';
    }
    if ($days === 1) {
        return 'tomorrow';
    }
    if ($days === -1) {
        return 'yesterday';
    }

    return $days > 0 ? 'in ' . $days . ' days' : abs($days) . ' days ago';
}

function crad_money(?float $amount): string
{
    return $amount === null ? '—' : '₱' . number_format($amount, 2);
}

function crad_clean_date(?string $value): ?string
{
    $value = trim((string) $value);
    if ($value === '') {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

    return $date && $date->format('Y-m-d') === $value ? $value : null;
}
