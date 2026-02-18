<?php
require_once 'includes/session.php';
require_once 'config/db.php';

if (is_logged_in()) {
    header("Location: dashboard.php");
    exit;
}

// Initialize variables for form pre-filling
$full_name_val = '';
$email_val = '';
$voter_id_val = '';

// Check for re-application request via GET
if (isset($_GET['email'])) {
    $check_email = $_GET['email'];
    $stmt = $pdo->prepare("SELECT full_name, email, voter_id, status FROM users WHERE email = ?");
    $stmt->execute([$check_email]);
    $user_data = $stmt->fetch();
    
    if ($user_data && $user_data['status'] === 'rejected') {
        $full_name_val = $user_data['full_name'];
        $email_val = $user_data['email'];
        $voter_id_val = $user_data['voter_id'];
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $is_ajax = isset($_POST['ajax_request']);

    // CSRF Check
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        if ($is_ajax) { echo json_encode(['status' => 'error', 'message' => 'Security validation failed.']); exit; }
        set_message('danger', 'Security validation failed. Please try again.');
        header("Location: register.php");
        exit;
    }

    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $voter_id = strtoupper(trim($_POST['voter_id']));
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Preserve values on error
    $full_name_val = $full_name;
    $email_val = $email;
    $voter_id_val = $voter_id;

    // Basic Validation
    if (!preg_match('/^[A-Z0-9]+$/', $voter_id)) {
        if ($is_ajax) { echo json_encode(['status' => 'error', 'message' => 'Voter ID must contain only letters and numbers.']); exit; }
        set_message('danger', 'Voter ID must contain only letters and numbers.');
    } elseif ($password !== $confirm_password) {
        if ($is_ajax) { echo json_encode(['status' => 'error', 'message' => 'Passwords do not match.']); exit; }
        set_message('danger', 'Passwords do not match.');
    } else {
        try {
            // Check if email already exists
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $existing_user = $stmt->fetch();

            // Handle re-application for a rejected user
            if ($existing_user && $existing_user['status'] === 'rejected') {
                // User is re-applying. Check if the new voter_id is taken by someone else.
                if ($existing_user['voter_id'] !== $voter_id) {
                    $voter_id_check_stmt = $pdo->prepare("SELECT id FROM users WHERE voter_id = ?");
                    $voter_id_check_stmt->execute([$voter_id]);
                    if ($voter_id_check_stmt->fetch()) {
                        if ($is_ajax) { echo json_encode(['status' => 'error', 'message' => 'The new Voter ID you entered is already registered to another account.']); exit; }
                        set_message('danger', 'The new Voter ID you entered is already registered to another account.');
                        header("Location: register.php");
                        exit;
                    }
                }

                // Handle File Upload (Photo)
                $photo_path = $existing_user['photo']; // Keep old photo by default
                if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
                    $allowed = ['jpg', 'jpeg', 'png'];
                    $filename = $_FILES['photo']['name'];
                    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime = $finfo->file($_FILES['photo']['tmp_name']);
                    $allowed_mimes = ['image/jpeg', 'image/png', 'image/jpg'];

                    if (in_array($ext, $allowed) && in_array($mime, $allowed_mimes)) {
                        $new_filename = uniqid() . '.' . $ext;
                        $upload_dir = 'assets/uploads/voters/';
                        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
                        
                        if (move_uploaded_file($_FILES['photo']['tmp_name'], $upload_dir . $new_filename)) {
                            // Delete old photo if it exists
                            if ($photo_path && file_exists($upload_dir . $photo_path)) {
                                unlink($upload_dir . $photo_path);
                            }
                            $photo_path = $new_filename;
                            resize_profile_photo($upload_dir . $new_filename);
                        }
                    }
                }

                // Hash Password
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                // Capture previous data for comparison before updating
                $previous_data = json_encode([
                    'full_name' => $existing_user['full_name'],
                    'voter_id' => $existing_user['voter_id'],
                    'email' => $existing_user['email']
                ]);

                // Update User
                $sql = "UPDATE users SET full_name = ?, voter_id = ?, password = ?, photo = ?, status = 'pending', rejection_reason = NULL, previous_data = ? WHERE id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$full_name, $voter_id, $hashed_password, $photo_path, $previous_data, $existing_user['id']]);

                if ($is_ajax) {
                    set_message('success', 'Re-application successful! Please wait for admin verification.');
                    echo json_encode(['status' => 'success', 'redirect' => 'login.php']);
                    exit;
                }
                set_message('success', 'Re-application successful! Please wait for admin verification.');
                header("Location: login.php");
                exit;

            } elseif ($existing_user) { // User exists but is not 'rejected'
                if ($is_ajax) { echo json_encode(['status' => 'error', 'message' => 'Email is already registered.']); exit; }
                set_message('danger', 'Email is already registered.');
            } else {
                // Check if voter_id exists
                $stmt = $pdo->prepare("SELECT id FROM users WHERE voter_id = ?");
                $stmt->execute([$voter_id]);
                if ($stmt->rowCount() > 0) {
                    if ($is_ajax) { echo json_encode(['status' => 'error', 'message' => 'Voter ID number already registered.']); exit; }
                    set_message('danger', 'Voter ID number already registered.');
                } else {
                    // Handle File Upload (Photo) for new user
                    $photo_path = null;
                    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === 0) {
                        $allowed = ['jpg', 'jpeg', 'png'];
                        $filename = $_FILES['photo']['name'];
                        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                        
                        // MIME Type Validation (Security)
                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $mime = $finfo->file($_FILES['photo']['tmp_name']);
                        $allowed_mimes = ['image/jpeg', 'image/png', 'image/jpg'];

                        if (in_array($ext, $allowed) && in_array($mime, $allowed_mimes)) {
                            $new_filename = uniqid() . '.' . $ext;
                            $upload_dir = 'assets/uploads/voters/';
                            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
                            
                            if (move_uploaded_file($_FILES['photo']['tmp_name'], $upload_dir . $new_filename)) {
                                $photo_path = $new_filename;
                                resize_profile_photo($upload_dir . $new_filename);
                            }
                        }
                    } else {
                        if ($is_ajax) { echo json_encode(['status' => 'error', 'message' => 'Please upload a profile photo to complete registration.']); exit; }
                        set_message('danger', 'Please upload a profile photo to complete registration.');
                        header("Location: register.php");
                        exit;
                    }

                    // Hash Password
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                    // Insert User
                    $sql = "INSERT INTO users (full_name, email, voter_id, password, photo, role, status) VALUES (?, ?, ?, ?, ?, 'voter', 'pending')";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([$full_name, $email, $voter_id, $hashed_password, $photo_path]);

                    if ($is_ajax) {
                        set_message('success', 'Registration successful! Please wait for admin verification.');
                        echo json_encode(['status' => 'success', 'redirect' => 'login.php']);
                        exit;
                    }
                    set_message('success', 'Registration successful! Please wait for admin verification.');
                    header("Location: login.php");
                    exit;
                }
            }
        } catch (PDOException $e) {
            if ($is_ajax) { echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]); exit; }
            set_message('danger', 'Error: ' . $e->getMessage());
        }
    }
}

