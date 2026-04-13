<?php $page='grade';
include("php/dbconnect.php");
include("php/checklogin.php");
$errormsg = '';
$action = "add";

$year_level='';
$detail = '';
$id= '';
if(isset($_POST['save']))
{

if(!csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : ''))
{
$errormsg = "<div class='alert alert-danger'>Invalid request token. Please refresh and try again.</div>";
}else
{

$year_level = mysqli_real_escape_string($conn, isset($_POST['year_level']) ? $_POST['year_level'] : (isset($_POST['grade']) ? $_POST['grade'] : ''));
$detail = mysqli_real_escape_string($conn,$_POST['detail']);

 if($_POST['action']=="add")
 {
 
	$sql = $conn->query("INSERT INTO grade (year_level,grade,detail) VALUES ('$year_level','','$detail')") ;
    
    echo '<script type="text/javascript">window.location="grade.php?act=1";</script>';
 
 }else
  if($_POST['action']=="update")
 {
 $id = mysqli_real_escape_string($conn,$_POST['id']);	
	$sql = $conn->query("UPDATE  grade  SET  year_level  = '$year_level', detail  = '$detail'  WHERE  id  = '$id'");
   echo '<script type="text/javascript">window.location="grade.php?act=2";</script>';
 }

}



}




if(isset($_POST['row_action']) && $_POST['row_action']=="delete"){
if(csrf_validate(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '') && isset($_POST['id']) && ctype_digit($_POST['id'])) {
	$deleteId = intval($_POST['id']);
	$stmtDelete = $conn->prepare("UPDATE grade SET delete_status = '1' WHERE id = ?");
	$stmtDelete->bind_param("i", $deleteId);
	$stmtDelete->execute();
	$stmtDelete->close();
}
header("location: grade.php?act=3");

}


$action = "add";
if(isset($_GET['action']) && $_GET['action']=="edit" ){
$id = (isset($_GET['id']) && ctype_digit($_GET['id'])) ? intval($_GET['id']) : 0;

$stmtEdit = $conn->prepare("SELECT * FROM grade WHERE id = ?");
$stmtEdit->bind_param("i", $id);
$stmtEdit->execute();
$sqlEdit = $stmtEdit->get_result();
if($sqlEdit->num_rows)
{
$rowsEdit = $sqlEdit->fetch_assoc();
extract($rowsEdit);
$year_level = isset($rowsEdit['year_level']) && $rowsEdit['year_level'] !== '' ? $rowsEdit['year_level'] : (isset($rowsEdit['grade']) ? $rowsEdit['grade'] : '');
$action = "update";
}else
{
$_GET['action']="";
}

$stmtEdit->close();

}


