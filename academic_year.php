<?php $page='academic_year';
include("php/dbconnect.php");
include("php/checklogin.php");

$errormsg = '';
$action = 'add';
$academicYear = '';
$id = '';

if (isset($_POST['save'])) {
	if (!csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '')) {
		$errormsg = "<div class='alert alert-danger'>Invalid request token. Please refresh and try again.</div>";
	} else {
		$academicYear = trim((string)$_POST['academic_year']);
		if ($academicYear === '') {
			$errormsg = "<div class='alert alert-danger'>Academic year is required.</div>";
		} else {
			if ($_POST['action'] === 'add') {
				$insertStmt = $conn->prepare("INSERT INTO academic_year (label, delete_status) VALUES (?, '0')");
				if ($insertStmt) {
					$insertStmt->bind_param('s', $academicYear);
					$insertStmt->execute();
					$insertStmt->close();

					// Backfill existing rows that do not have academic year yet.
					$escaped = $conn->real_escape_string($academicYear);
					$conn->query("UPDATE student SET scholarship_academic_year = '{$escaped}' WHERE COALESCE(scholarship_academic_year, '') = ''");
					if (table_exists($conn, 'fees_transaction')) {
						$conn->query("UPDATE fees_transaction SET academic_year = '{$escaped}' WHERE COALESCE(academic_year, '') = ''");
					}
					if (table_exists($conn, 'disbursed_transaction')) {
						$conn->query("UPDATE disbursed_transaction SET academic_year = '{$escaped}' WHERE COALESCE(academic_year, '') = ''");
					}

					echo '<script type="text/javascript">window.location="academic_year.php?act=1";</script>';
				} else {
					$errormsg = "<div class='alert alert-danger'>Unable to save academic year.</div>";
				}
			} elseif ($_POST['action'] === 'update') {
				$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
				$existingStmt = $conn->prepare("SELECT label FROM academic_year WHERE id = ? LIMIT 1");
				if ($existingStmt) {
					$existingStmt->bind_param('i', $id);
					$existingStmt->execute();
					$res = $existingStmt->get_result();
					$old = $res->fetch_assoc();
					$existingStmt->close();

					$oldLabel = $old ? $old['label'] : '';
					$updateStmt = $conn->prepare("UPDATE academic_year SET label = ? WHERE id = ?");
					if ($updateStmt) {
						$updateStmt->bind_param('si', $academicYear, $id);
						$updateStmt->execute();
						$updateStmt->close();

						if ($oldLabel !== '' && $oldLabel !== $academicYear) {
							$oldEsc = $conn->real_escape_string($oldLabel);
							$newEsc = $conn->real_escape_string($academicYear);
							$conn->query("UPDATE student SET scholarship_academic_year = '{$newEsc}' WHERE scholarship_academic_year = '{$oldEsc}'");
							if (table_exists($conn, 'fees_transaction')) {
								$conn->query("UPDATE fees_transaction SET academic_year = '{$newEsc}' WHERE academic_year = '{$oldEsc}'");
							}
							if (table_exists($conn, 'disbursed_transaction')) {
								$conn->query("UPDATE disbursed_transaction SET academic_year = '{$newEsc}' WHERE academic_year = '{$oldEsc}'");
							}
						}

						echo '<script type="text/javascript">window.location="academic_year.php?act=2";</script>';
					} else {
						$errormsg = "<div class='alert alert-danger'>Unable to update academic year.</div>";
					}
				}
			}
		}
	}
}

if (isset($_POST['row_action']) && $_POST['row_action'] === 'delete') {
	if (csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '') && isset($_POST['id']) && ctype_digit($_POST['id'])) {
		$deleteId = intval($_POST['id']);
		$stmtDelete = $conn->prepare("UPDATE academic_year SET delete_status = '1' WHERE id = ?");
		if ($stmtDelete) {
			$stmtDelete->bind_param('i', $deleteId);
			$stmtDelete->execute();
			$stmtDelete->close();
		}
	}
	header("location: academic_year.php?act=3");
	exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'edit') {
	$id = (isset($_GET['id']) && ctype_digit($_GET['id'])) ? intval($_GET['id']) : 0;
	$stmtEdit = $conn->prepare("SELECT * FROM academic_year WHERE id = ?");
	if ($stmtEdit) {
		$stmtEdit->bind_param('i', $id);
		$stmtEdit->execute();
		$sqlEdit = $stmtEdit->get_result();
		if ($sqlEdit->num_rows) {
			$rowsEdit = $sqlEdit->fetch_assoc();
			$academicYear = isset($rowsEdit['label']) ? $rowsEdit['label'] : '';
			$action = 'update';
		} else {
			$_GET['action'] = '';
		}
		$stmtEdit->close();
	}
}

