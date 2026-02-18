<?php
// Start the session on every page that includes this header
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../config/db.php';

$current_script = basename($_SERVER['PHP_SELF']);
$anchor_prefix = ($current_script == 'index.php') ? '' : 'index.php';

// Handle "Remember Me" cookie before any output
if (!is_logged_in() && isset($_COOKIE['remember_me'])) {
    list($selector, $validator) = explode(':', $_COOKIE['remember_me'], 2);

    if (!empty($selector) && !empty($validator)) {
        $stmt = $pdo->prepare("SELECT * FROM user_tokens WHERE selector = ? AND expires >= NOW()");
        $stmt->execute([$selector]);
        $token = $stmt->fetch();

        if ($token) {
            if (hash_equals($token['hashed_validator'], hash('sha256', $validator))) {
                // Token is valid, log the user in
                $user_stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
                $user_stmt->execute([$token['user_id']]);
                $user = $user_stmt->fetch();

                if ($user) {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['name'] = $user['full_name'];
                }
            } else {
                // Invalid validator, delete token
                $pdo->prepare("DELETE FROM user_tokens WHERE id = ?")->execute([$token['id']]);
                // Clear cookie
                setcookie('remember_me', '', time() - 3600, '/');
            }
        }
    }
}

// Automatically update election statuses on each page load
// Optimization: Only run this check once every 5 minutes per session to reduce database load
if (!isset($_SESSION['last_election_status_check']) || (time() - $_SESSION['last_election_status_check']) > 300) {
    try {
        // Upcoming -> Active
        $pdo->query("UPDATE elections SET status = 'active' WHERE start_time <= NOW() AND end_time > NOW() AND status = 'upcoming'");
        // Active -> Closed
        $pdo->query("UPDATE elections SET status = 'closed' WHERE end_time <= NOW() AND status != 'closed'");
        $_SESSION['last_election_status_check'] = time();
    } catch (PDOException $e) {
        // Silently fail or log error. Don't halt the page for this background task.
        error_log('Election status update failed: ' . $e->getMessage());
    }
}

// Load site settings
$site_name = 'Online Voting System'; // Default site name
$settings_file = __DIR__ . '/../config/settings.json';
if (file_exists($settings_file)) {
    $settings = json_decode(file_get_contents($settings_file), true);
    $site_name = $settings['site_name'] ?? $site_name;
    $maintenance_mode = $settings['maintenance_mode'] ?? false;
    $maintenance_message = $settings['maintenance_message'] ?? 'Sorry for the inconvenience but we&rsquo;re performing some maintenance at the moment. We&rsquo;ll be back online shortly!';
    $notification_banner_enabled = $settings['notification_banner_enabled'] ?? false;
    $notification_banner_content = $settings['notification_banner_content'] ?? '';
    $notification_banner_style = $settings['notification_banner_style'] ?? 'info';
    $site_logo = $settings['site_logo'] ?? 'logo1.png';
}

// Maintenance Mode Check
if ($maintenance_mode && (!is_logged_in() || !in_array($_SESSION['role'], ['admin', 'superadmin']))) {
    // For non-admins, show maintenance page and stop execution
    http_response_code(503); // Service Unavailable
    require_once __DIR__ . '/../maintenance.php';
    exit;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($site_name); ?></title>
    <!-- Favicon -->
    <link rel="icon" type="image/png" href="assets/images/logo/<?php echo htmlspecialchars($site_logo); ?>">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"></noscript>
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"></noscript>
    <!-- Custom CSS -->
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="bg-light">
    <?php if ($notification_banner_enabled && !empty($notification_banner_content)): ?>
    <div class="alert alert-<?php echo htmlspecialchars($notification_banner_style); ?> text-center mb-0" role="alert" style="border-radius: 0;">
        <?php echo htmlspecialchars($notification_banner_content); ?>
    </div>
    <?php endif; ?>
    <!-- Navigation -->
    <?php if (!isset($hide_nav) || !$hide_nav): ?>
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm sticky-top">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
                <img src="assets/images/logo/<?php echo htmlspecialchars($site_logo); ?>" alt="Logo" width="40" height="40" style="height: 40px; width: auto;">
                <span class="fw-bold text-primary"><?php echo htmlspecialchars($site_name); ?></span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <li class="nav-item"><a class="nav-link" href="index.php"><i class="fas fa-home me-1"></i> Home</a></li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="featuresDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fas fa-star me-1"></i> Features
                        </a>
                        <ul class="dropdown-menu" aria-labelledby="featuresDropdown">
                            <li><a class="dropdown-item" href="<?php echo $anchor_prefix; ?>#features">Overview</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="<?php echo $anchor_prefix; ?>#secure">Secure Platform</a></li>
                            <li><a class="dropdown-item" href="<?php echo $anchor_prefix; ?>#fast">Fast Voting</a></li>
                            <li><a class="dropdown-item" href="<?php echo $anchor_prefix; ?>#transparent">Analytics</a></li>
                        </ul>
                    </li>
                    <li class="nav-item"><a class="nav-link" href="faq.php"><i class="fas fa-question-circle me-1"></i> FAQ</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?php echo $anchor_prefix; ?>#process"><i class="fas fa-cogs me-1"></i> How it Works</a></li>
                </ul>
                <div class="d-flex align-items-center gap-2 mt-3 mt-lg-0">
                    <button id="theme-toggle" class="btn btn-link nav-link me-2" title="Toggle Dark Mode"><i class="fas fa-moon"></i></button>
                    <?php if(isset($_SESSION['user_id'])): ?>
                        <?php 
                            $role = $_SESSION['role'] ?? 'voter';
                            if ($role === 'superadmin') {
                                $dashboard_url = 'superadmin/dashboard.php';
                            } elseif ($role === 'admin') {
                                $dashboard_url = 'admin/dashboard.php';
                            } else {
                                $dashboard_url = 'voter_dashboard.php';
                            }
                        ?>
                        <div class="dropdown">
                            <a class="btn btn-primary btn-sm px-3 dropdown-toggle" href="#" role="button" id="userDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="fas fa-user-circle me-1"></i> <?php echo htmlspecialchars($_SESSION['name'] ?? 'User'); ?>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                                <li><a class="dropdown-item" href="<?php echo $dashboard_url; ?>"><i class="fas fa-tachometer-alt me-2"></i>Dashboard</a></li>
                                <li><a class="dropdown-item" href="edit_profile.php"><i class="fas fa-user-edit me-2"></i>Edit Profile</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item text-danger" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                            </ul>
                        </div>
                    <?php else: ?>
                        <a href="login.php" class="btn btn-outline-primary btn-sm px-3"><i class="fas fa-sign-in-alt me-1"></i> Login</a>
                        <a href="register.php" class="btn btn-primary btn-sm px-3"><i class="fas fa-user-plus me-1"></i> Register</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </nav>
    <?php endif; ?>

<div class="container mt-4">
    <?php display_message(); ?>
    <!-- Content starts here -->
