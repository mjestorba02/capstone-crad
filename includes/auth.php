<?php
/*
|--------------------------------------------------------------------------
| CRAD ACCESS CONTROL
|--------------------------------------------------------------------------
| - User types and the permission matrix (single source of truth)
| - Automatic page guard + write (POST) guard for every page that loads db.php
| - 3-minute inactivity timeout
| - Audit logging
|
| Loaded by db.php. Pages do not need to call anything themselves, but can
| use can('permission') to show/hide actions.
*/

require_once __DIR__ . '/../config/security.php';

const ROLE_SUPER_ADMIN = 'Super Admin';
const ROLE_ADMIN = 'Admin';
const ROLE_STAFF = 'Staff';
const ROLE_COORDINATOR = 'Coordinator';
const ROLE_ACADEMIC_STAFF = 'Academic Staff';
const ROLE_STUDENT = 'Student';
const ROLE_PANELIST = 'Panelist';

/** Value used by crad_post_permissions(): the page performs its own per-action checks. */
const CRAD_POST_SELF_CHECKED = '@self';

/* =========================================================
   USER ROLES (CRADRevised.pdf, section 5)
========================================================= */

function crad_roles(): array
{
    return [
        ROLE_SUPER_ADMIN => 'Manages system-wide configuration, accounts, roles, security, backups and technical administration.',
        ROLE_ADMIN => 'Manages authorized research records, user activities, configurations and administrative processes.',
        ROLE_STAFF => 'Performs CRAD Office tasks: updates authorized records, handles documents, schedules defenses and monitors research progress.',
        ROLE_COORDINATOR => 'Monitors and coordinates research activities within the assigned program or department; reviews, decides and assigns.',
        ROLE_ACADEMIC_STAFF => 'Accesses research projects and assignment information relevant to their adviser or panel duties when assigned.',
        ROLE_STUDENT => 'Registers and submits the group\'s research, uploads documents, views own status and feedback, and submits revisions.',
        ROLE_PANELIST => 'Views assigned research projects and documents, gives panel comments and recommendations, and views assigned defenses.',
    ];
}

/** Roles that count as CRAD personnel (can see "Internal" documents). */
function crad_personnel_roles(): array
{
    return [ROLE_SUPER_ADMIN, ROLE_ADMIN, ROLE_STAFF, ROLE_COORDINATOR, ROLE_ACADEMIC_STAFF];
}

function crad_all_permissions(): array
{
    return [
        'dashboard.view',
        // Module 1
        'research.view_all', 'research.view_own', 'research.view_assigned',
        'research.create', 'research.manage', 'research.review', 'research.decide',
        // Module 2
        'assignments.view', 'assignments.view_own', 'assignments.view_assigned', 'assignments.manage',
        'advisers.manage', 'advisers.self',
        // Module 3
        'grants.view', 'grants.manage', 'grants.apply', 'grants.decide',
        // Module 4
        'documents.view', 'documents.upload', 'documents.manage',
        // Module 5
        'analytics.view',
        // Module 6
        'defense.view_all', 'defense.view_own', 'defense.view_assigned',
        'defense.request', 'defense.manage', 'defense.decide', 'defense.comment',
        // Supporting services
        'users.manage', 'audit.view', 'config.manage', 'settings.manage', 'backup.manage',
        'account.own',
    ];
}

/**
 * Least-privilege permission matrix (PDF 5 and 5.1).
 * - Students: only their own group's records; cannot change official status or assign advisers.
 * - Panelists / Academic Staff: only projects assigned to them.
 * - Coordinators (and Staff) with an assigned department/program only see that department/program.
 * - School-wide analytics: authorized personnel only.
 */
