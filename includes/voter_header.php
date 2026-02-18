<?php
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../config/db.php';

// Ensure user is logged in and is a voter
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'voter') {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Add two_factor_enabled column to users table if it doesn't exist
try {
    $pdo->query("SELECT two_factor_enabled FROM users LIMIT 1");
} catch (PDOException $e) {
    $pdo->exec("ALTER TABLE `users` ADD `two_factor_enabled` BOOLEAN NOT NULL DEFAULT TRUE;");
}

// Load site settings
$site_name = 'Online Voting System';
$settings_file = __DIR__ . '/../config/settings.json';
if (file_exists($settings_file)) {
    $settings = json_decode(file_get_contents($settings_file), true);
    $site_name = $settings['site_name'] ?? $site_name;
    $site_logo = $settings['site_logo'] ?? 'logo1.png';
}

$current_script = basename($_SERVER['PHP_SELF']);

// Fetch User Details for sidebar
try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user_profile = $stmt->fetch();

    // Count active elections available for this user to vote
    $badge_stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM elections e
        JOIN election_voters ev ON e.id = ev.election_id
        WHERE e.status = 'active' 
        AND ev.user_id = ?
        AND e.id NOT IN (SELECT election_id FROM votes WHERE user_id = ?)
    ");
    $badge_stmt->execute([$user_id, $user_id]);
    $new_elections_count = $badge_stmt->fetchColumn();
} catch (PDOException $e) {
    $user_profile = [];
    $new_elections_count = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Voter Dashboard | <?php echo htmlspecialchars($site_name); ?></title>
    <link rel="icon" type="image/png" href="assets/images/logo/<?php echo htmlspecialchars($site_logo); ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        /* Sidebar & Wrapper Layout */
        #wrapper { overflow-x: hidden; }
        #sidebar-wrapper {
            position: fixed;
            top: 0;
            bottom: 0;
            left: 0;
            z-index: 1000;
            height: 100vh;
            overflow-y: auto;
            margin-left: -16rem;
            transition: margin .25s ease-out;
            width: 16rem;
            background: #fff;
            border-right: 1px solid #dee2e6;
            display: flex;
            flex-direction: column;
        }
        #sidebar-wrapper .sidebar-heading { padding: 1rem 1.25rem; font-size: 1.2rem; border-bottom: 1px solid #dee2e6; }
        #page-content-wrapper { width: 100%; transition: margin .25s ease-out; }
        
        /* Mobile: Show sidebar when toggled */
        body.sb-sidenav-toggled #wrapper #sidebar-wrapper { margin-left: 0; }
        
        /* Desktop: Sidebar visible by default */
        @media (min-width: 768px) {
            #sidebar-wrapper { margin-left: 0; }
            #page-content-wrapper { margin-left: 16rem; width: auto; }
            body.sb-sidenav-toggled #wrapper #sidebar-wrapper { margin-left: -16rem; }
            body.sb-sidenav-toggled #wrapper #page-content-wrapper { margin-left: 0; }
        }

        /* Sidebar Links Styling */
        .sidebar-link { display: flex; align-items: center; padding: 10px 15px; color: #495057; text-decoration: none; transition: all 0.2s; margin: 4px 12px; border-radius: 8px; }
        .sidebar-link:hover { background-color: #f8f9fa; color: #212529; transform: translateX(5px); }
        .sidebar-link i { width: 25px; text-align: center; margin-right: 10px; }
        
        /* Active Link Distinct Style */
        .sidebar-link.active { background-color: #e8f0fe; color: #0d6efd; font-weight: 600; }
        
        /* Responsive adjustments */
        @media (max-width: 768px) { .sidebar-heading { text-align: center; } }

        /* Pulse Animation for Badge */
        @keyframes pulse-red {
            0% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0.7); }
            70% { box-shadow: 0 0 0 6px rgba(220, 53, 69, 0); }
            100% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0); }
        }
        .pulse-badge { animation: pulse-red 2s infinite; }
        
        /* Custom Scrollbar */
        #sidebar-wrapper::-webkit-scrollbar { width: 5px; }
        #sidebar-wrapper::-webkit-scrollbar-track { background: transparent; }
        #sidebar-wrapper::-webkit-scrollbar-thumb { background: #dee2e6; border-radius: 10px; }
        #sidebar-wrapper::-webkit-scrollbar-thumb:hover { background: #adb5bd; }
    </style>
