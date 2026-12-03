<?php
/**
 * EasyRide - Skills & Categories Management
 */

require_once __DIR__ . '/bootstrap.php';
requireLogin();

setFlash('info', _t('Skills have been removed from EasyRide.', 'Οι δεξιότητες έχουν αφαιρεθεί από το EasyRide.'));
redirect('dashboard.php');

requirePermission('skills_manage');

$pageTitle = _t('Skills Management', 'Διαχείριση Δεξιοτήτων');
$user = getCurrentUser();

// ─── POST Actions ──────────────────────────────────────────────────────────────
if (isPost()) {
    verifyCsrf();
    $action = post('action');

    // ════ CATEGORY ACTIONS ══════════════════════════════════════════════════

    if ($action === 'create_category') {
        $name = trim(post('cat_name'));
        if (!$name) {
            setFlash('error', _t('Category name is required.', 'Το όνομα κατηγορίας είναι υποχρεωτικό.'));
        } elseif (dbFetchOne("SELECT id FROM skill_categories WHERE name = ?", [$name])) {
            setFlash('error', _t('A category with this name already exists.', 'Υπάρχει ήδη κατηγορία με αυτό το όνομα.'));
        } else {
            $newId = dbInsert("INSERT INTO skill_categories (name) VALUES (?)", [$name]);
            logAudit('create_skill_category', 'skill_categories', $newId);
            setFlash('success', _t('Category <strong>' . h($name) . '</strong> added.', 'Η κατηγορία <strong>' . h($name) . '</strong> προστέθηκε.'));
        }
        redirect('skills.php');
    }

    if ($action === 'update_category') {
        $id      = (int) post('cat_id');
        $newName = trim(post('cat_name'));
        $cat     = dbFetchOne("SELECT * FROM skill_categories WHERE id = ?", [$id]);
        if (!$cat) {
            setFlash('error', _t('Category not found.', 'Η κατηγορία δεν βρέθηκε.'));
        } elseif (!$newName) {
            setFlash('error', _t('Category name is required.', 'Το όνομα κατηγορίας είναι υποχρεωτικό.'));
        } elseif (dbFetchOne("SELECT id FROM skill_categories WHERE name = ? AND id != ?", [$newName, $id])) {
            setFlash('error', _t('A category with this name already exists.', 'Υπάρχει ήδη κατηγορία με αυτό το όνομα.'));
        } else {
            dbExecute("UPDATE skill_categories SET name = ? WHERE id = ?", [$newName, $id]);
            dbExecute("UPDATE skills SET category = ? WHERE category = ?", [$newName, $cat['name']]);
            logAudit('update_skill_category', 'skill_categories', $id);
            setFlash('success', _t('Category renamed to <strong>' . h($newName) . '</strong>.', 'Η κατηγορία μετονομάστηκε σε <strong>' . h($newName) . '</strong>.'));
        }
        redirect('skills.php');
    }

    if ($action === 'delete_category') {
        $id  = (int) post('cat_id');
        $cat = dbFetchOne("SELECT * FROM skill_categories WHERE id = ?", [$id]);
        if (!$cat) {
            setFlash('error', _t('Category not found.', 'Η κατηγορία δεν βρέθηκε.'));
        } else {
            dbExecute("UPDATE skills SET category = NULL WHERE category = ?", [$cat['name']]);
            dbExecute("DELETE FROM skill_categories WHERE id = ?", [$id]);
            logAudit('delete_skill_category', 'skill_categories', $id);
            setFlash('success', _t('Category <strong>' . h($cat['name']) . '</strong> deleted.', 'Η κατηγορία <strong>' . h($cat['name']) . '</strong> διαγράφηκε.'));
        }
        redirect('skills.php');
    }

    // ════ SKILL ACTIONS ══════════════════════════════════════════════════════

    if ($action === 'create_skill') {
        $name    = trim(post('name'));
        $catId   = (int) post('category_id') ?: null;
        $catName = null;
        if ($catId) {
            $catRow  = dbFetchOne("SELECT name FROM skill_categories WHERE id = ?", [$catId]);
            $catName = $catRow ? $catRow['name'] : null;
        }
        if (!$name) {
            setFlash('error', _t('Skill name is required.', 'Το όνομα δεξιότητας είναι υποχρεωτικό.'));
        } elseif (dbFetchOne("SELECT id FROM skills WHERE name = ?", [$name])) {
            setFlash('error', _t('A skill with this name already exists.', 'Υπάρχει ήδη δεξιότητα με αυτό το όνομα.'));
        } else {
            $newId = dbInsert("INSERT INTO skills (name, category) VALUES (?, ?)", [$name, $catName]);
            logAudit('create_skill', 'skills', $newId);
            setFlash('success', _t('Skill <strong>' . h($name) . '</strong> added.', 'Η δεξιότητα <strong>' . h($name) . '</strong> προστέθηκε.'));
        }
        redirect('skills.php');
    }

    if ($action === 'update_skill') {
        $id      = (int) post('skill_id');
        $name    = trim(post('name'));
        $catId   = (int) post('category_id') ?: null;
        $catName = null;
        if ($catId) {
            $catRow  = dbFetchOne("SELECT name FROM skill_categories WHERE id = ?", [$catId]);
            $catName = $catRow ? $catRow['name'] : null;
        }
        $skill = dbFetchOne("SELECT * FROM skills WHERE id = ?", [$id]);
        if (!$skill) {
            setFlash('error', _t('Skill not found.', 'Η δεξιότητα δεν βρέθηκε.'));
        } elseif (!$name) {
            setFlash('error', _t('Skill name is required.', 'Το όνομα δεξιότητας είναι υποχρεωτικό.'));
        } elseif (dbFetchOne("SELECT id FROM skills WHERE name = ? AND id != ?", [$name, $id])) {
            setFlash('error', _t('A skill with this name already exists.', 'Υπάρχει ήδη δεξιότητα με αυτό το όνομα.'));
        } else {
            dbExecute("UPDATE skills SET name = ?, category = ? WHERE id = ?", [$name, $catName, $id]);
            logAudit('update_skill', 'skills', $id);
            setFlash('success', _t('Skill updated.', 'Η δεξιότητα ενημερώθηκε.'));
        }
        redirect('skills.php');
    }

    if ($action === 'delete_skill') {
        $id    = (int) post('skill_id');
        $skill = dbFetchOne("SELECT * FROM skills WHERE id = ?", [$id]);
        if (!$skill) {
            setFlash('error', _t('Skill not found.', 'Η δεξιότητα δεν βρέθηκε.'));
        } else {
            dbExecute("DELETE FROM skills WHERE id = ?", [$id]);
            logAudit('delete_skill', 'skills', $id);
            setFlash('success', _t('Skill <strong>' . h($skill['name']) . '</strong> deleted.', 'Η δεξιότητα <strong>' . h($skill['name']) . '</strong> διαγράφηκε.'));
        }
        redirect('skills.php');
    }
}

