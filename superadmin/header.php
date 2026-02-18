<?php
ob_start();
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';

// SUPERADMIN ONLY: Ensure user is logged in and is a superadmin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'superadmin') {
    set_message('danger', 'You do not have permission to access this area.');
    header("Location: ../login.php");
    exit;
}

// Idle Timeout Logic
$timeout_duration = 900; // 15 minutes
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $timeout_duration) {
    $_SESSION['is_locked'] = true;
}
$_SESSION['last_activity'] = time();

// Check for lock screen
if (isset($_SESSION['is_locked']) && $_SESSION['is_locked'] === true && basename($_SERVER['PHP_SELF']) !== 'lock_screen.php') {
    header("Location: ../admin/lock_screen.php"); // Redirect to the admin lock screen
    exit;
}

$site_name = 'Online Voting System';
$settings_file = __DIR__ . '/../config/settings.json';
if (file_exists($settings_file)) {
    $settings = json_decode(file_get_contents($settings_file), true);
    $site_name = $settings['site_name'] ?? $site_name;
    $site_logo = $settings['site_logo'] ?? 'logo1.png';
}

// --- Automatic Data Cleanup (Superadmin Side) ---
if (!isset($_SESSION['last_cleanup_check']) || (time() - $_SESSION['last_cleanup_check']) > 3600) {
    $retention_days = (int)($settings['audit_log_retention_days'] ?? 0);
    if ($retention_days > 0) {
        try {
            $pdo->prepare("DELETE FROM audit_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)")->execute([$retention_days]);
        } catch (PDOException $e) {
            error_log("Audit log cleanup failed: " . $e->getMessage());
        }
    }
    $_SESSION['last_cleanup_check'] = time();
}
// --- End Automatic Data Cleanup ---

$current_script = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Superadmin | <?php echo htmlspecialchars($site_name); ?></title>
    <link rel="icon" type="image/png" href="../assets/images/logo/<?php echo htmlspecialchars($site_logo); ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <div class="d-flex" id="wrapper">
        <!-- Sidebar -->
        <div id="sidebar-wrapper">
            <div class="sidebar-heading">
                <img src="../assets/images/logo/<?php echo htmlspecialchars($site_logo); ?>" alt="Logo" style="height: 30px; margin-right: 10px;">
                <span><?php echo htmlspecialchars($site_name); ?></span>
            </div>
            <div class="list-group list-group-flush">
                <div class="sidebar-link" style="color: #ffc107; font-weight: bold;"><i class="fas fa-star"></i> <span>Superadmin Panel</span></div>
                <a class="sidebar-link <?php echo $current_script == 'dashboard.php' ? 'active' : ''; ?>" href="dashboard.php"><i class="fas fa-user-shield"></i> <span>Dashboard</span></a>
                <a class="sidebar-link <?php echo $current_script == 'manage_admins.php' ? 'active' : ''; ?>" href="manage_admins.php"><i class="fas fa-users-cog"></i> <span>Manage Admins</span></a>
                <a class="sidebar-link <?php echo $current_script == 'activity_log.php' ? 'active' : ''; ?>" href="activity_log.php"><i class="fas fa-history"></i> <span>Admin Activity</span></a>
                <a class="sidebar-link <?php echo $current_script == 'system_integrity.php' ? 'active' : ''; ?>" href="system_integrity.php"><i class="fas fa-heartbeat"></i> <span>System Integrity</span></a>
                <a class="sidebar-link <?php echo $current_script == 'database_optimizer.php' ? 'active' : ''; ?>" href="database_optimizer.php"><i class="fas fa-database"></i> <span>DB Optimizer</span></a>
                <a class="sidebar-link <?php echo $current_script == 'system_logs.php' ? 'active' : ''; ?>" href="system_logs.php"><i class="fas fa-file-code"></i> <span>System Logs</span></a>
                <a class="sidebar-link <?php echo $current_script == 'settings.php' ? 'active' : ''; ?>" href="settings.php"><i class="fas fa-cogs"></i> <span>System Settings</span></a>
                
                <hr class="mx-3 my-2" style="border-color: rgba(255,255,255,0.1);">
                
                <a class="sidebar-link" href="../admin/dashboard.php"><i class="fas fa-arrow-circle-left"></i> <span>Go to Admin Panel</span></a>

                <a class="sidebar-link mt-auto text-danger" href="../logout.php"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a>
            </div>
        </div>
        
        <!-- Page Content Wrapper -->
        <div id="page-content-wrapper">
            <!-- Top navigation -->
            <nav class="navbar navbar-expand-lg navbar-light bg-white border-bottom mb-4 shadow-sm">
                <div class="container-fluid">
                    <button class="btn btn-outline-secondary border-0" id="sidebarToggle"><i class="fas fa-bars"></i></button>
                    
                    <div class="collapse navbar-collapse" id="navbarSupportedContent">
                        <ul class="navbar-nav ms-auto mt-2 mt-lg-0 align-items-center">
                            <li class="nav-item">
                                <button id="fullscreen-toggle" class="btn btn-outline-secondary border-0 me-2" title="Toggle Fullscreen"><i class="fas fa-expand"></i></button>
                            </li>
                            <li class="nav-item">
                                <button id="theme-toggle" class="btn btn-outline-secondary border-0 me-2" title="Toggle Dark Mode"><i class="fas fa-moon"></i></button>
                            </li>
                            <li class="nav-item dropdown">
                                <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                                    <?php if (!empty($_SESSION['photo'])): ?>
                                        <img src="../assets/uploads/admins/<?php echo htmlspecialchars($_SESSION['photo']); ?>" class="rounded-circle me-2" style="width: 32px; height: 32px; object-fit: cover;">
                                    <?php else: ?>
                                        <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center me-2" style="width: 32px; height: 32px; font-size: 0.8rem;"><?php echo strtoupper(substr($_SESSION['name'] ?? 'A', 0, 1)); ?></div>
                                    <?php endif; ?>
                                    <span><?php echo htmlspecialchars($_SESSION['name'] ?? 'Admin'); ?></span>
                                </a>
                                <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                                    <li><a class="dropdown-item" href="../admin/profile.php"><i class="fas fa-user-cog me-2"></i>Profile</a></li>
                                    <li><a class="dropdown-item" href="../admin/lock_screen.php?lock=true"><i class="fas fa-lock me-2"></i>Lock Screen</a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item text-danger" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                                </ul>
                            </li>
                        </ul>
                    </div>
                </div>
            </nav>
            
            <div class="container-fluid px-4">
        <?php if (function_exists('display_message')) display_message(); ?>