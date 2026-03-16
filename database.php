<?php
/**
 * Database Configuration
 * RHU Inabanga Patient Queuing System
 * Location: config/database.php
 */

// Database credentials
$DB_HOST = "localhost";
$DB_USER = "root";
$DB_PASS = "";
$DB_NAME = "opdsystem";

/**
 * MySQLi Connection (REQUIRED for login.php)
 */
// Suppress warnings and handle errors gracefully
mysqli_report(MYSQLI_REPORT_OFF);
$conn = @mysqli_connect($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);

if (!$conn) {
    // User-friendly error message
    $error_msg = mysqli_connect_error();
    $error_no = mysqli_connect_errno();
    
    // Display helpful message based on error
    if ($error_no == 2002 || $error_no == 2003) {
        die("
        <html>
        <head>
            <title>Database Connection Error</title>
            <style>
                body {
                    font-family: 'Inter', sans-serif;
                    display: flex;
                    justify-content: center;
                    align-items: center;
                    min-height: 100vh;
                    margin: 0;
                    background: linear-gradient(135deg, #E0F2FE 0%, #DBEAFE 50%, #E0E7FF 100%);
                }
                .error-container {
                    background: white;
                    padding: 3rem;
                    border-radius: 16px;
                    box-shadow: 0 10px 40px rgba(0,0,0,0.1);
                    max-width: 500px;
                    text-align: center;
                }
                h1 { 
                    color: #EF4444; 
                    margin-bottom: 1rem;
                    font-size: 1.75rem;
                }
                p { 
                    color: #475569; 
                    line-height: 1.6;
                    margin-bottom: 1.5rem;
                }
                .steps {
                    text-align: left;
                    background: #F8FAFC;
                    padding: 1.5rem;
                    border-radius: 8px;
                    margin: 1.5rem 0;
                }
                .steps ol {
                    margin: 0;
                    padding-left: 1.5rem;
                }
                .steps li {
                    margin: 0.75rem 0;
                    color: #0F172A;
                }
                .icon {
                    font-size: 3rem;
                    color: #EF4444;
                    margin-bottom: 1rem;
                }
                .retry-btn {
                    display: inline-block;
                    padding: 0.875rem 2rem;
                    background: linear-gradient(135deg, #0EA5E9, #3B82F6);
                    color: white;
                    text-decoration: none;
                    border-radius: 8px;
                    font-weight: 700;
                    margin-top: 1rem;
                }
                .retry-btn:hover {
                    background: linear-gradient(135deg, #0284C7, #2563EB);
                }
            </style>
        </head>
        <body>
            <div class='error-container'>
                <div class='icon'>⚠️</div>
                <h1>MySQL Server Not Running</h1>
                <p>Cannot connect to the database. Please start MySQL in XAMPP.</p>
                
                <div class='steps'>
                    <strong>Quick Fix:</strong>
                    <ol>
                        <li>Open <strong>XAMPP Control Panel</strong></li>
                        <li>Click <strong>Start</strong> next to MySQL</li>
                        <li>Wait for MySQL to turn green</li>
                        <li>Refresh this page</li>
                    </ol>
                </div>
                
                <a href='' class='retry-btn' onclick='location.reload(); return false;'>
                    🔄 Retry Connection
                </a>
                
                <p style='margin-top: 1.5rem; font-size: 0.875rem; color: #64748B;'>
                    Error: $error_msg (Error #$error_no)
                </p>
            </div>
        </body>
        </html>
        ");
    } else {
        die("Database connection failed: " . $error_msg);
    }
}

// Set charset to UTF-8
mysqli_set_charset($conn, "utf8mb4");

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
?>