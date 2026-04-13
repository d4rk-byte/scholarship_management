<?php $page='fees';
include("php/dbconnect.php");
include("php/checklogin.php");

function ensure_fees_transaction_schema($conn)
{
  db_add_column_if_missing($conn, 'fees_transaction', 'record_type', "VARCHAR(20) NOT NULL DEFAULT 'billing'");
  db_add_column_if_missing($conn, 'fees_transaction', 'program', "VARCHAR(150) NOT NULL DEFAULT ''");
  db_add_column_if_missing($conn, 'fees_transaction', 'semester', "VARCHAR(60) NOT NULL DEFAULT ''");
  db_add_column_if_missing($conn, 'fees_transaction', 'academic_year', "VARCHAR(30) NOT NULL DEFAULT ''");
  db_add_column_if_missing($conn, 'fees_transaction', 'signed_billing_doc', "VARCHAR(255) NOT NULL DEFAULT ''");
  db_add_column_if_missing($conn, 'fees_transaction', 'conflict_status', "VARCHAR(40) NOT NULL DEFAULT 'none'");
  db_add_column_if_missing($conn, 'fees_transaction', 'conflict_note', "VARCHAR(255) NOT NULL DEFAULT ''");
}

function ensure_disbursed_table_for_billing_sync($conn)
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
  return $ok;
}

function ensure_billing_batch_schema_for_fees_actions($conn)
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
      delete_status ENUM('0','1') NOT NULL DEFAULT '0',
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
  db_add_column_if_missing($conn, 'billing_batch', 'delete_status', "ENUM('0','1') NOT NULL DEFAULT '0'");
  db_add_column_if_missing($conn, 'billing_batch', 'program_batch_ref', "VARCHAR(80) DEFAULT NULL");
  db_add_index_if_missing($conn, 'billing_batch', 'uk_program_batch_ref', "ADD UNIQUE KEY uk_program_batch_ref (program_batch_ref)");
  ensure_billing_program_batch_refs($conn);

  return $ok;
}

function normalize_batch_upload_header_key($header)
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

function normalize_batch_upload_headers($headers)
{
  $normalized = array();
  foreach ($headers as $idx => $header) {
    $key = normalize_batch_upload_header_key($header);
    if ($key !== '' && !array_key_exists($key, $normalized)) {
      $normalized[$key] = $idx;
    }
  }
  return $normalized;
}

function first_batch_upload_header_index($headerMap, $candidates)
{
  foreach ($candidates as $candidate) {
    $key = normalize_batch_upload_header_key($candidate);
    if (array_key_exists($key, $headerMap)) {
      return $headerMap[$key];
    }
  }
  return null;
}

function parse_decimal_upload_value($value)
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

function normalize_program_compare_value($value)
{
  $normalized = strtolower(trim((string)$value));
  $normalized = preg_replace('/\s+/', ' ', $normalized);
  return $normalized;
}

function build_scholarship_conflict_note($batchProgramLabel, $studentProgramLabel)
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

function recalc_student_balance_for_batch_upload($conn, $sid)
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

function recalc_billing_batch_scholar_count($conn, $batchId)
{
  $batchId = intval($batchId);
  if ($batchId <= 0) {
    return 0;
  }

  $count = 0;
  $sumStmt = $conn->prepare("SELECT COUNT(DISTINCT stdid) AS total_students FROM fees_transaction WHERE COALESCE(record_type, 'billing') = 'billing' AND billing_batch_id = ?");
  if ($sumStmt) {
    $sumStmt->bind_param('i', $batchId);
    $sumStmt->execute();
    $result = $sumStmt->get_result();
    $row = $result->fetch_assoc();
    $count = isset($row['total_students']) ? intval($row['total_students']) : 0;
    $sumStmt->close();
  }

  $updateStmt = $conn->prepare("UPDATE billing_batch SET scholar_count = ? WHERE id = ?");
  if ($updateStmt) {
    $updateStmt->bind_param('ii', $count, $batchId);
    $updateStmt->execute();
    $updateStmt->close();
  }

  return $count;
}

function sync_program_and_academic_year_for_fees($conn, $program, $academicYear)
{
  $program = trim((string)$program);
  if ($program !== '' && table_exists($conn, 'academic_program')) {
    $programEsc = $conn->real_escape_string($program);
    $conn->query("INSERT INTO academic_program(name, delete_status) VALUES ('{$programEsc}', '0') ON DUPLICATE KEY UPDATE delete_status='0'");
  }

  $academicYear = trim((string)$academicYear);
  if ($academicYear !== '' && table_exists($conn, 'academic_year')) {
    $ayEsc = $conn->real_escape_string($academicYear);
    $conn->query("UPDATE academic_year SET delete_status='0' WHERE label='{$ayEsc}'");
    if (intval($conn->affected_rows) === 0) {
      $conn->query("INSERT INTO academic_year(label, delete_status) VALUES ('{$ayEsc}', '0')");
    }
  }
}

