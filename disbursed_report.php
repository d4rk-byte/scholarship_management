<?php $page='disbursed';
include("php/dbconnect.php");
include("php/checklogin.php");

function ensure_billing_batch_schema_for_report($conn)
{
    $sql = "CREATE TABLE IF NOT EXISTS billing_batch (
        id INT(11) NOT NULL AUTO_INCREMENT,
        program VARCHAR(150) NOT NULL,
        academic_year VARCHAR(30) NOT NULL,
        semester VARCHAR(60) NOT NULL,
        batch_label VARCHAR(60) NOT NULL DEFAULT '',
        region VARCHAR(100) NOT NULL DEFAULT '',
        billing_date DATE NOT NULL,
        billing_total_amount DECIMAL(12,2) NOT NULL,
        scholar_count INT(11) NOT NULL DEFAULT 0,
        signed_billing_doc VARCHAR(255) NOT NULL DEFAULT '',
        program_batch_ref VARCHAR(80) DEFAULT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'open',
        created_by INT(11) DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $ok = ($conn->query($sql) === true);
    db_add_column_if_missing($conn, 'billing_batch', 'batch_label', "VARCHAR(60) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'billing_batch', 'region', "VARCHAR(100) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'billing_batch', 'status', "VARCHAR(20) NOT NULL DEFAULT 'open'");
    db_add_column_if_missing($conn, 'billing_batch', 'scholar_count', "INT(11) NOT NULL DEFAULT 0");
    db_add_column_if_missing($conn, 'billing_batch', 'signed_billing_doc', "VARCHAR(255) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'billing_batch', 'program_batch_ref', "VARCHAR(80) DEFAULT NULL");
    db_add_index_if_missing($conn, 'billing_batch', 'idx_program_term', "ADD KEY idx_program_term (program, academic_year, semester)");
    db_add_index_if_missing($conn, 'billing_batch', 'idx_batch_region', "ADD KEY idx_batch_region (batch_label, region)");
    ensure_billing_program_batch_refs($conn);

    return $ok;
}

function ensure_disbursed_table_for_report($conn)
{
    $sql = "CREATE TABLE IF NOT EXISTS disbursed_transaction (
        id INT(11) NOT NULL AUTO_INCREMENT,
        stdid INT(11) NOT NULL,
        program VARCHAR(150) NOT NULL,
        semester VARCHAR(60) NOT NULL,
        academic_year VARCHAR(30) NOT NULL,
        batch_label VARCHAR(60) NOT NULL DEFAULT '',
        region VARCHAR(100) NOT NULL DEFAULT '',
        billing_batch_id INT(11) DEFAULT NULL,
        disbursed_date DATE NOT NULL,
        disbursed_amount DECIMAL(12,2) NOT NULL,
        ada_no VARCHAR(100) DEFAULT '',
        or_no VARCHAR(100) DEFAULT '',
        or_date DATE DEFAULT NULL,
        attachment_note VARCHAR(255) DEFAULT '',
        attachment_file VARCHAR(255) DEFAULT '',
        remarks VARCHAR(255) DEFAULT '',
        disbursed_status VARCHAR(20) NOT NULL DEFAULT 'draft',
        created_by INT(11) DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_stdid (stdid),
        KEY idx_disbursed_date (disbursed_date),
        KEY idx_batch_link (billing_batch_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $ok = ($conn->query($sql) === true);
    db_add_column_if_missing($conn, 'disbursed_transaction', 'attachment_file', "VARCHAR(255) DEFAULT ''");
    db_add_column_if_missing($conn, 'disbursed_transaction', 'batch_label', "VARCHAR(60) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'disbursed_transaction', 'region', "VARCHAR(100) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'disbursed_transaction', 'billing_batch_id', "INT(11) DEFAULT NULL");
    db_add_column_if_missing($conn, 'disbursed_transaction', 'disbursed_status', "VARCHAR(20) NOT NULL DEFAULT 'draft'");

    $billingReady = ensure_billing_batch_schema_for_report($conn);
    $detailsReady = ensure_disbursed_batch_details_schema($conn);

    return ($ok && $billingReady && $detailsReady);
}

function resolve_batch_disbursement_status($linkedStudents, $finalizedStudents)
{
    $linkedStudents = max(0, intval($linkedStudents));
    $finalizedStudents = max(0, intval($finalizedStudents));

    if ($linkedStudents === 0 || $finalizedStudents === 0) {
        return 'draft';
    }

    if ($finalizedStudents < $linkedStudents) {
        return 'in_progress';
    }

    return 'finalized';
}

function get_disbursed_batch_view_payload($conn, $batchId, $studentSearch)
{
    $payload = array(
        'batch' => null,
        'linked_students' => 0,
        'finalized_students' => 0,
        'linked_total' => 0,
        'finalized_total' => 0,
        'rows' => array()
    );

    $batchId = intval($batchId);
    if ($batchId <= 0 || !table_exists($conn, 'billing_batch')) {
        return $payload;
    }

    $batchStmt = $conn->prepare("SELECT b.id, b.program_batch_ref, b.program, b.academic_year, b.semester, b.batch_label, b.region,
            b.billing_date, b.billing_total_amount, b.scholar_count, b.status,
            dbd.date_on_ada_details, dbd.ada_no, dbd.admin_cost, dbd.or_number, dbd.or_date,
            dbd.status_students_disbursed, dbd.remarks, dbd.deadline_of_liquidation, dbd.updated_at
        FROM billing_batch b
        LEFT JOIN disbursed_batch_details dbd ON dbd.billing_batch_id = b.id
        WHERE b.id = ?
        LIMIT 1");
    if (!$batchStmt) {
        return $payload;
    }

    $batchStmt->bind_param('i', $batchId);
    $batchStmt->execute();
    $batchRes = $batchStmt->get_result();
    $batch = $batchRes ? $batchRes->fetch_assoc() : null;
    $batchStmt->close();

    if (!$batch) {
        return $payload;
    }
    $payload['batch'] = $batch;

    $sumStmt = $conn->prepare("SELECT
            COUNT(*) AS linked_students,
            SUM(CASE WHEN COALESCE(disbursed_status, 'draft') = 'finalized' THEN 1 ELSE 0 END) AS finalized_students,
            COALESCE(SUM(disbursed_amount), 0) AS linked_total,
            COALESCE(SUM(CASE WHEN COALESCE(disbursed_status, 'draft') = 'finalized' THEN disbursed_amount ELSE 0 END), 0) AS finalized_total
        FROM disbursed_transaction
        WHERE billing_batch_id = ?");
    if ($sumStmt) {
        $sumStmt->bind_param('i', $batchId);
        $sumStmt->execute();
        $sumRes = $sumStmt->get_result();
        $sumRow = $sumRes ? $sumRes->fetch_assoc() : null;
        $sumStmt->close();

        if ($sumRow) {
            $payload['linked_students'] = isset($sumRow['linked_students']) ? intval($sumRow['linked_students']) : 0;
            $payload['finalized_students'] = isset($sumRow['finalized_students']) ? intval($sumRow['finalized_students']) : 0;
            $payload['linked_total'] = isset($sumRow['linked_total']) ? floatval($sumRow['linked_total']) : 0;
            $payload['finalized_total'] = isset($sumRow['finalized_total']) ? floatval($sumRow['finalized_total']) : 0;
        }
    }

    $studentSearch = trim((string)$studentSearch);
    $listSql = "SELECT dt.stdid, dt.disbursed_date, dt.disbursed_amount, dt.disbursed_status, dt.remarks,
            dt.ada_no, dt.or_no, dt.or_date,
            s.sname, s.contact,
            COALESCE(NULLIF(s.year_level, ''), NULLIF(s.grade, ''), '') AS year_level
        FROM disbursed_transaction dt
        LEFT JOIN student s ON s.id = dt.stdid
        WHERE dt.billing_batch_id = ?";

    $searchTypes = 'i';
    $searchParams = array($batchId);
    $searchA = '%' . $studentSearch . '%';
    if ($studentSearch !== '') {
        $listSql .= " AND (COALESCE(s.sname, '') LIKE ?
            OR CAST(dt.stdid AS CHAR) LIKE ?
            OR COALESCE(s.contact, '') LIKE ?
            OR COALESCE(NULLIF(s.year_level, ''), NULLIF(s.grade, ''), '') LIKE ?)";
        $searchTypes .= 'ssss';
        $searchParams[] = $searchA;
        $searchParams[] = $searchA;
        $searchParams[] = $searchA;
        $searchParams[] = $searchA;
    }
    $listSql .= ' ORDER BY s.sname ASC, dt.id ASC';

    $listStmt = $conn->prepare($listSql);
    if ($listStmt) {
        $bind = array($searchTypes);
        foreach ($searchParams as $k => $v) {
            $bind[] = &$searchParams[$k];
        }
        call_user_func_array(array($listStmt, 'bind_param'), $bind);

        $listStmt->execute();
        $listRes = $listStmt->get_result();
        if ($listRes) {
            while ($row = $listRes->fetch_assoc()) {
                $payload['rows'][] = $row;
            }
        }
        $listStmt->close();
    }

    return $payload;
}

$createdOk = ensure_disbursed_table_for_report($conn);
$errorMsg = '';

if (!$createdOk) {
    $errorMsg = 'Unable to prepare Disbursed tables. Please check DB permissions.';
}

$program = isset($_GET['program']) ? trim($_GET['program']) : '';
$academicYear = isset($_GET['academic_year']) ? trim($_GET['academic_year']) : '';
$semester = isset($_GET['semester']) ? trim($_GET['semester']) : '';
$batchLabel = isset($_GET['batch_label']) ? trim($_GET['batch_label']) : '';
$region = isset($_GET['region']) ? trim($_GET['region']) : '';
$billingBatchId = isset($_GET['billing_batch_id']) ? trim($_GET['billing_batch_id']) : '';
$adaNo = isset($_GET['ada_no']) ? trim($_GET['ada_no']) : '';
$disbursedStatus = isset($_GET['disbursed_status']) ? trim($_GET['disbursed_status']) : '';
$dateFrom = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$dateTo = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';
$viewDisbursedBatchId = (isset($_GET['view_batch_id']) && ctype_digit((string)$_GET['view_batch_id'])) ? intval($_GET['view_batch_id']) : 0;
$viewStudentSearch = isset($_GET['student_search']) ? trim($_GET['student_search']) : '';

$programOptions = get_program_options($conn);
if ($program !== '' && !in_array($program, $programOptions, true)) {
    array_unshift($programOptions, $program);
}

$academicYearOptions = get_academic_year_options($conn);
if ($academicYear !== '' && !in_array($academicYear, $academicYearOptions, true)) {
    array_unshift($academicYearOptions, $academicYear);
}

$where = array();
$params = array();
$types = '';

if ($program !== '') {
    $where[] = 'b.program = ?';
    $params[] = $program;
    $types .= 's';
}

if ($academicYear !== '') {
    $where[] = 'b.academic_year = ?';
    $params[] = $academicYear;
    $types .= 's';
}

if ($semester !== '') {
    $where[] = 'b.semester LIKE ?';
    $params[] = '%' . $semester . '%';
    $types .= 's';
}

if ($batchLabel !== '') {
    $where[] = 'b.batch_label LIKE ?';
    $params[] = '%' . $batchLabel . '%';
    $types .= 's';
}

if ($region !== '') {
    $where[] = 'b.region LIKE ?';
    $params[] = '%' . $region . '%';
    $types .= 's';
}

if ($billingBatchId !== '') {
    if (ctype_digit($billingBatchId)) {
        $where[] = 'b.id = ?';
        $params[] = intval($billingBatchId);
        $types .= 'i';
    } else {
        $where[] = '1 = 0';
    }
}

if ($adaNo !== '') {
    $where[] = 'COALESCE(dbd.ada_no, "") LIKE ?';
    $params[] = '%' . $adaNo . '%';
    $types .= 's';
}

if ($dateFrom !== '') {
    $where[] = 'dbd.date_on_ada_details >= ?';
    $params[] = $dateFrom;
    $types .= 's';
}

if ($dateTo !== '') {
    $where[] = 'dbd.date_on_ada_details <= ?';
    $params[] = $dateTo;
    $types .= 's';
}

if ($disbursedStatus !== '') {
    $statusFilter = strtolower($disbursedStatus);
    if ($statusFilter === 'draft') {
        $where[] = 'COALESCE(agg.finalized_rows, 0) = 0';
    } elseif ($statusFilter === 'in_progress') {
        $where[] = 'COALESCE(agg.finalized_rows, 0) > 0 AND COALESCE(agg.finalized_rows, 0) < COALESCE(agg.total_rows, 0)';
    } elseif ($statusFilter === 'finalized') {
        $where[] = 'COALESCE(agg.total_rows, 0) > 0 AND COALESCE(agg.finalized_rows, 0) >= COALESCE(agg.total_rows, 0)';
    } else {
        $where[] = '1 = 0';
    }
}

$sql = "SELECT
            b.id AS billing_batch_id,
            b.program_batch_ref,
            b.program,
            b.academic_year,
            b.semester,
            b.batch_label,
            b.region,
            b.billing_date,
            b.billing_total_amount,
            b.scholar_count,
            b.status AS batch_state,
            COALESCE(agg.total_rows, 0) AS linked_students,
            COALESCE(agg.finalized_rows, 0) AS finalized_students,
            COALESCE(agg.total_disbursed_amount, 0) AS total_disbursed_amount,
            dbd.date_on_ada_details,
            COALESCE(dbd.ada_no, '') AS ada_no,
            COALESCE(dbd.admin_cost, 0) AS admin_cost,
            COALESCE(dbd.or_number, '') AS or_number,
            dbd.or_date,
            COALESCE(dbd.status_students_disbursed, COALESCE(agg.finalized_rows, 0)) AS status_students_disbursed,
            COALESCE(dbd.remarks, '') AS remarks,
            dbd.deadline_of_liquidation,
            dbd.updated_at AS details_updated_at
        FROM billing_batch b
        LEFT JOIN (
            SELECT
                billing_batch_id,
                COUNT(*) AS total_rows,
                SUM(CASE WHEN COALESCE(disbursed_status, 'draft') = 'finalized' THEN 1 ELSE 0 END) AS finalized_rows,
                SUM(CASE WHEN COALESCE(disbursed_status, 'draft') = 'finalized' THEN disbursed_amount ELSE 0 END) AS total_disbursed_amount
            FROM disbursed_transaction
            GROUP BY billing_batch_id
        ) agg ON agg.billing_batch_id = b.id
        LEFT JOIN disbursed_batch_details dbd ON dbd.billing_batch_id = b.id";

if (count($where) > 0) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= ' ORDER BY b.id DESC LIMIT 500';

$rows = array();
$totalBillingAmount = 0;
$totalDisbursedAmount = 0;
$totalStudentsDisbursed = 0;
$draftBatchCount = 0;
$inProgressBatchCount = 0;
$finalizedBatchCount = 0;

if ($createdOk) {
    $stmt = $conn->prepare($sql);
    if ($stmt) {

$disbursedBatchViewPayload = array(
    'batch' => null,
    'linked_students' => 0,
    'finalized_students' => 0,
    'linked_total' => 0,
    'finalized_total' => 0,
    'rows' => array()
);
if ($viewDisbursedBatchId > 0) {
    $disbursedBatchViewPayload = get_disbursed_batch_view_payload($conn, $viewDisbursedBatchId, $viewStudentSearch);
    if (!$disbursedBatchViewPayload['batch'] && $errorMsg === '') {
        $errorMsg = 'Disbursed batch not found.';
    }
}
        if (count($params) > 0) {
            $bindArgs = array($types);
            foreach ($params as $k => $v) {
                $bindArgs[] = &$params[$k];
            }
            call_user_func_array(array($stmt, 'bind_param'), $bindArgs);
        }

        $stmt->execute();
        $result = $stmt->get_result();
        while ($r = $result->fetch_assoc()) {
            $statusKey = resolve_batch_disbursement_status($r['linked_students'], $r['finalized_students']);
            $r['batch_disbursement_status'] = $statusKey;
            $rows[] = $r;

            $totalBillingAmount += floatval($r['billing_total_amount']);
            $totalDisbursedAmount += floatval($r['total_disbursed_amount']);
            $totalStudentsDisbursed += intval($r['status_students_disbursed']);

            if ($statusKey === 'finalized') {
                $finalizedBatchCount++;
            } elseif ($statusKey === 'in_progress') {
                $inProgressBatchCount++;
            } else {
                $draftBatchCount++;
            }
        }
        $stmt->close();
    } else {
        $errorMsg = 'Unable to load report data.';
    }
}
?>
<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Disbursed Report</title>
    <link href="css/bootstrap.css" rel="stylesheet" />
    <link href="css/font-awesome.css" rel="stylesheet" />
    <link href="css/basic.css" rel="stylesheet" />
    <link href="css/custom.css" rel="stylesheet" />
    <link href="css/datatable/datatable.css" rel="stylesheet" />
    <style type="text/css">
        .disbursed-filter-form {
            margin: 0;
        }

        .disbursed-filter-row {
            margin-left: -6px;
            margin-right: -6px;
        }

        .disbursed-filter-row + .disbursed-filter-row {
            margin-top: 4px;
        }

        .disbursed-filter-col {
            padding-left: 6px;
            padding-right: 6px;
        }

        .disbursed-filter-item {
            margin-bottom: 8px;
        }

        .disbursed-filter-item label {
            display: block;
            margin-bottom: 6px;
            font-weight: 600;
            color: #3b3b3b;
        }

        .disbursed-filter-item .form-control {
            width: 100%;
            border-radius: 6px;
            height: 40px;
            box-shadow: none;
        }

        .disbursed-filter-actions-group label {
            visibility: hidden;
        }

        .disbursed-filter-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .disbursed-action-btn {
            border-radius: 6px;
            min-width: 88px;
            height: 40px;
        }

        .disbursed-table-shell {
            overflow: visible;
        }

        .disbursed-table-shell .dataTables_wrapper {
            width: 100%;
        }

        .disbursed-table-shell .disbursed-table-scroll {
            overflow-x: auto;
            overflow-y: hidden;
            clear: both;
            margin-bottom: 10px;
        }

        .disbursed-table-shell .dataTable {
            float: none !important;
        }

        .disbursed-table-shell .dataTables_filter {
            float: left;
            text-align: left;
            width: 100%;
            margin-bottom: 10px;
        }

        .disbursed-table-shell .dataTables_info {
            float: left;
            padding-top: 8px;
        }

        .disbursed-table-shell .dataTables_paginate {
            float: right;
            padding-top: 5px;
        }

        .disbursed-table-shell .dataTables_paginate a.paginate_button,
        .disbursed-table-shell .dataTables_paginate .paginate_enabled_previous,
        .disbursed-table-shell .dataTables_paginate .paginate_enabled_next,
        .disbursed-table-shell .dataTables_paginate .paginate_active,
        .disbursed-table-shell .dataTables_paginate a.paginate_disabled_previous,
        .disbursed-table-shell .dataTables_paginate a.paginate_disabled_next {
            display: inline-block;
            padding: 3px 7px;
            margin-left: 4px;
            border: 1px solid #ddd;
            background: #f5f5f5;
            color: #333;
            text-decoration: none;
        }

        .disbursed-table-shell .dataTables_paginate .paginate_active {
            background: #428bca;
            border-color: #357ebd;
            color: #fff !important;
        }

        .disbursed-table-shell .dataTables_paginate a.paginate_disabled_previous,
        .disbursed-table-shell .dataTables_paginate a.paginate_disabled_next {
            color: #999;
            cursor: default;
        }

        .disbursed-table-shell .dataTables_filter input[type="text"] {
            width: 150px;
        }

        #disbursedTable {
            min-width: 1800px;
        }

        #disbursedTable th,
        #disbursedTable td {
            white-space: nowrap;
            vertical-align: middle;
        }

        #disbursedTable th:nth-child(13),
        #disbursedTable td:nth-child(13),
        #disbursedTable th:nth-child(14),
        #disbursedTable td:nth-child(14) {
            white-space: normal;
            min-width: 130px;
        }

        #disbursedTable th:nth-child(15),
        #disbursedTable td:nth-child(15) {
            min-width: 120px;
        }

        #disbursedTable th:nth-child(19),
        #disbursedTable td:nth-child(19) {
            min-width: 70px;
            text-align: center;
        }

        @media (max-width: 991px) {
            .disbursed-table-shell .dataTables_filter,
            .disbursed-table-shell .dataTables_info,
            .disbursed-table-shell .dataTables_paginate {
                float: none;
                text-align: left;
            }
        }

        @media (max-width: 767px) {
            .disbursed-filter-actions {
                display: block;
            }

            .disbursed-action-btn {
                width: 100%;
                margin-bottom: 8px;
            }
        }
    </style>
    <script src="js/jquery-1.10.2.js"></script>
    <script src="js/dataTable/jquery.dataTables.min.js"></script>
