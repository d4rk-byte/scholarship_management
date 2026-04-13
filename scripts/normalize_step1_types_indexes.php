<?php
// Step 1 normalization: align key column data types and add indexes.
// Usage:
//   php scripts/normalize_step1_types_indexes.php           (dry-run)
//   php scripts/normalize_step1_types_indexes.php --apply   (execute)

include __DIR__ . '/../php/dbconnect.php';

$apply = in_array('--apply', $argv, true);

function out($msg)
{
    echo $msg . PHP_EOL;
}

function table_exists($conn, $table)
{
    $tableEsc = $conn->real_escape_string($table);
    $res = $conn->query("SHOW TABLES LIKE '{$tableEsc}'");
    return $res && $res->num_rows > 0;
}

function column_exists($conn, $table, $column)
{
    $tableEsc = $conn->real_escape_string($table);
    $colEsc = $conn->real_escape_string($column);
    $res = $conn->query("SHOW COLUMNS FROM `{$tableEsc}` LIKE '{$colEsc}'");
    return $res && $res->num_rows > 0;
}

function index_exists($conn, $table, $indexName)
{
    $tableEsc = $conn->real_escape_string($table);
    $idxEsc = $conn->real_escape_string($indexName);
    $res = $conn->query("SHOW INDEX FROM `{$tableEsc}` WHERE Key_name = '{$idxEsc}'");
    return $res && $res->num_rows > 0;
}

function run_sql($conn, $sql, $apply)
{
    if (!$apply) {
        out('[DRY-RUN] ' . $sql);
        return true;
    }

    $ok = $conn->query($sql) === true;
    if ($ok) {
        out('[OK] ' . $sql);
        return true;
    }

    out('[ERROR] ' . $sql);
    out('        ' . $conn->error);
    return false;
}

function count_invalid_numeric_values($conn, $table, $column)
{
    $sql = "SELECT COUNT(*) AS c
            FROM `{$table}`
            WHERE `{$column}` IS NULL
               OR TRIM(CAST(`{$column}` AS CHAR)) = ''
               OR CAST(`{$column}` AS CHAR) NOT REGEXP '^[0-9]+$'";

    $res = $conn->query($sql);
    if (!$res) {
        return -1;
    }

    $row = $res->fetch_assoc();
    return intval($row['c']);
}

function print_invalid_samples($conn, $table, $column)
{
    $sql = "SELECT id, `{$column}` AS bad_value
            FROM `{$table}`
            WHERE `{$column}` IS NULL
               OR TRIM(CAST(`{$column}` AS CHAR)) = ''
               OR CAST(`{$column}` AS CHAR) NOT REGEXP '^[0-9]+$'
            LIMIT 10";

    $res = $conn->query($sql);
    if (!$res) {
        out('Unable to fetch invalid samples: ' . $conn->error);
        return;
    }

    while ($row = $res->fetch_assoc()) {
        out('  - id=' . $row['id'] . ', value=' . var_export($row['bad_value'], true));
    }
}

out('=== Normalization Step 1: Type Alignment + Indexes ===');
out('Database: ' . DB_NAME);
out($apply ? 'Mode: APPLY' : 'Mode: DRY-RUN');
out('');

$required = array('fees_transaction', 'student', 'disbursed_transaction');
foreach ($required as $table) {
    if (!table_exists($conn, $table)) {
        out("[STOP] Missing table: {$table}");
        exit(1);
    }
}

if (!column_exists($conn, 'fees_transaction', 'stdid')) {
    out('[STOP] Missing column: fees_transaction.stdid');
    exit(1);
}

if (!column_exists($conn, 'student', 'grade')) {
    out('[STOP] Missing column: student.grade');
    exit(1);
}

$mapSql = "UPDATE `student` s
           INNER JOIN `grade` g ON TRIM(CAST(s.grade AS CHAR)) = TRIM(CAST(g.grade AS CHAR))
           SET s.grade = CAST(g.id AS CHAR)
           WHERE CAST(s.grade AS CHAR) NOT REGEXP '^[0-9]+$'
             AND TRIM(CAST(s.grade AS CHAR)) <> ''";

