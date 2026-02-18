<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    header("Location: ../login.php");
    exit;
}

// Validate message_id and replyMessage
$message_id = filter_input(INPUT_POST, 'message_id', FILTER_VALIDATE_INT);
$reply_message = trim($_POST['replyMessage'] ?? '');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$message_id || empty($reply_message)) {
    set_message('danger', 'Invalid request.');
    header('Location: contact_messages.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
    set_message('danger', 'Security validation failed.');
    header('Location: contact_messages.php');
    exit;
}

try {
    // 1. Fetch Contact Message
    $stmt = $pdo->prepare("SELECT name, email, message FROM contact_messages WHERE id = ?");
    $stmt->execute([$message_id]);
    $contact_message = $stmt->fetch();

    if (!$contact_message) {
        set_message('danger', 'Contact message not found.');
        header('Location: contact_messages.php');
        exit;
    }

    // 2. Send Reply Email
    $to = $contact_message['email'];
    $subject = "Reply to Your Inquiry";
    $body = "Dear " . $contact_message['name'] . ",\n\n"
            . "Thank you for your message:\n"
            . wordwrap($contact_message['message'], 70, "\r\n") . "\n\n"
            . "Here is our reply:\n"
            . wordwrap($reply_message, 70, "\r\n") . "\n\n"
            . "Best regards,\n"
            . "The Admin Team";
    $headers = "From: noreply@" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "\r\n";

    if (@mail($to, $subject, $body, $headers)) {
        // 3. Save Reply to Database
        $update_stmt = $pdo->prepare("UPDATE contact_messages SET reply = ? WHERE id = ?");
        $update_stmt->execute([$reply_message, $message_id]);

        log_action($pdo, 'REPLY_MESSAGE', "Replied to message ID: $message_id; Sent to: " . $contact_message['email']);
        set_message('success', 'Reply sent successfully.');
    } else {
        set_message('danger', 'Failed to send email. Check server mail configuration.');
    }

} catch (PDOException $e) {
    // Log the error, but don't break the page that includes this script.
    error_log("Reply Contact Message failed: " . $e->getMessage());
    set_message('danger', 'A database error occurred. ');

} catch (Exception $ex) {
    error_log("Reply Contact Message failed: " . $ex->getMessage());
    set_message('danger', 'An error occurred. ');
}


header('Location: contact_messages.php');
exit;
?>