<?php $page='fees';
include("php/dbconnect.php");
include("php/checklogin.php");

function db_add_index_if_missing_local($conn, $table, $indexName, $indexSql)
{
    $tableEsc = $conn->real_escape_string($table);
    $indexEsc = $conn->real_escape_string($indexName);
    $exists = $conn->query("SHOW INDEX FROM `{$tableEsc}` WHERE Key_name = '{$indexEsc}'");
    if ($exists && $exists->num_rows > 0) {
        $exists->free();
        return true;
    }
    if ($exists) {
        $exists->free();
    }

    return $conn->query("ALTER TABLE `{$tableEsc}` {$indexSql}") === true;
}

function ensure_billing_batch_schema($conn)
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

    db_add_index_if_missing_local($conn, 'billing_batch', 'idx_program_term', "ADD KEY idx_program_term (program, academic_year, semester)");
    db_add_index_if_missing_local($conn, 'billing_batch', 'idx_batch_region', "ADD KEY idx_batch_region (batch_label, region)");
    ensure_billing_program_batch_refs($conn);

    return $ok;
}

function ensure_billing_entry_schema($conn)
{
    db_add_column_if_missing($conn, 'fees_transaction', 'record_type', "VARCHAR(20) NOT NULL DEFAULT 'billing'");
    db_add_column_if_missing($conn, 'fees_transaction', 'program', "VARCHAR(150) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'semester', "VARCHAR(60) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'academic_year', "VARCHAR(30) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'batch_label', "VARCHAR(60) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'region', "VARCHAR(100) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'billing_batch_id', "INT(11) DEFAULT NULL");
    db_add_column_if_missing($conn, 'fees_transaction', 'signed_billing_doc', "VARCHAR(255) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'conflict_status', "VARCHAR(40) NOT NULL DEFAULT 'none'");
    db_add_column_if_missing($conn, 'fees_transaction', 'conflict_note', "VARCHAR(255) NOT NULL DEFAULT ''");

    ensure_billing_batch_schema($conn);

    return true;
}

function ensure_disbursed_table_for_billing_entry($conn)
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
        KEY idx_batch_link (billing_batch_id),
        UNIQUE KEY uk_batch_student (billing_batch_id, stdid)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $ok = ($conn->query($sql) === true);
    db_add_column_if_missing($conn, 'disbursed_transaction', 'attachment_file', "VARCHAR(255) DEFAULT ''");
    db_add_column_if_missing($conn, 'disbursed_transaction', 'batch_label', "VARCHAR(60) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'disbursed_transaction', 'region', "VARCHAR(100) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'disbursed_transaction', 'billing_batch_id', "INT(11) DEFAULT NULL");
    db_add_column_if_missing($conn, 'disbursed_transaction', 'disbursed_status', "VARCHAR(20) NOT NULL DEFAULT 'draft'");

    db_add_index_if_missing_local($conn, 'disbursed_transaction', 'idx_batch_link', "ADD KEY idx_batch_link (billing_batch_id)");
    db_add_index_if_missing_local($conn, 'disbursed_transaction', 'uk_batch_student', "ADD UNIQUE KEY uk_batch_student (billing_batch_id, stdid)");

    return $ok;
}

function normalize_compare_value($value)
{
    $normalized = strtolower(trim((string)$value));
    $normalized = preg_replace('/\s+/', ' ', $normalized);
    return $normalized;
}

function build_scholarship_conflict_note_entry($batchProgramLabel, $studentProgramLabel)
{
    $batchProgramLabel = trim((string)$batchProgramLabel);
    $studentProgramLabel = trim((string)$studentProgramLabel);
    if ($batchProgramLabel === '') {
        $batchProgramLabel = 'N/A';
    }
    if ($studentProgramLabel === '') {
        $studentProgramLabel = 'N/A';
    }

    return 'Student already assigned to scholarship "' . $studentProgramLabel . '", but this billing batch is "' . $batchProgramLabel . '".';
}

function parse_date_value_entry($value)
{
    if ($value === '') {
        return '';
    }

    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return '';
    }

    return date('Y-m-d', $timestamp);
}

