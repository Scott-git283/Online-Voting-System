<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

// Set content type to JSON
header('Content-Type: application/json');

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit;
}

// Get the raw POST data
$data = json_decode(file_get_contents('php://input'), true);

// Basic validation and CSRF check
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$data || !verify_csrf_token($data['csrf_token'] ?? '')) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request or security token.']);
    exit;
}

$id = filter_var($data['id'] ?? 0, FILTER_VALIDATE_INT);
$start_time = $data['start'] ?? '';
$end_time = $data['end'] ?? '';

// Validate inputs
if (!$id || empty($start_time) || empty($end_time)) {
    echo json_encode(['status' => 'error', 'message' => 'Missing required data.']);
    exit;
}

if (strtotime($start_time) >= strtotime($end_time)) {
    echo json_encode(['status' => 'error', 'message' => 'End time must be after the start time.']);
    exit;
}

try {
    // Check for overlapping elections, excluding the current one
    $overlap_stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM elections WHERE (start_time < :end_time) AND (end_time > :start_time) AND id != :id"
    );
    $overlap_stmt->execute([
        ':start_time' => $start_time,
        ':end_time' => $end_time,
        ':id' => $id
    ]);
    
    if ($overlap_stmt->fetchColumn() > 0) {
        echo json_encode(['status' => 'error', 'message' => 'The new schedule overlaps with an existing election.']);
        exit;
    }

    // No overlap, proceed with update
    $update_stmt = $pdo->prepare("UPDATE elections SET start_time = ?, end_time = ? WHERE id = ?");
    $update_stmt->execute([$start_time, $end_time, $id]);

    log_action($pdo, 'RESCHEDULE_ELECTION', "Rescheduled election ID $id via calendar drag-and-drop.");

    echo json_encode(['status' => 'success', 'message' => 'Election rescheduled successfully.']);

} catch (PDOException $e) {
    error_log("Reschedule Error: " . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'A database error occurred.']);
}
?>