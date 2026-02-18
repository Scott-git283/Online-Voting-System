<?php
require_once __DIR__ . '/includes/header.php';

// Get the user ID from the GET request
$user_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$user_id) {
    set_message('danger', 'Invalid User ID.');
    header('Location: manage_voters.php');
    exit;
}

try {
    // Fetch User Details
    $user_stmt = $pdo->prepare("SELECT id, full_name, email FROM users WHERE id = ?");
    $user_stmt->execute([$user_id]);
    $user = $user_stmt->fetch();

    if (!$user) {
        set_message('danger', 'User not found.');
        header('Location: manage_voters.php');
        exit;
    }

    // Fetch Activity Logs for the user
    $activity_stmt = $pdo->prepare("
        SELECT l.* FROM audit_logs l
        WHERE l.user_id = ?
        ORDER BY l.created_at DESC
    ");
    $activity_stmt->execute([$user_id]);
    $activity_logs = $activity_stmt->fetchAll();

} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
    $activity_logs = [];
}
?>

<div class="content-header">
    <h2>User Activity: <?php echo htmlspecialchars($user['full_name']); ?></h2>
    <p class="text-muted">Track the actions performed by this user.</p>
</div>

<section class="content">
    <div class="card">
        <div class="card-body">
            <h5 class="mb-4">Activity Timeline</h5>
            <ul class="list-group list-group-flush">
                <?php if (empty($activity_logs)): ?>
                    <li class="list-group-item text-center">No activity logs found for this user.</li>
                <?php else: ?>
                    <?php foreach ($activity_logs as $log): ?>
                        <li class="list-group-item">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <strong><?php echo htmlspecialchars($log['action']); ?></strong>
                                    <br>
                                    <small class="text-muted"><?php echo htmlspecialchars($log['details']); ?></small>
                                </div>
                                <div class="text-end">
                                    <small class="text-muted"><?php echo date('M d, Y h:i A', strtotime($log['created_at'])); ?></small>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</section>

<div class="mt-4">
    <a href="manage_voters.php" class="btn btn-secondary"><i class="fas fa-arrow-left me-2"></i>Back to Voter List</a>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>


<style>
.list-group-item {
    border: 1px solid rgba(0,0,0,.125);
    border-radius: 0; /* Remove default rounded borders */
}

.list-group-item:first-child {
    border-top-left-radius: 0;
    border-top-right-radius: 0;
}
</style>