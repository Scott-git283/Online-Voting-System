<?php
// All logic must run before any HTML output to prevent "headers already sent" errors.
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

// Helper function for secure file uploads
function upload_file($file_key, $upload_dir) {
    if (isset($_FILES[$file_key]) && $_FILES[$file_key]['error'] == 0) {
        $allowed_mimes = ['image/jpeg', 'image/png', 'image/webp'];
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($_FILES[$file_key]['tmp_name']);

        if (in_array($mime, $allowed_mimes)) {
            $ext = pathinfo($_FILES[$file_key]['name'], PATHINFO_EXTENSION);
            $new_filename = uniqid('', true) . '.' . $ext;
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            if (move_uploaded_file($_FILES[$file_key]['tmp_name'], $upload_dir . $new_filename)) {
                return $new_filename;
            }
        }
    }
    return null;
}

// 2. Handle POST request
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // CSRF Check
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        set_message('danger', 'Security validation failed. Please try again.');
        header("Location: add_candidate.php?election_id=" . $_POST['election_id']);
        exit;
    }

    // Get form data
    $name = trim($_POST['name']);
    $party = trim($_POST['party']);
    $position = trim($_POST['position']);
    $bio = trim($_POST['bio']);
    $manifesto = trim($_POST['manifesto']);
    $election_id = $_POST['election_id'];

    if (empty($name) || empty($position)) {
        set_message('danger', 'Candidate name is required.');
    } else {
        $photo_path = upload_file('photo', '../assets/uploads/candidates/');
        $party_logo_path = upload_file('party_logo', '../assets/uploads/parties/');

        // Insert into DB
        try {
            // Get the current max display order for this election
            $order_stmt = $pdo->prepare("SELECT MAX(display_order) FROM candidates WHERE election_id = ?");
            $order_stmt->execute([$election_id]);
            $max_order = $order_stmt->fetchColumn() ?? 0;
            $new_order = $max_order + 1;

            $sql = "INSERT INTO candidates (election_id, name, position, party, bio, manifesto, photo, party_logo, display_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$election_id, $name, $position, $party, $bio, $manifesto, $photo_path, $party_logo_path, $new_order]);

            log_action($pdo, 'ADD_CANDIDATE', "Added candidate '$name' to election ID $election_id");
            set_message('success', 'Candidate "' . htmlspecialchars($name) . '" was added successfully!');
            header("Location: view_election.php?id=" . $election_id);
            exit;
        } catch (PDOException $e) {
            set_message('danger', 'Database error: ' . $e->getMessage());
        }
    }
    // Redirect to self on validation fail to show message
    header("Location: add_candidate.php?election_id=" . $election_id);
    exit;
}

$election_id = filter_input(INPUT_GET, 'election_id', FILTER_VALIDATE_INT);
if (!$election_id) {
    set_message('danger', 'Invalid Election ID.');
    header('Location: dashboard.php');
    exit;
}

// Check if election exists to display its title
try {
    $stmt = $pdo->prepare("SELECT title FROM elections WHERE id = ?");
    $stmt->execute([$election_id]);
    $election = $stmt->fetch();
    if (!$election) {
        set_message('danger', 'Election not found.');
        header('Location: dashboard.php');
        exit;
    }
} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
    header('Location: dashboard.php');
    exit;
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="content-header">
    <h2>Add Candidate to "<?php echo htmlspecialchars($election['title']); ?>"</h2>
</div>

<section class="content">
    <div class="card">
        <div class="card-body">
            <form action="add_candidate.php?election_id=<?php echo $election_id; ?>" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <input type="hidden" name="election_id" value="<?php echo $election_id; ?>">
                
                <div class="row">
                    <div class="col-md-6 mb-3"><label for="name" class="form-label">Candidate Name</label><input type="text" class="form-control" id="name" name="name" placeholder="e.g., John Doe" required></div>
                    <div class="col-md-6 mb-3"><label for="position" class="form-label">Position</label><input type="text" class="form-control" id="position" name="position" placeholder="e.g., President" required></div>
                    <div class="col-md-6 mb-3"><label for="party" class="form-label">Party Name (Optional)</label><input type="text" class="form-control" id="party" name="party"></div>
                </div>
                <div class="mb-3"><label for="bio" class="form-label">Short Bio (Optional)</label><textarea class="form-control" id="bio" name="bio" rows="3"></textarea></div>
                <div class="mb-3"><label for="manifesto" class="form-label">Manifesto / Platform (Optional)</label><textarea class="form-control" id="manifesto" name="manifesto" rows="5"></textarea></div>
                <div class="row">
                    <div class="col-md-6 mb-3"><label for="photo" class="form-label">Candidate Photo (Optional)</label><input type="file" class="form-control" id="photo" name="photo" accept="image/*"></div>
                    <div class="col-md-6 mb-3"><label for="party_logo" class="form-label">Party Logo (Optional)</label><input type="file" class="form-control" id="party_logo" name="party_logo" accept="image/*"></div>
                </div>
                <div class="mt-3">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-plus me-2"></i>Add Candidate</button>
                    <a href="view_election.php?id=<?php echo $election_id; ?>" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>