if ($apply) {
    if ($conn->query($mapSql) === true) {
        out('[OK] Auto-mapped text student.grade values to numeric grade IDs. Rows affected: ' . $conn->affected_rows);
    } else {
        out('[WARN] Unable to auto-map text grade values: ' . $conn->error);
    }
} else {
    out('[DRY-RUN] ' . $mapSql);
}

$invalidStdid = count_invalid_numeric_values($conn, 'fees_transaction', 'stdid');
if ($invalidStdid < 0) {
    out('[STOP] Failed checking fees_transaction.stdid values.');
    exit(1);
}

if ($invalidStdid > 0) {
    out('[STOP] fees_transaction.stdid has non-numeric values.');
    print_invalid_samples($conn, 'fees_transaction', 'stdid');
    out('Fix these rows first, then rerun.');
    exit(1);
}

$invalidGrade = count_invalid_numeric_values($conn, 'student', 'grade');
if ($invalidGrade < 0) {
    out('[STOP] Failed checking student.grade values.');
    exit(1);
}

if ($invalidGrade > 0) {
    out('[STOP] student.grade has non-numeric values.');
    print_invalid_samples($conn, 'student', 'grade');
    out('Fix these rows first, then rerun.');
    exit(1);
}

out('[CHECK] Numeric validation passed for fees_transaction.stdid and student.grade.');
out('');

$allOk = true;

$allOk = run_sql($conn, 'ALTER TABLE `fees_transaction` MODIFY `stdid` INT(11) NOT NULL', $apply) && $allOk;
$allOk = run_sql($conn, 'ALTER TABLE `student` MODIFY `grade` INT(11) NOT NULL', $apply) && $allOk;

if (!index_exists($conn, 'fees_transaction', 'idx_fees_stdid')) {
    $allOk = run_sql($conn, 'ALTER TABLE `fees_transaction` ADD INDEX `idx_fees_stdid` (`stdid`)', $apply) && $allOk;
} else {
    out('[SKIP] Index already exists: fees_transaction.idx_fees_stdid');
}

if (!index_exists($conn, 'fees_transaction', 'idx_fees_record_cycle')) {
    $allOk = run_sql($conn, 'ALTER TABLE `fees_transaction` ADD INDEX `idx_fees_record_cycle` (`record_type`, `program`, `semester`)', $apply) && $allOk;
} else {
    out('[SKIP] Index already exists: fees_transaction.idx_fees_record_cycle');
}

if (!index_exists($conn, 'fees_transaction', 'idx_fees_submitdate')) {
    $allOk = run_sql($conn, 'ALTER TABLE `fees_transaction` ADD INDEX `idx_fees_submitdate` (`submitdate`)', $apply) && $allOk;
} else {
    out('[SKIP] Index already exists: fees_transaction.idx_fees_submitdate');
}

if (!index_exists($conn, 'student', 'idx_student_grade')) {
    $allOk = run_sql($conn, 'ALTER TABLE `student` ADD INDEX `idx_student_grade` (`grade`)', $apply) && $allOk;
} else {
    out('[SKIP] Index already exists: student.idx_student_grade');
}

if (!index_exists($conn, 'disbursed_transaction', 'idx_disbursed_cycle_stdid')) {
    $allOk = run_sql($conn, 'ALTER TABLE `disbursed_transaction` ADD INDEX `idx_disbursed_cycle_stdid` (`program`, `semester`, `stdid`)', $apply) && $allOk;
} else {
    out('[SKIP] Index already exists: disbursed_transaction.idx_disbursed_cycle_stdid');
}

out('');
if ($allOk) {
    out($apply ? '[DONE] Step 1 applied successfully.' : '[DONE] Dry-run completed. Re-run with --apply to execute.');
    exit(0);
}

out('[FAILED] One or more SQL statements failed.');
exit(1);