</head>
<?php include("php/header.php"); ?>
<div id="page-wrapper">
    <div id="page-inner">
        <div class="row">
            <div class="col-md-12">
                <h1 class="page-head-line"><?php echo ($viewDisbursedBatchId > 0) ? 'Disbursed Batch View' : 'Disbursed Report'; ?>
                    <a href="disbursed_import.php" class="btn btn-primary btn-sm pull-right" style="border-radius:0%; margin-left:8px;">Upload Disbursed CSV</a>
                    <?php if ($viewDisbursedBatchId > 0) { ?>
                    <a href="disbursed_report.php" class="btn btn-default btn-sm pull-right" style="border-radius:0%">Back to Disbursed Batches</a>
                    <?php } ?>
                </h1>
            </div>
        </div>

        <?php if ($errorMsg !== '') { ?>
            <div class="alert alert-danger"><?php echo e($errorMsg); ?></div>
        <?php } ?>

        <?php if ($viewDisbursedBatchId > 0 && $disbursedBatchViewPayload['batch']) {
            $viewBatch = $disbursedBatchViewPayload['batch'];
            $viewRows = $disbursedBatchViewPayload['rows'];
            $viewLinked = intval($disbursedBatchViewPayload['linked_students']);
            $viewFinalized = intval($disbursedBatchViewPayload['finalized_students']);
            $viewLinkedTotal = floatval($disbursedBatchViewPayload['linked_total']);
            $viewFinalizedTotal = floatval($disbursedBatchViewPayload['finalized_total']);
            $viewStatusLabel = ucwords(str_replace('_', ' ', resolve_batch_disbursement_status($viewLinked, $viewFinalized)));
            $viewBatchId = intval($viewBatch['id']);
        ?>
        <div class="row" style="margin-bottom:20px;">
            <div class="col-md-12">
                <div class="panel panel-primary">
                    <div class="panel-heading">Disbursed Batch #<?php echo $viewBatchId; ?> Details</div>
                    <div class="panel-body">
                        <div class="table-responsive" style="margin-bottom:15px;">
                            <table class="table table-bordered" style="margin-bottom:0;">
                                <tbody>
                                    <tr>
                                        <th style="width:180px;">Program</th>
                                        <td><?php echo e($viewBatch['program']); ?></td>
                                        <th style="width:180px;">Academic Year</th>
                                        <td><?php echo e($viewBatch['academic_year']); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Program Billing ID</th>
                                        <td><?php echo e((isset($viewBatch['program_batch_ref']) && $viewBatch['program_batch_ref'] !== '') ? $viewBatch['program_batch_ref'] : 'N/A'); ?></td>
                                        <th>Batch ID</th>
                                        <td><?php echo $viewBatchId; ?></td>
                                    </tr>
                                    <tr>
                                        <th>Semester</th>
                                        <td><?php echo e($viewBatch['semester']); ?></td>
                                        <th>Batch</th>
                                        <td><?php echo e($viewBatch['batch_label']); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Region</th>
                                        <td><?php echo e($viewBatch['region']); ?></td>
                                        <th>Billing Date</th>
                                        <td><?php echo e($viewBatch['billing_date']); ?></td>
                                    </tr>
                                    <tr>
                                        <th>ADA Details Date</th>
                                        <td><?php echo e(isset($viewBatch['date_on_ada_details']) ? $viewBatch['date_on_ada_details'] : ''); ?></td>
                                        <th>ADA Number</th>
                                        <td><?php echo e(isset($viewBatch['ada_no']) ? $viewBatch['ada_no'] : ''); ?></td>
                                    </tr>
                                    <tr>
                                        <th>OR Number</th>
                                        <td><?php echo e(isset($viewBatch['or_number']) ? $viewBatch['or_number'] : ''); ?></td>
                                        <th>OR Date</th>
                                        <td><?php echo e(isset($viewBatch['or_date']) ? $viewBatch['or_date'] : ''); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Admin Cost</th>
                                        <td>PHP <?php echo number_format(floatval(isset($viewBatch['admin_cost']) ? $viewBatch['admin_cost'] : 0), 2); ?></td>
                                        <th>Liquidation Deadline</th>
                                        <td><?php echo e(isset($viewBatch['deadline_of_liquidation']) ? $viewBatch['deadline_of_liquidation'] : ''); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Remarks</th>
                                        <td><?php echo e(isset($viewBatch['remarks']) ? $viewBatch['remarks'] : ''); ?></td>
                                        <th>View Status</th>
                                        <td><?php echo e($viewStatusLabel . ' (' . $viewFinalized . ')'); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Linked Students</th>
                                        <td><?php echo $viewLinked; ?></td>
                                        <th>Finalized Students</th>
                                        <td><?php echo $viewFinalized; ?></td>
                                    </tr>
                                    <tr>
                                        <th>Batch Billing Total</th>
                                        <td>PHP <?php echo number_format(floatval($viewBatch['billing_total_amount']), 2); ?></td>
                                        <th>Linked Disbursed Total</th>
                                        <td>PHP <?php echo number_format($viewLinkedTotal, 2); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Finalized Disbursed Total</th>
                                        <td>PHP <?php echo number_format($viewFinalizedTotal, 2); ?></td>
                                        <th>Actions</th>
                                        <td>
                                            <a href="disbursed_entry.php?billing_batch_id=<?php echo $viewBatchId; ?>" class="btn btn-primary btn-xs" style="border-radius:0%">Edit Batch Disbursement</a>
                                            <a href="disbursed_import.php?billing_batch_id=<?php echo $viewBatchId; ?>" class="btn btn-info btn-xs" style="border-radius:0%; margin-left:4px;">Open Import Form</a>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <h4>Students Under This Batch</h4>
                        <form action="disbursed_report.php" method="get" class="form-inline" style="margin-bottom:12px;">
                            <input type="hidden" name="view_batch_id" value="<?php echo $viewBatchId; ?>" />
                            <div class="form-group" style="margin-right:8px; min-width:280px;">
                                <label for="student_search" style="display:block; margin-bottom:5px;">Search Student</label>
                                <input type="text" id="student_search" name="student_search" class="form-control" placeholder="Name, ID, contact, year level" value="<?php echo e($viewStudentSearch); ?>" />
                            </div>
                            <button type="submit" class="btn btn-info" style="margin-top:24px; border-radius:0%;">Search</button>
                            <a href="disbursed_report.php?view_batch_id=<?php echo $viewBatchId; ?>" class="btn btn-default" style="margin-top:24px; margin-left:8px; border-radius:0%;">Clear</a>
                        </form>

                        <div class="table-responsive">
                            <table class="table table-bordered table-striped">
                                <thead>
                                    <tr>
                                        <th>Student</th>
                                        <th>Contact</th>
                                        <th>Year Level</th>
                                        <th>Disbursement Date</th>
                                        <th>Amount Received</th>
                                        <th>Status</th>
                                        <th>Remark</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($viewRows) === 0) { ?>
                                        <tr>
                                            <td colspan="7"><?php echo ($viewStudentSearch !== '') ? 'No students matched your search in this batch.' : 'No disbursed rows found for this batch yet.'; ?></td>
                                        </tr>
                                    <?php } else { ?>
                                        <?php foreach ($viewRows as $row) { ?>
                                            <tr>
                                                <td><?php echo e(((isset($row['sname']) && trim((string)$row['sname']) !== '') ? $row['sname'] : 'Unknown') . ' (' . intval($row['stdid']) . ')'); ?></td>
                                                <td><?php echo e(isset($row['contact']) ? $row['contact'] : ''); ?></td>
                                                <td><?php echo e(isset($row['year_level']) ? $row['year_level'] : ''); ?></td>
                                                <td><?php echo e(isset($row['disbursed_date']) ? $row['disbursed_date'] : ''); ?></td>
                                                <td>PHP <?php echo number_format(floatval(isset($row['disbursed_amount']) ? $row['disbursed_amount'] : 0), 2); ?></td>
                                                <td><?php echo e(isset($row['disbursed_status']) ? $row['disbursed_status'] : 'draft'); ?></td>
                                                <td><?php echo e(isset($row['remarks']) ? $row['remarks'] : ''); ?></td>
                                            </tr>
                                        <?php } ?>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php } ?>

        <?php if ($viewDisbursedBatchId <= 0) { ?>

        <div class="panel panel-default">
            <div class="panel-heading">Batch Filters</div>
            <div class="panel-body">
                <form method="get" action="disbursed_report.php" class="disbursed-filter-form" role="form">
                    <div class="row disbursed-filter-row">
                        <div class="col-lg-2 col-md-4 col-sm-6 disbursed-filter-col">
                            <div class="form-group disbursed-filter-item">
                                <label for="program">Program</label>
                                <select name="program" id="program" class="form-control">
                                    <option value="">Any Program</option>
                                    <?php foreach ($programOptions as $optProgram) { ?>
                                        <option value="<?php echo e($optProgram); ?>" <?php echo ($program === $optProgram) ? 'selected="selected"' : ''; ?>><?php echo e($optProgram); ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                        </div>

                        <div class="col-lg-2 col-md-4 col-sm-6 disbursed-filter-col">
                            <div class="form-group disbursed-filter-item">
                                <label for="academic_year">Academic Year</label>
                                <select name="academic_year" id="academic_year" class="form-control">
                                    <option value="">Any Academic Year</option>
                                    <?php foreach ($academicYearOptions as $optYear) { ?>
                                        <option value="<?php echo e($optYear); ?>" <?php echo ($academicYear === $optYear) ? 'selected="selected"' : ''; ?>><?php echo e($optYear); ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                        </div>

                        <div class="col-lg-2 col-md-4 col-sm-6 disbursed-filter-col">
                            <div class="form-group disbursed-filter-item">
                                <label for="semester">Semester</label>
                                <input type="text" name="semester" id="semester" class="form-control" placeholder="Any Semester" value="<?php echo e($semester); ?>" />
                            </div>
                        </div>

                        <div class="col-lg-2 col-md-4 col-sm-6 disbursed-filter-col">
                            <div class="form-group disbursed-filter-item">
                                <label for="batch_label">Batch</label>
                                <input type="text" name="batch_label" id="batch_label" class="form-control" placeholder="Any Batch" value="<?php echo e($batchLabel); ?>" />
                            </div>
                        </div>

                        <div class="col-lg-2 col-md-4 col-sm-6 disbursed-filter-col">
                            <div class="form-group disbursed-filter-item">
                                <label for="region">Region</label>
                                <input type="text" name="region" id="region" class="form-control" placeholder="Any Region" value="<?php echo e($region); ?>" />
                            </div>
                        </div>
                    </div>

                    <div class="row disbursed-filter-row">
                        <div class="col-lg-2 col-md-4 col-sm-6 disbursed-filter-col">
                            <div class="form-group disbursed-filter-item">
                                <label for="billing_batch_id">Batch ID</label>
                                <input type="text" name="billing_batch_id" id="billing_batch_id" class="form-control" placeholder="e.g. 12" value="<?php echo e($billingBatchId); ?>" />
                            </div>
                        </div>

                        <div class="col-lg-2 col-md-4 col-sm-6 disbursed-filter-col">
                            <div class="form-group disbursed-filter-item">
                                <label for="ada_no">ADA No</label>
                                <input type="text" name="ada_no" id="ada_no" class="form-control" placeholder="ADA No" value="<?php echo e($adaNo); ?>" />
                            </div>
                        </div>

                        <div class="col-lg-2 col-md-4 col-sm-6 disbursed-filter-col">
                            <div class="form-group disbursed-filter-item">
                                <label for="date_from">ADA From</label>
                                <input type="date" id="date_from" name="date_from" class="form-control" value="<?php echo e($dateFrom); ?>" />
                            </div>
                        </div>

                        <div class="col-lg-2 col-md-4 col-sm-6 disbursed-filter-col">
                            <div class="form-group disbursed-filter-item">
                                <label for="date_to">ADA To</label>
                                <input type="date" id="date_to" name="date_to" class="form-control" value="<?php echo e($dateTo); ?>" />
                            </div>
                        </div>

                        <div class="col-lg-2 col-md-4 col-sm-6 disbursed-filter-col">
                            <div class="form-group disbursed-filter-item">
                                <label for="disbursed_status">Status</label>
                                <select name="disbursed_status" id="disbursed_status" class="form-control">
                                    <option value="">Any Status</option>
                                    <option value="draft" <?php echo $disbursedStatus === 'draft' ? 'selected="selected"' : ''; ?>>Draft</option>
                                    <option value="in_progress" <?php echo $disbursedStatus === 'in_progress' ? 'selected="selected"' : ''; ?>>In Progress</option>
                                    <option value="finalized" <?php echo $disbursedStatus === 'finalized' ? 'selected="selected"' : ''; ?>>Finalized</option>
                                </select>
                            </div>
                        </div>

                        <div class="col-lg-2 col-md-4 col-sm-6 disbursed-filter-col">
                            <div class="form-group disbursed-filter-item disbursed-filter-actions-group">
                                <label>&nbsp;</label>
                                <div class="disbursed-filter-actions">
                                    <button type="submit" class="btn btn-success btn-sm disbursed-action-btn">Filter</button>
                                    <a href="disbursed_report.php" class="btn btn-danger btn-sm disbursed-action-btn">Reset</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="panel panel-default">
            <div class="panel-heading">
                Disbursed Batch Details (<?php echo e(count($rows)); ?> batches)
                <span class="pull-right">Billing Total: <strong><?php echo number_format($totalBillingAmount, 2); ?></strong> | Disbursed Total: <strong><?php echo number_format($totalDisbursedAmount, 2); ?></strong> | Students Disbursed: <strong><?php echo intval($totalStudentsDisbursed); ?></strong> | Draft: <strong><?php echo intval($draftBatchCount); ?></strong> | In Progress: <strong><?php echo intval($inProgressBatchCount); ?></strong> | Finalized: <strong><?php echo intval($finalizedBatchCount); ?></strong></span>
            </div>
            <div class="panel-body disbursed-table-shell">
                <table class="table table-striped table-bordered" id="disbursedTable">
                    <thead>
                        <tr>
                            <th>Program Billing ID</th>
                            <th>Batch ID</th>
                            <th>Program</th>
                            <th>Academic Year</th>
                            <th>Semester</th>
                            <th>Batch</th>
                            <th>Region</th>
                            <th>Date on ADA Details</th>
                            <th>ADA No</th>
                            <th>Admin Cost</th>
                            <th>OR Number</th>
                            <th>OR Date</th>
                            <th>Status (No. of Students Disbursed)</th>
                            <th>Remarks</th>
                            <th>Deadline of Liquidation</th>
                            <th>Billing Amount</th>
                            <th>Disbursed Amount</th>
                            <th>Batch State</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row) {
                            $programRef = trim((string)$row['program_batch_ref']);
                            $statusLabel = ucwords(str_replace('_', ' ', $row['batch_disbursement_status']));
                            $batchId = intval($row['billing_batch_id']);
                            $viewUrl = 'disbursed_report.php?view_batch_id=' . $batchId;
                            $editUrl = 'disbursed_entry.php?billing_batch_id=' . $batchId;
                        ?>
                            <tr>
                                <td><?php echo e($programRef !== '' ? $programRef : ('BATCH-' . intval($row['billing_batch_id']))); ?></td>
                                <td><?php echo intval($row['billing_batch_id']); ?></td>
                                <td><?php echo e($row['program']); ?></td>
                                <td><?php echo e($row['academic_year']); ?></td>
                                <td><?php echo e($row['semester']); ?></td>
                                <td><?php echo e($row['batch_label']); ?></td>
                                <td><?php echo e($row['region']); ?></td>
                                <td><?php echo e($row['date_on_ada_details']); ?></td>
                                <td><?php echo e($row['ada_no']); ?></td>
                                <td><?php echo number_format(floatval($row['admin_cost']), 2); ?></td>
                                <td><?php echo e($row['or_number']); ?></td>
                                <td><?php echo e($row['or_date']); ?></td>
                                <td><?php echo e($statusLabel . ' (' . intval($row['status_students_disbursed']) . ')'); ?></td>
                                <td><?php echo e($row['remarks']); ?></td>
                                <td><?php echo e($row['deadline_of_liquidation']); ?></td>
                                <td><?php echo number_format(floatval($row['billing_total_amount']), 2); ?></td>
                                <td><?php echo number_format(floatval($row['total_disbursed_amount']), 2); ?></td>
                                <td><?php echo e($row['batch_state']); ?></td>
                                <td>
                                    <a href="<?php echo e($viewUrl); ?>" class="btn btn-info btn-xs" style="border-radius:0%" title="View" aria-label="View"><i class="fa fa-eye"></i></a>
                                    <a href="<?php echo e($editUrl); ?>" class="btn btn-primary btn-xs" style="border-radius:0%; margin-left:4px;" title="Edit" aria-label="Edit"><i class="fa fa-pencil"></i></a>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php } ?>
    </div>
</div>
<script src="js/bootstrap.js"></script>
<script src="js/jquery.metisMenu.js"></script>
<script src="js/custom1.js"></script>
<script type="text/javascript">
$(document).ready(function () {
    if ($('#disbursedTable').length) {
        $('#disbursedTable').dataTable({
            'sPaginationType': 'full_numbers',
            'bLengthChange': false,
            'bAutoWidth': false
        });

        if (!$('#disbursedTable').parent().hasClass('disbursed-table-scroll')) {
            $('#disbursedTable').wrap('<div class="disbursed-table-scroll"></div>');
        }
    }
});
</script>
</body>
</html>
