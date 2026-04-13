<?php $page='student';
include("php/dbconnect.php");
include("php/checklogin.php");

function ensure_student_scholarship_schema($conn)
{
	db_add_column_if_missing($conn, 'student', 'scholarship_program', "VARCHAR(150) NOT NULL DEFAULT ''");
	db_add_column_if_missing($conn, 'student', 'scholarship_semester', "VARCHAR(60) NOT NULL DEFAULT ''");
	db_add_column_if_missing($conn, 'student', 'scholarship_academic_year', "VARCHAR(30) NOT NULL DEFAULT ''");
}

function student_csv_normalize_header_key($header)
{
	$header = trim((string)$header);
	if (substr($header, 0, 3) === "\xEF\xBB\xBF") {
		$header = substr($header, 3);
	}

	$header = strtolower($header);
	$header = preg_replace('/[^a-z0-9]+/', '_', $header);

	return trim((string)$header, '_');
}

function student_csv_normalize_headers($headers)
{
	$normalized = array();
	foreach ($headers as $index => $header) {
		$key = student_csv_normalize_header_key($header);
		if ($key === '') {
			continue;
		}

		if (!array_key_exists($key, $normalized)) {
			$normalized[$key] = $index;
		}
	}

	return $normalized;
}

function student_csv_first_header_index($headerMap, $candidates)
{
	foreach ($candidates as $candidate) {
		$key = student_csv_normalize_header_key($candidate);
		if (array_key_exists($key, $headerMap)) {
			return $headerMap[$key];
		}
	}

	return null;
}

function student_csv_value($row, $index)
{
	if ($index === null || !isset($row[$index])) {
		return '';
	}

	return trim((string)$row[$index]);
}

function student_csv_pick_non_empty($candidate, $fallback = '')
{
	$candidate = trim((string)$candidate);
	if ($candidate !== '') {
		return $candidate;
	}

	return trim((string)$fallback);
}

function student_csv_parse_int_or_null($value)
{
	$value = trim((string)$value);
	if ($value === '') {
		return null;
	}

	$value = str_replace(',', '', $value);
	$value = preg_replace('/[^0-9\.-]/', '', $value);
	if ($value === '' || !is_numeric($value)) {
		return null;
	}

	return intval(round(floatval($value)));
}

function student_csv_parse_datetime_or_empty($value)
{
	$value = trim((string)$value);
	if ($value === '') {
		return '';
	}

	$timestamp = strtotime($value);
	if ($timestamp === false) {
		return '';
	}

	return date('Y-m-d H:i:s', $timestamp);
}

function student_csv_normalize_year_level($value)
{
	$value = trim((string)$value);
	if ($value === '') {
		return '';
	}

	$normalized = strtolower(preg_replace('/\s+/', ' ', $value));
	$map = array(
		'1' => '1st Year',
		'1st' => '1st Year',
		'1st year' => '1st Year',
		'first year' => '1st Year',
		'2' => '2nd Year',
		'2nd' => '2nd Year',
		'2nd year' => '2nd Year',
		'second year' => '2nd Year',
		'3' => '3rd Year',
		'3rd' => '3rd Year',
		'3rd year' => '3rd Year',
		'third year' => '3rd Year',
		'4' => '4th Year',
		'4th' => '4th Year',
		'4th year' => '4th Year',
		'fourth year' => '4th Year'
	);

	if (array_key_exists($normalized, $map)) {
		return $map[$normalized];
	}

	return $value;
}

function student_csv_parse_name($fullName)
{
	$fullName = trim((string)$fullName);
	if ($fullName === '') {
		return array('last_name' => '', 'given_name' => '', 'middle_initial' => '');
	}

	if (strpos($fullName, ',') !== false) {
		$parts = array_map('trim', explode(',', $fullName, 2));
		$lastName = isset($parts[0]) ? $parts[0] : '';
		$rest = isset($parts[1]) ? $parts[1] : '';
		$tokens = preg_split('/\s+/', $rest, -1, PREG_SPLIT_NO_EMPTY);
		$givenName = isset($tokens[0]) ? $tokens[0] : '';
		$middleInitial = '';
		if (isset($tokens[1]) && $tokens[1] !== '') {
			$middleInitial = strtoupper(substr($tokens[1], 0, 1));
		}

		return array(
			'last_name' => $lastName,
			'given_name' => $givenName,
			'middle_initial' => $middleInitial
		);
	}

	$tokens = preg_split('/\s+/', $fullName, -1, PREG_SPLIT_NO_EMPTY);
	$tokenCount = count($tokens);
	if ($tokenCount === 1) {
		return array('last_name' => $tokens[0], 'given_name' => '', 'middle_initial' => '');
	}

	$givenName = $tokens[0];
	$lastName = $tokens[$tokenCount - 1];
	$middleInitial = '';
	if ($tokenCount > 2) {
		$middleInitial = strtoupper(substr($tokens[1], 0, 1));
	}

	return array(
		'last_name' => $lastName,
		'given_name' => $givenName,
		'middle_initial' => $middleInitial
	);
}

function student_csv_build_display_name($lastName, $givenName, $middleInitial, $fallbackName, $fallbackStudentId)
{
	$lastName = trim((string)$lastName);
	$givenName = trim((string)$givenName);
	$middleInitial = trim((string)$middleInitial);

	$displayName = $lastName;
	if ($givenName !== '') {
		$displayName .= ($displayName !== '' ? ', ' : '') . $givenName;
	}
	if ($middleInitial !== '') {
		$displayName .= ' ' . strtoupper(substr($middleInitial, 0, 1));
	}

	if ($displayName !== '') {
		return $displayName;
	}

	$fallbackName = trim((string)$fallbackName);
	if ($fallbackName !== '') {
		return $fallbackName;
	}

	return trim((string)$fallbackStudentId);
}

function student_has_linked_financial_rows($conn, $studentId)
{
	$studentId = intval($studentId);
	if ($studentId <= 0) {
		return false;
	}

	$sid = (string)$studentId;

	if (table_exists($conn, 'fees_transaction')) {
		$stmtFees = $conn->prepare("SELECT id FROM fees_transaction WHERE stdid = ? LIMIT 1");
		if ($stmtFees) {
			$stmtFees->bind_param('s', $sid);
			$stmtFees->execute();
			$hasFees = $stmtFees->get_result()->fetch_assoc();
			$stmtFees->close();
			if ($hasFees) {
				return true;
			}
		}
	}

	if (table_exists($conn, 'disbursed_transaction')) {
		$stmtDisbursed = $conn->prepare("SELECT id FROM disbursed_transaction WHERE stdid = ? LIMIT 1");
		if ($stmtDisbursed) {
			$stmtDisbursed->bind_param('s', $sid);
			$stmtDisbursed->execute();
			$hasDisbursed = $stmtDisbursed->get_result()->fetch_assoc();
			$stmtDisbursed->close();
			if ($hasDisbursed) {
				return true;
			}
		}
	}

	return false;
}

