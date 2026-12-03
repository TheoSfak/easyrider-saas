<?php
/**
 * EasyRide - Certificate Types Management
 */

require_once __DIR__ . '/bootstrap.php';
requireLogin();
requireRole([ROLE_SYSTEM_ADMIN]);

setFlash('info', _t('Certificate types have been removed from EasyRide.', 'Οι τύποι πιστοποιητικών έχουν αφαιρεθεί από το EasyRide.'));
redirect('dashboard.php');

$pageTitle = _t('Certificate Types', 'Τύποι Πιστοποιητικών');

// ─── POST Actions ──────────────────────────────────────────────────────────────
if (isPost()) {
    verifyCsrf();
    $action = post('action');

    if ($action === 'create') {
        $name = trim(post('name'));
        $description = trim(post('description'));
        $validityMonths = post('default_validity_months') !== '' ? (int) post('default_validity_months') : null;
        $isRequired = isset($_POST['is_required']) ? 1 : 0;

        if (!$name) {
            setFlash('error', _t('Name is required.', 'Το όνομα είναι υποχρεωτικό.'));
        } elseif (dbFetchOne("SELECT id FROM certificate_types WHERE name = ?", [$name])) {
            setFlash('error', _t('A certificate type with this name already exists.', 'Υπάρχει ήδη τύπος πιστοποιητικού με αυτό το όνομα.'));
        } else {
            $newId = dbInsert(
                "INSERT INTO certificate_types (name, description, default_validity_months, is_required) VALUES (?, ?, ?, ?)",
                [$name, $description ?: null, $validityMonths, $isRequired]
            );
            logAudit('create_certificate_type', 'certificate_types', $newId);
            setFlash('success', _t('Type <strong>' . h($name) . '</strong> has been added.', 'Ο τύπος <strong>' . h($name) . '</strong> προστέθηκε.'));
        }
        redirect('certificate-types.php');
    }

    if ($action === 'update') {
        $id = (int) post('type_id');
        $name = trim(post('name'));
        $description = trim(post('description'));
        $validityMonths = post('default_validity_months') !== '' ? (int) post('default_validity_months') : null;
        $isRequired = isset($_POST['is_required']) ? 1 : 0;
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        $type = dbFetchOne("SELECT * FROM certificate_types WHERE id = ?", [$id]);
        if (!$type) {
            setFlash('error', _t('Type not found.', 'Ο τύπος δεν βρέθηκε.'));
        } elseif (!$name) {
            setFlash('error', _t('Name is required.', 'Το όνομα είναι υποχρεωτικό.'));
        } elseif (dbFetchOne("SELECT id FROM certificate_types WHERE name = ? AND id != ?", [$name, $id])) {
            setFlash('error', _t('A certificate type with this name already exists.', 'Υπάρχει ήδη τύπος πιστοποιητικού με αυτό το όνομα.'));
        } else {
            dbExecute(
                "UPDATE certificate_types SET name = ?, description = ?, default_validity_months = ?, is_required = ?, is_active = ? WHERE id = ?",
                [$name, $description ?: null, $validityMonths, $isRequired, $isActive, $id]
            );
            logAudit('update_certificate_type', 'certificate_types', $id);
            setFlash('success', _t('Type updated.', 'Ο τύπος ενημερώθηκε.'));
        }
        redirect('certificate-types.php');
    }

    if ($action === 'delete') {
        $id = (int) post('type_id');
        $type = dbFetchOne("SELECT * FROM certificate_types WHERE id = ?", [$id]);
        if (!$type) {
            setFlash('error', _t('Type not found.', 'Ο τύπος δεν βρέθηκε.'));
        } else {
            $certCount = dbFetchValue("SELECT COUNT(*) FROM member_certificates WHERE certificate_type_id = ?", [$id]);
            if ($certCount > 0) {
                setFlash('error', _t('Cannot delete this type because <strong>' . $certCount . '</strong> member certificates use it. Deactivate it instead.', 'Δεν μπορείτε να διαγράψετε αυτόν τον τύπο γιατί υπάρχουν <strong>' . $certCount . '</strong> πιστοποιητικά μελών που τον χρησιμοποιούν. Απενεργοποιήστε τον αντί αυτού.'));
            } else {
                dbExecute("DELETE FROM certificate_types WHERE id = ?", [$id]);
                logAudit('delete_certificate_type', 'certificate_types', $id);
                setFlash('success', _t('Type <strong>' . h($type['name']) . '</strong> has been deleted.', 'Ο τύπος <strong>' . h($type['name']) . '</strong> διαγράφηκε.'));
            }
        }
        redirect('certificate-types.php');
    }
}

