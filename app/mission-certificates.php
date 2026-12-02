<?php
/**
 * EasyRide - Mission Certificates
 * Issues bilingual participation certificates (signed by the club's President
 * and General Secretary) to anyone who took part in this mission — regular
 * member or guest, both flow through the same participation_requests path.
 * Recipients can be picked from this mission's own approved roster (sorted
 * first) or from any active user. A single "issue" POST can target multiple
 * recipients at once; each gets its own row/notification/certificate_number.
 *
 * Same permission gate as mission-debrief.php, plus a status gate (CLOSED or
 * COMPLETED only) since issuing certificates is a post-ride wrap-up step.
 * Once issued, a certificate stays valid regardless of any later status
 * change — mission-certificate-print.php itself carries no such gate.
 */

require_once __DIR__ . '/bootstrap.php';
requireLogin();

$currentUser = getCurrentUser();
$id = (int) get('mission_id');
if (!$id) {
    redirect('missions.php');
}

$mission = dbFetchOne("SELECT * FROM missions WHERE id = ? AND deleted_at IS NULL", [$id]);
if (!$mission) {
    setFlash('error', _t('Ride not found.', 'Η αποστολή δεν βρέθηκε.'));
    redirect('missions.php');
}

$isResponsibleForMission = !empty($mission['responsible_user_id']) && $mission['responsible_user_id'] == $currentUser['id'];
$canManageMissions = isAdmin() || hasPagePermission('missions_manage');
if (!$canManageMissions && !$isResponsibleForMission) {
    setFlash('error', _t('Access denied.', 'Δεν έχετε δικαίωμα πρόσβασης.'));
    redirect('mission-view.php?id=' . $id);
}

if (!in_array($mission['status'], [STATUS_CLOSED, STATUS_COMPLETED], true)) {
    setFlash('error', _t('Issuing certificates is only available for closed or completed rides.', 'Η έκδοση βεβαιώσεων είναι διαθέσιμη μόνο για κλειστές ή ολοκληρωμένες αποστολές.'));
    redirect('mission-view.php?id=' . $id);
}

if (isPost()) {
    verifyCsrf();
    $action = post('action');

    if ($action === 'issue') {
        $recipientIds = array_values(array_unique(array_filter(array_map('intval', post('recipient_ids') ?: []))));
        $language = post('language') === 'en' ? 'en' : 'el';
        $citationText = trim((string) post('citation_text'));
        $citationText = $citationText !== '' ? $citationText : null;

        if (empty($recipientIds)) {
            setFlash('error', _t('Select at least one recipient.', 'Επιλέξτε τουλάχιστον έναν παραλήπτη.'));
            redirect('mission-certificates.php?mission_id=' . $id);
        }

        $issued = [];
        $pdo = db();
        $pdo->beginTransaction();
        try {
            foreach ($recipientIds as $recipientId) {
                $viewToken = bin2hex(random_bytes(32));
                $certId = dbInsert(
                    "INSERT INTO mission_certificates (mission_id, recipient_user_id, language, citation_text, issued_by, view_token, issued_at)
                     VALUES (?, ?, ?, ?, ?, ?, NOW())",
                    [$id, $recipientId, $language, $citationText, getCurrentUserId(), $viewToken]
                );
                // Derived from the row's own auto-increment id, never by
                // rescanning existing certificate_number values -- avoids a
                // reuse-after-delete collision with an already-handed-out number.
                $certNumber = 'EPI-' . date('Y') . '-' . str_pad((string) $certId, 6, '0', STR_PAD_LEFT);
                dbExecute("UPDATE mission_certificates SET certificate_number = ? WHERE id = ?", [$certNumber, $certId]);
                $issued[] = ['id' => $certId, 'recipient_id' => $recipientId, 'view_token' => $viewToken];
            }
            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            setFlash('error', _t('Error issuing certificates. Please try again.', 'Σφάλμα κατά την έκδοση βεβαιώσεων. Παρακαλώ δοκιμάστε ξανά.'));
            redirect('mission-certificates.php?mission_id=' . $id);
        }

        // Notifications fire only after the transaction commits, so a
        // mid-batch DB error can never send a notification for a row that
        // ended up rolled back.
        foreach ($issued as $row) {
            sendNotification(
                $row['recipient_id'],
                _t('Participation Certificate Issued', 'Εκδόθηκε Βεβαίωση Συμμετοχής'),
                _t('Your participation certificate has been issued for ride: ' . $mission['title'], 'Εκδόθηκε βεβαίωση συμμετοχής σας στην αποστολή: ' . $mission['title']),
                'success',
                'mission_certificate_issued',
                'mission-certificate-print.php?token=' . $row['view_token']
            );
            logAudit('issue_mission_certificate', 'mission_certificates', $row['id']);
        }

        $count = count($issued);
        setFlash('success', $count === 1 ? _t('Certificate issued successfully.', 'Η βεβαίωση εκδόθηκε επιτυχώς.') : _t($count . ' certificates issued successfully.', 'Εκδόθηκαν ' . $count . ' βεβαιώσεις επιτυχώς.'));
        redirect('mission-certificates.php?mission_id=' . $id);
    }

    if ($action === 'delete') {
        $certId = (int) post('certificate_id');
        $cert = dbFetchOne("SELECT id FROM mission_certificates WHERE id = ? AND mission_id = ?", [$certId, $id]);
        if ($cert) {
            dbExecute("DELETE FROM mission_certificates WHERE id = ?", [$certId]);
            logAudit('delete_mission_certificate', 'mission_certificates', $certId);
            setFlash('success', _t('Certificate deleted.', 'Η βεβαίωση διαγράφηκε.'));
        }
        redirect('mission-certificates.php?mission_id=' . $id);
    }
}

