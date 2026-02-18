<?php
require_once __DIR__ . '/includes/header.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_message('danger', 'Invalid request method.');
    header('Location: manage_voters.php');
    exit;
}

// Only superadmins can permanently delete voters.
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'superadmin') {
    set_message('danger', 'You do not have permission to perform this action.');
    header('Location: manage_voters.php');
    exit;
}

$voter_id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$token = $_POST['csrf_token'] ?? '';

if (!$voter_id || !verify_csrf_token($token)) {
    set_message('danger', 'Invalid request or security token.');
    header('Location: manage_voters.php');
    exit;
}

try {
    // Check if voter exists
    $stmt = $pdo->prepare("SELECT id, full_name FROM users WHERE id = ? AND role = 'voter'");
    $stmt->execute([$voter_id]);
    
    if ($voter = $stmt->fetch()) {
        // Delete voter
        // Note: If you have foreign key constraints on the 'votes' table, 
        // they should be set to ON DELETE CASCADE, otherwise this might fail 
        // if the user has already voted.
        $delete_stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $delete_stmt->execute([$voter_id]);
        
        log_action($pdo, 'DELETE_VOTER', "Deleted voter: " . $voter['full_name']);
        set_message('success', 'Voter deleted successfully.');
    } else {
        set_message('danger', 'Voter not found.');
    }
} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
}

header('Location: manage_voters.php');
exit;
?>