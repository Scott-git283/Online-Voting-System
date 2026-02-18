<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';

// Only superadmins can access system settings
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'superadmin') {
    set_message('danger', 'You do not have permission to access system settings.');
    header("Location: ../login.php");
    exit;
}

$settings_file = __DIR__ . '/../config/settings.json';
$current_settings = file_exists($settings_file) ? json_decode(file_get_contents($settings_file), true) ?? [] : [];

// Default values
$site_name = $current_settings['site_name'] ?? 'Online Voting System';
$site_logo = $current_settings['site_logo'] ?? 'logo1.png';
$maintenance_mode = $current_settings['maintenance_mode'] ?? false;
$maintenance_message = $current_settings['maintenance_message'] ?? 'Sorry for the inconvenience but we&rsquo;re performing some maintenance at the moment. We&rsquo;ll be back online shortly!';
$notification_banner_enabled = $current_settings['notification_banner_enabled'] ?? false;
$notification_banner_content = $current_settings['notification_banner_content'] ?? '';
$notification_banner_style = $current_settings['notification_banner_style'] ?? 'info';
$audit_log_retention_days = $current_settings['audit_log_retention_days'] ?? 0;
$calendar_token = $current_settings['calendar_token'] ?? null;
$two_factor_auth_enabled = $current_settings['two_factor_auth_enabled'] ?? true;
$hourly_report_enabled = $current_settings['hourly_report_enabled'] ?? false;
$id_card_header_color = $current_settings['id_card_header_color'] ?? '#0d6efd';
$id_card_accent_color = $current_settings['id_card_accent_color'] ?? '#0d6efd';
$id_card_show_email = $current_settings['id_card_show_email'] ?? true;

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? 'save_settings';

    if ($action === 'generate_token') {
        $calendar_token = bin2hex(random_bytes(16));
        log_action($pdo, 'GENERATE_CALENDAR_TOKEN', 'Generated a new calendar subscription token.');
    } else {
        $site_name = trim($_POST['site_name']);
        $maintenance_mode = isset($_POST['maintenance_mode']);
        $maintenance_message = trim($_POST['maintenance_message']);
        $notification_banner_enabled = isset($_POST['notification_banner_enabled']);
        $notification_banner_content = trim($_POST['notification_banner_content']);
        $notification_banner_style = $_POST['notification_banner_style'];
        $audit_log_retention_days = (int)($_POST['audit_log_retention_days'] ?? 0);
        $two_factor_auth_enabled = isset($_POST['two_factor_auth_enabled']);
        $hourly_report_enabled = isset($_POST['hourly_report_enabled']);
        $id_card_header_color = $_POST['id_card_header_color'] ?? '#0d6efd';
        $id_card_accent_color = $_POST['id_card_accent_color'] ?? '#0d6efd';
        $id_card_show_email = isset($_POST['id_card_show_email']);

        if (isset($_FILES['site_logo']) && $_FILES['site_logo']['error'] == 0) {
            $allowed = ['jpg', 'jpeg', 'png'];
            $filename = $_FILES['site_logo']['name'];
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            if (in_array($ext, $allowed)) {
                $upload_dir = '../assets/images/logo/';
                if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
                $new_filename = 'logo.' . $ext;
                if (move_uploaded_file($_FILES['site_logo']['tmp_name'], $upload_dir . $new_filename)) {
                    $site_logo = $new_filename;
                }
            }
        }
    }

    $new_settings = array_merge($current_settings, [
        'site_name' => $site_name,
        'site_logo' => $site_logo,
        'maintenance_mode' => $maintenance_mode,
        'maintenance_message' => $maintenance_message,
        'notification_banner_enabled' => $notification_banner_enabled,
        'notification_banner_content' => $notification_banner_content,
        'notification_banner_style' => $notification_banner_style,
        'audit_log_retention_days' => $audit_log_retention_days,
        'calendar_token' => $calendar_token,
        'two_factor_auth_enabled' => $two_factor_auth_enabled,
        'hourly_report_enabled' => $hourly_report_enabled,
        'id_card_header_color' => $id_card_header_color,
        'id_card_accent_color' => $id_card_accent_color,
        'id_card_show_email' => $id_card_show_email,
    ]);

    if (file_put_contents($settings_file, json_encode($new_settings, JSON_PRETTY_PRINT))) {
        set_message('success', 'Settings updated successfully.');
        if ($action !== 'generate_token') log_action($pdo, 'UPDATE_SETTINGS', 'System settings were updated.');
        header("Location: settings.php");
        exit;
    } else {
        set_message('danger', 'Failed to save settings file. Check permissions.');
    }
}

