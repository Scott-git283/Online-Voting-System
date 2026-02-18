<?php
require_once __DIR__ . '/includes/header.php';

try {
    // 1. Voter Status Distribution
    $status_stmt = $pdo->query("SELECT status, COUNT(*) as count FROM users WHERE role = 'voter' GROUP BY status");
    $status_data = $status_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    
    $statuses = ['verified', 'pending', 'rejected'];
    $status_counts = [];
    foreach ($statuses as $s) {
        $status_counts[] = $status_data[$s] ?? 0;
    }

    // 2. Registration Trends (Last 6 Months)
    $reg_stmt = $pdo->query("
        SELECT DATE_FORMAT(created_at, '%Y-%m') as month_year, COUNT(*) as count 
        FROM users 
        WHERE role = 'voter' AND created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
        GROUP BY month_year 
        ORDER BY month_year ASC
    ");
    $reg_data = $reg_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    
    $reg_labels = [];
    $reg_counts = [];
    for ($i = 5; $i >= 0; $i--) {
        $date = date('Y-m', strtotime("-$i months"));
        $reg_labels[] = date('M Y', strtotime($date));
        $reg_counts[] = $reg_data[$date] ?? 0;
    }

    // 3. Voting Participation (Active Voters vs Inactive)
    // Active = Has voted in at least one election
    $total_voters = array_sum($status_counts);
    $active_voters_stmt = $pdo->query("SELECT COUNT(DISTINCT user_id) FROM votes");
    $active_voters = $active_voters_stmt->fetchColumn();
    $inactive_voters = $total_voters - $active_voters;

} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
}
?>

<div class="content-header">
    <h2>Voter Analytics</h2>
    <p class="text-muted">Insights into voter demographics and engagement.</p>
</div>

<section class="content">
    <div class="row g-4">
        <!-- Status Distribution -->
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-header"><h5 class="card-title mb-0">Voter Status</h5></div>
                <div class="card-body">
                    <canvas id="statusChart" style="max-height: 250px;"></canvas>
                </div>
            </div>
        </div>

        <!-- Participation -->
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-header"><h5 class="card-title mb-0">Voting Participation</h5></div>
                <div class="card-body">
                    <canvas id="participationChart" style="max-height: 250px;"></canvas>
                    <div class="text-center mt-3 small text-muted">
                        Based on users who have cast at least one vote.
                    </div>
                </div>
            </div>
        </div>

        <!-- Registration Trends -->
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header"><h5 class="card-title mb-0">Registration Trend</h5></div>
                <div class="card-body">
                    <canvas id="trendChart" style="max-height: 250px;"></canvas>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Status Chart
    new Chart(document.getElementById('statusChart'), {
        type: 'doughnut',
        data: {
            labels: ['Verified', 'Pending', 'Rejected'],
            datasets: [{
                data: <?php echo json_encode($status_counts); ?>,
                backgroundColor: ['#198754', '#ffc107', '#dc3545']
            }]
        },
        options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
    });

    // Participation Chart
    new Chart(document.getElementById('participationChart'), {
        type: 'pie',
        data: {
            labels: ['Has Voted', 'Never Voted'],
            datasets: [{
                data: [<?php echo $active_voters; ?>, <?php echo $inactive_voters; ?>],
                backgroundColor: ['#0d6efd', '#6c757d']
            }]
        },
        options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
    });

    // Trend Chart
    new Chart(document.getElementById('trendChart'), {
        type: 'line',
        data: {
            labels: <?php echo json_encode($reg_labels); ?>,
            datasets: [{
                label: 'New Registrations',
                data: <?php echo json_encode($reg_counts); ?>,
                borderColor: '#0dcaf0',
                backgroundColor: 'rgba(13, 202, 240, 0.1)',
                fill: true,
                tension: 0.4
            }]
        },
        options: { responsive: true, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }, plugins: { legend: { display: false } } }
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>