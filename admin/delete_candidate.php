<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

// Ensure user is logged in and is an admin, as this script doesn't use the full header.
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// This page should only process POST requests for security
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_message('danger', 'Invalid request method.');
    header('Location: dashboard.php');
    exit;
}

// 1. Get ID and CSRF token
$candidate_id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$token = $_POST['csrf_token'] ?? '';

// 2. Validate CSRF token
if (!$candidate_id || !verify_csrf_token($token)) {
    set_message('danger', 'Invalid request or security token.');
    header('Location: dashboard.php');
    exit;
}

try {
    // 3. Fetch candidate to get photo path and election_id for redirect
    $stmt = $pdo->prepare("SELECT photo, party_logo, election_id FROM candidates WHERE id = ?");
    $stmt->execute([$candidate_id]);
    $candidate = $stmt->fetch();

    if ($candidate) {
        // 4. Delete candidate's photo and party logo from server
        if ($candidate['photo'] && file_exists('../assets/uploads/candidates/' . $candidate['photo'])) {
            unlink('../assets/uploads/candidates/' . $candidate['photo']);
        }
        if ($candidate['party_logo'] && file_exists('../assets/uploads/parties/' . $candidate['party_logo'])) {
            unlink('../assets/uploads/parties/' . $candidate['party_logo']);
        }

        // 5. Delete candidate from database
        $delete_stmt = $pdo->prepare("DELETE FROM candidates WHERE id = ?");
        $delete_stmt->execute([$candidate_id]);

        set_message('success', 'Candidate has been deleted successfully.');
        // Redirect back to the election view page
        header('Location: view_election.php?id=' . $candidate['election_id']);
        exit;

    } else {
        set_message('danger', 'Candidate not found.');
        header('Location: dashboard.php');
        exit;
    }
} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
    header('Location: dashboard.php');
    exit;
}
?>