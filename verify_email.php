<?php
require_once 'includes/session.php';
require_once 'config/db.php';

if (!isset($_SESSION['verification_email'])) {
    header("Location: login.php");
    exit;
}

$email = $_SESSION['verification_email'];

// Handle Resend Request
if (isset($_GET['resend'])) {
    // Rate limiting (60 seconds)
    if (isset($_SESSION['last_resend_time']) && (time() - $_SESSION['last_resend_time'] < 60)) {
        set_message('warning', 'Please wait before requesting a new code.');
    } else {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND status = 'unverified'");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user) {
            $otp = rand(100000, 999999);
            $otp_expires = date('Y-m-d H:i:s', strtotime('+15 minutes'));
            $pdo->prepare("UPDATE users SET otp_code = ?, otp_expires = ? WHERE id = ?")->execute([$otp, $otp_expires, $user['id']]);
            @mail($email, "Verify your email", "Your new verification code is: $otp", "From: noreply@votesecure.com");
            $_SESSION['last_resend_time'] = time();
            set_message('success', 'New code sent! Please check your email.');
        }
    }
    header("Location: verify_email.php?resent=1");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $otp = trim($_POST['otp']);
    
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND status = 'unverified'");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user) {
        if ($user['otp_code'] == $otp && strtotime($user['otp_expires']) > time()) {
            // OTP Valid: Update status to pending
            $update = $pdo->prepare("UPDATE users SET status = 'pending', otp_code = NULL, otp_expires = NULL WHERE id = ?");
            $update->execute([$user['id']]);
            
            unset($_SESSION['verification_email']);
            set_message('success', 'Email verified successfully! Your account is now pending admin approval.');
            header("Location: login.php");
            exit;
        } else {
            set_message('danger', 'Invalid or expired OTP code.');
        }
    } else {
        set_message('danger', 'User not found or already verified.');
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
                <div class="mb-3">
                    <i class="fas fa-envelope-open-text fa-3x text-primary"></i>
                </div>
                <h3 class="fw-bold text-heading">Verify Email</h3>
                <p class="text-muted">We sent a code to <strong><?php echo htmlspecialchars($email); ?></strong></p>
            </div>

            <form action="" method="POST">
                <div class="mb-4">
                    <label class="form-label text-muted small fw-bold">Verification Code</label>
                    <input type="text" class="form-control form-control-lg text-center letter-spacing-2" name="otp" placeholder="123456" maxlength="6" required autofocus>
                </div>

                <div class="d-grid">
                    <button type="submit" class="btn btn-primary btn-lg">Verify Account</button>
                </div>
            </form>
        </div>
        <div class="card-footer text-center bg-light">
            <p class="mb-0 small text-muted">Didn't receive the code? <a href="verify_email.php?resend=1" id="resendLink" class="text-primary fw-bold">Resend</a> <span id="resendTimer" class="text-muted ms-2"></span></p>
        </div>
    </div>
</div>

<style>
    .letter-spacing-2 { letter-spacing: 5px; font-weight: bold; font-size: 1.5rem; }
</style>

<script>
    // Check if we just resent the code to start the timer
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('resent')) {
        const resendLink = document.getElementById('resendLink');
        const resendTimer = document.getElementById('resendTimer');
        let timeLeft = 60;

        resendLink.classList.add('d-none');
        resendTimer.innerText = `(Wait ${timeLeft}s)`;

        const timer = setInterval(() => {
            timeLeft--;
            resendTimer.innerText = `(Wait ${timeLeft}s)`;
            if (timeLeft <= 0) {
                clearInterval(timer);
                resendLink.classList.remove('d-none');
                resendTimer.innerText = '';
            }
        }, 1000);
    }
</script>

<?php require 'includes/footer.php'; ?>