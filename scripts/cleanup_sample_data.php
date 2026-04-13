<?php
include(__DIR__ . '/../php/dbconnect.php');

$seedTag = 'SEED_SAMPLE_20260322';
$studentIdPrefix = 'SCH-2026-00';
$execute = in_array('--execute', $argv, true);

function scalar_cleanup($conn, $sql, $types = '', $params = array())
{
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Prepare failed: ' . $conn->error);
    }

    if ($types !== '') {
        $bind = array($types);
        foreach ($params as $k => $v) {
            $bind[] = &$params[$k];
        }
        call_user_func_array(array($stmt, 'bind_param'), $bind);
    }

    $stmt->execute();
    $row = $stmt->get_result()->fetch_row();
    $stmt->close();

    return $row ? intval($row[0]) : 0;
}

try {
    $seedLike = '%' . $seedTag . '%';
    $studentLike = $studentIdPrefix . '%';

    $billingCount = scalar_cleanup(
        $conn,
        "SELECT COUNT(*) FROM fees_transaction WHERE transcation_remark LIKE ?",
        's',
        array($seedLike)
    );

    $disbursedCount = scalar_cleanup(
        $conn,
        "SELECT COUNT(*) FROM disbursed_transaction WHERE remarks LIKE ?",
        's',
        array($seedLike)
    );

    $studentCount = scalar_cleanup(
        $conn,
        "SELECT COUNT(*) FROM student WHERE student_id_no LIKE ? AND about = 'Sample seeded student'",
        's',
        array($studentLike)
    );

    echo "Cleanup preview\n";
    echo "Seed tag: {$seedTag}\n";
    echo "Billing rows to delete: {$billingCount}\n";
    echo "Disbursed rows to delete: {$disbursedCount}\n";
    echo "Student rows to delete: {$studentCount}\n";

    if (!$execute) {
        echo "Dry run only. Re-run with --execute to delete.\n";
        exit(0);
    }

    $conn->begin_transaction();

    $delFees = $conn->prepare("DELETE FROM fees_transaction WHERE transcation_remark LIKE ?");
    $delFees->bind_param('s', $seedLike);
    $delFees->execute();
    $delFees->close();

    $delDisb = $conn->prepare("DELETE FROM disbursed_transaction WHERE remarks LIKE ?");
    $delDisb->bind_param('s', $seedLike);
    $delDisb->execute();
    $delDisb->close();

    $delStudents = $conn->prepare("DELETE FROM student WHERE student_id_no LIKE ? AND about = 'Sample seeded student'");
    $delStudents->bind_param('s', $studentLike);
    $delStudents->execute();
    $delStudents->close();

    $conn->commit();

    echo "Cleanup executed successfully.\n";
} catch (Throwable $e) {
    try {
        $conn->rollback();
    } catch (Throwable $ignored) {
    }
    fwrite(STDERR, "Cleanup failed: " . $e->getMessage() . "\n");
    exit(1);
}
