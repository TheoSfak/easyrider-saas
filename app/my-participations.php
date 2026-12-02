<?php
/**
 * EasyRide - My Participations
 * Μέλος βλέπει τις αιτήσεις συμμετοχής του
 */

require_once __DIR__ . '/bootstrap.php';
requireLogin();

$pageTitle = _t('My Participations', 'Οι Αιτήσεις μου');
$user = getCurrentUser();

// Get all participations for current user
$participations = dbFetchAll(
    "SELECT pr.*, 
            s.start_time, s.end_time, s.max_members,
            m.title as mission_title, m.location, m.status as mission_status,
            decider.name as decided_by_name
     FROM participation_requests pr
     JOIN shifts s ON pr.shift_id = s.id
     JOIN missions m ON s.mission_id = m.id
     LEFT JOIN users decider ON pr.decided_by = decider.id
     WHERE pr.member_id = ?
     ORDER BY s.start_time DESC",
    [$user['id']]
);

// Handle cancel action
if (isPost()) {
    verifyCsrf();
    $action = post('action');
    
    if ($action === 'cancel') {
        $prId = post('participation_id');
        
        // Verify ownership and status
        $pr = dbFetchOne(
            "SELECT * FROM participation_requests WHERE id = ? AND member_id = ? AND status = ?",
            [$prId, $user['id'], PARTICIPATION_PENDING]
        );
        
        if ($pr) {
            dbExecute(
                "UPDATE participation_requests SET status = ?, updated_at = NOW() WHERE id = ?",
                [PARTICIPATION_CANCELED_BY_USER, $prId]
            );
            logAudit('cancel_participation', 'participation_requests', $prId);
            setFlash('success', _t('Participation request canceled.', 'Η αίτηση ακυρώθηκε.'));
        } else {
            setFlash('error', _t('You cannot cancel this request.', 'Δεν μπορείτε να ακυρώσετε αυτή την αίτηση.'));
        }
        redirect('my-participations.php');
    }

    if ($action === 'respond_swap') {
        $swapId  = (int) post('swap_id');
        $response = post('response'); // 'accept' or 'decline'

        $swap = dbFetchOne(
            "SELECT ssr.*, s.start_time, s.end_time, m.title as mission_title
             FROM shift_swap_requests ssr
             JOIN shifts s ON ssr.shift_id = s.id
             JOIN missions m ON s.mission_id = m.id
             WHERE ssr.id = ? AND ssr.to_member_id = ? AND ssr.status = ?",
            [$swapId, $user['id'], SWAP_PENDING_RESPONSE]
        );

        if ($swap) {
            if ($response === 'accept') {
                dbExecute(
                    "UPDATE shift_swap_requests SET status = ?, to_member_responded_at = NOW(), updated_at = NOW() WHERE id = ?",
                    [SWAP_ACCEPTED, $swapId]
                );
                logAudit('swap_accepted', 'shift_swap_requests', $swapId);

                // Notify requester (email + in-app)
                $requester = dbFetchOne("SELECT name, email FROM users WHERE id = ?", [$swap['from_member_id']]);
                if ($requester) {
                    if (!empty($requester['email']) && isNotificationEnabled('shift_swap_accepted')) {
                        sendNotificationEmail('shift_swap_accepted', $requester['email'], [
                            'user_name'        => $requester['name'],
                            'replacement_name' => $user['name'],
                            'mission_title'    => $swap['mission_title'],
                            'shift_date'       => formatDateTime($swap['start_time'], 'd/m/Y'),
                            'shift_time'       => formatDateTime($swap['start_time'], 'H:i') . ' - ' . formatDateTime($swap['end_time'], 'H:i'),
                        ]);
                    }
                    sendNotification(
                        $swap['from_member_id'],
                        _t('Swap Accepted', 'Αποδοχή Αντικατάστασης'),
                        _t($user['name'] . ' accepted the swap request for: ' . $swap['mission_title'] . '. Pending admin approval.', 'Ο/Η ' . $user['name'] . ' αποδέχτηκε το αίτημα αντικατάστασης για: ' . $swap['mission_title'] . '. Αναμένεται έγκριση διαχειριστή.'),
                        'info', '', 'my-participations.php'
                    );
                }
                setFlash('success', _t('You accepted the request. Final approval from an administrator is pending.', 'Αποδεχτήκατε το αίτημα. Αναμένεται η τελική έγκριση από τον διαχειριστή.'));
            } else {
                dbExecute(
                    "UPDATE shift_swap_requests SET status = ?, to_member_responded_at = NOW(), updated_at = NOW() WHERE id = ?",
                    [SWAP_DECLINED, $swapId]
                );
                logAudit('swap_declined', 'shift_swap_requests', $swapId);

                // Notify requester in-app
                sendNotification(
                    $swap['from_member_id'],
                    _t('Swap Declined', 'Άρνηση Αντικατάστασης'),
                    _t($user['name'] . ' declined the swap request for: ' . $swap['mission_title'] . '. You may request another member.', 'Ο/Η ' . $user['name'] . ' αρνήθηκε το αίτημα αντικατάστασης για: ' . $swap['mission_title'] . '. Μπορείτε να ζητήσετε άλλο μέλος.'),
                    'info', '', 'my-participations.php'
                );
                setFlash('warning', _t('You declined the swap request.', 'Αρνηθήκατε το αίτημα αντικατάστασης.'));
            }
        } else {
            setFlash('error', _t('Swap request not found.', 'Δεν βρέθηκε το αίτημα αντικατάστασης.'));
        }
        redirect('my-participations.php');
    }

    if ($action === 'cancel_swap') {
        $swapId = (int) post('swap_id');
        $swap = dbFetchOne(
            "SELECT id FROM shift_swap_requests WHERE id = ? AND from_member_id = ? AND status IN (?,?)",
            [$swapId, $user['id'], SWAP_PENDING_RESPONSE, SWAP_ACCEPTED]
        );
        if ($swap) {
            dbExecute(
                "UPDATE shift_swap_requests SET status = ?, updated_at = NOW() WHERE id = ?",
                [SWAP_CANCELED, $swapId]
            );
            logAudit('swap_canceled', 'shift_swap_requests', $swapId);
            setFlash('success', _t('Swap request canceled.', 'Το αίτημα αντικατάστασης ακυρώθηκε.'));
        }
        redirect('my-participations.php');
    }
}

