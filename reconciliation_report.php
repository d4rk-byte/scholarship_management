<?php $page='reconcile';
include("php/dbconnect.php");
include("php/checklogin.php");

db_add_column_if_missing($conn, 'fees_transaction', 'record_type', "VARCHAR(20) NOT NULL DEFAULT 'billing'");
db_add_column_if_missing($conn, 'fees_transaction', 'program', "VARCHAR(150) NOT NULL DEFAULT ''");
db_add_column_if_missing($conn, 'fees_transaction', 'semester', "VARCHAR(60) NOT NULL DEFAULT ''");
db_add_column_if_missing($conn, 'fees_transaction', 'academic_year', "VARCHAR(30) NOT NULL DEFAULT ''");
db_add_column_if_missing($conn, 'fees_transaction', 'batch_label', "VARCHAR(60) NOT NULL DEFAULT ''");
db_add_column_if_missing($conn, 'fees_transaction', 'region', "VARCHAR(100) NOT NULL DEFAULT ''");
db_add_column_if_missing($conn, 'fees_transaction', 'billing_batch_id', "INT(11) DEFAULT NULL");
db_add_column_if_missing($conn, 'fees_transaction', 'signed_billing_doc', "VARCHAR(255) NOT NULL DEFAULT ''");

function ensure_billing_batch_schema_for_reconcile($conn)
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

    $ok = $conn->query($sql) === true;
    db_add_column_if_missing($conn, 'billing_batch', 'batch_label', "VARCHAR(60) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'billing_batch', 'region', "VARCHAR(100) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'billing_batch', 'status', "VARCHAR(20) NOT NULL DEFAULT 'open'");
    db_add_column_if_missing($conn, 'billing_batch', 'scholar_count', "INT(11) NOT NULL DEFAULT 0");
    db_add_column_if_missing($conn, 'billing_batch', 'signed_billing_doc', "VARCHAR(255) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'billing_batch', 'program_batch_ref', "VARCHAR(80) DEFAULT NULL");
    db_add_index_if_missing($conn, 'billing_batch', 'uk_program_batch_ref', "ADD UNIQUE KEY uk_program_batch_ref (program_batch_ref)");
    ensure_billing_program_batch_refs($conn);

    return $ok;
}

function ensure_disbursed_table_for_reconcile($conn)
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
        remarks VARCHAR(255) DEFAULT '',
        disbursed_status VARCHAR(20) NOT NULL DEFAULT 'draft',
        created_by INT(11) DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_stdid (stdid),
        KEY idx_disbursed_date (disbursed_date),
        KEY idx_batch_link (billing_batch_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $ok = $conn->query($sql) === true;
    db_add_column_if_missing($conn, 'disbursed_transaction', 'batch_label', "VARCHAR(60) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'disbursed_transaction', 'region', "VARCHAR(100) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'disbursed_transaction', 'billing_batch_id', "INT(11) DEFAULT NULL");
    db_add_column_if_missing($conn, 'disbursed_transaction', 'disbursed_status', "VARCHAR(20) NOT NULL DEFAULT 'draft'");

    return $ok;
}

$errorMsg = '';
if (!ensure_billing_batch_schema_for_reconcile($conn)) {
    $errorMsg = 'Unable to prepare billing batch table. Please check DB permissions.';
}
if (!ensure_disbursed_table_for_reconcile($conn)) {
    $errorMsg .= ($errorMsg !== '' ? ' ' : '') . 'Unable to prepare disbursed table. Please check DB permissions.';
}

$student = isset($_GET['student']) ? trim($_GET['student']) : '';
$program = isset($_GET['program']) ? trim($_GET['program']) : '';
$academicYear = isset($_GET['academic_year']) ? trim($_GET['academic_year']) : '';
$semester = isset($_GET['semester']) ? trim($_GET['semester']) : '';
$batchLabel = isset($_GET['batch_label']) ? trim($_GET['batch_label']) : '';
$region = isset($_GET['region']) ? trim($_GET['region']) : '';
$billingBatchId = isset($_GET['billing_batch_id']) ? trim($_GET['billing_batch_id']) : '';
$mismatchOnly = isset($_GET['mismatch_only']) ? '1' : '0';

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

