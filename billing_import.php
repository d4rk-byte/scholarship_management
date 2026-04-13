<?php $page='fees';
include("php/dbconnect.php");
include("php/checklogin.php");

$downloadTemplate = isset($_GET['download_template']) ? strtolower(trim((string)$_GET['download_template'])) : '';
if ($downloadTemplate === '1' || $downloadTemplate === 'detailed') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="billing_import_template_detailed.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, array('student_id', 'program', 'academic_year', 'semester', 'batch', 'region', 'billing_date', 'billing_amount', 'billing_remark'));
    fputcsv($out, array('5', 'Scholarship A', '2025-2026', '1st Semester', 'OLD', 'VI', '2026-03-22', '2500', 'Initial billing claim'));
    fclose($out);
    exit;
}

if ($downloadTemplate === 'batch' || $downloadTemplate === 'summary') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="billing_import_template_batch_summary.csv"');
    $out = fopen('php://output', 'w');
    // Keep both NO. OF SCHOLARS columns to match operational spreadsheets.
    fputcsv($out, array('PROGRAM', 'AY', 'SEM', 'BATCH', 'REGION', 'NO. OF SCHOLARS', 'DATE OF BILLING', 'NO. OF SCHOLARS', 'AMOUNT'));
    fputcsv($out, array('ACEF-GIAHEP', '2025-2026', '1ST', 'NEW', 'VI', '10', '12-Aug-25', '10', '200000.00'));
    fclose($out);
    exit;
}

$summary = array(
    'total' => 0,
    'valid' => 0,
    'invalid' => 0,
    'imported' => 0,
    'created_batches' => 0,
    'errors' => array()
);
$rows = array();
$statusMessage = '';
$statusType = '';
$detectedFormat = '';
$selectedMode = 'import';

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

function ensure_disbursed_table_for_billing_import($conn)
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

function ensure_billing_schema($conn)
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
    ensure_disbursed_table_for_billing_import($conn);

    return true;
}

function normalize_header_key($header)
{
    $header = trim((string)$header);
    if (substr($header, 0, 3) === "\xEF\xBB\xBF") {
        $header = substr($header, 3);
    }

    $header = str_replace("\xC2\xA0", ' ', $header);
    $header = strtolower($header);
    $header = preg_replace('/[^a-z0-9]+/', '_', $header);

    return trim((string)$header, '_');
}

function normalize_headers($headers)
{
    $normalized = array();
    foreach ($headers as $index => $header) {
        $key = normalize_header_key($header);
        if ($key === '') {
            continue;
        }

        // Keep the first occurrence when duplicated headers exist.
        if (!array_key_exists($key, $normalized)) {
            $normalized[$key] = $index;
        }
    }
    return $normalized;
}

function first_header_index($headerMap, $candidates)
{
    foreach ($candidates as $candidate) {
        $key = normalize_header_key($candidate);
        if (array_key_exists($key, $headerMap)) {
            return $headerMap[$key];
        }
    }
    return null;
}

function get_row_value($row, $index)
{
    if ($index === null || !isset($row[$index])) {
        return '';
    }

    return trim((string)$row[$index]);
}

function normalize_compare_value($value)
{
    $normalized = strtolower(trim((string)$value));
    $normalized = preg_replace('/\s+/', ' ', $normalized);
    return $normalized;
}

function build_scholarship_conflict_note_import($incomingProgramLabel, $studentProgramLabel)
{
    $incomingProgramLabel = trim((string)$incomingProgramLabel);
    $studentProgramLabel = trim((string)$studentProgramLabel);
    if ($incomingProgramLabel === '') {
        $incomingProgramLabel = 'N/A';
    }
    if ($studentProgramLabel === '') {
        $studentProgramLabel = 'N/A';
    }

    return 'Student already assigned to scholarship "' . $studentProgramLabel . '", but CSV row program is "' . $incomingProgramLabel . '".';
}

function normalize_academic_year_value($value)
{
    $value = trim((string)$value);
    if ($value === '') {
        return '';
    }

    // Handle odd separators from copied spreadsheets (UTF-8 and ANSI dash variants).
    $value = str_replace(array(
        "\xE2\x80\x92", // figure dash
        "\xE2\x80\x93", // en dash
        "\xE2\x80\x94", // em dash
        "\xE2\x80\x95", // horizontal bar
        "\xE2\x88\x92", // minus sign
        "\xEF\xBC\x8D", // fullwidth hyphen-minus
        "\xEF\xBF\xBD", // replacement character
        "\x96",          // CP1252 en dash
        "\x97"           // CP1252 em dash
    ), '-', $value);

    $value = preg_replace('/\s*-\s*/', '-', $value);
    $value = preg_replace('/\s+/', ' ', $value);

    return trim($value);
}

