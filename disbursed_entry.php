<?php $page='disbursed';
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

function ensure_disbursed_entry_schema($conn)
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

    db_add_column_if_missing($conn, 'fees_transaction', 'record_type', "VARCHAR(20) NOT NULL DEFAULT 'billing'");
    db_add_column_if_missing($conn, 'fees_transaction', 'program', "VARCHAR(150) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'semester', "VARCHAR(60) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'academic_year', "VARCHAR(30) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'batch_label', "VARCHAR(60) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'region', "VARCHAR(100) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'billing_batch_id', "INT(11) DEFAULT NULL");
    db_add_column_if_missing($conn, 'fees_transaction', 'signed_billing_doc', "VARCHAR(255) NOT NULL DEFAULT ''");

    ensure_billing_batch_schema($conn);
    $detailsReady = ensure_disbursed_batch_details_schema($conn);

    return ($ok && $detailsReady);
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

function parse_date_value_disbursed_entry($value)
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

function store_disbursed_attachment_entry($file)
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

    $safeName = 'disbursed_entry_' . date('Ymd_His') . '_' . mt_rand(1000, 9999) . '.' . $ext;
    $targetPath = $uploadDir . DIRECTORY_SEPARATOR . $safeName;
    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        return '';
    }

    return 'uploads/disbursed_docs/' . $safeName;
}

