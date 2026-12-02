<?php
/**
 * EasyRide - Mission Certificate (print/download view)
 * The actual certificate document for one mission_certificates row.
 *
 * Two access branches:
 * - ?token=... : no login required, works forever regardless of account or
 *   mission state. This is the URL sent in the recipient's notification --
 *   necessary because a guest's account is auto-deactivated by bootstrap.php
 *   the moment their mission leaves OPEN/CLOSED (i.e. exactly when a
 *   certificate becomes issuable), so a login-gated-only page would lock
 *   them out of ever seeing their own certificate.
 * - ?id=... : login-gated, for the recipient (if still logged in) or an
 *   admin/responsible browsing in-app. Same permission gate as
 *   mission-certificates.php.
 *
 * Renders in whichever language was stored at issuance -- fixed forever once
 * created, a plain per-line ternary rather than a live language switch.
 *
 * Same "no PDF library, browser print-to-PDF" convention as every other
 * printed document in this app -- own standalone <!DOCTYPE>, own <style>,
 * window.print(). Landscape orientation, unlike the app's portrait reports.
 */

require_once __DIR__ . '/bootstrap.php';

$token = trim(get('token', ''));
$certId = (int) get('id');

if ($token !== '') {
    $cert = dbFetchOne(
        "SELECT mc.*, m.title AS mission_title, m.location, m.location_details,
                m.start_datetime, m.end_datetime,
                u.name AS recipient_name
         FROM mission_certificates mc
         JOIN missions m ON m.id = mc.mission_id AND m.deleted_at IS NULL
         JOIN users u ON u.id = mc.recipient_user_id
         WHERE mc.view_token = ?",
        [$token]
    );
    if (!$cert) {
        http_response_code(404);
        exit(_t('Certificate not found.', 'Το πιστοποιητικό δεν βρέθηκε.'));
    }
} elseif ($certId) {
    requireLogin();
    $userId = getCurrentUserId();

    $cert = dbFetchOne(
        "SELECT mc.*, m.title AS mission_title, m.location, m.location_details,
                m.start_datetime, m.end_datetime, m.responsible_user_id,
                u.name AS recipient_name
         FROM mission_certificates mc
         JOIN missions m ON m.id = mc.mission_id AND m.deleted_at IS NULL
         JOIN users u ON u.id = mc.recipient_user_id
         WHERE mc.id = ?",
        [$certId]
    );
    if (!$cert) {
        http_response_code(404);
        exit(_t('Certificate not found.', 'Το πιστοποιητικό δεν βρέθηκε.'));
    }

    $isRecipient = (int) $userId === (int) $cert['recipient_user_id'];
    $canManageMissions = isAdmin() || hasPagePermission('missions_manage');
    $isResponsible = !empty($cert['responsible_user_id']) && (int) $cert['responsible_user_id'] === (int) $userId;
    if (!$isRecipient && !$canManageMissions && !$isResponsible) {
        http_response_code(403);
        exit(_t('You do not have permission to access this certificate.', 'Δεν έχετε δικαίωμα πρόσβασης σε αυτό το πιστοποιητικό.'));
    }
} else {
    http_response_code(404);
    exit(_t('Certificate not found.', 'Το πιστοποιητικό δεν βρέθηκε.'));
}

$orgName = getSetting('org_name', 'EasyRide');
$appLogo = getSetting('app_logo', '');
$hasLogo = !empty($appLogo) && file_exists(__DIR__ . '/uploads/logos/' . $appLogo);
$presidentName = getSetting('org_president_name', '');
$secretaryName = getSetting('org_secretary_name', '');
$sigFontSize = 8;

$lang = $cert['language'] === 'en' ? 'en' : 'el';

$missionDateRange = formatDate($cert['start_datetime'])
    . ($cert['end_datetime'] && substr($cert['end_datetime'], 0, 10) !== substr($cert['start_datetime'], 0, 10) ? ' – ' . formatDate($cert['end_datetime']) : '');

$verifyUrl = rtrim(BASE_URL, '/') . '/certificate-verify.php?number=' . urlencode((string) $cert['certificate_number']);

