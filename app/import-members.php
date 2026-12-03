<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/import-functions.php';
requireRole([ROLE_SYSTEM_ADMIN]);

$pageTitle = _t('Import Members from CSV', 'Εισαγωγή Μελών από CSV');
$step = get('step', '1');

// Step 2: Preview
if ($step == '2' && isPost()) {
    verifyCsrf();
    
    if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        setFlash('error', _t('Error uploading file.', 'Σφάλμα κατά το ανέβασμα του αρχείου.'));
        redirect('import-members.php');
    }
    
    $tempFile = $_FILES['csv_file']['tmp_name'];
    $result = parseCsvFile($tempFile);
    
    if (!$result['success']) {
        setFlash('error', $result['error']);
        redirect('import-members.php');
    }
    
    // Validate all rows
    $validationErrors = [];
    foreach ($result['rows'] as $index => $row) {
        $errors = validateMemberData($row, $index + 2);
        if (!empty($errors)) {
            $validationErrors = array_merge($validationErrors, $errors);
        }
    }
    
    // Store data in session for step 3
    $_SESSION['import_data'] = $result['rows'];
    $_SESSION['import_errors'] = $validationErrors;
}

// Step 3: Import
if ($step == '3' && isPost()) {
    verifyCsrf();
    
    if (!isset($_SESSION['import_data'])) {
        setFlash('error', _t('No data found to import.', 'Δεν βρέθηκαν δεδομένα για εισαγωγή.'));
        redirect('import-members.php');
    }
    
    $rows = $_SESSION['import_data'];
    if (function_exists('easyride_member_limit_error')) {
        $quotaErr = easyride_member_limit_error(db(), max(1, count($rows)));
        if ($quotaErr !== null) {
            setFlash('error', $quotaErr);
            redirect('import-members.php?step=1');
        }
    }
    $result = importMembersFromCsv($rows, false);
    
    $_SESSION['import_results'] = $result;
    unset($_SESSION['import_data']);
    unset($_SESSION['import_errors']);
    
    redirect('import-members.php?step=4');
}

include __DIR__ . '/includes/header.php';
?>