function parse_disbursed_grantee_csv($tmpPath, $conn)
{
    $result = array(
        'rows' => array(),
        'errors' => array(),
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
    foreach (array('student_id', 'stdid', 'studentid') as $key) {
        if (isset($map[$key])) {
            $sidIdx = $map[$key];
            break;
        }
    }

    $amountIdx = null;
    foreach (array('disbursed_amount', 'amount_received', 'received_amount', 'amount', 'released_amount') as $key) {
        if (isset($map[$key])) {
            $amountIdx = $map[$key];
            break;
        }
    }

    $remarkIdx = null;
    foreach (array('remarks', 'remark', 'notes') as $key) {
        if (isset($map[$key])) {
            $remarkIdx = $map[$key];
            break;
        }
    }

    if ($sidIdx === null || $amountIdx === null) {
        fclose($handle);
        $result['errors'][] = 'Grantee CSV must include student_id and disbursed_amount or amount_received columns.';
        return $result;
    }

    $studentByIdStmt = $conn->prepare("SELECT id, delete_status FROM student WHERE id = ? LIMIT 1");
    $studentByNoStmt = $conn->prepare("SELECT id, delete_status FROM student WHERE student_id_no = ? LIMIT 1");
    if (!$studentByIdStmt || !$studentByNoStmt) {
        if ($studentByIdStmt) {
            $studentByIdStmt->close();
        }
        if ($studentByNoStmt) {
            $studentByNoStmt->close();
        }
        fclose($handle);
        $result['errors'][] = 'Unable to validate student_id values from CSV.';
        return $result;
    }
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

        $rowErrors = array();
        if ($sid === '') {
            $rowErrors[] = 'student_id is required';
        }
        if (!is_numeric($amount) || floatval($amount) <= 0) {
            $rowErrors[] = 'disbursed_amount/amount_received must be > 0';
        }

        $resolvedSid = 0;
        if (count($rowErrors) === 0) {
            $studentData = null;
            if (ctype_digit($sid)) {
                $sidInt = intval($sid);
                $studentByIdStmt->bind_param('i', $sidInt);
                $studentByIdStmt->execute();
                $studentResult = $studentByIdStmt->get_result();
                $studentData = $studentResult->fetch_assoc();
            }

            if (!$studentData) {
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
            }
        }

        if (count($rowErrors) > 0) {
            $result['errors'][] = 'Line ' . $line . ': ' . implode(', ', $rowErrors);
            continue;
        }

        $amountFloat = floatval($amount);
        $result['rows'][] = array(
            'sid' => $resolvedSid,
            'amount' => $amountFloat,
            'remark' => $remark
        );
        $result['total_amount'] += $amountFloat;
    }

    $studentByIdStmt->close();
    $studentByNoStmt->close();
    fclose($handle);

    if (count($result['rows']) === 0 && count($result['errors']) === 0) {
        $result['errors'][] = 'No valid grantee rows found in CSV.';
    }

    return $result;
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

$schemaReadyOnLoad = ensure_disbursed_entry_schema($conn);

$statusType = '';
$statusMessage = '';

$billingBatchId = 0;
$program = '';
$semester = '';
$academicYear = '';
$batchLabel = '';
$region = '';
$disbursedDate = '';
$disbursedAmount = '';
$dateOnAdaDetails = '';
$adaNo = '';
$adminCost = '';
$orNo = '';
$orDate = '';
$attachmentNote = '';
$globalRemark = '';
$deadlineOfLiquidation = '';
$detailsStatusStudentsDisbursed = 0;
$syncBilling = !isset($_POST['sync_billing']) || $_POST['sync_billing'] === '1';
$selectedBatch = null;
$disableDisbursedEditing = false;

if (isset($_POST['save_disbursed_entry'])) {
    $billingBatchId = isset($_POST['billing_batch_id']) ? intval($_POST['billing_batch_id']) : 0;
    $disbursedDate = isset($_POST['disbursed_date']) ? trim($_POST['disbursed_date']) : '';
    $disbursedAmount = isset($_POST['disbursed_amount']) ? trim($_POST['disbursed_amount']) : '';
    $dateOnAdaDetails = isset($_POST['date_on_ada_details']) ? trim($_POST['date_on_ada_details']) : '';
    $adaNo = isset($_POST['ada_no']) ? trim($_POST['ada_no']) : '';
    $adminCost = isset($_POST['admin_cost']) ? trim($_POST['admin_cost']) : '';
    $orNo = isset($_POST['or_no']) ? trim($_POST['or_no']) : '';
    $orDate = isset($_POST['or_date']) ? trim($_POST['or_date']) : '';
    $attachmentNote = isset($_POST['attachment_note']) ? trim($_POST['attachment_note']) : '';
    $globalRemark = isset($_POST['remarks']) ? trim($_POST['remarks']) : '';
    $deadlineOfLiquidation = isset($_POST['deadline_of_liquidation']) ? trim($_POST['deadline_of_liquidation']) : '';
    $syncBilling = isset($_POST['sync_billing']) && $_POST['sync_billing'] === '1';

    if (!csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '')) {
        $statusType = 'danger';
        $statusMessage = 'Invalid request token. Please refresh and try again.';
    } elseif (!$schemaReadyOnLoad && !ensure_disbursed_entry_schema($conn)) {
        $statusType = 'danger';
        $statusMessage = 'Unable to prepare Disbursed table.';
    } elseif ($billingBatchId <= 0) {
        $statusType = 'danger';
        $statusMessage = 'Please select a billing batch before uploading disbursed details.';
    } else {
        $selectedBatch = fetch_billing_batch($conn, $billingBatchId);
        if (!$selectedBatch) {
            $statusType = 'danger';
            $statusMessage = 'Selected billing batch was not found.';
        } else {
            $program = isset($selectedBatch['program']) ? trim($selectedBatch['program']) : '';
            $semester = isset($selectedBatch['semester']) ? trim($selectedBatch['semester']) : '';
            $academicYear = isset($selectedBatch['academic_year']) ? trim($selectedBatch['academic_year']) : '';
            $batchLabel = isset($selectedBatch['batch_label']) ? trim($selectedBatch['batch_label']) : '';
            $region = isset($selectedBatch['region']) ? trim($selectedBatch['region']) : '';
            if (isset($selectedBatch['status']) && strtolower(trim((string)$selectedBatch['status'])) === 'completed') {
                $statusType = 'danger';
                $statusMessage = 'Selected billing batch is already completed. Disbursed completion is locked for this batch.';
            }
        }
    }

    if ($statusType === 'danger') {
        // Validation already handled.
    } elseif ($program === '' || $semester === '' || $academicYear === '' || $disbursedDate === '' || $disbursedAmount === '') {
        $statusType = 'danger';
        $statusMessage = 'Billing batch context, disbursed date, and disbursed amount are required.';
    } elseif (!is_numeric($disbursedAmount) || floatval($disbursedAmount) <= 0) {
        $statusType = 'danger';
        $statusMessage = 'Disbursed amount must be a number greater than 0.';
    } elseif ($adminCost !== '' && (!is_numeric($adminCost) || floatval($adminCost) < 0)) {
        $statusType = 'danger';
        $statusMessage = 'Admin cost must be a number that is 0 or higher.';
    } elseif (!isset($_FILES['grantee_csv']) || $_FILES['grantee_csv']['error'] !== UPLOAD_ERR_OK) {
        $statusType = 'danger';
        $statusMessage = 'Please upload a valid grantee CSV file.';
    } else {
        $normalizedDisbursedDate = parse_date_value_disbursed_entry($disbursedDate);
        $normalizedDateOnAdaDetails = $dateOnAdaDetails !== '' ? parse_date_value_disbursed_entry($dateOnAdaDetails) : '';
        $normalizedOrDate = $orDate !== '' ? parse_date_value_disbursed_entry($orDate) : '';
        $normalizedDeadlineOfLiquidation = $deadlineOfLiquidation !== '' ? parse_date_value_disbursed_entry($deadlineOfLiquidation) : '';

        if ($normalizedDisbursedDate === '') {
            $statusType = 'danger';
            $statusMessage = 'Disbursed date must be a valid date.';
        } elseif ($dateOnAdaDetails !== '' && $normalizedDateOnAdaDetails === '') {
            $statusType = 'danger';
            $statusMessage = 'Date on ADA details must be a valid date when provided.';
        } elseif ($orDate !== '' && $normalizedOrDate === '') {
            $statusType = 'danger';
            $statusMessage = 'OR date must be a valid date when provided.';
        } elseif ($deadlineOfLiquidation !== '' && $normalizedDeadlineOfLiquidation === '') {
            $statusType = 'danger';
            $statusMessage = 'Deadline of liquidation must be a valid date when provided.';
        } else {
            $disbursedDate = $normalizedDisbursedDate;
            $dateOnAdaDetails = ($normalizedDateOnAdaDetails !== '') ? $normalizedDateOnAdaDetails : $normalizedDisbursedDate;
            $orDate = $normalizedOrDate;
            $deadlineOfLiquidation = $normalizedDeadlineOfLiquidation;
            $adminCostValue = ($adminCost === '') ? 0 : floatval($adminCost);

            $parsed = parse_disbursed_grantee_csv($_FILES['grantee_csv']['tmp_name'], $conn);
            if (count($parsed['errors']) > 0) {
                $statusType = 'danger';
                $statusMessage = implode(' | ', $parsed['errors']);
            } else {
                $headerAmount = floatval($disbursedAmount);
                if (abs($parsed['total_amount'] - $headerAmount) > 0.01) {
                    $statusType = 'danger';
                    $statusMessage = 'Disbursed amount does not match sum of grantee disbursed_amount values.';
                } else {
                    $attachmentFile = store_disbursed_attachment_entry(isset($_FILES['attachment_file']) ? $_FILES['attachment_file'] : null);

                    $checkBatchStudentStmt = $conn->prepare("SELECT id FROM disbursed_transaction WHERE billing_batch_id = ? AND stdid = ? LIMIT 1");
                    $updateStmt = $conn->prepare("UPDATE disbursed_transaction SET program = ?, semester = ?, academic_year = ?, batch_label = ?, region = ?, disbursed_date = ?, disbursed_amount = ?, ada_no = ?, or_no = ?, or_date = ?, attachment_note = ?, attachment_file = ?, remarks = ?, created_by = ?, disbursed_status = 'finalized' WHERE billing_batch_id = ? AND stdid = ?");
                    $syncStmt = null;

                    if ($syncBilling) {
                        $syncStmt = $conn->prepare("INSERT INTO fees_transaction(stdid, submitdate, transcation_remark, paid, record_type, program, semester, academic_year, batch_label, region, billing_batch_id) VALUES (?, ?, ?, ?, 'disbursed', ?, ?, ?, ?, ?, ?)");
                    }

                    if (!$checkBatchStudentStmt || !$updateStmt || ($syncBilling && !$syncStmt)) {
                        if ($checkBatchStudentStmt) {
                            $checkBatchStudentStmt->close();
                        }
                        if ($updateStmt) {
                            $updateStmt->close();
                        }
                        if ($syncStmt) {
                            $syncStmt->close();
                        }
                        $statusType = 'danger';
                        $statusMessage = 'Unable to prepare update statements.';
                    } else {
                        $createdBy = isset($_SESSION['rainbow_uid']) ? intval($_SESSION['rainbow_uid']) : 0;
                        $updatedRows = 0;

                        $conn->begin_transaction();
                        try {
                            foreach ($parsed['rows'] as $row) {
                                $sid = intval($row['sid']);
                                $amount = floatval($row['amount']);
                                $rowRemark = trim($row['remark']);
                                $remarks = $rowRemark !== '' ? $rowRemark : $globalRemark;

                                $checkBatchStudentStmt->bind_param('ii', $billingBatchId, $sid);
                                $checkBatchStudentStmt->execute();
                                $checkResult = $checkBatchStudentStmt->get_result();
                                $existingDraft = $checkResult->fetch_assoc();
                                if (!$existingDraft) {
                                    throw new Exception('Student ' . $sid . ' is not part of Billing Batch #' . $billingBatchId . '.');
                                }

                                $updateStmt->bind_param('ssssssdssssssiii', $program, $semester, $academicYear, $batchLabel, $region, $disbursedDate, $amount, $adaNo, $orNo, $orDate, $attachmentNote, $attachmentFile, $remarks, $createdBy, $billingBatchId, $sid);
                                if (!$updateStmt->execute()) {
                                    throw new Exception('Unable to update disbursed row for student ' . $sid . '.');
                                }
                                $updatedRows++;

                                if ($syncBilling) {
                                    $syncRemark = 'Disbursed entry';
                                    if ($adaNo !== '') {
                                        $syncRemark .= ' | ADA ' . $adaNo;
                                    }
                                    if ($orNo !== '') {
                                        $syncRemark .= ' | OR ' . $orNo;
                                    }

                                    $syncStmt->bind_param('issdsssssi', $sid, $disbursedDate, $syncRemark, $amount, $program, $semester, $academicYear, $batchLabel, $region, $billingBatchId);
                                    $syncStmt->execute();

                                    recalc_student_balance_billing_only($conn, $sid);
                                }
                            }

                            $statusStudentsDisbursed = count_finalized_disbursed_students($conn, $billingBatchId);
                            if (!upsert_disbursed_batch_details($conn, $billingBatchId, $dateOnAdaDetails, $adaNo, $adminCostValue, $orNo, $orDate, $statusStudentsDisbursed, $globalRemark, $deadlineOfLiquidation, $createdBy)) {
                                throw new Exception('Unable to update disbursed batch details table.');
                            }

                            $conn->commit();
                            refresh_billing_batch_status($conn, $billingBatchId);
                            $detailsStatusStudentsDisbursed = $statusStudentsDisbursed;
                            $statusType = 'success';
                            $statusMessage = 'Disbursed entry saved for Billing Batch #' . $billingBatchId . '. Finalized grantees: ' . $updatedRows . '. Total amount: ' . number_format($parsed['total_amount'], 2) . '. Batch details updated.';
                        } catch (Exception $e) {
                            $conn->rollback();
                            $statusType = 'danger';
                            $statusMessage = 'Failed to save disbursed entry: ' . $e->getMessage();
                        }

                        $checkBatchStudentStmt->close();
                        $updateStmt->close();
                        if ($syncStmt) {
                            $syncStmt->close();
                        }
                    }
                }
            }
        }
    }
}

