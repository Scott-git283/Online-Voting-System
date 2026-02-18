<?php
require_once 'includes/voter_header.php';

// Fetch current user data
try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
} catch (PDOException $e) {
    set_message('danger', 'Database error.');
    header("Location: index.php");
    exit;
}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        set_message('danger', 'Security validation failed.');
    } else {
        $full_name = trim($_POST['full_name']);
        $email = trim($_POST['email']);
        $password = $_POST['password'];
        $confirm_password = $_POST['confirm_password'];
        $two_factor_enabled = isset($_POST['two_factor_enabled']);
        
        try {
            $update_fields = [
                'full_name' => $full_name,
                'email' => $email,
                'two_factor_enabled' => $two_factor_enabled ? 1 : 0
            ];

            if (!empty($password)) {
                if ($password === $confirm_password) {
                    $update_fields['password'] = password_hash($password, PASSWORD_DEFAULT);
                } else {
                    throw new Exception('Passwords do not match.');
                }
            }

            // Handle Photo Upload
            if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
                $allowed = ['jpg', 'jpeg', 'png'];
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($_FILES['photo']['tmp_name']);
                
                if (in_array($mime, ['image/jpeg', 'image/png'])) {
                    $ext = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
                    $new_filename = uniqid() . '.' . $ext;
                    $upload_dir = 'assets/uploads/voters/';
                    if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
                    
                    if (move_uploaded_file($_FILES['photo']['tmp_name'], $upload_dir . $new_filename)) {
                        if ($user['photo'] && file_exists($upload_dir . $user['photo'])) {
                            unlink($upload_dir . $user['photo']);
                        }
                        $update_fields['photo'] = $new_filename;
                    }
                }
            }

            $set_clause = [];
            foreach (array_keys($update_fields) as $field) { $set_clause[] = "$field = ?"; }
            $sql = "UPDATE users SET " . implode(', ', $set_clause) . " WHERE id = ?";
            $params = array_values($update_fields);
            $params[] = $user_id;

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            
            // Update session name
            $_SESSION['name'] = $full_name;
            
            set_message('success', 'Profile updated successfully.');

            header("Location: edit_profile.php");
            exit;
        } catch (PDOException $e) {
            set_message('danger', 'Error updating profile: ' . $e->getMessage());
        } catch (Exception $e) {
            set_message('danger', $e->getMessage());
        }
    }
    header("Location: edit_profile.php");
    exit;
}
?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-primary text-white text-center p-4">
                <h3 class="fw-bold mb-0">My Profile</h3>
            </div>
            <div class="card-body p-4 p-md-5">
                
                <form action="" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    
                    <div class="text-center mb-4">
                        <?php if (!empty($user['photo'])): ?>
                            <img src="assets/uploads/voters/<?php echo htmlspecialchars($user['photo']); ?>" class="rounded-circle mb-3 shadow-sm" style="width: 120px; height: 120px; object-fit: cover;" id="photoPreview">
                        <?php else: ?>
                            <div class="rounded-circle bg-light d-inline-flex align-items-center justify-content-center mb-3 shadow-sm" style="width: 120px; height: 120px;" id="photoPreviewPlaceholder"><i class="fas fa-user fa-3x text-secondary"></i></div>
                            <img src="" class="rounded-circle mb-3 shadow-sm d-none" style="width: 120px; height: 120px; object-fit: cover;" id="photoPreview">
                        <?php endif; ?>
                        <div>
                            <label for="photo" class="btn btn-sm btn-outline-primary"><i class="fas fa-camera me-2"></i>Change Photo</label>
                            <input type="file" id="photo" name="photo" class="d-none" accept="image/*">
                            <div class="form-text mt-2">Click "Save Changes" at the bottom to apply the new photo.</div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold"><i class="fas fa-user me-2 text-muted"></i>Full Name</label>
                        <input type="text" name="full_name" class="form-control" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold"><i class="fas fa-envelope me-2 text-muted"></i>Email Address</label>
                        <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($user['email']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold"><i class="fas fa-id-card me-2 text-muted"></i>Voter ID</label>
                        <input type="text" class="form-control bg-light" value="<?php echo htmlspecialchars($user['voter_id']); ?>" readonly>
                    </div>
                    <hr class="my-4">
                    <h5 class="mb-3">Security</h5>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" id="two_factor_enabled" name="two_factor_enabled" <?php if ($user['two_factor_enabled']) echo 'checked'; ?>>
                        <label class="form-check-label" for="two_factor_enabled"><i class="fas fa-shield-alt me-2 text-muted"></i>Enable Two-Factor Authentication</label>
                        <div class="form-text">Requires a one-time password (OTP) sent to your email upon login.</div>
                    </div>

                    <hr class="my-4">
                    <h5 class="mb-3">Change Password <small class="text-muted fw-normal">(Leave blank to keep current)</small></h5>
                    <div class="mb-3">
                        <label class="form-label fw-bold"><i class="fas fa-key me-2 text-muted"></i>New Password</label>
                        <input type="password" name="password" class="form-control">
                    </div>
                    <div class="mb-4">
                        <label class="form-label fw-bold"><i class="fas fa-key me-2 text-muted"></i>Confirm New Password</label>
                        <input type="password" name="confirm_password" class="form-control">
                    </div>
                    <div class="d-grid"><button type="submit" class="btn btn-primary btn-lg">Save Changes</button></div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require 'includes/voter_footer.php'; ?>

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
                photoPreview.src = e.target.result;
                photoPreview.classList.remove('d-none');
                if(photoPreviewPlaceholder) photoPreviewPlaceholder.classList.add('d-none');
            }
            reader.readAsDataURL(file);
        }
    });
});
</script>