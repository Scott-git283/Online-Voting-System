<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    header("Location: ../login.php");
    exit;
}

$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';

try {
    $params = [];
    $where_clauses = ["role = 'voter'"];

    if (!empty($search)) {
        $where_clauses[] = "(full_name LIKE :search OR email LIKE :search OR voter_id LIKE :search)";
        $params[':search'] = '%' . $search . '%';
    }

    if (!empty($status_filter)) {
        $where_clauses[] = "status = :status";
        $params[':status'] = $status_filter;
    }

    $where_sql = ' WHERE ' . implode(' AND ', $where_clauses);

    // Fetch all matching voters
    $sql = "SELECT voter_id, full_name, email, status, created_at FROM users " . $where_sql . " ORDER BY full_name ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $voters = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Voter List</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { font-family: 'Times New Roman', Times, serif; color: #000; background-color: #fff; font-size: 12pt; }
        .header { text-align: center; margin-bottom: 20px; border-bottom: 2px solid #000; padding-bottom: 10px; }
        .table { width: 100%; border-collapse: collapse; margin-bottom: 1rem; }
        .table th, .table td { border: 1px solid #000; padding: 8px; vertical-align: top; }
        .table th { background-color: #f0f0f0 !important; font-weight: bold; text-transform: uppercase; font-size: 10pt; }
        .badge { border: 1px solid #000; color: #000; background: none; padding: 2px 5px; font-weight: normal; font-size: 9pt; border-radius: 3px; }
        @media print {
            .no-print { display: none !important; }
            body { padding: 0; margin: 0; }
            .table th { background-color: #f0f0f0 !important; -webkit-print-color-adjust: exact; }
        }
    </style>
</head>
<body>
    <div class="container-fluid mt-4">
        <div class="no-print mb-4 d-flex justify-content-between align-items-center">
            <div>
                <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print me-2"></i>Print / Save as PDF</button>
                <button onclick="window.close()" class="btn btn-secondary">Close</button>
            </div>
        </div>

        <div class="header">
            <h2 class="mb-1">Registered Voters List</h2>
            <p class="mb-0">Generated on <?php echo date('F d, Y \a\t h:i A'); ?></p>
            <?php if($search || $status_filter): ?>
                <p class="small mb-0">Filters: <?php echo htmlspecialchars(implode(', ', array_filter([$search, $status_filter]))); ?></p>
            <?php endif; ?>
        </div>

        <table class="table table-bordered">
            <thead>
                <tr>
                    <th style="width: 5%">#</th>
                    <th style="width: 20%">Voter ID</th>
                    <th style="width: 30%">Full Name</th>
                    <th style="width: 30%">Email</th>
                    <th style="width: 15%">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($voters as $index => $voter): ?>
                    <tr>
                        <td class="text-center"><?php echo $index + 1; ?></td>
                        <td><?php echo htmlspecialchars($voter['voter_id']); ?></td>
                        <td><?php echo htmlspecialchars($voter['full_name']); ?></td>
                        <td><?php echo htmlspecialchars($voter['email']); ?></td>
                        <td class="text-center"><span class="badge"><?php echo ucfirst($voter['status']); ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <div class="mt-4 text-end small">
            Total Records: <?php echo count($voters); ?>
        </div>
    </div>
</body>
</html>