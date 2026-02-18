<?php
// Load settings
$settings_file = __DIR__ . '/config/settings.json';
$maintenance_message = 'We are currently performing scheduled maintenance.';
$site_name = 'Online Voting System';

if (file_exists($settings_file)) {
    $settings = json_decode(file_get_contents($settings_file), true);
    $maintenance_message = $settings['maintenance_message'] ?? $maintenance_message;
    $site_name = $settings['site_name'] ?? $site_name;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Maintenance Mode | <?php echo htmlspecialchars($site_name); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: #f8f9fa;
            color: #333;
        }
        .maintenance-card {
            max-width: 600px;
            text-align: center;
            padding: 3rem;
            background: white;
            border-radius: 1rem;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
        }
        .icon-box {
            width: 80px;
            height: 80px;
            background-color: #fff3cd;
            color: #ffc107;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 2rem;
            font-size: 2.5rem;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="maintenance-card mx-auto">
            <div class="icon-box">
                <i class="fas fa-tools"></i>
            </div>
            <h1 class="fw-bold mb-3">Under Maintenance</h1>
            <p class="lead text-muted mb-4"><?php echo htmlspecialchars($maintenance_message); ?></p>
            <hr class="my-4">
            <p class="small text-muted">We apologize for the inconvenience and appreciate your patience.</p>
            <a href="login.php" class="btn btn-outline-primary mt-2"><i class="fas fa-lock me-2"></i>Admin Login</a>
        </div>
    </div>
</body>
</html>