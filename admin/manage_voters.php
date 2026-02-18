<?php
// This logic must run before any HTML output to prevent "headers already sent" errors.
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

// Handle Actions (Approve, Reject, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // We must verify the user is an admin before processing any POST data.
    if (isset($_SESSION['user_id']) && in_array($_SESSION['role'], ['admin', 'superadmin'])) {
        if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
            set_message('danger', 'Security validation failed.');
            header("Location: manage_voters.php");
            exit;
        }
        $action = $_POST['action'] ?? '';

        if ($action === 'bulk_approve') {
            $user_ids = $_POST['user_ids'] ?? [];
            if (!empty($user_ids)) {
                $sanitized_ids = array_map('intval', $user_ids);
                $placeholders = implode(',', array_fill(0, count($sanitized_ids), '?'));

                // Fetch users for email notifications
                $user_stmt = $pdo->prepare("SELECT full_name, email FROM users WHERE id IN ($placeholders)");
                $user_stmt->execute($sanitized_ids);
                $users_to_notify = $user_stmt->fetchAll();

                // Update statuses in a single query
                $update_stmt = $pdo->prepare("UPDATE users SET status = 'verified' WHERE id IN ($placeholders)");
                $update_stmt->execute($sanitized_ids);

                // Send email notifications
                foreach ($users_to_notify as $user) {
                    $to = $user['email'];
                    $subject = "Your Account has been Approved!";
                    $message = "Hello " . $user['full_name'] . ",\n\nYour registration for the Online Voting System has been approved. You can now log in and participate in active elections.\n\nThank you,\nThe Admin Team";
                    $headers = "From: noreply@votesecure.com\r\n";
                    @mail($to, $subject, $message, $headers);
                }

                set_message('success', count($sanitized_ids) . ' voters approved successfully.');
                log_action($pdo, 'Bulk Approve Voters', "Approved user IDs: " . implode(', ', $sanitized_ids));
            }
        } elseif (isset($_POST['user_id']) || isset($_GET['user_id'])) {
            $user_id = (int)($_POST['user_id'] ?? $_GET['user_id'] ?? 0);
            if ($action === 'approve') {
                $user_stmt = $pdo->prepare("SELECT full_name, email FROM users WHERE id = ?");
                $user_stmt->execute([$user_id]);
                if ($user = $user_stmt->fetch()) {
                    $pdo->prepare("UPDATE users SET status = 'verified' WHERE id = ?")->execute([$user_id]);
                    $to = $user['email'];
                    $subject = "Your Account has been Approved";
                    $message = "Hello " . $user['full_name'] . ",\n\nYour registration for the Online Voting System has been approved. You can now log in and participate in active elections.\n\nThank you,\nThe Admin Team";
                    $headers = "From: noreply@votesecure.com\r\n";
                    @mail($to, $subject, $message, $headers);
                    set_message('success', 'Voter approved and notified.');
                    log_action($pdo, 'Approve Voter', "Approved user ID: $user_id");
                }
            } elseif ($action === 'reject_voter') {
                $reason = trim($_POST['rejection_reason'] ?? '');
                $pdo->prepare("UPDATE users SET status = 'rejected', rejection_reason = ? WHERE id = ?")->execute([$reason, $user_id]);
                
                // Notify user via email
                $user_stmt = $pdo->prepare("SELECT full_name, email FROM users WHERE id = ?");
                $user_stmt->execute([$user_id]);
                if ($user = $user_stmt->fetch()) {
                    $to = $user['email'];
                    $subject = "Registration Rejected";
                    $message = "Hello " . $user['full_name'] . ",\n\nYour registration has been rejected.\nReason: " . $reason . "\n\nIf you believe this is an error, please contact the administrator.";
                    $headers = "From: noreply@votesecure.com\r\n";
                    @mail($to, $subject, $message, $headers);
                }

                set_message('warning', 'Voter rejected.');
                log_action($pdo, 'Reject Voter', "Rejected user ID: $user_id. Reason: $reason");
            } elseif ($action === 'reject') {
                $pdo->prepare("UPDATE users SET status = 'rejected' WHERE id = ?")->execute([$user_id]);
                set_message('warning', 'Voter rejected.');
                log_action($pdo, 'Reject Voter', "Rejected user ID: $user_id");
            } elseif ($action === 'delete') {
                $stmt = $pdo->prepare("SELECT photo FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                if ($photo = $stmt->fetchColumn()) {
                    if (file_exists("../assets/uploads/voters/$photo")) {
                        unlink("../assets/uploads/voters/$photo");
                    }
                }
                $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$user_id]);
                set_message('danger', 'Voter deleted.');
                log_action($pdo, 'Delete Voter', "Deleted user ID: $user_id");
            }
        }
        header("Location: manage_voters.php");
        exit;
    }
}

