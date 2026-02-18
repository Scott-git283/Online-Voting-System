<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    header("HTTP/1.1 403 Forbidden");
    exit;
}

// Configuration
$filename = 'backup_' . date('Y-m-d_H-i-s') . '.sql';

// Set headers to force download
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Transfer-Encoding: binary');

// Start output buffering
ob_start();

try {
    $tables = [];
    $stmt = $pdo->query("SHOW TABLES");
    while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
        $tables[] = $row[0];
    }

    echo "-- Database Backup: " . date('Y-m-d H:i:s') . "\n\n";
    echo "SET FOREIGN_KEY_CHECKS=0;\n\n";

    foreach ($tables as $table) {
        // Create Table SQL
        $stmt = $pdo->query("SHOW CREATE TABLE `$table`");
        $row = $stmt->fetch(PDO::FETCH_NUM);
        echo "-- Structure for table `$table` --\n";
        echo "DROP TABLE IF EXISTS `$table`;\n";
        echo $row[1] . ";\n\n";

        // Data SQL
        $stmt = $pdo->query("SELECT * FROM `$table`");
        $rows = $stmt->fetchAll(PDO::FETCH_NUM);
        $num_rows = count($rows);

        if ($num_rows > 0) {
            echo "-- Dumping data for table `$table` --\n";
            foreach ($rows as $row) {
                $values = array_map(function ($value) use ($pdo) {
                    if ($value === null) return "NULL";
                    return $pdo->quote($value);
                }, $row);
                echo "INSERT INTO `$table` VALUES (" . implode(", ", $values) . ");\n";
            }
            echo "\n";
        }
    }

    echo "SET FOREIGN_KEY_CHECKS=1;\n";

} catch (PDOException $e) {
    echo "-- Error creating backup: " . $e->getMessage();
}

$content = ob_get_contents();
ob_end_flush();

// Save a copy to the server for the cleanup script to manage
$backup_dir = __DIR__ . '/../backups/';
if (!is_dir($backup_dir)) {
    mkdir($backup_dir, 0777, true);
}
file_put_contents($backup_dir . $filename, $content);
?>