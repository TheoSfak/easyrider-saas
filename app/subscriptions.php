<?php
/**
 * EasyRide - Συνδρομές Μελών (member annual dues + payment history)
 */
require_once __DIR__ . '/bootstrap.php';
requireRole([ROLE_SYSTEM_ADMIN, ROLE_DEPARTMENT_ADMIN]);
require_once __DIR__ . '/includes/subscription-iris.php';

$pageTitle = _t('Member Subscriptions', 'Συνδρομές Μελών');
$currentUser = getCurrentUser();
$action = post('action', '');

// =============================================
// POST handlers
// =============================================
if ($action === 'record_payment') {
    verifyCsrf();
    $memberId = (int) post('user_id');
    $paymentDate = post('payment_date', date('Y-m-d'));
    $coverageYears = max(1, min(10, (int) post('coverage_years', 1)));
    $amountRaw = post('amount', '');
    $amount = $amountRaw === '' ? null : max(0, (float) str_replace(',', '.', $amountRaw));
    $paymentMethod = trim((string) post('payment_method', ''));
    $receiptNumber = trim((string) post('receipt_number', ''));
    $notes = trim((string) post('notes', ''));

    $member = dbFetchOne("SELECT id, name, is_guest FROM users WHERE id = ? AND deleted_at IS NULL", [$memberId]);
    if (!$member || (int)($member['is_guest'] ?? 0) === 1) {
        setFlash('error', _t('Member not found.', 'Το μέλος δεν βρέθηκε.'));
        redirect('subscriptions.php');
    }
    if (!strtotime($paymentDate)) {
        setFlash('error', _t('Invalid payment date.', 'Μη έγκυρη ημερομηνία πληρωμής.'));
        redirect('subscriptions.php');
    }

    $current = dbFetchOne(
        "SELECT * FROM member_subscriptions WHERE user_id = ? ORDER BY expiry_date DESC, id DESC LIMIT 1",
        [$memberId]
    );
    if ($current && strtotime($paymentDate) < strtotime($current['payment_date'])) {
        setFlash('error', _t('Payment date cannot be earlier than the last recorded payment (' . formatDate($current['payment_date']) . ').', 'Η ημερομηνία πληρωμής δεν μπορεί να είναι πριν την τελευταία καταχωρημένη πληρωμή (' . formatDate($current['payment_date']) . ').'));
        redirect('subscriptions.php?user_id=' . $memberId . '&open_payment=1');
    }
    $duplicatePayment = dbFetchOne(
        "SELECT id FROM member_subscriptions WHERE user_id = ? AND payment_date = ?",
        [$memberId, $paymentDate]
    );
    if ($duplicatePayment) {
        setFlash('error', _t('A payment is already recorded for this member on the same date (' . formatDate($paymentDate) . '). If this is a different payment, use a different date or edit the existing record.', 'Υπάρχει ήδη καταχωρημένη πληρωμή για αυτό το μέλος με την ίδια ημερομηνία (' . formatDate($paymentDate) . '). Αν πρόκειται για διαφορετική πληρωμή, χρησιμοποιήστε διαφορετική ημερομηνία ή επεξεργαστείτε την υπάρχουσα εγγραφή.'));
        redirect('subscriptions.php?user_id=' . $memberId . '&open_payment=1');
    }

    $calc = calculateSubscriptionExpiry($current, $paymentDate, $coverageYears);

    // Optional receipt upload — PDF as-is, images resized to a 1920x1080 bound.
    $receiptOriginalName = null;
    $receiptStoredName = null;
    if (!empty($_FILES['receipt_file']['name']) && $_FILES['receipt_file']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['receipt_file'];
        $allowedMime = ['application/pdf', 'image/jpeg', 'image/png'];
        $mime = class_exists('finfo')
            ? (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])
            : mime_content_type($file['tmp_name']);
        if (!in_array($mime, $allowedMime, true)) {
            setFlash('error', _t('Receipt must be PDF, JPG, or PNG.', 'Η απόδειξη πρέπει να είναι PDF, JPG ή PNG.'));
            redirect('subscriptions.php?user_id=' . $memberId . '&open_payment=1');
        }
        if ($file['size'] > 10 * 1024 * 1024) {
            setFlash('error', _t('Receipt cannot exceed 10MB.', 'Η απόδειξη δεν μπορεί να ξεπερνά τα 10MB.'));
            redirect('subscriptions.php?user_id=' . $memberId . '&open_payment=1');
        }
        $destDir = __DIR__ . '/uploads/subscription-receipts/';
        if (!is_dir($destDir)) {
            mkdir($destDir, 0755, true);
        }
        $receiptOriginalName = basename($file['name']);
        $ext = $mime === 'application/pdf' ? 'pdf' : ($mime === 'image/png' ? 'png' : 'jpg');
        $receiptStoredName = 'receipt_' . $memberId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destPath = $destDir . $receiptStoredName;

        if ($mime === 'application/pdf') {
            move_uploaded_file($file['tmp_name'], $destPath);
        } else {
            $src = $mime === 'image/png' ? imagecreatefrompng($file['tmp_name']) : imagecreatefromjpeg($file['tmp_name']);
            if ($src) {
                $srcW = imagesx($src);
                $srcH = imagesy($src);
                $maxW = 1920;
                $maxH = 1080;
                $scale = min(1, min($maxW / $srcW, $maxH / $srcH));
                $destW = (int) round($srcW * $scale);
                $destH = (int) round($srcH * $scale);
                $dst = imagecreatetruecolor($destW, $destH);
                if ($mime === 'image/png') {
                    imagesavealpha($dst, true);
                    $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                    imagefill($dst, 0, 0, $transparent);
                }
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $destW, $destH, $srcW, $srcH);
                if ($mime === 'image/png') {
                    imagepng($dst, $destPath);
                } else {
                    imagejpeg($dst, $destPath, 85);
                }
                imagedestroy($src);
                imagedestroy($dst);
            } else {
                $receiptOriginalName = null;
                $receiptStoredName = null;
            }
        }
    }

    $newId = dbInsert(
        "INSERT INTO member_subscriptions
            (user_id, payment_date, expiry_date, renewal_kind, coverage_years, amount, payment_method, receipt_number, receipt_original_name, receipt_stored_name, notes, created_by, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
        [
            $memberId, $paymentDate, $calc['expiry_date'], $calc['renewal_kind'], $coverageYears,
            $amount, $paymentMethod ?: null, $receiptNumber ?: null, $receiptOriginalName, $receiptStoredName,
            $notes ?: null, $currentUser['id'],
        ]
    );
    subscriptionIrisCompleteLatestRequest($memberId);
    logAudit('record_subscription_payment', 'member_subscriptions', $newId, $member['name']);
    setFlash('success', _t('Payment recorded. New expiry: ' . formatDate($calc['expiry_date']) . '.', 'Η πληρωμή καταχωρήθηκε. Νέα λήξη: ' . formatDate($calc['expiry_date']) . '.'));
    redirect('subscriptions.php?user_id=' . $memberId);

} elseif ($action === 'edit_subscription') {
    verifyCsrf();
    $subId = (int) post('id');
    $sub = dbFetchOne("SELECT * FROM member_subscriptions WHERE id = ?", [$subId]);
    if (!$sub) {
        setFlash('error', _t('Payment not found.', 'Η πληρωμή δεν βρέθηκε.'));
        redirect('subscriptions.php');
    }
    $paymentDate = post('payment_date', $sub['payment_date']);
    $expiryDate = post('expiry_date', $sub['expiry_date']);
    $coverageYears = max(1, min(10, (int) post('coverage_years', $sub['coverage_years'])));
    $amountRaw = post('amount', '');
    $amount = $amountRaw === '' ? null : max(0, (float) str_replace(',', '.', $amountRaw));
    $paymentMethod = trim((string) post('payment_method', ''));
    $receiptNumber = trim((string) post('receipt_number', ''));
    $notes = trim((string) post('notes', ''));

    if (!strtotime($paymentDate) || !strtotime($expiryDate)) {
        setFlash('error', _t('Invalid dates.', 'Μη έγκυρες ημερομηνίες.'));
        redirect('subscriptions.php?user_id=' . $sub['user_id']);
    }

    $expiryChanged = $expiryDate !== $sub['expiry_date'];
    $resetSql = $expiryChanged ? ", reminder_sent_3m = 0, reminder_sent_1m = 0, reminder_sent_1w = 0, reminder_sent_expired = 0" : "";

    dbExecute(
        "UPDATE member_subscriptions SET payment_date = ?, expiry_date = ?, coverage_years = ?, amount = ?, payment_method = ?, receipt_number = ?, notes = ?{$resetSql} WHERE id = ?",
        [$paymentDate, $expiryDate, $coverageYears, $amount, $paymentMethod ?: null, $receiptNumber ?: null, $notes ?: null, $subId]
    );
    logAudit('edit_subscription_payment', 'member_subscriptions', $subId, (string)$sub['user_id']);
    setFlash('success', _t('Payment updated.', 'Η πληρωμή ενημερώθηκε.'));
    redirect('subscriptions.php?user_id=' . $sub['user_id']);

} elseif ($action === 'delete_subscription') {
    verifyCsrf();
    $subId = (int) post('id');
    if (post('delete_confirmed') !== '1') {
        setFlash('error', _t('Delete confirmation is required.', 'Απαιτείται επιβεβαίωση διαγραφής.'));
        redirect('subscriptions.php');
    }
    $sub = dbFetchOne("SELECT * FROM member_subscriptions WHERE id = ?", [$subId]);
    if ($sub) {
        if (!empty($sub['receipt_stored_name'])) {
            $receiptPath = __DIR__ . '/uploads/subscription-receipts/' . $sub['receipt_stored_name'];
            if (file_exists($receiptPath)) {
                unlink($receiptPath);
            }
        }
        dbExecute("DELETE FROM member_subscriptions WHERE id = ?", [$subId]);
        logAudit('delete_subscription_payment', 'member_subscriptions', $subId, (string)$sub['user_id']);
        setFlash('success', _t('Payment deleted.', 'Η πληρωμή διαγράφηκε.'));
    }
    redirect('subscriptions.php');

} elseif ($action === 'mark_iris_seen') {
    verifyCsrf();
    $requestId = (int) post('request_id');
    $updated = subscriptionIrisMarkSeen($requestId, (int) $currentUser['id']);
    if ($updated) {
        logAudit('mark_iris_seen', 'subscription_iris_requests', $requestId, (string)$updated['user_id']);
        setFlash('success', _t('IRIS report marked as seen.', 'Η αναφορά IRIS σημειώθηκε ως ειδοποιημένη.'));
    } else {
        setFlash('error', _t('IRIS request not found or already processed.', 'Το αίτημα IRIS δεν βρέθηκε ή έχει ήδη διεκπεραιωθεί.'));
    }
    redirect('subscriptions.php');
}

