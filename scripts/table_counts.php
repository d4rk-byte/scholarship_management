<?php
include(__DIR__ . '/../php/dbconnect.php');

$q = $conn->query('SHOW TABLES');
if (!$q) {
    fwrite(STDERR, "Unable to list tables: " . $conn->error . PHP_EOL);
    exit(1);
}

$tables = array();
while ($row = $q->fetch_array(MYSQLI_NUM)) {
    $tables[] = $row[0];
}
sort($tables);

foreach ($tables as $table) {
    $safe = str_replace('`', '``', $table);
    $countResult = $conn->query("SELECT COUNT(*) AS c FROM `{$safe}`");
    $count = 0;
    if ($countResult) {
        $countRow = $countResult->fetch_assoc();
        $count = intval($countRow['c']);
    }
    echo $table . ': ' . $count . PHP_EOL;
}
