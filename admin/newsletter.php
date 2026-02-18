<?php
require_once __DIR__ . '/includes/header.php';

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    header("Location: ../login.php");
    exit;
}

$draft_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$subject_val = '';
$message_val = '';

if ($draft_id) {
    $stmt = $pdo->prepare("SELECT * FROM newsletter_history WHERE id = ? AND status = 'draft'");
    $stmt->execute([$draft_id]);
    $draft = $stmt->fetch();
    if ($draft) {
        $subject_val = $draft['subject'];
        $message_val = $draft['message'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        set_message('danger', 'Security validation failed.');
    } else {
        $subject = trim($_POST['subject'] ?? '');
        $message = trim($_POST['message'] ?? '');
        $action = $_POST['action'] ?? 'send';

        if (empty($subject) || empty($message)) {
            set_message('danger', 'Subject and message are required.');
        } else {
            try {
                // Fetch all verified voters
                $stmt = $pdo->query("SELECT full_name, email FROM users WHERE role = 'voter' AND status = 'verified'");
                $voters = $stmt->fetchAll();

                if ($action === 'save_draft') {
                    if ($draft_id) {
                        $stmt = $pdo->prepare("UPDATE newsletter_history SET subject = ?, message = ? WHERE id = ?");
                        $stmt->execute([$subject, $message, $draft_id]);
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO newsletter_history (subject, message, recipient_count, sent_by, status) VALUES (?, ?, 0, ?, 'draft')");
                        $stmt->execute([$subject, $message, $_SESSION['user_id']]);
                    }
                    set_message('success', 'Draft saved successfully.');
                    header('Location: newsletter_history.php');
                    exit;
                }

                if (empty($voters)) {
                    set_message('warning', 'No verified voters found to send email to.');
                } else {
                    $sent_count = 0;
                    $headers = "From: noreply@" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "\r\n";
                    $headers .= "MIME-Version: 1.0\r\n";
                    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";

                    foreach ($voters as $voter) {
                        $body = "<p>Dear " . htmlspecialchars($voter['full_name']) . ",</p>" . $message . "<br><p>Best regards,<br>The Election Team</p>";
                        
                        if (@mail($voter['email'], $subject, $body, $headers)) {
                            $sent_count++;
                        }
                    }

                    log_action($pdo, 'SEND_NEWSLETTER', "Sent newsletter '$subject' to $sent_count voters.");
                    
                    // Save to history
                    if ($draft_id) {
                        $hist_stmt = $pdo->prepare("UPDATE newsletter_history SET subject = ?, message = ?, recipient_count = ?, status = 'sent', created_at = NOW() WHERE id = ?");
                        $hist_stmt->execute([$subject, $message, $sent_count, $draft_id]);
                    } else {
                        $hist_stmt = $pdo->prepare("INSERT INTO newsletter_history (subject, message, recipient_count, sent_by, status) VALUES (?, ?, ?, ?, 'sent')");
                        $hist_stmt->execute([$subject, $message, $sent_count, $_SESSION['user_id']]);
                    }

                    set_message('success', "Newsletter sent successfully to $sent_count voters.");
                }
            } catch (PDOException $e) {
                set_message('danger', 'Database error: ' . $e->getMessage());
            }
        }
    }
    header('Location: newsletter.php' . ($draft_id ? '?id=' . $draft_id : ''));
    exit;
}
?>

<div class="content-header d-flex justify-content-between align-items-center">
    <div>
        <h2><?php echo $draft_id ? 'Edit Draft' : 'Send Newsletter'; ?></h2>
        <p class="text-muted">Send email updates to all registered and verified voters.</p>
    </div>
    <a href="newsletter_history.php" class="btn btn-outline-secondary"><i class="fas fa-history me-2"></i>View History</a>
</div>

<section class="content">
    <div class="card">
        <div class="card-body">
            <form method="POST" onsubmit="return confirm('Are you sure you want to send this email to ALL verified voters?');">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                
                <div class="mb-3">
                    <label for="subject" class="form-label">Subject</label>
                    <input type="text" class="form-control" id="subject" name="subject" value="<?php echo htmlspecialchars($subject_val); ?>" required>
                </div>
                
                <div class="mb-3">
                    <label for="message" class="form-label">Message</label>
                    <textarea class="form-control" id="message" name="message" rows="10" required><?php echo htmlspecialchars($message_val); ?></textarea>
                    <div class="form-text">The email will be addressed to each voter individually (e.g., "Dear [Name]"). Use the editor to format your message.</div>
                </div>

                <button type="submit" name="action" value="send" class="btn btn-primary"><i class="fas fa-paper-plane me-2"></i>Send Newsletter</button>
                <button type="submit" name="action" value="save_draft" class="btn btn-secondary ms-2" onclick="return confirm('Save this message as a draft?');"><i class="fas fa-save me-2"></i>Save Draft</button>
            </form>
        </div>
    </div>
</section>

<!-- CKEditor 5 -->
<script src="https://cdn.ckeditor.com/ckeditor5/39.0.1/classic/ckeditor.js"></script>
<script>
    ClassicEditor
        .create(document.querySelector('#message'), {
            toolbar: ['heading', '|', 'bold', 'italic', 'link', 'bulletedList', 'numberedList', 'blockQuote', 'undo', 'redo']
        })
        .catch(error => {
            console.error(error);
        });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>