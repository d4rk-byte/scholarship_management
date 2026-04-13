<?php
include(__DIR__ . '/../php/dbconnect.php');

$seedTag = 'SEED_SAMPLE_20260322';
$program = 'TDP-TES';
$semester = '1st Sem 2026';
$billingDate = '2026-03-10';
$disbursedDate = '2026-03-20';

function ensure_seed_schema($conn)
{
    db_add_column_if_missing($conn, 'student', 'tdp_tes_award_no', "VARCHAR(50) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'student', 'student_id_no', "VARCHAR(50) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'student', 'last_name', "VARCHAR(100) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'student', 'given_name', "VARCHAR(100) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'student', 'middle_initial', "VARCHAR(10) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'student', 'degree_program', "VARCHAR(150) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'student', 'pwd_no', "VARCHAR(50) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'student', 'ip_no', "VARCHAR(50) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'student', 'fb_link', "VARCHAR(255) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'student', 'scholarship_program', "VARCHAR(150) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'student', 'scholarship_semester', "VARCHAR(60) NOT NULL DEFAULT ''");

    db_add_column_if_missing($conn, 'fees_transaction', 'record_type', "VARCHAR(20) NOT NULL DEFAULT 'billing'");
    db_add_column_if_missing($conn, 'fees_transaction', 'program', "VARCHAR(150) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'semester', "VARCHAR(60) NOT NULL DEFAULT ''");
    db_add_column_if_missing($conn, 'fees_transaction', 'signed_billing_doc', "VARCHAR(255) NOT NULL DEFAULT ''");

    $conn->query("CREATE TABLE IF NOT EXISTS disbursed_transaction (
        id INT(11) NOT NULL AUTO_INCREMENT,
        stdid INT(11) NOT NULL,
        program VARCHAR(150) NOT NULL,
        semester VARCHAR(60) NOT NULL,
        disbursed_date DATE NOT NULL,
        disbursed_amount DECIMAL(12,2) NOT NULL,
        ada_no VARCHAR(100) DEFAULT '',
        or_no VARCHAR(100) DEFAULT '',
        or_date DATE DEFAULT NULL,
        attachment_note VARCHAR(255) DEFAULT '',
        attachment_file VARCHAR(255) DEFAULT '',
        remarks VARCHAR(255) DEFAULT '',
        created_by INT(11) DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_stdid (stdid),
        KEY idx_disbursed_date (disbursed_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    db_add_column_if_missing($conn, 'disbursed_transaction', 'attachment_file', "VARCHAR(255) DEFAULT ''");
}

function get_active_year_level($conn)
{
    $r = $conn->query("SELECT COALESCE(NULLIF(year_level, ''), grade) AS year_level FROM grade WHERE delete_status='0' ORDER BY id ASC LIMIT 1");
    if ($r && $r->num_rows > 0) {
        $row = $r->fetch_assoc();
        return strval($row['year_level']);
    }

    $conn->query("INSERT INTO grade(year_level, grade, detail, delete_status) VALUES ('1st Year', '', 'Auto seed year level', '0')");
    return '1st Year';
}

function upsert_student($conn, $yearLevel, $s)
{
    $select = $conn->prepare("SELECT id FROM student WHERE student_id_no = ? LIMIT 1");
    $select->bind_param('s', $s['student_id_no']);
    $select->execute();
    $res = $select->get_result();
    $found = $res->fetch_assoc();
    $select->close();

    $sname = $s['last_name'] . ', ' . $s['given_name'];

    if ($found) {
        $id = intval($found['id']);
        $update = $conn->prepare("UPDATE student
            SET tdp_tes_award_no=?, last_name=?, given_name=?, middle_initial=?, degree_program=?,
                scholarship_program=?, scholarship_semester=?, sname=?, joindate=?, contact=?,
                about=?, emailid=?, year_level=?, fees=?, delete_status='0'
            WHERE id=?");
        $update->bind_param(
            'sssssssssssssdi',
            $s['tdp_tes_award_no'],
            $s['last_name'],
            $s['given_name'],
            $s['middle_initial'],
            $s['degree_program'],
            $s['scholarship_program'],
            $s['scholarship_semester'],
            $sname,
            $s['joindate'],
            $s['contact'],
            $s['about'],
            $s['emailid'],
            $yearLevel,
            $s['fees'],
            $id
        );
        $update->execute();
        $update->close();
        return $id;
    }

    $insert = $conn->prepare("INSERT INTO student(
        tdp_tes_award_no, student_id_no, last_name, given_name, middle_initial, degree_program,
        scholarship_program, scholarship_semester, pwd_no, ip_no, fb_link,
        emailid, sname, joindate, about, contact, fees, year_level, grade, balance, delete_status
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, '', '', '', ?, ?, ?, ?, ?, ?, ?, '', ?, '0')");

    $balance = $s['fees'];
    $insert->bind_param(
        'sssssssssssssdsd',
        $s['tdp_tes_award_no'],
        $s['student_id_no'],
        $s['last_name'],
        $s['given_name'],
        $s['middle_initial'],
        $s['degree_program'],
        $s['scholarship_program'],
        $s['scholarship_semester'],
        $s['emailid'],
        $sname,
        $s['joindate'],
        $s['about'],
        $s['contact'],
        $s['fees'],
        $yearLevel,
        $balance
    );

    $insert->execute();
    $newId = $conn->insert_id;
    $insert->close();
    return $newId;
}

function recalc_balance($conn, $sid)
{
    $sumStmt = $conn->prepare("SELECT s.fees, COALESCE(SUM(ft.paid), 0) AS total_paid
        FROM student s
        LEFT JOIN fees_transaction ft
            ON ft.stdid = s.id
            AND COALESCE(ft.record_type, 'billing') = 'billing'
        WHERE s.id = ?
        GROUP BY s.fees");
    $sumStmt->bind_param('i', $sid);
    $sumStmt->execute();
    $sum = $sumStmt->get_result()->fetch_assoc();
    $sumStmt->close();

    $fees = isset($sum['fees']) ? floatval($sum['fees']) : 0;
    $paid = isset($sum['total_paid']) ? floatval($sum['total_paid']) : 0;
    $balance = max(0, $fees - $paid);

    $u = $conn->prepare("UPDATE student SET balance = ? WHERE id = ?");
    $u->bind_param('di', $balance, $sid);
    $u->execute();
    $u->close();
}

try {
    ensure_seed_schema($conn);
    $yearLevel = get_active_year_level($conn);

    $students = array(
        array(
            'tdp_tes_award_no' => 'AWD-2026-001',
            'student_id_no' => 'SCH-2026-001',
            'last_name' => 'Santos',
            'given_name' => 'Maria',
            'middle_initial' => 'L',
            'degree_program' => 'BSIT',
            'scholarship_program' => $program,
            'scholarship_semester' => $semester,
            'joindate' => '2026-02-01',
            'contact' => '09170000001',
            'about' => 'Sample seeded student',
            'emailid' => 'maria.santos@example.com',
            'fees' => 10000
        ),
        array(
            'tdp_tes_award_no' => 'AWD-2026-002',
            'student_id_no' => 'SCH-2026-002',
            'last_name' => 'Reyes',
            'given_name' => 'John',
            'middle_initial' => 'P',
            'degree_program' => 'BSCS',
            'scholarship_program' => $program,
            'scholarship_semester' => $semester,
            'joindate' => '2026-02-01',
            'contact' => '09170000002',
            'about' => 'Sample seeded student',
            'emailid' => 'john.reyes@example.com',
            'fees' => 12000
        ),
        array(
            'tdp_tes_award_no' => 'AWD-2026-003',
            'student_id_no' => 'SCH-2026-003',
            'last_name' => 'Cruz',
            'given_name' => 'Ana',
            'middle_initial' => 'D',
            'degree_program' => 'BSED',
            'scholarship_program' => $program,
            'scholarship_semester' => $semester,
            'joindate' => '2026-02-01',
            'contact' => '09170000003',
            'about' => 'Sample seeded student',
            'emailid' => 'ana.cruz@example.com',
            'fees' => 9000
        )
    );

    $conn->begin_transaction();

    $studentIds = array();
    foreach ($students as $s) {
        $studentIds[] = upsert_student($conn, $yearLevel, $s);
    }

    $seedLike = '%' . $seedTag . '%';

    $delFees = $conn->prepare("DELETE FROM fees_transaction WHERE transcation_remark LIKE ?");
    $delFees->bind_param('s', $seedLike);
    $delFees->execute();
    $delFees->close();

    $delDisb = $conn->prepare("DELETE FROM disbursed_transaction WHERE remarks LIKE ?");
    $delDisb->bind_param('s', $seedLike);
    $delDisb->execute();
    $delDisb->close();

    $billingRows = array(
        array($studentIds[0], 3500.00),
        array($studentIds[1], 4500.00),
        array($studentIds[2], 3000.00)
    );

    $insBilling = $conn->prepare("INSERT INTO fees_transaction(stdid, submitdate, transcation_remark, paid, record_type, program, semester, signed_billing_doc)
        VALUES (?, ?, ?, ?, 'billing', ?, ?, '')");

    foreach ($billingRows as $row) {
        $sid = intval($row[0]);
        $amt = floatval($row[1]);
        $remark = $seedTag . ' | Billing claim';
        $insBilling->bind_param('issdss', $sid, $billingDate, $remark, $amt, $program, $semester);
        $insBilling->execute();
        recalc_balance($conn, $sid);
    }
    $insBilling->close();

    $disbRows = array(
        array($studentIds[0], 3200.00, 'ADA-26001', 'OR-26001'),
        array($studentIds[1], 4500.00, 'ADA-26002', 'OR-26002'),
        array($studentIds[2], 2500.00, 'ADA-26003', 'OR-26003')
    );

    $insDisb = $conn->prepare("INSERT INTO disbursed_transaction(stdid, program, semester, disbursed_date, disbursed_amount, ada_no, or_no, or_date, attachment_note, attachment_file, remarks, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, '', '', ?, 0)");

    foreach ($disbRows as $row) {
        $sid = intval($row[0]);
        $amt = floatval($row[1]);
        $ada = $row[2];
        $orNo = $row[3];
        $remark = $seedTag . ' | Disbursed';
        $insDisb->bind_param('isssdssss', $sid, $program, $semester, $disbursedDate, $amt, $ada, $orNo, $disbursedDate, $remark);
        $insDisb->execute();
    }
    $insDisb->close();

    $conn->commit();

    echo "Seed completed successfully.\n";
    echo "Program: {$program}\n";
    echo "Semester: {$semester}\n";
    echo "Students seeded: " . count($studentIds) . "\n";
    echo "Billing rows inserted: " . count($billingRows) . "\n";
    echo "Disbursed rows inserted: " . count($disbRows) . "\n";
    echo "Tag: {$seedTag}\n";
} catch (Throwable $e) {
    if ($conn->errno === 0) {
        try {
            $conn->rollback();
        } catch (Throwable $ignored) {
        }
    }
    fwrite(STDERR, "Seed failed: " . $e->getMessage() . "\n");
    exit(1);
}
