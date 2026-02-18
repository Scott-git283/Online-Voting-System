<?php
require_once 'includes/session.php';
require_once 'config/db.php';

$token = $_GET['token'] ?? '';
$email = $_GET['email'] ?? '';
$error = null;

if (empty($token) || empty($email)) {
    set_message('danger', 'Invalid password reset link.');
    header("Location: login.php");
    exit;
}

// Verify Token
$token_hash = hash('sha256', $token);
$stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND reset_token_hash = ? AND reset_token_expires > NOW()");
$stmt->execute([$email, $token_hash]);
$user = $stmt->fetch();

if (!$user) {
    set_message('danger', 'This password reset link is invalid or has expired.');
    header("Location: login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $password = $_POST['password'];
    $confirm = $_POST['confirm_password'];

    if ($password !== $confirm) {
        set_message('danger', 'Passwords do not match.');
    } elseif (strlen($password) < 8) {
        set_message('danger', 'Password must be at least 8 characters.');
    } else {
        // Update Password
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $update = $pdo->prepare("UPDATE users SET password = ?, reset_token_hash = NULL, reset_token_expires = NULL WHERE id = ?");
        $update->execute([$hashed, $user['id']]);

        set_message('success', 'Password updated successfully! You can now login.');
        header("Location: login.php");
        exit;
    }
}

$hide_nav = true;
$hide_footer = true;
require 'includes/header.php';
?>

<div class="login-box animate-fade-up">
    <div class="card">
        <div class="card-body p-4">
            <div class="text-center mb-4">
                <h3 class="fw-bold text-heading">Reset Password</h3>
                <p class="text-muted">Create a new strong password.</p>
            </div>

            <form action="" method="POST">
                <div class="mb-3">
                    <label class="form-label text-muted small fw-bold">New Password</label>
                    <div class="input-group-icon">
                        <i class="fas fa-lock input-icon"></i>
                        <input type="password" class="form-control" name="password" required minlength="8">
                    </div>
                </div>
                <div class="mb-4">
                    <label class="form-label text-muted small fw-bold">Confirm Password</label>
                    <div class="input-group-icon">
                        <i class="fas fa-lock input-icon"></i>
                        <input type="password" class="form-control" name="confirm_password" required>
                    </div>
                </div>
                <div class="d-grid">
                    <button type="submit" class="btn btn-primary">Reset Password</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>