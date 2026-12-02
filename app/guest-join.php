<?php
/**
 * EasyRide - Guest Self-Join
 *
 * Public, no-login page reached via a per-mission QR/link that a road
 * captain enables from mission-view.php. Registration IS login: submitting
 * the form creates a single-mission guest account and establishes a session
 * in the same step (establishGuestSession()) — no password is ever shown.
 * If the guest reloads or switches devices, "Ήδη γραφτήκατε;" resumes their
 * session by phone number alone, scoped to this one mission.
 *
 * Access expires automatically (see bootstrap.php's guest gating block)
 * once the mission is no longer OPEN/CLOSED.
 */

require_once __DIR__ . '/bootstrap.php';

if (isLoggedIn()) {
    if (isGuest()) {
        redirect('ride-mode.php?mission_id=' . (int) (getCurrentUser()['guest_mission_id'] ?? 0));
    }
    setFlash('info', _t('You are already logged in.', 'Είστε ήδη συνδεδεμένοι.'));
    redirect('dashboard.php');
}

$appName = getSetting('app_name', 'EasyRide');
$appLogo = getSetting('app_logo', '');
$ended   = isset($_GET['ended']);
$token   = trim((string) get('token', ''));
$errors  = [];

$mission = null;
if ($token !== '') {
    $mission = dbFetchOne("SELECT * FROM missions WHERE guest_join_token = ?", [$token]);
}
$linkValid = $mission && in_array($mission['status'], [STATUS_OPEN, STATUS_CLOSED], true);

