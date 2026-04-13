<?php
include(__DIR__ . '/../php/dbconnect.php');

$execute = in_array('--execute', $argv, true);

function table_exists($conn, $table)
{
    $t = $conn->real_escape_string($table);
    $q = $conn->query("SHOW TABLES LIKE '{$t}'");
    return $q && $q->num_rows > 0;
}

function count_rows($conn, $table)
{
    if (!table_exists($conn, $table)) {
        return 0;
    }
    $q = $conn->query("SELECT COUNT(*) AS c FROM `{$table}`");
    if (!$q) {
        return 0;
    }
    $r = $q->fetch_assoc();
    return intval($r['c']);
}

try {
    $targets = array('student', 'fees_transaction', 'disbursed_transaction');

    $before = array();
    foreach ($targets as $t) {
        $before[$t] = count_rows($conn, $t);
    }

    echo "Cleanup preview (all operational data)\n";
    echo "student rows to remove: " . $before['student'] . "\n";
    echo "fees_transaction rows to remove: " . $before['fees_transaction'] . "\n";
    echo "disbursed_transaction rows to remove: " . $before['disbursed_transaction'] . "\n";

    if (!$execute) {
        echo "Dry run only. Re-run with --execute to delete all operational data.\n";
        exit(0);
    }

    $conn->begin_transaction();

    if (table_exists($conn, 'disbursed_transaction')) {
        $conn->query("DELETE FROM disbursed_transaction");
    }

    if (table_exists($conn, 'fees_transaction')) {
        $conn->query("DELETE FROM fees_transaction");
    }

    if (table_exists($conn, 'student')) {
        $conn->query("DELETE FROM student");
    }

    $conn->commit();

    $after = array();
    foreach ($targets as $t) {
        $after[$t] = count_rows($conn, $t);
    }

    echo "Cleanup executed successfully.\n";
    echo "student remaining: " . $after['student'] . "\n";
    echo "fees_transaction remaining: " . $after['fees_transaction'] . "\n";
    echo "disbursed_transaction remaining: " . $after['disbursed_transaction'] . "\n";
    echo "Note: grade and user tables were kept intact.\n";
} catch (Throwable $e) {
    try {
        $conn->rollback();
    } catch (Throwable $ignored) {
    }
    fwrite(STDERR, "Cleanup failed: " . $e->getMessage() . "\n");
    exit(1);
}
