<?php
/**
 * EasyRide - Members Management
 */

require_once __DIR__ . '/bootstrap.php';
requirePermission('members_manage');

$pageTitle = __('nav_members');
$user = getCurrentUser();
$tab = get('tab', 'members') === 'guests' ? 'guests' : 'members';

// Filters
$search = get('search', '');
$role = get('role', '');
$departmentId = '';
$warehouseId = '';
$status = get('status', '');
$page = max(1, (int) get('page', 1));
$allowedPerPage = [10, 20, 30, 50, 100];
$perPage = (int) get('per_page', 50);
if (!in_array($perPage, $allowedPerPage)) $perPage = 50;

// Build query — always show active users that haven't been soft-deleted,
// and never mix single-mission guests into the regular member list
$where = ['u.is_active = 1', 'u.deleted_at IS NULL', 'u.is_guest = 0'];
$params = [];

if ($search) {
    $where[] = "(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
    $params[] = '%' . dbEscape($search) . '%';
    $params[] = '%' . dbEscape($search) . '%';
    $params[] = '%' . dbEscape($search) . '%';
}

if ($role) {
    $where[] = "u.role = ?";
    $params[] = $role;
}


// Dept admins see only their department
if ($user['role'] === ROLE_DEPARTMENT_ADMIN) {
    $where[] = "u.department_id = ?";
    $params[] = $user['department_id'];
}

$whereClause = implode(' AND ', $where);
$memberSurnameOrder = "LOWER(TRIM(SUBSTRING_INDEX(TRIM(u.name), ' ', 1)))";
$memberNameOrder = "LOWER(TRIM(u.name))";

// Count total
$total = dbFetchValue("SELECT COUNT(*) FROM users u WHERE $whereClause", $params);
$pagination = paginate($total, $page, $perPage);

// Get members (optimized with JOINs)
$members = dbFetchAll(
    "SELECT u.*,
            vp.name as position_name,
            cr.name as custom_role_name, cr.color as custom_role_color,
            COALESCE(pr_stats.shifts_count, 0) as shifts_count,
            COALESCE(pr_stats.total_hours, 0) as total_hours
     FROM users u
     LEFT JOIN member_positions vp ON u.position_id = vp.id
     LEFT JOIN custom_roles cr ON u.custom_role_id = cr.id
     LEFT JOIN (
         SELECT member_id, 
                COUNT(*) as shifts_count,
                COALESCE(SUM(actual_hours), 0) as total_hours
         FROM participation_requests 
         WHERE status = ? OR attended = 1
         GROUP BY member_id
     ) pr_stats ON u.id = pr_stats.member_id
     WHERE $whereClause
     ORDER BY {$memberSurnameOrder} ASC, {$memberNameOrder} ASC, u.id ASC
     LIMIT {$pagination['offset']}, {$pagination['per_page']}",
    array_merge([PARTICIPATION_APPROVED], $params)
);

