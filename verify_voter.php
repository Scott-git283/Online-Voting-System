<?php
require 'includes/header.php'; // Use the public header

$voter_uid = $_GET['voter_id'] ?? '';
$voter_data = null;
$verification_status = 'not_found';

if (!empty($voter_uid)) {
    try {
        $stmt = $pdo->prepare("SELECT full_name, photo, status, voter_id FROM users WHERE voter_id = ? AND role = 'voter'");
        $stmt->execute([$voter_uid]);
        $voter_data = $stmt->fetch();

        if ($voter_data) {
            if ($voter_data['status'] === 'verified') {
                $verification_status = 'verified';
            } else {
                $verification_status = 'not_verified';
            }
        }
    } catch (PDOException $e) {
        $verification_status = 'error';
    }
}
?>

<div class="container mt-5 mb-5 animate-fade-up" style="max-width: 500px;">
    <div class="card shadow-lg border-0">
        <div class="card-header bg-primary text-white text-center p-4">
            <h3 class="fw-bold mb-0"><i class="fas fa-user-check me-2"></i>Voter Verification</h3>
        </div>
        <div class="card-body p-4 text-center">
            <?php if ($verification_status === 'verified'): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle fa-3x mb-3"></i>
                    <h4 class="alert-heading fw-bold">Verified Voter</h4>
                </div>
                <?php if (!empty($voter_data['photo'])): ?>
                    <img src="assets/uploads/voters/<?php echo htmlspecialchars($voter_data['photo']); ?>" class="rounded-circle mb-3 shadow-sm" width="120" height="120" style="object-fit: cover;">
                <?php else: ?>
                    <div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center mx-auto mb-3" style="width: 120px; height: 120px;"><i class="fas fa-user fa-3x"></i></div>
                <?php endif; ?>
                <h4 class="fw-bold"><?php echo htmlspecialchars($voter_data['full_name']); ?></h4>
                <p class="text-muted mb-1">Voter ID: <strong><?php echo htmlspecialchars($voter_data['voter_id']); ?></strong></p>

            <?php elseif ($verification_status === 'not_verified'): ?>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle fa-3x mb-3"></i>
                    <h4 class="alert-heading fw-bold">Status Not Verified</h4>
                    <p>The voter ID <strong><?php echo htmlspecialchars($voter_uid); ?></strong> was found, but the account status is currently '<?php echo htmlspecialchars($voter_data['status']); ?>'.</p>
                </div>
                <h4 class="fw-bold"><?php echo htmlspecialchars($voter_data['full_name']); ?></h4>

            <?php elseif ($verification_status === 'not_found'): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-times-circle fa-3x mb-3"></i>
                    <h4 class="alert-heading fw-bold">Voter Not Found</h4>
                    <p>The provided Voter ID does not match any records in our system.</p>
                </div>

            <?php else: // Error ?>
                <div class="alert alert-danger">
                    <h4 class="alert-heading">System Error</h4>
                    <p>An error occurred while trying to verify the voter. Please try again later.</p>
                </div>
            <?php endif; ?>

            <hr class="my-4">
            <a href="index.php" class="btn btn-outline-primary">Return to Home</a>
        </div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>