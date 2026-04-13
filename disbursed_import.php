<?php $page='disbursed';
include("php/dbconnect.php");
include("php/checklogin.php");

if (isset($_GET['download_template']) && $_GET['download_template'] === '1') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="disbursed_import_template.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, array('student_id', 'name', 'course', 'amount_received', 'remarks'));
    fputcsv($out, array('5', 'Juan Dela Cruz', 'BSIT', '2500', 'March release'));
    fclose($out);
    exit;
}

$summary = array(
    'total' => 0,
    'valid' => 0,
    'invalid' => 0,
    'imported' => 0,
    'synced_billing' => 0,
    'errors' => array()
);
$rows = array();
$statusMessage = '';
$statusType = '';
$syncBillingSelected = !isset($_POST['sync_billing']) || $_POST['sync_billing'] === '1';
$billingBatchId = isset($_POST['billing_batch_id']) ? intval($_POST['billing_batch_id']) : (isset($_GET['billing_batch_id']) ? intval($_GET['billing_batch_id']) : 0);
$selectedBatch = null;
$disbursedDateInput = isset($_POST['disbursed_date']) ? trim($_POST['disbursed_date']) : '';
$disbursedAmountTotalInput = isset($_POST['disbursed_amount_total']) ? trim($_POST['disbursed_amount_total']) : '';
$adaNoInput = isset($_POST['ada_no']) ? trim($_POST['ada_no']) : '';
$orNoInput = isset($_POST['or_no']) ? trim($_POST['or_no']) : '';
$orDateInput = isset($_POST['or_date']) ? trim($_POST['or_date']) : '';
$attachmentNoteInput = isset($_POST['attachment_note']) ? trim($_POST['attachment_note']) : '';
$modeInput = isset($_POST['mode']) ? trim($_POST['mode']) : 'preview';
$dateOnAdaDetailsInput = isset($_POST['date_on_ada_details']) ? trim($_POST['date_on_ada_details']) : '';
$adminCostInput = isset($_POST['admin_cost']) ? trim($_POST['admin_cost']) : '';
$deadlineOfLiquidationInput = isset($_POST['deadline_of_liquidation']) ? trim($_POST['deadline_of_liquidation']) : '';
$batchRemarksInput = isset($_POST['batch_remarks']) ? trim($_POST['batch_remarks']) : '';
$currentStatusStudentsDisbursed = 0;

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

    return ($ok === true);
}

function ensure_disbursed_table($conn)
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

    $ok = $conn->query($sql) === true;
    db_add_column_if_missing($conn, 'disbursed_transaction', 'attachment_file', "VARCHAR(255) DEFAULT ''");
    db_add_column_if_missing($conn, 'disbursed_transaction', 'batch_label', "VARCHAR(60) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'disbursed_transaction', 'region', "VARCHAR(100) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'disbursed_transaction', 'billing_batch_id', "INT(11) DEFAULT NULL");
    db_add_column_if_missing($conn, 'disbursed_transaction', 'disbursed_status', "VARCHAR(20) NOT NULL DEFAULT 'draft'");

    db_add_index_if_missing_local($conn, 'disbursed_transaction', 'idx_batch_link', "ADD KEY idx_batch_link (billing_batch_id)");
    db_add_index_if_missing_local($conn, 'disbursed_transaction', 'uk_batch_student', "ADD UNIQUE KEY uk_batch_student (billing_batch_id, stdid)");

    ensure_billing_batch_schema($conn);
    $detailsReady = ensure_disbursed_batch_details_schema($conn);

    return ($ok && $detailsReady);
}

function ensure_fees_transaction_schema_for_disbursed($conn)
{
    db_add_column_if_missing($conn, 'fees_transaction', 'record_type', "VARCHAR(20) NOT NULL DEFAULT 'billing'");
    db_add_column_if_missing($conn, 'fees_transaction', 'program', "VARCHAR(150) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'semester', "VARCHAR(60) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'academic_year', "VARCHAR(30) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'batch_label', "VARCHAR(60) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'region', "VARCHAR(100) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'billing_batch_id', "INT(11) DEFAULT NULL");
    db_add_column_if_missing($conn, 'fees_transaction', 'signed_billing_doc', "VARCHAR(255) NOT NULL DEFAULT ''");

    return true;
}

function fetch_billing_batch($conn, $batchId)
{
    $stmt = $conn->prepare("SELECT id, program_batch_ref, program, academic_year, semester, batch_label, region, billing_date, billing_total_amount, scholar_count, status FROM billing_batch WHERE id = ? LIMIT 1");
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $batchId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();

    return $row ? $row : null;
}

function get_billing_batch_options($conn)
{
    $rows = array();
    $sql = "SELECT b.id, b.program_batch_ref, b.program, b.academic_year, b.semester, b.batch_label, b.region, b.billing_date, b.billing_total_amount,
                b.scholar_count, b.status,
                SUM(CASE WHEN COALESCE(dt.disbursed_status, 'draft') = 'finalized' THEN 1 ELSE 0 END) AS finalized_count,
                COUNT(dt.id) AS linked_count
            FROM billing_batch b
            LEFT JOIN disbursed_transaction dt ON dt.billing_batch_id = b.id
            GROUP BY b.id
            ORDER BY b.id DESC
            LIMIT 300";
    $result = $conn->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        $result->free();
    }
    return $rows;
}

