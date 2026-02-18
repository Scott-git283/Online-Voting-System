<?php
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/functions.php';

// Ensure user is logged in and is an admin or superadmin
ob_start(); // start output buffering so that headers can be modified later.
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    header("Location: ../login.php");
    exit;
}

// --- Automatic Schema Fix ---
// This block checks for and adds the 'display_order' column if it's missing.
try {
    $dbName = $pdo->query('select database()')->fetchColumn();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'display_order'");
    $stmt->execute([$dbName]);
    if ($stmt->fetchColumn() == 0) {
        $pdo->exec("ALTER TABLE `candidates` ADD `display_order` INT NOT NULL DEFAULT 0 AFTER `party_logo`");
    }

    // Check for position in candidates
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'candidates' AND COLUMN_NAME = 'position'");
    $stmt->execute([$dbName]);
    if ($stmt->fetchColumn() == 0) {
        $pdo->exec("ALTER TABLE `candidates` ADD `position` VARCHAR(255) NULL AFTER `name`");
    }

    // Check for ip_address in votes
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'votes' AND COLUMN_NAME = 'ip_address'");
    $stmt->execute([$dbName]);
    if ($stmt->fetchColumn() == 0) {
        $pdo->exec("ALTER TABLE `votes` ADD `ip_address` VARCHAR(45) NULL AFTER `voted_at`");
    }

    // Check for ip_address in audit_logs
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'audit_logs' AND COLUMN_NAME = 'ip_address'");
    $stmt->execute([$dbName]);
    if ($stmt->fetchColumn() == 0) {
        $pdo->exec("ALTER TABLE `audit_logs` ADD `ip_address` VARCHAR(45) NULL AFTER `details`");
    }

    // Check for election_voters table
    $stmt = $pdo->query("SHOW TABLES LIKE 'election_voters'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("
            CREATE TABLE `election_voters` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `election_id` int(11) NOT NULL,
              `user_id` int(11) NOT NULL,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id`),
              UNIQUE KEY `election_user_unique` (`election_id`,`user_id`),
              CONSTRAINT `election_voters_ibfk_1` FOREIGN KEY (`election_id`) REFERENCES `elections` (`id`) ON DELETE CASCADE,
              CONSTRAINT `election_voters_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
    }

    // Check for 'attended' column in election_voters (for physical voting tracking)
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'election_voters' AND COLUMN_NAME = 'attended'");
    $stmt->execute([$dbName]);
    if ($stmt->fetchColumn() == 0) {
        $pdo->exec("ALTER TABLE `election_voters` ADD `attended` TINYINT(1) NOT NULL DEFAULT 0 AFTER `user_id`");
    }

    // Check for faqs table
    $stmt = $pdo->query("SHOW TABLES LIKE 'faqs'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("
            CREATE TABLE `faqs` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `question` TEXT NOT NULL,
                `answer` TEXT NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
    }

    // Check for contact_messages table
    $stmt = $pdo->query("SHOW TABLES LIKE 'contact_messages'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("
            CREATE TABLE `contact_messages` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(255) NOT NULL,
                `email` VARCHAR(255) NOT NULL,
                `message` TEXT NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `reply` TEXT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
    }

    // Check for reply column in contact_messages (for existing tables)
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'contact_messages' AND COLUMN_NAME = 'reply'");
    $stmt->execute([$dbName]);
    if ($stmt->fetchColumn() == 0) {
        $pdo->exec("ALTER TABLE `contact_messages` ADD `reply` TEXT NULL AFTER `message`");
    }

    // Check for is_read column in contact_messages
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'contact_messages' AND COLUMN_NAME = 'is_read'");
    $stmt->execute([$dbName]);
    if ($stmt->fetchColumn() == 0) {
        $pdo->exec("ALTER TABLE `contact_messages` ADD `is_read` TINYINT(1) NOT NULL DEFAULT 0 AFTER `reply`");
    }

    // Check for newsletter_history table
    $stmt = $pdo->query("SHOW TABLES LIKE 'newsletter_history'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("
            CREATE TABLE `newsletter_history` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `subject` VARCHAR(255) NOT NULL,
                `message` TEXT NOT NULL,
                `recipient_count` INT NOT NULL DEFAULT 0,
                `sent_by` INT NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
    }

    // Check for status column in newsletter_history
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'newsletter_history' AND COLUMN_NAME = 'status'");
    $stmt->execute([$dbName]);
    if ($stmt->fetchColumn() == 0) {
        $pdo->exec("ALTER TABLE `newsletter_history` ADD `status` VARCHAR(20) NOT NULL DEFAULT 'sent' AFTER `sent_by`");
    }

    // Check for announcements table
    $stmt = $pdo->query("SHOW TABLES LIKE 'announcements'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("
            CREATE TABLE `announcements` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `title` VARCHAR(255) NOT NULL,
                `content` TEXT NOT NULL,
                `type` VARCHAR(50) NOT NULL DEFAULT 'info',
                `status` VARCHAR(50) NOT NULL DEFAULT 'active',
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
    }

    // Check 'status' column in 'elections' table to ensure it supports 'archived'
    $stmt = $pdo->prepare("
        SELECT COLUMN_TYPE 
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'elections' AND COLUMN_NAME = 'status'
    ");
    $stmt->execute([$dbName]);
    $statusType = $stmt->fetchColumn();

    if ($statusType && stripos($statusType, 'enum') !== false && stripos($statusType, 'archived') === false) {
        $pdo->exec("ALTER TABLE `elections` MODIFY COLUMN `status` VARCHAR(50) NOT NULL DEFAULT 'draft'");
    }
} catch (PDOException $e) {
    // If the check fails, it's not critical to page load, but log it.
    error_log("Schema check failed: " . $e->getMessage());
}

// Add two_factor_enabled column to users table if it doesn't exist
try {
    $pdo->query("SELECT two_factor_enabled FROM users LIMIT 1");
} catch (PDOException $e) {
    $pdo->exec("ALTER TABLE `users` ADD `two_factor_enabled` BOOLEAN NOT NULL DEFAULT TRUE;");
}

// Add reminder_sent column to elections table if it doesn't exist
try {
    $pdo->query("SELECT reminder_sent FROM elections LIMIT 1");
} catch (PDOException $e) {
    $pdo->exec("ALTER TABLE `elections` ADD `reminder_sent` BOOLEAN NOT NULL DEFAULT FALSE;");
}

// Check for hourly_report_subscribed in users
$stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'users' AND COLUMN_NAME = 'hourly_report_subscribed'");
$stmt->execute([$dbName]);
if ($stmt->fetchColumn() == 0) {
    $pdo->exec("ALTER TABLE `users` ADD `hourly_report_subscribed` BOOLEAN NOT NULL DEFAULT TRUE");
}

// Check for rejection_reason in users
$stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'users' AND COLUMN_NAME = 'rejection_reason'");
$stmt->execute([$dbName]);
if ($stmt->fetchColumn() == 0) {
    $pdo->exec("ALTER TABLE `users` ADD `rejection_reason` TEXT NULL AFTER `status`");
}

// Check for previous_data in users (for re-application comparison)
$stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'users' AND COLUMN_NAME = 'previous_data'");
$stmt->execute([$dbName]);
if ($stmt->fetchColumn() == 0) {
    $pdo->exec("ALTER TABLE `users` ADD `previous_data` TEXT NULL AFTER `rejection_reason`");
}
// --- End Automatic Schema Fix ---

// --- Automatic Data Cleanup ---
if (!isset($_SESSION['last_cleanup_check']) || (time() - $_SESSION['last_cleanup_check']) > 3600) { // Run once per hour per session
    $settings_file = __DIR__ . '/../../config/settings.json';
    if (file_exists($settings_file)) {
        $settings = json_decode(file_get_contents($settings_file), true);
        $retention_days = (int)($settings['audit_log_retention_days'] ?? 0);

        if ($retention_days > 0) {
            try {
                $pdo->prepare("DELETE FROM audit_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)")->execute([$retention_days]);
            } catch (PDOException $e) {
                error_log("Audit log cleanup failed: " . $e->getMessage());
            }
        }
    }
    $_SESSION['last_cleanup_check'] = time();
}
// --- End Automatic Data Cleanup ---

// --- Automatic Backup Cleanup ---
// Runs once every 24 hours to delete old backup files
if (!isset($_SESSION['last_backup_cleanup']) || (time() - $_SESSION['last_backup_cleanup']) > 86400) {
    try {
        @include_once __DIR__ . '/../cron/cleanup_backups.php';
    } catch (Exception $e) { error_log("Backup cleanup failed: " . $e->getMessage()); }
    $_SESSION['last_backup_cleanup'] = time();
}

// --- Automatic Election Scheduler ---
// Runs every 60 seconds per session to ensure timely status updates
if (!isset($_SESSION['last_scheduler_check']) || (time() - $_SESSION['last_scheduler_check']) > 60) {
    try {
        @include_once __DIR__ . '/../scheduler.php';
    } catch (Exception $e) { error_log("Scheduler failed: " . $e->getMessage()); }
    $_SESSION['last_scheduler_check'] = time();
}

// --- Automatic Reminder Sender ---
// This runs at most once every hour per session
if (!isset($_SESSION['last_reminder_check']) || (time() - $_SESSION['last_reminder_check']) > 3600) { 
    try {
        // Find active elections ending in the next 24 hours for which a reminder hasn't been sent
        $reminder_stmt = $pdo->query("
            SELECT id, title FROM elections 
            WHERE status = 'active' 
            AND reminder_sent = 0 
            AND end_time BETWEEN NOW() AND NOW() + INTERVAL 24 HOUR
        ");
        $elections_to_remind = $reminder_stmt->fetchAll();

        foreach ($elections_to_remind as $election) {
            $election_id = $election['id'];
            
            // Find registered voters who have NOT voted yet
            $voters_stmt = $pdo->prepare("
                SELECT u.id, u.full_name, u.email
                FROM election_voters ev
                JOIN users u ON ev.user_id = u.id
                LEFT JOIN votes v ON ev.user_id = v.user_id AND ev.election_id = v.election_id
                WHERE ev.election_id = ? AND v.id IS NULL
            ");
            $voters_stmt->execute([$election_id]);
            $voters_to_remind = $voters_stmt->fetchAll();

            $reminders_sent = 0;
            if (!empty($voters_to_remind)) {
                $election_link = "http://{$_SERVER['HTTP_HOST']}/Online_voting_system/vote.php?id=" . $election_id;
                $subject = "Voting Reminder: '" . $election['title'] . "' Closes Soon";
                $headers = "From: noreply@votesecure.com\r\n";

                foreach ($voters_to_remind as $voter) {
                    $message = "Hello " . $voter['full_name'] . ",\n\nThis is an automated reminder that the election '" . $election['title'] . "' is closing in less than 24 hours.\n\nPlease cast your vote before it's too late:\n" . $election_link . "\n\nThank you,\nThe Election Committee";
                    if (@mail($voter['email'], $subject, $message, $headers)) $reminders_sent++;
                }
            }
            if ($reminders_sent > 0) log_action($pdo, 'AUTO_REMINDERS_SENT', "Automatically sent $reminders_sent reminder(s) for election: " . $election['title']);
            $pdo->prepare("UPDATE elections SET reminder_sent = 1 WHERE id = ?")->execute([$election_id]);
        }
    } catch (PDOException $e) { error_log("Automatic reminder sender failed: " . $e->getMessage()); }
    $_SESSION['last_reminder_check'] = time();
}
// --- End Automatic Reminder Sender ---

// Idle Timeout Logic (15 minutes)
$timeout_duration = isset($_SESSION['extended_timeout']) && $_SESSION['extended_timeout'] ? 86400 : 900;
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $timeout_duration) {
    $_SESSION['is_locked'] = true;
}
$_SESSION['last_activity'] = time();

// Check for lock screen
if (isset($_SESSION['is_locked']) && $_SESSION['is_locked'] === true && basename($_SERVER['PHP_SELF']) !== 'lock_screen.php') {
    header("Location: lock_screen.php");
    exit;
}

$site_name = 'Online Voting System';
$settings_file = __DIR__ . '/../../config/settings.json';
if (file_exists($settings_file)) {
    $settings = json_decode(file_get_contents($settings_file), true);
    $site_name = $settings['site_name'] ?? $site_name;
    $site_logo = $settings['site_logo'] ?? 'logo1.png';
}

// --- Automatic Hourly Report Sender ---
// This runs at most once every hour per session
$hourly_report_enabled = $settings['hourly_report_enabled'] ?? false;
if ($hourly_report_enabled) {
    if (!isset($_SESSION['last_hourly_report_check']) || (time() - $_SESSION['last_hourly_report_check']) > 3600) {
        try {
            // The actual logic is in the included file. Errors are suppressed inside.
            @include_once __DIR__ . '/../send_hourly_report.php';
        } catch (Exception $e) { error_log("Automatic hourly report failed: " . $e->getMessage()); }
        $_SESSION['last_hourly_report_check'] = time();
    }
}

$current_script = basename($_SERVER['PHP_SELF']);

// Determine active groups
$is_election_group = in_array($current_script, ['create_election.php', 'edit_election.php', 'view_election.php', 'add_candidate.php', 'edit_candidate.php', 'clone_election.php', 'view_results.php', 'calendar.php', 'archived_elections.php', 'reports.php']);
$is_system_group = in_array($current_script, ['audit_logs.php', 'system_health.php', 'system_logs.php', 'faq.php', 'contact_messages.php', 'system_backup_restore.php', 'system_announcements.php']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin | <?php echo htmlspecialchars($site_name); ?></title>
    <!-- Favicon -->
    <link rel="icon" type="image/png" href="../assets/images/logo/<?php echo htmlspecialchars($site_logo); ?>">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- FullCalendar CSS -->
    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.css" rel="stylesheet" />
    <!-- Chart.js (Required for Dashboard) -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- DataTables CSS & JS -->
    <link rel="stylesheet" href="https://cdn.datatables.net/v/bs5/dt-1.13.8/datatables.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css">
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/v/bs5/dt-1.13.8/datatables.min.js"></script>
    <!-- Chart.js Datalabels Plugin -->
    <script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.2.0/dist/chartjs-plugin-datalabels.min.js"></script>
    <!-- DataTables Buttons JS -->
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.bootstrap5.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/pdfmake.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/vfs_fonts.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>
    <!-- Custom CSS -->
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
                <a class="sidebar-link <?php echo $current_script == 'dashboard.php' ? 'active' : ''; ?>" href="dashboard.php" data-bs-toggle="tooltip" data-bs-placement="right" title="Dashboard"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a>
                
                <!-- Elections Group -->
                <a class="sidebar-link sidebar-dropdown-toggle <?php echo $is_election_group ? 'active' : ''; ?>" href="#electionsSubmenu" data-bs-toggle="collapse" aria-expanded="<?php echo $is_election_group ? 'true' : 'false'; ?>" data-bs-toggle="tooltip" data-bs-placement="right" title="Elections">
                    <i class="fas fa-vote-yea"></i> <span>Elections</span>
                </a>
                <div class="collapse sidebar-submenu <?php echo $is_election_group ? 'show' : ''; ?>" id="electionsSubmenu">
                    <a class="sidebar-link <?php echo $current_script == 'reports.php' ? 'active' : ''; ?>" href="reports.php" data-bs-toggle="tooltip" data-bs-placement="right" title="Manage Elections">Manage Elections</a>
                    <a class="sidebar-link <?php echo $current_script == 'create_election.php' ? 'active' : ''; ?>" href="create_election.php" data-bs-toggle="tooltip" data-bs-placement="right" title="Create Election">Create Election</a>
                    <a class="sidebar-link <?php echo $current_script == 'calendar.php' ? 'active' : ''; ?>" href="calendar.php" data-bs-toggle="tooltip" data-bs-placement="right" title="Calendar View">Calendar View</a>
                    <a class="sidebar-link <?php echo $current_script == 'archived_elections.php' ? 'active' : ''; ?>" href="archived_elections.php" data-bs-toggle="tooltip" data-bs-placement="right" title="Archived Elections">Archived Elections</a>
                </div>

                <a class="sidebar-link <?php echo $current_script == 'manage_voters.php' ? 'active' : ''; ?>" href="manage_voters.php" data-bs-toggle="tooltip" data-bs-placement="right" title="Voters"><i class="fas fa-users"></i> <span>Voters</span></a>
                <a class="sidebar-link <?php echo $current_script == 'qr_scanner.php' ? 'active' : ''; ?>" href="qr_scanner.php" data-bs-toggle="tooltip" data-bs-placement="right" title="Scan QR"><i class="fas fa-qrcode"></i> <span>Scan QR</span></a>
                <a class="sidebar-link <?php echo $current_script == 'newsletter.php' ? 'active' : ''; ?>" href="newsletter.php" data-bs-toggle="tooltip" data-bs-placement="right" title="Newsletter"><i class="fas fa-paper-plane"></i> <span>Newsletter</span></a>
                <a class="sidebar-link <?php echo $current_script == 'voter_analytics.php' ? 'active' : ''; ?>" href="voter_analytics.php" data-bs-toggle="tooltip" data-bs-placement="right" title="Voter Analytics"><i class="fas fa-chart-bar"></i> <span>Analytics</span></a>
                <a class="sidebar-link <?php echo $current_script == 'candidate_performance.php' ? 'active' : ''; ?>" href="candidate_performance.php" data-bs-toggle="tooltip" data-bs-placement="right" title="Candidate Performance"><i class="fas fa-user-tie"></i> <span>Candidate Stats</span></a>
                
                <!-- System Group -->
                <a class="sidebar-link sidebar-dropdown-toggle <?php echo $is_system_group ? 'active' : ''; ?>" href="#systemSubmenu" data-bs-toggle="collapse" aria-expanded="<?php echo $is_system_group ? 'true' : 'false'; ?>" data-bs-toggle="tooltip" data-bs-placement="right" title="System">
                    <i class="fas fa-cogs"></i> <span>System</span>
                </a>
                <div class="collapse sidebar-submenu <?php echo $is_system_group ? 'show' : ''; ?>" id="systemSubmenu">
                    <a class="sidebar-link <?php echo $current_script == 'reports.php' ? 'active' : ''; ?>" href="reports.php" data-bs-toggle="tooltip" data-bs-placement="right" title="Reports">Reports</a>
                    <a class="sidebar-link <?php echo $current_script == 'audit_logs.php' ? 'active' : ''; ?>" href="audit_logs.php" data-bs-toggle="tooltip" data-bs-placement="right" title="Audit Logs">Audit Logs</a>
                    <a class="sidebar-link <?php echo $current_script == 'system_health.php' ? 'active' : ''; ?>" href="system_health.php" data-bs-toggle="tooltip" data-bs-placement="right" title="System Health">System Health</a>
                    <a class="sidebar-link <?php echo $current_script == 'system_backup_restore.php' ? 'active' : ''; ?>" href="system_backup_restore.php" data-bs-toggle="tooltip" data-bs-placement="right" title="Backup & Restore">Backup & Restore</a>
                    <a class="sidebar-link <?php echo $current_script == 'system_logs.php' ? 'active' : ''; ?>" href="system_logs.php" data-bs-toggle="tooltip" data-bs-placement="right" title="System Logs">System Logs</a>
                    <a class="sidebar-link <?php echo $current_script == 'faq.php' ? 'active' : ''; ?>" href="faq.php" data-bs-toggle="tooltip" data-bs-placement="right" title="Manage FAQs">Manage FAQs</a>
                    <a class="sidebar-link <?php echo $current_script == 'contact_messages.php' ? 'active' : ''; ?>" href="contact_messages.php" data-bs-toggle="tooltip" data-bs-placement="right" title="Contact Messages">Messages</a>
                    <a class="sidebar-link <?php echo $current_script == 'system_announcements.php' ? 'active' : ''; ?>" href="system_announcements.php" data-bs-toggle="tooltip" data-bs-placement="right" title="Announcements">Announcements</a>
                </div>
 
                <?php if ($_SESSION['role'] === 'superadmin'): ?>
                    <a class="sidebar-link mt-3" href="../superadmin/dashboard.php" style="color: #ffc107;"><i class="fas fa-star"></i> <span>Superadmin Panel</span></a>
                <?php endif; ?>

                <a class="sidebar-link mt-auto text-danger" href="../logout.php" data-bs-toggle="tooltip" data-bs-placement="right" title="Logout"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a>
            </div>
        </div>
        
        <!-- Page Content Wrapper -->
        <div id="page-content-wrapper">
            <!-- Top navigation -->
            <nav class="navbar navbar-expand-lg navbar-light bg-white border-bottom mb-4 shadow-sm">
                <div class="container-fluid">
                    <button class="btn btn-outline-secondary border-0" id="sidebarToggle"><i class="fas fa-bars"></i></button>
                    
                    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSupportedContent">
                        <span class="navbar-toggler-icon"></span>
                    </button>
                    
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
                                    <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user-cog me-2"></i>Profile</a></li>
                                    <li><a class="dropdown-item" href="lock_screen.php?lock=true"><i class="fas fa-lock me-2"></i>Lock Screen</a></li>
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