<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

header('Content-Type: application/json');

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit;
}

// Verify CSRF Token
if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
    echo json_encode(['status' => 'error', 'message' => 'Security validation failed.']);
    exit;
}

$email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
$winner_name = trim($_POST['winner_name'] ?? '');
$election_title = trim($_POST['election_title'] ?? '');
$pdf_data = $_POST['pdf_data'] ?? '';

if (!$email || empty($winner_name) || empty($pdf_data)) {
    echo json_encode(['status' => 'error', 'message' => 'Missing required fields or invalid email.']);
    exit;
}

// Decode PDF Data (Remove Data URI scheme if present)
$pdf_content = base64_decode(preg_replace('#^data:application/pdf;base64,#', '', $pdf_data));

if ($pdf_content === false) {
    echo json_encode(['status' => 'error', 'message' => 'Failed to process PDF file.']);
    exit;
}

// Prepare Email
$boundary = md5(time());
$headers = "From: noreply@" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "\r\n";
$headers .= "MIME-Version: 1.0\r\n";
$headers .= "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n";

$subject = "Election Winner Certificate: $election_title";

$body = "--{$boundary}\r\n";
$body .= "Content-Type: text/plain; charset=\"UTF-8\"\r\n";
$body .= "Content-Transfer-Encoding: 7bit\r\n\r\n";
$body .= "Dear $winner_name,\n\nCongratulations! Please find attached your official Certificate of Victory for the election: $election_title.\n\nBest regards,\nElection Commission\r\n";

$body .= "--{$boundary}\r\n";
$body .= "Content-Type: application/pdf; name=\"Certificate.pdf\"\r\n";
$body .= "Content-Transfer-Encoding: base64\r\n";
$body .= "Content-Disposition: attachment; filename=\"Certificate.pdf\"\r\n\r\n";
$body .= chunk_split(base64_encode($pdf_content)) . "\r\n";
$body .= "--{$boundary}--";

if (@mail($email, $subject, $body, $headers)) {
    log_action($pdo, 'EMAIL_CERTIFICATE', "Sent certificate for '$election_title' to $email");
    echo json_encode(['status' => 'success', 'message' => 'Certificate emailed successfully.']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Failed to send email. Check server mail configuration.']);
}
?>