if ($linkValid && isPost()) {
    verifyCsrf();
    $action = post('action');

    if ($action === 'resume') {
        $phone = trim(post('resume_phone'));
        $guestUser = $phone !== '' ? dbFetchOne(
            "SELECT id, name FROM users
             WHERE guest_mission_id = ? AND is_guest = 1 AND phone = ? AND is_active = 1
             ORDER BY created_at DESC LIMIT 1",
            [$mission['id'], $phone]
        ) : null;

        if ($guestUser) {
            establishGuestSession((int) $guestUser['id'], $guestUser['name']);
            redirect('ride-mode.php?mission_id=' . $mission['id']);
        }
        $errors[] = _t('No participation found with this phone number for this ride.', 'Δεν βρέθηκε συμμετοχή με αυτό το τηλέφωνο σε αυτή τη δράση.');
    } elseif ($action === 'join') {
        $name  = trim(post('name'));
        $phone = trim(post('phone'));
        $waiverAccepted = post('waiver_accepted') === '1';

        if ($name === '') $errors[] = _t('Name is required.', 'Το όνομα είναι υποχρεωτικό.');
        if ($phone === '') $errors[] = _t('Phone number is required.', 'Το τηλέφωνο είναι υποχρεωτικό.');
        if (!$waiverAccepted) $errors[] = _t('You must accept the liability waiver to continue.', 'Πρέπει να αποδεχτείτε την αποποίηση ευθύνης για να συνεχίσετε.');

        if (empty($errors)) {
            $shiftId = dbFetchValue(
                "SELECT id FROM shifts WHERE mission_id = ? ORDER BY start_time ASC LIMIT 1",
                [$mission['id']]
            );
            if (!$shiftId) {
                $errors[] = _t('This ride does not have an available schedule yet. Please try again later.', 'Η δράση δεν έχει διαθέσιμο πρόγραμμα ακόμα. Δοκιμάστε αργότερα.');
            } else {
                $email = 'guest-' . $mission['id'] . '-' . bin2hex(random_bytes(16)) . '@guest.invalid';
                $passwordHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

                $userId = dbInsert(
                    "INSERT INTO users
                        (name, email, password, phone, role, member_type, is_active, is_guest, guest_mission_id, guest_waiver_accepted_at, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, 1, 1, ?, NOW(), NOW(), NOW())",
                    [$name, $email, $passwordHash, $phone, ROLE_MEMBER, VTYPE_RESCUER, $mission['id']]
                );

                dbInsert(
                    "INSERT INTO participation_requests (shift_id, member_id, status, attended, created_at, updated_at)
                     VALUES (?, ?, ?, 1, NOW(), NOW())",
                    [$shiftId, $userId, PARTICIPATION_APPROVED]
                );

                logAudit('guest_registered', 'users', $userId, null, ['mission_id' => $mission['id']]);

                establishGuestSession($userId, $name);
                redirect('ride-mode.php?mission_id=' . $mission['id']);
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?= app_lang() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= _t('Guest Join', 'Συμμετοχή Φίλου') ?> - <?= h($appName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?= rtrim(BASE_URL, '/') ?>/assets/css/theme.css?v=<?= APP_VERSION ?>" rel="stylesheet">
    <style>
        body {
            background: var(--auth-bg-gradient);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        .join-card {
            background: white;
            border-radius: 1rem;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            max-width: 460px;
            width: 100%;
        }
        .join-header {
            background: var(--auth-header-gradient);
            color: white;
            padding: 2rem;
            text-align: center;
            border-radius: 1rem 1rem 0 0;
        }
        .join-body { padding: 2rem; }
        .btn-join {
            background: var(--primary-gradient);
            border: none;
            padding: 0.75rem;
            font-weight: 500;
        }
        .btn-join:hover { background: var(--primary-gradient-hover); }
        .waiver-box {
            max-height: 160px;
            overflow-y: auto;
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: .5rem;
            padding: .75rem 1rem;
            font-size: .85rem;
            color: #495057;
        }
    </style>
</head>
<body>
<div class="py-4 w-100 d-flex justify-content-center">
<div class="join-card">
    <div class="join-header">
        <?php if (!empty($appLogo) && file_exists(__DIR__ . '/uploads/logos/' . $appLogo)): ?>
            <img src="uploads/logos/<?= h($appLogo) ?>" alt="<?= h($appName) ?>" style="max-height: 60px; margin-bottom: 10px;">
        <?php endif; ?>
        <h2><i class="bi bi-signpost-2 me-2"></i><?= _t('Guest Join', 'Συμμετοχή Φίλου') ?></h2>
        <?php if ($linkValid): ?>
            <p class="mb-0 opacity-75"><?= h($mission['title']) ?></p>
        <?php endif; ?>
    </div>
    <div class="join-body">
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <ul class="mb-0">
                    <?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($ended): ?>
            <div class="alert alert-info">
                <i class="bi bi-info-circle me-1"></i><?= _t('Your access has expired — this ride is no longer active. Thank you for riding with us!', 'Η πρόσβασή σας έληξε — η δράση δεν είναι πια ενεργή. Ευχαριστούμε που ήρθατε μαζί μας!') ?>
            </div>

        <?php elseif (!$linkValid): ?>
            <div class="alert alert-warning">
                <i class="bi bi-exclamation-triangle me-1"></i><?= _t('This link is no longer active. Ask the ride coordinator for a new link.', 'Αυτός ο σύνδεσμος δεν είναι πια ενεργός. Ζητήστε νέο σύνδεσμο από τον υπεύθυνο της δράσης.') ?>
            </div>

        <?php else: ?>
            <form method="post" action="?token=<?= h($token) ?>" class="mb-4">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="join">

                <div class="mb-3">
                    <label for="name" class="form-label"><?= _t('Name *', 'Όνομα *') ?></label>
                    <input type="text" class="form-control" id="name" name="name" value="<?= h(post('name')) ?>" required autofocus>
                </div>
                <div class="mb-3">
                    <label for="phone" class="form-label"><?= _t('Phone *', 'Τηλέφωνο *') ?></label>
                    <input type="tel" class="form-control" id="phone" name="phone" value="<?= h(post('phone')) ?>" required>
                </div>

                <div class="mb-3">
                    <label class="form-label mb-1"><?= _t('Liability Waiver', 'Αποποίηση Ευθύνης') ?></label>
                    <div class="waiver-box"><?= nl2br(h(getSetting('guest_waiver_text', ''))) ?></div>
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" name="waiver_accepted" value="1" id="waiverAccepted" required>
                        <label class="form-check-label small" for="waiverAccepted">
                            <?= _t('I accept the liability waiver above.', 'Αποδέχομαι την παραπάνω αποποίηση ευθύνης.') ?>
                        </label>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-join w-100">
                    <i class="bi bi-signpost-2 me-2"></i><?= _t('Join Ride', 'Συμμετοχή στη Δράση') ?>
                </button>
            </form>

            <hr>
            <details>
                <summary class="text-muted small" style="cursor:pointer"><?= _t('Already registered? Resume', 'Ήδη γραφτήκατε; Συνεχίστε') ?></summary>
                <form method="post" action="?token=<?= h($token) ?>" class="mt-3">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="resume">
                    <div class="input-group">
                        <input type="tel" class="form-control" name="resume_phone" placeholder="<?= _t('Phone', 'Τηλέφωνο') ?>" required>
                        <button type="submit" class="btn btn-outline-secondary"><?= _t('Resume', 'Συνέχεια') ?></button>
                    </div>
                </form>
            </details>
        <?php endif; ?>
    </div>
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<footer class="text-center mt-4 pb-3" style="color:rgba(255,255,255,0.7);font-size:0.82rem">
    <div>&copy; <?= date('Y') ?> <?= h($appName) ?>. <?= _t('All rights reserved.', 'Με επιφύλαξη παντός δικαιώματος.') ?></div>
</footer>
</body>
</html>
