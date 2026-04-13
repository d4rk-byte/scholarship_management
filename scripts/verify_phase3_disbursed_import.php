<?php
include(__DIR__ . '/../php/dbconnect.php');

// Bypass web login guard when including page-level functions in CLI.
$_SESSION['rainbow_uid'] = isset($_SESSION['rainbow_uid']) ? $_SESSION['rainbow_uid'] : 1;

ob_start();
include(__DIR__ . '/../disbursed_import.php');
ob_end_clean();

function assert_or_throw($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function scalar_stmt($conn, $sql, $types = '', $params = array())
{
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Prepare failed: ' . $conn->error);
    }

    if ($types !== '') {
        $bind = array($types);
        foreach ($params as $k => $v) {
            $bind[] = &$params[$k];
        }
        call_user_func_array(array($stmt, 'bind_param'), $bind);
    }

    $stmt->execute();
    $res = $stmt->get_result()->fetch_row();
    $stmt->close();

    return $res ? $res[0] : null;
}

try {
    assert_or_throw(function_exists('parse_disbursed_csv'), 'parse_disbursed_csv not loaded.');
    assert_or_throw(function_exists('refresh_billing_batch_status'), 'refresh_billing_batch_status not loaded.');

    $students = array();
    $studentSql = "SELECT id, COALESCE(NULLIF(TRIM(scholarship_program), ''), NULLIF(TRIM(degree_program), ''), 'PHASE3-PROGRAM') AS program,
                        COALESCE(NULLIF(TRIM(scholarship_academic_year), ''), ?) AS academic_year,
                        COALESCE(NULLIF(TRIM(scholarship_semester), ''), '1st Semester') AS semester,
                        COALESCE(NULLIF(TRIM(degree_program), ''), 'GENERAL') AS course
                   FROM student
                   WHERE delete_status = '0'
                   ORDER BY id ASC
                   LIMIT 2";

    $stmt = $conn->prepare($studentSql);
    $defaultAy = get_default_academic_year($conn);
    $stmt->bind_param('s', $defaultAy);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $students[] = $row;
    }
    $stmt->close();

    assert_or_throw(count($students) >= 2, 'Need at least 2 active students for Phase 3 verification.');

    $s1 = $students[0];
    $s2 = $students[1];

    $program = trim((string)$s1['program']);
    $academicYear = trim((string)$s1['academic_year']);
    $semester = trim((string)$s1['semester']);
    $course = trim((string)$s1['course']);
    $batchLabel = 'PHASE3-BATCH';
    $region = 'PHASE3-REGION';
    $today = date('Y-m-d');

    $conn->begin_transaction();

    $batchStmt = $conn->prepare("INSERT INTO billing_batch(program, academic_year, semester, batch_label, region, billing_date, billing_total_amount, scholar_count, signed_billing_doc, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, '', 'open', ?)");
    $billingTotal = 100.00;
    $scholarCount = 1;
    $createdBy = intval($_SESSION['rainbow_uid']);
    $batchStmt->bind_param('ssssssdii', $program, $academicYear, $semester, $batchLabel, $region, $today, $billingTotal, $scholarCount, $createdBy);
    $batchStmt->execute();
    $billingBatchId = intval($batchStmt->insert_id);
    $batchStmt->close();

    assert_or_throw($billingBatchId > 0, 'Unable to create test billing batch.');

    assign_billing_program_batch_ref($conn, $billingBatchId, $program);

    $draftStmt = $conn->prepare("INSERT INTO disbursed_transaction(stdid, program, semester, academic_year, batch_label, region, billing_batch_id, disbursed_date, disbursed_amount, ada_no, or_no, or_date, attachment_note, attachment_file, remarks, created_by, disbursed_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, '', '', NULL, '', '', 'phase3-draft', ?, 'draft')");
    $draftAmount = 50.00;
    $sid1 = intval($s1['id']);
    $draftStmt->bind_param('isssssisdi', $sid1, $program, $semester, $academicYear, $batchLabel, $region, $billingBatchId, $today, $draftAmount, $createdBy);
    $draftStmt->execute();
    $draftStmt->close();

    $tmpCsv = tempnam(sys_get_temp_dir(), 'phase3_disb_');
    $fh = fopen($tmpCsv, 'w');
    fputcsv($fh, array('student_id', 'name', 'course', 'amount_received', 'program', 'academic_year', 'semester', 'batch', 'region', 'remarks'));
    fputcsv($fh, array($sid1, 'Linked Student', $course, '100.00', $program, $academicYear, $semester, $batchLabel, $region, 'linked row'));
    fputcsv($fh, array(intval($s2['id']), 'Not Linked Student', $course, '75.00', $program, $academicYear, $semester, $batchLabel, $region, 'not linked row'));
    fclose($fh);

    $selectedBatch = fetch_billing_batch($conn, $billingBatchId);
    $parsed = parse_disbursed_csv($tmpCsv, $conn, $billingBatchId, $selectedBatch ? $selectedBatch : array());
    @unlink($tmpCsv);

    $valid = isset($parsed['summary']['valid']) ? intval($parsed['summary']['valid']) : 0;
    $invalid = isset($parsed['summary']['invalid']) ? intval($parsed['summary']['invalid']) : 0;
    $totalAmount = isset($parsed['summary']['total_amount']) ? floatval($parsed['summary']['total_amount']) : 0.0;

    assert_or_throw($valid === 1, 'Expected 1 valid row from amount_received CSV, got ' . $valid . '.');
    assert_or_throw($invalid === 1, 'Expected 1 invalid row (non-batch student), got ' . $invalid . '.');
    assert_or_throw(abs($totalAmount - 100.0) < 0.01, 'Expected parsed total 100.00 from amount_received, got ' . number_format($totalAmount, 2) . '.');

    $updateStmt = $conn->prepare("UPDATE disbursed_transaction SET program = ?, semester = ?, academic_year = ?, batch_label = ?, region = ?, disbursed_date = ?, disbursed_amount = ?, ada_no = ?, or_no = ?, or_date = ?, attachment_note = ?, attachment_file = ?, remarks = ?, created_by = ?, disbursed_status = 'finalized' WHERE billing_batch_id = ? AND stdid = ?");

    $imported = 0;
    foreach ($parsed['rows'] as $row) {
        if (empty($row['is_valid'])) {
            continue;
        }

        $sid = intval($row['student_id']);
        $amount = floatval($row['disbursed_amount']);
        $remarks = trim((string)$row['remarks']);
        if ($remarks === '') {
            $remarks = 'phase3 import test';
        }

        $orDate = null;
        $adaNo = 'PHASE3-ADA';
        $orNo = 'PHASE3-OR';
        $attachmentNote = 'phase3';
        $attachmentFile = '';

        $updateStmt->bind_param('ssssssdssssssiii', $program, $semester, $academicYear, $batchLabel, $region, $today, $amount, $adaNo, $orNo, $orDate, $attachmentNote, $attachmentFile, $remarks, $createdBy, $billingBatchId, $sid);
        $updateStmt->execute();
        $imported++;
    }
    $updateStmt->close();

    assert_or_throw($imported === 1, 'Expected to import 1 valid row, got ' . $imported . '.');

    $finalizedCount = intval(scalar_stmt($conn, "SELECT SUM(CASE WHEN COALESCE(disbursed_status, 'draft')='finalized' THEN 1 ELSE 0 END) FROM disbursed_transaction WHERE billing_batch_id = ?", 'i', array($billingBatchId)));
    $finalizedAmount = floatval(scalar_stmt($conn, "SELECT COALESCE(SUM(CASE WHEN COALESCE(disbursed_status, 'draft')='finalized' THEN disbursed_amount ELSE 0 END),0) FROM disbursed_transaction WHERE billing_batch_id = ?", 'i', array($billingBatchId)));

    assert_or_throw($finalizedCount === 1, 'Expected finalized count 1 after import update, got ' . $finalizedCount . '.');
    assert_or_throw(abs($finalizedAmount - 100.0) < 0.01, 'Expected finalized total amount 100.00, got ' . number_format($finalizedAmount, 2) . '.');

    refresh_billing_batch_status($conn, $billingBatchId);
    $batchStatus = (string)scalar_stmt($conn, "SELECT status FROM billing_batch WHERE id = ?", 'i', array($billingBatchId));
    assert_or_throw($batchStatus === 'completed', 'Expected batch status completed, got ' . $batchStatus . '.');

    $conn->rollback();

    echo "Phase 3 verification summary\n";
    echo "PASS: amount_received CSV alias accepted\n";
    echo "PASS: non-batch student rejected\n";
    echo "PASS: finalized totals/status updated correctly\n";
    echo "Cleanup: rolled back temporary test data\n";
} catch (Throwable $e) {
    if ($conn && $conn->errno === 0) {
        // No-op for connection state.
    }
    if ($conn) {
        @$conn->rollback();
    }
    fwrite(STDERR, "Phase 3 verification failed: " . $e->getMessage() . "\n");
    exit(1);
}