// Already-issued certificates for this mission.
$issuedCertificates = dbFetchAll(
    "SELECT mc.*, u.name AS recipient_name, u.is_guest AS recipient_is_guest
     FROM mission_certificates mc
     JOIN users u ON u.id = mc.recipient_user_id
     WHERE mc.mission_id = ?
     ORDER BY mc.issued_at DESC",
    [$id]
);
$alreadyCertifiedIds = array_map('intval', array_column($issuedCertificates, 'recipient_user_id'));

// Combined recipient picker -- every active user, this mission's own
// approved participants (guests included, same participation_requests path
// as everyone else) sorted first.
$pickableUsers = dbFetchAll(
    "SELECT u.id, u.name, u.email, u.is_guest,
            (mp.member_id IS NOT NULL) AS is_participant
     FROM users u
     LEFT JOIN (
         SELECT DISTINCT pr.member_id
         FROM participation_requests pr
         JOIN shifts s ON s.id = pr.shift_id
         WHERE s.mission_id = ? AND pr.status = ?
     ) mp ON mp.member_id = u.id
     WHERE u.is_active = 1
     ORDER BY is_participant DESC, u.name",
    [$id, PARTICIPATION_APPROVED]
);

$pageTitle = _t('Certificates — ', 'Βεβαιώσεις — ') . $mission['title'];
include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="missions.php"><?= _t('Rides', 'Δράσεις') ?></a></li>
                <li class="breadcrumb-item"><a href="mission-view.php?id=<?= $id ?>"><?= h($mission['title']) ?></a></li>
                <li class="breadcrumb-item active"><?= _t('Certificates', 'Βεβαιώσεις') ?></li>
            </ol>
        </nav>
        <h1 class="h4 mt-2 mb-0"><i class="bi bi-patch-check text-success me-2"></i><?= _t('Certificates of Participation', 'Βεβαιώσεις Συμμετοχής') ?></h1>
    </div>
    <a href="mission-view.php?id=<?= $id ?>" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i><?= _t('Back to Ride', 'Πίσω στην Δράση') ?>
    </a>
</div>

