<?php
// All PHP logic must run before any HTML is output.
require_once 'includes/session.php';
require_once 'config/db.php';

// Ensure user is logged in and is a voter
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'voter') {
    header("Location: login.php");
    exit;
}

$election_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$user_id = $_SESSION['user_id'];

// Fetch election details
try {
    $stmt = $pdo->prepare("SELECT * FROM elections WHERE id = ?");
    $stmt->execute([$election_id]);
    $election = $stmt->fetch();

    if (!$election) {
        set_message('danger', 'Election not found.');
        header("Location: voter_dashboard.php");
        exit;
    }

    if ($election['status'] !== 'active') {
        set_message('warning', 'This election is not currently active.');
        header("Location: voter_dashboard.php");
        exit;
    }

    // Check if user is registered for this election
    $check_stmt = $pdo->prepare("SELECT id FROM election_voters WHERE user_id = ? AND election_id = ?");
    $check_stmt->execute([$user_id, $election_id]);
    if ($check_stmt->rowCount() == 0) {
        set_message('danger', 'You are not registered for this election.');
        header("Location: voter_dashboard.php");
        exit;
    }

    // Check if user has already voted
    $stmt = $pdo->prepare("SELECT id FROM votes WHERE user_id = ? AND election_id = ?");
    $stmt->execute([$user_id, $election_id]);
    if ($stmt->rowCount() > 0) {
        set_message('info', 'You have already voted in this election.');
        header("Location: voter_dashboard.php");
        exit;
    }

    // Handle Vote Submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
            set_message('danger', 'Security validation failed.');
        } else {
            $submitted_votes = $_POST['votes'] ?? [];

            if (empty($submitted_votes)) {
                set_message('warning', 'You did not make any selections.');
            } else {
                try {
                    $pdo->beginTransaction();

                    foreach ($submitted_votes as $position => $candidate_id) {
                        $candidate_id = (int)$candidate_id;
                        if ($candidate_id > 0) {
                            // Verify candidate is valid for this election and position
                            $stmt = $pdo->prepare("SELECT id FROM candidates WHERE id = ? AND election_id = ? AND position = ?");
                            $stmt->execute([$candidate_id, $election_id, $position]);

                            if ($stmt->rowCount() > 0) {
                                // Insert vote
                                $ip_address = $_SERVER['REMOTE_ADDR'];
                                $sql = "INSERT INTO votes (user_id, election_id, candidate_id, voted_at, ip_address) VALUES (?, ?, ?, NOW(), ?)";
                                $stmt = $pdo->prepare($sql);
                                $stmt->execute([$user_id, $election_id, $candidate_id, $ip_address]);
                            } else {
                                // Invalid candidate submitted for a position, rollback and fail
                                throw new Exception("An invalid candidate was submitted for position: " . htmlspecialchars($position));
                            }
                        }
                    }

                    $pdo->commit();
                    set_message('success', 'Your vote has been cast successfully!');
                    header("Location: voter_dashboard.php");
                    exit;

                } catch (Exception $e) {
                    $pdo->rollBack();
                    set_message('danger', $e->getMessage());
                }
            }
        }
    }

    // Fetch Candidates
    $stmt = $pdo->prepare("SELECT * FROM candidates WHERE election_id = ? ORDER BY position, display_order ASC");
    $stmt->execute([$election_id]);
    $candidates_flat = $stmt->fetchAll();

    // Group candidates by position
    $candidates_grouped = [];
    foreach ($candidates_flat as $candidate) {
        $candidates_grouped[$candidate['position']][] = $candidate;
    }

} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
    header("Location: voter_dashboard.php");
    exit;
}
?>
<?php require_once 'includes/voter_header.php'; ?>

