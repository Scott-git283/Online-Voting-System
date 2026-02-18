<?php
// This logic must run before any HTML output to prevent "headers already sent" errors.
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    header("Location: ../login.php");
    exit;
}

// Only Superadmin can edit voters
if ($_SESSION['role'] !== 'superadmin') {
    set_message('danger', 'Editing registered voters is disabled for standard admins.');
    header('Location: manage_voters.php');
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$id) {
    set_message('danger', 'Invalid voter ID.');
    header('Location: manage_voters.php');
    exit;
}

// Fetch existing voter data
try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'voter'");
    $stmt->execute([$id]);
    $voter = $stmt->fetch();

    if (!$voter) {
        set_message('danger', 'Voter not found.');
        header('Location: manage_voters.php');
        exit;
    }
} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
    header('Location: manage_voters.php');
    exit;
}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($token)) {
        set_message('danger', 'Invalid security token.');
    } else {
        $full_name = trim($_POST['full_name']);
        $email = trim($_POST['email']);
        
        // Basic Validation
        if (empty($full_name) || empty($email)) {
            set_message('danger', 'Please fill in all required fields.');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            set_message('danger', 'Invalid email format.');
        } else {
            try {
                // Check for duplicate email (excluding current user)
                $check_stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $check_stmt->execute([$email, $id]);
                
                if ($check_stmt->fetch()) {
                    set_message('danger', 'Email address is already in use.');
                } else {
                    // Update voter
                    $update_stmt = $pdo->prepare("UPDATE users SET full_name = ?, email = ? WHERE id = ?");
                    $update_stmt->execute([$full_name, $email, $id]);
                    
                    log_action($pdo, 'EDIT_VOTER', "Updated voter details for: $full_name (ID: $id)");
                    set_message('success', 'Voter updated successfully.');
                    header('Location: manage_voters.php');
                    exit;
                }
            } catch (PDOException $e) {
                set_message('danger', 'Database error: ' . $e->getMessage());
            }
        }
    }
}
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

<div class="content-header">
    <h2>Edit Voter</h2>
</div>

<section class="content">
    <div class="card">
        <div class="card-body">
            <form action="" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                
                <div class="mb-3">
                    <label for="full_name" class="form-label">Full Name</label>
                    <input type="text" class="form-control" id="full_name" name="full_name" value="<?php echo htmlspecialchars($voter['full_name']); ?>" required>
                </div>

                <div class="mb-3">
                    <label for="email" class="form-label">Email Address</label>
                    <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($voter['email']); ?>" required>
                </div>

                <div class="mt-4">
                    <button type="submit" class="btn btn-primary">Update Voter</button>
                    <a href="manage_voters.php" class="btn btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>