function student_purge_linked_financial_rows($conn, $studentId)
{
	$result = array(
		'ok' => true,
		'fees_deleted' => 0,
		'disbursed_deleted' => 0
	);

	$studentId = intval($studentId);
	if ($studentId <= 0) {
		$result['ok'] = false;
		return $result;
	}

	$sidString = (string)$studentId;
	$transactionStarted = false;
	if (method_exists($conn, 'begin_transaction')) {
		$transactionStarted = @$conn->begin_transaction();
	}

	if (table_exists($conn, 'fees_transaction')) {
		$stmtDeleteFees = $conn->prepare("DELETE FROM fees_transaction WHERE stdid = ?");
		if (!$stmtDeleteFees) {
			if ($transactionStarted) {
				$conn->rollback();
			}
			$result['ok'] = false;
			return $result;
		}

		$stmtDeleteFees->bind_param('s', $sidString);
		if (!$stmtDeleteFees->execute()) {
			$stmtDeleteFees->close();
			if ($transactionStarted) {
				$conn->rollback();
			}
			$result['ok'] = false;
			return $result;
		}

		$result['fees_deleted'] = intval($stmtDeleteFees->affected_rows);
		$stmtDeleteFees->close();
	}

	if (table_exists($conn, 'disbursed_transaction')) {
		$stmtDeleteDisbursed = $conn->prepare("DELETE FROM disbursed_transaction WHERE stdid = ?");
		if (!$stmtDeleteDisbursed) {
			if ($transactionStarted) {
				$conn->rollback();
			}
			$result['ok'] = false;
			return $result;
		}

		$stmtDeleteDisbursed->bind_param('i', $studentId);
		if (!$stmtDeleteDisbursed->execute()) {
			$stmtDeleteDisbursed->close();
			if ($transactionStarted) {
				$conn->rollback();
			}
			$result['ok'] = false;
			return $result;
		}

		$result['disbursed_deleted'] = intval($stmtDeleteDisbursed->affected_rows);
		$stmtDeleteDisbursed->close();
	}

	if ($transactionStarted) {
		$conn->commit();
	}

	return $result;
}

function download_student_import_template_csv($defaultAcademicYear)
{
	header('Content-Type: text/csv; charset=utf-8');
	header('Content-Disposition: attachment; filename=student_import_template.csv');
	header('Pragma: no-cache');
	header('Expires: 0');

	$out = fopen('php://output', 'w');
	fputcsv($out, array(
		'student_id',
		'last_name',
		'first_name',
		'middle_name',
		'course',
		'year',
		'scholarship_program',
		'academic_year',
		'semester',
		'contact',
		'email',
		'joindate'
	));
	fputcsv($out, array(
		'202203733',
		'Vergara',
		'Genderson',
		'',
		'BS Information Technology',
		'2nd Year',
		'TDP-TES',
		$defaultAcademicYear,
		'1st Semester',
		'09171234567',
		'student@example.com',
		date('Y-m-d')
	));
	fclose($out);
	exit;
}

