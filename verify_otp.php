<?php
require_once 'includes/session.php';
require_once 'config/db.php';

// If user isn't in the 2FA process, redirect them.
if (!isset($_SESSION['2fa_user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['2fa_user_id'];
$user_email = $_SESSION['2fa_user_email'] ?? '';

function mask_email($email) {
    if (empty($email) || !str_contains($email, '@')) {
        return 'your email';
    }
    list($user, $domain) = explode('@', $email);
    $user_len = strlen($user);
    $masked_user = substr($user, 0, 2) . str_repeat('*', max(0, $user_len - 3));
    return $masked_user . '@' . $domain;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // CSRF Check
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        set_message('danger', 'Security validation failed.');
    } else {
        $otp = trim($_POST['otp']);

        if (empty($otp) || !is_numeric($otp)) {
            set_message('danger', 'Please enter a valid 6-digit OTP.');
        } else {
            try {
                $now = (new DateTime())->format('Y-m-d H:i:s');
                $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND otp_code = ? AND otp_expires > ?");
                $stmt->execute([$user_id, $otp, $now]);
                $user = $stmt->fetch();

                if ($user) {
                    // OTP is correct and not expired. Finalize login.
                    session_regenerate_id(true); // Prevent Session Fixation

                    // Set final session variables
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['name'] = $user['full_name'];
                    $_SESSION['photo'] = $user['photo'];

                    // Handle "Remember Me" functionality
                    if (isset($_SESSION['2fa_remember']) && $_SESSION['2fa_remember'] === true) {
                        $selector = bin2hex(random_bytes(16));
                        $validator = bin2hex(random_bytes(32));
                        $hashed_validator = hash('sha256', $validator);
                        
                        $expires = new DateTime('now');
                        $expires->add(new DateInterval('P30D')); // 30 days expiry

                        $token_stmt = $pdo->prepare("INSERT INTO user_tokens (user_id, selector, hashed_validator, expires) VALUES (?, ?, ?, ?)");
                        $token_stmt->execute([$user['id'], $selector, $hashed_validator, $expires->format('Y-m-d H:i:s')]);

                        setcookie('remember_me', $selector . ':' . $validator, [
                            'expires' => $expires->getTimestamp(),
                            'path' => '/',
                            'httponly' => true,
                            'samesite' => 'Strict'
                        ]);
                        unset($_SESSION['2fa_remember']);
                    }
                    
                    // Unset the temporary 2FA session
                    unset($_SESSION['2fa_user_id']);

                    // Clear the OTP from the database
                    $clear_stmt = $pdo->prepare("UPDATE users SET otp_code = NULL, otp_expires = NULL WHERE id = ?");
                    $clear_stmt->execute([$user['id']]);

                    set_message('success', 'Welcome back, ' . htmlspecialchars($user['full_name']) . '!');
                    
                    if ($user['role'] === 'superadmin') {
                        header("Location: superadmin/dashboard.php");
                    } elseif ($user['role'] === 'admin') {
                        header("Location: admin/dashboard.php");
                    } else {
                        header("Location: voter_dashboard.php");
                    }
                    exit;
                } else {
                    set_message('danger', 'Invalid or expired OTP. Please try again.');
                }
            } catch (PDOException $e) {
                set_message('danger', 'Database error: ' . $e->getMessage());
            }
        }
    }
    header("Location: verify_otp.php");
    exit;
}

$hide_nav = true;
$hide_footer = true;
require 'includes/header.php';
?>

<div class="login-box animate-fade-up">
    <div class="card">
        <div class="card-body">
            <div class="text-center mb-4">
                <i class="fas fa-shield-alt fa-3x text-primary mb-3"></i>
                <h3 class="fw-bold text-heading">Check Your Email</h3>
                <p class="text-muted">We've sent a 6-digit code to <br><strong><?php echo htmlspecialchars(mask_email($user_email)); ?></strong></p>
            </div>
            <div id="resend-alert-placeholder"></div>

            <form action="verify_otp.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <div class="mb-3">
                    <label for="otp" class="form-label text-muted small fw-bold">One-Time Password</label>
                    <div class="input-group-icon">
                        <i class="fas fa-key input-icon"></i>
                        <input type="text" class="form-control" id="otp" name="otp" required maxlength="6" pattern="\d{6}" inputmode="numeric" autocomplete="one-time-code">
                    </div>
                </div>
                <div class="d-grid mt-4">
                    <button type="submit" class="btn btn-primary btn-lg">Verify Code</button>
                </div>
            </form>

            <div class="text-center mt-4">
                <p class="text-muted small mb-0">Didn't receive the code? 
                    <a href="#" id="resendOtpLink">Resend</a>
                    <span id="resendTimer" class="d-none">Resend in <span id="countdown">60</span>s</span>
                </p>
            </div>
        </div>
        <div class="card-footer text-center">
            <p class="mb-0 small"><a href="logout.php" class="fw-bold text-primary">Cancel and go back to login</a></p>
        </div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const resendLink = document.getElementById('resendOtpLink');
    const resendTimer = document.getElementById('resendTimer');
    const countdownSpan = document.getElementById('countdown');
    const alertPlaceholder = document.getElementById('resend-alert-placeholder');
    let countdown = 60;
    let timerInterval;

    function startTimer() {
        resendLink.classList.add('d-none');
        resendTimer.classList.remove('d-none');
        countdown = 60;
        countdownSpan.textContent = countdown;

        timerInterval = setInterval(() => {
            countdown--;
            countdownSpan.textContent = countdown;
            if (countdown <= 0) {
                clearInterval(timerInterval);
                resendTimer.classList.add('d-none');
                resendLink.classList.remove('d-none');
            }
        }, 1000);
    }

    function showAlert(message, type = 'info') {
        const wrapper = document.createElement('div');
        wrapper.innerHTML = [
            `<div class="alert alert-${type} alert-dismissible fade show" role="alert">`,
            `   <div>${message}</div>`,
            '   <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>',
            '</div>'
        ].join('');
        alertPlaceholder.append(wrapper);
    }

    resendLink.addEventListener('click', function(e) {
        e.preventDefault();
        startTimer();

        fetch('resend_otp.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                csrf_token: '<?php echo generate_csrf_token(); ?>'
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.status === 'success') {
                showAlert('A new OTP has been sent to your email.', 'success');
            } else {
                showAlert(data.message || 'An error occurred. Please try again.', 'danger');
            }
        })
        .catch(error => console.error('Error:', error));
    });
});
</script>