// Handle actions
if (isPost()) {
    verifyCsrf();
    $action = post('action');
    $userId = post('user_id');
    
    switch ($action) {
        case 'toggle_active':
            $targetUser = dbFetchOne("SELECT * FROM users WHERE id = ?", [$userId]);
            if ($targetUser) {
                // Can't deactivate self or higher roles
                if ($targetUser['id'] == $user['id']) {
                    setFlash('error', _t('You cannot deactivate yourself.', 'Δεν μπορείτε να απενεργοποιήσετε τον εαυτό σας.'));
                } elseif ($targetUser['role'] === ROLE_SYSTEM_ADMIN && $user['role'] !== ROLE_SYSTEM_ADMIN) {
                    setFlash('error', _t('You do not have permission for this action.', 'Δεν έχετε δικαίωμα σε αυτή την ενέργεια.'));
                } else {
                    $newStatus = $targetUser['is_active'] ? 0 : 1;
                    if ($newStatus === 1 && function_exists('easyride_member_limit_error')) {
                        $quotaErr = easyride_member_limit_error(db());
                        if ($quotaErr !== null) {
                            setFlash('error', $quotaErr);
                            break;
                        }
                    }
                    dbExecute("UPDATE users SET is_active = ?, updated_at = NOW() WHERE id = ?", [$newStatus, $userId]);
                    logAudit($newStatus ? 'activate_user' : 'deactivate_user', 'users', $userId);
                    setFlash('success', $newStatus ? _t('User activated.', 'Ο χρήστης ενεργοποιήθηκε.') : _t('User deactivated.', 'Ο χρήστης απενεργοποιήθηκε.'));
                }
            }
            break;
            
        case 'change_role':
            $newRole = post('new_role');
            $targetUser = dbFetchOne("SELECT * FROM users WHERE id = ?", [$userId]);
            
            // Must match the roles the selector below actually offers.
            // ROLE_SHIFT_LEADER and ROLE_DEPARTMENT_ADMIN are legacy —
            // hidden from every role dropdown in the app and replaced by
            // custom roles — but were still accepted here, so a crafted
            // request could reintroduce a role nobody can assign or see.
            if ($targetUser && in_array($newRole, [ROLE_MEMBER, ROLE_SYSTEM_ADMIN], true)) {
                // Only system admin can create other system admins
                if ($newRole === ROLE_SYSTEM_ADMIN && $user['role'] !== ROLE_SYSTEM_ADMIN) {
                    setFlash('error', _t('Only system administrators can assign system administrator roles.', 'Μόνο διαχειριστές συστήματος μπορούν να δημιουργήσουν άλλους.'));
                } elseif ($targetUser['id'] == $user['id']) {
                    setFlash('error', _t('You cannot change your own role.', 'Δεν μπορείτε να αλλάξετε τον δικό σας ρόλο.'));
                } else {
                    dbExecute("UPDATE users SET role = ?, updated_at = NOW() WHERE id = ?", [$newRole, $userId]);
                    logAudit('change_role', 'users', $userId, "New role: $newRole");
                    setFlash('success', _t('Role updated.', 'Ο ρόλος άλλαξε.'));
                }
            }
            break;
            
        case 'change_department':
            $newDeptId = post('new_department_id');
            dbExecute("UPDATE users SET department_id = ?, updated_at = NOW() WHERE id = ?", [$newDeptId ?: null, $userId]);
            logAudit('change_department', 'users', $userId);
            setFlash('success', _t('Department updated.', 'Το τμήμα άλλαξε.'));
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

        case 'approve_registration':
            if (!isSystemAdmin()) {
                setFlash('error', _t('You do not have permission for this action.', 'Δεν έχετε δικαίωμα σε αυτή την ενέργεια.'));
                break;
            }
            $targetUser = dbFetchOne("SELECT * FROM users WHERE id = ? AND deleted_at IS NULL", [$userId]);
            if ($targetUser && $targetUser['approval_status'] === APPROVAL_PENDING) {
                if (function_exists('easyride_member_limit_error')) {
                    $quotaErr = easyride_member_limit_error(db());
                    if ($quotaErr !== null) {
                        setFlash('error', $quotaErr);
                        break;
                    }
                }
                dbExecute(
                    "UPDATE users SET approval_status = ?, is_active = 1, updated_at = NOW() WHERE id = ?",
                    [APPROVAL_APPROVED, $userId]
                );
                // Notify user (in-app)
                sendNotification($userId, _t('Your registration has been approved!', 'Η εγγραφή σας εγκρίθηκε!'), _t('Welcome! Your account has been approved. You can now sign in.', 'Καλωσήρθατε! Ο λογαριασμός σας εγκρίθηκε. Μπορείτε τώρα να συνδεθείτε.'), 'success', '', 'dashboard.php');
                // Email notification
                $appName  = getSetting('app_name', 'EasyRide');
                $loginUrl = appBaseUrl() . '/login.php';
                $body = '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;padding:20px">
  <h2 style="color:#27ae60">✅ ' . _t('Your registration has been approved!', 'Η εγγραφή σας εγκρίθηκε!') . '</h2>
  <p>' . _t('Hello', 'Γεια σας') . ' <strong>' . htmlspecialchars($targetUser['name']) . '</strong>,</p>
  <p>' . _t('Your account on <strong>' . htmlspecialchars($appName) . '</strong> has been approved by the administrator.', 'Ο λογαριασμός σας στο <strong>' . htmlspecialchars($appName) . '</strong> εγκρίθηκε από τον διαχειριστή.') . '</p>
  <p style="text-align:center;margin:2rem 0">
    <a href="' . $loginUrl . '" style="background:#27ae60;color:white;padding:14px 32px;text-decoration:none;border-radius:6px;display:inline-block">
      ' . _t('Sign In Now', 'Σύνδεση τώρα') . '
    </a>
  </p>
</div>';
                sendEmail($targetUser['email'], _t('Your registration has been approved', 'Η εγγραφή σας εγκρίθηκε') . ' — ' . $appName, $body);
                logAudit('approve_registration', 'users', $userId);
                setFlash('success', _t(h($targetUser['name']) . '\'s registration was approved and they have been notified.', 'Η εγγραφή του ' . h($targetUser['name']) . ' εγκρίθηκε και ειδοποιήθηκε.'));
            }
            break;

        case 'reject_registration':
            if (!isSystemAdmin()) {
                setFlash('error', _t('You do not have permission for this action.', 'Δεν έχετε δικαίωμα σε αυτή την ενέργεια.'));
                break;
            }
            $targetUser = dbFetchOne("SELECT * FROM users WHERE id = ? AND deleted_at IS NULL", [$userId]);
            if ($targetUser && $targetUser['approval_status'] === APPROVAL_PENDING) {
                dbExecute(
                    "UPDATE users SET approval_status = ?, is_active = 0, updated_at = NOW() WHERE id = ?",
                    [APPROVAL_REJECTED, $userId]
                );
                $appName = getSetting('app_name', 'EasyRide');
                $body = '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;padding:20px">
  <h2 style="color:#e74c3c">' . _t('Registration Application', 'Αίτηση εγγραφής') . '</h2>
  <p>' . _t('Hello', 'Γεια σας') . ' <strong>' . htmlspecialchars($targetUser['name']) . '</strong>,</p>
  <p>' . _t('Unfortunately, your registration application on <strong>' . htmlspecialchars($appName) . '</strong> was not approved. For more information, please contact the administrator.', 'Λυπούμαστε, η αίτηση εγγραφής σας στο <strong>' . htmlspecialchars($appName) . '</strong> δεν εγκρίθηκε. Για περισσότερες πληροφορίες επικοινωνήστε με τον διαχειριστή.') . '</p>
</div>';
                sendEmail($targetUser['email'], _t('Registration Application', 'Αίτηση εγγραφής') . ' — ' . $appName, $body);
                logAudit('reject_registration', 'users', $userId);
                setFlash('warning', _t(h($targetUser['name']) . '\'s registration was rejected.', 'Η εγγραφή του ' . h($targetUser['name']) . ' απορρίφθηκε.'));
            }
            break;
    }
    
    redirect('members.php?' . http_build_query($_GET));
}