function import_students_csv_rows($conn, $file, $defaultAcademicYear)
{
	$result = array(
		'added' => 0,
		'updated' => 0,
		'failed' => 0,
		'errors' => array()
	);

	if (!isset($file) || !isset($file['error']) || intval($file['error']) !== UPLOAD_ERR_OK) {
		$result['errors'][] = 'Please choose a valid CSV file to import.';
		return $result;
	}

	$tmpName = isset($file['tmp_name']) ? (string)$file['tmp_name'] : '';
	if ($tmpName === '' || !is_uploaded_file($tmpName)) {
		$result['errors'][] = 'Unable to read uploaded CSV file.';
		return $result;
	}

	$handle = fopen($tmpName, 'r');
	if ($handle === false) {
		$result['errors'][] = 'Unable to open uploaded CSV file.';
		return $result;
	}

	$headers = fgetcsv($handle);
	if ($headers === false) {
		fclose($handle);
		$result['errors'][] = 'CSV file is empty.';
		return $result;
	}

	$headerMap = student_csv_normalize_headers($headers);
	$idIndex = student_csv_first_header_index($headerMap, array('id', 'student_db_id', 'student_internal_id'));
	$studentIdNoIndex = student_csv_first_header_index($headerMap, array('student_id_no', 'student_id', 'student_no', 'studentid', 'stdid'));
	if ($idIndex === null && $studentIdNoIndex === null) {
		fclose($handle);
		$result['errors'][] = 'Missing identifier column. Include id or student_id/student_id_no in the CSV header.';
		return $result;
	}

	$nameIndex = student_csv_first_header_index($headerMap, array('name', 'full_name', 'student_name', 'sname'));
	$lastNameIndex = student_csv_first_header_index($headerMap, array('last_name', 'lastname', 'surname'));
	$givenNameIndex = student_csv_first_header_index($headerMap, array('given_name', 'first_name', 'firstname'));
	$middleInitialIndex = student_csv_first_header_index($headerMap, array('middle_initial', 'mi', 'middle_name'));
	$degreeProgramIndex = student_csv_first_header_index($headerMap, array('degree_program', 'course', 'program'));
	$scholarshipProgramIndex = student_csv_first_header_index($headerMap, array('scholarship_program'));
	$yearLevelIndex = student_csv_first_header_index($headerMap, array('year_level', 'year', 'grade'));
	$feesIndex = student_csv_first_header_index($headerMap, array('fees', 'amount', 'billing_amount', 'total_fees'));
	$contactIndex = student_csv_first_header_index($headerMap, array('contact', 'phone', 'mobile'));
	$emailIndex = student_csv_first_header_index($headerMap, array('email', 'emailid'));
	$joinDateIndex = student_csv_first_header_index($headerMap, array('joindate', 'join_date', 'date_joined', 'date_of_joining'));
	$scholarshipSemesterIndex = student_csv_first_header_index($headerMap, array('scholarship_semester', 'semester', 'sem'));
	$academicYearIndex = student_csv_first_header_index($headerMap, array('scholarship_academic_year', 'academic_year', 'ay'));
	$awardNoIndex = student_csv_first_header_index($headerMap, array('tdp_tes_award_no', 'award_no'));
	$pwdNoIndex = student_csv_first_header_index($headerMap, array('pwd_no'));
	$ipNoIndex = student_csv_first_header_index($headerMap, array('ip_no'));
	$fbLinkIndex = student_csv_first_header_index($headerMap, array('fb_link', 'facebook', 'facebook_link'));
	$aboutIndex = student_csv_first_header_index($headerMap, array('about', 'remark', 'notes'));

	$selectByIdStmt = $conn->prepare('SELECT * FROM student WHERE id = ? LIMIT 1');
	$selectByStudentIdNoStmt = $conn->prepare('SELECT * FROM student WHERE student_id_no = ? LIMIT 1');
	$insertStmt = $conn->prepare('INSERT INTO student (tdp_tes_award_no,student_id_no,last_name,given_name,middle_initial,degree_program,scholarship_program,scholarship_semester,scholarship_academic_year,pwd_no,ip_no,fb_link,joindate,contact,about,emailid,sname,year_level,grade,balance,fees) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
	$updateStmt = $conn->prepare('UPDATE student SET tdp_tes_award_no=?, student_id_no=?, last_name=?, given_name=?, middle_initial=?, degree_program=?, scholarship_program=?, scholarship_semester=?, scholarship_academic_year=?, pwd_no=?, ip_no=?, fb_link=?, joindate=?, contact=?, about=?, emailid=?, sname=?, year_level=?, grade=?, fees=? WHERE id=?');

	if (!$selectByIdStmt || !$selectByStudentIdNoStmt || !$insertStmt || !$updateStmt) {
		if ($selectByIdStmt) { $selectByIdStmt->close(); }
		if ($selectByStudentIdNoStmt) { $selectByStudentIdNoStmt->close(); }
		if ($insertStmt) { $insertStmt->close(); }
		if ($updateStmt) { $updateStmt->close(); }
		fclose($handle);
		$result['errors'][] = 'Unable to prepare import statements. Please try again.';
		return $result;
	}

	$rowNumber = 1;
	while (($row = fgetcsv($handle)) !== false) {
		$rowNumber++;

		$csvInternalId = student_csv_value($row, $idIndex);
		$csvStudentIdNo = student_csv_value($row, $studentIdNoIndex);

		if ($csvInternalId === '' && $csvStudentIdNo === '') {
			$result['failed']++;
			$result['errors'][] = 'Line '.$rowNumber.': missing id or student_id value.';
			continue;
		}

		$existing = null;
		$existingId = 0;

		if ($csvInternalId !== '' && ctype_digit($csvInternalId)) {
			$internalId = intval($csvInternalId);
			$selectByIdStmt->bind_param('i', $internalId);
			$selectByIdStmt->execute();
			$matchById = $selectByIdStmt->get_result()->fetch_assoc();
			if ($matchById) {
				$existing = $matchById;
				$existingId = intval($matchById['id']);
			}
		}

		if ($existing === null && $csvStudentIdNo !== '') {
			$selectByStudentIdNoStmt->bind_param('s', $csvStudentIdNo);
			$selectByStudentIdNoStmt->execute();
			$matchByStudentNo = $selectByStudentIdNoStmt->get_result()->fetch_assoc();
			if ($matchByStudentNo) {
				$existing = $matchByStudentNo;
				$existingId = intval($matchByStudentNo['id']);
			}
		}

		$fullName = student_csv_value($row, $nameIndex);
		$lastName = student_csv_value($row, $lastNameIndex);
		$givenName = student_csv_value($row, $givenNameIndex);
		$middleInitial = student_csv_value($row, $middleInitialIndex);

		if (($lastName === '' || $givenName === '') && $fullName !== '') {
			$parsed = student_csv_parse_name($fullName);
			if ($lastName === '') {
				$lastName = $parsed['last_name'];
			}
			if ($givenName === '') {
				$givenName = $parsed['given_name'];
			}
			if ($middleInitial === '' && $parsed['middle_initial'] !== '') {
				$middleInitial = $parsed['middle_initial'];
			}
		}

		$degreeProgram = student_csv_value($row, $degreeProgramIndex);
		$scholarshipProgram = student_csv_value($row, $scholarshipProgramIndex);
		$yearLevel = student_csv_normalize_year_level(student_csv_value($row, $yearLevelIndex));
		$feesParsed = student_csv_parse_int_or_null(student_csv_value($row, $feesIndex));
		$contact = student_csv_value($row, $contactIndex);
		$email = student_csv_value($row, $emailIndex);
		$joinDateParsed = student_csv_parse_datetime_or_empty(student_csv_value($row, $joinDateIndex));
		$scholarshipSemester = student_csv_value($row, $scholarshipSemesterIndex);
		$scholarshipAcademicYear = student_csv_value($row, $academicYearIndex);
		$awardNo = student_csv_value($row, $awardNoIndex);
		$pwdNo = student_csv_value($row, $pwdNoIndex);
		$ipNo = student_csv_value($row, $ipNoIndex);
		$fbLink = student_csv_value($row, $fbLinkIndex);
		$about = student_csv_value($row, $aboutIndex);

		if ($existing !== null) {
			$studentIdNo = student_csv_pick_non_empty($csvStudentIdNo, isset($existing['student_id_no']) ? $existing['student_id_no'] : '');
			if ($studentIdNo === '') {
				$result['failed']++;
				$result['errors'][] = 'Line '.$rowNumber.': cannot update without student ID number.';
				continue;
			}

			$lastName = student_csv_pick_non_empty($lastName, isset($existing['last_name']) ? $existing['last_name'] : '');
			$givenName = student_csv_pick_non_empty($givenName, isset($existing['given_name']) ? $existing['given_name'] : '');
			$middleInitial = student_csv_pick_non_empty($middleInitial, isset($existing['middle_initial']) ? $existing['middle_initial'] : '');
			$degreeProgram = student_csv_pick_non_empty($degreeProgram, isset($existing['degree_program']) ? $existing['degree_program'] : '');
			$scholarshipProgram = student_csv_pick_non_empty($scholarshipProgram, isset($existing['scholarship_program']) ? $existing['scholarship_program'] : $degreeProgram);
			$scholarshipSemester = student_csv_pick_non_empty($scholarshipSemester, isset($existing['scholarship_semester']) ? $existing['scholarship_semester'] : '');
			$scholarshipAcademicYear = student_csv_pick_non_empty($scholarshipAcademicYear, isset($existing['scholarship_academic_year']) ? $existing['scholarship_academic_year'] : $defaultAcademicYear);
			$yearLevel = student_csv_pick_non_empty($yearLevel, isset($existing['year_level']) && $existing['year_level'] !== '' ? $existing['year_level'] : (isset($existing['grade']) ? $existing['grade'] : ''));
			$grade = $yearLevel;
			$fees = ($feesParsed === null) ? intval(isset($existing['fees']) ? $existing['fees'] : 0) : max(0, $feesParsed);
			$joinDate = student_csv_pick_non_empty($joinDateParsed, isset($existing['joindate']) ? $existing['joindate'] : date('Y-m-d H:i:s'));
			$contact = student_csv_pick_non_empty($contact, isset($existing['contact']) ? $existing['contact'] : '');
			$email = student_csv_pick_non_empty($email, isset($existing['emailid']) ? $existing['emailid'] : '');
			$awardNo = student_csv_pick_non_empty($awardNo, isset($existing['tdp_tes_award_no']) ? $existing['tdp_tes_award_no'] : '');
			$pwdNo = student_csv_pick_non_empty($pwdNo, isset($existing['pwd_no']) ? $existing['pwd_no'] : '');
			$ipNo = student_csv_pick_non_empty($ipNo, isset($existing['ip_no']) ? $existing['ip_no'] : '');
			$fbLink = student_csv_pick_non_empty($fbLink, isset($existing['fb_link']) ? $existing['fb_link'] : '');
			$about = student_csv_pick_non_empty($about, isset($existing['about']) ? $existing['about'] : '');
			$displayName = student_csv_build_display_name($lastName, $givenName, $middleInitial, $fullName, $studentIdNo);

			$updateStmt->bind_param(
				'sssssssssssssssssssii',
				$awardNo,
				$studentIdNo,
				$lastName,
				$givenName,
				$middleInitial,
				$degreeProgram,
				$scholarshipProgram,
				$scholarshipSemester,
				$scholarshipAcademicYear,
				$pwdNo,
				$ipNo,
				$fbLink,
				$joinDate,
				$contact,
				$about,
				$email,
				$displayName,
				$yearLevel,
				$grade,
				$fees,
				$existingId
			);

			if ($updateStmt->execute()) {
				$result['updated']++;
			} else {
				$result['failed']++;
				$result['errors'][] = 'Line '.$rowNumber.': update failed.';
			}
			continue;
		}

		$studentIdNo = trim((string)$csvStudentIdNo);
		if ($studentIdNo === '') {
			$result['failed']++;
			$result['errors'][] = 'Line '.$rowNumber.': student_id is required for new students.';
			continue;
		}

		$degreeProgram = student_csv_pick_non_empty($degreeProgram, '');
		$scholarshipProgram = student_csv_pick_non_empty($scholarshipProgram, $degreeProgram);
		$yearLevel = student_csv_pick_non_empty($yearLevel, '');
		$grade = $yearLevel;
		$fees = ($feesParsed === null) ? 0 : max(0, $feesParsed);
		$balance = $fees;
		$joinDate = student_csv_pick_non_empty($joinDateParsed, date('Y-m-d H:i:s'));
		$scholarshipSemester = student_csv_pick_non_empty($scholarshipSemester, '');
		$scholarshipAcademicYear = student_csv_pick_non_empty($scholarshipAcademicYear, $defaultAcademicYear);
		$displayName = student_csv_build_display_name($lastName, $givenName, $middleInitial, $fullName, $studentIdNo);

		$insertStmt->bind_param(
			'sssssssssssssssssssii',
			$awardNo,
			$studentIdNo,
			$lastName,
			$givenName,
			$middleInitial,
			$degreeProgram,
			$scholarshipProgram,
			$scholarshipSemester,
			$scholarshipAcademicYear,
			$pwdNo,
			$ipNo,
			$fbLink,
			$joinDate,
			$contact,
			$about,
			$email,
			$displayName,
			$yearLevel,
			$grade,
			$balance,
			$fees
		);

		if ($insertStmt->execute()) {
			$result['added']++;
		} else {
			$result['failed']++;
			$result['errors'][] = 'Line '.$rowNumber.': insert failed.';
		}
	}

	fclose($handle);
	$selectByIdStmt->close();
	$selectByStudentIdNoStmt->close();
	$insertStmt->close();
	$updateStmt->close();

	return $result;
}

ensure_student_scholarship_schema($conn);

$errormsg = '';
$action = "add";

$tdp_tes_award_no = '';
$student_id_no = '';
$last_name = '';
$given_name = '';
$middle_initial = '';
$degree_program = '';
$scholarship_program = '';
$scholarship_semester = '';
$scholarship_academic_year = get_default_academic_year($conn);
$pwd_no = '';
$ip_no = '';
$fb_link = '';

$id="";
$emailid='';
$sname='';
$joindate = '';
$remark='';
$contact='';
$balance = 0;
$fees='';
$about = '';
$year_level='';
$grade='';
$billingLedgerTotal = 0.0;
$billingLedgerRows = 0;

$importSummary = null;

if (isset($_GET['download_template']) && $_GET['download_template'] === 'student_csv') {
	download_student_import_template_csv(get_default_academic_year($conn));
}

if (isset($_POST['import_students_csv'])) {
	if (!csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '')) {
		$errormsg = "<div class='alert alert-danger'><a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a>Invalid request token. Please refresh and try again.</div>";
	} else {
		$importSummary = import_students_csv_rows($conn, isset($_FILES['students_csv']) ? $_FILES['students_csv'] : null, get_default_academic_year($conn));

		if ($importSummary['failed'] === 0 && count($importSummary['errors']) === 0) {
			$errormsg = "<div class='alert alert-success'><a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a>Student CSV import complete. Added: ".intval($importSummary['added']).", Updated: ".intval($importSummary['updated']).".</div>";
		} else {
			$errorList = '';
			if (!empty($importSummary['errors'])) {
				$errorItems = array_slice($importSummary['errors'], 0, 8);
				$errorList .= '<ul style="margin-top:8px; margin-bottom:0;">';
				foreach ($errorItems as $importError) {
					$errorList .= '<li>'.e($importError).'</li>';
				}
				$errorList .= '</ul>';
				if (count($importSummary['errors']) > 8) {
					$errorList .= '<div style="margin-top:6px;">...and '.intval(count($importSummary['errors']) - 8).' more.</div>';
				}
			}

			$errormsg = "<div class='alert alert-warning'><a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a>Student CSV import finished with issues. Added: ".intval($importSummary['added']).", Updated: ".intval($importSummary['updated']).", Failed: ".intval($importSummary['failed']).".".$errorList."</div>";
		}
	}
}


