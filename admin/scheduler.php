<?php
// Prevent direct access
if (basename(__FILE__) == basename($_SERVER['SCRIPT_FILENAME'])) {
    http_response_code(403);
    exit('Forbidden');
}

try {
    $now = date('Y-m-d H:i:s');

    // 1. Start Upcoming Elections
    // Find elections that are 'upcoming' but their start time has passed
    $stmt = $pdo->prepare("SELECT id, title FROM elections WHERE status = 'upcoming' AND start_time <= ?");
    $stmt->execute([$now]);
    $to_start = $stmt->fetchAll();

    if ($to_start) {
        $ids = array_column($to_start, 'id');
        $in = implode(',', array_map('intval', $ids)); // Sanitize IDs
        $pdo->exec("UPDATE elections SET status = 'active' WHERE id IN ($in)");
        
        foreach ($to_start as $e) {
            log_action($pdo, 'AUTO_START', "Automatically started election: {$e['title']} (ID: {$e['id']})");
        }
    }

    // 2. Close Expired Elections
    // Find elections that are 'active' but their end time has passed
    $stmt = $pdo->prepare("SELECT id, title FROM elections WHERE status = 'active' AND end_time <= ?");
    $stmt->execute([$now]);
    $to_close = $stmt->fetchAll();

    if ($to_close) {
        $ids = array_column($to_close, 'id');
        $in = implode(',', array_map('intval', $ids)); // Sanitize IDs
        $pdo->exec("UPDATE elections SET status = 'closed' WHERE id IN ($in)");
        
        foreach ($to_close as $e) {
            log_action($pdo, 'AUTO_CLOSE', "Automatically closed election: {$e['title']} (ID: {$e['id']})");
        }
    }

    // Update last run timestamp for System Health monitoring
    $timestamp_file = __DIR__ . '/last_scheduler_run.txt';
    file_put_contents($timestamp_file, time());

} catch (PDOException $e) {
    error_log("Scheduler Error: " . $e->getMessage());
}
?>