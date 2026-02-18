<?php
require_once __DIR__ . '/../includes/session.php'; // Must be first
require_once __DIR__ . '/../config/db.php'; // Then DB
require_once __DIR__ . '/includes/functions.php'; // Then functions

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Handle adding/removing voters
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $election_id_post = filter_input(INPUT_POST, 'election_id', FILTER_VALIDATE_INT);
    if ($election_id_post && verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $action = $_POST['action'];
        if ($action === 'add_voters' && !empty($_POST['voters_to_add'])) {
            $voters_to_add = $_POST['voters_to_add'];
            $sql = "INSERT IGNORE INTO election_voters (election_id, user_id) VALUES (?, ?)";
            $stmt = $pdo->prepare($sql);
            foreach ($voters_to_add as $voter_id) {
                $stmt->execute([$election_id_post, (int)$voter_id]);
            }
            set_message('success', 'Voters added to the election.');
        } elseif ($action === 'import_voters') {
            $voter_ids_from_csv = [];

            // 1. Try JSON data from client-side parser (Excel/CSV)
            if (!empty($_POST['voter_data_json'])) {
                $voter_ids_from_csv = json_decode($_POST['voter_data_json'], true);
            } 
            // 2. Fallback to server-side CSV parsing
            elseif (isset($_FILES['voter_file']) && $_FILES['voter_file']['error'] == 0) {
                $file = $_FILES['voter_file']['tmp_name'];
                $ext = strtolower(pathinfo($_FILES['voter_file']['name'], PATHINFO_EXTENSION));
                
                if ($ext === 'csv') {
                    $handle = fopen($file, "r");
                    // Skip header row
                    fgetcsv($handle);
                    while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                        if (isset($data[0]) && !empty(trim($data[0]))) {
                            $voter_ids_from_csv[] = trim($data[0]);
                        }
                    }
                    fclose($handle);
                }
            }

            $total_in_csv = count($voter_ids_from_csv);
            $found_users_count = 0;
            $newly_added_count = 0;

            if (!empty($voter_ids_from_csv)) {
                // Find user IDs corresponding to the voter IDs
                $placeholders = implode(',', array_fill(0, count($voter_ids_from_csv), '?'));
                $user_stmt = $pdo->prepare("SELECT id FROM users WHERE voter_id IN ($placeholders) AND role = 'voter' AND status = 'verified'");
                $user_stmt->execute($voter_ids_from_csv);
                $user_ids = $user_stmt->fetchAll(PDO::FETCH_COLUMN);
                $found_users_count = count($user_ids);

                if (!empty($user_ids)) {
                    $sql = "INSERT IGNORE INTO election_voters (election_id, user_id) VALUES (?, ?)";
                    $stmt = $pdo->prepare($sql);
                    foreach ($user_ids as $user_id) {
                        $stmt->execute([$election_id_post, $user_id]);
                        if ($stmt->rowCount() > 0) {
                            $newly_added_count++;
                        }
                    }
                }
            }
            $skipped_count = $found_users_count - $newly_added_count;
            $not_found_count = $total_in_csv - $found_users_count;

            $summary_message = "Import Summary: <br>"
                             . " - Total Voter IDs in file: <strong>$total_in_csv</strong> <br>"
                             . " - Verified voters found: <strong>$found_users_count</strong> <br>"
                             . " - New voters added to election: <strong>$newly_added_count</strong> <br>"
                             . " - Voters already registered (skipped): <strong>$skipped_count</strong> <br>"
                             . " - Voter IDs not found or not verified: <strong>$not_found_count</strong>";
            
            set_message('success', $summary_message);
        } elseif ($action === 'remove_voter' && !empty($_POST['user_id'])) {
            $user_id_to_remove = (int)$_POST['user_id'];
            $sql = "DELETE FROM election_voters WHERE election_id = ? AND user_id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$election_id_post, $user_id_to_remove]);
            set_message('warning', 'Voter removed from the election.');
        }
    }
    header("Location: view_election.php?id=" . $election_id_post);
    exit;
}

