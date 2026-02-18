<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    header("Location: ../login.php");
    exit;
}

$election_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$election_id) {
    die("Invalid Election ID");
}

try {
    // Fetch election details
    $stmt = $pdo->prepare("SELECT * FROM elections WHERE id = ?");
    $stmt->execute([$election_id]);
    $election = $stmt->fetch();

    if (!$election) {
        die("Election not found");
    }

    // Fetch candidates and results
    $stmt = $pdo->prepare("
        SELECT c.*, COUNT(v.id) as vote_count
        FROM candidates c
        LEFT JOIN votes v ON c.id = v.candidate_id AND v.election_id = ?
        WHERE c.election_id = ?
        GROUP BY c.id
        ORDER BY c.position, vote_count DESC
    ");
    $stmt->execute([$election_id, $election_id]);
    $candidates = $stmt->fetchAll();

    // Calculate stats
    $reg_stmt = $pdo->prepare("SELECT COUNT(*) FROM election_voters WHERE election_id = ?");
    $reg_stmt->execute([$election_id]);
    $total_registered = $reg_stmt->fetchColumn();
    
    // Get distinct voters count (actual turnout)
    $turnout_stmt = $pdo->prepare("SELECT COUNT(DISTINCT user_id) FROM votes WHERE election_id = ?");
    $turnout_stmt->execute([$election_id]);
    $actual_voters = $turnout_stmt->fetchColumn();

    $turnout = $total_registered > 0 ? round(($actual_voters / $total_registered) * 100, 2) : 0;

    // Group by position
    $results_by_position = [];
    foreach ($candidates as $c) {
        $results_by_position[$c['position']][] = $c;
    }

} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Results: <?php echo htmlspecialchars($election['title']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Times New Roman', Times, serif; color: #000; background-color: #fff; }
        .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #000; padding-bottom: 20px; }
        .meta-info { margin-bottom: 30px; font-size: 1.1rem; }
        .position-section { margin-bottom: 40px; page-break-inside: avoid; }
        .position-title { font-size: 1.4rem; font-weight: bold; background-color: #f8f9fa; padding: 10px; border: 1px solid #dee2e6; border-bottom: none; }
        .table th { background-color: #e9ecef !important; text-transform: uppercase; font-size: 0.9rem; }
        .winner-row { background-color: #d1e7dd !important; -webkit-print-color-adjust: exact; }
        @media print {
            .no-print { display: none !important; }
            body { padding: 0; margin: 0; }
            .container { max-width: 100% !important; padding: 0; }
            .table { width: 100% !important; border-collapse: collapse !important; }
            .table td, .table th { border: 1px solid #000 !important; }
            .winner-row { background-color: #d1e7dd !important; -webkit-print-color-adjust: exact; }
        }
    </style>
</head>
<body>
    <div class="container mt-4">
        <div class="no-print mb-4 d-flex justify-content-between align-items-center">
            <div>
                <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print me-2"></i>Print Report</button>
                <button onclick="window.close()" class="btn btn-secondary">Close</button>
            </div>
            <div class="text-muted">Use browser print settings to save as PDF</div>
        </div>

        <div class="header">
            <h1 class="mb-2">Official Election Results</h1>
            <h2 class="mb-3"><?php echo htmlspecialchars($election['title']); ?></h2>
            <p class="mb-0">Generated on <?php echo date('F d, Y \a\t h:i A'); ?></p>
        </div>

        <div class="row meta-info border p-3 mb-4 mx-0">
            <div class="col-md-4"><strong>Status:</strong> <?php echo ucfirst($election['status']); ?></div>
            <div class="col-md-4 text-center"><strong>Total Voters:</strong> <?php echo $actual_voters; ?></div>
            <div class="col-md-4 text-end"><strong>Turnout:</strong> <?php echo $turnout; ?>% (<?php echo $actual_voters; ?>/<?php echo $total_registered; ?>)</div>
        </div>

        <?php foreach ($results_by_position as $position => $candidates_list): ?>
            <div class="position-section">
                <div class="position-title"><?php echo htmlspecialchars($position); ?></div>
                <table class="table table-bordered mb-0">
                    <thead>
                        <tr>
                            <th style="width: 10%" class="text-center">Rank</th>
                            <th style="width: 40%">Candidate</th>
                            <th style="width: 30%">Party</th>
                            <th style="width: 20%" class="text-end">Votes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $pos_total = 0;
                        foreach($candidates_list as $c) $pos_total += $c['vote_count'];
                        $max_votes = $candidates_list[0]['vote_count'] ?? 0;
                        
                        foreach ($candidates_list as $index => $c): 
                            $is_winner = ($c['vote_count'] == $max_votes && $max_votes > 0);
                            $percentage = $pos_total > 0 ? ($c['vote_count'] / $pos_total) * 100 : 0;
                        ?>
                            <tr class="<?php echo $is_winner ? 'winner-row fw-bold' : ''; ?>">
                                <td class="text-center"><?php echo $index + 1; ?></td>
                                <td><?php echo htmlspecialchars($c['name']); ?><?php if($is_winner): ?> <span class="d-none d-print-inline fw-bold">(WINNER)</span><?php endif; ?></td>
                                <td><?php echo htmlspecialchars($c['party'] ?? '-'); ?></td>
                                <td class="text-end"><?php echo $c['vote_count']; ?> <small class="ms-1">(<?php echo number_format($percentage, 1); ?>%)</small></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>

        <div class="mt-5 pt-5">
            <div class="row">
                <div class="col-6"><p class="mb-5"><strong>Certified by Election Official:</strong></p><div style="border-bottom: 1px solid #000; width: 80%;"></div><p class="mt-2">Signature</p></div>
                <div class="col-6 text-end"><p class="mb-5"><strong>Date:</strong></p><div style="border-bottom: 1px solid #000; width: 60%; margin-left: auto;"></div><p class="mt-2"><?php echo date('F d, Y'); ?></p></div>
            </div>
        </div>
    </div>
</body>
</html>