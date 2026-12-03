<?php
/**
 * EasyRide - Mission Types Management
 * Διαχείριση τύπων αποστολών
 */

require_once __DIR__ . '/bootstrap.php';
requireLogin();
requireRole([ROLE_SYSTEM_ADMIN]);

$pageTitle = _t('Mission Types', 'Τύποι Αποστολών');

// Handle actions
if (isPost()) {
    verifyCsrf();
    $action = post('action');
    
    switch ($action) {
        case 'create':
        case 'update':
            $id = (int)post('id');
            $name = trim(post('name'));
            $description = trim(post('description'));
            $color = post('color', 'primary');
            $icon = trim(post('icon', 'bi-flag'));
            $sortOrder = (int)post('sort_order', 0);
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            $offRouteThreshold = post('off_route_threshold_meters', '') !== '' ? (int)post('off_route_threshold_meters') : null;
            $stationaryWindow = post('stationary_window_minutes', '') !== '' ? (int)post('stationary_window_minutes') : null;
            $stationaryThreshold = post('stationary_threshold_meters', '') !== '' ? (int)post('stationary_threshold_meters') : null;

            if (empty($name)) {
                setFlash('error', _t('Name is required.', 'Το όνομα είναι υποχρεωτικό.'));
            } else {
                if ($id) {
                    dbExecute(
                        "UPDATE mission_types SET name = ?, description = ?, color = ?, icon = ?, sort_order = ?, is_active = ?,
                                off_route_threshold_meters = ?, stationary_window_minutes = ?, stationary_threshold_meters = ?, updated_at = NOW() WHERE id = ?",
                        [$name, $description, $color, $icon, $sortOrder, $isActive, $offRouteThreshold, $stationaryWindow, $stationaryThreshold, $id]
                    );
                    logAudit('update', 'mission_types', $id);
                    setFlash('success', _t('Mission type updated.', 'Ο τύπος αποστολής ενημερώθηκε.'));
                } else {
                    $newId = dbInsert(
                        "INSERT INTO mission_types (name, description, color, icon, sort_order, is_active,
                                off_route_threshold_meters, stationary_window_minutes, stationary_threshold_meters, created_at, updated_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
                        [$name, $description, $color, $icon, $sortOrder, $isActive, $offRouteThreshold, $stationaryWindow, $stationaryThreshold]
                    );
                    logAudit('create', 'mission_types', $newId);
                    setFlash('success', _t('Mission type created.', 'Ο τύπος αποστολής δημιουργήθηκε.'));
                }
            }
            break;
            
        case 'delete':
            $id = (int)post('id');
            // Check if used by any mission
            $usageCount = dbFetchValue("SELECT COUNT(*) FROM missions WHERE mission_type_id = ?", [$id]);
            if ($usageCount > 0) {
                setFlash('error', _t("This type is used in $usageCount missions. Disable it instead of deleting it.", "Ο τύπος χρησιμοποιείται σε $usageCount αποστολές. Απενεργοποιήστε τον αντί να τον διαγράψετε."));
            } else {
                dbExecute("DELETE FROM mission_types WHERE id = ?", [$id]);
                logAudit('delete', 'mission_types', $id);
                setFlash('success', _t('Mission type deleted.', 'Ο τύπος αποστολής διαγράφηκε.'));
            }
            break;
    }
    
    redirect('mission-types.php');
}

// Fetch all mission types with usage count
$missionTypes = dbFetchAll(
    "SELECT mt.*, 
            (SELECT COUNT(*) FROM missions m WHERE m.mission_type_id = mt.id AND m.deleted_at IS NULL) as missions_count
     FROM mission_types mt
     ORDER BY mt.sort_order, mt.name"
);

// Available Bootstrap colors for dropdown
$colorOptions = [
    'primary' => _t('Blue', 'Μπλε'),
    'success' => _t('Green', 'Πράσινο'),
    'danger' => _t('Red', 'Κόκκινο'),
    'warning' => _t('Yellow', 'Κίτρινο'),
    'info' => _t('Light Blue', 'Γαλάζιο'),
    'secondary' => _t('Gray', 'Γκρι'),
    'dark' => _t('Dark', 'Σκούρο'),
];