function refresh_billing_batch_status($conn, $batchId)
{
    $stmt = $conn->prepare("SELECT COUNT(*) AS total_rows,
        SUM(CASE WHEN COALESCE(disbursed_status, 'draft') = 'finalized' THEN 1 ELSE 0 END) AS finalized_rows
        FROM disbursed_transaction WHERE billing_batch_id = ?");
    if (!$stmt) {
        return;
    }

    $stmt->bind_param('i', $batchId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();

    $totalRows = isset($row['total_rows']) ? intval($row['total_rows']) : 0;
    $finalizedRows = isset($row['finalized_rows']) ? intval($row['finalized_rows']) : 0;

    $newStatus = 'open';
    if ($totalRows > 0 && $finalizedRows > 0 && $finalizedRows < $totalRows) {
        $newStatus = 'in_progress';
    } elseif ($totalRows > 0 && $finalizedRows === $totalRows) {
        $newStatus = 'completed';
    }

    $updateStmt = $conn->prepare("UPDATE billing_batch SET status = ? WHERE id = ?");
    if ($updateStmt) {
        $updateStmt->bind_param('si', $newStatus, $batchId);
        $updateStmt->execute();
        $updateStmt->close();
    }
}

function normalize_headers_disbursed($headers)
{
    $normalized = array();
    foreach ($headers as $index => $header) {
        $normalized[strtolower(trim($header))] = $index;
    }
    return $normalized;
}

function first_header_index_disbursed($headerMap, $candidates)
{
    foreach ($candidates as $candidate) {
        if (array_key_exists($candidate, $headerMap)) {
            return $headerMap[$candidate];
        }
    }
    return null;
}

function get_row_value_disbursed($row, $index)
{
    if ($index === null || !isset($row[$index])) {
        return '';
    }
    return trim((string)$row[$index]);
}

function normalize_context_match_value_disbursed($value)
{
    $value = strtolower(trim((string)$value));
    $value = preg_replace('/\s+/', ' ', $value);
    return $value;
}

function build_disbursed_batch_context_label($batch)
{
    if (!is_array($batch)) {
        return 'selected billing batch';
    }

    $batchId = isset($batch['id']) ? intval($batch['id']) : 0;
    $programRef = isset($batch['program_batch_ref']) ? trim((string)$batch['program_batch_ref']) : '';
    $program = isset($batch['program']) ? trim((string)$batch['program']) : '';
    $academicYear = isset($batch['academic_year']) ? trim((string)$batch['academic_year']) : '';
    $semester = isset($batch['semester']) ? trim((string)$batch['semester']) : '';
    $batchLabel = isset($batch['batch_label']) ? trim((string)$batch['batch_label']) : '';
    $region = isset($batch['region']) ? trim((string)$batch['region']) : '';

    $label = $programRef !== '' ? $programRef : (($batchId > 0) ? ('BATCH-' . $batchId) : 'selected billing batch');
    if ($batchId > 0) {
        $label .= ' (#' . $batchId . ')';
    }

    $parts = array();
    if ($program !== '') {
        $parts[] = $program;
    }
    if ($academicYear !== '') {
        $parts[] = $academicYear;
    }
    if ($semester !== '') {
        $parts[] = $semester;
    }
    if ($batchLabel !== '') {
        $parts[] = 'Batch ' . $batchLabel;
    }
    if ($region !== '') {
        $parts[] = 'Region ' . $region;
    }

    if (count($parts) > 0) {
        $label .= ' [' . implode(' / ', $parts) . ']';
    }

    return $label;
}

function parse_date_value_disbursed($value)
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

function store_disbursed_attachment($file)
{
    if (!isset($file) || !isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        return '';
    }

    $allowed = array('pdf', 'jpg', 'jpeg', 'png', 'csv', 'xlsx', 'xls');
    $original = isset($file['name']) ? strtolower($file['name']) : '';
    $ext = pathinfo($original, PATHINFO_EXTENSION);
    if (!in_array($ext, $allowed, true)) {
        return '';
    }

    $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'disbursed_docs';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true)) {
        return '';
    }

    $safeName = 'disbursed_' . date('Ymd_His') . '_' . mt_rand(1000, 9999) . '.' . $ext;
    $targetPath = $uploadDir . DIRECTORY_SEPARATOR . $safeName;
    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        return '';
    }

    return 'uploads/disbursed_docs/' . $safeName;
}

function recalc_student_balance_billing_only($conn, $sid)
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

