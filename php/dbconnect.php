<?php
if (defined('APP_BOOTSTRAP_LOADED')) {
	return;
}
define('APP_BOOTSTRAP_LOADED', true);

//error_reporting(0);
ob_start();
if (session_status() === PHP_SESSION_NONE) {
	ini_set('session.cookie_httponly', '1');
	if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
		ini_set('session.cookie_secure', '1');
	}
	ini_set('session.cookie_samesite', 'Lax');
	session_start();
}
$siteName = "demo.com";

//DEFINE("BASE_URL","http://cipetbhopal.com/");
if (!defined('BASE_URL')) {
	define("BASE_URL","http://localhost:8000/");
}

$dbUser = getenv('DB_USER') ?: 'root';
$dbPassword = getenv('DB_PSWD') ?: 'd4rktow3r';
$dbHost = getenv('DB_HOST') ?: 'localhost';
$dbName = getenv('DB_NAME') ?: 'schorlarship_main';

if (!defined('DB_USER')) {
	define('DB_USER', $dbUser);
}
if (!defined('DB_PSWD')) {
	define('DB_PSWD', $dbPassword);
}
if (!defined('DB_HOST')) {
	define('DB_HOST', $dbHost);
}
if (!defined('DB_NAME')) {
	define('DB_NAME', $dbName);
}

if (!defined('DEFAULT_ACADEMIC_YEAR')) {
	define('DEFAULT_ACADEMIC_YEAR', '2025-2026');
}

date_default_timezone_set('Asia/Calcutta'); 
$conn =  new mysqli(DB_HOST,DB_USER,DB_PSWD,DB_NAME);
if($conn->connect_error)
die("Failed to connect database ".$conn->connect_error );

if (!function_exists('csrf_token')) {
function csrf_token()
{
	if (empty($_SESSION['csrf_token'])) {
		$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
	}

	return $_SESSION['csrf_token'];
}
}

if (!function_exists('csrf_validate')) {
function csrf_validate($token)
{
	if (!isset($_SESSION['csrf_token']) || !is_string($token)) {
		return false;
	}

	return hash_equals($_SESSION['csrf_token'], $token);
}
}

if (!function_exists('e')) {
function e($value)
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
}

if (!function_exists('db_add_column_if_missing')) {
function db_add_column_if_missing($conn, $table, $column, $definition)
{
	$tableEsc = $conn->real_escape_string($table);
	$columnEsc = $conn->real_escape_string($column);

	$exists = $conn->query("SHOW COLUMNS FROM `{$tableEsc}` LIKE '{$columnEsc}'");
	if ($exists && $exists->num_rows > 0) {
		$exists->free();
		return true;
	}
	if ($exists) {
		$exists->free();
	}

	try {
		return $conn->query("ALTER TABLE `{$tableEsc}` ADD COLUMN `{$columnEsc}` {$definition}") === true;
	} catch (mysqli_sql_exception $e) {
		if (stripos($e->getMessage(), 'Duplicate column name') !== false) {
			return true;
		}
		return false;
	}
}
}

if (!function_exists('db_add_index_if_missing')) {
function db_add_index_if_missing($conn, $table, $indexName, $indexSql)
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

	try {
		return $conn->query("ALTER TABLE `{$tableEsc}` {$indexSql}") === true;
	} catch (mysqli_sql_exception $e) {
		if (stripos($e->getMessage(), 'Duplicate key name') !== false) {
			return true;
		}
		return false;
	}
}
}

if (!function_exists('billing_program_identifier_prefix')) {
function billing_program_identifier_prefix($program)
{
	$prefix = strtoupper(trim((string)$program));
	$prefix = preg_replace('/[^A-Z0-9]+/', '', $prefix);
	if ($prefix === '') {
		$prefix = 'GEN';
	}

	if (strlen($prefix) > 10) {
		$prefix = substr($prefix, 0, 10);
	}

	return $prefix;
}
}

if (!function_exists('build_billing_program_batch_ref')) {
function build_billing_program_batch_ref($program, $batchId)
{
	$batchId = max(1, intval($batchId));
	$prefix = billing_program_identifier_prefix($program);
	return $prefix . '-' . str_pad((string)$batchId, 6, '0', STR_PAD_LEFT);
}
}

