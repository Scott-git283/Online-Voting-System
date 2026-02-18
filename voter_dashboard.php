<?php
require_once 'includes/session.php';
require_once 'config/db.php';

// Ensure only Voters can access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'voter') {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Fetch User Details
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// Fetch Active Elections
$stmt = $pdo->query("SELECT * FROM elections WHERE status = 'active' ORDER BY end_time ASC");
$active_elections = $stmt->fetchAll();

// Fetch Upcoming Elections
$stmt = $pdo->query("SELECT * FROM elections WHERE status = 'upcoming' ORDER BY start_time ASC");
$upcoming_elections = $stmt->fetchAll();

// Fetch User's Voting History (to check if already voted)
$stmt = $pdo->prepare("SELECT election_id FROM votes WHERE user_id = ?");
$stmt->execute([$user_id]);
$votes_cast = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Fetch Detailed Voting History
$history_stmt = $pdo->prepare("
    SELECT v.voted_at, v.id as vote_id, e.title, e.status, e.id as election_id
    FROM votes v
    JOIN elections e ON v.election_id = e.id
    WHERE v.user_id = ?
    ORDER BY v.voted_at DESC
");
$history_stmt->execute([$user_id]);
$voting_history = $history_stmt->fetchAll();

require_once 'includes/voter_header.php';
?>

<!-- Dashboard Content -->
    <div class="row">
        <!-- Sidebar / Profile Summary -->
        <div class="col-lg-3 mb-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body text-center">
                    <div class="mb-3">
                        <img src="assets/uploads/voters/<?php echo !empty($user['photo']) ? htmlspecialchars($user['photo']) : 'default.png'; ?>" 
                             class="rounded-circle img-thumbnail" style="width: 120px; height: 120px; object-fit: cover;">
                    </div>
                    <h5 class="fw-bold mb-1"><?php echo htmlspecialchars($user['full_name']); ?></h5>
                    <p class="text-muted small mb-2"><?php echo htmlspecialchars($user['email']); ?></p>
                    <span class="badge bg-<?php echo $user['status'] === 'active' ? 'success' : ($user['status'] === 'pending' ? 'warning' : 'danger'); ?>">
                        <?php echo ucfirst($user['status']); ?> Account
                    </span>
                    
                    <hr class="my-4">
                    
                    <div class="text-start">
                        <p class="small text-muted mb-1"><i class="fas fa-id-card me-2"></i>Voter ID</p>
                        <p class="fw-bold"><?php echo htmlspecialchars($user['voter_id']); ?></p>
                        
                        <p class="small text-muted mb-1"><i class="fas fa-vote-yea me-2"></i>Total Votes Cast</p>
                        <p class="fw-bold"><?php echo count($votes_cast); ?></p>
                    </div>
                    
                    <div class="d-grid mt-4">
                        <a href="edit_profile.php" class="btn btn-outline-primary btn-sm">Edit Profile</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="col-lg-9">
            <!-- Welcome Banner -->
            <div class="card bg-primary text-white shadow-sm border-0 mb-4">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h2 class="h4 fw-bold mb-1">Welcome back, <?php echo htmlspecialchars(explode(' ', $user['full_name'])[0]); ?>!</h2>
                            <p class="mb-0 opacity-75">Your voice matters. Cast your vote in the active elections below.</p>
                        </div>
                        <i class="fas fa-box-open fa-3x opacity-50 d-none d-md-block"></i>
                    </div>
                </div>
            </div>

            <!-- Active Elections -->
            <h4 id="active-elections" class="fw-bold mb-3 text-gray-800"><i class="fas fa-poll me-2 text-primary"></i>Active Elections</h4>
            
            <?php if (empty($active_elections)): ?>
                <div class="alert alert-info border-0 shadow-sm mb-4">
                    <i class="fas fa-info-circle me-2"></i> There are currently no active elections. Please check back later.
                </div>
            <?php else: ?>
                <div class="row g-4 mb-5">
                    <?php foreach ($active_elections as $election): ?>
                        <?php 
                            $has_voted = in_array($election['id'], $votes_cast);
                            $end_date = new DateTime($election['end_time']);
                            $now = new DateTime();
                            $interval = $now->diff($end_date);
                            $time_left = $interval->format('%a days, %h hours');
                        ?>
                        <div class="col-md-6">
                            <div class="card shadow-sm border-0 h-100 election-card">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between mb-2">
                                        <span class="badge bg-success bg-opacity-10 text-success">Active</span>
                                        <small class="text-muted"><i class="far fa-clock me-1"></i>Ends in <?php echo $time_left; ?></small>
                                    </div>
                                    <h5 class="card-title fw-bold"><?php echo htmlspecialchars($election['title']); ?></h5>
                                    <p class="card-text text-muted small mb-3"><?php echo htmlspecialchars(substr($election['description'], 0, 100)) . '...'; ?></p>
                                    
                                    <div class="d-grid">
                                        <?php if ($has_voted): ?>
                                            <button class="btn btn-secondary" disabled><i class="fas fa-check-circle me-2"></i>Voted</button>
                                            <a href="results.php?election_id=<?php echo $election['id']; ?>" class="btn btn-link btn-sm mt-1">View Live Results</a>
                                        <?php else: ?>
                                            <?php if ($user['status'] === 'active'): ?>
                                                <a href="vote.php?election_id=<?php echo $election['id']; ?>" class="btn btn-primary">Vote Now</a>
                                            <?php else: ?>
                                                <button class="btn btn-warning text-white" disabled>Account Pending Approval</button>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Upcoming Elections -->
            <?php if (!empty($upcoming_elections)): ?>
                <h4 class="fw-bold mb-3 text-gray-800"><i class="fas fa-calendar-alt me-2 text-warning"></i>Upcoming Elections</h4>
                <div class="row g-4">
                    <?php foreach ($upcoming_elections as $election): ?>
                        <div class="col-md-6">
                            <div class="card shadow-sm border-0 h-100 opacity-75">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between mb-2">
                                        <span class="badge bg-warning bg-opacity-10 text-warning">Upcoming</span>
                                        <small class="text-muted">Starts: <?php echo date('M d, Y h:i A', strtotime($election['start_time'])); ?></small>
                                    </div>
                                    <h5 class="card-title fw-bold"><?php echo htmlspecialchars($election['title']); ?></h5>
                                    <p class="card-text text-muted small"><?php echo htmlspecialchars(substr($election['description'], 0, 80)) . '...'; ?></p>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Voting History -->
            <h4 id="voting-history" class="fw-bold mb-3 text-gray-800 mt-5"><i class="fas fa-history me-2 text-secondary"></i>Voting History</h4>
            <?php if (empty($voting_history)): ?>
                <div class="alert alert-light border shadow-sm">
                    <i class="fas fa-info-circle me-2"></i> You haven't cast any votes yet.
                </div>
            <?php else: ?>
                <div class="card shadow-sm border-0">
                    <div class="list-group list-group-flush">
                        <?php foreach ($voting_history as $history): ?>
                            <div class="list-group-item p-3">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="fw-bold mb-1"><?php echo htmlspecialchars($history['title']); ?></h6>
                                        <small class="text-muted">
                                            <i class="far fa-calendar-check me-1"></i> Voted on: <?php echo date('M d, Y h:i A', strtotime($history['voted_at'])); ?>
                                        </small>
                                    </div>
                                    <div class="text-end">
                                        <span class="badge bg-<?php echo $history['status'] === 'active' ? 'success' : ($history['status'] === 'closed' ? 'secondary' : 'warning'); ?> mb-1">
                                            <?php echo ucfirst($history['status']); ?>
                                        </span>
                                        <br>
                                        <a href="view_vote.php?id=<?php echo $history['election_id']; ?>" class="text-decoration-none small">View Receipt</a>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

<style>
    .election-card { transition: transform 0.2s; }
    .election-card:hover { transform: translateY(-5px); }
</style>

<?php require_once 'includes/voter_footer.php'; ?>