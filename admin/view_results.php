<?php
require_once __DIR__ . '/includes/header.php';

// 1. Get ID and fetch election data
$election_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$election_id) {
    set_message('danger', 'Invalid Election ID.');
    header('Location: dashboard.php');
    exit;
}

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

    // Get site settings for certificate
    $settings_file = __DIR__ . '/../config/settings.json';
    if (file_exists($settings_file)) {
        $settings = json_decode(file_get_contents($settings_file), true);
        $site_logo = $settings['site_logo'] ?? null;
    } else {
        $site_logo = null;
    }

    // Fetch candidates for this election, ordered by display order for consistent chart labels
    $stmt = $pdo->prepare("
        SELECT c.*, COUNT(v.id) as vote_count
        FROM candidates c
        LEFT JOIN votes v ON c.id = v.candidate_id AND v.election_id = ?
        WHERE c.election_id = ?
        GROUP BY c.id
        ORDER BY c.display_order ASC
    ");
    $stmt->execute([$election_id, $election_id]);
    $candidates_for_js = $stmt->fetchAll(); // Keep this order for JS mapping

    // Create a mapping from candidate ID to its index for efficient updates.
    $candidate_id_to_js_index = [];
    foreach ($candidates_for_js as $index => $candidate) {
        $candidate_id_to_js_index[$candidate['id']] = $index;
    }
    
    // Data for doughnut chart
    $chart_labels_array = array_column($candidates_for_js, 'name');
    $chart_labels = json_encode($chart_labels_array);
    $chart_data = json_encode(array_column($candidates_for_js, 'vote_count'));

    // Now, sort the array by vote_count for the initial display of the ranked list
    usort($candidates_for_js, function($a, $b) {
        return $b['vote_count'] <=> $a['vote_count'];
    });
    $candidates = $candidates_for_js;

    // Calculate total votes
    $total_votes = array_sum(array_column($candidates, 'vote_count'));

    // Find winner(s) for each position
    $candidates_by_position = [];
    foreach ($candidates as $candidate) {
        $candidates_by_position[$candidate['position']][] = $candidate;
    }

    $position_winners = [];
    foreach ($candidates_by_position as $position => $candidates_in_position) {
        if (!empty($candidates_in_position)) {
            $max_votes_for_position = $candidates_in_position[0]['vote_count'];
            if ($max_votes_for_position > 0) {
                $winners_for_position = array_filter($candidates_in_position, fn($c) => $c['vote_count'] == $max_votes_for_position);
                // Store full candidate arrays (re-indexed) so we can access ID and Name in HTML
                $position_winners[$position] = ['winners' => array_values($winners_for_position), 'votes' => $max_votes_for_position];
            }
        }
    }

    // Get a flat list of all winner names to highlight
    $all_winner_names = [];
    if (!empty($position_winners)) {
        foreach ($position_winners as $pos) {
            foreach ($pos['winners'] as $w) {
                $all_winner_names[] = $w['name'];
            }
        }
    }

    // Prepare chart styling arrays based on winners
    $pie_offsets = [];
    foreach ($chart_labels_array as $label) {
        if (in_array($label, $all_winner_names)) {
            $pie_offsets[] = 15; // Explode slice for winner
        } else {
            $pie_offsets[] = 0;
        }
    }

    // Fetch total registered voters for turnout calculation
    $total_registered_voters_stmt = $pdo->prepare("SELECT COUNT(*) FROM election_voters WHERE election_id = ?");
    $total_registered_voters_stmt->execute([$election_id]);
    $total_registered_voters = $total_registered_voters_stmt->fetchColumn();
    $turnout_percentage = $total_registered_voters > 0 ? round(($total_votes / $total_registered_voters) * 100, 2) : 0;

} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
    header('Location: dashboard.php');
    exit;
}
?>

