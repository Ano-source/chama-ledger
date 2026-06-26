<?php
// auth_check.php
// Include this at the VERY TOP of every page that should require login
// (members.php, record_contribution.php, dashboard.php)

session_start();

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: login.php");
    exit();
}
?>