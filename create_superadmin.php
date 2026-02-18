<?php
require_once __DIR__ . '/config/db.php';

// ---------------------------------------------------------
// Superadmin Creation Script
// ---------------------------------------------------------
// Usage: Run this script once in your browser or CLI to create
// a superadmin user. Delete this file afterwards for security.
// ---------------------------------------------------------

$email = 'superadmin@example.com';
$password = 'SuperAdmin123!'; // Change this immediately after logging in
$fullName = 'Super Administrator';
$role = 'superadmin';

echo "<h3>Creating Superadmin User...</h3>";

try {
    // Check if user exists
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    
    if ($stmt->fetch()) {
        echo "<p style='color: red;'>Error: User with email <strong>$email</strong> already exists.</p>";
    } else {
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        
        $insertStmt = $pdo->prepare("INSERT INTO users (full_name, email, password, role, status, created_at) VALUES (?, ?, ?, ?, 'verified', NOW())");
        $insertStmt->execute([$fullName, $email, $hashedPassword, $role]);
        
        echo "<p style='color: green;'>Success! Superadmin created.</p>";
        echo "<ul><li>Email: $email</li><li>Password: $password</li></ul>";
    }
} catch (PDOException $e) {
    echo "<p style='color: red;'>Database Error: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p><em>Note: If your 'role' column is an ENUM, ensure it accepts 'superadmin'.</em></p>";
}
?>