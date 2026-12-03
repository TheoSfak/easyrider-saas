<?php
require_once __DIR__ . '/bootstrap.php';
requirePermission('questions_manage');
requireModuleEnabled('training_nav_enabled');

$examId = get('exam_id');
if (empty($examId)) {
    setFlash('error', _t('Invalid exam.', 'Μη έγκυρο διαγώνισμα.'));
    redirect('exam-admin.php');
}

// Fetch exam
$exam = dbFetchOne("
    SELECT te.*, tc.name as category_name
    FROM training_exams te
    INNER JOIN training_categories tc ON te.category_id = tc.id
    WHERE te.id = ?
", [$examId]);

if (!$exam) {
    setFlash('error', _t('Exam not found.', 'Το διαγώνισμα δεν βρέθηκε.'));
    redirect('exam-admin.php');
}

// Handle actions
if (isPost()) {
    verifyCsrf();
    $action = post('action');
    
    if ($action === 'add_question') {
        $type = post('question_type');
        $text = post('question_text');
        $explanation = post('explanation');
        
        $optionA = post('option_a');
        $optionB = post('option_b');
        $optionC = post('option_c');
        $optionD = post('option_d');
        
        // Read correct_option from the right field based on question type
        if ($type === QUESTION_TYPE_TF) {
            $correctOption = post('correct_option_tf', post('correct_option'));
            $optionA = $optionB = $optionC = $optionD = null;
        } else {
            $correctOption = post('correct_option');
        }
        
        $newId = dbInsert("
            INSERT INTO training_exam_questions 
            (exam_id, category_id, question_type, question_text, option_a, option_b, option_c, option_d, correct_option, explanation)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [$examId, $exam['category_id'], $type, $text, $optionA, $optionB, $optionC, $optionD, $correctOption, $explanation]);
        
        logAudit('create', 'training_exam_questions', $newId);
        setFlash('success', _t('Question added.', 'Η ερώτηση προστέθηκε.'));
        redirect('exam-questions-admin.php?exam_id=' . $examId);
        
    } elseif ($action === 'delete_question') {
        $id = post('id');
        dbExecute("DELETE FROM training_exam_questions WHERE id = ?", [$id]);
        logAudit('delete', 'training_exam_questions', $id);
        setFlash('success', _t('Question deleted.', 'Η ερώτηση διαγράφηκε.'));
        redirect('exam-questions-admin.php?exam_id=' . $examId);
    }
}

// Fetch questions
$questions = dbFetchAll("
    SELECT * FROM training_exam_questions 
    WHERE exam_id = ? 
    ORDER BY id
", [$examId]);

$pageTitle = _t('Questions: ', 'Ερωτήσεις: ') . h($exam['title']);
include __DIR__ . '/includes/header.php';
?>

<div class="container-fluid">
    <?php displayFlash(); ?>
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">
                <i class="bi bi-question-circle me-2"></i><?= h($exam['title']) ?>
            </h1>
            <p class="text-muted mb-0">
                <?= h($exam['category_name']) ?> | <?= _t(count($questions) . ' questions (Used: ' . $exam['questions_per_attempt'] . ')', count($questions) . ' ερωτήσεις (Χρησιμ: ' . $exam['questions_per_attempt'] . ')') ?>
            </p>
        </div>
        <a href="exam-admin.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> <?= _t('Back', 'Επιστροφή') ?>
        </a>
    </div>
    
    <!-- Pool Mode Banner -->
    <?php if (!empty($exam['use_random_pool'])): ?>
        <div class="alert alert-primary mb-4">
            <i class="bi bi-shuffle me-2"></i>
            <strong><?= _t('Random pool selection is active.', 'Τυχαία επιλογή από pool είναι ενεργή.') ?></strong>
            <?= _t(
                'When the exam starts, the system will automatically select <strong>' . $exam['questions_per_attempt'] . ' random questions</strong> from <em>all questions in the "' . h($exam['category_name']) . '" category</em>. You can add questions here or from the <a href="questions-pool.php">question pool</a> — they will be included immediately.',
                'Κατά την έναρξη του διαγωνίσματος, το σύστημα θα επιλέξει αυτόματα <strong>' . $exam['questions_per_attempt'] . ' τυχαίες ερωτήσεις</strong> από <em>όλες τις ερωτήσεις της κατηγορίας "' . h($exam['category_name']) . '"</em>. Μπορείτε να προσθέσετε ερωτήσεις εδώ ή από το <a href="questions-pool.php">σύνολο pool ερωτήσεων</a> — θα συμπεριληφθούν άμεσα.'
            ) ?>
        </div>
    <?php endif; ?>

    <!-- Add Question Button -->
    <div class="card mb-4">
        <div class="card-body text-center">
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addQuestionModal">
                <i class="bi bi-plus-lg"></i> <?= _t('Add Question', 'Προσθήκη Ερώτησης') ?>
            </button>
        </div>
    </div>
    
    <!-- Questions List -->
    <?php if (empty($questions)): ?>
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle"></i> <?= _t('No questions yet. Add at least ' . $exam['questions_per_attempt'] . ' questions.', 'Δεν υπάρχουν ερωτήσεις. Προσθέστε τουλάχιστον ' . $exam['questions_per_attempt'] . ' ερωτήσεις.') ?>
        </div>
    <?php else: ?>
        <?php foreach ($questions as $index => $q): ?>
            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div>
                        <span class="badge bg-secondary me-2">#<?= $index + 1 ?></span>
                        <?= questionTypeBadge($q['question_type']) ?>
                    </div>
                    <form method="post" class="d-inline" onsubmit="return confirm(<?= h(json_encode(_t('Delete question?', 'Διαγραφή ερώτησης;'), JSON_UNESCAPED_UNICODE)) ?>);">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="delete_question">
                        <input type="hidden" name="id" value="<?= $q['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-danger">
                            <i class="bi bi-trash"></i> <?= _t('Delete', 'Διαγραφή') ?>
                        </button>
                    </form>
                </div>
                <div class="card-body">
                    <h5 class="mb-3"><?= nl2br(h($q['question_text'])) ?></h5>
                    
                    <?php if ($q['question_type'] === QUESTION_TYPE_MC): ?>
                        <!-- Multiple Choice -->
                        <div class="mb-2 <?= $q['correct_option'] === 'A' ? 'text-success fw-bold' : '' ?>">
                            A. <?= h($q['option_a']) ?> <?= $q['correct_option'] === 'A' ? '✓' : '' ?>
                        </div>
                        <div class="mb-2 <?= $q['correct_option'] === 'B' ? 'text-success fw-bold' : '' ?>">
                            B. <?= h($q['option_b']) ?> <?= $q['correct_option'] === 'B' ? '✓' : '' ?>
                        </div>
                        <div class="mb-2 <?= $q['correct_option'] === 'C' ? 'text-success fw-bold' : '' ?>">
                            C. <?= h($q['option_c']) ?> <?= $q['correct_option'] === 'C' ? '✓' : '' ?>
                        </div>
                        <div class="mb-2 <?= $q['correct_option'] === 'D' ? 'text-success fw-bold' : '' ?>">
                            D. <?= h($q['option_d']) ?> <?= $q['correct_option'] === 'D' ? '✓' : '' ?>
                        </div>
                    
                    <?php elseif ($q['question_type'] === QUESTION_TYPE_TF): ?>
                        <!-- True/False -->
                        <div class="mb-2 <?= $q['correct_option'] === 'T' ? 'text-success fw-bold' : '' ?>">
                            <?= _t('True', 'Σωστό') ?> <?= $q['correct_option'] === 'T' ? '✓' : '' ?>
                        </div>
                        <div class="mb-2 <?= $q['correct_option'] === 'F' ? 'text-success fw-bold' : '' ?>">
                            <?= _t('False', 'Λάθος') ?> <?= $q['correct_option'] === 'F' ? '✓' : '' ?>
                        </div>
                    
                    <?php elseif ($q['question_type'] === QUESTION_TYPE_OPEN): ?>
                        <!-- Open Ended -->
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle"></i> <?= _t('Open-ended question - Requires manual grading', 'Ανοιχτή ερώτηση - Απαιτεί χειροκίνητη αξιολόγηση') ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($q['explanation'])): ?>
                        <div class="alert alert-light mt-3">
                            <strong><i class="bi bi-lightbulb"></i> <?= _t('Explanation:', 'Επεξήγηση:') ?></strong>
                            <p class="mb-0 mt-2"><?= nl2br(h($q['explanation'])) ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Add Question Modal -->
<div class="modal fade" id="addQuestionModal">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="add_question">
                <div class="modal-header">
                    <h5 class="modal-title"><?= _t('New Question', 'Νέα Ερώτηση') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Question Type *', 'Τύπος Ερώτησης *') ?></label>
                        <select name="question_type" id="questionType" class="form-select" required>
                            <option value=""><?= _t('-- Select --', '-- Επιλέξτε --') ?></option>
                            <option value="<?= QUESTION_TYPE_MC ?>"><?= _t('Multiple Choice (4 options, 1 correct)', 'Πολλαπλής Επιλογής (4 επιλογές, 1 σωστή)') ?></option>
                            <option value="<?= QUESTION_TYPE_TF ?>"><?= _t('True / False', 'Σωστό / Λάθος') ?></option>
                            <option value="<?= QUESTION_TYPE_OPEN ?>"><?= _t('Open-ended Question (manual grading)', 'Ανοιχτή Ερώτηση (χειροκίνητη βαθμολόγηση)') ?></option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Question Text *', 'Κείμενο Ερώτησης *') ?></label>
                        <textarea name="question_text" class="form-control" rows="3" required></textarea>
                    </div>
                    
                    <!-- Multiple Choice Options -->
                    <div id="mcOptions" style="display: none;">
                        <div class="alert alert-info mb-3">
                            <i class="bi bi-info-circle"></i> <strong><?= _t('Multiple Choice:', 'Πολλαπλή Επιλογή:') ?></strong> <?= _t('Fill in 4 possible answers. The member will choose one.', 'Συμπληρώστε 4 πιθανές απαντήσεις. Το μέλος θα επιλέξει μία.') ?>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?= _t('Option A', 'Επιλογή A') ?></label>
                            <input type="text" name="option_a" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?= _t('Option B', 'Επιλογή B') ?></label>
                            <input type="text" name="option_b" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?= _t('Option C', 'Επιλογή C') ?></label>
                            <input type="text" name="option_c" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?= _t('Option D', 'Επιλογή D') ?></label>
                            <input type="text" name="option_d" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?= _t('Correct Answer (MC)', 'Σωστή Απάντηση (MC)') ?></label>
                            <select name="correct_option" id="correctOptionMC" class="form-select">
                                <option value="A">A</option>
                                <option value="B">B</option>
                                <option value="C">C</option>
                                <option value="D">D</option>
                            </select>
                        </div>
                    </div>
                    
                    <!-- True/False Options -->
                    <div id="tfOptions" style="display: none;">
                        <div class="alert alert-info mb-3">
                            <i class="bi bi-info-circle"></i> <strong><?= _t('True/False:', 'Σωστό/Λάθος:') ?></strong> <?= _t('The member will choose whether the statement is true or false.', 'Το μέλος θα επιλέξει αν η πρόταση είναι σωστή ή λανθασμένη.') ?>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?= _t('Correct Answer (T/F)', 'Σωστή Απάντηση (T/F)') ?></label>
                            <select name="correct_option_tf" id="correctOptionTF" class="form-select">
                                <option value="T"><?= _t('True', 'Σωστό') ?></option>
                                <option value="F"><?= _t('False', 'Λάθος') ?></option>
                            </select>
                        </div>
                    </div>
                    
                    <!-- Open-ended Note -->
                    <div id="openNote" style="display: none;">
                        <div class="alert alert-warning">
                            <i class="bi bi-exclamation-triangle"></i> <strong><?= _t('Open-ended Question:', 'Ανοιχτή Ερώτηση:') ?></strong> <?= _t('Members will write free text. <strong>Manual grading is required</strong> by an administrator.', 'Τα μέλη θα γράψουν ελεύθερο κείμενο. <strong>Απαιτείται χειροκίνητη βαθμολόγηση</strong> από τον διαχειριστή.') ?>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Explanation (optional)', 'Επεξήγηση (προαιρετικό)') ?></label>
                        <textarea name="explanation" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-primary"><?= _t('Add', 'Προσθήκη') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.getElementById('questionType').addEventListener('change', function() {
    const type = this.value;
    const mcOptions = document.getElementById('mcOptions');
    const tfOptions = document.getElementById('tfOptions');
    const openNote = document.getElementById('openNote');
    const correctOptionMC = document.getElementById('correctOptionMC');
    const correctOptionTF = document.getElementById('correctOptionTF');
    
    if (type === '<?= QUESTION_TYPE_MC ?>') {
        mcOptions.style.display = 'block';
        tfOptions.style.display = 'none';
        openNote.style.display = 'none';
        correctOptionMC.name = 'correct_option';
        correctOptionTF.name = '';
    } else if (type === '<?= QUESTION_TYPE_TF ?>') {
        mcOptions.style.display = 'none';
        tfOptions.style.display = 'block';
        openNote.style.display = 'none';
        correctOptionMC.name = '';
        correctOptionTF.name = 'correct_option';
    } else {
        mcOptions.style.display = 'none';
        tfOptions.style.display = 'none';
        openNote.style.display = type === '<?= QUESTION_TYPE_OPEN ?>' ? 'block' : 'none';
        correctOptionMC.name = '';
        correctOptionTF.name = '';
    }
});

// Trigger on page load to show correct fields
document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('questionType').dispatchEvent(new Event('change'));
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