<div class="card mb-4">
    <div class="card-header">
        <h5 class="mb-0"><i class="bi bi-plus-circle me-1"></i><?= _t('Issue New Certificate', 'Έκδοση Νέας Βεβαίωσης') ?></h5>
    </div>
    <div class="card-body">
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="issue">

            <div class="mb-3">
                <input type="text" class="form-control" id="certRecipientSearch" placeholder="<?= _t('Search by name or email...', 'Αναζήτηση με όνομα ή email...') ?>">
            </div>
            <div class="mb-3 d-flex justify-content-between align-items-center">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="certSelectAll">
                    <label class="form-check-label fw-bold" for="certSelectAll"><?= _t('Select All', 'Επιλογή Όλων') ?></label>
                </div>
                <span class="badge bg-primary" id="certSelectedCount"><?= _t('0 selected', '0 επιλεγμένοι') ?></span>
            </div>
            <div class="list-group mb-3" style="max-height: 320px; overflow-y: auto;" id="certRecipientList">
                <?php foreach ($pickableUsers as $u): ?>
                    <label class="list-group-item d-flex gap-2 align-items-center cert-recipient-item">
                        <input class="form-check-input flex-shrink-0 cert-recipient-checkbox" type="checkbox" name="recipient_ids[]" value="<?= $u['id'] ?>">
                        <span class="flex-grow-1">
                            <span class="cert-recipient-name fw-bold"><?= h($u['name']) ?><?php if ($u['is_guest']): ?> <span class="badge bg-secondary-subtle text-secondary-emphasis"><?= _t('Guest', 'Καλεσμένος/-η') ?></span><?php endif; ?></span>
                            <small class="text-muted cert-recipient-email d-block"><?= h($u['email']) ?></small>
                        </span>
                        <?php if ($u['is_participant']): ?>
                            <span class="badge bg-success-subtle text-success-emphasis"><?= _t('Participated', 'Συμμετείχε') ?></span>
                        <?php endif; ?>
                        <?php if (in_array((int) $u['id'], $alreadyCertifiedIds, true)): ?>
                            <span class="badge bg-warning-subtle text-warning-emphasis" title="<?= _t('Already has a certificate for this ride', 'Έχει ήδη βεβαίωση για αυτή την αποστολή') ?>"><?= _t('Already certified', 'Έχει ήδη βεβαίωση') ?></span>
                        <?php endif; ?>
                    </label>
                <?php endforeach; ?>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label fw-semibold"><?= _t('Certificate Language', 'Γλώσσα Βεβαίωσης') ?></label>
                    <div class="d-flex gap-3">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="language" value="el" id="certLangEl" <?= app_lang() === 'el' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="certLangEl"><?= _t('Greek', 'Ελληνικά') ?></label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="language" value="en" id="certLangEn" <?= app_lang() !== 'el' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="certLangEn"><?= _t('English', 'Αγγλικά') ?></label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label"><?= _t('Personal Comment / Citation', 'Προσωπικό Σχόλιο / Αιτιολογία') ?> <span class="text-muted fw-normal"><?= _t('(optional, shared for all selected)', '(προαιρετικό, κοινό για όλους τους επιλεγμένους)') ?></span></label>
                <textarea class="form-control" name="citation_text" rows="2" placeholder="<?= _t('e.g. in recognition of outstanding contribution during the group ride', 'π.χ. σε αναγνώριση της εξαιρετικής συμβολής κατά την κοινή διαδρομή') ?>"></textarea>
            </div>

            <button type="submit" class="btn btn-success" id="certSubmitBtn" disabled>
                <i class="bi bi-patch-check me-1"></i><?= _t('Issue Certificates', 'Έκδοση Βεβαιώσεων') ?>
            </button>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h5 class="mb-0"><i class="bi bi-list-check me-1"></i><?= _t('Issued Certificates', 'Εκδοθείσες Βεβαιώσεις') ?> <span class="badge bg-secondary rounded-pill"><?= count($issuedCertificates) ?></span></h5>
    </div>
    <div class="card-body p-0">
        <?php if (empty($issuedCertificates)): ?>
            <p class="text-muted p-3 mb-0"><?= _t('No certificates have been issued for this ride yet.', 'Δεν έχουν εκδοθεί βεβαιώσεις για αυτή την δράση ακόμα.') ?></p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th><?= _t('Recipient', 'Παραλήπτης') ?></th>
                            <th><?= _t('Language', 'Γλώσσα') ?></th>
                            <th><?= _t('Number', 'Αριθμός') ?></th>
                            <th><?= _t('Issued Date', 'Ημ. Έκδοσης') ?></th>
                            <th class="text-end"><?= _t('Actions', 'Ενέργειες') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($issuedCertificates as $c): ?>
                        <tr>
                            <td><?= h($c['recipient_name']) ?><?php if ($c['recipient_is_guest']): ?> <span class="badge bg-secondary-subtle text-secondary-emphasis"><?= _t('Guest', 'Καλεσμένος/-η') ?></span><?php endif; ?></td>
                            <td><?= $c['language'] === 'en' ? _t('English', 'Αγγλικά') : _t('Greek', 'Ελληνικά') ?></td>
                            <td><code><?= h($c['certificate_number']) ?></code></td>
                            <td><?= formatDateTime($c['issued_at']) ?></td>
                            <td class="text-end">
                                <a href="mission-certificate-print.php?id=<?= $c['id'] ?>" target="_blank" class="btn btn-sm btn-outline-success">
                                    <i class="bi bi-eye me-1"></i><?= _t('View', 'Προβολή') ?>
                                </a>
                                <form method="post" class="d-inline" onsubmit="return confirm(<?= htmlspecialchars(json_encode(_t('Delete this certificate?', 'Διαγραφή αυτής της βεβαίωσης;')), ENT_QUOTES, 'UTF-8') ?>);">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="certificate_id" value="<?= $c['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('certRecipientSearch');
    const selectAllCheckbox = document.getElementById('certSelectAll');
    const items = document.querySelectorAll('.cert-recipient-item');
    const checkboxes = document.querySelectorAll('.cert-recipient-checkbox');
    const countBadge = document.getElementById('certSelectedCount');
    const submitBtn = document.getElementById('certSubmitBtn');

    searchInput.addEventListener('input', function () {
        const term = this.value.toLowerCase();
        items.forEach(item => {
            const name = item.querySelector('.cert-recipient-name').textContent.toLowerCase();
            const email = item.querySelector('.cert-recipient-email').textContent.toLowerCase();
            item.style.display = (name.includes(term) || email.includes(term)) ? '' : 'none';
        });
        updateSelectAllState();
    });

    selectAllCheckbox.addEventListener('change', function () {
        const isChecked = this.checked;
        items.forEach(item => {
            if (item.style.display !== 'none') {
                item.querySelector('.cert-recipient-checkbox').checked = isChecked;
            }
        });
        updateCount();
    });

    checkboxes.forEach(cb => cb.addEventListener('change', function () {
        updateCount();
        updateSelectAllState();
    }));

    function updateCount() {
        const count = document.querySelectorAll('.cert-recipient-checkbox:checked').length;
        const singular = <?= json_encode(_t(' selected', ' επιλεγμένος')) ?>;
        const plural = <?= json_encode(_t(' selected', ' επιλεγμένοι')) ?>;
        countBadge.textContent = count + (count === 1 ? singular : plural);
        submitBtn.disabled = count === 0;
    }

    function updateSelectAllState() {
        const visible = Array.from(items).filter(item => item.style.display !== 'none');
        const visibleChecked = visible.filter(item => item.querySelector('.cert-recipient-checkbox').checked);
        if (visible.length === 0) {
            selectAllCheckbox.checked = false;
            selectAllCheckbox.indeterminate = false;
        } else if (visibleChecked.length === visible.length) {
            selectAllCheckbox.checked = true;
            selectAllCheckbox.indeterminate = false;
        } else if (visibleChecked.length > 0) {
            selectAllCheckbox.checked = false;
            selectAllCheckbox.indeterminate = true;
        } else {
            selectAllCheckbox.checked = false;
            selectAllCheckbox.indeterminate = false;
        }
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