function parse_disbursed_csv($filePath, $conn, $billingBatchId, $batchContext = array())
{
    $result = array(
        'rows' => array(),
        'summary' => array(
            'total' => 0,
            'valid' => 0,
            'invalid' => 0,
            'imported' => 0,
            'synced_billing' => 0,
            'total_amount' => 0,
            'errors' => array()
        )
    );

    $handle = fopen($filePath, 'r');
    if (!$handle) {
        $result['summary']['errors'][] = 'Unable to read uploaded CSV file.';
        return $result;
    }

    $headers = fgetcsv($handle);
    if (!$headers) {
        fclose($handle);
        $result['summary']['errors'][] = 'CSV file is empty.';
        return $result;
    }

    $headerMap = normalize_headers_disbursed($headers);
    $studentIdIndex = first_header_index_disbursed($headerMap, array('student_id', 'stdid', 'grantee_student_id', 'id'));
    $amountIndex = first_header_index_disbursed($headerMap, array('disbursed_amount', 'amount_received', 'received_amount', 'amount_disbursed', 'amount'));
    $nameIndex = first_header_index_disbursed($headerMap, array('name', 'student_name', 'grantee_name'));
    $courseIndex = first_header_index_disbursed($headerMap, array('course', 'degree_program', 'course_program'));
    $remarksIndex = first_header_index_disbursed($headerMap, array('remarks', 'remark', 'notes'));
    $programIndex = first_header_index_disbursed($headerMap, array('program', 'scholarship_program'));
    $academicYearIndex = first_header_index_disbursed($headerMap, array('academic_year', 'ay'));
    $semesterIndex = first_header_index_disbursed($headerMap, array('semester', 'sem'));
    $batchLabelIndex = first_header_index_disbursed($headerMap, array('batch_label', 'batch'));
    $regionIndex = first_header_index_disbursed($headerMap, array('region'));

    $expectedProgram = isset($batchContext['program']) ? normalize_context_match_value_disbursed($batchContext['program']) : '';
    $expectedAcademicYear = isset($batchContext['academic_year']) ? normalize_context_match_value_disbursed($batchContext['academic_year']) : '';
    $expectedSemester = isset($batchContext['semester']) ? normalize_context_match_value_disbursed($batchContext['semester']) : '';
    $expectedBatchLabel = isset($batchContext['batch_label']) ? normalize_context_match_value_disbursed($batchContext['batch_label']) : '';
    $expectedRegion = isset($batchContext['region']) ? normalize_context_match_value_disbursed($batchContext['region']) : '';
    $batchContextLabel = build_disbursed_batch_context_label($batchContext);

    if ($studentIdIndex === null || $amountIndex === null) {
        fclose($handle);
        $result['summary']['errors'][] = 'Missing required columns. Required fields: student_id and disbursed_amount or amount_received.';
        return $result;
    }

    $line = 1;
    $seenSid = array();
    $studentByIdStmt = $conn->prepare("SELECT id, delete_status FROM student WHERE id = ? LIMIT 1");
    $studentByNoStmt = $conn->prepare("SELECT id, delete_status FROM student WHERE student_id_no = ? LIMIT 1");
    $batchLinkStmt = $conn->prepare("SELECT id FROM disbursed_transaction WHERE billing_batch_id = ? AND stdid = ? LIMIT 1");

    if (!$studentByIdStmt || !$studentByNoStmt || !$batchLinkStmt) {
        if ($studentByIdStmt) {
            $studentByIdStmt->close();
        }
        if ($studentByNoStmt) {
            $studentByNoStmt->close();
        }
        if ($batchLinkStmt) {
            $batchLinkStmt->close();
        }
        fclose($handle);
        $result['summary']['errors'][] = 'Unable to validate CSV rows against selected billing batch context.';
        return $result;
    }

    while (($csvRow = fgetcsv($handle)) !== false) {
        $line++;

        if (count(array_filter($csvRow, function ($value) {
            return trim((string)$value) !== '';
        })) === 0) {
            continue;
        }

        $row = array(
            'line' => $line,
            'student_id' => get_row_value_disbursed($csvRow, $studentIdIndex),
            'name' => get_row_value_disbursed($csvRow, $nameIndex),
            'course' => get_row_value_disbursed($csvRow, $courseIndex),
            'program' => get_row_value_disbursed($csvRow, $programIndex),
            'academic_year' => get_row_value_disbursed($csvRow, $academicYearIndex),
            'semester' => get_row_value_disbursed($csvRow, $semesterIndex),
            'batch_label' => get_row_value_disbursed($csvRow, $batchLabelIndex),
            'region' => get_row_value_disbursed($csvRow, $regionIndex),
            'disbursed_amount' => get_row_value_disbursed($csvRow, $amountIndex),
            'remarks' => get_row_value_disbursed($csvRow, $remarksIndex),
            'resolved_student_id' => 0,
            'is_valid' => true,
            'errors' => array()
        );

        $result['summary']['total']++;

        if ($row['student_id'] === '') {
            $row['is_valid'] = false;
            $row['errors'][] = 'student_id is required.';
        }

        if (!is_numeric($row['disbursed_amount']) || floatval($row['disbursed_amount']) <= 0) {
            $row['is_valid'] = false;
            $row['errors'][] = 'disbursed_amount/amount_received must be a number greater than 0.';
        }

        if ($row['is_valid']) {
            $studentData = null;
            if (ctype_digit($row['student_id'])) {
                $studentId = intval($row['student_id']);
                $studentByIdStmt->bind_param('i', $studentId);
                $studentByIdStmt->execute();
                $studentResult = $studentByIdStmt->get_result();
                $studentData = $studentResult->fetch_assoc();
            }

            if (!$studentData) {
                $studentIdentifier = $row['student_id'];
                $studentByNoStmt->bind_param('s', $studentIdentifier);
                $studentByNoStmt->execute();
                $studentResult = $studentByNoStmt->get_result();
                $studentData = $studentResult->fetch_assoc();
            }

            if (!$studentData) {
                $row['is_valid'] = false;
                $row['errors'][] = 'Student not found.';
            } elseif ($studentData['delete_status'] !== '0') {
                $row['is_valid'] = false;
                $row['errors'][] = 'Student is inactive.';
            } else {
                $resolvedSid = intval($studentData['id']);
                $row['resolved_student_id'] = $resolvedSid;
                if (isset($seenSid[$resolvedSid])) {
                    $row['is_valid'] = false;
                    $row['errors'][] = 'Duplicate student_id in the upload file.';
                } else {
                    $seenSid[$resolvedSid] = true;
                }
            }
        }

        if ($row['is_valid'] && $expectedProgram !== '' && $row['program'] !== '' && normalize_context_match_value_disbursed($row['program']) !== $expectedProgram) {
            $row['is_valid'] = false;
            $row['errors'][] = 'Program does not match selected Billing Batch.';
        }

        if ($row['is_valid'] && $expectedAcademicYear !== '' && $row['academic_year'] !== '' && normalize_context_match_value_disbursed($row['academic_year']) !== $expectedAcademicYear) {
            $row['is_valid'] = false;
            $row['errors'][] = 'Academic Year does not match selected Billing Batch.';
        }

        if ($row['is_valid'] && $expectedSemester !== '' && $row['semester'] !== '' && normalize_context_match_value_disbursed($row['semester']) !== $expectedSemester) {
            $row['is_valid'] = false;
            $row['errors'][] = 'Semester does not match selected Billing Batch.';
        }

        if ($row['is_valid'] && $expectedBatchLabel !== '' && $row['batch_label'] !== '' && normalize_context_match_value_disbursed($row['batch_label']) !== $expectedBatchLabel) {
            $row['is_valid'] = false;
            $row['errors'][] = 'Batch label does not match selected Billing Batch.';
        }

        if ($row['is_valid'] && $expectedRegion !== '' && $row['region'] !== '' && normalize_context_match_value_disbursed($row['region']) !== $expectedRegion) {
            $row['is_valid'] = false;
            $row['errors'][] = 'Region does not match selected Billing Batch.';
        }

        if ($row['is_valid']) {
            $sid = intval($row['resolved_student_id']);
            $batchLinkStmt->bind_param('ii', $billingBatchId, $sid);
            $batchLinkStmt->execute();
            $linkResult = $batchLinkStmt->get_result();
            $linkData = $linkResult->fetch_assoc();
            if (!$linkData) {
                $row['is_valid'] = false;
                $row['errors'][] = 'Student is not part of selected Billing Batch (' . $batchContextLabel . ').';
            }
        }

        if ($row['is_valid']) {
            $result['summary']['valid']++;
            $result['summary']['total_amount'] += floatval($row['disbursed_amount']);
        } else {
            $result['summary']['invalid']++;
        }

        $result['rows'][] = $row;
    }

    if ($studentByIdStmt) {
        $studentByIdStmt->close();
    }
    if ($studentByNoStmt) {
        $studentByNoStmt->close();
    }
    if ($batchLinkStmt) {
        $batchLinkStmt->close();
    }
    fclose($handle);

    return $result;
}

