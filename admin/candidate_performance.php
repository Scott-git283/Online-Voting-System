<?php
require_once __DIR__ . '/includes/header.php';

$search_name = $_GET['name'] ?? '';
$performance_data = [];
$stats = [
    'total_runs' => 0,
    'total_wins' => 0,
    'avg_percentage' => 0
];
$chart_labels = [];
$chart_data = [];

try {
    // 1. Fetch distinct candidate names for autocomplete
    $stmt = $pdo->query("SELECT DISTINCT name FROM candidates ORDER BY name ASC");
    $all_candidates = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if ($search_name) {
        // 2. Find all instances of this candidate across elections
        $stmt = $pdo->prepare("
            SELECT c.id, c.name, c.position, c.party, c.photo, e.id as election_id, e.title as election_title, e.end_time
            FROM candidates c
            JOIN elections e ON c.election_id = e.id
            WHERE c.name = ?
            ORDER BY e.end_time DESC
        ");
        $stmt->execute([$search_name]);
        $participations = $stmt->fetchAll();

        $total_percentage = 0;

        foreach ($participations as $p) {
            // Get votes for this candidate
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM votes WHERE candidate_id = ?");
            $stmt->execute([$p['id']]);
            $my_votes = $stmt->fetchColumn();

            // Get total votes for this position in this election (to calculate percentage share)
            $stmt = $pdo->prepare("
                SELECT COUNT(v.id) 
                FROM votes v
                JOIN candidates c ON v.candidate_id = c.id
                WHERE v.election_id = ? AND c.position = ?
            ");
            $stmt->execute([$p['election_id'], $p['position']]);
            $total_position_votes = $stmt->fetchColumn();

            // Calculate percentage
            $percentage = $total_position_votes > 0 ? round(($my_votes / $total_position_votes) * 100, 2) : 0;

            // Check if winner (simple check: max votes for position)
            $stmt = $pdo->prepare("
                SELECT c.id, COUNT(v.id) as votes
                FROM candidates c
                LEFT JOIN votes v ON c.id = v.candidate_id
                WHERE c.election_id = ? AND c.position = ?
                GROUP BY c.id
                ORDER BY votes DESC
                LIMIT 1
            ");
            $stmt->execute([$p['election_id'], $p['position']]);
            $winner = $stmt->fetch();
            $is_winner = ($winner && $winner['id'] == $p['id'] && $my_votes > 0);

            $performance_data[] = [
                'election' => $p['election_title'],
                'date' => $p['end_time'],
                'position' => $p['position'],
                'party' => $p['party'],
                'votes' => $my_votes,
                'total_votes' => $total_position_votes,
                'percentage' => $percentage,
                'is_winner' => $is_winner
            ];

            if ($is_winner) $stats['total_wins']++;
            $total_percentage += $percentage;
        }

        $stats['total_runs'] = count($performance_data);
        if ($stats['total_runs'] > 0) {
            $stats['avg_percentage'] = round($total_percentage / $stats['total_runs'], 2);
        }
        
        // Prepare chart data (chronological order)
        $reversed_data = array_reverse($performance_data);
        $chart_labels = array_column($reversed_data, 'election');
        $chart_data = array_column($reversed_data, 'percentage');
    }

} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
}
?>

<div class="content-header animate-fade-in-up">
    <h2><i class="fas fa-user-tie me-2"></i>Candidate Performance</h2>
    <p class="text-muted">Analyze a candidate's history across multiple elections.</p>
</div>

<section class="content">
    <div class="card mb-4 animate-fade-in-up delay-100">
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-6">
                    <label for="name" class="form-label">Select Candidate</label>
                    <input type="text" class="form-control" id="name" name="name" list="candidate_list" placeholder="Type candidate name..." value="<?php echo htmlspecialchars($search_name); ?>" required>
                    <datalist id="candidate_list">
                        <?php foreach ($all_candidates as $c_name): ?>
                            <option value="<?php echo htmlspecialchars($c_name); ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search me-2"></i>Analyze</button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($search_name && empty($performance_data)): ?>
        <div class="alert alert-info animate-fade-in-up delay-200">No participation history found for "<strong><?php echo htmlspecialchars($search_name); ?></strong>".</div>
    <?php elseif (!empty($performance_data)): ?>
        <div class="row mb-4 g-3 animate-fade-in-up delay-200">
            <div class="col-md-4"><div class="stat-card"><i class="fas fa-poll-h me-3 text-info"></i><div><strong>Elections Contested:</strong><span class="fs-4 ms-2 fw-bold"><?php echo $stats['total_runs']; ?></span></div></div></div>
            <div class="col-md-4"><div class="stat-card"><i class="fas fa-trophy me-3 text-warning"></i><div><strong>Victories:</strong><span class="fs-4 ms-2 fw-bold"><?php echo $stats['total_wins']; ?></span></div></div></div>
            <div class="col-md-4"><div class="stat-card"><i class="fas fa-chart-pie me-3 text-success"></i><div><strong>Avg. Vote Share:</strong><span class="fs-4 ms-2 fw-bold"><?php echo $stats['avg_percentage']; ?>%</span></div></div></div>
        </div>

        <div class="row g-4 animate-fade-in-up delay-300">
            <div class="col-lg-8">
                <div class="card mb-4">
                    <div class="card-header"><h5 class="card-title mb-0"><i class="fas fa-history me-2"></i>Performance History</h5></div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead class="table-light"><tr><th>Election</th><th>Position</th><th>Party</th><th>Votes</th><th>Share</th><th>Result</th></tr></thead>
                                <tbody>
                                    <?php foreach ($performance_data as $row): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($row['election']); ?><br><small class="text-muted"><?php echo date('M Y', strtotime($row['date'])); ?></small></td>
                                            <td><?php echo htmlspecialchars($row['position']); ?></td>
                                            <td><?php echo htmlspecialchars($row['party']); ?></td>
                                            <td><?php echo $row['votes']; ?> / <?php echo $row['total_votes']; ?></td>
                                            <td>
                                                <div class="progress" style="height: 6px; width: 100px;">
                                                    <div class="progress-bar" style="width: <?php echo $row['percentage']; ?>%"></div>
                                                </div>
                                                <small><?php echo $row['percentage']; ?>%</small>
                                            </td>
                                            <td><?php echo $row['is_winner'] ? '<span class="badge bg-success">Winner</span>' : '<span class="badge bg-secondary">Lost</span>'; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card"><div class="card-header"><h5 class="card-title mb-0"><i class="fas fa-chart-line me-2"></i>Vote Share Trend</h5></div><div class="card-body"><canvas id="trendChart"></canvas></div></div>
            </div>
        </div>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            window.chartsToAnimate = window.chartsToAnimate || [];
            window.chartsToAnimate.push({
                elementId: 'trendChart',
                init: function() {
                    new Chart(document.getElementById('trendChart'), {
                        type: 'line',
                        data: {
                            labels: <?php echo json_encode($chart_labels); ?>,
                            datasets: [{
                                label: 'Vote Share %',
                                data: <?php echo json_encode($chart_data); ?>,
                                borderColor: '#0d6efd',
                                backgroundColor: 'rgba(13, 110, 253, 0.1)',
                                fill: true,
                                tension: 0.3
                            }]
                        },
                        options: {
                            animation: {
                                duration: 800,
                                easing: 'easeOutQuad'
                            },
                            responsive: true,
                            scales: { y: { beginAtZero: true, max: 100 } }
                        }
                    });
                }
            });
        });
        </script>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>