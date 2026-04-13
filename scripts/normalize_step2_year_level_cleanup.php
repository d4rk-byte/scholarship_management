<?php
// Step 2 normalization: year_level standardization and indexing (safe, backward-compatible)
// Usage:
//   php scripts/normalize_step2_year_level_cleanup.php           (dry-run)
//   php scripts/normalize_step2_year_level_cleanup.php --apply   (execute)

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
        if (stripos($msg, 'Duplicate column name') !== false || stripos($msg, 'Duplicate key name') !== false) {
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

out('=== Normalization Step 2: Year Level Cleanup ===');
out('Database: ' . DB_NAME);
out($apply ? 'Mode: APPLY' : 'Mode: DRY-RUN');
out('');

$allOk = true;

$allOk = run_sql($conn, "ALTER TABLE `grade` ADD COLUMN `year_level` VARCHAR(255) NOT NULL DEFAULT ''", $apply) && $allOk;
$allOk = run_sql($conn, "ALTER TABLE `student` ADD COLUMN `year_level` VARCHAR(255) NOT NULL DEFAULT ''", $apply) && $allOk;

$allOk = run_sql($conn, "UPDATE `grade` SET `year_level` = `grade` WHERE COALESCE(`year_level`, '') = ''", $apply) && $allOk;
$allOk = run_sql($conn, "UPDATE `student` SET `year_level` = `grade` WHERE COALESCE(`year_level`, '') = ''", $apply) && $allOk;

// Map numeric student.year_level values (legacy grade IDs) to text labels from grade table.
$allOk = run_sql(
    $conn,
    "UPDATE `student` s
     INNER JOIN `grade` g ON CAST(COALESCE(NULLIF(s.year_level, ''), s.grade) AS UNSIGNED) = g.id
     SET s.year_level = COALESCE(NULLIF(g.year_level, ''), g.grade)
     WHERE COALESCE(NULLIF(s.year_level, ''), s.grade) REGEXP '^[0-9]+$'",
    $apply
) && $allOk;

if (!index_exists($conn, 'student', 'idx_student_year_level')) {
    $allOk = run_sql($conn, "ALTER TABLE `student` ADD INDEX `idx_student_year_level` (`year_level`)", $apply) && $allOk;
} else {
    out('[SKIP] Index exists: student.idx_student_year_level');
}

if (!index_exists($conn, 'grade', 'idx_grade_year_level')) {
    $allOk = run_sql($conn, "ALTER TABLE `grade` ADD INDEX `idx_grade_year_level` (`year_level`)", $apply) && $allOk;
} else {
    out('[SKIP] Index exists: grade.idx_grade_year_level');
}

if ($apply) {
    $res = $conn->query("SELECT COUNT(*) AS c FROM student WHERE delete_status='0' AND COALESCE(year_level, '') = ''");
    $row = $res ? $res->fetch_assoc() : array('c' => 0);
    out('Active students with empty year_level: ' . intval($row['c']));
}

out('');
if ($allOk) {
    out($apply ? '[DONE] Step 2 applied successfully.' : '[DONE] Dry-run completed. Re-run with --apply to execute.');
    exit(0);
}

out('[FAILED] One or more SQL statements failed.');
exit(1);
