<?php
// db_connect.php
// This file's only job: open a connection to MySQL.
// Every other page will "include" this file to get access to $conn.

$host = "localhost";      // usually "localhost" on shared hosting / XAMPP
$username = "root";       // your MySQL username (XAMPP default is "root")
$password = "";           // your MySQL password (XAMPP default is empty "")
$database = "chama_ledger";

// Create the connection
$conn = new mysqli($host, $username, $password, $database);

// If connection fails, stop everything and show the error
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// If we reach here, $conn is ready to use in any file that includes this one
?>