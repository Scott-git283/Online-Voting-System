<?php
require_once __DIR__ . '/includes/header.php';

// 1. Get ID and fetch election data
$election_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$election_id) {
    set_message('danger', 'Invalid Election ID.');
    header('Location: dashboard.php');
    exit;
}

$compare_id = filter_input(INPUT_GET, 'compare_id', FILTER_VALIDATE_INT);

try {
    // Fetch election details
    $stmt = $pdo->prepare("SELECT * FROM elections WHERE id = ?");
    $stmt->execute([$election_id]);
    $election = $stmt->fetch();

    if (!$election) {
        set_message('danger', 'Election not found.');
        header('Location: dashboard.php');
        exit;
    }

    // Fetch other elections for comparison dropdown
    $others_stmt = $pdo->prepare("SELECT id, title FROM elections WHERE id != ? AND status != 'draft' ORDER BY start_time DESC");
    $others_stmt->execute([$election_id]);
    $other_elections = $others_stmt->fetchAll();

    // Fetch total registered voters
    $reg_stmt = $pdo->prepare("SELECT COUNT(*) FROM election_voters WHERE election_id = ?");
    $reg_stmt->execute([$election_id]);
    $total_registered = (int)$reg_stmt->fetchColumn();

    // Fetch votes grouped by hour
    $votes_stmt = $pdo->prepare("
        SELECT HOUR(voted_at) as vote_hour, COUNT(id) as vote_count
        FROM votes
        WHERE election_id = ?
        GROUP BY vote_hour
        ORDER BY vote_hour ASC
    ");
    $votes_stmt->execute([$election_id]);
    $hourly_votes_raw = $votes_stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    // Initialize hourly data array for all 24 hours
    $hourly_data = array_fill(0, 24, [
        'hour_label' => '',
        'votes' => 0,
        'cumulative_votes' => 0,
        'turnout_percent' => 0
    ]);

    $cumulative_votes = 0;
    $total_votes = array_sum($hourly_votes_raw);

    for ($hour = 0; $hour < 24; $hour++) {
        $hour_label = date("g A", strtotime("$hour:00")); // e.g., 9 AM, 10 PM
        $votes_this_hour = $hourly_votes_raw[$hour] ?? 0;
        $cumulative_votes += $votes_this_hour;
        
        $turnout_percent = $total_registered > 0 ? round(($cumulative_votes / $total_registered) * 100, 2) : 0;

        $hourly_data[$hour] = [
            'hour_label' => $hour_label,
            'votes' => $votes_this_hour,
            'cumulative_votes' => $cumulative_votes,
            'turnout_percent' => $turnout_percent
        ];
    }
    
    $final_turnout = $total_registered > 0 ? round(($total_votes / $total_registered) * 100, 2) : 0;

    // Prepare data for Chart.js
    $chart_labels = json_encode(array_column($hourly_data, 'hour_label'));
    $chart_votes_data = json_encode(array_column($hourly_data, 'votes'));
    $chart_turnout_data = json_encode(array_column($hourly_data, 'turnout_percent'));

    // Comparison Logic
    $compare_chart_data = json_encode([]);
    $compare_title = '';
    
    if ($compare_id) {
        $comp_stmt = $pdo->prepare("SELECT title FROM elections WHERE id = ?");
        $comp_stmt->execute([$compare_id]);
        $comp_election = $comp_stmt->fetch();
        
        if ($comp_election) {
            $compare_title = $comp_election['title'];
            
            $comp_reg_stmt = $pdo->prepare("SELECT COUNT(*) FROM election_voters WHERE election_id = ?");
            $comp_reg_stmt->execute([$compare_id]);
            $comp_registered = (int)$comp_reg_stmt->fetchColumn();
            
            $comp_votes_stmt = $pdo->prepare("SELECT HOUR(voted_at) as vote_hour, COUNT(id) as vote_count FROM votes WHERE election_id = ? GROUP BY vote_hour");
            $comp_votes_stmt->execute([$compare_id]);
            $comp_raw = $comp_votes_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            
            $comp_data = [];
            $comp_cumulative = 0;
            for ($h = 0; $h < 24; $h++) {
                $v = $comp_raw[$h] ?? 0;
                $comp_cumulative += $v;
                $p = $comp_registered > 0 ? round(($comp_cumulative / $comp_registered) * 100, 2) : 0;
                $comp_data[] = $p;
            }
            $compare_chart_data = json_encode($comp_data);
        }
    }

    // Heatmap Data
    $heatmap_stmt = $pdo->prepare("
        SELECT DAYOFWEEK(voted_at) as day_num, HOUR(voted_at) as hour_num, COUNT(id) as vote_count
        FROM votes
        WHERE election_id = ?
        GROUP BY day_num, hour_num
    ");
    $heatmap_stmt->execute([$election_id]);
    $heatmap_rows = $heatmap_stmt->fetchAll();

    $heatmap_data = [];
    $max_heat = 1; // Default to 1 to avoid division by zero
    foreach ($heatmap_rows as $r) {
        $heatmap_data[$r['day_num']][$r['hour_num']] = $r['vote_count'];
        if ($r['vote_count'] > $max_heat) $max_heat = $r['vote_count'];
    }

} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
    header('Location: dashboard.php');
    exit;
}
?>

<div class="content-header d-flex justify-content-between align-items-center">
    <div>
        <h2>Voter Turnout Report</h2>
        <p class="text-muted">Hourly breakdown for: <strong><?php echo htmlspecialchars($election['title']); ?></strong></p>
    </div>
    <div>
        <a href="export_turnout_csv.php?id=<?php echo $election_id; ?>" class="btn btn-success me-2"><i class="fas fa-file-csv me-2"></i>Export CSV</a>
        <a href="view_results.php?id=<?php echo $election_id; ?>" class="btn btn-light"><i class="fas fa-arrow-left me-2"></i>Back to Results</a>
    </div>
</div>

<!-- Comparison Filter -->
<div class="card mb-4">
    <div class="card-body py-3">
        <form method="GET" class="row align-items-center g-2">
            <input type="hidden" name="id" value="<?php echo $election_id; ?>">
            <div class="col-auto"><label class="fw-bold">Compare with:</label></div>
            <div class="col-auto">
                <select name="compare_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">-- Select Election --</option>
                    <?php foreach ($other_elections as $opt): ?>
                        <option value="<?php echo $opt['id']; ?>" <?php echo $compare_id == $opt['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($opt['title']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($compare_id): ?>
                <div class="col-auto"><a href="voter_turnout_report.php?id=<?php echo $election_id; ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-times"></i> Clear</a></div>
            <?php endif; ?>
        </form>
    </div>
</div>

<section class="content">
    <!-- Summary Stats -->
    <div class="row mb-4">
        <div class="col-md-4"><div class="stat-card"><strong>Total Votes:</strong> <?php echo $total_votes; ?></div></div>
        <div class="col-md-4"><div class="stat-card"><strong>Registered Voters:</strong> <?php echo $total_registered; ?></div></div>
        <div class="col-md-4"><div class="stat-card"><strong>Final Turnout:</strong> <?php echo $final_turnout; ?>%</div></div>
    </div>

    <!-- Chart -->
    <div class="card mb-4">
        <div class="card-header"><h4 class="card-title">Votes per Hour</h4></div>
        <div class="card-body">
            <canvas id="turnoutChart" style="max-height: 350px;"></canvas>
        </div>
    </div>

    <!-- Heatmap -->
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title mb-0">Voting Activity Heatmap</h4>
            <div>
                <button class="btn btn-sm btn-outline-secondary" id="exportHeatmapPng"><i class="fas fa-image me-1"></i> PNG</button>
                <button class="btn btn-sm btn-outline-danger" id="exportHeatmapPdf"><i class="fas fa-file-pdf me-1"></i> PDF</button>
            </div>
        </div>
        <div class="card-body bg-white" id="heatmapContainer">
            <div class="table-responsive">
                <table class="table table-borderless" style="border-collapse: separate; border-spacing: 2px;">
                    <thead>
                        <tr>
                            <th style="width: 100px;"></th>
                            <?php for($h=0; $h<24; $h++): ?>
                                <th class="text-center text-muted small p-1" style="font-weight: normal;"><?php echo $h; ?></th>
                            <?php endfor; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $weekdays = [1=>'Sun', 2=>'Mon', 3=>'Tue', 4=>'Wed', 5=>'Thu', 6=>'Fri', 7=>'Sat'];
                        foreach($weekdays as $d_num => $d_name): 
                        ?>
                            <tr>
                                <td class="fw-bold text-end pe-3 align-middle"><?php echo $d_name; ?></td>
                                <?php for($h=0; $h<24; $h++): ?>
                                    <?php 
                                        $count = $heatmap_data[$d_num][$h] ?? 0;
                                        $alpha = $count > 0 ? 0.15 + (0.85 * ($count / $max_heat)) : 0.05;
                                        $bg = $count > 0 ? "rgba(13, 110, 253, $alpha)" : "#f8f9fa";
                                        $text_color = $alpha > 0.5 ? '#fff' : '#212529';
                                    ?>
                                    <td class="text-center align-middle rounded small p-1" style="background-color: <?php echo $bg; ?>; color: <?php echo $text_color; ?>; height: 30px;" title="<?php echo "$d_name $h:00 - $count votes"; ?>">
                                        <?php echo $count > 0 ? $count : ''; ?>
                                    </td>
                                <?php endfor; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="text-center text-muted small mt-2">Rows: Days of Week | Columns: Hours of Day (0-23) | Intensity: Vote Volume</div>
        </div>
    </div>

    <!-- Data Table -->
    <div class="card">
        <div class="card-header"><h4 class="card-title">Detailed Hourly Data</h4></div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th>Hour</th>
                            <th class="text-center">Votes in Hour</th>
                            <th class="text-center">Cumulative Votes</th>
                            <th class="text-end">Cumulative Turnout</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($hourly_data as $data): ?>
                            <tr>
                                <td><?php echo $data['hour_label']; ?></td>
                                <td class="text-center"><?php echo $data['votes']; ?></td>
                                <td class="text-center"><?php echo $data['cumulative_votes']; ?></td>
                                <td class="text-end"><?php echo $data['turnout_percent']; ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<!-- Export Libraries -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('turnoutChart').getContext('2d');
    const compareData = <?php echo $compare_chart_data; ?>;

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: <?php echo $chart_labels; ?>,
            datasets: [{
                label: 'Votes per Hour',
                data: <?php echo $chart_votes_data; ?>,
                backgroundColor: 'rgba(13, 110, 253, 0.6)',
                borderColor: 'rgba(13, 110, 253, 1)',
                borderWidth: 1,
                yAxisID: 'y',
            }, {
                label: 'Turnout % (Current)',
                data: <?php echo $chart_turnout_data; ?>,
                type: 'line',
                borderColor: 'rgba(25, 135, 84, 1)',
                backgroundColor: 'rgba(25, 135, 84, 0.1)',
                fill: true,
                tension: 0.3,
                yAxisID: 'y1',
            }
            <?php if ($compare_id): ?>
            , {
                label: 'Turnout % (<?php echo htmlspecialchars($compare_title); ?>)',
                data: compareData,
                type: 'line',
                borderColor: 'rgba(220, 53, 69, 1)',
                backgroundColor: 'rgba(220, 53, 69, 0.05)',
                borderDash: [5, 5],
                tension: 0.3,
                yAxisID: 'y1',
            }
            <?php endif; ?>
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: { beginAtZero: true, type: 'linear', position: 'left', title: { display: true, text: 'Number of Votes' }, ticks: { stepSize: 1 } },
                y1: { beginAtZero: true, max: 100, type: 'linear', position: 'right', title: { display: true, text: 'Turnout (%)' }, grid: { drawOnChartArea: false } }
            }
        }
    });

    // Export Heatmap Logic
    document.getElementById('exportHeatmapPng').addEventListener('click', function() {
        const element = document.getElementById('heatmapContainer');
        html2canvas(element).then(canvas => {
            const link = document.createElement('a');
            link.download = 'voting_heatmap.png';
            link.href = canvas.toDataURL();
            link.click();
        });
    });

    document.getElementById('exportHeatmapPdf').addEventListener('click', function() {
        const element = document.getElementById('heatmapContainer');
        const { jsPDF } = window.jspdf;
        
        html2canvas(element).then(canvas => {
            const imgData = canvas.toDataURL('image/png');
            const pdf = new jsPDF('l', 'mm', 'a4'); // Landscape
            const imgProps = pdf.getImageProperties(imgData);
            const pdfWidth = pdf.internal.pageSize.getWidth() - 20; // 10mm margin each side
            const pdfHeight = (imgProps.height * pdfWidth) / imgProps.width;
            
            pdf.addImage(imgData, 'PNG', 10, 10, pdfWidth, pdfHeight);
            pdf.save('voting_heatmap.pdf');
        });
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>