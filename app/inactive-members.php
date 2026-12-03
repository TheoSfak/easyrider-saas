<?php
/**
 * EasyRide - Inactive Members
 * Shows members with is_active = 0 and not soft-deleted
 */

require_once __DIR__ . '/bootstrap.php';
requirePermission('inactive_members');

$pageTitle = _t('Inactive Members', 'Ανενεργά Μέλη');
$user = getCurrentUser();

// Filters
$search      = get('search', '');
$role        = get('role', '');
$departmentId = '';
$page        = max(1, (int) get('page', 1));
$perPage     = 20;

// Build query — show only is_active = 0 AND not soft-deleted
$where  = ['u.is_active = 0', 'u.deleted_at IS NULL'];
$params = [];

if ($search) {
    $where[]  = "(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
    $params[] = '%' . dbEscape($search) . '%';
    $params[] = '%' . dbEscape($search) . '%';
    $params[] = '%' . dbEscape($search) . '%';
}
if ($role) {
    $where[]  = "u.role = ?";
    $params[] = $role;
}
// Dept admins see only their department
if ($user['role'] === ROLE_DEPARTMENT_ADMIN) {
    $where[]  = "u.department_id = ?";
    $params[] = $user['department_id'];
}

$whereClause = implode(' AND ', $where);

$total      = dbFetchValue("SELECT COUNT(*) FROM users u WHERE $whereClause", $params);
$pagination = paginate($total, $page, $perPage);

// Unfiltered count of everyone the bulk GDPR-deletion action would actually affect
// (that action always targets the full inactive set, ignoring search/role filters)
$totalInactiveUnfiltered = (int) dbFetchValue(
    "SELECT COUNT(*) FROM users WHERE is_active = 0 AND deleted_at IS NULL AND role != ? AND id != ?",
    [ROLE_SYSTEM_ADMIN, $user['id']]
);

$members = dbFetchAll(
    "SELECT u.*,
            COALESCE(pr_stats.shifts_count, 0) AS shifts_count,
            COALESCE(pr_stats.total_hours, 0)  AS total_hours
     FROM users u
     LEFT JOIN (
         SELECT member_id,
                COUNT(*) AS shifts_count,
                COALESCE(SUM(actual_hours), 0) AS total_hours
         FROM participation_requests
         WHERE status = '" . PARTICIPATION_APPROVED . "' OR attended = 1
         GROUP BY member_id
     ) pr_stats ON u.id = pr_stats.member_id
     WHERE $whereClause
     ORDER BY u.name ASC
     LIMIT {$pagination['offset']}, {$pagination['per_page']}",
    $params
);