</head>
<body>
    <div id="wrapper">
        <!-- Sidebar -->
        <div id="sidebar-wrapper">
            <div class="sidebar-heading">
                <a href="index.php" class="text-decoration-none text-primary d-flex align-items-center">
                    <img src="assets/images/logo/<?php echo htmlspecialchars($site_logo); ?>" alt="Logo" style="height: 30px; margin-right: 10px;">
                    <span><?php echo htmlspecialchars($site_name); ?></span>
                </a>
            </div>
            <div class="list-group list-group-flush d-flex flex-column flex-grow-1">
                <div class="p-3 text-center border-bottom">
                    <?php if (!empty($user_profile['photo'])): ?>
                        <img src="assets/uploads/voters/<?php echo htmlspecialchars($user_profile['photo']); ?>" class="rounded-circle mb-2" style="width: 80px; height: 80px; object-fit: cover;">
                    <?php else: ?>
                        <div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center mb-2 mx-auto" style="width: 80px; height: 80px; font-size: 2.5rem;"><?php echo strtoupper(substr($user_profile['full_name'] ?? 'V', 0, 1)); ?></div>
                    <?php endif; ?>
                    <h5 class="fw-bold small mb-0"><?php echo htmlspecialchars($user_profile['full_name']); ?></h5>
                    <p class="text-muted small mb-0"><?php echo htmlspecialchars($user_profile['email']); ?></p>
                    <span class="badge bg-primary mt-2"><?php echo htmlspecialchars($user_profile['voter_id']); ?></span>
                </div>
                
                <div class="px-3 mt-3 mb-1 text-muted small fw-bold text-uppercase" style="font-size: 0.75rem;">Menu</div>
                <a class="sidebar-link <?php echo $current_script == 'voter_dashboard.php' ? 'active' : ''; ?>" href="voter_dashboard.php"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a>
                <a class="sidebar-link" href="voter_dashboard.php#active-elections">
                    <i class="fas fa-vote-yea"></i> <span>Vote Now</span>
                    <?php if (isset($new_elections_count) && $new_elections_count > 0): ?>
                        <span class="badge bg-danger rounded-pill ms-auto pulse-badge"><?php echo $new_elections_count; ?></span>
                    <?php endif; ?>
                </a>
                <a class="sidebar-link" href="voter_dashboard.php#voting-history"><i class="fas fa-history"></i> <span>Voting History</span></a>
                
                <div class="px-3 mt-3 mb-1 text-muted small fw-bold text-uppercase" style="font-size: 0.75rem;">Settings</div>
                <a class="sidebar-link <?php echo $current_script == 'edit_profile.php' ? 'active' : ''; ?>" href="edit_profile.php"><i class="fas fa-user-edit"></i> <span>Edit Profile</span></a>
                
                <div class="mt-auto border-top">
                    <a class="sidebar-link text-danger" href="#" data-bs-toggle="modal" data-bs-target="#logoutModal"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a>
                </div>
            </div>
        </div>
        
        <!-- Page Content Wrapper -->
        <div id="page-content-wrapper">
            <!-- Top navigation -->
            <nav class="navbar navbar-expand-lg navbar-light bg-white border-bottom shadow-sm">
                <div class="container-fluid">
                    <button class="btn btn-light" id="sidebarToggle"><i class="fas fa-bars"></i></button>
                    <div class="ms-auto">
                        <button id="theme-toggle" class="btn nav-link" title="Toggle Dark Mode"><i class="fas fa-moon"></i></button>
                    </div>
                </div>
            </nav>
            
            <div class="container-fluid px-4 py-4">
                <?php if (function_exists('display_message')) display_message(); ?>