if ($student !== '') {
    $where[] = '(s.sname LIKE ? OR s.contact LIKE ? OR m.stdid = ?)';
    $params[] = '%' . $student . '%';
    $params[] = '%' . $student . '%';
    $params[] = ctype_digit($student) ? intval($student) : -1;
    $types .= 'ssi';
}

if ($program !== '') {
    $where[] = 'm.program = ?';
    $params[] = $program;
    $types .= 's';
}

if ($academicYear !== '') {
    $where[] = 'm.academic_year = ?';
    $params[] = $academicYear;
    $types .= 's';
}

if ($semester !== '') {
    $where[] = 'm.semester LIKE ?';
    $params[] = '%' . $semester . '%';
    $types .= 's';
}

if ($batchLabel !== '') {
    $where[] = 'm.batch_label LIKE ?';
    $params[] = '%' . $batchLabel . '%';
    $types .= 's';
}

if ($region !== '') {
    $where[] = 'm.region LIKE ?';
    $params[] = '%' . $region . '%';
    $types .= 's';
}

if ($billingBatchId !== '') {
    if (ctype_digit($billingBatchId)) {
        $where[] = 'm.billing_batch_id = ?';
        $params[] = intval($billingBatchId);
        $types .= 'i';
    } else {
        $where[] = '1 = 0';
    }
}

if ($mismatchOnly === '1') {
    $where[] = 'ABS(COALESCE(bt.total_billing, 0) - COALESCE(dt.total_disbursed, 0)) > 0.009';
}