// Handle POST actions
if (isPost()) {
    verifyCsrf();
    $action = post('action');
    $userId = post('user_id');

    switch ($action) {
        case 'reactivate':
            $targetUser = dbFetchOne("SELECT * FROM users WHERE id = ? AND is_active = 0 AND deleted_at IS NULL", [$userId]);
            if ($targetUser) {
                dbExecute("UPDATE users SET is_active = 1, updated_at = NOW() WHERE id = ?", [$userId]);
                logAudit('reactivate_user', 'users', $userId);
                setFlash('success', _t('User ' . h($targetUser['name']) . ' has been reactivated.', 'Ο χρήστης ' . h($targetUser['name']) . ' επανενεργοποιήθηκε.'));
            } else {
                setFlash('error', _t('User not found.', 'Ο χρήστης δεν βρέθηκε.'));
            }
            break;

        case 'delete_user':
            if ($user['role'] !== ROLE_SYSTEM_ADMIN) {
                setFlash('error', _t('You do not have permission for this action.', 'Δεν έχετε δικαίωμα σε αυτή την ενέργεια.'));
                break;
            }
            $targetUser = dbFetchOne("SELECT * FROM users WHERE id = ? AND deleted_at IS NULL", [$userId]);
            if ($targetUser) {
                if ($targetUser['id'] == $user['id']) {
                    setFlash('error', _t('You cannot delete yourself.', 'Δεν μπορείτε να διαγράψετε τον εαυτό σας.'));
                } elseif ($targetUser['role'] === ROLE_SYSTEM_ADMIN) {
                    setFlash('error', _t('You cannot delete a system administrator.', 'Δεν μπορείτε να διαγράψετε διαχειριστή συστήματος.'));
                } else {
                    dbExecute(
                        "UPDATE users SET deleted_at = NOW(), deleted_by = ?, is_active = 0, updated_at = NOW() WHERE id = ?",
                        [$user['id'], $userId]
                    );
                    logAudit('soft_delete_user', 'users', $userId);
                    setFlash('success', _t('User deleted. Their data has been preserved.', 'Ο χρήστης διαγράφηκε. Τα δεδομένα του διατηρούνται.'));
                }
            } else {
                setFlash('error', _t('User not found.', 'Ο χρήστης δεν βρέθηκε.'));
            }
            break;

        case 'bulk_delete_personal_data':
            // GDPR-compliant personal data deletion for every inactive, non-deleted, non-admin member
            if (!isSystemAdmin()) {
                setFlash('error', _t('You do not have permission for this action.', 'Δεν έχετε δικαίωμα σε αυτή την ενέργεια.'));
                break;
            }
            $targets = dbFetchAll(
                "SELECT id FROM users WHERE is_active = 0 AND deleted_at IS NULL AND role != ? AND id != ?",
                [ROLE_SYSTEM_ADMIN, $user['id']]
            );
            $processed = 0;
            foreach ($targets as $t) {
                $targetId = (int) $t['id'];
                $anonymizedEmail = 'deleted_' . $targetId . '_' . time() . '@deleted.local';
                db()->beginTransaction();
                try {
                    dbExecute(
                        "UPDATE users SET name = ?, email = ?, phone = NULL, is_active = 0, updated_at = NOW() WHERE id = ?",
                        [_t('[Deleted User]', '[Διαγραμμένος Χρήστης]'), $anonymizedEmail, $targetId]
                    );
                    dbExecute("DELETE FROM member_profiles WHERE user_id = ?", [$targetId]);
                    dbExecute("DELETE FROM user_skills WHERE user_id = ?", [$targetId]);
                    dbExecute("DELETE FROM user_achievements WHERE user_id = ?", [$targetId]);
                    dbExecute("DELETE FROM notifications WHERE user_id = ?", [$targetId]);
                    logAudit('delete_personal_data', 'users', $targetId, 'GDPR bulk data deletion');
                    db()->commit();
                    $processed++;
                } catch (Exception $e) {
                    db()->rollBack();
                }
            }
            setFlash('success', _t("Personal data of $processed inactive members deleted successfully.", "Τα προσωπικά δεδομένα $processed ανενεργών μελών διαγράφηκαν επιτυχώς."));
            break;
    }

    redirect('inactive-members.php?' . http_build_query(array_filter([
        'search'        => $search,
        'role'          => $role,
        'page'          => $page > 1 ? $page : null,
    ])));
}

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0">
        <i class="bi bi-person-x me-2 text-secondary"></i><?= _t('Inactive Members', 'Ανενεργά Μέλη') ?>
    </h1>
    <div class="d-flex gap-2">
        <?php if (isSystemAdmin() && $totalInactiveUnfiltered > 0): ?>
        <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#bulkDeleteModal">
            <i class="bi bi-shield-x me-1"></i><?= _t('Delete All Data', 'Διαγραφή Δεδομένων Όλων') ?>
        </button>
        <?php endif; ?>
        <a href="members.php" class="btn btn-outline-primary">
            <i class="bi bi-people me-1"></i><?= _t('Active Members', 'Ενεργά Μέλη') ?>
        </a>
    </div>
</div>

