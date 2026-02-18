<?php
require_once __DIR__ . '/includes/header.php';

// Handle Actions (Restore, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SESSION['user_id']) && in_array($_SESSION['role'], ['admin', 'superadmin']) && verify_csrf_token($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';

    if ($action === 'bulk_restore') {
        $election_ids = $_POST['election_ids'] ?? [];
        if (!empty($election_ids)) {
            $sanitized_ids = array_map('intval', $election_ids);
            $placeholders = implode(',', array_fill(0, count($sanitized_ids), '?'));
            $stmt = $pdo->prepare("UPDATE elections SET status = 'closed' WHERE id IN ($placeholders)");
            $stmt->execute($sanitized_ids);
            log_action($pdo, 'BULK_RESTORE_ELECTIONS', "Restored election IDs: " . implode(', ', $sanitized_ids));
            set_message('success', count($sanitized_ids) . ' elections have been restored.');
        } else {
            set_message('warning', 'No elections were selected.');
        }
    } elseif ($action === 'bulk_delete') {
        $election_ids = $_POST['election_ids'] ?? [];
        if (!empty($election_ids)) {
            $sanitized_ids = array_map('intval', $election_ids);
            $placeholders = implode(',', array_fill(0, count($sanitized_ids), '?'));

            // 1. Cleanup images
            $stmt = $pdo->prepare("SELECT photo, party_logo FROM candidates WHERE election_id IN ($placeholders)");
            $stmt->execute($sanitized_ids);
            while ($row = $stmt->fetch()) {
                if (!empty($row['photo']) && file_exists("../assets/uploads/candidates/" . $row['photo'])) {
                    @unlink("../assets/uploads/candidates/" . $row['photo']);
                }
                if (!empty($row['party_logo']) && file_exists("../assets/uploads/parties/" . $row['party_logo'])) {
                    @unlink("../assets/uploads/parties/" . $row['party_logo']);
                }
            }

            // 2. Delete records (Explicit deletes for safety, though CASCADE might handle it)
            $pdo->prepare("DELETE FROM votes WHERE election_id IN ($placeholders)")->execute($sanitized_ids);
            $pdo->prepare("DELETE FROM candidates WHERE election_id IN ($placeholders)")->execute($sanitized_ids);
            $pdo->prepare("DELETE FROM election_voters WHERE election_id IN ($placeholders)")->execute($sanitized_ids);
            $pdo->prepare("DELETE FROM elections WHERE id IN ($placeholders)")->execute($sanitized_ids);

            log_action($pdo, 'BULK_DELETE_ELECTIONS', "Permanently deleted election IDs: " . implode(', ', $sanitized_ids));
            set_message('success', count($sanitized_ids) . ' elections have been permanently deleted.');
        } else {
            set_message('warning', 'No elections were selected.');
        }
    } else {
        $election_id = filter_input(INPUT_POST, 'election_id', FILTER_VALIDATE_INT);
        if ($election_id) {
            if ($action === 'restore') {
                $stmt = $pdo->prepare("UPDATE elections SET status = 'closed' WHERE id = ?");
                $stmt->execute([$election_id]);
                log_action($pdo, 'RESTORE_ELECTION', "Restored election ID: $election_id from archive.");
                set_message('success', 'Election has been restored.');
            } elseif ($action === 'delete_permanently') {
                $stmt = $pdo->prepare("DELETE FROM elections WHERE id = ?");
                $stmt->execute([$election_id]);
                log_action($pdo, 'PERMANENT_DELETE_ELECTION', "Permanently deleted election ID: $election_id.");
                set_message('danger', 'Election has been permanently deleted.');
            }
        }
    }
    header('Location: archived_elections.php');
    exit;
}

// Fetch archived elections
try {
    $stmt = $pdo->query("SELECT * FROM elections WHERE status = 'archived' ORDER BY end_time DESC");
    $archived_elections = $stmt->fetchAll();
} catch (PDOException $e) {
    $archived_elections = [];
    set_message('danger', 'Could not fetch archived elections: ' . $e->getMessage());
}
?>

