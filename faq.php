<?php 
require 'includes/header.php'; 

$search = $_GET['search'] ?? '';

try {
    if (!empty($search)) {
        $stmt = $pdo->prepare("SELECT * FROM faqs WHERE question LIKE ? OR answer LIKE ? ORDER BY created_at DESC");
        $term = '%' . $search . '%';
        $stmt->execute([$term, $term]);
        $faqs = $stmt->fetchAll();
    } else {
        $faqs = $pdo->query("SELECT * FROM faqs ORDER BY created_at DESC")->fetchAll();
    }
} catch (PDOException $e) {
    $faqs = [];
}
?>

<div class="container mt-5 mb-5 animate-fade-up">
    <div class="text-center mb-5">
        <h1 class="fw-bold text-primary">Frequently Asked Questions</h1>
        <p class="text-muted">Find answers to common questions about the voting process.</p>
    </div>

    <div class="row justify-content-center mb-4">
        <div class="col-lg-6">
            <form action="faq.php" method="GET" class="d-flex shadow-sm rounded-pill overflow-hidden border">
                <input type="text" name="search" class="form-control border-0 py-3 px-4" placeholder="Search questions..." value="<?php echo htmlspecialchars($search); ?>">
                <button type="submit" class="btn btn-primary px-4 rounded-0"><i class="fas fa-search"></i></button>
                <?php if ($search): ?>
                    <a href="faq.php" class="btn btn-light px-3 d-flex align-items-center border-start"><i class="fas fa-times"></i></a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <div class="row justify-content-center">
        <div class="col-lg-8">
            <?php if (empty($faqs)): ?>
                <div class="alert alert-info text-center">
                    <?php if ($search): ?>
                        No results found for "<strong><?php echo htmlspecialchars($search); ?></strong>". <a href="faq.php">View all FAQs</a>.
                    <?php else: ?>
                        No FAQs available at the moment.
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="accordion shadow-sm" id="faqAccordion">
                    <?php foreach ($faqs as $index => $faq): ?>
                        <div class="accordion-item border-0 mb-3 shadow-sm rounded overflow-hidden">
                            <h2 class="accordion-header" id="heading<?php echo $index; ?>">
                                <button class="accordion-button <?php echo $index !== 0 ? 'collapsed' : ''; ?> fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#collapse<?php echo $index; ?>" aria-expanded="<?php echo $index === 0 ? 'true' : 'false'; ?>" aria-controls="collapse<?php echo $index; ?>">
                                    <?php echo htmlspecialchars($faq['question']); ?>
                                </button>
                            </h2>
                            <div id="collapse<?php echo $index; ?>" class="accordion-collapse collapse <?php echo $index === 0 ? 'show' : ''; ?>" aria-labelledby="heading<?php echo $index; ?>" data-bs-parent="#faqAccordion">
                                <div class="accordion-body text-muted">
                                    <?php 
                                        // Highlight search term if exists
                                        $answer = nl2br(htmlspecialchars($faq['answer']));
                                        if ($search) {
                                            $answer = preg_replace('/(' . preg_quote($search, '/') . ')/i', '<mark>$1</mark>', $answer);
                                        }
                                        echo $answer;
                                    ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <div class="text-center mt-5">
                <p class="text-muted">Still have questions?</p>
                <a href="#" id="contactBtn" class="btn btn-outline-primary">Contact Support</a>
            </div>
        </div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>