<?php
/**
 * EasyRide - Complaint View
 * Προβολή παραπόνου (μέλος & admin)
 */

require_once __DIR__ . '/bootstrap.php';
requireLogin();

$id = (int) get('id');
if (!$id) {
    setFlash('error', _t('Invalid complaint.', 'Μη έγκυρο παράπονο.'));
    redirect('my-complaints.php');
}

$complaint = dbFetchOne(
    "SELECT c.*, 
            u.name as user_name, u.email as user_email,
            m.title as mission_title, m.id as mission_id,
            responder.name as responded_by_name
     FROM complaints c
     JOIN users u ON c.user_id = u.id
     LEFT JOIN missions m ON c.mission_id = m.id
     LEFT JOIN users responder ON c.responded_by = responder.id
     WHERE c.id = ?",
    [$id]
);

if (!$complaint) {
    setFlash('error', _t('Complaint not found.', 'Δεν βρέθηκε το παράπονο.'));
    redirect('my-complaints.php');
}

// Access control: owner or anyone with complaints_view
$isOwner = ($complaint['user_id'] == getCurrentUserId());
if (!$isOwner && !hasPagePermission('complaints_view')) {
    setFlash('error', _t('You do not have access to this complaint.', 'Δεν έχετε πρόσβαση σε αυτό το παράπονο.'));
    redirect('my-complaints.php');
}

$pageTitle = _t('Complaint #', 'Παράπονο #') . $id;

// Handle admin response
if (isPost() && hasPagePermission('complaints_manage')) {
    verifyCsrf();
    $action = post('action');
    
    switch ($action) {
        case 'respond':
            $response = trim(post('admin_response'));
            $newStatus = post('new_status', $complaint['status']);
            
            if (empty($response)) {
                setFlash('error', _t('Response is required.', 'Η απάντηση είναι υποχρεωτική.'));
                redirect('complaint-view.php?id=' . $id);
            }
            
            if (!array_key_exists($newStatus, COMPLAINT_STATUS_LABELS)) {
                $newStatus = COMPLAINT_IN_REVIEW;
            }
            
            dbExecute(
                "UPDATE complaints SET admin_response = ?, status = ?, responded_by = ?, responded_at = NOW() WHERE id = ?",
                [$response, $newStatus, getCurrentUserId(), $id]
            );
            
            logAudit('respond_complaint', 'complaints', $id);
            
            // Notify the member (in-app + email)
            sendNotification(
                $complaint['user_id'],
                _t('Response to Complaint #' . $id, 'Απάντηση στο Παράπονο #' . $id),
                _t('There is a response to your complaint: ' . $complaint['subject'], 'Υπάρχει απάντηση στο παράπονό σας: ' . $complaint['subject']),
                'complaint_response', '', 'complaint-view.php?id=' . $id
            );
            if (isNotificationEnabled('complaint_response')) {
                $complaintUrl = rtrim(BASE_URL, '/') . '/complaint-view.php?id=' . $id;
                $statusLabel = getLocalizedComplaintStatusLabels()[$newStatus] ?? $newStatus;
                $responderName = getCurrentUser()['name'] ?? _t('Administrator', 'Διαχειριστής');
                sendNotificationEmail('complaint_response', $complaint['user_email'], [
                    'user_name'          => $complaint['user_name'],
                    'complaint_subject'  => $complaint['subject'],
                    'complaint_status'   => $statusLabel,
                    'responder_name'     => $responderName,
                    'admin_response'     => $response,
                    'complaint_url'      => $complaintUrl,
                ]);
            }
            
            setFlash('success', _t('Response saved.', 'Η απάντηση αποθηκεύτηκε.'));
            redirect('complaint-view.php?id=' . $id);
            break;
            
        case 'change_status':
            $newStatus = post('new_status');
            if (array_key_exists($newStatus, COMPLAINT_STATUS_LABELS)) {
                dbExecute("UPDATE complaints SET status = ? WHERE id = ?", [$newStatus, $id]);
                logAudit('change_complaint_status', 'complaints', $id);
                setFlash('success', _t('Status updated.', 'Η κατάσταση ενημερώθηκε.'));
            }
            redirect('complaint-view.php?id=' . $id);
            break;
            
        case 'delete':
            dbExecute("DELETE FROM complaints WHERE id = ?", [$id]);
            logAudit('delete_complaint', 'complaints', $id);
            setFlash('success', _t('Complaint #' . $id . ' deleted successfully.', 'Το παράπονο #' . $id . ' διαγράφηκε επιτυχώς.'));
            redirect('complaints.php');
            break;
    }
}