if (!function_exists('assign_billing_program_batch_ref')) {
function assign_billing_program_batch_ref($conn, $batchId, $program)
{
	$batchId = intval($batchId);
	if ($batchId <= 0 || !table_exists($conn, 'billing_batch')) {
		return '';
	}

	db_add_column_if_missing($conn, 'billing_batch', 'program_batch_ref', "VARCHAR(80) DEFAULT NULL");

	$ref = build_billing_program_batch_ref($program, $batchId);
	$stmt = $conn->prepare("UPDATE billing_batch SET program_batch_ref = ? WHERE id = ?");
	if (!$stmt) {
		return '';
	}

	$stmt->bind_param('si', $ref, $batchId);
	$ok = $stmt->execute();
	$stmt->close();

	return $ok ? $ref : '';
}
}

if (!function_exists('ensure_billing_program_batch_refs')) {
function ensure_billing_program_batch_refs($conn)
{
	if (!table_exists($conn, 'billing_batch')) {
		return false;
	}

	db_add_column_if_missing($conn, 'billing_batch', 'program_batch_ref', "VARCHAR(80) DEFAULT NULL");

	$rows = $conn->query("SELECT id, program FROM billing_batch WHERE COALESCE(program_batch_ref, '') = '' ORDER BY id ASC");
	if ($rows) {
		while ($row = $rows->fetch_assoc()) {
			$batchId = isset($row['id']) ? intval($row['id']) : 0;
			$program = isset($row['program']) ? (string)$row['program'] : '';
			if ($batchId > 0) {
				assign_billing_program_batch_ref($conn, $batchId, $program);
			}
		}
		$rows->free();
	}

	db_add_index_if_missing($conn, 'billing_batch', 'uk_program_batch_ref', "ADD UNIQUE KEY uk_program_batch_ref (program_batch_ref)");

	return true;
}
}

