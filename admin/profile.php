<?php
// This logic must run before any HTML output to prevent "headers already sent" errors.
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    header("Location: ../login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Fetch current user data
$stmt = $pdo->prepare("SELECT full_name, email, two_factor_enabled, hourly_report_subscribed, photo FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        set_message('danger', 'Security validation failed.');
    } else {
        $full_name = trim($_POST['full_name']);
        $password = $_POST['password'];
        $confirm_password = $_POST['confirm_password'];
        $two_factor_enabled = isset($_POST['two_factor_enabled']);
        $hourly_report_subscribed = isset($_POST['hourly_report_subscribed']);
        $photo_path = $user['photo']; // Keep old photo if none is uploaded
        
        if (empty($full_name)) {
            set_message('danger', 'Full name is required.');
        } else {
            try {
                $update_fields = [
                    'full_name' => $full_name,
                    'two_factor_enabled' => $two_factor_enabled ? 1 : 0,
                    'hourly_report_subscribed' => $hourly_report_subscribed ? 1 : 0
                ];

                // Handle Photo Upload
                if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
                    $allowed_mimes = ['image/jpeg', 'image/png', 'image/webp'];
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime = $finfo->file($_FILES['photo']['tmp_name']);

                    if (in_array($mime, $allowed_mimes)) {
                        $upload_dir = '../assets/uploads/admins/';
                        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
                        $ext = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
                        $new_filename = uniqid('admin_', true) . '.' . $ext;
                        if (move_uploaded_file($_FILES['photo']['tmp_name'], $upload_dir . $new_filename)) {
                            if ($photo_path && file_exists($upload_dir . $photo_path)) unlink($upload_dir . $photo_path);
                            $photo_path = $new_filename;
                        }
                    }
                }
                $update_fields['photo'] = $photo_path;
                
                // Update Password if provided
                if (!empty($password)) {
                    if ($password !== $confirm_password) {
                        throw new Exception("Passwords do not match.");
                    }
                    if (strlen($password) < 6) {
                        throw new Exception("Password must be at least 6 characters long.");
                    }
                    $update_fields['password'] = password_hash($password, PASSWORD_DEFAULT);
                }

                $set_clause = [];
                foreach (array_keys($update_fields) as $field) {
                    $set_clause[] = "$field = ?";
                }
                
                $sql = "UPDATE users SET " . implode(', ', $set_clause) . " WHERE id = ?";
                $params = array_values($update_fields);
                $params[] = $user_id;

                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                
                // Update session name
                $_SESSION['name'] = $full_name;
                $_SESSION['photo'] = $photo_path;
                $user['full_name'] = $full_name; // Update local variables for display
                $user['two_factor_enabled'] = $two_factor_enabled;
                $user['hourly_report_subscribed'] = $hourly_report_subscribed;
                $user['photo'] = $photo_path;
                
                log_action($pdo, 'UPDATE_PROFILE', "Updated profile details for admin ID: $user_id");
                set_message('success', 'Profile updated successfully.');
            } catch (Exception $e) {
                set_message('danger', $e->getMessage());
            }
        }
    }
}
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

<div class="content-header animate-fade-in-up">
    <h2><i class="fas fa-user-cog me-2"></i>My Profile</h2>
</div>

<section class="content">
    <div class="row justify-content-center animate-fade-in-up delay-100">
        <div class="col-lg-10">
            <div class="card">
                <div class="card-body p-4">
                    <div class="row">
                        <div class="col-md-4 text-center border-end d-flex flex-column align-items-center">
                            <?php if (!empty($user['photo'])): ?>
                                <img src="../assets/uploads/admins/<?php echo htmlspecialchars($user['photo']); ?>" class="rounded-circle mb-3 shadow-sm" style="width: 100px; height: 100px; object-fit: cover;" id="photoPreview">
                            <?php else: ?>
                                <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center mx-auto mb-3" style="width: 100px; height: 100px; font-size: 3rem;" id="photoPreviewPlaceholder">
                                    <?php echo strtoupper(substr($_SESSION['name'] ?? 'A', 0, 1)); ?>
                                </div>
                                <img src="" class="rounded-circle mb-3 shadow-sm d-none" style="width: 100px; height: 100px; object-fit: cover;" id="photoPreview">
                            <?php endif; ?>
                            <h5 class="fw-bold"><?php echo htmlspecialchars($user['full_name']); ?></h5>
                            <p class="text-muted"><?php echo htmlspecialchars($user['email']); ?></p>
                            <label for="photo" class="btn btn-sm btn-outline-primary mt-2"><i class="fas fa-camera me-2"></i>Change Photo</label>
                            <div class="form-text mt-1">Click "Update Profile" to save.</div>
                        </div>
                        <div class="col-md-8">
                            <form action="" method="POST" enctype="multipart/form-data">
                                <input type="file" id="photo" name="photo" class="d-none" accept="image/*">
                                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                
                                <h4 class="mb-4">Account Details</h4>

                                <div class="mb-3">
                                    <label for="full_name" class="form-label"><i class="fas fa-user me-2 text-muted"></i>Full Name</label>
                                    <input type="text" class="form-control" id="full_name" name="full_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label"><i class="fas fa-envelope me-2 text-muted"></i>Email Address</label>
                                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['email']); ?>" disabled readonly>
                                    <div class="form-text">Email cannot be changed.</div>
                                </div>

                                <hr class="my-4">
                                <h5 class="mb-3">Security</h5>
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" id="two_factor_enabled" name="two_factor_enabled" <?php if ($user['two_factor_enabled']) echo 'checked'; ?>>
                                    <label class="form-check-label" for="two_factor_enabled"><i class="fas fa-shield-alt me-2 text-muted"></i>Enable Two-Factor Authentication</label>
                                    <div class="form-text">Requires a one-time password (OTP) sent to your email upon login.</div>
                                </div>

                                <h5 class="mb-3 mt-4">Notifications</h5>
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" id="hourly_report_subscribed" name="hourly_report_subscribed" <?php if ($user['hourly_report_subscribed'] ?? true) echo 'checked'; ?>>
                                    <label class="form-check-label" for="hourly_report_subscribed"><i class="fas fa-bell me-2 text-muted"></i>Subscribe to Hourly Election Reports</label>
                                    <div class="form-text">Receive an email summary every hour if there is new voting activity.</div>
                                </div>

                                <hr class="my-4">
                                <h5 class="mb-3">Change Password <small class="text-muted fw-normal">(Leave blank to keep current)</small></h5>
                                <div class="mb-3">
                                    <label for="password" class="form-label"><i class="fas fa-key me-2 text-muted"></i>New Password</label>
                                    <input type="password" class="form-control" id="password" name="password">
                                </div>
                                <div class="mb-3">
                                    <label for="confirm_password" class="form-label"><i class="fas fa-key me-2 text-muted"></i>Confirm New Password</label>
                                    <input type="password" class="form-control" id="confirm_password" name="confirm_password">
                                </div>
                                <div class="mt-4"><button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i>Update Profile</button></div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const photoInput = document.getElementById('photo');
    const photoPreview = document.getElementById('photoPreview');
    const photoPreviewPlaceholder = document.getElementById('photoPreviewPlaceholder');

    photoInput.addEventListener('change', function(event) {
        const file = event.target.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                if (photoPreview) photoPreview.src = e.target.result;
                if (photoPreview) photoPreview.classList.remove('d-none');
                if (photoPreviewPlaceholder) photoPreviewPlaceholder.classList.add('d-none');
            }
            reader.readAsDataURL(file);
        }
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>