if (isset($_POST['save'])) {

	if (!csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '')) {
		$errormsg = "<div class='alert alert-danger'><a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a>Invalid request token. Please refresh and try again.</div>";
	} else {

    $tdp_tes_award_no = mysqli_real_escape_string($conn, $_POST['tdp_tes_award_no']);
    $student_id_no   = mysqli_real_escape_string($conn, $_POST['student_id_no']);
    $last_name       = mysqli_real_escape_string($conn, $_POST['last_name']);
    $given_name      = mysqli_real_escape_string($conn, $_POST['given_name']);
    $middle_initial  = mysqli_real_escape_string($conn, $_POST['middle_initial']);
    $degree_program  = mysqli_real_escape_string($conn, $_POST['degree_program'] ?? '');
	$scholarship_program = mysqli_real_escape_string($conn, $_POST['scholarship_program'] ?? '');
	$scholarship_semester = mysqli_real_escape_string($conn, $_POST['scholarship_semester'] ?? '');
	$scholarship_academic_year = mysqli_real_escape_string($conn, $_POST['scholarship_academic_year'] ?? '');
    $fb_link         = mysqli_real_escape_string($conn, $_POST['fb_link'] ?? '');
    $joindate        = mysqli_real_escape_string($conn, $_POST['joindate']);
    $contact         = mysqli_real_escape_string($conn, $_POST['contact']);
    $pwd_no          = mysqli_real_escape_string($conn, $_POST['pwd_no']);
    $ip_no           = mysqli_real_escape_string($conn, $_POST['ip_no']);
    $about           = mysqli_real_escape_string($conn, $_POST['about']);
    $emailid         = mysqli_real_escape_string($conn, $_POST['emailid']);
	$year_level      = mysqli_real_escape_string($conn, isset($_POST['year_level']) ? $_POST['year_level'] : (isset($_POST['grade']) ? $_POST['grade'] : ''));
	$grade = $year_level;

	$displayName = trim($last_name);
	if ($given_name !== '') {
		$displayName .= ($displayName !== '' ? ', ' : '') . $given_name;
	}
	if ($middle_initial !== '') {
		$displayName .= ' ' . $middle_initial;
	}
	if ($displayName === '') {
		$displayName = $student_id_no;
	}

    if ($_POST['action'] === "add") {

		$feesInput = isset($_POST['fees']) ? trim((string)$_POST['fees']) : '0';
		$advanceInput = isset($_POST['advancefees']) ? trim((string)$_POST['advancefees']) : '0';
		$remark = mysqli_real_escape_string($conn, isset($_POST['remark']) ? $_POST['remark'] : '');
		$fees = (is_numeric($feesInput) && floatval($feesInput) > 0) ? intval(round(floatval($feesInput))) : 0;
		$advancefees = (is_numeric($advanceInput) && floatval($advanceInput) > 0) ? intval(round(floatval($advanceInput))) : 0;
		if ($advancefees > $fees) {
			$advancefees = $fees;
		}
		$balance = max(0, $fees - $advancefees);

 
//   $q1 = $conn->query("INSERT INTO student (sname,joindate,contact,about,emailid,grade,balance,fees) VALUES ('$sname','$joindate','$contact','$about','$emailid','$grade','$balance','$fees')") ;
	$q1 =  $conn->query("INSERT INTO student (tdp_tes_award_no,student_id_no,last_name,given_name,middle_initial,degree_program,scholarship_program,scholarship_semester,scholarship_academic_year,pwd_no,ip_no,fb_link,joindate,contact,about,emailid,sname,year_level,grade,balance,fees) VALUES ('$tdp_tes_award_no','$student_id_no','$last_name','$given_name','$middle_initial','$degree_program','$scholarship_program','$scholarship_semester','$scholarship_academic_year','$pwd_no','$ip_no','$fb_link','$joindate','$contact','$about','$emailid','$displayName','$year_level','','$balance','$fees')");

        $sid = $conn->insert_id;

		if ($advancefees > 0) {
			$conn->query("INSERT INTO fees_transaction (stdid,paid,submitdate,transcation_remark) VALUES ('$sid','$advancefees','$joindate','$remark')");
		}




    
   echo '<script type="text/javascript">window.location="student.php?act=1";</script>';
 
 }else
  if($_POST['action']=="update")
 {
 $id = mysqli_real_escape_string($conn,$_POST['id']);	
//    $sql = $conn->query("UPDATE  student  SET  grade  = '$grade', sname = '$sname', contact = '$contact', about = '$about', emailid = '$emailid'  WHERE  id  = '$id'");
//    echo '<script type="text/javascript">window.location="student.php?act=2";</script>';
$sql = $conn->query("
UPDATE student SET
tdp_tes_award_no='$tdp_tes_award_no',
student_id_no='$student_id_no',
last_name='$last_name',
given_name='$given_name',
middle_initial='$middle_initial',
degree_program='$degree_program',
scholarship_program='$scholarship_program',
scholarship_semester='$scholarship_semester',
scholarship_academic_year='$scholarship_academic_year',
pwd_no='$pwd_no',
ip_no='$ip_no',
fb_link='$fb_link',
contact='$contact',
about='$about',
emailid='$emailid',
sname='$displayName',
year_level='$year_level'
WHERE id='$id'
");
echo '<script type="text/javascript">window.location="student.php?act=2";</script>';

 }

 }



}




