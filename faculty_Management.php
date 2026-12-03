<?php
session_start();

require_once 'db.php';

if (function_exists('requireLogin')) {
    requireLogin();
} elseif (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$departments = [
    'IT',
    'Business',
    'Education',
    'Nursing',
    'Engineering',
    'Arts & Design'
];

$positions = [
    'Professor',
    'Associate Professor',
    'Assistant Professor',
    'Instructor',
    'Department Faculty'
];

$employmentTypes = [
    'Full-time',
    'Part-time',
    'Contract',
    'Temporary'
];

$message = '';
$error = '';

$editId = (int)($_GET['edit'] ?? 0);
$viewId = (int)($_GET['view'] ?? 0);

/*
|--------------------------------------------------------------------------
| SAVE / DELETE
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        $action = $_POST['action'] ?? '';

        /*
        |--------------------------------------------------------------------------
        | SAVE FACULTY
        |--------------------------------------------------------------------------
        */

        if ($action === 'save') {

            $id = (int)($_POST['id'] ?? 0);

            $facultyId = trim($_POST['faculty_id'] ?? '');
            $firstName = trim($_POST['first_name'] ?? '');
            $middleName = trim($_POST['middle_name'] ?? '');
            $lastName = trim($_POST['last_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $contactNumber = trim($_POST['contact_number'] ?? '');
            $department = trim($_POST['department'] ?? '');
            $position = trim($_POST['position'] ?? '');
            $specialization = trim($_POST['specialization'] ?? '');
            $employmentType = trim($_POST['employment_type'] ?? 'Full-time');
            $dateHired = $_POST['date_hired'] ?? null;
            $status = trim($_POST['status'] ?? 'Active');

            if (
                !in_array($department, $departments, true) ||
                !in_array($position, $positions, true) ||
                !in_array($employmentType, $employmentTypes, true) ||
                !in_array($status, ['Active', 'Inactive'], true)
            ) {
                throw new Exception('Choose a valid department, position, employment type and status.');
            }

            if (
                $dateHired !== '' &&
                (
                    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateHired) ||
                    !checkdate((int)substr($dateHired, 5, 2), (int)substr($dateHired, 8, 2), (int)substr($dateHired, 0, 4))
                )
            ) {
                throw new Exception('Enter a valid hire date.');
            }

            if (
                $facultyId === '' ||
                $firstName === '' ||
                $lastName === '' ||
                $email === ''
            ) {
                throw new Exception(
                    'Faculty ID, First Name, Last Name and Email are required.'
                );
            }

            if ($id > 0) {

                $stmt = $pdo->prepare("
                    UPDATE faculty SET
                        faculty_id = ?,
                        first_name = ?,
                        middle_name = ?,
                        last_name = ?,
                        email = ?,
                        contact_number = ?,
                        department = ?,
                        position = ?,
                        specialization = ?,
                        employment_type = ?,
                        date_hired = ?,
                        status = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $facultyId,
                    $firstName,
                    $middleName,
                    $lastName,
                    $email,
                    $contactNumber,
                    $department,
                    $position,
                    $specialization,
                    $employmentType,
                    $dateHired ?: null,
                    $status,
                    $id
                ]);

                $message = 'Faculty record updated successfully.';

            } else {

                $stmt = $pdo->prepare("
                    INSERT INTO faculty (
                        faculty_id,
                        first_name,
                        middle_name,
                        last_name,
                        email,
                        contact_number,
                        department,
                        position,
                        specialization,
                        employment_type,
                        date_hired,
                        status
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $facultyId,
                    $firstName,
                    $middleName,
                    $lastName,
                    $email,
                    $contactNumber,
                    $department,
                    $position,
                    $specialization,
                    $employmentType,
                    $dateHired ?: null,
                    $status
                ]);

                $message = 'Faculty added successfully.';
            }

            $editId = 0;
        }

        /*
        |--------------------------------------------------------------------------
        | DELETE FACULTY
        |--------------------------------------------------------------------------
        */

        if ($action === 'delete') {

            $id = (int)($_POST['id'] ?? 0);

            if ($id <= 0) {
                throw new Exception('Select a faculty record to delete.');
            }

            $stmt = $pdo->prepare(
                "DELETE FROM faculty WHERE id = ?"
            );

            $stmt->execute([$id]);

            $message = $stmt->rowCount() > 0
                ? 'Faculty record deleted successfully.'
                : 'The faculty record was not found.';
        }

    } catch (Throwable $ex) {

        if ((int)$ex->getCode() === 23000) {
            $error = 'Faculty ID or email already exists.';
        } else {
            $error = $ex->getMessage();
        }
    }
}

/*
|--------------------------------------------------------------------------
| EDIT RECORD
|--------------------------------------------------------------------------
*/

$edit = null;

if ($editId > 0) {

    $stmt = $pdo->prepare(
        "SELECT * FROM faculty WHERE id = ?"
    );

    $stmt->execute([$editId]);

    $edit = $stmt->fetch(PDO::FETCH_ASSOC);
}

/*
|--------------------------------------------------------------------------
| VIEW RECORD
|--------------------------------------------------------------------------
*/

$view = null;

if ($viewId > 0) {

    $stmt = $pdo->prepare(
        "SELECT * FROM faculty WHERE id = ?"
    );

    $stmt->execute([$viewId]);

    $view = $stmt->fetch(PDO::FETCH_ASSOC);
}

/*
|--------------------------------------------------------------------------
| SEARCH / FILTER
|--------------------------------------------------------------------------
*/

$q = trim($_GET['q'] ?? '');
$departmentFilter = $_GET['department'] ?? '';
$statusFilter = $_GET['status'] ?? '';

$where = [];
$params = [];

if ($q !== '') {

    $where[] = "
        (
            faculty_id LIKE ?
            OR first_name LIKE ?
            OR middle_name LIKE ?
            OR last_name LIKE ?
            OR email LIKE ?
            OR specialization LIKE ?
        )
    ";

    for ($i = 0; $i < 6; $i++) {
        $params[] = "%{$q}%";
    }
}

if ($departmentFilter !== '') {

    $where[] = "department = ?";
    $params[] = $departmentFilter;
}

if ($statusFilter !== '') {

    $where[] = "status = ?";
    $params[] = $statusFilter;
}

$countSql = "SELECT COUNT(*) FROM faculty";
$sql = "SELECT * FROM faculty";

if (!empty($where)) {
    $filterSql = " WHERE " . implode(" AND ", $where);
    $countSql .= $filterSql;
    $sql .= $filterSql;
}

$stmt = $pdo->prepare($countSql);
$stmt->execute($params);
$facultyCount = (int)$stmt->fetchColumn();
$perPage = 10;
$totalPages = max(1, (int)ceil($facultyCount / $perPage));
$page = min(max(1, (int)($_GET['page'] ?? 1)), $totalPages);
$offset = ($page - 1) * $perPage;

