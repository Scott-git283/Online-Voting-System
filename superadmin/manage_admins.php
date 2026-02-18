<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';

// SUPERADMIN ONLY CHECK
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'superadmin') {
    set_message('danger', 'You do not have permission to access this page.');
    header('Location: ../login.php');
    exit;
}

// Handle POST actions (add, edit, delete admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    $user_id = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);

    try {
        if ($action === 'add_admin') {
            $full_name = trim($_POST['full_name']);
            $email = filter_var(trim($_POST['email']), FILTER_VALIDATE_EMAIL);
            $password = $_POST['password'];
            $role = $_POST['role'] === 'superadmin' ? 'superadmin' : 'admin';

            if ($email && $password) {
                $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                $stmt->execute([$email]);
                if ($stmt->fetch()) {
                    set_message('danger', 'An account with this email already exists.');
                } else {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $sql = "INSERT INTO users (full_name, email, password, role, status) VALUES (?, ?, ?, ?, 'verified')";
                    $pdo->prepare($sql)->execute([$full_name, $email, $hashed_password, $role]);
                    log_action($pdo, 'ADD_ADMIN', "Created new admin: $email ($role)");
                    set_message('success', 'New admin account created successfully.');
                }
            } else {
                set_message('danger', 'Invalid email or empty password.');
            }
        } elseif ($action === 'edit_admin' && $user_id) {
            $full_name = trim($_POST['full_name']);
            $email = filter_var(trim($_POST['email']), FILTER_VALIDATE_EMAIL);
            $password = $_POST['password'];

            if ($email) {
                // Check if email exists for OTHER users
                $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $stmt->execute([$email, $user_id]);
                if ($stmt->fetch()) {
                    set_message('danger', 'An account with this email already exists.');
                } else {
                    $sql = "UPDATE users SET full_name = ?, email = ?";
                    $params = [$full_name, $email];
                    
                    if (!empty($password)) {
                        $sql .= ", password = ?";
                        $params[] = password_hash($password, PASSWORD_DEFAULT);
                    }
                    
                    $sql .= " WHERE id = ? AND role IN ('admin', 'superadmin')";
                    $params[] = $user_id;
                    
                    $pdo->prepare($sql)->execute($params);
                    log_action($pdo, 'EDIT_ADMIN', "Updated admin details: $email");
                    set_message('success', 'Admin account updated successfully.');
                }
            } else {
                set_message('danger', 'Invalid email.');
            }
        } elseif ($action === 'update_role' && $user_id) {
            if ($user_id === $_SESSION['user_id']) {
                $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'superadmin'");
                if ($stmt->fetchColumn() <= 1) {
                    throw new Exception('Cannot demote the only superadmin.');
                }
            }
            $new_role = $_POST['role'] === 'superadmin' ? 'superadmin' : 'admin';
            $pdo->prepare("UPDATE users SET role = ? WHERE id = ? AND role IN ('admin', 'superadmin')")->execute([$new_role, $user_id]);
            log_action($pdo, 'UPDATE_ADMIN_ROLE', "Updated role for user ID $user_id to $new_role");
            set_message('success', 'Admin role updated.');
        } elseif ($action === 'delete_admin' && $user_id) {
            if ($user_id === $_SESSION['user_id']) {
                throw new Exception('You cannot delete your own account.');
            }
            $pdo->prepare("DELETE FROM users WHERE id = ? AND role IN ('admin', 'superadmin')")->execute([$user_id]);
            log_action($pdo, 'DELETE_ADMIN', "Deleted admin account with ID: $user_id");
            set_message('danger', 'Admin account has been deleted.');
        }
    } catch (Exception $e) {
        set_message('danger', 'An error occurred: ' . $e->getMessage());
    }

    header('Location: manage_admins.php');
    exit;
}

require_once __DIR__ . '/header.php';

// Fetch all admins and superadmins
try {
    $stmt = $pdo->query("SELECT id, full_name, email, role, created_at FROM users WHERE role IN ('admin', 'superadmin') ORDER BY role DESC, created_at DESC");
    $admins = $stmt->fetchAll();
} catch (PDOException $e) {
    $admins = [];
    set_message('danger', 'Could not fetch admin users: ' . $e->getMessage());
}
?>

<div class="content-header">
    <h2>Manage Administrators</h2>
    <p class="text-muted">Add, edit, or remove admin and superadmin users.</p>
</div>

