<?php
require_once __DIR__ . '/includes/header.php';

// Handle Add/Edit/Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        set_message('danger', 'Security validation failed.');
    } else {
        $action = $_POST['action'] ?? '';
        $question = trim($_POST['question'] ?? '');
        $answer = trim($_POST['answer'] ?? '');
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

        try {
            if ($action === 'add' && $question && $answer) {
                $stmt = $pdo->prepare("INSERT INTO faqs (question, answer) VALUES (?, ?)");
                $stmt->execute([$question, $answer]);
                set_message('success', 'FAQ added successfully.');
                log_action($pdo, 'ADD_FAQ', "Added FAQ: " . substr($question, 0, 30) . "...");
            } elseif ($action === 'edit' && $id && $question && $answer) {
                $stmt = $pdo->prepare("UPDATE faqs SET question = ?, answer = ? WHERE id = ?");
                $stmt->execute([$question, $answer, $id]);
                set_message('success', 'FAQ updated successfully.');
                log_action($pdo, 'EDIT_FAQ', "Updated FAQ ID: $id");
            } elseif ($action === 'delete' && $id) {
                $stmt = $pdo->prepare("DELETE FROM faqs WHERE id = ?");
                $stmt->execute([$id]);
                set_message('success', 'FAQ deleted successfully.');
                log_action($pdo, 'DELETE_FAQ', "Deleted FAQ ID: $id");
            }
        } catch (PDOException $e) {
            set_message('danger', 'Database error: ' . $e->getMessage());
        }
    }
    header('Location: faq.php');
    exit;
}

// Fetch FAQs
$faqs = $pdo->query("SELECT * FROM faqs ORDER BY created_at DESC")->fetchAll();
?>

<div class="content-header d-flex justify-content-between align-items-center">
    <div>
        <h2>Manage FAQs</h2>
        <p class="text-muted">Create and manage Frequently Asked Questions for voters.</p>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#faqModal" onclick="resetForm()"><i class="fas fa-plus me-2"></i>Add New FAQ</button>
</div>

<section class="content">
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th style="width: 30%;">Question</th>
                            <th style="width: 50%;">Answer</th>
                            <th style="width: 20%;" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($faqs)): ?>
                            <tr><td colspan="3" class="text-center text-muted py-4">No FAQs found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($faqs as $faq): ?>
                                <tr>
                                    <td class="fw-bold"><?php echo htmlspecialchars($faq['question']); ?></td>
                                    <td><?php echo nl2br(htmlspecialchars(substr($faq['answer'], 0, 100))) . (strlen($faq['answer']) > 100 ? '...' : ''); ?></td>
                                    <td class="text-end">
                                        <button class="btn btn-sm btn-outline-info me-1" 
                                                onclick="editFaq(<?php echo htmlspecialchars(json_encode($faq)); ?>)"
                                                data-bs-toggle="modal" data-bs-target="#faqModal">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this FAQ?');">
                                            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $faq['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<!-- FAQ Modal -->
<div class="modal fade" id="faqModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">Add FAQ</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="action" id="formAction" value="add">
                    <input type="hidden" name="id" id="faqId">
                    
                    <div class="mb-3">
                        <label for="question" class="form-label">Question</label>
                        <input type="text" class="form-control" id="question" name="question" required>
                    </div>
                    <div class="mb-3">
                        <label for="answer" class="form-label">Answer</label>
                        <textarea class="form-control" id="answer" name="answer" rows="5" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function resetForm() {
    document.getElementById('modalTitle').innerText = 'Add FAQ';
    document.getElementById('formAction').value = 'add';
    document.getElementById('faqId').value = '';
    document.getElementById('question').value = '';
    document.getElementById('answer').value = '';
}

function editFaq(faq) {
    document.getElementById('modalTitle').innerText = 'Edit FAQ';
    document.getElementById('formAction').value = 'edit';
    document.getElementById('faqId').value = faq.id;
    document.getElementById('question').value = faq.question;
    document.getElementById('answer').value = faq.answer;
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>