if (!function_exists('ensure_disbursed_batch_details_schema')) {
function ensure_disbursed_batch_details_schema($conn)
{
	$sql = "CREATE TABLE IF NOT EXISTS disbursed_batch_details (
		id INT(11) NOT NULL AUTO_INCREMENT,
		billing_batch_id INT(11) NOT NULL,
		date_on_ada_details DATE DEFAULT NULL,
		ada_no VARCHAR(100) NOT NULL DEFAULT '',
		admin_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
		or_number VARCHAR(100) NOT NULL DEFAULT '',
		or_date DATE DEFAULT NULL,
		status_students_disbursed INT(11) NOT NULL DEFAULT 0,
		remarks VARCHAR(255) NOT NULL DEFAULT '',
		deadline_of_liquidation DATE DEFAULT NULL,
		created_by INT(11) DEFAULT NULL,
		created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
		updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		UNIQUE KEY uk_billing_batch (billing_batch_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

	$ok = ($conn->query($sql) === true);

	db_add_column_if_missing($conn, 'disbursed_batch_details', 'date_on_ada_details', "DATE DEFAULT NULL");
	db_add_column_if_missing($conn, 'disbursed_batch_details', 'ada_no', "VARCHAR(100) NOT NULL DEFAULT ''");
	db_add_column_if_missing($conn, 'disbursed_batch_details', 'admin_cost', "DECIMAL(12,2) NOT NULL DEFAULT 0.00");
	db_add_column_if_missing($conn, 'disbursed_batch_details', 'or_number', "VARCHAR(100) NOT NULL DEFAULT ''");
	db_add_column_if_missing($conn, 'disbursed_batch_details', 'or_date', "DATE DEFAULT NULL");
	db_add_column_if_missing($conn, 'disbursed_batch_details', 'status_students_disbursed', "INT(11) NOT NULL DEFAULT 0");
	db_add_column_if_missing($conn, 'disbursed_batch_details', 'remarks', "VARCHAR(255) NOT NULL DEFAULT ''");
	db_add_column_if_missing($conn, 'disbursed_batch_details', 'deadline_of_liquidation', "DATE DEFAULT NULL");
	db_add_column_if_missing($conn, 'disbursed_batch_details', 'created_by', "INT(11) DEFAULT NULL");
	db_add_column_if_missing($conn, 'disbursed_batch_details', 'created_at', "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");

	db_add_index_if_missing($conn, 'disbursed_batch_details', 'uk_billing_batch', "ADD UNIQUE KEY uk_billing_batch (billing_batch_id)");

	return $ok;
}
}

if (!function_exists('count_finalized_disbursed_students')) {
function count_finalized_disbursed_students($conn, $billingBatchId)
{
	$billingBatchId = intval($billingBatchId);
	if ($billingBatchId <= 0 || !table_exists($conn, 'disbursed_transaction')) {
		return 0;
	}

	$stmt = $conn->prepare("SELECT SUM(CASE WHEN COALESCE(disbursed_status, 'draft') = 'finalized' THEN 1 ELSE 0 END) AS finalized_count FROM disbursed_transaction WHERE billing_batch_id = ?");
	if (!$stmt) {
		return 0;
	}

	$stmt->bind_param('i', $billingBatchId);
	$stmt->execute();
	$result = $stmt->get_result();
	$row = $result ? $result->fetch_assoc() : null;
	$stmt->close();

	return isset($row['finalized_count']) ? intval($row['finalized_count']) : 0;
}
}

if (!function_exists('fetch_disbursed_batch_details')) {
function fetch_disbursed_batch_details($conn, $billingBatchId)
{
	$billingBatchId = intval($billingBatchId);
	if ($billingBatchId <= 0) {
		return null;
	}

	if (!ensure_disbursed_batch_details_schema($conn)) {
		return null;
	}

	$stmt = $conn->prepare("SELECT id, billing_batch_id, date_on_ada_details, ada_no, admin_cost, or_number, or_date, status_students_disbursed, remarks, deadline_of_liquidation, created_by, created_at, updated_at FROM disbursed_batch_details WHERE billing_batch_id = ? LIMIT 1");
	if (!$stmt) {
		return null;
	}

	$stmt->bind_param('i', $billingBatchId);
	$stmt->execute();
	$result = $stmt->get_result();
	$row = $result ? $result->fetch_assoc() : null;
	$stmt->close();

	return $row ? $row : null;
}
}

if (!function_exists('upsert_disbursed_batch_details')) {
function upsert_disbursed_batch_details($conn, $billingBatchId, $dateOnAdaDetails, $adaNo, $adminCost, $orNumber, $orDate, $statusStudentsDisbursed, $remarks, $deadlineOfLiquidation, $createdBy)
{
	$billingBatchId = intval($billingBatchId);
	if ($billingBatchId <= 0) {
		return false;
	}

	if (!ensure_disbursed_batch_details_schema($conn)) {
		return false;
	}

	$dateOnAda = trim((string)$dateOnAdaDetails);
	$dateOnAda = ($dateOnAda === '') ? null : $dateOnAda;
	$orDateValue = trim((string)$orDate);
	$orDateValue = ($orDateValue === '') ? null : $orDateValue;
	$deadline = trim((string)$deadlineOfLiquidation);
	$deadline = ($deadline === '') ? null : $deadline;
	$adaValue = trim((string)$adaNo);
	$orNumberValue = trim((string)$orNumber);
	$remarksValue = trim((string)$remarks);
	$adminCostValue = is_numeric($adminCost) ? floatval($adminCost) : 0.0;
	$statusValue = max(0, intval($statusStudentsDisbursed));
	$createdByValue = intval($createdBy);

	$stmt = $conn->prepare("INSERT INTO disbursed_batch_details (billing_batch_id, date_on_ada_details, ada_no, admin_cost, or_number, or_date, status_students_disbursed, remarks, deadline_of_liquidation, created_by)
		VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
		ON DUPLICATE KEY UPDATE
			date_on_ada_details = VALUES(date_on_ada_details),
			ada_no = VALUES(ada_no),
			admin_cost = VALUES(admin_cost),
			or_number = VALUES(or_number),
			or_date = VALUES(or_date),
			status_students_disbursed = VALUES(status_students_disbursed),
			remarks = VALUES(remarks),
			deadline_of_liquidation = VALUES(deadline_of_liquidation),
			updated_at = CURRENT_TIMESTAMP");

	if (!$stmt) {
		return false;
	}

	$stmt->bind_param('issdssissi', $billingBatchId, $dateOnAda, $adaValue, $adminCostValue, $orNumberValue, $orDateValue, $statusValue, $remarksValue, $deadline, $createdByValue);
	$ok = $stmt->execute();
	$stmt->close();

	return $ok;
}
}

if (!function_exists('table_exists')) {
function table_exists($conn, $table)
{
	$tableEsc = $conn->real_escape_string($table);
	$exists = $conn->query("SHOW TABLES LIKE '{$tableEsc}'");
	if ($exists && $exists->num_rows > 0) {
		$exists->free();
		return true;
	}
	if ($exists) {
		$exists->free();
	}
	return false;
}
}

if (!function_exists('ensure_year_level_compat_schema')) {
function ensure_year_level_compat_schema($conn)
{
	// Keep legacy grade columns for backward compatibility, but migrate app usage to year_level.
	db_add_column_if_missing($conn, 'grade', 'year_level', "VARCHAR(255) NOT NULL DEFAULT ''");
	db_add_column_if_missing($conn, 'student', 'year_level', "VARCHAR(255) NOT NULL DEFAULT ''");

	$conn->query("UPDATE `grade` SET `year_level` = `grade` WHERE COALESCE(`year_level`, '') = ''");
	$conn->query("UPDATE `student` SET `year_level` = `grade` WHERE COALESCE(`year_level`, '') = ''");
}
}

if (!function_exists('ensure_academic_year_table')) {
function ensure_academic_year_table($conn)
{
	$sql = "CREATE TABLE IF NOT EXISTS academic_year (
		id INT(11) NOT NULL AUTO_INCREMENT,
		label VARCHAR(30) NOT NULL,
		delete_status ENUM('0','1') NOT NULL DEFAULT '0',
		created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

	return $conn->query($sql) === true;
}
}

if (!function_exists('ensure_scholarship_schema')) {
function ensure_scholarship_schema($conn)
{
	db_add_column_if_missing($conn, 'student', 'scholarship_program', "VARCHAR(150) NOT NULL DEFAULT ''");
	db_add_column_if_missing($conn, 'student', 'scholarship_semester', "VARCHAR(60) NOT NULL DEFAULT ''");
	db_add_column_if_missing($conn, 'student', 'scholarship_academic_year', "VARCHAR(30) NOT NULL DEFAULT ''");
}
}

if (!function_exists('ensure_academic_year_columns')) {
function ensure_academic_year_columns($conn)
{
	if (table_exists($conn, 'fees_transaction')) {
		db_add_column_if_missing($conn, 'fees_transaction', 'academic_year', "VARCHAR(30) NOT NULL DEFAULT ''");
	}
	if (table_exists($conn, 'disbursed_transaction')) {
		db_add_column_if_missing($conn, 'disbursed_transaction', 'academic_year', "VARCHAR(30) NOT NULL DEFAULT ''");
	}
}
}

if (!function_exists('seed_default_academic_year')) {
function seed_default_academic_year($conn)
{
	$defaultYear = defined('DEFAULT_ACADEMIC_YEAR') ? DEFAULT_ACADEMIC_YEAR : '';
	if ($defaultYear === '') {
		return;
	}

	$stmt = $conn->prepare("SELECT id FROM academic_year WHERE delete_status = '0' LIMIT 1");
	if (!$stmt) {
		return;
	}
	$stmt->execute();
	$res = $stmt->get_result();
	if ($res->num_rows === 0) {
		$insertStmt = $conn->prepare("INSERT INTO academic_year (label, delete_status) VALUES (?, '0')");
		if ($insertStmt) {
			$insertStmt->bind_param('s', $defaultYear);
			$insertStmt->execute();
			$insertStmt->close();
		}
	}
	$stmt->close();
}
}

if (!function_exists('get_academic_year_options')) {
function get_academic_year_options($conn)
{
	$rows = array();
	$seen = array();
	$result = $conn->query("SELECT label FROM academic_year WHERE delete_status = '0' ORDER BY id DESC");
	if ($result) {
		while ($row = $result->fetch_assoc()) {
			if (isset($row['label'])) {
				$label = trim((string)$row['label']);
				if ($label !== '' && !isset($seen[$label])) {
					$seen[$label] = true;
					$rows[] = $label;
				}
			}
		}
		$result->free();
	}
	return $rows;
}
}

if (!function_exists('get_default_academic_year')) {
function get_default_academic_year($conn)
{
	$result = $conn->query("SELECT label FROM academic_year WHERE delete_status = '0' ORDER BY id DESC LIMIT 1");
	if ($result) {
		$row = $result->fetch_assoc();
		$result->free();
		if ($row && isset($row['label'])) {
			return $row['label'];
		}
	}
	return defined('DEFAULT_ACADEMIC_YEAR') ? DEFAULT_ACADEMIC_YEAR : '';
}
}

if (!function_exists('get_semester_options')) {
function get_semester_options()
{
	return array('1st Semester', '2nd Semester');
}
}

if (!function_exists('ensure_academic_program_table')) {
function ensure_academic_program_table($conn)
{
	$sql = "CREATE TABLE IF NOT EXISTS academic_program (
		id INT(11) NOT NULL AUTO_INCREMENT,
		name VARCHAR(150) NOT NULL,
		delete_status ENUM('0','1') NOT NULL DEFAULT '0',
		created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		UNIQUE KEY uk_program_name (name)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

	return $conn->query($sql) === true;
}
}

if (!function_exists('seed_program_options_from_existing_data')) {
function seed_program_options_from_existing_data($conn)
{
	if (!table_exists($conn, 'academic_program')) {
		return;
	}

	if (table_exists($conn, 'student')) {
		$conn->query("INSERT INTO academic_program(name, delete_status)
			SELECT DISTINCT TRIM(scholarship_program), '0'
			FROM student
			WHERE COALESCE(TRIM(scholarship_program), '') <> ''
			ON DUPLICATE KEY UPDATE delete_status = '0'");
	}

	if (table_exists($conn, 'fees_transaction')) {
		$conn->query("INSERT INTO academic_program(name, delete_status)
			SELECT DISTINCT TRIM(program), '0'
			FROM fees_transaction
			WHERE COALESCE(TRIM(program), '') <> ''
			ON DUPLICATE KEY UPDATE delete_status = '0'");
	}

	if (table_exists($conn, 'disbursed_transaction')) {
		$conn->query("INSERT INTO academic_program(name, delete_status)
			SELECT DISTINCT TRIM(program), '0'
			FROM disbursed_transaction
			WHERE COALESCE(TRIM(program), '') <> ''
			ON DUPLICATE KEY UPDATE delete_status = '0'");
	}
}
}

if (!function_exists('get_program_options')) {
function get_program_options($conn)
{
	$rows = array();
	if (!ensure_academic_program_table($conn)) {
		return $rows;
	}

	seed_program_options_from_existing_data($conn);

	$result = $conn->query("SELECT name FROM academic_program WHERE delete_status = '0' ORDER BY name ASC");
	if ($result) {
		while ($row = $result->fetch_assoc()) {
			if (isset($row['name'])) {
				$rows[] = $row['name'];
			}
		}
		$result->free();
	}

	return $rows;
}
}

if (!function_exists('get_year_level_options')) {
function get_year_level_options($conn)
{
	$rows = array();

	if (!table_exists($conn, 'grade')) {
		return $rows;
	}

	$result = $conn->query("SELECT id, COALESCE(NULLIF(TRIM(year_level), ''), TRIM(grade)) AS label
		FROM grade
		WHERE delete_status = '0'
		ORDER BY COALESCE(NULLIF(TRIM(year_level), ''), TRIM(grade)) ASC, id ASC");
	if ($result) {
		while ($row = $result->fetch_assoc()) {
			$label = isset($row['label']) ? trim((string)$row['label']) : '';
			if ($label !== '') {
				$rows[] = array(
					'id' => isset($row['id']) ? intval($row['id']) : 0,
					'label' => $label
				);
			}
		}
		$result->free();
	}

	return $rows;
}
}

ensure_year_level_compat_schema($conn);
ensure_academic_year_table($conn);
ensure_scholarship_schema($conn);
seed_default_academic_year($conn);
ensure_academic_year_columns($conn);
ensure_academic_program_table($conn);