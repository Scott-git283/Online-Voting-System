<?php
require_once 'config/db.php';

// Admin credentials configuration
$full_name = "System Administrator";
$email = "admin@admin.com";
$voter_id = "ADMIN01";
$password = "password123";

try {
    // Check if admin already exists
    $stmt = $pdo->prepare("SELECT id, role FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    
    if ($user) {
        if ($user['role'] !== 'admin') {
            $pdo->prepare("UPDATE users SET role = 'admin', status = 'verified' WHERE id = ?")->execute([$user['id']]);
            echo "<h3>Account existed as Voter, updated to ADMIN successfully.</h3>";
        } else {
            echo "<h3>Admin account already exists and is correct.</h3>";
        }
        echo "<p>Email: <strong>$email</strong></p>";
    } else {
        // Create new admin account
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $sql = "INSERT INTO users (full_name, email, voter_id, password, role, status) VALUES (?, ?, ?, ?, 'admin', 'verified')";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$full_name, $email, $voter_id, $hashed_password]);
        
        echo "<h3>Admin account created successfully!</h3>";
        echo "<p>Email: <strong>$email</strong></p>";
        echo "<p>Password: <strong>$password</strong></p>";
    }
    echo "<br><a href='login.php'>Go to Login Page</a>";
} catch (PDOException $e) {
    echo "Database Error: " . $e->getMessage();
}
?>