require_once 'includes/header.php';

// Pagination variables for registered voters
$limit = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';

// Fetch Pending Voters
try {
    // Check audit logs to see if a pending user was previously rejected
    $stmt = $pdo->query("
        SELECT u.*, 
               (SELECT COUNT(*) FROM audit_logs a WHERE a.user_id = u.id AND a.action = 'Reject Voter') as rejection_count 
        FROM users u 
        WHERE u.role = 'voter' AND u.status = 'pending' 
        ORDER BY u.created_at DESC
    ");
    $pending_voters = $stmt->fetchAll();
    // Count re-applications
    $reapplication_count = count(array_filter($pending_voters, fn($v) => $v['rejection_count'] > 0));
} catch (PDOException $e) {
    $pending_voters = [];
}

// Fetch Verified/Rejected Voters
try {
    $params = [];
    $where_clauses = [];

    if (!empty($search)) {
        $where_clauses[] = "(full_name LIKE :search OR email LIKE :search OR voter_id LIKE :search)";
        $params[':search'] = '%' . $search . '%';
    }

    if (!empty($status_filter)) {
        $where_clauses[] = "status = :status";
        $params[':status'] = $status_filter;
    }

    $where_sql = count($where_clauses) > 0 ? ' AND ' . implode(' AND ', $where_clauses) : '';

    // Get total count for pagination
    $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'voter' AND status != 'pending' " . $where_sql);
    $count_stmt->execute($params);
    $total_voters = $count_stmt->fetchColumn();
    $total_pages = ceil($total_voters / $limit);

    // Fetch paginated results
    $other_voters_sql = "SELECT * FROM users WHERE role = 'voter' AND status != 'pending' " . $where_sql . " ORDER BY created_at DESC LIMIT $limit OFFSET $offset";
    $stmt = $pdo->prepare($other_voters_sql);
    $stmt->execute($params);
    $other_voters = $stmt->fetchAll();
} catch (PDOException $e) {
    $other_voters = [];
    $total_pages = 0;
}
?>

<div class="content-header animate-fade-in-up">
    <div class="d-flex justify-content-between align-items-center">
        <h2><i class="fas fa-users-cog me-2"></i>Manage Voters</h2>
    </div>
</div>

<!-- Pending Approvals Section -->
<section class="content">
<div class="card mb-4 border-warning animate-fade-in-up delay-100">
    <div class="card-header bg-warning text-dark fw-bold">
        <div class="d-flex justify-content-between align-items-center">
            <span><i class="fas fa-user-clock me-2"></i>Pending Approvals</span>
            <?php if($reapplication_count > 0): ?><span class="badge bg-danger text-white"><?php echo $reapplication_count; ?> Re-applications</span><?php endif; ?>
        </div>
    </div>
    <div class="card-body p-0">
        <form method="POST" id="bulkApproveForm">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3" style="width: 1%;"><input class="form-check-input" type="checkbox" id="selectAllPending"></th>
                            <th>Photo</th>
                            <th>Name</th>
                            <th>Voter ID</th>
                            <th>Email</th>
                            <th>Registered</th>
                            <th class="text-end pe-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($pending_voters)): ?>
                            <tr><td colspan="7" class="text-center py-3 text-muted">No pending registrations.</td></tr>
                        <?php else: ?>
                            <?php foreach ($pending_voters as $voter): ?>
                            <tr>
                                <td class="ps-3"><input class="form-check-input pending-checkbox" type="checkbox" name="user_ids[]" value="<?php echo $voter['id']; ?>"></td>
                                <td>
                                    <?php if (!empty($voter['photo'])): ?>
                                        <img src="../assets/uploads/voters/<?php echo htmlspecialchars($voter['photo']); ?>" class="rounded-circle" width="40" height="40" style="object-fit: cover;">
                                    <?php else: ?>
                                        <div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;"><i class="fas fa-user"></i></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php echo htmlspecialchars($voter['full_name']); ?>
                                    <?php if ($voter['rejection_count'] > 0): ?>
                                        <span class="badge bg-info text-dark ms-1" title="User has re-applied after rejection">Re-applied</span>
                                    <?php endif; ?>
                                    <?php if (!empty($voter['previous_data'])): ?>
                                        <button type="button" class="btn btn-xs btn-outline-primary ms-1" 
                                                data-bs-toggle="modal" data-bs-target="#compareDataModal"
                                                data-new-name="<?php echo htmlspecialchars($voter['full_name']); ?>"
                                                data-new-id="<?php echo htmlspecialchars($voter['voter_id']); ?>"
                                                data-new-email="<?php echo htmlspecialchars($voter['email']); ?>"
                                                data-old='<?php echo htmlspecialchars($voter['previous_data'], ENT_QUOTES, 'UTF-8'); ?>'>
                                            <i class="fas fa-exchange-alt me-1"></i>Compare
                                        </button>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($voter['voter_id']); ?></td>
                                <td><?php echo htmlspecialchars($voter['email']); ?></td>
                                <td><?php echo date('M d, Y', strtotime($voter['created_at'])); ?></td>
                                <td class="text-end pe-3">
                                    <button type="submit" name="action" value="approve" formaction="manage_voters.php?action=approve&user_id=<?php echo $voter['id']; ?>" class="btn btn-sm btn-success" title="Approve"><i class="fas fa-check"></i></button>
                                    <button type="button" class="btn btn-sm btn-danger" title="Reject" 
                                            data-bs-toggle="modal" data-bs-target="#rejectVoterModal" 
                                            data-user-id="<?php echo $voter['id']; ?>" 
                                            data-user-name="<?php echo htmlspecialchars($voter['full_name']); ?>">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if (!empty($pending_voters)): ?>
            <div class="card-footer bg-light">
                <button type="submit" name="action" value="bulk_approve" class="btn btn-success"><i class="fas fa-check-double me-2"></i>Approve Selected</button>
            </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- All Voters List -->
<div class="card animate-fade-in-up delay-200">
    <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="fas fa-users me-2"></i>Registered Voters</span>
        <!-- Filter Form -->
        <form method="GET" class="d-flex gap-2 align-items-center">
            <input type="text" name="search" class="form-control form-control-sm" placeholder="Search name, email, ID..." value="<?php echo htmlspecialchars($search); ?>">
            <select name="status" class="form-select form-select-sm" style="width: 150px;">
                <option value="">All Statuses</option>
                <option value="verified" <?php if ($status_filter == 'verified') echo 'selected'; ?>>Verified</option>
                <option value="rejected" <?php if ($status_filter == 'rejected') echo 'selected'; ?>>Rejected</option>
            </select>
            <button type="submit" class="btn btn-sm btn-primary" title="Filter"><i class="fas fa-filter"></i></button>
            <?php if ($search || $status_filter): ?>
                <a href="manage_voters.php" class="btn btn-sm btn-secondary" title="Clear Filters"><i class="fas fa-times"></i></a>
            <?php endif; ?>
            <div class="vr mx-1"></div>
            <a href="print_voters.php?<?php echo http_build_query($_GET); ?>" target="_blank" class="btn btn-sm btn-outline-dark" title="Export to PDF"><i class="fas fa-file-pdf"></i></a>
            <a href="export_voters.php?<?php echo http_build_query($_GET); ?>" class="btn btn-sm btn-outline-success" title="Export to CSV"><i class="fas fa-file-csv"></i></a>
        </form>
    </div>
    <div class="card-body p-0">
        <form action="bulk_print_ids.php" method="POST" target="_blank" id="bulkPrintForm">
        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3" style="width: 1%;"><input class="form-check-input" type="checkbox" id="selectAllRegistered"></th>
                        <th>Photo</th>
                        <th>Name</th>
                        <th>Voter ID</th>
                        <th>Email</th>
                        <th>Status</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($other_voters)): ?>
                        <tr><td colspan="7" class="text-center py-3 text-muted">No other voters found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($other_voters as $voter): ?>
                        <tr>
                            <td class="ps-3"><input class="form-check-input registered-checkbox" type="checkbox" name="user_ids[]" value="<?php echo $voter['id']; ?>"></td>
                            <td class="ps-3">
                                <?php if (!empty($voter['photo'])): ?>
                                    <img src="../assets/uploads/voters/<?php echo htmlspecialchars($voter['photo']); ?>" class="rounded-circle" width="40" height="40" style="object-fit: cover;">
                                <?php else: ?>
                                    <div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;"><i class="fas fa-user"></i></div>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($voter['full_name']); ?></td>
                            <td><?php echo htmlspecialchars($voter['voter_id']); ?></td>
                            <td><?php echo htmlspecialchars($voter['email']); ?></td>
                            <td>
                                <span class="badge bg-<?php echo $voter['status'] === 'verified' ? 'success' : 'danger'; ?>">
                                    <?php echo ucfirst($voter['status']); ?>
                                </span>
                            </td>
                            <td class="text-end pe-3">
                                <a href="user_activity.php?id=<?php echo $voter['id']; ?>" class="btn btn-sm btn-outline-primary" title="View Activity"><i class="fas fa-history"></i></a>
                                <a href="voter_id_card.php?id=<?php echo $voter['id']; ?>" target="_blank" class="btn btn-sm btn-outline-dark" title="Print ID Card"><i class="fas fa-id-card"></i></a>
                                <?php if ($_SESSION['role'] === 'superadmin'): ?>
                                <a href="edit_voter.php?id=<?php echo $voter['id']; ?>" class="btn btn-sm btn-outline-info" title="Edit"><i class="fas fa-edit"></i></a>
                                <button type="button" class="btn btn-sm btn-outline-danger" title="Delete"
                                        data-bs-toggle="modal" data-bs-target="#deleteVoterModal"
                                        data-user-id="<?php echo $voter['id']; ?>"
                                        data-user-name="<?php echo htmlspecialchars($voter['full_name']); ?>">
                                    <i class="fas fa-trash"></i>
                                </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        </form>
    </div>
    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
    <div class="card-footer bg-white d-flex justify-content-between align-items-center">
        <button type="submit" form="bulkPrintForm" class="btn btn-dark"><i class="fas fa-print me-2"></i>Print Selected IDs</button>
        <nav>
            <ul class="pagination justify-content-center mb-0">
                <?php
                    $query_params = http_build_query(['search' => $search, 'status' => $status_filter]);
                ?>
                <li class="page-item <?php if($page <= 1) echo 'disabled'; ?>">
                    <a class="page-link" href="?page=<?php echo $page - 1; ?>&<?php echo $query_params; ?>">Previous</a>
                </li>
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <li class="page-item <?php if($page == $i) echo 'active'; ?>">
                        <a class="page-link" href="?page=<?php echo $i; ?>&<?php echo $query_params; ?>"><?php echo $i; ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?php if($page >= $total_pages) echo 'disabled'; ?>">
                    <a class="page-link" href="?page=<?php echo $page + 1; ?>&<?php echo $query_params; ?>">Next</a>
                </li>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>
