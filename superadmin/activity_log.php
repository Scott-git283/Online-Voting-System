<?php
require_once __DIR__ . '/header.php'; // This already has the superadmin check

// Filter inputs
$filter_date = $_GET['date'] ?? '';
$filter_user = $_GET['user'] ?? '';

// Pagination logic
$limit = 20;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

try {
    // Fetch admins for filter dropdown
    $admins = $pdo->query("SELECT id, full_name FROM users WHERE role = 'admin'")->fetchAll();

    // Build Query for admin actions
    $where = ["u.role = 'admin'"]; // Base filter
    $params = [];

    if ($filter_date) {
        $where[] = "DATE(l.created_at) = :date";
        $params[':date'] = $filter_date;
    }
    if ($filter_user) {
        $where[] = "l.user_id = :user";
        $params[':user'] = $filter_user;
    }

    $where_sql = 'WHERE ' . implode(' AND ', $where);

    // Get total logs
    $count_sql = "SELECT count(*) FROM audit_logs l JOIN users u ON l.user_id = u.id " . $where_sql;
    $count_stmt = $pdo->prepare($count_sql);
    $count_stmt->execute($params);
    $total_logs = $count_stmt->fetchColumn();
    $total_pages = ceil($total_logs / $limit);

    // Fetch logs with admin names
    $sql = "SELECT l.*, u.full_name 
            FROM audit_logs l 
            JOIN users u ON l.user_id = u.id 
            $where_sql
            ORDER BY l.created_at DESC 
            LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $logs = $stmt->fetchAll();

} catch (PDOException $e) {
    $logs = [];
    $admins = [];
    set_message('danger', 'Database error: ' . $e->getMessage());
}
?>

<div class="content-header">
    <h2>Admin Activity Log</h2>
    <p class="text-muted">Monitor actions performed by standard administrators.</p>
</div>

<section class="content">
    <!-- Filter Section -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label for="date" class="form-label">Filter by Date</label>
                    <input type="date" class="form-control" id="date" name="date" value="<?php echo htmlspecialchars($filter_date); ?>">
                </div>
                <div class="col-md-4">
                    <label for="user" class="form-label">Filter by Admin</label>
                    <select class="form-select" id="user" name="user">
                        <option value="">All Admins</option>
                        <?php foreach ($admins as $admin): ?>
                            <option value="<?php echo $admin['id']; ?>" <?php echo $filter_user == $admin['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($admin['full_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-filter me-1"></i> Filter</button>
                    <a href="activity_log.php" class="btn btn-secondary"><i class="fas fa-undo me-1"></i> Reset</a>
                    <a href="export_activity_log.php?<?php echo http_build_query($_GET); ?>" class="btn btn-success"><i class="fas fa-file-csv me-1"></i> Export CSV</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Date & Time</th>
                            <th>Admin</th>
                            <th>Action</th>
                            <th>Details</th>
                            <th>IP Address</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($logs)): ?>
                            <tr>
                                <td colspan="5" class="text-center py-4">No admin activity logs found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($logs as $log): ?>
                                <tr>
                                    <td class="text-nowrap"><?php echo date('M d, Y H:i:s', strtotime($log['created_at'])); ?></td>
                                    <td><?php echo htmlspecialchars($log['full_name']); ?></td>
                                    <td><span class="badge bg-secondary"><?php echo htmlspecialchars($log['action']); ?></span></td>
                                    <td><?php echo htmlspecialchars($log['details']); ?></td>
                                    <td class="small text-muted"><?php echo htmlspecialchars($log['ip_address']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <?php
                $query_params = $_GET;
                unset($query_params['page']);
                $query_string = http_build_query($query_params);
                $base_link = '?' . ($query_string ? $query_string . '&' : '');
            ?>
            <nav class="mt-4">
                <ul class="pagination justify-content-center">
                    <li class="page-item <?php if ($page <= 1) echo 'disabled'; ?>">
                        <a class="page-link" href="<?php echo $base_link; ?>page=<?php echo $page - 1; ?>">Previous</a>
                    </li>
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <li class="page-item <?php if ($i == $page) echo 'active'; ?>">
                            <a class="page-link" href="<?php echo $base_link; ?>page=<?php echo $i; ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?php if ($page >= $total_pages) echo 'disabled'; ?>">
                        <a class="page-link" href="<?php echo $base_link; ?>page=<?php echo $page + 1; ?>">Next</a>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/footer.php'; ?>