if (!isset($_POST['save_disbursed_entry']) && isset($_GET['billing_batch_id']) && ctype_digit((string)$_GET['billing_batch_id'])) {
    $billingBatchId = intval($_GET['billing_batch_id']);
    if ($billingBatchId > 0) {
        $selectedBatch = fetch_billing_batch($conn, $billingBatchId);
        if ($selectedBatch) {
            $program = isset($selectedBatch['program']) ? trim($selectedBatch['program']) : '';
            $semester = isset($selectedBatch['semester']) ? trim($selectedBatch['semester']) : '';
            $academicYear = isset($selectedBatch['academic_year']) ? trim($selectedBatch['academic_year']) : '';
            $batchLabel = isset($selectedBatch['batch_label']) ? trim($selectedBatch['batch_label']) : '';
            $region = isset($selectedBatch['region']) ? trim($selectedBatch['region']) : '';
        }
    }
}

$isSelectedBatchCompleted = ($selectedBatch && isset($selectedBatch['status']) && strtolower(trim((string)$selectedBatch['status'])) === 'completed');
if ($isSelectedBatchCompleted) {
    $disableDisbursedEditing = true;
    if (!isset($_POST['save_disbursed_entry']) && $statusMessage === '') {
        $statusType = 'warning';
        $statusMessage = 'Selected billing batch is already completed. Disbursed completion is locked for this batch.';
    }
}

