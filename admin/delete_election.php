<?php
require_once __DIR__ . '/includes/header.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_message('danger', 'Invalid request method.');
    header('Location: dashboard.php');
    exit;
}

$election_id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$token = $_POST['csrf_token'] ?? '';

if (!$election_id || !verify_csrf_token($token)) {
    set_message('danger', 'Invalid request or security token.');
    header('Location: dashboard.php');
    exit;
}

try {
    // Fetch title for logging
    $title_stmt = $pdo->prepare("SELECT title FROM elections WHERE id = ?");
    $title_stmt->execute([$election_id]);
    $election_title = $title_stmt->fetchColumn();

    // 1. Fetch candidates to delete their images
    $stmt = $pdo->prepare("SELECT photo, party_logo FROM candidates WHERE election_id = ?");
    $stmt->execute([$election_id]);
    $candidates = $stmt->fetchAll();

    foreach ($candidates as $candidate) {
        if (!empty($candidate['photo']) && file_exists('../assets/uploads/candidates/' . $candidate['photo'])) {
            unlink('../assets/uploads/candidates/' . $candidate['photo']);
        }
        if (!empty($candidate['party_logo']) && file_exists('../assets/uploads/parties/' . $candidate['party_logo'])) {
            unlink('../assets/uploads/parties/' . $candidate['party_logo']);
        }
    }

    // 2. Delete Election (Cascading deletes should handle votes and candidates records, 
    // but we'll delete manually to be safe if FKs aren't set to CASCADE)
    $pdo->prepare("DELETE FROM votes WHERE election_id = ?")->execute([$election_id]);
    $pdo->prepare("DELETE FROM candidates WHERE election_id = ?")->execute([$election_id]);
    $pdo->prepare("DELETE FROM elections WHERE id = ?")->execute([$election_id]);

    log_action($pdo, 'DELETE_ELECTION', "Deleted election: " . ($election_title ?: 'Unknown ID ' . $election_id));
    set_message('success', 'Election deleted successfully.');
} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
}

header('Location: dashboard.php');
exit;
?>