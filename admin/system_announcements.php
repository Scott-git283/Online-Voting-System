<?php
require_once __DIR__ . '/includes/header.php';

// Handle Add/Edit/Delete/Toggle Status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

    try {
        if ($action === 'add' || $action === 'edit') {
            $title = trim($_POST['title'] ?? '');
            $content = trim($_POST['content'] ?? '');
            $type = $_POST['type'] ?? 'info';
            $status = $_POST['status'] ?? 'active';

            if (empty($title) || empty($content)) {
                set_message('danger', 'Title and content are required.');
            } else {
                if ($action === 'add') {
                    $stmt = $pdo->prepare("INSERT INTO announcements (title, content, type, status) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$title, $content, $type, $status]);
                    log_action($pdo, 'ADD_ANNOUNCEMENT', "Added announcement: $title");
                    set_message('success', 'Announcement added successfully.');
                } else {
                    $stmt = $pdo->prepare("UPDATE announcements SET title = ?, content = ?, type = ?, status = ? WHERE id = ?");
                    $stmt->execute([$title, $content, $type, $status, $id]);
                    log_action($pdo, 'EDIT_ANNOUNCEMENT', "Updated announcement ID: $id");
                    set_message('success', 'Announcement updated successfully.');
                }
            }
        } elseif ($action === 'delete' && $id) {
            $stmt = $pdo->prepare("DELETE FROM announcements WHERE id = ?");
            $stmt->execute([$id]);
            log_action($pdo, 'DELETE_ANNOUNCEMENT', "Deleted announcement ID: $id");
            set_message('success', 'Announcement deleted successfully.');
        }
    } catch (PDOException $e) {
        set_message('danger', 'Database error: ' . $e->getMessage());
    }
    header('Location: system_announcements.php');
    exit;
}

// Fetch all announcements
$announcements = $pdo->query("SELECT * FROM announcements ORDER BY created_at DESC")->fetchAll();
?>

<div class="content-header d-flex justify-content-between align-items-center">
    <div>
        <h2>System Announcements</h2>
        <p class="text-muted">Manage site-wide announcements for voters.</p>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#announcementModal" onclick="resetForm()"><i class="fas fa-plus me-2"></i>New Announcement</button>
</div>

<section class="content">
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Content</th>
                            <th class="text-center">Type</th>
                            <th class="text-center">Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($announcements)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">No announcements found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($announcements as $item): ?>
                                <tr>
                                    <td class="fw-bold"><?php echo htmlspecialchars($item['title']); ?></td>
                                    <td><?php echo htmlspecialchars(substr($item['content'], 0, 80)) . '...'; ?></td>
                                    <td class="text-center"><span class="badge bg-<?php echo $item['type']; ?>"><?php echo ucfirst($item['type']); ?></span></td>
                                    <td class="text-center"><span class="badge bg-<?php echo $item['status'] === 'active' ? 'success' : 'secondary'; ?>"><?php echo ucfirst($item['status']); ?></span></td>
                                    <td class="text-end">
                                        <button class="btn btn-sm btn-outline-info me-1" onclick='editAnnouncement(<?php echo json_encode($item); ?>)' data-bs-toggle="modal" data-bs-target="#announcementModal"><i class="fas fa-edit"></i></button>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure?');">
                                            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $item['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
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

<!-- Announcement Modal -->
<div class="modal fade" id="announcementModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">New Announcement</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="action" id="formAction" value="add">
                    <input type="hidden" name="id" id="announcementId">
                    
                    <div class="mb-3"><label for="title" class="form-label">Title</label><input type="text" class="form-control" id="title" name="title" required></div>
                    <div class="mb-3"><label for="content" class="form-label">Content</label><textarea class="form-control" id="content" name="content" rows="5" required></textarea></div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="type" class="form-label">Type</label>
                            <select name="type" id="type" class="form-select">
                                <option value="info">Info (Blue)</option>
                                <option value="success">Success (Green)</option>
                                <option value="warning">Warning (Yellow)</option>
                                <option value="danger">Danger (Red)</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="status" class="form-label">Status</label>
                            <select name="status" id="status" class="form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Announcement</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function resetForm() {
    document.getElementById('modalTitle').innerText = 'New Announcement';
    document.getElementById('formAction').value = 'add';
    document.getElementById('announcementId').value = '';
    document.getElementById('title').value = '';
    document.getElementById('content').value = '';
    document.getElementById('type').value = 'info';
    document.getElementById('status').value = 'active';
}

function editAnnouncement(item) {
    document.getElementById('modalTitle').innerText = 'Edit Announcement';
    document.getElementById('formAction').value = 'edit';
    document.getElementById('announcementId').value = item.id;
    document.getElementById('title').value = item.title;
    document.getElementById('content').value = item.content;
    document.getElementById('type').value = item.type;
    document.getElementById('status').value = item.status;
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>