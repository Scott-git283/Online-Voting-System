<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    header("Location: ../login.php");
    exit;
}

$user_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$election_id = filter_input(INPUT_GET, 'election_id', FILTER_VALIDATE_INT);
if (!$user_id) {
    die("Invalid User ID");
}

try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'voter'");
    $stmt->execute([$user_id]);
    $voter = $stmt->fetch();

    if (!$voter) {
        die("Voter not found.");
    }

    // Load settings for logo
    $site_name = 'Online Voting System';
    $site_logo = 'logo1.png';
    $id_card_header_color = '#0d6efd';
    $id_card_accent_color = '#0d6efd';
    $id_card_show_email = true;
    $settings_file = __DIR__ . '/../../config/settings.json';
    if (file_exists($settings_file)) {
        $settings = json_decode(file_get_contents($settings_file), true);
        $site_name = $settings['site_name'] ?? $site_name;
        $site_logo = $settings['site_logo'] ?? $site_logo;
        $id_card_header_color = $settings['id_card_header_color'] ?? $id_card_header_color;
        $id_card_accent_color = $settings['id_card_accent_color'] ?? $id_card_accent_color;
        $id_card_show_email = $settings['id_card_show_email'] ?? $id_card_show_email;
    }

    $header_title = $site_name; // Default to site name

    // If election_id is provided, fetch election name and override the title
    if ($election_id) {
        $election_stmt = $pdo->prepare("SELECT title FROM elections WHERE id = ?");
        $election_stmt->execute([$election_id]);
        if ($election_title = $election_stmt->fetchColumn()) {
            $header_title = $election_title;
        }
    }

} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Voter ID Card - <?php echo htmlspecialchars($voter['full_name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background-color: #f0f2f5;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding-top: 50px;
        }
        .id-card-container {
            width: 350px;
            height: 520px;
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
            overflow: hidden;
            position: relative;
            border: 1px solid #ddd;
        }
        .id-header {
            color: white; padding: 20px; text-align: center; height: 120px;
        }
        .logo-img {
            width: 40px;
            height: 40px;
            object-fit: contain;
            background: white;
            border-radius: 50%;
            padding: 2px;
            margin-bottom: 5px;
        }
        .photo-container {
            width: 120px;
            height: 120px;
            margin: -60px auto 15px;
            border-radius: 50%;
            border: 5px solid #fff;
            overflow: hidden;
            background: #f8f9fa;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            position: relative;
            z-index: 2;
        }
        .photo-container img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .voter-details {
            text-align: center;
            padding: 0 20px;
        }
        .voter-name {
            font-size: 1.4rem;
            font-weight: bold;
            color: #333;
            margin-bottom: 5px;
        }
        .info-grid {
            text-align: left;
            margin-top: 20px;
            font-size: 0.9rem;
        }
        .info-label {
            color: #6c757d;
            font-size: 0.8rem;
            margin-bottom: 2px;
        }
        .info-value {
            font-weight: 600;
            color: #212529;
            margin-bottom: 12px;
        }
        .id-footer {
            position: absolute;
            bottom: 0;
            width: 100%;
            background-color: #f8f9fa;
            border-top: 1px solid #eee;
            padding: 8px;
        }
        .id-footer .qr-code {
            width: 64px;
            height: 64px;
            padding: 2px;
            background: white;
        }
        .status-badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: bold;
            background-color: #d1e7dd;
            color: #0f5132;
            margin-top: 5px;
        }
        @media print {
            body {
                background: none;
                padding: 0;
                margin: 0;
                display: block;
            }
            .no-print {
                display: none !important;
            }
            .id-card-container {
                box-shadow: none;
                border: 1px solid #000;
                margin: 0;
                page-break-inside: avoid;
            }
            .id-header {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>

    <div class="no-print mb-4">
        <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print me-2"></i>Print ID Card</button>
        <button id="downloadPngBtn" class="btn btn-success"><i class="fas fa-image me-2"></i>Download as PNG</button>
        <button onclick="window.close()" class="btn btn-secondary ms-2">Close</button>
    </div>

    <div class="id-card-container">
        <div class="id-header" style="background: <?php echo htmlspecialchars($id_card_header_color); ?>;">
            <img src="../assets/images/logo/<?php echo htmlspecialchars($site_logo); ?>" alt="Logo" class="logo-img">
            <div class="fw-bold"><?php echo htmlspecialchars($header_title); ?></div>
        </div>

        <div class="photo-container">
            <?php if (!empty($voter['photo'])): ?>
                <img src="../assets/uploads/voters/<?php echo htmlspecialchars($voter['photo']); ?>" alt="Voter Photo">
            <?php else: ?>
                <div class="d-flex align-items-center justify-content-center h-100 bg-secondary text-white">
                    <i class="fas fa-user fa-3x"></i>
                </div>
            <?php endif; ?>
        </div>

        <div class="voter-details">
            <div class="voter-name"><?php echo htmlspecialchars($voter['full_name']); ?></div>
            <div class="voter-role" style="color: <?php echo htmlspecialchars($id_card_accent_color); ?>; font-weight: 600; text-transform: uppercase; font-size: 0.9rem; margin-bottom: 15px;">Registered Voter</div>
            
            <?php if($voter['status'] === 'verified'): ?>
                <div class="status-badge"><i class="fas fa-check-circle me-1"></i>Verified</div>
            <?php endif; ?>

            <div class="info-grid">
                <div class="row">
                    <div class="col-12">
                        <div class="info-label">Voter ID Number</div>
                        <div class="info-value" style="font-family: monospace; font-size: 1.1rem; letter-spacing: 1px;"><?php echo htmlspecialchars($voter['voter_id']); ?></div>
                    </div>
                    <?php if ($id_card_show_email): ?>
                    <div class="col-12">
                        <div class="info-label">Email Address</div>
                        <div class="info-value text-truncate"><?php echo htmlspecialchars($voter['email']); ?></div>
                    </div>
                    <?php endif; ?>
                    <div class="col-6">
                        <div class="info-label">Issued Date</div>
                        <div class="info-value"><?php echo date('M d, Y', strtotime($voter['created_at'])); ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="id-footer d-flex align-items-center justify-content-between">
            <div id="qrcode" class="qr-code"></div>
            <div class="text-end">
                <div class="small text-muted">Official Voter Identification</div>
                <div class="small text-muted"><?php echo $_SERVER['HTTP_HOST']; ?></div>
            </div>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/davidshimjs-qrcodejs@0.0.2/qrcode.min.js"></script>
    <script>
        const verificationUrl = '<?php echo "http" . (isset($_SERVER["HTTPS"]) ? "s" : "") . "://" . $_SERVER["HTTP_HOST"] . "/Online_voting_system/verify_voter.php?voter_id=" . urlencode($voter['voter_id']); ?>';
        new QRCode(document.getElementById("qrcode"), { text: verificationUrl, width: 60, height: 60 });

        document.getElementById('downloadPngBtn').addEventListener('click', function() {
            const cardElement = document.querySelector('.id-card-container');
            const voterName = '<?php echo addslashes($voter['full_name']); ?>';
            
            html2canvas(cardElement, {
                useCORS: true // Important for external images if any
            }).then(canvas => {
                const link = document.createElement('a');
                link.download = `voter_id_${voterName.replace(/\s+/g, '_')}.png`;
                link.href = canvas.toDataURL('image/png');
                link.click();
            });
        });
    </script>

</body>
</html>