// =============================================
// List view (latest subscription per member, filterable) or full history
// =============================================
$filter = get('filter', 'all');
$openForUserId = (int) get('user_id', 0);
$openPayment = get('open_payment', '') === '1';
$showHistory = get('show_history', '') === '1';

$dateCondition = match ($filter) {
    'expiring_week'    => "AND ms.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)",
    'expiring_month'   => "AND ms.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)",
    'expiring_quarter' => "AND ms.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 90 DAY)",
    'expired'          => "AND ms.expiry_date < CURDATE()",
    default             => "",
};

if ($showHistory) {
    $listRows = dbFetchAll(
        "SELECT ms.*, u.name AS member_name, u.email AS member_email
         FROM member_subscriptions ms
         JOIN users u ON u.id = ms.user_id
         WHERE u.deleted_at IS NULL
         ORDER BY ms.payment_date DESC, ms.id DESC"
    );
} else {
    $listRows = dbFetchAll(
        "SELECT ms.*, u.name AS member_name, u.email AS member_email
         FROM member_subscriptions ms
         JOIN users u ON u.id = ms.user_id
         WHERE ms.id = (SELECT id FROM member_subscriptions WHERE user_id = ms.user_id ORDER BY expiry_date DESC, id DESC LIMIT 1)
           AND u.deleted_at IS NULL
           {$dateCondition}
         ORDER BY ms.expiry_date ASC"
    );
}
$latestSubscriptions = $listRows; // kept for template compatibility with Task 5/6