</section>

<!-- Delete Voter Modal -->
<div class="modal fade" id="deleteVoterModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirm Deletion</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete the voter: <strong id="voterNameToDelete"></strong>?</p>
                <p class="text-danger">This action cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <form action="manage_voters.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="user_id" id="voterIdToDelete">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Yes, Delete</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Reject Voter Modal -->
<div class="modal fade" id="rejectVoterModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Reject Voter</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form action="manage_voters.php" method="POST">
                <div class="modal-body">
                    <p>Are you sure you want to reject <strong id="rejectVoterName"></strong>?</p>
                    <div class="mb-3">
                        <label for="rejectionReason" class="form-label">Reason for Rejection</label>
                        <textarea class="form-control" id="rejectionReason" name="rejection_reason" rows="3" required placeholder="e.g., Invalid ID document, Duplicate account..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="action" value="reject_voter">
                    <input type="hidden" name="user_id" id="rejectVoterId">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Reject Voter</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Compare Data Modal -->
<div class="modal fade" id="compareDataModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Compare Re-application Data</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead class="table-light">
                            <tr>
                                <th>Field</th>
                                <th class="text-danger">Old (Rejected) Data</th>
                                <th class="text-success">New (Current) Data</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Full Name</td>
                                <td id="oldName"></td>
                                <td id="newName" class="fw-bold"></td>
                            </tr>
                            <tr>
                                <td>Voter ID</td>
                                <td id="oldVoterId"></td>
                                <td id="newVoterId" class="fw-bold"></td>
                            </tr>
                            <tr>
                                <td>Email</td>
                                <td id="oldEmail"></td>
                                <td id="newEmail" class="fw-bold"></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="alert alert-info small mb-0">
                    <i class="fas fa-info-circle me-1"></i> Differences are highlighted by comparing the columns above.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('selectAllPending').addEventListener('change', function(e) {
    document.querySelectorAll('.pending-checkbox').forEach(checkbox => {
        checkbox.checked = e.target.checked;
    });
});