if(isset($_POST['row_action']) && $_POST['row_action']=="delete"){
	if(!csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '') || !isset($_POST['id']) || !ctype_digit($_POST['id'])) {
		header("location: student.php?act=9");
		exit;
	}

	$studentId = intval($_POST['id']);
	$stmtFind = $conn->prepare("SELECT id, COALESCE(delete_status, '0') AS delete_status FROM student WHERE id = ? LIMIT 1");
	if (!$stmtFind) {
		header("location: student.php?act=9");
		exit;
	}

	$stmtFind->bind_param("i", $studentId);
	$stmtFind->execute();
	$studentRow = $stmtFind->get_result()->fetch_assoc();
	$stmtFind->close();

	if (!$studentRow) {
		header("location: student.php?act=9");
		exit;
	}

	if ((string)$studentRow['delete_status'] !== '1') {
		$stmtDeactivate = $conn->prepare("UPDATE student SET delete_status = '1' WHERE id = ?");
		if ($stmtDeactivate) {
			$stmtDeactivate->bind_param("i", $studentId);
			$stmtDeactivate->execute();
			$stmtDeactivate->close();
		}
		header("location: student.php?act=3");
		exit;
	}

	$cleanupResult = array(
		'ok' => true,
		'fees_deleted' => 0,
		'disbursed_deleted' => 0
	);

	if (student_has_linked_financial_rows($conn, $studentId)) {
		$cleanupResult = student_purge_linked_financial_rows($conn, $studentId);
		if (!$cleanupResult['ok']) {
			header("location: student.php?act=9");
			exit;
		}
	}

	$stmtDelete = $conn->prepare("DELETE FROM student WHERE id = ?");
	if ($stmtDelete) {
		$stmtDelete->bind_param("i", $studentId);
		$deleted = $stmtDelete->execute();
		$stmtDelete->close();
		if ($deleted) {
			if (intval($cleanupResult['fees_deleted']) > 0 || intval($cleanupResult['disbursed_deleted']) > 0) {
				header("location: student.php?act=7&fees_deleted=".intval($cleanupResult['fees_deleted'])."&disbursed_deleted=".intval($cleanupResult['disbursed_deleted']));
			} else {
				header("location: student.php?act=6");
			}
			exit;
		}
	}

	header("location: student.php?act=9");
	exit;
}

if(isset($_POST['row_action']) && $_POST['row_action']=="toggle_status"){
	if(!csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '') || !isset($_POST['id']) || !ctype_digit($_POST['id']) || !isset($_POST['target_status']) || ($_POST['target_status'] !== '0' && $_POST['target_status'] !== '1')) {
		header("location: student.php?act=9");
		exit;
	}

	$studentId = intval($_POST['id']);
	$targetStatus = $_POST['target_status'];
	$stmtToggle = $conn->prepare("UPDATE student SET delete_status = ? WHERE id = ?");
	if ($stmtToggle) {
		$stmtToggle->bind_param("si", $targetStatus, $studentId);
		$stmtToggle->execute();
		$stmtToggle->close();
	}

	if($targetStatus === '0') {
		header("location: student.php?act=5");
	} else {
		header("location: student.php?act=3");
	}
	exit;
}


$action = "add";
if(isset($_GET['action']) && $_GET['action']=="edit" ){
$id = (isset($_GET['id']) && ctype_digit($_GET['id'])) ? intval($_GET['id']) : 0;

$stmtEdit = $conn->prepare("SELECT * FROM student WHERE id = ?");
$stmtEdit->bind_param("i", $id);
$stmtEdit->execute();
$sqlEdit = $stmtEdit->get_result();
if($sqlEdit->num_rows)
{
$rowsEdit = $sqlEdit->fetch_assoc();
extract($rowsEdit);
$year_level = isset($rowsEdit['year_level']) && $rowsEdit['year_level'] !== '' ? $rowsEdit['year_level'] : (isset($rowsEdit['grade']) ? $rowsEdit['grade'] : '');
$grade = $year_level;
$scholarship_academic_year = isset($rowsEdit['scholarship_academic_year']) && $rowsEdit['scholarship_academic_year'] !== '' ? $rowsEdit['scholarship_academic_year'] : get_default_academic_year($conn);
$action = "update";
}else
{
$_GET['action']="";
}

$stmtEdit->close();

}

if ($action === "update" && intval($id) > 0 && table_exists($conn, 'fees_transaction')) {
	$stmtBillingLedger = $conn->prepare("SELECT COALESCE(SUM(paid), 0) AS total_billing, COUNT(*) AS billing_rows FROM fees_transaction WHERE stdid = ? AND COALESCE(record_type, 'billing') = 'billing'");
	if ($stmtBillingLedger) {
		$studentIdForLedger = intval($id);
		$stmtBillingLedger->bind_param('i', $studentIdForLedger);
		$stmtBillingLedger->execute();
		$ledgerResult = $stmtBillingLedger->get_result();
		$ledgerData = $ledgerResult ? $ledgerResult->fetch_assoc() : null;
		if ($ledgerData) {
			$billingLedgerTotal = isset($ledgerData['total_billing']) ? floatval($ledgerData['total_billing']) : 0.0;
			$billingLedgerRows = isset($ledgerData['billing_rows']) ? intval($ledgerData['billing_rows']) : 0;
		}
		$stmtBillingLedger->close();
	}
}


