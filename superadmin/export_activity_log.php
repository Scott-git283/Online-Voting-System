<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';

// Ensure user is logged in and is a superadmin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'superadmin') {
    header("HTTP/1.1 403 Forbidden");
    exit;
}

// Filter inputs from GET parameters
$filter_date = $_GET['date'] ?? '';
$filter_user = $_GET['user'] ?? '';

try {
    // Build Query based on filters
    // We only want logs for users with role 'admin' (standard admins)
    $where = ["u.role = 'admin'"];
    $params = [];

    if ($filter_date) {
        $where[] = "DATE(l.created_at) = :date";
        $params[':date'] = $filter_date;
    }
    if ($filter_user) {
        $where[] = "l.user_id = :user";
        $params[':user'] = $filter_user;
    }

    $where_sql = 'WHERE ' . implode(' AND ', $where);

    // Fetch all matching logs (no pagination for export)
    $sql = "SELECT l.created_at, u.full_name, l.action, l.details, l.ip_address 
            FROM audit_logs l 
            JOIN users u ON l.user_id = u.id 
            $where_sql
            ORDER BY l.created_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Set headers for CSV download
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="admin_activity_log_' . date('Y-m-d') . '.csv"');

    $output = fopen('php://output', 'w');

    // Add CSV header row
    fputcsv($output, ['Timestamp', 'Admin', 'Action', 'Details', 'IP Address']);

    // Add data rows
    foreach ($logs as $log) {
        fputcsv($output, $log);
    }

    fclose($output);
    exit;

} catch (PDOException $e) {
    // If database error, redirect back
    header('Location: activity_log.php');
    exit;
}
?>