// ─── Data ──────────────────────────────────────────────────────────────────────
$categories = dbFetchAll(
    "SELECT sc.*, COUNT(s.id) AS skill_count
     FROM skill_categories sc
     LEFT JOIN skills s ON s.category = sc.name
     GROUP BY sc.id
     ORDER BY sc.name"
);

$skills = dbFetchAll(
    "SELECT s.*, COUNT(us.user_id) AS member_count
     FROM skills s
     LEFT JOIN user_skills us ON s.id = us.skill_id
     GROUP BY s.id
     ORDER BY s.category, s.name"
);

// Group skills by category for display
$grouped = [];
foreach ($skills as $sk) {
    $cat = $sk['category'] ?: _t('— Uncategorized', '— Χωρίς κατηγορία');
    $grouped[$cat][] = $sk;
}

include __DIR__ . '/includes/header.php';
?>

<!-- Page Header -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-1"><i class="bi bi-stars me-2"></i><?= _t('Skills', 'Δεξιότητες') ?></h1>
        <p class="text-muted mb-0"><?= _t('Manage skill categories and member skills', 'Διαχείριση κατηγοριών και δεξιοτήτων μελών') ?></p>
    </div>
    <?php if (isAdmin()): ?>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#createCategoryModal">
            <i class="bi bi-folder-plus me-1"></i><?= _t('New Category', 'Νέα Κατηγορία') ?>
        </button>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createSkillModal">
            <i class="bi bi-plus-circle me-1"></i><?= _t('New Skill', 'Νέα Δεξιότητα') ?>
        </button>
    </div>
    <?php endif; ?>
