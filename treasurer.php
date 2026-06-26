<?php
// setup_treasurer.php
// RUN THIS ONCE to create your treasurer login, then DELETE this file.
// It creates a hashed password so the real password is never stored anywhere.

include 'db_connect.php';

$username = "treasurer";        // change if you want a different username
$plain_password = "chama2026";  // CHANGE THIS to your real password before running

$hashed_password = password_hash($plain_password, PASSWORD_DEFAULT);

$stmt = $conn->prepare("INSERT INTO treasurers (username, password_hash) VALUES (?, ?)");
$stmt->bind_param("ss", $username, $hashed_password);

if ($stmt->execute()) {
    echo "Treasurer account created successfully.<br>";
    echo "Username: " . htmlspecialchars($username) . "<br>";
    echo "You can now DELETE this file (setup_treasurer.php) for security.";
} else {
    echo "Error: " . $stmt->error;
}
$stmt->close();
?>