require_once __DIR__ . '/header.php';

$base_url = "http" . (isset($_SERVER['HTTPS']) ? "s" : "") . "://" . $_SERVER['HTTP_HOST'];
$subscription_url = $base_url . '/Online_voting_system/admin/export_ical.php?token=' . $calendar_token;
?>

<div class="content-header">
    <h2>System Settings</h2>
    <p class="text-muted">Manage global configuration for the voting system.</p>
</div>

<section class="content">
    <div class="card">
        <form action="settings.php" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <div class="card-header">
                <ul class="nav nav-tabs card-header-tabs" id="settings-tabs" role="tablist">
                    <li class="nav-item" role="presentation"><button class="nav-link active" id="general-tab" data-bs-toggle="tab" data-bs-target="#general-pane" type="button" role="tab"><i class="fas fa-cog me-2"></i>General</button></li>
                    <li class="nav-item" role="presentation"><button class="nav-link" id="maintenance-tab" data-bs-toggle="tab" data-bs-target="#maintenance-pane" type="button" role="tab"><i class="fas fa-tools me-2"></i>Maintenance</button></li>
                    <li class="nav-item" role="presentation"><button class="nav-link" id="security-tab" data-bs-toggle="tab" data-bs-target="#security-pane" type="button" role="tab"><i class="fas fa-shield-alt me-2"></i>Security</button></li>
                    <li class="nav-item" role="presentation"><button class="nav-link" id="data-tab" data-bs-toggle="tab" data-bs-target="#data-pane" type="button" role="tab"><i class="fas fa-database me-2"></i>Data & Integration</button></li>
                    <li class="nav-item" role="presentation"><button class="nav-link" id="idcard-tab" data-bs-toggle="tab" data-bs-target="#idcard-pane" type="button" role="tab"><i class="fas fa-id-card me-2"></i>ID Card</button></li>
                </ul>
            </div>
            <div class="card-body p-4">
                <div class="tab-content" id="settings-tab-content">
                    <!-- General Settings Pane -->
                    <div class="tab-pane fade show active" id="general-pane" role="tabpanel">
                        <h4 class="mb-4">General Configuration</h4>
                        <div class="mb-3"><label for="site_name" class="form-label"><i class="fas fa-globe me-2 text-muted"></i>Site Name</label><input type="text" class="form-control" id="site_name" name="site_name" value="<?php echo htmlspecialchars($site_name); ?>" required></div>
                        <div class="mb-3">
                            <label for="site_logo" class="form-label"><i class="fas fa-image me-2 text-muted"></i>Site Logo</label><input type="file" class="form-control" id="site_logo" name="site_logo" accept="image/png, image/jpeg">
                            <div class="form-text">Current logo:</div><img src="../assets/images/logo/<?php echo htmlspecialchars($site_logo); ?>" alt="Current Logo" class="mt-2 bg-dark p-2 rounded" style="max-height: 40px;">
                        </div>
                    </div>

                    <!-- Maintenance & Notifications Pane -->
                    <div class="tab-pane fade" id="maintenance-pane" role="tabpanel">
                        <h4 class="mb-4">Maintenance & Notifications</h4>
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" id="maintenance_mode" name="maintenance_mode" <?php if ($maintenance_mode) echo 'checked'; ?>><label class="form-check-label" for="maintenance_mode"><i class="fas fa-power-off me-2 text-muted"></i>Enable Maintenance Mode</label>
                            <div class="form-text">When enabled, only admins can access the site.</div>
                        </div>
                        <div class="mb-3"><label for="maintenance_message" class="form-label"><i class="fas fa-comment-alt me-2 text-muted"></i>Maintenance Message</label><textarea class="form-control" id="maintenance_message" name="maintenance_message" rows="3"><?php echo htmlspecialchars($maintenance_message); ?></textarea></div>
                        <hr class="my-4">
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" id="notification_banner_enabled" name="notification_banner_enabled" <?php if ($notification_banner_enabled) echo 'checked'; ?>><label class="form-check-label" for="notification_banner_enabled"><i class="fas fa-bullhorn me-2 text-muted"></i>Enable Notification Banner</label>
                            <div class="form-text">Displays a site-wide banner at the top of all pages.</div>
                        </div>
                        <div class="row">
                            <div class="col-md-9 mb-3"><label for="notification_banner_content" class="form-label"><i class="fas fa-align-left me-2 text-muted"></i>Banner Content</label><input type="text" class="form-control" id="notification_banner_content" name="notification_banner_content" value="<?php echo htmlspecialchars($notification_banner_content); ?>"></div>
                            <div class="col-md-3 mb-3">
                                <label for="notification_banner_style" class="form-label"><i class="fas fa-palette me-2 text-muted"></i>Banner Style</label>
                                <select class="form-select" id="notification_banner_style" name="notification_banner_style">
                                    <option value="info" <?php if ($notification_banner_style == 'info') echo 'selected'; ?>>Info</option>
                                    <option value="success" <?php if ($notification_banner_style == 'success') echo 'selected'; ?>>Success</option>
                                    <option value="warning" <?php if ($notification_banner_style == 'warning') echo 'selected'; ?>>Warning</option>
                                    <option value="danger" <?php if ($notification_banner_style == 'danger') echo 'selected'; ?>>Danger</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Security Settings Pane -->
                    <div class="tab-pane fade" id="security-pane" role="tabpanel">
                        <h4 class="mb-4">Security Settings</h4>
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" id="two_factor_auth_enabled" name="two_factor_auth_enabled" <?php if ($two_factor_auth_enabled) echo 'checked'; ?>><label class="form-check-label" for="two_factor_auth_enabled"><i class="fas fa-shield-alt me-2 text-muted"></i>Enable Two-Factor Authentication (2FA)</label>
                            <div class="form-text">When enabled, 2FA is mandatory for all users.</div>
                        </div>
                        <hr class="my-4">
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" id="hourly_report_enabled" name="hourly_report_enabled" <?php if ($hourly_report_enabled) echo 'checked'; ?>><label class="form-check-label" for="hourly_report_enabled"><i class="fas fa-envelope-open-text me-2 text-muted"></i>Enable Hourly Email Reports</label>
                            <div class="form-text">When enabled, an email summary of active elections will be sent to all admins every hour if there is new activity.</div>
                        </div>
                    </div>

                    <!-- Data & Integration Pane -->
                    <div class="tab-pane fade" id="data-pane" role="tabpanel">
                        <h4 class="mb-4">Data & Integration</h4>
                        <div class="mb-4">
                            <h5><i class="fas fa-history me-2 text-muted"></i>Data Retention</h5>
                            <div class="mb-3">
                                <label for="audit_log_retention_days" class="form-label">Audit Log Retention Period</label>
                                <select class="form-select" id="audit_log_retention_days" name="audit_log_retention_days">
                                    <option value="0" <?php if ($audit_log_retention_days == 0) echo 'selected'; ?>>Keep Forever</option>
                                    <option value="365" <?php if ($audit_log_retention_days == 365) echo 'selected'; ?>>1 Year</option>
                                    <option value="180" <?php if ($audit_log_retention_days == 180) echo 'selected'; ?>>180 Days</option>
                                    <option value="90" <?php if ($audit_log_retention_days == 90) echo 'selected'; ?>>90 Days</option>
                                    <option value="30" <?php if ($audit_log_retention_days == 30) echo 'selected'; ?>>30 Days</option>
                                </select>
                                <div class="form-text">Automatically delete audit logs older than this period.</div>
                            </div>
                        </div>
                        <hr class="my-4">
                        <div class="mb-3">
                            <h5><i class="fas fa-calendar-alt me-2 text-muted"></i>Calendar Integration</h5>
                            <label for="subscription_url" class="form-label">Calendar Subscription URL</label>
                            <?php if ($calendar_token): ?>
                                <div class="input-group">
                                    <input type="text" class="form-control" id="subscription_url" value="<?php echo htmlspecialchars($subscription_url); ?>" readonly>
                                    <button class="btn btn-outline-secondary" type="button" id="copyUrlBtn" title="Copy to Clipboard"><i class="fas fa-copy"></i></button>
                                </div>
                                <div class="form-text">Add this URL to your calendar application to subscribe to election updates.</div>
                            <?php else: ?>
                                <div class="alert alert-warning">A subscription token has not been generated yet.</div>
                            <?php endif; ?>
                        </div>
                        <button type="submit" name="action" value="generate_token" class="btn btn-info"><i class="fas fa-sync-alt me-2"></i>Generate New Token</button>
                    </div>

                    <!-- ID Card Design Pane -->
                    <div class="tab-pane fade" id="idcard-pane" role="tabpanel">
                        <div class="row">
                            <!-- Settings Column -->
                            <div class="col-lg-7">
                                <h4 class="mb-4">Voter ID Card Design</h4>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="id_card_header_color" class="form-label">Header Background Color</label>
                                        <input type="color" class="form-control form-control-color" id="id_card_header_color" name="id_card_header_color" value="<?php echo htmlspecialchars($id_card_header_color); ?>" title="Choose your color">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="id_card_accent_color" class="form-label">Accent Text Color</label>
                                        <input type="color" class="form-control form-control-color" id="id_card_accent_color" name="id_card_accent_color" value="<?php echo htmlspecialchars($id_card_accent_color); ?>" title="Choose your color">
                                    </div>
                                </div>
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" id="id_card_show_email" name="id_card_show_email" <?php if ($id_card_show_email) echo 'checked'; ?>>
                                    <label class="form-check-label" for="id_card_show_email">Show Email Address on Card</label>
                                </div>
                                <div class="alert alert-info"><i class="fas fa-info-circle me-2"></i> These settings affect both the single ID card view and the bulk print page.</div>
                            </div>
                            <!-- Preview Column -->
                            <div class="col-lg-5 d-flex justify-content-center align-items-center pt-4 pt-lg-0">
                                <div class="id-card-container-preview">
                                    <div id="preview-header" class="id-header-preview" style="background: <?php echo htmlspecialchars($id_card_header_color); ?>;">
                                        <img src="../assets/images/logo/<?php echo htmlspecialchars($site_logo); ?>" alt="Logo" class="logo-img-preview">
                                        <div class="fw-bold"><?php echo htmlspecialchars($site_name); ?></div>
                                    </div>
                                    <div class="photo-container-preview"><div class="d-flex align-items-center justify-content-center h-100 bg-secondary text-white"><i class="fas fa-user fa-3x"></i></div></div>
                                    <div class="voter-details-preview">
                                        <div class="voter-name-preview">John Doe</div>
                                        <div id="preview-accent-text" class="voter-role-preview" style="color: <?php echo htmlspecialchars($id_card_accent_color); ?>;">Registered Voter</div>
                                        <div class="status-badge-preview"><i class="fas fa-check-circle me-1"></i>Verified</div>
                                        <div class="info-grid-preview">
                                            <div class="info-label-preview">Voter ID Number</div>
                                            <div class="info-value-preview" style="font-family: monospace; font-size: 1.1rem;">VOTER12345</div>
                                            <div class="<?php if (!$id_card_show_email) echo 'd-none'; ?>" id="preview-email-field">
                                                <div class="info-label-preview mt-2">Email Address</div>
                                                <div class="info-value-preview text-truncate">johndoe@example.com</div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="id-footer-preview d-flex align-items-center justify-content-between">
                                        <div class="qr-code-preview bg-light d-flex align-items-center justify-content-center text-muted"><i class="fas fa-qrcode fa-2x"></i></div>
                                        <div class="text-end small text-muted">Official ID</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-footer text-end"><button type="submit" name="action" value="save_settings" class="btn btn-primary"><i class="fas fa-save me-2"></i>Save All Settings</button></div>
        </form>
    </div>
