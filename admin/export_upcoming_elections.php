<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

// Ensure user is logged in and is an admin or superadmin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    header("HTTP/1.1 403 Forbidden");
    exit;
}

$search_upcoming = $_GET['search_upcoming'] ?? '';

try {
    // Build Query
    $sql = "SELECT title, start_time, end_time FROM elections WHERE status = 'upcoming'";
    $params = [];

    if ($search_upcoming) {
        $sql .= " AND title LIKE :search";
        $params[':search'] = '%' . $search_upcoming . '%';
    }
    $sql .= " ORDER BY start_time ASC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $elections = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Set headers for CSV download
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="upcoming-elections-' . date('Y-m-d') . '.csv"');

    $output = fopen('php://output', 'w');

    // Add CSV header row
    fputcsv($output, ['Title', 'Start Time', 'End Time']);

    // Add data rows
    foreach ($elections as $election) {
        fputcsv($output, $election);
    }

    fclose($output);
    exit;

} catch (PDOException $e) {
    set_message('danger', 'Database error during export: ' . $e->getMessage());
    header('Location: dashboard.php');
    exit;
}
?>