// Guests tab: self-joined single-mission accounts (guest-join.php), never
// paginated together with regular members since they use a different query
$guestCount = (int) dbFetchValue("SELECT COUNT(*) FROM users WHERE is_guest = 1 AND is_active = 1 AND deleted_at IS NULL");
$guests = [];
if ($tab === 'guests') {
    $guests = dbFetchAll(
        "SELECT u.id, u.name, u.phone, u.guest_waiver_accepted_at, u.created_at,
                m.id AS mission_id, m.title AS mission_title
         FROM users u
         LEFT JOIN missions m ON m.id = u.guest_mission_id
         WHERE u.is_guest = 1 AND u.is_active = 1 AND u.deleted_at IS NULL
         ORDER BY u.created_at DESC"
    );
}

// Pending approval users (for system admin only)
$pendingUsers = [];
if (isSystemAdmin()) {
    $pendingUsers = dbFetchAll(
        "SELECT u.*
         FROM users u
         WHERE u.approval_status = ? AND u.email_verified_at IS NOT NULL AND u.deleted_at IS NULL
         ORDER BY LOWER(TRIM(SUBSTRING_INDEX(TRIM(u.name), ' ', 1))) ASC, LOWER(TRIM(u.name)) ASC, u.id ASC",
        [APPROVAL_PENDING]
    );
}

include __DIR__ . '/includes/header.php';
?>

<style>
.table { font-size: 0.82rem; }
.table th { font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.3px; padding: 6px 8px !important; }
.table td { padding: 5px 8px !important; }
.badge { font-size: 0.72rem; }
.btn-sm { font-size: 0.75rem; padding: 2px 8px; }
.dropdown-menu { font-size: 0.82rem; }
</style>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">
        <i class="bi bi-people me-2"></i><?= __('nav_members') ?>
    </h1>
    <?php if ($tab === 'members'): ?>
    <div class="d-flex gap-2">
        <a href="import-members.php" class="btn btn-outline-primary">
            <i class="bi bi-upload me-1"></i><?= _t('Import CSV', 'Εισαγωγή CSV') ?>
        </a>
        <a href="exports/export-members.php?role=<?= h($role) ?>"
           class="btn btn-outline-success">
            <i class="bi bi-download me-1"></i><?= __('export_csv') ?>
        </a>
        <a href="member-form.php" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i><?= __('members_add_new') ?>
        </a>
    </div>
    <?php endif; ?>
