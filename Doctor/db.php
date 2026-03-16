<?php
/**
 * Doctor DB Include
 * Connects to the shared database.php used by login.php
 *
 * Folder structure assumed:
 *   root/
 *   ├── database.php        ← same folder as login.php
 *   ├── login.php
 *   └── doctor/
 *       ├── dashboard.php
 *       ├── doctor_dashboard.php
 *       └── includes/
 *           └── db.php      ← YOU ARE HERE
 */

// database.php is 2 levels up (root folder)
require_once __DIR__ . '/../database.php';

/**
 * All doctor pages use PDO ($conn).
 * database.php already creates $pdo — map it to $conn.
 * If $pdo isn't available, fall back using the same credentials.
 */
if (isset($pdo) && $pdo instanceof PDO) {
    $conn = $pdo;
} else {
    // $DB_HOST, $DB_USER, $DB_PASS, $DB_NAME are set by database.php
    try {
        $conn = new PDO(
            "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4",
            $DB_USER,
            $DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    } catch (PDOException $e) {
        die("Doctor DB connection failed: " . $e->getMessage());
    }
}