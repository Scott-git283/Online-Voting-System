<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

echo "<h3>Database Schema Check & Fix</h3>";

try {
    // Get the current database name to avoid hardcoding
    $dbName = $pdo->query('select database()')->fetchColumn();

    // Check for 'display_order' column in 'candidates' table
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'display_order'
    ");
    $stmt->execute([$dbName]);

    if ($stmt->fetchColumn() == 0) {
        echo "<p>The 'display_order' column is missing from the 'candidates' table. Attempting to add it...</p>";
        $pdo->exec("ALTER TABLE `candidates` ADD `display_order` INT NOT NULL DEFAULT 0 AFTER `party_logo`");
        echo "<p style='color: green;'><strong>Success!</strong> 'display_order' column added.</p>";
    } else {
        echo "<p style='color: green;'>The 'display_order' column already exists. No changes needed.</p>";
    }

    // Check for 'ip_address' column in 'votes' table
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'votes' AND COLUMN_NAME = 'ip_address'
    ");
    $stmt->execute([$dbName]);

    if ($stmt->fetchColumn() == 0) {
        echo "<p>The 'ip_address' column is missing from the 'votes' table. Attempting to add it...</p>";
        $pdo->exec("ALTER TABLE `votes` ADD `ip_address` VARCHAR(45) NULL AFTER `voted_at`");
        echo "<p style='color: green;'><strong>Success!</strong> 'ip_address' column added to 'votes'.</p>";
    }

    // Check for 'ip_address' column in 'audit_logs' table
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'audit_logs' AND COLUMN_NAME = 'ip_address'
    ");
    $stmt->execute([$dbName]);

    if ($stmt->fetchColumn() == 0) {
        echo "<p>The 'ip_address' column is missing from the 'audit_logs' table. Attempting to add it...</p>";
        $pdo->exec("ALTER TABLE `audit_logs` ADD `ip_address` VARCHAR(45) NULL AFTER `details`");
        echo "<p style='color: green;'><strong>Success!</strong> 'ip_address' column added to 'audit_logs'.</p>";
    }

    // Check 'role' column in 'users' table to ensure it supports 'superadmin'
    $stmt = $pdo->prepare("
        SELECT COLUMN_TYPE 
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'
    ");
    $stmt->execute([$dbName]);
    $roleType = $stmt->fetchColumn();

    if (stripos($roleType, 'enum') !== false && stripos($roleType, 'superadmin') === false) {
        echo "<p>The 'role' column is an ENUM and does not support 'superadmin'. Converting to VARCHAR...</p>";
        $pdo->exec("ALTER TABLE `users` MODIFY COLUMN `role` VARCHAR(50) NOT NULL DEFAULT 'voter'");
        echo "<p style='color: green;'><strong>Success!</strong> 'role' column converted to VARCHAR.</p>";
    }

    echo "<hr><p>Your database schema appears to be up to date.</p>";
    echo "<br><a href='dashboard.php'>Go back to Dashboard</a>";

} catch (PDOException $e) {
    echo "<p style='color: red;'>An error occurred: " . $e->getMessage() . "</p>";
    echo "<p>Please manually run the following SQL command in your database manager (like phpMyAdmin):</p>";
    echo "<pre><code>ALTER TABLE `candidates` ADD `display_order` INT NOT NULL DEFAULT 0;
ALTER TABLE `votes` ADD `ip_address` VARCHAR(45) NULL;
ALTER TABLE `audit_logs` ADD `ip_address` VARCHAR(45) NULL;</code></pre>";
}
?>