// Back URL depending on role
$backUrl = $isOwner && !hasPagePermission('complaints_view') ? 'my-complaints.php' : 'complaints.php';

include __DIR__ . '/includes/header.php';
?>

<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-lg-9 col-xl-8">
            
            <div class="d-flex align-items-center mb-4">
                <a href="<?= h($backUrl) ?>" class="btn btn-outline-secondary me-3">
                    <i class="bi bi-arrow-left"></i>
                </a>
                <h2 class="mb-0">
                    <i class="bi bi-chat-left-dots me-2"></i><?= _t('Complaint', 'Παράπονο') ?> #<?= $id ?>
                    <span class="badge bg-<?= COMPLAINT_STATUS_COLORS[$complaint['status']] ?? 'secondary' ?> ms-2">
                        <?= h(getLocalizedComplaintStatusLabels()[$complaint['status']] ?? $complaint['status']) ?>
                    </span>
                </h2>
            </div>
            
            <?= showFlash() ?>
            
            <!-- Complaint Details -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-light">
                    <h5 class="mb-0"><i class="bi bi-info-circle me-2"></i><?= _t('Complaint Details', 'Στοιχεία Παραπόνου') ?></h5>
                </div>
                <div class="card-body">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <small class="text-muted d-block"><?= _t('Submitted by', 'Υποβολή από') ?></small>
                            <strong><?= h($complaint['user_name']) ?></strong>
                            <small class="text-muted">(<?= h($complaint['user_email']) ?>)</small>
                        </div>
                        <div class="col-md-6">
                            <small class="text-muted d-block"><?= _t('Date', 'Ημερομηνία') ?></small>
                            <strong><?= formatDateTime($complaint['created_at']) ?></strong>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-md-4">
                            <small class="text-muted d-block"><?= _t('Category', 'Κατηγορία') ?></small>
                            <strong><?= h(getLocalizedComplaintCategoryLabels()[$complaint['category']] ?? $complaint['category']) ?></strong>
                        </div>
                        <div class="col-md-4">
                            <small class="text-muted d-block"><?= _t('Priority', 'Προτεραιότητα') ?></small>
                            <span class="badge bg-<?= COMPLAINT_PRIORITY_COLORS[$complaint['priority']] ?? 'secondary' ?>">
                                <?= h(getLocalizedComplaintPriorityLabels()[$complaint['priority']] ?? $complaint['priority']) ?>
                            </span>
                        </div>
                        <div class="col-md-4">
                            <small class="text-muted d-block"><?= _t('Related Ride', 'Σχετική Αποστολή') ?></small>
                            <?php if ($complaint['mission_title']): ?>
                                <a href="mission-view.php?id=<?= $complaint['mission_id'] ?>">
                                    <?= h($complaint['mission_title']) ?>
                                </a>
                            <?php else: ?>
                                <span class="text-muted"><?= _t('— None —', '— Καμία —') ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <hr>
                    
                    <h6 class="fw-bold"><?= h($complaint['subject']) ?></h6>
                    <div class="bg-light rounded p-3 mt-2" style="white-space: pre-wrap;"><?= h($complaint['body']) ?></div>
                </div>
            </div>
            
            <!-- Admin Response (if exists) -->
            <?php if (!empty($complaint['admin_response'])): ?>
                <div class="card shadow-sm mb-4 border-success">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="bi bi-reply me-2"></i><?= _t('Admin Response', 'Απάντηση Διοίκησης') ?></h5>
                    </div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between mb-2">
                            <small class="text-muted">
                                <?= _t('By:', 'Από:') ?> <strong><?= h($complaint['responded_by_name'] ?? _t('Administrator', 'Διαχειριστής')) ?></strong>
                            </small>
                            <small class="text-muted"><?= $complaint['responded_at'] ? formatDateTime($complaint['responded_at']) : '' ?></small>
                        </div>
                        <div class="bg-light rounded p-3" style="white-space: pre-wrap;"><?= h($complaint['admin_response']) ?></div>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Admin Actions -->
            <?php if (hasPagePermission('complaints_manage')): ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-header bg-warning bg-opacity-25">
                        <h5 class="mb-0"><i class="bi bi-pencil-square me-2"></i><?= _t('Admin Actions', 'Ενέργειες Διαχειριστή') ?></h5>
                    </div>
                    <div class="card-body">
                        <!-- Change Status -->
                        <div class="d-flex align-items-center mb-4">
                            <form method="post" class="d-flex align-items-center gap-2">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="change_status">
                                <label class="fw-semibold me-2 text-nowrap"><?= _t('Change Status:', 'Αλλαγή Κατάστασης:') ?></label>
                                <select name="new_status" class="form-select form-select-sm" style="width:auto;">
                                    <?php foreach (getLocalizedComplaintStatusLabels() as $key => $label): ?>
                                        <option value="<?= h($key) ?>" <?= $complaint['status'] === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-sm btn-outline-primary"><?= _t('Update', 'Ενημέρωση') ?></button>
                            </form>
                        </div>
                        
                        <hr>
                        
                        <!-- Respond -->
                        <form method="post">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="respond">
                            
                            <div class="mb-3">
                                <label for="admin_response" class="form-label fw-semibold">
                                    <?= empty($complaint['admin_response']) ? _t('Response', 'Απάντηση') : _t('Update Response', 'Ενημέρωση Απάντησης') ?>
                                </label>
                                <textarea name="admin_response" id="admin_response" class="form-control" rows="5" required
                                    placeholder="<?= _t('Write your response...', 'Γράψτε την απάντησή σας...') ?>"><?= h($complaint['admin_response'] ?? '') ?></textarea>
                            </div>
                            
                            <div class="row align-items-end">
                                <div class="col-md-4 mb-3">
                                    <label for="respond_status" class="form-label"><?= _t('New Status', 'Νέα Κατάσταση') ?></label>
                                    <select name="new_status" id="respond_status" class="form-select">
                                        <?php foreach (getLocalizedComplaintStatusLabels() as $key => $label): ?>
                                            <option value="<?= h($key) ?>" <?= $complaint['status'] === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-8 mb-3">
                                    <button type="submit" class="btn btn-success">
                                        <i class="bi bi-send me-1"></i><?= _t('Save Response', 'Αποθήκευση Απάντησης') ?>
                                    </button>
                                </div>
                            </div>
                        </form>
                        
                        <hr>
                        
                        <!-- Delete -->
                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#deleteComplaintModal">
                            <i class="bi bi-trash me-1"></i><?= _t('Delete Complaint', 'Διαγραφή Παραπόνου') ?>
                        </button>
                    </div>
                </div>
                
                <!-- Delete Confirmation Modal -->
                <div class="modal fade" id="deleteComplaintModal" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <form method="post">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="delete">
                                <div class="modal-header bg-danger text-white">
                                    <h5 class="modal-title"><i class="bi bi-exclamation-triangle me-2"></i><?= _t('Delete Complaint', 'Διαγραφή Παραπόνου') ?></h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <p><?= _t('Are you sure you want to delete complaint', 'Είστε σίγουρος/η ότι θέλετε να διαγράψετε το παράπονο') ?> <strong>#<?= $id ?></strong><?= _t('?', ';') ?></p>
                                    <p class="mb-0"><strong><?= _t('Subject:', 'Θέμα:') ?></strong> <?= h($complaint['subject']) ?></p>
                                    <p class="text-muted mb-0"><strong><?= _t('From:', 'Από:') ?></strong> <?= h($complaint['user_name']) ?></p>
                                    <div class="alert alert-warning mt-3 mb-0">
                                        <i class="bi bi-exclamation-triangle me-1"></i><?= _t('This action is irreversible.', 'Η ενέργεια αυτή είναι μη αναστρέψιμη.') ?>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                                    <button type="submit" class="btn btn-danger">
                                        <i class="bi bi-trash me-1"></i><?= _t('Delete', 'Διαγραφή') ?>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
