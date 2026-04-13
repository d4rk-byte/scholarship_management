<?php $page='program';
include("php/dbconnect.php");
include("php/checklogin.php");

function ensure_program_table($conn)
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

$errormsg = '';
$action = 'add';
$programName = '';
$id = '';

if (!ensure_program_table($conn)) {
    $errormsg = "<div class='alert alert-danger'>Unable to prepare Program table. Please check DB permissions.</div>";
}

// Auto-capture existing program values so legacy records appear in management.
$conn->query("INSERT INTO academic_program(name, delete_status)
              SELECT DISTINCT TRIM(scholarship_program), '0'
              FROM student
              WHERE COALESCE(TRIM(scholarship_program), '') <> ''
              ON DUPLICATE KEY UPDATE name = name");

if (isset($_POST['save'])) {
    if (!csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '')) {
        $errormsg = "<div class='alert alert-danger'>Invalid request token. Please refresh and try again.</div>";
    } else {
        $programName = trim((string)$_POST['program_name']);
        $action = isset($_POST['action']) ? $_POST['action'] : 'add';

        if ($programName === '') {
            $errormsg = "<div class='alert alert-danger'>Program name is required.</div>";
        } else {
            if ($action === 'add') {
                $insertStmt = $conn->prepare("INSERT INTO academic_program(name, delete_status) VALUES (?, '0')");
                if ($insertStmt) {
                    $insertStmt->bind_param('s', $programName);
                    if ($insertStmt->execute()) {
                        $insertStmt->close();
                        echo '<script type="text/javascript">window.location="program.php?act=1";</script>';
                        exit;
                    }
                    $insertStmt->close();
                    $errormsg = "<div class='alert alert-danger'>Program already exists or could not be saved.</div>";
                } else {
                    $errormsg = "<div class='alert alert-danger'>Unable to save program.</div>";
                }
            } elseif ($action === 'update') {
                $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
                $oldName = '';

                $existingStmt = $conn->prepare("SELECT name FROM academic_program WHERE id = ? LIMIT 1");
                if ($existingStmt) {
                    $existingStmt->bind_param('i', $id);
                    $existingStmt->execute();
                    $existingRes = $existingStmt->get_result();
                    $oldRow = $existingRes->fetch_assoc();
                    $oldName = $oldRow ? $oldRow['name'] : '';
                    $existingStmt->close();
                }

                $updateStmt = $conn->prepare("UPDATE academic_program SET name = ? WHERE id = ?");
                if ($updateStmt) {
                    $updateStmt->bind_param('si', $programName, $id);
                    if ($updateStmt->execute()) {
                        $updateStmt->close();

                        if ($oldName !== '' && $oldName !== $programName) {
                            $oldEsc = $conn->real_escape_string($oldName);
                            $newEsc = $conn->real_escape_string($programName);
                            $conn->query("UPDATE student SET scholarship_program = '{$newEsc}' WHERE scholarship_program = '{$oldEsc}'");

                            if (table_exists($conn, 'fees_transaction')) {
                                $conn->query("UPDATE fees_transaction SET program = '{$newEsc}' WHERE program = '{$oldEsc}'");
                            }
                            if (table_exists($conn, 'disbursed_transaction')) {
                                $conn->query("UPDATE disbursed_transaction SET program = '{$newEsc}' WHERE program = '{$oldEsc}'");
                            }
                        }

                        echo '<script type="text/javascript">window.location="program.php?act=2";</script>';
                        exit;
                    }

                    $updateStmt->close();
                    $errormsg = "<div class='alert alert-danger'>Program already exists or could not be updated.</div>";
                } else {
                    $errormsg = "<div class='alert alert-danger'>Unable to update program.</div>";
                }
            }
        }
    }
}

if (isset($_POST['row_action']) && $_POST['row_action'] === 'delete') {
    if (csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '') && isset($_POST['id']) && ctype_digit($_POST['id'])) {
        $deleteId = intval($_POST['id']);
        $stmtDelete = $conn->prepare("UPDATE academic_program SET delete_status = '1' WHERE id = ?");
        if ($stmtDelete) {
            $stmtDelete->bind_param('i', $deleteId);
            $stmtDelete->execute();
            $stmtDelete->close();
        }
    }
    header("location: program.php?act=3");
    exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'edit') {
    $id = (isset($_GET['id']) && ctype_digit($_GET['id'])) ? intval($_GET['id']) : 0;
    $stmtEdit = $conn->prepare("SELECT * FROM academic_program WHERE id = ? LIMIT 1");
    if ($stmtEdit) {
        $stmtEdit->bind_param('i', $id);
        $stmtEdit->execute();
        $sqlEdit = $stmtEdit->get_result();
        if ($sqlEdit->num_rows) {
            $rowsEdit = $sqlEdit->fetch_assoc();
            $programName = isset($rowsEdit['name']) ? $rowsEdit['name'] : '';
            $action = 'update';
        } else {
            $_GET['action'] = '';
        }
        $stmtEdit->close();
    }
}

