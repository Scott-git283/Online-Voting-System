<?php
// This logic must run before any HTML output to prevent "headers already sent" errors.
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$original_election_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$original_election_id) {
    set_message('danger', 'Invalid Original Election ID.');
    header('Location: dashboard.php');
    exit;
}

try {
    // Fetch original election
    $stmt = $pdo->prepare("SELECT * FROM elections WHERE id = ?");
    $stmt->execute([$original_election_id]);
    $original_election = $stmt->fetch();

    if (!$original_election) {
        set_message('danger', 'Original election not found.');
        header('Location: dashboard.php');
        exit;
    }

    // Fetch original candidates
    $stmt = $pdo->prepare("SELECT * FROM candidates WHERE election_id = ? ORDER BY display_order ASC");
    $stmt->execute([$original_election_id]);
    $original_candidates = $stmt->fetchAll();

} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
    header('Location: dashboard.php');
    exit;
}

// Handle POST request for cloning
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        set_message('danger', 'Security validation failed.');
    } else {
        $title = trim($_POST['title']);
        $description = trim($_POST['description']);
        $start_time = $_POST['start_time'];
        $end_time = $_POST['end_time'];
        $candidates_to_clone = $_POST['candidates_to_clone'] ?? [];

        if (empty($title) || empty($start_time) || empty($end_time)) {
            set_message('danger', 'Please fill in all required fields.');
        } elseif (strtotime($start_time) >= strtotime($end_time)) {
            set_message('danger', 'End time must be after the start time.');
        } else {
            try {
                $pdo->beginTransaction();

                // 1. Create new election
                $sql = "INSERT INTO elections (title, description, start_time, end_time, status) VALUES (?, ?, ?, ?, 'upcoming')";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$title, $description, $start_time, $end_time]);
                $new_election_id = $pdo->lastInsertId();

                // 2. Clone selected candidates
                if (!empty($candidates_to_clone)) {
                    $candidate_map = [];
                    foreach ($original_candidates as $c) {
                        $candidate_map[$c['id']] = $c;
                    }

                    $insert_sql = "INSERT INTO candidates (election_id, name, position, party, bio, manifesto, photo, party_logo, display_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
                    $insert_stmt = $pdo->prepare($insert_sql);

                    foreach ($candidates_to_clone as $original_candidate_id) {
                        if (isset($candidate_map[$original_candidate_id])) {
                            $c = $candidate_map[$original_candidate_id];
                            $insert_stmt->execute([
                                $new_election_id,
                                $c['name'],
                                $c['position'],
                                $c['party'],
                                $c['bio'],
                                $c['manifesto'],
                                $c['photo'],
                                $c['party_logo'],
                                $c['display_order']
                            ]);
                        }
                    }
                }

                $pdo->commit();
                log_action($pdo, 'CLONE_ELECTION', "Cloned election ID $original_election_id to new election ID $new_election_id");
                set_message('success', 'Election cloned successfully! You can now manage the new election.');
                header("Location: view_election.php?id=" . $new_election_id);
                exit;

            } catch (Exception $e) {
                $pdo->rollBack();
                set_message('danger', 'Error cloning election: ' . $e->getMessage());
            }
        }
    }
    header("Location: clone_election.php?id=" . $original_election_id);
    exit;
}

require_once __DIR__ . '/includes/header.php';

?>

<div class="content-header">
    <h2>Clone Election: <?php echo htmlspecialchars($original_election['title']); ?></h2>
    <p class="text-muted">Create a new election based on the one below. Adjust the details and select which candidates to carry over.</p>
</div>

<section class="content">
    <div class="card">
        <div class="card-body p-4">
            <form action="clone_election.php?id=<?php echo $original_election_id; ?>" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                
                <h5 class="mb-3">New Election Details</h5>
                <div class="mb-4">
                    <label for="title" class="form-label fw-bold">New Election Title</label>
                    <input type="text" class="form-control" id="title" name="title" value="Clone of: <?php echo htmlspecialchars($original_election['title']); ?>" required>
                </div>
                <div class="mb-4">
                    <label for="description" class="form-label fw-bold">Description</label>
                    <textarea class="form-control" id="description" name="description" rows="4"><?php echo htmlspecialchars($original_election['description']); ?></textarea>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="start_time" class="form-label fw-bold">New Start Time</label>
                        <input type="datetime-local" class="form-control" id="start_time" name="start_time" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="end_time" class="form-label fw-bold">New End Time</label>
                        <input type="datetime-local" class="form-control" id="end_time" name="end_time" required>
                    </div>
                </div>

                <h5 class="mt-5 mb-3">Clone Candidates</h5>
                <p class="text-muted">Select the candidates you want to include in the new election.</p>
                <div class="list-group">
                    <?php foreach ($original_candidates as $candidate): ?>
                        <label class="list-group-item">
                            <input class="form-check-input me-2" type="checkbox" name="candidates_to_clone[]" value="<?php echo $candidate['id']; ?>" checked>
                            <strong><?php echo htmlspecialchars($candidate['name']); ?></strong> (<?php echo htmlspecialchars($candidate['position']); ?>)
                        </label>
                    <?php endforeach; ?>
                </div>

                <div class="mt-4">
                    <button type="submit" class="btn btn-primary btn-lg"><i class="fas fa-clone me-2"></i>Create Cloned Election</button>
                    <a href="view_election.php?id=<?php echo $original_election_id; ?>" class="btn btn-light">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>