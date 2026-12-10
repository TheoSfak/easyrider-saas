<?php
/**
 * EasyRide Clubs SaaS — Live Payment Gateway Return & Provisioning Page
 *
 * Handles customer redirect back from:
 *   - Stripe Checkout (?gateway=stripe&session_id=...)
 *   - PayPal Checkout (?gateway=paypal&token=...)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/i18n.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/payments.php';

$isEl = (function_exists('site_lang') && site_lang() === 'el');

$gateway = strtolower(trim((string)($_GET['gateway'] ?? '')));
$errorMsg = null;
$provisioned = null;

try {
    $db = get_saas_master_db();
    saas_ensure_payment_tables($db);

    if ($gateway === 'stripe') {
        $sessionId = trim((string)($_GET['session_id'] ?? ''));
        if ($sessionId === '') {
            throw new RuntimeException('Missing Stripe checkout session_id.');
        }
        $res = saas_stripe_api('GET', '/checkout/sessions/' . rawurlencode($sessionId));
        $obj = $res['json'] ?? [];
        if ($res['code'] !== 200 || empty($obj['id'])) {
            throw new RuntimeException($obj['error']['message'] ?? 'Unable to verify Stripe Checkout session.');
        }
        if (($obj['payment_status'] ?? '') !== 'paid') {
            throw new RuntimeException('Payment has not completed yet (status: ' . ($obj['payment_status'] ?? 'unknown') . ').');
        }

        $meta = $obj['metadata'] ?? [];
        $provisioned = saas_complete_provision_and_login(
            $meta,
            'stripe',
            (int)($obj['amount_total'] ?? ($meta['total_cents'] ?? 0)),
            (string)$obj['id'],
            [
                'stripe_customer_id'     => $obj['customer'] ?? null,
                'stripe_subscription_id' => $obj['subscription'] ?? null,
            ],
            strtoupper((string)($obj['currency'] ?? 'EUR'))
        );
    } elseif ($gateway === 'paypal') {
        $orderId = trim((string)($_GET['token'] ?? $_GET['order_id'] ?? ''));
        if ($orderId === '') {
            throw new RuntimeException('Missing PayPal order token.');
        }

        $capRes = saas_paypal_api('POST', '/v2/checkout/orders/' . rawurlencode($orderId) . '/capture', []);
        $capObj = $capRes['json'] ?? [];

        // If already captured earlier, fetch order details instead
        if ($capRes['code'] >= 400) {
            $ordRes = saas_paypal_api('GET', '/v2/checkout/orders/' . rawurlencode($orderId));
            $capObj = $ordRes['json'] ?? [];
        }

        if (($capObj['status'] ?? '') !== 'COMPLETED') {
            throw new RuntimeException('PayPal order not completed (status: ' . ($capObj['status'] ?? 'unknown') . ').');
        }

        $pu = $capObj['purchase_units'][0] ?? [];
        $meta = [];
        if (!empty($pu['custom_id'])) {
            $decoded = json_decode((string)$pu['custom_id'], true);
            if (is_array($decoded)) $meta = $decoded;
        }
        if (empty($meta)) {
            $stmt = $db->prepare("SELECT * FROM `saas_pending_orders` WHERE `gateway_session_id` = ? LIMIT 1");
            $stmt->execute([$orderId]);
            $pending = $stmt->fetch();
            if ($pending) {
                $meta = [
                    'slug'                 => $pending['slug'],
                    'club_name'            => $pending['club_name'],
                    'admin_email'          => $pending['admin_email'],
                    'plan_id'              => $pending['plan_id'],
                    'max_members_override' => (int)($pending['max_members_override'] ?? 0),
                    'max_radar_riders'     => (int)($pending['max_radar_riders'] ?? 0),
                    'radar_tier_slug'      => (string)($pending['radar_tier_slug'] ?? ''),
                    'modules'              => json_decode((string)$pending['modules'], true) ?: ['core'],
                    'cycle'                => $pending['cycle'],
                    'total_cents'          => (int)$pending['amount_cents'],
                    'coupon_code'          => (string)($pending['coupon_code'] ?? ''),
                    'discount_cents'       => (int)($pending['discount_cents'] ?? 0),
                    'referred_by_slug'     => (string)($pending['referred_by_slug'] ?? ''),
                ];
            }
        }

        $amountCents = (int)($meta['total_cents'] ?? 0);
        if (!empty($pu['payments']['captures'][0]['amount']['value'])) {
            $amountCents = (int)round((float)$pu['payments']['captures'][0]['amount']['value'] * 100);
        }

        $provisioned = saas_complete_provision_and_login(
            $meta,
            'paypal',
            $amountCents,
            $orderId,
            ['paypal_order_id' => $orderId]
        );
    } else {
        throw new RuntimeException('Unsupported return gateway.');
    }
} catch (Throwable $e) {
    $errorMsg = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="<?= $isEl ? 'el' : 'en' ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>EasyRide Clubs — <?= $isEl ? 'Επιβεβαίωση Πληρωμής' : 'Payment Confirmation' ?></title>
  <style>
    body { background: #06080c; color: #f8fafc; font-family: 'Plus Jakarta Sans', -apple-system, sans-serif; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 20px; }
    .card { background: #0c1017; border: 1px solid rgba(245, 158, 11, 0.35); border-radius: 18px; max-width: 540px; width: 100%; padding: 34px; box-shadow: 0 25px 60px rgba(0,0,0,0.7); }
    h1 { margin: 0 0 10px; font-size: 1.65rem; color: #f59e0b; }
    .row { display: flex; justify-content: space-between; padding: 10px 12px; background: #06080c; border: 1px solid rgba(255,255,255,0.08); border-radius: 9px; margin-bottom: 8px; font-size: 0.88rem; gap: 10px; }
    .btn { display: block; text-align: center; background: linear-gradient(135deg, #e8792c 0%, #f59e0b 100%); color: #090b0e; font-weight: 800; padding: 13px 18px; border-radius: 10px; text-decoration: none; margin-top: 16px; }
    .btn-alt { display: block; text-align: center; background: rgba(255,255,255,0.06); color: #f8fafc; border: 1px solid rgba(255,255,255,0.12); font-weight: 700; padding: 11px 16px; border-radius: 10px; text-decoration: none; margin-top: 10px; font-size: 0.88rem; }
  </style>
</head>
<body>
  <div class="card">
    <?php if ($errorMsg): ?>
      <h1 style="color:#ef4444;"><?= $isEl ? 'Πρόβλημα Επιβεβαίωσης Πληρωμής' : 'Payment Verification Issue' ?></h1>
      <p style="color:#94a3b8; line-height:1.6;"><?= htmlspecialchars($errorMsg) ?></p>
      <a href="<?= htmlspecialchars(saas_base_url()) ?>" class="btn-alt">&larr; <?= $isEl ? 'Επιστροφή στην Πύλη EasyRide' : 'Return to EasyRide Portal' ?></a>
    <?php else: ?>
      <h1 style="color:#10b981;">&#127881; <?= $isEl ? 'Η Πληρωμή Επιβεβαιώθηκε &amp; η Λέσχη είναι Ενεργή!' : 'Payment Confirmed &amp; Club Live!' ?></h1>
      <p style="color:#94a3b8; margin-bottom:18px;"><?= $isEl ? 'Η ξεχωριστή βάση δεδομένων σας δημιουργήθηκε και ενεργοποιήθηκε.' : 'Your dedicated DB has been created and activated.' ?></p>
      <div class="row"><span><?= $isEl ? 'Διεύθυνση Λέσχης' : 'Club URL' ?></span><code><?= htmlspecialchars(saas_club_display_url($provisioned['slug'])) ?></code></div>
      <div class="row"><span>Email Road Captain</span><strong><?= htmlspecialchars($provisioned['admin_email']) ?></strong></div>
      <div class="row"><span><?= $isEl ? 'Προσωρινός Κωδικός' : 'Temp Password' ?></span><code><?= htmlspecialchars($provisioned['admin_temp_pass']) ?></code></div>
      <div class="row"><span><?= $isEl ? 'Ποσό Πληρωμής' : 'Amount Paid' ?></span><strong>€<?= htmlspecialchars($provisioned['amount_eur']) ?></strong></div>
      <a href="<?= htmlspecialchars($provisioned['magic_login_url']) ?>" class="btn"><?= $isEl ? 'Σύνδεση στην Εφαρμογή Λέσχης →' : 'Log In to Your Club App Now &rarr;' ?></a>
      <a href="<?= htmlspecialchars($provisioned['club_href']) ?>" class="btn-alt"><?= $isEl ? 'Άνοιγμα URL Φακέλου: ' : 'Open Folder URL: ' ?><?= htmlspecialchars(saas_club_display_url($provisioned['slug'])) ?></a>
    <?php endif; ?>
  </div>
</body>
</html>
