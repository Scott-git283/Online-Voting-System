<?php
require_once __DIR__ . '/includes/header.php';

// Handle Manual Scheduler Run
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['run_scheduler'])) {
    if (verify_csrf_token($_POST['csrf_token'] ?? '')) {
        try {
            // Include and run the scheduler script
            include __DIR__ . '/scheduler.php';
            set_message('success', 'Scheduler has been run manually.');
            log_action($pdo, 'MANUAL_SCHEDULER_RUN', 'Admin manually triggered the election scheduler.');
        } catch (Exception $e) {
            set_message('danger', 'An error occurred while running the scheduler: ' . $e->getMessage());
        }
    } else {
        set_message('danger', 'Security validation failed.');
    }
    header('Location: system_health.php');
    exit;
}

// 1. Database Stats
try {
    $dbName = $pdo->query('select database()')->fetchColumn();
    $stmt = $pdo->prepare("
        SELECT 
            ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS size_mb,
            COUNT(*) as table_count
        FROM information_schema.tables 
        WHERE table_schema = ?
    ");
    $stmt->execute([$dbName]);
    $dbStats = $stmt->fetch();
    $dbStatus = 'Online';
    $dbClass = 'success';
} catch (PDOException $e) {
    $dbStats = ['size_mb' => 0, 'table_count' => 0];
    $dbStatus = 'Error';
    $dbClass = 'danger';
}

// 2. Disk Usage
$diskTotal = disk_total_space(".");
$diskFree = disk_free_space(".");
$diskUsed = $diskTotal - $diskFree;
$diskUsagePercent = round(($diskUsed / $diskTotal) * 100, 1);

function formatBytes($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}

// 3. Scheduler Status
$schedulerFile = __DIR__ . '/last_scheduler_run.txt';
$lastRun = file_exists($schedulerFile) ? (int)file_get_contents($schedulerFile) : 0;
$timeDiff = time() - $lastRun;
$schedulerStatus = ($timeDiff < 120) ? 'Active' : 'Inactive / Slow'; // Warning if > 2 mins
$schedulerClass = ($timeDiff < 120) ? 'success' : 'warning';

?>

<div class="content-header animate-fade-in-up">
    <h2><i class="fas fa-heartbeat me-2"></i>System Health</h2>
    <p class="text-muted">Monitor server resources and system status.</p>
</div>

<section class="content animate-fade-in-up delay-100">
    <div class="row g-4">
        <!-- Database Status -->
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 border-start border-4 border-<?php echo $dbClass; ?>">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="card-title mb-0">Database</h5>
                        <span class="badge bg-<?php echo $dbClass; ?>"><?php echo $dbStatus; ?></span>
                    </div>
                    <ul class="list-unstyled mb-0">
                        <li class="mb-2"><strong>Name:</strong> <?php echo htmlspecialchars($dbName); ?></li>
                        <li class="mb-2"><strong>Size:</strong> <?php echo $dbStats['size_mb']; ?> MB</li>
                        <li class="mb-2"><strong>Tables:</strong> <?php echo $dbStats['table_count']; ?></li>
                        <li><strong>Version:</strong> <?php echo $pdo->getAttribute(PDO::ATTR_SERVER_VERSION); ?></li>
                    </ul>
                    <div class="mt-3">
                        <a href="backup_db.php" class="btn btn-sm btn-outline-primary w-100"><i class="fas fa-download me-2"></i>Backup Database</a>
                        <button class="btn btn-sm btn-outline-danger w-100 mt-2" data-bs-toggle="modal" data-bs-target="#restoreDbModal"><i class="fas fa-upload me-2"></i>Restore Database</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Server Info -->
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 border-start border-4 border-info">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="card-title mb-0">Server Environment</h5>
                        <i class="fas fa-server text-info fa-lg"></i>
                    </div>
                    <ul class="list-unstyled mb-0">
                        <li class="mb-2"><strong>PHP Version:</strong> <?php echo phpversion(); ?></li>
                        <li class="mb-2"><strong>Server Software:</strong> <?php echo $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown'; ?></li>
                        <li class="mb-2"><strong>OS:</strong> <?php echo PHP_OS; ?></li>
                        <li><strong>Memory Limit:</strong> <?php echo ini_get('memory_limit'); ?></li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Scheduler Status -->
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 border-start border-4 border-<?php echo $schedulerClass; ?>">
                <div class="card-body d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="card-title mb-0">Auto-Scheduler</h5>
                        <span class="badge bg-<?php echo $schedulerClass; ?>"><?php echo $schedulerStatus; ?></span>
                    </div>
                    <p class="text-muted small">Handles automatic election start/stop.</p>
                    <ul class="list-unstyled mb-0">
                        <li class="mb-2"><strong>Last Run:</strong> <?php echo $lastRun ? date('H:i:s', $lastRun) : 'Never'; ?></li>
                        <li><strong>Lag:</strong> <?php echo $timeDiff; ?> seconds ago</li>
                    </ul>
                    <div class="mt-auto">
                        <form method="POST" class="mt-3">
                            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                            <button type="submit" name="run_scheduler" class="btn btn-sm btn-outline-info w-100"><i class="fas fa-play-circle me-2"></i>Run Scheduler Now</button>
                        </form>
                        <?php if ($timeDiff > 300): ?>
                            <div class="alert alert-warning mt-3 mb-0 py-2 small">
                                <i class="fas fa-exclamation-triangle me-1"></i> Ensure an admin is logged in to trigger the scheduler.
                            </div>
                        <?php endif; ?>
                        </div>
                </div>
            </div>
        </div>

        <!-- Disk Usage -->
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Disk Usage</h5>
                </div>
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-md-3">
                            <h2 class="mb-0"><?php echo $diskUsagePercent; ?>%</h2>
                            <p class="text-muted">Used Space</p>
                        </div>
                        <div class="col-md-9">
                            <div class="progress" style="height: 25px;">
                                <div class="progress-bar bg-<?php echo $diskUsagePercent > 90 ? 'danger' : ($diskUsagePercent > 70 ? 'warning' : 'primary'); ?>" role="progressbar" style="width: <?php echo $diskUsagePercent; ?>%"></div>
                            </div>
                            <div class="d-flex justify-content-between mt-2 text-muted small">
                                <span>Used: <?php echo formatBytes($diskUsed); ?></span>
                                <span>Total: <?php echo formatBytes($diskTotal); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Restore Database Modal -->
<div class="modal fade" id="restoreDbModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Restore Database</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning"><i class="fas fa-exclamation-triangle me-2"></i> <strong>Warning:</strong> Restoring will overwrite existing data. This action cannot be undone.</div>
                <form action="restore_db.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <div class="mb-3">
                        <label for="backup_file" class="form-label">Select SQL Backup File</label>
                        <input type="file" class="form-control" id="backup_file" name="backup_file" accept=".sql" required>
                    </div>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-danger">Restore Now</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>