<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';

// Set content type to JSON
header('Content-Type: application/json');

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$election_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$election_id) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid Election ID']);
    exit;
}

try {
    // Fetch results, including candidate position, ordered by display_order to match the chart labels
    $stmt = $pdo->prepare("
        SELECT c.id, c.position, COUNT(v.id) as vote_count
        FROM candidates c
        LEFT JOIN votes v ON c.id = v.candidate_id AND v.election_id = ?
        WHERE c.election_id = ?
        GROUP BY c.id
        ORDER BY c.display_order ASC
    ");
    $stmt->execute([$election_id, $election_id]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Calculate total votes from the results
    $total_votes = array_sum(array_column($results, 'vote_count'));

    // Fetch total registered voters for turnout calculation
    $total_registered_stmt = $pdo->prepare("SELECT COUNT(*) FROM election_voters WHERE election_id = ?");
    $total_registered_stmt->execute([$election_id]);
    $total_registered_voters = (int)$total_registered_stmt->fetchColumn();

    // Calculate turnout percentage
    $turnout_percentage = $total_registered_voters > 0 ? round(($total_votes / $total_registered_voters) * 100, 2) : 0;

    // Assemble the response
    $response = [
        'status' => 'success',
        'results' => $results,
        'total_votes' => $total_votes,
        'total_registered' => $total_registered_voters,
        'turnout_percentage' => $turnout_percentage
    ];

    echo json_encode($response);

} catch (PDOException $e) {
    // In a real app, you might want to log the error instead of exposing it
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
}
?>