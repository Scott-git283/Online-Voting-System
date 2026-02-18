<?php
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/dashboard_widgets.php';

// Fetch stats for dashboard
try {
    // Stats for Admin
    $pending_voters_count = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'voter' AND status = 'pending'")->fetchColumn();
    $active_elections_count = $pdo->query("SELECT COUNT(*) FROM elections WHERE status = 'active'")->fetchColumn();
    $total_elections = $pdo->query("SELECT COUNT(*) FROM elections WHERE status != 'archived'")->fetchColumn();
    $total_votes = $pdo->query("SELECT COUNT(*) FROM votes")->fetchColumn();

    // Fetch upcoming elections
    $upcoming_elections_stmt = $pdo->query("SELECT id, title, start_time FROM elections WHERE status = 'upcoming' ORDER BY start_time ASC LIMIT 5");
    $upcoming_elections = $upcoming_elections_stmt->fetchAll();

    // Fetch data for votes over time chart (last 30 days)
    $votes_over_time_stmt = $pdo->query("
        SELECT DATE(voted_at) as vote_date, COUNT(id) as vote_count
        FROM votes
        WHERE voted_at >= NOW() - INTERVAL 30 DAY
        GROUP BY DATE(voted_at)
        ORDER BY vote_date ASC
    ");
    $votes_over_time_data = $votes_over_time_stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    // Prepare data for Chart.js, ensuring all days in the range are present
    $chart_labels = [];
    $chart_data = [];
    for ($i = 29; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $chart_labels[] = date('M d', strtotime($date));
        $chart_data[] = $votes_over_time_data[$date] ?? 0;
    }
    $chart_labels_json = json_encode($chart_labels);
    $chart_data_json = json_encode($chart_data);

} catch (PDOException $e) {
    set_message('danger', 'Could not fetch dashboard statistics: ' . $e->getMessage());
    $pending_voters_count = $active_elections_count = $total_elections = $total_votes = 0;
    $upcoming_elections = [];
    $chart_labels_json = json_encode([]);
    $chart_data_json = json_encode([]);
}
?>
<div class="content-header animate-fade-in-up">
    <div class="d-flex justify-content-between align-items-center">
        <div>
            <h2>Admin Dashboard</h2>
            <p class="text-muted">Welcome back! Here's what's happening today.</p>
        </div>
        <div>
            <span class="text-muted small me-2"><i class="fas fa-clock me-1"></i> <?php echo date('F d, Y'); ?></span>
        </div>
    </div>
</div>

<section class="content">
    <!-- Pending Approvals Widget -->
    <div class="animate-fade-in-up delay-100">
        <?php DashboardWidgets::renderPendingApprovalsWidget($pdo); ?>
    </div>

    <!-- Statistics Widgets -->
    <div class="row g-3 mb-4 animate-fade-in-up delay-200">
        <?php
        DashboardWidgets::renderStatCard('Pending Voters', $pending_voters_count, 'fas fa-user-clock', 'warning', 'manage_voters.php');
        DashboardWidgets::renderStatCard('Active Elections', $active_elections_count, 'fas fa-vote-yea', 'success', 'reports.php');
        DashboardWidgets::renderStatCard('Total Elections', $total_elections, 'fas fa-poll', 'info', 'reports.php');
        DashboardWidgets::renderStatCard('Total Votes Cast', $total_votes, 'fas fa-check-to-slot', 'primary', 'reports.php');
        ?>
    </div>

    <!-- Quick Actions -->
    <div class="row g-3 mb-4">
        <div class="col-md-3 col-6 animate-fade-in-up delay-300">
            <a href="create_election.php" class="card h-100 text-decoration-none shadow-sm hover-lift">
                <div class="card-body text-center p-3">
                    <div class="mb-2 text-primary"><i class="fas fa-plus-circle fa-2x"></i></div>
                    <h6 class="card-title mb-0 text-dark">Create Election</h6>
                </div>
            </a>
        </div>
        <div class="col-md-3 col-6 animate-fade-in-up delay-300">
            <a href="manage_voters.php" class="card h-100 text-decoration-none shadow-sm hover-lift">
                <div class="card-body text-center p-3">
                    <div class="mb-2 text-info"><i class="fas fa-users fa-2x"></i></div>
                    <h6 class="card-title mb-0 text-dark">Manage Voters</h6>
                </div>
            </a>
        </div>
        <div class="col-md-3 col-6 animate-fade-in-up delay-300">
            <a href="calendar.php" class="card h-100 text-decoration-none shadow-sm hover-lift">
                <div class="card-body text-center p-3">
                    <div class="mb-2 text-secondary"><i class="fas fa-calendar-alt fa-2x"></i></div>
                    <h6 class="card-title mb-0 text-dark">View Calendar</h6>
                </div>
            </a>
        </div>
        <div class="col-md-3 col-6 animate-fade-in-up delay-300">
            <a href="reports.php" class="card h-100 text-decoration-none shadow-sm hover-lift">
                <div class="card-body text-center p-3">
                    <div class="mb-2 text-success"><i class="fas fa-chart-pie fa-2x"></i></div>
                    <h6 class="card-title mb-0 text-dark">View Reports</h6>
                </div>
            </a>
        </div>
    </div>

    <div class="row g-4">
        <!-- Vote Trend Chart -->
        <div class="col-lg-8 animate-fade-in-up delay-400">
            <div class="card h-100 shadow-sm">
                <div class="card-header bg-transparent border-0 py-3">
                    <h5 class="card-title mb-0"><i class="fas fa-chart-line me-2 text-primary"></i>Vote Activity (Last 30 Days)</h5>
                </div>
                <div class="card-body">
                    <canvas id="votesOverTimeChart" style="max-height: 350px;"></canvas>
                </div>
            </div>
        </div>

        <!-- Upcoming Elections -->
        <div class="col-lg-4 animate-fade-in-up delay-400">
            <div class="card h-100 shadow-sm">
                <div class="card-header bg-transparent border-0 py-3 d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">Upcoming</h5>
                    <a href="calendar.php" class="btn btn-sm btn-light">View All</a>
                </div>
                <div class="card-body p-0">
                    <div class="list-group list-group-flush">
                        <?php if(empty($upcoming_elections)): ?>
                            <div class="p-4 text-center text-muted">No upcoming elections scheduled.</div>
                        <?php else: ?>
                            <?php foreach ($upcoming_elections as $election): ?>
                            <div class="list-group-item px-3 py-3 border-0 border-bottom">
                                <div class="d-flex w-100 justify-content-between align-items-center mb-1">
                                    <h6 class="mb-0 text-truncate" style="max-width: 150px;" title="<?php echo htmlspecialchars($election['title']); ?>"><?php echo htmlspecialchars($election['title']); ?></h6>
                                    <small class="text-muted"><i class="far fa-clock me-1"></i> <?php echo date('M d', strtotime($election['start_time'])); ?></small>
                                </div>
                                <div class="d-flex justify-content-end">
                                    <a href="view_election.php?id=<?php echo $election['id']; ?>" class="btn btn-xs btn-outline-primary py-0" style="font-size: 0.75rem;">Manage</a>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function() {
    window.chartsToAnimate = window.chartsToAnimate || [];
    window.chartsToAnimate.push({
        elementId: 'votesOverTimeChart',
        init: function() {
            const ctx = document.getElementById('votesOverTimeChart').getContext('2d');

            const gradient = ctx.createLinearGradient(0, 0, 0, 300);
            gradient.addColorStop(0, 'rgba(13, 110, 253, 0.3)');
            gradient.addColorStop(1, 'rgba(13, 110, 253, 0)');

            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: <?php echo $chart_labels_json; ?>,
                    datasets: [{
                        label: 'Votes Cast',
                        data: <?php echo $chart_data_json; ?>,
                        backgroundColor: gradient,
                        borderColor: 'rgba(13, 110, 253, 1)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4,
                        pointBackgroundColor: 'rgba(13, 110, 253, 1)',
                        pointRadius: 3,
                        pointHoverRadius: 5
                    }]
                },
                options: {
                    animation: {
                        duration: 800,
                        easing: 'easeOutQuad'
                    },
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                stepSize: 1, // Only show whole numbers
                                color: '#6c757d'
                            },
                            grid: { color: 'rgba(0,0,0,0.05)' }
                        },
                        x: {
                            ticks: {
                                color: '#6c757d',
                                maxRotation: 0,
                                autoSkip: true,
                                maxTicksLimit: 15 // Show fewer labels on small screens
                            },
                            grid: { display: false }
                        }
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#212529',
                            displayColors: false
                        }
                    }
                }
            });
        }
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>