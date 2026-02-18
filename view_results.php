<?php
require_once 'includes/voter_header.php';

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$election_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$user_role = $_SESSION['role'] ?? 'voter';

try {
    // Fetch Election Details
    $stmt = $pdo->prepare("SELECT * FROM elections WHERE id = ?");
    $stmt->execute([$election_id]);
    $election = $stmt->fetch();

    if (!$election) {
        set_message('danger', 'Election not found.');
        header("Location: index.php");
        exit;
    }

    // Access Control: Voters can only see results if election is closed
    if ($user_role !== 'admin' && $election['status'] !== 'closed') {
        set_message('warning', 'Results are not available until the election is closed.');
        header("Location: voter_dashboard.php");
        exit;
    }

    // Fetch Results (Candidates and Vote Counts)
    $stmt = $pdo->prepare("
        SELECT c.*, COUNT(v.id) as vote_count 
        FROM candidates c 
        LEFT JOIN votes v ON c.id = v.candidate_id AND v.election_id = ? 
        WHERE c.election_id = ? 
        GROUP BY c.id 
        ORDER BY vote_count DESC
    ");
    $stmt->execute([$election_id, $election_id]);
    $results = $stmt->fetchAll();

    // Calculate Total Votes
    $total_votes = 0;
    foreach ($results as $row) {
        $total_votes += $row['vote_count'];
    }

    // Prepare Data for Chart
    $chart_labels = [];
    $chart_data = [];
    foreach ($results as $row) {
        $chart_labels[] = $row['name'];
        $chart_data[] = $row['vote_count'];
    }
} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
    header("Location: index.php");
    exit;
}
?>

<div class="animate-fade-up">
    <div class="row">
        <div class="col-lg-10 mx-auto">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body p-4 text-center">
                    <h2 class="fw-bold text-primary mb-2"><?php echo htmlspecialchars($election['title']); ?></h2>
                    <p class="text-muted mb-3">Election Results</p>
                    <div class="badge bg-<?php echo $election['status'] === 'closed' ? 'danger' : 'success'; ?> px-3 py-2">
                        <?php echo ucfirst($election['status']); ?>
                    </div>
                    <div class="mt-3 text-muted">
                        <strong>Total Votes Cast:</strong> <?php echo $total_votes; ?>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-lg-7">
                    <!-- Bar Chart Section -->
                    <div class="card shadow-sm border-0 mb-4">
                        <div class="card-body p-4 position-relative">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="card-title mb-0">Vote Trend</h5>
                                <button class="btn btn-sm btn-outline-secondary" id="downloadLineChart"><i class="fas fa-download me-1"></i> PNG</button>
                            </div>
                            <div id="resultsChartSpinner" class="position-absolute top-50 start-50 translate-middle">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Loading...</span>
                                </div>
                            </div>
                            <canvas id="resultsChart" style="max-height: 300px;"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5">
                    <!-- Pie Chart Section -->
                    <div class="card shadow-sm border-0 mb-4">
                        <div class="card-body p-4 position-relative">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="card-title mb-0">Vote Share</h5>
                                <button class="btn btn-sm btn-outline-secondary" id="downloadPieChart"><i class="fas fa-download me-1"></i> PNG</button>
                            </div>
                            <div id="pieChartSpinner" class="position-absolute top-50 start-50 translate-middle">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Loading...</span>
                                </div>
                            </div>
                            <canvas id="pieChart" style="max-height: 300px;"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Detailed List -->
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold">Candidate Breakdown</h5>
                </div>
                <div class="list-group list-group-flush">
                    <?php foreach ($results as $candidate):
                        $percentage = $total_votes > 0 ? round(($candidate['vote_count'] / $total_votes) * 100, 1) : 0;
                    ?>
                        <div class="list-group-item p-3">
                            <div class="d-flex align-items-center mb-2">
                                <?php if (!empty($candidate['photo'])): ?>
                                    <img src="assets/uploads/candidates/<?php echo htmlspecialchars($candidate['photo']); ?>" class="rounded-circle me-3" width="40" height="40" style="object-fit: cover;">
                                <?php else: ?>
                                    <div class="rounded-circle bg-light d-flex align-items-center justify-content-center me-3" style="width: 40px; height: 40px;"><i class="fas fa-user text-secondary"></i></div>
                                <?php endif; ?>
                                <div class="flex-grow-1">
                                    <h6 class="mb-0 fw-bold"><?php echo htmlspecialchars($candidate['name']); ?></h6>
                                    <small class="text-muted"><?php echo $candidate['vote_count']; ?> votes</small>
                                </div>
                                <div class="fw-bold text-primary"><?php echo $percentage; ?>%</div>
                            </div>
                            <div class="progress" style="height: 6px;">
                                <div class="progress-bar" role="progressbar" style="width: <?php echo $percentage; ?>%" aria-valuenow="<?php echo $percentage; ?>" aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.2.0/dist/chartjs-plugin-datalabels.min.js"></script>
