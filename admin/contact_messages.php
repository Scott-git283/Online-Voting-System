<?php
require_once __DIR__ . '/includes/header.php';

// Handle Delete Action
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (verify_csrf_token($_POST['csrf_token'] ?? '')) {
        // Single Delete
        if (isset($_POST['delete_id'])) {
            $delete_id = (int)$_POST['delete_id'];
            try {
                $stmt = $pdo->prepare("DELETE FROM contact_messages WHERE id = ?");
                $stmt->execute([$delete_id]);
                set_message('success', 'Message deleted successfully.');
                log_action($pdo, 'DELETE_MESSAGE', "Deleted contact message ID: $delete_id");
            } catch (PDOException $e) {
                set_message('danger', 'Database error: ' . $e->getMessage());
            }
        } 
        // Toggle Read Status (Single)
        elseif (isset($_POST['toggle_read_id'])) {
            $id = (int)$_POST['toggle_read_id'];
            try {
                // Fetch current status to toggle it
                $stmt = $pdo->prepare("SELECT is_read FROM contact_messages WHERE id = ?");
                $stmt->execute([$id]);
                $current = $stmt->fetchColumn();
                $new_status = $current ? 0 : 1;
                
                $pdo->prepare("UPDATE contact_messages SET is_read = ? WHERE id = ?")->execute([$new_status, $id]);
                set_message('success', 'Message marked as ' . ($new_status ? 'read' : 'unread') . '.');
            } catch (PDOException $e) { set_message('danger', 'Database error: ' . $e->getMessage()); }
        }
        // Bulk Delete
        elseif (isset($_POST['bulk_delete']) && !empty($_POST['message_ids'])) {
            $ids = array_map('intval', $_POST['message_ids']);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            try {
                $stmt = $pdo->prepare("DELETE FROM contact_messages WHERE id IN ($placeholders)");
                $stmt->execute($ids);
                set_message('success', count($ids) . ' messages deleted successfully.');
                log_action($pdo, 'BULK_DELETE_MESSAGES', "Deleted message IDs: " . implode(',', $ids));
            } catch (PDOException $e) {
                set_message('danger', 'Database error: ' . $e->getMessage());
            }
        }
        // Bulk Mark Read
        elseif (isset($_POST['bulk_mark_read']) && !empty($_POST['message_ids'])) {
            $ids = array_map('intval', $_POST['message_ids']);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            try {
                $stmt = $pdo->prepare("UPDATE contact_messages SET is_read = 1 WHERE id IN ($placeholders)");
                $stmt->execute($ids);
                set_message('success', count($ids) . ' messages marked as read.');
            } catch (PDOException $e) { set_message('danger', 'Database error: ' . $e->getMessage()); }
        }
    } else {
        set_message('danger', 'Security validation failed.');
    }
    header('Location: contact_messages.php');
    exit;
}

$status_filter = $_GET['status'] ?? '';

// Fetch Messages
try {
    $sql = "SELECT * FROM contact_messages";
    if ($status_filter === 'new') {
        $sql .= " WHERE reply IS NULL OR reply = ''";
    } elseif ($status_filter === 'replied') {
        $sql .= " WHERE reply IS NOT NULL AND reply != ''";
    } elseif ($status_filter === 'read') {
        $sql .= " WHERE is_read = 1 AND (reply IS NULL OR reply = '')";
    }
    $sql .= " ORDER BY created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $messages = $stmt->fetchAll();
} catch (PDOException $e) {
    $messages = [];
    set_message('danger', 'Database error: ' . $e->getMessage());
}
?>

<div class="content-header d-flex justify-content-between align-items-center animate-fade-in-up">
    <div>
        <h2><i class="fas fa-envelope-open-text me-2"></i>Contact Messages</h2>
        <p class="text-muted">View messages sent by users via the contact form.</p>
    </div>
    <div class="d-flex gap-2">
        <form method="GET" class="d-flex align-items-center">
            <select name="status" class="form-select" onchange="this.form.submit()" style="width: auto;">
                <option value="">All Messages</option>
                <option value="new" <?php if ($status_filter == 'new') echo 'selected'; ?>>New</option>
                <option value="read" <?php if ($status_filter == 'read') echo 'selected'; ?>>Read</option>
                <option value="replied" <?php if ($status_filter == 'replied') echo 'selected'; ?>>Replied</option>
            </select>
        </form>
        <a href="export_contact_messages.php?status=<?php echo urlencode($status_filter); ?>" class="btn btn-success"><i class="fas fa-file-csv me-1"></i> Export CSV</a>
    </div>
