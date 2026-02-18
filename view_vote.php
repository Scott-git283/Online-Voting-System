<?php
require_once 'includes/voter_header.php';

$election_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$election_id) {
    set_message('danger', 'Invalid request.');
    header('Location: voter_dashboard.php');
    exit;
}

try {
    // Fetch the specific vote record for this user and election
    $stmt = $pdo->prepare("
        SELECT v.voted_at, v.id as vote_id, e.title, e.description, e.start_time, e.end_time, e.status
        FROM votes v
        JOIN elections e ON v.election_id = e.id
        WHERE v.user_id = ? AND v.election_id = ?
    ");
    $stmt->execute([$user_id, $election_id]);
    $vote_details = $stmt->fetch();

    if (!$vote_details) {
        set_message('danger', 'Vote record not found.');
        header('Location: voter_dashboard.php');
        exit;
    }

} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
    header('Location: voter_dashboard.php');
    exit;
}
?>

<div class="animate-fade-up">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-primary text-white text-center p-4">
                    <i class="fas fa-check-circle fa-3x mb-2"></i>
                    <h3 class="fw-bold mb-0">Vote Cast Successfully</h3>
                </div>
                <div class="card-body p-5">
                    <h4 class="fw-bold mb-3"><?php echo htmlspecialchars($vote_details['title']); ?></h4>
                    <p class="text-muted"><?php echo htmlspecialchars($vote_details['description']); ?></p>
                    
                    <hr class="my-4">

                    <ul class="list-group list-group-flush">
                        <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                            <span class="fw-bold">Your Vote ID:</span>
                            <span class="text-muted">VOTE-<?php echo str_pad($vote_details['vote_id'], 6, '0', STR_PAD_LEFT); ?></span>
                        </li>
                        <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                            <span class="fw-bold">Date Cast:</span>
                            <span class="text-muted"><?php echo date('F d, Y \a\t h:i:s A', strtotime($vote_details['voted_at'])); ?></span>
                        </li>
                        <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                            <span class="fw-bold">Election Status:</span>
                            <span class="badge bg-<?php echo $vote_details['status'] === 'closed' ? 'danger' : 'success'; ?>"><?php echo ucfirst($vote_details['status']); ?></span>
                        </li>
                    </ul>

                    <div class="alert alert-info mt-4">
                        <i class="fas fa-info-circle me-2"></i>
                        For security and privacy, your candidate selection is not displayed. Your vote has been recorded anonymously.
                    </div>

                    <div class="mt-4 text-center">
                        <?php if ($vote_details['status'] === 'closed'): ?>
                            <a href="view_results.php?id=<?php echo $election_id; ?>" class="btn btn-primary"><i class="fas fa-chart-bar me-2"></i>View Final Results</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require 'includes/voter_footer.php'; ?>