$copy = [
    'el' => [
        'doc_title'   => 'Βεβαίωση Συμμετοχής',
        'presented_to'=> 'Απονέμεται στον/στην',
        'body_lead'   => 'για τη συμμετοχή του/της στη δράση',
        'held_on'     => 'που πραγματοποιήθηκε στις',
        'at_location' => 'στην περιοχή',
        'sig_president' => 'Ο Πρόεδρος',
        'sig_secretary' => 'Ο Γενικός Γραμματέας',
        'cert_no'     => 'Αριθμός Βεβαίωσης',
        'issued_on'   => 'Ημερομηνία Έκδοσης',
        'print_btn'   => '🖶 Εκτύπωση / PDF',
        'close_btn'   => '✕ Κλείσιμο',
        'notice'      => 'Προεπισκόπηση Εκτύπωσης — Βεβαίωση Συμμετοχής',
        'scan_verify' => 'Σαρώστε για επαλήθευση γνησιότητας',
    ],
    'en' => [
        'doc_title'   => 'Certificate of Participation',
        'presented_to'=> 'This certificate is proudly presented to',
        'body_lead'   => 'in recognition of participation in the ride',
        'held_on'     => 'held on',
        'at_location' => 'at',
        'sig_president' => 'President',
        'sig_secretary' => 'General Secretary',
        'cert_no'     => 'Certificate No.',
        'issued_on'   => 'Date of Issue',
        'print_btn'   => '🖶 Print / PDF',
        'close_btn'   => '✕ Close',
        'notice'      => 'Print Preview — Certificate of Participation',
        'scan_verify' => 'Scan to verify authenticity',
    ],
][$lang];
?><!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($copy['doc_title']) ?> - <?= h($cert['recipient_name']) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700;800&family=EB+Garamond:ital,wght@0,400;0,600;1,400&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'EB Garamond', Georgia, serif;
            background: #ece7db;
            color: #23231f;
            padding: 20px;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
        }
        .cert-page {
            max-width: 1122px;
            margin: 0 auto;
            background: #fffdf8;
            position: relative;
            padding: 22px;
            box-shadow: 0 8px 30px rgba(0,0,0,.18);
        }
        .cert-border-outer {
            border: 3px solid #172554;
            padding: 8px;
        }
        .cert-border-inner {
            border: 1.5px solid #b8860b;
            padding: 30px 56px;
            position: relative;
            min-height: 460px;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }
        .cert-corner { position: absolute; width: 34px; height: 34px; border: 2px solid #b8860b; }
        .cert-corner.tl { top: -1.5px; left: -1.5px; border-right: none; border-bottom: none; }
        .cert-corner.tr { top: -1.5px; right: -1.5px; border-left: none; border-bottom: none; }
        .cert-corner.bl { bottom: -1.5px; left: -1.5px; border-right: none; border-top: none; }
        .cert-corner.br { bottom: -1.5px; right: -1.5px; border-left: none; border-top: none; }

        .cert-watermark {
            position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
            opacity: .05; pointer-events: none;
        }
        .cert-watermark img { max-height: 380px; }

        .cert-org-row { display: flex; align-items: center; justify-content: center; margin-bottom: 10px; z-index: 1; }
        .cert-org-row img { height: 92px; width: auto; }

        .cert-title {
            font-family: 'Playfair Display', serif; font-weight: 800; font-size: 32pt;
            color: #172554; margin-top: 18px; letter-spacing: .01em; z-index: 1;
        }
        .cert-title-rule { width: 140px; height: 3px; background: #b8860b; margin: 14px 0 22px; z-index: 1; }

        .cert-presented-to { font-size: 12pt; color: #52514e; z-index: 1; }
        .cert-recipient-name {
            font-family: 'Playfair Display', serif; font-weight: 700; font-size: 27pt;
            color: #23231f; margin: 10px 0 8px; z-index: 1;
            border-bottom: 1.5px solid #b8860b; padding-bottom: 8px; display: inline-block; min-width: 60%;
        }

        .cert-body { font-size: 12.5pt; line-height: 1.75; max-width: 720px; color: #3a3a35; z-index: 1; }
        .cert-body strong { color: #172554; }

        .cert-citation {
            font-style: italic; font-size: 11.5pt; color: #52514e; margin-top: 16px;
            max-width: 640px; z-index: 1; position: relative; padding: 0 28px;
        }
        .cert-citation::before, .cert-citation::after { font-family: 'Playfair Display', serif; font-size: 22pt; color: #b8860b; position: absolute; }
        .cert-citation::before { content: '\201C'; left: 0; top: -6px; }
        .cert-citation::after { content: '\201D'; right: 0; bottom: -16px; }

        .cert-signatures { display: flex; justify-content: space-between; width: 100%; max-width: 720px; margin-top: auto; padding-top: 20px; z-index: 1; }
        .cert-sig { text-align: center; width: 45%; }
        .cert-sig-name { font-family: 'EB Garamond', Georgia, serif; font-weight: 600; font-size: <?= $sigFontSize ?>pt; color: #23231f; line-height: 1.2; }
        .cert-sig-line { border-top: 1.3px solid #23231f; margin-top: 8px; padding-top: 6px; font-size: 9.5pt; letter-spacing: .04em; text-transform: uppercase; color: #52514e; }

        .cert-footer-meta {
            width: 100%; max-width: 720px; text-align: left; line-height: 1.6;
            margin-top: 14px; font-size: 8pt; color: #918f86; z-index: 1;
        }
        /* QR is deliberately position:absolute, out of normal document flow --
           keeps it from ever pushing the certificate past one A4 page's height. */
        .cert-qr { position: absolute; right: 20px; bottom: 16px; text-align: center; z-index: 2; }
        .cert-qr img { display: block; border: 1px solid #e5e1d5; border-radius: 4px; background: #fff; }
        .cert-qr .cert-qr-caption { font-size: 6.3pt; color: #918f86; margin-top: 2px; max-width: 66px; }

        .screen-notice { position: fixed; top: 0; left: 0; right: 0; background: #17375e; color: #fff; text-align: center; padding: 8px 16px; font-size: 10pt; z-index: 9999; display: flex; align-items: center; justify-content: center; gap: 16px; flex-wrap: wrap; }
        .screen-notice button { background: #fff; color: #17375e; border: none; padding: 4px 14px; border-radius: 4px; cursor: pointer; font-size: 9pt; font-weight: bold; }
        .screen-notice button:hover { background: #e0e8f5; }

        @media print {
            .screen-notice { display: none !important; }
            body { padding: 0; background: #fff; }
            @page { size: A4 landscape; margin: 8mm; }
            .cert-page { box-shadow: none; max-width: none; margin-top: 0 !important; }
        }
    </style>
</head>
<body>

<div class="screen-notice">
    <span><?= h($copy['notice']) ?></span>
    <button onclick="window.print()"><?= h($copy['print_btn']) ?></button>
    <button onclick="window.close()"><?= h($copy['close_btn']) ?></button>
</div>

<div class="cert-page" style="margin-top:48px;">
    <div class="cert-border-outer">
        <div class="cert-border-inner">
            <span class="cert-corner tl"></span>
            <span class="cert-corner tr"></span>
            <span class="cert-corner bl"></span>
            <span class="cert-corner br"></span>

            <?php if ($hasLogo): ?>
            <div class="cert-watermark"><img src="uploads/logos/<?= h($appLogo) ?>" alt=""></div>
            <?php endif; ?>

            <?php if ($hasLogo): ?>
            <div class="cert-org-row">
                <img src="uploads/logos/<?= h($appLogo) ?>" alt="<?= h($orgName) ?>">
            </div>
            <?php endif; ?>

            <div class="cert-title"><?= h($copy['doc_title']) ?></div>
            <div class="cert-title-rule"></div>

            <div class="cert-presented-to"><?= h($copy['presented_to']) ?></div>
            <div class="cert-recipient-name"><?= h($cert['recipient_name']) ?></div>

            <div class="cert-body">
                <?= h($copy['body_lead']) ?> «<strong><?= h($cert['mission_title']) ?></strong>»
                <?= h($copy['held_on']) ?> <strong><?= h($missionDateRange) ?></strong><?php if (!empty($cert['location'])): ?>,
                <?= h($copy['at_location']) ?> <strong><?= h($cert['location']) ?></strong><?php endif; ?>.
            </div>

            <?php if (!empty($cert['citation_text'])): ?>
            <div class="cert-citation"><?= nl2br(h($cert['citation_text'])) ?></div>
            <?php endif; ?>

            <div class="cert-signatures">
                <div class="cert-sig">
                    <div class="cert-sig-name"><?= h($presidentName ?: '—') ?></div>
                    <div class="cert-sig-line"><?= h($copy['sig_president']) ?></div>
                </div>
                <div class="cert-sig">
                    <div class="cert-sig-name"><?= h($secretaryName ?: '—') ?></div>
                    <div class="cert-sig-line"><?= h($copy['sig_secretary']) ?></div>
                </div>
            </div>

            <div class="cert-footer-meta">
                <div><?= h($copy['cert_no']) ?>: <?= h($cert['certificate_number'] ?: '—') ?></div>
                <div><?= h($copy['issued_on']) ?>: <?= formatDate($cert['issued_at']) ?></div>
            </div>

            <?php if (!empty($cert['certificate_number'])): ?>
            <div class="cert-qr">
                <img id="certQrImg" width="68" height="68" alt="QR">
                <div class="cert-qr-caption"><?= h($copy['scan_verify']) ?></div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="<?= rtrim(BASE_URL, '/') ?>/assets/js/lib/qrcode-generator.min.js"></script>
<script>
<?php if (!empty($cert['certificate_number'])): ?>
var qr = qrcode(0, 'M');
qr.addData(<?= json_encode($verifyUrl) ?>);
qr.make();
document.getElementById('certQrImg').src = qr.createDataURL(6, 4);
<?php endif; ?>
setTimeout(function () { window.print(); }, 400);
</script>
</body>
</html>