</div>

<section class="content animate-fade-in-up delay-100">
    <div class="card">
        <form method="POST" id="bulkForm">
        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
        <div class="card-body">
            <div class="table-responsive">
                <table id="messagesTable" class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th style="width: 1%;"><input class="form-check-input" type="checkbox" id="selectAll"></th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Message</th>
                            <th>Reply</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($messages)): ?>
                            <tr><td colspan="8" class="text-center text-muted py-4">No messages found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($messages as $msg): ?>
                                <tr>
                                    <td><input class="form-check-input message-checkbox" type="checkbox" name="message_ids[]" value="<?php echo $msg['id']; ?>"></td>
                                    <td class="text-nowrap small text-muted"><?php echo date('M d, Y H:i', strtotime($msg['created_at'])); ?></td>
                                    <td>
                                        <?php if (!empty($msg['reply'])): ?>
                                            <span class="badge bg-success">Replied</span>
                                        <?php elseif (!empty($msg['is_read'])): ?>
                                            <span class="badge bg-secondary">Read</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">New</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="fw-bold"><?php echo htmlspecialchars($msg['name']); ?></td>
                                    <td><a href="mailto:<?php echo htmlspecialchars($msg['email']); ?>"><?php echo htmlspecialchars($msg['email']); ?></a></td>
                                    <td>
                                        <div style="max-width: 300px; white-space: pre-wrap;"><?php echo htmlspecialchars($msg['message']); ?></div>
                                    </td>
                                    <td>
                                         <?php if (!empty($msg['reply'])): ?>
                                            <div class="text-success small"><i class="fas fa-check me-1"></i> Replied</div>
                                            <div style="max-width: 200px; white-space: pre-wrap; font-size: 0.85rem;" class="text-muted mt-1"><?php echo htmlspecialchars($msg['reply']); ?></div>
                                         <?php else: ?>
                                            <button class="btn btn-sm btn-outline-info reply-btn" data-message-id="<?php echo $msg['id']; ?>" data-bs-toggle="modal" data-bs-target="#replyModal">Reply</button>
                                         <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <button type="submit" name="toggle_read_id" value="<?php echo $msg['id']; ?>" class="btn btn-sm btn-outline-secondary me-1" title="<?php echo !empty($msg['is_read']) ? 'Mark as Unread' : 'Mark as Read'; ?>">
                                            <i class="fas fa-<?php echo !empty($msg['is_read']) ? 'envelope' : 'envelope-open'; ?>"></i>
                                        </button>
                                        <button type="submit" name="delete_id" value="<?php echo $msg['id']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure you want to delete this message?');" title="Delete"><i class="fas fa-trash"></i></button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if (!empty($messages)): ?>
            <div class="mt-3">
                <button type="submit" name="bulk_mark_read" class="btn btn-secondary btn-sm me-1"><i class="fas fa-envelope-open me-1"></i> Mark Read</button>
                <button type="submit" name="bulk_delete" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure you want to delete selected messages?');"><i class="fas fa-trash me-1"></i> Delete Selected</button>
            </div>
            <?php endif; ?>
        </div>
        </form>
    </div>
</section>

<!-- Reply Modal -->
<div class="modal fade" id="replyModal" tabindex="-1" aria-labelledby="replyModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="replyModalLabel">Reply to Message</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="replyForm" method="POST" action="reply_contact_message.php">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="message_id" id="messageId">
                    <div class="mb-3">
                        <label for="replyMessage" class="form-label">Reply Message</label>
                        <textarea class="form-control" id="replyMessage" name="replyMessage" rows="4" required></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Send Reply</button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    if ($.fn.DataTable) {
        $('#messagesTable').DataTable({
            "order": [[ 0, "desc" ]],
            "pageLength": 10,
            "language": { "search": "Search messages:" }
        });
    }

    // Reply button click event
    $(document).on('click', '.reply-btn', function() {
        var messageId = $(this).data('message-id');
        $('#messageId').val(messageId);
        $('#replyMessage').val(''); // Clear previous message
    });

    // Select All Checkbox
    $('#selectAll').on('change', function() {
        $('.message-checkbox').prop('checked', this.checked);
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>