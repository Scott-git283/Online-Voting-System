<?php
require_once __DIR__ . '/header.php';

$settings_file = __DIR__ . '/../config/settings.json';

// Handle POST request for dashboard toggles
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? '')) {
    try {
        $current_settings = file_exists($settings_file) ? json_decode(file_get_contents($settings_file), true) ?? [] : [];

        // Get new values from POST. Use isset() for checkboxes.
        $new_maintenance_mode = isset($_POST['maintenance_mode']);
        $new_2fa_enabled = isset($_POST['two_factor_auth_enabled']);

        // Merge and save
        $updated_settings = array_merge($current_settings, [
            'maintenance_mode' => $new_maintenance_mode,
            'two_factor_auth_enabled' => $new_2fa_enabled,
        ]);

        file_put_contents($settings_file, json_encode($updated_settings, JSON_PRETTY_PRINT));
        log_action($pdo, 'UPDATE_DASHBOARD_SETTINGS', 'Updated system settings from dashboard.');
        set_message('success', 'System settings updated.');
    } catch (Exception $e) {
        set_message('danger', 'Error updating settings: ' . $e->getMessage());
    }
    header("Location: dashboard.php");
    exit;
}

// Fetch stats for dashboard
try {
    // Stat cards
    $total_users = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $total_admins = $pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('admin', 'superadmin')")->fetchColumn();
    $total_elections = $pdo->query("SELECT COUNT(*) FROM elections")->fetchColumn();
    $total_votes = $pdo->query("SELECT COUNT(*) FROM votes")->fetchColumn();

    // Fetch data for user registrations chart (last 30 days)
    $registrations_stmt = $pdo->query("
        SELECT DATE(created_at) as reg_date, COUNT(id) as reg_count
        FROM users
        WHERE created_at >= NOW() - INTERVAL 30 DAY
        GROUP BY DATE(created_at)
        ORDER BY reg_date ASC
    ");
    $registrations_data = $registrations_stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    // Prepare data for Chart.js
    $chart_labels = [];
    $chart_data = [];
    for ($i = 29; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $chart_labels[] = date('M d', strtotime($date)); // Format for display
        $chart_data[] = $registrations_data[$date] ?? 0;
    }
    $chart_labels_json = json_encode($chart_labels);
    $chart_data_json = json_encode($chart_data);

    // Fetch recent audit logs
    $logs_stmt = $pdo->query("
        SELECT l.*, u.full_name FROM audit_logs l
        JOIN users u ON l.user_id = u.id ORDER BY l.created_at DESC LIMIT 10
    ");
    $recent_logs = $logs_stmt->fetchAll();

    // Get System Info
    $php_version = phpversion();
    $db_driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $db_version = $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
    $web_server = $_SERVER['SERVER_SOFTWARE'] ?? 'N/A';

    // Get System Settings from JSON
    $settings_file = __DIR__ . '/../config/settings.json';
    $system_settings = file_exists($settings_file) ? json_decode(file_get_contents($settings_file), true) : [];
    $maintenance_mode = $system_settings['maintenance_mode'] ?? false;
    $two_factor_auth_enabled = $system_settings['two_factor_auth_enabled'] ?? true;

} catch (PDOException $e) {
    set_message('danger', 'Could not fetch dashboard statistics: ' . $e->getMessage());
    $total_users = $total_admins = $total_elections = $total_votes = 0;
    $chart_labels_json = json_encode([]);
    $chart_data_json = json_encode([]);
    $recent_logs = [];
    $php_version = 'N/A';
    $db_driver = 'N/A';
    $db_version = '';
    $web_server = 'N/A';
    $maintenance_mode = false;
    $two_factor_auth_enabled = false;
}
?>

<div class="content-header">
    <div class="d-flex justify-content-between align-items-center">
        <div>
            <h2>Superadmin Dashboard</h2>
            <p class="text-muted">System-wide overview and configuration.</p>
        </div>
    </div>
</div>

<section class="content">
    <!-- Statistics Widgets -->
    <div class="row g-3 mb-4">
        <div class="col-lg-3 col-md-6"><div class="stat-card h-100 border-start border-4 border-primary"><div class="stat-icon bg-primary-subtle text-primary"><i class="fas fa-users"></i></div><div><div class="stat-number"><?php echo $total_users; ?></div><p class="text-muted mb-0 small fw-bold">Total Users</p></div></div></div>
        <div class="col-lg-3 col-md-6"><div class="stat-card h-100 border-start border-4 border-info"><div class="stat-icon bg-info-subtle text-info"><i class="fas fa-user-shield"></i></div><div><div class="stat-number"><?php echo $total_admins; ?></div><p class="text-muted mb-0 small fw-bold">Administrators</p></div></div></div>
        <div class="col-lg-3 col-md-6"><div class="stat-card h-100 border-start border-4 border-warning"><div class="stat-icon bg-warning-subtle text-warning"><i class="fas fa-vote-yea"></i></div><div><div class="stat-number"><?php echo $total_elections; ?></div><p class="text-muted mb-0 small fw-bold">Total Elections</p></div></div></div>
        <div class="col-lg-3 col-md-6"><div class="stat-card h-100 border-start border-4 border-success"><div class="stat-icon bg-success-subtle text-success"><i class="fas fa-check-to-slot"></i></div><div><div class="stat-number"><?php echo $total_votes; ?></div><p class="text-muted mb-0 small fw-bold">Total Votes Cast</p></div></div></div>
    </div>

    <div class="row g-4">
        <!-- System Controls & Info -->
        <div class="col-lg-4">
            <div class="card h-100 shadow-sm">
                <div class="card-header bg-transparent border-0 py-3">
                    <h5 class="card-title mb-0"><i class="fas fa-cogs me-2 text-secondary"></i>System Status</h5>
                </div>
                <div class="card-body">
                    <form method="POST" action="dashboard.php" class="mb-4">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        <div class="d-flex justify-content-between align-items-center mb-3 p-2 rounded bg-light">
                            <label class="form-check-label fw-bold" for="maintenance_mode">Maintenance Mode</label>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="maintenance_mode" name="maintenance_mode" <?php if ($maintenance_mode) echo 'checked'; ?> onchange="this.form.submit()">
                            </div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center p-2 rounded bg-light">
                            <label class="form-check-label fw-bold" for="two_factor_auth_enabled">Global 2FA</label>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="two_factor_auth_enabled" name="two_factor_auth_enabled" <?php if ($two_factor_auth_enabled) echo 'checked'; ?> onchange="this.form.submit()">
                            </div>
                        </div>
                    </form>
                    
                    <h6 class="text-muted text-uppercase small fw-bold mb-3">Environment</h6>
                    <ul class="list-group list-group-flush small">
                        <li class="list-group-item d-flex justify-content-between px-0"><span>PHP Version</span> <span class="fw-bold"><?php echo $php_version; ?></span></li>
                        <li class="list-group-item d-flex justify-content-between px-0"><span>Database</span> <span class="fw-bold"><?php echo "$db_driver $db_version"; ?></span></li>
                        <li class="list-group-item d-flex justify-content-between px-0"><span>Server</span> <span class="text-truncate" style="max-width: 150px;" title="<?php echo htmlspecialchars($web_server); ?>"><?php echo htmlspecialchars($web_server); ?></span></li>
                    </ul>

                    <div class="d-grid gap-2 mt-4">
                        <a href="manage_admins.php" class="btn btn-outline-primary btn-sm"><i class="fas fa-users-cog me-1"></i> Manage Admins</a>
                        <a href="settings.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-sliders-h me-1"></i> Full Settings</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- User Registration Chart -->
        <div class="col-lg-8">
            <div class="card h-100 shadow-sm">
                <div class="card-header bg-transparent border-0 py-3">
                    <h5 class="card-title mb-0"><i class="fas fa-user-plus me-2 text-info"></i>User Growth</h5>
                </div>
                <div class="card-body">
                    <canvas id="userRegistrationsChart" style="max-height: 300px;"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Activity -->
    <div class="row mt-4">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header bg-transparent border-0 py-3 d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">Recent System Activity</h5>
                    <a href="../admin/audit_logs.php" class="btn btn-sm btn-light">View All Logs</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="bg-light"><tr><th class="ps-4">Admin</th><th>Action</th><th>Details</th><th>Timestamp</th></tr></thead>
                            <tbody>
                                <?php if (empty($recent_logs)): ?>
                                    <tr><td colspan="4" class="text-center text-muted py-4">No recent activity.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($recent_logs as $log): ?>
                                <tr>
                                    <td class="ps-4 fw-bold"><?php echo htmlspecialchars($log['full_name']); ?></td>
                                    <td><span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-10"><?php echo htmlspecialchars($log['action']); ?></span></td>
                                    <td class="text-muted small"><?php echo htmlspecialchars($log['details']); ?></td>
                                    <td class="text-muted small"><?php echo date('M d, H:i', strtotime($log['created_at'])); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('userRegistrationsChart').getContext('2d');
    const gradient = ctx.createLinearGradient(0, 0, 0, 300);
    gradient.addColorStop(0, 'rgba(23, 162, 184, 0.3)');
    gradient.addColorStop(1, 'rgba(23, 162, 184, 0)');

    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?php echo $chart_labels_json; ?>,
            datasets: [{
                label: 'New Users',
                data: <?php echo $chart_data_json; ?>,
                backgroundColor: gradient,
                borderColor: 'rgba(23, 162, 184, 1)',
                borderWidth: 2,
                fill: true,
                tension: 0.4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: { beginAtZero: true, ticks: { stepSize: 1, color: '#6c757d' }, grid: { color: 'rgba(0,0,0,0.05)' } },
                x: { ticks: { color: '#6c757d' }, grid: { display: false } }
            },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#212529',
                    titleFont: { size: 14, weight: 'bold' },
                    bodyFont: { size: 12 },
                    padding: 10,
                    cornerRadius: 4,
                    displayColors: false
                }
            }
        }
    });
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>