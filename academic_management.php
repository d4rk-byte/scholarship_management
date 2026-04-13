<?php $page='academic_mgmt';
include("php/dbconnect.php");
include("php/checklogin.php");

function ensure_program_table_for_academic_mgmt($conn)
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

$ayCount = 0;
$yearLevelCount = 0;
$programCount = 0;
$errorMsg = '';

if (!ensure_program_table_for_academic_mgmt($conn)) {
    $errorMsg = 'Unable to prepare Program table. Please check DB permissions.';
}

if (table_exists($conn, 'academic_year')) {
    $res = $conn->query("SELECT COUNT(*) AS total FROM academic_year WHERE delete_status='0'");
    if ($res) {
        $row = $res->fetch_assoc();
        $ayCount = intval($row['total']);
        $res->free();
    }
}

if (table_exists($conn, 'grade')) {
    $res = $conn->query("SELECT COUNT(*) AS total FROM grade WHERE delete_status='0'");
    if ($res) {
        $row = $res->fetch_assoc();
        $yearLevelCount = intval($row['total']);
        $res->free();
    }
}

$res = $conn->query("SELECT COUNT(*) AS total FROM academic_program WHERE delete_status='0'");
if ($res) {
    $row = $res->fetch_assoc();
    $programCount = intval($row['total']);
    $res->free();
}
?>
<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Scholarship Management System</title>

    <link href="css/bootstrap.css" rel="stylesheet" />
    <link href="css/font-awesome.css" rel="stylesheet" />
    <link href="css/basic.css" rel="stylesheet" />
    <link href="css/custom.css" rel="stylesheet" />
    <link href='http://fonts.googleapis.com/css?family=Open+Sans' rel='stylesheet' type='text/css' />
</head>
<?php include("php/header.php"); ?>
<div id="page-wrapper">
    <div id="page-inner">
        <div class="row">
            <div class="col-md-12">
                <h1 class="page-head-line">Academic Management</h1>
            </div>
        </div>

        <?php if ($errorMsg !== '') { ?>
            <div class="alert alert-danger"><?php echo e($errorMsg); ?></div>
        <?php } ?>

        <div class="row">
            <div class="col-md-4 col-sm-6">
                <div class="panel panel-primary">
                    <div class="panel-heading">Academic Years (AY)</div>
                    <div class="panel-body">
                        <h3 style="margin-top:0;"><?php echo intval($ayCount); ?></h3>
                        <p>Manage all active academic year options.</p>
                        <a href="academic_year.php" class="btn btn-primary btn-sm" style="border-radius:0%">Open AY Management</a>
                    </div>
                </div>
            </div>

            <div class="col-md-4 col-sm-6">
                <div class="panel panel-success">
                    <div class="panel-heading">Year Levels</div>
                    <div class="panel-body">
                        <h3 style="margin-top:0;"><?php echo intval($yearLevelCount); ?></h3>
                        <p>Manage year levels used in student and billing flows.</p>
                        <a href="grade.php" class="btn btn-success btn-sm" style="border-radius:0%">Open Year Level Management</a>
                    </div>
                </div>
            </div>

            <div class="col-md-4 col-sm-6">
                <div class="panel panel-info">
                    <div class="panel-heading">Programs</div>
                    <div class="panel-body">
                        <h3 style="margin-top:0;"><?php echo intval($programCount); ?></h3>
                        <p>Manage scholarship programs used across records.</p>
                        <a href="program.php" class="btn btn-info btn-sm" style="border-radius:0%">Open Program Management</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="js/jquery-1.10.2.js"></script>
<script src="js/bootstrap.js"></script>
<script src="js/jquery.metisMenu.js"></script>
<script src="js/custom1.js"></script>
</body>
</html>