if ($billingBatchId > 0) {
    $existingBatchDetails = fetch_disbursed_batch_details($conn, $billingBatchId);
    if ($existingBatchDetails) {
        if ($dateOnAdaDetails === '') {
            $dateOnAdaDetails = trim((string)$existingBatchDetails['date_on_ada_details']);
        }
        if ($adaNo === '') {
            $adaNo = trim((string)$existingBatchDetails['ada_no']);
        }
        if ($adminCost === '') {
            $adminCost = trim((string)$existingBatchDetails['admin_cost']);
        }
        if ($orNo === '') {
            $orNo = trim((string)$existingBatchDetails['or_number']);
        }
        if ($orDate === '') {
            $orDate = trim((string)$existingBatchDetails['or_date']);
        }
        if ($globalRemark === '') {
            $globalRemark = trim((string)$existingBatchDetails['remarks']);
        }
        if ($deadlineOfLiquidation === '') {
            $deadlineOfLiquidation = trim((string)$existingBatchDetails['deadline_of_liquidation']);
        }
        $detailsStatusStudentsDisbursed = intval($existingBatchDetails['status_students_disbursed']);
    } else {
        $detailsStatusStudentsDisbursed = count_finalized_disbursed_students($conn, $billingBatchId);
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
$billingBatchOptions = get_billing_batch_options($conn);
?>
<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Disbursed Entry</title>
    <link href="css/bootstrap.css" rel="stylesheet" />
    <link href="css/font-awesome.css" rel="stylesheet" />
    <link href="css/basic.css" rel="stylesheet" />
    <link href="css/custom.css" rel="stylesheet" />
    <style>
        .disbursed-form .form-group {
            margin-bottom: 14px;
        }

        .disbursed-section {
            border: 1px solid #e6e6e6;
            background: #fafafa;
            padding: 12px;
            margin-bottom: 12px;
        }

        .disbursed-section-title {
            margin: 0 0 10px;
            font-size: 12px;
            letter-spacing: 0.4px;
            text-transform: uppercase;
            color: #506070;
            font-weight: 700;
        }

        .disbursed-form label {
            font-weight: 600;
        }
    </style>
</head>
<?php include("php/header.php"); ?>
<div id="page-wrapper">
    <div id="page-inner">
        <div class="row">
            <div class="col-md-12">
                <h1 class="page-head-line">Disbursed Entry
                    <a href="disbursed_report.php" class="btn btn-success btn-sm pull-right" style="border-radius:0%">Back to Disbursed Report</a>
                </h1>
            </div>
        </div>

        <?php if ($statusMessage !== '') { ?>
            <div class="alert alert-<?php echo e($statusType); ?>"><?php echo e($statusMessage); ?></div>
        <?php } ?>

        <div class="panel panel-default">
            <div class="panel-heading">Complete Disbursed Entry (Selected Billing Batch)</div>
            <div class="panel-body">
                <p>Required CSV columns: <strong>student_id</strong> and <strong>amount_received</strong> (or <strong>disbursed_amount</strong>). Optional reference columns: <strong>name</strong>, <strong>course</strong>.</p>
                <p><strong>For student_id input:</strong> use the <strong>Student ID No.</strong> from Student Management (example: <strong>202301001</strong>). Internal numeric ID is also accepted.</p>
                <p><strong>Matching rule:</strong> the system matches <strong>student_id</strong> to either Student ID No. or internal student ID.</p>
                <form action="disbursed_entry.php" method="post" enctype="multipart/form-data" class="disbursed-form">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>" />

                    <div class="row">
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
                            Billing Total: <strong><?php echo number_format(floatval($selectedBatch['billing_total_amount']), 2); ?></strong> |
                            Scholars: <strong><?php echo intval($selectedBatch['scholar_count']); ?></strong> |
                            Status: <strong><?php echo e($selectedBatch['status']); ?></strong> |
                            No. of Students Disbursed: <strong><?php echo intval($detailsStatusStudentsDisbursed); ?></strong>
                        </div>
                        <?php if ($disableDisbursedEditing) { ?>
                            <div class="alert alert-warning" style="margin-bottom:12px;">This billing batch is already completed. You cannot submit new disbursed completion entries for this batch.</div>
                        <?php } ?>
                    <?php } ?>

                    <div class="disbursed-section">
                        <p class="disbursed-section-title">Batch Context</p>
                        <div class="row">
                            <div class="col-md-4 form-group">
                                <label>Program (From Selected Batch)</label>
                                <input type="text" name="program" class="form-control" value="<?php echo e($program); ?>" readonly />
                            </div>
                            <div class="col-md-4 form-group">
                                <label>Academic Year (From Batch)</label>
                                <input type="text" name="academic_year" class="form-control" value="<?php echo e($academicYear); ?>" readonly />
                            </div>
                            <div class="col-md-4 form-group">
                                <label>Semester (From Batch)</label>
                                <input type="text" name="semester" class="form-control" value="<?php echo e($semester); ?>" readonly />
                            </div>
                            <div class="col-md-6 form-group">
                                <label>Batch (From Selected Batch)</label>
                                <input type="text" name="batch_label" class="form-control" value="<?php echo e($batchLabel); ?>" readonly />
                            </div>
                            <div class="col-md-6 form-group">
                                <label>Region (From Batch)</label>
                                <input type="text" name="region" class="form-control" value="<?php echo e($region); ?>" readonly />
                            </div>
                        </div>
                    </div>

                    <div class="disbursed-section">
                        <p class="disbursed-section-title">Disbursement Summary</p>
                        <div class="row">
                            <div class="col-md-3 form-group">
                                <label>ADA Details Date</label>
                                <input type="date" name="date_on_ada_details" class="form-control" value="<?php echo e($dateOnAdaDetails); ?>" />
                            </div>
                            <div class="col-md-3 form-group">
                                <label>Disbursement Date (Required)</label>
                                <input type="date" name="disbursed_date" class="form-control" value="<?php echo e($disbursedDate); ?>" required />
                            </div>
                            <div class="col-md-3 form-group">
                                <label>Total Amount Received (Required)</label>
                                <input type="number" step="0.01" min="0.01" name="disbursed_amount" class="form-control" value="<?php echo e($disbursedAmount); ?>" required />
                            </div>
                            <div class="col-md-3 form-group">
                                <label>Auto Count: Students Disbursed</label>
                                <input type="text" class="form-control" value="<?php echo intval($detailsStatusStudentsDisbursed); ?>" readonly />
                            </div>
                            <div class="col-md-6 form-group">
                                <label>ADA Number</label>
                                <input type="text" name="ada_no" class="form-control" value="<?php echo e($adaNo); ?>" />
                            </div>
                            <div class="col-md-6 form-group">
                                <label>Admin Cost (Optional)</label>
                                <input type="number" step="0.01" min="0" name="admin_cost" class="form-control" value="<?php echo e($adminCost); ?>" />
                            </div>
                        </div>
                    </div>

                    <div class="disbursed-section">
                        <p class="disbursed-section-title">Receipt and Remarks</p>
                        <div class="row">
                            <div class="col-md-4 form-group">
                                <label>Official Receipt Number</label>
                                <input type="text" name="or_no" class="form-control" value="<?php echo e($orNo); ?>" />
                            </div>
                            <div class="col-md-4 form-group">
                                <label>Official Receipt Date</label>
                                <input type="date" name="or_date" class="form-control" value="<?php echo e($orDate); ?>" />
                            </div>
                            <div class="col-md-4 form-group">
                                <label>Liquidation Deadline</label>
                                <input type="date" name="deadline_of_liquidation" class="form-control" value="<?php echo e($deadlineOfLiquidation); ?>" />
                            </div>
                            <div class="col-md-12 form-group">
                                <label>Batch Remarks (Optional)</label>
                                <input type="text" name="remarks" class="form-control" value="<?php echo e($globalRemark); ?>" />
                            </div>
                        </div>
                    </div>

                    <div class="disbursed-section">
                        <p class="disbursed-section-title">Attachments and File Uploads</p>
                        <div class="row">
                            <div class="col-md-12 form-group">
                                <label>Attachment Note (Optional)</label>
                                <input type="text" name="attachment_note" class="form-control" value="<?php echo e($attachmentNote); ?>" />
                            </div>
                            <div class="col-md-6 form-group">
                                <label>Student Disbursement CSV (Required)</label>
                                <input type="file" name="grantee_csv" class="form-control" accept=".csv" required />
                            </div>
                            <div class="col-md-6 form-group">
                                <label>Supporting Document (Optional)</label>
                                <input type="file" name="attachment_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.csv,.xlsx,.xls" />
                            </div>
                        </div>
                    </div>

                    <div class="checkbox" style="margin-bottom:12px;">
                        <label>
                            <input type="checkbox" name="sync_billing" value="1" <?php echo $syncBilling ? 'checked' : ''; ?> />
                            Also sync to Billing ledger (fees_transaction + student balance)
                        </label>
                    </div>

                    <?php if ($disableDisbursedEditing) { ?>
                        <button type="button" class="btn btn-default" style="border-radius:0%" disabled>Batch Already Completed</button>
                    <?php } else { ?>
                        <button type="submit" name="save_disbursed_entry" class="btn btn-primary" style="border-radius:0%">Save and Finalize Disbursement</button>
                    <?php } ?>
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