document.getElementById('selectAllRegistered').addEventListener('change', function(e) {
    document.querySelectorAll('.registered-checkbox').forEach(checkbox => {
        checkbox.checked = e.target.checked;
    });
});

const deleteVoterModal = document.getElementById('deleteVoterModal');
if (deleteVoterModal) {
    deleteVoterModal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        const userId = button.getAttribute('data-user-id');
        const userName = button.getAttribute('data-user-name');
        
        const modalBody = deleteVoterModal.querySelector('.modal-body #voterNameToDelete');
        const modalInput = deleteVoterModal.querySelector('.modal-footer #voterIdToDelete');
        
        modalBody.textContent = userName;
        modalInput.value = userId;
    });
}

const rejectVoterModal = document.getElementById('rejectVoterModal');
if (rejectVoterModal) {
    rejectVoterModal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        document.getElementById('rejectVoterId').value = button.getAttribute('data-user-id');
        document.getElementById('rejectVoterName').textContent = button.getAttribute('data-user-name');
        document.getElementById('rejectionReason').value = ''; // Clear previous reason
    });
}

const compareDataModal = document.getElementById('compareDataModal');
if (compareDataModal) {
    compareDataModal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        
        const newName = button.getAttribute('data-new-name');
        const newId = button.getAttribute('data-new-id');
        const newEmail = button.getAttribute('data-new-email');
        const oldData = JSON.parse(button.getAttribute('data-old'));

        document.getElementById('newName').textContent = newName;
        document.getElementById('newVoterId').textContent = newId;
        document.getElementById('newEmail').textContent = newEmail;

        document.getElementById('oldName').textContent = oldData.full_name || '-';
        document.getElementById('oldVoterId').textContent = oldData.voter_id || '-';
        document.getElementById('oldEmail').textContent = oldData.email || '-';
    });
}
</script>