// Available icons
$iconOptions = [
    'bi-people' => _t('People', 'Άνθρωποι'),
    'bi-heart-pulse' => _t('Health', 'Υγεία'),
    'bi-mortarboard' => _t('Training', 'Εκπαίδευση'),
    'bi-life-preserver' => _t('Rescue', 'Διάσωση'),
    'bi-flag' => _t('Flag', 'Σημαία'),
    'bi-house' => _t('House', 'Σπίτι'),
    'bi-tree' => _t('Tree', 'Δέντρο'),
    'bi-tsunami' => _t('Natural disaster', 'Φυσική καταστροφή'),
    'bi-fire' => _t('Fire', 'Φωτιά'),
    'bi-shield-check' => _t('Safety', 'Ασφάλεια'),
    'bi-truck' => _t('Transport', 'Μεταφορά'),
    'bi-basket' => _t('Food', 'Τρόφιμα'),
    'bi-clipboard2-pulse' => _t('Medical', 'Ιατρική'),
    'bi-tools' => _t('Tools', 'Εργαλεία'),
    'bi-megaphone' => _t('Information', 'Ενημέρωση'),
    'bi-globe' => _t('Environment', 'Περιβάλλον'),
];

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0">
        <i class="bi bi-tags me-2"></i><?= _t('Mission Types', 'Τύποι Αποστολών') ?>
    </h1>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#typeModal" 
            onclick="resetForm()">
        <i class="bi bi-plus-lg me-1"></i><?= _t('New Type', 'Νέος Τύπος') ?>
    </button>
</div>

