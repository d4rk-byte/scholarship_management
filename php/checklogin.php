<?php

if (!isset($_SESSION['rainbow_uid'])) {
	header("Location: login.php");
	exit;
}


?>