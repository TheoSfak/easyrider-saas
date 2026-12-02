<?php
/**
 * EasyRide - Shift Swap / Cover Request
 * Μέλος ζητά αντικαταστάτη για εγκεκριμένο Κύκλο Συμμετοχών του
 */

require_once __DIR__ . '/bootstrap.php';
requireLogin();

$pageTitle = _t('Swap Request', 'Αίτημα Αντικατάστασης');
$user = getCurrentUser();

$prId = (int) get('participation_id');
if (!$prId) {
    setFlash('error', _t('Invalid participation request.', 'Μη έγκυρη αίτηση συμμετοχής.'));
    redirect('my-participations.php');
}

// Verify participation belongs to current user, is APPROVED, shift is in the future
$participation = dbFetchOne(
    "SELECT pr.*, s.start_time, s.end_time, s.mission_id, s.max_members,
            m.title as mission_title, m.location, m.status as mission_status
     FROM participation_requests pr
     JOIN shifts s ON pr.shift_id = s.id
     JOIN missions m ON s.mission_id = m.id
     WHERE pr.id = ? AND pr.member_id = ? AND pr.status = ?",
    [$prId, $user['id'], PARTICIPATION_APPROVED]
);

if (!$participation) {
    setFlash('error', _t('Approved participation request not found.', 'Δεν βρέθηκε εγκεκριμένη αίτηση συμμετοχής.'));
    redirect('my-participations.php');
}

if (strtotime($participation['start_time']) <= time()) {
    setFlash('error', _t('You cannot request a swap for a participation round that has already started.', 'Δεν μπορείτε να ζητήσετε αντικατάσταση για Κύκλο Συμμετοχών που έχει ήδη ξεκινήσει.'));
    redirect('my-participations.php');
}

// Check no active swap request already exists for this participation
$existingSwap = dbFetchOne(
    "SELECT id, status FROM shift_swap_requests WHERE participation_id = ? AND status IN (?,?)",
    [$prId, SWAP_PENDING_RESPONSE, SWAP_ACCEPTED]
);

if ($existingSwap) {
    setFlash('warning', _t('An active swap request already exists for this participation round.', 'Υπάρχει ήδη ενεργό αίτημα αντικατάστασης για αυτόν τον Κύκλο Συμμετοχών.'));
    redirect('my-participations.php');
}

// Handle POST — submit swap request
if (isPost()) {
    verifyCsrf();
    $toMemberId = (int) post('to_member_id');
    $message       = trim(post('message', ''));

    if (!$toMemberId) {
        setFlash('error', _t('Please select a member.', 'Παρακαλώ επιλέξτε μέλος.'));
        redirect('shift-swap.php?participation_id=' . $prId);
    }

    $replacement = dbFetchOne(
        "SELECT id, name, email FROM users WHERE id = ? AND is_active = 1 AND deleted_at IS NULL AND id != ?",
        [$toMemberId, $user['id']]
    );

    if (!$replacement) {
        setFlash('error', _t('Invalid member.', 'Μη έγκυρο μέλος.'));
        redirect('shift-swap.php?participation_id=' . $prId);
    }

    // Verify they're not already in this shift
    $alreadyIn = dbFetchValue(
        "SELECT COUNT(*) FROM participation_requests WHERE shift_id = ? AND member_id = ? AND status IN (?,?)",
        [$participation['shift_id'], $toMemberId, PARTICIPATION_PENDING, PARTICIPATION_APPROVED]
    );

    if ($alreadyIn) {
        setFlash('error', _t(h($replacement['name']) . ' is already participating in this participation round.', 'Ο/Η ' . h($replacement['name']) . ' συμμετέχει ήδη σε αυτόν τον Κύκλο Συμμετοχών.'));
        redirect('shift-swap.php?participation_id=' . $prId);
    }

    // Create swap request
    $swapId = dbInsert(
        "INSERT INTO shift_swap_requests 
         (participation_id, from_member_id, to_member_id, shift_id, message, status, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())",
        [$prId, $user['id'], $toMemberId, $participation['shift_id'], $message ?: null, SWAP_PENDING_RESPONSE]
    );

    logAudit('swap_requested', 'shift_swap_requests', $swapId);

    // Build action URL (appBaseUrl avoids Host-header-derived links in emails)
    $actionUrl  = appBaseUrl() . '/my-participations.php';

    // Email to replacement member
    if (!empty($replacement['email']) && isNotificationEnabled('shift_swap_requested')) {
        sendNotificationEmail('shift_swap_requested', $replacement['email'], [
            'user_name'      => $replacement['name'],
            'requester_name' => $user['name'],
            'mission_title'  => $participation['mission_title'],
            'shift_date'     => formatDateTime($participation['start_time'], 'd/m/Y'),
            'shift_time'     => formatDateTime($participation['start_time'], 'H:i') . ' - ' . formatDateTime($participation['end_time'], 'H:i'),
            'location'       => $participation['location'] ?: _t('To be announced', 'Θα ανακοινωθεί'),
            'message'        => $message,
            'action_url'     => $actionUrl,
        ]);
    }

    // In-app notification to replacement member
    sendNotification(
        $toMemberId,
        _t('Swap Request', 'Αίτημα Αντικατάστασης'),
        _t($user['name'] . ' is asking you to replace them in the participation round: ' . $participation['mission_title'] . ' (' . formatDateTime($participation['start_time']) . ')', 'Ο/Η ' . $user['name'] . ' σας ζητά να τον/την αντικαταστήσετε στον Κύκλο Συμμετοχών: ' .
        $participation['mission_title'] . ' (' . formatDateTime($participation['start_time']) . ')'),
        'info', '', 'my-participations.php'
    );

    setFlash('success', _t('The request was sent to ' . h($replacement['name']) . ' and is awaiting their acceptance.', 'Το αίτημα στάλθηκε στον/ην ' . h($replacement['name']) . ' και αναμένει την αποδοχή του/της.'));
    redirect('my-participations.php');
}

