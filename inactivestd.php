<?php $page='inact';
include("php/dbconnect.php");
include("php/checklogin.php");
$errormsg = '';
$action = "add";

$id="";
$emailid='';
$sname='';
$joindate = '';
$remark='';
$contact='';
$balance = 0;
$fees='';
$about = '';
$grade='';




if(isset($_POST['row_action']) && $_POST['row_action']=="delete"){
if(csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '') && isset($_POST['id']) && ctype_digit($_POST['id'])) {
    $deleteId = intval($_POST['id']);
    $stmtDelete = $conn->prepare("DELETE FROM student WHERE id = ?");
    $stmtDelete->bind_param("i", $deleteId);
    $stmtDelete->execute();
    $stmtDelete->close();
}
header("location: student.php?act=3");

}

if(isset($_POST['row_action']) && $_POST['row_action']=="approve"){
    if(csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '') && isset($_POST['id']) && ctype_digit($_POST['id'])) {
        $approveId = intval($_POST['id']);
        $stmtApprove = $conn->prepare("UPDATE student SET delete_status = '0' WHERE id = ?");
        $stmtApprove->bind_param("i", $approveId);
        $stmtApprove->execute();
        $stmtApprove->close();
    }
    header("location: inactivestd.php?act=2");
    
    }



if(isset($_REQUEST['act']) && @$_REQUEST['act']=="1")
{
$errormsg = "<div class='alert alert-success'> <a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a>Student record has been added!</div>";
}else if(isset($_REQUEST['act']) && @$_REQUEST['act']=="2")
{
$errormsg = "<div class='alert alert-success'><a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a>Student record has been updated!</div>";
}
else if(isset($_REQUEST['act']) && @$_REQUEST['act']=="3")
{
$errormsg = "<div class='alert alert-success'><a href='#' class='close' data-dismiss='alert' aria-label='close'>&times;</a>Student has been deleted!</div>";
}

?>

<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Scholarship Management System</title>

    <!-- BOOTSTRAP STYLES-->
    <link href="css/bootstrap.css" rel="stylesheet" />
    <!-- FONTAWESOME STYLES-->
    <link href="css/font-awesome.css" rel="stylesheet" />
       <!--CUSTOM BASIC STYLES-->
    <link href="css/basic.css" rel="stylesheet" />
    <!--CUSTOM MAIN STYLES-->
    <link href="css/custom.css" rel="stylesheet" />
    <!-- GOOGLE FONTS-->
    <link href='http://fonts.googleapis.com/css?family=Open+Sans' rel='stylesheet' type='text/css' />
	
	<link href="css/ui.css" rel="stylesheet" />
	<link href="css/datepicker.css" rel="stylesheet" />	
	
    <script src="js/jquery-1.10.2.js"></script>
	
    <script type='text/javascript' src='js/jquery/jquery-ui-1.10.1.custom.min.js'></script>
   
	