<?php if (isSystemAdmin() && $totalInactiveUnfiltered > 0): ?>
<!-- Bulk GDPR Data Deletion Confirmation Modal -->
<div class="modal fade" id="bulkDeleteModal">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="bulk_delete_personal_data">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="bi bi-exclamation-triangle me-2"></i><?= _t('Delete Personal Data of All Inactive Members', 'Διαγραφή Δεδομένων Όλων των Ανενεργών Μελών') ?></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger mb-3">
                        <i class="bi bi-shield-x me-1"></i>
                        <?= _t(
                            '<strong>Permanent action!</strong> This will anonymize the name/email/phone and permanently delete the profile, skills, achievements and notifications of <strong>every</strong> inactive member. System administrators and your own account are not affected, regardless of any search filters on this page.',
                            '<strong>Οριστική ενέργεια!</strong> Αυτό θα ανωνυμοποιήσει το όνομα/email/τηλέφωνο και θα διαγράψει οριστικά το προφίλ, τις δεξιότητες, τα επιτεύγματα και τις ειδοποιήσεις <strong>κάθε</strong> ανενεργού μέλους. Δεν επηρεάζονται οι διαχειριστές συστήματος ούτε ο λογαριασμός σας, ανεξαρτήτως τυχόν φίλτρων αναζήτησης σε αυτή τη σελίδα.'
                        ) ?>
                    </div>
                    <p><?= _t('A total of <strong>' . $totalInactiveUnfiltered . '</strong> inactive members in the database will be affected.', 'Θα επηρεαστούν <strong>' . $totalInactiveUnfiltered . '</strong> ανενεργά μέλη συνολικά στη βάση δεδομένων.') ?></p>
                    <p class="text-danger mb-0"><i class="bi bi-info-circle me-1"></i><?= _t('This action cannot be undone.', 'Αυτή η ενέργεια δεν μπορεί να αναιρεθεί.') ?></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-danger" onclick="return confirm(<?= htmlspecialchars(json_encode(_t("Permanently delete personal data for ALL ({$totalInactiveUnfiltered}) inactive members? This cannot be undone.", "Οριστική διαγραφή δεδομένων για ΟΛΑ ({$totalInactiveUnfiltered}) τα ανενεργά μέλη; Δεν αναιρείται.")), ENT_QUOTES, 'UTF-8') ?>);">
                        <i class="bi bi-shield-x me-1"></i><?= _t('Delete All Data', 'Διαγραφή Δεδομένων Όλων') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Filters -->
<div class="card mb-4">
    <div class="card-body">
        <form method="get" class="row g-3">
            <div class="col-md-4">
                <label class="form-label"><?= _t('Search', 'Αναζήτηση') ?></label>
                <input type="text" class="form-control" name="search" value="<?= h($search) ?>" placeholder="<?= _t('Name, email, phone...', 'Όνομα, email, τηλέφωνο...') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label"><?= _t('Role', 'Ρόλος') ?></label>
                <select name="role" class="form-select">
                    <option value=""><?= _t('All', 'Όλοι') ?></option>
                    <?php foreach (getLocalizedRoleLabels() as $r => $label): ?>
                        <?php if (in_array($r, [ROLE_DEPARTMENT_ADMIN, ROLE_SHIFT_LEADER])) continue; ?>
                        <option value="<?= $r ?>" <?= $role === $r ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-outline-primary w-100">
                    <i class="bi bi-search me-1"></i><?= _t('Search', 'Αναζήτηση') ?>
                </button>
            </div>
        </form>
    </div>
</div>

<?= showFlash() ?>

<?php if (empty($members)): ?>
    <div class="alert alert-info">
        <i class="bi bi-info-circle me-2"></i><?= _t('There are no inactive members.', 'Δεν υπάρχουν ανενεργοί μέλη.') ?>
    </div>