function crad_permission_matrix(): array
{
    static $matrix = null;
    if ($matrix !== null) {
        return $matrix;
    }

    $matrix = [
        ROLE_SUPER_ADMIN => crad_all_permissions(),

        ROLE_ADMIN => array_values(array_diff(crad_all_permissions(), ['settings.manage', 'backup.manage'])),

        ROLE_STAFF => [
            'dashboard.view',
            'research.view_all', 'research.manage',
            'assignments.view', 'advisers.manage',
            'grants.view', 'grants.manage',
            'documents.view', 'documents.upload', 'documents.manage',
            'analytics.view',
            'defense.view_all', 'defense.manage',
            'account.own',
        ],

        ROLE_COORDINATOR => [
            'dashboard.view',
            'research.view_all', 'research.manage', 'research.review', 'research.decide',
            'assignments.view', 'assignments.manage', 'advisers.manage',
            'grants.view', 'grants.manage', 'grants.decide',
            'documents.view', 'documents.upload', 'documents.manage',
            'analytics.view',
            'defense.view_all', 'defense.manage', 'defense.decide', 'defense.comment',
            'account.own',
        ],

        ROLE_ACADEMIC_STAFF => [
            'dashboard.view',
            'research.view_assigned', 'research.review',
            'assignments.view_assigned', 'advisers.self',
            'grants.view', 'grants.apply',
            'documents.view',
            'defense.view_assigned', 'defense.comment',
            'account.own',
        ],

        ROLE_STUDENT => [
            'dashboard.view',
            'research.view_own', 'research.create',
            'assignments.view_own',
            'grants.view', 'grants.apply',
            'documents.view',
            'defense.view_own', 'defense.request',
            'account.own',
        ],

        ROLE_PANELIST => [
            'dashboard.view',
            'research.view_assigned', 'research.review',
            'assignments.view_assigned', 'advisers.self',
            'documents.view',
            'defense.view_assigned', 'defense.comment',
            'account.own',
        ],
    ];

    return $matrix;
}

/* =========================================================
   MODULES (sidebar, dashboard links, page guard)
   Six core modules + two supporting services (PDF sections 2 and 4).
========================================================= */

function crad_modules(): array
{
    return [
        'dashboard' => ['label' => 'Dashboard', 'url' => 'dashboard.php', 'icon' => '📊', 'section' => 'Overview',
            'perms' => ['dashboard.view']],
        'notifications' => ['label' => 'Notifications', 'url' => 'notifications.php', 'icon' => '🔔', 'section' => 'Overview',
            'perms' => ['account.own']],

        'proposals' => ['label' => 'Proposal Submission & Tracking', 'short' => 'Research Proposals', 'url' => 'research_proposals.php', 'icon' => '📄', 'section' => 'Core Modules', 'number' => 1,
            'perms' => ['research.view_all', 'research.view_own', 'research.view_assigned', 'research.create']],
        'assignments' => ['label' => 'Adviser & Panel Assignment', 'short' => 'Adviser & Panel', 'url' => 'adviser_panel_assignment.php', 'icon' => '👨‍🏫', 'section' => 'Core Modules', 'number' => 2,
            'perms' => ['assignments.view', 'assignments.view_own', 'assignments.view_assigned']],
        'grants' => ['label' => 'Research Grants & Funding', 'short' => 'Grants & Funding', 'url' => 'research_grants.php', 'icon' => '💰', 'section' => 'Core Modules', 'number' => 3,
            'perms' => ['grants.view']],
        'documents' => ['label' => 'Documentation & Publication', 'short' => 'Documentation', 'url' => 'documentation_publication.php', 'icon' => '📚', 'section' => 'Core Modules', 'number' => 4,
            'perms' => ['documents.view']],
        'analytics' => ['label' => 'Research Analytics & Reporting', 'short' => 'Analytics & Reports', 'url' => 'research_analytics.php', 'icon' => '📈', 'section' => 'Core Modules', 'number' => 5,
            'perms' => ['analytics.view']],
        'defense' => ['label' => 'Research Defense Scheduling', 'short' => 'Defense Scheduling', 'url' => 'defense_scheduling.php', 'icon' => '📆', 'section' => 'Core Modules', 'number' => 6,
            'perms' => ['defense.view_all', 'defense.view_own', 'defense.view_assigned']],

        'users' => ['label' => 'User Management', 'url' => 'user_management.php', 'icon' => '🛡️', 'section' => 'Administration',
            'perms' => ['users.manage']],
        'audit' => ['label' => 'Audit Logs', 'url' => 'audit_logs.php', 'icon' => '🧾', 'section' => 'Administration',
            'perms' => ['audit.view']],
        'config' => ['label' => 'System Configuration', 'url' => 'system_settings.php', 'icon' => '🗂️', 'section' => 'Administration',
            'perms' => ['config.manage']],
        'settings' => ['label' => 'Security Settings', 'url' => 'security_settings.php', 'icon' => '⚙️', 'section' => 'Administration',
            'perms' => ['settings.manage']],
        'backup' => ['label' => 'Backup & Recovery', 'url' => 'backup.php', 'icon' => '💾', 'section' => 'Administration',
            'perms' => ['backup.manage']],

        'account' => ['label' => 'My Account', 'url' => 'account.php', 'icon' => '👤', 'section' => 'Account',
            'perms' => ['account.own']],
    ];
}

