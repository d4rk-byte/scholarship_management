<?php
// Step 3 normalization: deprecate legacy grade writes and move to year_level source of truth.
// Usage:
//   php scripts/normalize_step3_deprecate_legacy_grade.php           (dry-run)
//   php scripts/normalize_step3_deprecate_legacy_grade.php --apply   (execute)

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

out('=== Normalization Step 3: Deprecate Legacy grade Writes ===');
out('Database: ' . DB_NAME);
out($apply ? 'Mode: APPLY' : 'Mode: DRY-RUN');
out('');

$allOk = true;

// Keep schema backward-compatible, but make legacy grade columns optional for writes.
$allOk = run_sql($conn, "ALTER TABLE `student` MODIFY `grade` VARCHAR(255) NOT NULL DEFAULT ''", $apply) && $allOk;
$allOk = run_sql($conn, "ALTER TABLE `grade` MODIFY `grade` VARCHAR(255) NOT NULL DEFAULT ''", $apply) && $allOk;

// Ensure year_level columns exist and are populated.
$allOk = run_sql($conn, "ALTER TABLE `student` ADD COLUMN `year_level` VARCHAR(255) NOT NULL DEFAULT ''", $apply) && $allOk;
$allOk = run_sql($conn, "ALTER TABLE `grade` ADD COLUMN `year_level` VARCHAR(255) NOT NULL DEFAULT ''", $apply) && $allOk;

$allOk = run_sql($conn, "UPDATE `grade` SET `year_level` = COALESCE(NULLIF(`year_level`, ''), `grade`)", $apply) && $allOk;
$allOk = run_sql($conn, "UPDATE `student` SET `year_level` = COALESCE(NULLIF(`year_level`, ''), `grade`)", $apply) && $allOk;

if ($apply) {
    $r = $conn->query("SELECT COUNT(*) AS c FROM student WHERE delete_status='0' AND COALESCE(year_level, '') = ''");
    $row = $r ? $r->fetch_assoc() : array('c' => -1);
    out('Active students with empty year_level: ' . intval($row['c']));
}

out('');
if ($allOk) {
    out($apply ? '[DONE] Step 3 applied successfully.' : '[DONE] Dry-run completed. Re-run with --apply to execute.');
    exit(0);
}

out('[FAILED] One or more SQL statements failed.');
exit(1);