<div class="content-header d-flex justify-content-between align-items-center">
    <div>
        <h2>Results: <?php echo htmlspecialchars($election['title']); ?></h2>
        <p class="text-muted mb-0">
            Total Votes Cast: <strong id="totalVotesCount"><?php echo $total_votes; ?></strong> | 
            Turnout: <strong id="turnoutPercentage"><?php echo $turnout_percentage; ?>%</strong> 
            (<span id="turnoutVotes"><?php echo $total_votes; ?></span> of <span id="turnoutRegistered"><?php echo $total_registered_voters; ?></span>)
            <?php if ($election['status'] === 'active'): ?>
                <span class="badge bg-success ms-2 animate-pulse">LIVE</span>
            <?php endif; ?>
        </p>
    </div>
    <div>
        <a href="print_results.php?id=<?php echo $election_id; ?>" target="_blank" class="btn btn-outline-primary"><i class="fas fa-print me-2"></i>Print Summary</a>
        <a href="voter_turnout_report.php?id=<?php echo $election_id; ?>" class="btn btn-outline-info"><i class="fas fa-hourglass-half me-2"></i>Turnout Report</a>
        <button id="exportPdf" class="btn btn-outline-danger"><i class="fas fa-file-pdf me-2"></i>Export to PDF</button>
        <a href="export_election_results.php?id=<?php echo $election_id; ?>" class="btn btn-outline-success"><i class="fas fa-file-csv me-2"></i>Export to CSV</a>
        <a href="dashboard.php" class="btn btn-light ms-2"><i class="fas fa-arrow-left me-2"></i>Back</a>
    </div>
</div>

<section class="content animate-fade-in-up delay-100">
    <!-- Winner Declaration -->
    <div id="winner-declarations">
        <?php if (!empty($position_winners)): ?>
            <?php foreach ($position_winners as $position => $data): ?>
                <div class="alert alert-success text-center mb-3">
                    <h5 class="alert-heading mb-1">Winner for <strong><?php echo htmlspecialchars($position); ?></strong></h5>
                    <p class="lead mb-0"><?php echo htmlspecialchars(implode(' & ', array_column($data['winners'], 'name'))); ?> with <?php echo $data['votes']; ?> vote<?php echo $data['votes'] > 1 ? 's' : ''; ?>.</p>
                    <?php if (count($data['winners']) === 1): ?>
                        <div class="mt-2">
                            <button class="btn btn-sm btn-outline-success generate-certificate-btn" data-winner-name="<?php echo htmlspecialchars($data['winners'][0]['name']); ?>" data-candidate-id="<?php echo $data['winners'][0]['id']; ?>" data-election-id="<?php echo $election_id; ?>" data-election-title="<?php echo htmlspecialchars($election['title']); ?>"><i class="fas fa-award me-1"></i> Download Winner Certificate</button>
                            <button class="btn btn-sm btn-outline-primary email-certificate-btn ms-1" data-winner-name="<?php echo htmlspecialchars($data['winners'][0]['name']); ?>" data-candidate-id="<?php echo $data['winners'][0]['id']; ?>" data-election-id="<?php echo $election_id; ?>" data-election-title="<?php echo htmlspecialchars($election['title']); ?>"><i class="fas fa-envelope me-1"></i> Email Certificate</button>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if (count($data['winners']) > 1): ?>
                    <div class="alert alert-warning text-center mb-3"><i class="fas fa-exclamation-triangle me-2"></i>A tie has occurred for the position of <strong><?php echo htmlspecialchars($position); ?></strong>.</div>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="row">
        <!-- Ranked List -->
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><h4 class="card-title mb-0"><i class="fas fa-poll-h me-2"></i>Ranked Results</h4></div>
                <div class="list-group list-group-flush" id="results-list">
                    <?php if (empty($candidates)): ?>
                        <div class="list-group-item text-center p-4 text-muted">No results to display.</div>
                    <?php else: ?>
                        <?php foreach ($candidates as $index => $candidate): ?>
                            <?php
                                $is_winner = in_array($candidate['name'], $all_winner_names);
                                $percentage = $total_votes > 0 ? ($candidate['vote_count'] / $total_votes) * 100 : 0;
                            ?>
                            <div class="list-group-item p-3 candidate-result-item <?php if ($is_winner) echo 'is-winner'; ?>" data-candidate-id="<?php echo $candidate['id']; ?>" data-votes="<?php echo $candidate['vote_count']; ?>">
                                <div class="d-flex align-items-center">
                                    <div class="rank-number me-3">#<?php echo $index + 1; ?></div>
                                    <img src="../assets/uploads/candidates/<?php echo htmlspecialchars($candidate['photo'] ?? 'default.png'); ?>" class="candidate-photo me-3" alt="<?php echo htmlspecialchars($candidate['name']); ?>">
                                    <div class="flex-grow-1">
                                        <h6 class="mb-0 fw-bold candidate-name"><?php echo htmlspecialchars($candidate['name']); ?> <?php if ($is_winner) echo '<i class="fas fa-crown text-warning winner-icon"></i>'; ?></h6>
                                        <small class="text-muted candidate-position"><?php echo htmlspecialchars($candidate['position']); ?></small>
                                    </div>
                                    <div class="text-end" style="min-width: 100px;">
                                        <div class="fw-bold fs-5 vote-count"><?php echo $candidate['vote_count']; ?></div>
                                        <small class="text-muted vote-percentage"><?php echo number_format($percentage, 2); ?>%</small>
                                    </div>
                                </div>
                                <div class="vote-bar-container mt-2">
                                    <div class="vote-bar <?php if ($is_winner) echo 'bg-warning'; ?>" style="width: <?php echo $percentage; ?>%;"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <!-- Vote Share Chart -->
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h4 class="card-title mb-0"><i class="fas fa-chart-pie me-2"></i>Vote Share</h4>
                    <button id="downloadChartBtn" class="btn btn-sm btn-outline-secondary" title="Download Chart Image"><i class="fas fa-download"></i></button>
                </div>
                <div class="card-body position-relative">
                    <div id="chartSpinner" class="position-absolute top-50 start-50 translate-middle">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                    </div>
                    <canvas id="pieChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Email Certificate Modal -->
