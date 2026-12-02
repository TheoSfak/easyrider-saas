<?php
require_once __DIR__ . '/bootstrap.php';
requirePermission('questions_manage');
requireModuleEnabled('training_nav_enabled');

$quizId = get('quiz_id');
if (empty($quizId)) {
    setFlash('error', _t('Quiz not found.', 'Δεν βρέθηκε το κουίζ.'));
    redirect('exam-admin.php?tab=quizzes');
}

$quiz = dbFetchOne("
    SELECT q.*, c.name as category_name 
    FROM training_quizzes q
    JOIN training_categories c ON q.category_id = c.id
    WHERE q.id = ?
", [$quizId]);

if (!$quiz) {
    setFlash('error', _t('Quiz not found.', 'Το κουίζ δεν βρέθηκε.'));
    redirect('exam-admin.php?tab=quizzes');
}

if (isPost()) {
    verifyCsrf();
    
    $action = post('action');
    
    if ($action === 'add_question') {
        $questionText = post('question_text');
        $questionType = post('question_type');
        $explanation = post('explanation');
        
        // Get correct_option from the right field based on question type
        if ($questionType === QUESTION_TYPE_TF) {
            $correctOption = post('correct_option_tf');
        } else {
            $correctOption = post('correct_option');
        }
        
        $errors = [];
        if (empty($questionText)) $errors[] = _t('Question text is required.', 'Το πεδίο ερώτηση είναι υποχρεωτικό.');
        if (empty($questionType)) $errors[] = _t('Please select a question type.', 'Επιλέξτε τύπο ερώτησης.');
        
        if ($questionType === QUESTION_TYPE_MC) {
            $optionA = post('option_a');
            $optionB = post('option_b');
            $optionC = post('option_c');
            $optionD = post('option_d');
            
            if (empty($optionA) || empty($optionB) || empty($optionC) || empty($optionD)) {
                $errors[] = _t('Please fill in all options for multiple choice.', 'Συμπληρώστε όλες τις επιλογές για πολλαπλής επιλογής.');
            }
            if (empty($correctOption) || !in_array($correctOption, ['A', 'B', 'C', 'D'])) {
                $errors[] = _t('Please select the correct answer (A, B, C, or D).', 'Επιλέξτε τη σωστή απάντηση (A, B, C ή D).');
            }
        } elseif ($questionType === QUESTION_TYPE_TF) {
            if (!in_array($correctOption, ['T', 'F'])) {
                $errors[] = _t('Please select the correct answer (True or False).', 'Επιλέξτε τη σωστή απάντηση (Σωστό ή Λάθος).');
            }
        }
        
        if (empty($errors)) {
            $insertData = [
                $quizId,
                $quiz['category_id'],
                $questionText,
                $questionType,
                $correctOption,
                $questionType === QUESTION_TYPE_MC ? post('option_a') : null,
                $questionType === QUESTION_TYPE_MC ? post('option_b') : null,
                $questionType === QUESTION_TYPE_MC ? post('option_c') : null,
                $questionType === QUESTION_TYPE_MC ? post('option_d') : null,
                $explanation
            ];
            
            $newId = dbInsert("
                INSERT INTO training_quiz_questions 
                (quiz_id, category_id, question_text, question_type, correct_option, option_a, option_b, option_c, option_d, explanation)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ", $insertData);
            
            logAudit('create', 'training_quiz_questions', $newId);
            setFlash('success', _t('Question added.', 'Η ερώτηση προστέθηκε.'));
        } else {
            foreach ($errors as $error) {
                setFlash('error', $error);
            }
        }
        redirect('quiz-questions-admin.php?quiz_id=' . $quizId);
    }
    
    if ($action === 'delete_question') {
        $questionId = post('question_id');
        dbExecute("DELETE FROM training_quiz_questions WHERE id = ? AND quiz_id = ?", [$questionId, $quizId]);
        logAudit('delete', 'training_quiz_questions', $questionId);
        setFlash('success', _t('Question deleted.', 'Η ερώτηση διαγράφηκε.'));
        redirect('quiz-questions-admin.php?quiz_id=' . $quizId);
    }
}

$questions = dbFetchAll("SELECT * FROM training_quiz_questions WHERE quiz_id = ? ORDER BY id", [$quizId]);
$questionCount = count($questions);

$pageTitle = _t('Quiz Questions', 'Ερωτήσεις Κουίζ');
include __DIR__ . '/includes/header.php';
?>

<div class="container-fluid">
    <?php displayFlash(); ?>
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">
                <i class="bi bi-question-circle me-2"></i><?= h($quiz['title']) ?>
            </h1>
            <p class="text-muted mb-0">
                <i class="bi bi-folder"></i> <?= h($quiz['category_name']) ?> 
                <span class="mx-2">•</span>
                <?= $questionCount ?> <?= _t('questions', 'ερωτήσεις') ?>
            </p>
        </div>
        <div>
            <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addQuestionModal">
                <i class="bi bi-plus-circle"></i> <?= _t('New Question', 'Νέα Ερώτηση') ?>
            </button>
            <a href="exam-admin.php?tab=quizzes" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> <?= _t('Back', 'Επιστροφή') ?>
            </a>
        </div>
    </div>
    
    <?php if (!empty($quiz['use_random_pool'])): ?>
        <div class="alert alert-primary mb-4">
            <i class="bi bi-shuffle me-2"></i>
            <strong><?= _t('Random pool selection is active.', 'Τυχαία επιλογή από pool είναι ενεργή.') ?></strong>
            <?= _t(
                'When starting the quiz, the system will automatically select <strong>' . $quiz['questions_per_attempt'] . ' random questions</strong> from <em>all questions in category "' . h($quiz['category_name']) . '"</em>. No manual question additions needed.',
                'Κατά την έναρξη του κουίζ, το σύστημα θα επιλέξει αυτόματα <strong>' . $quiz['questions_per_attempt'] . ' τυχαίες ερωτήσεις</strong> από <em>όλες τις ερωτήσεις της κατηγορίας "' . h($quiz['category_name']) . '"</em>. Δεν χρειάζεται χειροκίνητη προσθήκη ερωτήσεων.'
            ) ?>
        </div>
    <?php endif; ?>

    <?php if ($questionCount === 0): ?>
        <div class="alert alert-info">
            <i class="bi bi-info-circle"></i> <?= _t('No questions yet. Add the first question!', 'Δεν υπάρχουν ερωτήσεις ακόμα. Προσθέστε την πρώτη ερώτηση!') ?>
        </div>
    <?php else: ?>
        <div class="card">
            <div class="card-body">
                <div class="list-group">
                    <?php foreach ($questions as $idx => $q): ?>
                        <div class="list-group-item">
                            <div class="d-flex justify-content-between align-items-start">
                                <div class="flex-grow-1">
                                    <div class="d-flex align-items-center gap-2 mb-2">
                                        <span class="badge bg-secondary">#<?= $idx + 1 ?></span>
                                        <?= questionTypeBadge($q['question_type']) ?>
                                    </div>
                                    <h6><?= h($q['question_text']) ?></h6>
                                    
                                    <?php if ($q['question_type'] === QUESTION_TYPE_MC): ?>
                                        <ul class="list-unstyled mb-0 mt-2">
                                            <li class="<?= $q['correct_option'] === 'A' ? 'text-success fw-bold' : '' ?>">
                                                A. <?= h($q['option_a']) ?>
                                            </li>
                                            <li class="<?= $q['correct_option'] === 'B' ? 'text-success fw-bold' : '' ?>">
                                                B. <?= h($q['option_b']) ?>
                                            </li>
                                            <li class="<?= $q['correct_option'] === 'C' ? 'text-success fw-bold' : '' ?>">
                                                C. <?= h($q['option_c']) ?>
                                            </li>
                                            <li class="<?= $q['correct_option'] === 'D' ? 'text-success fw-bold' : '' ?>">
                                                D. <?= h($q['option_d']) ?>
                                            </li>
                                        </ul>
                                    <?php elseif ($q['question_type'] === QUESTION_TYPE_TF): ?>
                                        <p class="mb-0 text-success fw-bold">
                                            <i class="bi bi-check-circle"></i> 
                                            <?= _t('Correct answer:', 'Σωστή απάντηση:') ?> <?= normalizeTfOption($q['correct_option']) === 'T' ? _t('True', 'Σωστό') : _t('False', 'Λάθος') ?>
                                        </p>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($q['explanation'])): ?>
                                        <div class="mt-2 text-muted small">
                                            <i class="bi bi-lightbulb"></i> <strong><?= _t('Explanation:', 'Επεξήγηση:') ?></strong> <?= h($q['explanation']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="ms-3">
                                    <button class="btn btn-sm btn-danger" onclick="confirmDelete(<?= $q['id'] ?>)">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Add Question Modal -->
<div class="modal fade" id="addQuestionModal" tabindex="-1">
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
                            <option value="<?= QUESTION_TYPE_MC ?>"><?= _t('Multiple Choice (4 options)', 'Πολλαπλής Επιλογής (4 επιλογές)') ?></option>
                            <option value="<?= QUESTION_TYPE_TF ?>"><?= _t('True / False', 'Σωστό / Λάθος') ?></option>
                        </select>
                        <small class="text-muted"><?= _t('Quizzes only support auto-graded questions', 'Τα κουίζ υποστηρίζουν μόνο αυτόματα βαθμολογούμενες ερωτήσεις') ?></small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Question *', 'Ερώτηση *') ?></label>
                        <textarea name="question_text" class="form-control" rows="3" required></textarea>
                    </div>
                    
                    <!-- Multiple Choice Options -->
                    <div id="mcOptions" style="display: none;">
                        <div class="alert alert-info mb-3">
                            <i class="bi bi-info-circle"></i> <?= _t('<strong>Multiple Choice:</strong> Enter 4 possible answers. The member will choose one.', '<strong>Πολλαπλή Επιλογή:</strong> Συμπληρώστε 4 πιθανές απαντήσεις. Το μέλος θα επιλέξει μία.') ?>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?= _t('Option A *', 'Επιλογή A *') ?></label>
                            <input type="text" name="option_a" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?= _t('Option B *', 'Επιλογή B *') ?></label>
                            <input type="text" name="option_b" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?= _t('Option C *', 'Επιλογή C *') ?></label>
                            <input type="text" name="option_c" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?= _t('Option D *', 'Επιλογή D *') ?></label>
                            <input type="text" name="option_d" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?= _t('Correct Answer *', 'Σωστή Απάντηση *') ?></label>
                            <select name="correct_option" class="form-select">
                                <option value=""><?= _t('-- Select --', '-- Επιλέξτε --') ?></option>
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
                            <i class="bi bi-info-circle"></i> <?= _t('<strong>True/False:</strong> The member will choose whether the statement is true or false.', '<strong>Σωστό/Λάθος:</strong> Το μέλος θα επιλέξει αν η πρόταση είναι σωστή ή λανθασμένη.') ?>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?= _t('Correct Answer *', 'Σωστή Απάντηση *') ?></label>
                            <select name="correct_option_tf" id="correctOptionTf" class="form-select">
                                <option value=""><?= _t('-- Select --', '-- Επιλέξτε --') ?></option>
                                <option value="T"><?= _t('True', 'Σωστό') ?></option>
                                <option value="F"><?= _t('False', 'Λάθος') ?></option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Explanation (optional)', 'Επεξήγηση (προαιρετικό)') ?></label>
                        <textarea name="explanation" class="form-control" rows="2" 
                                  placeholder="<?= h(_t('Shown after submission to explain the correct answer', 'Εμφανίζεται μετά την υποβολή για να εξηγήσει τη σωστή απάντηση')) ?>"></textarea>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-plus-circle"></i> <?= _t('Add', 'Προσθήκη') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" id="deleteForm">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete_question">
                <input type="hidden" name="question_id" id="deleteQuestionId">
                
                <div class="modal-header">
                    <h5 class="modal-title"><?= _t('Confirm Deletion', 'Επιβεβαίωση Διαγραφής') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                
                <div class="modal-body">
                    <p><?= _t('Are you sure you want to delete this question?', 'Είστε σίγουροι ότι θέλετε να διαγράψετε αυτήν την ερώτηση;') ?></p>
                    <p class="text-danger mb-0">
                        <i class="bi bi-exclamation-triangle"></i> 
                        <?= _t('This action cannot be undone.', 'Η ενέργεια αυτή δεν μπορεί να αναιρεθεί.') ?>
                    </p>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-danger"><?= _t('Delete', 'Διαγραφή') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Show/hide question type specific fields
document.getElementById('questionType').addEventListener('change', function() {
    const type = this.value;
    const isMC = type === '<?= QUESTION_TYPE_MC ?>';
    const isTF = type === '<?= QUESTION_TYPE_TF ?>';
    document.getElementById('mcOptions').style.display = isMC ? 'block' : 'none';
    document.getElementById('tfOptions').style.display = isTF ? 'block' : 'none';
    // Sync correct_option for TF: copy TF value into a hidden input
    // MC select keeps name="correct_option", TF has name="correct_option_tf"
});

// Trigger on page load
document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('questionType').dispatchEvent(new Event('change'));
});

function confirmDelete(questionId) {
    document.getElementById('deleteQuestionId').value = questionId;
    new bootstrap.Modal(document.getElementById('deleteModal')).show();
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