</div>

<ul class="nav nav-tabs mb-4">
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'members' ? 'active' : '' ?>" href="members.php">
            <i class="bi bi-people me-1"></i><?= _t('Members', 'Μέλη') ?>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'guests' ? 'active' : '' ?>" href="members.php?tab=guests">
            <i class="bi bi-person-heart me-1"></i><?= _t('Guests', 'Επισκέπτες') ?>
            <?php if ($guestCount > 0): ?><span class="badge bg-secondary ms-1"><?= $guestCount ?></span><?php endif; ?>
        </a>
    </li>
</ul>

<?php if ($tab === 'guests'): ?>
    <?= showFlash() ?>
    <?php if (empty($guests)): ?>
        <div class="alert alert-info">
            <i class="bi bi-info-circle me-2"></i><?= _t('There are no guests on any active ride at the moment. Enable a guest join link from a ride page.', 'Δεν υπάρχουν φίλοι σε καμία ενεργή δράση αυτή τη στιγμή. Ενεργοποιήστε έναν σύνδεσμο συμμετοχής από τη σελίδα μιας δράσης.') ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th><?= _t('Name / Phone', 'Όνομα / Τηλέφωνο') ?></th>
                        <th><?= _t('Ride', 'Δράση') ?></th>
                        <th><?= _t('Joined', 'Είσοδος') ?></th>
                        <th><?= _t('Waiver', 'Αποποίηση Ευθύνης') ?></th>
                        <th class="text-end"><?= __('actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($guests as $g): ?>
                        <tr>
                            <td>
                                <strong><?= h($g['name']) ?></strong>
                                <br><small class="text-muted"><?= h($g['phone']) ?></small>
                            </td>
                            <td>
                                <?php if ($g['mission_id']): ?>
                                    <a href="mission-view.php?id=<?= $g['mission_id'] ?>"><?= h($g['mission_title']) ?></a>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td><small class="text-muted"><?= formatDateTime($g['created_at']) ?></small></td>
                            <td>
                                <?php if ($g['guest_waiver_accepted_at']): ?>
                                    <span class="badge bg-success"><i class="bi bi-check-lg me-1"></i><?= _t('Accepted', 'Αποδέχθηκε') ?></span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <form method="post" class="d-inline" onsubmit="return confirm('<?= _t('Remove', 'Αφαίρεση του/της') ?> <?= h(addslashes($g['name'])) ?><?= _t('?', ';') ?>');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="toggle_active">
                                    <input type="hidden" name="user_id" value="<?= $g['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="bi bi-x-lg me-1"></i><?= _t('Remove', 'Αφαίρεση') ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php else: ?>

<?php if (!empty($pendingUsers)): ?>
<!-- Pending Registration Approvals -->
<div class="card border-warning mb-4">
    <div class="card-header bg-warning text-dark d-flex align-items-center gap-2">
        <i class="bi bi-hourglass-split"></i>
        <strong><?= __('pending_registration_approvals') ?></strong>
        <span class="badge bg-dark ms-1"><?= count($pendingUsers) ?></span>
        <small class="ms-auto"><?= _t('The users below have verified their email and are awaiting approval', 'Οι παρακάτω χρήστες επιβεβαίωσαν το email τους και αναμένουν έγκριση') ?></small>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('member_name') ?> / Email</th>
                    <th><?= __('member_phone') ?></th>
                    <th><?= __('registration_date') ?></th>
                    <th class="text-end"><?= __('actions') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($pendingUsers as $pu): ?>
                <tr>
                    <td>
                        <strong><?= h($pu['name']) ?></strong><br>
                        <small class="text-muted"><?= h($pu['email']) ?></small>
                    </td>
                    <td><?= $pu['phone'] ? h($pu['phone']) : '<span class="text-muted">-</span>' ?></td>
                    <td><small class="text-muted"><?= formatDateTime($pu['created_at']) ?></small></td>
                    <td class="text-end">
                        <form method="post" class="d-inline">
                            <?= csrfField() ?>
                            <input type="hidden" name="user_id" value="<?= $pu['id'] ?>">
                            <input type="hidden" name="action" value="approve_registration">
                            <button type="submit" class="btn btn-sm btn-success"
                                    onclick="return confirm('<?= _t('Approve registration for', 'Έγκριση εγγραφής για') ?> <?= h(addslashes($pu['name'])) ?><?= _t('?', ';') ?>')">
                                <i class="bi bi-check-lg"></i> <?= _t('Approve', 'Έγκριση') ?>
                            </button>
                        </form>
                        <form method="post" class="d-inline ms-1">
                            <?= csrfField() ?>
                            <input type="hidden" name="user_id" value="<?= $pu['id'] ?>">
                            <input type="hidden" name="action" value="reject_registration">
                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                    onclick="return confirm('<?= _t('Reject registration for', 'Απόρριψη εγγραφής για') ?> <?= h(addslashes($pu['name'])) ?><?= _t('?', ';') ?>')">
                                <i class="bi bi-x-lg"></i> <?= _t('Reject', 'Απόρριψη') ?>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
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
            <?php if ($search || $role || $departmentId || $warehouseId): ?>
            <div class="col-md-1 d-flex align-items-end">
                <a href="members.php" class="btn btn-outline-secondary w-100" title="<?= _t('Clear filters', 'Καθαρισμός φίλτρων') ?>">
                    <i class="bi bi-x-lg"></i>
                </a>
            </div>
            <?php endif; ?>
            <div class="col-md-2 d-flex align-items-end">
                <select name="per_page" class="form-select" onchange="this.form.submit()" title="<?= _t('Records per page', 'Εγγραφές ανά σελίδα') ?>">
                    <?php foreach ([10, 20, 30, 50, 100] as $pp): ?>
                        <option value="<?= $pp ?>" <?= $perPage == $pp ? 'selected' : '' ?>><?= $pp ?> <?= _t('per page', 'ανά σελίδα') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>
</div>

<?= showFlash() ?>

<?php if (empty($members)): ?>
    <div class="alert alert-info">
        <i class="bi bi-info-circle me-2"></i><?= _t('No members found.', 'Δεν βρέθηκαν μέλη.') ?>
    </div>
<?php else: ?>
    <div class="d-flex justify-content-between align-items-center mb-2 small text-muted">
        <span><?= _t('Total:', 'Σύνολο:') ?> <strong><?= $pagination['total'] ?></strong> <?= _t('members', 'μέλη') ?></span>
        <span><?= _t('Page', 'Σελίδα') ?> <?= $pagination['current_page'] ?> <?= _t('of', 'από') ?> <?= $pagination['total_pages'] ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle">
            <thead class="table-light">
                <tr>
                    <th><?= _t('Member', 'Μέλος') ?></th>
                    <th><?= _t('Role', 'Ρόλος') ?></th>
                    <th class="text-center"><?= _t('Cohort', 'Χρονιά') ?></th>
                    <th class="text-center"><?= _t('Shifts', 'Κύκλοι Συμμετοχών') ?></th>
                    <?php if (getSetting('points_enabled', '1') === '1'): ?>
                    <th class="text-center"><?= _t('Points', 'Πόντοι') ?></th>
                    <?php endif; ?>
                    <th><?= _t('Status', 'Κατάσταση') ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($members as $v): ?>
                    <tr class="<?= !$v['is_active'] ? 'table-secondary text-muted' : '' ?>">
                        <td>
                            <a href="member-view.php?id=<?= $v['id'] ?>" class="text-decoration-none fw-semibold">
                                <?= h($v['name']) ?>
                            </a><?= memberTypeBadge($v['member_type'] ?? VTYPE_RESCUER) ?><?= positionBadge($v['position_name'] ?? '') ?>
                            <br><small class="text-muted"><?= h($v['email']) ?><?= $v['phone'] ? ' · ' . h($v['phone']) : '' ?></small>
                        </td>
                        <td>
                            <?= roleBadge($v['role']) ?>
                            <?php if (!empty($v['custom_role_name'])): ?>
                                <span class="badge rounded-pill ms-1"
                                      style="background-color:<?= h($v['custom_role_color']) ?>;color:#fff;font-size:0.75rem;">
                                    <?= h($v['custom_role_name']) ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php if ($v['cohort_year']): ?>
                                <span class="badge bg-secondary"><?= (int)$v['cohort_year'] ?></span>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?= $v['shifts_count'] ?>
                            <?php if ($v['total_hours'] > 0): ?>
                                <br><small class="text-muted"><?= number_format($v['total_hours'], 1) ?> <?= _t('hrs', 'ώρ.') ?></small>
                            <?php endif; ?>
                        </td>
                        <?php if (getSetting('points_enabled', '1') === '1'): ?>
                        <td class="text-center">
                            <span class="badge bg-warning text-dark"><?= number_format($v['total_points']) ?></span>
                        </td>
                        <?php endif; ?>
                        <td>
                            <?php if ($v['is_active']): ?>
                                <span class="badge bg-success"><?= _t('Active', 'Ενεργός') ?></span>
                            <?php else: ?>
                                <span class="badge bg-secondary"><?= _t('Inactive', 'Ανενεργός') ?></span>
                            <?php endif; ?>
                        </td>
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
                                        <a class="dropdown-item" href="member-report.php?id=<?= $v['id'] ?>" target="_blank">
                                            <i class="bi bi-file-earmark-text me-1"></i><?= _t('Report', 'Αναφορά') ?>
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" href="member-form.php?id=<?= $v['id'] ?>">
                                            <i class="bi bi-pencil me-1"></i><?= _t('Edit', 'Επεξεργασία') ?>
                                        </a>
                                    </li>
                                    <li><hr class="dropdown-divider"></li>
                                    <?php if ($v['id'] != $user['id']): ?>
                                        <li>
                                            <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#roleModal<?= $v['id'] ?>">
                                                <i class="bi bi-person-gear me-1"></i><?= _t('Change Role', 'Αλλαγή Ρόλου') ?>
                                            </a>
                                        </li>
                                        <li>
                                            <form method="post" class="d-inline">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="toggle_active">
                                                <input type="hidden" name="user_id" value="<?= $v['id'] ?>">
                                                <button type="submit" class="dropdown-item">
                                                    <?php if ($v['is_active']): ?>
                                                        <i class="bi bi-x-circle me-1"></i><?= _t('Deactivate', 'Απενεργοποίηση') ?>
                                                    <?php else: ?>
                                                        <i class="bi bi-check-circle me-1"></i><?= _t('Activate', 'Ενεργοποίηση') ?>
                                                    <?php endif; ?>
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
                                    <?php endif; ?>
                                </ul>
                            </div>
                            
                            <!-- Role Change Modal -->
                            <div class="modal fade" id="roleModal<?= $v['id'] ?>">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <form method="post">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="change_role">
                                            <input type="hidden" name="user_id" value="<?= $v['id'] ?>">
                                            <div class="modal-header">
                                                <h5 class="modal-title"><?= _t('Change Role', 'Αλλαγή Ρόλου') ?></h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body">
                                                <p><?= _t('Change role for', 'Αλλαγή ρόλου για') ?> <strong><?= h($v['name']) ?></strong></p>
                                                <select class="form-select" name="new_role" required>
                                                    <?php foreach (getLocalizedRoleLabels() as $r => $label): ?>
                                                        <?php if ($r !== ROLE_SYSTEM_ADMIN || $user['role'] === ROLE_SYSTEM_ADMIN): ?>
                                                        <?php if (in_array($r, [ROLE_DEPARTMENT_ADMIN, ROLE_SHIFT_LEADER])) continue; ?>
                                                            <option value="<?= $r ?>" <?= $v['role'] === $r ? 'selected' : '' ?>>
                                                                <?= $label ?>
                                                            </option>
                                                        <?php endif; ?>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                                                <button type="submit" class="btn btn-primary"><?= _t('Save', 'Αποθήκευση') ?></button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>

                            <?php if (isSystemAdmin() && $v['id'] != $user['id'] && $v['role'] !== ROLE_SYSTEM_ADMIN): ?>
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
                                                    <li><?= _t('Shift participations:', 'Συμμετοχές σε κύκλους συμμετοχών:') ?> <strong><?= $v['shifts_count'] ?></strong></li>
                                                    <li><?= _t('Total points:', 'Συνολικοί πόντοι:') ?> <strong><?= number_format($v['total_points']) ?></strong></li>
                                                </ul>
                                                <p class="text-danger mb-0"><i class="bi bi-info-circle me-1"></i><?= _t('The user can be restored from the <em>Deleted Users</em> page.', 'Ο χρήστης θα μπορεί να αποκατασταθεί από τη σελίδα <em>Διαγραμμένοι Χρήστες</em>.') ?></p>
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
<?php endif; // $tab === 'guests' / 'members' ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
