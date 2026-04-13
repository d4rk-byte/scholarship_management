<?php
require_once __DIR__ . "/../php/dbconnect.php";

    $sql = "SELECT SUM( paid) FROM fees_transaction";
        $amountsum = mysqli_query($conn, $sql) or die(mysqli_error($conn));
        $row_amountsum = mysqli_fetch_assoc($amountsum);
        $totalRows_amountsum = mysqli_num_rows($amountsum);
        echo $row_amountsum['SUM( paid)'];
?>