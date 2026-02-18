<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    header("HTTP/1.1 403 Forbidden");
    exit;
}

$election_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$election_id) {
    die("Invalid Election ID");
}

try {
    // Fetch election info
    $stmt = $pdo->prepare("SELECT title FROM elections WHERE id = ?");
    $stmt->execute([$election_id]);
    $title = $stmt->fetchColumn();

    if (!$title) die("Election not found");

    // Fetch registered count
    $reg_stmt = $pdo->prepare("SELECT COUNT(*) FROM election_voters WHERE election_id = ?");
    $reg_stmt->execute([$election_id]);
    $total_registered = (int)$reg_stmt->fetchColumn();

    // Fetch hourly votes
    $votes_stmt = $pdo->prepare("
        SELECT HOUR(voted_at) as vote_hour, COUNT(id) as vote_count
        FROM votes
        WHERE election_id = ?
        GROUP BY vote_hour
        ORDER BY vote_hour ASC
    ");
    $votes_stmt->execute([$election_id]);
    $hourly_raw = $votes_stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    // Set Headers for CSV Download
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="turnout_report_' . date('Y-m-d') . '.csv"');

    $output = fopen('php://output', 'w');
    
    // Metadata
    fputcsv($output, ['Election Report', $title]);
    fputcsv($output, ['Total Registered Voters', $total_registered]);
    fputcsv($output, ['Generated On', date('Y-m-d H:i:s')]);
    fputcsv($output, []); // Empty line

    // Data Table
    fputcsv($output, ['Hour', 'Votes in Hour', 'Cumulative Votes', 'Cumulative Turnout %']);

    $cumulative = 0;
    for ($h = 0; $h < 24; $h++) {
        $votes = $hourly_raw[$h] ?? 0;
        $cumulative += $votes;
        $percent = $total_registered > 0 ? round(($cumulative / $total_registered) * 100, 2) : 0;
        $hour_label = date("g A", strtotime("$h:00"));
        fputcsv($output, [$hour_label, $votes, $cumulative, $percent . '%']);
    }

    fclose($output);

} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
?>