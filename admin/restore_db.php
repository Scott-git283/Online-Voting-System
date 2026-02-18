<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/functions.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    header("Location: ../login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        set_message('danger', 'Security validation failed.');
        header('Location: system_health.php');
        exit;
    }

    $file_tmp = null;
    $file_name = '';

    // Case 1: Uploaded File
    if (isset($_FILES['backup_file']) && $_FILES['backup_file']['error'] == 0) {
        $file_name = $_FILES['backup_file']['name'];
        $file_tmp = $_FILES['backup_file']['tmp_name'];
    } 
    // Case 2: Restore from Server File
    elseif (isset($_POST['filename'])) {
        $file_name = basename($_POST['filename']);
        $path = __DIR__ . '/../../backups/' . $file_name;
        if (file_exists($path)) {
            $file_tmp = $path;
        }
    }

    if ($file_tmp) {
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

        if ($file_ext !== 'sql') {
            set_message('danger', 'Invalid file type. Must be a .sql file.');
            header('Location: system_backup_restore.php');
            exit;
        }

        try {
            // Read the file
            $lines = file($file_tmp);
            
            $templine = '';
            $error = '';
            
            // Disable foreign key checks to prevent errors during restore
            $pdo->exec("SET FOREIGN_KEY_CHECKS=0");

            foreach ($lines as $line) {
                // Skip comments and empty lines
                if (substr($line, 0, 2) == '--' || $line == '') {
                    continue;
                }

                $templine .= $line;

                // If it has a semicolon at the end, it's the end of the query
                if (substr(trim($line), -1, 1) == ';') {
                    try {
                        $pdo->exec($templine);
                    } catch (PDOException $e) {
                        $error .= "Error performing query '<strong>" . substr($templine, 0, 50) . "...</strong>': " . $e->getMessage() . "<br>";
                    }
                    $templine = '';
                }
            }

            // Re-enable foreign key checks
            $pdo->exec("SET FOREIGN_KEY_CHECKS=1");

            if (empty($error)) {
                log_action($pdo, 'RESTORE_DB', "Restored database from file: $file_name");
                set_message('success', 'Database restored successfully.');
            } else {
                set_message('warning', 'Database restored with some errors:<br>' . $error);
            }

        } catch (Exception $e) {
            set_message('danger', 'Error reading file: ' . $e->getMessage());
        }
    } else {
        set_message('danger', 'No file selected or file not found.');
    }
}

header('Location: system_backup_restore.php');
exit;
?>