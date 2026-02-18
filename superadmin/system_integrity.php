<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';

// SUPERADMIN ONLY
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'superadmin') {
    set_message('danger', 'Access denied.');
    header('Location: ../login.php');
    exit;
}

// Handle Cleanup Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    
    try {
        if ($action === 'clean_orphaned_votes') {
            $stmt = $pdo->exec("DELETE FROM votes WHERE user_id NOT IN (SELECT id FROM users) OR election_id NOT IN (SELECT id FROM elections)");
            set_message('success', "Deleted $stmt orphaned vote records.");
            log_action($pdo, 'CLEANUP_DB', "Deleted $stmt orphaned votes.");
        } elseif ($action === 'clean_orphaned_candidates') {
            // Get photos to delete first
            $stmt = $pdo->query("SELECT photo, party_logo FROM candidates WHERE election_id NOT IN (SELECT id FROM elections)");
            while ($row = $stmt->fetch()) {
                if ($row['photo'] && file_exists("../assets/uploads/candidates/" . $row['photo'])) unlink("../assets/uploads/candidates/" . $row['photo']);
                if ($row['party_logo'] && file_exists("../assets/uploads/parties/" . $row['party_logo'])) unlink("../assets/uploads/parties/" . $row['party_logo']);
            }
            $count = $pdo->exec("DELETE FROM candidates WHERE election_id NOT IN (SELECT id FROM elections)");
            set_message('success', "Deleted $count orphaned candidates.");
            log_action($pdo, 'CLEANUP_DB', "Deleted $count orphaned candidates.");
        } elseif ($action === 'clean_orphaned_registrations') {
            $count = $pdo->exec("DELETE FROM election_voters WHERE user_id NOT IN (SELECT id FROM users) OR election_id NOT IN (SELECT id FROM elections)");
            set_message('success', "Deleted $count orphaned election registrations.");
            log_action($pdo, 'CLEANUP_DB', "Deleted $count orphaned election registrations.");
        }
    } catch (PDOException $e) {
        set_message('danger', 'Database error: ' . $e->getMessage());
    }
    header('Location: system_integrity.php');
    exit;
}

require_once __DIR__ . '/header.php';

// --- Perform Checks ---

// 1. File System Checks
$file_checks = [];
$critical_files = [
    '../config/db.php',
    '../config/settings.json',
    '../index.php',
    '../login.php'
];
foreach ($critical_files as $file) {
    $path = __DIR__ . '/' . $file;
    $file_checks[$file] = [
        'exists' => file_exists($path),
        'writable' => is_writable($path),
        'perms' => file_exists($path) ? substr(sprintf('%o', fileperms($path)), -4) : 'N/A'
    ];
}

$directories = [
    '../assets/uploads/voters/',
    '../assets/uploads/candidates/',
    '../assets/uploads/parties/',
    '../backups/'
];
foreach ($directories as $dir) {
    $path = __DIR__ . '/' . $dir;
    if (!is_dir($path)) @mkdir($path, 0777, true);
    $file_checks[$dir] = [
        'exists' => is_dir($path),
        'writable' => is_writable($path),
        'perms' => is_dir($path) ? substr(sprintf('%o', fileperms($path)), -4) : 'N/A'
    ];
}

// 2. Database Integrity Checks
$db_issues = [];

// Orphaned Votes
$orphaned_votes = $pdo->query("SELECT COUNT(*) FROM votes WHERE user_id NOT IN (SELECT id FROM users) OR election_id NOT IN (SELECT id FROM elections)")->fetchColumn();
if ($orphaned_votes > 0) {
    $db_issues['votes'] = [
        'count' => $orphaned_votes,
        'desc' => 'Votes referencing non-existent users or elections.',
        'action' => 'clean_orphaned_votes',
        'btn_text' => 'Delete Orphaned Votes'
    ];
}

// Orphaned Candidates
$orphaned_candidates = $pdo->query("SELECT COUNT(*) FROM candidates WHERE election_id NOT IN (SELECT id FROM elections)")->fetchColumn();
if ($orphaned_candidates > 0) {
    $db_issues['candidates'] = [
        'count' => $orphaned_candidates,
        'desc' => 'Candidates linked to deleted elections.',
        'action' => 'clean_orphaned_candidates',
        'btn_text' => 'Delete Orphaned Candidates'
    ];
}

// Orphaned Election Voters
$orphaned_registrations = $pdo->query("SELECT COUNT(*) FROM election_voters WHERE user_id NOT IN (SELECT id FROM users) OR election_id NOT IN (SELECT id FROM elections)")->fetchColumn();
if ($orphaned_registrations > 0) {
    $db_issues['registrations'] = [
        'count' => $orphaned_registrations,
        'desc' => 'Voter registrations for non-existent elections or users.',
        'action' => 'clean_orphaned_registrations',
        'btn_text' => 'Clean Registrations'
    ];
}

// Invalid Roles
$invalid_roles = $pdo->query("SELECT COUNT(*) FROM users WHERE role NOT IN ('voter', 'admin', 'superadmin')")->fetchColumn();

?>

<div class="content-header">
    <h2>System Integrity Check</h2>
    <p class="text-muted">Scan for file permissions and database inconsistencies.</p>
</div>

<section class="content">
    <div class="row">
        <!-- File System Status -->
        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header bg-info text-white"><h5 class="card-title mb-0"><i class="fas fa-folder-open me-2"></i>File System Status</h5></div>
                <div class="card-body p-0">
                    <table class="table table-striped mb-0">
                        <thead><tr><th>Path</th><th>Status</th><th>Writable</th></tr></thead>
                        <tbody>
                            <?php foreach ($file_checks as $path => $status): ?>
                                <tr>
                                    <td><code><?php echo htmlspecialchars($path); ?></code></td>
                                    <td>
                                        <?php if ($status['exists']): ?>
                                            <span class="badge bg-success">Exists</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger">Missing</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($status['writable']): ?>
                                            <span class="text-success"><i class="fas fa-check"></i> Yes</span>
                                        <?php else: ?>
                                            <span class="text-danger"><i class="fas fa-times"></i> No</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Database Integrity -->
        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header bg-primary text-white"><h5 class="card-title mb-0"><i class="fas fa-database me-2"></i>Database Consistency</h5></div>
                <div class="card-body">
                    <?php if (empty($db_issues) && $invalid_roles == 0): ?>
                        <div class="text-center py-4 text-success">
                            <i class="fas fa-check-circle fa-3x mb-3"></i>
                            <h5>Database is healthy!</h5>
                            <p class="mb-0">No orphaned records or inconsistencies found.</p>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-warning"><i class="fas fa-exclamation-triangle me-2"></i> Issues found in the database.</div>
                        <ul class="list-group list-group-flush">
                            <?php if ($invalid_roles > 0): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong>Invalid User Roles</strong>
                                        <div class="small text-muted"><?php echo $invalid_roles; ?> users have undefined roles.</div>
                                    </div>
                                    <span class="badge bg-danger"><?php echo $invalid_roles; ?></span>
                                </li>
                            <?php endif; ?>

                            <?php foreach ($db_issues as $issue): ?>
                                <li class="list-group-item">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <strong><?php echo $issue['count']; ?> Orphaned Records</strong>
                                        <form method="POST" onsubmit="return confirm('Are you sure? This cannot be undone.');">
                                            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                            <input type="hidden" name="action" value="<?php echo $issue['action']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><?php echo $issue['btn_text']; ?></button>
                                        </form>
                                    </div>
                                    <div class="small text-muted"><?php echo $issue['desc']; ?></div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/footer.php'; ?>