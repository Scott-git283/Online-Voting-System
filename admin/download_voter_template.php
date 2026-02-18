<?php
require_once __DIR__ . '/../includes/session.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    header("HTTP/1.1 403 Forbidden");
    exit;
}

// Set headers for CSV download
header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="voter_import_template.csv"');
header('Cache-Control: max-age=0');

// Create a file pointer connected to the output stream
$output = fopen('php://output', 'w');

// Add the header row
fputcsv($output, ['Voter ID']);

// Add some example data to guide the user
fputcsv($output, ['VOTER001']);
fputcsv($output, ['VOTER002']);

fclose($output);
exit;
?>