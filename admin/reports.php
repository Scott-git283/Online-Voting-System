<?php
require_once __DIR__ . '/includes/header.php';

try {
    // Fetch all elections with vote counts
    $sql = "
        SELECT e.*, 
               (SELECT COUNT(*) FROM candidates c WHERE c.election_id = e.id) as candidate_count,
               (SELECT COUNT(*) FROM votes v WHERE v.election_id = e.id) as vote_count
        FROM elections e 
        WHERE e.status != 'archived'
        ORDER BY e.start_time DESC
    ";
    $elections = $pdo->query($sql)->fetchAll();

} catch (PDOException $e) {
    $elections = [];
    set_message('danger', 'Database error: ' . $e->getMessage());
}
?>

<div class="content-header d-flex justify-content-between align-items-center animate-fade-in-up">
    <div>
        <h2><i class="fas fa-poll me-2"></i>Manage Elections</h2>
        <p class="text-muted">A central hub to view, manage, and analyze all elections.</p>
    </div>
    <a href="create_election.php" class="btn btn-primary"><i class="fas fa-plus me-2"></i>Create New Election</a>
</div>

<section class="content animate-fade-in-up delay-100">
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table id="electionsTable" class="table table-hover align-middle" style="width:100%">
                    <thead class="table-light">
                        <tr>
                            <th>Election Title</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Candidates</th>
                            <th class="text-center">Total Votes</th>
                            <th>Start Time</th>
                            <th>End Time</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($elections as $election): ?>
                            <tr>
                                <td class="fw-bold">
                                    <a href="view_election.php?id=<?php echo $election['id']; ?>" class="text-decoration-none">
                                        <?php echo htmlspecialchars($election['title']); ?>
                                    </a>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-<?php 
                                        $status_colors = ['active' => 'success', 'closed' => 'danger', 'upcoming' => 'warning', 'draft' => 'secondary']; 
                                        echo $status_colors[$election['status']] ?? 'secondary'; 
                                    ?>">
                                        <?php echo ucfirst($election['status']); ?>
                                    </span>
                                </td>
                                <td class="text-center"><?php echo $election['candidate_count']; ?></td>
                                <td class="text-center">
                                    <span class="badge bg-primary rounded-pill"><?php echo $election['vote_count']; ?></span>
                                </td>
                                <td><?php echo date('M d, Y h:i A', strtotime($election['start_time'])); ?></td>
                                <td><?php echo date('M d, Y h:i A', strtotime($election['end_time'])); ?></td>
                                <td class="text-end">
                                    <div class="btn-group">
                                        <a href="view_election.php?id=<?php echo $election['id']; ?>" class="btn btn-sm btn-outline-secondary" title="Manage"><i class="fas fa-cog"></i></a>
                                        <a href="edit_election.php?id=<?php echo $election['id']; ?>" class="btn btn-sm btn-outline-info" title="Edit"><i class="fas fa-edit"></i></a>
                                        <a href="view_results.php?id=<?php echo $election['id']; ?>" class="btn btn-sm btn-outline-primary" title="Results"><i class="fas fa-chart-pie"></i></a>
                                        <a href="voter_turnout_report.php?id=<?php echo $election['id']; ?>" class="btn btn-sm btn-outline-dark" title="Turnout Report"><i class="fas fa-hourglass-half"></i></a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<script>
$(document).ready(function() {
    $('#electionsTable').DataTable({
        "order": [[ 4, "desc" ]], // Default sort by start time descending
        "pageLength": 10,
        "lengthMenu": [ [10, 25, 50, -1], [10, 25, 50, "All"] ],
        "language": {
            "search": "Filter records:"
        }
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>