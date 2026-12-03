<?php

require_once 'db.php';
require_once __DIR__ . '/includes/layout.php';

require_permission('users.manage');

$me = crad_current_user();
$roles = array_keys(crad_roles());
$statuses = ['Active', 'Inactive', 'Suspended'];
$departments = crad_departments();
$programs = crad_programs();
$message = '';
$error = '';

/** Admins cannot create, edit or assign Super Admin accounts. */
function crad_assignable_roles(array $roles): array
{
    return is_super_admin() ? $roles : array_values(array_diff($roles, [ROLE_SUPER_ADMIN]));
}

/* =========================================================
   SAVE (create / update)
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!crad_csrf_valid($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Your session expired. Refresh the page and try again.');
        }

        $action = $_POST['action'] ?? '';
        $id = (int) ($_POST['id'] ?? 0);
        $target = null;

        if ($id > 0) {
            $statement = $pdo->prepare('SELECT * FROM users WHERE id = ?');
            $statement->execute([$id]);
            $target = $statement->fetch(PDO::FETCH_ASSOC);
            if (!$target) {
                throw new RuntimeException('That user no longer exists.');
            }
            if ($target['role'] === ROLE_SUPER_ADMIN && !is_super_admin()) {
                throw new RuntimeException('Only a Super Admin can change a Super Admin account.');
            }
        }

        if ($action === 'save') {
            $username = trim((string) ($_POST['username'] ?? ''));
            $fullName = trim((string) ($_POST['full_name'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $role = (string) ($_POST['role'] ?? '');
            $status = (string) ($_POST['status'] ?? 'Active');
            $studentId = trim((string) ($_POST['student_id'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $programId = (int) ($_POST['program_id'] ?? 0);
            $departmentId = (int) ($_POST['department_id'] ?? 0);
            if ($programId && !isset($programs[$programId])) {
                throw new RuntimeException('Choose a valid academic program.');
            }
            if ($departmentId && !isset($departments[$departmentId])) {
                throw new RuntimeException('Choose a valid department.');
            }
            if ($programId) {
                $departmentId = (int) $programs[$programId]['department_id'];
            }
            $course = $programId ? $programs[$programId]['name'] : null;

            if (!preg_match('/^[A-Za-z0-9._@-]{3,100}$/', $username)) {
                throw new RuntimeException('Username must be 3–100 characters: letters, numbers, dot, dash, underscore or @.');
            }
            if ($fullName === '' || mb_strlen($fullName) > 150) {
                throw new RuntimeException('Enter the full name (up to 150 characters).');
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Enter a valid email address. It is used for OTP sign-in codes.');
            }
            if (!in_array($role, crad_assignable_roles($roles), true) || !in_array($status, $statuses, true)) {
                throw new RuntimeException('Choose a valid user type and status.');
            }
            if ($target && (int) $target['id'] === (int) $me['id'] && ($role !== $target['role'] || $status !== 'Active')) {
                throw new RuntimeException('You cannot change your own user type or deactivate your own account.');
            }
            if ((!$target || $password !== '') && strlen($password) < 8) {
                throw new RuntimeException('Password must be at least 8 characters.');
            }

            $duplicate = $pdo->prepare('SELECT id FROM users WHERE (username = ? OR (student_id IS NOT NULL AND student_id = ?)) AND id <> ?');
            $duplicate->execute([$username, $studentId !== '' ? $studentId : '__none__', $id]);
            if ($duplicate->fetch()) {
                throw new RuntimeException('That username or student ID is already in use.');
            }

            $initials = strtoupper(implode('', array_map(static fn($part) => mb_substr($part, 0, 1), array_slice(preg_split('/\s+/', $fullName), 0, 2))));

            if ($target) {
                $sql = 'UPDATE users SET username = ?, full_name = ?, email = ?, role = ?, status = ?, student_id = ?, avatar_initials = ?, department_id = ?, program_id = ?, course = COALESCE(?, course)';
                $params = [$username, $fullName, $email ?: null, $role, $status, $studentId ?: null, $initials, $departmentId ?: null, $programId ?: null, $course];
                if ($password !== '') {
                    $sql .= ', password = ?';
                    $params[] = password_hash($password, PASSWORD_DEFAULT);
                }
                $sql .= ' WHERE id = ?';
                $params[] = $id;
                $pdo->prepare($sql)->execute($params);

                $changes = [];
                foreach (['role' => $role, 'status' => $status, 'department_id' => $departmentId ?: null, 'program_id' => $programId ?: null] as $field => $value) {
                    if ((string) $target[$field] !== (string) $value) {
                        $changes[] = "$field {$target[$field]} → $value";
                    }
                }
                if ($password !== '') {
                    $changes[] = 'password reset';
                }
                crad_audit('user.update', 'users', 'Updated ' . $username . ($changes ? ' (' . implode(', ', $changes) . ')' : ''));
                $message = 'User account updated.';
            } else {
                $pdo->prepare(
                    'INSERT INTO users (username, password, full_name, email, role, status, student_id, avatar_initials, department_id, program_id, course)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$username, password_hash($password, PASSWORD_DEFAULT), $fullName, $email ?: null, $role, $status, $studentId ?: null, $initials, $departmentId ?: null, $programId ?: null, $course]);
                crad_audit('user.create', 'users', 'Created ' . $username . ' as ' . $role);
                $message = 'User account created.';
            }
        } elseif ($action === 'toggle_status' && $target) {
            if ((int) $target['id'] === (int) $me['id']) {
                throw new RuntimeException('You cannot deactivate your own account.');
            }
            $newStatus = $target['status'] === 'Active' ? 'Inactive' : 'Active';
            $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$newStatus, $id]);
            crad_audit('user.status', 'users', $target['username'] . ' set to ' . $newStatus);
            $message = $target['full_name'] . ' is now ' . $newStatus . '.';
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log('User management failed: ' . $exception->getMessage());
        $error = 'The change could not be saved. Check that the username and student ID are unique.';
    }
}

/* =========================================================
   LIST
========================================================= */