/** Pages that do not belong to a sidebar module but must still be guarded. */
function crad_page_module_map(): array
{
    $map = [];
    foreach (crad_modules() as $key => $module) {
        $map[strtolower($module['url'])] = $key;
    }

    return $map + [
        'research_project.php' => 'proposals',
        'download_research_document.php' => 'proposals',
        'download_research_proposal.php' => 'proposals',
        'funding_application.php' => 'grants',
        'download_funding_document.php' => 'grants',
        'repository_document.php' => 'documents',
        'download_document.php' => 'documents',
        'defense_view.php' => 'defense',
        'create_user.php' => 'users',
    ];
}

/**
 * Functions of external systems (Registrar, Finance, Faculty Management, Class Scheduling).
 * PDF section 7: "Their full internal functions are not part of CRAD."
 */
function crad_external_pages(): array
{
    return [
        'payment_management.php' => 'Finance / Accounting',
        'enrollment_management.php' => 'Registrar (Enrollment)',
        'faculty_management.php' => 'Faculty Management',
        'class_scheduling.php' => 'Class Scheduling',
        'profile.php' => 'Registrar (Student Profile)',
        'enrollment.php' => 'Registrar (Enrollment)',
        'grades.php' => 'Registrar (Grades)',
        'registrar.php' => 'Registrar',
        'permit.php' => 'Finance / Accounting',
        'scholarship.php' => 'Scholarship Office',
        'scholarship_application.php' => 'Scholarship Office',
        'lms_subjects.php' => 'Learning Management System',
        'module_grant.php' => 'Research Grants (old page)',
    ];
}

/** Old research pages replaced by the revised Module 1. */
function crad_legacy_redirects(): array
{
    return [
        'research_proposals_list.php' => 'research_proposals.php',
        'research_criteria.php' => 'research_proposals.php',
        'research_reviewers.php' => 'research_proposals.php',
        'research_timeline.php' => 'research_proposals.php',
        'research_submission.php' => 'research_proposals.php?tab=new',
        'download_publication.php' => 'documentation_publication.php',
        'defense_api.php' => 'defense_scheduling.php',
    ];
}

/** Pages reachable without logging in. */
function crad_public_pages(): array
{
    return ['login.php', 'verify_otp.php', 'logout.php', 'forgot_password.php'];
}

/** Pages any logged-in user may open; they run their own permission checks. */
function crad_authenticated_pages(): array
{
    return ['export.php', 'keepalive.php'];
}

/**
 * Permission required to submit (POST) on a page.
 * - string: applies to every POST on that page
 * - array keyed by form_action ('*' = fallback)
 * - CRAD_POST_SELF_CHECKED: the page checks the permission and record relationship
 *   (owner / assigned / department) for each action itself.
 * Pages without an entry are read-only except for users.manage holders.
 */
function crad_post_permissions(): array
{
    return [
        'research_proposals.php' => CRAD_POST_SELF_CHECKED,
        'research_project.php' => CRAD_POST_SELF_CHECKED,
        'adviser_panel_assignment.php' => CRAD_POST_SELF_CHECKED,
        'research_grants.php' => CRAD_POST_SELF_CHECKED,
        'funding_application.php' => CRAD_POST_SELF_CHECKED,
        'documentation_publication.php' => CRAD_POST_SELF_CHECKED,
        'repository_document.php' => CRAD_POST_SELF_CHECKED,
        'research_analytics.php' => 'analytics.view',
        'defense_scheduling.php' => CRAD_POST_SELF_CHECKED,
        'defense_view.php' => CRAD_POST_SELF_CHECKED,
        'notifications.php' => 'account.own',
        'account.php' => 'account.own',
        'system_settings.php' => 'config.manage',
        'backup.php' => 'backup.manage',
        'user_management.php' => 'users.manage',
        'security_settings.php' => 'settings.manage',
    ];
}

/* =========================================================
   CURRENT USER / PERMISSION CHECKS
========================================================= */

function crad_current_user(bool $refresh = false): ?array
{
    static $user = false;

    if (empty($_SESSION['user_id'])) {
        return null;
    }
    if ($user !== false && !$refresh) {
        return $user;
    }

    global $pdo;
    $statement = $pdo->prepare(
        'SELECT id, username, full_name, email, role, status, student_id, course, department_id, program_id
         FROM users WHERE id = ? LIMIT 1'
    );
    $statement->execute([(int) $_SESSION['user_id']]);
    $user = $statement->fetch(PDO::FETCH_ASSOC) ?: null;

    return $user;
}