$sql = "SELECT m.stdid AS id, m.program, m.academic_year, m.semester, m.batch_label, m.region, m.billing_batch_id, s.sname, s.contact, s.fees, s.balance,
               COALESCE(bt.total_billing, 0) AS total_paid,
               COALESCE(dt.total_disbursed, 0) AS total_disbursed,
               (COALESCE(bt.total_billing, 0) - COALESCE(dt.total_disbursed, 0)) AS paid_vs_disbursed
        FROM (
            SELECT
                ft.stdid,
                COALESCE(NULLIF(TRIM(ft.program), ''), NULLIF(TRIM(sx.scholarship_program), ''), '(Unspecified)') AS program,
                COALESCE(NULLIF(TRIM(ft.academic_year), ''), NULLIF(TRIM(sx.scholarship_academic_year), ''), '(Unspecified)') AS academic_year,
                COALESCE(NULLIF(TRIM(ft.semester), ''), NULLIF(TRIM(sx.scholarship_semester), ''), '(Unspecified)') AS semester,
                COALESCE(NULLIF(TRIM(ft.batch_label), ''), '(Unspecified)') AS batch_label,
                COALESCE(NULLIF(TRIM(ft.region), ''), '(Unspecified)') AS region,
                COALESCE(ft.billing_batch_id, 0) AS billing_batch_id
            FROM fees_transaction ft
            LEFT JOIN student sx ON sx.id = ft.stdid
            WHERE COALESCE(ft.record_type, 'billing') = 'billing'
            GROUP BY ft.stdid,
                COALESCE(NULLIF(TRIM(ft.program), ''), NULLIF(TRIM(sx.scholarship_program), ''), '(Unspecified)'),
                COALESCE(NULLIF(TRIM(ft.academic_year), ''), NULLIF(TRIM(sx.scholarship_academic_year), ''), '(Unspecified)'),
                COALESCE(NULLIF(TRIM(ft.semester), ''), NULLIF(TRIM(sx.scholarship_semester), ''), '(Unspecified)'),
                COALESCE(NULLIF(TRIM(ft.batch_label), ''), '(Unspecified)'),
                COALESCE(NULLIF(TRIM(ft.region), ''), '(Unspecified)'),
                COALESCE(ft.billing_batch_id, 0)

            UNION

            SELECT
                dt.stdid,
                COALESCE(NULLIF(TRIM(dt.program), ''), NULLIF(TRIM(sy.scholarship_program), ''), '(Unspecified)') AS program,
                COALESCE(NULLIF(TRIM(dt.academic_year), ''), NULLIF(TRIM(sy.scholarship_academic_year), ''), '(Unspecified)') AS academic_year,
                COALESCE(NULLIF(TRIM(dt.semester), ''), NULLIF(TRIM(sy.scholarship_semester), ''), '(Unspecified)') AS semester,
                COALESCE(NULLIF(TRIM(dt.batch_label), ''), '(Unspecified)') AS batch_label,
                COALESCE(NULLIF(TRIM(dt.region), ''), '(Unspecified)') AS region,
                COALESCE(dt.billing_batch_id, 0) AS billing_batch_id
            FROM disbursed_transaction dt
            LEFT JOIN student sy ON sy.id = dt.stdid
            GROUP BY dt.stdid,
                COALESCE(NULLIF(TRIM(dt.program), ''), NULLIF(TRIM(sy.scholarship_program), ''), '(Unspecified)'),
                COALESCE(NULLIF(TRIM(dt.academic_year), ''), NULLIF(TRIM(sy.scholarship_academic_year), ''), '(Unspecified)'),
                COALESCE(NULLIF(TRIM(dt.semester), ''), NULLIF(TRIM(sy.scholarship_semester), ''), '(Unspecified)'),
                COALESCE(NULLIF(TRIM(dt.batch_label), ''), '(Unspecified)'),
                COALESCE(NULLIF(TRIM(dt.region), ''), '(Unspecified)'),
                COALESCE(dt.billing_batch_id, 0)
        ) m
        INNER JOIN student s ON s.id = m.stdid
        LEFT JOIN (
            SELECT
                ft.stdid,
                COALESCE(NULLIF(TRIM(ft.program), ''), NULLIF(TRIM(sx.scholarship_program), ''), '(Unspecified)') AS program,
                COALESCE(NULLIF(TRIM(ft.academic_year), ''), NULLIF(TRIM(sx.scholarship_academic_year), ''), '(Unspecified)') AS academic_year,
                COALESCE(NULLIF(TRIM(ft.semester), ''), NULLIF(TRIM(sx.scholarship_semester), ''), '(Unspecified)') AS semester,
                COALESCE(NULLIF(TRIM(ft.batch_label), ''), '(Unspecified)') AS batch_label,
                COALESCE(NULLIF(TRIM(ft.region), ''), '(Unspecified)') AS region,
                COALESCE(ft.billing_batch_id, 0) AS billing_batch_id,
                SUM(ft.paid) AS total_billing
            FROM fees_transaction ft
            LEFT JOIN student sx ON sx.id = ft.stdid
            WHERE COALESCE(ft.record_type, 'billing') = 'billing'
            GROUP BY ft.stdid,
                COALESCE(NULLIF(TRIM(ft.program), ''), NULLIF(TRIM(sx.scholarship_program), ''), '(Unspecified)'),
                COALESCE(NULLIF(TRIM(ft.academic_year), ''), NULLIF(TRIM(sx.scholarship_academic_year), ''), '(Unspecified)'),
                COALESCE(NULLIF(TRIM(ft.semester), ''), NULLIF(TRIM(sx.scholarship_semester), ''), '(Unspecified)'),
                COALESCE(NULLIF(TRIM(ft.batch_label), ''), '(Unspecified)'),
                COALESCE(NULLIF(TRIM(ft.region), ''), '(Unspecified)'),
                COALESCE(ft.billing_batch_id, 0)
        ) bt ON bt.stdid = m.stdid AND bt.program = m.program AND bt.academic_year = m.academic_year AND bt.semester = m.semester AND bt.batch_label = m.batch_label AND bt.region = m.region AND bt.billing_batch_id = m.billing_batch_id
        LEFT JOIN (
            SELECT
                dt.stdid,
                COALESCE(NULLIF(TRIM(dt.program), ''), NULLIF(TRIM(sy.scholarship_program), ''), '(Unspecified)') AS program,
                COALESCE(NULLIF(TRIM(dt.academic_year), ''), NULLIF(TRIM(sy.scholarship_academic_year), ''), '(Unspecified)') AS academic_year,
                COALESCE(NULLIF(TRIM(dt.semester), ''), NULLIF(TRIM(sy.scholarship_semester), ''), '(Unspecified)') AS semester,
                COALESCE(NULLIF(TRIM(dt.batch_label), ''), '(Unspecified)') AS batch_label,
                COALESCE(NULLIF(TRIM(dt.region), ''), '(Unspecified)') AS region,
                COALESCE(dt.billing_batch_id, 0) AS billing_batch_id,
                SUM(dt.disbursed_amount) AS total_disbursed
            FROM disbursed_transaction dt
            LEFT JOIN student sy ON sy.id = dt.stdid
            GROUP BY dt.stdid,
                COALESCE(NULLIF(TRIM(dt.program), ''), NULLIF(TRIM(sy.scholarship_program), ''), '(Unspecified)'),
                COALESCE(NULLIF(TRIM(dt.academic_year), ''), NULLIF(TRIM(sy.scholarship_academic_year), ''), '(Unspecified)'),
                COALESCE(NULLIF(TRIM(dt.semester), ''), NULLIF(TRIM(sy.scholarship_semester), ''), '(Unspecified)'),
                COALESCE(NULLIF(TRIM(dt.batch_label), ''), '(Unspecified)'),
                COALESCE(NULLIF(TRIM(dt.region), ''), '(Unspecified)'),
                COALESCE(dt.billing_batch_id, 0)
        ) dt ON dt.stdid = m.stdid AND dt.program = m.program AND dt.academic_year = m.academic_year AND dt.semester = m.semester AND dt.batch_label = m.batch_label AND dt.region = m.region AND dt.billing_batch_id = m.billing_batch_id
        WHERE s.delete_status = '0'";

