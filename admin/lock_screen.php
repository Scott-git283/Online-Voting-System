<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';

// Ensure user is logged in and is an admin or superadmin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    header("Location: ../login.php");
    exit;
}

// Handle Locking
if (isset($_GET['lock'])) {
    $_SESSION['is_locked'] = true;
}

// Handle Unlocking
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    
    try {
        $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            unset($_SESSION['is_locked']);
            if (isset($_POST['remember_me'])) {
                $_SESSION['extended_timeout'] = true;
            } else {
                unset($_SESSION['extended_timeout']);
            }
            header("Location: dashboard.php");
            exit;
        } else {
            $error = 'Incorrect password.';
        }
    } catch (PDOException $e) {
        $error = 'Database error.';
    }
}

// Get user info for display
$user_name = $_SESSION['name'] ?? 'Admin';
$user_initial = strtoupper(substr($user_name, 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lock Screen | Online Voting System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body {
            background-color: var(--bg-body);
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100vh;
        }
        .lock-card {
            width: 100%;
            max-width: 400px;
            text-align: center;
            padding: 2rem;
            background: var(--bg-card);
            border-radius: 10px;
            box-shadow: var(--shadow-lg);
        }
        .user-avatar {
            width: 80px;
            height: 80px;
            background: var(--primary);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            margin: 0 auto 1.5rem;
        }
    </style>
</head>
<body>
    <div class="lock-card">
        <div class="user-avatar"><?php echo $user_initial; ?></div>
        <h4 class="mb-1"><?php echo htmlspecialchars($user_name); ?></h4>
        <p class="text-muted mb-4">Enter your password to unlock</p>
        
        <?php if ($error): ?>
            <div class="alert alert-danger py-2"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="mb-3">
                <input type="password" name="password" class="form-control form-control-lg text-center" placeholder="Password" required autofocus>
            </div>
            <div class="mb-3 form-check text-start d-inline-block">
                <input type="checkbox" class="form-check-input" id="remember_me" name="remember_me">
                <label class="form-check-label text-muted" for="remember_me">Keep me unlocked for 24h</label>
            </div>
            <button type="submit" class="btn btn-primary w-100 btn-lg">Unlock</button>
        </form>
        <div class="mt-3">
            <a href="../logout.php" class="text-muted small text-decoration-none">Or sign in as a different user</a>
        </div>
    </div>
</body>
</html>