$sql .= " ORDER BY faculty_id ASC LIMIT {$perPage} OFFSET {$offset}";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$faculty = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| STATISTICS
|--------------------------------------------------------------------------
*/

$totalFaculty = (int)$pdo
    ->query("SELECT COUNT(*) FROM faculty")
    ->fetchColumn();

$activeFaculty = (int)$pdo
    ->query("SELECT COUNT(*) FROM faculty WHERE status = 'Active'")
    ->fetchColumn();

$inactiveFaculty = (int)$pdo
    ->query("SELECT COUNT(*) FROM faculty WHERE status = 'Inactive'")
    ->fetchColumn();

$totalDepartments = (int)$pdo
    ->query("
        SELECT COUNT(DISTINCT department)
        FROM faculty
        WHERE department IS NOT NULL
        AND department != ''
    ")
    ->fetchColumn();

$departmentOverview = $pdo->query("
    SELECT
        department,
        COUNT(*) AS faculty_count,
        SUM(CASE WHEN status = 'Active' THEN 1 ELSE 0 END) AS active_count
    FROM faculty
    WHERE department IS NOT NULL AND department <> ''
    GROUP BY department
    ORDER BY faculty_count DESC, department
")->fetchAll(PDO::FETCH_ASSOC);

if ($edit) {
    $view = $edit;
} elseif (!$view && $faculty) {
    $view = $faculty[0];
    $viewId = (int)$view['id'];
}

$teachingAssignments = [];
if ($view) {
    $facultyName = trim(
        $view['first_name'] . ' ' .
        ($view['middle_name'] ? $view['middle_name'] . ' ' : '') .
        $view['last_name']
    );
    $assignmentStmt = $pdo->prepare("
        SELECT
            s.code,
            s.name,
            s.units,
            cs.day,
            cs.start_time,
            cs.end_time,
            cs.room,
            cs.section_name
        FROM class_schedules cs
        INNER JOIN subjects s ON s.id = cs.subject_id
        WHERE cs.status = 'Active'
            AND LOWER(COALESCE(NULLIF(cs.instructor, ''), s.instructor, '')) = LOWER(?)
        UNION ALL
        SELECT
            s.code,
            s.name,
            s.units,
            NULL AS day,
            NULL AS start_time,
            NULL AS end_time,
            NULL AS room,
            NULL AS section_name
        FROM subjects s
        WHERE LOWER(COALESCE(s.instructor, '')) = LOWER(?)
            AND NOT EXISTS (
                SELECT 1
                FROM class_schedules cs
                WHERE cs.subject_id = s.id
                    AND cs.status = 'Active'
                    AND LOWER(COALESCE(NULLIF(cs.instructor, ''), s.instructor, '')) = LOWER(?)
            )
        ORDER BY code, day, start_time
    ");
    $assignmentStmt->execute([$facultyName, $facultyName, $facultyName]);
    $teachingAssignments = $assignmentStmt->fetchAll(PDO::FETCH_ASSOC);
}

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<link rel="icon" type="image/png" href="logo.png">
<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Faculty Management | CRAD</title>
<link rel="stylesheet" href="assets/style.css">

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #f3f7fc;
    color: #172033;
    font-family: "Segoe UI", Arial, sans-serif;
}

.main-content {
    width: calc(100% - 260px);
    margin-left: 260px !important;
    padding: 30px clamp(18px, 3vw, 38px);
    min-height: 100vh;
}

/* HEADER */

.page-header {
    display: flex;
    justify-content: flex-start;
    align-items: center;
    gap: 14px;
    margin-bottom: 18px;
}

.page-header h1 {
    margin: 0;
    font-size: clamp(24px, 2.2vw, 31px);
    letter-spacing: -.035em;
}

.page-header p {
    margin: 5px 0 0;
    color: #64748b;
}

/* BUTTONS */

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;

    border: 1px solid #dbe5f1;
    background: white;
    color: #334155;

    border-radius: 7px;
    padding: 9px 13px;

    text-decoration: none;
    cursor: pointer;

    font-size: 13px;
    font-weight: 600;
}

.btn-primary {
    background: #2563eb;
    color: white;
    border-color: #2563eb;
}

.btn-primary:hover {
    background: #1d4ed8;
}

.btn-danger {
    background: #fff1f2;
    color: #dc2626;
    border-color: #fecdd3;
}

.btn-sm {
    padding: 6px 9px;
    font-size: 12px;
}

/* STATISTICS */

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 14px;
    margin-bottom: 18px;
}

.stat-card {
    background: white;
    border: 1px solid #dbe5f1;
    border-radius: 12px;
    padding: 18px;
    display: flex;
    align-items: center;
    gap: 13px;
    box-shadow: 0 4px 14px rgba(25, 57, 99, .04);
    min-width: 0;
}

.stat-card:nth-child(2) .stat-icon {
    background: #ecfdf5;
    color: #059669;
}

.stat-card:nth-child(3) .stat-icon {
    background: #fff1f2;
    color: #e11d48;
}

.stat-card:nth-child(4) .stat-icon {
    background: #f3e8ff;
    color: #7c3aed;
}

.stat-icon {
    width: 44px;
    height: 44px;

    border-radius: 10px;

    background: #eff6ff;

    display: grid;
    place-items: center;

    font-size: 20px;
}

.stat-card small {
    color: #64748b;
}

.stat-card strong {
    display: block;
    margin-top: 3px;
    font-size: 25px;
}

/* LAYOUT */

.content-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(330px, 370px);
    align-items: start;
    gap: 16px;
}

.content-layout > aside {
    min-width: 0;
}

.content-layout > aside .card {
    padding: 14px;
}

.faculty-form-card {
    border-top: 3px solid #2563eb;
}

.faculty-form-card h2,
.faculty-profile-card > h2 {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 7px;
    color: #142744;
}

.faculty-form-card .overview-caption {
    margin-bottom: 14px;
}

.card {
    background: white;
    border: 1px solid #dbe5f1;
    border-radius: 12px;
    padding: 18px;
    margin-bottom: 18px;
    box-shadow: 0 4px 14px rgba(25, 57, 99, .04);
    min-width: 0;
}

.card h2 {
    margin-top: 0;
    font-size: 17px;
}

/* TOOLBAR */

.toolbar {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 15px;
}

.toolbar input,
.toolbar select {

    height: 40px;

    border: 1px solid #d4deeb;

    border-radius: 7px;

    padding: 0 11px;

    background: white;
}

.search {
    flex: 1;
    min-width: 180px;
}

.toolbar select {
    width: 155px;
    flex: 0 1 155px;
}

.toolbar .btn-primary {
    min-height: 40px;
    white-space: nowrap;
}