// Eligible members: active, not already in the shift, not current user
$eligibleMembers = dbFetchAll(
    "SELECT u.id, u.name
     FROM users u
     WHERE u.is_active = 1
       AND u.deleted_at IS NULL
       AND u.id != ?
       AND u.id NOT IN (
           SELECT member_id FROM participation_requests
           WHERE shift_id = ? AND status IN (?,?)
       )
     ORDER BY u.name ASC",
    [$user['id'], $participation['shift_id'], PARTICIPATION_PENDING, PARTICIPATION_APPROVED]
);

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-0"><i class="bi bi-arrow-left-right me-2 text-purple"></i><?= _t('Swap Request', 'Αίτημα Αντικατάστασης') ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="my-participations.php"><?= _t('My Participations', 'Οι Αιτήσεις μου') ?></a></li>
                <li class="breadcrumb-item active"><?= _t('Swap', 'Αντικατάσταση') ?></li>
            </ol>
        </nav>
    </div>
</div>

<?= displayFlash() ?>

<!-- Shift info card -->
<div class="card mb-4 border-success">
    <div class="card-header bg-success text-white">
        <h6 class="mb-0"><i class="bi bi-calendar-check me-1"></i><?= _t('Your Participation Round', 'Ο Κύκλος Συμμετοχών σας') ?></h6>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-sm-6">
                <div class="text-muted small text-uppercase fw-semibold mb-1"><?= _t('Ride', 'Αποστολή') ?></div>
                <strong><?= h($participation['mission_title']) ?></strong>
            </div>
            <div class="col-sm-3">
                <div class="text-muted small text-uppercase fw-semibold mb-1"><?= _t('Date', 'Ημερομηνία') ?></div>
                <strong><?= formatDateTime($participation['start_time'], 'd/m/Y') ?></strong>
            </div>
            <div class="col-sm-3">
                <div class="text-muted small text-uppercase fw-semibold mb-1"><?= _t('Time', 'Ώρες') ?></div>
                <strong><?= formatDateTime($participation['start_time'], 'H:i') ?> – <?= formatDateTime($participation['end_time'], 'H:i') ?></strong>
            </div>
            <?php if ($participation['location']): ?>
            <div class="col-sm-6">
                <div class="text-muted small text-uppercase fw-semibold mb-1"><?= _t('Location', 'Τοποθεσία') ?></div>
                <?= h($participation['location']) ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header" style="background:linear-gradient(135deg,#ede7f6,#f3e5f5);border-bottom:2px solid #8e44ad">
        <h5 class="mb-0" style="color:#6a1b9a"><i class="bi bi-person-fill-gear me-2"></i><?= _t('Select Replacement', 'Επιλογή Αντικαταστάτη') ?></h5>
    </div>
    <div class="card-body">
        <?php if (empty($eligibleMembers)): ?>
            <div class="alert alert-warning">
                <i class="bi bi-exclamation-triangle me-1"></i>
                <?= _t('There are no available members for replacement in this participation round.', 'Δεν υπάρχουν διαθέσιμα μέλη για αντικατάσταση σε αυτόν τον Κύκλο Συμμετοχών.') ?>
            </div>
        <?php else: ?>
        <div class="alert alert-info d-flex gap-2">
            <i class="bi bi-info-circle-fill flex-shrink-0 mt-1"></i>
            <div>
                <?= _t('Select a member and send them a request. If they accept, an administrator will give final approval for the change.', 'Επιλέξτε ένα μέλος και στείλτε του αίτημα. Αν αποδεχτεί, ο διαχειριστής θα εγκρίνει τελικά την αλλαγή.') ?>
            </div>
        </div>
        <form method="post">
            <?= csrfField() ?>
            <div class="mb-3">
                <label for="to_member_id" class="form-label fw-semibold"><?= _t('Replacement member', 'Μέλος αντικατάστασης') ?> <span class="text-danger">*</span></label>
                <select name="to_member_id" id="to_member_id" class="form-select" required>
                    <option value=""><?= _t('— Select member —', '— Επιλέξτε μέλος —') ?></option>
                    <?php foreach ($eligibleMembers as $v): ?>
                        <option value="<?= $v['id'] ?>"><?= h($v['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text"><?= _t('Only active members who are not already participating in this participation round are shown.', 'Εμφανίζονται μόνο ενεργοί μέλη που δεν συμμετέχουν ήδη στον Κύκλο Συμμετοχών.') ?></div>
            </div>
            <div class="mb-4">
                <label for="message" class="form-label fw-semibold"><?= _t('Message', 'Μήνυμα') ?> <span class="text-muted"><?= _t('(optional)', '(προαιρετικό)') ?></span></label>
                <textarea name="message" id="message" class="form-control" rows="3"
                          placeholder="<?= h(_t('e.g. I have an emergency — thanks if you can cover for me!', 'π.χ. Έχω έκτακτη ανάγκη — ευχαριστώ αν μπορέσεις να με καλύψεις!')) ?>"></textarea>
            </div>
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary" style="background:#8e44ad;border-color:#8e44ad">
                    <i class="bi bi-send me-1"></i><?= _t('Send Request', 'Αποστολή Αιτήματος') ?>
                </button>
                <a href="my-participations.php" class="btn btn-outline-secondary"><?= _t('Cancel', 'Ακύρωση') ?></a>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
