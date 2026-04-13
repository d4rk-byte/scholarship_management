<?php
// Step 4 normalization: enforce relational constraints safely.
// Usage:
//   php scripts/normalize_step4_constraints.php           (dry-run)
//   php scripts/normalize_step4_constraints.php --apply   (execute)

include __DIR__ . '/../php/dbconnect.php';

$apply = in_array('--apply', $argv, true);

function out($m)
{
    echo $m . PHP_EOL;
}

function run_sql($conn, $sql, $apply)
{
    if (!$apply) {
        out('[DRY-RUN] ' . $sql);
        return true;
    }

    try {
        $ok = $conn->query($sql) === true;
        if ($ok) {
            out('[OK] ' . $sql);
            return true;
        }

        out('[ERROR] ' . $sql);
        out('        ' . $conn->error);
        return false;
    } catch (mysqli_sql_exception $e) {
        $msg = $e->getMessage();
        if (stripos($msg, 'Duplicate key name') !== false || stripos($msg, 'Duplicate column name') !== false) {
            out('[SKIP] ' . $sql . ' (' . $msg . ')');
            return true;
        }

        out('[ERROR] ' . $sql);
        out('        ' . $msg);
        return false;
    }
}

function index_exists($conn, $table, $indexName)
{
    $tableEsc = $conn->real_escape_string($table);
    $idxEsc = $conn->real_escape_string($indexName);
    $res = $conn->query("SHOW INDEX FROM `{$tableEsc}` WHERE Key_name = '{$idxEsc}'");
    return $res && $res->num_rows > 0;
}

function fk_exists($conn, $constraintName)
{
    $nameEsc = $conn->real_escape_string($constraintName);
    $sql = "SELECT COUNT(*) AS c
            FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE()
              AND CONSTRAINT_NAME = '{$nameEsc}'
              AND CONSTRAINT_TYPE = 'FOREIGN KEY'";
    $res = $conn->query($sql);
    if (!$res) {
        return false;
    }
    $row = $res->fetch_assoc();
    return intval($row['c']) > 0;
}

function count_invalid_numeric_stdid($conn)
{
    $sql = "SELECT COUNT(*) AS c
            FROM fees_transaction
            WHERE stdid IS NULL
               OR TRIM(CAST(stdid AS CHAR)) = ''
               OR CAST(stdid AS CHAR) NOT REGEXP '^[0-9]+$'";
    $res = $conn->query($sql);
    $row = $res ? $res->fetch_assoc() : array('c' => -1);
    return intval($row['c']);
}

function count_orphans($conn, $table, $column)
{
    $sql = "SELECT COUNT(*) AS c
            FROM `{$table}` t
            LEFT JOIN student s ON s.id = t.`{$column}`
            WHERE s.id IS NULL";
    $res = $conn->query($sql);
    $row = $res ? $res->fetch_assoc() : array('c' => -1);
    return intval($row['c']);
}

out('=== Normalization Step 4: Relational Constraints ===');
out('Database: ' . DB_NAME);
out($apply ? 'Mode: APPLY' : 'Mode: DRY-RUN');
out('');

$invalidStdid = count_invalid_numeric_stdid($conn);
if ($invalidStdid < 0) {
    out('[STOP] Could not validate fees_transaction.stdid values.');
    exit(1);
}
if ($invalidStdid > 0) {
    out('[STOP] fees_transaction.stdid has non-numeric values: ' . $invalidStdid);
    out('Fix invalid rows first, then rerun.');
    exit(1);
}
out('[CHECK] fees_transaction.stdid numeric validation passed.');

$allOk = true;

$allOk = run_sql($conn, "ALTER TABLE `fees_transaction` MODIFY `stdid` INT(11) NOT NULL", $apply) && $allOk;

if (!index_exists($conn, 'fees_transaction', 'idx_fees_stdid')) {
    $allOk = run_sql($conn, "ALTER TABLE `fees_transaction` ADD INDEX `idx_fees_stdid` (`stdid`)", $apply) && $allOk;
} else {
    out('[SKIP] Index exists: fees_transaction.idx_fees_stdid');
}

if (!index_exists($conn, 'disbursed_transaction', 'idx_stdid')) {
    $allOk = run_sql($conn, "ALTER TABLE `disbursed_transaction` ADD INDEX `idx_stdid` (`stdid`)", $apply) && $allOk;
} else {
    out('[SKIP] Index exists: disbursed_transaction.idx_stdid');
}

$feesOrphans = count_orphans($conn, 'fees_transaction', 'stdid');
$disbOrphans = count_orphans($conn, 'disbursed_transaction', 'stdid');
out('[CHECK] fees_transaction orphan rows: ' . $feesOrphans);
out('[CHECK] disbursed_transaction orphan rows: ' . $disbOrphans);

if ($feesOrphans > 0 || $disbOrphans > 0) {
    out('[STOP] Foreign keys not added because orphan rows exist.');
    exit(1);
}

if (!fk_exists($conn, 'fk_fees_transaction_student')) {
    $allOk = run_sql(
        $conn,
        "ALTER TABLE `fees_transaction`
         ADD CONSTRAINT `fk_fees_transaction_student`
         FOREIGN KEY (`stdid`) REFERENCES `student`(`id`)
         ON UPDATE CASCADE ON DELETE RESTRICT",
        $apply
    ) && $allOk;
} else {
    out('[SKIP] FK exists: fk_fees_transaction_student');
}

if (!fk_exists($conn, 'fk_disbursed_transaction_student')) {
    $allOk = run_sql(
        $conn,
        "ALTER TABLE `disbursed_transaction`
         ADD CONSTRAINT `fk_disbursed_transaction_student`
         FOREIGN KEY (`stdid`) REFERENCES `student`(`id`)
         ON UPDATE CASCADE ON DELETE RESTRICT",
        $apply
    ) && $allOk;
} else {
    out('[SKIP] FK exists: fk_disbursed_transaction_student');
}

out('');
if ($allOk) {
    out($apply ? '[DONE] Step 4 applied successfully.' : '[DONE] Dry-run completed. Re-run with --apply to execute.');
    exit(0);
}

out('[FAILED] One or more SQL statements failed.');
exit(1);
