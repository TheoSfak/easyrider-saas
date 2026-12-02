<?php
require_once __DIR__ . '/bootstrap.php';
requirePermission('training_view');
requireModuleEnabled('training_nav_enabled');

$pageTitle = _t('Exam & Quiz Management', 'Διαχείριση Διαγωνισμάτων & Κουίζ');

// Handle delete actions
if (isPost()) {
    verifyCsrf();
    $action = post('action');

    if (!hasPagePermission('training_manage')) {
        setFlash('error', _t('You do not have permission to manage exams.', 'Δεν έχετε δικαίωμα διαχείρισης διαγωνισμάτων.'));
        redirect('exam-admin.php');
    }

    if ($action === 'delete_exam') {
        $id = post('id');
        dbExecute("DELETE FROM training_exams WHERE id = ?", [$id]);
        logAudit('delete', 'training_exams', $id);
        setFlash('success', _t('Exam deleted.', 'Το διαγώνισμα διαγράφηκε.'));
        redirect('exam-admin.php');
        
    } elseif ($action === 'launch_exam') {
        $id = post('id');
        $exam = dbFetchOne("SELECT * FROM training_exams WHERE id = ?", [$id]);
        if ($exam) {
            $timeLimit = (int)$exam['time_limit_minutes'];
            if ($timeLimit <= 0) {
                setFlash('error', _t('Cannot launch an exam without a time limit. Please set a time limit first.', 'Δεν μπορείτε να ξεκινήσετε διαγώνισμα χωρίς όριο χρόνου. Ορίστε πρώτα χρονικό όριο.'));
                redirect('exam-admin.php');
            }
            if (!empty($exam['use_random_pool'])) {
                $questionCount = dbFetchValue("SELECT COUNT(*) FROM training_exam_questions WHERE category_id = ?", [$exam['category_id']]);
            } else {
                $questionCount = dbFetchValue("SELECT COUNT(*) FROM training_exam_questions WHERE exam_id = ?", [$id]);
            }
            if ($questionCount < $exam['questions_per_attempt']) {
                setFlash('error', _t('Not enough questions in the pool (need at least ' . $exam['questions_per_attempt'] . ', found ' . $questionCount . ').', 'Δεν υπάρχουν αρκετές ερωτήσεις στο pool (χρειάζονται τουλάχιστον ' . $exam['questions_per_attempt'] . ', υπάρχουν ' . $questionCount . ').'));
                redirect('exam-admin.php');
            }
            // Set available_from = NOW, available_until = NOW + time_limit, is_active = 1
            dbExecute("
                UPDATE training_exams 
                SET is_active = 1, available_from = NOW(), available_until = DATE_ADD(NOW(), INTERVAL ? MINUTE)
                WHERE id = ?
            ", [$timeLimit, $id]);
            logAudit('launch', 'training_exams', $id);
            
            // Send notification to all active members
            $members = dbFetchAll("SELECT id FROM users WHERE role = 'VOLUNTEER' AND is_active = 1");
            foreach ($members as $vol) {
                sendNotification(
                    $vol['id'],
                    _t('📝 New Exam Launched!', '📝 Νέο Διαγώνισμα Ξεκίνησε!'),
                    _t('The exam "' . $exam['title'] . '" is now available! You have ' . $timeLimit . ' minutes. Go to Exams to start.', 'Το διαγώνισμα "' . $exam['title'] . '" είναι τώρα διαθέσιμο! Έχετε ' . $timeLimit . ' λεπτά. Πηγαίνετε στα Διαγωνίσματα για να ξεκινήσετε.'),
                    'warning', '', 'training-exams.php'
                );
            }
            
            setFlash('success', _t('Exam "' . h($exam['title']) . '" launched! Expires in ' . $timeLimit . ' minutes. ' . count($members) . ' members notified.', 'Το διαγώνισμα "' . h($exam['title']) . '" ξεκίνησε! Λήγει σε ' . $timeLimit . ' λεπτά. Ειδοποιήθηκαν ' . count($members) . ' μέλη.'));
        }
        redirect('exam-admin.php');
        
    } elseif ($action === 'stop_exam') {
        $id = post('id');
        dbExecute("
            UPDATE training_exams 
            SET is_active = 0, available_until = NOW()
            WHERE id = ?
        ", [$id]);
        logAudit('stop', 'training_exams', $id);
        setFlash('success', _t('Exam stopped.', 'Το διαγώνισμα σταμάτησε.'));
        redirect('exam-admin.php');
        
    } elseif ($action === 'delete_quiz') {
        $id = post('id');
        dbExecute("DELETE FROM training_quizzes WHERE id = ?", [$id]);
        logAudit('delete', 'training_quizzes', $id);
        setFlash('success', _t('Quiz deleted.', 'Το κουίζ διαγράφηκε.'));
        redirect('exam-admin.php');
    }
}

// Get tab
$activeTab = get('tab', 'exams');

// Fetch exams
$exams = dbFetchAll("
    SELECT te.*, tc.name as category_name, u.name as created_by_name,
           (SELECT COUNT(*) FROM training_exam_questions WHERE exam_id = te.id) as question_count,
           (SELECT COUNT(*) FROM exam_attempts WHERE exam_id = te.id) as attempt_count
    FROM training_exams te
    INNER JOIN training_categories tc ON te.category_id = tc.id
    INNER JOIN users u ON te.created_by = u.id
    ORDER BY te.created_at DESC
");

// Fetch quizzes
$quizzes = dbFetchAll("
    SELECT tq.*, tc.name as category_name, u.name as created_by_name,
           (SELECT COUNT(*) FROM training_quiz_questions WHERE quiz_id = tq.id) as question_count,
           (SELECT COUNT(*) FROM quiz_attempts WHERE quiz_id = tq.id) as attempt_count
    FROM training_quizzes tq
    INNER JOIN training_categories tc ON tq.category_id = tc.id
    INNER JOIN users u ON tq.created_by = u.id
    ORDER BY tq.created_at DESC
");

include __DIR__ . '/includes/header.php';
?>

<div class="container-fluid">
    <?php displayFlash(); ?>
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0">
            <i class="bi bi-file-earmark-text me-2"></i><?= _t('Exam & Quiz Management', 'Διαχείριση Διαγωνισμάτων & Κουίζ') ?>
        </h1>
    </div>
    
    <!-- Quick Action Cards -->
    <div class="row mb-4">
        <div class="col-md-6">
            <div class="card border-primary shadow-sm h-100">
                <div class="card-body text-center">
                    <i class="bi bi-award text-primary" style="font-size: 3rem;"></i>
                    <h5 class="mt-3"><?= _t('Manage Exam Questions', 'Διαχείριση Ερωτήσεων Διαγωνισμάτων') ?></h5>
                    <p class="text-muted"><?= _t('Add, edit, or delete questions for your exams', 'Προσθέστε, επεξεργαστείτε ή διαγράψτε ερωτήσεις για τα διαγωνίσματά σας') ?></p>
                    <?php if (!empty($exams)): ?>
                        <div class="list-group list-group-flush mt-3">
                            <?php foreach (array_slice($exams, 0, 5) as $exam): ?>
                                <a href="exam-questions-admin.php?exam_id=<?= $exam['id'] ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                                    <span><?= h($exam['title']) ?></span>
                                    <span class="badge bg-primary rounded-pill"><?= _t($exam['question_count'] . ' questions', $exam['question_count'] . ' ερωτήσεις') ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <?php if (count($exams) > 5): ?>
                            <p class="text-muted small mt-2"><?= _t('And ' . (count($exams) - 5) . ' more exams below...', 'Και άλλα ' . (count($exams) - 5) . ' διαγωνίσματα παρακάτω...') ?></p>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="alert alert-info mt-3">
                            <i class="bi bi-info-circle"></i> <?= _t('First create an exam', 'Πρώτα δημιουργήστε ένα διαγώνισμα') ?>
                        </div>
                        <a href="exam-form.php" class="btn btn-primary mt-2">
                            <i class="bi bi-plus-lg"></i> <?= _t('Create Exam', 'Δημιουργία Διαγώνισματος') ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card border-success shadow-sm h-100">
                <div class="card-body text-center">
                    <i class="bi bi-puzzle text-success" style="font-size: 3rem;"></i>
                    <h5 class="mt-3"><?= _t('Manage Quiz Questions', 'Διαχείριση Ερωτήσεων Κουίζ') ?></h5>
                    <p class="text-muted"><?= _t('Add, edit, or delete questions for your quizzes', 'Προσθέστε, επεξεργαστείτε ή διαγράψτε ερωτήσεις για τα κουίζ σας') ?></p>
                    <?php if (!empty($quizzes)): ?>
                        <div class="list-group list-group-flush mt-3">
                            <?php foreach (array_slice($quizzes, 0, 5) as $quiz): ?>
                                <a href="quiz-questions-admin.php?quiz_id=<?= $quiz['id'] ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                                    <span><?= h($quiz['title']) ?></span>
                                    <span class="badge bg-success rounded-pill"><?= _t($quiz['question_count'] . ' questions', $quiz['question_count'] . ' ερωτήσεις') ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <?php if (count($quizzes) > 5): ?>
                            <p class="text-muted small mt-2"><?= _t('And ' . (count($quizzes) - 5) . ' more quizzes below...', 'Και άλλα ' . (count($quizzes) - 5) . ' κουίζ παρακάτω...') ?></p>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="alert alert-info mt-3">
                            <i class="bi bi-info-circle"></i> <?= _t('First create a quiz', 'Πρώτα δημιουργήστε ένα κουίζ') ?>
                        </div>
                        <a href="quiz-form.php" class="btn btn-success mt-2">
                            <i class="bi bi-plus-lg"></i> <?= _t('Create Quiz', 'Δημιουργία Κουίζ') ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Tabs -->
    <ul class="nav nav-tabs mb-4">
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'exams' ? 'active' : '' ?>" href="?tab=exams">
                <i class="bi bi-award"></i> <?= _t('Exams', 'Διαγωνίσματα') ?>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'quizzes' ? 'active' : '' ?>" href="?tab=quizzes">
                <i class="bi bi-puzzle"></i> <?= _t('Quizzes', 'Κουίζ') ?>
            </a>
        </li>
    </ul>
    
    <?php if ($activeTab === 'exams'): ?>
        <!-- Exams Tab -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><?= _t('Exams', 'Διαγωνίσματα') ?></h5>
                <a href="exam-form.php" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> <?= _t('New Exam', 'Νέο Διαγώνισμα') ?>
                </a>
            </div>
            <div class="card-body">
                <?php if (empty($exams)): ?>
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i> <?= _t('No exams found.', 'Δεν υπάρχουν διαγωνίσματα.') ?>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th><?= _t('Title', 'Τίτλος') ?></th>
                                    <th><?= _t('Category', 'Κατηγορία') ?></th>
                                    <th><?= _t('Questions', 'Ερωτήσεις') ?></th>
                                    <th><?= _t('Attempts', 'Προσπάθειες') ?></th>                                    <th><?= _t('Max Attempts', 'Μέγ. Προσπάθειες') ?></th>                                    <th><?= _t('Pass %', 'Όριο %') ?></th>
                                    <th><?= _t('Time', 'Χρόνος') ?></th>
                                    <th><?= _t('Status', 'Κατάσταση') ?></th>
                                    <th><?= _t('Actions', 'Ενέργειες') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($exams as $exam): ?>
                                    <tr>
                                        <td>
                                            <a href="exam-questions-admin.php?exam_id=<?= $exam['id'] ?>" class="fw-bold">
                                                <?= h($exam['title']) ?>
                                            </a>
                                            <?php if (!empty($exam['use_random_pool'])): ?>
                                                <span class="badge bg-primary ms-1" title="<?= h(_t('Random selection from pool', 'Τυχαία επιλογή από pool')) ?>"><i class="bi bi-shuffle"></i> Pool</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="badge bg-warning"><?= h($exam['category_name']) ?></span></td>
                                        <td>
                                            <span class="badge bg-info"><?= $exam['question_count'] ?></span>
                                            (<?= _t('Used: ' . $exam['questions_per_attempt'], 'Χρησιμ: ' . $exam['questions_per_attempt']) ?>)
                                        </td>
                                        <td><?= $exam['attempt_count'] ?></td>
                                        <td>
                                            <span class="badge bg-secondary"><?= $exam['max_attempts'] ?? 1 ?></span>
                                        </td>
                                        <td><?= $exam['passing_percentage'] ?>%</td>
                                        <td><?= $exam['time_limit_minutes'] ? $exam['time_limit_minutes'] . _t('m', '΄') : '<span class="text-muted">-</span>' ?></td>
                                        <td>
                                            <?php
                                            $examAvail = isExamAvailable($exam);
                                            if ($exam['is_active'] && $examAvail['available']) {
                                                $untilTs = !empty($exam['available_until']) ? strtotime($exam['available_until']) * 1000 : 0;
                                                echo '<span class="badge bg-success fs-6"><i class="bi bi-broadcast"></i> LIVE</span>';
                                                if ($untilTs > 0) {
                                                    echo ' <span class="badge bg-warning text-dark" data-countdown="' . $untilTs . '">...</span>';
                                                }
                                            } elseif ($exam['is_active'] && $examAvail['status'] === 'expired') {
                                                echo '<span class="badge bg-secondary"><i class="bi bi-clock-history"></i> ' . _t('Expired', 'Έληξε') . '</span>';
                                            } elseif ($exam['is_active']) {
                                                echo '<span class="badge bg-info"><i class="bi bi-hourglass"></i> ' . _t('Pending', 'Αναμονή') . '</span>';
                                            } else {
                                                echo '<span class="badge bg-secondary">' . _t('Inactive', 'Ανενεργό') . '</span>';
                                            }
                                            ?>
                                        </td>
                                        <td>
                                            <?php
                                            $isLive = $exam['is_active'] && $examAvail['available'];
                                            ?>
                                            <?php if (!$isLive): ?>
                                                <form method="post" class="d-inline" onsubmit="return confirm(<?= h(json_encode(_t('The exam will launch NOW and all members will be notified. Continue?', 'Θα ξεκινήσει το διαγώνισμα ΤΩΡΑ και θα ειδοποιηθούν όλα τα μέλη. Συνέχεια;'), JSON_UNESCAPED_UNICODE)) ?>);">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="launch_exam">
                                                    <input type="hidden" name="id" value="<?= $exam['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-success" title="<?= h(_t('Launch Now', 'Έναρξη Τώρα')) ?>">
                                                        <i class="bi bi-play-fill"></i>
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <form method="post" class="d-inline" onsubmit="return confirm(<?= h(json_encode(_t('The exam will be stopped immediately. Continue?', 'Θα σταματήσει αμέσως το διαγώνισμα. Συνέχεια;'), JSON_UNESCAPED_UNICODE)) ?>);">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="stop_exam">
                                                    <input type="hidden" name="id" value="<?= $exam['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger" title="<?= h(_t('Stop', 'Διακοπή')) ?>">
                                                        <i class="bi bi-stop-fill"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <a href="exam-questions-admin.php?exam_id=<?= $exam['id'] ?>" class="btn btn-sm btn-info" title="<?= h(_t('Questions', 'Ερωτήσεις')) ?>">
                                                <i class="bi bi-question-circle"></i>
                                            </a>
                                            <a href="exam-form.php?id=<?= $exam['id'] ?>" class="btn btn-sm btn-warning" title="<?= h(_t('Edit', 'Επεξεργασία')) ?>">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <form method="post" class="d-inline" onsubmit="return confirm(<?= h(json_encode(_t('Delete exam?', 'Διαγραφή διαγωνίσματος;'), JSON_UNESCAPED_UNICODE)) ?>);">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="delete_exam">
                                                <input type="hidden" name="id" value="<?= $exam['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
    <?php else: ?>
        <!-- Quizzes Tab -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><?= _t('Quizzes', 'Κουίζ') ?></h5>
                <a href="quiz-form.php" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> <?= _t('New Quiz', 'Νέο Κουίζ') ?>
                </a>
            </div>
            <div class="card-body">
                <?php if (empty($quizzes)): ?>
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i> <?= _t('No quizzes found.', 'Δεν υπάρχουν κουίζ.') ?>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th><?= _t('Title', 'Τίτλος') ?></th>
                                    <th><?= _t('Category', 'Κατηγορία') ?></th>
                                    <th><?= _t('Questions', 'Ερωτήσεις') ?></th>
                                    <th><?= _t('Attempts', 'Προσπάθειες') ?></th>
                                    <th><?= _t('Time Limit', 'Όριο Χρόνου') ?></th>
                                    <th><?= _t('Active', 'Ενεργό') ?></th>
                                    <th><?= _t('Actions', 'Ενέργειες') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($quizzes as $quiz): ?>
                                    <tr>
                                        <td>
                                            <a href="quiz-questions-admin.php?quiz_id=<?= $quiz['id'] ?>" class="fw-bold">
                                                <?= h($quiz['title']) ?>
                                            </a>
                                            <?php if (!empty($quiz['use_random_pool'])): ?>
                                                <span class="badge bg-primary ms-1" title="<?= h(_t('Random selection from pool', 'Τυχαία επιλογή από pool')) ?>"><i class="bi bi-shuffle"></i> Pool</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="badge bg-info"><?= h($quiz['category_name']) ?></span></td>
                                        <td><span class="badge bg-primary"><?= $quiz['question_count'] ?></span></td>
                                        <td><?= $quiz['attempt_count'] ?></td>
                                        <td><?= $quiz['time_limit_minutes'] ? _t($quiz['time_limit_minutes'] . ' min', $quiz['time_limit_minutes'] . ' λεπτά') : _t('None', 'Χωρίς') ?></td>
                                        <td><?= $quiz['is_active'] ? '<span class="badge bg-success">' . _t('Yes', 'Ναι') . '</span>' : '<span class="badge bg-secondary">' . _t('No', 'Όχι') . '</span>' ?></td>
                                        <td>
                                            <a href="quiz-questions-admin.php?quiz_id=<?= $quiz['id'] ?>" class="btn btn-sm btn-info" title="<?= h(_t('Questions', 'Ερωτήσεις')) ?>">
                                                <i class="bi bi-question-circle"></i>
                                            </a>
                                            <a href="quiz-form.php?id=<?= $quiz['id'] ?>" class="btn btn-sm btn-warning" title="<?= h(_t('Edit', 'Επεξεργασία')) ?>">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <form method="post" class="d-inline" onsubmit="return confirm(<?= h(json_encode(_t('Delete quiz?', 'Διαγραφή κουίζ;'), JSON_UNESCAPED_UNICODE)) ?>);">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="delete_quiz">
                                                <input type="hidden" name="id" value="<?= $quiz['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-danger">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
// Live countdown timers for LIVE exams
function updateCountdowns() {
    document.querySelectorAll('[data-countdown]').forEach(function(el) {
        var until = parseInt(el.getAttribute('data-countdown'));
        var now = Date.now();
        var diff = Math.max(0, until - now);
        if (diff <= 0) {
            el.textContent = <?= json_encode(_t('Expired', 'Έληξε'), JSON_UNESCAPED_UNICODE) ?>;
            el.className = 'badge bg-secondary';
            return;
        }
        var totalSecs = Math.floor(diff / 1000);
        var mins = Math.floor(totalSecs / 60);
        var secs = totalSecs % 60;
        el.textContent = mins + ':' + (secs < 10 ? '0' : '') + secs + <?= json_encode(_t(' remaining', ' απομένουν'), JSON_UNESCAPED_UNICODE) ?>;
        // Color coding
        if (mins < 5) {
            el.className = 'badge bg-danger text-white';
        } else if (mins < 10) {
            el.className = 'badge bg-warning text-dark';
        } else {
            el.className = 'badge bg-info text-dark';
        }
    });
}
updateCountdowns();
setInterval(updateCountdowns, 1000);
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