if (isset($_REQUEST['act']) && @$_REQUEST['act'] === '1') {
    $errormsg = "<div class='alert alert-success'>Program has been added successfully.</div>";
} else if (isset($_REQUEST['act']) && @$_REQUEST['act'] === '2') {
    $errormsg = "<div class='alert alert-success'>Program has been updated successfully.</div>";
} else if (isset($_REQUEST['act']) && @$_REQUEST['act'] === '3') {
    $errormsg = "<div class='alert alert-success'>Program has been deleted successfully.</div>";
}

$programRows = array();
$listResult = $conn->query("SELECT id, name FROM academic_program WHERE delete_status = '0' ORDER BY name ASC");
if ($listResult) {
    while ($row = $listResult->fetch_assoc()) {
        $programRows[] = $row;
    }
    $listResult->free();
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
    <script src="js/jquery-1.10.2.js"></script>
</head>
<?php include("php/header.php"); ?>
<div id="page-wrapper">
    <div id="page-inner">
        <div class="row">
            <div class="col-md-12">
                <h1 class="page-head-line">Programs
                    <?php
                    echo (isset($_GET['action']) && @$_GET['action'] === 'add' || @$_GET['action'] === 'edit') ?
                        ' <a href="program.php" class="btn btn-success btn-sm pull-right" style="border-radius:0%">Go Back </a>' :
                        '<a href="program.php?action=add" class="btn btn-danger btn-sm pull-right" style="border-radius:0%"><i class="glyphicon glyphicon-plus"></i> Add Program </a>';
                    ?>
                </h1>
                <?php echo $errormsg; ?>
            </div>
        </div>

        <?php if (isset($_GET['action']) && (@$_GET['action'] === 'add' || @$_GET['action'] === 'edit')) { ?>
            <script type="text/javascript" src="js/validation/jquery.validate.min.js"></script>
            <div class="row">
                <div class="col-sm-8 col-sm-offset-2">
                    <div class="panel panel-info">
                        <div class="panel-heading">
                            <?php echo ($action === 'add') ? 'Add Program' : 'Edit Program'; ?>
                        </div>
                        <form action="program.php" method="post" id="programForm" class="form-horizontal">
                            <div class="panel-body">
                                <div class="form-group">
                                    <label class="col-sm-3 control-label" for="program_name">Program Name</label>
                                    <div class="col-sm-9">
                                        <input type="text" class="form-control" id="program_name" name="program_name" value="<?php echo e($programName); ?>" />
                                    </div>
                                </div>
                                <div class="form-group">
                                    <div class="col-sm-9 col-sm-offset-3">
                                        <input type="hidden" name="id" value="<?php echo e($id); ?>">
                                        <input type="hidden" name="action" value="<?php echo e($action); ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                                        <button type="submit" name="save" class="btn btn-info" style="border-radius:0%">Save</button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <script type="text/javascript">
            $(document).ready(function () {
                $("#programForm").validate({
                    rules: {
                        program_name: "required"
                    },
                    errorElement: "em",
                    errorPlacement: function (error, element) {
                        error.addClass("help-block");
                        element.parents(".col-sm-9").addClass("has-feedback");
                        error.insertAfter(element);
                    },
                    success: function (label, element) {
                        if (!$(element).next("span")[0]) {
                            $("<span class='glyphicon glyphicon-ok form-control-feedback'></span>").insertAfter($(element));
                        }
                    },
                    highlight: function (element, errorClass, validClass) {
                        $(element).parents(".col-sm-9").addClass("has-error").removeClass("has-success");
                        $(element).next("span").addClass("glyphicon-remove").removeClass("glyphicon-ok");
                    },
                    unhighlight: function (element, errorClass, validClass) {
                        $(element).parents(".col-sm-9").addClass("has-success").removeClass("has-error");
                        $(element).next("span").addClass("glyphicon-ok").removeClass("glyphicon-remove");
                    }
                });
            });
            </script>
        <?php } ?>

        <div class="panel panel-default">
            <div class="panel-heading">Program List</div>
            <div class="panel-body table-responsive">
                <table class="table table-striped table-bordered">
                    <thead>
                        <tr>
                            <th>Program</th>
                            <th style="width:180px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($programRows) === 0) { ?>
                            <tr>
                                <td colspan="2">No programs yet.</td>
                            </tr>
                        <?php } else { ?>
                            <?php foreach ($programRows as $row) { ?>
                                <tr>
                                    <td><?php echo e($row['name']); ?></td>
                                    <td>
                                        <a href="program.php?action=edit&id=<?php echo e($row['id']); ?>" class="btn btn-info btn-xs">Edit</a>
                                        <form action="program.php" method="post" style="display:inline-block; margin-left:6px;">
                                            <input type="hidden" name="row_action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo e($row['id']); ?>">
                                            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                                            <button type="submit" class="btn btn-danger btn-xs" onclick="return confirm('Delete this program?');">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php } ?>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<script src="js/bootstrap.js"></script>
<script src="js/jquery.metisMenu.js"></script>
<script src="js/custom1.js"></script>
</body>
</html>