if (isset($_REQUEST['act']) && @$_REQUEST['act'] === '1') {
	$errormsg = "<div class='alert alert-success'>Academic year has been added successfully.</div>";
} else if (isset($_REQUEST['act']) && @$_REQUEST['act'] === '2') {
	$errormsg = "<div class='alert alert-success'>Academic year has been updated successfully.</div>";
} else if (isset($_REQUEST['act']) && @$_REQUEST['act'] === '3') {
	$errormsg = "<div class='alert alert-success'>Academic year has been deleted successfully.</div>";
}

$years = array();
$listResult = $conn->query("SELECT id, label FROM academic_year WHERE delete_status = '0' ORDER BY id DESC");
if ($listResult) {
	while ($row = $listResult->fetch_assoc()) {
		$years[] = $row;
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
                <h1 class="page-head-line">Academic Years
                    <?php
                    echo (isset($_GET['action']) && @$_GET['action'] === 'add' || @$_GET['action'] === 'edit') ?
                        ' <a href="academic_year.php" class="btn btn-success btn-sm pull-right" style="border-radius:0%">Go Back </a>' :
                        '<a href="academic_year.php?action=add" class="btn btn-danger btn-sm pull-right" style="border-radius:0%"><i class="glyphicon glyphicon-plus"></i> Add Academic Year </a>';
                    ?>
                </h1>
                <?php echo $errormsg; ?>
            </div>
        </div>

        <?php if (isset($_GET['action']) && (@$_GET['action'] === 'add' || @$_GET['action'] === 'edit')) { ?>
            <script type="text/javascript" src="js/validation/jquery.validate.min.js"></script>
            <div class="row">
                <div class="col-sm-8 col-sm-offset-2">
                    <div class="panel panel-success">
                        <div class="panel-heading">
                            <?php echo ($action === 'add') ? 'Add Academic Year' : 'Edit Academic Year'; ?>
                        </div>
                        <form action="academic_year.php" method="post" id="academicYearForm" class="form-horizontal">
                            <div class="panel-body">
                                <div class="form-group">
                                    <label class="col-sm-3 control-label" for="academic_year">Academic Year</label>
                                    <div class="col-sm-9">
                                        <input type="text" class="form-control" id="academic_year" name="academic_year" value="<?php echo e($academicYear); ?>" />
                                    </div>
                                </div>
                                <div class="form-group">
                                    <div class="col-sm-9 col-sm-offset-3">
                                        <input type="hidden" name="id" value="<?php echo e($id); ?>">
                                        <input type="hidden" name="action" value="<?php echo e($action); ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                                        <button type="submit" name="save" class="btn btn-success" style="border-radius:0%">Save</button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <script type="text/javascript">
            $(document).ready(function () {
                $("#academicYearForm").validate({
                    rules: {
                        academic_year: "required"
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
            <div class="panel-heading">Academic Year List</div>
            <div class="panel-body table-responsive">
                <table class="table table-striped table-bordered">
                    <thead>
                        <tr>
                            <th>Academic Year</th>
                            <th style="width:180px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($years) === 0) { ?>
                            <tr>
                                <td colspan="2">No academic years yet.</td>
                            </tr>
                        <?php } else { ?>
                            <?php foreach ($years as $row) { ?>
                                <tr>
                                    <td><?php echo e($row['label']); ?></td>
                                    <td>
                                        <a href="academic_year.php?action=edit&id=<?php echo e($row['id']); ?>" class="btn btn-info btn-xs">Edit</a>
                                        <form action="academic_year.php" method="post" style="display:inline-block; margin-left:6px;">
                                            <input type="hidden" name="row_action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo e($row['id']); ?>">
                                            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                                            <button type="submit" class="btn btn-danger btn-xs" onclick="return confirm('Delete this academic year?');">Delete</button>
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