function crad_current_role(): string
{
    return (string) (crad_current_user()['role'] ?? '');
}

function can(string $permission): bool
{
    $role = crad_current_role();
    $matrix = crad_permission_matrix();

    return isset($matrix[$role]) && in_array($permission, $matrix[$role], true);
}

function can_any(array $permissions): bool
{
    foreach ($permissions as $permission) {
        if (can($permission)) {
            return true;
        }
    }

    return false;
}

function role_has(string $role, string $permission): bool
{
    $matrix = crad_permission_matrix();

    return isset($matrix[$role]) && in_array($permission, $matrix[$role], true);
}

/** Short human label of a user type's highest access to a module ('' = no access). */
function crad_access_label(string $role, string $moduleKey): string
{
    $modules = crad_modules();
    $canOpen = false;
    foreach ($modules[$moduleKey]['perms'] ?? [] as $permission) {
        $canOpen = $canOpen || role_has($role, $permission);
    }
    if (!$canOpen) {
        return '';
    }

    $prefix = [
        'proposals' => 'research', 'assignments' => 'assignments', 'grants' => 'grants',
        'documents' => 'documents', 'analytics' => 'analytics', 'defense' => 'defense',
    ][$moduleKey] ?? $moduleKey;
    $levels = [
        'decide' => 'Decide', 'manage' => 'Manage', 'review' => 'Review', 'upload' => 'Upload',
        'create' => 'Own + submit', 'request' => 'Own + request', 'apply' => 'View + apply',
        'view_all' => 'View', 'view' => 'View', 'view_assigned' => 'Assigned', 'view_own' => 'Own',
    ];
    foreach ($levels as $suffix => $label) {
        if (role_has($role, $prefix . '.' . $suffix)) {
            return $label;
        }
    }

    return 'Yes';
}

function crad_can_open_module(string $moduleKey): bool
{
    $modules = crad_modules();

    return isset($modules[$moduleKey]) && can_any($modules[$moduleKey]['perms']);
}

function is_super_admin(): bool
{
    return crad_current_role() === ROLE_SUPER_ADMIN;
}

/** Stops the request with a 403 unless the user has at least one of the permissions. */
function require_permission($permissions): void
{
    $permissions = (array) $permissions;
    if (!can_any($permissions)) {
        crad_forbidden('Your account (' . (crad_current_role() ?: 'Unknown') . ') does not have access to this action.');
    }
}

/* =========================================================
   REQUEST GUARD (runs automatically from db.php)
========================================================= */

function crad_current_page(): string
{
    return strtolower(basename((string) ($_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? '')));
}

function crad_is_ajax(): bool
{
    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
    $requestedWith = (string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');

    return stripos($accept, 'application/json') !== false
        || strcasecmp($requestedWith, 'XMLHttpRequest') === 0;
}

function crad_guard_request(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }

    $page = crad_current_page();

    if (in_array($page, crad_public_pages(), true)) {
        return;
    }

    // 1. Must be logged in.
    if (empty($_SESSION['user_id'])) {
        crad_redirect_to_login();
    }

    // 2. Inactivity timeout.
    $lastActivity = (int) ($_SESSION['last_activity'] ?? 0);
    if ($lastActivity > 0 && (time() - $lastActivity) > SESSION_IDLE_TIMEOUT + SESSION_IDLE_GRACE) {
        crad_audit('session.timeout', 'auth', 'Signed out after ' . SESSION_IDLE_TIMEOUT . ' seconds of inactivity.');
        crad_destroy_session();
        crad_redirect_to_login('timeout=1');
    }
    $_SESSION['last_activity'] = time();

    // 3. Account must still exist and be active (role changes apply immediately).
    $user = crad_current_user(true);
    if (!$user || $user['status'] !== 'Active') {
        crad_audit('session.revoked', 'auth', 'Account missing or not active.');
        crad_destroy_session();
        crad_redirect_to_login('disabled=1');
    }

    if (in_array($page, crad_authenticated_pages(), true)) {
        return;
    }

    $legacy = crad_legacy_redirects();
    if (isset($legacy[$page])) {
        header('Location: ' . $legacy[$page]);
        exit;
    }

    $external = crad_external_pages();
    if (isset($external[$page])) {
        crad_forbidden(
            'This page belongs to the ' . $external[$page] . ' system. Under the revised CRAD scope, external systems such as '
            . 'Registrar, Finance, Faculty Management and Class Scheduling are not part of CRAD; they may only provide '
            . 'information to CRAD through an authorized integration.',
            'Outside the CRAD scope'
        );
    }

    // 4. Page access. Unknown pages are denied to everyone except the Super Admin.
    $pageModules = crad_page_module_map();
    if (!isset($pageModules[$page])) {
        if (!is_super_admin()) {
            crad_forbidden('This page is not available for your account.');
        }
        return;
    }

    $moduleKey = $pageModules[$page];
    if (!crad_can_open_module($moduleKey)) {
        crad_audit('access.denied', $moduleKey, 'Blocked page: ' . $page);
        crad_forbidden('Your account (' . $user['role'] . ') does not have access to ' . (crad_modules()[$moduleKey]['label'] ?? 'this page') . '.');
    }

    // 5. Write access.
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        crad_guard_post($page, $moduleKey);
    }
}