<script>
    const ctx = document.getElementById('resultsChart').getContext('2d');
    const lineChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($chart_labels); ?>,
            datasets: [{
                label: 'Votes',
                data: <?php echo json_encode($chart_data); ?>,
                backgroundColor: 'rgba(13, 110, 253, 0.1)',
                borderColor: 'rgba(13, 110, 253, 1)',
                borderWidth: 2,
                fill: true,
                tension: 0.3
            }]
        },
        options: {
            responsive: true,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1
                    }
                }
            },
            plugins: {
                legend: {
                    display: false
                }
            },
            animation: {
                onComplete: function() {
                    $('#resultsChartSpinner').addClass('d-none');
                }
            }
        }
    });

    const pieCtx = document.getElementById('pieChart').getContext('2d');
    Chart.register(ChartDataLabels);
    const pieChart = new Chart(pieCtx, {
        type: 'pie',
        data: {
            labels: <?php echo json_encode($chart_labels); ?>,
            datasets: [{
                data: <?php echo json_encode($chart_data); ?>,
                backgroundColor: ['#0d6efd', '#198754', '#ffc107', '#0dcaf0', '#6f42c1', '#d63384', '#fd7e14', '#20c997'],
                hoverOffset: 4
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    position: 'bottom'
                },
                datalabels: {
                    formatter: (value, ctx) => {
                        const labelType = document.querySelector('input[name="pieLabelTypePublic"]:checked').id;
                        if (value === 0) return '';
                        if (labelType === 'piePercentPublic') {
                            const total = ctx.chart.data.datasets[0].data.reduce((a, b) => a + b, 0);
                            const percentage = (value / total * 100);
                            if (percentage < 5) return '';
                            return percentage.toFixed(1) + '%';
                        }
                        return value;
                    },
                    color: '#fff',
                    font: {
                        weight: 'bold',
                        size: 14,
                    },
                    textStrokeColor: '#333',
                    textStrokeWidth: 2
                }
            },
            animation: {
                onComplete: function() {
                    $('#pieChartSpinner').addClass('d-none');
                }
            }
        }
    });

    function downloadChart(chartInstance, filename) {
        const link = document.createElement('a');
        link.href = chartInstance.toBase64Image('image/png', 1.0);
        link.download = filename;
        link.click();
    }

    document.getElementById('downloadLineChart').addEventListener('click', function() {
        downloadChart(lineChart, 'vote-trend-chart.png');
    });

    document.getElementById('downloadPieChart').addEventListener('click', function() {
        downloadChart(pieChart, 'vote-share-chart.png');
    });

    document.querySelectorAll('input[name="pieLabelTypePublic"]').forEach(radio => {
        radio.addEventListener('change', () => {
            pieChart.update();
        });
    });
</script>

<?php require 'includes/footer.php'; ?>