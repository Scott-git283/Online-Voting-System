<?php
require_once 'includes/session.php';
require_once 'config/db.php';

// Ensure user is logged in and is a voter
if (!is_logged_in() || $_SESSION['role'] !== 'voter') {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    die("User not found.");
}

// Load settings
$settings_file = __DIR__ . '/config/settings.json';
$settings = file_exists($settings_file) ? json_decode(file_get_contents($settings_file), true) : [];

$site_name = $settings['site_name'] ?? 'Online Voting System';
$site_logo = $settings['site_logo'] ?? 'logo1.png';
$header_color = $settings['id_card_header_color'] ?? '#0d6efd';
$accent_color = $settings['id_card_accent_color'] ?? '#0d6efd';
$show_email = $settings['id_card_show_email'] ?? true;

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Voter ID Card - <?php echo htmlspecialchars($user['full_name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
    <style>
        body { background-color: #f8f9fa; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; }
        .id-card-container { width: 350px; height: 520px; background: #fff; border-radius: 10px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); overflow: hidden; position: relative; border: 1px solid #ddd; }
        .id-header { color: white; padding: 20px; text-align: center; height: 130px; }
        .logo-img { width: 50px; height: 50px; object-fit: contain; background: white; border-radius: 50%; padding: 3px; margin-bottom: 5px; }
        .photo-container { width: 130px; height: 130px; margin: -65px auto 15px; border-radius: 50%; border: 5px solid #fff; overflow: hidden; background: #f8f9fa; box-shadow: 0 2px 4px rgba(0,0,0,0.1); position: relative; z-index: 2; }
        .photo-container img { width: 100%; height: 100%; object-fit: cover; }
        .voter-details { text-align: center; padding: 0 20px; }
        .voter-name { font-size: 1.4rem; font-weight: bold; color: #333; margin-bottom: 5px; }
        .voter-role { font-weight: 600; text-transform: uppercase; font-size: 0.9rem; margin-bottom: 15px; }
        .info-grid { text-align: left; margin-top: 20px; font-size: 0.9rem; }
        .info-label { color: #6c757d; font-size: 0.8rem; margin-bottom: 2px; }
        .info-value { font-weight: 600; color: #212529; margin-bottom: 12px; }
        .id-footer { position: absolute; bottom: 0; width: 100%; background-color: #f8f9fa; border-top: 1px solid #eee; padding: 10px 20px; }
        .qr-code { width: 64px; height: 64px; padding: 2px; background: white; }
        .status-badge { display: inline-block; padding: 2px 10px; border-radius: 12px; font-size: 0.75rem; font-weight: bold; background-color: #d1e7dd; color: #0f5132; margin-top: 5px; }
        @media print {
            body { background: white; }
            .no-print { display: none !important; }
            .id-card-container { box-shadow: none; border: 1px solid #ccc; }
        }
    </style>
</head>
<body>

    <div class="d-flex flex-column align-items-center gap-3">
        <div class="id-card-container">
            <div class="id-header" style="background: <?php echo htmlspecialchars($header_color); ?>;">
                <img src="assets/images/logo/<?php echo htmlspecialchars($site_logo); ?>" alt="Logo" class="logo-img">
                <div class="fw-bold fs-5"><?php echo htmlspecialchars($site_name); ?></div>
            </div>
            
            <div class="photo-container">
                <?php if (!empty($user['photo'])): ?>
                    <img src="assets/uploads/voters/<?php echo htmlspecialchars($user['photo']); ?>" alt="Voter Photo">
                <?php else: ?>
                    <div class="d-flex align-items-center justify-content-center h-100 bg-secondary text-white"><i class="fas fa-user fa-4x"></i></div>
                <?php endif; ?>
            </div>

            <div class="voter-details">
                <div class="voter-name"><?php echo htmlspecialchars($user['full_name']); ?></div>
                <div class="voter-role" style="color: <?php echo htmlspecialchars($accent_color); ?>;">Registered Voter</div>
                
                <?php if ($user['status'] === 'verified'): ?>
                    <div class="status-badge"><i class="fas fa-check-circle me-1"></i>Verified</div>
                <?php endif; ?>

                <div class="info-grid">
                    <div class="info-label">Voter ID Number</div>
                    <div class="info-value" style="font-family: monospace; font-size: 1.1rem;"><?php echo htmlspecialchars($user['voter_id']); ?></div>
                    
                    <?php if ($show_email): ?>
                    <div class="info-label">Email Address</div>
                    <div class="info-value text-truncate"><?php echo htmlspecialchars($user['email']); ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="id-footer d-flex align-items-center justify-content-between">
                <div id="qrcode" class="qr-code"></div>
                <div class="text-end">
                    <div class="small fw-bold text-muted">Official ID</div>
                    <div style="font-size: 0.7rem; color: #999;">Issued: <?php echo date('M Y', strtotime($user['created_at'])); ?></div>
                </div>
            </div>
        </div>

        <div class="no-print">
            <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print me-2"></i>Print ID Card</button>
            <a href="voter_dashboard.php" class="btn btn-secondary ms-2">Back to Dashboard</a>
        </div>
    </div>

    <script>
        new QRCode(document.getElementById("qrcode"), {
            text: "<?php echo htmlspecialchars($user['voter_id']); ?>",
            width: 60,
            height: 60,
            colorDark : "#000000",
            colorLight : "#ffffff",
            correctLevel : QRCode.CorrectLevel.H
        });
    </script>
</body>
</html>