</div>

<?= showFlash() ?>

<!-- ─── Categories Card ─────────────────────────────────────────────────────── -->
<div class="card mb-4">
    <div class="card-header d-flex align-items-center gap-2">
        <i class="bi bi-folder2-open text-secondary"></i>
        <strong><?= _t('Skill Categories', 'Κατηγορίες Δεξιοτήτων') ?></strong>
        <span class="badge bg-secondary ms-1"><?= count($categories) ?></span>
    </div>
    <?php if (empty($categories)): ?>
    <div class="card-body text-muted"><?= _t('No categories yet.', 'Δεν υπάρχουν κατηγορίες ακόμα.') ?></div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= _t('Category', 'Κατηγορία') ?></th>
                    <th class="text-center"><?= _t('Skills', 'Δεξιότητες') ?></th>
                    <?php if (isAdmin()): ?><th class="text-end pe-3"><?= _t('Actions', 'Ενέργειες') ?></th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($categories as $cat): ?>
                <tr>
                    <td class="fw-semibold"><i class="bi bi-tag me-1 text-muted"></i><?= h(localizeSeed($cat['name'])) ?></td>
                    <td class="text-center"><span class="badge bg-primary"><?= $cat['skill_count'] ?></span></td>
                    <?php if (isAdmin()): ?>
                    <td class="text-end pe-3">
                        <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal"
                                data-bs-target="#editCatModal<?= $cat['id'] ?>" title="<?= _t('Rename', 'Μετονομασία') ?>">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal"
                                data-bs-target="#deleteCatModal<?= $cat['id'] ?>" title="<?= _t('Delete', 'Διαγραφή') ?>">
                            <i class="bi bi-trash"></i>
                        </button>
                    </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- ─── Skills grouped by category ────────────────────────────────────────── -->
<?php if (empty($skills)): ?>
    <div class="alert alert-info">
        <i class="bi bi-info-circle me-2"></i><?= _t('No skills yet. Add the first one!', 'Δεν υπάρχουν δεξιότητες. Προσθέστε την πρώτη!') ?>
    </div>
<?php else: ?>

<div class="d-flex gap-3 mb-3">
    <div class="card border-0 bg-primary bg-opacity-10 px-3 py-2">
        <small class="text-muted"><?= _t('Skills', 'Δεξιότητες') ?></small>
        <div class="fw-bold fs-5"><?= count($skills) ?></div>
    </div>
    <div class="card border-0 bg-success bg-opacity-10 px-3 py-2">
        <small class="text-muted"><?= _t('Categories', 'Κατηγορίες') ?></small>
        <div class="fw-bold fs-5"><?= count($categories) ?></div>
    </div>
    <div class="card border-0 bg-info bg-opacity-10 px-3 py-2">
        <small class="text-muted"><?= _t('Member assignments', 'Αναθέσεις σε μέλη') ?></small>
        <div class="fw-bold fs-5"><?= array_sum(array_column($skills, 'member_count')) ?></div>
    </div>
</div>

