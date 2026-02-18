<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    header("HTTP/1.1 403 Forbidden");
    exit;
}

$status_filter = $_GET['status'] ?? '';

try {
    $sql = "SELECT id, name, email, message, reply, created_at FROM contact_messages";
    
    if ($status_filter === 'new') {
        $sql .= " WHERE reply IS NULL OR reply = ''";
    } elseif ($status_filter === 'replied') {
        $sql .= " WHERE reply IS NOT NULL AND reply != ''";
    }
    $sql .= " ORDER BY created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Set headers for CSV download
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="contact_messages_' . date('Y-m-d') . '.csv"');

    $output = fopen('php://output', 'w');

    // Add CSV header row
    fputcsv($output, ['ID', 'Name', 'Email', 'Message', 'Reply', 'Date']);

    // Add data rows
    foreach ($messages as $msg) {
        fputcsv($output, $msg);
    }

    fclose($output);
    exit;

} catch (PDOException $e) {
    set_message('danger', 'Database error during export: ' . $e->getMessage());
    header('Location: contact_messages.php');
    exit;
}
?>