function crad_guard_post(string $page, string $moduleKey): void
{
    $rules = crad_post_permissions();
    $formAction = (string) ($_POST['form_action'] ?? $_POST['action'] ?? '');

    if (($rules[$page] ?? null) === CRAD_POST_SELF_CHECKED) {
        // The page checks permission + record relationship for each action.
        crad_audit('record.submit', $moduleKey, 'Action "' . ($formAction ?: 'submit') . '" on ' . $page);
        return;
    }

    if (!isset($rules[$page])) {
        // Pages without a write rule are read-only, except for administrators.
        $required = 'users.manage';
    } elseif (is_array($rules[$page])) {
        $required = $rules[$page][$formAction] ?? ($rules[$page]['*'] ?? 'users.manage');
    } else {
        $required = $rules[$page];
    }

    if (!can($required)) {
        crad_audit('access.denied', $moduleKey, 'Blocked change "' . ($formAction ?: 'submit') . '" on ' . $page);
        crad_forbidden('Your account (' . crad_current_role() . ') can view this module but cannot make changes here.');
    }

    crad_audit('record.submit', $moduleKey, 'Action "' . ($formAction ?: 'submit') . '" on ' . $page);
}

/* =========================================================
   LOGIN / LOGOUT HELPERS
========================================================= */

function crad_complete_login(array $user): void
{
    global $pdo;

    session_regenerate_id(true);
    unset(
        $_SESSION['pending_user_id'],
        $_SESSION['pending_username'],
        $_SESSION['otp_hash'],
        $_SESSION['otp_expires'],
        $_SESSION['otp_attempts'],
        $_SESSION['otp_last_sent']
    );

    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['username'] = $user['username'] ?? $user['full_name'] ?? '';
    $_SESSION['role'] = $user['role'] ?? '';
    $_SESSION['login_at'] = time();
    $_SESSION['last_activity'] = time();

    try {
        $pdo->prepare('UPDATE users SET last_login_at = NOW(), last_login_ip = ? WHERE id = ?')
            ->execute([substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45), (int) $user['id']]);
    } catch (PDOException $exception) {
        // Columns are added by the migration; login must not fail without them.
    }

    crad_audit('login.success', 'auth', 'Signed in.', $user);
}

function crad_destroy_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function crad_redirect_to_login(string $query = ''): void
{
    if (crad_is_ajax() || crad_current_page() === 'keepalive.php') {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'reason' => $query === 'timeout=1' ? 'timeout' : 'unauthenticated']);
        exit;
    }

    header('Location: login.php' . ($query !== '' ? '?' . $query : ''));
    exit;
}