<?php foreach ($grouped as $catName => $catSkills): ?>
<div class="card mb-3">
    <div class="card-header d-flex align-items-center gap-2">
        <i class="bi bi-tag text-primary"></i>
        <strong><?= h(localizeSeed($catName)) ?></strong>
        <span class="badge bg-secondary ms-1"><?= count($catSkills) ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= _t('Skill Name', 'Όνομα Δεξιότητας') ?></th>
                    <th class="text-center"><?= _t('Members', 'Μέλη') ?></th>
                    <?php if (isAdmin()): ?><th class="text-end pe-3"><?= _t('Actions', 'Ενέργειες') ?></th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($catSkills as $sk): ?>
                <tr>
                    <td class="fw-semibold"><?= h(localizeSeed($sk['name'])) ?></td>
                    <td class="text-center">
                        <?php if ($sk['member_count'] > 0): ?>
                            <span class="badge bg-primary"><?= $sk['member_count'] ?></span>
                        <?php else: ?>
                            <span class="text-muted small">—</span>
                        <?php endif; ?>
                    </td>
                    <?php if (isAdmin()): ?>
                    <td class="text-end pe-3">
                        <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal"
                                data-bs-target="#editSkillModal<?= $sk['id'] ?>" title="<?= _t('Edit', 'Επεξεργασία') ?>">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal"
                                data-bs-target="#deleteSkillModal<?= $sk['id'] ?>" title="<?= _t('Delete', 'Διαγραφή') ?>">
                            <i class="bi bi-trash"></i>
                        </button>
                    </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; ?>
<?php endif; ?>


<?php if (isAdmin()): ?>
<!-- ════ CATEGORY MODALS ════════════════════════════════════════════════════ -->

<!-- Create Category -->
<div class="modal fade" id="createCategoryModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="create_category">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-folder-plus me-2"></i><?= _t('New Category', 'Νέα Κατηγορία') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label fw-semibold"><?= _t('Name', 'Όνομα') ?> <span class="text-danger">*</span></label>
                    <input type="text" name="cat_name" class="form-control" required maxlength="100"
                           placeholder="<?= _t('e.g. Health, Technical, General', 'π.χ. Υγεία, Τεχνικά, Γενικά') ?>">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-plus-circle me-1"></i><?= _t('Add', 'Προσθήκη') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit / Delete Category (per category) -->
<?php foreach ($categories as $cat): ?>
<div class="modal fade" id="editCatModal<?= $cat['id'] ?>" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="update_category">
                <input type="hidden" name="cat_id" value="<?= $cat['id'] ?>">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-pencil me-2"></i><?= _t('Edit Category', 'Επεξεργασία Κατηγορίας') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label fw-semibold"><?= _t('New Name', 'Νέο Όνομα') ?> <span class="text-danger">*</span></label>
                    <input type="text" name="cat_name" class="form-control" required maxlength="100"
                           value="<?= h($cat['name']) ?>">
                    <div class="form-text"><?= _t('The ' . $cat['skill_count'] . ' skills belonging here will also be updated automatically.', 'Θα ενημερωθούν αυτόματα και οι ' . $cat['skill_count'] . ' δεξιότητες που ανήκουν εδώ.') ?></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i><?= _t('Save', 'Αποθήκευση') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="deleteCatModal<?= $cat['id'] ?>" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete_category">
                <input type="hidden" name="cat_id" value="<?= $cat['id'] ?>">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="bi bi-exclamation-triangle me-2"></i><?= _t('Delete Category', 'Διαγραφή Κατηγορίας') ?></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p><?= _t('You are about to delete the category <strong>' . h($cat['name']) . '</strong>.', 'Πρόκειται να διαγράψετε την κατηγορία <strong>' . h($cat['name']) . '</strong>.') ?></p>
                    <?php if ($cat['skill_count'] > 0): ?>
                    <div class="alert alert-warning">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        <?= _t('The <strong>' . $cat['skill_count'] . ' skills</strong> in this category will become uncategorized.', 'Οι <strong>' . $cat['skill_count'] . ' δεξιότητες</strong> που ανήκουν εδώ θα μείνουν χωρίς κατηγορία.') ?>
                    </div>
                    <?php else: ?>
                    <p class="text-muted"><?= _t('No skills belong to this category.', 'Δεν ανήκουν δεξιότητες σε αυτή την κατηγορία.') ?></p>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-danger"><i class="bi bi-trash me-1"></i><?= _t('Delete', 'Διαγραφή') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endforeach; ?>

