<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$election_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$election_id) {
    set_message('danger', 'Invalid Election ID.');
    header('Location: dashboard.php');
    exit;
}

try {
    // Fetch election details
    $election_stmt = $pdo->prepare("SELECT title, status FROM elections WHERE id = ?");
    $election_stmt->execute([$election_id]);
    $election = $election_stmt->fetch();

    if (!$election) {
        set_message('danger', 'Election not found.');
        header('Location: dashboard.php');
        exit;
    }

    if ($election['status'] !== 'active') {
        set_message('warning', 'Reminders can only be sent for active elections.');
        header('Location: view_election.php?id=' . $election_id);
        exit;
    }

    // Find registered voters who have NOT voted yet
    $voters_stmt = $pdo->prepare("
        SELECT u.id, u.full_name, u.email
        FROM election_voters ev
        JOIN users u ON ev.user_id = u.id
        LEFT JOIN votes v ON ev.user_id = v.user_id AND ev.election_id = v.election_id
        WHERE ev.election_id = ? AND v.id IS NULL
    ");
    $voters_stmt->execute([$election_id]);
    $voters_to_remind = $voters_stmt->fetchAll();

    $reminders_sent = 0;
    if (!empty($voters_to_remind)) {
        $election_link = "http://{$_SERVER['HTTP_HOST']}/Online_voting_system/vote.php?id=" . $election_id;
        $subject = "Reminder: Please Cast Your Vote in '" . $election['title'] . "'";
        $headers = "From: noreply@votesecure.com\r\n";

        foreach ($voters_to_remind as $voter) {
            $message = "Hello " . $voter['full_name'] . ",\n\nThis is a reminder to cast your vote in the ongoing election: '" . $election['title'] . "'.\n\nPlease use the link below to vote:\n" . $election_link . "\n\nThank you,\nThe Election Committee";
            
            if (@mail($voter['email'], $subject, $message, $headers)) {
                $reminders_sent++;
            }
        }
    }

    log_action($pdo, 'SEND_REMINDERS', "Sent $reminders_sent reminder(s) for election: " . $election['title']);
    set_message('success', "$reminders_sent reminder emails have been sent successfully.");

} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
}

header('Location: view_election.php?id=' . $election_id);
exit;
?>