function store_signed_billing_doc_entry($file)
{
    if (!isset($file) || !isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        return '';
    }

    $allowed = array('pdf', 'jpg', 'jpeg', 'png');
    $original = isset($file['name']) ? strtolower($file['name']) : '';
    $ext = pathinfo($original, PATHINFO_EXTENSION);
    if (!in_array($ext, $allowed, true)) {
        return '';
    }

    $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'billing_docs';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true)) {
        return '';
    }

    $safeName = 'billing_entry_' . date('Ymd_His') . '_' . mt_rand(1000, 9999) . '.' . $ext;
    $targetPath = $uploadDir . DIRECTORY_SEPARATOR . $safeName;
    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        return '';
    }

    return 'uploads/billing_docs/' . $safeName;
}

function recalc_student_balance_for_billing($conn, $sid)
{
    $sumStmt = $conn->prepare("SELECT fees, SUM(ft.paid) as totalpaid FROM student s LEFT JOIN fees_transaction ft ON ft.stdid = s.id AND COALESCE(ft.record_type, 'billing') = 'billing' WHERE s.id = ? GROUP BY s.fees");
    $updateStmt = $conn->prepare("UPDATE student SET balance = ? WHERE id = ?");

    if (!$sumStmt || !$updateStmt) {
        if ($sumStmt) {
            $sumStmt->close();
        }
        if ($updateStmt) {
            $updateStmt->close();
        }
        return false;
    }

    $sumStmt->bind_param('i', $sid);
    $sumStmt->execute();
    $sumResult = $sumStmt->get_result();
    $sumData = $sumResult->fetch_assoc();

    $fees = isset($sumData['fees']) ? floatval($sumData['fees']) : 0;
    $totalPaid = isset($sumData['totalpaid']) ? floatval($sumData['totalpaid']) : 0;
    $newBalance = max(0, $fees - $totalPaid);

    $updateStmt->bind_param('di', $newBalance, $sid);
    $ok = $updateStmt->execute();

    $sumStmt->close();
    $updateStmt->close();

    return $ok;
}