function normalize_semester_value($value)
{
    $value = trim((string)$value);
    if ($value === '') {
        return '';
    }

    $lower = strtolower(preg_replace('/\s+/', ' ', $value));
    $lower = str_replace('.', '', $lower);

    $map = array(
        '1st' => '1st Semester',
        '1st sem' => '1st Semester',
        '1st semester' => '1st Semester',
        'first sem' => '1st Semester',
        'first semester' => '1st Semester',
        'sem 1' => '1st Semester',
        'semester 1' => '1st Semester',
        '2nd' => '2nd Semester',
        '2nd sem' => '2nd Semester',
        '2nd semester' => '2nd Semester',
        'second sem' => '2nd Semester',
        'second semester' => '2nd Semester',
        'sem 2' => '2nd Semester',
        'semester 2' => '2nd Semester'
    );

    if (array_key_exists($lower, $map)) {
        return $map[$lower];
    }

    return $value;
}

function parse_decimal_value($value)
{
    $value = trim((string)$value);
    if ($value === '') {
        return null;
    }

    $value = str_replace(',', '', $value);
    $value = preg_replace('/[^0-9.\-]/', '', $value);

    if ($value === '' || $value === '-' || !is_numeric($value)) {
        return null;
    }

    return floatval($value);
}

function parse_int_value($value)
{
    $decimal = parse_decimal_value($value);
    if ($decimal === null) {
        return null;
    }

    return intval(round($decimal));
}

function parse_date_value($value)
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

function detect_billing_csv_layout($headerMap)
{
    $studentIdIndex = first_header_index($headerMap, array('student_id', 'stdid', 'studentid', 'id'));
    if ($studentIdIndex !== null) {
        return 'detailed';
    }

    $programIndex = first_header_index($headerMap, array('program', 'scholarship_program'));
    $academicYearIndex = first_header_index($headerMap, array('academic_year', 'school_year', 'ay'));
    $semesterIndex = first_header_index($headerMap, array('semester', 'term', 'sem'));
    $batchIndex = first_header_index($headerMap, array('batch', 'batch_label', 'batch_name'));
    $regionIndex = first_header_index($headerMap, array('region'));
    $paidIndex = first_header_index($headerMap, array('billing_amount', 'paid', 'amount_paid', 'amount', 'billing_total'));
    $submitDateIndex = first_header_index($headerMap, array('billing_date', 'date_of_billing', 'submitdate', 'submit_date', 'date'));

    if ($programIndex !== null && $academicYearIndex !== null && $semesterIndex !== null && $batchIndex !== null && $regionIndex !== null && $paidIndex !== null && $submitDateIndex !== null) {
        return 'batch_summary';
    }

    return 'unknown';
}

function sync_program_and_academic_year($conn, $program, $academicYear)
{
    $program = trim((string)$program);
    if ($program !== '' && table_exists($conn, 'academic_program')) {
        $programEsc = $conn->real_escape_string($program);
        $conn->query("INSERT INTO academic_program(name, delete_status) VALUES ('{$programEsc}', '0') ON DUPLICATE KEY UPDATE delete_status='0'");
    }

    $academicYear = normalize_academic_year_value($academicYear);
    if ($academicYear !== '' && table_exists($conn, 'academic_year')) {
        $ayEsc = $conn->real_escape_string($academicYear);
        $conn->query("UPDATE academic_year SET delete_status='0' WHERE label = '{$ayEsc}'");
        if (intval($conn->affected_rows) === 0) {
            $conn->query("INSERT INTO academic_year(label, delete_status) VALUES ('{$ayEsc}', '0')");
        }
    }
}

function store_billing_document($file)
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

    $safeName = 'billing_' . date('Ymd_His') . '_' . mt_rand(1000, 9999) . '.' . $ext;
    $targetPath = $uploadDir . DIRECTORY_SEPARATOR . $safeName;
    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        return '';
    }

    return 'uploads/billing_docs/' . $safeName;
}

function recalc_student_balance_for_billing_import($conn, $sid)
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

function redirect_after_billing_import($importedCount, $batchCount)
{
    $query = http_build_query(array(
        'act' => 4,
        'imported' => max(0, intval($importedCount)),
        'batches' => max(0, intval($batchCount))
    ));

    header('Location: fees.php?' . $query);
    exit;
}

