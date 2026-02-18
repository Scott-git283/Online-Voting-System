<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
    set_message('danger', 'Security validation failed.');
    header('Location: dashboard.php');
    exit;
}

$election_id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if ($election_id) {
    $stmt = $pdo->prepare("UPDATE elections SET status = 'archived' WHERE id = ?");
    $stmt->execute([$election_id]);
    log_action($pdo, 'ARCHIVE_ELECTION', "Archived election ID: $election_id");
    set_message('success', 'Election has been successfully archived.');
}

header('Location: dashboard.php');
exit;
?>