if (count($where) > 0) {
    $sql .= ' AND ' . implode(' AND ', $where);
}

$sql .= ' ORDER BY s.sname ASC, m.program ASC, m.academic_year ASC, m.semester ASC, m.batch_label ASC, m.region ASC LIMIT 1500';

$rows = array();
$sumFees = 0;
$sumBalance = 0;
$sumPaid = 0;
$sumDisbursed = 0;
$sumDiff = 0;
$mismatchCount = 0;

$batchProgressRows = array();
$batchTotals = array(
    'batches' => 0,
    'billed_scholars' => 0,
    'finalized_scholars' => 0,
    'pending_scholars' => 0,
    'billed_total' => 0,
    'disbursed_total' => 0,
    'variance' => 0
);

if ($errorMsg === '') {
    $stmt = $conn->prepare($sql);
    if ($stmt) {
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
            $rows[] = $r;

            $fees = floatval($r['fees']);
            $balance = floatval($r['balance']);
            $paid = floatval($r['total_paid']);
            $disbursed = floatval($r['total_disbursed']);
            $diff = floatval($r['paid_vs_disbursed']);

            $sumFees += $fees;
            $sumBalance += $balance;
            $sumPaid += $paid;
            $sumDisbursed += $disbursed;
            $sumDiff += $diff;

            if (abs($diff) > 0.009) {
                $mismatchCount++;
            }
        }

        $stmt->close();
    } else {
        $errorMsg = 'Unable to load reconciliation data.';
    }

    if ($errorMsg === '') {
        $batchWhere = array();
        $batchParams = array();
        $batchTypes = '';

        if ($program !== '') {
            $batchWhere[] = 'b.program = ?';
            $batchParams[] = $program;
            $batchTypes .= 's';
        }

        if ($academicYear !== '') {
            $batchWhere[] = 'b.academic_year = ?';
            $batchParams[] = $academicYear;
            $batchTypes .= 's';
        }

        if ($semester !== '') {
            $batchWhere[] = 'b.semester LIKE ?';
            $batchParams[] = '%' . $semester . '%';
            $batchTypes .= 's';
        }

        if ($batchLabel !== '') {
            $batchWhere[] = 'b.batch_label LIKE ?';
            $batchParams[] = '%' . $batchLabel . '%';
            $batchTypes .= 's';
        }

        if ($region !== '') {
            $batchWhere[] = 'b.region LIKE ?';
            $batchParams[] = '%' . $region . '%';
            $batchTypes .= 's';
        }

        if ($billingBatchId !== '') {
            if (ctype_digit($billingBatchId)) {
                $batchWhere[] = 'b.id = ?';
                $batchParams[] = intval($billingBatchId);
                $batchTypes .= 'i';
            } else {
                $batchWhere[] = '1 = 0';
            }
        }

        $batchSql = "SELECT b.id, b.program, b.academic_year, b.semester, b.batch_label, b.region, b.billing_date,
                            b.billing_total_amount, b.scholar_count, b.status,
                            COALESCE(bt.billed_scholars, 0) AS billed_scholars,
                            COALESCE(bt.billed_total, 0) AS billed_total,
                            COALESCE(dt.finalized_scholars, 0) AS finalized_scholars,
                            COALESCE(dt.disbursed_total, 0) AS disbursed_total
                     FROM billing_batch b
                     LEFT JOIN (
                        SELECT billing_batch_id,
                               COUNT(DISTINCT stdid) AS billed_scholars,
                               SUM(paid) AS billed_total
                        FROM fees_transaction
                        WHERE COALESCE(record_type, 'billing') = 'billing' AND COALESCE(billing_batch_id, 0) > 0
                        GROUP BY billing_batch_id
                     ) bt ON bt.billing_batch_id = b.id
                     LEFT JOIN (
                        SELECT billing_batch_id,
                               COUNT(DISTINCT stdid) AS finalized_scholars,
                               SUM(disbursed_amount) AS disbursed_total
                        FROM disbursed_transaction
                        WHERE COALESCE(billing_batch_id, 0) > 0 AND COALESCE(disbursed_status, 'draft') = 'finalized'
                        GROUP BY billing_batch_id
                     ) dt ON dt.billing_batch_id = b.id";

        if (count($batchWhere) > 0) {
            $batchSql .= ' WHERE ' . implode(' AND ', $batchWhere);
        }
        $batchSql .= ' ORDER BY b.id DESC LIMIT 500';

        $batchStmt = $conn->prepare($batchSql);
        if ($batchStmt) {
            if (count($batchParams) > 0) {
                $bindBatchArgs = array($batchTypes);
                foreach ($batchParams as $k => $v) {
                    $bindBatchArgs[] = &$batchParams[$k];
                }
                call_user_func_array(array($batchStmt, 'bind_param'), $bindBatchArgs);
            }

            $batchStmt->execute();
            $batchResult = $batchStmt->get_result();
            while ($batchRow = $batchResult->fetch_assoc()) {
                $expectedScholars = max(intval($batchRow['scholar_count']), intval($batchRow['billed_scholars']));
                $finalizedScholars = intval($batchRow['finalized_scholars']);
                $pendingScholars = max(0, $expectedScholars - $finalizedScholars);

                $billedTotal = floatval($batchRow['billed_total']);
                $disbursedTotal = floatval($batchRow['disbursed_total']);
                $variance = $billedTotal - $disbursedTotal;
                $progressPct = $expectedScholars > 0 ? (($finalizedScholars / $expectedScholars) * 100) : 0;

                $batchRow['expected_scholars'] = $expectedScholars;
                $batchRow['pending_scholars'] = $pendingScholars;
                $batchRow['variance'] = $variance;
                $batchRow['progress_pct'] = $progressPct;
                $batchProgressRows[] = $batchRow;

                $batchTotals['billed_scholars'] += $expectedScholars;
                $batchTotals['finalized_scholars'] += $finalizedScholars;
                $batchTotals['pending_scholars'] += $pendingScholars;
                $batchTotals['billed_total'] += $billedTotal;
                $batchTotals['disbursed_total'] += $disbursedTotal;
                $batchTotals['variance'] += $variance;
            }
            $batchStmt->close();

            $batchTotals['batches'] = count($batchProgressRows);
        } else {
            $errorMsg = 'Unable to load batch progress metrics.';
        }
    }
}
?>
<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Billing vs Disbursed Reconciliation</title>
    <link href="css/bootstrap.css" rel="stylesheet" />
    <link href="css/font-awesome.css" rel="stylesheet" />
    <link href="css/basic.css" rel="stylesheet" />
    <link href="css/custom.css" rel="stylesheet" />
    <link href="css/datatable/datatable.css" rel="stylesheet" />
    <link href='http://fonts.googleapis.com/css?family=Open+Sans' rel='stylesheet' type='text/css' />
    <script src="js/jquery-1.10.2.js"></script>
    <script src="js/dataTable/jquery.dataTables.min.js"></script>
