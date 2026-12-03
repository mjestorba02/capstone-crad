<?php
session_start();

require_once 'db.php';

if (function_exists('requireLogin')) {
    requireLogin();
} elseif (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Students only see their own payments (every query on this page is scoped).
if (!can('payments.view')) {
    crad_scope_table('payments', 'student_id = ?', [crad_current_student_id() ?: '__none__']);
}

$paymentTypes = [
    'Tuition Fee',
    'Miscellaneous',
    'Laboratory Fee',
    'Registration Fee',
    'Other'
];

$message = '';
$error = '';
$edit = null;


/*
|--------------------------------------------------------------------------
| SAVE / DELETE PAYMENT
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        $action = $_POST['action'] ?? '';

        /*
        |--------------------------------------------------------------------------
        | SAVE PAYMENT
        |--------------------------------------------------------------------------
        */

        if ($action === 'save') {

            $id = (int)($_POST['id'] ?? 0);

            $paymentDate =
                ($_POST['payment_date'] ?? '')
                ?: date('Y-m-d');

            $studentName =
                trim($_POST['student_name'] ?? '');

            $studentId =
                trim($_POST['student_id'] ?? '');

            $paymentType =
                trim($_POST['payment_type'] ?? 'Other');

            $amount =
                (float)($_POST['amount'] ?? 0);

            $referenceNo =
                trim($_POST['reference_no'] ?? '');

            $status =
                trim($_POST['status'] ?? 'Paid');

            if (
                !in_array($paymentType, $paymentTypes, true) ||
                !in_array($status, ['Paid', 'Pending', 'Failed'], true)
            ) {
                throw new Exception('Choose a valid payment type and status.');
            }

            if (
                $studentName === '' ||
                $studentId === '' ||
                !is_numeric($_POST['amount'] ?? null) ||
                $amount <= 0
            ) {

                throw new Exception(
                    'Student name, Student ID and valid amount are required.'
                );
            }

            if (
                !preg_match('/^\d{4}-\d{2}-\d{2}$/', $paymentDate) ||
                !checkdate((int)substr($paymentDate, 5, 2), (int)substr($paymentDate, 8, 2), (int)substr($paymentDate, 0, 4))
            ) {
                throw new Exception('Enter a valid payment date.');
            }


            /*
            |--------------------------------------------------------------------------
            | UPDATE
            |--------------------------------------------------------------------------
            */

            if ($id > 0) {

                $stmt = $pdo->prepare("
                    UPDATE payments SET

                        payment_date = ?,
                        student_name = ?,
                        student_id = ?,
                        payment_type = ?,
                        amount = ?,
                        reference_no = ?,
                        status = ?

                    WHERE id = ?
                ");

                $stmt->execute([

                    $paymentDate,
                    $studentName,
                    $studentId,
                    $paymentType,
                    $amount,
                    $referenceNo ?: null,
                    $status,
                    $id

                ]);

                $message =
                    'Payment updated successfully.';

            }

            /*
            |--------------------------------------------------------------------------
            | INSERT
            |--------------------------------------------------------------------------
            */

            else {

                $stmt = $pdo->prepare("
                    INSERT INTO payments
                    (
                        payment_date,
                        student_name,
                        student_id,
                        payment_type,
                        amount,
                        reference_no,
                        status
                    )

                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([

                    $paymentDate,
                    $studentName,
                    $studentId,
                    $paymentType,
                    $amount,
                    $referenceNo ?: null,
                    $status

                ]);

                $message =
                    'Payment recorded successfully.';
            }
        }


        /*
        |--------------------------------------------------------------------------
        | DELETE
        |--------------------------------------------------------------------------
        */

        if ($action === 'delete') {

            $id =
                (int)($_POST['id'] ?? 0);

            if ($id <= 0) {
                throw new Exception('Select a payment record to delete.');
            }

            $stmt = $pdo->prepare(
                "DELETE FROM payments WHERE id = ?"
            );

            $stmt->execute([$id]);

            $message = $stmt->rowCount() > 0
                ? 'Payment deleted successfully.'
                : 'The payment record was not found.';
        }

    } catch (Throwable $ex) {

        if ((int)$ex->getCode() === 23000) {

            $error =
                'Reference number already exists.';

        } else {

            $error =
                $ex->getMessage();
        }
    }
}


/*
|--------------------------------------------------------------------------
| EDIT PAYMENT
|--------------------------------------------------------------------------
*/

if (isset($_GET['edit'])) {

    $id =
        (int)$_GET['edit'];

    $stmt = $pdo->prepare(
        "SELECT * FROM payments WHERE id = ?"
    );

    $stmt->execute([$id]);

    $edit =
        $stmt->fetch(PDO::FETCH_ASSOC);
}


/*
|--------------------------------------------------------------------------
| SEARCH / FILTER
|--------------------------------------------------------------------------
*/

$q =
    trim($_GET['q'] ?? '');

$studentFilter =
    trim($_GET['student'] ?? '');

$typeFilter =
    $_GET['type'] ?? '';

$statusFilter =
    $_GET['status'] ?? '';

$startDate =
    trim($_GET['start_date'] ?? '');

$endDate =
    trim($_GET['end_date'] ?? '');

$where = [];
$params = [];

foreach (['start_date' => $startDate, 'end_date' => $endDate] as $field => $date) {
    if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $error = 'Enter dates using the YYYY-MM-DD format.';
        break;
    }
}

if (
    $error === '' &&
    (($startDate !== '' && !checkdate((int)substr($startDate, 5, 2), (int)substr($startDate, 8, 2), (int)substr($startDate, 0, 4))) ||
    ($endDate !== '' && !checkdate((int)substr($endDate, 5, 2), (int)substr($endDate, 8, 2), (int)substr($endDate, 0, 4))))
) {
    $error = 'Enter a valid start and end date.';
}

if ($error === '' && $startDate !== '' && $endDate !== '' && $startDate > $endDate) {
    $error = 'The start date must be on or before the end date.';
}

if ($q !== '') {

    $where[] = "
        (
            student_name LIKE ?
            OR student_id LIKE ?
            OR reference_no LIKE ?
        )
    ";

    $params[] = "%{$q}%";
    $params[] = "%{$q}%";
    $params[] = "%{$q}%";
}

if ($studentFilter !== '') {
    $where[] = "student_id = ?";
    $params[] = $studentFilter;
}


if ($typeFilter !== '') {

    $where[] =
        "payment_type = ?";

    $params[] =
        $typeFilter;
}


if ($statusFilter !== '') {

    $where[] =
        "status = ?";

    $params[] =
        $statusFilter;
}

if ($error === '' && $startDate !== '') {
    $where[] = "payment_date >= ?";
    $params[] = $startDate;
}

if ($error === '' && $endDate !== '') {
    $where[] = "payment_date <= ?";
    $params[] = $endDate;
}

