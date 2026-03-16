<?php
session_start();

// Log the logout action before destroying session
if (isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/database.php';
    $user_id = (int)$_SESSION['user_id'];
    $log_query = "INSERT INTO activity_logs (user_id, action, timestamp) VALUES ('$user_id', 'User logged out', NOW())";
    mysqli_query($conn, $log_query);
}

// Destroy session
session_unset();
session_destroy();

// Redirect to login using relative path from root
header("Location: login.php");
exit();