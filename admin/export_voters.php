<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("HTTP/1.1 403 Forbidden");
    exit;
}

$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';

try {
    $params = [];
    $where_clauses = ["role = 'voter'"];

    if (!empty($search)) {
        $where_clauses[] = "(full_name LIKE :search OR email LIKE :search OR voter_id LIKE :search)";
        $params[':search'] = '%' . $search . '%';
    }

    if (!empty($status_filter)) {
        $where_clauses[] = "status = :status";
        $params[':status'] = $status_filter;
    }

    $where_sql = ' WHERE ' . implode(' AND ', $where_clauses);

    // Fetch all matching voters (no pagination for export)
    $sql = "SELECT voter_id, full_name, email, status, created_at FROM users " . $where_sql . " ORDER BY created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $voters = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Set headers for CSV download
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="voters_' . date('Y-m-d') . '.csv"');

    $output = fopen('php://output', 'w');

    // Add CSV header row
    fputcsv($output, ['Voter ID', 'Full Name', 'Email', 'Status', 'Registered At']);

    // Add data rows
    foreach ($voters as $voter) {
        fputcsv($output, $voter);
    }

    fclose($output);
    exit;

} catch (PDOException $e) {
    set_message('danger', 'Database error during export: ' . $e->getMessage());
    header('Location: manage_voters.php');
    exit;
}
?>