if(isset($_REQUEST['act']) && @$_REQUEST['act']=="1")
{
$errormsg = "<div class='alert alert-success'> Year level has been added successfully</div>";
}else if(isset($_REQUEST['act']) && @$_REQUEST['act']=="2")
{
$errormsg = "<div class='alert alert-success'> Year level has been updated successfully</div>";
}
else if(isset($_REQUEST['act']) && @$_REQUEST['act']=="3")
{
$errormsg = "<div class='alert alert-success'> Year level has been deleted successfully</div>";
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
	
	 <script src="js/jquery-1.10.2.js"></script>


	
</head>
<?php
include("php/header.php");
?>
        <div id="page-wrapper">
            <div id="page-inner">
                <div class="row">
                    <div class="col-md-12">
                        <h1 class="page-head-line">Year Levels  
						<?php
						echo (isset($_GET['action']) && @$_GET['action']=="add" || @$_GET['action']=="edit")?
						' <a href="grade.php" class="btn btn-success btn-sm pull-right" style="border-radius:0%">Go Back </a>':'<a href="grade.php?action=add" class="btn btn-danger btn-sm pull-right" style="border-radius:0%"><i class="glyphicon glyphicon-plus"></i> Add New Year Level </a>';
						?>
						</h1>
                     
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
                <div class="row">
				
                    <div class="col-sm-8 col-sm-offset-2">
               <div class="panel panel-success">
                        <div class="panel-heading">
						   <?php echo ($action=="add")? "Add Year Level": "Edit Year Level"; ?>
                        </div>
						<form action="grade.php" method="post" id="signupForm1" class="form-horizontal">
                        <div class="panel-body">
						
						
						
						
						<div class="form-group">
								<label class="col-sm-2 control-label" for="Old">Year </label>
								<div class="col-sm-10">
									<input type="text" class="form-control" id="year_level" name="year_level" value="<?php echo e($year_level);?>"  />
								</div>
							</div>
							
							
							
							
							
							<div class="form-group">
								<label class="col-sm-2 control-label" for="Confirm"> Detail</label>
								<div class="col-sm-10">
									    <textarea class="form-control" name="detail" id="detail"><?php echo e($detail);?></textarea >
								</div>
							</div>
						
						<div class="form-group">
								<div class="col-sm-8 col-sm-offset-2">
								<input type="hidden" name="id" value="<?php echo e($id);?>">
								<input type="hidden" name="action" value="<?php echo $action;?>">
								<input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
								
									<button type="submit" name="save" class="btn btn-success" style="border-radius:0%">Save </button>
								</div>
							</div>
                         
                           
                           
                         
                           
                         </div>
							</form>
							
                        </div>
                            </div>
            
			
                </div>
               

			   
			   
		<script type="text/javascript">
		

		$( document ).ready( function () {			
			
			 if($("#signupForm1").length > 0)
         {
			$( "#signupForm1" ).validate( {
				rules: {
					year_level: "required",
					
					
				
					
				},
				messages: {
					year_level: "Please enter year level",
					
					
				},
				errorElement: "em",
				errorPlacement: function ( error, element ) {
					// Add the `help-block` class to the error element
					error.addClass( "help-block" );

					// Add `has-feedback` class to the parent div.form-group
					// in order to add icons to inputs
					element.parents( ".col-sm-10" ).addClass( "has-feedback" );

					if ( element.prop( "type" ) === "checkbox" ) {
						error.insertAfter( element.parent( "label" ) );
					} else {
						error.insertAfter( element );
					}

					// Add the span element, if doesn't exists, and apply the icon classes to it.
					if ( !element.next( "span" )[ 0 ] ) {
						$( "<span class='glyphicon glyphicon-remove form-control-feedback'></span>" ).insertAfter( element );
					}
				},
				success: function ( label, element ) {
					// Add the span element, if doesn't exists, and apply the icon classes to it.
					if ( !$( element ).next( "span" )[ 0 ] ) {
						$( "<span class='glyphicon glyphicon-ok form-control-feedback'></span>" ).insertAfter( $( element ) );
					}
				},
				highlight: function ( element, errorClass, validClass ) {
					$( element ).parents( ".col-sm-10" ).addClass( "has-error" ).removeClass( "has-success" );
					$( element ).next( "span" ).addClass( "glyphicon-remove" ).removeClass( "glyphicon-ok" );
				},
				unhighlight: function ( element, errorClass, validClass ) {
					$( element ).parents( ".col-sm-10" ).addClass( "has-success" ).removeClass( "has-error" );
					$( element ).next( "span" ).addClass( "glyphicon-ok" ).removeClass( "glyphicon-remove" );
				}
			} );
			
			}
			
		} );
	</script>


			   
		<?php
		}else{
		?>
		
		 <link href="css/datatable/datatable.css" rel="stylesheet" />
		 <style>
		 .grade-action-wrap {
			display: flex;
			gap: 4px;
			align-items: center;
			justify-content: center;
		 }

		 .grade-action-form {
			margin: 0;
		 }

		 .grade-action-btn {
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

		 .grade-action-btn:hover,
		 .grade-action-btn:focus {
			background: transparent;
			border: 0;
			box-shadow: none;
			opacity: 0.85;
		 }

		 .grade-action-btn i,
		 .grade-action-btn .glyphicon {
			font-size: 18px;
			line-height: 1;
		 }

		 .grade-action-btn.edit-icon {
			color: #2f95cf;
		 }

		 .grade-action-btn.delete-icon {
			color: #d9534f;
		 }
		 </style>
		 
		
		 
		 
		<div class="panel panel-default">
                        <div class="panel-heading">
							Manage Year Level
                        </div>
                        <div class="panel-body">
                             <div class="table-sorting table-responsive">

                                <table class="table table-striped table-bordered table-hover" id="tSortable22">
                                    <thead>
                                        <tr>
                                            <th>#</th>
	                                            <th>Year Level</th>
                                            <th>Detail</th>
											<th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
									<?php
									$sql = "select * from grade where delete_status='0'";
									$q = $conn->query($sql);
									$i=1;
									while($r = $q->fetch_assoc())
									{
									$escapedGrade = htmlspecialchars((isset($r['year_level']) && $r['year_level'] !== '') ? $r['year_level'] : $r['grade'], ENT_QUOTES, 'UTF-8');
									$escapedDetail = htmlspecialchars($r['detail'], ENT_QUOTES, 'UTF-8');
									echo '<tr>
                                            <td>'.$i.'</td>
	                                            <td>'.$escapedGrade.'</td>
	                                            <td>'.$escapedDetail.'</td>
											<td>
											<div class="grade-action-wrap">
											<a href="grade.php?action=edit&id='.$r['id'].'" class="grade-action-btn edit-icon" title="Edit year level"><i class="fa fa-pencil"></i></a>

										<form method="post" action="grade.php" class="grade-action-form">
										<input type="hidden" name="row_action" value="delete" />
										<input type="hidden" name="id" value="'.intval($r['id']).'" />
										<input type="hidden" name="csrf_token" value="'.e(csrf_token()).'" />
										<button onclick="return confirm(\'Are you sure you want to delete this record\');" type="submit" class="grade-action-btn delete-icon" title="Delete year level"><span class="glyphicon glyphicon-trash"></span></button>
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
    "bLengthChange": false,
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
