<?php
/**
 * EasyRide - Shift Form (Create/Edit)
 */

require_once __DIR__ . '/bootstrap.php';
requirePermission('shifts_manage');

$id = (int) get('id');
$missionId = get('mission_id');
$shift = null;
$pageTitle = _t('New Participation Round', 'Νέος Κύκλος Συμμετοχών');

if ($id) {
    $shift = dbFetchOne("SELECT * FROM shifts WHERE id = ?", [$id]);
    if (!$shift) {
        setFlash('error', _t('Participation round not found.', 'Ο Κύκλος Συμμετοχών δεν βρέθηκε.'));
        redirect('shifts.php');
    }
    $missionId = $shift['mission_id'];
    $pageTitle = _t('Edit Participation Round', 'Επεξεργασία Κύκλου Συμμετοχών');
}

// Get mission
$mission = dbFetchOne("SELECT * FROM missions WHERE id = ? AND deleted_at IS NULL", [$missionId]);
if (!$mission) {
    setFlash('error', _t('Ride not found.', 'Η αποστολή δεν βρέθηκε.'));
    redirect('missions.php');
}

$errors = [];

if (isPost()) {
    verifyCsrf();
    
    // Get and validate inputs
    $startDate = post('start_date');
    $startHour = post('start_time_hour');
    $endDate = post('end_date');
    $endHour = post('end_time_hour');
    $maxMembers = post('max_members', 5);
    $minMembers = post('min_members', 1);
    $notes = post('notes');
    
    // Validation using new helpers
    $errors = validateFields([
        ['validateRequired', $startDate, _t('Start date', 'Ημερομηνία έναρξης')],
        ['validateRequired', $startHour, _t('Start time', 'Ώρα έναρξης')],
        ['validateRequired', $endDate, _t('End date', 'Ημερομηνία λήξης')],
        ['validateRequired', $endHour, _t('End time', 'Ώρα λήξης')],
        ['validateNumber', $maxMembers, 1, 100, _t('Maximum members', 'Μέγιστος αριθμός μελών')],
        ['validateNumber', $minMembers, 1, 100, _t('Minimum members', 'Ελάχιστος αριθμός μελών')],
    ]);
    
    if (empty($errors)) {
        $data = [
            'start_time' => $startDate . ' ' . $startHour . ':00',
            'end_time' => $endDate . ' ' . $endHour . ':00',
            'max_members' => (int) $maxMembers,
            'min_members' => (int) $minMembers,
            'notes' => $notes,
        ];
        
        // Additional validation
        if ($data['start_time'] >= $data['end_time']) {
            $errors[] = _t('End time must be after start time.', 'Η λήξη πρέπει να είναι μετά την έναρξη.');
        }
        if ($data['min_members'] > $data['max_members']) {
            $errors[] = _t('Minimum members cannot exceed maximum members.', 'Ο ελάχιστος αριθμός δεν μπορεί να υπερβαίνει τον μέγιστο.');
        }
    }
    
    if (empty($errors)) {
        if ($shift) {
            // Update
            dbExecute(
                "UPDATE shifts SET 
                 start_time = ?, end_time = ?, max_members = ?, min_members = ?, notes = ?,
                 updated_at = NOW()
                 WHERE id = ?",
                [
                    $data['start_time'], $data['end_time'], $data['max_members'],
                    $data['min_members'], $data['notes'], $id
                ]
            );
            logAudit('update', 'shifts', $id);
            setFlash('success', _t('Participation round updated.', 'Ο Κύκλος Συμμετοχών ενημερώθηκε.'));
        } else {
            // Create
            $id = dbInsert(
                "INSERT INTO shifts 
                 (mission_id, start_time, end_time, max_members, min_members, notes, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())",
                [
                    $missionId, $data['start_time'], $data['end_time'], $data['max_members'],
                    $data['min_members'], $data['notes']
                ]
            );
            logAudit('create', 'shifts', $id);
            setFlash('success', _t('Participation round created.', 'Ο Κύκλος Συμμετοχών δημιουργήθηκε.'));
        }
        redirect('mission-view.php?id=' . $missionId);
    }
}

// Prepare form values
$defaultDate = isset($mission['start_datetime']) ? substr($mission['start_datetime'], 0, 10) : date('Y-m-d');
$form = $shift ?: [
    'start_time' => $defaultDate . ' 09:00:00',
    'end_time' => $defaultDate . ' 17:00:00',
    'max_members' => 5,
    'min_members' => 1,
    'notes' => '',
];

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-0"><?= h($pageTitle) ?></h1>
        <small class="text-muted"><?= _t('Ride:', 'Αποστολή:') ?> <?= h($mission['title']) ?></small>
    </div>
    <a href="mission-view.php?id=<?= $missionId ?>" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i><?= _t('Back', 'Πίσω') ?>
    </a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <?php foreach ($errors as $error): ?>
                <li><?= h($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="post">
            <?= csrfField() ?>
            
            <div class="row">
                <div class="col-md-6">
                    <label class="form-label"><?= _t('Start *', 'Έναρξη *') ?></label>
                    <div class="row">
                        <div class="col-7 mb-3">
                            <input type="date" class="form-control" name="start_date" 
                                   value="<?= date('Y-m-d', strtotime($form['start_time'])) ?>" required>
                        </div>
                        <div class="col-5 mb-3">
                            <input type="time" class="form-control" name="start_time_hour" 
                                   value="<?= date('H:i', strtotime($form['start_time'])) ?>" required>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label"><?= _t('End *', 'Λήξη *') ?></label>
                    <div class="row">
                        <div class="col-7 mb-3">
                            <input type="date" class="form-control" name="end_date" 
                                   value="<?= date('Y-m-d', strtotime($form['end_time'])) ?>" required>
                        </div>
                        <div class="col-5 mb-3">
                            <input type="time" class="form-control" name="end_time_hour" 
                                   value="<?= date('H:i', strtotime($form['end_time'])) ?>" required>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-3 mb-3">
                    <label class="form-label"><?= _t('Min. Members', 'Ελάχ. Μέλη') ?></label>
                    <input type="number" class="form-control" name="min_members" 
                           value="<?= $form['min_members'] ?>" min="1" required>
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label"><?= _t('Max. Members', 'Μέγ. Μέλη') ?></label>
                    <input type="number" class="form-control" name="max_members" 
                           value="<?= $form['max_members'] ?>" min="1" required>
                </div>
            </div>
            
            <div class="mb-3">
                <label class="form-label"><?= _t('Notes (internal)', 'Σημειώσεις (εσωτερικές)') ?></label>
                <textarea class="form-control" name="notes" rows="2"><?= h($form['notes']) ?></textarea>
            </div>
            
            <hr>
            
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i><?= _t('Save', 'Αποθήκευση') ?>
            </button>
            <a href="mission-view.php?id=<?= $missionId ?>" class="btn btn-outline-secondary"><?= _t('Cancel', 'Ακύρωση') ?></a>
        </form>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
