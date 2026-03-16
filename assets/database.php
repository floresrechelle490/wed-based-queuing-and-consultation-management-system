<?php
/**
 * Database Configuration
 * RHU Inabanga Patient Queuing System
 * Location: assets/database.php
 */

// Database credentials
$DB_HOST = "localhost";
$DB_USER = "root";
$DB_PASS = "";
$DB_NAME = "opdsystem";

/**
 * MySQLi Connection (REQUIRED for login.php)
 */
$conn = mysqli_connect($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);

if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

/**
 * OPTIONAL PDO Connection
 * (Safe to keep for future features)
 */
try {
    $pdo = new PDO(
        "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    // Log only, do not break the system
    error_log("PDO Connection Error: " . $e->getMessage());
}
