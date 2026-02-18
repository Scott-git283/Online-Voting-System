<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . '/includes/header.php';

echo "<h1>Bulk Assigning Voters to Elections</h1>";

try {
    // 1. Fetch all verified voter IDs
    $voter_stmt = $pdo->query("SELECT id FROM users WHERE role = 'voter' AND status = 'verified'");
    $voter_ids = $voter_stmt->fetchAll(PDO::FETCH_COLUMN);

    if (empty($voter_ids)) {
        echo "<div class='alert alert-warning'>No verified voters found to assign.</div>";
        exit;
    }
    echo "<p>Found " . count($voter_ids) . " verified voters.</p>";

    // 2. Fetch all election IDs
    $election_stmt = $pdo->query("SELECT id, title FROM elections");
    $elections = $election_stmt->fetchAll();

    if (empty($elections)) {
        echo "<div class='alert alert-warning'>No elections found to assign voters to.</div>";
        exit;
    }
    echo "<p>Found " . count($elections) . " elections.</p><hr>";

    $pdo->beginTransaction();

    // 3. Prepare the insertion query
    $sql = "INSERT IGNORE INTO election_voters (election_id, user_id) VALUES (?, ?)";
    $insert_stmt = $pdo->prepare($sql);

    $total_assignments = 0;

    // 4. Loop and insert
    foreach ($elections as $election) {
        echo "<h5>Assigning voters to: " . htmlspecialchars($election['title']) . "</h5>";
        $assignments_for_this_election = 0;
        foreach ($voter_ids as $voter_id) {
            $insert_stmt->execute([$election['id'], $voter_id]);
            if ($insert_stmt->rowCount() > 0) {
                $assignments_for_this_election++;
            }
        }
        echo "<p class='text-success'>" . $assignments_for_this_election . " new assignments were made for this election.</p>";
        $total_assignments += $assignments_for_this_election;
    }

    $pdo->commit();

    echo "<hr><div class='alert alert-success'><h3>Process Complete!</h3><p>A total of <strong>" . $total_assignments . "</strong> new voter-election assignments were made. All verified voters are now registered for all existing elections.</p></div>";

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "<div class='alert alert-danger'>An error occurred: " . $e->getMessage() . "</div>";
}

require_once __DIR__ . '/includes/footer.php';
?>