</head>
<?php include("php/header.php"); ?>
<div id="page-wrapper">
    <div id="page-inner">
        <div class="row">
            <div class="col-md-12">
                <h1 class="page-head-line">Billing vs Disbursed Reconciliation
                    <a href="disbursed_report.php" class="btn btn-primary btn-sm pull-right" style="border-radius:0%; margin-left:8px;">Disbursed Report</a>
                    <a href="fees.php" class="btn btn-success btn-sm pull-right" style="border-radius:0%;">Billing Report</a>
                </h1>
            </div>
        </div>

        <?php if ($errorMsg !== '') { ?>
            <div class="alert alert-danger"><?php echo e($errorMsg); ?></div>
        <?php } ?>

        <div class="panel panel-default">
            <div class="panel-heading">Search Filters</div>
            <div class="panel-body">
                <form method="get" action="reconciliation_report.php" class="form-inline" role="form">
                    <div class="form-group" style="margin-bottom:8px;">
                        <input type="text" name="student" class="form-control" placeholder="Student name/contact/id" value="<?php echo e($student); ?>" />
                    </div>
                    <div class="form-group" style="margin-bottom:8px; margin-left:6px;">
                        <select name="program" class="form-control">
                            <option value="">Any Program</option>
                            <?php foreach ($programOptions as $optProgram) { ?>
                                <option value="<?php echo e($optProgram); ?>" <?php echo ($program === $optProgram) ? 'selected="selected"' : ''; ?>><?php echo e($optProgram); ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:8px; margin-left:6px;">
                        <select name="academic_year" class="form-control">
                            <option value="">Any Academic Year</option>
                            <?php foreach ($academicYearOptions as $optYear) { ?>
                                <option value="<?php echo e($optYear); ?>" <?php echo ($academicYear === $optYear) ? 'selected="selected"' : ''; ?>><?php echo e($optYear); ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:8px; margin-left:6px;">
                        <input type="text" name="semester" class="form-control" placeholder="Semester" value="<?php echo e($semester); ?>" />
                    </div>
                    <div class="form-group" style="margin-bottom:8px; margin-left:6px;">
                        <input type="text" name="batch_label" class="form-control" placeholder="Batch" value="<?php echo e($batchLabel); ?>" />
                    </div>
                    <div class="form-group" style="margin-bottom:8px; margin-left:6px;">
                        <input type="text" name="region" class="form-control" placeholder="Region" value="<?php echo e($region); ?>" />
                    </div>
                    <div class="form-group" style="margin-bottom:8px; margin-left:6px;">
                        <input type="text" name="billing_batch_id" class="form-control" placeholder="Batch ID" value="<?php echo e($billingBatchId); ?>" />
                    </div>
                    <div class="checkbox" style="margin-left:8px; margin-right:10px; margin-bottom:8px;">
                        <label>
                            <input type="checkbox" name="mismatch_only" value="1" <?php echo $mismatchOnly === '1' ? 'checked' : ''; ?> />
                            Show mismatch only
                        </label>
                    </div>
                    <button type="submit" class="btn btn-success btn-sm" style="border-radius:0%; margin-bottom:8px;">Filter</button>
                    <a href="reconciliation_report.php" class="btn btn-danger btn-sm" style="border-radius:0%; margin-bottom:8px;">Reset</a>
                </form>
            </div>
        </div>

        <div class="row" style="margin-bottom:15px;">
            <div class="col-md-12">
                <div class="alert alert-info" style="margin-bottom:0;">
                    Matched Rows: <strong><?php echo count($rows); ?></strong> |
                    Mismatches: <strong><?php echo intval($mismatchCount); ?></strong> |
                    Fees Total: <strong><?php echo number_format($sumFees, 2); ?></strong> |
                    Balance Total: <strong><?php echo number_format($sumBalance, 2); ?></strong> |
                    Billing Total: <strong><?php echo number_format($sumPaid, 2); ?></strong> |
                    Disbursed Total: <strong><?php echo number_format($sumDisbursed, 2); ?></strong> |
                    Paid - Disbursed: <strong><?php echo number_format($sumDiff, 2); ?></strong>
                </div>
            </div>
        </div>

        <?php if (count($batchProgressRows) > 0) { ?>
            <div class="row" style="margin-bottom:15px;">
                <div class="col-md-12">
                    <div class="alert alert-warning" style="margin-bottom:0;">
                        Batch Rows: <strong><?php echo intval($batchTotals['batches']); ?></strong> |
                        Scholars Billed: <strong><?php echo intval($batchTotals['billed_scholars']); ?></strong> |
                        Scholars Finalized: <strong><?php echo intval($batchTotals['finalized_scholars']); ?></strong> |
                        Scholars Pending: <strong><?php echo intval($batchTotals['pending_scholars']); ?></strong> |
                        Billed Total: <strong><?php echo number_format($batchTotals['billed_total'], 2); ?></strong> |
                        Disbursed Total: <strong><?php echo number_format($batchTotals['disbursed_total'], 2); ?></strong> |
                        Variance: <strong><?php echo number_format($batchTotals['variance'], 2); ?></strong>
                    </div>
                </div>
            </div>

            <div class="panel panel-default">
                <div class="panel-heading">Batch Progress (Billing vs Finalized Disbursed)</div>
                <div class="panel-body table-responsive">
                    <table class="table table-striped table-bordered" id="batchProgressTable">
                        <thead>
                            <tr>
                                <th>Batch ID</th>
                                <th>Program</th>
                                <th>Academic Year</th>
                                <th>Semester</th>
                                <th>Batch</th>
                                <th>Region</th>
                                <th>Billing Date</th>
                                <th>Billed Scholars</th>
                                <th>Finalized</th>
                                <th>Pending</th>
                                <th>Billed Total</th>
                                <th>Disbursed Total</th>
                                <th>Variance</th>
                                <th>Progress</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($batchProgressRows as $batchRow) { ?>
                                <?php
                                $expected = intval($batchRow['expected_scholars']);
                                $finalized = intval($batchRow['finalized_scholars']);
                                $pending = intval($batchRow['pending_scholars']);
                                $progress = floatval($batchRow['progress_pct']);

                                $statusLabel = 'Open';
                                $statusClass = 'label-default';
                                if ($expected > 0 && $pending === 0) {
                                    $statusLabel = 'Completed';
                                    $statusClass = 'label-success';
                                } elseif ($finalized > 0) {
                                    $statusLabel = 'In Progress';
                                    $statusClass = 'label-warning';
                                }
                                ?>
                                <tr>
                                    <td><?php echo e($batchRow['id']); ?></td>
                                    <td><?php echo e($batchRow['program']); ?></td>
                                    <td><?php echo e($batchRow['academic_year']); ?></td>
                                    <td><?php echo e($batchRow['semester']); ?></td>
                                    <td><?php echo e($batchRow['batch_label']); ?></td>
                                    <td><?php echo e($batchRow['region']); ?></td>
                                    <td><?php echo e($batchRow['billing_date']); ?></td>
                                    <td><?php echo $expected; ?></td>
                                    <td><?php echo $finalized; ?></td>
                                    <td><?php echo $pending; ?></td>
                                    <td><?php echo number_format(floatval($batchRow['billed_total']), 2); ?></td>
                                    <td><?php echo number_format(floatval($batchRow['disbursed_total']), 2); ?></td>
                                    <td><?php echo number_format(floatval($batchRow['variance']), 2); ?></td>
                                    <td><?php echo number_format($progress, 2); ?>%</td>
                                    <td><span class="label <?php echo $statusClass; ?>"><?php echo e($statusLabel); ?></span></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php } ?>

        <div class="panel panel-default">
            <div class="panel-heading">Per Student / Program / Academic Year / Semester / Batch / Region Reconciliation</div>
            <div class="panel-body table-responsive">
                <table class="table table-striped table-bordered" id="reconcileTable">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Contact</th>
                            <th>Program</th>
                            <th>Academic Year</th>
                            <th>Semester</th>
                            <th>Batch</th>
                            <th>Region</th>
                            <th>Batch ID</th>
                            <th>Fees</th>
                            <th>Balance</th>
                            <th>Billing Total</th>
                            <th>Disbursed</th>
                            <th>Paid - Disbursed</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row) { ?>
                            <?php
                            $diff = floatval($row['paid_vs_disbursed']);
                            $isMismatch = abs($diff) > 0.009;
                            ?>
                            <tr>
                                <td><?php echo e(($row['sname'] !== '' ? $row['sname'] : 'Unknown') . ' (' . $row['id'] . ')'); ?></td>
                                <td><?php echo e($row['contact']); ?></td>
                                <td><?php echo e($row['program']); ?></td>
                                <td><?php echo e($row['academic_year']); ?></td>
                                <td><?php echo e($row['semester']); ?></td>
                                <td><?php echo e($row['batch_label']); ?></td>
                                <td><?php echo e($row['region']); ?></td>
                                <td><?php echo e($row['billing_batch_id']); ?></td>
                                <td><?php echo number_format(floatval($row['fees']), 2); ?></td>
                                <td><?php echo number_format(floatval($row['balance']), 2); ?></td>
                                <td><?php echo number_format(floatval($row['total_paid']), 2); ?></td>
                                <td><?php echo number_format(floatval($row['total_disbursed']), 2); ?></td>
                                <td><?php echo number_format($diff, 2); ?></td>
                                <td><?php echo $isMismatch ? '<span class="label label-warning">Mismatch</span>' : '<span class="label label-success">Aligned</span>'; ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<script src="js/bootstrap.js"></script>
<script src="js/jquery.metisMenu.js"></script>
<script src="js/custom1.js"></script>
<script type="text/javascript">
$(document).ready(function () {
    $('#reconcileTable').dataTable({
        'sPaginationType': 'full_numbers',
        'bLengthChange': false
    });

    if ($('#batchProgressTable').length) {
        $('#batchProgressTable').dataTable({
            'sPaginationType': 'full_numbers',
            'bLengthChange': false
        });
    }
});
</script>
</body>
</html>