if (get('export') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="subscriptions_' . ($showHistory ? 'history_' : '') . date('Y-m-d_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputs($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel renders Greek correctly
    fputcsv($out, [
        _t('Member', 'Μέλος'),
        'Email',
        _t('Payment', 'Πληρωμή'),
        _t('Expiry', 'Λήξη'),
        _t('Years', 'Έτη'),
        _t('Amount', 'Ποσό'),
        _t('Method', 'Τρόπος'),
        _t('Receipt No.', 'Αρ. απόδειξης'),
        _t('Notes', 'Σημειώσεις'),
    ]);
    foreach ($listRows as $row) {
        fputcsv($out, [
            $row['member_name'], $row['member_email'], $row['payment_date'], $row['expiry_date'],
            $row['coverage_years'], $row['amount'], $row['payment_method'], $row['receipt_number'], $row['notes'],
        ]);
    }
    fclose($out);
    exit;
}

$allMembers = dbFetchAll(
    "SELECT id, name FROM users WHERE deleted_at IS NULL AND (is_guest = 0 OR is_guest IS NULL) ORDER BY name"
);

$pendingIrisRequests = dbFetchAll(
    "SELECT sir.*, u.name AS member_name
     FROM subscription_iris_requests sir
     JOIN users u ON u.id = sir.user_id
     WHERE sir.status = 'REPORTED'
     ORDER BY sir.payment_reported_at ASC"
);