// 1. Get ID and fetch election data
$election_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$election_id) {
    set_message('danger', 'Invalid Election ID.');
    header('Location: dashboard.php');
    exit;
}

try {
    // Fetch election details
    $stmt = $pdo->prepare("SELECT * FROM elections WHERE id = ?");
    $stmt->execute([$election_id]);
    $election = $stmt->fetch();

    if (!$election) {
        set_message('danger', 'Election not found.');
        header('Location: dashboard.php');
        exit;
    }

    // Fetch candidates for this election
    $stmt = $pdo->prepare("
        SELECT c.*, COUNT(v.id) as vote_count
        FROM candidates c
        LEFT JOIN votes v ON c.id = v.candidate_id
        WHERE c.election_id = ?
        GROUP BY c.id
        ORDER BY c.display_order ASC
    ");
    $stmt->execute([$election_id]);
    $candidates = $stmt->fetchAll();

    // Voters registered for this election (fetch email for export)
    $registered_voters_stmt = $pdo->prepare("SELECT u.id, u.full_name, u.voter_id, u.email FROM users u JOIN election_voters ev ON u.id = ev.user_id WHERE ev.election_id = ? ORDER BY u.full_name");
    $registered_voters_stmt->execute([$election_id]);
    $registered_voters = $registered_voters_stmt->fetchAll();

    // Handle search for available voters
    $search_voter = $_GET['search_voter'] ?? '';
    $available_voters_sql = "SELECT id, full_name, voter_id FROM users WHERE role = 'voter' AND status = 'verified' AND id NOT IN (SELECT user_id FROM election_voters WHERE election_id = ?)";
    $available_voters_params = [$election_id];

    if (!empty($search_voter)) {
        $available_voters_sql .= " AND (full_name LIKE ? OR voter_id LIKE ?)";
        $available_voters_params[] = '%' . $search_voter . '%';
        $available_voters_params[] = '%' . $search_voter . '%';
    }
    $available_voters_sql .= " ORDER BY full_name";

    // Voters available to be added (verified voters not already in this election)
    $available_voters_stmt = $pdo->prepare($available_voters_sql);
    $available_voters_stmt->execute($available_voters_params);
    $available_voters = $available_voters_stmt->fetchAll();


} catch (PDOException $e) {
    set_message('danger', 'Database error: ' . $e->getMessage());
    header('Location: dashboard.php');
    exit;
}
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

<div class="content-header animate-fade-in-up">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2><?php echo htmlspecialchars($election['title']); ?></h2>
            <p class="text-muted mb-0">Manage candidates and settings for this election.</p>
        </div>
        <a href="reports.php" class="btn btn-light"><i class="fas fa-arrow-left me-2"></i>Back to Elections</a>
    </div>

    <div class="row">
        <div class="col-md-4"><div class="stat-card"><i class="fas fa-info-circle me-3 text-secondary"></i><strong>Status:</strong> 
            <span class="badge bg-<?php $status_colors = ['active' => 'success', 'closed' => 'danger', 'upcoming' => 'warning', 'draft' => 'secondary']; echo $status_colors[$election['status']] ?? 'secondary'; ?>">
                <?php echo ucfirst($election['status']); ?>
            </span>
        </div></div>
        <div class="col-md-4"><div class="stat-card"><i class="fas fa-play-circle me-3 text-success"></i><strong>Starts:</strong> <?php echo date('M d, Y h:i A', strtotime($election['start_time'])); ?></div></div>
        <div class="col-md-4"><div class="stat-card"><i class="fas fa-stop-circle me-3 text-danger"></i><strong>Ends:</strong> <?php echo date('M d, Y h:i A', strtotime($election['end_time'])); ?></div></div>
    </div>
</div>

<section class="content animate-fade-in-up delay-100">
    <div class="row g-4">
        <!-- Candidate Management -->
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h4 class="card-title">Candidates</h4>
                        <a href="add_candidate.php?election_id=<?php echo $election_id; ?>" class="btn btn-primary"><i class="fas fa-plus me-2"></i>Add Candidate</a>
                    </div>
                    <div class="table-responsive">
                        <table>
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 50px;">Photo</th>
                                    <th>Name</th>
                                    <th>Position</th>
                                    <th>Party</th>
                                    <th class="text-center">Order</th>
                                    <th class="text-end">Vote Count</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($candidates)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center">No candidates added yet.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($candidates as $index => $candidate): ?>
                                        <tr>
                                            <td>
                                                <img src="../assets/uploads/candidates/<?php echo htmlspecialchars($candidate['photo'] ?? 'default.png'); ?>" alt="<?php echo htmlspecialchars($candidate['name']); ?>" style="width: 40px; height: 40px; border-radius: 50%; object-fit: cover;">
                                            </td>
                                            <td><?php echo htmlspecialchars($candidate['name']); ?></td>
                                            <td><?php echo htmlspecialchars($candidate['position'] ?? 'N/A'); ?></td>
                                            <td><?php echo htmlspecialchars($candidate['party'] ?? 'N/A'); ?></td>
                                            <td class="text-center">
                                                <div class="btn-group">
                                                    <?php if ($index > 0): ?>
                                                        <a href="reorder_candidate.php?id=<?php echo $candidate['id']; ?>&dir=up" class="btn btn-sm btn-outline-secondary" title="Move Up"><i class="fas fa-arrow-up"></i></a>
                                                    <?php endif; ?>
                                                    <?php if ($index < count($candidates) - 1): ?>
                                                        <a href="reorder_candidate.php?id=<?php echo $candidate['id']; ?>&dir=down" class="btn btn-sm btn-outline-secondary" title="Move Down"><i class="fas fa-arrow-down"></i></a>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="text-end fw-bold"><?php echo $candidate['vote_count']; ?></td>
                                            <td class="text-end">
                                                <a href="edit_candidate.php?id=<?php echo $candidate['id']; ?>" class="btn btn-sm btn-outline-info" title="Edit"><i class="fas fa-edit"></i></a>
                                                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteCandidateModal" data-candidate-id="<?php echo $candidate['id']; ?>" data-candidate-name="<?php echo htmlspecialchars($candidate['name']); ?>" title="Delete">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Voter Management -->
    <div class="row mt-4 animate-fade-in-up delay-200">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <h4 class="card-title">Manage Registered Voters</h4>
                    <div class="row">
                        <!-- Add Voters Form -->
                        <div class="col-md-5 border-end">
                            <h5 class="mb-3">Add Voters to Election</h5>
                            
                            <form action="view_election.php" method="GET" class="mb-3">
                                <input type="hidden" name="id" value="<?php echo $election_id; ?>">
                                <div class="input-group">
                                    <input type="text" name="search_voter" class="form-control" placeholder="Search available voters..." value="<?php echo htmlspecialchars($search_voter); ?>">
                                    <button class="btn btn-outline-secondary" type="submit"><i class="fas fa-search"></i></button>
                                    <?php if ($search_voter): ?>
                                        <a href="view_election.php?id=<?php echo $election_id; ?>" class="btn btn-outline-secondary" title="Clear Search"><i class="fas fa-times"></i></a>
                                    <?php endif; ?>
                                </div>
                            </form>

                            <form action="view_election.php?id=<?php echo $election_id; ?>" method="POST" id="addVotersForm">
                                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                <input type="hidden" name="election_id" value="<?php echo $election_id; ?>">
                                <input type="hidden" name="action" value="add_voters">
                                <div class="mb-3">
                                    <select name="voters_to_add[]" id="voters_to_add" class="form-control" multiple required size="10">
                                        <?php if (empty($available_voters)): ?>
                                            <option disabled>No available voters found.</option>
                                        <?php else: ?>
                                            <?php foreach ($available_voters as $voter): ?>
                                                <option value="<?php echo $voter['id']; ?>"><?php echo htmlspecialchars($voter['full_name']) . ' (' . htmlspecialchars($voter['voter_id']) . ')'; ?></option>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </select>
                                    <div class="form-text">Hold Ctrl/Cmd to select multiple voters.</div>
                                </div>
                                <button type="submit" class="btn btn-success"><i class="fas fa-user-plus me-2"></i>Add Selected Voters</button>
                            </form>
                        </div>
                        <!-- Registered Voters List -->
                        <div class="col-md-7">
                            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                                <h5 class="mb-0">Currently Registered Voters (<?php echo count($registered_voters); ?>)</h5>
                                <div>
                                    <button type="submit" form="bulkPrintForm" class="btn btn-sm btn-outline-dark"><i class="fas fa-print me-1"></i> Print Selected</button>
                                    <?php if ($election['status'] === 'active'): ?>
                                        <a href="send_reminders.php?id=<?php echo $election_id; ?>" class="btn btn-sm btn-outline-warning" onclick="return confirm('Are you sure you want to send email reminders to all registered voters who have not yet voted?');"><i class="fas fa-bell me-1"></i> Send Reminders</a>
                                    <?php endif; ?>
                                    <a href="export_election_voters.php?id=<?php echo $election_id; ?>" class="btn btn-sm btn-outline-success"><i class="fas fa-file-csv me-1"></i> Export List</a>
                                </div>
                            </div>
                            <form action="bulk_print_ids.php" method="POST" target="_blank" id="bulkPrintForm">
                                <input type="hidden" name="election_id" value="<?php echo $election_id; ?>">
                                <div class="list-group" style="max-height: 335px; overflow-y: auto;">
                                    <?php if (empty($registered_voters)): ?>
                                        <div class="list-group-item text-muted">No voters have been added to this election yet.</div>
                                    <?php else: ?>
                                        <?php foreach ($registered_voters as $voter): ?>
                                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                                <div>
                                                    <input type="checkbox" class="form-check-input me-2" name="user_ids[]" value="<?php echo $voter['id']; ?>">
                                                    <strong><?php echo htmlspecialchars($voter['full_name']); ?></strong>
                                                    <small class="text-muted d-block"><?php echo htmlspecialchars($voter['voter_id']); ?></small>
                                                </div>
                                                <div>
                                                    <a href="voter_id_card.php?id=<?php echo $voter['id']; ?>&election_id=<?php echo $election_id; ?>" target="_blank" class="btn btn-sm btn-outline-secondary" title="Print ID Card"><i class="fas fa-id-card"></i></a>
                                                    <button type="submit" name="action" value="remove_voter" form="removeVoterForm_<?php echo $voter['id']; ?>" class="btn btn-sm btn-outline-danger" title="Remove Voter"><i class="fas fa-user-minus"></i></button>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </form>
                            <!-- Hidden forms for single voter removal -->
                            <?php foreach ($registered_voters as $voter): ?>
                                <form action="view_election.php?id=<?php echo $election_id; ?>" method="POST" id="removeVoterForm_<?php echo $voter['id']; ?>" class="d-none" onsubmit="return confirm('Are you sure you want to remove this voter from the election?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                    <input type="hidden" name="election_id" value="<?php echo $election_id; ?>">
                                    <input type="hidden" name="user_id" value="<?php echo $voter['id']; ?>">
                                </form>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- CSV Import Section -->
    <div class="row mt-4 animate-fade-in-up delay-300">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <h4 class="card-title">Import Voters (CSV or Excel)</h4>
                    <form action="view_election.php?id=<?php echo $election_id; ?>" method="POST" enctype="multipart/form-data" id="importForm">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        <input type="hidden" name="election_id" value="<?php echo $election_id; ?>">
                        <input type="hidden" name="action" value="import_voters">
                        <input type="hidden" name="voter_data_json" id="voter_data_json">
                        <div class="mb-3">
                            <label for="voter_file" class="form-label">Upload File</label>
                            <input type="file" class="form-control" name="voter_file" id="voter_file" accept=".csv, .xlsx, .xls" required>
                            <div class="form-text">
                                Supported formats: <strong>.csv, .xlsx, .xls</strong>. The file must have a header row, and the first column must contain the <strong>Voter ID</strong>.
                                <a href="download_voter_template.php" class="ms-2"><i class="fas fa-file-download me-1"></i>Download CSV Template</a>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-info"><i class="fas fa-file-import me-2"></i>Import and Add Voters</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Clone Section -->
    <div class="mt-4 animate-fade-in-up delay-400">
        <div class="card border-info">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="card-title text-info">Clone this Election</h5>
                        <p class="card-text text-muted mb-0">Create a new election based on this one, including its candidates. You will be asked to set a new schedule.</p>
                    </div>
                    <a href="clone_election.php?id=<?php echo $election_id; ?>" class="btn btn-info"><i class="fas fa-clone me-2"></i>Clone Election</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Danger Zone -->
    <div class="mt-5 animate-fade-in-up delay-400">
        <h4 class="text-danger">Danger Zone</h4>
        <div class="card border-danger">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h5 class="card-title text-danger">Archive this Election</h5>
                        <p class="card-text text-muted mb-0">Archiving an election will hide it from the main dashboard and results pages. It can be restored or permanently deleted from the archives page.</p>
                    </div>
                    <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#archiveElectionModal">
                        <i class="fas fa-archive me-2"></i>Archive Election
                    </button>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Archive Election Confirmation Modal -->
<div class="modal fade" id="archiveElectionModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirm Archival</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to archive the election: <strong><?php echo htmlspecialchars($election['title']); ?></strong>?</p>
                <p class="text-warning small">This will remove it from active lists but will not delete its data.</p>
            </div>
            <div class="modal-footer">
                <form action="archive_election.php" method="POST">
                    <input type="hidden" name="id" value="<?php echo $election_id; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning">Yes, Archive Election</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Delete Candidate Confirmation Modal -->
<div class="modal fade" id="deleteCandidateModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirm Candidate Deletion</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete the candidate: <strong id="candidateNameToDelete"></strong>?</p>
                <p class="text-danger small">This will also remove any votes cast for this candidate.</p>
            </div>
            <div class="modal-footer">
                <form id="deleteCandidateForm" action="delete_candidate.php" method="POST">
                    <input type="hidden" name="id" id="candidateIdToDelete">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Delete Candidate</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>

<!-- SheetJS for Excel Parsing -->
<script src="https://cdn.sheetjs.com/xlsx-latest/package/dist/xlsx.full.min.js"></script>
<script>
document.getElementById('importForm').addEventListener('submit', function(e) {
    const fileInput = document.getElementById('voter_file');
    const file = fileInput.files[0];
    
    if (file) {
        const ext = file.name.split('.').pop().toLowerCase();
        
        // If it's an Excel file, parse it client-side
        if (ext === 'xlsx' || ext === 'xls') {
            e.preventDefault(); // Stop form submission to parse first
            const reader = new FileReader();
            
            reader.onload = function(e) {
                const data = new Uint8Array(e.target.result);
                const workbook = XLSX.read(data, {type: 'array'});
                const firstSheetName = workbook.SheetNames[0];
                const worksheet = workbook.Sheets[firstSheetName];
                
                // Convert to JSON (array of arrays)
                const jsonData = XLSX.utils.sheet_to_json(worksheet, {header: 1});
                
                // Extract Voter IDs (assuming first column, skipping header)
                const voterIds = jsonData.slice(1).map(row => row[0]).filter(id => id != null && id !== '');
                
                document.getElementById('voter_data_json').value = JSON.stringify(voterIds);
                
                // Now submit the form programmatically
                document.getElementById('importForm').submit();
            };
            reader.readAsArrayBuffer(file);
        }
    }
});
</script>
<script>
const deleteCandidateModal = document.getElementById('deleteCandidateModal');
if (deleteCandidateModal) {
    deleteCandidateModal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        const candidateId = button.getAttribute('data-candidate-id');
        const candidateName = button.getAttribute('data-candidate-name');
        document.getElementById('candidateIdToDelete').value = candidateId;
        document.getElementById('candidateNameToDelete').textContent = candidateName;
    });
}
</script>