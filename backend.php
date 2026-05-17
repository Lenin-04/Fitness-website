<?php
// ============================================================
//  FILE: config/database.php
//  PURPOSE: Database connection settings
// ============================================================

define('DB_HOST', 'localhost');       // Your MySQL server (usually localhost)
define('DB_USER', 'root');            // Your MySQL username
define('DB_PASS', '');                // Your MySQL password (empty for XAMPP default)
define('DB_NAME', 'fitpulse_db');     // Database name we will create

// Create a reusable connection function
function getDBConnection() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

    if ($conn->connect_error) {
        http_response_code(500);
        die(json_encode([
            'success' => false,
            'message' => 'Database connection failed: ' . $conn->connect_error
        ]));
    }

    $conn->set_charset('utf8mb4');
    return $conn;
}
?>