$filterSql = '';

if (!empty($where)) {
    $filterSql = " WHERE " . implode(" AND ", $where);
}

$stmt = $pdo->prepare("SELECT COUNT(*) FROM payments" . $filterSql);
$stmt->execute($params);
$paymentCount = (int)$stmt->fetchColumn();
$perPage = 10;
$totalPages = max(1, (int)ceil($paymentCount / $perPage));
$page = min(max(1, (int)($_GET['page'] ?? 1)), $totalPages);
$offset = ($page - 1) * $perPage;

$sql = "SELECT * FROM payments" . $filterSql .
    " ORDER BY payment_date DESC, id DESC LIMIT {$perPage} OFFSET {$offset}";

$stmt = $pdo->prepare($sql);

$stmt->execute($params);

$payments =
    $stmt->fetchAll(PDO::FETCH_ASSOC);

$students = $pdo->query("
    SELECT student_id, MAX(student_name) AS student_name
    FROM payments
    GROUP BY student_id
    ORDER BY student_name, student_id
")->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET['export']) && $_GET['export'] === 'csv' && $error === '') {
    $exportStmt = $pdo->prepare(
        "SELECT payment_date, student_name, student_id, payment_type, amount, reference_no, status
         FROM payments" . $filterSql . " ORDER BY payment_date DESC, id DESC"
    );
    $exportStmt->execute($params);
    $exportRows = $exportStmt->fetchAll(PDO::FETCH_ASSOC);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="payment-history.csv"');
    $output = fopen('php://output', 'w');
    if ($output === false) {
        throw new RuntimeException('Unable to create the payment export.');
    }
    fputcsv($output, ['Date', 'Student Name', 'Student ID', 'Payment Type', 'Amount', 'Reference No.', 'Status']);
    foreach ($exportRows as $exportRow) {
        fputcsv($output, array_values($exportRow));
    }
    fclose($output);
    exit;
}

/*
|--------------------------------------------------------------------------
| PAYMENT SUMMARY
|--------------------------------------------------------------------------
*/

$summaryWhere = ["status = ?"];
$summaryParams = ['Paid'];
if ($startDate !== '' && $error === '') {
    $summaryWhere[] = "payment_date >= ?";
    $summaryParams[] = $startDate;
}
if ($endDate !== '' && $error === '') {
    $summaryWhere[] = "payment_date <= ?";
    $summaryParams[] = $endDate;
}
$summaryStmt = $pdo->prepare(
    "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE " . implode(' AND ', $summaryWhere)
);
$summaryStmt->execute($summaryParams);
$totalPayments = (float)$summaryStmt->fetchColumn();

$countByStatus = [];
$statusStmt = $pdo->prepare(
    "SELECT status, COUNT(*) AS status_count
     FROM payments" .
    ($startDate !== '' && $error === '' ? " WHERE payment_date >= ?" : "") .
    ($endDate !== '' && $error === '' ? ($startDate !== '' ? " AND " : " WHERE ") . "payment_date <= ?" : "") .
    " GROUP BY status"
);
$statusParams = [];
if ($startDate !== '' && $error === '') {
    $statusParams[] = $startDate;
}
if ($endDate !== '' && $error === '') {
    $statusParams[] = $endDate;
}
$statusStmt->execute($statusParams);
foreach ($statusStmt->fetchAll(PDO::FETCH_ASSOC) as $statusRow) {
    $countByStatus[$statusRow['status']] = (int)$statusRow['status_count'];
}
$paidCount = $countByStatus['Paid'] ?? 0;
$pendingCount = $countByStatus['Pending'] ?? 0;
$failedCount = $countByStatus['Failed'] ?? 0;
$statusTotal = array_sum($countByStatus);
$averagePaidPayment = $paidCount > 0 ? $totalPayments / $paidCount : 0;
$statusColors = [
    'Paid' => '#10b981',
    'Pending' => '#f59e0b',
    'Failed' => '#ef4444'
];
$statusChartRows = [];
foreach ($statusColors as $statusLabel => $statusColor) {
    $statusChartRows[] = [
        'label' => $statusLabel,
        'count' => $countByStatus[$statusLabel] ?? 0,
        'color' => $statusColor
    ];
}
foreach ($countByStatus as $statusLabel => $statusCount) {
    if (!isset($statusColors[$statusLabel])) {
        $statusChartRows[] = [
            'label' => $statusLabel,
            'count' => $statusCount,
            'color' => '#64748b'
        ];
    }
}
$statusDonutStops = [];
$statusDonutOffset = 0;
if ($statusTotal > 0) {
    foreach ($statusChartRows as $statusChartRow) {
        if ($statusChartRow['count'] <= 0) {
            continue;
        }
        $statusStart = ($statusDonutOffset / $statusTotal) * 100;
        $statusDonutOffset += $statusChartRow['count'];
        $statusEnd = ($statusDonutOffset / $statusTotal) * 100;
        $statusDonutStops[] = $statusChartRow['color'] . ' ' .
            number_format($statusStart, 2, '.', '') . '% ' .
            number_format($statusEnd, 2, '.', '') . '%';
    }
}
$statusDonutStyle = $statusDonutStops
    ? 'background:conic-gradient(' . implode(', ', $statusDonutStops) . ')'
    : '';

$chartStart = new DateTimeImmutable('first day of this month');
$chartStart = $chartStart->modify('-5 months');
$chartStartDate = $chartStart->format('Y-m-d');
$chartEndDate = date('Y-m-d');
$monthlyRangeStart = $error === '' && $startDate !== '' && $startDate > $chartStartDate
    ? $startDate
    : $chartStartDate;
$monthlyRangeEnd = $error === '' && $endDate !== '' && $endDate < $chartEndDate
    ? $endDate
    : $chartEndDate;