// Group by status
$pending  = array_filter($participations, fn($p) => $p['status'] === PARTICIPATION_PENDING);
$approved = array_filter($participations, fn($p) => $p['status'] === PARTICIPATION_APPROVED);
$rejected = array_filter($participations, fn($p) => $p['status'] === PARTICIPATION_REJECTED);
$canceled = array_filter($participations, fn($p) => in_array($p['status'], [PARTICIPATION_CANCELED_BY_USER, PARTICIPATION_CANCELED_BY_ADMIN]));

// Active NOW: approved shifts currently in progress
$now = time();
$activeNow = array_filter($approved, fn($p) =>
    strtotime($p['start_time']) <= $now && strtotime($p['end_time']) > $now
);

// Incoming swap requests (someone asked ME to cover)
$incomingSwaps = dbFetchAll(
    "SELECT ssr.*, s.start_time, s.end_time, m.title as mission_title, m.location,
            fu.name as requester_name
     FROM shift_swap_requests ssr
     JOIN shifts s ON ssr.shift_id = s.id
     JOIN missions m ON s.mission_id = m.id
     JOIN users fu ON ssr.from_member_id = fu.id
     WHERE ssr.to_member_id = ? AND ssr.status = ?
     ORDER BY ssr.created_at DESC",
    [$user['id'], SWAP_PENDING_RESPONSE]
);

// Outgoing swaps keyed by participation_id, for status badges on approved rows
$outgoingSwaps = [];
$outgoingRaw = dbFetchAll(
    "SELECT ssr.*, u.name as to_member_name
     FROM shift_swap_requests ssr
     JOIN users u ON ssr.to_member_id = u.id
     WHERE ssr.from_member_id = ? AND ssr.status IN (?,?,?)",
    [$user['id'], SWAP_PENDING_RESPONSE, SWAP_ACCEPTED, SWAP_APPROVED]
);
foreach ($outgoingRaw as $sr) {
    $outgoingSwaps[$sr['participation_id']] = $sr;
}

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0">
        <i class="bi bi-list-check me-2"></i><?= _t('My Participations', 'Οι Αιτήσεις μου') ?>
    </h1>
    <div class="d-flex gap-2">
        <a href="member-report.php?id=<?= getCurrentUserId() ?>" target="_blank" class="btn btn-outline-secondary">
            <i class="bi bi-file-earmark-text me-1"></i><?= _t('Activity Report', 'Αναφορά Δραστηριότητας') ?>
        </a>
        <a href="missions.php" class="btn btn-primary">
            <i class="bi bi-search me-1"></i><?= _t('Browse Rides', 'Αναζήτηση Δράσεων') ?>
        </a>
    </div>
</div>

<?= showFlash() ?>

<?php if (!empty($activeNow)): ?>
<!-- ═══════════════════════════════════════════════════════════
     LIVE OPS PANEL — Δράσεις Τώρα σε Εξέλιξη