<div class="container-fluid py-4">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0"><i class="bi bi-upload"></i> <?= h($pageTitle) ?></h4>
                </div>
                <div class="card-body">
                    
                    <!-- Progress Steps -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <div class="progress" style="height: 3px;">
                                <div class="progress-bar" style="width: <?= ($step * 25) ?>%"></div>
                            </div>
                            <div class="d-flex justify-content-between mt-2">
                                <small class="<?= $step == '1' ? 'text-primary fw-bold' : 'text-muted' ?>"><?= _t('1. Upload', '1. Ανέβασμα') ?></small>
                                <small class="<?= $step == '2' ? 'text-primary fw-bold' : 'text-muted' ?>"><?= _t('2. Preview', '2. Προεπισκόπηση') ?></small>
                                <small class="<?= $step == '3' ? 'text-primary fw-bold' : 'text-muted' ?>"><?= _t('3. Confirm', '3. Επιβεβαίωση') ?></small>
                                <small class="<?= $step == '4' ? 'text-primary fw-bold' : 'text-muted' ?>"><?= _t('4. Results', '4. Αποτελέσματα') ?></small>
                            </div>
                        </div>
                    </div>
                    
                    <?php if ($step == '1'): ?>
                        <!-- Step 1: Upload -->
                        <h5><?= _t('Step 1: Select CSV file', 'Βήμα 1: Επιλέξτε αρχείο CSV') ?></h5>
                        <p class="text-muted"><?= _t('Upload a CSV file containing the members you want to import.', 'Ανεβάστε ένα CSV αρχείο με τα μέλη που θέλετε να εισάγετε.') ?></p>
                        
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle"></i>
                            <?= _t(
                                '<strong>File format:</strong> CSV with headers (required: <strong>Name, Email, Department ID, Role</strong>).<br>'
                                . 'Optional: Phone, ID Card, AMKA, Driving License, Vehicle Plate, Club Registry No., Member Type, Address, City, Postal Code, Emergency Contact, Emergency Phone, Blood Type, Bio, Medical Notes, Avail. Weekdays, Avail. Weekends, Avail. Nights, Has Driving License, Has First Aid.<br>'
                                . '<strong>Member Type:</strong> MEMBER / TRAINEE_RESCUER / RESCUER<br>'
                                . '<strong>Role:</strong> MEMBER / SHIFT_LEADER / DEPARTMENT_ADMIN / SYSTEM_ADMIN<br>'
                                . '<strong>Boolean fields:</strong> Yes = 1, No = 0',
                                '<strong>Μορφή αρχείου:</strong> CSV με headers (υποχρεωτικά: <strong>Όνομα, Email, Τμήμα ID, Ρόλος</strong>).<br>'
                                . 'Προαιρετικά: Τηλέφωνο, Ταυτότητα, ΑΜΚΑ, Δίπλωμα Οδήγησης, Πινακίδα Οχήματος, Αρ. Μητρώου Λέσχης, Τύπος Μέλους, Διεύθυνση, Πόλη, ΤΚ, Επαφή Έκτακτης Ανάγκης, Τηλ. Επαφής Έκτακτης, Ομάδα Αίματος, Βιογραφικό, Ιατρικές Σημειώσεις, Διαθ. Καθημερινές, Διαθ. Σαββ/κα, Διαθ. Βράδια, Έχει Δίπλωμα Οδήγησης, Έχει Πρώτες Βοήθειες.<br>'
                                . '<strong>Τύπος Μέλους:</strong> MEMBER / TRAINEE_RESCUER / RESCUER<br>'
                                . '<strong>Ρόλος:</strong> MEMBER / SHIFT_LEADER / DEPARTMENT_ADMIN / SYSTEM_ADMIN<br>'
                                . '<strong>Boolean πεδία:</strong> Ναι = 1, Όχι = 0'
                            ) ?>
                            <br class="mt-1">
                            <a href="exports/templates/members_template.csv" class="alert-link">
                                <i class="bi bi-download"></i> <?= _t('Download Template', 'Κατέβασμα Υποδείγματος') ?>
                            </a>
                        </div>
                        
                        <form method="post" action="import-members.php?step=2" enctype="multipart/form-data">
                            <?= csrfField() ?>
                            
                            <div class="mb-3">
                                <label class="form-label"><?= _t('CSV File', 'Αρχείο CSV') ?></label>
                                <input type="file" name="csv_file" class="form-control" accept=".csv" required>
                            </div>
                            
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-arrow-right"></i> <?= _t('Next', 'Επόμενο') ?>
                                </button>
                                <a href="<?= SITE_URL ?>/members.php" class="btn btn-secondary"><?= _t('Cancel', 'Ακύρωση') ?></a>
                            </div>
                        </form>
                        
                    <?php elseif ($step == '2'): ?>
                        <!-- Step 2: Preview -->
                        <h5><?= _t('Step 2: Preview & Validation', 'Βήμα 2: Προεπισκόπηση & Επικύρωση') ?></h5>
                        
                        <?php
                        $rows = $_SESSION['import_data'] ?? [];
                        $errors = $_SESSION['import_errors'] ?? [];
                        $validRows = count($rows) - count($errors);
                        ?>
                        
                        <?php if (!empty($errors)): ?>
                            <div class="alert alert-danger">
                                <h6><i class="bi bi-exclamation-triangle"></i> <?= _t('Found ' . count($errors) . ' errors', 'Βρέθηκαν ' . count($errors) . ' σφάλματα') ?></h6>
                                <ul class="mb-0">
                                    <?php foreach (array_slice($errors, 0, 10) as $error): ?>
                                        <li><?= h($error) ?></li>
                                    <?php endforeach; ?>
                                    <?php if (count($errors) > 10): ?>
                                        <li><em><?= _t('...and ' . (count($errors) - 10) . ' more', '...και ' . (count($errors) - 10) . ' ακόμα') ?></em></li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                            
                            <p class="text-danger">
                                <?= _t('Please fix the errors and try again.', 'Διορθώστε τα σφάλματα και δοκιμάστε ξανά.') ?>
                            </p>
                            <a href="import-members.php" class="btn btn-secondary">
                                <i class="bi bi-arrow-left"></i> <?= _t('Back', 'Πίσω') ?>
                            </a>
                            
                        <?php else: ?>
                            <div class="alert alert-success">
                                <i class="bi bi-check-circle"></i> 
                                <?= _t('All ' . count($rows) . ' records are valid!', 'Όλες οι ' . count($rows) . ' εγγραφές είναι έγκυρες!') ?>
                            </div>
                            
                            <h6><?= _t('Sample data (first 5 records):', 'Δείγμα δεδομένων (πρώτες 5 εγγραφές):') ?></h6>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered">
                                    <thead>
                                        <tr>
                                            <th><?= _t('Name', 'Όνομα') ?></th>
                                            <th>Email</th>
                                            <th><?= _t('Phone', 'Τηλέφωνο') ?></th>
                                            <th><?= _t('Department ID', 'Τμήμα ID') ?></th>
                                            <th><?= _t('Role', 'Ρόλος') ?></th>
                                            <th><?= _t('Member Type', 'Τύπος Μέλους') ?></th>
                                            <th><?= _t('ID Card', 'Ταυτότητα') ?></th>
                                            <th><?= _t('City', 'Πόλη') ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach (array_slice($rows, 0, 5) as $row): ?>
                                            <tr>
                                                <td><?= h(importPreviewField($row, 'name')) ?></td>
                                                <td><?= h(importPreviewField($row, 'email')) ?></td>
                                                <td><?= h(importPreviewField($row, 'phone')) ?></td>
                                                <td><?= h(importPreviewField($row, 'department_id')) ?></td>
                                                <td><?= h(importPreviewField($row, 'role')) ?></td>
                                                <td><?= h(importPreviewField($row, 'member_type')) ?></td>
                                                <td><?= h(importPreviewField($row, 'id_card')) ?></td>
                                                <td><?= h(importPreviewField($row, 'city')) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <form method="post" action="import-members.php?step=3">
                                <?= csrfField() ?>
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-success">
                                        <i class="bi bi-check-circle"></i> <?= _t('Confirm & Import', 'Επιβεβαίωση & Εισαγωγή') ?>
                                    </button>
                                    <a href="import-members.php" class="btn btn-secondary">
                                        <i class="bi bi-arrow-left"></i> <?= _t('Cancel', 'Ακύρωση') ?>
                                    </a>
                                </div>
                            </form>
                        <?php endif; ?>
                        
                    <?php elseif ($step == '4'): ?>
                        <!-- Step 4: Results -->
                        <h5><?= _t('Step 4: Results', 'Βήμα 4: Αποτελέσματα') ?></h5>
                        
                        <?php
                        $results = $_SESSION['import_results'] ?? ['success' => 0, 'failed' => 0, 'errors' => [], 'passwords' => []];
                        ?>
                        
                        <?php if ($results['success'] > 0): ?>
                            <div class="alert alert-success">
                                <i class="bi bi-check-circle"></i> 
                                <?= _t('<strong>Success!</strong> ' . $results['success'] . ' members imported.', '<strong>Επιτυχία!</strong> Εισήχθησαν ' . $results['success'] . ' μέλη.') ?>
                            </div>
                            
                            <?php if (!empty($results['passwords'])): ?>
                                <div class="alert alert-warning">
                                    <h6><i class="bi bi-key"></i> <?= _t('Passwords', 'Κωδικοί Πρόσβασης') ?></h6>
                                    <p><?= _t('Save these passwords and send them to the members:', 'Αποθηκεύστε τους κωδικούς και στείλτε τους στα μέλη:') ?></p>
                                    <div class="table-responsive">
                                        <table class="table table-sm">
                                            <thead>
                                                <tr>
                                                    <th>Email</th>
                                                    <th><?= _t('Password', 'Κωδικός') ?></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($results['passwords'] as $pwd): ?>
                                                    <tr>
                                                        <td><?= h($pwd['email']) ?></td>
                                                        <td><code><?= h($pwd['password']) ?></code></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                        
                        <?php if (($results['skipped'] ?? 0) > 0): ?>
                            <div class="alert alert-info">
                                <i class="bi bi-skip-forward"></i>
                                <?= _t('Skipped ' . $results['skipped'] . ' records — email already exists in the system.', 'Παραλείφθηκαν ' . $results['skipped'] . ' εγγραφές — το email υπάρχει ήδη στο σύστημα.') ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($results['failed'] > 0): ?>
                            <div class="alert alert-danger">
                                <i class="bi bi-exclamation-triangle"></i> 
                                <?= _t('Import failed for ' . $results['failed'] . ' records.', 'Αποτυχία εισαγωγής για ' . $results['failed'] . ' εγγραφές.') ?>
                                <ul class="mb-0 mt-2">
                                    <?php foreach ($results['errors'] as $error): ?>
                                        <li><?= h($error) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        
                        <div class="d-flex gap-2">
                            <a href="<?= SITE_URL ?>/members.php" class="btn btn-primary">
                                <i class="bi bi-people"></i> <?= _t('View Members', 'Προβολή Μελών') ?>
                            </a>
                            <a href="import-members.php" class="btn btn-secondary">
                                <i class="bi bi-arrow-clockwise"></i> <?= _t('New Import', 'Νέα Εισαγωγή') ?>
                            </a>
                        </div>
                        
                        <?php unset($_SESSION['import_results']); ?>
                        
                    <?php endif; ?>
                    
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