if(isset($_REQUEST['act']) && @$_REQUEST['act']=="1")
{
$errormsg = "<div class='alert alert-success'> <a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a>Student record has been added!</div>";
}else if(isset($_REQUEST['act']) && @$_REQUEST['act']=="2")
{
$errormsg = "<div class='alert alert-success'><a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a>Student record has been updated!</div>";
}
else if(isset($_REQUEST['act']) && @$_REQUEST['act']=="3")
{
$errormsg = "<div class='alert alert-success'><a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a>Student has been set to inactive.</div>";
}
else if(isset($_REQUEST['act']) && @$_REQUEST['act']=="5")
{
$errormsg = "<div class='alert alert-success'><a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a>Student has been set to active.</div>";
}
else if(isset($_REQUEST['act']) && @$_REQUEST['act']=="6")
{
$errormsg = "<div class='alert alert-success'><a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a>Student has been permanently deleted.</div>";
}
else if(isset($_REQUEST['act']) && @$_REQUEST['act']=="7")
{
$feesDeleted = (isset($_REQUEST['fees_deleted']) && ctype_digit((string)$_REQUEST['fees_deleted'])) ? intval($_REQUEST['fees_deleted']) : 0;
$disbursedDeleted = (isset($_REQUEST['disbursed_deleted']) && ctype_digit((string)$_REQUEST['disbursed_deleted'])) ? intval($_REQUEST['disbursed_deleted']) : 0;
$errormsg = "<div class='alert alert-success'><a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a>Student has been permanently deleted. Cleaned old linked rows: Billing = ".$feesDeleted.", Disbursed = ".$disbursedDeleted.".</div>";
}
else if(isset($_REQUEST['act']) && @$_REQUEST['act']=="8")
{
$errormsg = "<div class='alert alert-warning'><a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a>Cannot permanently delete this student because linked billing/disbursed records exist.</div>";
}
else if(isset($_REQUEST['act']) && @$_REQUEST['act']=="9")
{
$errormsg = "<div class='alert alert-danger'><a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a>Unable to complete the requested action.</div>";
}

$academicYearOptions = get_academic_year_options($conn);
if ($scholarship_academic_year !== '' && !in_array($scholarship_academic_year, $academicYearOptions, true)) {
	array_unshift($academicYearOptions, $scholarship_academic_year);
}
$semesterOptions = get_semester_options();
if ($scholarship_semester !== '' && !in_array($scholarship_semester, $semesterOptions, true)) {
	array_unshift($semesterOptions, $scholarship_semester);
}
$programOptions = get_program_options($conn);
if ($scholarship_program !== '' && !in_array($scholarship_program, $programOptions, true)) {
	array_unshift($programOptions, $scholarship_program);
}

