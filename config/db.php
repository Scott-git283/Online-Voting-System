<?php
/*
 * Database Connection using PDO
 * Location: config/db.php
 */

$host = 'localhost';
$db_name = 'voting_system';
$username = 'root';
$password = ''; // Default XAMPP password is empty
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db_name;charset=$charset";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Throw errors
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,     // Return arrays
    PDO::ATTR_EMULATE_PREPARES   => false,                // Prevent SQL Injection
];

try {
    $pdo = new PDO($dsn, $username, $password, $options);
} catch (\PDOException $e) {
    // Log the detailed error for the administrator
    error_log("Database Connection Error: " . $e->getMessage());
    
    // Show a generic, user-friendly error message and stop script execution.
    // This prevents leaking sensitive database details.
    http_response_code(503); // Service Unavailable
    die("<h1>Service Unavailable</h1><p>We are currently experiencing technical difficulties. Please try again later.</p>");
}
?>
