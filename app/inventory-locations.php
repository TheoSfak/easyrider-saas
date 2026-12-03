<?php
/**
 * EasyRide - Inventory Locations Management
 * Admin page to manage inventory locations (physical positions within warehouses).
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

if (!canManageInventory()) {
    setFlash('error', _t('You do not have permission to access this page.', 'Δεν έχετε δικαίωμα πρόσβασης.'));
    redirect('inventory.php');
}

$pageTitle = _t('Item Locations', 'Τοποθεσίες Υλικών');

// Location types
$locationTypes = [
    'warehouse' => _t('Warehouse', 'Αποθήκη'),
    'vehicle'   => _t('Vehicle', 'Όχημα'),
    'room'      => _t('Room', 'Δωμάτιο'),
    'other'     => _t('Other', 'Άλλο'),
];

// Handle POST actions
if (isPost()) {
    verifyCsrf();
    $action = post('action');

    if ($action === 'create') {
        $name         = trim(post('name'));
        $locationType = post('location_type', 'warehouse');
        $address      = trim(post('address'));
        $capacity     = post('capacity') ? (int)post('capacity') : null;
        $notes        = trim(post('notes'));

        if (empty($name)) {
            setFlash('error', _t('Location name is required.', 'Το όνομα τοποθεσίας είναι υποχρεωτικό.'));
        } else {
            try {
                dbInsert("
                    INSERT INTO inventory_locations (name, location_type, address, capacity, notes)
                    VALUES (?, ?, ?, ?, ?)
                ", [$name, $locationType, $address, $capacity, $notes]);
                logAudit('inventory_location_create', 'inventory_locations', 0);
                setFlash('success', _t('Location created: ', 'Η τοποθεσία δημιουργήθηκε: ') . $name);
            } catch (Exception $e) {
                setFlash('error', _t('Error creating location.', 'Σφάλμα δημιουργίας τοποθεσίας.'));
            }
        }
        redirect('inventory-locations.php');
    }

    if ($action === 'update') {
        $locId        = (int)post('location_id');
        $name         = trim(post('name'));
        $locationType = post('location_type', 'warehouse');
        $address      = trim(post('address'));
        $capacity     = post('capacity') ? (int)post('capacity') : null;
        $notes        = trim(post('notes'));

        if (empty($name)) {
            setFlash('error', _t('Location name is required.', 'Το όνομα τοποθεσίας είναι υποχρεωτικό.'));
        } else {
            try {
                dbExecute("
                    UPDATE inventory_locations
                    SET name = ?, location_type = ?, address = ?, capacity = ?, notes = ?
                    WHERE id = ?
                ", [$name, $locationType, $address, $capacity, $notes, $locId]);
                logAudit('inventory_location_update', 'inventory_locations', $locId);
                setFlash('success', _t('Location updated.', 'Η τοποθεσία ενημερώθηκε.'));
            } catch (Exception $e) {
                setFlash('error', _t('Error updating location.', 'Σφάλμα ενημέρωσης τοποθεσίας.'));
            }
        }
        redirect('inventory-locations.php');
    }

    if ($action === 'toggle') {
        $locId    = (int)post('location_id');
        $isActive = (int)post('is_active');
        dbExecute("UPDATE inventory_locations SET is_active = ? WHERE id = ?", [$isActive, $locId]);
        logAudit('inventory_location_toggle', 'inventory_locations', $locId);
        setFlash('success', $isActive ? _t('Location activated.', 'Η τοποθεσία ενεργοποιήθηκε.') : _t('Location deactivated.', 'Η τοποθεσία απενεργοποιήθηκε.'));
        redirect('inventory-locations.php');
    }

    if ($action === 'delete') {
        $locId = (int)post('location_id');
        // Check if location has active items
        $itemCount = (int)dbFetchValue("SELECT COUNT(*) FROM inventory_items WHERE location_id = ? AND is_active = 1", [$locId]);
        if ($itemCount > 0) {
            setFlash('error', _t('Cannot delete location because it contains ' . $itemCount . ' active items. Move them first.', 'Δεν μπορεί να διαγραφεί η τοποθεσία γιατί περιέχει ' . $itemCount . ' ενεργά υλικά. Μετακινήστε τα πρώτα.'));
        } else {
            $loc = dbFetchOne("SELECT name FROM inventory_locations WHERE id = ?", [$locId]);
            dbExecute("DELETE FROM inventory_locations WHERE id = ?", [$locId]);
            logAudit('inventory_location_delete', 'inventory_locations', $locId);
            setFlash('success', _t('Location "' . ($loc['name'] ?? '') . '" deleted.', 'Η τοποθεσία «' . ($loc['name'] ?? '') . '» διαγράφηκε.'));
        }
        redirect('inventory-locations.php');
    }
}

// Fetch all locations (including inactive for admin)
$locations = dbFetchAll("
    SELECT l.*,
           (SELECT COUNT(*) FROM inventory_items i WHERE i.location_id = l.id AND i.is_active = 1) AS item_count
    FROM inventory_locations l
    ORDER BY l.name
");

// Editing mode
$editId  = (int)get('edit', 0);
$editLoc = null;
if ($editId) {
    foreach ($locations as $loc) {
        if ($loc['id'] == $editId) {
            $editLoc = $loc;
            break;
        }
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0">
        <i class="bi bi-geo-alt me-2"></i><?= h($pageTitle) ?>
    </h1>
    <a href="inventory.php" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i><?= _t('Items', 'Υλικά') ?>
    </a>
</div>

<?= showFlash() ?>

<div class="row">
    <!-- Left: Locations Table -->
    <div class="col-lg-8">
        <?php if (empty($locations)): ?>
            <div class="card">
                <div class="card-body text-center py-5">
                    <i class="bi bi-geo-alt text-muted" style="font-size: 3rem;"></i>
                    <p class="text-muted mt-3"><?= _t('No locations found. Create one.', 'Δεν υπάρχουν τοποθεσίες. Δημιουργήστε μία.') ?></p>
                </div>
            </div>
        <?php else: ?>
            <div class="card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th><?= _t('Location', 'Τοποθεσία') ?></th>
                                    <th><?= _t('Type', 'Τύπος') ?></th>
                                    <th class="text-center"><?= _t('Items', 'Υλικά') ?></th>
                                    <th><?= _t('Status', 'Κατάσταση') ?></th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($locations as $loc): ?>
                                    <tr class="<?= !$loc['is_active'] ? 'table-secondary' : '' ?>">
                                        <td>
                                            <strong><?= h(localizeSeed($loc['name'])) ?></strong>
                                            <?php if ($loc['address']): ?>
                                                <br><small class="text-muted"><i class="bi bi-pin-map me-1"></i><?= h($loc['address']) ?></small>
                                            <?php endif; ?>
                                            <?php if ($loc['notes']): ?>
                                                <br><small class="text-muted"><?= h(localizeSeed($loc['notes'])) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php
                                            $typeIcons = ['warehouse' => 'bi-building', 'vehicle' => 'bi-truck', 'room' => 'bi-door-open', 'other' => 'bi-pin-map'];
                                            $typeIcon = $typeIcons[$loc['location_type']] ?? 'bi-pin-map';
                                            ?>
                                            <span class="badge bg-secondary">
                                                <i class="bi <?= $typeIcon ?> me-1"></i><?= h($locationTypes[$loc['location_type']] ?? $loc['location_type']) ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-primary"><?= $loc['item_count'] ?></span>
                                        </td>
                                        <td>
                                            <?php if ($loc['is_active']): ?>
                                                <span class="badge bg-success"><?= _t('Active', 'Ενεργή') ?></span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary"><?= _t('Inactive', 'Ανενεργή') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <div class="btn-group btn-group-sm">
                                                <a href="?edit=<?= $loc['id'] ?>" class="btn btn-outline-secondary" title="<?= _t('Edit', 'Επεξεργασία') ?>">
                                                    <i class="bi bi-pencil"></i>
                                                </a>
                                                <form method="post" class="d-inline">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="toggle">
                                                    <input type="hidden" name="location_id" value="<?= $loc['id'] ?>">
                                                    <input type="hidden" name="is_active" value="<?= $loc['is_active'] ? 0 : 1 ?>">
                                                    <button type="submit" class="btn btn-outline-<?= $loc['is_active'] ? 'warning' : 'success' ?>"
                                                            title="<?= $loc['is_active'] ? _t('Deactivate', 'Απενεργοποίηση') : _t('Activate', 'Ενεργοποίηση') ?>"
                                                            onclick="return confirm(<?= h(json_encode($loc['is_active'] ? _t('Deactivate location?', 'Απενεργοποίηση τοποθεσίας;') : _t('Activate location?', 'Ενεργοποίηση τοποθεσίας;'))) ?>)">
                                                        <i class="bi bi-<?= $loc['is_active'] ? 'pause' : 'play' ?>"></i>
                                                    </button>
                                                </form>
                                                <?php
                                                $delMsg = _t('Delete location "' . $loc['name'] . '"?', 'Διαγραφή τοποθεσίας «' . $loc['name'] . '»;')
                                                    . "\n"
                                                    . ($loc['item_count'] > 0
                                                        ? _t('Contains ' . $loc['item_count'] . ' items!', 'Περιέχει ' . $loc['item_count'] . ' υλικά!')
                                                        : _t('Contains no items.', 'Δεν περιέχει υλικά.'));
                                                ?>
                                                <form method="post" class="d-inline">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="location_id" value="<?= $loc['id'] ?>">
                                                    <button type="submit" class="btn btn-outline-danger"
                                                            title="<?= _t('Delete', 'Διαγραφή') ?>"
                                                            onclick="return confirm(<?= h(json_encode($delMsg)) ?>)">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Right: Create / Edit Form -->
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header bg-success text-white">
                <h5 class="mb-0">
                    <i class="bi bi-<?= $editLoc ? 'pencil' : 'plus-lg' ?> me-1"></i>
                    <?= $editLoc ? _t('Edit Location', 'Επεξεργασία Τοποθεσίας') : _t('New Location', 'Νέα Τοποθεσία') ?>
                </h5>
            </div>
            <div class="card-body">
                <form method="post">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="<?= $editLoc ? 'update' : 'create' ?>">
                    <?php if ($editLoc): ?>
                        <input type="hidden" name="location_id" value="<?= $editLoc['id'] ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label"><?= _t('Location Name', 'Όνομα Τοποθεσίας') ?> *</label>
                        <input type="text" class="form-control" name="name" required
                               value="<?= h($editLoc['name'] ?? '') ?>"
                               placeholder="<?= _t('e.g. Main Warehouse, Vehicle ABC-1234', 'π.χ. Κεντρική Αποθήκη, Όχημα ΑΒΓ-1234') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label"><?= _t('Type', 'Τύπος') ?></label>
                        <select class="form-select" name="location_type">
                            <?php foreach ($locationTypes as $key => $label): ?>
                                <option value="<?= $key ?>" <?= ($editLoc['location_type'] ?? 'warehouse') === $key ? 'selected' : '' ?>>
                                    <?= h($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label"><?= _t('Address', 'Διεύθυνση') ?></label>
                        <input type="text" class="form-control" name="address"
                               value="<?= h($editLoc['address'] ?? '') ?>"
                               placeholder="<?= _t('e.g. 120 Knossou Ave, Heraklion', 'π.χ. Λεωφ. Κνωσού 120, Ηράκλειο') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label"><?= _t('Capacity', 'Χωρητικότητα') ?></label>
                        <input type="number" class="form-control" name="capacity" min="0"
                               value="<?= h($editLoc['capacity'] ?? '') ?>"
                               placeholder="<?= _t('Maximum number of items', 'Μέγιστος αριθμός υλικών') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label"><?= _t('Notes', 'Σημειώσεις') ?></label>
                        <textarea class="form-control" name="notes" rows="2"
                                  placeholder="<?= _t('e.g. 2nd floor, shelf A1', 'Π.χ. 2ος όροφος, ράφι Α1') ?>"><?= h($editLoc['notes'] ?? '') ?></textarea>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-success flex-fill">
                            <i class="bi bi-check-lg me-1"></i><?= $editLoc ? _t('Update', 'Ενημέρωση') : _t('Create', 'Δημιουργία') ?>
                        </button>
                        <?php if ($editLoc): ?>
                            <a href="inventory-locations.php" class="btn btn-outline-secondary"><?= _t('Cancel', 'Ακύρωση') ?></a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