$yearLevelOptions = get_year_level_options($conn);
$yearLevelLabels = array();
foreach ($yearLevelOptions as $yearLevelOption) {
	if (isset($yearLevelOption['label'])) {
		$yearLevelLabels[] = $yearLevelOption['label'];
	}
}
if ($year_level !== '' && !in_array($year_level, $yearLevelLabels, true)) {
	array_unshift($yearLevelOptions, array('id' => 0, 'label' => $year_level));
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
    <!-- GOOGLE FONTS-->
    <link href='http://fonts.googleapis.com/css?family=Open+Sans' rel='stylesheet' type='text/css' />
	
	<link href="css/ui.css" rel="stylesheet" />
	<link href="css/datepicker.css" rel="stylesheet" />	
	
    <script src="js/jquery-1.10.2.js"></script>
	
    <script type='text/javascript' src='js/jquery/jquery-ui-1.10.1.custom.min.js'></script>
   
	
</head>
<?php
include("php/header.php");
?>
        <div id="page-wrapper">
            <div id="page-inner">
                <div class="row">
                    <div class="col-md-12">
                        <h1 class="page-head-line">Manage Students  
						<?php
						echo (isset($_GET['action']) && @$_GET['action']=="add" || @$_GET['action']=="edit")?
						' <a href="student.php" class="btn btn-success btn-sm pull-right" style="border-radius:0%">Go Back </a>':'<a href="student.php?action=add" class="btn btn-danger btn-sm pull-right" style="border-radius:0%"><i class="glyphicon glyphicon-plus"></i> Add New Student</a>';
						?>
						</h1>
                     
<?php

echo $errormsg;
?>
                    </div>
                </div>
				
				
				
        <?php 
		 if(isset($_GET['action']) && @$_GET['action']=="add" || @$_GET['action']=="edit")
		 {
		?>
		
			<script type="text/javascript" src="js/validation/jquery.validate.min.js"></script>
                <div class="row">
				
                    <div class="col-sm-10 col-sm-offset-1">
               <div class="panel panel-success">
                        <div class="panel-heading">
                           <?php echo ($action=="add")? "Add Student Details": "Edit Student Details"; ?>
                        </div>
						<form action="student.php" method="post" id="signupForm1" class="form-horizontal">
                        <div class="panel-body">
						<fieldset class="scheduler-border" >
						 <legend  class="scheduler-border">Personal Information:</legend>
						<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">Last Name* </label>
								<div class="col-sm-10">
									<input type="text" class="form-control" id="last_name" name="last_name" value="<?php echo e($last_name);?>"  />
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">Given name* </label>
								<div class="col-sm-10">
									<input type="text" class="form-control" id="given_name" name="given_name" value="<?php echo e($given_name);?>"  />
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">Middle Initial* </label>
								<div class="col-sm-10">
									<input type="text" class="form-control" id="middle_initial" name="middle_initial" value="<?php echo e($middle_initial);?>" maxlength="1"  />
								</div>
								</div>
								<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">Degree Program* </label>
								<div class="col-sm-10">
									<input type="text" class="form-control" id="degree_program" name="degree_program" value="<?php echo e($degree_program);?>"  />
								</div>
								</div>
								<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">Scholarship Program* </label>
								<div class="col-sm-10">
									<select class="form-control" id="scholarship_program" name="scholarship_program">
										<option value="">Select Program</option>
										<?php foreach ($programOptions as $optProgram) { ?>
											<option value="<?php echo e($optProgram); ?>" <?php echo ($scholarship_program === $optProgram) ? 'selected="selected"' : ''; ?>><?php echo e($optProgram); ?></option>
										<?php } ?>
									</select>
									<a href="program.php?action=add" class="btn btn-link btn-xs" style="padding-left:0;">Add Program</a>
								</div>
								</div>
								<div class="form-group">
									<label class="col-sm-2 control-label" for="Old">Academic Year* </label>
									<div class="col-sm-10">
										<select class="form-control" id="scholarship_academic_year" name="scholarship_academic_year">
											<option value="">Select Academic Year</option>
											<?php foreach ($academicYearOptions as $optYear) { ?>
												<option value="<?php echo e($optYear); ?>" <?php echo ($scholarship_academic_year === $optYear) ? 'selected="selected"' : ''; ?>><?php echo e($optYear); ?></option>
											<?php } ?>
										</select>
										<a href="academic_year.php?action=add" class="btn btn-link btn-xs" style="padding-left:0;">Add Academic Year</a>
									</div>
									</div>
									<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">Scholarship Semester* </label>
								<div class="col-sm-10">
										<select class="form-control" id="scholarship_semester" name="scholarship_semester">
											<option value="">Select Semester</option>
											<?php foreach ($semesterOptions as $optSemester) { ?>
												<option value="<?php echo e($optSemester); ?>" <?php echo ($scholarship_semester === $optSemester) ? 'selected="selected"' : ''; ?>><?php echo e($optSemester); ?></option>
											<?php } ?>
										</select>
								</div>
								</div>
								<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">FB link* </label>
								<div class="col-sm-10">
									<input type="text" class="form-control" id="fb_link" name="fb_link" value="<?php echo e($fb_link);?>"  />
								</div>
								</div>
							<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">Student ID num* </label>
								<div class="col-sm-10">
									<input type="text" class="form-control" id="student_id_no" name="student_id_no" value="<?php echo e($student_id_no);?>" />
								</div>
							</div>
						<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">Contact* </label>
								<div class="col-sm-10">
									<input type="text" class="form-control" id="contact" name="contact" value="<?php echo e($contact);?>" maxlength="10" />
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">TDP-TES* </label>
								<div class="col-sm-10">
									<input type="text" class="form-control" id="tdp_tes_award_no" name="tdp_tes_award_no" value="<?php echo e($tdp_tes_award_no);?>" />
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">PWD no* </label>
								<div class="col-sm-10">
									<input type="text" class="form-control" id="pwd_no" name="pwd_no" value="<?php echo e($pwd_no);?>" />
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">IP no* </label>
								<div class="col-sm-10">
									<input type="text" class="form-control" id="ip_no" name="ip_no" value="<?php echo e($ip_no);?>" />
								</div>
							</div>
							
						<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">Year Level* </label>
								<div class="col-sm-10">
									<select class="form-control" id="year_level" name="year_level">
										<option value="">Select Year Level</option>
										<?php foreach ($yearLevelOptions as $yearLevelOption) {
											$optYearLevel = isset($yearLevelOption['label']) ? $yearLevelOption['label'] : '';
											if ($optYearLevel === '') {
												continue;
											}
										?>
											<option value="<?php echo e($optYearLevel); ?>" <?php echo ($year_level === $optYearLevel) ? 'selected="selected"' : ''; ?>><?php echo e($optYearLevel); ?></option>
										<?php } ?>
									</select>
								
								</div>
						</div>
						
						
						<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">DOJ* </label>
								<div class="col-sm-10">
									<input type="text" class="form-control" placeholder="Date of Joining" id="joindate" name="joindate" value="<?php echo  ($joindate!='')?date("Y-m-d", strtotime($joindate)):'';?>" style="background-color: #fff;" readonly />
								</div>
							</div>
						 </fieldset>
						
						
							<fieldset class="scheduler-border" >
						 <legend  class="scheduler-border">Fee Information:</legend>

						<?php if ($action == "add") { ?>
							<div class="alert alert-info" style="margin-bottom:10px;">
								Fee details are managed in Billing. Total fees, advance fee, balance, and remarks are updated from billing/disbursement entries.
							</div>
							<input type="hidden" id="fees" name="fees" value="0" />
							<input type="hidden" id="advancefees" name="advancefees" value="0" />
							<input type="hidden" id="remark" name="remark" value="" />
							<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">Balance </label>
								<div class="col-sm-10">
									<input type="text" class="form-control" id="balance" name="balance" value="0" readonly />
								</div>
							</div>
						<?php } else { ?>
							<div class="alert alert-info" style="margin-bottom:10px;">
								Fee details in edit mode are sourced from Billing records.
							</div>
							<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">Total Billing (Ledger) </label>
								<div class="col-sm-10">
									<input type="text" class="form-control" id="fees" value="<?php echo e(number_format($billingLedgerTotal, 2));?>" readonly />
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">Billing Rows </label>
								<div class="col-sm-10">
									<input type="text" class="form-control" value="<?php echo e($billingLedgerRows);?>" readonly />
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">Current Balance </label>
								<div class="col-sm-10">
									<input type="text" class="form-control" id="balance" value="<?php echo e(number_format(floatval($balance), 2));?>" readonly />
								</div>
							</div>
						<?php } ?>
							
							</fieldset>
							
							 <fieldset class="scheduler-border" >
						 <legend  class="scheduler-border">Optional Information:</legend>
							<div class="form-group">
								<label class="col-sm-2 control-label" for="Password">About Student </label>
								<div class="col-sm-10">
	                        <textarea class="form-control" id="about" name="about"><?php echo e($about);?></textarea >
								</div>
							</div>
							
							<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">Email Address </label>
								<div class="col-sm-10">
									
									<input type="text" class="form-control" id="emailid" name="emailid" value="<?php echo e($emailid);?>"  />
								</div>
						    </div>
							</fieldset>
						
						<div class="form-group">
								<div class="col-sm-8 col-sm-offset-2">
								<input type="hidden" name="id" value="<?php echo e($id);?>">
								<input type="hidden" name="action" value="<?php echo e($action);?>">
								<input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
								
									<button type="submit" name="save" class="btn btn-success" style="border-radius:0%">Save </button>
								 
								   
								   
								</div>
							</div>
                         
                           
                           
                         
                           
                         </div>
							</form>
							
                        </div>
                            </div>
            
			
                </div>
               

			   
			   
		<script type="text/javascript">
		

		$( document ).ready( function () {			
			
		$( "#joindate" ).datepicker({
dateFormat:"yy-mm-dd",
changeMonth: true,
changeYear: true,
yearRange: "1970:<?php echo date('Y');?>"
});	
		

		
		if($("#signupForm1").length > 0)
         {
			var validationRules = {
				last_name: "required",
				given_name: "required",
				middle_initial: "required",
				degree_program: "required",
				scholarship_program: "required",
				scholarship_academic_year: "required",
				scholarship_semester: "required",
				fb_link: "required",
				student_id_no: "required",
				contact: {
					required: true,
					digits: true
				},
				tdp_tes_award_no: "required",
				pwd_no: "required",
				ip_no: "required",
				year_level: "required",
				joindate: "required",
				emailid: "email"
			};

			$( "#signupForm1" ).validate( {
				rules: validationRules,
				
				errorElement: "em",
				errorPlacement: function ( error, element ) {
					// Add the `help-block` class to the error element
					error.addClass( "help-block" );

					// Add `has-feedback` class to the parent div.form-group
					// in order to add icons to inputs
					element.parents( ".col-sm-10" ).addClass( "has-feedback" );

					if ( element.prop( "type" ) === "checkbox" ) {
						error.insertAfter( element.parent( "label" ) );
					} else {
						error.insertAfter( element );
					}

					// Add the span element, if doesn't exists, and apply the icon classes to it.
					if ( !element.next( "span" )[ 0 ] ) {
						$( "<span class='glyphicon glyphicon-remove form-control-feedback'></span>" ).insertAfter( element );
					}
				},
				success: function ( label, element ) {
					// Add the span element, if doesn't exists, and apply the icon classes to it.
					if ( !$( element ).next( "span" )[ 0 ] ) {
						$( "<span class='glyphicon glyphicon-ok form-control-feedback'></span>" ).insertAfter( $( element ) );
					}
				},
				highlight: function ( element, errorClass, validClass ) {
					$( element ).parents( ".col-sm-10" ).addClass( "has-error" ).removeClass( "has-success" );
					$( element ).next( "span" ).addClass( "glyphicon-remove" ).removeClass( "glyphicon-ok" );
				},
				unhighlight: function ( element, errorClass, validClass ) {
					$( element ).parents( ".col-sm-10" ).addClass( "has-success" ).removeClass( "has-error" );
					$( element ).next( "span" ).addClass( "glyphicon-ok" ).removeClass( "glyphicon-remove" );
				}
			} );
			
			}
			
		} );
		
	</script>


			   
		<?php
		}else{
		?>
		
		 <link href="css/datatable/datatable.css" rel="stylesheet" />
		 <style>
		 .student-table tbody td {
			vertical-align: middle;
		 }

		 .student-actions {
			min-width: 132px;
		 }

		 .student-table tbody td.student-actions {
			padding: 0 !important;
		 }

		 .student-action-wrap {
			display: flex;
			gap: 4px;
			align-items: center;
			justify-content: center;
			padding: 2px 0;
		 }

		 .student-action-form {
			margin: 0;
		 }

		 .student-action-btn {
			background: transparent;
			border: 0;
			box-shadow: none;
			font-weight: 600;
			width: 24px;
			height: 24px;
			padding: 0;
			display: inline-flex;
			align-items: center;
			justify-content: center;
		 }

		 .student-action-btn:hover,
		 .student-action-btn:focus {
			background: transparent;
			border: 0;
			box-shadow: none;
			opacity: 0.85;
		 }

		 .student-action-btn i,
		 .student-action-btn .glyphicon {
			margin-right: 0;
			font-size: 18px;
			line-height: 1;
		 }

		 .student-action-btn.edit-icon {
			color: #2f95cf;
		 }

		 .student-action-btn.delete-icon {
			color: #d9534f;
		 }

		 .student-action-btn.activate-icon {
			color: #3c9a5f;
		 }

		 .student-action-btn.toggle-icon {
			color: #f0ad4e;
		 }

		 .status-pill {
			display: inline-block;
			padding: 3px 10px;
			border-radius: 999px;
			font-size: 12px;
			font-weight: 600;
		 }

		 .status-pill.active {
			background: #e8f7ee;
			color: #2f7d4a;
		 }

		 .status-pill.inactive {
			background: #fdeceb;
			color: #b4443f;
		 }
		 </style>
		 
		
		 
		 
		<div class="panel panel-default">
                        <div class="panel-heading">
                            Manage Students  
                        </div>
                        <div class="panel-body">
							<div style="margin-bottom:12px; padding:10px; border:1px solid #d9edf7; background:#f4fbff;">
								<p style="margin:0 0 8px 0;">
									Download template: <a href="student.php?download_template=student_csv">student_import_template.csv</a>
								</p>
								<form action="student.php" method="post" enctype="multipart/form-data" class="form-inline" style="display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
									<label for="students_csv" style="margin-right:4px;">Import Student CSV:</label>
									<input type="file" id="students_csv" name="students_csv" accept=".csv,text/csv" class="form-control" required />
									<input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>" />
									<button type="submit" name="import_students_csv" class="btn btn-primary" style="border-radius:0%;">Upload CSV</button>
								</form>
								<div style="margin-top:8px; color:#3f4d5a; font-size:12px;">
									Matches existing students by <strong>id</strong> or <strong>student_id/student_id_no</strong> and updates them. Unmatched rows are inserted as new students.
									Recommended headers: student_id, last_name, first_name, course, year.
									Optional columns: middle_name, scholarship_program, academic_year, semester, contact, email, joindate. Legacy amount/fees is still accepted.
								</div>
							</div>
							<div style="margin-bottom:10px; color:#4a4a4a; font-size:12px;">
								<strong>Actions:</strong>
								<span style="margin-left:8px; color:#2f95cf;"><i class="fa fa-pencil"></i> Edit</span>
								<span style="margin-left:8px; color:#f0ad4e;"><span class="glyphicon glyphicon-transfer"></span> Toggle Active/Inactive</span>
								<span style="margin-left:8px; color:#d9534f;"><span class="glyphicon glyphicon-trash"></span> Permanent Delete (inactive only)</span>
							</div>
							<div class="table-sorting table-responsive">
								<table class="table table-striped table-bordered table-hover student-table" id="tSortable22">
                                    <thead>
<tr>
    
	<th>Scholarship Program</th>
    <th>Student ID No.</th>
    <th>Last Name</th>
    <th>Given Name</th>
    <th>MI</th>
    <th>Degree Program</th>
    <th>Year Level</th>
    <th>PWD No.</th>
    <th>IP No.</th>
    <th>Email</th>
    <th>Contact</th>
    <th>FB Page</th>
	<th>Status</th>
    <th>Actions</th>
</tr>
</thead>

                                    <tbody>
<?php
$sql = "SELECT * FROM student ORDER BY id DESC";
$q = $conn->query($sql);
$i=1;
while($r = $q->fetch_assoc())
{
$safeScholarshipProgram = e((isset($r['scholarship_program']) && trim((string)$r['scholarship_program']) !== '') ? $r['scholarship_program'] : $r['degree_program']);
$safeStudentId = e($r['student_id_no']);
$safeLastName = e($r['last_name']);
$safeGivenName = e($r['given_name']);
$safeMiddleInitial = e($r['middle_initial']);
$safeDegreeProgram = e($r['degree_program']);
$safeYearLevel = e(isset($r['year_level']) && $r['year_level'] !== '' ? $r['year_level'] : $r['grade']);
$safePwdNo = e($r['pwd_no']);
$safeIpNo = e($r['ip_no']);
$safeEmail = e($r['emailid']);
$safeContact = e($r['contact']);
$safeFbLink = filter_var($r['fb_link'], FILTER_VALIDATE_URL) ? e($r['fb_link']) : '#';
$safeId = intval($r['id']);
$isInactive = (isset($r['delete_status']) && (string)$r['delete_status'] === '1');
$statusText = $isInactive ? 'Inactive' : 'Active';
$statusClass = $isInactive ? 'inactive' : 'active';
$targetStatus = $isInactive ? '0' : '1';
$toggleTitle = $isInactive ? 'Set active' : 'Set inactive';
$toggleIconClass = $isInactive ? 'glyphicon glyphicon-ok-circle' : 'glyphicon glyphicon-transfer';
$toggleBtnClass = $isInactive ? 'activate-icon' : 'toggle-icon';
$deleteActionHtml = '';
if ($isInactive) {
	$deleteActionHtml = '<form method="post" action="student.php" class="student-action-form">
<input type="hidden" name="row_action" value="delete" />
<input type="hidden" name="id" value="'.$safeId.'" />
<input type="hidden" name="csrf_token" value="'.e(csrf_token()).'" />
<button onclick="return confirm(\'Delete this inactive student permanently?\');" type="submit" class="student-action-btn delete-icon" title="Delete permanently"><span class="glyphicon glyphicon-trash"></span></button>
</form>';
}
echo '<tr>

<td>'.$safeScholarshipProgram.'</td>
<td>'.$safeStudentId.'</td>
<td>'.$safeLastName.'</td>
<td>'.$safeGivenName.'</td>
<td>'.$safeMiddleInitial.'</td>
<td>'.$safeDegreeProgram.'</td>
<td>'.$safeYearLevel.'</td>
<td>'.$safePwdNo.'</td>
<td>'.$safeIpNo.'</td>
<td>'.$safeEmail.'</td>
<td>'.$safeContact.'</td>
<td><a href="'.$safeFbLink.'" target="_blank" rel="noopener noreferrer">Profile</a></td>
<td><span class="status-pill '.$statusClass.'">'.$statusText.'</span></td>
<td class="student-actions">
<div class="student-action-wrap">
<a href="student.php?action=edit&id='.$safeId.'" class="student-action-btn edit-icon" title="Edit student">
<i class="fa fa-pencil"></i>
</a>
<form method="post" action="student.php" class="student-action-form">
<input type="hidden" name="row_action" value="toggle_status" />
<input type="hidden" name="id" value="'.$safeId.'" />
<input type="hidden" name="target_status" value="'.$targetStatus.'" />
<input type="hidden" name="csrf_token" value="'.e(csrf_token()).'" />
<button onclick="return confirm(\''.$toggleTitle.' for this student?\');" type="submit" class="student-action-btn '.$toggleBtnClass.'" title="'.$toggleTitle.'"><span class="'.$toggleIconClass.'"></span></button>
</form>
'.$deleteActionHtml.'
</div>
</td>
</tr>';
$i++;
}
?>
</tbody>

                                </table>
                            </div>
                        </div>
                    </div>
                     
	<script src="js/dataTable/jquery.dataTables.min.js"></script>
    
     <script>
         $(document).ready(function () {
             $('#tSortable22').dataTable({
    "bPaginate": true,
    "bLengthChange": true,
    "bFilter": true,
    "bInfo": false,
    "bAutoWidth": true });
	
         });
		 
	
    </script>
		
		<?php
		}
		?>
				
				
            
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