function resize_profile_photo($file_path) {
    if (!extension_loaded('gd')) return; // Prevent crash if GD library is missing

    list($width, $height, $type) = getimagesize($file_path);
    $new_width = 150;
    $new_height = 150;
    
    if ($type == IMAGETYPE_JPEG) $src = imagecreatefromjpeg($file_path);
    elseif ($type == IMAGETYPE_PNG) $src = imagecreatefrompng($file_path);
    else return;

    $dst = imagecreatetruecolor($new_width, $new_height);
    
    if ($type == IMAGETYPE_PNG) {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
    }
    
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
    
    if ($type == IMAGETYPE_JPEG) imagejpeg($dst, $file_path, 90);
    elseif ($type == IMAGETYPE_PNG) imagepng($dst, $file_path);
}

$hide_nav = true;
$hide_footer = true;
require 'includes/header.php';
?>

<div class="login-box animate-fade-up" style="max-width: 600px;">
    <div class="mb-3">
        <a href="index.php" class="text-decoration-none text-muted fw-bold"><i class="fas fa-arrow-left me-2"></i>Back to Home</a>
    </div>
    
    <div class="card">
        <div class="card-body p-4">
            <div class="text-center mb-4">
                <h3 class="fw-bold text-heading">Create Account</h3>
                <p class="text-muted">Join the secure voting platform</p>
            </div>

            <!-- Progress Bar -->
            <div class="position-relative mb-5">
                <div class="progress" style="height: 2px;">
                    <div class="progress-bar bg-primary" role="progressbar" style="width: 0%;" id="progressBar"></div>
                </div>
                <div class="d-flex justify-content-between position-absolute w-100" style="top: -14px;">
                    <div class="step-indicator active" data-step="1">1</div>
                    <div class="step-indicator" data-step="2">2</div>
                    <div class="step-indicator" data-step="3">3</div>
                </div>
            </div>

            <form action="" method="POST" enctype="multipart/form-data" id="registerForm">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                
                <!-- Step 1: Personal Info -->
                <div class="form-step" id="step1">
                    <h5 class="mb-3">Personal Information</h5>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Full Name</label>
                        <div class="input-group-icon">
                            <i class="fas fa-user input-icon"></i>
                            <input type="text" class="form-control" name="full_name" value="<?php echo htmlspecialchars($full_name_val); ?>" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Email Address</label>
                        <div class="input-group-icon">
                            <i class="fas fa-envelope input-icon"></i>
                            <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($email_val); ?>" required>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end mt-4">
                        <button type="button" class="btn btn-primary next-step">Next <i class="fas fa-arrow-right ms-2"></i></button>
                    </div>
                </div>

                <!-- Step 2: Credentials -->
                <div class="form-step d-none" id="step2">
                    <h5 class="mb-3">Security Credentials</h5>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Voter ID Number</label>
                        <div class="input-group-icon">
                            <i class="fas fa-id-card input-icon"></i>
                            <input type="text" class="form-control" name="voter_id" value="<?php echo htmlspecialchars($voter_id_val); ?>" required 
                                   oninput="this.value = this.value.toUpperCase().replace(/[^A-Z0-9]/g, '')"
                                   placeholder="e.g. ABC1234567" minlength="5" maxlength="20">
                        </div>
                        <div class="form-text small text-muted">Only letters and numbers allowed. Auto-capitalized.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Password</label>
                        <div class="input-group-icon">
                            <i class="fas fa-lock input-icon"></i>
                            <input type="password" class="form-control" name="password" id="password" required>
                        </div>
                        <div class="progress mt-2" style="height: 4px;">
                            <div id="password-strength-bar" class="progress-bar" role="progressbar" style="width: 0%"></div>
                        </div>
                        <small class="text-muted" id="password-strength-text"></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Confirm Password</label>
                        <div class="input-group-icon">
                            <i class="fas fa-lock input-icon"></i>
                            <input type="password" class="form-control" name="confirm_password" required>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between mt-4">
                        <button type="button" class="btn btn-light prev-step"><i class="fas fa-arrow-left me-2"></i> Back</button>
                        <button type="button" class="btn btn-primary next-step">Next <i class="fas fa-arrow-right ms-2"></i></button>
                    </div>
                </div>

                <!-- Step 3: Verification -->
                <div class="form-step d-none" id="step3">
                    <h5 class="mb-3">Identity Verification</h5>
                    <div class="mb-3 text-center">
                        <div class="p-4 border border-dashed rounded mb-3 bg-light position-relative" id="drop-zone">
                            <input type="file" class="position-absolute top-0 start-0 w-100 h-100 opacity-0" name="photo" id="photoInput" accept="image/*" required style="cursor: pointer; z-index: 10;">
                            <div id="preview-wrapper" class="d-none mb-3 position-relative" style="z-index: 20;">
                                <img id="photo-preview" src="#" alt="Preview" class="rounded shadow-sm" style="max-width: 150px; max-height: 150px; object-fit: cover;">
                                <div class="mt-2">
                                    <button type="button" id="removePhotoBtn" class="btn btn-outline-danger btn-sm"><i class="fas fa-trash me-1"></i>Remove Photo</button>
                                </div>
                            </div>
                            <div id="upload-placeholder" class="position-relative" style="z-index: 1;">
                                <i class="fas fa-cloud-upload-alt fa-3x text-muted mb-2"></i>
                                <p class="small text-muted mb-0">Drag & Drop or Click to Upload ID</p>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3 d-none" id="uploadProgressContainer">
                        <label class="small text-muted mb-1">Uploading...</label>
                        <div class="progress" style="height: 20px;"><div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%;" id="uploadProgressBar">0%</div></div>
                    </div>
                    <div class="form-check mb-4">
                        <input class="form-check-input" type="checkbox" required id="terms">
                        <label class="form-check-label small text-muted" for="terms">
                            I agree to the Terms and Conditions and certify that the information provided is correct.
                        </label>
                    </div>
                    <div class="d-flex justify-content-between mt-4">
                        <button type="button" class="btn btn-light prev-step"><i class="fas fa-arrow-left me-2"></i> Back</button>
                        <button type="submit" class="btn btn-success btn-lg shadow-accent"><i class="fas fa-user-check me-2"></i>Create Account</button>
                    </div>
                </div>

            </form>
        </div>
        <div class="card-footer text-center">
            <p class="mb-0 small">Already have an account? <a href="login.php" class="fw-bold text-primary">Login</a></p>
        </div>
    </div>