<div class="modal fade" id="emailCertificateModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Email Certificate</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Send the certificate to <strong><span id="modalWinnerName"></span></strong>.</p>
                <div class="mb-3">
                    <label for="winnerEmail" class="form-label">Winner's Email Address</label>
                    <input type="email" class="form-control" id="winnerEmail" placeholder="name@example.com" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirmSendEmailBtn">Send Email</button>
            </div>
        </div>
    </div>
</div>

<!-- jsPDF Libraries -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.29/jspdf.plugin.autotable.min.js"></script>
<!-- QR Code Library -->
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<!-- Chart.js DataLabels Plugin -->
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.2.0/dist/chartjs-plugin-datalabels.min.js"></script>

<script>
// Define chart instance globally
var pieChart = null;

// Register chart animation configuration immediately
window.chartsToAnimate = window.chartsToAnimate || [];
window.chartsToAnimate.push({
    elementId: 'pieChart',
    init: function() {
        // Register plugins if available
        if (typeof ChartDataLabels !== 'undefined') {
            Chart.register(ChartDataLabels);
        }
        
        const centerTextPlugin = {
            id: 'centerText',
            beforeDraw(chart) {
                if (chart.config.type !== 'doughnut') return;
                const { ctx, width, height } = chart;
                ctx.save();
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.font = 'bold 14px sans-serif';
                ctx.fillStyle = '#6c757d';
                ctx.fillText('Total Votes', width / 2, height / 2 - 10);
                const totalVotes = chart.data.datasets[0].data.reduce((a, b) => a + b, 0);
                ctx.font = 'bold 24px sans-serif';
                ctx.fillStyle = '#212529';
                ctx.fillText(totalVotes, width / 2, height / 2 + 15);
                ctx.restore();
            }
        };
        Chart.register(centerTextPlugin);

        const ctx = document.getElementById('pieChart').getContext('2d');
        pieChart = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: <?php echo $chart_labels; ?>,
                datasets: [{
                    data: <?php echo $chart_data; ?>,
                    backgroundColor: ['#0d6efd', '#198754', '#ffc107', '#0dcaf0', '#6f42c1', '#d63384', '#fd7e14', '#20c997'],
                    offset: <?php echo json_encode($pie_offsets); ?>,
                    borderWidth: 4,
                    borderColor: document.documentElement.getAttribute('data-theme') === 'dark' ? '#1e1e1e' : '#fff'
                }]
            },
            options: {
                cutout: '65%',
                responsive: true,
                maintainAspectRatio: false,
                animation: {
                    duration: 800,
                    easing: 'easeOutQuad',
                    onComplete: function() {
                        const spinner = document.getElementById('chartSpinner');
                        if (spinner) spinner.classList.add('d-none');
                    }
                },
                plugins: {
                    legend: { display: false },
                    datalabels: { display: false }
                }
            }
        });
    }
});

