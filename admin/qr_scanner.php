<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

// AJAX Handler for fetching voter details
if (isset($_POST['action']) && $_POST['action'] === 'fetch_voter') {
    // Ensure no previous output
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');
    
    if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
        exit;
    }

    $input = trim($_POST['qr_data'] ?? '');
    $voter_id = $input;

    // If input is a URL, try to extract the voter_id parameter
    if (filter_var($input, FILTER_VALIDATE_URL)) {
        $parsed_url = parse_url($input);
        if (isset($parsed_url['query'])) {
            parse_str($parsed_url['query'], $query_params);
            if (isset($query_params['voter_id'])) {
                $voter_id = $query_params['voter_id'];
            }
        }
    }
    
    try {
        $stmt = $pdo->prepare("SELECT id, full_name, email, voter_id, photo, status, created_at FROM users WHERE voter_id = ? AND role = 'voter'");
        $stmt->execute([$voter_id]);
        $voter = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($voter) {
            echo json_encode(['status' => 'success', 'data' => $voter]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Voter not found for ID: ' . htmlspecialchars($voter_id)]);
        }
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'Database error.']);
    }
    exit;
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="content-header">
    <h2>Verify Voter ID</h2>
    <p class="text-muted">Scan a voter's QR code or enter their ID manually to verify their status.</p>
</div>

<section class="content">
    <div class="row">
        <!-- Scanner Section -->
        <div class="col-lg-6 mb-4">
            <div class="card h-100">
                <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-qrcode me-2"></i>Scanner</h5>
                    <span class="badge bg-danger" id="cameraStatus">Camera Off</span>
                </div>
                <div class="card-body text-center">
                    <div id="reader" style="width: 100%; min-height: 300px; background: #f8f9fa; border-radius: 5px;"></div>
                    <div class="mt-3">
                        <button class="btn btn-primary" id="startScan"><i class="fas fa-camera me-2"></i>Start Camera</button>
                        <button class="btn btn-secondary" id="stopScan" disabled><i class="fas fa-stop me-2"></i>Stop</button>
                    </div>
                    <hr>
                    <form id="manualForm" class="d-flex gap-2">
                        <input type="text" id="manualInput" class="form-control" placeholder="Or enter Voter ID manually...">
                        <button type="submit" class="btn btn-outline-primary">Check</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Result Section -->
        <div class="col-lg-6 mb-4">
            <div class="card h-100">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-id-card me-2"></i>Voter Details</h5>
                </div>
                <div class="card-body d-flex flex-column justify-content-center align-items-center" id="resultContainer">
                    <div class="text-muted text-center p-5">
                        <i class="fas fa-search fa-4x mb-3"></i>
                        <p>Scan a code or enter an ID to see details here.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- HTML5-QRCode Library -->
<script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const html5QrCode = new Html5Qrcode("reader");
    const startBtn = document.getElementById('startScan');
    const stopBtn = document.getElementById('stopScan');
    const statusBadge = document.getElementById('cameraStatus');
    let isScanning = false;

    function onScanSuccess(decodedText, decodedResult) {
        // Stop scanning after successful read
        stopScanning();
        fetchVoterDetails(decodedText);
    }

    function onScanFailure(error) {
        // handle scan failure, usually better to ignore and keep scanning.
        // console.warn(`Code scan error = ${error}`);
    }

    function startScanning() {
        html5QrCode.start(
            { facingMode: "environment" }, 
            { fps: 10, qrbox: { width: 250, height: 250 } },
            onScanSuccess,
            onScanFailure
        ).then(() => {
            isScanning = true;
            startBtn.disabled = true;
            stopBtn.disabled = false;
            statusBadge.className = 'badge bg-success';
            statusBadge.textContent = 'Camera On';
        }).catch(err => {
            alert("Error starting camera: " + err);
        });
    }

    function stopScanning() {
        if (isScanning) {
            html5QrCode.stop().then(() => {
                isScanning = false;
                startBtn.disabled = false;
                stopBtn.disabled = true;
                statusBadge.className = 'badge bg-danger';
                statusBadge.textContent = 'Camera Off';
            }).catch(err => console.error(err));
        }
    }

    startBtn.addEventListener('click', startScanning);
    stopBtn.addEventListener('click', stopScanning);

    // Manual Input
    document.getElementById('manualForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const input = document.getElementById('manualInput').value.trim();
        if (input) fetchVoterDetails(input);
    });

    function fetchVoterDetails(qrData) {
        const container = document.getElementById('resultContainer');
        container.innerHTML = '<div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div>';

        const formData = new FormData();
        formData.append('action', 'fetch_voter');
        formData.append('qr_data', qrData);

        fetch('qr_scanner.php', { method: 'POST', body: formData })
        .then(response => response.json())
        .then(data => {
            if (data.status === 'success') {
                const v = data.data;
                const statusColor = v.status === 'verified' ? 'success' : (v.status === 'rejected' ? 'danger' : 'warning');
                const photoUrl = v.photo ? `../assets/uploads/voters/${v.photo}` : '../assets/images/default-user.png';
                
                container.innerHTML = `
                    <img src="${photoUrl}" class="rounded-circle mb-3 shadow" style="width: 150px; height: 150px; object-fit: cover;">
                    <h3 class="fw-bold">${v.full_name}</h3>
                    <p class="text-muted mb-2">${v.email}</p>
                    <div class="mb-3"><span class="badge bg-${statusColor} fs-6 px-3 py-2">${v.status.toUpperCase()}</span></div>
                    <div class="bg-light p-3 rounded w-100 text-start">
                        <div><strong>Voter ID:</strong> ${v.voter_id}</div>
                        <div><strong>Registered:</strong> ${new Date(v.created_at).toLocaleDateString()}</div>
                    </div>
                    <a href="manage_voters.php?search=${v.voter_id}" class="btn btn-outline-primary mt-3 w-100">View in Manager</a>
                `;
            } else {
                container.innerHTML = `<div class="alert alert-danger"><i class="fas fa-exclamation-circle me-2"></i>${data.message}</div>`;
            }
        })
        .catch(err => {
            container.innerHTML = `<div class="alert alert-danger">System error occurred.</div>`;
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>