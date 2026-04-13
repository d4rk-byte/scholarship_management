<?php $page='dashboard';
include("php/dbconnect.php");
include("php/checklogin.php");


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

        <style>
            .dashboard-hero {
                margin-bottom: 22px;
                padding: 14px 16px;
                border-left: 4px solid #28a745;
                background: linear-gradient(135deg, #f9fcff 0%, #eef6ff 100%);
                border-radius: 8px;
            }

            .dashboard-hero p {
                margin: 6px 0 0;
                color: #4f5b66;
            }

            .dashboard-card {
                position: relative;
                text-align: left;
                padding: 18px;
                border-radius: 10px;
                margin-bottom: 20px;
                min-height: 160px;
                box-shadow: 0 8px 18px rgba(0, 0, 0, 0.08);
                transition: transform 0.18s ease, box-shadow 0.18s ease;
            }

            .dashboard-card:hover {
                transform: translateY(-2px);
                box-shadow: 0 12px 24px rgba(0, 0, 0, 0.14);
            }

            .dashboard-card a,
            .dashboard-card a:hover,
            .dashboard-card a:focus {
                color: #fff;
                text-decoration: none;
                display: block;
            }

            .dashboard-icon {
                font-size: 36px;
                margin-bottom: 8px;
                display: inline-block;
            }

            .dashboard-label {
                text-transform: uppercase;
                font-size: 12px;
                letter-spacing: 0.08em;
                opacity: 0.85;
                margin-bottom: 4px;
            }

            .dashboard-value {
                font-size: 26px;
                font-weight: 700;
                line-height: 1.2;
                margin: 0;
            }

            .dashboard-caption {
                margin-top: 6px;
                font-size: 15px;
                opacity: 0.95;
            }
        </style>


</head>
<?php
include("php/header.php");
?>
        <div id="page-wrapper">
            <div id="page-inner">
                <div class="row">
                    <div class="col-md-12">
                        <h1 class="page-head-line">Dashboard</h1>
                        <div class="dashboard-hero">
                            <strong>Scholarship Operations Overview</strong>
                            <p>Use these quick cards to monitor students, payouts, year levels, and report access in one place.</p>
                        </div>
                        

                    </div>
                </div>
                <!-- /. ROW  -->
                <div class="row">
				
				  <div class="col-md-4">
                        <div class="main-box mb-purple dashboard-card">
                            <a href="student.php">
                                <i class="fa fa-users dashboard-icon"></i>
                                <div class="dashboard-label">Total Students</div>
                                <h4 class="dashboard-value"><?php include 'counter/stucount.php'?></h4>
                                <h5 class="dashboard-caption">Manage Students</h5>
                            </a>
                        </div>
                    </div>
				
				
                   
					
                    <div class="col-md-4">
                        <div class="main-box mb-green dashboard-card">
                            <a href="fees.php">
                                <i class="fa fa-money dashboard-icon"></i>
                                <div class="dashboard-label">Total Payout</div>
                                <h4 class="dashboard-value"><?php include 'counter/totalearncount.php'?></h4>
                                <h5 class="dashboard-caption">Total Amount</h5>
                            </a>
                        </div>
                    </div>
					
					
					 <div class="col-md-4">
                        <div class="main-box mb-secondary dashboard-card">
                            <a href="report.php">
                                <i class="fa fa-th-large dashboard-icon"></i>
                                <div class="dashboard-label">Available Year Levels</div>
                                <h4 class="dashboard-value"><?php include 'counter/totalgrade.php'?></h4>
                                <h5 class="dashboard-caption">Year Levels</h5>
                            </a>
                        </div>
                    </div>
                  

                </div>

                <div class="row">
                    <div class="col-md-4">
                        <div class="main-box mb-dull dashboard-card">
                            <a>
                                <i class="fa fa-toggle-on dashboard-icon"></i>
                                <div class="dashboard-label">Active Students</div>
                                <h4 class="dashboard-value"><?php include 'counter/activecount.php'?></h4>
                                <h5 class="dashboard-caption">Current Active Scholars</h5>
                            </a>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="main-box mb-maroon dashboard-card">
                            <a href="report.php">
                                <i class="fa fa-file-pdf-o dashboard-icon"></i>
                                <div class="dashboard-label">Reports</div>
                                <h4 class="dashboard-value">Open</h4>
                                <h5 class="dashboard-caption">View Reports</h5>
                            </a>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="main-box mb-yell dashboard-card">
                            <a href="inactivestd.php">
                                <i class="fa fa-toggle-off dashboard-icon"></i>
                                <div class="dashboard-label">Inactive Students</div>
                                <h4 class="dashboard-value"><?php include 'counter/inactivecount.php'?></h4>
                                <h5 class="dashboard-caption">Review Inactive Scholars</h5>
                            </a>
                        </div>
                    </div>
                </div>

                
                <!-- /. ROW  -->

            
            </div>
            <!-- /. PAGE INNER  -->
        </div>
        <!-- /. PAGE WRAPPER  -->
    </div>
    <!-- /. WRAPPER  -->

    
   
   <script src="js/jquery-1.10.2.js"></script>	
    <!-- BOOTSTRAP SCRIPTS -->
    <script src="js/bootstrap.js"></script>
    <!-- METISMENU SCRIPTS -->
    <script src="js/jquery.metisMenu.js"></script>
       <!-- CUSTOM SCRIPTS -->
    <script src="js/custom1.js"></script>
    


</body>
</html>