<div class="content-header">
    <h2>Archived Elections</h2>
    <p class="text-muted">View, restore, or permanently delete archived elections.</p>
</div>

<section class="content">
    <div class="card">
        <form action="archived_elections.php" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="election_id" id="singleActionId">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th style="width: 1%;"><input class="form-check-input" type="checkbox" id="selectAll"></th>
                                <th>Title</th>
                                <th>Start Time</th>
                                <th>End Time</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($archived_elections)): ?>
                                <tr>
                                    <td colspan="5" class="text-center">No archived elections found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($archived_elections as $election): ?>
                                    <tr>
                                        <td><input class="form-check-input election-checkbox" type="checkbox" name="election_ids[]" value="<?php echo $election['id']; ?>"></td>
                                        <td><?php echo htmlspecialchars($election['title']); ?></td>
                                        <td><?php echo date('M d, Y h:i A', strtotime($election['start_time'])); ?></td>
                                        <td><?php echo date('M d, Y h:i A', strtotime($election['end_time'])); ?></td>
                                        <td class="text-end">
                                            <button type="button" class="btn btn-sm btn-success" title="Restore" data-bs-toggle="modal" data-bs-target="#restoreElectionModal" data-election-id="<?php echo $election['id']; ?>" data-election-title="<?php echo htmlspecialchars($election['title']); ?>">
                                                <i class="fas fa-undo"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-danger ms-1" data-bs-toggle="modal" data-bs-target="#permanentDeleteModal" data-election-id="<?php echo $election['id']; ?>" data-election-title="<?php echo htmlspecialchars($election['title']); ?>" title="Delete Permanently">
                                                <i class="fas fa-trash-alt"></i> Delete
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php if (!empty($archived_elections)): ?>
            <div class="card-footer bg-light">
                <button type="submit" name="action" value="bulk_restore" class="btn btn-success"><i class="fas fa-undo-alt me-2"></i>Restore Selected</button>
                <button type="submit" name="action" value="bulk_delete" class="btn btn-danger ms-2" onclick="return confirm('Are you sure you want to permanently delete the selected elections? This action cannot be undone.');"><i class="fas fa-trash-alt me-2"></i>Delete Selected</button>
            </div>
            <?php endif; ?>
        </form>
    </div>
</section>

<!-- Restore Election Confirmation Modal -->
<div class="modal fade" id="restoreElectionModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirm Restoration</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to restore the election: <strong id="electionTitleToRestore"></strong>?</p>
                <p class="text-muted small">It will be moved to the "Closed" status.</p>
            </div>
            <div class="modal-footer">
                <form id="restoreElectionForm" action="archived_elections.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="election_id" id="electionIdToRestore">
                    <input type="hidden" name="action" value="restore">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">Yes, Restore</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Permanent Delete Confirmation Modal -->
<div class="modal fade" id="permanentDeleteModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirm Permanent Deletion</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you absolutely sure you want to permanently delete the election: <strong id="electionTitleToDelete"></strong>?</p>
                <p class="text-danger fw-bold">This action cannot be undone and will remove all associated data.</p>
            </div>
            <div class="modal-footer">
                <form id="permanentDeleteForm" action="archived_elections.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="election_id" id="electionIdToDelete">
                    <input type="hidden" name="action" value="delete_permanently">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Yes, Delete Permanently</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('selectAll').addEventListener('change', function(e) {
    document.querySelectorAll('.election-checkbox').forEach(checkbox => {
        checkbox.checked = e.target.checked;
    });
});

const permanentDeleteModal = document.getElementById('permanentDeleteModal');
if (permanentDeleteModal) {
    permanentDeleteModal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        document.getElementById('electionIdToDelete').value = button.getAttribute('data-election-id');
        document.getElementById('electionTitleToDelete').textContent = button.getAttribute('data-election-title');
    });
}

const restoreElectionModal = document.getElementById('restoreElectionModal');
if (restoreElectionModal) {
    restoreElectionModal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        document.getElementById('electionIdToRestore').value = button.getAttribute('data-election-id');
        document.getElementById('electionTitleToRestore').textContent = button.getAttribute('data-election-title');
    });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>