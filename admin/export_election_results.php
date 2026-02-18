<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("HTTP/1.1 403 Forbidden");
    exit;
}

$election_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$election_id) {
    set_message('danger', 'Invalid Election ID.');
    header('Location: dashboard.php');
    exit;
}

try {
    // Fetch election title for filename
    $election_stmt = $pdo->prepare("SELECT title FROM elections WHERE id = ?");
    $election_stmt->execute([$election_id]);
    $election_title = $election_stmt->fetchColumn();

    if (!$election_title) {
        set_message('danger', 'Election not found.');
        header('Location: dashboard.php');
        exit;
    }

    // Fetch results
    $stmt = $pdo->prepare("
        SELECT c.name, c.position, c.party, COUNT(v.id) as vote_count
        FROM candidates c
        LEFT JOIN votes v ON c.id = v.candidate_id AND v.election_id = ?
        WHERE c.election_id = ?
        GROUP BY c.id
        ORDER BY c.position, vote_count DESC
    ");
    $stmt->execute([$election_id, $election_id]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Set headers for CSV download
    $filename = "results-" . slugify($election_title) . "-" . date('Y-m-d') . ".csv";
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');
    fputcsv($output, ['Candidate Name', 'Position', 'Party', 'Vote Count']);
    foreach ($results as $row) {
        fputcsv($output, $row);
    }
    fclose($output);
    exit;

} catch (PDOException $e) {
    set_message('danger', 'Database error during export: ' . $e->getMessage());
    header('Location: view_results.php?id=' . $election_id);
    exit;
}
?>