</div>

<style>
    .step-indicator { width: 30px; height: 30px; background: #e9ecef; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: bold; color: #6c757d; z-index: 1; transition: all 0.3s; }
    .step-indicator.active { background: var(--accent); color: #fff; box-shadow: 0 0 0 4px var(--accent-light); }
    .border-dashed { border-style: dashed !important; }
    .drag-over { background-color: #e2e6ea !important; border-color: var(--bs-primary) !important; }
</style>

<script>
    const steps = document.querySelectorAll('.form-step');
    const indicators = document.querySelectorAll('.step-indicator');
    const progressBar = document.getElementById('progressBar');
    let currentStep = 0;

    document.querySelectorAll('.next-step').forEach(btn => btn.addEventListener('click', () => {
        if(currentStep < steps.length - 1) { steps[currentStep].classList.add('d-none'); currentStep++; steps[currentStep].classList.remove('d-none'); updateProgress(); }
    }));

    document.querySelectorAll('.prev-step').forEach(btn => btn.addEventListener('click', () => {
        if(currentStep > 0) { steps[currentStep].classList.add('d-none'); currentStep--; steps[currentStep].classList.remove('d-none'); updateProgress(); }
    }));

    function updateProgress() { indicators.forEach((ind, idx) => { if(idx <= currentStep) ind.classList.add('active'); else ind.classList.remove('active'); }); progressBar.style.width = ((currentStep) / (steps.length - 1)) * 100 + '%'; }

    // Image Preview Logic
    const photoInput = document.getElementById('photoInput');
    const previewWrapper = document.getElementById('preview-wrapper');
    const uploadPlaceholder = document.getElementById('upload-placeholder');
    const removeBtn = document.getElementById('removePhotoBtn');
    const dropZone = document.getElementById('drop-zone');

    photoInput.addEventListener('change', function(e) {
        const file = e.target.files[0];
        if (file) {
            // Client-side Validation
            const validTypes = ['image/jpeg', 'image/png', 'image/jpg'];
            if (!validTypes.includes(file.type)) {
                alert('Invalid file type. Please upload a JPG or PNG image.');
                this.value = '';
                return;
            }
            if (file.size > 2 * 1024 * 1024) { // 2MB
                alert('File size exceeds 2MB limit.');
                this.value = '';
                return;
            }

            document.getElementById('photo-preview').src = URL.createObjectURL(file);
            previewWrapper.classList.remove('d-none');
            uploadPlaceholder.classList.add('d-none');
            // Hide input so remove button is clickable
            photoInput.classList.add('d-none');
        }
    });

    removeBtn.addEventListener('click', function() {
        photoInput.value = '';
        previewWrapper.classList.add('d-none');
        uploadPlaceholder.classList.remove('d-none');
        // Show input again
        photoInput.classList.remove('d-none');
    });

    // Drag and Drop Visual Feedback
    ['dragenter', 'dragover'].forEach(eventName => {
        dropZone.addEventListener(eventName, (e) => { e.preventDefault(); dropZone.classList.add('drag-over'); }, false);
    });
    ['dragleave', 'drop'].forEach(eventName => {
        dropZone.addEventListener(eventName, (e) => { e.preventDefault(); dropZone.classList.remove('drag-over'); }, false);
    });

    // Password Strength Meter
    const passwordInput = document.getElementById('password');
    const strengthBar = document.getElementById('password-strength-bar');
    const strengthText = document.getElementById('password-strength-text');

    passwordInput.addEventListener('input', function() {
        const val = this.value;
        let score = 0;
        if (val.length > 0) {
            if (val.length >= 8) score++;
            if (/[A-Z]/.test(val)) score++;
            if (/[0-9]/.test(val)) score++;
            if (/[^A-Za-z0-9]/.test(val)) score++;
        }

        let width = '0%';
        let color = 'bg-danger';
        let text = '';

        switch(score) {
            case 0: width = '0%'; text = ''; break;
            case 1: width = '25%'; color = 'bg-danger'; text = 'Weak'; break;
            case 2: width = '50%'; color = 'bg-warning'; text = 'Fair'; break;
            case 3: width = '75%'; color = 'bg-info'; text = 'Good'; break;
            case 4: width = '100%'; color = 'bg-success'; text = 'Strong'; break;
        }

        strengthBar.style.width = width;
        strengthBar.className = `progress-bar ${color}`;
        strengthText.innerText = text;
    });

    // AJAX Submission with Progress Bar
    document.getElementById('registerForm').addEventListener('submit', function(e) {
        e.preventDefault();
        
        const progressContainer = document.getElementById('uploadProgressContainer');
        const progressBar = document.getElementById('uploadProgressBar');
        const submitBtn = this.querySelector('button[type="submit"]');
        
        progressContainer.classList.remove('d-none');
        submitBtn.disabled = true;
        const originalBtnText = submitBtn.innerHTML;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';

        const formData = new FormData(this);
        formData.append('ajax_request', '1');

        const xhr = new XMLHttpRequest();
        xhr.open('POST', '', true);

        xhr.upload.onprogress = function(e) {
            if (e.lengthComputable) {
                const percent = Math.round((e.loaded / e.total) * 100);
                progressBar.style.width = percent + '%';
                progressBar.innerText = percent + '%';
            }
        };

        xhr.onload = function() {
            if (xhr.status === 200) {
                try {
                    const res = JSON.parse(xhr.responseText);
                    if (res.status === 'success') {
                        window.location.href = res.redirect;
                    } else {
                        alert(res.message);
                        progressContainer.classList.add('d-none');
                        progressBar.style.width = '0%';
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = originalBtnText;
                    }
                } catch (err) {
                    console.error(xhr.responseText);
                    alert('An unexpected error occurred.');
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalBtnText;
                }
            }
        };
        
        xhr.onerror = function() {
            alert('Network error occurred.');
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnText;
        };

        xhr.send(formData);
    });
</script>

<?php require 'includes/footer.php'; ?>