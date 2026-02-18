<?php
require_once 'includes/session.php';
require_once 'config/db.php';

// Redirect if already logged in
if (is_logged_in()) {
    $role = $_SESSION['role'] ?? 'voter';
    if ($role === 'superadmin') {
        header("Location: superadmin/dashboard.php");
    } elseif ($role === 'admin') {
        header("Location: admin/dashboard.php");
    } else {
        header("Location: voter_dashboard.php");
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // CSRF Check
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        set_message('danger', 'Security validation failed. Please try again.');
        header("Location: login.php");
        exit;
    }

    // Load site settings to check for 2FA
    $settings_file = __DIR__ . '/config/settings.json';
    $settings = [];
    if (file_exists($settings_file)) {
        $settings = json_decode(file_get_contents($settings_file), true);
    }
    $global_2fa_enabled = $settings['two_factor_auth_enabled'] ?? true; // Default to enabled if setting is missing

    // Check for remember me
    if (isset($_POST['remember'])) {
        $_SESSION['2fa_remember'] = true;
    }

    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        set_message('danger', 'Please fill in all fields.');
    } else {
        try {
            // Prepare statement to prevent SQL Injection
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                
                // Check if user status is rejected
                if ($user['status'] === 'rejected') {
                     $reason = !empty($user['rejection_reason']) ? '<br><strong>Reason:</strong> ' . htmlspecialchars($user['rejection_reason']) : '';
                     $reapply_link = ' You can update your information and <a href="register.php?email=' . urlencode($email) . '" class="alert-link">re-apply for verification here</a>.';
                     set_message('danger', 'Your account registration was rejected.' . $reason . $reapply_link);
                } elseif ($user['status'] === 'pending') {
                     set_message('warning', 'Your account is pending approval. Please wait for an administrator to verify it.');
                } else {
                    $user_2fa_enabled = (bool)$user['two_factor_enabled'];

                    // User is verified, proceed with login or 2FA
                    if ($global_2fa_enabled || $user_2fa_enabled) {
                        // --- 2FA is ON: Proceed with OTP flow ---
                        $otp = rand(100000, 999999);
                        $otp_expires = new DateTime('now');
                        $otp_expires->add(new DateInterval('PT10M')); // 10 minute expiry

                        $update_stmt = $pdo->prepare("UPDATE users SET otp_code = ?, otp_expires = ? WHERE id = ?");
                        $update_stmt->execute([$otp, $otp_expires->format('Y-m-d H:i:s'), $user['id']]);

                        $_SESSION['2fa_user_id'] = $user['id'];
                        $_SESSION['2fa_user_email'] = $user['email'];

                        // Send the OTP via email
                        $subject = "Your One-Time Password for " . ($settings['site_name'] ?? 'Online Voting System');
                        $message = "Your OTP for login is: $otp. It will expire in 10 minutes.";
                        $headers = "From: noreply@" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "\r\n";

                        if (@mail($user['email'], $subject, $message, $headers)) {
                            set_message('info', 'A one-time password (OTP) has been sent to your email address.');
                        } else {
                            // In production, this should be a critical error. For demo, we show the OTP.
                            error_log("Failed to send OTP email to " . $user['email']);
                            set_message('warning', 'Failed to send OTP email. For this demo, your OTP is: ' . $otp);
                        }

                        header("Location: verify_otp.php");
                        exit;
                    } else {
                        // --- 2FA is OFF: Log the user in directly ---
                        session_regenerate_id(true);

                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['role'] = $user['role'];
                        $_SESSION['name'] = $user['full_name'];
                        $_SESSION['photo'] = $user['photo'];

                        if (isset($_SESSION['2fa_remember']) && $_SESSION['2fa_remember'] === true) {
                            $selector = bin2hex(random_bytes(16));
                            $validator = bin2hex(random_bytes(32));
                            $hashed_validator = hash('sha256', $validator);
                            $expires = new DateTime('now');
                            $expires->add(new DateInterval('P30D'));

                            $token_stmt = $pdo->prepare("INSERT INTO user_tokens (user_id, selector, hashed_validator, expires) VALUES (?, ?, ?, ?)");
                            $token_stmt->execute([$user['id'], $selector, $hashed_validator, $expires->format('Y-m-d H:i:s')]);

                            setcookie('remember_me', $selector . ':' . $validator, ['expires' => $expires->getTimestamp(), 'path' => '/', 'httponly' => true, 'samesite' => 'Strict']);
                            unset($_SESSION['2fa_remember']);
                        }
                        
                        set_message('success', 'Welcome back, ' . htmlspecialchars($user['full_name']) . '!');
                        
                        if ($user['role'] === 'superadmin') {
                            header("Location: superadmin/dashboard.php");
                        } elseif ($user['role'] === 'admin') {
                            header("Location: admin/dashboard.php");
                        } else {
                            header("Location: voter_dashboard.php");
                        }
                        exit;
                    }
                }
            } else {
                set_message('danger', 'Invalid email or password.');
            }
        } catch (PDOException $e) {
             set_message('danger', 'Database error: ' . $e->getMessage());
        }
    }
}

$hide_nav = true;
$hide_footer = true;
require 'includes/header.php';
?>

<div class="login-box animate-fade-up">
    <div class="mb-3">
        <a href="index.php" class="text-decoration-none text-muted fw-bold"><i class="fas fa-arrow-left me-2"></i>Back to Home</a>
    </div>
    <div class="card">
        <div class="card-body">
            <div class="text-center mb-4">
                <h3 class="fw-bold text-heading">Welcome Back</h3>
                <p class="text-muted">Login to cast your vote</p>
            </div>

            <form action="" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <div class="mb-3">
                    <label for="email" class="form-label text-muted small fw-bold">Email Address</label>
                    <div class="input-group-icon">
                        <i class="fas fa-envelope input-icon"></i>
                        <input type="email" class="form-control" id="email" name="email" placeholder="name@example.com" required>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label text-muted small fw-bold">Password</label>
                    <div class="input-group-icon">
                        <i class="fas fa-lock input-icon"></i>
                        <input type="password" class="form-control" id="password" name="password" placeholder="Enter your password" required>
                        <i class="fas fa-eye password-toggle" id="togglePassword"></i>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="remember" name="remember">
                        <label class="form-check-label text-muted small" for="remember">
                            Remember me
                        </label>
                    </div>
                    <a href="forgot_password.php" class="small text-primary text-decoration-none">Forgot Password?</a>
                </div>

                <div class="d-grid">
                    <button type="submit" class="btn btn-primary btn-lg"><i class="fas fa-sign-in-alt me-2"></i>Login</button>
                </div>
            </form>
        </div>
        <div class="card-footer text-center">
            <p class="mb-0 small">Don't have an account? <a href="register.php" class="fw-bold text-primary">Sign Up</a></p>
        </div>
    </div>
</div>

<script>
    const togglePassword = document.querySelector('#togglePassword');
    const password = document.querySelector('#password');

    if (togglePassword) {
        togglePassword.addEventListener('click', function (e) {
            const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
            password.setAttribute('type', type);
            this.classList.toggle('fa-eye-slash');
        });
    }
</script>

<?php require 'includes/footer.php'; ?>