</head>
<?php
include("php/header.php");
?>
        <div id="page-wrapper">
            <div id="page-inner">
                <div class="row">
                    <div class="col-md-12">
                        <h1 class="page-head-line">In-Active Students</h1>
                     
                    <?php

                    echo $errormsg;
                    ?>
                    </div>
                </div>
				
				
				
        <?php 
		 if(isset($_GET['action']) && @$_GET['action']=="add" || @$_GET['action']=="edit")
		 {
		?>
		
			<script type="text/javascript" src="js/validation/jquery.validate.min.js"></script>
                
	   
		<?php
		    }else{
		?>
		
		 <link href="css/datatable/datatable.css" rel="stylesheet" />
         <style>
         .inact-action-wrap {
            display: flex;
            gap: 4px;
            align-items: center;
            justify-content: center;
         }

         .inact-action-form {
            margin: 0;
         }

         .inact-action-btn {
            background: transparent;
            border: 0;
            box-shadow: none;
            width: 24px;
            height: 24px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
         }

         .inact-action-btn:hover,
         .inact-action-btn:focus {
            background: transparent;
            border: 0;
            box-shadow: none;
            opacity: 0.85;
         }

         .inact-action-btn i,
         .inact-action-btn .glyphicon {
            font-size: 18px;
            line-height: 1;
         }

         .inact-action-btn.approve-icon {
            color: #3c9a5f;
         }

         .inact-action-btn.delete-icon {
            color: #d9534f;
         }
         </style>
		 
 
		<div class="panel panel-default">
                        <div class="panel-heading">
                            Manage Student  
                        </div>
                        <div class="panel-body">
                            <div class="table-sorting table-responsive">
                                <table class="table table-striped table-bordered table-hover" id="tSortable22">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Name | Contact</th>
                                            <th>Year Level</th>
                                            <th>Joined On</th>
                                            <th>Fees</th>
											<th>Balance</th>
											<th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
									<?php
									$sql = "select * from student where delete_status='1'";
									$q = $conn->query($sql);
									$i=1;
									while($r = $q->fetch_assoc())
									{
                                    $escapedName = e($r['sname']);
                                    $escapedContact = e($r['contact']);
                                    $escapedGrade = e(isset($r['year_level']) && $r['year_level'] !== '' ? $r['year_level'] : $r['grade']);
									$safeFees = e($r['fees']);
									$safeBalance = e($r['balance']);
									$safeId = intval($r['id']);
									
									echo '<tr '.(($r['balance']>0)?'class="primary"':'').'>
                                            <td>'.$i.'</td>
                                                <td>'.$escapedName.'<br/>'.$escapedContact.'</td>
                                                <td>'.$escapedGrade.'</td>
                                            <td>'.date("d M y", strtotime($r['joindate'])).'</td>
	                                            <td>'.$safeFees.'</td>
											<td>'.$safeBalance.'</td>
											<td>
                                            <div class="inact-action-wrap">
                                            <form method="post" action="inactivestd.php" class="inact-action-form">
                                            <input type="hidden" name="row_action" value="approve" />
                                            <input type="hidden" name="id" value="'.$safeId.'" />
                                            <input type="hidden" name="csrf_token" value="'.e(csrf_token()).'" />
                                            <button type="submit" class="inact-action-btn approve-icon" title="Set active"><span class="glyphicon glyphicon-ok-circle"></span></button>
                                            </form>
                                            <form method="post" action="inactivestd.php" class="inact-action-form">
                                            <input type="hidden" name="row_action" value="delete" />
                                            <input type="hidden" name="id" value="'.$safeId.'" />
                                            <input type="hidden" name="csrf_token" value="'.e(csrf_token()).'" />
                                            <button onclick="return confirm(\'Are you sure you want to delete this record permanently?\');" type="submit" class="inact-action-btn delete-icon" title="Delete permanently"><span class="glyphicon glyphicon-trash"></span></button>
                                            </form>
                                            </div>
                                            </td>
											
                                        </tr>';
										$i++;
									}
									?>
    
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                     
	<script src="js/dataTable/jquery.dataTables.min.js"></script>
    
     <script>
         $(document).ready(function () {
             $('#tSortable22').dataTable({
                "bPaginate": true,
                "bLengthChange": true,
                "bFilter": true,
                "bInfo": false,
                "bAutoWidth": true });
                
                    });
        </script>
		
		<?php
		}
		?>
				
				
            
            </div>
            <!-- /. PAGE INNER  -->
        </div>
        <!-- /. PAGE WRAPPER  -->
    </div>
    <!-- /. WRAPPER  -->

    
   
  
    <!-- BOOTSTRAP SCRIPTS -->
    <script src="js/bootstrap.js"></script>
    <!-- METISMENU SCRIPTS -->
    <script src="js/jquery.metisMenu.js"></script>
       <!-- CUSTOM SCRIPTS -->
    <script src="js/custom1.js"></script>

    
</body>
</html>