<?= showFlash() ?>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th width="50"><?= _t('Order', 'Σειρά') ?></th>
                    <th><?= _t('Icon', 'Εικονίδιο') ?></th>
                    <th><?= _t('Name', 'Όνομα') ?></th>
                    <th><?= _t('Description', 'Περιγραφή') ?></th>
                    <th><?= _t('Color', 'Χρώμα') ?></th>
                    <th class="text-center"><?= _t('Missions', 'Αποστολές') ?></th>
                    <th><?= _t('Status', 'Κατάσταση') ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($missionTypes)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-4 text-muted">
                            <?= _t('No mission types found', 'Δεν υπάρχουν τύποι αποστολών') ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($missionTypes as $mt): ?>
                        <tr class="<?= !$mt['is_active'] ? 'table-secondary' : '' ?>">
                            <td class="text-center"><?= $mt['sort_order'] ?></td>
                            <td>
                                <i class="bi <?= h($mt['icon'] ?: 'bi-flag') ?> fs-5 text-<?= h($mt['color']) ?>"></i>
                            </td>
                            <td><strong><?= h(localizeSeed($mt['name'])) ?></strong></td>
                            <td><small class="text-muted"><?= h($mt['description'] ? localizeSeed($mt['description']) : '-') ?></small></td>
                            <td>
                                <span class="badge bg-<?= h($mt['color']) ?>"><?= h($mt['color']) ?></span>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-secondary"><?= $mt['missions_count'] ?></span>
                            </td>
                            <td>
                                <?php if ($mt['is_active']): ?>
                                    <span class="badge bg-success"><?= _t('Active', 'Ενεργό') ?></span>
                                <?php else: ?>
                                    <span class="badge bg-secondary"><?= _t('Inactive', 'Ανενεργό') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-primary" 
                                        onclick="editType(<?= htmlspecialchars(json_encode($mt), ENT_QUOTES) ?>)">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <?php if ($mt['missions_count'] == 0): ?>
                                    <form method="post" class="d-inline" onsubmit="return confirm('<?= _t('Delete mission type?', 'Διαγραφή τύπου αποστολής;') ?>')">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $mt['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Create/Edit Modal -->
<div class="modal fade" id="typeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" id="typeForm">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="create" id="formAction">
                <input type="hidden" name="id" value="" id="formId">
                
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle"><?= _t('New Mission Type', 'Νέος Τύπος Αποστολής') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Name', 'Όνομα') ?> *</label>
                        <input type="text" class="form-control" name="name" id="formName" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Description', 'Περιγραφή') ?></label>
                        <input type="text" class="form-control" name="description" id="formDescription">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><?= _t('Color', 'Χρώμα') ?></label>
                            <select class="form-select" name="color" id="formColor">
                                <?php foreach ($colorOptions as $val => $label): ?>
                                    <option value="<?= $val ?>"><?= h($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><?= _t('Icon', 'Εικονίδιο') ?></label>
                            <select class="form-select" name="icon" id="formIcon">
                                <?php foreach ($iconOptions as $val => $label): ?>
                                    <option value="<?= $val ?>"><?= h($label) ?> (<?= $val ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><?= _t('Display Order', 'Σειρά εμφάνισης') ?></label>
                            <input type="number" class="form-control" name="sort_order" id="formSortOrder" value="0" min="0">
                        </div>
                        <div class="col-md-6 mb-3 d-flex align-items-end">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_active" id="formIsActive" checked>
                                <label class="form-check-label" for="formIsActive"><?= _t('Active', 'Ενεργός') ?></label>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Ride Control Safety Thresholds', 'Κατώφλια ασφαλείας Ride Control') ?> <small class="text-muted">(<?= _t('optional — blank = app default', 'προαιρετικό — κενό = προεπιλογή εφαρμογής') ?>)</small></label>
                        <div class="row g-2">
                            <div class="col-md-4">
                                <label class="form-label small text-muted mb-1"><?= _t('Off-route (meters)', 'Εκτός διαδρομής (μέτρα)') ?></label>
                                <input type="number" class="form-control form-control-sm" name="off_route_threshold_meters" id="formOffRouteThreshold" min="0" placeholder="350">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small text-muted mb-1"><?= _t('Stationary window (min)', 'Παράθυρο ακινησίας (λεπτά)') ?></label>
                                <input type="number" class="form-control form-control-sm" name="stationary_window_minutes" id="formStationaryWindow" min="1" placeholder="5">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small text-muted mb-1"><?= _t('Stationary (meters)', 'Ακινησία (μέτρα)') ?></label>
                                <input type="number" class="form-control form-control-sm" name="stationary_threshold_meters" id="formStationaryThreshold" min="0" placeholder="35">
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Preview', 'Προεπισκόπηση') ?></label>
                        <div id="preview" class="p-3 bg-light rounded text-center">
                            <i class="bi bi-flag fs-3 text-primary" id="previewIcon"></i>
                            <br>
                            <span class="badge bg-primary mt-2" id="previewBadge"><?= _t('New Type', 'Νέος Τύπος') ?></span>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i><?= _t('Save', 'Αποθήκευση') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function resetForm() {
    document.getElementById('formAction').value = 'create';
    document.getElementById('formId').value = '';
    document.getElementById('formName').value = '';
    document.getElementById('formDescription').value = '';
    document.getElementById('formColor').value = 'primary';
    document.getElementById('formIcon').value = 'bi-flag';
    document.getElementById('formSortOrder').value = '0';
    document.getElementById('formIsActive').checked = true;
    document.getElementById('formOffRouteThreshold').value = '';
    document.getElementById('formStationaryWindow').value = '';
    document.getElementById('formStationaryThreshold').value = '';
    document.getElementById('modalTitle').textContent = '<?= _t('New Mission Type', 'Νέος Τύπος Αποστολής') ?>';
    updatePreview();
}

function editType(mt) {
    document.getElementById('formAction').value = 'update';
    document.getElementById('formId').value = mt.id;
    document.getElementById('formName').value = mt.name;
    document.getElementById('formDescription').value = mt.description || '';
    document.getElementById('formColor').value = mt.color;
    document.getElementById('formIcon').value = mt.icon || 'bi-flag';
    document.getElementById('formSortOrder').value = mt.sort_order;
    document.getElementById('formIsActive').checked = mt.is_active == 1;
    document.getElementById('formOffRouteThreshold').value = mt.off_route_threshold_meters ?? '';
    document.getElementById('formStationaryWindow').value = mt.stationary_window_minutes ?? '';
    document.getElementById('formStationaryThreshold').value = mt.stationary_threshold_meters ?? '';
    document.getElementById('modalTitle').textContent = '<?= _t('Edit:', 'Επεξεργασία:') ?> ' + mt.name;
    updatePreview();
    new bootstrap.Modal(document.getElementById('typeModal')).show();
}

function updatePreview() {
    const color = document.getElementById('formColor').value;
    const icon = document.getElementById('formIcon').value;
    const name = document.getElementById('formName').value || '<?= _t('New Type', 'Νέος Τύπος') ?>';
    
    const previewIcon = document.getElementById('previewIcon');
    previewIcon.className = 'bi ' + icon + ' fs-3 text-' + color;
    
    const previewBadge = document.getElementById('previewBadge');
    previewBadge.className = 'badge bg-' + color + ' mt-2';
    previewBadge.textContent = name;
}

// Live preview
document.getElementById('formColor')?.addEventListener('change', updatePreview);
document.getElementById('formIcon')?.addEventListener('change', updatePreview);
document.getElementById('formName')?.addEventListener('input', updatePreview);
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