═══════════════════════════════════════════════════════════ -->
<div id="liveOpsPanel" class="mb-4">
    <div class="alert alert-danger d-flex align-items-center gap-2 mb-3">
        <span class="spinner-grow spinner-grow-sm text-danger" role="status"></span>
        <?= _t('<strong>You are on an active ride!</strong> Update your status and location.', '<strong>Είστε σε ενεργή δράση!</strong> Ενημερώστε την κατάστασή σας και τη θέση σας.') ?>
    </div>

    <?php foreach ($activeNow as $p): ?>
    <?php
        $fieldStatus = $p['field_status'] ?? null;
        $statusLabels = [
            'on_way' => _t('🚗 On the Way', '🚗 Σε Κίνηση'),
            'on_site' => _t('✅ On Site', '✅ Επί Τόπου'),
            'needs_help' => _t('🆘 Needs Help', '🆘 Χρειάζεται Βοήθεια'),
        ];
        $statusColors = ['on_way' => 'warning', 'on_site' => 'success', 'needs_help' => 'danger'];
    ?>
    <div class="card border-danger mb-3">
        <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center">
            <div>
                <i class="bi bi-broadcast-pin me-2"></i>
                <strong><?= h($p['mission_title']) ?></strong>
                <span class="ms-2 text-white-50 small"><?= date('H:i', strtotime($p['start_time'])) ?> – <?= date('H:i', strtotime($p['end_time'])) ?></span>
            </div>
            <?php if ($fieldStatus): ?>
                <span class="badge bg-light text-dark" id="statusBadge-<?= $p['id'] ?>"><?= $statusLabels[$fieldStatus] ?? '' ?></span>
            <?php else: ?>
                <span class="badge bg-light text-dark" id="statusBadge-<?= $p['id'] ?>"><?= _t('— No status', '— Χωρίς κατάσταση') ?></span>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <div class="row g-3">

                <!-- GPS Ping -->
                <div class="col-md-5">
                    <p class="small text-muted mb-2"><i class="bi bi-geo-alt-fill me-1 text-primary"></i><strong><?= _t('Location Report (GPS)', 'Αναφορά Θέσης (GPS)') ?></strong></p>
                    <button type="button"
                            class="btn btn-primary w-100 btn-ping"
                            data-pr-id="<?= $p['id'] ?>"
                            data-shift-id="<?= $p['shift_id'] ?>"
                            onclick="sendGpsPing(this)">
                        <i class="bi bi-send-fill me-1"></i><?= _t('Send Location', 'Αποστολή Θέσης') ?>
                    </button>
                    <div class="mt-1 small text-muted" id="pingStatus-<?= $p['id'] ?>"></div>
                </div>

                <!-- Field Status -->
                <div class="col-md-7">
                    <p class="small text-muted mb-2"><i class="bi bi-activity me-1 text-success"></i><strong><?= _t('Field Status', 'Κατάσταση Πεδίου') ?></strong></p>
                    <div class="btn-group w-100" role="group" id="statusBtns-<?= $p['id'] ?>">
                        <button type="button"
                                class="btn btn-sm <?= $fieldStatus === 'on_way' ? 'btn-warning' : 'btn-outline-warning' ?>"
                                onclick="setStatus(this, <?= $p['id'] ?>, 'on_way')">
                            <?= _t('🚗 On the Way', '🚗 Σε Κίνηση') ?>
                        </button>
                        <button type="button"
                                class="btn btn-sm <?= $fieldStatus === 'on_site' ? 'btn-success' : 'btn-outline-success' ?>"
                                onclick="setStatus(this, <?= $p['id'] ?>, 'on_site')">
                            <?= _t('✅ On Site', '✅ Επί Τόπου') ?>
                        </button>
                        <button type="button"
                                class="btn btn-sm <?= $fieldStatus === 'needs_help' ? 'btn-danger' : 'btn-outline-danger' ?>"
                                onclick="setStatus(this, <?= $p['id'] ?>, 'needs_help')">
                            <?= _t('🆘 Help!', '🆘 Βοήθεια!') ?>
                        </button>
                    </div>
                </div>

            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!empty($incomingSwaps)): ?>
<!-- Incoming Swap Requests -->
<div class="card mb-4" style="border:2px solid #8e44ad">
    <div class="card-header text-white" style="background:#8e44ad">
        <h5 class="mb-0"><i class="bi bi-arrow-left-right me-1"></i><?= _t('Incoming Swap Requests (' . count($incomingSwaps) . ')', 'Αιτήματα Αντικατάστασης που σας απευθύνονται (' . count($incomingSwaps) . ')') ?></h5>
    </div>
    <div class="list-group list-group-flush">
        <?php foreach ($incomingSwaps as $sr): ?>
        <div class="list-group-item">
            <div class="row align-items-center">
                <div class="col">
                    <strong><?= h($sr['requester_name']) ?></strong> <?= _t('cannot attend the shift:', 'δεν μπορεί να παραστεί στον Κύκλο Συμμετοχών:') ?>
                    <div class="mt-1">
                        <i class="bi bi-flag-fill text-primary me-1"></i><?= h($sr['mission_title']) ?> &nbsp;
                        <i class="bi bi-calendar3 me-1 text-muted"></i><?= formatDateTime($sr['start_time'], 'd/m/Y') ?> &nbsp;
                        <i class="bi bi-clock me-1 text-muted"></i><?= formatDateTime($sr['start_time'], 'H:i') ?>–<?= formatDateTime($sr['end_time'], 'H:i') ?>
                    </div>
                    <?php if ($sr['message']): ?>
                    <div class="mt-1 p-2 rounded" style="background:#ede7f6;font-size:.88rem;border-left:3px solid #8e44ad">
                        <i class="bi bi-quote me-1"></i><?= h($sr['message']) ?>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="col-auto d-flex gap-2 flex-wrap mt-2 mt-md-0">
                    <form method="post" class="d-inline">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="respond_swap">
                        <input type="hidden" name="swap_id" value="<?= $sr['id'] ?>">
                        <input type="hidden" name="response" value="accept">
                        <button type="submit" class="btn btn-sm btn-success">
                            <i class="bi bi-check-lg me-1"></i><?= _t('Accept', 'Αποδοχή') ?>
                        </button>
                    </form>
                    <form method="post" class="d-inline"
                          onsubmit="return confirm(<?= htmlspecialchars(json_encode(_t('Decline this swap request?', 'Να αρνηθείτε το αίτημα αντικατάστασης;')), ENT_QUOTES, 'UTF-8') ?>)">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="respond_swap">
                        <input type="hidden" name="swap_id" value="<?= $sr['id'] ?>">
                        <input type="hidden" name="response" value="decline">
                        <button type="submit" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-x-lg me-1"></i><?= _t('Decline', 'Άρνηση') ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Stats Cards -->