.toolbar input:focus,
.toolbar select:focus,
.form-group input:focus,
.form-group select:focus {
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, .12);
    outline: none;
}

/* TABLE */

.table-wrapper {
    overflow-x: auto;
}

.list-footer,
.pagination {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.list-footer {
    margin-top: 14px;
    color: #64748b;
    font-size: 12px;
}

.pagination {
    justify-content: flex-end;
}

.btn.disabled {
    pointer-events: none;
    opacity: .5;
}

.data-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 700px;
}

.data-table th {
    background: #eef5fc;
    color: #42536b;
    font-size: 12px;
    text-align: left;
    padding: 12px;
    border-bottom: 1px solid #dbe5f1;
    white-space: nowrap;
}

.data-table td {
    padding: 12px;
    font-size: 13px;
    border-bottom: 1px solid #e8eef5;
    vertical-align: middle;
}

.data-table tr:hover {
    background: #f8fbff;
}

.faculty-name-cell {
    display: flex;
    align-items: center;
    gap: 9px;
    min-width: 140px;
}

.faculty-avatar {
    width: 36px;
    height: 36px;
    flex: 0 0 36px;
    display: grid;
    place-items: center;
    border: 2px solid #fff;
    border-radius: 50%;
    background: linear-gradient(135deg, #dbeafe, #bfdbfe);
    color: #1d4ed8;
    box-shadow: 0 1px 4px rgba(30, 64, 175, .16);
    font-size: 11px;
    font-weight: 800;
}

.faculty-name-text {
    display: grid;
    gap: 2px;
}

.faculty-name-text small {
    color: #64748b;
    font-size: 11px;
}

.faculty-row-actions {
    display: flex;
    align-items: center;
    gap: 5px;
    white-space: nowrap;
}

/* STATUS */

.badge {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.badge-active {
    background: #dcfce7;
    color: #15803d;
}

.badge-inactive {
    background: #fee2e2;
    color: #b91c1c;
}

/* FORM */

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 10px;
}

.form-group.full-width {
    grid-column: 1 / -1;
}

.form-group {
    margin-bottom: 10px;
}

.form-group label {

    display: block;

    font-size: 12px;

    font-weight: 700;

    color: #40516a;

    margin-bottom: 5px;
}

.form-group input,
.form-group select {

    width: 100%;

    height: 38px;

    border: 1px solid #d4deeb;

    border-radius: 7px;

    padding: 0 11px;

    outline: none;
}

.form-group input:focus,
.form-group select:focus {

    border-color: #2563eb;

    box-shadow: 0 0 0 2px rgba(37,99,235,.10);
}

.form-actions {

    display: flex;

    gap: 8px;

    margin-top: 12px;
}

.faculty-form-card .form-actions .btn {
    flex: 1;
}

.cancel-edit-btn {
    width: 100%;
    margin-top: 8px;
}

/* PROFILE */

.profile {
    background: #f8fbff;
    border: 1px solid #dbe5f1;
    border-radius: 10px;
    padding: 16px;
}

.profile-heading {
    display: flex;
    align-items: center;
    gap: 13px;
    margin-bottom: 10px;
    padding-bottom: 11px;
    border-bottom: 1px solid #e5edf7;
}

.profile-avatar {
    width: 66px;
    height: 66px;
    flex: 0 0 66px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    border: 3px solid #fff;
    background: linear-gradient(135deg, #dbeafe, #bfdbfe);
    color: #1d4ed8;
    box-shadow: 0 2px 8px rgba(30, 64, 175, .15);
    font-size: 21px;
    font-weight: 800;
}

.profile-heading h3 {
    overflow-wrap: anywhere;
}

.profile h3 {
    margin: 0 0 4px;
    color: #1e293b;
    font-size: 15px;
}

.profile p {

    margin: 4px 0;

    color: #64748b;

    font-size: 12px;
}

.detail-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 8px 0;
    border-bottom: 1px dashed #dbe5f1;
    font-size: 12px;
}

.detail-row:last-child {
    border-bottom: 0;
}

.detail-row span {
    color: #64748b;
}

.detail-row strong {
    text-align: right;
    overflow-wrap: anywhere;
}

.teaching-section {
    margin-top: 15px;
    padding-top: 14px;
    border-top: 1px solid #e5edf7;
}

.teaching-section h3 {
    display: flex;
    align-items: center;
    gap: 7px;
    margin: 0 0 10px;
    color: #1e3a8a;
    font-size: 13px;
}

.teaching-list {
    display: grid;
    gap: 9px;
}

.teaching-item {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: start;
    gap: 8px;
    padding-bottom: 9px;
    border-bottom: 1px solid #edf2f8;
    font-size: 11px;
}

.teaching-item:last-child {
    padding-bottom: 0;
    border-bottom: 0;
}

.teaching-item strong {
    display: block;
    color: #334155;
}

.teaching-item span {
    color: #64748b;
    line-height: 1.45;
}

.teaching-units {
    color: #1d4ed8 !important;
    white-space: nowrap;
}

.teaching-empty {
    margin: 0;
    color: #64748b;
    font-size: 11px;
    line-height: 1.5;
}

.teaching-summary {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    margin-top: 10px;
}

.teaching-summary > div {
    padding: 9px;
    border: 1px solid #e5edf7;
    border-radius: 8px;
    background: #fff;
}

.teaching-summary span {
    display: block;
    color: #64748b;
    font-size: 10px;
}

.teaching-summary strong {
    display: block;
    margin-top: 4px;
    color: #1e3a8a;
    font-size: 13px;
}

.profile-contact-list {
    display: grid;
    gap: 7px;
    margin: 8px 0 12px;
}

.profile-contact-item {
    display: grid;
    grid-template-columns: 17px minmax(0, 1fr);
    align-items: start;
    gap: 7px;
    color: #506176;
    font-size: 11px;
    line-height: 1.4;
    overflow-wrap: anywhere;
}

.profile-contact-icon {
    color: #64748b;
    text-align: center;
}

.profile-status-line {
    display: flex;
    align-items: center;
    gap: 7px;
    margin: 0;
    color: #64748b;
    font-size: 11px;
}

.profile-actions .btn {
    min-height: 36px;
}

.profile-actions {
    margin-top: 12px;
}

.profile-actions .btn {
    flex: 1;
}

.profile a {
    color: #1d4ed8;
    text-decoration: none;
}

.profile a:hover {
    text-decoration: underline;
}

.department-list {
    display: grid;
    gap: 14px;
}

.department-row {
    display: grid;
    gap: 6px;
}

.department-row-header {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    font-size: 12px;
}

.department-row-header span {
    color: #64748b;
    text-align: right;
}

.department-meter {
    height: 7px;
    overflow: hidden;
    border-radius: 99px;
    background: #e8eef7;
}

.department-meter span {
    display: block;
    height: 100%;
    border-radius: inherit;
    background: linear-gradient(90deg, #3b82f6, #2563eb);
}

.overview-caption {
    margin: -6px 0 17px;
    color: #64748b;
    font-size: 12px;
    line-height: 1.5;
}

.profile-tip {
    display: grid;
    gap: 5px;
    margin-top: 20px;
    padding: 13px;
    border-radius: 9px;
    background: #eff6ff;
    color: #1e3a8a;
    font-size: 12px;
    line-height: 1.5;
}

.profile-tip span {
    color: #526783;
}

/* ALERT */

.alert {

    padding: 11px 13px;

    border-radius: 7px;

    margin-bottom: 14px;

    font-size: 13px;
}

.alert-success {

    background: #ecfdf5;

    color: #047857;
}

.alert-error {

    background: #fef2f2;

    color: #b91c1c;
}

/* RESPONSIVE */

@media (max-width: 900px) {

    .main-content {
        width: calc(100% - 250px);
        margin-left: 250px !important;
    }

    .content-layout {
        grid-template-columns: minmax(0, 1fr);
    }

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 700px) {

    .main-content {
        width: 100%;
        margin-left: 0 !important;
        padding: 20px 14px;
    }

    .sidebar {
        transform: translateX(-100%) !important;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .page-header {
        flex-direction: row;
        align-items: center;
        gap: 12px;
    }

    .page-header > div {
        min-width: 0;
    }

    .content-layout {
        grid-template-columns: minmax(0, 1fr);
    }

    .card,
    .stat-card {
        padding: 15px;
    }

    .toolbar .search {
        flex-basis: 100%;
    }

    .toolbar select,
    .toolbar .btn-primary {
        flex: 1 1 calc(50% - 5px);
        width: auto;
    }

    .list-footer {
        align-items: flex-start;
        flex-direction: column;
    }

    .pagination {
        flex-wrap: wrap;
        justify-content: flex-start;
    }

    .form-actions {
        flex-wrap: wrap;
    }

    .form-actions > * {
        flex: 1 1 auto;
    }
}



/* =========================================================
   FACULTY MANAGEMENT - PICTURE MATCHING UI ENHANCEMENTS
   Added CSS only. Existing PHP/HTML/functionality unchanged.
   ========================================================= */

:root{
    --fm-bg:#eef4f9;
    --fm-card:#ffffff;
    --fm-card-soft:#f7fbff;
    --fm-primary:#1675d1;
    --fm-primary-dark:#0f62b5;
    --fm-primary-soft:#e9f4ff;
    --fm-border:#dbe7f1;
    --fm-border-soft:#e7eef5;
    --fm-text:#16263b;
    --fm-muted:#64748b;
    --fm-success:#21a366;
    --fm-success-bg:#e9f8ef;
    --fm-danger:#e05a61;
    --fm-danger-bg:#fff0f1;
    --fm-purple:#6654c7;
    --fm-purple-bg:#f1efff;
    --fm-shadow:0 3px 14px rgba(30,72,110,.055);
}

/* Page background / spacing */
body{
    background:
        radial-gradient(circle at 100% 0%, rgba(22,117,209,.035), transparent 28%),
        var(--fm-bg);
    color:var(--fm-text);
    -webkit-font-smoothing:antialiased;
}

.main-content{
    padding:22px 18px 28px;
    background:transparent;
}

/* Header - compact like the reference */
.page-header{
    margin-bottom:15px;
    align-items:flex-start;
}

.page-header h1{
    color:#172b44;
    font-size:26px;
    font-weight:750;
    line-height:1.15;
    letter-spacing:-.025em;
}

.page-header p{
    margin-top:4px;
    font-size:12px;
    color:#718096;
}

/* Cards */
.card,
.stat-card{
    background:rgba(255,255,255,.96);
    border:1px solid var(--fm-border);
    box-shadow:var(--fm-shadow);
}

.card{
    border-radius:8px;
    padding:14px;
    margin-bottom:14px;
}

.stat-card{
    border-radius:8px;
    padding:13px 14px;
    min-height:72px;
}

/* Statistics - closer to reference */
.stats{
    grid-template-columns:repeat(4,minmax(0,1fr));
    gap:11px;
    margin-bottom:13px;
}

.stat-icon{
    width:40px;
    height:40px;
    border-radius:9px;
    background:#edf6ff;
    color:#1976d2;
    font-size:18px;
}

.stat-card small{
    font-size:11px;
    color:#68798d;
    font-weight:500;
}

.stat-card strong{
    margin-top:1px;
    font-size:23px;
    line-height:1.05;
    color:#172b44;
    font-weight:750;
}

.stat-card:nth-child(2) .stat-icon{
    background:#eaf8f0;
    color:#1d9b62;
}
.stat-card:nth-child(3) .stat-icon{
    background:#fff0f1;
    color:#df5961;
}
.stat-card:nth-child(4) .stat-icon{
    background:#f1efff;
    color:#6757c8;
}

/* Main two-column arrangement */
.content-layout{
    grid-template-columns:minmax(0,1fr) minmax(350px,390px);
    gap:12px;
    align-items:start;
}

.content-layout > section.card{
    min-width:0;
}

.content-layout > aside{
    position:relative;
}

/* Right side form/profile cards */
.faculty-form-card{
    border-top:3px solid var(--fm-primary);
    padding:13px;
    border-radius:8px;
}

.faculty-form-card h2,
.faculty-profile-card > h2{
    color:#1a3049;
    font-size:14px;
    font-weight:750;
    margin:0 0 5px;
}

.faculty-form-card .overview-caption{
    margin-bottom:10px;
    font-size:10.5px;
}

/* Toolbar */
.toolbar{
    gap:8px;
    margin-bottom:11px;
}

.toolbar input,
.toolbar select{
    height:34px;
    border-color:#d6e2ed;
    border-radius:6px;
    background:#fff;
    color:#334155;
    font-size:11.5px;
    transition:border-color .18s ease,box-shadow .18s ease;
}

.toolbar .search{
    min-width:170px;
}

.toolbar select{
    width:145px;
    flex-basis:145px;
}

.toolbar input::placeholder{
    color:#9aaabd;
}

.toolbar input:focus,
.toolbar select:focus,
.form-group input:focus,
.form-group select:focus{
    border-color:#4b9ae5;
    box-shadow:0 0 0 3px rgba(22,117,209,.09);
}

.btn{
    min-height:34px;
    border:1px solid #d4e1ec;
    border-radius:6px;
    padding:7px 11px;
    background:#fff;
    color:#334155;
    font-size:11.5px;
    font-weight:650;
    transition:transform .14s ease,background .14s ease,border-color .14s ease,box-shadow .14s ease;
}

.btn:hover{
    border-color:#b9cde0;
    box-shadow:0 2px 7px rgba(35,72,105,.08);
}

.btn:active{
    transform:translateY(1px);
}

.btn-primary{
    background:linear-gradient(180deg,#2484df,#1672cf);
    border-color:#1672cf;
    color:#fff;
    box-shadow:0 2px 5px rgba(22,117,209,.16);
}

.btn-primary:hover{
    background:linear-gradient(180deg,#1d78d0,#0f63b7);
    border-color:#0f63b7;
}

.toolbar .btn-primary{
    min-height:34px;
}

/* Table */
.table-wrapper{
    border:1px solid var(--fm-border-soft);
    border-radius:7px;
    overflow:auto;
    background:#fff;
}

.data-table{
    min-width:720px;
    border-collapse:separate;
    border-spacing:0;
}

.data-table th{
    background:#edf5fc;
    color:#41536a;
    padding:10px 9px;
    border-bottom:1px solid #d9e6f1;
    font-size:10.5px;
    font-weight:750;
}

.data-table td{
    padding:9px;
    border-bottom:1px solid #e8eef4;
    color:#35465b;
    font-size:10.8px;
    line-height:1.25;
}

.data-table tbody tr{
    transition:background .15s ease;
}

.data-table tbody tr:hover{
    background:#f7fbff;
}

.data-table tbody tr:last-child td{
    border-bottom:0;
}

/* Faculty name cell */
.faculty-name-cell{
    gap:8px;
    min-width:155px;
}

.faculty-avatar{
    width:34px;
    height:34px;
    flex-basis:34px;
    border:2px solid #fff;
    background:linear-gradient(145deg,#d9e9f8,#edf5fc);
    color:#2368a9;
    box-shadow:0 1px 4px rgba(30,75,110,.13);
    font-size:10px;
}

.faculty-name-text{
    gap:1px;
}

.faculty-name-text strong{
    color:#26384d;
    font-size:11px;
    font-weight:700;
}

.faculty-name-text small{
    color:#8291a3;
    font-size:9.5px;
}

/* Status badges */
.badge{
    padding:4px 8px;
    font-size:9.5px;
    line-height:1;
}

.badge-active{
    background:#e4f7eb;
    color:#168b53;
}

.badge-inactive{
    background:#fde9eb;
    color:#c7444c;
}

/* Row action buttons */
.faculty-row-actions{
    gap:4px;
}

.faculty-row-actions .btn{
    min-height:27px;
    padding:5px 9px;
    font-size:9.5px;
}

.faculty-row-actions .btn-primary{
    background:#1976d2;
    border-color:#1976d2;
}

/* Footer/pagination */
.list-footer{
    margin-top:9px;
    color:#7a8a9b;
    font-size:10px;
}

.pagination{
    gap:4px;
}

.pagination .btn{
    min-width:27px;
    min-height:27px;
    padding:4px 7px;
    font-size:10px;
}

/* Form */
.form-grid{
    gap:0 8px;
}

.form-group{
    margin-bottom:8px;
}

.form-group label{
    margin-bottom:4px;
    color:#40536a;
    font-size:10px;
    font-weight:700;
}

.form-group input,
.form-group select{
    height:34px;
    padding:0 9px;
    border-color:#d6e2ed;
    border-radius:6px;
    color:#334155;
    background:#fff;
    font-size:10.5px;
    transition:border-color .18s ease,box-shadow .18s ease;
}

.form-group input::placeholder{
    color:#9aaabd;
}

.form-actions{
    gap:7px;
    margin-top:9px;
}

.faculty-form-card .form-actions .btn{
    min-height:34px;
    font-size:10.5px;
}

.faculty-form-card .btn-primary{
    box-shadow:0 2px 5px rgba(22,117,209,.15);
}

/* Profile */
.faculty-profile-card{
    padding:13px;
}

.profile{
    padding:12px;
    border-radius:7px;
    background:#f8fbfe;
    border-color:#dce8f2;
}

.profile-heading{
    gap:10px;
    margin-bottom:9px;
    padding-bottom:9px;
}

.profile-avatar{
    width:58px;
    height:58px;
    flex-basis:58px;
    font-size:18px;
    background:linear-gradient(145deg,#dcecf9,#f0f7fc);
    color:#24699f;
}

.profile h3{
    color:#1d324b;
    font-size:13px;
}

.profile p{
    font-size:10px;
}

.profile-status-line{
    font-size:9.5px;
}

.profile-contact-list{
    gap:5px;
    margin:7px 0 10px;
}

.profile-contact-item{
    grid-template-columns:16px minmax(0,1fr);
    gap:6px;
    color:#5d6f83;
    font-size:9.8px;
}

.profile-contact-icon{
    color:#6d8298;
}

.profile a{
    color:#176fc2;
}

/* Teaching information */
.teaching-section{
    margin-top:11px;
    padding-top:10px;
}

.teaching-section h3{
    gap:6px;
    margin-bottom:8px;
    color:#22558c;
    font-size:11px;
}

.detail-row{
    padding:7px 0;
    font-size:9.8px;
}

.detail-row span{
    color:#74859a;
}

.detail-row strong{
    color:#33485f;
}

.teaching-list{
    gap:7px;
}

.teaching-item{
    gap:6px;
    padding-bottom:7px;
    font-size:9.5px;
}

.teaching-item strong{
    color:#40546a;
    font-size:9.8px;
}

.teaching-item span{
    color:#75869a;
    line-height:1.35;
}

.teaching-units{
    color:#1d6fbe !important;
    font-weight:700;
}

.teaching-summary{
    gap:6px;
    margin-top:8px;
}

.teaching-summary > div{
    padding:8px;
    border-color:#dfe9f2;
    border-radius:6px;
    background:#fff;
}

.teaching-summary span{
    font-size:8.5px;
}

.teaching-summary strong{
    margin-top:3px;
    color:#255b91;
    font-size:11px;
}

.teaching-empty{
    font-size:9.5px;
}

/* Employment information */
.profile-employment{
    margin-top:2px;
}

/* Department overview */
.department-list{
    gap:10px;
}

.department-row{
    gap:5px;
}

.department-row-header{
    font-size:10px;
}

.department-row-header span{
    font-size:9.5px;
}

.department-meter{
    height:6px;
    background:#e5edf5;
}

.department-meter span{
    background:linear-gradient(90deg,#55a6e8,#1976d2);
}

/* Helpful empty/profile tip */
.profile-tip{
    margin-top:13px;
    padding:10px;
    border-radius:7px;
    background:#edf6ff;
    color:#24598d;
    font-size:9.5px;
}

/* Alerts */
.alert{
    padding:9px 11px;
    border-radius:6px;
    margin-bottom:11px;
    font-size:11px;
}

/* Subtle entrance animation */
@keyframes fmFadeUp{
    from{opacity:0;transform:translateY(4px)}
    to{opacity:1;transform:translateY(0)}
}

.stat-card,
.content-layout > section,
.content-layout > aside > .card{
    animation:fmFadeUp .28s ease both;
}

.stats .stat-card:nth-child(2){animation-delay:.03s}
.stats .stat-card:nth-child(3){animation-delay:.06s}
.stats .stat-card:nth-child(4){animation-delay:.09s}

/* Scrollbar */
.table-wrapper::-webkit-scrollbar{
    height:7px;
}
.table-wrapper::-webkit-scrollbar-track{
    background:#f1f5f9;
}
.table-wrapper::-webkit-scrollbar-thumb{
    background:#c8d6e4;
    border-radius:20px;
}

/* Keep the reference-style right panel visible on larger screens */
@media (min-width:1101px){
    .content-layout > aside{
        position:sticky;
        top:14px;
    }
}

/* Tablet */
@media (max-width:1100px){
    .main-content{
        padding:20px 15px 25px;
    }

    .content-layout{
        grid-template-columns:minmax(0,1fr) 340px;
    }

    .stats{
        gap:9px;
    }
}

/* Mobile */
@media (max-width:900px){
    .main-content{
        width:calc(100% - 250px);
        margin-left:250px !important;
    }

    .content-layout{
        grid-template-columns:1fr;
    }

    .content-layout > aside{
        position:static;
    }

    .stats{
        grid-template-columns:repeat(2,minmax(0,1fr));
    }
}

@media (max-width:700px){
    .main-content{
        width:100%;
        margin-left:0 !important;
        padding:17px 12px 24px;
    }

    .page-header h1{
        font-size:23px;
    }

    .stats{
        grid-template-columns:1fr 1fr;
        gap:8px;
    }

    .stat-card{
        padding:11px;
    }

    .stat-icon{
        width:36px;
        height:36px;
        flex-basis:36px;
    }

    .toolbar .search{
        flex-basis:100%;
    }

    .toolbar select,
    .toolbar .btn-primary{
        flex:1 1 calc(50% - 4px);
    }

    .card,
    .faculty-form-card,
    .faculty-profile-card{
        padding:12px;
    }
}

@media (max-width:430px){
    .stats{
        grid-template-columns:1fr;
    }

    .toolbar select,
    .toolbar .btn-primary,
    .toolbar > .btn{
        flex:1 1 100%;
        width:100%;
    }

    .form-grid{
        grid-template-columns:1fr;
    }
}

/* Respect reduced-motion preferences */
@media (prefers-reduced-motion:reduce){
    *,
    *::before,
    *::after{
        animation-duration:.01ms !important;
        animation-iteration-count:1 !important;
        transition-duration:.01ms !important;
        scroll-behavior:auto !important;
    }
}

</style>

</head>

<body>

<?php include 'includes/sidebar.php'; ?>

<main class="main-content">

<div class="page-header">

    <div>

        <h1>Faculty Management</h1>

        <p>
            Manage faculty records, departments,
            positions, and teaching assignments.
        </p>

    </div>

    <?= crad_export_buttons('faculty', $_GET) ?>

</div>


<?php if ($message): ?>

<div class="alert alert-success">
    <?= e($message) ?>
</div>

<?php endif; ?>


<?php if ($error): ?>

<div class="alert alert-error">
    <?= e($error) ?>
</div>

<?php endif; ?>


<!-- STATISTICS -->

<div class="stats">

    <div class="stat-card">

        <div class="stat-icon">
            👥
        </div>

        <div>
            <small>Total Faculty</small>

            <strong>
                <?= $totalFaculty ?>
            </strong>
        </div>

    </div>


    <div class="stat-card">

        <div class="stat-icon">
            🟢
        </div>

        <div>
            <small>Active</small>

            <strong>
                <?= $activeFaculty ?>
            </strong>
        </div>

    </div>


    <div class="stat-card">

        <div class="stat-icon">
            🔴
        </div>

        <div>
            <small>Inactive</small>

            <strong>
                <?= $inactiveFaculty ?>
            </strong>
        </div>

    </div>


    <div class="stat-card">

        <div class="stat-icon">
            🏛️
        </div>

        <div>
            <small>Departments</small>

            <strong>
                <?= $totalDepartments ?>
            </strong>
        </div>

    </div>

</div>


<div class="content-layout">

<section class="card">

<form method="GET" class="toolbar">

    <input
        class="search"
        type="text"
        name="q"
        placeholder="Search faculty..."
        value="<?= e($q) ?>"
    >

    <select name="department">

        <option value="">
            All Departments
        </option>

        <?php foreach ($departments as $department): ?>

            <option
                value="<?= e($department) ?>"
                <?= $departmentFilter === $department ? 'selected' : '' ?>
            >
                <?= e($department) ?>
            </option>

        <?php endforeach; ?>

    </select>


    <select name="status">

        <option value="">
            All Status
        </option>

        <option
            value="Active"
            <?= $statusFilter === 'Active' ? 'selected' : '' ?>
        >
            Active
        </option>

        <option
            value="Inactive"
            <?= $statusFilter === 'Inactive' ? 'selected' : '' ?>
        >
            Inactive
        </option>

    </select>


    <button class="btn" type="submit">
        Filter
    </button>

    <a href="?add=1" class="btn btn-primary">
        ＋ Add Faculty
    </a>

</form>


<div class="table-wrapper">

<table class="data-table">

<thead>

<tr>

<th>Faculty ID</th>

<th>Faculty Name</th>

<th>Department</th>

<th>Position</th>

<th>Contact</th>

<th>Status</th>

<th>Action</th>

</tr>

</thead>

<tbody>

<?php foreach ($faculty as $row): ?>

<tr>

<td>
    <?= e($row['faculty_id']) ?>
</td>

<td>

<?php
$rowName = trim(
    $row['first_name'] . ' ' .
    ($row['middle_name'] ? $row['middle_name'] . ' ' : '') .
    $row['last_name']
);
$rowInitials = strtoupper(
    substr($row['first_name'], 0, 1) .
    substr($row['last_name'], 0, 1)
);
?>
<div class="faculty-name-cell">
    <span class="faculty-avatar" aria-hidden="true"><?= e($rowInitials) ?></span>
    <span class="faculty-name-text">
        <strong><?= e($rowName) ?></strong>
        <small><?= e($row['email']) ?></small>
    </span>
</div>

</td>

<td>
    <?= e($row['department']) ?>
</td>

<td>
    <?= e($row['position']) ?>
</td>

<td>
    <?= e($row['contact_number']) ?>
</td>

<td>

<span class="badge
    <?= $row['status'] === 'Active'
        ? 'badge-active'
        : 'badge-inactive'
    ?>">

    <?= e($row['status']) ?>

</span>

</td>

<td>

<div class="faculty-row-actions">
<a
    href="?view=<?= $row['id'] ?>"
    class="btn btn-sm btn-primary"
>
    View
</a>

<a
    href="?edit=<?= $row['id'] ?>"
    class="btn btn-sm"
>
    Edit
</a>
</div>

</td>

</tr>

<?php endforeach; ?>


<?php if (empty($faculty)): ?>

<tr>

<td
    colspan="7"
    style="text-align:center;padding:30px;color:#64748b"
>
    No faculty records found.
</td>

</tr>

<?php endif; ?>

</tbody>

</table>

</div>

<div class="list-footer">
    <span>
        Showing <?= $facultyCount === 0 ? 0 : $offset + 1 ?>
        to <?= min($offset + count($faculty), $facultyCount) ?>
        of <?= $facultyCount ?> faculty
    </span>
    <?php if ($totalPages > 1): ?>
    <nav class="pagination" aria-label="Faculty pages">
        <?php
        $facultyFilters = [
            'q' => $q,
            'department' => $departmentFilter,
            'status' => $statusFilter
        ];
        ?>
        <a class="btn btn-sm <?= $page <= 1 ? 'disabled' : '' ?>"
           href="?<?= e(http_build_query(array_merge($facultyFilters, ['page' => max(1, $page - 1)]))) ?>"
           aria-label="Previous page">‹</a>
        <?php for ($pageNumber = 1; $pageNumber <= $totalPages; $pageNumber++): ?>
        <a class="btn btn-sm <?= $pageNumber === $page ? 'btn-primary' : '' ?>"
           href="?<?= e(http_build_query(array_merge($facultyFilters, ['page' => $pageNumber]))) ?>"
           aria-current="<?= $pageNumber === $page ? 'page' : 'false' ?>">
            <?= $pageNumber ?>
        </a>
        <?php endfor; ?>
        <a class="btn btn-sm <?= $page >= $totalPages ? 'disabled' : '' ?>"
           href="?<?= e(http_build_query(array_merge($facultyFilters, ['page' => min($totalPages, $page + 1)]))) ?>"
           aria-label="Next page">›</a>
    </nav>
    <?php endif; ?>
</div>

</section>


<aside>

<div class="card faculty-form-card">

<h2><?= $edit ? '✎ Edit Faculty' : '👥 Add Faculty' ?></h2>
<p class="overview-caption">Enter faculty details to <?= $edit ? 'update this record.' : 'create a new record.' ?></p>


<form method="POST">

<input
    type="hidden"
    name="action"
    value="save"
>

<input
    type="hidden"
    name="id"
    value="<?= e($edit['id'] ?? 0) ?>"
>


<div class="form-grid">


<div class="form-group full-width">

<label>
    Faculty ID *
</label>

<input
    type="text"
    name="faculty_id"
    required
    placeholder="e.g. FAC-011"
    value="<?= e($edit['faculty_id'] ?? '') ?>"
>

</div>


<div class="form-group">

<label>
    First Name *
</label>

<input
    type="text"
    name="first_name"
    required
    placeholder="First name"
    value="<?= e($edit['first_name'] ?? '') ?>"
>

</div>


<div class="form-group">

<label>
    Middle Name
</label>

<input
    type="text"
    name="middle_name"
    placeholder="Middle name"
    value="<?= e($edit['middle_name'] ?? '') ?>"
>

</div>


<div class="form-group">

<label>
    Last Name *
</label>

<input
    type="text"
    name="last_name"
    required
    class="full-width"
    placeholder="Last name"
    value="<?= e($edit['last_name'] ?? '') ?>"
>

</div>


<div class="form-group">

<label>
    Email Address *
</label>

<input
    type="email"
    name="email"
    required
    placeholder="name@school.edu"
    value="<?= e($edit['email'] ?? '') ?>"
>

</div>

<div class="form-group">

<label>
    Contact Number
</label>

<input
    type="text"
    name="contact_number"
    placeholder="09XX XXX XXXX"
    value="<?= e($edit['contact_number'] ?? '') ?>"
>

</div>


<div class="form-group">

<label>
    Department *
</label>

<select name="department" required>

<option value="">
    Select Department
</option>

<?php foreach ($departments as $department): ?>

<option
    value="<?= e($department) ?>"
    <?= $department === ($edit['department'] ?? '')
        ? 'selected'
        : ''
    ?>
>
    <?= e($department) ?>
</option>

<?php endforeach; ?>

</select>

</div>


<div class="form-group">

<label>
    Position *
</label>

<select name="position" required>

<option value="">Select Position</option>

<?php foreach ($positions as $position): ?>

<option
    value="<?= e($position) ?>"
    <?= $position === ($edit['position'] ?? '')
        ? 'selected'
        : ''
    ?>
>
    <?= e($position) ?>
</option>

<?php endforeach; ?>

</select>

</div>


<div class="form-group">

<label>
    Specialization
</label>

<input
    type="text"
    name="specialization"
    placeholder="e.g. Web Development"
    value="<?= e($edit['specialization'] ?? '') ?>"
>

</div>


<div class="form-group">

<label>
    Employment Type
</label>

<select name="employment_type">

<?php foreach ($employmentTypes as $type): ?>

<option
    value="<?= e($type) ?>"
    <?= $type === ($edit['employment_type'] ?? 'Full-time')
        ? 'selected'
        : ''
    ?>
>
    <?= e($type) ?>
</option>

<?php endforeach; ?>

</select>

</div>


<div class="form-group">

<label>
    Date Hired
</label>

<input
    type="date"
    name="date_hired"
    value="<?= e($edit['date_hired'] ?? '') ?>"
>

</div>


<div class="form-group">

<label>
    Status
</label>

<select name="status">

<option
    value="Active"
    <?= ($edit['status'] ?? 'Active') === 'Active'
        ? 'selected'
        : ''
    ?>
>
    Active
</option>

<option
    value="Inactive"
    <?= ($edit['status'] ?? '') === 'Inactive'
        ? 'selected'
        : ''
    ?>
>
    Inactive
</option>

</select>

</div>


</div>


<div class="form-actions">

<button
    type="submit"
    class="btn btn-primary"
>
    Save Faculty
</button>

<a
    href="faculty_management.php"
    class="btn"
>
    Cancel
</a>

</div>

</form>

</div>

<?php if ($view): ?>

<?php
$fullName = trim(
    $view['first_name'] . ' ' .
    ($view['middle_name'] ? $view['middle_name'] . ' ' : '') .
    $view['last_name']
);
$hireTenure = 'Not recorded';
if (!empty($view['date_hired'])) {
    $hireDate = new DateTimeImmutable($view['date_hired']);
    $tenure = $hireDate->diff(new DateTimeImmutable('today'));
    $hireTenure = $tenure->y . ' years, ' . $tenure->m . ' months';
}
$initials = strtoupper(
    substr($view['first_name'], 0, 1) .
    substr($view['last_name'], 0, 1)
);
?>

<section class="card faculty-profile-card">
<h2>👥 Faculty Profile</h2>
<div class="profile">

<div class="profile-heading">
    <div class="profile-avatar" aria-hidden="true"><?= e($initials) ?></div>
    <div>
        <h3><?= e($fullName) ?></h3>
        <p class="profile-status-line">
            <?= e($view['faculty_id']) ?>
            <span class="badge <?= $view['status'] === 'Active' ? 'badge-active' : 'badge-inactive' ?>"><?= e($view['status']) ?></span>
        </p>
    </div>
</div>

<div class="profile-contact-list">
    <div class="profile-contact-item">
        <span class="profile-contact-icon" aria-hidden="true">▦</span>
        <span><?= e($view['department'] ?: 'Department not assigned') ?> Department</span>
    </div>
    <div class="profile-contact-item">
        <span class="profile-contact-icon" aria-hidden="true">▣</span>
        <span><?= e($view['position'] ?: 'Position not specified') ?></span>
    </div>
    <div class="profile-contact-item">
        <span class="profile-contact-icon" aria-hidden="true">✉</span>
        <span><?= $view['email'] ? '<a href="mailto:' . e($view['email']) . '">' . e($view['email']) . '</a>' : 'Email not provided' ?></span>
    </div>
    <div class="profile-contact-item">
        <span class="profile-contact-icon" aria-hidden="true">☎</span>
        <span><?= $view['contact_number'] ? '<a href="tel:' . e(preg_replace('/[^0-9+]/', '', $view['contact_number'])) . '">' . e($view['contact_number']) . '</a>' : 'Contact number not provided' ?></span>
    </div>
    <div class="profile-contact-item">
        <span class="profile-contact-icon" aria-hidden="true">✦</span>
        <span><?= e($view['specialization'] ?: 'Specialization not specified') ?></span>
    </div>
</div>

<section class="teaching-section">
    <h3>▣ Teaching Information</h3>
    <?php
    $uniqueSubjects = [];
    $academicLoad = 0.0;
    $scheduledClassCount = 0;
    foreach ($teachingAssignments as $assignment) {
        if (!isset($uniqueSubjects[$assignment['code']])) {
            $uniqueSubjects[$assignment['code']] = $assignment;
            $academicLoad += (float)$assignment['units'];
        }
        if ($assignment['day'] || $assignment['start_time'] || $assignment['section_name'] || $assignment['room']) {
            $scheduledClassCount++;
        }
    }
    ?>
    <?php if ($teachingAssignments): ?>
    <div class="detail-row">
        <span>Assigned Subjects</span>
        <strong><?= e(implode(', ', array_map(static function ($subject) {
            return $subject['name'];
        }, array_values($uniqueSubjects)))) ?></strong>
    </div>
    <div class="teaching-list">
        <?php foreach ($teachingAssignments as $assignment): ?>
        <?php
        $scheduleDetails = array_filter([
            $assignment['day'],
            $assignment['start_time'] && $assignment['end_time']
                ? date('g:i A', strtotime($assignment['start_time'])) . ' - ' . date('g:i A', strtotime($assignment['end_time']))
                : null,
            $assignment['section_name'],
            $assignment['room']
        ]);
        ?>
        <div class="teaching-item">
            <div>
                <strong><?= e($assignment['code']) ?> · <?= e($assignment['name']) ?></strong>
                <span><?= $scheduleDetails ? e(implode(' · ', $scheduleDetails)) : 'Schedule not assigned' ?></span>
            </div>
            <span class="teaching-units"><?= e(rtrim(rtrim(number_format((float)$assignment['units'], 1), '0'), '.')) ?> units</span>
        </div>
        <?php endforeach; ?>
    </div>
        <div class="teaching-summary">
            <div>
                <span>Number of Classes</span>
                <strong><?= $scheduledClassCount ?></strong>
            </div>
            <div>
                <span>Academic Load</span>
                <strong><?= e(rtrim(rtrim(number_format($academicLoad, 1), '0'), '.')) ?> units</strong>
            </div>
        </div>
        <?php else: ?>
        <p class="teaching-empty">No subjects or class schedules are currently assigned to this faculty member.</p>
        <?php endif; ?>
</section>

<div class="profile-employment">
        <div class="detail-row">
            <span>Employment Type</span>
            <strong><?= e($view['employment_type'] ?: '—') ?></strong>
        </div>
        <div class="detail-row">
            <span>Date Hired</span>
            <strong><?= $view['date_hired'] ? e(date('M j, Y', strtotime($view['date_hired']))) : '—' ?></strong>
        </div>
        <div class="detail-row">
            <span>Length of Service</span>
            <strong><?= e($hireTenure) ?></strong>
        </div>
</div>

</div>


<div class="form-actions profile-actions">

<a
    href="?edit=<?= $view['id'] ?>"
    class="btn btn-primary"
>
    Edit
</a>


<form
    method="POST"
    onsubmit="return confirm('Delete this faculty record?')"
>

<input
    type="hidden"
    name="action"
    value="delete"
>

<input
    type="hidden"
    name="id"
    value="<?= $view['id'] ?>"
>

<button
    type="submit"
    class="btn btn-danger"
>
    Delete
</button>

</form>

</div>
 
</section>


<?php else: ?>


<section class="card faculty-profile-card">
<h2>👥 Faculty Profile</h2>
<p class="overview-caption">Faculty details and teaching assignments will appear here after you add faculty records.</p>
<h3 class="teaching-section">Teaching Information</h3>
<p class="teaching-empty">No faculty profile is available yet.</p>

<?php if ($departmentOverview): ?>
<h3 class="teaching-section">Department Overview</h3>
<div class="department-list">
    <?php foreach ($departmentOverview as $departmentRow): ?>
    <?php $departmentPercent = $totalFaculty > 0 ? (int)round(((int)$departmentRow['faculty_count'] / $totalFaculty) * 100) : 0; ?>
    <div class="department-row">
        <div class="department-row-header">
            <strong><?= e($departmentRow['department']) ?></strong>
            <span><?= (int)$departmentRow['active_count'] ?> active / <?= (int)$departmentRow['faculty_count'] ?> total</span>
        </div>
        <div class="department-meter" role="img" aria-label="<?= e($departmentRow['department']) ?>: <?= $departmentPercent ?> percent of faculty">
            <span style="width:<?= $departmentPercent ?>%"></span>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
</section>

<?php endif; ?>

</aside>

</div>

</main>

</body>
</html>