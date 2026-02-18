<?php
require_once 'config/db.php';

// INSTRUCTIONS:
// 1. Register a user at register.php
// 2. Run this script in your browser (e.g., localhost/Online_voting_system/approve_voter.php?email=your_email@example.com)

$email = $_GET['email'] ?? '';

if (empty($email)) {
    echo "Please provide an email address in the URL. Example: ?email=voter@example.com";
    exit;
}

try {
    // Check if user exists
    $stmt = $pdo->prepare("SELECT id, status FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user) {
        $update = $pdo->prepare("UPDATE users SET status = 'verified' WHERE id = ?");
        $update->execute([$user['id']]);
        echo "<h3>Success!</h3> User with email <strong>" . htmlspecialchars($email) . "</strong> has been verified.";
        echo "<br><br><a href='login.php'>Go to Login Page</a>";
    } else {
        echo "<h3>Error</h3> User not found. Please register first.";
    }
} catch (PDOException $e) {
    echo "Database Error: " . $e->getMessage();
}
?>