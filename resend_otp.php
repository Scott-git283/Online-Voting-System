<?php
require_once 'includes/session.php';
require_once 'config/db.php';

header('Content-Type: application/json');

// Check if user is in the 2FA process
if (!isset($_SESSION['2fa_user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Authentication session not found. Please log in again.']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

// CSRF Check
if (!verify_csrf_token($data['csrf_token'] ?? '')) {
    echo json_encode(['status' => 'error', 'message' => 'Security validation failed.']);
    exit;
}

$user_id = $_SESSION['2fa_user_id'];

try {
    // Fetch user's email
    $stmt = $pdo->prepare("SELECT email FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user_email = $stmt->fetchColumn();

    if (!$user_email) {
        echo json_encode(['status' => 'error', 'message' => 'User not found.']);
        exit;
    }

    // Generate and store new OTP
    $otp = rand(100000, 999999);
    $otp_expires = new DateTime('now');
    $otp_expires->add(new DateInterval('PT10M')); // 10 minute expiry

    $update_stmt = $pdo->prepare("UPDATE users SET otp_code = ?, otp_expires = ? WHERE id = ?");
    $update_stmt->execute([$otp, $otp_expires->format('Y-m-d H:i:s'), $user_id]);

    // Load site settings for site name
    $settings_file = __DIR__ . '/config/settings.json';
    $site_name = 'Online Voting System';
    if (file_exists($settings_file)) {
        $settings = json_decode(file_get_contents($settings_file), true);
        $site_name = $settings['site_name'] ?? $site_name;
    }

    // Send the new OTP via email
    $subject = "Your New One-Time Password for " . $site_name;
    $message = "Your new OTP for login is: $otp. It will expire in 10 minutes.";
    $headers = "From: noreply@" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "\r\n";

    if (@mail($user_email, $subject, $message, $headers)) {
        echo json_encode(['status' => 'success']);
    } else {
        error_log("Failed to resend OTP email to " . $user_email);
        echo json_encode(['status' => 'error', 'message' => 'Failed to send email. Please try again later.']);
    }
} catch (PDOException $e) {
    error_log("Resend OTP DB Error: " . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'A database error occurred.']);
}
?>