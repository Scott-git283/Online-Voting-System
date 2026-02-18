<?php
// This script is designed to be included, not accessed directly.
if (basename(__FILE__) == basename($_SERVER['SCRIPT_FILENAME'])) {
    http_response_code(403);
    die('Forbidden: This script cannot be accessed directly.');
}

/**
 * This script sends an hourly email report to all administrators if there has been
 * voting activity in any active elections within the last hour.
 * It is triggered via a "poor man's cron" in the admin header.
 */

try {
    // 1. Find active elections
    $active_elections_stmt = $pdo->query("SELECT id, title FROM elections WHERE status = 'active'");
    $active_elections = $active_elections_stmt->fetchAll();

    if (empty($active_elections)) {
        return; // No active elections, so nothing to report.
    }

    $report_body_html = "<h1>Hourly Election Activity Report</h1>";
    $report_body_html .= "<p>Generated on: " . date('Y-m-d H:i:s') . "</p><hr>";
    $has_activity = false;

    // 2. For each active election, gather stats
    foreach ($active_elections as $election) {
        $election_id = $election['id'];
        $election_title = htmlspecialchars($election['title']);

        // Votes in the last hour
        $last_hour_stmt = $pdo->prepare("SELECT COUNT(*) FROM votes WHERE election_id = ? AND voted_at >= NOW() - INTERVAL 1 HOUR");
        $last_hour_stmt->execute([$election_id]);
        $votes_last_hour = (int)$last_hour_stmt->fetchColumn();

        if ($votes_last_hour > 0) {
            $has_activity = true;

            // If there was activity, get the full stats
            $reg_stmt = $pdo->prepare("SELECT COUNT(*) FROM election_voters WHERE election_id = ?");
            $reg_stmt->execute([$election_id]);
            $total_registered = (int)$reg_stmt->fetchColumn();

            $total_votes_stmt = $pdo->prepare("SELECT COUNT(*) FROM votes WHERE election_id = ?");
            $total_votes_stmt->execute([$election_id]);
            $total_votes = (int)$total_votes_stmt->fetchColumn();

            $turnout = $total_registered > 0 ? round(($total_votes / $total_registered) * 100, 2) : 0;

            // Build HTML block for this election
            $report_body_html .= "
                <div style='margin-bottom: 20px; padding: 15px; border: 1px solid #eee; border-radius: 5px; background-color: #f9f9f9;'>
                    <h3 style='margin-top:0; color: #333;'>{$election_title}</h3>
                    <p><strong>Votes in Last Hour:</strong> <span style='font-size: 1.2em; font-weight: bold; color: #198754;'>{$votes_last_hour}</span></p>
                    <p><strong>Total Votes:</strong> {$total_votes}</p>
                    <p><strong>Turnout:</strong> {$turnout}% ({$total_votes} of {$total_registered})</p>
                    <p style='margin-top: 15px;'>
                        <a href='http://{$_SERVER['HTTP_HOST']}/Online_voting_system/admin/view_results.php?id={$election_id}' style='text-decoration: none; color: #0d6efd; margin-right: 15px;'>View Full Results</a>
                        <a href='http://{$_SERVER['HTTP_HOST']}/Online_voting_system/admin/voter_turnout_report.php?id={$election_id}' style='display: inline-block; padding: 8px 15px; background-color: #0d6efd; color: #ffffff; text-decoration: none; border-radius: 4px; font-weight: bold;'>Download Report</a>
                    </p>
                </div>
            ";
        }
    }

    // 3. Only send email if there was activity
    if (!$has_activity) {
        return;
    }

    // 4. Get admin emails
    $admins_stmt = $pdo->query("SELECT email FROM users WHERE role IN ('admin', 'superadmin') AND status = 'verified' AND hourly_report_subscribed = 1");
    $admin_emails = $admins_stmt->fetchAll(PDO::FETCH_COLUMN);

    if (empty($admin_emails)) {
        return; // No admins to send to.
    }

    // 5. Send email
    $to = implode(',', $admin_emails);
    $subject = "Hourly Election Activity Report";
    $headers = "MIME-Version: 1.0\r\nContent-type:text/html;charset=UTF-8\r\nFrom: noreply@" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "\r\n";

    if (@mail($to, $subject, $report_body_html, $headers)) {
        log_action($pdo, 'HOURLY_REPORT_SENT', 'Automatic hourly report was generated and sent.');
    }

} catch (PDOException $e) {
    // Log the error, but don't break the page that includes this script.
    error_log("Hourly report cron failed: " . $e->getMessage());
}

?>