<!-- ════ SKILL MODALS ════════════════════════════════════════════════════════ -->

<!-- Create Skill -->
<div class="modal fade" id="createSkillModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="create_skill">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-plus-circle me-2"></i><?= _t('New Skill', 'Νέα Δεξιότητα') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><?= _t('Name', 'Όνομα') ?> <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required maxlength="100"
                               placeholder="<?= _t('e.g. First Aid', 'π.χ. Πρώτες Βοήθειες') ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><?= _t('Category', 'Κατηγορία') ?></label>
                        <select name="category_id" class="form-select">
                            <option value=""><?= _t('— Uncategorized —', '— Χωρίς κατηγορία —') ?></option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= $cat['id'] ?>"><?= h(localizeSeed($cat['name'])) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (empty($categories)): ?>
                        <div class="form-text text-warning">
                            <i class="bi bi-info-circle me-1"></i><?= _t('No categories exist.', 'Δεν υπάρχουν κατηγορίες.') ?>
                            <a href="#" data-bs-dismiss="modal" data-bs-toggle="modal" data-bs-target="#createCategoryModal"><?= _t('Create one first.', 'Δημιουργήστε πρώτα μία.') ?></a>
                        </div>
                        <?php endif; ?>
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

<!-- Edit & Delete Skill (per skill) -->
<?php foreach ($skills as $sk):
    $currentCatId = null;
    foreach ($categories as $cat) {
        if ($cat['name'] === $sk['category']) { $currentCatId = $cat['id']; break; }
    }
?>
<div class="modal fade" id="editSkillModal<?= $sk['id'] ?>" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="update_skill">
                <input type="hidden" name="skill_id" value="<?= $sk['id'] ?>">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-pencil me-2"></i><?= _t('Edit Skill', 'Επεξεργασία Δεξιότητας') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><?= _t('Name', 'Όνομα') ?> <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required maxlength="100"
                               value="<?= h($sk['name']) ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><?= _t('Category', 'Κατηγορία') ?></label>
                        <select name="category_id" class="form-select">
                            <option value=""><?= _t('— Uncategorized —', '— Χωρίς κατηγορία —') ?></option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= $cat['id'] ?>" <?= $currentCatId === $cat['id'] ? 'selected' : '' ?>>
                                    <?= h(localizeSeed($cat['name'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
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

<div class="modal fade" id="deleteSkillModal<?= $sk['id'] ?>" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete_skill">
                <input type="hidden" name="skill_id" value="<?= $sk['id'] ?>">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="bi bi-exclamation-triangle me-2"></i><?= _t('Delete Skill', 'Διαγραφή Δεξιότητας') ?></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p><?= _t('You are about to delete the skill <strong>' . h($sk['name']) . '</strong>.', 'Πρόκειται να διαγράψετε τη δεξιότητα <strong>' . h($sk['name']) . '</strong>.') ?></p>
                    <?php if ($sk['member_count'] > 0): ?>
                    <div class="alert alert-warning">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        <?= _t('<strong>' . $sk['member_count'] . ' members</strong> have this skill. Their assignment will be removed.', '<strong>' . $sk['member_count'] . ' μέλη</strong> έχουν αυτή τη δεξιότητα. Η ανάθεσή τους θα αφαιρεθεί.') ?>
                    </div>
                    <?php else: ?>
                    <p class="text-muted"><?= _t('Not assigned to any member.', 'Δεν έχει ανατεθεί σε κανένα μέλος.') ?></p>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-danger"><i class="bi bi-trash me-1"></i><?= _t('Delete', 'Διαγραφή') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endforeach; ?>
<?php endif; // isAdmin ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
