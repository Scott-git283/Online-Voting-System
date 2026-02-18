<?php
require_once 'includes/session.php';
require_once 'config/db.php';

if (is_logged_in()) {
    header("Location: index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    
    // Check if email exists
    $stmt = $pdo->prepare("SELECT id, full_name FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user) {
        // Generate Token
        $token = bin2hex(random_bytes(32));
        $token_hash = hash('sha256', $token);
        $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));

        // Save to DB
        $update = $pdo->prepare("UPDATE users SET reset_token_hash = ?, reset_token_expires = ? WHERE id = ?");
        $update->execute([$token_hash, $expires, $user['id']]);

        // Send Email
        $reset_link = "http://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . "/reset_password.php?token=$token&email=" . urlencode($email);
        $subject = "Password Reset Request";
        $message = "Hi " . $user['full_name'] . ",\n\nClick the link below to reset your password:\n$reset_link\n\nThis link expires in 1 hour.";
        $headers = "From: noreply@votesecure.com";

        @mail($email, $subject, $message, $headers);
    }

    // Always show success message to prevent email enumeration
    set_message('success', 'If an account exists with that email, a password reset link has been sent.');
}

$hide_nav = true;
$hide_footer = true;
require 'includes/header.php';
?>

<div class="login-box animate-fade-up">
    <div class="card">
        <div class="card-body p-4">
            <div class="text-center mb-4">
                <h3 class="fw-bold text-heading">Forgot Password?</h3>
                <p class="text-muted">Enter your email to receive a reset link.</p>
            </div>

            <form action="" method="POST">
                <div class="mb-4">
                    <label class="form-label text-muted small fw-bold">Email Address</label>
                    <input type="email" class="form-control" name="email" required placeholder="name@example.com">
                </div>
                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary">Send Reset Link</button>
                    <a href="login.php" class="btn btn-light text-muted">Back to Login</a>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>