<?php else: ?>
    <p class="text-muted"><?= _t('Total:', 'Σύνολο:') ?> <strong><?= $total ?></strong> <?= _t('inactive members', 'ανενεργοί μέλη') ?></p>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th><?= _t('Member', 'Μέλος') ?></th>
                    <th><?= _t('Role', 'Ρόλος') ?></th>
                    <th class="text-center"><?= _t('Shifts', 'Κύκλοι Συμμετοχών') ?></th>
                    <?php if (getSetting('points_enabled', '1') === '1'): ?>
                    <th class="text-center"><?= _t('Points', 'Πόντοι') ?></th>
                    <?php endif; ?>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($members as $v): ?>
                    <tr class="table-secondary">
                        <td>
                            <a href="member-view.php?id=<?= $v['id'] ?>" class="text-decoration-none text-dark">
                                <strong><?= h($v['name']) ?></strong>
                                <?= memberTypeBadge($v['member_type'] ?? VTYPE_RESCUER) ?>
                            </a>
                            <br><small class="text-muted"><?= h($v['email']) ?></small>
                            <?php if ($v['phone']): ?>
                                <br><small class="text-muted"><i class="bi bi-telephone"></i> <?= h($v['phone']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td><?= roleBadge($v['role']) ?></td>
                        <td class="text-center">
                            <?= $v['shifts_count'] ?>
                            <?php if ($v['total_hours'] > 0): ?>
                                <br><small class="text-muted"><?= number_format($v['total_hours'], 1) ?> <?= _t('hrs', 'ώρες') ?></small>
                            <?php endif; ?>
                        </td>
                        <?php if (getSetting('points_enabled', '1') === '1'): ?>
                        <td class="text-center">
                            <span class="badge bg-warning text-dark"><?= number_format($v['total_points']) ?></span>
                        </td>
                        <?php endif; ?>
                        <td>
                            <div class="dropdown">
                                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                    <i class="bi bi-three-dots"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li>
                                        <a class="dropdown-item" href="member-view.php?id=<?= $v['id'] ?>">
                                            <i class="bi bi-eye me-1"></i><?= _t('View', 'Προβολή') ?>
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" href="member-form.php?id=<?= $v['id'] ?>">
                                            <i class="bi bi-pencil me-1"></i><?= _t('Edit', 'Επεξεργασία') ?>
                                        </a>
                                    </li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <form method="post" class="d-inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="reactivate">
                                            <input type="hidden" name="user_id" value="<?= $v['id'] ?>">
                                            <button type="submit" class="dropdown-item text-success">
                                                <i class="bi bi-check-circle me-1"></i><?= _t('Reactivate', 'Επανενεργοποίηση') ?>
                                            </button>
                                        </form>
                                    </li>
                                    <?php if (isSystemAdmin() && $v['role'] !== ROLE_SYSTEM_ADMIN): ?>
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <a class="dropdown-item text-danger" href="#" data-bs-toggle="modal" data-bs-target="#deleteModal<?= $v['id'] ?>">
                                            <i class="bi bi-trash me-1"></i><?= _t('Delete', 'Διαγραφή') ?>
                                        </a>
                                    </li>
                                    <?php endif; ?>
                                </ul>
                            </div>

                            <?php if (isSystemAdmin() && $v['role'] !== ROLE_SYSTEM_ADMIN): ?>
                            <!-- Soft Delete Confirmation Modal -->
                            <div class="modal fade" id="deleteModal<?= $v['id'] ?>">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <form method="post">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="delete_user">
                                            <input type="hidden" name="user_id" value="<?= $v['id'] ?>">
                                            <div class="modal-header bg-danger text-white">
                                                <h5 class="modal-title"><i class="bi bi-exclamation-triangle me-2"></i><?= _t('Delete Member', 'Διαγραφή Μέλους') ?></h5>
                                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body">
                                                <div class="alert alert-warning mb-3">
                                                    <i class="bi bi-shield-check me-1"></i>
                                                    <strong><?= _t('Data is preserved!', 'Τα δεδομένα διατηρούνται!') ?></strong><br>
                                                    <?= _t('The user is hidden from all pages, but their history remains intact.', 'Ο χρήστης κρύβεται από όλες τις σελίδες αλλά το ιστορικό του μένει ανέπαφο.') ?>
                                                </div>
                                                <p><?= _t('You are about to delete', 'Πρόκειται να διαγράψετε τον/την') ?> <strong><?= h($v['name']) ?></strong>:</p>
                                                <ul>
                                                    <li><?= _t('Shift participations:', 'Συμμετοχές σε Κύκλους Συμμετοχών:') ?> <strong><?= $v['shifts_count'] ?></strong></li>
                                                    <li><?= _t('Total points:', 'Συνολικοί πόντοι:') ?> <strong><?= number_format($v['total_points']) ?></strong></li>
                                                </ul>
                                                <p class="text-muted mb-0"><small><i class="bi bi-info-circle me-1"></i><?= _t('This action can only be undone directly from the database.', 'Αυτή η ενέργεια μπορεί να αναιρεθεί μόνο απευθείας από τη βάση δεδομένων.') ?></small></p>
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
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?= paginationLinks($pagination) ?>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
