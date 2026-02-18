<?php
require_once 'includes/header.php';
require_once 'config/db.php';

$cert_id = $_GET['id'] ?? '';
$verification_result = null;
$verification_status = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cert_id = trim($_POST['cert_id'] ?? '');
}

if (!empty($cert_id)) {
    // Decode Certificate ID (Format: Base64 of "ElectionID-CandidateID")
    $decoded = base64_decode($cert_id, true);
    
    if ($decoded && strpos($decoded, '-') !== false) {
        list($election_id, $candidate_id) = explode('-', $decoded);
        $election_id = (int)$election_id;
        $candidate_id = (int)$candidate_id;

        try {
            // 1. Fetch Election & Candidate Details
            $stmt = $pdo->prepare("
                SELECT c.name as candidate_name, c.position, c.photo, 
                       e.title as election_title, e.status as election_status, e.end_time
                FROM candidates c
                JOIN elections e ON c.election_id = e.id
                WHERE c.id = ? AND e.id = ?
            ");
            $stmt->execute([$candidate_id, $election_id]);
            $details = $stmt->fetch();

            if ($details) {
                // 2. Verify if this candidate is actually a winner
                // Get max votes for this position in this election
                $votes_stmt = $pdo->prepare("
                    SELECT candidate_id, COUNT(*) as votes 
                    FROM votes 
                    WHERE election_id = ? 
                    AND candidate_id IN (SELECT id FROM candidates WHERE election_id = ? AND position = ?)
                    GROUP BY candidate_id 
                    ORDER BY votes DESC 
                    LIMIT 1
                ");
                $votes_stmt->execute([$election_id, $election_id, $details['position']]);
                $winner = $votes_stmt->fetch();

                // Get this candidate's votes
                $my_votes_stmt = $pdo->prepare("SELECT COUNT(*) FROM votes WHERE candidate_id = ?");
                $my_votes_stmt->execute([$candidate_id]);
                $my_votes = $my_votes_stmt->fetchColumn();

                // Check if candidate has equal to max votes (handling ties) and max votes > 0
                $max_votes = $winner['votes'] ?? 0;
                
                if ($max_votes > 0 && $my_votes == $max_votes) {
                    $verification_status = 'valid';
                    $verification_result = $details;
                } else {
                    $verification_status = 'invalid';
                }
            } else {
                $verification_status = 'not_found';
            }
        } catch (PDOException $e) {
            $verification_status = 'error';
        }
    } else {
        $verification_status = 'invalid_format';
    }
}
?>

<div class="container mt-5 mb-5 animate-fade-up" style="max-width: 600px;">
    <div class="card shadow-lg border-0">
        <div class="card-header bg-primary text-white text-center p-4">
            <h3 class="fw-bold mb-0"><i class="fas fa-certificate me-2"></i>Certificate Verification</h3>
        </div>
        <div class="card-body p-4">
            <form method="POST" action="verify_certificate.php" class="mb-4">
                <div class="mb-3">
                    <label for="cert_id" class="form-label fw-bold">Certificate ID</label>
                    <div class="input-group">
                        <input type="text" class="form-control form-control-lg" id="cert_id" name="cert_id" value="<?php echo htmlspecialchars($cert_id); ?>" placeholder="Enter ID (e.g. MTAtNQ==)" required>
                        <button class="btn btn-primary" type="submit">Verify</button>
                    </div>
                </div>
            </form>

            <?php if ($verification_status === 'valid'): ?>
                <div class="alert alert-success text-center">
                    <i class="fas fa-check-circle fa-3x mb-3"></i>
                    <h4 class="alert-heading fw-bold">Valid Certificate</h4>
                    <p class="mb-0">This certificate is authentic.</p>
                </div>
                <div class="text-center mt-4">
                    <?php if (!empty($verification_result['photo'])): ?>
                        <img src="assets/uploads/candidates/<?php echo htmlspecialchars($verification_result['photo']); ?>" class="rounded-circle mb-3 shadow-sm" width="100" height="100" style="object-fit: cover;">
                    <?php endif; ?>
                    <h4 class="fw-bold"><?php echo htmlspecialchars($verification_result['candidate_name']); ?></h4>
                    <p class="text-muted mb-1">Winner for <strong><?php echo htmlspecialchars($verification_result['position']); ?></strong></p>
                    <p class="text-primary fw-bold"><?php echo htmlspecialchars($verification_result['election_title']); ?></p>
                    <hr>
                    <small class="text-muted">Election Status: <?php echo ucfirst($verification_result['election_status']); ?></small>
                </div>
            <?php elseif ($verification_status === 'invalid'): ?>
                <div class="alert alert-danger text-center"><i class="fas fa-times-circle fa-2x mb-2"></i><br><strong>Invalid Certificate.</strong><br>The candidate associated with this ID is not a winner.</div>
            <?php elseif ($verification_status === 'not_found'): ?>
                <div class="alert alert-warning text-center"><i class="fas fa-exclamation-triangle fa-2x mb-2"></i><br><strong>Not Found.</strong><br>The certificate ID does not match any records.</div>
            <?php elseif ($verification_status === 'invalid_format'): ?>
                <div class="alert alert-secondary text-center">Invalid Certificate ID format.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>