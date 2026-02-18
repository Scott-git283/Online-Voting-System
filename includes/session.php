<?php
// Location: includes/session.php

if (session_status() === PHP_SESSION_NONE) {
    // Security: Set session cookie parameters
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => isset($_SERVER['HTTPS']), // True if using HTTPS
        'httponly' => true, // Prevent JavaScript access to session cookie
        'samesite' => 'Strict' // Prevent CSRF
    ]);
    session_start();
}

// Function to set a flash message (e.g., set_message('success', 'Welcome back!'))
function set_message($type, $message) {
    $_SESSION['msg_type'] = $type; // Bootstrap classes: success, danger, warning, info
    $_SESSION['msg_text'] = $message;
}

// Function to display the flash message
function display_message() {
    if (isset($_SESSION['msg_text'])) {
        echo '<div class="alert alert-' . $_SESSION['msg_type'] . ' alert-dismissible fade show" role="alert">';
        echo $_SESSION['msg_text'];
        echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
        echo '</div>';
        
        // Clear message after displaying so it doesn't show again on refresh
        unset($_SESSION['msg_type']);
        unset($_SESSION['msg_text']);
    }
}

// Helper to check login status
function is_logged_in() {
    return isset($_SESSION['user_id']);
}

// CSRF Protection Functions
function generate_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf_token($token) {
    if (isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token)) {
        return true;
    }
    return false;
}
?>