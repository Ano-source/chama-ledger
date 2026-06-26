<?php
session_start();
session_destroy(); // Wipes the session - this is what actually logs you out
header("Location: login.php");
exit();
?>