$monthlyPayments = [];
for ($monthOffset = 0; $monthOffset < 6; $monthOffset++) {
    $chartMonth = $chartStart->modify('+' . $monthOffset . ' months');
    $monthKey = $chartMonth->format('Y-m');
    $monthlyPayments[$monthKey] = [
        'label' => $chartMonth->format('M'),
        'amount' => 0.0
    ];
}
$monthlyStmt = $pdo->prepare("
    SELECT DATE_FORMAT(payment_date, '%Y-%m') AS month_key, SUM(amount) AS paid_total
    FROM payments
    WHERE status = 'Paid' AND payment_date >= ? AND payment_date <= ?
    GROUP BY DATE_FORMAT(payment_date, '%Y-%m')
");
$monthlyStmt->execute([$monthlyRangeStart, $monthlyRangeEnd]);
foreach ($monthlyStmt->fetchAll(PDO::FETCH_ASSOC) as $monthRow) {
    if (isset($monthlyPayments[$monthRow['month_key']])) {
        $monthlyPayments[$monthRow['month_key']]['amount'] = (float)$monthRow['paid_total'];
    }
}
$maxMonthlyPaid = max(
    0.0,
    ...array_column($monthlyPayments, 'amount')
);
$monthlyChartPoints = [];
$monthlyPointCount = count($monthlyPayments);
$monthlyChartMax = $maxMonthlyPaid > 0 ? $maxMonthlyPaid : 1;
$monthlyChartStep = $monthlyPointCount > 1 ? 510 / ($monthlyPointCount - 1) : 0;
foreach (array_values($monthlyPayments) as $index => $monthlyPayment) {
    $monthlyChartPoints[] = [
        'x' => 75 + ($index * $monthlyChartStep),
        'y' => 190 - (($monthlyPayment['amount'] / $monthlyChartMax) * 155),
        'label' => $monthlyPayment['label'],
        'amount' => $monthlyPayment['amount']
    ];
}
$monthlyLinePath = implode(' ', array_map(
    static fn($point, $index) => ($index === 0 ? 'M' : 'L') .
        number_format($point['x'], 2, '.', '') . ',' .
        number_format($point['y'], 2, '.', ''),
    $monthlyChartPoints,
    array_keys($monthlyChartPoints)
));
$monthlyAreaPath = $monthlyLinePath !== ''
    ? $monthlyLinePath . ' L585,200 L75,200 Z'
    : '';

$typeChartWhere = ["status = ?"];
$typeChartParams = ['Paid'];
if ($startDate !== '' && $error === '') {
    $typeChartWhere[] = "payment_date >= ?";
    $typeChartParams[] = $startDate;
}
if ($endDate !== '' && $error === '') {
    $typeChartWhere[] = "payment_date <= ?";
    $typeChartParams[] = $endDate;
}
$typeChartStmt = $pdo->prepare("
    SELECT payment_type, COUNT(*) AS payment_count, SUM(amount) AS paid_total
    FROM payments
    WHERE " . implode(' AND ', $typeChartWhere) . "
    GROUP BY payment_type
    ORDER BY paid_total DESC, payment_type
");
$typeChartStmt->execute($typeChartParams);
$paymentTypeStats = $typeChartStmt->fetchAll(PDO::FETCH_ASSOC);
$maxPaymentTypeTotal = max([
    0.0,
    ...array_map(static function ($row) {
        return (float)$row['paid_total'];
    }, $paymentTypeStats)
]);

$recentPayments = $pdo->query("
    SELECT payment_date, student_name, student_id, payment_type, amount, status
    FROM payments
    ORDER BY payment_date DESC, id DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| STUDENT LEDGER
|--------------------------------------------------------------------------
*/

$ledgerStudent =
    trim($_GET['student_id'] ?? '');

$ledger = [];

if ($ledgerStudent !== '') {

    $statementStmt = $pdo->prepare("
        SELECT
            ast.id,
            u.full_name AS student_name,
            ast.transaction_date AS payment_date,
            ast.description AS payment_type,
            ast.reference_number AS reference_no,
            ast.amount,
            ast.status,
            ast.transaction_type,
            'statement' AS source
        FROM account_statements ast
        INNER JOIN users u ON u.id = ast.user_id
        WHERE u.student_id = ?
    ");
    $statementStmt->execute([$ledgerStudent]);
    $statementRows = $statementStmt->fetchAll(PDO::FETCH_ASSOC);

    $paymentStmt = $pdo->prepare("
        SELECT
            id,
            student_name,
            payment_date,
            payment_type,
            reference_no,
            amount,
            status,
            'Payment' AS transaction_type,
            'payment' AS source
        FROM payments
        WHERE student_id = ?
    ");
    $paymentStmt->execute([$ledgerStudent]);
    $paymentRows = $paymentStmt->fetchAll(PDO::FETCH_ASSOC);

    $ledger = array_merge($statementRows, $paymentRows);
    usort($ledger, static function ($first, $second) {
        $dateOrder = strcmp((string)$first['payment_date'], (string)$second['payment_date']);
        if ($dateOrder !== 0) {
            return $dateOrder;
        }
        return ((int)$first['id']) <=> ((int)$second['id']);
    });
}

$ledgerTotal = 0.0;
$ledgerCharges = 0.0;
$ledgerBalance = 0.0;
foreach ($ledger as &$ledgerItem) {
    $ledgerItem['debit'] = 0.0;
    $ledgerItem['credit'] = 0.0;
    $isPosted = in_array($ledgerItem['status'], ['Paid', 'Posted'], true);

    if ($isPosted && in_array($ledgerItem['transaction_type'], ['Charge', 'Refund', 'Adjustment'], true)) {
        $ledgerItem['debit'] = (float)$ledgerItem['amount'];
        $ledgerCharges += $ledgerItem['debit'];
        $ledgerBalance += $ledgerItem['debit'];
    } elseif ($isPosted && in_array($ledgerItem['transaction_type'], ['Payment', 'Scholarship'], true)) {
        $ledgerItem['credit'] = (float)$ledgerItem['amount'];
        $ledgerTotal += $ledgerItem['credit'];
        $ledgerBalance -= $ledgerItem['credit'];
    } elseif ($ledgerItem['source'] === 'payment' && $ledgerItem['status'] === 'Paid') {
        $ledgerItem['credit'] = (float)$ledgerItem['amount'];
        $ledgerTotal += $ledgerItem['credit'];
        $ledgerBalance -= $ledgerItem['credit'];
    } else {
        $ledgerItem['debit'] = 0.0;
        $ledgerItem['credit'] = 0.0;
    }
    $ledgerItem['balance'] = $ledgerBalance;
}
unset($ledgerItem);

$filterParams = [
    'q' => $q,
    'student' => $studentFilter,
    'type' => $typeFilter,
    'status' => $statusFilter,
    'start_date' => $startDate,
    'end_date' => $endDate
];

$reportParams = array_merge($filterParams, ['report' => 1]);
$exportParams = array_merge($filterParams, ['export' => 'csv']);
$reportTitles = [
    'Payment History Report',
    'Collection Summary Report',
    'Payment Status Report'
];
$requestedReportTitle = is_string($_GET['report_title'] ?? null)
    ? $_GET['report_title']
    : '';
$reportTitle = in_array($requestedReportTitle, $reportTitles, true)
    ? $requestedReportTitle
    : 'Payment History Report';
$paymentManagementUrl = basename((string)($_SERVER['PHP_SELF'] ?? 'payment_Management.php'));

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Payment Management | CRAD</title>
<link rel="stylesheet" href="assets/style.css">

<style>

* {
    box-sizing: border-box;
}

body {

    margin: 0;

    background: #f3f7fc;

    color: #172033;

    font-family:
        "Segoe UI",
        Arial,
        sans-serif;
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

    justify-content: space-between;

    align-items: center;

    margin-bottom: 22px;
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


/* LAYOUT */

.content-layout {

    display: grid;

    grid-template-columns:
        minmax(0, 1fr)
        minmax(290px, 340px);

    align-items: start;
    gap: 20px;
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

.charts-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.65fr) minmax(280px, 1fr);
    gap: 18px;
    margin-bottom: 18px;
}

.charts-grid .card {
    margin-bottom: 0;
}

.chart-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 12px;
}

.chart-header h2 {
    margin-bottom: 4px;
}

.chart-caption,
.chart-note {
    color: #64748b;
    font-size: 12px;
    line-height: 1.45;
}

.chart-caption {
    margin: 0;
}

.chart-note {
    margin: 9px 0 0;
}

.chart-total {
    color: #1d4ed8;
    font-size: 14px;
    font-weight: 700;
    white-space: nowrap;
}

.chart-svg {
    display: block;
    width: 100%;
    height: auto;
    overflow: visible;
}

.chart-svg text {
    fill: #64748b;
    font-family: "Segoe UI", Arial, sans-serif;
    font-size: 11px;
}

.chart-gridline {
    stroke: #e8eef5;
    stroke-width: 1;
}

.status-donut-layout {
    display: grid;
    grid-template-columns: minmax(125px, .9fr) minmax(140px, 1.1fr);
    align-items: center;
    gap: 15px;
    min-height: 190px;
    padding: 5px 4px;
}

.status-donut {
    display: grid;
    width: min(100%, 170px);
    aspect-ratio: 1;
    margin: auto;
    place-items: center;
    border-radius: 50%;
    background: #e9eef5;
    position: relative;
}

.status-donut::before {
    content: "";
    position: absolute;
    inset: 22%;
    border-radius: 50%;
    background: #fff;
}

.status-donut-center {
    position: relative;
    z-index: 1;
    display: grid;
    text-align: center;
}

.status-donut-center strong {
    color: #1e293b;
    font-size: 22px;
}

.status-donut-center small {
    color: #64748b;
    font-size: 10px;
}

.status-legend {
    display: grid;
    gap: 12px;
}

.status-legend-row {
    display: grid;
    grid-template-columns: 10px minmax(0, 1fr) auto auto;
    align-items: center;
    gap: 7px;
    color: #475569;
    font-size: 11px;
}

.status-chart-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
}

.status-legend-row strong {
    color: #334155;
}

.status-legend-row small {
    min-width: 38px;
    color: #64748b;
    text-align: right;
}

.chart-empty {
    display: grid;
    min-height: 180px;
    place-items: center;
    padding: 20px;
    border: 1px dashed #dbe5f1;
    border-radius: 9px;
    color: #64748b;
    font-size: 13px;
    text-align: center;
}

.type-chart-card {
    grid-column: 1 / -1;
}

.type-chart {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 15px 24px;
    margin-top: 17px;
}

.type-chart-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: 7px 12px;
}

.type-chart-heading {
    display: flex;
    min-width: 0;
    justify-content: space-between;
    gap: 10px;
    color: #475569;
    font-size: 12px;
}

.type-chart-heading strong {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.type-chart-heading span {
    flex: 0 0 auto;
    color: #718096;
}

.type-chart-track {
    height: 8px;
    overflow: hidden;
    border-radius: 99px;
    background: #eef2f7;
}

.type-chart-fill {
    display: block;
    height: 100%;
    min-width: 2px;
    border-radius: inherit;
    background: linear-gradient(90deg, #60a5fa, #2563eb);
}

.type-chart-amount {
    grid-column: 2;
    grid-row: 1 / span 2;
    color: #1e3a8a;
    font-size: 12px;
    white-space: nowrap;
}

.recent-activity {
    display: grid;
    gap: 0;
}

.recent-activity-item {
    display: grid;
    grid-template-columns: 34px minmax(0, 1fr);
    align-items: center;
    gap: 10px;
    padding: 11px 0;
    border-bottom: 1px solid #e8eef5;
}

.recent-activity-item:last-child {
    border-bottom: 0;
    padding-bottom: 0;
}

.activity-icon {
    display: grid;
    width: 34px;
    height: 34px;
    place-items: center;
    border-radius: 50%;
    background: #e8f7ef;
    color: #15945a;
    font-weight: 800;
}

.activity-icon.pending {
    background: #fff4df;
    color: #c37a0a;
}

.activity-icon.failed {
    background: #fff0f1;
    color: #dc4652;
}

.recent-activity-item strong,
.recent-activity-item span,
.recent-activity-item small {
    display: block;
}

.recent-activity-item strong {
    overflow: hidden;
    color: #26384d;
    font-size: 12px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.recent-activity-item span,
.recent-activity-item small {
    margin-top: 3px;
    color: #64748b;
    font-size: 11px;
}

.recent-activity-item small {
    color: #8a98a9;
}

.ledger-summary {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
}

.ledger-summary > div {
    min-width: 120px;
}

.ledger-summary .ledger-balance {
    color: #1d4ed8;
}

.ledger-summary .ledger-due {
    color: #dc2626;
}

.empty-activity {
    padding: 10px 0 2px;
    color: #64748b;
    font-size: 12px;
}


/* TOOLBAR */

.toolbar {

    display: flex;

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

    min-width: 200px;
}

.toolbar select {

    width: 165px;
}

.toolbar input[type="date"] {
    min-width: 145px;
}

.toolbar input:focus,
.toolbar select:focus,
.quick-actions select:focus,
.form-group input:focus,
.form-group select:focus {
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, .12);
    outline: none;
}

.toolbar .btn {
    min-height: 40px;
}

.quick-actions {
    display: grid;
    gap: 10px;
    padding: 14px;
    border: 1px solid #e2e8f0;
    border-radius: 9px;
    background: #f8fafc;
}

.quick-actions .btn {
    justify-content: flex-start;
    min-height: 42px;
    width: 100%;
    padding: 10px 12px;
    border: 1px solid #dbe5f1;
    background: #fff;
    color: #334155;
    text-align: left;
    white-space: normal;
    line-height: 1.35;
    transition: background-color .15s ease, border-color .15s ease, transform .15s ease;
}

.quick-actions .btn:hover {
    border-color: #93b4e8;
    background: #eff6ff;
    transform: translateY(-1px);
}

.quick-actions .btn:focus-visible {
    outline: 3px solid rgba(37, 99, 235, .25);
    outline-offset: 2px;
}

.quick-actions .ledger-submit {
    border-color: #2563eb;
    background: #2563eb;
    color: #fff;
    font-weight: 700;
}

.quick-actions .ledger-submit:hover {
    border-color: #1d4ed8;
    background: #1d4ed8;
}

.quick-actions .report-action {
    border-color: #c7d7f4;
    background: #edf4ff;
    color: #1e40af;
}

.quick-actions .export-action {
    border-color: #b9e2d0;
    background: #effaf4;
    color: #166534;
}

.quick-actions .reset-action {
    border-color: #e2e8f0;
    background: #fff;
    color: #475569;
}

.quick-actions form {
    display: grid;
    gap: 8px;
    min-width: 0;
}

.quick-actions select {
    width: 100%;
    min-height: 40px;
    border: 1px solid #d4deeb;
    border-radius: 7px;
    padding: 0 11px;
    background: white;
    color: #334155;
    font-size: 13px;
    cursor: pointer;
}

.quick-actions select:focus {
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, .12);
    outline: none;
}

.visually-hidden {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
}

.ledger-summary {
    display: flex;
    flex-wrap: wrap;
    gap: 18px;
    padding: 12px 14px;
    margin-bottom: 14px;
    background: #eff6ff;
    border: 1px solid #bfdbfe;
    border-radius: 8px;
}

.ledger-summary span {
    display: block;
    color: #64748b;
    font-size: 11px;
}

.ledger-summary strong {
    display: block;
    margin-top: 3px;
}

.pagination {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 6px;
    margin-top: 14px;
}

.pagination .disabled {
    pointer-events: none;
    opacity: .5;
}

.report-heading {
    display: none;
}

@media print {
    .sidebar,
    .page-header .btn,
    .toolbar,
    aside,
    .pagination,
    .table-actions,
    .alert {
        display: none !important;
    }

    .report-heading {
        display: block;
    }

    .main-content {
        margin: 0;
        padding: 0;
    }

    .content-layout {
        display: block;
    }

    .card {
        border: 0;
        padding: 0;
    }
}


/* TABLE */

.table-wrapper {

    overflow-x: auto;
}

.data-table {

    width: 100%;

    border-collapse: collapse;

    min-width: 900px;
}

.data-table th {

    background: #eef5fc;

    color: #42536b;

    font-size: 12px;

    text-align: left;

    padding: 11px;

    border-bottom: 1px solid #dbe5f1;
    white-space: nowrap;
}

.data-table td {

    padding: 11px;

    font-size: 13px;

    border-bottom: 1px solid #e8eef5;
    vertical-align: middle;
}

.data-table tr:hover {

    background: #f8fbff;
}


/* STATUS */

.badge {

    display: inline-block;

    padding: 5px 9px;

    border-radius: 999px;

    font-size: 11px;

    font-weight: 700;
}

.badge-paid {

    background: #dcfce7;

    color: #15803d;
}

.badge-pending {

    background: #fef3c7;

    color: #a16207;
}

.badge-failed {

    background: #fee2e2;

    color: #b91c1c;
}


/* SUMMARY */

.total-box {

    background: #eff6ff;

    border: 1px solid #bfdbfe;

    border-radius: 8px;

    padding: 16px;
}

.total-box small {

    color: #64748b;
}

.total-box strong {

    display: block;

    font-size: 25px;

    margin-top: 4px;
}


.summary-grid {

    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 10px;

    margin-top: 12px;
}

.summary-box {

    background: #f8fbff;

    border: 1px solid #dbe5f1;

    border-radius: 8px;

    padding: 13px;
}

.summary-box small {

    color: #64748b;
}

.summary-box strong {

    display: block;

    font-size: 20px;

    margin-top: 3px;
}

.summary-footnote {
    margin: 12px 0 0;
    padding-top: 11px;
    border-top: 1px solid #e8eef5;
    color: #64748b;
    font-size: 12px;
    line-height: 1.5;
}


/* FORM */

.form-group {

    margin-bottom: 11px;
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

    height: 40px;

    border: 1px solid #d4deeb;

    border-radius: 7px;

    padding: 0 11px;

    outline: none;
}

.form-group input:focus,
.form-group select:focus {

    border-color: #2563eb;

    box-shadow:
        0 0 0 2px
        rgba(37,99,235,.10);
}

.form-actions {

    display: flex;

    gap: 8px;

    margin-top: 12px;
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

@media (max-width: 1100px) {

    .content-layout {

        grid-template-columns: minmax(0, 1fr);
    }

    .charts-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (max-width: 700px) {

    .main-content {

        width: 100%;
        margin-left: 0 !important;
        padding: 70px 14px 20px;
    }

    .page-header {

        flex-direction: column;

        align-items: flex-start;

        gap: 12px;
    }

    .page-header > .btn {
        width: 100%;
    }

    .mobile-menu-toggle {
        position: fixed;
        z-index: 1100;
        top: 12px;
        left: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 42px;
        min-height: 42px;
        border: 1px solid #dbe5f1;
        border-radius: 10px;
        background: #fff;
        color: #172033;
        box-shadow: 0 4px 14px rgba(25, 57, 99, .12);
        font-size: 18px;
        cursor: pointer;
    }

    .charts-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 12px;
    }

    .type-chart-card {
        grid-column: auto;
    }

    .type-chart {
        grid-template-columns: minmax(0, 1fr);
    }

    .chart-header {
        flex-wrap: wrap;
    }

    .summary-grid {

        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .ledger-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .card {
        padding: 15px;
    }

    .toolbar > * {
        width: 100%;
        min-width: 0;
    }

    .toolbar .search {
        flex: 1 1 100%;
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

@media print {
    .sidebar,
    .mobile-menu-toggle,
    .page-header .btn,
    .charts-grid,
    .toolbar,
    aside,
    .pagination,
    .table-actions,
    .alert {
        display: none !important;
    }

    .main-content {
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    .content-layout {
        display: block;
    }

    .card {
        border: 0;
        padding: 0;
        box-shadow: none;
    }
}

</style>

</head>
<link rel="icon" type="image/png" href="logo.png">
<body class="sidebar-hidden">

<?php include 'includes/sidebar.php'; ?>

<button class="mobile-menu-toggle" type="button" aria-label="Toggle navigation" aria-controls="sidebar" aria-expanded="false">
    ☰
</button>


<main class="main-content">


<div class="page-header">

<div>

<h1>
    Payment Management
</h1>

<p>
    Record, monitor and manage
    student payments and account ledgers.
</p>

</div>

<a
    href="<?= e($paymentManagementUrl) ?>?add=1"
    class="btn btn-primary"
>
    ＋ Record Payment
</a>

</div>

<?php if (isset($_GET['report']) && $_GET['report'] === '1'): ?>
<h2 class="report-heading"><?= e($reportTitle) ?></h2>
<?php endif; ?>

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

<section class="charts-grid" aria-label="Payment analytics">
    <div class="card">
        <div class="chart-header">
            <div>
                <h2>Payment Collections</h2>
                <p class="chart-caption">Paid amounts by month for the last six months</p>
            </div>
            <span class="chart-total">₱ <?= number_format($maxMonthlyPaid, 2) ?> peak month</span>
        </div>
        <?php if ($maxMonthlyPaid > 0): ?>
        <svg class="chart-svg" viewBox="0 0 660 250" role="img" aria-labelledby="monthly-chart-title monthly-chart-description">
            <title id="monthly-chart-title">Monthly payment collection trend</title>
            <desc id="monthly-chart-description">Line chart of paid collection totals for the last six months, from <?= e(reset($monthlyPayments)['label']) ?> through <?= e(end($monthlyPayments)['label']) ?>. The selected date filters are applied.</desc>
            <defs>
                <linearGradient id="collection-area-gradient" x1="0" x2="0" y1="0" y2="1">
                    <stop offset="0%" stop-color="#3b82f6" stop-opacity=".25"></stop>
                    <stop offset="100%" stop-color="#3b82f6" stop-opacity=".015"></stop>
                </linearGradient>
            </defs>
            <?php for ($gridLine = 0; $gridLine <= 4; $gridLine++): ?>
                <?php
                $gridY = 200 - ($gridLine * 45);
                $gridValue = ($maxMonthlyPaid / 4) * $gridLine;
                ?>
                <line class="chart-gridline" x1="58" y1="<?= $gridY ?>" x2="642" y2="<?= $gridY ?>"></line>
                <text x="52" y="<?= $gridY - 5 ?>" text-anchor="end">₱<?= e(number_format($gridValue, 0)) ?></text>
            <?php endfor; ?>
            <path d="<?= e($monthlyAreaPath) ?>" fill="url(#collection-area-gradient)"></path>
            <path d="<?= e($monthlyLinePath) ?>" fill="none" stroke="#2563eb" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"></path>
            <?php foreach ($monthlyChartPoints as $point): ?>
                <circle cx="<?= e(number_format($point['x'], 2, '.', '')) ?>" cy="<?= e(number_format($point['y'], 2, '.', '')) ?>" r="5" fill="#fff" stroke="#2563eb" stroke-width="3">
                    <title><?= e($point['label']) ?>: ₱<?= e(number_format($point['amount'], 2)) ?></title>
                </circle>
                <text x="<?= e(number_format($point['x'], 2, '.', '')) ?>" y="224" text-anchor="middle"><?= e($point['label']) ?></text>
            <?php endforeach; ?>
        </svg>
        <?php else: ?>
        <div class="chart-empty">No paid collections match the selected date range within the last six months.</div>
        <?php endif; ?>
        <p class="chart-note">Monthly collection trend · Paid transactions only · Current date filters applied.</p>
    </div>

    <div class="card">
        <div class="chart-header">
            <div>
                <h2>Payment Status</h2>
                <p class="chart-caption">Transaction counts for the selected date range</p>
            </div>
            <span class="chart-total"><?= number_format($statusTotal) ?> records</span>
        </div>
        <?php if ($statusTotal > 0): ?>
        <div class="status-donut-layout">
            <div class="status-donut" style="<?= e($statusDonutStyle) ?>" role="img" aria-label="Donut chart showing <?= number_format($statusTotal) ?> payment transactions by status">
                <span class="status-donut-center">
                    <strong><?= number_format($statusTotal) ?></strong>
                    <small>payments</small>
                </span>
            </div>
            <div class="status-legend">
                <?php foreach ($statusChartRows as $statusChartRow): ?>
                    <?php $statusPercent = $statusTotal > 0 ? round(($statusChartRow['count'] / $statusTotal) * 100, 1) : 0; ?>
                    <div class="status-legend-row">
                        <span class="status-chart-dot" style="background:<?= e($statusChartRow['color']) ?>"></span>
                        <span class="status-legend-name"><?= e($statusChartRow['label']) ?></span>
                        <strong><?= number_format($statusChartRow['count']) ?></strong>
                        <small><?= e(number_format($statusPercent, 1)) ?>%</small>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <p class="chart-note">Paid <?= $statusTotal > 0 ? (int)round(($paidCount / $statusTotal) * 100) : 0 ?>% of transactions in this period.</p>
        <?php else: ?>
        <div class="chart-empty">No payment transactions match this date range.</div>
        <?php endif; ?>
    </div>

    <div class="card type-chart-card">
        <div class="chart-header">
            <div>
                <h2>Collections by Payment Type</h2>
                <p class="chart-caption">Paid amounts by fee category in this date range</p>
            </div>
            <span class="chart-total">₱ <?= number_format(array_sum(array_map(static function ($row) {
                return (float)$row['paid_total'];
            }, $paymentTypeStats)), 2) ?></span>
        </div>
        <?php if ($paymentTypeStats): ?>
        <div class="type-chart">
            <?php foreach ($paymentTypeStats as $typeStat): ?>
                <?php
                $typeAmount = (float)$typeStat['paid_total'];
                $typePercent = $maxPaymentTypeTotal > 0
                    ? (int)round(($typeAmount / $maxPaymentTypeTotal) * 100)
                    : 0;
                ?>
                <div class="type-chart-row">
                    <div class="type-chart-heading">
                        <strong><?= e($typeStat['payment_type']) ?></strong>
                        <span><?= number_format((int)$typeStat['payment_count']) ?> paid</span>
                    </div>
                    <div class="type-chart-track" aria-label="<?= e($typeStat['payment_type']) ?>: ₱<?= e(number_format($typeAmount, 2)) ?>">
                        <span class="type-chart-fill" style="width:<?= $typePercent ?>%"></span>
                    </div>
                    <strong class="type-chart-amount">₱ <?= number_format($typeAmount, 2) ?></strong>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="chart-note">Pending and failed transactions are excluded from collection amounts.</p>
        <?php else: ?>
        <div class="chart-empty">No paid payment types match this date range.</div>
        <?php endif; ?>
    </div>
</section>


<div class="content-layout">


<section>


<div class="card">


<form method="GET" class="toolbar">


<input
    type="text"
    name="q"
    class="search"
    placeholder="Search student, ID, or reference number..."
    value="<?= e($q) ?>"
>

<select name="student">
    <option value="">All Students</option>
    <?php foreach ($students as $student): ?>
    <option value="<?= e($student['student_id']) ?>"
        <?= $studentFilter === $student['student_id'] ? 'selected' : '' ?>>
        <?= e($student['student_name']) ?> (<?= e($student['student_id']) ?>)
    </option>
    <?php endforeach; ?>
</select>


<select name="type">

<option value="">
    All Payment Types
</option>

<?php foreach ($paymentTypes as $type): ?>

<option
    value="<?= e($type) ?>"
    <?= $typeFilter === $type
        ? 'selected'
        : ''
    ?>
>
    <?= e($type) ?>
</option>

<?php endforeach; ?>

</select>


<select name="status">

<option value="">
    All Status
</option>

<option
    value="Paid"
    <?= $statusFilter === 'Paid'
        ? 'selected'
        : ''
    ?>
>
    Paid
</option>

<option
    value="Pending"
    <?= $statusFilter === 'Pending'
        ? 'selected'
        : ''
    ?>
>
    Pending
</option>

<option
    value="Failed"
    <?= $statusFilter === 'Failed'
        ? 'selected'
        : ''
    ?>
>
    Failed
</option>

</select>

<input
    type="date"
    name="start_date"
    aria-label="Start date"
    value="<?= e($startDate) ?>"
>

<input
    type="date"
    name="end_date"
    aria-label="End date"
    value="<?= e($endDate) ?>"
>


<button
    type="submit"
    class="btn"
>
    Filter
</button>


</form>


<div class="table-wrapper">

<table class="data-table">

<thead>

<tr>

<th>Date</th>

<th>Student Name</th>

<th>Student ID</th>

<th>Payment Type</th>

<th>Amount</th>

<th>Reference No.</th>

<th>Status</th>

<th>Action</th>

</tr>

</thead>


<tbody>


<?php foreach ($payments as $payment): ?>

<tr>


<td>

<?= e(
    date(
        'M d, Y',
        strtotime(
            $payment['payment_date']
        )
    )
) ?>

</td>


<td>

<strong>
    <?= e($payment['student_name']) ?>
</strong>

</td>


<td>

<?= e($payment['student_id']) ?>

</td>


<td>

<?= e($payment['payment_type']) ?>

</td>


<td>

<strong>
    ₱ <?= number_format(
        (float)$payment['amount'],
        2
    ) ?>
</strong>

</td>


<td>

<?= e(
    $payment['reference_no']
    ?: '—'
) ?>

</td>


<td>


<?php

$statusClass =
    strtolower(
        $payment['status']
    );

?>


<span class="badge
<?=
$statusClass === 'paid'
    ? 'badge-paid'
    : (
        $statusClass === 'pending'
            ? 'badge-pending'
            : 'badge-failed'
    )
?>
">

<?= e($payment['status']) ?>

</span>


</td>


<td class="table-actions">


<a
    href="?edit=<?= $payment['id'] ?>"
    class="btn btn-sm"
>
    Edit
</a>


<a
    href="?student_id=<?= urlencode(
        $payment['student_id']
    ) ?>"
    class="btn btn-sm"
>
    Ledger
</a>


<form
    method="POST"
    style="display:inline"
    onsubmit="return confirm('Delete this payment?')"
>

<input
    type="hidden"
    name="action"
    value="delete"
>

<input
    type="hidden"
    name="id"
    value="<?= $payment['id'] ?>"
>

<button
    type="submit"
    class="btn btn-sm btn-danger"
>
    Delete
</button>

</form>


</td>


</tr>

<?php endforeach; ?>


<?php if (empty($payments)): ?>

<tr>

<td
    colspan="8"
    style="
        text-align:center;
        padding:30px;
        color:#64748b;
    "
>

No payment records found.

</td>

</tr>

<?php endif; ?>


</tbody>

</table>

</div>

<div class="pagination">
    <span style="margin-right:auto;color:#64748b;font-size:12px">
        Showing <?= $paymentCount === 0 ? 0 : $offset + 1 ?>
        to <?= min($offset + count($payments), $paymentCount) ?>
        of <?= $paymentCount ?> payments
    </span>
    <?php if ($totalPages > 1): ?>
        <?php
        $pageBaseParams = $filterParams;
        ?>
        <a class="btn btn-sm <?= $page <= 1 ? 'disabled' : '' ?>"
           href="?<?= e(http_build_query(array_merge($pageBaseParams, ['page' => max(1, $page - 1)]))) ?>"
           aria-label="Previous page">‹</a>
        <?php for ($pageNumber = 1; $pageNumber <= $totalPages; $pageNumber++): ?>
        <a class="btn btn-sm <?= $pageNumber === $page ? 'btn-primary' : '' ?>"
           href="?<?= e(http_build_query(array_merge($pageBaseParams, ['page' => $pageNumber]))) ?>"
           aria-current="<?= $pageNumber === $page ? 'page' : 'false' ?>">
            <?= $pageNumber ?>
        </a>
        <?php endfor; ?>
        <a class="btn btn-sm <?= $page >= $totalPages ? 'disabled' : '' ?>"
           href="?<?= e(http_build_query(array_merge($pageBaseParams, ['page' => min($totalPages, $page + 1)]))) ?>"
           aria-label="Next page">›</a>
    <?php endif; ?>
</div>

<p class="summary-footnote">
    <?= number_format($statusTotal) ?> transactions in this date range.
    Average paid transaction: ₱ <?= number_format($averagePaidPayment, 2) ?>.
</p>

</div>


<?php if (!empty($ledger)): ?>


<div class="card">

<h2>
    📒 Student Ledger
</h2>

<p>

<strong>
    <?= e($ledger[0]['student_name'] ?? $ledgerStudent) ?>
</strong>

—

<?= e($ledgerStudent) ?>

</p>

<div class="ledger-summary">
    <div>
        <span>Current Balance</span>
        <strong class="ledger-balance">₱ <?= number_format($ledgerBalance, 2) ?></strong>
    </div>
    <div>
        <span>Total Charges</span>
        <strong>₱ <?= number_format($ledgerCharges, 2) ?></strong>
    </div>
    <div>
        <span>Total Paid</span>
        <strong>₱ <?= number_format($ledgerTotal, 2) ?></strong>
    </div>
    <div>
        <span>Amount Due</span>
        <strong class="ledger-due">₱ <?= number_format(max(0, $ledgerBalance), 2) ?></strong>
    </div>
</div>

<div class="table-wrapper">

<table class="data-table">

<thead>

<tr>

<th>Date</th>

<th>Description</th>

<th>Reference</th>

<th>Debit (Charge)</th>

<th>Credit (Payment)</th>

<th>Balance Due</th>

<th>Status</th>

</tr>

</thead>


<tbody>


<?php foreach ($ledger as $item): ?>

<tr>

<td>
    <?= e($item['payment_date']) ?>
</td>

<td>
    <?= e($item['payment_type']) ?>
</td>

<td>
    <?= e(
        $item['reference_no']
        ?: '—'
    ) ?>
</td>

<td>
    <?= $item['debit'] > 0
        ? '₱ ' . number_format($item['debit'], 2)
        : '—'
    ?>
</td>

<td>
    <?= $item['credit'] > 0
        ? '₱ ' . number_format($item['credit'], 2)
        : '—'
    ?>
</td>

<td>₱ <?= number_format($item['balance'], 2) ?></td>

<td>

<span class="badge
<?= in_array($item['status'], ['Paid', 'Posted'], true)
    ? 'badge-paid'
    : (in_array($item['status'], ['Pending'], true) ? 'badge-pending' : 'badge-failed')
?>
">

<?= e($item['status']) ?>

</span>

</td>

</tr>

<?php endforeach; ?>


</tbody>

</table>

</div>

</div>

<?php endif; ?>


</section>


<aside>


<!-- PAYMENT SUMMARY -->

<div class="card">

<h2>
    💳 Payment Summary
</h2>


<div class="total-box">

<small>
    Total Payments (Selected Period)
</small>

<strong>
    ₱ <?= number_format(
        $totalPayments,
        2
    ) ?>
</strong>

</div>


<div class="summary-grid">


<div class="summary-box">

<small>
    Paid
</small>

<strong>
    <?= $paidCount ?>
</strong>

</div>


<div class="summary-box">

<small>
    Pending
</small>

<strong>
    <?= $pendingCount ?>
</strong>

</div>


<div class="summary-box">

<small>
    Failed
</small>

<strong>
    <?= $failedCount ?>
</strong>

</div>


</div>

</div>


<div class="card">
    <h2>🕒 Recent Activity</h2>
    <?php if ($recentPayments): ?>
    <div class="recent-activity">
        <?php foreach ($recentPayments as $recentPayment): ?>
            <?php
            $activityStatus = strtolower($recentPayment['status']);
            $activityIconClass = in_array($activityStatus, ['pending', 'failed'], true)
                ? ' ' . $activityStatus
                : '';
            ?>
            <div class="recent-activity-item">
                <span class="activity-icon<?= e($activityIconClass) ?>" aria-hidden="true">
                    <?= $activityStatus === 'paid' ? '✓' : ($activityStatus === 'pending' ? '◷' : '×') ?>
                </span>
                <div>
                    <strong><?= e($recentPayment['status']) ?> · <?= e($recentPayment['payment_type']) ?></strong>
                    <span><?= e($recentPayment['student_name']) ?> · ₱ <?= number_format((float)$recentPayment['amount'], 2) ?></span>
                    <small><?= e(date('M j, Y', strtotime($recentPayment['payment_date']))) ?> · <?= e($recentPayment['student_id']) ?></small>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <p class="empty-activity">No payment activity has been recorded yet.</p>
    <?php endif; ?>
</div>


<!-- RECORD PAYMENT -->

<?php if ($edit || isset($_GET['add'])): ?>


<div class="card">

<h2>

💳

<?= $edit
    ? 'Edit Payment'
    : 'Record Payment'
?>

</h2>


<form method="POST">


<input
    type="hidden"
    name="action"
    value="save"
>


<input
    type="hidden"
    name="id"
    value="<?= e(
        $edit['id'] ?? 0
    ) ?>"
>


<div class="form-group">

<label>
    Payment Date
</label>

<input
    type="date"
    name="payment_date"
    value="<?= e(
        $edit['payment_date']
        ?? date('Y-m-d')
    ) ?>"
>

</div>


<div class="form-group">

<label>
    Student Name *
</label>

<input
    type="text"
    name="student_name"
    required
    value="<?= e(
        $edit['student_name']
        ?? ''
    ) ?>"
>

</div>


<div class="form-group">

<label>
    Student ID *
</label>

<input
    type="text"
    name="student_id"
    required
    value="<?= e(
        $edit['student_id']
        ?? ''
    ) ?>"
>

</div>


<div class="form-group">

<label>
    Payment Type
</label>

<select name="payment_type">

<?php foreach ($paymentTypes as $type): ?>

<option
    value="<?= e($type) ?>"
    <?= $type === (
        $edit['payment_type']
        ?? 'Tuition Fee'
    )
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
    Amount (₱) *
</label>

<input
    type="number"
    step="0.01"
    min="0.01"
    name="amount"
    required
    value="<?= e(
        $edit['amount']
        ?? ''
    ) ?>"
>

</div>


<div class="form-group">

<label>
    Reference No.
</label>

<input
    type="text"
    name="reference_no"
    placeholder="REF-2025001"
    value="<?= e(
        $edit['reference_no']
        ?? ''
    ) ?>"
>

</div>


<div class="form-group">

<label>
    Status
</label>

<select name="status">

<option
    value="Paid"
    <?= ($edit['status'] ?? 'Paid') === 'Paid'
        ? 'selected'
        : ''
    ?>
>
    Paid
</option>

<option
    value="Pending"
    <?= ($edit['status'] ?? '') === 'Pending'
        ? 'selected'
        : ''
    ?>
>
    Pending
</option>

<option
    value="Failed"
    <?= ($edit['status'] ?? '') === 'Failed'
        ? 'selected'
        : ''
    ?>
>
    Failed
</option>

</select>

</div>


<div class="form-actions">

<button
    type="submit"
    class="btn btn-primary"
>
    Save Payment
</button>


<a
    href="<?= e($paymentManagementUrl) ?>"
    class="btn"
>
    Cancel
</a>

</div>


</form>

</div>


<?php endif; ?>


<!-- QUICK ACTIONS -->

<div class="card">

<h2>
    ⚡ Quick Actions
</h2>


<div class="quick-actions">
    <form method="GET">
        <label for="ledger-student" class="visually-hidden">Select student for ledger</label>
        <select id="ledger-student" name="student_id" required>
            <option value="">Select Student Ledger</option>
            <?php foreach ($students as $student): ?>
            <option value="<?= e($student['student_id']) ?>"
                <?= $ledgerStudent === $student['student_id'] ? 'selected' : '' ?>>
                <?= e($student['student_name']) ?> (<?= e($student['student_id']) ?>)
            </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn ledger-submit">📖 View Student Ledger</button>
    </form>
    <a href="<?= e($paymentManagementUrl) ?>?<?= e(http_build_query($reportParams)) ?>" class="btn report-action">📄 Generate Report</a>
    <?= crad_export_buttons('payments', $filterParams, 'Export report') ?>
    <a href="<?= e($paymentManagementUrl) ?>" class="btn reset-action">↻ Reset Filters</a>
</div>


</div>


</aside>


</div>


</main>

<script src="assets/app.js" defer></script>
<script>
    (function () {
        function syncSidebarForViewport() {
            document.body.classList.toggle('sidebar-hidden', window.innerWidth <= 700);
            const menuButton = document.querySelector('.mobile-menu-toggle');
            if (menuButton) {
                menuButton.setAttribute('aria-expanded', String(!document.body.classList.contains('sidebar-hidden')));
            }
        }

        const menuButton = document.querySelector('.mobile-menu-toggle');
        if (menuButton) {
            menuButton.addEventListener('click', function () {
                document.body.classList.toggle('sidebar-hidden');
                menuButton.setAttribute('aria-expanded', String(!document.body.classList.contains('sidebar-hidden')));
            });
        }

        syncSidebarForViewport();
        window.addEventListener('resize', syncSidebarForViewport);
    })();
</script>

<?php if (isset($_GET['report']) && $_GET['report'] === '1'): ?>
<script>
    window.addEventListener('load', function () {
        window.print();
    });
</script>
<?php endif; ?>

</body>

</html>