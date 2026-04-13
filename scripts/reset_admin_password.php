<?php
// CLI utility to reset or create an admin password using password_hash.
// Usage: php scripts/reset_admin_password.php <username> <new_password>

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must be run from CLI.\n");
    exit(1);
}

if ($argc < 3) {
    fwrite(STDERR, "Usage: php scripts/reset_admin_password.php <username> <new_password>\n");
    exit(1);
}

$username = trim($argv[1]);
$password = $argv[2];

if ($username === '' || $password === '') {
    fwrite(STDERR, "Username and password are required.\n");
    exit(1);
}

if (strlen($password) < 8) {
    fwrite(STDERR, "Password must be at least 8 characters.\n");
    exit(1);
}

require __DIR__ . '/../php/dbconnect.php';

$hash = password_hash($password, PASSWORD_DEFAULT);

$selectStmt = $conn->prepare("SELECT id FROM user WHERE username = ? LIMIT 1");
$selectStmt->bind_param("s", $username);
$selectStmt->execute();
$res = $selectStmt->get_result();

if ($res->num_rows > 0) {
    $row = $res->fetch_assoc();
    $userId = (int)$row['id'];

    $updateStmt = $conn->prepare("UPDATE user SET password = ? WHERE id = ?");
    $updateStmt->bind_param("si", $hash, $userId);
    $updateStmt->execute();
    $updateStmt->close();

    fwrite(STDOUT, "Password updated for existing user: {$username}\n");
} else {
    $defaultName = 'Administrator';
    $defaultEmail = 'admin@example.com';

    $insertStmt = $conn->prepare("INSERT INTO user (username, password, name, emailid, lastlogin) VALUES (?, ?, ?, ?, '0000-00-00 00:00:00')");
    $insertStmt->bind_param("ssss", $username, $hash, $defaultName, $defaultEmail);
    $insertStmt->execute();
    $insertStmt->close();

    fwrite(STDOUT, "New admin user created: {$username}\n");
}

$selectStmt->close();
fwrite(STDOUT, "Done.\n");
