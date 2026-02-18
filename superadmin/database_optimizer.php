<?php
require_once __DIR__ . '/header.php'; // Includes session, db, functions, and superadmin check

// Handle Optimization Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    
    try {
        if ($action === 'optimize_table' && !empty($_POST['table_name'])) {
            $table_name = $_POST['table_name'];
            // Basic validation to ensure it's a valid table name format
            if (preg_match('/^[a-zA-Z0-9_]+$/', $table_name)) {
                // OPTIMIZE TABLE returns a result set, so we must fetch it to clear the buffer
                $pdo->query("OPTIMIZE TABLE `$table_name`")->fetchAll();
                log_action($pdo, 'DB_OPTIMIZE', "Optimized table: $table_name");
                set_message('success', "Table `$table_name` has been optimized.");
            }
        } elseif ($action === 'optimize_all') {
            $all_tables_stmt = $pdo->query("SHOW TABLES");
            $tables = $all_tables_stmt->fetchAll(PDO::FETCH_COLUMN);
            $optimized_count = 0;
            foreach ($tables as $table) {
                // OPTIMIZE TABLE returns a result set, so we must fetch it to clear the buffer
                $pdo->query("OPTIMIZE TABLE `$table`")->fetchAll();
                $optimized_count++;
            }
            log_action($pdo, 'DB_OPTIMIZE_ALL', "Optimized all $optimized_count tables.");
            set_message('success', "All $optimized_count tables have been optimized.");
        } elseif ($action === 'cleanup_logs') {
            $settings_file = __DIR__ . '/../config/settings.json';
            $retention_days = 0;
            if (file_exists($settings_file)) {
                $settings = json_decode(file_get_contents($settings_file), true);
                $retention_days = (int)($settings['audit_log_retention_days'] ?? 0);
            }
            
            if ($retention_days > 0) {
                $stmt = $pdo->prepare("DELETE FROM audit_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
                $stmt->execute([$retention_days]);
                $deleted = $stmt->rowCount();
                log_action($pdo, 'CLEANUP_LOGS', "Manually deleted $deleted audit logs older than $retention_days days.");
                set_message('success', "Cleanup complete. $deleted logs deleted.");
            } else {
                set_message('warning', "Retention period is set to 'Keep Forever'. No logs were deleted.");
            }
        }
    } catch (PDOException $e) {
        set_message('danger', 'Database error during optimization: ' . $e->getMessage());
    }
    header('Location: database_optimizer.php');
    exit;
}


// Fetch Table Status
try {
    $dbName = $pdo->query('select database()')->fetchColumn();
    $stmt = $pdo->prepare("
        SELECT 
            TABLE_NAME as `name`,
            ENGINE as `engine`,
            TABLE_ROWS as `rows`,
            ROUND(((DATA_LENGTH + INDEX_LENGTH) / 1024 / 1024), 2) AS `size_mb`,
            ROUND((DATA_FREE / 1024 / 1024), 2) AS `overhead_mb`
        FROM information_schema.TABLES 
        WHERE TABLE_SCHEMA = ?
        ORDER BY `overhead_mb` DESC, `size_mb` DESC
    ");
    $stmt->execute([$dbName]);
    $tables_status = $stmt->fetchAll();
} catch (PDOException $e) {
    $tables_status = [];
    set_message('danger', 'Could not fetch table status: ' . $e->getMessage());
}

?>

<div class="content-header d-flex justify-content-between align-items-center">
    <div>
        <h2>Database Optimizer</h2>
        <p class="text-muted">Analyze and optimize database tables to reclaim unused space.</p>
    </div>
    <div class="d-flex gap-2">
        <form method="POST" onsubmit="return confirm('Delete old audit logs based on retention settings?');">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="action" value="cleanup_logs">
            <button type="submit" class="btn btn-warning"><i class="fas fa-trash-alt me-2"></i>Clean Old Logs</button>
        </form>
        <form method="POST" onsubmit="return confirm('Are you sure you want to optimize all tables? This may take a moment.');">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="action" value="optimize_all">
            <button type="submit" class="btn btn-primary"><i class="fas fa-rocket me-2"></i>Optimize All Tables</button>
        </form>
    </div>
</div>

<section class="content">
    <div class="card">
        <div class="card-body">
            <div class="alert alert-info">
                <i class="fas fa-info-circle me-2"></i>
                "Overhead" represents fragmented space in a table, similar to disk fragmentation. Optimizing a table reclaims this space and can improve performance. This is most effective for tables that have frequent updates and deletions.
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Table Name</th>
                            <th class="text-center">Engine</th>
                            <th class="text-end">Rows</th>
                            <th class="text-end">Size (MB)</th>
                            <th class="text-end">Overhead (MB)</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($tables_status)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">Could not retrieve table information.</td></tr>
                        <?php else: ?>
                            <?php foreach ($tables_status as $table): ?>
                                <tr>
                                    <td class="fw-bold"><code><?php echo htmlspecialchars($table['name']); ?></code></td>
                                    <td class="text-center"><span class="badge bg-secondary"><?php echo htmlspecialchars($table['engine']); ?></span></td>
                                    <td class="text-end"><?php echo number_format($table['rows']); ?></td>
                                    <td class="text-end"><?php echo $table['size_mb']; ?></td>
                                    <td class="text-end fw-bold <?php echo $table['overhead_mb'] > 0 ? 'text-warning' : ''; ?>"><?php echo $table['overhead_mb']; ?></td>
                                    <td class="text-end">
                                        <?php if ($table['overhead_mb'] > 0): ?>
                                            <form method="POST" class="d-inline"><input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>"><input type="hidden" name="action" value="optimize_table"><input type="hidden" name="table_name" value="<?php echo htmlspecialchars($table['name']); ?>"><button type="submit" class="btn btn-sm btn-outline-success">Optimize</button></form>
                                        <?php else: ?>
                                            <span class="text-muted small">Optimized</span>
                                        <?php endif; ?>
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

<?php require_once __DIR__ . '/footer.php'; ?>