function parse_grantee_csv($tmpPath, $conn, $expectedProgram)
{
    $result = array(
        'rows' => array(),
        'errors' => array(),
        'conflicts' => 0,
        'total_amount' => 0
    );

    $handle = fopen($tmpPath, 'r');
    if (!$handle) {
        $result['errors'][] = 'Unable to read grantee list CSV.';
        return $result;
    }

    $headers = fgetcsv($handle);
    if (!$headers) {
        fclose($handle);
        $result['errors'][] = 'Grantee list CSV is empty.';
        return $result;
    }

    $map = array();
    foreach ($headers as $idx => $h) {
        $map[strtolower(trim($h))] = $idx;
    }

    $sidIdx = null;
    foreach (array('student_id', 'stdid', 'studentid', 'id') as $key) {
        if (isset($map[$key])) {
            $sidIdx = $map[$key];
            break;
        }
    }

    $amountIdx = null;
    foreach (array('billing_amount', 'amount', 'approved_amount') as $key) {
        if (isset($map[$key])) {
            $amountIdx = $map[$key];
            break;
        }
    }

    $remarkIdx = null;
    foreach (array('billing_remark', 'remark', 'remarks') as $key) {
        if (isset($map[$key])) {
            $remarkIdx = $map[$key];
            break;
        }
    }

    $yearIdx = null;
    foreach (array('year', 'year_level', 'grade', 'level') as $key) {
        if (isset($map[$key])) {
            $yearIdx = $map[$key];
            break;
        }
    }

    if ($sidIdx === null || $amountIdx === null) {
        fclose($handle);
        $result['errors'][] = 'Grantee CSV must include student_id and billing_amount columns.';
        return $result;
    }

    $expectedProgramNormalized = normalize_compare_value($expectedProgram);
    $expectedProgramLabel = trim((string)$expectedProgram);
    $studentByIdStmt = $conn->prepare("SELECT id, delete_status,
        COALESCE(NULLIF(TRIM(scholarship_program), ''), NULLIF(TRIM(degree_program), ''), '') AS student_program,
        COALESCE(NULLIF(TRIM(year_level), ''), NULLIF(TRIM(grade), ''), '') AS student_year_level
        FROM student WHERE id = ? LIMIT 1");
    $studentByNoStmt = $conn->prepare("SELECT id, delete_status,
        COALESCE(NULLIF(TRIM(scholarship_program), ''), NULLIF(TRIM(degree_program), ''), '') AS student_program,
        COALESCE(NULLIF(TRIM(year_level), ''), NULLIF(TRIM(grade), ''), '') AS student_year_level
        FROM student WHERE student_id_no = ? LIMIT 1");
    $line = 1;
    while (($r = fgetcsv($handle)) !== false) {
        $line++;

        if (count(array_filter($r, function ($v) {
            return trim((string)$v) !== '';
        })) === 0) {
            continue;
        }

        $sid = isset($r[$sidIdx]) ? trim((string)$r[$sidIdx]) : '';
        $amount = isset($r[$amountIdx]) ? trim((string)$r[$amountIdx]) : '';
        $remark = ($remarkIdx !== null && isset($r[$remarkIdx])) ? trim((string)$r[$remarkIdx]) : '';
        $csvYearLevel = ($yearIdx !== null && isset($r[$yearIdx])) ? trim((string)$r[$yearIdx]) : '';

        $rowErrors = array();
        if ($sid === '') {
            $rowErrors[] = 'student_id is required';
        }
        if (!is_numeric($amount) || floatval($amount) <= 0) {
            $rowErrors[] = 'billing_amount must be > 0';
        }

        $resolvedSid = 0;
        $isConflict = false;
        $conflictNote = '';
        if (count($rowErrors) === 0) {
            $studentData = null;
            if (ctype_digit($sid) && $studentByIdStmt) {
                $sidInt = intval($sid);
                $studentByIdStmt->bind_param('i', $sidInt);
                $studentByIdStmt->execute();
                $studentResult = $studentByIdStmt->get_result();
                $studentData = $studentResult->fetch_assoc();
            }

            if (!$studentData && $studentByNoStmt) {
                $studentByNoStmt->bind_param('s', $sid);
                $studentByNoStmt->execute();
                $studentResult = $studentByNoStmt->get_result();
                $studentData = $studentResult->fetch_assoc();
            }

            if (!$studentData) {
                $rowErrors[] = 'Student not found';
            } elseif ($studentData['delete_status'] !== '0') {
                $rowErrors[] = 'Student is inactive';
            } else {
                $resolvedSid = intval($studentData['id']);
                $studentProgramRaw = trim((string)$studentData['student_program']);
                $studentProgram = normalize_compare_value($studentProgramRaw);
                if ($studentProgram === '') {
                    $rowErrors[] = 'Student has no assigned scholarship/degree program';
                } elseif ($studentProgram !== $expectedProgramNormalized) {
                    $isConflict = true;
                    $conflictNote = build_scholarship_conflict_note_entry($expectedProgramLabel, $studentProgramRaw);
                }

                if ($csvYearLevel !== '') {
                    $studentYearLevel = normalize_compare_value($studentData['student_year_level']);
                    if ($studentYearLevel === '') {
                        $rowErrors[] = 'Student has no year level';
                    } elseif (normalize_compare_value($csvYearLevel) !== $studentYearLevel) {
                        $rowErrors[] = 'Student year level does not match CSV year';
                    }
                }
            }
        }

        if (count($rowErrors) > 0) {
            $lineLabel = 'Line ' . $line;
            if ($sid !== '') {
                $lineLabel .= ' [student_id: ' . $sid . ']';
            }
            $result['errors'][] = $lineLabel . ': ' . implode(', ', $rowErrors);
            continue;
        }

        $amountFloat = floatval($amount);
        $result['rows'][] = array(
            'sid' => $resolvedSid,
            'amount' => $amountFloat,
            'remark' => $remark,
            'is_conflict' => $isConflict,
            'conflict_note' => $conflictNote
        );
        $result['total_amount'] += $amountFloat;
        if ($isConflict) {
            $result['conflicts']++;
        }
    }

    if ($studentByIdStmt) {
        $studentByIdStmt->close();
    }
    if ($studentByNoStmt) {
        $studentByNoStmt->close();
    }
    fclose($handle);

    if (count($result['rows']) === 0 && count($result['errors']) === 0) {
        $result['errors'][] = 'No valid grantee rows found in CSV.';
    }

    return $result;
}

ensure_billing_entry_schema($conn);
$disbursedTableReady = ensure_disbursed_table_for_billing_entry($conn);

$statusType = '';
$statusMessage = '';

$program = '';
$semester = '';
$academicYear = '';
$batchLabel = '';
$region = '';
$billingDate = '';
$billingAmount = '';

if (isset($_POST['save_billing_entry'])) {
    $program = isset($_POST['program']) ? trim($_POST['program']) : '';
    $semester = isset($_POST['semester']) ? trim($_POST['semester']) : '';
    $academicYear = isset($_POST['academic_year']) ? trim($_POST['academic_year']) : '';
    $batchLabel = isset($_POST['batch_label']) ? trim($_POST['batch_label']) : '';
    $region = isset($_POST['region']) ? trim($_POST['region']) : '';
    $billingDate = isset($_POST['billing_date']) ? trim($_POST['billing_date']) : '';
    $billingAmount = isset($_POST['billing_amount']) ? trim($_POST['billing_amount']) : '';

    if (!csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '')) {
        $statusType = 'danger';
        $statusMessage = 'Invalid request token. Please refresh and try again.';
    } elseif (!$disbursedTableReady) {
        $statusType = 'danger';
        $statusMessage = 'Unable to prepare Billing and Disbursed tables.';
    } elseif ($program === '' || $semester === '' || $academicYear === '' || $batchLabel === '' || $region === '' || $billingDate === '' || $billingAmount === '') {
        $statusType = 'danger';
        $statusMessage = 'Program, academic year, semester, batch, region, billing date, and billing amount are required.';
    } elseif (!is_numeric($billingAmount) || floatval($billingAmount) <= 0) {
        $statusType = 'danger';
        $statusMessage = 'Billing amount must be a number greater than 0.';
    } elseif (!isset($_FILES['grantee_csv']) || $_FILES['grantee_csv']['error'] !== UPLOAD_ERR_OK) {
        $statusType = 'danger';
        $statusMessage = 'Please upload a valid grantee CSV file.';
    } else {
        $normalizedDate = parse_date_value_entry($billingDate);
        if ($normalizedDate === '') {
            $statusType = 'danger';
            $statusMessage = 'Billing date must be a valid date.';
        } else {
            $billingDate = $normalizedDate;
        }

        if ($statusType !== 'danger') {
            $parsed = parse_grantee_csv($_FILES['grantee_csv']['tmp_name'], $conn, $program);
            if (count($parsed['errors']) > 0) {
                $statusType = 'danger';
                $statusMessage = implode(' | ', $parsed['errors']);
            } else {
                $headerAmount = floatval($billingAmount);
                if (abs($parsed['total_amount'] - $headerAmount) > 0.01) {
                    $statusType = 'danger';
                    $statusMessage = 'Billing amount does not match sum of grantee billing_amount values.';
                } else {
                    $signedDocPath = store_signed_billing_doc_entry(isset($_FILES['signed_billing_doc']) ? $_FILES['signed_billing_doc'] : null);
                    $insertBatchStmt = $conn->prepare("INSERT INTO billing_batch(program, academic_year, semester, batch_label, region, billing_date, billing_total_amount, scholar_count, signed_billing_doc, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'open', ?)");
                    $insertStmt = $conn->prepare("INSERT INTO fees_transaction(stdid, submitdate, transcation_remark, paid, record_type, program, semester, academic_year, batch_label, region, billing_batch_id, signed_billing_doc, conflict_status, conflict_note) VALUES (?, ?, ?, ?, 'billing', ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $insertDraftDisbursedStmt = $conn->prepare("INSERT INTO disbursed_transaction(stdid, program, semester, academic_year, batch_label, region, billing_batch_id, disbursed_date, disbursed_amount, ada_no, or_no, or_date, attachment_note, attachment_file, remarks, created_by, disbursed_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, '', '', NULL, '', '', ?, ?, 'draft')");

                    if (!$insertBatchStmt || !$insertStmt || !$insertDraftDisbursedStmt) {
                        $statusType = 'danger';
                        $statusMessage = 'Unable to prepare billing statements.';
                    } else {
                        $conn->begin_transaction();
                        try {
                            $createdBy = isset($_SESSION['rainbow_uid']) ? intval($_SESSION['rainbow_uid']) : 0;
                            $scholarCount = count($parsed['rows']);
                            $insertBatchStmt->bind_param('ssssssdisi', $program, $academicYear, $semester, $batchLabel, $region, $billingDate, $headerAmount, $scholarCount, $signedDocPath, $createdBy);
                            if (!$insertBatchStmt->execute()) {
                                throw new Exception('Unable to create billing batch record.');
                            }
                            $billingBatchId = intval($insertBatchStmt->insert_id);
                            $programBatchRef = assign_billing_program_batch_ref($conn, $billingBatchId, $program);
                            if ($programBatchRef === '') {
                                throw new Exception('Unable to assign billing program identifier.');
                            }

                            foreach ($parsed['rows'] as $row) {
                                $sid = intval($row['sid']);
                                $amount = floatval($row['amount']);
                                $rowRemark = trim($row['remark']);
                                $remark = $rowRemark !== '' ? $rowRemark : 'Billing claim import';
                                $docPath = $signedDocPath;
                                $isConflict = !empty($row['is_conflict']);
                                $conflictStatus = $isConflict ? 'scholarship_conflict' : 'none';
                                $conflictNote = trim((string)$row['conflict_note']);
                                if ($isConflict && $conflictNote === '') {
                                    $conflictNote = 'Scholarship conflict detected during billing entry import.';
                                }

                                $insertStmt->bind_param('issdsssssisss', $sid, $billingDate, $remark, $amount, $program, $semester, $academicYear, $batchLabel, $region, $billingBatchId, $docPath, $conflictStatus, $conflictNote);
                                if (!$insertStmt->execute()) {
                                    throw new Exception('Unable to save billing row for student ' . $sid . '.');
                                }

                                $insertDraftDisbursedStmt->bind_param('isssssisdsi', $sid, $program, $semester, $academicYear, $batchLabel, $region, $billingBatchId, $billingDate, $amount, $remark, $createdBy);
                                if (!$insertDraftDisbursedStmt->execute()) {
                                    throw new Exception('Unable to create draft disbursed row for student ' . $sid . '.');
                                }

                                if (!recalc_student_balance_for_billing($conn, $sid)) {
                                    throw new Exception('Unable to recalculate balance for student ' . $sid . '.');
                                }
                            }

                            $conn->commit();
                            $statusType = 'success';
                            $statusMessage = 'Billing entry saved. Program Billing ID: ' . $programBatchRef . ' (Batch ID: ' . $billingBatchId . '). Grantees: ' . count($parsed['rows']) . '. Conflict-flagged rows: ' . intval(isset($parsed['conflicts']) ? $parsed['conflicts'] : 0) . '. Total amount: ' . number_format($parsed['total_amount'], 2) . '. Draft disbursed rows created.';
                        } catch (Exception $e) {
                            $conn->rollback();
                            $statusType = 'danger';
                            $statusMessage = 'Failed to save billing entry: ' . $e->getMessage();
                        }

                        $insertBatchStmt->close();
                        $insertStmt->close();
                        $insertDraftDisbursedStmt->close();
                    }
                }
            }
        }
    }
}

if ($academicYear === '') {
	$academicYear = get_default_academic_year($conn);
}
$academicYearOptions = get_academic_year_options($conn);
if ($academicYear !== '' && !in_array($academicYear, $academicYearOptions, true)) {
	array_unshift($academicYearOptions, $academicYear);
}
$semesterOptions = get_semester_options();
if ($semester !== '' && !in_array($semester, $semesterOptions, true)) {
	array_unshift($semesterOptions, $semester);
}
$programOptions = get_program_options($conn);
if ($program !== '' && !in_array($program, $programOptions, true)) {
    array_unshift($programOptions, $program);
}
?>
<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Billing Entry</title>
    <link href="css/bootstrap.css" rel="stylesheet" />
    <link href="css/font-awesome.css" rel="stylesheet" />
    <link href="css/basic.css" rel="stylesheet" />
    <link href="css/custom.css" rel="stylesheet" />
</head>
<?php include("php/header.php"); ?>
<div id="page-wrapper">
    <div id="page-inner">
        <div class="row">
            <div class="col-md-12">
                <h1 class="page-head-line">Billing Entry
                    <a href="fees.php" class="btn btn-success btn-sm pull-right" style="border-radius:0%">Back to Billing</a>
                </h1>
            </div>
        </div>

        <?php if ($statusMessage !== '') { ?>
            <div class="alert alert-<?php echo e($statusType); ?>"><?php echo e($statusMessage); ?></div>
        <?php } ?>

        <div class="panel panel-default">
            <div class="panel-heading">Create Billing Record (Program/AY/Semester/Batch/Region)</div>
            <div class="panel-body">
                <p>Grantee CSV required columns: <strong>student_id</strong>, <strong>billing_amount</strong>. Optional: <strong>name</strong>, <strong>course</strong>, <strong>year</strong>, billing_remark.</p>
                <form action="billing_entry.php" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>" />

                    <div class="row">
                        <div class="col-md-3 form-group">
                            <label>Scholarship Program</label>
                            <select name="program" class="form-control" required>
                                <option value="">Select Program</option>
                                <?php foreach ($programOptions as $optProgram) { ?>
                                    <option value="<?php echo e($optProgram); ?>" <?php echo ($program === $optProgram) ? 'selected="selected"' : ''; ?>><?php echo e($optProgram); ?></option>
                                <?php } ?>
                            </select>
                            <a href="program.php?action=add" class="btn btn-link btn-xs" style="padding-left:0;">Add Program</a>
                        </div>
                        <div class="col-md-3 form-group">
                            <label>Academic Year</label>
                            <select name="academic_year" class="form-control" required>
                                <option value="">Select Academic Year</option>
                                <?php foreach ($academicYearOptions as $optYear) { ?>
                                    <option value="<?php echo e($optYear); ?>" <?php echo ($academicYear === $optYear) ? 'selected="selected"' : ''; ?>><?php echo e($optYear); ?></option>
                                <?php } ?>
                            </select>
                            <a href="academic_year.php?action=add" class="btn btn-link btn-xs" style="padding-left:0;">Add Academic Year</a>
                        </div>
                        <div class="col-md-2 form-group">
                            <label>Semester</label>
                            <select name="semester" class="form-control" required>
                                <option value="">Select Semester</option>
                                <?php foreach ($semesterOptions as $optSemester) { ?>
                                    <option value="<?php echo e($optSemester); ?>" <?php echo ($semester === $optSemester) ? 'selected="selected"' : ''; ?>><?php echo e($optSemester); ?></option>
                                <?php } ?>
                            </select>
                        </div>
                        <div class="col-md-2 form-group">
                            <label>Batch</label>
                            <input type="text" name="batch_label" class="form-control" value="<?php echo e($batchLabel); ?>" required />
                        </div>
                        <div class="col-md-2 form-group">
                            <label>Region</label>
                            <input type="text" name="region" class="form-control" value="<?php echo e($region); ?>" required />
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-3 form-group">
                            <label>Billing Date</label>
                            <input type="date" name="billing_date" class="form-control" value="<?php echo e($billingDate); ?>" required />
                        </div>
                        <div class="col-md-3 form-group">
                            <label>Billing Amount (Total)</label>
                            <input type="number" step="0.01" min="0.01" name="billing_amount" class="form-control" value="<?php echo e($billingAmount); ?>" required />
                        </div>
                        <div class="col-md-3 form-group">
                            <label>Grantees List CSV</label>
                            <input type="file" name="grantee_csv" class="form-control" accept=".csv" required />
                        </div>
                        <div class="col-md-3 form-group">
                            <label>Signed Billing Document</label>
                            <input type="file" name="signed_billing_doc" class="form-control" accept=".pdf,.jpg,.jpeg,.png" />
                        </div>
                    </div>

                    <button type="submit" name="save_billing_entry" class="btn btn-primary" style="border-radius:0%">Save Billing Entry</button>
                </form>
            </div>
        </div>
    </div>
</div>
<script src="js/jquery-1.10.2.js"></script>
<script src="js/bootstrap.js"></script>
<script src="js/jquery.metisMenu.js"></script>
<script src="js/custom1.js"></script>
</body>
</html>
