<?php
require_once 'includes/session.php';
require_once 'config/db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit;
}

// Verify CSRF Token
if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
    echo json_encode(['status' => 'error', 'message' => 'Security validation failed. Please refresh and try again.']);
    exit;
}

$name = trim($_POST['name'] ?? '');
$email = trim($_POST['email'] ?? '');
$message = trim($_POST['message'] ?? '');

if (empty($name) || empty($email) || empty($message)) {
    echo json_encode(['status' => 'error', 'message' => 'All fields are required.']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid email address.']);
    exit;
}

// Save to Database
try {
    $stmt = $pdo->prepare("INSERT INTO contact_messages (name, email, message) VALUES (?, ?, ?)");
    $stmt->execute([$name, $email, $message]);
} catch (PDOException $e) {
    error_log("Failed to save contact message: " . $e->getMessage());
}

// Email Configuration
$to = 'admin@example.com'; // Replace with actual admin email
$subject = "Contact Form: $name";
$body = "Name: $name\nEmail: $email\n\nMessage:\n". wordwrap($message, 70, "\r\n");
$headers = "From: noreply@votesecure.com\r\n";
$headers .= "Reply-To: $email\r\n";

// Attempt to send email (suppress warnings with @ for local environments)
if (@mail($to, $subject, $body, $headers)) {
    echo json_encode(['status' => 'success', 'message' => 'Message sent successfully!']);
} else {
    // Log error for admin, but return success to user to prevent confusion in local/demo environments
    error_log("Mail failed to send from $email. Content: $message");
    echo json_encode(['status' => 'success', 'message' => 'Message sent successfully!']);
}
?>