function parse_billing_csv($filePath, $conn)
{
    $result = array(
        'rows' => array(),
        'format' => 'unknown',
        'summary' => array(
            'total' => 0,
            'valid' => 0,
            'invalid' => 0,
                        'conflicts' => 0,
            'imported' => 0,
            'created_batches' => 0,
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

    $headerMap = normalize_headers($headers);
    $layout = detect_billing_csv_layout($headerMap);
    $result['format'] = $layout;

    if ($layout === 'unknown') {
        fclose($handle);
        $result['summary']['errors'][] = 'Unsupported CSV layout. Use detailed rows (student_id, program, academic_year, semester, batch, region, billing_date, billing_amount) or batch summary rows (program, ay, sem, batch, region, no_of_scholars, date_of_billing, amount).';
        return $result;
    }

    if ($layout === 'detailed') {
        $studentIdIndex = first_header_index($headerMap, array('student_id', 'stdid', 'studentid', 'id'));
        $programIndex = first_header_index($headerMap, array('program', 'scholarship_program'));
        $academicYearIndex = first_header_index($headerMap, array('academic_year', 'school_year', 'ay'));
        $semesterIndex = first_header_index($headerMap, array('semester', 'term', 'sem'));
        $batchIndex = first_header_index($headerMap, array('batch', 'batch_label', 'batch_name'));
        $regionIndex = first_header_index($headerMap, array('region'));
        $paidIndex = first_header_index($headerMap, array('billing_amount', 'paid', 'amount_paid', 'amount', 'billing_total'));
        $submitDateIndex = first_header_index($headerMap, array('billing_date', 'date_of_billing', 'submitdate', 'submit_date', 'date'));
        $remarkIndex = first_header_index($headerMap, array('billing_remark', 'transcation_remark', 'transaction_remark', 'remark', 'remarks'));

        if ($studentIdIndex === null || $programIndex === null || $academicYearIndex === null || $semesterIndex === null || $batchIndex === null || $regionIndex === null || $paidIndex === null || $submitDateIndex === null) {
            fclose($handle);
            $result['summary']['errors'][] = 'Missing required columns for detailed billing import.';
            return $result;
        }

        $line = 1;
        $seenInGroup = array();
        $studentByIdStmt = $conn->prepare("SELECT id, delete_status, COALESCE(NULLIF(TRIM(scholarship_program), ''), NULLIF(TRIM(degree_program), ''), '') AS student_program FROM student WHERE id = ? LIMIT 1");
        $studentByNoStmt = $conn->prepare("SELECT id, delete_status, COALESCE(NULLIF(TRIM(scholarship_program), ''), NULLIF(TRIM(degree_program), ''), '') AS student_program FROM student WHERE student_id_no = ? LIMIT 1");

        while (($csvRow = fgetcsv($handle)) !== false) {
            $line++;

            if (count(array_filter($csvRow, function ($value) {
                return trim((string)$value) !== '';
            })) === 0) {
                continue;
            }

            $row = array(
                'line' => $line,
                'layout' => $layout,
                'student_id' => get_row_value($csvRow, $studentIdIndex),
                'program' => get_row_value($csvRow, $programIndex),
                'academic_year' => normalize_academic_year_value(get_row_value($csvRow, $academicYearIndex)),
                'semester' => normalize_semester_value(get_row_value($csvRow, $semesterIndex)),
                'batch_label' => get_row_value($csvRow, $batchIndex),
                'region' => get_row_value($csvRow, $regionIndex),
                'scholar_count' => '',
                'paid' => get_row_value($csvRow, $paidIndex),
                'submitdate' => get_row_value($csvRow, $submitDateIndex),
                'transcation_remark' => get_row_value($csvRow, $remarkIndex),
                'group_key' => '',
                'resolved_student_id' => 0,
                'is_conflict' => false,
                'conflict_note' => '',
                'is_valid' => true,
                'errors' => array()
            );

            $result['summary']['total']++;

            if ($row['student_id'] === '') {
                $row['is_valid'] = false;
                $row['errors'][] = 'student_id is required.';
            }

            if ($row['program'] === '') {
                $row['is_valid'] = false;
                $row['errors'][] = 'program is required.';
            }

            if ($row['academic_year'] === '') {
                $row['is_valid'] = false;
                $row['errors'][] = 'academic_year is required.';
            }

            if ($row['semester'] === '') {
                $row['is_valid'] = false;
                $row['errors'][] = 'semester is required.';
            }

            if ($row['batch_label'] === '') {
                $row['is_valid'] = false;
                $row['errors'][] = 'batch is required.';
            }

            if ($row['region'] === '') {
                $row['is_valid'] = false;
                $row['errors'][] = 'region is required.';
            }

            $paidValue = parse_decimal_value($row['paid']);
            if ($paidValue === null || $paidValue <= 0) {
                $row['is_valid'] = false;
                $row['errors'][] = 'billing_amount must be a number greater than 0.';
            } else {
                $row['paid'] = number_format($paidValue, 2, '.', '');
            }

            $normalizedDate = parse_date_value($row['submitdate']);
            if ($normalizedDate === '') {
                $row['is_valid'] = false;
                $row['errors'][] = 'billing_date must be a valid date.';
            } else {
                $row['submitdate'] = $normalizedDate;
            }

            if ($row['is_valid']) {
                $studentData = null;
                if (ctype_digit($row['student_id']) && $studentByIdStmt) {
                    $studentId = intval($row['student_id']);
                    $studentByIdStmt->bind_param('i', $studentId);
                    $studentByIdStmt->execute();
                    $studentResult = $studentByIdStmt->get_result();
                    $studentData = $studentResult->fetch_assoc();
                }

                if (!$studentData && $studentByNoStmt) {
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
                    $row['resolved_student_id'] = intval($studentData['id']);
                    $studentProgramRaw = trim((string)$studentData['student_program']);
                    $rowProgramRaw = trim((string)$row['program']);
                    $studentProgram = normalize_compare_value($studentProgramRaw);
                    $rowProgram = normalize_compare_value($rowProgramRaw);
                    if ($studentProgram === '') {
                        $row['is_valid'] = false;
                        $row['errors'][] = 'Student has no assigned scholarship/degree program.';
                    } elseif ($studentProgram !== $rowProgram) {
                        $row['is_conflict'] = true;
                        $row['conflict_note'] = build_scholarship_conflict_note_import($rowProgramRaw, $studentProgramRaw);
                    }
                }
            }

            if ($row['is_valid']) {
                $row['group_key'] = implode('|', array(
                    normalize_compare_value($row['program']),
                    normalize_compare_value($row['academic_year']),
                    normalize_compare_value($row['semester']),
                    normalize_compare_value($row['batch_label']),
                    normalize_compare_value($row['region']),
                    $row['submitdate']
                ));

                $dupKey = $row['group_key'] . '|' . intval($row['resolved_student_id']);
                if (array_key_exists($dupKey, $seenInGroup)) {
                    $row['is_valid'] = false;
                    $row['errors'][] = 'Duplicate student_id in the same billing batch group.';
                } else {
                    $seenInGroup[$dupKey] = true;
                }
            }

            if ($row['is_valid']) {
                $result['summary']['valid']++;
            } else {
                $result['summary']['invalid']++;
            }
            if (!empty($row['is_conflict'])) {
                $result['summary']['conflicts']++;
            }

            $result['rows'][] = $row;
        }

        if ($studentByIdStmt) {
            $studentByIdStmt->close();
        }
        if ($studentByNoStmt) {
            $studentByNoStmt->close();
        }
        fclose($handle);

        return $result;
    }

    $programIndex = first_header_index($headerMap, array('program', 'scholarship_program'));
    $academicYearIndex = first_header_index($headerMap, array('academic_year', 'school_year', 'ay'));
    $semesterIndex = first_header_index($headerMap, array('semester', 'term', 'sem'));
    $batchIndex = first_header_index($headerMap, array('batch', 'batch_label', 'batch_name'));
    $regionIndex = first_header_index($headerMap, array('region'));
    $scholarCountIndex = first_header_index($headerMap, array('no_of_scholars', 'number_of_scholars', 'scholar_count', 'scholars', 'no_of_grantees'));
    $submitDateIndex = first_header_index($headerMap, array('billing_date', 'date_of_billing', 'submitdate', 'submit_date', 'date'));
    $paidIndex = first_header_index($headerMap, array('billing_amount', 'paid', 'amount_paid', 'amount', 'billing_total'));
    $remarkIndex = first_header_index($headerMap, array('billing_remark', 'transcation_remark', 'transaction_remark', 'remark', 'remarks', 'note', 'notes'));

    if ($programIndex === null || $academicYearIndex === null || $semesterIndex === null || $batchIndex === null || $regionIndex === null || $submitDateIndex === null || $paidIndex === null) {
        fclose($handle);
        $result['summary']['errors'][] = 'Missing required columns for batch summary import.';
        return $result;
    }

    $line = 1;
    $seenGroups = array();
    while (($csvRow = fgetcsv($handle)) !== false) {
        $line++;

        if (count(array_filter($csvRow, function ($value) {
            return trim((string)$value) !== '';
        })) === 0) {
            continue;
        }

        $row = array(
            'line' => $line,
            'layout' => $layout,
            'student_id' => '',
            'program' => get_row_value($csvRow, $programIndex),
            'academic_year' => normalize_academic_year_value(get_row_value($csvRow, $academicYearIndex)),
            'semester' => normalize_semester_value(get_row_value($csvRow, $semesterIndex)),
            'batch_label' => get_row_value($csvRow, $batchIndex),
            'region' => get_row_value($csvRow, $regionIndex),
            'scholar_count' => get_row_value($csvRow, $scholarCountIndex),
            'paid' => get_row_value($csvRow, $paidIndex),
            'submitdate' => get_row_value($csvRow, $submitDateIndex),
            'transcation_remark' => get_row_value($csvRow, $remarkIndex),
            'group_key' => '',
            'is_conflict' => false,
            'conflict_note' => '',
            'is_valid' => true,
            'errors' => array()
        );

        $result['summary']['total']++;

        if ($row['program'] === '') {
            $row['is_valid'] = false;
            $row['errors'][] = 'program is required.';
        }

        if ($row['academic_year'] === '') {
            $row['is_valid'] = false;
            $row['errors'][] = 'academic_year is required.';
        }

        if ($row['semester'] === '') {
            $row['is_valid'] = false;
            $row['errors'][] = 'semester is required.';
        }

        if ($row['batch_label'] === '') {
            $row['is_valid'] = false;
            $row['errors'][] = 'batch is required.';
        }

        if ($row['region'] === '') {
            $row['is_valid'] = false;
            $row['errors'][] = 'region is required.';
        }

        $scholarCount = parse_int_value($row['scholar_count']);
        if ($scholarCount === null || $scholarCount <= 0) {
            $row['is_valid'] = false;
            $row['errors'][] = 'no_of_scholars must be a whole number greater than 0.';
        } else {
            $row['scholar_count'] = strval($scholarCount);
        }

        $paidValue = parse_decimal_value($row['paid']);
        if ($paidValue === null || $paidValue <= 0) {
            $row['is_valid'] = false;
            $row['errors'][] = 'amount must be a number greater than 0.';
        } else {
            $row['paid'] = number_format($paidValue, 2, '.', '');
        }

        $normalizedDate = parse_date_value($row['submitdate']);
        if ($normalizedDate === '') {
            $row['is_valid'] = false;
            $row['errors'][] = 'date_of_billing must be a valid date.';
        } else {
            $row['submitdate'] = $normalizedDate;
        }

        if ($row['is_valid']) {
            $row['group_key'] = implode('|', array(
                normalize_compare_value($row['program']),
                normalize_compare_value($row['academic_year']),
                normalize_compare_value($row['semester']),
                normalize_compare_value($row['batch_label']),
                normalize_compare_value($row['region']),
                $row['submitdate']
            ));

            if (array_key_exists($row['group_key'], $seenGroups)) {
                $row['is_valid'] = false;
                $row['errors'][] = 'Duplicate batch summary row for the same Program/AY/Semester/Batch/Region/Date.';
            } else {
                $seenGroups[$row['group_key']] = true;
            }
        }

        if ($row['is_valid']) {
            $result['summary']['valid']++;
        } else {
            $result['summary']['invalid']++;
        }

        $result['rows'][] = $row;
    }

    fclose($handle);

    return $result;
}

if (isset($_POST['process_upload'])) {
    if (isset($_POST['mode']) && in_array($_POST['mode'], array('preview', 'import'), true)) {
        $selectedMode = $_POST['mode'];
    }

    if (!csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '')) {
        $statusType = 'danger';
        $statusMessage = 'Invalid request token. Please refresh and try again.';
    } elseif (!isset($_FILES['billing_csv']) || $_FILES['billing_csv']['error'] !== UPLOAD_ERR_OK) {
        $statusType = 'danger';
        $statusMessage = 'Please upload a valid CSV file.';
    } else {
        $uploadName = strtolower($_FILES['billing_csv']['name']);
        if (substr($uploadName, -4) !== '.csv') {
            $statusType = 'danger';
            $statusMessage = 'Only .csv files are supported in this import.';
        } else {
            $parsed = parse_billing_csv($_FILES['billing_csv']['tmp_name'], $conn);
            $rows = $parsed['rows'];
            $summary = $parsed['summary'];
            $detectedFormat = isset($parsed['format']) ? $parsed['format'] : 'unknown';
            $formatLabel = ($detectedFormat === 'batch_summary') ? 'Batch Summary' : 'Detailed';

            if (count($summary['errors']) > 0) {
                $statusType = 'danger';
                $statusMessage = implode(' ', $summary['errors']);
            } else {
                $mode = $selectedMode;
                if ($mode === 'import' && $summary['valid'] > 0) {
                    ensure_billing_schema($conn);
                    $signedDocPath = store_billing_document(isset($_FILES['signed_billing_doc']) ? $_FILES['signed_billing_doc'] : null);

                    if ($detectedFormat === 'batch_summary') {
                        $insertBatchStmt = $conn->prepare("INSERT INTO billing_batch(program, academic_year, semester, batch_label, region, billing_date, billing_total_amount, scholar_count, signed_billing_doc, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'open', ?)");

                        if (!$insertBatchStmt) {
                            $statusType = 'danger';
                            $statusMessage = 'Unable to prepare batch summary import statement.';
                        } else {
                            $createdBy = isset($_SESSION['rainbow_uid']) ? intval($_SESSION['rainbow_uid']) : 0;

                            $conn->begin_transaction();
                            try {
                                foreach ($rows as $row) {
                                    if (!$row['is_valid']) {
                                        continue;
                                    }

                                    $batchProgram = $row['program'];
                                    $batchAcademicYear = $row['academic_year'];
                                    $batchSemester = $row['semester'];
                                    $batchLabel = $row['batch_label'];
                                    $batchRegion = $row['region'];
                                    $batchBillingDate = $row['submitdate'];
                                    $batchTotal = floatval($row['paid']);
                                    $batchScholarCount = intval($row['scholar_count']);

                                    sync_program_and_academic_year($conn, $batchProgram, $batchAcademicYear);

                                    $insertBatchStmt->bind_param('ssssssdisi', $batchProgram, $batchAcademicYear, $batchSemester, $batchLabel, $batchRegion, $batchBillingDate, $batchTotal, $batchScholarCount, $signedDocPath, $createdBy);
                                    if (!$insertBatchStmt->execute()) {
                                        throw new Exception('Unable to create billing batch for ' . $batchProgram . '/' . $batchAcademicYear . '/' . $batchSemester . '.');
                                    }

                                    $batchId = intval($insertBatchStmt->insert_id);
                                    if (assign_billing_program_batch_ref($conn, $batchId, $batchProgram) === '') {
                                        throw new Exception('Unable to assign program billing identifier for ' . $batchProgram . '.');
                                    }

                                    $summary['created_batches']++;
                                    $summary['imported']++;
                                }

                                $conn->commit();
                                $statusType = 'success';
                                $statusMessage = 'Batch summary import completed. Created batches: ' . $summary['created_batches'] . '. Invalid rows: ' . $summary['invalid'] . '.';
                                $insertBatchStmt->close();
                                redirect_after_billing_import($summary['imported'], $summary['created_batches']);
                            } catch (Exception $e) {
                                $conn->rollback();
                                $statusType = 'danger';
                                $statusMessage = 'Import failed: ' . $e->getMessage();
                            }

                            $insertBatchStmt->close();
                        }
                    } else {
                        $groups = array();
                        foreach ($rows as $row) {
                            if (!$row['is_valid']) {
                                continue;
                            }
                            $groupKey = $row['group_key'];
                            if (!isset($groups[$groupKey])) {
                                $groups[$groupKey] = array(
                                    'program' => $row['program'],
                                    'academic_year' => $row['academic_year'],
                                    'semester' => $row['semester'],
                                    'batch_label' => $row['batch_label'],
                                    'region' => $row['region'],
                                    'billing_date' => $row['submitdate'],
                                    'total_amount' => 0,
                                    'scholar_count' => 0
                                );
                            }
                            $groups[$groupKey]['total_amount'] += floatval($row['paid']);
                            $groups[$groupKey]['scholar_count']++;
                        }

                        $insertBatchStmt = $conn->prepare("INSERT INTO billing_batch(program, academic_year, semester, batch_label, region, billing_date, billing_total_amount, scholar_count, signed_billing_doc, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'open', ?)");
                        $insertStmt = $conn->prepare("INSERT INTO fees_transaction(stdid, submitdate, transcation_remark, paid, record_type, program, semester, academic_year, batch_label, region, billing_batch_id, signed_billing_doc, conflict_status, conflict_note) VALUES (?, ?, ?, ?, 'billing', ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $insertDraftStmt = $conn->prepare("INSERT INTO disbursed_transaction(stdid, program, semester, academic_year, batch_label, region, billing_batch_id, disbursed_date, disbursed_amount, ada_no, or_no, or_date, attachment_note, attachment_file, remarks, created_by, disbursed_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, '', '', NULL, '', '', ?, ?, 'draft')");

                        if (!$insertBatchStmt || !$insertStmt || !$insertDraftStmt) {
                            if ($insertBatchStmt) {
                                $insertBatchStmt->close();
                            }
                            if ($insertStmt) {
                                $insertStmt->close();
                            }
                            if ($insertDraftStmt) {
                                $insertDraftStmt->close();
                            }
                            $statusType = 'danger';
                            $statusMessage = 'Unable to prepare import statements.';
                        } else {
                            $createdBy = isset($_SESSION['rainbow_uid']) ? intval($_SESSION['rainbow_uid']) : 0;
                            $groupBatchIds = array();

                            $conn->begin_transaction();
                            try {
                                foreach ($groups as $groupKey => $group) {
                                    $batchProgram = $group['program'];
                                    $batchAcademicYear = $group['academic_year'];
                                    $batchSemester = $group['semester'];
                                    $batchLabel = $group['batch_label'];
                                    $batchRegion = $group['region'];
                                    $batchBillingDate = $group['billing_date'];
                                    $batchTotal = floatval($group['total_amount']);
                                    $batchScholarCount = intval($group['scholar_count']);

                                    sync_program_and_academic_year($conn, $batchProgram, $batchAcademicYear);

                                    $insertBatchStmt->bind_param('ssssssdisi', $batchProgram, $batchAcademicYear, $batchSemester, $batchLabel, $batchRegion, $batchBillingDate, $batchTotal, $batchScholarCount, $signedDocPath, $createdBy);
                                    if (!$insertBatchStmt->execute()) {
                                        throw new Exception('Unable to create billing batch for group ' . $batchProgram . '/' . $batchAcademicYear . '/' . $batchSemester . '.');
                                    }

                                    $groupBatchId = intval($insertBatchStmt->insert_id);
                                    if (assign_billing_program_batch_ref($conn, $groupBatchId, $batchProgram) === '') {
                                        throw new Exception('Unable to assign program billing identifier for group ' . $batchProgram . '.');
                                    }

                                    $groupBatchIds[$groupKey] = $groupBatchId;
                                    $summary['created_batches']++;
                                }

                                foreach ($rows as $row) {
                                    if (!$row['is_valid']) {
                                        continue;
                                    }

                                    $sid = intval(isset($row['resolved_student_id']) ? $row['resolved_student_id'] : $row['student_id']);
                                    $submitdate = $row['submitdate'];
                                    $remark = $row['transcation_remark'] === '' ? 'Billing import' : $row['transcation_remark'];
                                    $paid = floatval($row['paid']);
                                    $program = $row['program'];
                                    $semester = $row['semester'];
                                    $academicYear = $row['academic_year'];
                                    $batchLabel = $row['batch_label'];
                                    $region = $row['region'];
                                    $billingBatchId = isset($groupBatchIds[$row['group_key']]) ? intval($groupBatchIds[$row['group_key']]) : 0;
                                    $docPath = $signedDocPath;
                                    $isConflict = !empty($row['is_conflict']);
                                    $conflictStatus = $isConflict ? 'scholarship_conflict' : 'none';
                                    $conflictNote = trim((string)$row['conflict_note']);
                                    if ($isConflict && $conflictNote === '') {
                                        $conflictNote = 'Scholarship conflict detected during billing import.';
                                    }

                                    if ($billingBatchId <= 0) {
                                        throw new Exception('Unable to resolve billing batch for student ' . $sid . '.');
                                    }

                                    $insertStmt->bind_param('issdsssssisss', $sid, $submitdate, $remark, $paid, $program, $semester, $academicYear, $batchLabel, $region, $billingBatchId, $docPath, $conflictStatus, $conflictNote);
                                    if (!$insertStmt->execute()) {
                                        throw new Exception('Unable to save billing row for student ' . $sid . '.');
                                    }

                                    $insertDraftStmt->bind_param('isssssisdsi', $sid, $program, $semester, $academicYear, $batchLabel, $region, $billingBatchId, $submitdate, $paid, $remark, $createdBy);
                                    if (!$insertDraftStmt->execute()) {
                                        throw new Exception('Unable to create draft disbursed row for student ' . $sid . '.');
                                    }

                                    if (!recalc_student_balance_for_billing_import($conn, $sid)) {
                                        throw new Exception('Unable to recalculate balance for student ' . $sid . '.');
                                    }

                                    $summary['imported']++;
                                }

                                $conn->commit();
                                $statusType = 'success';
                                $statusMessage = 'Detailed import completed. Imported rows: ' . $summary['imported'] . '. Conflict-flagged rows: ' . intval(isset($summary['conflicts']) ? $summary['conflicts'] : 0) . '. Created batches: ' . $summary['created_batches'] . '. Invalid rows: ' . $summary['invalid'] . '.';
                                $insertBatchStmt->close();
                                $insertStmt->close();
                                $insertDraftStmt->close();
                                redirect_after_billing_import($summary['imported'], $summary['created_batches']);
                            } catch (Exception $e) {
                                $conn->rollback();
                                $statusType = 'danger';
                                $statusMessage = 'Import failed: ' . $e->getMessage();
                            }

                            $insertBatchStmt->close();
                            $insertStmt->close();
                            $insertDraftStmt->close();
                        }
                    }
                } else {
                    $statusType = 'info';
                    $statusMessage = 'Preview complete (' . $formatLabel . '). Valid rows: ' . $summary['valid'] . '. Conflict-flagged rows: ' . intval(isset($summary['conflicts']) ? $summary['conflicts'] : 0) . '. Invalid rows: ' . $summary['invalid'] . '. No data saved yet.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Billing CSV Import</title>
    <link href="css/bootstrap.css" rel="stylesheet" />
    <link href="css/font-awesome.css" rel="stylesheet" />
    <link href="css/basic.css" rel="stylesheet" />
    <link href="css/custom.css" rel="stylesheet" />
        <style>
            .billing-conflict-row td {
                background-color: #f9d6d6 !important;
                color: #7d1d1d;
            }
        </style>
</head>
<?php include("php/header.php"); ?>
<div id="page-wrapper">
    <div id="page-inner">
        <div class="row">
            <div class="col-md-12">
                <h1 class="page-head-line">Billing CSV Import
                    <a href="fees.php" class="btn btn-success btn-sm pull-right" style="border-radius:0%">Back to Billing</a>
                </h1>
            </div>
        </div>

        <?php if ($statusMessage !== '') { ?>
            <div class="alert alert-<?php echo e($statusType); ?>"><?php echo e($statusMessage); ?></div>
        <?php } ?>

        <div class="panel panel-default">
            <div class="panel-heading">Upload Billing CSV</div>
            <div class="panel-body">
                <p>Download templates:
                    <a href="billing_import.php?download_template=detailed">billing_import_template_detailed.csv</a>
                    |
                    <a href="billing_import.php?download_template=batch">billing_import_template_batch_summary.csv</a>
                </p>
                <form action="billing_import.php" method="post" enctype="multipart/form-data" class="form-inline">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>" />
                    <div class="form-group">
                        <label for="billing_csv" style="display:block; margin-bottom:4px;">Billing CSV File (Required)</label>
                        <input type="file" id="billing_csv" name="billing_csv" class="form-control" accept=".csv" required />
                    </div>
                    <div class="form-group" style="margin-left:8px;">
                        <label for="signed_billing_doc" style="display:block; margin-bottom:4px;">Signed Billing Document (Optional)</label>
                        <input type="file" id="signed_billing_doc" name="signed_billing_doc" class="form-control" accept=".pdf,.jpg,.jpeg,.png" />
                    </div>
                    <div class="form-group" style="margin-left:8px;">
                        <label for="mode" style="display:block; margin-bottom:4px;">Action</label>
                        <select id="mode" name="mode" class="form-control">
                            <option value="import" <?php echo ($selectedMode === 'import') ? 'selected="selected"' : ''; ?>>Import to Billing Records</option>
                            <option value="preview" <?php echo ($selectedMode === 'preview') ? 'selected="selected"' : ''; ?>>Preview Only (No Save)</option>
                        </select>
                    </div>
                    <button type="submit" name="process_upload" class="btn btn-primary" style="border-radius:0%; margin-left:8px; margin-top:24px;">Process</button>
                </form>
            </div>
        </div>

        <?php if (count($rows) > 0) { ?>
            <div class="panel panel-default">
                <div class="panel-heading">Import Result Details</div>
                <div class="panel-body table-responsive">
                    <p class="text-danger" style="font-weight:600;">Rows highlighted in red indicate scholarship conflict.</p>
                    <table class="table table-striped table-bordered">
                        <thead>
                            <tr>
                                <th>Line</th>
                                <th>Layout</th>
                                <th>Student ID</th>
                                <th>Program</th>
                                <th>AY</th>
                                <th>Semester</th>
                                <th>Batch</th>
                                <th>Region</th>
                                <th>Scholars</th>
                                <th>Billing Amount</th>
                                <th>Billing Date</th>
                                <th>Billing Remark</th>
                                <th>Status</th>
                                <th>Errors</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($rows as $row) { ?>
                            <tr class="<?php echo !empty($row['is_conflict']) ? 'billing-conflict-row' : ''; ?>">
                                <td><?php echo e($row['line']); ?></td>
                                <td><?php echo (isset($row['layout']) && $row['layout'] === 'batch_summary') ? 'Batch Summary' : 'Detailed'; ?></td>
                                <td><?php echo e($row['student_id']); ?></td>
                                <td><?php echo e($row['program']); ?></td>
                                <td><?php echo e($row['academic_year']); ?></td>
                                <td><?php echo e($row['semester']); ?></td>
                                <td><?php echo e($row['batch_label']); ?></td>
                                <td><?php echo e($row['region']); ?></td>
                                <td><?php echo e(isset($row['scholar_count']) ? $row['scholar_count'] : ''); ?></td>
                                <td><?php echo e($row['paid']); ?></td>
                                <td><?php echo e($row['submitdate']); ?></td>
                                <td><?php echo e($row['transcation_remark']); ?></td>
                                <td><?php echo !$row['is_valid'] ? 'Invalid' : (!empty($row['is_conflict']) ? 'Conflict' : 'Valid'); ?></td>
                                <td><?php echo e(!$row['is_valid'] ? implode('; ', $row['errors']) : (!empty($row['is_conflict']) ? (isset($row['conflict_note']) ? $row['conflict_note'] : '') : '')); ?></td>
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

