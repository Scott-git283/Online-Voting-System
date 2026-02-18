<?php
// This logic must run before any HTML output to prevent "headers already sent" errors.
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Helper function for secure file uploads
function upload_file($file_key, $upload_dir, $old_file = null) {
    if (isset($_FILES[$file_key]) && $_FILES[$file_key]['error'] == 0) {
        $allowed_mimes = ['image/jpeg', 'image/png', 'image/webp'];
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($_FILES[$file_key]['tmp_name']);

        if (in_array($mime, $allowed_mimes)) {
            // Delete old file if it exists
            if ($old_file && file_exists($upload_dir . $old_file)) {
                unlink($upload_dir . $old_file);
            }

            $ext = pathinfo($_FILES[$file_key]['name'], PATHINFO_EXTENSION);
            $new_filename = uniqid('', true) . '.' . $ext;
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            if (move_uploaded_file($_FILES[$file_key]['tmp_name'], $upload_dir . $new_filename)) {
                return $new_filename;
            }
        }
    }
    return $old_file; // Return old file if no new one is uploaded
}

// 1. Get ID and fetch candidate data
$candidate_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$candidate_id) {
    set_message('danger', 'Invalid Candidate ID.');
    header('Location: dashboard.php');
    exit;
}

try {
    // Join with elections table to get the election status
    $stmt = $pdo->prepare("SELECT c.*, e.status as election_status FROM candidates c JOIN elections e ON c.election_id = e.id WHERE c.id = ?");
    $stmt->execute([$candidate_id]);
    $candidate = $stmt->fetch();

    if (!$candidate) {
        set_message('danger', 'Candidate not found.');
        header('Location: dashboard.php');
        exit;
    }
} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
    header('Location: dashboard.php');
    exit;
}

$is_readonly = in_array($candidate['election_status'], ['active', 'closed', 'archived']);

// 2. Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !$is_readonly) {
    // CSRF Check
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        set_message('danger', 'Security validation failed. Please try again.');
        header("Location: edit_candidate.php?id=" . $candidate_id);
        exit;
    }

    $name = trim($_POST['name']);
    $party = trim($_POST['party']);
    $position = trim($_POST['position']);
    $bio = trim($_POST['bio']);
    $manifesto = trim($_POST['manifesto']);

    if (empty($name) || empty($position)) {
        set_message('danger', 'Candidate name and position are required.');
    } else {
        $photo_path = upload_file('photo', '../assets/uploads/candidates/', $candidate['photo']);
        $party_logo_path = upload_file('party_logo', '../assets/uploads/parties/', $candidate['party_logo']);

        // Update DB
        try {
            $sql = "UPDATE candidates SET name = ?, position = ?, party = ?, bio = ?, manifesto = ?, photo = ?, party_logo = ? WHERE id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$name, $position, $party, $bio, $manifesto, $photo_path, $party_logo_path, $candidate_id]);

            log_action($pdo, 'EDIT_CANDIDATE', "Updated candidate '$name' (ID: $candidate_id)");
            set_message('success', 'Candidate "' . htmlspecialchars($name) . '" was updated successfully!');
            header("Location: view_election.php?id=" . $candidate['election_id']);
            exit;
        } catch (PDOException $e) {
            set_message('danger', 'Database error: ' . $e->getMessage());
        }
    }
    // Redirect to self on validation fail to show message
    header("Location: edit_candidate.php?id=" . $candidate_id);
    exit;
}
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

<div class="content-header">
    <h2>Edit Candidate: <?php echo htmlspecialchars($candidate['name']); ?></h2>
</div>

<section class="content">
    <div class="card">
        <div class="card-body">
            <?php if ($is_readonly): ?>
                <div class="alert alert-warning">
                    <i class="fas fa-lock me-2"></i> This candidate cannot be edited because the election is currently active, closed, or archived.
                </div>
            <?php endif; ?>
            <form action="edit_candidate.php?id=<?php echo $candidate_id; ?>" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="name" class="form-label">Candidate Name</label>
                        <input type="text" class="form-control" id="name" name="name" value="<?php echo htmlspecialchars($candidate['name']); ?>" <?php if ($is_readonly) echo 'disabled'; ?> required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="position" class="form-label">Position</label>
                        <input type="text" class="form-control" id="position" name="position" value="<?php echo htmlspecialchars($candidate['position'] ?? ''); ?>" <?php if ($is_readonly) echo 'disabled'; ?> required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="party" class="form-label">Party Name (Optional)</label>
                        <input type="text" class="form-control" id="party" name="party" value="<?php echo htmlspecialchars($candidate['party']); ?>" <?php if ($is_readonly) echo 'disabled'; ?>>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="bio" class="form-label">Short Bio (Optional)</label>
                    <textarea class="form-control" id="bio" name="bio" rows="3" <?php if ($is_readonly) echo 'disabled'; ?>><?php echo htmlspecialchars($candidate['bio']); ?></textarea>
                </div>
                <div class="mb-3">
                    <label for="manifesto" class="form-label">Manifesto / Platform (Optional)</label>
                    <textarea class="form-control" id="manifesto" name="manifesto" rows="5" <?php if ($is_readonly) echo 'disabled'; ?>><?php echo htmlspecialchars($candidate['manifesto']); ?></textarea>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="photo" class="form-label">Candidate Photo (Optional)</label>
                        <input type="file" class="form-control" id="photo" name="photo" accept="image/*" <?php if ($is_readonly) echo 'disabled'; ?>>
                        <?php if ($candidate['photo']): ?>
                            <div class="mt-2">
                                <img src="../assets/uploads/candidates/<?php echo htmlspecialchars($candidate['photo']); ?>" alt="Current Photo" style="width: 80px; height: 80px; border-radius: 50%; object-fit: cover;">
                                <small class="d-block text-muted">Current photo. Upload a new one to replace it.</small>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="party_logo" class="form-label">Party Logo (Optional)</label>
                        <input type="file" class="form-control" id="party_logo" name="party_logo" accept="image/*" <?php if ($is_readonly) echo 'disabled'; ?>>
                        <?php if ($candidate['party_logo']): ?>
                            <div class="mt-2">
                                <img src="../assets/uploads/parties/<?php echo htmlspecialchars($candidate['party_logo']); ?>" alt="Current Party Logo" style="width: 80px; height: 80px; object-fit: contain;">
                                <small class="d-block text-muted">Current logo. Upload a new one to replace it.</small>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="mt-3">
                    <?php if (!$is_readonly): ?>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i>Update Candidate</button>
                    <?php endif; ?>
                    <a href="view_election.php?id=<?php echo $candidate['election_id']; ?>" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>