function parse_batch_students_upload_csv($tmpPath, $conn, $batchId, $expectedProgram)
{
  $result = array(
    'rows' => array(),
    'errors' => array(),
    'skipped' => 0,
    'conflicts' => 0,
    'total_amount' => 0
  );

  $handle = fopen($tmpPath, 'r');
  if (!$handle) {
    $result['errors'][] = 'Unable to read student CSV.';
    return $result;
  }

  $headers = fgetcsv($handle);
  if (!$headers) {
    fclose($handle);
    $result['errors'][] = 'Student CSV is empty.';
    return $result;
  }

  $headerMap = normalize_batch_upload_headers($headers);
  $sidIdx = first_batch_upload_header_index($headerMap, array('student_id', 'student id', 'stdid', 'studentid', 'id'));
  $amountIdx = first_batch_upload_header_index($headerMap, array('amount', 'billing_amount', 'amount_paid'));
  $nameIdx = first_batch_upload_header_index($headerMap, array('name', 'student_name'));
  $courseIdx = first_batch_upload_header_index($headerMap, array('course', 'program', 'degree_program'));
  $yearIdx = first_batch_upload_header_index($headerMap, array('year', 'year_level', 'grade'));
  $remarkIdx = first_batch_upload_header_index($headerMap, array('remark', 'remarks', 'billing_remark'));

  if ($sidIdx === null || $amountIdx === null) {
    fclose($handle);
    $result['errors'][] = 'CSV must include student_id and amount columns.';
    return $result;
  }

  $expectedProgramNormalized = normalize_program_compare_value($expectedProgram);
  $expectedProgramLabel = trim((string)$expectedProgram);
  $seenFileStudents = array();

  $studentByIdStmt = $conn->prepare("SELECT id, delete_status,
    COALESCE(NULLIF(TRIM(scholarship_program), ''), NULLIF(TRIM(degree_program), ''), '') AS student_program,
    COALESCE(NULLIF(TRIM(year_level), ''), NULLIF(TRIM(grade), ''), '') AS student_year_level,
    sname
    FROM student WHERE id = ? LIMIT 1");
  $studentByNoStmt = $conn->prepare("SELECT id, delete_status,
    COALESCE(NULLIF(TRIM(scholarship_program), ''), NULLIF(TRIM(degree_program), ''), '') AS student_program,
    COALESCE(NULLIF(TRIM(year_level), ''), NULLIF(TRIM(grade), ''), '') AS student_year_level,
    sname
    FROM student WHERE student_id_no = ? LIMIT 1");
  $existsStmt = $conn->prepare("SELECT id FROM fees_transaction WHERE COALESCE(record_type, 'billing') = 'billing' AND billing_batch_id = ? AND stdid = ? LIMIT 1");

  $line = 1;
  while (($row = fgetcsv($handle)) !== false) {
    $line++;

    if (count(array_filter($row, function ($value) {
      return trim((string)$value) !== '';
    })) === 0) {
      continue;
    }

    $sid = isset($row[$sidIdx]) ? trim((string)$row[$sidIdx]) : '';
    $amountRaw = isset($row[$amountIdx]) ? trim((string)$row[$amountIdx]) : '';
    $name = ($nameIdx !== null && isset($row[$nameIdx])) ? trim((string)$row[$nameIdx]) : '';
    $course = ($courseIdx !== null && isset($row[$courseIdx])) ? trim((string)$row[$courseIdx]) : '';
    $year = ($yearIdx !== null && isset($row[$yearIdx])) ? trim((string)$row[$yearIdx]) : '';
    $remark = ($remarkIdx !== null && isset($row[$remarkIdx])) ? trim((string)$row[$remarkIdx]) : '';

    $errors = array();
    $isConflict = false;
    $conflictNote = '';
    if ($sid === '') {
      $errors[] = 'student_id is required';
    }
    $amount = parse_decimal_upload_value($amountRaw);
    if ($amount === null || $amount <= 0) {
      $errors[] = 'amount must be greater than 0';
    }

    $studentData = null;
    $resolvedStudentId = 0;
    if (count($errors) === 0) {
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
        $errors[] = 'student not found';
      } elseif ($studentData['delete_status'] !== '0') {
        $errors[] = 'student is inactive';
      } else {
        $resolvedStudentId = intval($studentData['id']);
        if (isset($seenFileStudents[$resolvedStudentId])) {
          $errors[] = 'duplicate student_id in file';
        } else {
          $seenFileStudents[$resolvedStudentId] = true;
        }

        $studentProgramRaw = trim((string)$studentData['student_program']);
        $studentProgram = normalize_program_compare_value($studentProgramRaw);
        if ($studentProgram === '') {
          $errors[] = 'student has no program assigned';
        } elseif ($expectedProgramNormalized !== '' && $studentProgram !== $expectedProgramNormalized) {
          $isConflict = true;
          $conflictNote = build_scholarship_conflict_note($expectedProgramLabel, $studentProgramRaw);
        }

        if ($year !== '') {
          $studentYearLevel = normalize_program_compare_value($studentData['student_year_level']);
          if ($studentYearLevel !== '' && normalize_program_compare_value($year) !== $studentYearLevel) {
            $errors[] = 'student year does not match';
          }
        }
      }
    }

    if (count($errors) === 0 && $existsStmt) {
      $existsStmt->bind_param('ii', $batchId, $resolvedStudentId);
      $existsStmt->execute();
      $existsRes = $existsStmt->get_result();
      if ($existsRes && $existsRes->num_rows > 0) {
        $result['skipped']++;
        continue;
      }
    }

    if (count($errors) > 0) {
      $lineLabel = 'Line ' . $line;
      if ($sid !== '') {
        $lineLabel .= ' [student_id: ' . $sid . ']';
      }
      $result['errors'][] = $lineLabel . ': ' . implode(', ', $errors);
      continue;
    }

    $remarkParts = array();
    if ($remark !== '') {
      $remarkParts[] = $remark;
    }
    if ($name !== '') {
      $remarkParts[] = 'Name: ' . $name;
    }
    if ($course !== '') {
      $remarkParts[] = 'Course: ' . $course;
    }
    if ($year !== '') {
      $remarkParts[] = 'Year: ' . $year;
    }
    if ($isConflict && $conflictNote !== '') {
      $remarkParts[] = 'Conflict: ' . $conflictNote;
    }

    $rowRemark = implode(' | ', $remarkParts);

    $result['rows'][] = array(
      'sid' => $resolvedStudentId,
      'amount' => floatval($amount),
      'remark' => $rowRemark,
      'is_conflict' => $isConflict,
      'conflict_note' => $conflictNote
    );
    $result['total_amount'] += floatval($amount);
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
  if ($existsStmt) {
    $existsStmt->close();
  }
  fclose($handle);

  return $result;
}

function get_distinct_billing_batch_values($conn, $column)
{
  $allowed = array('batch_label', 'region');
  if (!in_array($column, $allowed, true)) {
    return array();
  }

  if (!table_exists($conn, 'billing_batch')) {
    return array();
  }

  $values = array();
  $sql = "SELECT DISTINCT TRIM(`{$column}`) AS value
          FROM billing_batch
          WHERE COALESCE(delete_status, '0') = '0'
            AND COALESCE(TRIM(`{$column}`), '') <> ''
          ORDER BY value ASC";
  $result = $conn->query($sql);
  if ($result) {
    while ($row = $result->fetch_assoc()) {
      if (isset($row['value'])) {
        $values[] = $row['value'];
      }
    }
    $result->free();
  }

  return $values;
}

function get_billing_batch_context_rows($conn)
{
  if (!table_exists($conn, 'billing_batch')) {
    return array();
  }

  $rows = array();
  $sql = "SELECT DISTINCT
            TRIM(program) AS program,
            TRIM(academic_year) AS academic_year,
            TRIM(semester) AS semester,
            TRIM(batch_label) AS batch_label,
            TRIM(region) AS region
          FROM billing_batch
          WHERE COALESCE(delete_status, '0') = '0'
            AND COALESCE(TRIM(program), '') <> ''
            AND COALESCE(TRIM(academic_year), '') <> ''
            AND COALESCE(TRIM(semester), '') <> ''
          ORDER BY program ASC, academic_year ASC, semester ASC, batch_label ASC, region ASC";
  $result = $conn->query($sql);
  if ($result) {
    while ($row = $result->fetch_assoc()) {
      $rows[] = $row;
    }
    $result->free();
  }

  return $rows;
}

function get_billing_batch_view_payload($conn, $batchId, $studentSearch, $conflictsOnly = false)
{
  $payload = array(
    'batch' => null,
    'actual_scholars' => 0,
    'linked_total' => 0,
    'rows' => array()
  );

  $batchId = intval($batchId);
  if ($batchId <= 0 || !table_exists($conn, 'billing_batch')) {
    return $payload;
  }

  $batchStmt = $conn->prepare("SELECT id, program_batch_ref, program, academic_year, semester, batch_label, region, billing_date, billing_total_amount, scholar_count, status FROM billing_batch WHERE id = ? AND COALESCE(delete_status,'0')='0' LIMIT 1");
  if (!$batchStmt) {
    return $payload;
  }

  $batchStmt->bind_param('i', $batchId);
  $batchStmt->execute();
  $batchRes = $batchStmt->get_result();
  $batch = $batchRes->fetch_assoc();
  $batchStmt->close();

  if (!$batch) {
    return $payload;
  }
  $payload['batch'] = $batch;

  $sumStmt = $conn->prepare("SELECT COUNT(DISTINCT stdid) AS total_students, COALESCE(SUM(paid), 0) AS total_amount FROM fees_transaction WHERE COALESCE(record_type, 'billing') = 'billing' AND billing_batch_id = ?");
  if ($sumStmt) {
    $sumStmt->bind_param('i', $batchId);
    $sumStmt->execute();
    $sumRes = $sumStmt->get_result();
    $sumRow = $sumRes->fetch_assoc();
    $payload['actual_scholars'] = isset($sumRow['total_students']) ? intval($sumRow['total_students']) : 0;
    $payload['linked_total'] = isset($sumRow['total_amount']) ? floatval($sumRow['total_amount']) : 0;
    $sumStmt->close();
  }

  $searchSql = '';
  $studentSearch = trim((string)$studentSearch);
  if ($studentSearch !== '') {
    $searchEsc = $conn->real_escape_string($studentSearch);
    $searchSql = " AND (COALESCE(s.sname, '') LIKE '%{$searchEsc}%'
      OR COALESCE(s.student_id_no, '') LIKE '%{$searchEsc}%'
      OR COALESCE(NULLIF(TRIM(s.degree_program), ''), NULLIF(TRIM(s.scholarship_program), ''), '') LIKE '%{$searchEsc}%'
      OR CAST(ft.stdid AS CHAR) LIKE '%{$searchEsc}%'
      OR COALESCE(s.contact, '') LIKE '%{$searchEsc}%'
      OR COALESCE(NULLIF(s.year_level, ''), NULLIF(s.grade, ''), '') LIKE '%{$searchEsc}%')";
  }

  $conflictsOnly = ($conflictsOnly === true);
  $conflictFilterSql = '';
  if ($conflictsOnly) {
    $conflictFilterSql = " AND COALESCE(ft.conflict_status, 'none') = 'scholarship_conflict'";
  }

  $listSql = "SELECT ft.stdid, ft.paid, ft.submitdate, ft.transcation_remark,
      COALESCE(ft.conflict_status, 'none') AS conflict_status,
      COALESCE(ft.conflict_note, '') AS conflict_note,
      s.sname, s.contact, s.student_id_no,
      COALESCE(NULLIF(TRIM(s.scholarship_program), ''), NULLIF(TRIM(s.degree_program), ''), '') AS student_program,
      COALESCE(NULLIF(TRIM(s.degree_program), ''), NULLIF(TRIM(s.scholarship_program), ''), '') AS course,
      COALESCE(NULLIF(s.year_level, ''), NULLIF(s.grade, ''), '') AS year_level
    FROM fees_transaction ft
    LEFT JOIN student s ON s.id = ft.stdid
    WHERE COALESCE(ft.record_type, 'billing') = 'billing'
      AND ft.billing_batch_id = {$batchId}{$searchSql}{$conflictFilterSql}
    ORDER BY s.sname ASC, ft.id ASC";
  $listRes = $conn->query($listSql);
  if ($listRes) {
    while ($row = $listRes->fetch_assoc()) {
      $payload['rows'][] = $row;
    }
    $listRes->free();
  }

  return $payload;
}

function stream_billing_batch_conflicts_csv($conn, $batchId)
{
  $batchId = intval($batchId);
  if ($batchId <= 0 || !table_exists($conn, 'billing_batch')) {
    return false;
  }

  $batchStmt = $conn->prepare("SELECT id, program, academic_year, semester, batch_label, region FROM billing_batch WHERE id = ? AND COALESCE(delete_status, '0') = '0' LIMIT 1");
  if (!$batchStmt) {
    return false;
  }

  $batchStmt->bind_param('i', $batchId);
  $batchStmt->execute();
  $batchRes = $batchStmt->get_result();
  $batch = $batchRes->fetch_assoc();
  $batchStmt->close();
  if (!$batch) {
    return false;
  }

  $rowsStmt = $conn->prepare("SELECT ft.stdid, ft.submitdate, ft.paid,
      COALESCE(ft.conflict_note, '') AS conflict_note,
      s.student_id_no, s.sname,
      COALESCE(NULLIF(TRIM(s.scholarship_program), ''), NULLIF(TRIM(s.degree_program), ''), '') AS student_program
    FROM fees_transaction ft
    LEFT JOIN student s ON s.id = ft.stdid
    WHERE COALESCE(ft.record_type, 'billing') = 'billing'
      AND ft.billing_batch_id = ?
      AND COALESCE(ft.conflict_status, 'none') = 'scholarship_conflict'
    ORDER BY s.sname ASC, ft.id ASC");
  if (!$rowsStmt) {
    return false;
  }

  $rowsStmt->bind_param('i', $batchId);
  $rowsStmt->execute();
  $rowsRes = $rowsStmt->get_result();

  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="billing_batch_' . $batchId . '_scholarship_conflicts.csv"');
  $out = fopen('php://output', 'w');

  fputcsv($out, array('batch_id', 'batch_program', 'student_id', 'student_name', 'student_existing_program', 'billing_date', 'amount', 'conflict_note'));
  while ($row = $rowsRes->fetch_assoc()) {
    $studentIdNo = (isset($row['student_id_no']) && trim((string)$row['student_id_no']) !== '') ? $row['student_id_no'] : strval(intval($row['stdid']));
    fputcsv($out, array(
      intval($batch['id']),
      isset($batch['program']) ? $batch['program'] : '',
      $studentIdNo,
      isset($row['sname']) ? $row['sname'] : '',
      isset($row['student_program']) ? $row['student_program'] : '',
      isset($row['submitdate']) ? $row['submitdate'] : '',
      number_format(floatval(isset($row['paid']) ? $row['paid'] : 0), 2, '.', ''),
      isset($row['conflict_note']) ? $row['conflict_note'] : ''
    ));
  }

  fclose($out);
  $rowsStmt->close();
  return true;
}

ensure_fees_transaction_schema($conn);
$disbursedTableReady = ensure_disbursed_table_for_billing_sync($conn);
ensure_billing_batch_schema_for_fees_actions($conn);
$selectedBillingProgram = isset($_GET['billing_program']) ? trim($_GET['billing_program']) : '';
$selectedBillingAcademicYear = isset($_GET['billing_academic_year']) ? trim($_GET['billing_academic_year']) : '';
$selectedBillingSemester = isset($_GET['billing_semester']) ? trim($_GET['billing_semester']) : '';
$selectedBillingBatch = isset($_GET['billing_batch']) ? trim($_GET['billing_batch']) : '';
$selectedBillingRegion = isset($_GET['billing_region']) ? trim($_GET['billing_region']) : '';
$selectedBillingBatchId = isset($_GET['billing_batch_id']) ? trim($_GET['billing_batch_id']) : '';
$selectedBillingDateFrom = isset($_GET['billing_date_from']) ? trim($_GET['billing_date_from']) : '';
$selectedBillingDateTo = isset($_GET['billing_date_to']) ? trim($_GET['billing_date_to']) : '';
$selectedBillingStatus = isset($_GET['billing_status']) ? trim($_GET['billing_status']) : '';
$viewBillingBatchId = (isset($_GET['view_batch_id']) && ctype_digit((string)$_GET['view_batch_id'])) ? intval($_GET['view_batch_id']) : 0;
$viewStudentSearch = isset($_GET['student_search']) ? trim($_GET['student_search']) : '';

$programFilterOptions = get_program_options($conn);
if ($selectedBillingProgram !== '' && !in_array($selectedBillingProgram, $programFilterOptions, true)) {
  array_unshift($programFilterOptions, $selectedBillingProgram);
}

$academicYearFilterOptions = get_academic_year_options($conn);
if ($selectedBillingAcademicYear !== '' && !in_array($selectedBillingAcademicYear, $academicYearFilterOptions, true)) {
  array_unshift($academicYearFilterOptions, $selectedBillingAcademicYear);
}

$semesterFilterOptions = get_semester_options();
if ($selectedBillingSemester !== '' && !in_array($selectedBillingSemester, $semesterFilterOptions, true)) {
  array_unshift($semesterFilterOptions, $selectedBillingSemester);
}

$batchFilterOptions = get_distinct_billing_batch_values($conn, 'batch_label');
if ($selectedBillingBatch !== '' && !in_array($selectedBillingBatch, $batchFilterOptions, true)) {
  array_unshift($batchFilterOptions, $selectedBillingBatch);
}

$regionFilterOptions = get_distinct_billing_batch_values($conn, 'region');
if ($selectedBillingRegion !== '' && !in_array($selectedBillingRegion, $regionFilterOptions, true)) {
  array_unshift($regionFilterOptions, $selectedBillingRegion);
}

$billingBatchContextRows = get_billing_batch_context_rows($conn);

$errormsg= '';
if(isset($_POST['batch_action']))
{
if(!csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : ''))
{
$errormsg = "<div class='alert alert-danger'><strong>Error!</strong> Invalid request token. Please refresh and try again.</div>";
}else
{
$batchAction = trim((string)$_POST['batch_action']);
$batchId = (isset($_POST['billing_batch_id']) && ctype_digit((string)$_POST['billing_batch_id'])) ? intval($_POST['billing_batch_id']) : 0;

if($batchId <= 0)
{
$errormsg = "<div class='alert alert-danger'><strong>Error!</strong> Invalid billing batch.</div>";
}
else
{
$batchStmt = $conn->prepare("SELECT id, program, academic_year, semester, batch_label, region, billing_date, billing_total_amount, signed_billing_doc, status, COALESCE(delete_status,'0') AS delete_status FROM billing_batch WHERE id = ? LIMIT 1");
$batch = null;
if($batchStmt)
{
$batchStmt->bind_param('i', $batchId);
$batchStmt->execute();
$batchRes = $batchStmt->get_result();
$batch = $batchRes->fetch_assoc();
$batchStmt->close();
}

if(!$batch || $batch['delete_status'] !== '0')
{
$errormsg = "<div class='alert alert-danger'><strong>Error!</strong> Billing batch not found or already archived.</div>";
}
else if($batchAction === 'archive_batch')
{
$archiveStmt = $conn->prepare("UPDATE billing_batch SET delete_status='1', status='archived' WHERE id = ? AND COALESCE(delete_status,'0')='0'");
if($archiveStmt)
{
$archiveStmt->bind_param('i', $batchId);
$archiveStmt->execute();
$affected = $archiveStmt->affected_rows;
$archiveStmt->close();

if($affected > 0)
{
echo '<script type="text/javascript">window.location="fees.php?act=7";</script>';
exit;
}
else
{
$errormsg = "<div class='alert alert-warning'><strong>Warning!</strong> Batch was not archived. It may already be archived.</div>";
}
}
else
{
$errormsg = "<div class='alert alert-danger'><strong>Error!</strong> Unable to archive billing batch.</div>";
}
}
else if($batchAction === 'edit_batch')
{
$program = isset($_POST['program']) ? trim((string)$_POST['program']) : '';
$academicYear = isset($_POST['academic_year']) ? trim((string)$_POST['academic_year']) : '';
$semester = isset($_POST['semester']) ? trim((string)$_POST['semester']) : '';
$batchLabel = isset($_POST['batch_label']) ? trim((string)$_POST['batch_label']) : '';
$region = isset($_POST['region']) ? trim((string)$_POST['region']) : '';
$billingDate = isset($_POST['billing_date']) ? trim((string)$_POST['billing_date']) : '';
$billingTotalAmount = isset($_POST['billing_total_amount']) ? trim((string)$_POST['billing_total_amount']) : '';

if($program === '' || $academicYear === '' || $semester === '' || $batchLabel === '' || $region === '' || $billingDate === '' || $billingTotalAmount === '')
{
$errormsg = "<div class='alert alert-danger'><strong>Error!</strong> All batch fields are required for edit.</div>";
}
else if(!is_numeric($billingTotalAmount) || floatval($billingTotalAmount) <= 0)
{
$errormsg = "<div class='alert alert-danger'><strong>Error!</strong> Billing total must be a number greater than 0.</div>";
}
else
{
$normalizedDate = date('Y-m-d', strtotime($billingDate));
if($normalizedDate === '' || $normalizedDate === '1970-01-01')
{
$errormsg = "<div class='alert alert-danger'><strong>Error!</strong> Invalid billing date.</div>";
}
else
{
$conn->begin_transaction();
try {
  $totalAmount = floatval($billingTotalAmount);
  sync_program_and_academic_year_for_fees($conn, $program, $academicYear);
  $updateBatchStmt = $conn->prepare("UPDATE billing_batch SET program=?, academic_year=?, semester=?, batch_label=?, region=?, billing_date=?, billing_total_amount=? WHERE id=? AND COALESCE(delete_status,'0')='0'");
  if(!$updateBatchStmt)
  {
    throw new Exception('Unable to prepare billing batch update.');
  }
  $updateBatchStmt->bind_param('ssssssdi', $program, $academicYear, $semester, $batchLabel, $region, $normalizedDate, $totalAmount, $batchId);
  if(!$updateBatchStmt->execute())
  {
    throw new Exception('Unable to update billing batch header.');
  }
  $updateBatchStmt->close();

  $syncFeesStmt = $conn->prepare("UPDATE fees_transaction SET program=?, academic_year=?, semester=?, batch_label=?, region=?, submitdate=? WHERE billing_batch_id=? AND COALESCE(record_type, 'billing')='billing'");
  if($syncFeesStmt)
  {
    $syncFeesStmt->bind_param('ssssssi', $program, $academicYear, $semester, $batchLabel, $region, $normalizedDate, $batchId);
    $syncFeesStmt->execute();
    $syncFeesStmt->close();
  }

  $syncDisbursedStmt = $conn->prepare("UPDATE disbursed_transaction SET program=?, academic_year=?, semester=?, batch_label=?, region=? WHERE billing_batch_id=?");
  if($syncDisbursedStmt)
  {
    $syncDisbursedStmt->bind_param('sssssi', $program, $academicYear, $semester, $batchLabel, $region, $batchId);
    $syncDisbursedStmt->execute();
    $syncDisbursedStmt->close();
  }

  if(assign_billing_program_batch_ref($conn, $batchId, $program) === '')
  {
    throw new Exception('Unable to update program billing identifier.');
  }

  recalc_billing_batch_scholar_count($conn, $batchId);
  $conn->commit();

  echo '<script type="text/javascript">window.location="fees.php?act=6";</script>';
  exit;
} catch (Exception $e) {
  $conn->rollback();
  $errormsg = "<div class='alert alert-danger'><strong>Error!</strong> " . e($e->getMessage()) . "</div>";
}
}
}
}
else if($batchAction === 'upload_batch_students')
{
if(!isset($_FILES['batch_students_csv']) || $_FILES['batch_students_csv']['error'] !== UPLOAD_ERR_OK)
{
$errormsg = "<div class='alert alert-danger'><strong>Error!</strong> Please upload a valid students CSV file.</div>";
}
else
{
$uploadName = strtolower((string)$_FILES['batch_students_csv']['name']);
if(substr($uploadName, -4) !== '.csv')
{
$errormsg = "<div class='alert alert-danger'><strong>Error!</strong> Only .csv files are supported for student upload.</div>";
}
else
{
$parsedUpload = parse_batch_students_upload_csv($_FILES['batch_students_csv']['tmp_name'], $conn, $batchId, $batch['program']);
if(count($parsedUpload['errors']) > 0)
{
$uploadErrors = $parsedUpload['errors'];
$displayErrors = array_slice($uploadErrors, 0, 8);
$errorMessage = implode(' | ', $displayErrors);
if (count($uploadErrors) > 8) {
  $errorMessage .= ' | ...and ' . (count($uploadErrors) - 8) . ' more.';
}
$errormsg = "<div class='alert alert-danger'><strong>Error!</strong> " . e($errorMessage) . "</div>";
}
else if(count($parsedUpload['rows']) === 0)
{
$skippedOnly = intval($parsedUpload['skipped']);
$errormsg = "<div class='alert alert-warning'><strong>Warning!</strong> No new students were added. Skipped duplicates: ".$skippedOnly.".</div>";
}
else
{
$insertFeesStmt = $conn->prepare("INSERT INTO fees_transaction(stdid, submitdate, transcation_remark, paid, record_type, program, semester, academic_year, batch_label, region, billing_batch_id, signed_billing_doc, conflict_status, conflict_note) VALUES (?, ?, ?, ?, 'billing', ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$insertDisbursedStmt = $conn->prepare("INSERT INTO disbursed_transaction(stdid, program, semester, academic_year, batch_label, region, billing_batch_id, disbursed_date, disbursed_amount, ada_no, or_no, or_date, attachment_note, attachment_file, remarks, created_by, disbursed_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, '', '', NULL, '', '', ?, ?, 'draft') ON DUPLICATE KEY UPDATE id=id");

if(!$insertFeesStmt || !$insertDisbursedStmt)
{
if($insertFeesStmt) { $insertFeesStmt->close(); }
if($insertDisbursedStmt) { $insertDisbursedStmt->close(); }
$errormsg = "<div class='alert alert-danger'><strong>Error!</strong> Unable to prepare student upload statements.</div>";
}
else
{
$createdBy = isset($_SESSION['rainbow_uid']) ? intval($_SESSION['rainbow_uid']) : 0;
$addedCount = 0;
$conflictAddedCount = 0;
$conn->begin_transaction();
try {
  foreach($parsedUpload['rows'] as $uploadRow)
  {
    $sid = intval($uploadRow['sid']);
    $amount = floatval($uploadRow['amount']);
    $remark = trim((string)$uploadRow['remark']);
    $isConflict = !empty($uploadRow['is_conflict']);
    $conflictStatus = $isConflict ? 'scholarship_conflict' : 'none';
    $conflictNote = trim((string)$uploadRow['conflict_note']);
    if($remark === '')
    {
      $remark = 'Batch student upload';
    }
    if($isConflict && $conflictNote === '')
    {
      $conflictNote = 'Scholarship conflict detected during batch upload.';
    }

    $submitDate = $batch['billing_date'];
    $docPath = isset($batch['signed_billing_doc']) ? $batch['signed_billing_doc'] : '';

    $insertFeesStmt->bind_param('issdsssssisss', $sid, $submitDate, $remark, $amount, $batch['program'], $batch['semester'], $batch['academic_year'], $batch['batch_label'], $batch['region'], $batchId, $docPath, $conflictStatus, $conflictNote);
    if(!$insertFeesStmt->execute())
    {
      throw new Exception('Unable to save billing row for student ' . $sid . '.');
    }

    $insertDisbursedStmt->bind_param('isssssisdsi', $sid, $batch['program'], $batch['semester'], $batch['academic_year'], $batch['batch_label'], $batch['region'], $batchId, $submitDate, $amount, $remark, $createdBy);
    $insertDisbursedStmt->execute();

    if(!recalc_student_balance_for_batch_upload($conn, $sid))
    {
      throw new Exception('Unable to recalculate balance for student ' . $sid . '.');
    }

    $addedCount++;
    if ($isConflict) {
      $conflictAddedCount++;
    }
  }

  $actualCount = recalc_billing_batch_scholar_count($conn, $batchId);
  $conn->commit();
  $insertFeesStmt->close();
  $insertDisbursedStmt->close();

  $skipped = intval($parsedUpload['skipped']);
  $errormsg = "<div class='alert alert-success'><strong>Success!</strong> Uploaded students added: ".$addedCount.". Conflict-flagged rows: ".$conflictAddedCount.". Skipped duplicates: ".$skipped.". Scholars now: ".$actualCount.".</div>";
} catch (Exception $e) {
  $conn->rollback();
  $insertFeesStmt->close();
  $insertDisbursedStmt->close();
  $errormsg = "<div class='alert alert-danger'><strong>Error!</strong> " . e($e->getMessage()) . "</div>";
}
}
}
}
}
}
}
}
}
if(isset($_POST['save']))
{
if(!csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : ''))
{
$errormsg = "<div class='alert alert-danger'><strong>Error!</strong> Invalid request token. Please refresh and try again.</div>";
}else
{
$paid = mysqli_real_escape_string($conn,$_POST['paid']);
$submitdate = mysqli_real_escape_string($conn,$_POST['submitdate']);
$transcation_remark = mysqli_real_escape_string($conn,$_POST['transcation_remark']);
$sid = mysqli_real_escape_string($conn,$_POST['sid']);
$scholarship_program = mysqli_real_escape_string($conn, isset($_POST['scholarship_program']) ? $_POST['scholarship_program'] : '');
$scholarship_semester = mysqli_real_escape_string($conn, isset($_POST['scholarship_semester']) ? $_POST['scholarship_semester'] : '');
$scholarship_academic_year = mysqli_real_escape_string($conn, isset($_POST['scholarship_academic_year']) ? $_POST['scholarship_academic_year'] : '');
$sync_to_disbursed = isset($_POST['sync_to_disbursed']) ? 1 : 0;
$ada_no = mysqli_real_escape_string($conn, isset($_POST['ada_no']) ? trim($_POST['ada_no']) : '');
$or_no = mysqli_real_escape_string($conn, isset($_POST['or_no']) ? trim($_POST['or_no']) : '');
$or_date_input = isset($_POST['or_date']) ? trim($_POST['or_date']) : '';
$or_date = ($or_date_input === '') ? null : mysqli_real_escape_string($conn, $or_date_input);

if ($sync_to_disbursed && (!$disbursedTableReady || $ada_no === '' || $or_no === '')) {
  if (!$disbursedTableReady) {
    $errormsg = "<div class='alert alert-danger'><strong>Error!</strong> Disbursed table is not ready. Please try again.</div>";
  } else {
    $errormsg = "<div class='alert alert-danger'><strong>Error!</strong> ADA No. and OR No. are required when sync to disbursed is enabled.</div>";
  }
} else {

if ($scholarship_program === '' || $scholarship_semester === '' || $scholarship_academic_year === '') {
  $errormsg = "<div class='alert alert-danger'><strong>Error!</strong> Scholarship program, academic year, and semester are required.</div>";
} else {

$sql = "select fees,balance  from student where id = '$sid'";
$sq = $conn->query($sql);
$sr = $sq->fetch_assoc();
$totalfee = $sr['fees'];
if($sr['balance']>0)
{
$conn->begin_transaction();

$sql = "insert into fees_transaction(stdid,submitdate,transcation_remark,paid,record_type,program,semester,academic_year) values('$sid','$submitdate','$transcation_remark','$paid','billing','$scholarship_program','$scholarship_semester','$scholarship_academic_year') ";
$okBillingInsert = $conn->query($sql);

if ($okBillingInsert && $sync_to_disbursed) {
  $createdBy = isset($_SESSION['rainbow_uid']) ? intval($_SESSION['rainbow_uid']) : 0;
  $disbursedRemark = $transcation_remark;
  $sqlDisbursed = "INSERT INTO disbursed_transaction(stdid, program, semester, academic_year, disbursed_date, disbursed_amount, ada_no, or_no, or_date, attachment_note, attachment_file, remarks, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, '', '', ?, ?)";
  $stmtDisbursed = $conn->prepare($sqlDisbursed);
  if ($stmtDisbursed) {
    $paidValue = floatval($paid);
    $stmtDisbursed->bind_param('issssdssssi', $sid, $scholarship_program, $scholarship_semester, $scholarship_academic_year, $submitdate, $paidValue, $ada_no, $or_no, $or_date, $disbursedRemark, $createdBy);
    $okBillingInsert = $stmtDisbursed->execute();
    $stmtDisbursed->close();
  } else {
    $okBillingInsert = false;
  }
}

$sql = "SELECT sum(paid) as totalpaid FROM fees_transaction WHERE stdid = '$sid' AND COALESCE(record_type, 'billing') = 'billing'";
$tpq = $conn->query($sql);
$tpr = $tpq->fetch_assoc();
$totalpaid = $tpr['totalpaid'];
$tbalance = $totalfee - $totalpaid;

$sql = "update student set balance='$tbalance' where id = '$sid'";
$okBalance = $conn->query($sql);

if ($okBillingInsert && $okBalance) {
  $conn->commit();
} else {
  $conn->rollback();
  $errormsg = "<div class='alert alert-danger'><strong>Error!</strong> Unable to save billing record. Please try again.</div>";
}

if ($errormsg === '') {
 echo '<script type="text/javascript">window.location="fees.php?act=1";</script>';
}
}
}
}
}
}

if(isset($_REQUEST['act']) && @$_REQUEST['act']=="1")
{
$errormsg = "<div class='alert alert-success'><a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a><strong>Success!</strong> Fees has been submitted</div>";
}else if(isset($_REQUEST['act']) && @$_REQUEST['act']=="4")
{
$importedCount = (isset($_GET['imported']) && preg_match('/^\d+$/', (string)$_GET['imported'])) ? intval($_GET['imported']) : 0;
$batchCount = (isset($_GET['batches']) && preg_match('/^\d+$/', (string)$_GET['batches'])) ? intval($_GET['batches']) : 0;
$errormsg = "<div class='alert alert-success'><a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a><strong>Success!</strong> Billing CSV import completed. Batches created: ".intval($batchCount).". Imported rows: ".intval($importedCount).".</div>";
}else if(isset($_REQUEST['act']) && @$_REQUEST['act']=="6")
{
$errormsg = "<div class='alert alert-success'><a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a><strong>Success!</strong> Billing batch has been updated.</div>";
}else if(isset($_REQUEST['act']) && @$_REQUEST['act']=="7")
{
$errormsg = "<div class='alert alert-success'><a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a><strong>Success!</strong> Billing batch has been archived.</div>";
}

$billingBatchViewPayload = array(
  'batch' => null,
  'actual_scholars' => 0,
  'linked_total' => 0,
  'rows' => array()
);
$billingBatchConflictRows = array();
if ($viewBillingBatchId > 0) {
  $billingBatchViewPayload = get_billing_batch_view_payload($conn, $viewBillingBatchId, $viewStudentSearch, false);
  if ($billingBatchViewPayload['batch']) {
    $conflictPayload = get_billing_batch_view_payload($conn, $viewBillingBatchId, '', true);
    $billingBatchConflictRows = isset($conflictPayload['rows']) ? $conflictPayload['rows'] : array();
  }
  if (!$billingBatchViewPayload['batch'] && $errormsg === '') {
    $errormsg = "<div class='alert alert-warning'><strong>Warning!</strong> Billing batch not found or already archived.</div>";
  }
}

?>

<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Scholarship Management System</title>

    <!-- BOOTSTRAP STYLES-->
    <link href="css/bootstrap.css" rel="stylesheet" />
    <!-- FONTAWESOME STYLES-->
    <link href="css/font-awesome.css" rel="stylesheet" />
       <!--CUSTOM BASIC STYLES-->
    <link href="css/basic.css" rel="stylesheet" />
    <!--CUSTOM MAIN STYLES-->
    <link href="css/custom.css" rel="stylesheet" />
	
	<link href="css/ui.css" rel="stylesheet" />
	<link href="css/jquery-ui-1.10.3.custom.min.css" rel="stylesheet" />	
	<link href="css/datepicker.css" rel="stylesheet" />	
	   <link href="css/datatable/datatable.css" rel="stylesheet" />
	   
    <script src="js/jquery-1.10.2.js"></script>	
    <script type='text/javascript' src='js/jquery/jquery-ui-1.10.1.custom.min.js'></script>
   <script type="text/javascript" src="js/validation/jquery.validate.min.js"></script>
 
		 <script src="js/dataTable/jquery.dataTables.min.js"></script>
		
		 
	
</head>
<?php
include("php/header.php");
?>
        <div id="page-wrapper">
            <div id="page-inner">
                <div class="row">
                    <div class="col-md-12">
                    <h1 class="page-head-line"><?php echo ($viewBillingBatchId > 0) ? 'Billing Batch View' : 'Billing Records'; ?>
        	            						<a href="billing_import.php" class="btn btn-primary btn-sm pull-right billing-top-btn" style="margin-left:8px;">Upload Billing Claim CSV</a>
        	            						<?php if ($viewBillingBatchId > 0) { ?>
        	            						<a href="fees.php" class="btn btn-default btn-sm pull-right billing-top-btn">Back to Billing Records</a>
        	            						<?php } ?>
              </h1>

                    </div>
                </div>
				
				
				
    	<?php
		echo $errormsg;
		?>

      <?php if ($viewBillingBatchId > 0 && $billingBatchViewPayload['batch']) {
      $viewBatch = $billingBatchViewPayload['batch'];
      $viewRows = $billingBatchViewPayload['rows'];
      $viewConflictRows = $billingBatchConflictRows;
      $isCompletedBatchForDisbursed = (isset($viewBatch['status']) && strtolower(trim((string)$viewBatch['status'])) === 'completed');
      ?>
      <div class="row" style="margin-bottom:20px;">
        <div class="col-md-12">
          <div class="panel panel-primary">
            <div class="panel-heading">Billing Batch #<?php echo intval($viewBatch['id']); ?> Details</div>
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
                      <td><?php echo intval($viewBatch['id']); ?></td>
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
                      <th>Scholars (Actual)</th>
                      <td><?php echo intval($billingBatchViewPayload['actual_scholars']); ?></td>
                      <th>Status</th>
                      <td><?php echo e($viewBatch['status']); ?></td>
                    </tr>
                    <tr>
                      <th>Batch Total</th>
                      <td>PHP <?php echo number_format(floatval($viewBatch['billing_total_amount']), 2); ?></td>
                      <th>Linked Rows Total</th>
                      <td>PHP <?php echo number_format(floatval($billingBatchViewPayload['linked_total']), 2); ?></td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <h4 style="margin-top:0;">Upload Students CSV</h4>
              <form action="fees.php?view_batch_id=<?php echo intval($viewBatch['id']); ?>" method="post" enctype="multipart/form-data" class="form-inline" style="margin-bottom:14px;">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>" />
                <input type="hidden" name="batch_action" value="upload_batch_students" />
                <input type="hidden" name="billing_batch_id" value="<?php echo intval($viewBatch['id']); ?>" />
                <div class="form-group">
                  <label for="batch_students_csv" style="display:block; margin-bottom:5px;">Students CSV (student_id, name, course, year, amount)</label>
                  <input type="file" id="batch_students_csv" name="batch_students_csv" class="form-control" accept=".csv" required />
                </div>
                <button type="submit" class="btn btn-success" style="margin-left:8px; margin-top:24px; border-radius:0%;">Upload Students</button>
                <?php if ($isCompletedBatchForDisbursed) { ?>
                <button type="button" class="btn btn-default" style="margin-left:8px; margin-top:24px; border-radius:0%;" disabled title="This batch is already completed.">Disbursed Already Completed</button>
                <?php } else { ?>
                <a href="disbursed_entry.php?billing_batch_id=<?php echo intval($viewBatch['id']); ?>" class="btn btn-primary" style="margin-left:8px; margin-top:24px; border-radius:0%;">Open Disbursed Completion</a>
                <?php } ?>
                <button type="button" class="btn btn-danger" style="margin-left:8px; margin-top:24px; border-radius:0%;" data-toggle="modal" data-target="#batchConflictModal">View Conflict</button>
              </form>
              <p class="text-danger" style="margin-bottom:14px;">Rows highlighted in red indicate a scholarship conflict.</p>

              <h4>Students Under This Batch</h4>
              <form action="fees.php" method="get" class="form-inline" style="margin-bottom:12px;">
                <input type="hidden" name="view_batch_id" value="<?php echo intval($viewBatch['id']); ?>" />
                <div class="form-group" style="margin-right:8px; min-width:280px;">
                  <label for="student_search" style="display:block; margin-bottom:5px;">Search Student</label>
                  <input type="text" id="student_search" name="student_search" class="form-control" placeholder="Name, ID, contact, year level" value="<?php echo e($viewStudentSearch); ?>" />
                </div>
                <button type="submit" class="btn btn-info" style="margin-top:24px; border-radius:0%;">Search</button>
                <a href="fees.php?view_batch_id=<?php echo intval($viewBatch['id']); ?>" class="btn btn-default" style="margin-top:24px; margin-left:8px; border-radius:0%;">Clear</a>
              </form>

              <div class="table-responsive">
                <table class="table table-bordered table-striped">
                  <thead>
                    <tr>
                      <th>Student ID</th>
                      <th>Student Name</th>
                      <th>Course</th>
                      <th>Contact</th>
                      <th>Year Level</th>
                      <th>Billing Date</th>
                      <th>Amount</th>
                      <th>Status</th>
                    
                    </tr>
                  </thead>
                  <tbody>
                    <?php if (count($viewRows) === 0) { ?>
                      <tr>
                        <td colspan="8"><?php echo ($viewStudentSearch !== '') ? 'No students matched your search in this batch.' : 'No student billing rows found for this batch yet.'; ?></td>
                      </tr>
                    <?php } else { ?>
                      <?php foreach ($viewRows as $row) { ?>
                        <?php
                          $studentName = (isset($row['sname']) && trim((string)$row['sname']) !== '') ? $row['sname'] : 'Unknown';
                          $studentIdNo = (isset($row['student_id_no']) && trim((string)$row['student_id_no']) !== '') ? $row['student_id_no'] : strval(intval($row['stdid']));
                          $studentCourse = (isset($row['course']) && trim((string)$row['course']) !== '') ? $row['course'] : 'N/A';
                          $isConflictRow = (isset($row['conflict_status']) && trim((string)$row['conflict_status']) === 'scholarship_conflict');
                          $studentProgramName = (isset($row['student_program']) && trim((string)$row['student_program']) !== '') ? trim((string)$row['student_program']) : 'N/A';
                          $conflictStatusLabel = $isConflictRow ? ('Student already exist in the (' . $studentProgramName . ')') : '';
                        ?>
                        <tr class="<?php echo $isConflictRow ? 'billing-conflict-row' : ''; ?>">
                          <td><?php echo e($studentIdNo); ?></td>
                          <td><?php echo e($studentName); ?></td>
                          <td><?php echo e($studentCourse); ?></td>
                          <td><?php echo e(isset($row['contact']) ? $row['contact'] : ''); ?></td>
                          <td><?php echo e(isset($row['year_level']) ? $row['year_level'] : ''); ?></td>
                          <td><?php echo e(isset($row['submitdate']) ? $row['submitdate'] : ''); ?></td>
                          <td>PHP <?php echo number_format(floatval(isset($row['paid']) ? $row['paid'] : 0), 2); ?></td>
                          <td><?php echo e($conflictStatusLabel); ?></td>
                        </tr>
                      <?php } ?>
                    <?php } ?>
                  </tbody>
                </table>
              </div>

              <div class="modal fade" id="batchConflictModal" tabindex="-1" role="dialog" aria-labelledby="batchConflictModalLabel">
                <div class="modal-dialog modal-lg" role="document">
                  <div class="modal-content">
                    <div class="modal-header">
                      <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                      <h4 class="modal-title" id="batchConflictModalLabel">Conflict Students - Batch #<?php echo intval($viewBatch['id']); ?></h4>
                    </div>
                    <div class="modal-body">
                      <?php if (count($viewConflictRows) === 0) { ?>
                        <p class="text-muted" style="margin-bottom:0;">No conflict students found for this batch.</p>
                      <?php } else { ?>
                        <div class="table-responsive">
                          <table class="table table-bordered table-striped">
                            <thead>
                              <tr>
                                <th>Student ID</th>
                                <th>Student Name</th>
                                <th>Course</th>
                                <th>Contact</th>
                                <th>Year Level</th>
                                <th>Billing Date</th>
                                <th>Amount</th>
                                <th>Status</th>
                              </tr>
                            </thead>
                            <tbody>
                              <?php foreach ($viewConflictRows as $conflictRow) { ?>
                                <?php
                                  $conflictStudentName = (isset($conflictRow['sname']) && trim((string)$conflictRow['sname']) !== '') ? $conflictRow['sname'] : 'Unknown';
                                  $conflictStudentIdNo = (isset($conflictRow['student_id_no']) && trim((string)$conflictRow['student_id_no']) !== '') ? $conflictRow['student_id_no'] : strval(intval($conflictRow['stdid']));
                                  $conflictStudentCourse = (isset($conflictRow['course']) && trim((string)$conflictRow['course']) !== '') ? $conflictRow['course'] : 'N/A';
                                  $conflictStudentProgramName = (isset($conflictRow['student_program']) && trim((string)$conflictRow['student_program']) !== '') ? trim((string)$conflictRow['student_program']) : 'N/A';
                                  $modalConflictStatusLabel = 'Student already exist in the (' . $conflictStudentProgramName . ')';
                                ?>
                                <tr class="billing-conflict-row">
                                  <td><?php echo e($conflictStudentIdNo); ?></td>
                                  <td><?php echo e($conflictStudentName); ?></td>
                                  <td><?php echo e($conflictStudentCourse); ?></td>
                                  <td><?php echo e(isset($conflictRow['contact']) ? $conflictRow['contact'] : ''); ?></td>
                                  <td><?php echo e(isset($conflictRow['year_level']) ? $conflictRow['year_level'] : ''); ?></td>
                                  <td><?php echo e(isset($conflictRow['submitdate']) ? $conflictRow['submitdate'] : ''); ?></td>
                                  <td>PHP <?php echo number_format(floatval(isset($conflictRow['paid']) ? $conflictRow['paid'] : 0), 2); ?></td>
                                  <td><?php echo e($modalConflictStatusLabel); ?></td>
                                </tr>
                              <?php } ?>
                            </tbody>
                          </table>
                        </div>
                      <?php } ?>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <?php } ?>
    		<?php if ($viewBillingBatchId <= 0) { ?>
		
		

<div class="row billing-filter-wrap">
<div class="col-md-12">
<fieldset class="scheduler-border" >
    <legend  class="scheduler-border">Search:</legend>
<form class="billing-filter-form" role="form" id="searchform">
  <div class="row billing-filter-row">
    <div class="col-lg-2 col-md-4 col-sm-6 billing-filter-col">
      <div class="form-group billing-filter-item">
        <label for="billing_program">Program</label>
        <select class="form-control" id="billing_program" name="billing_program">
          <option value="">Any Program</option>
          <?php foreach ($programFilterOptions as $optProgram) { ?>
            <option value="<?php echo e($optProgram); ?>" <?php echo ($selectedBillingProgram === $optProgram) ? 'selected="selected"' : ''; ?>><?php echo e($optProgram); ?></option>
          <?php } ?>
        </select>
      </div>
    </div>

    <div class="col-lg-2 col-md-4 col-sm-6 billing-filter-col">
      <div class="form-group billing-filter-item">
        <label for="billing_academic_year">Academic Year</label>
        <select class="form-control" id="billing_academic_year" name="billing_academic_year">
          <option value="">Any Academic Year</option>
          <?php foreach ($academicYearFilterOptions as $optYear) { ?>
            <option value="<?php echo e($optYear); ?>" <?php echo ($selectedBillingAcademicYear === $optYear) ? 'selected="selected"' : ''; ?>><?php echo e($optYear); ?></option>
          <?php } ?>
        </select>
      </div>
    </div>

    <div class="col-lg-2 col-md-4 col-sm-6 billing-filter-col">
      <div class="form-group billing-filter-item">
        <label for="billing_semester">Semester</label>
        <select class="form-control" id="billing_semester" name="billing_semester">
          <option value="">Any Semester</option>
          <?php foreach ($semesterFilterOptions as $optSemester) { ?>
            <option value="<?php echo e($optSemester); ?>" <?php echo ($selectedBillingSemester === $optSemester) ? 'selected="selected"' : ''; ?>><?php echo e($optSemester); ?></option>
          <?php } ?>
        </select>
      </div>
    </div>

    <div class="col-lg-2 col-md-4 col-sm-6 billing-filter-col">
      <div class="form-group billing-filter-item">
        <label for="billing_batch">Batch</label>
        <select class="form-control" id="billing_batch" name="billing_batch">
          <option value="">Any Batch</option>
          <?php foreach ($batchFilterOptions as $optBatch) { ?>
            <option value="<?php echo e($optBatch); ?>" <?php echo ($selectedBillingBatch === $optBatch) ? 'selected="selected"' : ''; ?>><?php echo e($optBatch); ?></option>
          <?php } ?>
        </select>
      </div>
    </div>

    <div class="col-lg-2 col-md-4 col-sm-6 billing-filter-col">
      <div class="form-group billing-filter-item">
        <label for="billing_region">Region</label>
        <select class="form-control" id="billing_region" name="billing_region">
          <option value="">Any Region</option>
          <?php foreach ($regionFilterOptions as $optRegion) { ?>
            <option value="<?php echo e($optRegion); ?>" <?php echo ($selectedBillingRegion === $optRegion) ? 'selected="selected"' : ''; ?>><?php echo e($optRegion); ?></option>
          <?php } ?>
        </select>
      </div>
    </div>
  </div>

  <div class="row billing-filter-row">
    <div class="col-lg-2 col-md-4 col-sm-6 billing-filter-col">
      <div class="form-group billing-filter-item">
        <label for="billing_batch_id">Batch ID</label>
        <input type="text" class="form-control" id="billing_batch_id" name="billing_batch_id" placeholder="e.g. 12" value="<?php echo e($selectedBillingBatchId); ?>">
      </div>
    </div>

    <div class="col-lg-2 col-md-4 col-sm-6 billing-filter-col">
      <div class="form-group billing-filter-item">
        <label for="billing_date_from">Billing Date From</label>
        <input type="date" class="form-control" id="billing_date_from" name="billing_date_from" value="<?php echo e($selectedBillingDateFrom); ?>">
      </div>
    </div>

    <div class="col-lg-2 col-md-4 col-sm-6 billing-filter-col">
      <div class="form-group billing-filter-item">
        <label for="billing_date_to">Billing Date To</label>
        <input type="date" class="form-control" id="billing_date_to" name="billing_date_to" value="<?php echo e($selectedBillingDateTo); ?>">
      </div>
    </div>

    <div class="col-lg-2 col-md-4 col-sm-6 billing-filter-col">
      <div class="form-group billing-filter-item">
        <label for="billing_status">Status</label>
        <select class="form-control" id="billing_status" name="billing_status">
          <option value="">Any Status</option>
          <option value="open" <?php echo ($selectedBillingStatus === 'open') ? 'selected="selected"' : ''; ?>>Open</option>
          <option value="in_progress" <?php echo ($selectedBillingStatus === 'in_progress') ? 'selected="selected"' : ''; ?>>In Progress</option>
          <option value="completed" <?php echo ($selectedBillingStatus === 'completed') ? 'selected="selected"' : ''; ?>>Completed</option>
        </select>
      </div>
    </div>

    <div class="col-lg-2 col-md-4 col-sm-6 billing-filter-col">
      <div class="form-group billing-filter-item billing-filter-actions-group">
        <label>&nbsp;</label>
        <div class="billing-filter-actions">
          <button type="button" class="btn btn-success btn-sm billing-action-btn" id="find" >Filter</button>
          <button type="reset" class="btn btn-danger btn-sm billing-action-btn" id="clear" >Reset</button>
        </div>
      </div>
    </div>
  </div>
</form>
</fieldset>

</div>
</div>

<script type="text/javascript">
$(document).ready( function() {
  var billingBatchContextRows = <?php echo json_encode($billingBatchContextRows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

  function uniqueSortedValues(values) {
    var seen = {};
    var out = [];
    for (var i = 0; i < values.length; i++) {
      var val = $.trim(values[i] || '');
      if (val !== '' && !seen[val]) {
        seen[val] = true;
        out.push(val);
      }
    }
    out.sort(function (a, b) {
      return a.localeCompare(b);
    });
    return out;
  }

  function refillSelect($select, placeholderText, values, keepValue) {
    $select.empty();
    $select.append($('<option>', { value: '', text: placeholderText }));

    for (var i = 0; i < values.length; i++) {
      $select.append($('<option>', { value: values[i], text: values[i] }));
    }

    if (keepValue && $.inArray(keepValue, values) !== -1) {
      $select.val(keepValue);
    } else {
      $select.val('');
    }
  }

  function filterContextRows() {
    var selectedProgram = $.trim($('#billing_program').val() || '');
    var selectedAcademicYear = $.trim($('#billing_academic_year').val() || '');
    var selectedSemester = $.trim($('#billing_semester').val() || '');

    return $.grep(billingBatchContextRows, function (row) {
      var rowProgram = $.trim((row.program || ''));
      var rowAcademicYear = $.trim((row.academic_year || ''));
      var rowSemester = $.trim((row.semester || ''));

      if (selectedProgram !== '' && rowProgram !== selectedProgram) {
        return false;
      }
      if (selectedAcademicYear !== '' && rowAcademicYear !== selectedAcademicYear) {
        return false;
      }
      if (selectedSemester !== '' && rowSemester !== selectedSemester) {
        return false;
      }
      return true;
    });
  }

  function refreshBatchAndRegionOptions() {
    var previousBatch = $.trim($('#billing_batch').val() || '');
    var previousRegion = $.trim($('#billing_region').val() || '');

    var contextRows = filterContextRows();
    var batchValues = uniqueSortedValues($.map(contextRows, function (row) { return row.batch_label || ''; }));

    refillSelect($('#billing_batch'), 'Any Batch', batchValues, previousBatch);

    var activeBatch = $.trim($('#billing_batch').val() || '');
    var rowsForRegion = contextRows;
    if (activeBatch !== '') {
      rowsForRegion = $.grep(contextRows, function (row) {
        return $.trim(row.batch_label || '') === activeBatch;
      });
    }

    var regionValues = uniqueSortedValues($.map(rowsForRegion, function (row) { return row.region || ''; }));
    refillSelect($('#billing_region'), 'Any Region', regionValues, previousRegion);
  }

  $('#billing_program, #billing_academic_year, #billing_semester').on('change', function () {
    refreshBatchAndRegionOptions();
  });

  $('#billing_batch').on('change', function () {
    refreshBatchAndRegionOptions();
  });

  refreshBatchAndRegionOptions();

$('#find').click(function () {
mydatatable();
        });


$('#clear').click(function () {

$('#searchform')[0].reset();
    refreshBatchAndRegionOptions();
mydatatable();
        });
		
function mydatatable()
{
        
              $("#subjectresult").html('<table class="table table-striped table-bordered table-hover billing-table" id="tSortable22"><thead><tr><th>Program</th><th>Academic Year</th><th>Semester</th><th>Batch</th><th>Region</th><th>Billing Date</th><th>Scholars</th><th>Billing Total</th><th>Program Billing ID</th><th>Status</th><th>Action</th></tr></thead><tbody></tbody></table>');
			  
			    $("#tSortable22").dataTable({
							      'sPaginationType' : 'full_numbers',
							     "bLengthChange": false,
                  "bFilter": false,
                  "bInfo": false,
							       'bProcessing' : true,
							       'bServerSide': true,
							       'sAjaxSource': "datatable.php?"+$('#searchform').serialize()+"&type=feesearch",
							       'aoColumnDefs': [{
                                   'bSortable': false,
                                   'aTargets': [-1] /* 1st one, start by the right */
                                                }]
                                   });


}
		
////////////////////////////
 $("#tSortable22").dataTable({
			     
                  'sPaginationType' : 'full_numbers',
				  "bLengthChange": false,
                  "bFilter": false,
                  "bInfo": false,
                  
                  'bProcessing' : true,
				  'bServerSide': true,
                  'sAjaxSource': "datatable.php?type=feesearch",
				  
			      'aoColumnDefs': [{
                  'bSortable': false,
                  'aTargets': [-1] /* 1st one, start by the right */
              }]
            });

///////////////////////////		


	
});

function GetBillingBatchEditForm(batchId)
{

$.ajax({
            type: 'post',
            url: 'getfeeform.php',
            data: {billing_batch_id:batchId,req:'4'},
            success: function (data) {
              $('#myModal .modal-title').text('Edit Billing Batch');
              $('#formcontent').html(data);
			  $("#myModal").modal({backdrop: "static"});
            }
          });


}

function DeleteBillingBatchForm(batchId)
{

$.ajax({
            type: 'post',
            url: 'getfeeform.php',
            data: {billing_batch_id:batchId,req:'5'},
            success: function (data) {
              $('#myModal .modal-title').text('Archive Billing Batch');
              $('#formcontent').html(data);
			  $("#myModal").modal({backdrop: "static"});
            }
          });


}

</script>


		

<style>
#doj .ui-datepicker-calendar
{
display:none;
}

.billing-top-btn {
  border-radius: 4px;
  padding: 7px 12px;
}

.billing-filter-wrap {
  margin-bottom: 20px;
}

.billing-filter-form {
  margin: 0;
}

.billing-filter-row {
  margin-left: -6px;
  margin-right: -6px;
}

.billing-filter-row + .billing-filter-row {
  margin-top: 4px;
}

.billing-filter-col {
  padding-left: 6px;
  padding-right: 6px;
}

.billing-filter-item {
  margin-bottom: 8px;
}

.billing-filter-item label {
  display: block;
  margin-bottom: 6px;
  font-weight: 600;
  color: #3b3b3b;
}

.billing-filter-item .form-control {
  width: 100%;
  border-radius: 6px;
  height: 40px;
  box-shadow: none;
}

.billing-filter-actions-group label {
  visibility: hidden;
}

.billing-filter-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.billing-action-btn {
  border-radius: 6px;
  min-width: 88px;
  height: 40px;
}

.panel .panel-heading {
  font-weight: 600;
}

#subjectresult {
  border: 1px solid #e5e5e5;
  border-radius: 8px;
  overflow: hidden;
}

#subjectresult .dataTables_wrapper {
  padding: 6px;
}

.billing-table thead th {
  background: #f7f9fc;
  color: #2f3b52;
}

.billing-table tbody td {
  vertical-align: middle;
}

.billing-conflict-row td {
  background-color: #f9d6d6 !important;
  color: #7d1d1d;
}

.billing-table tbody td:last-child {
  text-align: center;
  min-width: 150px;
}

.billing-row-actions {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.billing-row-action.btn-xs {
  width: 28px;
  height: 28px;
  min-width: 28px;
  min-height: 28px;
  padding: 0;
  font-size: 15px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
}

.billing-row-action.btn-xs i {
  font-size: 15px;
  line-height: 1;
}

@media (max-width: 767px) {
  .billing-filter-actions {
    display: block;
  }

  .billing-action-btn {
    width: 100%;
    margin-bottom: 8px;
  }
}

.billing-row-action {
  border-radius: 999px;
  padding: 7px 14px;
  font-weight: 600;
  border: 0;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.14);
  transition: transform 0.15s ease, box-shadow 0.15s ease;
}

.billing-row-action:hover,
.billing-row-action:focus {
  transform: translateY(-1px);
  box-shadow: 0 6px 14px rgba(0, 0, 0, 0.2);
}

@media (max-width: 768px) {
  .billing-top-btn {
    margin-bottom: 8px;
  }

  .billing-filter-item {
    min-width: 100%;
  }

  .billing-filter-actions {
    width: 100%;
  }

  .billing-action-btn {
    flex: 1;
  }
}

</style>
		
		<div class="panel panel-default">
                        <div class="panel-heading">
              Manage Billing Batches
                        </div>
                        <div class="panel-body">
                            <div class="table-sorting table-responsive" id="subjectresult">
                                <table class="table table-striped table-bordered table-hover billing-table" id="tSortable22">
                                    <thead>
                                        <tr>
                                          
                      <th>Program</th>
                      <th>Academic Year</th>
                      <th>Semester</th>
                      <th>Batch</th>
                      <th>Region</th>
                      <th>Billing Date</th>
                      <th>Scholars</th>
                      <th>Billing Total</th>
                      <th>Program Billing ID</th>
                      <th>Status</th>
											<th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
								    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                     
	
	<!-------->
	
	<!-- Modal -->
  <div class="modal fade" id="myModal" role="dialog">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <button type="button" class="close" data-dismiss="modal" style="color:red;">&times;</button>
          <h4 class="modal-title">Billing Batch Details</h4>
        </div>
        <div class="modal-body" id="formcontent">
        
        </div>
        
      </div>
    </div>
  </div>

	
    <!--------->
		<?php } ?>
    			
            
            </div>
            <!-- /. PAGE INNER  -->
        </div>
        <!-- /. PAGE WRAPPER  -->
    </div>
    <!-- /. WRAPPER  -->
   
  
    <!-- BOOTSTRAP SCRIPTS -->
    <script src="js/bootstrap.js"></script>
    <!-- METISMENU SCRIPTS -->
    <script src="js/jquery.metisMenu.js"></script>
       <!-- CUSTOM SCRIPTS -->
    <script src="js/custom1.js"></script>

    
</body>
</html>
