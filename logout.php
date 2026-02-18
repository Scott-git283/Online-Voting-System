<?php
require_once 'includes/session.php';
require_once 'config/db.php';

// Clear "Remember Me" cookie and token from database
if (isset($_COOKIE['remember_me'])) {
    list($selector, $validator) = explode(':', $_COOKIE['remember_me'], 2);
    if (!empty($selector)) {
        try {
            $stmt = $pdo->prepare("DELETE FROM user_tokens WHERE selector = ?");
            $stmt->execute([$selector]);
        } catch (PDOException $e) {
            // Log error or handle silently
        }
    }
    setcookie('remember_me', '', time() - 3600, '/');
}

// Unset all session variables
$_SESSION = array();

// Destroy the session
session_destroy();

// Start a new session to carry the flash message
session_start();

// Set flash message manually
$_SESSION['msg_type'] = 'success';
$_SESSION['msg_text'] = 'You have been logged out successfully.';

// Redirect to login page
header("Location: login.php");
exit;
?>