<div class="row mb-4">
    <div class="col-md-3">
        <div class="card bg-warning text-dark">
            <div class="card-body text-center">
                <h3><?= count($pending) ?></h3>
                <small><?= _t('Pending', 'Εκκρεμείς') ?></small>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card bg-success text-white">
            <div class="card-body text-center">
                <h3><?= count($approved) ?></h3>
                <small><?= _t('Approved', 'Εγκεκριμένες') ?></small>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card bg-danger text-white">
            <div class="card-body text-center">
                <h3><?= count($rejected) ?></h3>
                <small><?= _t('Rejected', 'Απορριφθείσες') ?></small>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card bg-secondary text-white">
            <div class="card-body text-center">
                <h3><?= count($canceled) ?></h3>
                <small><?= _t('Canceled', 'Ακυρωμένες') ?></small>
            </div>
        </div>
    </div>
</div>

<!-- Pending Participations -->
<?php if (!empty($pending)): ?>
<div class="card mb-4 border-warning">
    <div class="card-header bg-warning text-dark">
        <h5 class="mb-0"><i class="bi bi-hourglass-split me-1"></i><?= _t('Pending Requests (' . count($pending) . ')', 'Εκκρεμείς Αιτήσεις (' . count($pending) . ')') ?></h5>
    </div>
    <div class="card-body p-0">
        <!-- Desktop/Tablet table view -->
        <div class="table-responsive d-none d-sm-block">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th><?= _t('Ride', 'Δράση') ?></th>
                        <th><?= _t('Shift', 'Κύκλος Συμμετοχών') ?></th>
                        <th><?= _t('Location', 'Τοποθεσία') ?></th>
                        <th><?= _t('Request Date', 'Ημ/νία Αίτησης') ?></th>
                        <th><?= _t('Actions', 'Ενέργειες') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pending as $p): ?>
                        <tr>
                            <td>
                                <strong><?= h($p['mission_title']) ?></strong>
                                <?php if ($p['notes']): ?>
                                    <br><small class="text-muted"><i class="bi bi-quote me-1"></i><?= h($p['notes']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= formatDateTime($p['start_time'], 'd/m/Y') ?><br>
                                <small><?= formatDateTime($p['start_time'], 'H:i') ?> - <?= formatDateTime($p['end_time'], 'H:i') ?></small>
                            </td>
                            <td><?= h($p['location']) ?></td>
                            <td><?= formatDateTime($p['created_at'], 'd/m/Y H:i') ?></td>
                            <td>
                                <form method="post" class="d-inline" onsubmit="return confirm(<?= htmlspecialchars(json_encode(_t('Cancel this request?', 'Ακύρωση της αίτησης;')), ENT_QUOTES, 'UTF-8') ?>)">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="cancel">
                                    <input type="hidden" name="participation_id" value="<?= $p['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="bi bi-x-lg"></i> <?= _t('Cancel', 'Ακύρωση') ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <!-- Mobile card view -->
        <div class="d-sm-none mobile-cards-container p-2">
            <?php foreach ($pending as $p): ?>
                <div class="card mobile-card border-warning">
                    <div class="card-body">
                        <div class="mobile-card-header">
                            <strong><?= h($p['mission_title']) ?></strong>
                            <span class="badge bg-warning text-dark"><?= _t('Pending', 'Εκκρεμεί') ?></span>
                        </div>
                        <?php if ($p['notes']): ?>
                            <div class="mobile-card-row">
                                <small class="text-muted"><i class="bi bi-quote me-1"></i><?= h($p['notes']) ?></small>
                            </div>
                        <?php endif; ?>
                        <div class="mobile-card-row">
                            <div class="mobile-card-label"><?= _t('Shift', 'Κύκλος Συμμετοχών') ?></div>
                            <small><i class="bi bi-calendar me-1"></i><?= formatDateTime($p['start_time'], 'd/m/Y') ?> &nbsp;<?= formatDateTime($p['start_time'], 'H:i') ?> - <?= formatDateTime($p['end_time'], 'H:i') ?></small>
                        </div>
                        <div class="mobile-card-row">
                            <div class="mobile-card-label"><?= _t('Location', 'Τοποθεσία') ?></div>
                            <small><i class="bi bi-geo-alt me-1"></i><?= h($p['location']) ?></small>
                        </div>
                        <div class="mobile-card-row">
                            <div class="mobile-card-label"><?= _t('Request Date', 'Ημ/νία Αίτησης') ?></div>
                            <small><?= formatDateTime($p['created_at'], 'd/m/Y H:i') ?></small>
                        </div>
                        <div class="mobile-card-actions">
                            <form method="post" class="w-100" onsubmit="return confirm(<?= htmlspecialchars(json_encode(_t('Cancel this request?', 'Ακύρωση της αίτησης;')), ENT_QUOTES, 'UTF-8') ?>)">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="cancel">
                                <input type="hidden" name="participation_id" value="<?= $p['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger w-100">
                                    <i class="bi bi-x-lg me-1"></i><?= _t('Cancel Request', 'Ακύρωση Αίτησης') ?>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Approved Participations -->
<?php if (!empty($approved)): ?>
<div class="card mb-4 border-success">
    <div class="card-header bg-success text-white">
        <h5 class="mb-0"><i class="bi bi-check-circle me-1"></i><?= _t('Approved Participations (' . count($approved) . ')', 'Εγκεκριμένες Συμμετοχές (' . count($approved) . ')') ?></h5>
    </div>
    <div class="card-body p-0">
        <!-- Desktop/Tablet table view -->
        <div class="table-responsive d-none d-sm-block">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th><?= _t('Ride', 'Δράση') ?></th>
                        <th><?= _t('Shift', 'Κύκλος Συμμετοχών') ?></th>
                        <th><?= _t('Location', 'Τοποθεσία') ?></th>
                        <th><?= _t('Status', 'Κατάσταση') ?></th>
                        <th><?= _t('Approved', 'Εγκρίθηκε') ?></th>
                        <th><?= _t('Swap', 'Αντικατάσταση') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($approved as $p): ?>
                        <?php 
                        $isPast = strtotime($p['end_time']) < time();
                        ?>
                        <tr class="<?= $isPast ? 'table-light' : '' ?>">
                            <td>
                                <strong><?= h($p['mission_title']) ?></strong>
                                <?php if ($p['notes']): ?>
                                    <br><small class="text-muted"><i class="bi bi-quote me-1"></i><?= h($p['notes']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= formatDateTime($p['start_time'], 'd/m/Y') ?><br>
                                <small><?= formatDateTime($p['start_time'], 'H:i') ?> - <?= formatDateTime($p['end_time'], 'H:i') ?></small>
                            </td>
                            <td><?= h($p['location']) ?></td>
                            <td>
                                <?php if ($p['attended']): ?>
                                    <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i><?= _t('Attended', 'Παρευρέθηκα') ?></span>
                                <?php elseif ($isPast): ?>
                                    <span class="badge bg-secondary"><?= _t('Completed', 'Ολοκληρώθηκε') ?></span>
                                <?php else: ?>
                                    <span class="badge bg-info"><?= _t('Upcoming', 'Αναμένεται') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= formatDateTime($p['decided_at'], 'd/m/Y H:i') ?>
                                <?php if ($p['decided_by_name']): ?>
                                    <br><small class="text-muted"><?= _t('by', 'από') ?> <?= h($p['decided_by_name']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!$isPast && isset($outgoingSwaps[$p['id']])): ?>
                                    <?php $sw = $outgoingSwaps[$p['id']]; ?>
                                    <?php if ($sw['status'] === SWAP_PENDING_RESPONSE): ?>
                                        <span class="badge" style="background:#8e44ad"><?= _t('Awaiting reply', 'Αναμένει απάντηση') ?></span>
                                        <br><small class="text-muted"><?= h($sw['to_member_name']) ?></small>
                                        <form method="post" class="mt-1">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="cancel_swap">
                                            <input type="hidden" name="swap_id" value="<?= $sw['id'] ?>">
                                            <button type="submit" class="btn btn-xs btn-outline-secondary" style="font-size:.75rem;padding:1px 6px">
                                                <i class="bi bi-x"></i> <?= _t('Cancel', 'Ακύρωση') ?>
                                            </button>
                                        </form>
                                    <?php elseif ($sw['status'] === SWAP_ACCEPTED): ?>
                                        <span class="badge bg-success"><?= _t('Accepted', 'Αποδεχτήκε') ?></span>
                                        <br><small class="text-muted"><?= h($sw['to_member_name']) ?></small><br>
                                        <small class="text-muted"><?= _t('Pending admin', 'Αναμένει admin') ?></small>
                                    <?php endif; ?>
                                <?php elseif (!$isPast && !isset($outgoingSwaps[$p['id']])): ?>
                                    <a href="shift-swap.php?participation_id=<?= $p['id'] ?>" class="btn btn-sm btn-outline-secondary" style="font-size:.8rem">
                                        <i class="bi bi-arrow-left-right me-1"></i><?= _t('Swap', 'Αντικατάσταση') ?>
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <!-- Mobile card view -->
        <div class="d-sm-none mobile-cards-container p-2">
            <?php foreach ($approved as $p): ?>
                <?php $isPast = strtotime($p['end_time']) < time(); ?>
                <div class="card mobile-card border-success <?= $isPast ? 'opacity-75' : '' ?>">
                    <div class="card-body">
                        <div class="mobile-card-header">
                            <strong><?= h($p['mission_title']) ?></strong>
                            <div>
                                <?php if ($p['attended']): ?>
                                    <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i><?= _t('Attended', 'Παρευρέθηκα') ?></span>
                                <?php elseif ($isPast): ?>
                                    <span class="badge bg-secondary"><?= _t('Completed', 'Ολοκληρώθηκε') ?></span>
                                <?php else: ?>
                                    <span class="badge bg-info"><?= _t('Upcoming', 'Αναμένεται') ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($p['notes']): ?>
                            <div class="mobile-card-row">
                                <small class="text-muted"><i class="bi bi-quote me-1"></i><?= h($p['notes']) ?></small>
                            </div>
                        <?php endif; ?>
                        <div class="mobile-card-row">
                            <div class="mobile-card-label"><?= _t('Shift', 'Κύκλος Συμμετοχών') ?></div>
                            <small><i class="bi bi-calendar me-1"></i><?= formatDateTime($p['start_time'], 'd/m/Y') ?> &nbsp;<?= formatDateTime($p['start_time'], 'H:i') ?> - <?= formatDateTime($p['end_time'], 'H:i') ?></small>
                        </div>
                        <div class="mobile-card-row">
                            <div class="mobile-card-label"><?= _t('Location', 'Τοποθεσία') ?></div>
                            <small><i class="bi bi-geo-alt me-1"></i><?= h($p['location']) ?></small>
                        </div>
                        <div class="mobile-card-row">
                            <div class="mobile-card-label"><?= _t('Approved', 'Εγκρίθηκε') ?></div>
                            <small><?= formatDateTime($p['decided_at'], 'd/m/Y H:i') ?>
                            <?php if ($p['decided_by_name']): ?>
                                <span class="text-muted"><?= _t('by', 'από') ?> <?= h($p['decided_by_name']) ?></span>
                            <?php endif; ?></small>
                        </div>
                        <?php if (!$isPast && isset($outgoingSwaps[$p['id']])): ?>
                            <?php $sw = $outgoingSwaps[$p['id']]; ?>
                            <?php if ($sw['status'] === SWAP_PENDING_RESPONSE): ?>
                            <div class="mobile-card-row mt-2">
                                <span class="badge" style="background:#8e44ad"><?= _t('Swap pending', 'Εκκρεμεί αίτημα αντικ.') ?></span>
                                <small class="text-muted"><?= h($sw['to_member_name']) ?></small>
                                <form method="post" class="ms-auto">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="cancel_swap">
                                    <input type="hidden" name="swap_id" value="<?= $sw['id'] ?>">
                                    <button class="btn btn-xs btn-outline-secondary" style="font-size:.75rem;padding:1px 6px"><i class="bi bi-x"></i> <?= _t('Cancel', 'Ακύρωση') ?></button>
                                </form>
                            </div>
                            <?php elseif ($sw['status'] === SWAP_ACCEPTED): ?>
                            <div class="mobile-card-row mt-2">
                                <span class="badge bg-success"><?= _t('Accepted', 'Αποδεχτήκε') ?></span>
                                <small class="text-muted"><?= h($sw['to_member_name']) ?> — <?= _t('pending admin', 'αναμένει admin') ?></small>
                            </div>
                            <?php endif; ?>
                        <?php elseif (!$isPast && !isset($outgoingSwaps[$p['id']])): ?>
                        <div class="d-grid mt-2">
                            <a href="shift-swap.php?participation_id=<?= $p['id'] ?>" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-arrow-left-right me-1"></i><?= _t('Swap', 'Αντικατάσταση') ?>
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Rejected Participations -->
<?php if (!empty($rejected)): ?>
<div class="card mb-4 border-danger">
    <div class="card-header bg-danger text-white">
        <h5 class="mb-0"><i class="bi bi-x-circle me-1"></i><?= _t('Rejected Requests (' . count($rejected) . ')', 'Απορριφθείσες Αιτήσεις (' . count($rejected) . ')') ?></h5>
    </div>
    <div class="card-body p-0">
        <!-- Desktop/Tablet table view -->
        <div class="table-responsive d-none d-sm-block">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th><?= _t('Ride', 'Δράση') ?></th>
                        <th><?= _t('Shift', 'Κύκλος Συμμετοχών') ?></th>
                        <th><?= _t('Rejection Reason', 'Λόγος Απόρριψης') ?></th>
                        <th><?= _t('Rejection Date', 'Ημ/νία Απόρριψης') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rejected as $p): ?>
                        <tr>
                            <td>
                                <strong><?= h($p['mission_title']) ?></strong>
                                <?php if ($p['notes']): ?>
                                    <br><small class="text-muted"><i class="bi bi-quote me-1"></i><?= _t('My request:', 'Η αίτησή μου:') ?> <?= h($p['notes']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= formatDateTime($p['start_time'], 'd/m/Y') ?><br>
                                <small><?= formatDateTime($p['start_time'], 'H:i') ?> - <?= formatDateTime($p['end_time'], 'H:i') ?></small>
                            </td>
                            <td>
                                <?php if ($p['rejection_reason']): ?>
                                    <span class="text-danger">
                                        <i class="bi bi-info-circle me-1"></i><?= h($p['rejection_reason']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted"><?= _t('No reason provided', 'Δεν δόθηκε αιτιολογία') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= formatDateTime($p['decided_at'], 'd/m/Y H:i') ?>
                                <?php if ($p['decided_by_name']): ?>
                                    <br><small class="text-muted"><?= _t('by', 'από') ?> <?= h($p['decided_by_name']) ?></small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <!-- Mobile card view -->
        <div class="d-sm-none mobile-cards-container p-2">
            <?php foreach ($rejected as $p): ?>
                <div class="card mobile-card border-danger">
                    <div class="card-body">
                        <div class="mobile-card-header">
                            <strong><?= h($p['mission_title']) ?></strong>
                            <span class="badge bg-danger"><?= _t('Rejected', 'Απορρίφθηκε') ?></span>
                        </div>
                        <?php if ($p['notes']): ?>
                            <div class="mobile-card-row">
                                <small class="text-muted"><i class="bi bi-quote me-1"></i><?= _t('My request:', 'Η αίτησή μου:') ?> <?= h($p['notes']) ?></small>
                            </div>
                        <?php endif; ?>
                        <div class="mobile-card-row">
                            <div class="mobile-card-label"><?= _t('Shift', 'Κύκλος Συμμετοχών') ?></div>
                            <small><i class="bi bi-calendar me-1"></i><?= formatDateTime($p['start_time'], 'd/m/Y') ?> &nbsp;<?= formatDateTime($p['start_time'], 'H:i') ?> - <?= formatDateTime($p['end_time'], 'H:i') ?></small>
                        </div>
                        <div class="mobile-card-row">
                            <div class="mobile-card-label"><?= _t('Rejection Reason', 'Λόγος Απόρριψης') ?></div>
                            <?php if ($p['rejection_reason']): ?>
                                <small class="text-danger"><i class="bi bi-info-circle me-1"></i><?= h($p['rejection_reason']) ?></small>
                            <?php else: ?>
                                <small class="text-muted"><?= _t('No reason provided', 'Δεν δόθηκε αιτιολογία') ?></small>
                            <?php endif; ?>
                        </div>
                        <div class="mobile-card-row">
                            <div class="mobile-card-label"><?= _t('Rejection Date', 'Ημ/νία Απόρριψης') ?></div>
                            <small><?= formatDateTime($p['decided_at'], 'd/m/Y H:i') ?>
                            <?php if ($p['decided_by_name']): ?>
                                <span class="text-muted"><?= _t('by', 'από') ?> <?= h($p['decided_by_name']) ?></span>
                            <?php endif; ?></small>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Canceled Participations -->
<?php if (!empty($canceled)): ?>
<div class="card mb-4">
    <div class="card-header bg-secondary text-white">
        <h5 class="mb-0"><i class="bi bi-dash-circle me-1"></i><?= _t('Canceled Requests (' . count($canceled) . ')', 'Ακυρωμένες Αιτήσεις (' . count($canceled) . ')') ?></h5>
    </div>
    <div class="card-body p-0">
        <!-- Desktop/Tablet table view -->
        <div class="table-responsive d-none d-sm-block">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th><?= _t('Ride', 'Δράση') ?></th>
                        <th><?= _t('Shift', 'Κύκλος Συμμετοχών') ?></th>
                        <th><?= _t('Status', 'Κατάσταση') ?></th>
                        <th><?= _t('Date', 'Ημ/νία') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($canceled as $p): ?>
                        <tr>
                            <td><strong><?= h($p['mission_title']) ?></strong></td>
                            <td>
                                <?= formatDateTime($p['start_time'], 'd/m/Y') ?><br>
                                <small><?= formatDateTime($p['start_time'], 'H:i') ?> - <?= formatDateTime($p['end_time'], 'H:i') ?></small>
                            </td>
                            <td>
                                <?php if ($p['status'] === PARTICIPATION_CANCELED_BY_USER): ?>
                                    <span class="badge bg-secondary"><?= _t('Canceled by you', 'Ακυρώθηκε από εσάς') ?></span>
                                <?php else: ?>
                                    <span class="badge bg-dark"><?= _t('Canceled by administrator', 'Ακυρώθηκε από διαχειριστή') ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= formatDateTime($p['updated_at'], 'd/m/Y H:i') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <!-- Mobile card view -->
        <div class="d-sm-none mobile-cards-container p-2">
            <?php foreach ($canceled as $p): ?>
                <div class="card mobile-card border-secondary">
                    <div class="card-body">
                        <div class="mobile-card-header">
                            <strong><?= h($p['mission_title']) ?></strong>
                            <div>
                                <?php if ($p['status'] === PARTICIPATION_CANCELED_BY_USER): ?>
                                    <span class="badge bg-secondary"><?= _t('By you', 'Από εσάς') ?></span>
                                <?php else: ?>
                                    <span class="badge bg-dark"><?= _t('By admin', 'Από διαχειριστή') ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="mobile-card-row">
                            <div class="mobile-card-label"><?= _t('Shift', 'Κύκλος Συμμετοχών') ?></div>
                            <small><i class="bi bi-calendar me-1"></i><?= formatDateTime($p['start_time'], 'd/m/Y') ?> &nbsp;<?= formatDateTime($p['start_time'], 'H:i') ?> - <?= formatDateTime($p['end_time'], 'H:i') ?></small>
                        </div>
                        <div class="mobile-card-row">
                            <div class="mobile-card-label"><?= _t('Cancel Date', 'Ημ/νία Ακύρωσης') ?></div>
                            <small><?= formatDateTime($p['updated_at'], 'd/m/Y H:i') ?></small>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Empty State -->
<?php if (empty($participations)): ?>
<div class="card">
    <div class="card-body text-center py-5">
        <i class="bi bi-inbox text-muted" style="font-size: 4rem;"></i>
        <h4 class="mt-3"><?= _t('You have not submitted any requests', 'Δεν έχετε υποβάλει αιτήσεις') ?></h4>
        <p class="text-muted"><?= _t('Browse rides to submit your first participation request.', 'Αναζητήστε δράσεις για να υποβάλετε την πρώτη σας αίτηση συμμετοχής.') ?></p>
        <a href="missions.php" class="btn btn-primary">
            <i class="bi bi-search me-1"></i><?= _t('Browse Rides', 'Αναζήτηση Δράσεων') ?>
        </a>
    </div>
</div>
<?php endif; ?>

<script>
let CSRF_TOKEN = '<?= csrfToken() ?>';
const GPS_I18N = <?= json_encode([
    'unsupported' => _t('GPS is not supported', 'Το GPS δεν υποστηρίζεται'),
    'locating' => _t('Locating...', 'Εντοπισμός...'),
    'sent' => _t('✅ Location sent (', '✅ Θέση εστάλη ('),
    'send_error' => _t('❌ Send error', '❌ Σφάλμα αποστολής'),
    'send_location' => _t('Send Location', 'Αποστολή Θέσης'),
    'perm_denied' => _t('GPS access denied. Check your browser location settings.', 'Η πρόσβαση GPS απορρίφθηκε. Ελέγξτε τις ρυθμίσεις τοποθεσίας του browser σας.'),
    'perm_help' => _t('Click the 🔒 icon in the address bar → Location → Allow', 'Κλικ στο εικονίδιο 🔒 στη γραμμή διεύθυνσης → Τοποθεσία → Επιτρέπεται'),
    'unavailable' => _t('Location unavailable. Please enable GPS.', 'Η θέση δεν είναι διαθέσιμη. Ενεργοποιήστε το GPS.'),
    'timeout' => _t('Location request timed out. Please try again.', 'Λήξη χρόνου εντοπισμού. Δοκιμάστε ξανά.'),
    'unknown_error' => _t('❌ Unknown GPS error', '❌ Άγνωστο σφάλμα GPS'),
]) ?>;

// ── GPS Ping ─────────────────────────────────────────────────────────────────
function sendGpsPing(btn) {
    if (!navigator.geolocation) {
        showPingStatus(btn.dataset.prId, GPS_I18N.unsupported, 'danger');
        return;
    }
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> ' + GPS_I18N.locating;

    navigator.geolocation.getCurrentPosition(
        (pos) => {
            const body = new URLSearchParams({
                csrf_token: CSRF_TOKEN,
                shift_id:   btn.dataset.shiftId,
                lat:        pos.coords.latitude,
                lng:        pos.coords.longitude,
            });
            fetch('ping-location.php', { method: 'POST', body })
                .then(r => r.json())
                .then(d => {
                    if (d.ok) {
                        showPingStatus(btn.dataset.prId, GPS_I18N.sent + d.ts + ')', 'success');
                    } else {
                        showPingStatus(btn.dataset.prId, '❌ ' + d.error, 'danger');
                    }
                })
                .catch(() => showPingStatus(btn.dataset.prId, GPS_I18N.send_error, 'danger'))
                .finally(() => {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="bi bi-send-fill me-1"></i>' + GPS_I18N.send_location;
                });
        },
        (err) => {
            let msg = '❌ ';
            switch (err.code) {
                case err.PERMISSION_DENIED:
                    msg += GPS_I18N.perm_denied;
                    // Show help tooltip
                    showPingStatus(btn.dataset.prId, msg + '<br><small class="text-muted">' + GPS_I18N.perm_help + '</small>', 'danger');
                    break;
                case err.POSITION_UNAVAILABLE:
                    msg += GPS_I18N.unavailable;
                    showPingStatus(btn.dataset.prId, msg, 'warning');
                    break;
                case err.TIMEOUT:
                    msg += GPS_I18N.timeout;
                    showPingStatus(btn.dataset.prId, msg, 'warning');
                    break;
                default:
                    showPingStatus(btn.dataset.prId, GPS_I18N.unknown_error, 'danger');
            }
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-send-fill me-1"></i>' + GPS_I18N.send_location;
        },
        { enableHighAccuracy: true, timeout: 10000 }
    );
}

function showPingStatus(prId, msg, type) {
    const el = document.getElementById('pingStatus-' + prId);
    if (el) el.innerHTML = '<span class="text-' + type + '">' + msg + '</span>';
}

// ── Field Status ─────────────────────────────────────────────────────────────
function setStatus(btn, prId, status) {
    const body = new URLSearchParams({
        csrf_token: CSRF_TOKEN,
        pr_id:   prId,
        status:  status,
    });
    // Optimistically disable all buttons in group
    const group = document.getElementById('statusBtns-' + prId);
    if (group) group.querySelectorAll('button').forEach(b => b.disabled = true);

    fetch('member-status.php', { method: 'POST', body })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                // Update badge
                const badge = document.getElementById('statusBadge-' + prId);
                if (badge) badge.textContent = d.label;

                // Re-style buttons
                const colorMap = { on_way: 'warning', on_site: 'success', needs_help: 'danger' };
                if (group) {
                    group.querySelectorAll('button').forEach(b => {
                        const s = b.getAttribute('onclick').match(/'([^']+)'\s*\)$/)?.[1];
                        if (s) {
                            const c = colorMap[s];
                            b.className = 'btn btn-sm ' + (s === d.status ? 'btn-' + c : 'btn-outline-' + c);
                        }
                        b.disabled = false;
                    });
                }

                if (status === 'needs_help') {
                    // Flash the panel red
                    const panel = btn.closest('.card');
                    if (panel) { panel.style.animation = 'pulse-red 0.5s 3'; }
                }
            }
        })
        .catch(() => { if (group) group.querySelectorAll('button').forEach(b => b.disabled = false); });
}
</script>
<style>
@keyframes pulse-red {
  0%, 100% { box-shadow: 0 0 0 0 rgba(220,53,69,0); }
  50%      { box-shadow: 0 0 0 10px rgba(220,53,69,0.4); }
}
</style>

<?php include __DIR__ . '/includes/footer.php'; ?>
