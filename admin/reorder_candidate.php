<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$candidate_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$direction = $_GET['dir'] ?? '';

if (!$candidate_id || !in_array($direction, ['up', 'down'])) {
    set_message('danger', 'Invalid reorder request.');
    header('Location: dashboard.php');
    exit;
}

try {
    $pdo->beginTransaction();

    // Get current candidate's info
    $stmt = $pdo->prepare("SELECT election_id, display_order FROM candidates WHERE id = ?");
    $stmt->execute([$candidate_id]);
    $current_candidate = $stmt->fetch();

    if (!$current_candidate) {
        throw new Exception('Candidate not found.');
    }

    $election_id = $current_candidate['election_id'];
    $current_order = $current_candidate['display_order'];

    if ($direction === 'up') {
        // Find the candidate directly above
        $swap_stmt = $pdo->prepare("SELECT id, display_order FROM candidates WHERE election_id = ? AND display_order < ? ORDER BY display_order DESC LIMIT 1");
        $swap_stmt->execute([$election_id, $current_order]);
        $swap_candidate = $swap_stmt->fetch();
    } else { // 'down'
        // Find the candidate directly below
        $swap_stmt = $pdo->prepare("SELECT id, display_order FROM candidates WHERE election_id = ? AND display_order > ? ORDER BY display_order ASC LIMIT 1");
        $swap_stmt->execute([$election_id, $current_order]);
        $swap_candidate = $swap_stmt->fetch();
    }

    if ($swap_candidate) {
        // Swap their display_order values
        $update_stmt = $pdo->prepare("UPDATE candidates SET display_order = ? WHERE id = ?");
        $update_stmt->execute([$swap_candidate['display_order'], $candidate_id]);
        $update_stmt->execute([$current_order, $swap_candidate['id']]);

        log_action($pdo, 'REORDER_CANDIDATE', "Reordered candidate ID $candidate_id in election ID $election_id.");
    }

    $pdo->commit();

} catch (Exception $e) {
    $pdo->rollBack();
    set_message('danger', 'Error reordering candidate: ' . $e->getMessage());
}

// Redirect back to the election management page
header("Location: view_election.php?id=" . ($election_id ?? ''));
exit;
?>