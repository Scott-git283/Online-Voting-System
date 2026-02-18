<?php
require_once 'config/db.php';

$email = "admin@admin.com";
$new_password = "password123"; // Resetting password to ensure you know it

try {
    // Force update the user with this email to be an admin and verified
    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
    
    $stmt = $pdo->prepare("UPDATE users SET role = 'admin', status = 'verified', password = ? WHERE email = ?");
    $stmt->execute([$hashed_password, $email]);
    
    if ($stmt->rowCount() > 0) {
        echo "Successfully updated '$email' to ADMIN role and reset password to '$new_password'.";
    } else {
        echo "User '$email' not found or already correct. If not found, please run create_admin.php.";
    }
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>