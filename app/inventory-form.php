<?php
/**
 * EasyRide - Inventory Item Create/Edit Form
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/inventory-functions.php';
requireLogin();
requireModuleEnabled('inventory_nav_enabled');
requireInventoryTables();
if (isTraineeRescuer()) {
    setFlash('error', _t('You do not have access to this page.', 'Δεν έχετε πρόσβαση σε αυτή τη σελίδα.'));
    redirect('dashboard.php');
}

// Only admins can create/edit inventory items
if (!canManageInventory()) {
    setFlash('error', _t('You do not have permission to access this page.', 'Δεν έχετε δικαίωμα πρόσβασης.'));
    redirect('inventory.php');
}

$id      = get('id');
$cloneId = get('clone_id');
$isEdit  = !empty($id) && empty($cloneId);
$isClone = !empty($cloneId);
$pageTitle = $isEdit
    ? _t('Edit Item', 'Επεξεργασία Υλικού')
    : ($isClone ? _t('Clone Item', 'Κλωνοποίηση Υλικού') : _t('New Item', 'Νέο Υλικό'));

$user = getCurrentUser();

// Fetch item for editing or cloning
$item = null;
if ($isEdit) {
    $item = getInventoryItem($id);
    if (!$item) {
        setFlash('error', _t('Item not found.', 'Το υλικό δεν βρέθηκε.'));
        redirect('inventory.php');
    }
} elseif ($isClone) {
    $sourceItem = getInventoryItem($cloneId);
    if (!$sourceItem) {
        setFlash('error', _t('Item to clone not found.', 'Το υλικό προς κλωνοποίηση δεν βρέθηκε.'));
        redirect('inventory.php');
    }
    // Pre-fill $item with source data but clear barcode/booking fields
    $item = $sourceItem;
    $item['barcode'] = '';
    $item['status']  = 'available';
}

// Data for dropdowns
$categories = getInventoryCategories();
$locations  = getInventoryLocations();

$errors = [];

// Handle POST
if (isPost()) {
    verifyCsrf();

    $action = post('action');

    // Delete action
    if ($action === 'delete' && $isEdit) {
        // Soft delete
        dbExecute("UPDATE inventory_items SET is_active = 0 WHERE id = ?", [$id]);
        logAudit('inventory_delete', 'inventory_items', $id);
        setFlash('success', _t('Item deleted successfully.', 'Το υλικό διαγράφηκε επιτυχώς.'));
        redirect('inventory.php');
    }

    // Save action (create/edit)
    // Parse dd/mm/yyyy → YYYY-MM-DD for MySQL
    $regDateRaw = trim(post('registration_date'));
    $regDateSql = null;
    if ($regDateRaw && preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $regDateRaw, $m)) {
        $regDateSql = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    }

    $data = [
        'barcode'              => trim(post('barcode')),
        'name'                 => trim(post('name')),
        'registration_date'    => $regDateSql,
        'registration_number'  => trim(post('registration_number')) ?: null,
        'description'          => post('description'),
        'category_id'          => post('category_id') ?: null,
        'location_id'          => post('location_id') ?: null,
        'location_notes'       => post('location_notes'),
        'status'               => post('status', 'available'),
        'condition_notes'      => post('condition_notes'),
        'quantity'             => max(1, (int)post('quantity', 1)),
    ];

    // Validation
    if (empty($data['name'])) {
        $errors[] = _t('Name is required.', 'Το όνομα είναι υποχρεωτικό.');
    }

    // Barcode validation
    $barcodeError = validateBarcode($data['barcode'], $isEdit ? $id : null);
    if ($barcodeError) {
        $errors[] = $barcodeError;
    }

    if (empty($errors)) {
        try {
            if ($isEdit) {
                dbExecute("
                    UPDATE inventory_items SET
                        barcode = ?, name = ?, registration_date = ?, registration_number = ?,
                        description = ?, category_id = ?,
                        location_id = ?, location_notes = ?,
                        status = ?, condition_notes = ?, quantity = ?, updated_at = NOW()
                    WHERE id = ?
                ", [
                    $data['barcode'], $data['name'], $data['registration_date'], $data['registration_number'],
                    $data['description'], $data['category_id'],
                    $data['location_id'], $data['location_notes'],
                    $data['status'], $data['condition_notes'], $data['quantity'], $id
                ]);

                logAudit('inventory_update', 'inventory_items', $id);
                setFlash('success', _t('Item updated successfully.', 'Το υλικό ενημερώθηκε επιτυχώς.'));
            } else {
                $newId = dbInsert("
                    INSERT INTO inventory_items
                        (barcode, name, registration_date, registration_number,
                         description, category_id, location_id,
                         location_notes, status, condition_notes, quantity, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ", [
                    $data['barcode'], $data['name'], $data['registration_date'], $data['registration_number'],
                    $data['description'], $data['category_id'],
                    $data['location_id'], $data['location_notes'],
                    $data['status'], $data['condition_notes'], $data['quantity'], $user['id']
                ]);

                logAudit('inventory_create', 'inventory_items', $newId);
                setFlash('success', _t('Item created successfully.', 'Το υλικό δημιουργήθηκε επιτυχώς.'));
                redirect('inventory-view.php?id=' . $newId);
            }

            redirect('inventory.php');
        } catch (Exception $e) {
            $errors[] = _t('Save error: ', 'Σφάλμα αποθήκευσης: ') . $e->getMessage();
        }
    }
}

// Generate barcode suggestion for new items
$suggestedBarcode = '';
if (!$isEdit) {
    $suggestedBarcode = generateInventoryBarcode();
}
// For clone: override the suggested barcode in the item array
if ($isClone) {
    $item['barcode'] = $suggestedBarcode;
}

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0">
        <i class="bi bi-<?= $isClone ? 'copy' : 'box-seam' ?> me-2"></i><?= h($pageTitle) ?>
        <?php if ($isClone): ?>
            <small class="text-muted fs-6 fw-normal ms-2"><?= _t('from:', 'από:') ?> <?= h($sourceItem['name']) ?></small>
        <?php endif; ?>
    </h1>
    <a href="<?= $isEdit ? 'inventory-view.php?id=' . $id : ($isClone ? 'inventory-view.php?id=' . $cloneId : 'inventory.php') ?>" class="btn btn-outline-secondary">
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

<form method="post" action="">
    <?= csrfField() ?>

    <div class="row">
        <!-- Left Column: Main Info -->
        <div class="col-lg-8">
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><?= _t('Basic Information', 'Βασικές Πληροφορίες') ?></h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="barcode" class="form-label">Barcode *</label>
                            <div class="input-group">
                                <input type="text" class="form-control" id="barcode" name="barcode"
                                       value="<?= h($item['barcode'] ?? post('barcode', $suggestedBarcode)) ?>" 
                                       required pattern="[A-Za-z0-9\-_]{3,50}">
                                <?php if (!$isEdit): ?>
                                    <button type="button" class="btn btn-outline-secondary" id="btnGenerateBarcode" title="<?= _t('Generate barcode', 'Δημιουργία barcode') ?>">
                                        <i class="bi bi-arrow-clockwise"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                            <small class="form-text text-muted"><?= _t('3-50 characters: letters, numbers, -, _', '3-50 χαρακτήρες: γράμματα, αριθμοί, -, _') ?></small>
                        </div>
                        <div class="col-md-8 mb-3">
                            <label for="name" class="form-label"><?= _t('Name', 'Όνομα') ?> *</label>
                            <input type="text" class="form-control" id="name" name="name"
                                   value="<?= h($item['name'] ?? post('name')) ?>" required>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="registration_date" class="form-label"><?= _t('Registration Date', 'Ημ/νία Εγγραφής') ?></label>
                            <input type="text" class="form-control" id="registration_date" name="registration_date"
                                   value="<?= h(!empty($item['registration_date']) ? date('d/m/Y', strtotime($item['registration_date'])) : post('registration_date')) ?>"
                                   placeholder="<?= _t('dd/mm/yyyy', 'ηη/μμ/εεεε') ?>" maxlength="10">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="registration_number" class="form-label"><?= _t('Reg. No. (Registry Number)', 'Α.Μ (Αριθμός Μητρώου)') ?></label>
                            <input type="text" class="form-control" id="registration_number" name="registration_number"
                                   value="<?= h($item['registration_number'] ?? post('registration_number')) ?>"
                                   placeholder="<?= _t('e.g. 12345', 'π.χ. 12345') ?>">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="description" class="form-label"><?= _t('Description', 'Περιγραφή') ?></label>
                        <textarea class="form-control" id="description" name="description" rows="3"
                        ><?= h($item['description'] ?? post('description')) ?></textarea>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="category_id" class="form-label"><?= _t('Category', 'Κατηγορία') ?></label>
                            <select class="form-select" id="category_id" name="category_id">
                                <option value="">-- <?= _t('Select', 'Επιλέξτε') ?> --</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>" <?= ($item['category_id'] ?? post('category_id')) == $cat['id'] ? 'selected' : '' ?>>
                                        <?= $cat['icon'] ?> <?= h(localizeSeed($cat['name'])) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="quantity" class="form-label"><?= _t('Quantity', 'Ποσότητα') ?></label>
                            <input type="number" class="form-control" id="quantity" name="quantity"
                                   value="<?= h($item['quantity'] ?? post('quantity', 1)) ?>" min="1">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="status" class="form-label"><?= _t('Status', 'Κατάσταση') ?></label>
                            <select class="form-select" id="status" name="status">
                                <?php foreach (getLocalizedInventoryStatusLabels() as $key => $label): ?>
                                    <option value="<?= $key ?>" <?= ($item['status'] ?? post('status', 'available')) === $key ? 'selected' : '' ?>>
                                        <?= h($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><?= _t('Location', 'Τοποθεσία') ?></h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="location_id" class="form-label"><?= _t('Warehouse / Location', 'Αποθήκη / Τοποθεσία') ?></label>
                            <select class="form-select" id="location_id" name="location_id">
                                <option value="">-- <?= _t('Select', 'Επιλέξτε') ?> --</option>
                                <?php foreach ($locations as $loc): ?>
                                    <option value="<?= $loc['id'] ?>" <?= ($item['location_id'] ?? post('location_id')) == $loc['id'] ? 'selected' : '' ?>>
                                        <?= h(localizeSeed($loc['name'])) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="location_notes" class="form-label"><?= _t('Position Details', 'Λεπτομέρειες Θέσης') ?></label>
                            <input type="text" class="form-control" id="location_notes" name="location_notes"
                                   value="<?= h($item['location_notes'] ?? post('location_notes')) ?>"
                                   placeholder="<?= _t('e.g. Shelf A1, 2nd floor', 'π.χ. Ράφι Α1, 2ος όροφος') ?>">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Column: Meta & Actions -->
        <div class="col-lg-4">
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><?= _t('Item Condition', 'Κατάσταση Υλικού') ?></h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="condition_notes" class="form-label"><?= _t('Condition Notes', 'Σημειώσεις Κατάστασης') ?></label>
                        <textarea class="form-control" id="condition_notes" name="condition_notes" rows="3"
                        ><?= h($item['condition_notes'] ?? post('condition_notes')) ?></textarea>
                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-body d-grid gap-2">
                    <button type="submit" class="btn btn-primary btn-lg">
                        <i class="bi bi-check-lg me-1"></i>
                        <?= $isEdit ? _t('Save Changes', 'Αποθήκευση Αλλαγών') : ($isClone ? _t('Create Clone', 'Δημιουργία Κλώνου') : _t('Create Item', 'Δημιουργία Υλικού')) ?>
                    </button>
                    <a href="<?= $isEdit ? 'inventory-view.php?id=' . $id : 'inventory.php' ?>" class="btn btn-outline-secondary">
                        <?= _t('Cancel', 'Ακύρωση') ?>
                    </a>
                </div>
            </div>

            <?php if ($isEdit): ?>
            <div class="card border-danger">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0"><?= _t('Danger Zone', 'Επικίνδυνη Ζώνη') ?></h5>
                </div>
                <div class="card-body">
                    <p class="text-muted small"><?= _t('Deleting an item is irreversible.', 'Η διαγραφή υλικού είναι μη αναστρέψιμη.') ?></p>
                    <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#deleteModal">
                        <i class="bi bi-trash me-1"></i><?= _t('Delete Item', 'Διαγραφή Υλικού') ?>
                    </button>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</form>

<?php if ($isEdit): ?>
<!-- Delete Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><?= _t('Confirm Deletion', 'Επιβεβαίωση Διαγραφής') ?></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p><?= _t('Are you sure you want to delete item', 'Είστε σίγουροι ότι θέλετε να διαγράψετε το υλικό') ?> <strong><?= h($item['name']) ?></strong> (<?= h($item['barcode']) ?>)<?= _t('?', ';') ?></p>
                    <?php
                    $activeBookings = dbFetchValue("SELECT COUNT(*) FROM inventory_bookings WHERE item_id = ? AND status = 'active'", [$id]);
                    if ($activeBookings > 0):
                    ?>
                        <div class="alert alert-warning">
                            <i class="bi bi-exclamation-triangle me-1"></i>
                            <?= _t('This item has ' . $activeBookings . ' active checkout(s)!', 'Αυτό το υλικό έχει ' . $activeBookings . ' ενεργή/ές χρέωση/εις!') ?>
                        </div>
                    <?php endif; ?>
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

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Auto-generate barcode button
    const btnGenerate = document.getElementById('btnGenerateBarcode');
    if (btnGenerate) {
        btnGenerate.addEventListener('click', function() {
            // Simple client-side generation (server will validate)
            const prefix = <?= json_encode(getSetting('inventory_barcode_prefix', 'EZR')) ?>;
            const random = Math.floor(Math.random() * 999999).toString().padStart(6, '0');
            document.getElementById('barcode').value = prefix + random;
        });
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