// ─── Data ──────────────────────────────────────────────────────────────────────
$types = dbFetchAll(
    "SELECT ct.*, COUNT(vc.id) AS cert_count,
            SUM(CASE WHEN vc.expiry_date IS NOT NULL AND vc.expiry_date < CURDATE() THEN 1 ELSE 0 END) AS expired_count
     FROM certificate_types ct
     LEFT JOIN member_certificates vc ON ct.id = vc.certificate_type_id
     GROUP BY ct.id
     ORDER BY ct.is_active DESC, ct.name"
);

include __DIR__ . '/includes/header.php';
?>

<!-- Page Header -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-1"><i class="bi bi-award me-2"></i><?= _t('Certificate Types', 'Τύποι Πιστοποιητικών') ?></h1>
        <p class="text-muted mb-0"><?= _t('Manage member certificate types', 'Διαχείριση τύπων πιστοποιητικών μελών') ?></p>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModal">
        <i class="bi bi-plus-circle me-1"></i><?= _t('New Type', 'Νέος Τύπος') ?>
    </button>
</div>

<?= showFlash() ?>

<!-- Stats -->
<div class="d-flex gap-3 mb-3">
    <div class="card border-0 bg-primary bg-opacity-10 px-3 py-2">
        <small class="text-muted"><?= _t('Total Types', 'Σύνολο Τύπων') ?></small>
        <div class="fw-bold fs-5"><?= count($types) ?></div>
    </div>
    <div class="card border-0 bg-success bg-opacity-10 px-3 py-2">
        <small class="text-muted"><?= _t('Active', 'Ενεργοί') ?></small>
        <div class="fw-bold fs-5"><?= count(array_filter($types, fn($t) => $t['is_active'])) ?></div>
    </div>
    <div class="card border-0 bg-warning bg-opacity-10 px-3 py-2">
        <small class="text-muted"><?= _t('Required', 'Υποχρεωτικοί') ?></small>
        <div class="fw-bold fs-5"><?= count(array_filter($types, fn($t) => $t['is_required'])) ?></div>
    </div>
</div>

<!-- Types Table -->
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= _t('Type', 'Τύπος') ?></th>
                    <th><?= _t('Description', 'Περιγραφή') ?></th>
                    <th class="text-center"><?= _t('Validity (months)', 'Ισχύς (μήνες)') ?></th>
                    <th class="text-center"><?= _t('Required', 'Υποχρεωτικό') ?></th>
                    <th class="text-center"><?= _t('Status', 'Κατάσταση') ?></th>
                    <th class="text-center"><?= _t('Certificates', 'Πιστοποιητικά') ?></th>
                    <th class="text-end pe-3"><?= _t('Actions', 'Ενέργειες') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($types)): ?>
                    <tr><td colspan="7" class="text-muted text-center py-4"><?= _t('No certificate types found.', 'Δεν υπάρχουν τύποι πιστοποιητικών.') ?></td></tr>
                <?php else: ?>
                    <?php foreach ($types as $t): ?>
                    <tr class="<?= !$t['is_active'] ? 'table-secondary' : '' ?>">
                        <td class="fw-semibold">
                            <i class="bi bi-award me-1 <?= $t['is_required'] ? 'text-danger' : 'text-primary' ?>"></i>
                            <?= h(localizeSeed($t['name'])) ?>
                        </td>
                        <td class="text-muted small"><?= h(!empty($t['description']) ? localizeSeed($t['description']) : '—') ?></td>
                        <td class="text-center">
                            <?php if ($t['default_validity_months']): ?>
                                <span class="badge bg-info"><?= $t['default_validity_months'] ?> <?= _t('months', 'μήνες') ?></span>
                            <?php else: ?>
                                <span class="text-muted"><?= _t('Indefinite', 'Αόριστη') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php if ($t['is_required']): ?>
                                <span class="badge bg-danger"><?= _t('Yes', 'Ναι') ?></span>
                            <?php else: ?>
                                <span class="text-muted"><?= _t('No', 'Όχι') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php if ($t['is_active']): ?>
                                <span class="badge bg-success"><?= _t('Active', 'Ενεργός') ?></span>
                            <?php else: ?>
                                <span class="badge bg-secondary"><?= _t('Inactive', 'Ανενεργός') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php if ($t['cert_count'] > 0): ?>
                                <span class="badge bg-primary"><?= $t['cert_count'] ?></span>
                                <?php if ($t['expired_count'] > 0): ?>
                                    <span class="badge bg-danger" title="<?= _t('Expired', 'Ληγμένα') ?>"><?= $t['expired_count'] ?> <?= _t('exp.', 'ληγμ.') ?></span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-muted small">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end pe-3">
                            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal"
                                    data-bs-target="#editModal<?= $t['id'] ?>" title="<?= _t('Edit', 'Επεξεργασία') ?>">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal"
                                    data-bs-target="#deleteModal<?= $t['id'] ?>" title="<?= _t('Delete', 'Διαγραφή') ?>">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ════ CREATE MODAL ═══════════════════════════════════════════════════════ -->
