<?php
require_once __DIR__ . '/includes/header.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    header("Location: ../login.php");
    exit;
}

// Handle Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    if (verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $delete_id = (int)$_POST['delete_id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM newsletter_history WHERE id = ?");
            $stmt->execute([$delete_id]);
            set_message('success', 'Newsletter record deleted.');
        } catch (PDOException $e) {
            set_message('danger', 'Database error: ' . $e->getMessage());
        }
    }
    header('Location: newsletter_history.php');
    exit;
}

// Fetch history
try {
    $stmt = $pdo->query("
        SELECT h.*, u.full_name as sender_name 
        FROM newsletter_history h 
        LEFT JOIN users u ON h.sent_by = u.id 
        ORDER BY h.created_at DESC
    ");
    $history = $stmt->fetchAll();
} catch (PDOException $e) {
    $history = [];
    set_message('danger', 'Database error: ' . $e->getMessage());
}
?>

<div class="content-header d-flex justify-content-between align-items-center">
    <div>
        <h2>Newsletter History</h2>
        <p class="text-muted">View previously sent newsletters.</p>
    </div>
    <a href="newsletter.php" class="btn btn-primary"><i class="fas fa-paper-plane me-2"></i>Send New</a>
</div>

<section class="content">
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Date Sent</th>
                            <th>Subject</th>
                            <th>Status</th>
                            <th>Recipients</th>
                            <th>Sent By</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($history)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">No newsletters sent yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($history as $item): ?>
                                <tr>
                                    <td><?php echo date('M d, Y H:i', strtotime($item['created_at'])); ?></td>
                                    <td class="fw-bold"><?php echo htmlspecialchars($item['subject']); ?></td>
                                    <td>
                                        <?php if (($item['status'] ?? 'sent') === 'draft'): ?>
                                            <span class="badge bg-secondary">Draft</span>
                                        <?php else: ?>
                                            <span class="badge bg-success">Sent</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge bg-info text-dark"><?php echo $item['recipient_count']; ?></span></td>
                                    <td><?php echo htmlspecialchars($item['sender_name'] ?? 'Unknown'); ?></td>
                                    <td class="text-end">
                                        <?php if (($item['status'] ?? 'sent') === 'draft'): ?>
                                            <a href="newsletter.php?id=<?php echo $item['id']; ?>" class="btn btn-sm btn-outline-warning me-1"><i class="fas fa-edit"></i> Edit</a>
                                        <?php endif; ?>
                                        <button class="btn btn-sm btn-outline-primary view-btn" 
                                                data-subject="<?php echo htmlspecialchars($item['subject']); ?>"
                                                data-message="<?php echo htmlspecialchars($item['message']); ?>"
                                                data-bs-toggle="modal" data-bs-target="#viewMessageModal">
                                            <i class="fas fa-eye"></i> View
                                        </button>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this record?');">
                                            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                            <input type="hidden" name="delete_id" value="<?php echo $item['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger ms-1"><i class="fas fa-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<!-- View Message Modal -->
<div class="modal fade" id="viewMessageModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalSubject"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body bg-light p-4 rounded-bottom" id="modalBody" style="min-height: 200px; overflow-y: auto;">
                <!-- Content injected via JS -->
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.view-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('modalSubject').textContent = this.dataset.subject;
            document.getElementById('modalBody').innerHTML = this.dataset.message; // HTML content
        });
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>