<div class="animate-fade-up">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body p-4 text-center">
                    <h2 class="fw-bold text-primary mb-2"><?php echo htmlspecialchars($election['title']); ?></h2>
                    <p class="text-muted"><?php echo htmlspecialchars($election['description']); ?></p>
                    <div class="badge bg-success px-3 py-2">Active Election</div>
                </div>
            </div>

            <form action="" method="POST" id="voteForm">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                
                <?php if (empty($candidates_grouped)): ?>
                    <div class="alert alert-warning">No candidates found for this election.</div>
                <?php else: ?>
                    <?php foreach ($candidates_grouped as $position => $candidates_in_position): ?>
                        <div class="mb-5">
                            <h4 class="mb-4 fw-bold border-bottom pb-2"><i class="fas fa-user-tie me-2"></i><?php echo htmlspecialchars($position); ?></h4>
                            <div class="row g-4">
                                <?php foreach ($candidates_in_position as $candidate): ?>
                                <div class="col-md-6">
                                    <label class="card h-100 shadow-sm border-0 candidate-card cursor-pointer position-relative">
                                        <input type="radio" name="votes[<?php echo htmlspecialchars($position); ?>]" value="<?php echo $candidate['id']; ?>" class="candidate-radio position-absolute opacity-0" required>
                                        <div class="card-body p-4 d-flex align-items-center gap-3">
                                            <div class="candidate-img-wrapper">
                                                <?php if (!empty($candidate['photo'])): ?>
                                                    <img src="assets/uploads/candidates/<?php echo htmlspecialchars($candidate['photo']); ?>" alt="<?php echo htmlspecialchars($candidate['name']); ?>" class="rounded-circle" style="width: 80px; height: 80px; object-fit: cover;">
                                                <?php else: ?>
                                                    <div class="rounded-circle bg-light d-flex align-items-center justify-content-center text-secondary" style="width: 80px; height: 80px; font-size: 2rem;">
                                                        <i class="fas fa-user"></i>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <div>
                                                <h5 class="fw-bold mb-1"><?php echo htmlspecialchars($candidate['name']); ?></h5>
                                                <p class="text-primary fw-bold small mb-1"><?php echo htmlspecialchars($candidate['position'] ?? ''); ?></p>
                                                <p class="text-muted small mb-0"><?php echo htmlspecialchars(substr($candidate['manifesto'] ?? 'No manifesto provided.', 0, 100)); ?>...</p>
                                            </div>
                                            <div class="ms-auto check-icon text-primary opacity-0" style="transition: all 0.3s ease;">
                                                <i class="fas fa-check-circle fa-2x"></i>
                                            </div>
                                        </div>
                                    </label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <div class="mt-5 text-center">
                        <button type="button" class="btn btn-primary btn-lg px-5 shadow-accent" data-bs-toggle="modal" data-bs-target="#confirmVoteModal">
                            <i class="fas fa-vote-yea me-2"></i>Submit Vote
                        </button>
                                    </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
</div>

<!-- Confirmation Modal -->
<div class="modal fade" id="confirmVoteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold">Confirm Your Vote</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center py-4">
                <i class="fas fa-question-circle fa-4x text-warning mb-3"></i>
                <p class="mb-0">Are you sure you want to cast your vote? <br><strong>This action cannot be undone.</strong></p>
            </div>
            <div class="modal-footer border-0 justify-content-center pb-4">
                <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary px-4" onclick="document.getElementById('voteForm').submit()">Yes, Cast Vote</button>
            </div>
        </div>
    </div>
</div>

<style>
    .candidate-card { 
        transition: all 0.2s ease; 
        border: 2px solid transparent !important; 
    }
    .candidate-card:hover { 
        transform: translateY(-5px); 
        box-shadow: var(--shadow-md) !important; 
    }
    .candidate-radio:checked + .card-body { 
        background: linear-gradient(45deg, rgba(13, 110, 253, 0.05), rgba(13, 110, 253, 0.15));
    }
    .candidate-radio:checked ~ .card-body .check-icon { 
        opacity: 1 !important; 
        transform: scale(1.1);
    }
    .candidate-card:has(.candidate-radio:checked) { 
        border-color: var(--primary) !important; 
        box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.2) !important;
    }
</style>

<?php require 'includes/voter_footer.php'; ?>