$schemaReady = ensure_disbursed_table($conn);
$billingBatchOptions = get_billing_batch_options($conn);
if ($billingBatchId > 0) {
    $selectedBatch = fetch_billing_batch($conn, $billingBatchId);
}

if (isset($_POST['process_upload'])) {
    $billingBatchId = isset($_POST['billing_batch_id']) ? intval($_POST['billing_batch_id']) : 0;
    $disbursedDateInput = isset($_POST['disbursed_date']) ? trim($_POST['disbursed_date']) : '';
    $disbursedAmountTotalInput = isset($_POST['disbursed_amount_total']) ? trim($_POST['disbursed_amount_total']) : '';
    $dateOnAdaDetailsInput = isset($_POST['date_on_ada_details']) ? trim($_POST['date_on_ada_details']) : '';
    $adaNoInput = isset($_POST['ada_no']) ? trim($_POST['ada_no']) : '';
    $adminCostInput = isset($_POST['admin_cost']) ? trim($_POST['admin_cost']) : '';
    $orNoInput = isset($_POST['or_no']) ? trim($_POST['or_no']) : '';
    $orDateInput = isset($_POST['or_date']) ? trim($_POST['or_date']) : '';
    $attachmentNoteInput = isset($_POST['attachment_note']) ? trim($_POST['attachment_note']) : '';
    $deadlineOfLiquidationInput = isset($_POST['deadline_of_liquidation']) ? trim($_POST['deadline_of_liquidation']) : '';
    $batchRemarksInput = isset($_POST['batch_remarks']) ? trim($_POST['batch_remarks']) : '';
    $modeInput = isset($_POST['mode']) ? trim($_POST['mode']) : 'preview';
    $syncBillingSelected = isset($_POST['sync_billing']) && $_POST['sync_billing'] === '1';

    $selectedBatch = null;
    if ($billingBatchId > 0) {
        $selectedBatch = fetch_billing_batch($conn, $billingBatchId);
    }
    $selectedBatchLabel = build_disbursed_batch_context_label($selectedBatch ? $selectedBatch : array('id' => $billingBatchId));

    if (!csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '')) {
        $statusType = 'danger';
        $statusMessage = 'Invalid request token. Please refresh and try again.';
    } elseif (!$schemaReady && !ensure_disbursed_table($conn)) {
        $statusType = 'danger';
        $statusMessage = 'Unable to prepare disbursed table.';
    } elseif ($billingBatchId <= 0 || !$selectedBatch) {
        $statusType = 'danger';
        $statusMessage = 'Please select a valid Billing Batch before upload/import.';
    } elseif ($disbursedDateInput === '' || $disbursedAmountTotalInput === '') {
        $statusType = 'danger';
        $statusMessage = 'Disbursed Date and Disbursed Amount (Total) are required.';
    } elseif (!is_numeric($disbursedAmountTotalInput) || floatval($disbursedAmountTotalInput) <= 0) {
        $statusType = 'danger';
        $statusMessage = 'Disbursed Amount (Total) must be a number greater than 0.';
    } elseif ($adminCostInput !== '' && (!is_numeric($adminCostInput) || floatval($adminCostInput) < 0)) {
        $statusType = 'danger';
        $statusMessage = 'Admin Cost must be a number that is 0 or higher.';
    } elseif (!isset($_FILES['disbursed_csv']) || $_FILES['disbursed_csv']['error'] !== UPLOAD_ERR_OK) {
        $statusType = 'danger';
        $statusMessage = 'Please upload a valid CSV file.';
    } else {
        $normalizedDisbursedDate = parse_date_value_disbursed($disbursedDateInput);
        $normalizedDateOnAdaDetails = ($dateOnAdaDetailsInput !== '') ? parse_date_value_disbursed($dateOnAdaDetailsInput) : '';
        $normalizedOrDate = ($orDateInput !== '') ? parse_date_value_disbursed($orDateInput) : '';
        $normalizedDeadlineOfLiquidation = ($deadlineOfLiquidationInput !== '') ? parse_date_value_disbursed($deadlineOfLiquidationInput) : '';

        if ($normalizedDisbursedDate === '') {
            $statusType = 'danger';
            $statusMessage = 'Disbursed Date must be a valid date.';
        } elseif ($dateOnAdaDetailsInput !== '' && $normalizedDateOnAdaDetails === '') {
            $statusType = 'danger';
            $statusMessage = 'Date on ADA Details must be a valid date when provided.';
        } elseif ($orDateInput !== '' && $normalizedOrDate === '') {
            $statusType = 'danger';
            $statusMessage = 'OR Date must be a valid date when provided.';
        } elseif ($deadlineOfLiquidationInput !== '' && $normalizedDeadlineOfLiquidation === '') {
            $statusType = 'danger';
            $statusMessage = 'Deadline of Liquidation must be a valid date when provided.';
        } else {
            $dateOnAdaForSave = ($normalizedDateOnAdaDetails !== '') ? $normalizedDateOnAdaDetails : $normalizedDisbursedDate;
            $adminCostForSave = ($adminCostInput === '') ? 0 : floatval($adminCostInput);
            $uploadName = strtolower($_FILES['disbursed_csv']['name']);
            if (substr($uploadName, -4) !== '.csv') {
                $statusType = 'danger';
                $statusMessage = 'Only .csv files are supported in this import.';
            } else {
                $parsed = parse_disbursed_csv($_FILES['disbursed_csv']['tmp_name'], $conn, $billingBatchId, $selectedBatch ? $selectedBatch : array());
                $rows = $parsed['rows'];
                $summary = $parsed['summary'];

                if (count($summary['errors']) > 0) {
                    $statusType = 'danger';
                    $statusMessage = implode(' ', $summary['errors']);
                } else {
                    $headerAmount = floatval($disbursedAmountTotalInput);
                    if (abs(floatval($summary['total_amount']) - $headerAmount) > 0.01) {
                        $statusType = 'danger';
                        $statusMessage = 'Disbursed Amount (Total) does not match sum of CSV received amount values for ' . $selectedBatchLabel . '. Header total: ' . number_format($headerAmount, 2) . ', CSV total: ' . number_format(floatval($summary['total_amount']), 2) . '.';
                    } else {
                        $mode = $modeInput !== '' ? $modeInput : 'preview';
                        if ($mode === 'import' && $summary['valid'] > 0) {
                            $uploadedAttachment = store_disbursed_attachment(isset($_FILES['disbursed_attachment']) ? $_FILES['disbursed_attachment'] : null);
                            $updateStmt = $conn->prepare("UPDATE disbursed_transaction SET program = ?, semester = ?, academic_year = ?, batch_label = ?, region = ?, disbursed_date = ?, disbursed_amount = ?, ada_no = ?, or_no = ?, or_date = ?, attachment_note = ?, attachment_file = ?, remarks = ?, created_by = ?, disbursed_status = 'finalized' WHERE billing_batch_id = ? AND stdid = ?");

                            $billingInsertStmt = null;
                            if ($syncBillingSelected) {
                                ensure_fees_transaction_schema_for_disbursed($conn);
                                $billingInsertStmt = $conn->prepare("INSERT INTO fees_transaction(stdid, submitdate, transcation_remark, paid, record_type, program, semester, academic_year, batch_label, region, billing_batch_id) VALUES (?, ?, ?, ?, 'disbursed', ?, ?, ?, ?, ?, ?)");
                            }

                            if (!$updateStmt || ($syncBillingSelected && !$billingInsertStmt)) {
                                if ($updateStmt) {
                                    $updateStmt->close();
                                }
                                if ($billingInsertStmt) {
                                    $billingInsertStmt->close();
                                }
                                $statusType = 'danger';
                                $statusMessage = 'Unable to prepare import statements.';
                            } else {
                                $createdBy = isset($_SESSION['rainbow_uid']) ? intval($_SESSION['rainbow_uid']) : 0;
                                $program = $selectedBatch['program'];
                                $semester = $selectedBatch['semester'];
                                $academicYear = $selectedBatch['academic_year'];
                                $batchLabel = $selectedBatch['batch_label'];
                                $region = $selectedBatch['region'];
                                $conn->begin_transaction();

                                try {
                                    foreach ($rows as $row) {
                                        if (!$row['is_valid']) {
                                            continue;
                                        }

                                        $sid = intval(isset($row['resolved_student_id']) ? $row['resolved_student_id'] : $row['student_id']);
                                        $amount = floatval($row['disbursed_amount']);
                                        $rowRemark = trim($row['remarks']);
                                        $remarks = $rowRemark !== '' ? $rowRemark : 'Disbursed import completion';
                                        $orDateForUpdate = ($normalizedOrDate === '') ? null : $normalizedOrDate;

                                        $updateStmt->bind_param('ssssssdssssssiii', $program, $semester, $academicYear, $batchLabel, $region, $normalizedDisbursedDate, $amount, $adaNoInput, $orNoInput, $orDateForUpdate, $attachmentNoteInput, $uploadedAttachment, $remarks, $createdBy, $billingBatchId, $sid);
                                        if (!$updateStmt->execute()) {
                                            throw new Exception('Unable to update disbursed row for student ' . $sid . '.');
                                        }
                                        $summary['imported']++;

                                        if ($syncBillingSelected && $billingInsertStmt) {
                                            $syncRemark = 'Disbursed import';
                                            if ($adaNoInput !== '') {
                                                $syncRemark .= ' | ADA ' . $adaNoInput;
                                            }
                                            if ($orNoInput !== '') {
                                                $syncRemark .= ' | OR ' . $orNoInput;
                                            }

                                            $billingInsertStmt->bind_param('issdsssssi', $sid, $normalizedDisbursedDate, $syncRemark, $amount, $program, $semester, $academicYear, $batchLabel, $region, $billingBatchId);
                                            if (!$billingInsertStmt->execute()) {
                                                throw new Exception('Unable to sync disbursed row to fees_transaction for student ' . $sid . '.');
                                            }

                                            if (!recalc_student_balance_billing_only($conn, $sid)) {
                                                throw new Exception('Unable to recalculate balance for student ' . $sid . '.');
                                            }
                                            $summary['synced_billing']++;
                                        }
                                    }

                                    $statusStudentsDisbursed = count_finalized_disbursed_students($conn, $billingBatchId);
                                    if (!upsert_disbursed_batch_details($conn, $billingBatchId, $dateOnAdaForSave, $adaNoInput, $adminCostForSave, $orNoInput, $normalizedOrDate, $statusStudentsDisbursed, $batchRemarksInput, $normalizedDeadlineOfLiquidation, $createdBy)) {
                                        throw new Exception('Unable to update disbursed batch details table.');
                                    }
                                    $currentStatusStudentsDisbursed = $statusStudentsDisbursed;

                                    $conn->commit();
                                    refresh_billing_batch_status($conn, $billingBatchId);
                                    $statusType = 'success';
                                    $statusMessage = 'Import completed for ' . $selectedBatchLabel . '. Finalized rows: ' . $summary['imported'] . '. Invalid rows: ' . $summary['invalid'] . '. Matching key used: student_id (Student ID No. or internal ID).';
                                    if ($syncBillingSelected) {
                                        $statusMessage .= ' Synced to Billing: ' . $summary['synced_billing'] . '.';
                                    }
                                } catch (Exception $e) {
                                    $conn->rollback();
                                    $statusType = 'danger';
                                    $statusMessage = 'Import failed: ' . $e->getMessage();
                                }

                                $updateStmt->close();
                                if ($billingInsertStmt) {
                                    $billingInsertStmt->close();
                                }
                            }
                        } else {
                            $statusType = 'info';
                            $statusMessage = 'Preview complete for ' . $selectedBatchLabel . '. Valid rows: ' . $summary['valid'] . '. Invalid rows: ' . $summary['invalid'] . '. Matching key used: student_id (Student ID No. or internal ID).';
                        }
                    }
                }
            }
        }
    }
}

