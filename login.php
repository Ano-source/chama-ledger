<?php
session_start(); // Starts/resumes a session - this is how PHP remembers you're logged in across pages

require_once 'config.local.php'; // Loads TREASURER_PASSWORD - this file is gitignored, never pushed to GitHub
$correct_password = TREASURER_PASSWORD;

$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $entered_password = $_POST['password'];

    if ($entered_password === $correct_password) {
        $_SESSION['logged_in'] = true; // Store "logged in" flag in the session
        header("Location: dashboard.php"); // Send them straight to the dashboard
        exit();
    } else {
        $error = "Incorrect password. Try again.";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Login - Chama Ledger</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 400px; margin: 100px auto; padding: 0 20px; }
        .login-box { background: #f9f9f9; padding: 24px; border-radius: 8px; }
        input { padding: 8px; width: 100%; box-sizing: border-box; margin-top: 6px; margin-bottom: 16px; }
        button { width: 100%; padding: 10px; background: #2c7a4b; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 16px; }
        .error { color: #b3261e; margin-bottom: 12px; }
        h1 { text-align: center; font-size: 20px; }
    </style>
</head>
<body>

    <div class="login-box">
        <h1>Chama Ledger — Treasurer Login</h1>

        <?php if ($error) { ?>
            <p class="error"><?php echo htmlspecialchars($error); ?></p>
        <?php } ?>

        <form method="POST" action="login.php">
            <label>Password:</label>
            <input type="password" name="password" required autofocus>
            <button type="submit">Log In</button>
        </form>
    </div>

</body>
</html>