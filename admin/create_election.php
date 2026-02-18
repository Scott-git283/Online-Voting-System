<?php
// This logic must run before any HTML output to prevent "headers already sent" errors.
// The required files are included here and will be skipped by header.php's require_once.
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // CSRF Check
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        set_message('danger', 'Security validation failed. Please try again.');
        header("Location: create_election.php");
        exit;
    }
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $start_time = $_POST['start_time'];
    $end_time = $_POST['end_time'];
    $status = $_POST['status'] ?? 'upcoming';
    if (!in_array($status, ['upcoming', 'draft'])) {
        $status = 'upcoming'; // Sanitize to prevent invalid statuses
    }
    // Basic Validation
    if (empty($title) || empty($start_time) || empty($end_time)) {
        set_message('danger', 'Please fill in all required fields.');
    } elseif (strtotime($start_time) >= strtotime($end_time)) {
        set_message('danger', 'End time must be after the start time.');
    } else {
        try {
            // Check for overlapping elections before inserting
            $overlap_stmt = $pdo->prepare("SELECT title FROM elections WHERE (start_time < :end_time) AND (end_time > :start_time) LIMIT 1");
            $overlap_stmt->execute([':start_time' => $start_time, ':end_time' => $end_time]);
            if ($conflicting_election = $overlap_stmt->fetch()) {
                set_message('danger', 'The selected date range overlaps with an existing election: "' . htmlspecialchars($conflicting_election['title']) . '". Please choose different dates.');
            } else {
                // No overlap, proceed with creation
                $sql = "INSERT INTO elections (title, description, start_time, end_time, status) VALUES (?, ?, ?, ?, ?)";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$title, $description, $start_time, $end_time, $status]);
                $election_id = $pdo->lastInsertId();
                log_action($pdo, 'CREATE_ELECTION', "Created election '$title' (ID: $election_id)");
                set_message('success', 'Election created successfully! You can now add candidates.');
                // Redirect to the new election's management page
                header("Location: view_election.php?id=" . $election_id);
                exit;
            }
        } catch (PDOException $e) {
            set_message('danger', 'Database error: ' . $e->getMessage());
        }
    }
    // Redirect to self to show messages
    header("Location: create_election.php");
    exit;
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="content-header animate-fade-in-up">
    <h2><i class="fas fa-plus-circle me-2"></i>Create a New Election</h2>
    <p class="text-muted">Set up a new election and define its schedule.</p>
</div>

<section class="content">
    <div class="card animate-fade-in-up delay-100">
        <div class="card-body p-4">
            <form action="create_election.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                
                <div class="mb-4">
                    <label for="title" class="form-label fw-bold"><i class="fas fa-heading me-2 text-muted"></i>Election Title</label>
                    <input type="text" class="form-control" id="title" name="title" placeholder="e.g., Student Council President 2024" required>
                </div>

                <div class="mb-4">
                    <label for="description" class="form-label fw-bold"><i class="fas fa-align-left me-2 text-muted"></i>Description (Optional)</label>
                    <textarea class="form-control" id="description" name="description" rows="4" placeholder="Provide a brief overview of this election."></textarea>
                </div>

                <h5 class="mt-5"><i class="fas fa-calendar-alt me-2 text-muted"></i>Schedule</h5>
                <hr class="mb-4">

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="start_time" class="form-label fw-bold"><i class="fas fa-play-circle me-2 text-muted"></i>Voting Starts</label>
                        <input type="datetime-local" class="form-control" id="start_time" name="start_time" required>
                        <div class="form-text">The date and time when voters can start casting their votes.</div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="end_time" class="form-label fw-bold"><i class="fas fa-stop-circle me-2 text-muted"></i>Voting Ends</label>
                        <input type="datetime-local" class="form-control" id="end_time" name="end_time" required>
                        <div class="form-text">The date and time when voting will be automatically closed.</div>
                    </div>
                </div>

                <div class="mt-4">
                    <button type="submit" name="status" value="upcoming" class="btn btn-primary btn-lg"><i class="fas fa-plus me-2"></i>Create and Publish</button>
                    <button type="submit" name="status" value="draft" class="btn btn-secondary btn-lg"><i class="fas fa-save me-2"></i>Save as Draft</button>
                    <a href="reports.php" class="btn btn-light ms-2">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>