$prefillIrisRequest = null;
$irisRequestId = (int) get('iris_request', 0);
if ($irisRequestId) {
    $prefillIrisRequest = dbFetchOne("SELECT * FROM subscription_iris_requests WHERE id = ?", [$irisRequestId]);
    if ($prefillIrisRequest) {
        $openForUserId = (int) $prefillIrisRequest['user_id'];
        $openPayment = true;
    }
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0"><i class="bi bi-cash-coin me-2"></i><?= _t('Member Subscriptions', 'Συνδρομές Μελών') ?></h1>
        <div class="d-flex gap-2">
            <a href="subscriptions.php?<?= h(http_build_query(array_filter(['show_history' => $showHistory ? null : '1', 'filter' => $filter]))) ?>" class="btn btn-outline-secondary">
                <i class="bi bi-clock-history me-1"></i><?= $showHistory ? _t('Current list', 'Τρέχουσα λίστα') : _t('Full history', 'Πλήρες ιστορικό') ?>
            </a>
            <a href="subscriptions.php?<?= h(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-outline-secondary">
                <i class="bi bi-download me-1"></i>Excel
            </a>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#paymentModal">
                <i class="bi bi-plus-lg me-1"></i><?= _t('New payment', 'Νέα πληρωμή') ?>
            </button>
        </div>
    </div>

    <?php if (!empty($pendingIrisRequests)): ?>
    <div class="card border-info mb-3">
        <div class="card-header bg-info bg-opacity-10"><i class="bi bi-phone-vibrate me-1"></i><?= _t('Pending IRIS payment reports', 'Αναφορές πληρωμής IRIS σε αναμονή') ?> (<?= count($pendingIrisRequests) ?>)</div>
        <div class="list-group list-group-flush">
            <?php foreach ($pendingIrisRequests as $req): ?>
            <div class="list-group-item d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <strong><?= h($req['member_name']) ?></strong>
                    — <?= number_format((float)$req['total_amount'], 2) ?>€ (<?= (int)$req['coverage_years'] ?> <?= _t('year(s)', 'έτος/η') ?>)
                    <span class="text-muted small"><?= _t('reported payment', 'ανέφερε πληρωμή') ?> <?= h(formatDateTime($req['payment_reported_at'])) ?></span>
                </div>
                <div class="d-flex gap-2">
                    <form method="post" class="d-inline">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="mark_iris_seen">
                        <input type="hidden" name="request_id" value="<?= (int)$req['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-info"><i class="bi bi-eye me-1"></i><?= _t('Seen', 'Είδα') ?></button>
                    </form>
                    <a href="subscriptions.php?iris_request=<?= (int)$req['id'] ?>" class="btn btn-sm btn-primary">
                        <i class="bi bi-check-lg me-1"></i><?= _t('Record payment', 'Καταχώρηση πληρωμής') ?>
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!$showHistory): ?>
    <ul class="nav nav-pills mb-3">
        <?php foreach ([
            'all' => _t('All', 'Όλα'), 'expiring_week' => _t('Expiring in 7 days', 'Λήξη σε 7 ημέρες'), 'expiring_month' => _t('Expiring in 30 days', 'Λήξη σε 30 ημέρες'),
            'expiring_quarter' => _t('Expiring in 90 days', 'Λήξη σε 90 ημέρες'), 'expired' => _t('Expired', 'Ληγμένες'),
        ] as $key => $label): ?>
        <li class="nav-item">
            <a class="nav-link <?= $filter === $key ? 'active' : '' ?>" href="subscriptions.php?filter=<?= h($key) ?>"><?= h($label) ?></a>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php else: ?>
    <p class="text-muted mb-3"><i class="bi bi-info-circle me-1"></i><?= _t('Full history of all payments (not only the latest per member).', 'Πλήρες ιστορικό όλων των πληρωμών (όχι μόνο η τελευταία ανά μέλος).') ?></p>
    <?php endif; ?>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= _t('Member', 'Μέλος') ?></th>
                            <th><?= _t('Last payment', 'Τελευταία πληρωμή') ?></th>
                            <th><?= _t('Expiry', 'Λήξη') ?></th>
                            <th><?= _t('Amount', 'Ποσό') ?></th>
                            <th><?= _t('Method', 'Τρόπος') ?></th>
                            <th class="text-end"><?= _t('Actions', 'Ενέργειες') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($latestSubscriptions)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4"><?= _t('No subscriptions found.', 'Δεν βρέθηκαν συνδρομές.') ?></td></tr>
                        <?php endif; ?>
                        <?php foreach ($latestSubscriptions as $row): ?>
                        <?php $daysLeft = (int)floor((strtotime($row['expiry_date']) - strtotime(date('Y-m-d'))) / 86400); ?>
                        <tr>
                            <td><a href="member-view.php?id=<?= (int)$row['user_id'] ?>"><?= h($row['member_name']) ?></a></td>
                            <td><?= h(formatDate($row['payment_date'])) ?></td>
                            <td>
                                <?= h(formatDate($row['expiry_date'])) ?>
                                <span class="badge bg-<?= $daysLeft < 0 ? 'danger' : ($daysLeft <= 30 ? 'warning' : 'success') ?>">
                                    <?= $daysLeft < 0 ? _t('Expired', 'Ληγμένη') : $daysLeft . 'd' ?>
                                </span>
                            </td>
                            <td><?= $row['amount'] !== null ? number_format((float)$row['amount'], 2) . '€' : '—' ?></td>
                            <td><?= h($row['payment_method'] ?? '—') ?></td>
                            <td class="text-end">
                                <a href="subscriptions.php?user_id=<?= (int)$row['user_id'] ?>&open_payment=1" class="btn btn-sm btn-outline-primary" title="<?= _t('New payment', 'Νέα πληρωμή') ?>">
                                    <i class="bi bi-plus-lg"></i>
                                </a>
                                <button type="button" class="btn btn-sm btn-outline-secondary"
                                    onclick='subscriptionOpenEdit(<?= json_encode([
                                        "id" => (int)$row["id"], "user_id" => (int)$row["user_id"], "member_name" => $row["member_name"],
                                        "payment_date" => $row["payment_date"], "expiry_date" => $row["expiry_date"],
                                        "coverage_years" => (int)$row["coverage_years"], "amount" => $row["amount"],
                                        "payment_method" => $row["payment_method"], "receipt_number" => $row["receipt_number"],
                                        "notes" => $row["notes"],
                                    ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>)' title="<?= _t('Edit', 'Επεξεργασία') ?>">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="post" class="d-inline" onsubmit="return confirm(<?= h(json_encode(_t('Delete this payment?', 'Διαγραφή αυτής της πληρωμής;'), JSON_UNESCAPED_UNICODE)) ?>);">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete_subscription">
                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                    <input type="hidden" name="delete_confirmed" value="1">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="<?= _t('Delete', 'Διαγραφή') ?>">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="paymentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="post" enctype="multipart/form-data">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="record_payment">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-cash-coin me-2"></i><?= _t('Record Payment', 'Καταχώρηση Πληρωμής') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Member', 'Μέλος') ?></label>
                        <select class="form-select" name="user_id" required>
                            <option value=""><?= _t('— Select —', '— Επιλέξτε —') ?></option>
                            <?php foreach ($allMembers as $m): ?>
                            <option value="<?= (int)$m['id'] ?>" <?= $openForUserId === (int)$m['id'] ? 'selected' : '' ?>><?= h($m['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($prefillIrisRequest): ?>
                    <input type="hidden" name="iris_request_id" value="<?= (int)$prefillIrisRequest['id'] ?>">
                    <div class="alert alert-info py-2"><?= _t('Prefilled from IRIS report: ' . (int)$prefillIrisRequest['coverage_years'] . ' year(s), ' . number_format((float)$prefillIrisRequest['total_amount'], 2) . '€.', 'Προσυμπλήρωση από αναφορά IRIS: ' . (int)$prefillIrisRequest['coverage_years'] . ' έτος/η, ' . number_format((float)$prefillIrisRequest['total_amount'], 2) . '€.') ?></div>
                    <?php endif; ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label"><?= _t('Payment date', 'Ημερομηνία πληρωμής') ?></label>
                            <input type="date" class="form-control" name="payment_date" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><?= _t('Coverage years', 'Έτη κάλυψης') ?></label>
                            <input type="number" class="form-control" name="coverage_years" min="1" max="10" value="<?= $prefillIrisRequest ? (int)$prefillIrisRequest['coverage_years'] : 1 ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><?= _t('Amount (€)', 'Ποσό (€)') ?></label>
                            <input type="number" class="form-control" name="amount" min="0" step="0.01" value="<?= $prefillIrisRequest ? h((string)$prefillIrisRequest['total_amount']) : '' ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><?= _t('Payment method', 'Τρόπος πληρωμής') ?></label>
                            <select class="form-select" name="payment_method">
                                <option value="">—</option>
                                <?php foreach ([_t('Cash', 'Μετρητά'), _t('Bank transfer', 'Τραπεζική κατάθεση'), _t('Card', 'Κάρτα'), 'IRIS', _t('Other', 'Άλλο')] as $pm): ?>
                                <option <?= ($prefillIrisRequest && $pm === 'IRIS') ? 'selected' : '' ?>><?= h($pm) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><?= _t('Receipt No.', 'Αρ. απόδειξης') ?></label>
                            <input type="text" class="form-control" name="receipt_number">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><?= _t('Receipt (PDF/JPG/PNG, up to 10MB)', 'Απόδειξη (PDF/JPG/PNG, έως 10MB)') ?></label>
                            <input type="file" class="form-control" name="receipt_file" accept=".pdf,.jpg,.jpeg,.png">
                        </div>
                        <div class="col-12">
                            <label class="form-label"><?= _t('Notes', 'Σημειώσεις') ?></label>
                            <textarea class="form-control" name="notes" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Άκυρο') ?></button>
                    <button type="submit" class="btn btn-primary"><?= _t('Record', 'Καταχώρηση') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="editPaymentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="edit_subscription">
                <input type="hidden" name="id" id="editSubId">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-pencil me-2"></i><?= _t('Edit Payment', 'Επεξεργασία Πληρωμής') ?> — <span id="editSubMemberName"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label"><?= _t('Payment date', 'Ημερομηνία πληρωμής') ?></label>
                            <input type="date" class="form-control" name="payment_date" id="editSubPaymentDate" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><?= _t('Expiry date', 'Ημερομηνία λήξης') ?></label>
                            <input type="date" class="form-control" name="expiry_date" id="editSubExpiryDate" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><?= _t('Coverage years', 'Έτη κάλυψης') ?></label>
                            <input type="number" class="form-control" name="coverage_years" id="editSubCoverageYears" min="1" max="10" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><?= _t('Amount (€)', 'Ποσό (€)') ?></label>
                            <input type="number" class="form-control" name="amount" id="editSubAmount" min="0" step="0.01">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><?= _t('Payment method', 'Τρόπος πληρωμής') ?></label>
                            <input type="text" class="form-control" name="payment_method" id="editSubPaymentMethod">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><?= _t('Receipt No.', 'Αρ. απόδειξης') ?></label>
                            <input type="text" class="form-control" name="receipt_number" id="editSubReceiptNumber">
                        </div>
                        <div class="col-12">
                            <label class="form-label"><?= _t('Notes', 'Σημειώσεις') ?></label>
                            <textarea class="form-control" name="notes" id="editSubNotes" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Άκυρο') ?></button>
                    <button type="submit" class="btn btn-primary"><?= _t('Save', 'Αποθήκευση') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
function subscriptionOpenEdit(row) {
    document.getElementById('editSubId').value = row.id;
    document.getElementById('editSubMemberName').textContent = row.member_name;
    document.getElementById('editSubPaymentDate').value = row.payment_date;
    document.getElementById('editSubExpiryDate').value = row.expiry_date;
    document.getElementById('editSubCoverageYears').value = row.coverage_years;
    document.getElementById('editSubAmount').value = row.amount ?? '';
    document.getElementById('editSubPaymentMethod').value = row.payment_method ?? '';
    document.getElementById('editSubReceiptNumber').value = row.receipt_number ?? '';
    document.getElementById('editSubNotes').value = row.notes ?? '';
    new bootstrap.Modal(document.getElementById('editPaymentModal')).show();
}
</script>

<?php if ($openForUserId && $openPayment): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    new bootstrap.Modal(document.getElementById('paymentModal')).show();
});
</script>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
