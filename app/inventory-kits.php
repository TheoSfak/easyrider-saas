<?php
/**
 * EasyRide - Inventory Kits List
 * Λίστα με τα Σετ Εξοπλισμού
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

$pageTitle = _t('Equipment Kits', 'Σετ Εξοπλισμού');

// Handle Delete
if (isPost() && post('action') === 'delete') {
    verifyCsrf();
    if (!isAdmin()) {
        setFlash('error', _t('You do not have permission to delete kits.', 'Δεν έχετε δικαίωμα διαγραφής σετ.'));
        redirect('inventory-kits.php');
    }
    
    $id = (int)post('id');
    $res = deleteInventoryKit($id);
    if ($res['success']) {
        setFlash('success', _t('Kit deleted successfully.', 'Το σετ διαγράφηκε επιτυχώς.'));
    } else {
        setFlash('error', $res['error']);
    }
    redirect('inventory-kits.php');
}

// Fetch all kits with item counts
$kits = dbFetchAll("
    SELECT k.*, u.name as creator_name,
           (SELECT COUNT(*) FROM inventory_kit_items WHERE kit_id = k.id) as item_count
    FROM inventory_kits k
    LEFT JOIN users u ON k.created_by = u.id
    ORDER BY k.name
");

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0">
        <i class="bi bi-briefcase me-2"></i><?= h($pageTitle) ?>
    </h1>
    <?php if (isAdmin()): ?>
    <a href="inventory-kit-form.php" class="btn btn-primary">
        <i class="bi bi-plus-lg me-1"></i><?= _t('New Kit', 'Νέο Σετ') ?>
    </a>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th><?= _t('Kit Name', 'Όνομα Σετ') ?></th>
                        <th>Barcode</th>
                        <th><?= _t('Items Count', 'Πλήθος Υλικών') ?></th>
                        <th><?= _t('Creator', 'Δημιουργός') ?></th>
                        <th class="text-end"><?= _t('Actions', 'Ενέργειες') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($kits)): ?>
                    <tr>
                        <td colspan="5" class="text-center py-4 text-muted">
                            <?= _t('No equipment kits found.', 'Δεν βρέθηκαν σετ εξοπλισμού.') ?>
                        </td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($kits as $k): ?>
                        <tr>
                            <td>
                                <strong><?= h($k['name']) ?></strong>
                                <?php if ($k['description']): ?>
                                    <br><small class="text-muted"><?= h($k['description']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge bg-secondary font-monospace"><?= h($k['barcode']) ?></span></td>
                            <td>
                                <span class="badge bg-info text-dark"><?= $k['item_count'] ?> <?= _t('items', 'υλικά') ?></span>
                            </td>
                            <td><small class="text-muted"><?= h($k['creator_name']) ?></small></td>
                            <td class="text-end">
                                <a href="inventory-book.php?kit_id=<?= $k['id'] ?>" class="btn btn-sm btn-success" title="<?= _t('Check Out Kit', 'Χρέωση Σετ') ?>">
                                    <i class="bi bi-upc-scan"></i>
                                </a>
                                <?php if (isAdmin()): ?>
                                <a href="inventory-label.php?kit_id=<?= $k['id'] ?>" class="btn btn-sm btn-outline-secondary" title="<?= _t('Print Label', 'Εκτύπωση Ετικέτας') ?>" target="_blank">
                                    <i class="bi bi-printer"></i>
                                </a>
                                <a href="inventory-kit-form.php?id=<?= $k['id'] ?>" class="btn btn-sm btn-outline-primary" title="<?= _t('Edit', 'Επεξεργασία') ?>">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <button type="button" class="btn btn-sm btn-outline-danger" 
                                        data-bs-toggle="modal" data-bs-target="#deleteModal-<?= $k['id'] ?>" title="<?= _t('Delete', 'Διαγραφή') ?>">
                                    <i class="bi bi-trash"></i>
                                </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        
                        <!-- Delete Modal -->
                        <?php if (isAdmin()): ?>
                        <div class="modal fade" id="deleteModal-<?= $k['id'] ?>" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header bg-danger text-white">
                                        <h5 class="modal-title"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= _t('Delete Kit', 'Διαγραφή Σετ') ?></h5>
                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        <?= _t('Are you sure you want to delete kit', 'Είστε σίγουροι ότι θέλετε να διαγράψετε το σετ') ?> <strong><?= h($k['name']) ?></strong><?= _t('?', ';') ?>
                                        <br><br>
                                        <small class="text-muted"><?= _t('The items inside it will <strong>not</strong> be deleted from inventory.', 'Τα υλικά που περιέχει <strong>δεν</strong> θα διαγραφούν από την αποθήκη.') ?></small>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                                        <form method="post" class="d-inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= $k['id'] ?>">
                                            <button type="submit" class="btn btn-danger"><?= _t('Delete', 'Διαγραφή') ?></button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>