$q = trim((string) ($_GET['q'] ?? ''));
$roleFilter = in_array($_GET['role'] ?? '', $roles, true) ? $_GET['role'] : '';
$statusFilter = in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : '';

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(username LIKE ? OR full_name LIKE ? OR email LIKE ? OR student_id LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($roleFilter !== '') {
    $where[] = 'role = ?';
    $params[] = $roleFilter;
}
if ($statusFilter !== '') {
    $where[] = 'status = ?';
    $params[] = $statusFilter;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$countStatement = $pdo->prepare('SELECT COUNT(*) FROM users' . $whereSql);
$countStatement->execute($params);
$total = (int) $countStatement->fetchColumn();
$perPage = 15;
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min(max(1, (int) ($_GET['page'] ?? 1)), $totalPages);

$listStatement = $pdo->prepare(
    "SELECT id, username, full_name, email, role, status, student_id, last_login_at, created_at, department_id, program_id
     FROM users{$whereSql}
     ORDER BY FIELD(role,'Super Admin','Admin','Coordinator','Staff','Academic Staff','Panelist','Student'), full_name
     LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage)
);
$listStatement->execute($params);
$users = $listStatement->fetchAll(PDO::FETCH_ASSOC);

$roleCounts = array_fill_keys($roles, 0);
foreach ($pdo->query('SELECT role, COUNT(*) AS total FROM users GROUP BY role') as $row) {
    $roleCounts[$row['role']] = (int) $row['total'];
}

$filterQuery = array_filter(['q' => $q, 'role' => $roleFilter, 'status' => $statusFilter]);
$statusClass = ['Active' => 'good', 'Inactive' => 'warn', 'Suspended' => 'bad'];

/* Permission matrix rows for the "Access by user type" table */
$matrixRows = [];
foreach (crad_modules() as $key => $module) {
    $cells = [];
    foreach ($roles as $role) {
        $cells[$role] = crad_access_label($role, $key);
    }
    $matrixRows[$module['label']] = $cells;
}

crad_page_start('User Management');
?>
        <div class="crad-page-head">
            <div>
                <div class="crad-breadcrumb">Supporting service · User & Access Management</div>
                <h1>User Management</h1>
                <p>Account creation, profile updates, activation and deactivation, role-based permissions and department/program restrictions.</p>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
                <?= crad_export_buttons('users', $filterQuery) ?>
                <button type="button" class="crad-btn" data-open-user='<?= e(json_encode(['id' => 0])) ?>'>+ Add user</button>
            </div>
        </div>

        <?php if ($message): ?><div class="crad-alert good" role="status"><?= e($message) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="crad-alert bad" role="alert"><?= e($error) ?></div><?php endif; ?>

        <div class="crad-analytics-grid" style="margin-bottom:18px">
            <?php foreach ($roleCounts as $role => $count): ?>
                <a class="crad-metric" href="?<?= e(http_build_query(['role' => $role])) ?>">
                    <div class="crad-metric-label"><?= e($role) ?></div>
                    <div class="crad-metric-value"><?= number_format($count) ?></div>
                    <div class="crad-metric-note">account<?= $count === 1 ? '' : 's' ?></div>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="crad-card">
            <form method="GET" class="crad-grid" style="margin-bottom:14px">
                <label class="crad-field">Search
                    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Name, username, email, student ID">
                </label>
                <label class="crad-field">User type
                    <select name="role">
                        <option value="">All user types</option>
                        <?php foreach ($roles as $role): ?>
                            <option <?= $roleFilter === $role ? 'selected' : '' ?>><?= e($role) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="crad-field">Status
                    <select name="status">
                        <option value="">All statuses</option>
                        <?php foreach ($statuses as $status): ?>
                            <option <?= $statusFilter === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div style="display:flex;gap:8px">
                    <button class="crad-btn" type="submit">Filter</button>
                    <a class="crad-btn secondary" href="user_management.php">Reset</a>
                </div>
            </form>

            <div class="crad-table-wrap">
                <table class="crad-table">
                    <thead>
                    <tr><th>Name</th><th>Username</th><th>Email</th><th>User type</th><th>Department / program</th><th>Status</th><th>Last sign-in</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($users as $user): ?>
                        <?php $locked = $user['role'] === ROLE_SUPER_ADMIN && !is_super_admin(); ?>
                        <tr>
                            <td><strong><?= e($user['full_name']) ?></strong><?php if ($user['student_id']): ?><div class="crad-list-meta"><?= e($user['student_id']) ?></div><?php endif; ?></td>
                            <td><?= e($user['username']) ?></td>
                            <td><?= $user['email'] ? e($user['email']) : '<span class="crad-badge warn">No email (OTP)</span>' ?></td>
                            <td><span class="crad-badge info"><?= e($user['role']) ?></span></td>
                            <td class="crad-small"><?= $user['program_id'] ? e($programs[$user['program_id']]['code'] ?? '') : '' ?><?= $user['department_id'] ? '<div class="crad-muted">' . e($departments[$user['department_id']]['name'] ?? '') . '</div>' : '' ?><?= !$user['program_id'] && !$user['department_id'] ? '<span class="crad-muted">All</span>' : '' ?></td>
                            <td><span class="crad-badge <?= $statusClass[$user['status']] ?? '' ?>"><?= e($user['status']) ?></span></td>
                            <td><?= $user['last_login_at'] ? e(date('M j, Y g:i A', strtotime($user['last_login_at']))) : '<span class="crad-list-meta">Never</span>' ?></td>
                            <td style="white-space:nowrap">
                                <?php if ($locked): ?>
                                    <span class="crad-list-meta">Super Admin only</span>
                                <?php else: ?>
                                    <button type="button" class="crad-btn secondary small"
                                            data-open-user='<?= e(json_encode(array_intersect_key($user, array_flip(['id', 'username', 'full_name', 'email', 'role', 'status', 'student_id', 'department_id', 'program_id'])))) ?>'>Edit</button>
                                    <?php if ((int) $user['id'] !== (int) $me['id']): ?>
                                        <form method="POST" style="display:inline" onsubmit="return confirm('<?= $user['status'] === 'Active' ? 'Deactivate' : 'Activate' ?> this account?')">
                                            <input type="hidden" name="csrf_token" value="<?= e(crad_csrf_token()) ?>">
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
                                            <button class="crad-btn small <?= $user['status'] === 'Active' ? 'danger' : 'secondary' ?>" type="submit">
                                                <?= $user['status'] === 'Active' ? 'Deactivate' : 'Activate' ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$users): ?>
                        <tr><td colspan="8" style="text-align:center;color:#7a8794;padding:24px">No users match these filters.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?= crad_pager($page, $totalPages, $filterQuery) ?>
        </div>

        <div class="crad-card">
            <h2>Access by user type</h2>
            <p class="crad-sub">What each user type can open. "Own" = only their own records; "Assigned" = only records assigned to them. Enforced on every page and export.</p>
            <div class="crad-table-wrap">
                <table class="crad-table crad-matrix">
                    <thead><tr><th>Module</th><?php foreach ($roles as $role): ?><th><?= e($role) ?></th><?php endforeach; ?></tr></thead>
                    <tbody>
                    <?php foreach ($matrixRows as $label => $cells): ?>
                        <tr>
                            <td><strong><?= e($label) ?></strong></td>
                            <?php foreach ($cells as $cell): ?>
                                <td><?= $cell === '' ? '<span class="crad-no">—</span>' : '<span class="crad-yes">' . e($cell) . '</span>' ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="crad-grid" style="margin-top:14px;grid-template-columns:repeat(auto-fit,minmax(260px,1fr))">
                <?php foreach (crad_roles() as $role => $description): ?>
                    <div><span class="crad-badge info"><?= e($role) ?></span><div class="crad-list-meta" style="margin-top:6px"><?= e($description) ?></div></div>
                <?php endforeach; ?>
            </div>
        </div>

        <dialog class="crad-dialog" id="userDialog" aria-labelledby="userDialogTitle">
            <form method="POST" autocomplete="off">
                <h2 id="userDialogTitle">Add user</h2>
                <input type="hidden" name="csrf_token" value="<?= e(crad_csrf_token()) ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" id="uId" value="0">
                <div class="crad-grid">
                    <label class="crad-field">Full name *<input name="full_name" id="uFullName" required maxlength="150"></label>
                    <label class="crad-field">Username *<input name="username" id="uUsername" required maxlength="100" pattern="[A-Za-z0-9._@\-]{3,100}"></label>
                    <label class="crad-field">Email (for OTP)<input type="email" name="email" id="uEmail" maxlength="150"></label>
                    <label class="crad-field">Student ID<input name="student_id" id="uStudentId" maxlength="50"></label>
                    <label class="crad-field">User type *
                        <select name="role" id="uRole" required>
                            <?php foreach (crad_assignable_roles($roles) as $role): ?><option><?= e($role) ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label class="crad-field">Status *
                        <select name="status" id="uStatus"><?php foreach ($statuses as $status): ?><option><?= e($status) ?></option><?php endforeach; ?></select>
                    </label>
                    <label class="crad-field">Department
                        <select name="department_id" id="uDepartment"><option value="0">— All / none —</option><?php foreach ($departments as $department): ?><option value="<?= (int) $department['id'] ?>"><?= e($department['name']) ?></option><?php endforeach; ?></select>
                    </label>
                    <label class="crad-field">Academic program
                        <select name="program_id" id="uProgram"><option value="0">— All / none —</option><?php foreach ($programs as $program): ?><option value="<?= (int) $program['id'] ?>"><?= e($program['code'] . ' – ' . $program['name']) ?></option><?php endforeach; ?></select>
                    </label>
                    <p class="crad-hint" style="grid-column:1/-1;margin:0">Students: their program. Coordinators and Staff: when a department or program is set, they only see that department's or program's research records (PDF 5.1). Leave empty for school-wide access.</p>
                    <label class="crad-field" style="grid-column:1/-1"><span id="uPasswordLabel">Password * (min. 8 characters)</span>
                        <input type="password" name="password" id="uPassword" minlength="8" autocomplete="new-password">
                    </label>
                </div>
                <div class="crad-dialog-actions">
                    <button type="button" class="crad-btn secondary" onclick="document.getElementById('userDialog').close()">Cancel</button>
                    <button type="submit" class="crad-btn">Save user</button>
                </div>
            </form>
        </dialog>

        <script>
        document.querySelectorAll('[data-open-user]').forEach(function (button) {
            button.addEventListener('click', function () {
                const user = JSON.parse(button.dataset.openUser);
                const isNew = !user.id;
                document.getElementById('userDialogTitle').textContent = isNew ? 'Add user' : 'Edit ' + user.full_name;
                document.getElementById('uId').value = user.id || 0;
                document.getElementById('uFullName').value = user.full_name || '';
                document.getElementById('uUsername').value = user.username || '';
                document.getElementById('uEmail').value = user.email || '';
                document.getElementById('uStudentId').value = user.student_id || '';
                document.getElementById('uRole').value = user.role || 'Student';
                document.getElementById('uStatus').value = user.status || 'Active';
                document.getElementById('uDepartment').value = user.department_id || 0;
                document.getElementById('uProgram').value = user.program_id || 0;
                const password = document.getElementById('uPassword');
                password.value = '';
                password.required = isNew;
                document.getElementById('uPasswordLabel').textContent = isNew
                    ? 'Password * (min. 8 characters)'
                    : 'New password (leave blank to keep the current one)';
                document.getElementById('userDialog').showModal();
            });
        });
        </script>
<?php
crad_page_end();