$(function() {
    const siteLogoFile = <?php echo json_encode($site_logo); ?>;
    const siteLogoPath = siteLogoFile ? `../assets/images/logo/${siteLogoFile}` : null;
    const siteName = <?php echo json_encode($site_name); ?>;

    // =========================
    // EVENT LISTENERS
    // =========================
    $('#exportPdf').on('click', function() {
        const { jsPDF } = window.jspdf;
        const doc = new jsPDF();
        
        // Title
        doc.setFontSize(18);
        doc.text("Election Results: " + <?php echo json_encode($election['title']); ?>, 14, 22);
        
        // Stats
        doc.setFontSize(11);
        doc.setTextColor(100);
        doc.text("Total Votes: " + $('#totalVotesCount').text(), 14, 30);
        doc.text("Turnout: " + $('#turnoutPercentage').text(), 14, 36);
        
        // Table
        const headers = [['Rank', 'Candidate', 'Position', 'Votes', 'Percentage']];
        const data = [];
        
        $('#results-list .candidate-result-item').each(function() {
            const rank = $(this).find('.rank-number').text();
            const name = $(this).find('.candidate-name').clone().children().remove().end().text().trim();
            const position = $(this).find('.candidate-position').text();
            const votes = $(this).find('.vote-count').text();
            const percent = $(this).find('.vote-percentage').text();
            data.push([rank, name, position, votes, percent]);
        });
        
        doc.autoTable({
            head: headers,
            body: data,
            startY: 45,
            theme: 'grid',
            headStyles: { fillColor: [13, 110, 253] }
        });
        
        doc.save("Election_Results.pdf");
    });

    $('#downloadChartBtn').on('click', function() {
        if (pieChart) {
            const a = document.createElement('a');
            a.href = pieChart.toBase64Image();
            a.download = 'vote_share_chart.png';
            a.click();
        }
    });

    // Reusable function to generate PDF object
    function generateCertificateDoc(winnerName, electionTitle, candidateId, electionId) {
        const { jsPDF } = window.jspdf;
        const doc = new jsPDF({ orientation: 'landscape' });

        // Border
        doc.setLineWidth(3);
        doc.setDrawColor(13, 110, 253);
        doc.rect(10, 10, 277, 190);
        doc.setLineWidth(1);
        doc.setDrawColor(200, 200, 200);
        doc.rect(15, 15, 267, 180);

        // Content
        doc.setFont("helvetica", "bold");
        doc.setFontSize(40);
        doc.setTextColor(13, 110, 253);
        doc.text("Certificate of Victory", 148.5, 50, { align: "center" });

        doc.setFont("helvetica", "normal");
        doc.setFontSize(16);
        doc.setTextColor(100, 100, 100);
        doc.text("This certifies that", 148.5, 75, { align: "center" });

        doc.setFont("times", "bolditalic");
        doc.setFontSize(36);
        doc.setTextColor(33, 37, 41);
        doc.text(winnerName, 148.5, 100, { align: "center" });

        doc.setFont("helvetica", "normal");
        doc.setFontSize(16);
        doc.setTextColor(100, 100, 100);
        doc.text("has been duly elected as the winner of the", 148.5, 125, { align: "center" });
        
        doc.setFont("helvetica", "bold");
        doc.setFontSize(22);
        doc.setTextColor(33, 37, 41);
        doc.text(electionTitle, 148.5, 140, { align: "center" });

        const today = new Date().toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
        doc.setFontSize(12);
        doc.setFont("helvetica", "normal");
        doc.setTextColor(100, 100, 100);
        doc.text(`Issued on: ${today}`, 148.5, 160, { align: "center" });

        // Signature
        doc.setLineWidth(0.5);
        doc.setDrawColor(0, 0, 0);
        doc.line(200, 175, 260, 175);
        doc.setFontSize(10);
        doc.text("Election Commission", 230, 182, { align: "center" });

        // QR Code
        const qrDiv = document.createElement('div');
        // Generate Certificate ID: Base64(ElectionID-CandidateID)
        const certId = btoa(electionId + '-' + candidateId);
        const verifyUrl = window.location.origin + '/Online_voting_system/verify_certificate.php?id=' + certId;
        const verificationText = verifyUrl;
        
        new QRCode(qrDiv, {
            text: verificationText,
            width: 100,
            height: 100,
            correctLevel : QRCode.CorrectLevel.M
        });

        const qrCanvas = qrDiv.querySelector('canvas');
        if (qrCanvas) {
            const qrImgData = qrCanvas.toDataURL('image/png');
            doc.addImage(qrImgData, 'PNG', 25, 155, 30, 30);
            doc.setFontSize(8);
            doc.setTextColor(150, 150, 150);
            doc.text("Scan to Verify", 40, 189, { align: "center" });
            
            // Add Cert ID text
            doc.setFontSize(8);
            doc.text("Cert ID: " + certId, 40, 193, { align: "center" });
        }

        return doc;
    }

    $(document).on('click', '.generate-certificate-btn', function() {
        const winnerName = $(this).data('winner-name');
        const electionTitle = $(this).data('election-title');
        const candidateId = $(this).data('candidate-id');
        const electionId = $(this).data('election-id');
        
        const doc = generateCertificateDoc(winnerName, electionTitle, candidateId, electionId);
        doc.save(`Certificate-${winnerName.replace(/\s+/g, '_')}.pdf`);
    });

    // Email Certificate Logic
    let emailData = {};
    $(document).on('click', '.email-certificate-btn', function() {
        emailData = {
            winnerName: $(this).data('winner-name'),
            electionTitle: $(this).data('election-title'),
            candidateId: $(this).data('candidate-id'),
            electionId: $(this).data('election-id')
        };
        $('#modalWinnerName').text(emailData.winnerName);
        $('#winnerEmail').val('');
        new bootstrap.Modal(document.getElementById('emailCertificateModal')).show();
    });

    $('#confirmSendEmailBtn').on('click', function() {
        const email = $('#winnerEmail').val();
        if (!email) {
            alert("Please enter an email address.");
            return;
        }

        const btn = $(this);
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-2"></i>Sending...');

        // Generate PDF Data URI
        const doc = generateCertificateDoc(emailData.winnerName, emailData.electionTitle, emailData.candidateId, emailData.electionId);
        const pdfData = doc.output('datauristring');

        $.ajax({
            url: 'send_certificate.php',
            method: 'POST',
            data: {
                csrf_token: '<?php echo generate_csrf_token(); ?>',
                email: email,
                winner_name: emailData.winnerName,
                election_title: emailData.electionTitle,
                pdf_data: pdfData
            },
            success: function(response) {
                if (response.status === 'success') {
                    alert(response.message);
                    bootstrap.Modal.getInstance(document.getElementById('emailCertificateModal')).hide();
                } else {
                    alert('Error: ' + response.message);
                }
            },
            error: function() { alert('An error occurred while sending the email.'); },
            complete: function() { btn.prop('disabled', false).text('Send Email'); }
        });
    });

    // =========================
    // LIVE UPDATE LOGIC
    // =========================
    <?php if ($election['status'] === 'active'): ?>
        const electionId = <?php echo $election_id; ?>;

        function updateDashboard(data) {
            // Update header stats
            $('#totalVotesCount').text(data.total_votes);
            $('#turnoutPercentage').text(data.turnout_percentage + '%');
            $('#turnoutVotes').text(data.total_votes);
            $('#turnoutRegistered').text(data.total_registered);

            // Determine winners
            const candidatesByPosition = data.results.reduce((acc, r) => {
                acc[r.position] = acc[r.position] || [];
                acc[r.position].push({ id: r.id, vote_count: r.vote_count });
                return acc;
            }, {});
            const allWinnerIds = [];
            for (const position in candidatesByPosition) {
                candidatesByPosition[position].sort((a, b) => b.vote_count - a.vote_count);
                const maxVotes = candidatesByPosition[position][0]?.vote_count || 0;
                if (maxVotes > 0) {
                    const winners = candidatesByPosition[position].filter(c => c.vote_count === maxVotes);
                    winners.forEach(w => allWinnerIds.push(w.id));
                }
            }

            // Update the list and chart
            const resultsList = $('#results-list');
            const candidateIdToJsIndex = <?php echo json_encode($candidate_id_to_js_index); ?>;

            data.results.forEach(result => {
                const row = resultsList.find(`[data-candidate-id="${result.id}"]`);
                if (row.length) {
                    const newVoteCount = result.vote_count;
                    const percentage = data.total_votes > 0 ? ((newVoteCount / data.total_votes) * 100) : 0;
                    const isWinner = allWinnerIds.includes(result.id);

                    const currentCount = parseInt(row.attr('data-votes'), 10);
                    if (newVoteCount > currentCount) {
                        row.addClass('vote-update-flash');
                        setTimeout(() => { row.removeClass('vote-update-flash'); }, 1500);
                    }

                    row.attr('data-votes', newVoteCount);
                    row.find('.vote-count').text(newVoteCount);
                    row.find('.vote-percentage').text(percentage.toFixed(2) + '%');
                    row.find('.vote-bar').css('width', percentage + '%');

                    row.toggleClass('is-winner', isWinner);
                    row.find('.vote-bar').toggleClass('bg-warning', isWinner);
                    if (isWinner && row.find('.winner-icon').length === 0) {
                        row.find('.candidate-name').append(' <i class="fas fa-crown text-warning winner-icon"></i>');
                    } else if (!isWinner) {
                        row.find('.winner-icon').remove();
                    }
                }
                
                // Update chart data
                const chartIndex = candidateIdToJsIndex[result.id];
                if (chartIndex !== undefined && pieChart) {
                    pieChart.data.datasets[0].data[chartIndex] = result.vote_count;
                }
            });
            
            if (pieChart) {
                pieChart.data.datasets[0].offset = pieChart.data.labels.map((l, i) => {
                    const candidateId = Object.keys(candidateIdToJsIndex).find(key => candidateIdToJsIndex[key] === i);
                    return allWinnerIds.includes(parseInt(candidateId)) ? 15 : 0;
                });
                pieChart.update('none');
            }

            // Re-sort the list in the DOM
            let rows = resultsList.children('.candidate-result-item').get();
            rows.sort((a, b) => parseInt($(b).attr('data-votes'), 10) - parseInt($(a).attr('data-votes'), 10));
            $.each(rows, (index, row) => {
                $(row).find('.rank-number').text('#' + (index + 1));
                resultsList.append(row);
            });
        }

        window.fetchLiveResults = () => {
            fetch(`api_get_results.php?id=${electionId}`)
                .then(response => response.json())
                .then(data => { if (data.status === 'success') updateDashboard(data); })
                .catch(error => console.error('Error fetching live results:', error));
        };

        window.fetchLiveResults();
        setInterval(window.fetchLiveResults, 5000);
    <?php endif; ?>
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
