<?php
require_once __DIR__ . "/../php/dbconnect.php";

    $sql = "SELECT * FROM student WHERE delete_status = '1'";
    $query = $conn->query($sql);
    echo "$query->num_rows";
?>