</section>

<style>
.id-card-container-preview { width: 350px; height: 520px; background: #fff; border-radius: 10px; box-shadow: 0 4px 8px rgba(0,0,0,0.2); overflow: hidden; position: relative; border: 1px solid #ddd; transform: scale(0.9); transform-origin: top center; }
.id-header-preview { color: white; padding: 20px; text-align: center; height: 120px; }
.logo-img-preview { width: 40px; height: 40px; object-fit: contain; background: white; border-radius: 50%; padding: 2px; margin-bottom: 5px; }
.photo-container-preview { width: 120px; height: 120px; margin: -60px auto 15px; border-radius: 50%; border: 5px solid #fff; overflow: hidden; background: #f8f9fa; box-shadow: 0 2px 4px rgba(0,0,0,0.1); position: relative; z-index: 2; }
.voter-details-preview { text-align: center; padding: 0 20px; }
.voter-name-preview { font-size: 1.4rem; font-weight: bold; color: #333; margin-bottom: 5px; }
.voter-role-preview { font-weight: 600; text-transform: uppercase; font-size: 0.9rem; margin-bottom: 15px; }
.info-grid-preview { text-align: left; margin-top: 20px; font-size: 0.9rem; }
.info-label-preview { color: #6c757d; font-size: 0.8rem; margin-bottom: 2px; }
.info-value-preview { font-weight: 600; color: #212529; margin-bottom: 12px; }
.id-footer-preview { position: absolute; bottom: 0; width: 100%; background-color: #f8f9fa; border-top: 1px solid #eee; padding: 8px; }
.qr-code-preview { width: 64px; height: 64px; padding: 2px; background: white; }
.status-badge-preview { display: inline-block; padding: 2px 8px; border-radius: 12px; font-size: 0.75rem; font-weight: bold; background-color: #d1e7dd; color: #0f5132; margin-top: 5px; }
[data-theme="dark"] .id-card-container-preview { background: #2d2d2d; border-color: #444; }
[data-theme="dark"] .voter-name-preview, [data-theme="dark"] .info-value-preview { color: #f8f9fa; }
[data-theme="dark"] .info-label-preview, [data-theme="dark"] .id-footer-preview .text-muted { color: #adb5bd !important; }
[data-theme="dark"] .id-footer-preview { background-color: #1e1e1e; border-top-color: #333; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const copyBtn = document.getElementById('copyUrlBtn');
    if (copyBtn) {
        copyBtn.addEventListener('click', function() {
            const urlInput = document.getElementById('subscription_url');
            urlInput.select();
            navigator.clipboard.writeText(urlInput.value).then(() => {
                const originalIcon = copyBtn.innerHTML;
                copyBtn.innerHTML = '<i class="fas fa-check text-success"></i>';
                setTimeout(() => { copyBtn.innerHTML = originalIcon; }, 2000);
            });
        });
    }

    // ID Card Preview Logic
    const headerColorInput = document.getElementById('id_card_header_color');
    const accentColorInput = document.getElementById('id_card_accent_color');
    const showEmailCheckbox = document.getElementById('id_card_show_email');

    const previewHeader = document.getElementById('preview-header');
    const previewAccentText = document.getElementById('preview-accent-text');
    const previewEmailField = document.getElementById('preview-email-field');

    if (headerColorInput) {
        headerColorInput.addEventListener('input', function() {
            previewHeader.style.background = this.value;
        });
    }
    if (accentColorInput) {
        accentColorInput.addEventListener('input', function() {
            previewAccentText.style.color = this.value;
        });
    }
    if (showEmailCheckbox) {
        showEmailCheckbox.addEventListener('change', function() {
            if (this.checked) previewEmailField.classList.remove('d-none');
            else previewEmailField.classList.add('d-none');
        });
    }
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>