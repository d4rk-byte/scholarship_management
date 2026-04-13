<?php

include("php/dbconnect.php");
include("php/checklogin.php");

$type = isset($_GET['type']) ? $_GET['type'] : '';
$term = isset($_GET['name_startsWith']) ? trim($_GET['name_startsWith']) : '';
$likeTerm = '%' . $term . '%';

if ($type == 'studentname') {
	$stmt = $conn->prepare("SELECT sname, contact FROM student WHERE balance > 0 AND (sname LIKE ? OR contact LIKE ?)");
	$stmt->bind_param("ss", $likeTerm, $likeTerm);
	$stmt->execute();
	$result = $stmt->get_result();
	$data = array();
	while ($row = $result->fetch_assoc()) {
		array_push($data, $row['sname']);
	}
	$stmt->close();
	echo json_encode($data);
}


if ($type == 'report') {
	$stmt = $conn->prepare("SELECT sname, contact FROM student WHERE sname LIKE ? OR contact LIKE ?");
	$stmt->bind_param("ss", $likeTerm, $likeTerm);
	$stmt->execute();
	$result = $stmt->get_result();
	$data = array();
	while ($row = $result->fetch_assoc()) {
		array_push($data, $row['sname']);
	}
	$stmt->close();
	echo json_encode($data);
}


?>