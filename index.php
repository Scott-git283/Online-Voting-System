<?php require 'includes/header.php'; ?>

<!-- Hero Section -->
<div class="hero-section animate-fade-up">
    <div class="container">
        <div class="hero-split">
            <div class="hero-content">
                <h1 class="hero-title">Next-Gen <br> <span>Online Voting</span></h1>
                <p class="hero-subtitle">
                    Experience a secure, transparent, and efficient election process. 
                    Your voice matters—cast your vote with confidence.
                </p>
                <div class="d-flex gap-3 flex-wrap justify-content-center justify-content-lg-start">
                    <?php if(!isset($_SESSION['user_id'])): ?>
                        <a href="register.php" class="btn btn-primary btn-lg shadow-accent"><i class="fas fa-user-plus me-2"></i>Get Started</a>
                        <a href="login.php" class="btn btn-outline-primary btn-lg"><i class="fas fa-sign-in-alt me-2"></i>Login</a>
                    <?php else: ?>
                        <?php
                            $role = $_SESSION['role'] ?? 'voter';
                            if ($role === 'superadmin') $dashboard_url = 'superadmin/dashboard.php';
                            elseif ($role === 'admin') $dashboard_url = 'admin/dashboard.php';
                            else $dashboard_url = 'voter_dashboard.php';
                        ?>
                        <a href="<?php echo $dashboard_url; ?>" class="btn btn-primary btn-lg shadow-accent"><i class="fas fa-tachometer-alt me-2"></i>Go to Dashboard</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="hero-visual">
                <img src="assets/images/voting-hero.jpg" class="img-fluid" fetchpriority="high" width="800" height="600" onerror="this.src='https://images.unsplash.com/photo-1540910419868-474947ce571d?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80'" alt="Voting Concept">
            </div>
        </div>
    </div>
</div>

<div class="container">

<!-- Active Elections Section (Dynamic) -->
<?php
try {
    $stmt = $pdo->query("SELECT * FROM elections WHERE status = 'active' ORDER BY end_time ASC LIMIT 3");
    $active_elections = $stmt->fetchAll();
} catch (PDOException $e) {
    $active_elections = [];
}
?>
<?php if (!empty($active_elections)): ?>
<div class="section-title mt-5 animate-fade-up">
    <h2>Live Elections</h2>
    <p>Voting is currently open for these elections.</p>
</div>
<div class="row g-4 animate-fade-up">
    <?php foreach($active_elections as $election): ?>
    <div class="col-lg-4 col-md-6 col-12 mb-4">
        <div class="card h-100 shadow-sm border-0 feature-tile">
            <div class="card-body text-center p-4">
                <div class="feature-icon mx-auto mb-3"><i class="bi bi-box-seam"></i></div>
                <h5 class="card-title fw-bold mb-2"><?php echo htmlspecialchars($election['title']); ?></h5>
                <p class="text-muted small mb-3"><i class="far fa-clock me-1"></i> Ends: <?php echo date('M d, h:i A', strtotime($election['end_time'])); ?></p>
                <a href="<?php echo isset($_SESSION['user_id']) ? 'vote.php?id='.$election['id'] : 'login.php'; ?>" class="btn btn-sm btn-primary rounded-pill px-4"><i class="fas fa-vote-yea me-1"></i> Vote Now</a>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Features Section -->
<div id="features" class="section-title mt-5 animate-fade-up">
    <h2>Why Choose Us?</h2>
    <p>We ensure the integrity of every vote cast.</p>
</div>

<div class="feature-grid-modern animate-fade-up" style="animation-delay: 0.2s;">
    <div class="feature-tile" id="secure">
        <div class="feature-icon">
            <i class="bi bi-shield-lock-fill"></i>
        </div>
        <div>
            <h4>Secure Platform</h4>
            <p class="text-muted mb-0">End-to-end encryption ensures your vote remains anonymous and tamper-proof.</p>
        </div>
    </div>
    <div class="feature-tile" id="fast">
        <div class="feature-icon">
            <i class="bi bi-lightning-charge-fill"></i>
        </div>
        <div>
            <h4>Fast Voting</h4>
            <p class="text-muted mb-0">Vote in seconds with our optimized platform. No queues, no paper, just results.</p>
        </div>
    </div>
    <div class="feature-tile" id="transparent">
        <div class="feature-icon">
            <i class="bi bi-bar-chart-line-fill"></i>
        </div>
        <div>
            <h4>Transparent Results</h4>
            <p class="text-muted mb-0">Live turnout tracking and instant results declaration ensure a fair election.</p>
        </div>
    </div>
    <div class="feature-tile">
        <div class="feature-icon">
            <i class="bi bi-phone-fill"></i>
        </div>
        <div>
            <h4>Mobile Ready</h4>
            <p class="text-muted mb-0">Access the voting portal from any device, anywhere, at any time.</p>
        </div>
    </div>
</div>

<!-- Steps Section -->
<div id="process" class="section-title mt-5 pt-5 animate-fade-up">
    <h2>How It Works</h2>
    <p>Three simple steps to make your voice heard.</p>
</div>

<div class="process-steps animate-fade-up" style="animation-delay: 0.3s;">
    <div class="step-card">
        <div class="step-number">1</div>
        <h4>Sign Up</h4>
        <p class="text-muted">Create your account using your valid Student ID and credentials.</p>
    </div>
    <div class="step-card">
        <div class="step-number">2</div>
        <h4>Get Verified</h4>
        <p class="text-muted">Wait for the administrator to verify your eligibility and approve your profile.</p>
    </div>
    <div class="step-card">
        <div class="step-number">3</div>
        <h4>Cast Vote</h4>
        <p class="text-muted">Select your preferred candidate and submit your vote securely.</p>
    </div>
</div>

<!-- CTA Section -->
<div class="card mt-5 mb-5 text-center p-5 shadow-lg animate-fade-up" style="animation-delay: 0.4s;">
    <h2 class="fw-bold">Ready to Vote?</h2>
    <p class="lead text-muted mb-4">Join the platform and make your voice heard today.</p>
    <div>
        <?php if(!isset($_SESSION['user_id'])): ?>
            <a href="register.php" class="btn btn-primary btn-lg px-5 shadow-accent"><i class="fas fa-user-plus me-2"></i>Register Now</a>
        <?php else: ?>
            <?php
                $role = $_SESSION['role'] ?? 'voter';
                if ($role === 'superadmin') $dashboard_url = 'superadmin/dashboard.php';
                elseif ($role === 'admin') $dashboard_url = 'admin/dashboard.php';
                else $dashboard_url = 'voter_dashboard.php';
            ?>
             <a href="<?php echo $dashboard_url; ?>" class="btn btn-primary btn-lg px-5 shadow-accent"><i class="fas fa-tachometer-alt me-2"></i>Go to Dashboard</a>
        <?php endif; ?>
    </div>
</div>

</div>

<?php require 'includes/footer.php'; ?>