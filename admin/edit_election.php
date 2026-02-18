<?php
// This logic must run before any HTML output to prevent "headers already sent" errors.
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// 1. Get ID and fetch election data
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    set_message('danger', 'Invalid Election ID.');
    header('Location: dashboard.php');
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT * FROM elections WHERE id = ?");
    $stmt->execute([$id]);
    $election = $stmt->fetch();

    if (!$election) {
        set_message('danger', 'Election not found.');
        header('Location: dashboard.php');
        exit;
    }
} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
    header('Location: dashboard.php');
    exit;
}

$is_readonly = ($election['status'] === 'active' || $election['status'] === 'closed');

// 2. Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !$is_readonly) {
    // CSRF Check
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        set_message('danger', 'Security validation failed. Please try again.');
        header("Location: edit_election.php?id=" . $id);
        exit;
    }

    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $start_time = $_POST['start_time'];
    $end_time = $_POST['end_time'];
    $status = $_POST['status'];

    // Validation
    if (empty($title) || empty($start_time) || empty($end_time) || empty($status)) {
        set_message('danger', 'Please fill in all required fields.');
    } elseif (strtotime($start_time) >= strtotime($end_time)) {
        set_message('danger', 'End time must be after the start time.');
    } else {
        try {
            // Check for overlapping elections, excluding the current one
            $overlap_stmt = $pdo->prepare("SELECT title FROM elections WHERE (start_time < :end_time) AND (end_time > :start_time) AND id != :id LIMIT 1");
            $overlap_stmt->execute([
                ':start_time' => $start_time, 
                ':end_time' => $end_time,
                ':id' => $id
            ]);
            
            if ($conflicting_election = $overlap_stmt->fetch()) {
                set_message('danger', 'The selected date range overlaps with another election: "' . htmlspecialchars($conflicting_election['title']) . '".');
            } else {
                $sql = "UPDATE elections SET title = ?, description = ?, start_time = ?, end_time = ?, status = ? WHERE id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$title, $description, $start_time, $end_time, $status, $id]);

                set_message('success', 'Election updated successfully!');
                header("Location: dashboard.php");
                exit;
            }
        } catch (PDOException $e) {
            set_message('danger', 'Database error: ' . $e->getMessage());
        }
    }
    // Redirect to self to show messages
    header("Location: edit_election.php?id=" . $id);
    exit;
}

// Format dates for datetime-local input
$start_time_formatted = date('Y-m-d\TH:i', strtotime($election['start_time']));
$end_time_formatted = date('Y-m-d\TH:i', strtotime($election['end_time']));
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

<div class="content-header animate-fade-in-up">
    <h2><i class="fas fa-edit me-2"></i>Edit Election</h2>
</div>

<section class="content">
    <div class="card animate-fade-in-up delay-100">
        <div class="card-body">
            <?php if ($is_readonly): ?>
                <div class="alert alert-warning">
                    <i class="fas fa-lock me-2"></i> This election is currently active or closed and is in view-only mode. Details cannot be modified.
                </div>
            <?php endif; ?>
            <form action="edit_election.php?id=<?php echo $id; ?>" method="POST" id="editElectionForm">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                
                <div class="mb-3">
                    <label for="title" class="form-label"><i class="fas fa-heading me-2 text-muted"></i>Election Title</label>
                    <input type="text" class="form-control" id="title" name="title" value="<?php echo htmlspecialchars($election['title']); ?>" <?php if ($is_readonly) echo 'disabled'; ?> required>
                </div>

                <div class="mb-3">
                    <label for="description" class="form-label"><i class="fas fa-align-left me-2 text-muted"></i>Description</label>
                    <textarea class="form-control" id="description" name="description" rows="3" <?php if ($is_readonly) echo 'disabled'; ?>><?php echo htmlspecialchars($election['description']); ?></textarea>
                </div>

                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label for="start_time" class="form-label"><i class="fas fa-play-circle me-2 text-muted"></i>Start Time</label>
                        <input type="datetime-local" class="form-control" id="start_time" name="start_time" value="<?php echo $start_time_formatted; ?>" <?php if ($is_readonly) echo 'disabled'; ?> required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="end_time" class="form-label"><i class="fas fa-stop-circle me-2 text-muted"></i>End Time</label>
                        <input type="datetime-local" class="form-control" id="end_time" name="end_time" value="<?php echo $end_time_formatted; ?>" <?php if ($is_readonly) echo 'disabled'; ?> required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="status" class="form-label"><i class="fas fa-info-circle me-2 text-muted"></i>Status</label>
                        <select class="form-select" id="status" name="status" <?php if ($is_readonly) echo 'disabled'; ?> required>
                            <option value="draft" <?php if ($election['status'] == 'draft') echo 'selected'; ?>>Draft</option>
                            <option value="upcoming" <?php if ($election['status'] == 'upcoming') echo 'selected'; ?>>Upcoming</option>
                            <option value="active" <?php if ($election['status'] == 'active') echo 'selected'; ?>>Active</option>
                            <option value="closed" <?php if ($election['status'] == 'closed') echo 'selected'; ?>>Closed</option>
                            <option value="archived" <?php if ($election['status'] == 'archived') echo 'selected'; ?>>Archived</option>
                        </select>
                    </div>
                </div>

                <div class="mt-3">
                    <?php if (!$is_readonly): ?>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i>Update Election</button>
                    <?php endif; ?>
                    <a href="reports.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</section>

<!-- Activate Confirmation Modal -->
<div class="modal fade" id="activateConfirmationModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirm Election Activation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to activate this election?</p>
                <p class="text-warning small">Once an election is active, its main details cannot be changed. This action is irreversible.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="confirmActivateBtn">Yes, Activate</button>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const editElectionForm = document.getElementById('editElectionForm');
    const statusSelect = document.getElementById('status');
    const originalStatus = '<?php echo $election['status']; ?>';

    editElectionForm.addEventListener('submit', function(event) {
        if (statusSelect.value === 'active' && originalStatus !== 'active') {
            event.preventDefault(); // Stop the form submission
            const confirmationModal = new bootstrap.Modal(document.getElementById('activateConfirmationModal'));
            confirmationModal.show();
        }
    });

    document.getElementById('confirmActivateBtn').addEventListener('click', function() {
        editElectionForm.submit(); // Manually submit the form after confirmation
    });
});
</script>