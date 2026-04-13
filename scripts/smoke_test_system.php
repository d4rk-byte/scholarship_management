<?php
include(__DIR__ . '/../php/dbconnect.php');

$program = 'TDP-TES';
$semester = '1st Sem 2026';
$seedTag = 'SEED_SAMPLE_20260322';

function scalar($conn, $sql, $types = '', $params = array())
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
    $res = $stmt->get_result()->fetch_row();
    $stmt->close();

    return $res ? $res[0] : null;
}

try {
    $studentCount = scalar($conn,
        "SELECT COUNT(*) FROM student WHERE scholarship_program = ? AND scholarship_semester = ? AND delete_status='0'",
        'ss',
        array($program, $semester)
    );

    $billingCount = scalar($conn,
        "SELECT COUNT(*) FROM fees_transaction WHERE COALESCE(record_type,'billing')='billing' AND program = ? AND semester = ? AND transcation_remark LIKE ?",
        'sss',
        array($program, $semester, '%' . $seedTag . '%')
    );

    $billingTotal = scalar($conn,
        "SELECT COALESCE(SUM(paid),0) FROM fees_transaction WHERE COALESCE(record_type,'billing')='billing' AND program = ? AND semester = ? AND transcation_remark LIKE ?",
        'sss',
        array($program, $semester, '%' . $seedTag . '%')
    );

    $disbCount = scalar($conn,
        "SELECT COUNT(*) FROM disbursed_transaction WHERE program = ? AND semester = ? AND remarks LIKE ?",
        'sss',
        array($program, $semester, '%' . $seedTag . '%')
    );

    $disbTotal = scalar($conn,
        "SELECT COALESCE(SUM(disbursed_amount),0) FROM disbursed_transaction WHERE program = ? AND semester = ? AND remarks LIKE ?",
        'sss',
        array($program, $semester, '%' . $seedTag . '%')
    );

    echo "Smoke test summary\n";
    echo "Program: {$program}\n";
    echo "Semester: {$semester}\n";
    echo "Student records: {$studentCount}\n";
    echo "Billing rows: {$billingCount}\n";
    echo "Billing total: " . number_format((float)$billingTotal, 2) . "\n";
    echo "Disbursed rows: {$disbCount}\n";
    echo "Disbursed total: " . number_format((float)$disbTotal, 2) . "\n";
    echo "Difference (Billing - Disbursed): " . number_format(((float)$billingTotal - (float)$disbTotal), 2) . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Smoke test failed: " . $e->getMessage() . "\n");
    exit(1);
}