function crad_forbidden(string $message, string $title = 'Access denied'): void
{
    http_response_code(403);

    if (crad_is_ajax()) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => $message]);
        exit;
    }

    $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    echo <<<HTML
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{$safeTitle} | CRAD</title><link rel="icon" type="image/png" href="logo.png">
<style>
body{margin:0;min-height:100vh;display:grid;place-items:center;background:#eef2f7;font-family:Arial,Helvetica,sans-serif;color:#1f2a3d;padding:16px}
.card{max-width:440px;background:#fff;border-radius:14px;padding:32px;box-shadow:0 10px 30px rgba(23,59,120,.12);text-align:center}
.icon{font-size:42px}h1{font-size:22px;margin:12px 0 8px}p{color:#5b6779;line-height:1.5;margin:0 0 22px}
a{display:inline-block;background:#173b78;color:#fff;text-decoration:none;padding:11px 20px;border-radius:8px;font-weight:700}
</style></head><body><main class="card"><div class="icon" aria-hidden="true">🔒</div><h1>{$safeTitle}</h1>
<p>{$safeMessage}</p><a href="dashboard.php">Back to dashboard</a></main></body></html>
HTML;
    exit;
}

/* =========================================================
   AUDIT LOG
========================================================= */

function crad_audit(string $action, ?string $module = null, ?string $details = null, ?array $actor = null): void
{
    global $pdo;
    if (!isset($pdo)) {
        return;
    }

    if ($actor === null && !empty($_SESSION['user_id'])) {
        $actor = [
            'id' => $_SESSION['user_id'],
            'username' => $_SESSION['username'] ?? null,
            'role' => $_SESSION['role'] ?? null,
        ];
    }

    $values = [
        isset($actor['id']) ? (int) $actor['id'] : null,
        isset($actor['username']) ? substr((string) $actor['username'], 0, 150) : null,
        isset($actor['role']) ? substr((string) $actor['role'], 0, 50) : null,
        substr($action, 0, 80),
        $module !== null ? substr($module, 0, 80) : null,
        $details,
        substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
        substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
    ];

    $sql = 'INSERT INTO audit_logs (user_id, username, role, action, module, details, ip_address, user_agent)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)';

    try {
        $pdo->prepare($sql)->execute($values);
    } catch (PDOException $exception) {
        if ($exception->getCode() === '42S02') {
            try {
                crad_create_audit_table();
                $pdo->prepare($sql)->execute($values);
            } catch (PDOException $ignored) {
                error_log('Audit log unavailable: ' . $ignored->getMessage());
            }
        } else {
            error_log('Audit log failed: ' . $exception->getMessage());
        }
    }
}

function crad_create_audit_table(): void
{
    global $pdo;
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS audit_logs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED DEFAULT NULL,
            username VARCHAR(150) DEFAULT NULL,
            role VARCHAR(50) DEFAULT NULL,
            action VARCHAR(80) NOT NULL,
            module VARCHAR(80) DEFAULT NULL,
            details TEXT DEFAULT NULL,
            ip_address VARCHAR(45) DEFAULT NULL,
            user_agent VARCHAR(255) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_audit_user (user_id),
            INDEX idx_audit_action (action),
            INDEX idx_audit_module (module),
            INDEX idx_audit_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

/* =========================================================
   CSRF (for new pages)
========================================================= */

function crad_csrf_token(): string
{
    if (empty($_SESSION['crad_csrf'])) {
        $_SESSION['crad_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['crad_csrf'];
}

function crad_csrf_valid(?string $token): bool
{
    return is_string($token) && !empty($_SESSION['crad_csrf']) && hash_equals($_SESSION['crad_csrf'], $token);
}

/* =========================================================
   SCOPING HELPERS (own / assigned records)
========================================================= */

/** The current student's student number (users.student_id, falling back to student_profiles). */
function crad_current_student_id(): string
{
    global $pdo;
    $user = crad_current_user();
    if (!empty($user['student_id'])) {
        return (string) $user['student_id'];
    }

    try {
        $statement = $pdo->prepare('SELECT student_id FROM student_profiles WHERE user_id = ? ORDER BY id DESC LIMIT 1');
        $statement->execute([(int) ($user['id'] ?? 0)]);

        return (string) ($statement->fetchColumn() ?: '');
    } catch (PDOException $exception) {
        return '';
    }
}

/**
 * Row-level scoping for legacy pages with many queries on one table.
 * Creates a per-request TEMPORARY table with the same name that holds only
 * the allowed rows, so every SELECT on that page (lists, totals, charts,
 * CSV) only sees the current user's records. Writes are already blocked by
 * the POST guard for these users. The temporary table disappears when the
 * request ends and never affects the real table or other users.
 */
function crad_scope_table(string $table, string $condition, array $params): void
{
    global $pdo;
    if (!preg_match('/^[a-z_]+$/', $table)) {
        throw new InvalidArgumentException('Invalid table name.');
    }
    $statement = $pdo->prepare("CREATE TEMPORARY TABLE `{$table}` SELECT * FROM `" . DB_NAME . "`.`{$table}` WHERE {$condition}");
    $statement->execute($params);
}
