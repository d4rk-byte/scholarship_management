<?php
    include("php/dbconnect.php");

    $error = '';
    if(isset($_POST['login']))
    {

    $username =  mysqli_real_escape_string($conn,trim($_POST['username']));
    $password =  $_POST['password'];

    if($username=='' || $password=='')
    {
    $error='All fields are required';
    }

    if($error=='')
    {
    $stmt = $conn->prepare("SELECT id, username, password, name FROM user WHERE username = ? LIMIT 1");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $q = $stmt->get_result();

    if($q->num_rows==1)
    {
    $res = $q->fetch_assoc();
    $storedHash = $res['password'];
    $isLegacyMd5 = (strlen($storedHash) === 32 && ctype_xdigit($storedHash));
    $isValidPassword = password_verify($password, $storedHash) || ($isLegacyMd5 && hash_equals($storedHash, md5($password)));

    if($isValidPassword)
    {
    if($isLegacyMd5)
    {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $updateStmt = $conn->prepare("UPDATE user SET password = ? WHERE id = ?");
        $updateStmt->bind_param("si", $newHash, $res['id']);
        $updateStmt->execute();
        $updateStmt->close();
    }

    session_regenerate_id(true);
    $_SESSION['rainbow_username']=$res['username'];
    $_SESSION['rainbow_uid']=$res['id'];
    $_SESSION['rainbow_name']=$res['name'];
    echo '<script type="text/javascript">window.location="index.php"; </script>';
    }else
    {
    $error = 'Invalid Username or Password';
    }

    }else
    {
    $error = 'Invalid Username or Password';
    }

    $stmt->close();
    }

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
    <!-- GOOGLE FONTS-->
    <link href='http://fonts.googleapis.com/css?family=Open+Sans' rel='stylesheet' type='text/css' />
<style>
    @font-face {
  font-family: Poppins;
  src: url("fonts/Poppins-Regular.ttf");
}

html * {
  font-family: "Poppins", sans-serif;
}
.myhead{
margin-top:0px;
margin-bottom:0px;
text-align:center;
}
</style>

</head>
<body >
    <div class="container">
        
         <div class="row ">
               
                <div class="col-md-4 col-md-offset-4 col-sm-6 col-sm-offset-3 col-xs-10 col-xs-offset-1">
                          
                            <div class="panel-body" style="background-color: #E2E2E2; margin-top:70px; box-shadow: 5px 10px #888888;">
							  <h3 class="myhead">Scholarship Management System</h3>
                                <form role="form" action="login.php" method="post">
                                    <hr />
									<?php
									if($error!='')
									{									
									echo '<h5 class="text-danger text-center">'.$error.'</h5>';
									}
									?>
									
                                   
                                     <div class="form-group input-group">
                                            <span class="input-group-addon"><i class="fa fa-user"  ></i></span>
                                            <input type="text" class="form-control" placeholder="Username " name="username" required />
                                        </div>
                                        
									<div class="form-group input-group">
                                            <span class="input-group-addon"><i class="fa fa-lock"  ></i></span>
                                            <input type="password" class="form-control"  placeholder="Password" name="password" required />
                                        </div>
										
                                   
                                     
                                     <button class="btn btn-success" style="border-radius:0%" type= "submit" name="login">Login</button>
                                   
                                    </form>
                            </div>
                           
                        </div>
                
                
        </div>
    </div>

</body>
</html>
