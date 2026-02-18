<?php
require_once __DIR__ . '/includes/header.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    header("Location: ../login.php");
    exit;
}

$election_id = filter_input(INPUT_GET, 'election_id', FILTER_VALIDATE_INT);

// Fetch active elections
$active_elections = $pdo->query("SELECT id, title FROM elections WHERE status != 'archived' ORDER BY start_time DESC")->fetchAll();

$attendees = [];
if ($election_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT u.full_name, u.voter_id, u.email, u.photo, ev.attended 
            FROM election_voters ev
            JOIN users u ON ev.user_id = u.id
            WHERE ev.election_id = ? AND ev.attended = 1
            ORDER BY u.full_name ASC
        ");
        $stmt->execute([$election_id]);
        $attendees = $stmt->fetchAll();
    } catch (PDOException $e) {
        set_message('danger', 'Database error: ' . $e->getMessage());
    }
}
?>

<div class="content-header d-flex justify-content-between align-items-center">
    <div>
        <h2>Physical Attendance Tracking</h2>
        <p class="text-muted">View voters who have cast ballots physically at polling stations.</p>
    </div>
    <a href="qr_scanner.php" class="btn btn-primary"><i class="fas fa-qrcode me-2"></i>Open Scanner</a>
</div>

<section class="content">
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-6">
                    <label for="election_id" class="form-label">Select Election</label>
                    <select name="election_id" id="election_id" class="form-select" onchange="this.form.submit()">
                        <option value="">-- Select Election --</option>
                        <?php foreach ($active_elections as $ae): ?>
                            <option value="<?php echo $ae['id']; ?>" <?php echo $election_id == $ae['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($ae['title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>
    </div>

    <?php if ($election_id): ?>
        <div class="card">
            <div class="card-header bg-white">
                <h5 class="mb-0">Attendees List (<?php echo count($attendees); ?>)</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Photo</th>
                                <th>Name</th>
                                <th>Voter ID</th>
                                <th>Email</th>
                                <th class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($attendees)): ?>
                                <tr><td colspan="5" class="text-center py-4 text-muted">No physical attendance recorded yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($attendees as $voter): ?>
                                    <tr>
                                        <td>
                                            <?php if (!empty($voter['photo'])): ?>
                                                <img src="../assets/uploads/voters/<?php echo htmlspecialchars($voter['photo']); ?>" class="rounded-circle" width="40" height="40" style="object-fit: cover;">
                                            <?php else: ?>
                                                <div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;"><i class="fas fa-user"></i></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="fw-bold"><?php echo htmlspecialchars($voter['full_name']); ?></td>
                                        <td><?php echo htmlspecialchars($voter['voter_id']); ?></td>
                                        <td><?php echo htmlspecialchars($voter['email']); ?></td>
                                        <td class="text-center"><span class="badge bg-success">Voted Physically</span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>