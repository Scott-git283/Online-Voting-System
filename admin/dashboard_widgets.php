<?php
/**
 * Dashboard Widgets Module
 * Contains reusable functions to render dashboard components.
 */

class DashboardWidgets {

    /**
     * Renders a standard statistic card.
     *
     * @param string $title The title of the card (e.g., "Total Voters")
     * @param string|int $value The main value to display
     * @param string $icon_class FontAwesome icon class (e.g., "fas fa-users")
     * @param string $color Bootstrap color context (primary, success, warning, danger)
     * @param string|null $link Optional link for the "View Details" button
     */
    public static function renderStatCard($title, $value, $icon_class, $color = 'primary', $link = null) {
        ?>
        <div class="col-md-3 col-6 mb-4">
            <div class="card border-start border-4 border-<?php echo $color; ?> shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1 text-uppercase small fw-bold"><?php echo htmlspecialchars($title); ?></p>
                            <h2 class="mb-0 fw-bold text-<?php echo $color; ?>"><?php echo htmlspecialchars($value); ?></h2>
                        </div>
                        <div class="rounded-circle bg-<?php echo $color; ?> bg-opacity-10 p-3 text-<?php echo $color; ?>">
                            <i class="<?php echo htmlspecialchars($icon_class); ?> fa-2x"></i>
                        </div>
                    </div>
                </div>
                <?php if ($link): ?>
                <div class="card-footer bg-white border-0 small">
                    <a href="<?php echo htmlspecialchars($link); ?>" class="text-decoration-none text-<?php echo $color; ?>">
                        View Details <i class="fas fa-arrow-circle-right ms-1"></i>
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Renders the Pending Approvals widget.
     *
     * @param PDO $pdo Database connection object
     */
    public static function renderPendingApprovalsWidget($pdo) {
        try {
            $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'voter' AND status = 'pending'");
            $count = $stmt->fetchColumn();
        } catch (PDOException $e) {
            $count = 0;
        }

        if ($count > 0):
        ?>
        <div class="alert alert-warning d-flex align-items-center shadow-sm mb-0" role="alert">
            <i class="fas fa-user-clock fa-2x me-3"></i>
            <div>
                <h5 class="alert-heading fw-bold mb-0"><?php echo $count; ?> Pending Registration<?php echo $count > 1 ? 's' : ''; ?></h5>
                <p class="mb-0 small">There are voters waiting for verification.</p>
            </div>
            <a href="manage_voters.php" class="btn btn-warning ms-auto fw-bold">Review Now</a>
        </div>
        <?php
        endif;
    }

    /**
     * Renders the System Health Status widget.
     */
    public static function renderSystemHealthWidget() {
        $load_val = 0;
        // sys_getloadavg is not available on Windows
        if (function_exists('sys_getloadavg')) {
            $load = sys_getloadavg();
            $load_val = isset($load[0]) ? $load[0] : 0;
        }

        $status = $load_val > 0.8 ? 'High Load' : 'Normal';
        $color = $load_val > 0.8 ? 'danger' : 'success';
        ?>
        <div class="card">
            <div class="card-header bg-transparent border-0 py-3 d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0"><i class="fas fa-server me-2 text-info"></i>System Status</h5>
                <a href="system_health.php" class="btn btn-sm btn-light">Details</a>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span>Server Load</span>
                    <span class="badge bg-<?php echo $color; ?>"><?php echo $status; ?></span>
                </div>
                <div class="progress" style="height: 6px;">
                    <div class="progress-bar bg-<?php echo $color; ?>" role="progressbar" style="width: <?php echo min($load_val * 100, 100); ?>%;"></div>
                </div>
                <div class="mt-3 small text-muted d-flex justify-content-between">
                    <span>PHP Version: <?php echo phpversion(); ?></span>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Renders the Upcoming Elections widget.
     *
     * @param array $upcoming_elections Array of election data
     */
    public static function renderUpcomingElectionsWidget($upcoming_elections) {
        ?>
        <div class="card">
            <div class="card-header bg-transparent border-0 py-3 d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0"><i class="fas fa-hourglass-start me-2 text-warning"></i>Upcoming Elections</h5>
                <a href="calendar.php" class="btn btn-sm btn-light">View All</a>
            </div>
            <div class="card-body p-0" id="upcoming-elections-list">
                <?php if(empty($upcoming_elections)): ?>
                    <div class="p-4 text-center text-muted">No upcoming elections are scheduled.</div>
                <?php else: ?>
                    <?php foreach ($upcoming_elections as $election): ?>
                    <a href="view_election.php?id=<?php echo $election['id']; ?>" class="upcoming-election-item" data-start-time="<?php echo htmlspecialchars($election['start_time']); ?>">
                        <div class="election-info">
                            <h6 class="election-title"><?php echo htmlspecialchars($election['title']); ?></h6>
                            <small class="election-date text-muted"><?php echo date('M d, Y @ h:i A', strtotime($election['start_time'])); ?></small>
                        </div>
                        <div class="election-countdown">
                            <span class="countdown-timer"></span>
                            <small class="countdown-label">until start</small>
                        </div>
                    </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Renders the Recent Audit Logs widget.
     *
     * @param PDO $pdo Database connection object
     */
    public static function renderRecentLogsWidget($pdo) {
        try {
            $stmt = $pdo->query("
                SELECT l.details, l.created_at, u.full_name 
                FROM audit_logs l 
                JOIN users u ON l.user_id = u.id 
                ORDER BY l.created_at DESC 
                LIMIT 5
            ");
            $logs = $stmt->fetchAll();
        } catch (PDOException $e) {
            $logs = [];
        }
        ?>
        <div class="card">
            <div class="card-header bg-transparent border-0 py-3 d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0"><i class="fas fa-history me-2 text-secondary"></i>Recent Activity</h5>
                <a href="audit_logs.php" class="btn btn-sm btn-light">View All</a>
            </div>
            <div class="card-body p-0">
                <div class="list-group list-group-flush">
                    <?php if(empty($logs)): ?>
                        <div class="p-4 text-center text-muted">No recent activity recorded.</div>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                        <div class="list-group-item px-4 py-3 border-0 border-bottom">
                            <p class="mb-1 text-dark small"><?php echo htmlspecialchars($log['details']); ?></p>
                            <small class="text-muted">
                                <i class="far fa-user-circle me-1"></i><?php echo htmlspecialchars($log['full_name']); ?> &bull; 
                                <i class="far fa-clock me-1 ms-2"></i><?php echo self::time_ago($log['created_at']); ?>
                            </small>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }

    private static function time_ago($timestamp) {
        $time_ago = strtotime($timestamp); $current_time = time(); $time_difference = $current_time - $time_ago; $seconds = $time_difference;
        $minutes = round($seconds / 60); $hours = round($seconds / 3600); $days = round($seconds / 86400); $weeks = round($seconds / 604800); $months = round($seconds / 2629440); $years = round($seconds / 31553280);
        if ($seconds <= 60) return "just now"; else if ($minutes <= 60) return ($minutes==1) ? "1 minute ago" : "$minutes minutes ago"; else if ($hours <= 24) return ($hours==1) ? "1 hour ago" : "$hours hours ago"; else if ($days <= 7) return ($days==1) ? "yesterday" : "$days days ago"; else if ($weeks <= 4.3) return ($weeks==1) ? "a week ago" : "$weeks weeks ago"; else if ($months <= 12) return ($months==1) ? "a month ago" : "$months months ago"; else return ($years==1) ? "one year ago" : "$years years ago";
    }
}
?>