$billingBatchOptions = get_billing_batch_options($conn);
if ($billingBatchId > 0) {
    $selectedBatch = fetch_billing_batch($conn, $billingBatchId);
    $existingBatchDetails = fetch_disbursed_batch_details($conn, $billingBatchId);
    if ($existingBatchDetails) {
        if ($dateOnAdaDetailsInput === '') {
            $dateOnAdaDetailsInput = trim((string)$existingBatchDetails['date_on_ada_details']);
        }
        if ($adaNoInput === '') {
            $adaNoInput = trim((string)$existingBatchDetails['ada_no']);
        }
        if ($adminCostInput === '') {
            $adminCostInput = trim((string)$existingBatchDetails['admin_cost']);
        }
        if ($orNoInput === '') {
            $orNoInput = trim((string)$existingBatchDetails['or_number']);
        }
        if ($orDateInput === '') {
            $orDateInput = trim((string)$existingBatchDetails['or_date']);
        }
        if ($batchRemarksInput === '') {
            $batchRemarksInput = trim((string)$existingBatchDetails['remarks']);
        }
        if ($deadlineOfLiquidationInput === '') {
            $deadlineOfLiquidationInput = trim((string)$existingBatchDetails['deadline_of_liquidation']);
        }
        $currentStatusStudentsDisbursed = intval($existingBatchDetails['status_students_disbursed']);
    } else {
        $currentStatusStudentsDisbursed = count_finalized_disbursed_students($conn, $billingBatchId);
    }
}
?>
<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Disbursed CSV Import</title>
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
                <h1 class="page-head-line">Disbursed CSV Import
                    <a href="disbursed_report.php" class="btn btn-success btn-sm pull-right" style="border-radius:0%">Back to Disbursed Report</a>
                </h1>
            </div>
        </div>

        <?php if ($statusMessage !== '') { ?>
            <div class="alert alert-<?php echo e($statusType); ?>"><?php echo e($statusMessage); ?></div>
        <?php } ?>

        <div class="panel panel-default">
            <div class="panel-heading">Upload Disbursed CSV (Selected Billing Batch)</div>
            <div class="panel-body">
                <p>Download template: <a href="disbursed_import.php?download_template=1">disbursed_import_template.csv</a></p>
                <p>Required CSV columns: <strong>student_id</strong> and <strong>amount_received</strong> (or <strong>disbursed_amount</strong>). Optional reference columns: <strong>name</strong>, <strong>course</strong>.</p>
                <p><strong>For student_id input:</strong> use the <strong>Student ID No.</strong> from Student Management (example: <strong>202301001</strong>). Internal numeric ID is also accepted.</p>
                <p><strong>Matching rule:</strong> the system matches <strong>student_id</strong> to Student ID No. or internal student ID. Optional context columns (<strong>program</strong>, <strong>academic_year</strong>, <strong>semester</strong>, <strong>batch</strong>, <strong>region</strong>) must match the selected Billing Batch when provided.</p>
                <form action="disbursed_import.php" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>" />

                    <div class="row" style="margin-bottom:10px;">
                        <div class="col-md-12 form-group">
                            <label>Selected Billing Batch (Required)</label>
                            <select name="billing_batch_id" class="form-control" required>
                                <option value="">Select Billing Batch</option>
                                <?php foreach ($billingBatchOptions as $batchOption) {
                                    $optionId = intval($batchOption['id']);
                                    $optionProgramRef = trim((string)(isset($batchOption['program_batch_ref']) ? $batchOption['program_batch_ref'] : ''));
                                    $optionScholarCount = intval($batchOption['scholar_count']);
                                    $optionLinkedCount = intval($batchOption['linked_count']);
                                    $optionFinalized = intval($batchOption['finalized_count']);
                                    $optionTotal = $optionLinkedCount > 0 ? $optionLinkedCount : $optionScholarCount;
                                    $optionRefText = ($optionProgramRef !== '') ? $optionProgramRef : ('BATCH-' . $optionId);
                                    $optionLabel = $optionRefText
                                        . ' | #' . $optionId
                                        . ' | ' . $batchOption['program']
                                        . ' | ' . $batchOption['academic_year']
                                        . ' | ' . $batchOption['semester']
                                        . ' | Batch: ' . $batchOption['batch_label']
                                        . ' | Region: ' . $batchOption['region']
                                        . ' | Finalized: ' . $optionFinalized . '/' . $optionTotal;
                                ?>
                                    <option value="<?php echo $optionId; ?>" <?php echo ($billingBatchId === $optionId) ? 'selected="selected"' : ''; ?>><?php echo e($optionLabel); ?></option>
                                <?php } ?>
                            </select>
                        </div>
                    </div>

                    <?php if ($selectedBatch) { ?>
                        <div class="alert alert-info" style="margin-bottom:12px;">
                            Program Billing ID: <strong><?php echo e((isset($selectedBatch['program_batch_ref']) && $selectedBatch['program_batch_ref'] !== '') ? $selectedBatch['program_batch_ref'] : 'N/A'); ?></strong> |
                            Selected Batch #<?php echo intval($selectedBatch['id']); ?> |
                            Program: <strong><?php echo e($selectedBatch['program']); ?></strong> |
                            AY: <strong><?php echo e($selectedBatch['academic_year']); ?></strong> |
                            Semester: <strong><?php echo e($selectedBatch['semester']); ?></strong> |
                            Batch: <strong><?php echo e($selectedBatch['batch_label']); ?></strong> |
                            Region: <strong><?php echo e($selectedBatch['region']); ?></strong> |
                            No. of Students Disbursed: <strong><?php echo intval($currentStatusStudentsDisbursed); ?></strong>
                        </div>
                    <?php } ?>

                    <div class="row">
                        <div class="col-md-2 form-group">
                            <label>ADA Details Date</label>
                            <input type="date" name="date_on_ada_details" class="form-control" value="<?php echo e($dateOnAdaDetailsInput); ?>" />
                        </div>
                        <div class="col-md-2 form-group">
                            <label>Disbursement Date (Required)</label>
                            <input type="date" name="disbursed_date" class="form-control" value="<?php echo e($disbursedDateInput); ?>" required />
                        </div>
                        <div class="col-md-2 form-group">
                            <label>Total Amount Received (Required)</label>
                            <input type="number" step="0.01" min="0.01" name="disbursed_amount_total" class="form-control" value="<?php echo e($disbursedAmountTotalInput); ?>" required />
                        </div>
                        <div class="col-md-2 form-group">
                            <label>ADA Number</label>
                            <input type="text" name="ada_no" class="form-control" value="<?php echo e($adaNoInput); ?>" />
                        </div>
                        <div class="col-md-2 form-group">
                            <label>Admin Cost (Optional)</label>
                            <input type="number" step="0.01" min="0" name="admin_cost" class="form-control" value="<?php echo e($adminCostInput); ?>" />
                        </div>
                        <div class="col-md-2 form-group">
                            <label>Auto Count: Students Disbursed</label>
                            <input type="text" class="form-control" value="<?php echo intval($currentStatusStudentsDisbursed); ?>" readonly />
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-3 form-group">
                            <label>Official Receipt Number</label>
                            <input type="text" name="or_no" class="form-control" value="<?php echo e($orNoInput); ?>" />
                        </div>
                        <div class="col-md-3 form-group">
                            <label>Official Receipt Date</label>
                            <input type="date" name="or_date" class="form-control" value="<?php echo e($orDateInput); ?>" />
                        </div>
                        <div class="col-md-3 form-group">
                            <label>Liquidation Deadline</label>
                            <input type="date" name="deadline_of_liquidation" class="form-control" value="<?php echo e($deadlineOfLiquidationInput); ?>" />
                        </div>
                        <div class="col-md-3 form-group">
                            <label>Batch Remarks (Optional)</label>
                            <input type="text" name="batch_remarks" class="form-control" value="<?php echo e($batchRemarksInput); ?>" />
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-3 form-group">
                            <label>Student Disbursement CSV (Required)</label>
                            <input type="file" name="disbursed_csv" class="form-control" accept=".csv" required />
                        </div>
                        <div class="col-md-3 form-group">
                            <label>Supporting Document (Optional)</label>
                            <input type="file" name="disbursed_attachment" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.csv,.xlsx,.xls" />
                        </div>
                        <div class="col-md-3 form-group">
                            <label>Attachment Note (Optional)</label>
                            <input type="text" name="attachment_note" class="form-control" value="<?php echo e($attachmentNoteInput); ?>" />
                        </div>
                        <div class="col-md-3 form-group">
                            <label>Action</label>
                            <select name="mode" class="form-control">
                                <option value="preview" <?php echo ($modeInput === 'preview') ? 'selected="selected"' : ''; ?>>Preview Only</option>
                                <option value="import" <?php echo ($modeInput === 'import') ? 'selected="selected"' : ''; ?>>Import and Save</option>
                            </select>
                        </div>
                    </div>

                    <div class="checkbox" style="margin-bottom:12px;">
                        <label>
                            <input type="checkbox" name="sync_billing" value="1" <?php echo $syncBillingSelected ? 'checked' : ''; ?> />
                            Also sync to Billing ledger (fees_transaction + student balance)
                        </label>
                    </div>

                    <button type="submit" name="process_upload" class="btn btn-primary" style="border-radius:0%">Run Action</button>
                </form>
            </div>
        </div>

        <?php if (count($rows) > 0) { ?>
            <div class="panel panel-default">
                <div class="panel-heading">Import Result Details</div>
                <div class="panel-body table-responsive">
                    <table class="table table-striped table-bordered">
                        <thead>
                            <tr>
                                <th>Line</th>
                                <th>Student ID</th>
                                <th>Name</th>
                                <th>Course</th>
                                <th>Disbursed Amount</th>
                                <th>Remarks</th>
                                <th>Status</th>
                                <th>Errors</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($rows as $row) { ?>
                            <tr>
                                <td><?php echo e($row['line']); ?></td>
                                <td><?php echo e($row['student_id']); ?></td>
                                <td><?php echo e($row['name']); ?></td>
                                <td><?php echo e($row['course']); ?></td>
                                <td><?php echo e($row['disbursed_amount']); ?></td>
                                <td><?php echo e($row['remarks']); ?></td>
                                <td><?php echo $row['is_valid'] ? 'Valid' : 'Invalid'; ?></td>
                                <td><?php echo e(implode('; ', $row['errors'])); ?></td>
                            </tr>
                        <?php } ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php } ?>
    </div>
</div>
<script src="js/jquery-1.10.2.js"></script>
<script src="js/bootstrap.js"></script>
<script src="js/jquery.metisMenu.js"></script>
<script src="js/custom1.js"></script>
</body>
</html>

