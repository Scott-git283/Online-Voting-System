<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("HTTP/1.1 403 Forbidden");
    exit;
}

// Helper function to format date to UTC for iCal
function toIcalDate($datetime_string) {
    try {
        $dt = new DateTime($datetime_string, new DateTimeZone(date_default_timezone_get()));
        $dt->setTimezone(new DateTimeZone('UTC'));
        return $dt->format('Ymd\THis\Z');
    } catch (Exception $e) {
        return ''; // Return empty string for invalid dates
    }
}

// Helper function to escape text for iCal content
function escapeIcalText($text) {
    $text = str_replace('\\', '\\\\', $text);
    $text = str_replace(';', '\;', $text);
    $text = str_replace(',', '\,', $text);
    $text = str_replace("\r\n", "\\n", $text);
    $text = str_replace("\n", "\\n", $text);
    return $text;
}

try {
    $status_filter = $_GET['status'] ?? '';
    $sql = "SELECT id, title, description, start_time, end_time FROM elections";
    $params = [];
    if ($status_filter && in_array($status_filter, ['draft', 'upcoming', 'active', 'closed'])) {
        $sql .= " WHERE status = ?";
        $params[] = $status_filter;
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $elections = $stmt->fetchAll();

    // Set headers for iCal download
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="elections.ics"');

    // Start iCal content
    echo "BEGIN:VCALENDAR\r\n";
    echo "VERSION:2.0\r\n";
    echo "PRODID:-//OnlineVotingSystem//NONSGML v1.0//EN\r\n";
    echo "CALSCALE:GREGORIAN\r\n";

    // Loop through elections
    foreach ($elections as $election) {
        echo "BEGIN:VEVENT\r\n";
        echo "UID:election-" . $election['id'] . "@" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "\r\n";
        echo "DTSTAMP:" . toIcalDate('now') . "\r\n";
        echo "DTSTART:" . toIcalDate($election['start_time']) . "\r\n";
        echo "DTEND:" . toIcalDate($election['end_time']) . "\r\n";
        echo "SUMMARY:" . escapeIcalText($election['title']) . "\r\n";
        if (!empty($election['description'])) {
            echo "DESCRIPTION:" . escapeIcalText($election['description']) . "\r\n";
        }
        echo "END:VEVENT\r\n";
    }

    // End iCal content
    echo "END:VCALENDAR\r\n";
    exit;

} catch (PDOException $e) {
    set_message('danger', 'Could not export calendar: ' . $e->getMessage());
    header('Location: calendar.php');
    exit;
}
?>