<div class="modal fade" id="createModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="create">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-plus-circle me-2"></i><?= _t('New Certificate Type', 'Νέος Τύπος Πιστοποιητικού') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><?= _t('Name', 'Όνομα') ?> <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required maxlength="150"
                               placeholder="<?= _t('e.g. BLS/AED', 'π.χ. BLS/AED') ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><?= _t('Description', 'Περιγραφή') ?></label>
                        <textarea name="description" class="form-control" rows="2" 
                                  placeholder="<?= _t('Short description (optional)', 'Σύντομη περιγραφή (προαιρετικό)') ?>"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><?= _t('Validity (months)', 'Ισχύς (μήνες)') ?></label>
                        <input type="number" name="default_validity_months" class="form-control" min="1" max="600"
                               placeholder="<?= _t('Empty = Indefinite validity', 'Κενό = Αόριστη ισχύς') ?>">
                        <div class="form-text"><?= _t('Leave blank if the certificate does not expire (e.g. driving license).', 'Αφήστε κενό αν το πιστοποιητικό δεν λήγει (π.χ. δίπλωμα οδήγησης).') ?></div>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_required" id="createRequired">
                        <label class="form-check-label" for="createRequired">
                            <?= _t('Required certificate', 'Υποχρεωτικό πιστοποιητικό') ?>
                        </label>
                        <div class="form-text"><?= _t('Will be shown as "missing" for members who do not have it.', 'Θα εμφανίζεται ως «ελλείπον» σε μέλη που δεν το έχουν.') ?></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-plus-circle me-1"></i><?= _t('Add', 'Προσθήκη') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ════ EDIT & DELETE MODALS (per type) ════════════════════════════════════ -->
<?php foreach ($types as $t): ?>
<div class="modal fade" id="editModal<?= $t['id'] ?>" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="type_id" value="<?= $t['id'] ?>">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-pencil me-2"></i><?= _t('Edit Type', 'Επεξεργασία Τύπου') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><?= _t('Name', 'Όνομα') ?> <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required maxlength="150"
                               value="<?= h($t['name']) ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><?= _t('Description', 'Περιγραφή') ?></label>
                        <textarea name="description" class="form-control" rows="2"><?= h($t['description'] ?? '') ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><?= _t('Validity (months)', 'Ισχύς (μήνες)') ?></label>
                        <input type="number" name="default_validity_months" class="form-control" min="1" max="600"
                               value="<?= h($t['default_validity_months'] ?? '') ?>">
                        <div class="form-text"><?= _t('Empty = indefinite validity', 'Κενό = αόριστη ισχύς') ?></div>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="is_required" id="editRequired<?= $t['id'] ?>"
                               <?= $t['is_required'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="editRequired<?= $t['id'] ?>"><?= _t('Required certificate', 'Υποχρεωτικό πιστοποιητικό') ?></label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_active" id="editActive<?= $t['id'] ?>"
                               <?= $t['is_active'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="editActive<?= $t['id'] ?>"><?= _t('Active', 'Ενεργός') ?></label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i><?= _t('Save', 'Αποθήκευση') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="deleteModal<?= $t['id'] ?>" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="type_id" value="<?= $t['id'] ?>">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="bi bi-exclamation-triangle me-2"></i><?= _t('Delete Type', 'Διαγραφή Τύπου') ?></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p><?= _t('You are about to delete type', 'Πρόκειται να διαγράψετε τον τύπο') ?> <strong><?= h($t['name']) ?></strong>.</p>
                    <?php if ($t['cert_count'] > 0): ?>
                    <div class="alert alert-warning">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        <?= _t('There are <strong>' . $t['cert_count'] . '</strong> member certificates of this type. Deletion will not be allowed. You can deactivate it instead.', 'Υπάρχουν <strong>' . $t['cert_count'] . ' πιστοποιητικά</strong> μελών με αυτόν τον τύπο. Η διαγραφή δεν θα επιτραπεί. Μπορείτε να τον απενεργοποιήσετε.') ?>
                    </div>
                    <?php else: ?>
                    <p class="text-muted"><?= _t('There are no member certificates with this type.', 'Δεν υπάρχουν πιστοποιητικά μελών με αυτόν τον τύπο.') ?></p>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-danger" <?= $t['cert_count'] > 0 ? 'disabled' : '' ?>>
                        <i class="bi bi-trash me-1"></i><?= _t('Delete', 'Διαγραφή') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endforeach; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