<section class="content">
    <div class="row">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header"><h4 class="card-title">Current Administrators</h4></div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table>
                            <thead><tr><th>Name</th><th>Email</th><th>Role</th><th class="text-end">Actions</th></tr></thead>
                            <tbody>
                                <?php foreach ($admins as $admin): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($admin['full_name']); ?></td>
                                        <td><?php echo htmlspecialchars($admin['email']); ?></td>
                                        <td>
                                            <form action="manage_admins.php" method="POST" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                                <input type="hidden" name="action" value="update_role">
                                                <input type="hidden" name="user_id" value="<?php echo $admin['id']; ?>">
                                                <select name="role" class="form-select form-select-sm" onchange="this.form.submit()" <?php if ($admin['id'] === $_SESSION['user_id']) echo 'disabled'; ?>>
                                                    <option value="admin" <?php if ($admin['role'] === 'admin') echo 'selected'; ?>>Admin</option>
                                                    <option value="superadmin" <?php if ($admin['role'] === 'superadmin') echo 'selected'; ?>>Superadmin</option>
                                                </select>
                                            </form>
                                        </td>
                                        <td class="text-end">
                                            <?php if ($admin['id'] !== $_SESSION['user_id']): ?>
                                                <button type="button" class="btn btn-sm btn-outline-info me-1" title="Edit Details"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#editAdminModal"
                                                        data-user-id="<?php echo $admin['id']; ?>"
                                                        data-full-name="<?php echo htmlspecialchars($admin['full_name']); ?>"
                                                        data-email="<?php echo htmlspecialchars($admin['email']); ?>">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-danger" title="Delete Admin"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#deleteAdminModal"
                                                        data-user-id="<?php echo $admin['id']; ?>"
                                                        data-user-name="<?php echo htmlspecialchars($admin['full_name']); ?>"
                                                >
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card">
                <div class="card-header"><h4 class="card-title">Add New Admin</h4></div>
                <div class="card-body">
                    <form action="manage_admins.php" method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        <input type="hidden" name="action" value="add_admin">
                        <div class="mb-3"><label for="full_name" class="form-label">Full Name</label><input type="text" class="form-control" id="full_name" name="full_name" required></div>
                        <div class="mb-3"><label for="email" class="form-label">Email</label><input type="email" class="form-control" id="email" name="email" required></div>
                        <div class="mb-3"><label for="password" class="form-label">Password</label><input type="password" class="form-control" id="password" name="password" required></div>
                        <div class="mb-3">
                            <label for="role" class="form-label">Role</label>
                            <select name="role" id="role" class="form-select"><option value="admin">Admin</option><option value="superadmin">Superadmin</option></select>
                        </div>
                        <button type="submit" class="btn btn-primary w-100"><i class="fas fa-plus me-2"></i>Add Admin</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Edit Admin Modal -->
<div class="modal fade" id="editAdminModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Administrator</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form action="manage_admins.php" method="POST" id="editAdminForm">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="action" value="edit_admin">
                    <input type="hidden" name="user_id" id="editAdminId">
                    
                    <div class="mb-3">
                        <label for="editFullName" class="form-label">Full Name</label>
                        <input type="text" class="form-control" id="editFullName" name="full_name" required>
                    </div>
                    <div class="mb-3">
                        <label for="editEmail" class="form-label">Email</label>
                        <input type="email" class="form-control" id="editEmail" name="email" required>
                    </div>
                    <div class="mb-3">
                        <label for="editPassword" class="form-label">New Password <small class="text-muted">(Leave blank to keep current)</small></label>
                        <input type="password" class="form-control" id="editPassword" name="password">
                    </div>
                    
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Delete Admin Modal -->
<div class="modal fade" id="deleteAdminModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirm Deletion</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete the administrator: <strong id="adminNameToDelete"></strong>?</p>
                <p class="text-danger">This action cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <form action="manage_admins.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="action" value="delete_admin">
                    <input type="hidden" name="user_id" id="adminIdToDelete">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Yes, Delete</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const editAdminModal = document.getElementById('editAdminModal');
    if (editAdminModal) {
        editAdminModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            document.getElementById('editAdminId').value = button.getAttribute('data-user-id');
            document.getElementById('editFullName').value = button.getAttribute('data-full-name');
            document.getElementById('editEmail').value = button.getAttribute('data-email');
            document.getElementById('editPassword').value = ''; // Clear password field
        });
    }

    const deleteAdminModal = document.getElementById('deleteAdminModal');
    if (deleteAdminModal) {
        deleteAdminModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const userId = button.getAttribute('data-user-id');
            const userName = button.getAttribute('data-user-name');
            document.getElementById('adminIdToDelete').value = userId;
            document.getElementById('adminNameToDelete').textContent = userName;
        });
    }
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>