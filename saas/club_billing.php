<?php
/**
 * EasyRide Clubs SaaS — Tenant President Self-Service Billing Portal
 *
 * Provides Club Presidents / Road Captains with full visibility and control over:
 *   - Active Subscription Tier & Member Capacity
 *   - Modular Add-ons (Upgrade/Downgrade: Live Radar, Academy, Treasury, Inventory)
 *   - Grace Period Resolution & Instant Payment
 *   - Invoices & Official Payment Receipts
 *
 * 100% Pure PHP & Native MySQL (MariaDB/PDO) — Zero External Frameworks.
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/i18n.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/marketing.php';
require_once __DIR__ . '/easyride_module_guard.php';

$isEl = (function_exists('site_lang') && site_lang() === 'el');

$masterDb = get_saas_master_db();

// 1. Resolve Tenant Context
$slug = trim($_GET['club'] ?? $_GET['tenant'] ?? '');

if ($slug === 'demo') {
    header('Location: ' . saas_base_url() . 'pricing.php?from=demo');
    exit;
}

$isSuperadmin = !empty($_SESSION['saas_superadmin_authenticated']);
if (empty($slug) && $isSuperadmin) {
    $firstTenant = $masterDb->query("SELECT slug FROM saas_tenants ORDER BY id ASC LIMIT 1")->fetchColumn();
    $slug = $firstTenant ?: '';
}

if (empty($slug)) {
    http_response_code(404);
    die("Club address is required.");
}

$stmt = $masterDb->prepare("SELECT * FROM saas_tenants WHERE slug = ?");
$stmt->execute([$slug]);
$tenant = $stmt->fetch();

if (!$tenant) {
    http_response_code(404);
    die("Club instance not found for address: " . htmlspecialchars($slug));
}

// 2. Enforce Authorization (Superadmin OR logged-in SYSTEM_ADMIN of this club)
$isAuthorizedOfficer = $isSuperadmin;
if (!$isAuthorizedOfficer) {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    saas_start_tenant_session($slug);
    $sessionRole = (string)($_SESSION['user_role'] ?? $_SESSION['role'] ?? '');
    $sessionSlug = (string)($_SESSION['tenant_slug'] ?? $slug);
    $isAuthorizedOfficer = !empty($_SESSION['user_id'])
        && $sessionRole === 'SYSTEM_ADMIN'
        && $sessionSlug === $slug;
}

if (!$isAuthorizedOfficer) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        http_response_code(403);
        die('Unauthorized: Club Officer or Superadmin login required.');
    }
    header('Location: ' . saas_club_href($slug, 'login.php'));
    exit;
}

if (empty($_SESSION['billing_csrf'])) {
    $_SESSION['billing_csrf'] = bin2hex(random_bytes(32));
}
$billingCsrf = (string)$_SESSION['billing_csrf'];

$tenantId = (int)$tenant['id'];
$activeModules = json_decode($tenant['modules'] ?: '[]', true) ?: [];

// Load dynamic pricing catalog from MySQL
$packagesList = saas_get_packages(true);
$packagesBySlug = [];
$planPricing = [];
foreach ($packagesList as $pkg) {
    $packagesBySlug[$pkg['slug']] = $pkg;
    $planPricing[$pkg['slug']] = [
        'title'  => $isEl ? ($pkg['name_el'] ?? $pkg['name_en']) : $pkg['name_en'],
        'price'  => $pkg['monthly_eur'],
        'riders' => $pkg['max_members'],
    ];
}
$gpsTiersList = saas_get_gps_tiers(true);
$gpsTiersBySlug = [];
foreach ($gpsTiersList as $gt) {
    $gpsTiersBySlug[$gt['slug']] = $gt;
}
$memberScale = saas_get_member_scale_config();
$addonPriceMap = saas_get_addon_price_map(false);

$modulePricing = [];
foreach (saas_get_addons(true) as $ad) {
    if ($ad['module_key'] === 'radar') {
        continue; // Live GPS Radar uses tiered `saas_gps_tiers`
    }
    $key = $ad['module_key'];
    $modulePricing[$key] = [
        'title' => $isEl ? ($ad['name_el'] ?? $ad['name_en']) : $ad['name_en'],
        'price' => $ad['monthly_eur'],
        'icon'  => $ad['icon'],
        'desc'  => $isEl ? ($ad['desc_el'] ?? $ad['desc_en']) : $ad['desc_en'],
    ];
}

// Handle Actions (POST)
$feedbackNotice = null;
$feedbackType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = (string)($_POST['_csrf'] ?? '');
    if (!hash_equals($billingCsrf, $postedCsrf)) {
        http_response_code(403);
        $feedbackType = 'danger';
        $feedbackNotice = $isEl ? 'Μη έγκυρο CSRF token. Ανανεώστε τη σελίδα.' : 'Invalid security token. Please refresh the page and try again.';
    } else {
    $action = $_POST['action'] ?? '';

    // A. Update Modular Add-ons (preserves live_radar state managed by GPS Tier selector)
    if ($action === 'update_modules') {
        $selectedModules = ['core'];
        if (in_array('live_radar', $activeModules, true) || in_array('radar', $activeModules, true) || ((int)($tenant['max_radar_riders'] ?? 0) > 0)) {
            $selectedModules[] = 'live_radar';
        }
        foreach (array_keys($modulePricing) as $modKey) {
            if (!empty($_POST['modules'][$modKey])) {
                $selectedModules[] = $modKey;
            }
        }
        $selectedModules = array_values(array_unique($selectedModules));

        $updateStmt = $masterDb->prepare("UPDATE saas_tenants SET modules = ? WHERE id = ?");
        $updateStmt->execute([json_encode($selectedModules), $tenantId]);
        $activeModules = $selectedModules;
        $tenant['modules'] = json_encode($selectedModules);

        $feedbackNotice = $isEl
            ? "✓ Τα πρόσθετα υποσυστήματα ενημερώθηκαν επιτυχώς!"
            : "✓ Modular add-on subscription updated successfully!";
    }

    // B. Upgrade / Change Member Tier (supports optional 500 -> 3,000 scale capacity)
    if ($action === 'change_tier') {
        $newTier = strtolower(trim($_POST['plan_id'] ?? 'club-50'));
        $customMax = max(0, (int)($_POST['custom_max_members'] ?? 0));
        if (isset($planPricing[$newTier])) {
            $calc = saas_calculate_member_tier_price($newTier, $customMax, $packagesBySlug);
            $newTier = $calc['plan_id'];
            $newRiders = (int)$calc['max_members'];
            $tierStmt = $masterDb->prepare("UPDATE saas_tenants SET plan_id = ?, max_members = ? WHERE id = ?");
            $tierStmt->execute([$newTier, $newRiders, $tenantId]);
            $tenant['plan_id'] = $newTier;
            $tenant['max_members'] = $newRiders;
            $feedbackNotice = $isEl
                ? "✓ Το πλάνο μελών ενημερώθηκε σε " . strtoupper($newTier) . " (έως " . $newRiders . " ενεργά μέλη)."
                : "✓ Member tier updated to " . strtoupper($newTier) . " (" . $newRiders . " active members max).";
        }
    }

    // B2. Change Live GPS Radar Tier (`Off / 5 / 10 / 15 / 20 / 30`)
    if ($action === 'change_gps_tier') {
        $gpsSlug = strtolower(trim($_POST['radar_tier_slug'] ?? ''));
        $gTier = $gpsSlug !== '' ? saas_get_gps_tier($gpsSlug) : null;
        $newMaxRadar = $gTier ? (int)$gTier['max_radar_riders'] : 0;
        $newGpsSlug  = $gTier ? $gTier['slug'] : '';

        $newMods = array_values(array_diff($activeModules, ['live_radar', 'radar']));
        if ($newMaxRadar > 0) {
            $newMods[] = 'live_radar';
        }
        $newMods = array_values(array_unique($newMods));

        $gStmt = $masterDb->prepare("UPDATE saas_tenants SET max_radar_riders = ?, radar_tier_slug = ?, modules = ? WHERE id = ?");
        $gStmt->execute([$newMaxRadar, $newGpsSlug, json_encode($newMods), $tenantId]);
        $tenant['max_radar_riders'] = $newMaxRadar;
        $tenant['radar_tier_slug'] = $newGpsSlug;
        $tenant['modules'] = json_encode($newMods);
        $activeModules = $newMods;

        $feedbackNotice = $newMaxRadar > 0
            ? ($isEl ? "✓ Το Live GPS Radar ενημερώθηκε σε {$newMaxRadar} ταυτόχρονες θέσεις GPS." : "✓ Live GPS Radar updated to {$newMaxRadar} concurrent GPS slots.")
            : ($isEl ? "✓ Το Live GPS Radar απενεργοποιήθηκε (Μόνο στατικά GPX)." : "✓ Live GPS Radar disabled (Static GPX mode).");
    }

    // C. Instant Pay & Resolve Overdue / Grace Period (Superadmin or local dev sandbox only)
    if ($action === 'resolve_payment') {
        if (!$isSuperadmin && !saas_is_local_dev()) {
            $feedbackType = 'danger';
            $feedbackNotice = $isEl
                ? 'Η άμεση ενεργοποίηση χωρίς επιβεβαιωμένη πύλη πληρωμής επιτρέπεται μόνο από τον Superadmin.'
                : 'Self-service reactivation requires a verified gateway settlement or Superadmin approval.';
        } else {
        $totalCents = (int)round(saas_calculate_tenant_mrr($tenant, $packagesBySlug, $addonPriceMap, $gpsTiersBySlug) * 100);
        $gateway = strtolower(trim($_POST['gateway'] ?? 'apple_pay'));
        if (!in_array($gateway, ['apple_pay', 'google_pay', 'paypal', 'stripe', 'iris'], true)) {
            $gateway = 'apple_pay';
        }

        // Record paid invoice
        $invStmt = $masterDb->prepare("
            INSERT INTO saas_invoices (tenant_id, amount_cents, currency, payment_gateway, gateway_invoice_id, status, paid_at)
            VALUES (?, ?, 'EUR', ?, ?, 'paid', NOW())
        ");
        $invStmt->execute([$tenantId, $totalCents, $gateway, 'inv_' . $gateway . '_' . time()]);

        // Restore tenant to active status
        $restoreStmt = $masterDb->prepare("
            UPDATE saas_tenants 
            SET status = 'active', grace_start_at = NULL, current_period_end = DATE_ADD(NOW(), INTERVAL 1 MONTH) 
            WHERE id = ?
        ");
        $restoreStmt->execute([$tenantId]);

        $tenant['status'] = 'active';
        $tenant['grace_start_at'] = null;
        $feedbackNotice = $isEl
            ? "✓ Πληρωμή €" . number_format($totalCents / 100, 2) . " μέσω " . strtoupper($gateway) . " ολοκληρώθηκε! Η συνδρομή είναι ΕΝΕΡΓΗ."
            : "✓ Payment of €" . number_format($totalCents / 100, 2) . " via " . strtoupper($gateway) . " processed successfully! Club subscription is fully ACTIVE.";
        }
    }
    }
}

// Compute Current Monthly Cost
$currentTier = $tenant['plan_id'] ?? 'club-50';
$tierPriceInfo = saas_calculate_member_tier_price($currentTier, (int)($tenant['max_members'] ?? 0), $packagesBySlug);
$baseCost = (float)$tierPriceInfo['monthly_eur'];
$currentMaxRadar = (int)($tenant['max_radar_riders'] ?? 0);
$currentGpsTier = !empty($tenant['radar_tier_slug'])
    ? ($gpsTiersBySlug[$tenant['radar_tier_slug']] ?? null)
    : ($currentMaxRadar > 0 ? saas_get_gps_tier_by_capacity($currentMaxRadar, false) : null);
$gpsCost = $currentGpsTier ? (float)$currentGpsTier['monthly_eur'] : 0.0;
$addonsCost = 0.0;
foreach ($activeModules as $m) {
    if (isset($modulePricing[$m])) {
        $addonsCost += (float)$modulePricing[$m]['price'];
    }
}
$monthlyTotal = $baseCost + $gpsCost + $addonsCost;

// Fetch Invoice History
$invHistoryStmt = $masterDb->prepare("
    SELECT * FROM saas_invoices 
    WHERE tenant_id = ? 
    ORDER BY id DESC
");
$invHistoryStmt->execute([$tenantId]);
$invoices = $invHistoryStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="<?= $isEl ? 'el' : 'en' ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($tenant['club_name']) ?> — <?= $isEl ? 'Συνδρομή &amp; Πύλη Χρέωσης' : 'Subscription &amp; Billing Portal' ?></title>
  
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

  <style>
    :root {
      --bg-dark: #090b0e;
      --card-bg: #131720;
      --card-border: rgba(255, 255, 255, 0.08);
      --accent-orange: #e8792c;
      --accent-amber: #f2b134;
      --accent-gradient: linear-gradient(135deg, #e8792c 0%, #f2b134 100%);
      --text-main: #f8fafc;
      --text-muted: #94a3b8;
      --text-dim: #64748b;
      --success: #10b981;
      --warning: #f59e0b;
      --danger: #ef4444;
      --purple: #8b5cf6;
    }

    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      background: var(--bg-dark);
      color: var(--text-main);
      font-family: 'Plus Jakarta Sans', sans-serif;
      min-height: 100vh;
      line-height: 1.5;
      overflow-x: clip;
    }

    .container {
      max-width: 1000px;
      margin: 0 auto;
      padding: 32px 20px 60px;
    }

    .top-nav {
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 14px;
      margin-bottom: 28px;
      padding-bottom: 18px;
      border-bottom: 1px solid var(--card-border);
    }

    .brand {
      display: flex;
      align-items: center;
      gap: 12px;
      text-decoration: none;
      color: inherit;
    }
    .brand-icon {
      width: 40px;
      height: 40px;
      background: var(--accent-gradient);
      border-radius: 10px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.3rem;
    }
    .brand-title {
      font-family: 'Outfit', sans-serif;
      font-size: 1.25rem;
      font-weight: 700;
    }

    .nav-actions {
      display: flex;
      gap: 10px;
      align-items: center;
      flex-wrap: wrap;
    }

    .btn {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 9px 18px;
      border-radius: 8px;
      font-size: 0.88rem;
      font-weight: 600;
      cursor: pointer;
      text-decoration: none;
      transition: all 0.2s;
      border: 1px solid transparent;
      white-space: nowrap;
    }
    .btn-primary {
      background: var(--accent-gradient);
      color: #0b0d10;
      font-weight: 700;
    }
    .btn-primary:hover {
      opacity: 0.92;
      transform: translateY(-1px);
    }
    .btn-outline {
      background: rgba(255, 255, 255, 0.04);
      border-color: var(--card-border);
      color: var(--text-main);
    }
    .btn-outline:hover {
      background: rgba(255, 255, 255, 0.08);
    }
    .btn-danger {
      background: rgba(239, 68, 68, 0.15);
      border-color: rgba(239, 68, 68, 0.4);
      color: #f87171;
    }
    .btn-danger:hover {
      background: rgba(239, 68, 68, 0.25);
    }

    .grid-2 {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 24px;
      margin-bottom: 24px;
    }
    @media (max-width: 768px) {
      .grid-2 { grid-template-columns: 1fr; }
    }

    .card {
      background: var(--card-bg);
      border: 1px solid var(--card-border);
      border-radius: 14px;
      padding: 24px;
      position: relative;
    }

    .card-title {
      font-family: 'Outfit', sans-serif;
      font-size: 1.15rem;
      font-weight: 700;
      margin-bottom: 16px;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }

    .status-badge {
      display: inline-block;
      padding: 4px 10px;
      border-radius: 999px;
      font-size: 0.75rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    .status-active { background: rgba(16, 185, 129, 0.15); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.3); }
    .status-grace { background: rgba(245, 158, 11, 0.2); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.4); }
    .status-suspended { background: rgba(239, 68, 68, 0.2); color: #f87171; border: 1px solid rgba(239, 68, 68, 0.4); }

    .price-display {
      font-family: 'Outfit', sans-serif;
      font-size: 2.5rem;
      font-weight: 800;
      color: var(--text-main);
      display: flex;
      align-items: baseline;
      gap: 6px;
      margin: 12px 0;
    }
    .price-period {
      font-size: 0.95rem;
      font-weight: 500;
      color: var(--text-muted);
    }

    .breakdown-row {
      display: flex;
      justify-content: space-between;
      padding: 8px 0;
      font-size: 0.9rem;
      border-bottom: 1px solid rgba(255, 255, 255, 0.05);
    }
    .breakdown-row:last-child {
      border-bottom: none;
      font-weight: 700;
      color: var(--accent-amber);
    }

    /* Grace Period Alert Banner */
    .grace-card-alert {
      background: linear-gradient(135deg, rgba(245, 158, 11, 0.15) 0%, rgba(217, 119, 6, 0.1) 100%);
      border: 1px solid rgba(245, 158, 11, 0.4);
      border-radius: 12px;
      padding: 18px 20px;
      margin-bottom: 24px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 16px;
      flex-wrap: wrap;
    }

    /* Module Toggle Card */
    .module-item {
      display: flex;
      align-items: center;
      justify-content: space-between;
      background: #0d1016;
      border: 1px solid rgba(255, 255, 255, 0.06);
      border-radius: 10px;
      padding: 14px 18px;
      margin-bottom: 10px;
      transition: border-color 0.2s;
    }
    .module-item:hover {
      border-color: rgba(255, 255, 255, 0.15);
    }
    .module-info {
      display: flex;
      align-items: center;
      gap: 12px;
    }
    .module-icon {
      font-size: 1.4rem;
    }

    /* Custom Checkbox Toggle */
    .switch {
      position: relative;
      display: inline-block;
      width: 46px;
      height: 24px;
    }
    .switch input { opacity: 0; width: 0; height: 0; }
    .slider {
      position: absolute; cursor: pointer; inset: 0;
      background-color: #262c38;
      transition: .3s;
      border-radius: 24px;
    }
    .slider:before {
      position: absolute; content: "";
      height: 18px; width: 18px; left: 3px; bottom: 3px;
      background-color: #fff;
      transition: .3s;
      border-radius: 50%;
    }
    input:checked + .slider {
      background: var(--accent-gradient);
    }
    input:checked + .slider:before {
      transform: translateX(22px);
      background-color: #0b0d10;
    }

    /* Invoices Table */
    table { width: 100%; border-collapse: collapse; margin-top: 12px; }
    th, td { text-align: left; padding: 12px; border-bottom: 1px solid rgba(255, 255, 255, 0.05); font-size: 0.88rem; }
    th { color: var(--text-dim); font-size: 0.75rem; text-transform: uppercase; }

    /* Alert Banner */
    .alert {
      padding: 12px 18px;
      border-radius: 8px;
      margin-bottom: 20px;
      font-size: 0.9rem;
      font-weight: 600;
    }
    .alert-success { background: rgba(16, 185, 129, 0.15); border: 1px solid rgba(16, 185, 129, 0.3); color: #34d399; }
    .alert-danger { background: rgba(239, 68, 68, 0.15); border: 1px solid rgba(239, 68, 68, 0.3); color: #f87171; }
  </style>
</head>
<body>
  <?php easyride_render_impersonation_banner(); ?>

  <div class="container">
    
    <!-- Top Navigation Header -->
    <header class="top-nav">
      <div class="brand">
        <div class="brand-icon">⚡</div>
        <div>
          <div class="brand-title"><?= htmlspecialchars($tenant['club_name']) ?></div>
          <div style="font-size:0.8rem; color:var(--text-dim);">
            <code><?= htmlspecialchars(saas_club_display_url($tenant['slug'])) ?></code>
          </div>
        </div>
      </div>

      <div class="nav-actions">
        <a href="<?= htmlspecialchars(saas_club_href($tenant['slug'], 'billing')) ?>?lang=<?= $isEl ? 'en' : 'el' ?>" class="btn btn-outline" style="padding:7px 12px; font-size:0.8rem;">
          <?= $isEl ? '🇬🇧 EN' : '🇬🇷 EL' ?>
        </a>
        <a href="<?= htmlspecialchars(saas_club_href($tenant['slug'])) ?>" class="btn btn-outline">
          🏍️ <?= $isEl ? 'Είσοδος στην Εφαρμογή Λέσχης' : 'Enter Club Portal' ?>
        </a>
        <?php if (!empty($_SESSION['is_impersonating'])): ?>
          <a href="<?= htmlspecialchars(saas_base_path() . '/saas/magic_login.php?exit_impersonation=1') ?>" class="btn btn-danger">
            🚪 <?= $isEl ? 'Έξοδος Προσομοίωσης' : 'Exit Impersonation' ?>
          </a>
        <?php endif; ?>
      </div>
    </header>

    <!-- Feedback Notice -->
    <?php if ($feedbackNotice): ?>
      <div class="alert alert-<?= $feedbackType ?>">
        <?= htmlspecialchars($feedbackNotice) ?>
      </div>
    <?php endif; ?>

    <!-- Grace Period Alert (Only shown if in grace_period) -->
    <?php if ($tenant['status'] === 'grace_period'): 
      $daysRemaining = 7;
      if (!empty($tenant['grace_start_at'])) {
          $start = new DateTime($tenant['grace_start_at']);
          $diff = (new DateTime())->diff($start);
          $daysRemaining = max(0, (int)$tenant['grace_period_days'] - (int)$diff->days);
      }
    ?>
      <div class="grace-card-alert">
        <div>
          <div style="font-size:1.05rem; font-weight:700; color:var(--warning); display:flex; align-items:center; gap:8px;">
            <span>⚠️</span> <?= $isEl ? 'Εκπρόθεσμη Ανανέωση Συνδρομής (Περίοδος Χάριτος)' : 'Subscription Renewal Overdue (Grace Period)' ?>
          </div>
          <p style="color:var(--text-muted); font-size:0.88rem; margin-top:4px;">
            <?php if ($isEl): ?>
              Η λέσχη σας έχει ακόμα <strong><?= $daysRemaining ?> ημερολογιακές ημέρες</strong> πριν την αυτόματη αναστολή λειτουργίας.
            <?php else: ?>
              Your club instance has <strong><?= $daysRemaining ?> calendar day(s)</strong> remaining before automated suspension takes effect.
            <?php endif; ?>
          </p>
        </div>
        <?php if ($isSuperadmin || saas_is_local_dev()): ?>
        <form method="POST" style="margin:0; display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
          <input type="hidden" name="_csrf" value="<?= htmlspecialchars($billingCsrf) ?>"><input type="hidden" name="action" value="resolve_payment">
          <select name="gateway" style="background:#0d1016; color:#fff; border:1px solid var(--card-border); padding:9px 12px; border-radius:8px; font-size:0.88rem;">
            <option value="stripe" selected>💳 Stripe <?= $isEl ? 'Κάρτες' : 'Cards' ?></option>
            <option value="paypal">🅿️ PayPal Express</option>
            <option value="apple_pay">🍎 Apple Pay (FaceID)</option>
            <option value="google_pay">🌐 Google Pay (1-Click)</option>
            <option value="iris">🇬🇷 <?= $isEl ? 'Ελληνικό IRIS QR' : 'Greek IRIS QR' ?></option>
          </select>
          <button type="submit" class="btn btn-primary" style="box-shadow:0 4px 15px rgba(242,177,52,0.3); white-space:nowrap;">
            💳 <?= $isEl ? 'Πληρωμή €' . number_format($monthlyTotal, 2) . ' &amp; Ενεργοποίηση' : 'Pay €' . number_format($monthlyTotal, 2) . ' &amp; Activate Now' ?>
          </button>
        </form>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <!-- Subscription Overview & Cost Grid -->
    <div class="grid-2">
      
      <!-- Current Subscription Card -->
      <div class="card">
        <div class="card-title">
          <span><?= $isEl ? 'Ενεργή Συνδρομή' : 'Active Subscription' ?></span>
          <span class="status-badge status-<?= $tenant['status'] ?>">
            <?= strtoupper($tenant['status']) ?>
          </span>
        </div>

        <div style="font-size:0.9rem; color:var(--text-muted); margin-bottom:8px;"><?= $isEl ? 'Τρέχον Πακέτο' : 'Current Plan Tier' ?></div>
        <div style="font-size:1.4rem; font-family:'Outfit',sans-serif; font-weight:700; color:var(--accent-amber); text-transform:capitalize;">
          <?= htmlspecialchars($planPricing[$currentTier]['title'] ?? $currentTier) ?>
        </div>
        <div style="font-size:0.85rem; color:var(--text-dim); margin-top:4px;">
          <?= $isEl ? 'Όριο Ενεργών Μελών:' : 'Max Active Members:' ?> <strong><?= (int)$tenant['max_members'] ?> <?= $isEl ? 'Μέλη' : 'Members' ?></strong> &bull;
          <?= $isEl ? 'Θέσεις Live GPS:' : 'Live GPS Slots:' ?> <strong style="color:#38bdf8;"><?= $currentMaxRadar > 0 ? ($currentMaxRadar . ' GPS') : ($isEl ? 'Ανενεργό' : 'Off') ?></strong>
        </div>

        <div class="price-display">
          €<?= number_format($monthlyTotal, 2) ?>
          <span class="price-period">/ <?= $isEl ? 'μήνα (Αυτόματη ανανέωση)' : 'month (Auto-renews)' ?></span>
        </div>

        <div style="margin-top:20px; padding-top:16px; border-top:1px solid rgba(255,255,255,0.06);">
          <div class="breakdown-row">
            <span><?= $isEl ? 'Πακέτο Μελών' : 'Member Tier' ?> (<?= htmlspecialchars(ucfirst($currentTier)) ?> — <?= (int)$tenant['max_members'] ?>):</span>
            <span>€<?= number_format($baseCost, 2) ?>/<?= $isEl ? 'μήνα' : 'mo' ?></span>
          </div>
          <div class="breakdown-row">
            <span>Live GPS Radar (<?= $currentMaxRadar > 0 ? ($currentMaxRadar . ($isEl ? ' θέσεις' : ' slots')) : ($isEl ? 'Ανενεργό' : 'Off') ?>):</span>
            <span>€<?= number_format($gpsCost, 2) ?>/<?= $isEl ? 'μήνα' : 'mo' ?></span>
          </div>
          <div class="breakdown-row">
            <span><?= $isEl ? 'Πρόσθετα Υποσυστήματα:' : 'Modular Add-ons:' ?></span>
            <span>€<?= number_format($addonsCost, 2) ?>/<?= $isEl ? 'μήνα' : 'mo' ?></span>
          </div>
          <div class="breakdown-row">
            <span><?= $isEl ? 'Συνολική Μηνιαία Χρέωση:' : 'Total Monthly Charge:' ?></span>
            <span>€<?= number_format($monthlyTotal, 2) ?>/<?= $isEl ? 'μήνα' : 'mo' ?></span>
          </div>
        </div>

        <!-- Member Tier Switcher -->
        <form method="POST" style="margin-top:20px;">
          <input type="hidden" name="_csrf" value="<?= htmlspecialchars($billingCsrf) ?>"><input type="hidden" name="action" value="change_tier">
          <label style="font-size:0.8rem; color:var(--text-dim); display:block; margin-bottom:6px;">
            <?= $isEl ? 'Αλλαγή Πακέτου Ενεργών Μελών (ή κλιμάκωση 500–' . number_format($memberScale['max_members']) . '):' : 'Change Active Member Tier (or scale 500–' . number_format($memberScale['max_members']) . '):' ?>
          </label>
          <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <select name="plan_id" style="background:#0d1016; color:#fff; border:1px solid var(--card-border); padding:8px 12px; border-radius:8px; flex:1; font-size:0.88rem;">
              <?php foreach ($planPricing as $pKey => $pInfo): ?>
                <option value="<?= $pKey ?>" <?= $pKey === $currentTier ? 'selected' : '' ?>>
                  <?= $pInfo['title'] ?> (€<?= $pInfo['price'] ?>/<?= $isEl ? 'μήνα' : 'mo' ?> — <?= ($isEl ? 'έως ' : 'up to ') . $pInfo['riders'] ?>)
                </option>
              <?php endforeach; ?>
            </select>
            <?php if (!empty($memberScale['enabled'])): ?>
              <select name="custom_max_members" style="background:#0d1016; color:#fff; border:1px solid var(--card-border); padding:8px 10px; border-radius:8px; font-size:0.85rem;">
                <option value="0"><?= $isEl ? 'Τυπικό Όριο Πακέτου' : 'Standard Tier Cap' ?></option>
                <?php for ($m = $memberScale['min_members'] + $memberScale['step_members']; $m <= $memberScale['max_members']; $m += $memberScale['step_members']): ?>
                  <option value="<?= $m ?>" <?= ((int)$tenant['max_members'] === $m) ? 'selected' : '' ?>><?= $isEl ? 'Κλιμάκωση: ' : 'Scale: ' ?><?= number_format($m) ?> <?= $isEl ? 'μέλη' : 'members' ?></option>
                <?php endfor; ?>
              </select>
            <?php endif; ?>
            <button type="submit" class="btn btn-outline" style="font-size:0.8rem;"><?= $isEl ? 'Ενημέρωση' : 'Update' ?></button>
          </div>
        </form>

        <!-- Live GPS Tier Switcher -->
        <form method="POST" style="margin-top:14px;">
          <input type="hidden" name="_csrf" value="<?= htmlspecialchars($billingCsrf) ?>"><input type="hidden" name="action" value="change_gps_tier">
          <label style="font-size:0.8rem; color:#38bdf8; display:block; margin-bottom:6px;">📡 <?= $isEl ? 'Αλλαγή Πακέτου Live GPS Radar (Ταυτόχρονες Θέσεις):' : 'Change Live GPS Radar Tier (Concurrent Slots):' ?></label>
          <div style="display:flex; gap:8px;">
            <select name="radar_tier_slug" style="background:#0d1016; color:#fff; border:1px solid rgba(56,189,248,0.35); padding:8px 12px; border-radius:8px; flex:1; font-size:0.88rem;">
              <option value="" <?= $currentMaxRadar === 0 ? 'selected' : '' ?>><?= $isEl ? 'Χωρίς Live GPS (€0/μήνα — Μόνο στατικά GPX)' : 'GPS Off (€0/mo — Static GPX only)' ?></option>
              <?php foreach ($gpsTiersList as $gt):
                $gtTitle = $isEl ? ($gt['name_el'] ?? $gt['name_en']) : $gt['name_en'];
              ?>
                <option value="<?= htmlspecialchars($gt['slug']) ?>" <?= (($tenant['radar_tier_slug'] ?? '') === $gt['slug'] || ($currentMaxRadar === (int)$gt['max_radar_riders'])) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($gtTitle) ?> — <?= (int)$gt['max_radar_riders'] ?> <?= $isEl ? 'θέσεις GPS' : 'GPS slots' ?> (+€<?= number_format($gt['monthly_eur'], 2) ?>/<?= $isEl ? 'μήνα' : 'mo' ?>)
                </option>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-outline" style="font-size:0.8rem; border-color:#38bdf8; color:#38bdf8;"><?= $isEl ? 'Ενημέρωση GPS' : 'Update GPS' ?></button>
          </div>
        </form>
      </div>

      <!-- Payment Method & Renewal Details Card -->
      <div class="card">
        <div class="card-title">
          <span><?= $isEl ? 'Τρόποι Πληρωμής &amp; Ανανέωση' : 'Billing &amp; Payment Gateway' ?></span>
          <span style="font-size:0.8rem; color:var(--success);">● <?= $isEl ? 'Ενεργές Πύλες' : 'Active Gateways' ?></span>
        </div>

        <!-- Apple Pay Option -->
        <div style="background:#0d1016; border:1px solid rgba(255, 255, 255, 0.15); border-radius:10px; padding:16px; margin-bottom:14px;">
          <div style="display:flex; justify-content:space-between; align-items:center;">
            <div style="display:flex; align-items:center; gap:12px;">
              <span style="font-size:1.8rem;">🍎</span>
              <div>
                <div style="font-weight:700; font-size:0.95rem;">Apple Pay (<?= $isEl ? 'Βιομετρική Έγκριση' : 'Biometric Authorization' ?>)</div>
                <div style="font-size:0.8rem; color:var(--text-dim);">FaceID &bull; TouchID &bull; <?= $isEl ? 'Άμεση ανανέωση Apple Wallet' : 'Apple Wallet Instant Renewal' ?></div>
              </div>
            </div>
            <span class="status-badge status-active"><?= $isEl ? 'Ενεργό' : 'Enabled' ?></span>
          </div>
        </div>

        <!-- Google Pay Option -->
        <div style="background:#0d1016; border:1px solid rgba(66, 133, 244, 0.35); border-radius:10px; padding:16px; margin-bottom:14px;">
          <div style="display:flex; justify-content:space-between; align-items:center;">
            <div style="display:flex; align-items:center; gap:12px;">
              <span style="font-size:1.8rem; color:#4285f4;">🌐</span>
              <div>
                <div style="font-weight:700; font-size:0.95rem;">Google Pay (<?= $isEl ? 'Πληρωμή με 1 Κλικ' : '1-Click Google Wallet' ?>)</div>
                <div style="font-size:0.8rem; color:var(--text-dim);"><?= $isEl ? 'Κρυπτογραφημένη χρέωση Tokenized Cryptogram' : 'Tokenized Encrypted Cryptogram Billing' ?></div>
              </div>
            </div>
            <span class="status-badge status-active"><?= $isEl ? 'Ενεργό' : 'Enabled' ?></span>
          </div>
        </div>

        <!-- PayPal Gateway Option -->
        <div style="background:#0d1016; border:1px solid rgba(0, 121, 193, 0.35); border-radius:10px; padding:16px; margin-bottom:14px;">
          <div style="display:flex; justify-content:space-between; align-items:center;">
            <div style="display:flex; align-items:center; gap:12px;">
              <span style="font-size:1.8rem; color:#0079c1;">🅿️</span>
              <div>
                <div style="font-weight:700; font-size:0.95rem;">PayPal Express Checkout &amp; <?= $isEl ? 'Συνδρομές' : 'Subscriptions' ?></div>
                <div style="font-size:0.8rem; color:var(--text-dim);"><?= !empty($tenant['paypal_order_id']) ? (($isEl ? 'Συνδεδεμένη Παραγγελία: ' : 'Connected Order: ') . htmlspecialchars($tenant['paypal_order_id'])) : ($isEl ? 'Άμεσος λογαριασμός PayPal &amp; Κάρτες' : 'Instant PayPal Account &amp; Express Debit') ?></div>
              </div>
            </div>
            <span class="status-badge status-active"><?= $isEl ? 'Ενεργό' : 'Enabled' ?></span>
          </div>
        </div>

        <!-- Stripe Option -->
        <div style="background:#0d1016; border:1px solid rgba(255,255,255,0.06); border-radius:10px; padding:16px; margin-bottom:14px;">
          <div style="display:flex; justify-content:space-between; align-items:center;">
            <div style="display:flex; align-items:center; gap:12px;">
              <span style="font-size:1.8rem;">💳</span>
              <div>
                <div style="font-weight:700; font-size:0.95rem;">Stripe <?= $isEl ? 'Κάρτες, Apple Pay & Google Pay' : 'Cards, Apple Pay & Google Pay' ?></div>
                <div style="font-size:0.8rem; color:var(--text-dim);"><?= !empty($tenant['stripe_customer_id']) ? (($isEl ? 'Συνδεδεμένος Πελάτης: ' : 'Connected Customer: ') . htmlspecialchars((string)$tenant['stripe_customer_id'])) : ($isEl ? 'Ασφαλείς πληρωμές καρτών & ψηφιακών πορτοφολιών' : 'Secure card & digital wallet processing') ?></div>
              </div>
            </div>
            <span class="status-badge <?= get_saas_setting('stripe_enabled', '1') === '1' ? 'status-active' : '' ?>" style="<?= get_saas_setting('stripe_enabled', '1') === '1' ? '' : 'background:rgba(255,255,255,0.06); color:var(--text-muted);' ?>"><?= get_saas_setting('stripe_enabled', '1') === '1' ? ($isEl ? 'Ενεργό' : 'Enabled') : ($isEl ? 'Ανενεργό' : 'Disabled') ?></span>
          </div>
        </div>

        <!-- IRIS Option -->
        <div style="background:#0d1016; border:1px solid rgba(255,255,255,0.06); border-radius:10px; padding:16px; margin-bottom:18px;">
          <div style="display:flex; justify-content:space-between; align-items:center;">
            <div style="display:flex; align-items:center; gap:12px;">
              <span style="font-size:1.8rem;">🇬🇷</span>
              <div>
                <div style="font-weight:700; font-size:0.95rem;"><?= $isEl ? 'Ελληνικό IRIS Άμεση Τραπεζική Μεταφορά' : 'Greek IRIS Direct Bank Transfer' ?></div>
                <div style="font-size:0.8rem; color:var(--text-dim);"><?= $isEl ? 'Άμεση χρέωση SEPA QR για ελληνικές λέσχες' : 'Direct SEPA QR Billing for Greek MCs' ?></div>
              </div>
            </div>
            <span class="status-badge" style="background:rgba(255,255,255,0.06); color:var(--text-muted);"><?= $isEl ? 'Διαθέσιμο' : 'Available' ?></span>
          </div>
        </div>

        <div style="font-size:0.85rem; color:var(--text-muted);">
          <div><?= $isEl ? 'Επόμενη Προγραμματισμένη Χρέωση:' : 'Next Scheduled Billing Date:' ?> <strong><?= date($isEl ? 'd/m/Y' : 'F j, Y', strtotime('+1 month')) ?></strong></div>
          <div style="margin-top:4px;"><?= $isEl ? 'Email Επικοινωνίας Χρέωσης:' : 'Billing Contact:' ?> <strong><?= htmlspecialchars($tenant['admin_email']) ?></strong></div>
        </div>

        <?php if ($tenant['status'] !== 'active' && ($isSuperadmin || saas_is_local_dev())): ?>
          <form method="POST" style="margin-top:20px; display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($billingCsrf) ?>"><input type="hidden" name="action" value="resolve_payment">
            <select name="gateway" style="background:#0d1016; color:#fff; border:1px solid var(--card-border); padding:9px 12px; border-radius:8px; font-size:0.88rem; flex:1;">
              <option value="stripe" selected>💳 Stripe <?= $isEl ? 'Κάρτες' : 'Cards' ?></option>
              <option value="paypal">🅿️ PayPal Express</option>
              <option value="apple_pay">🍎 Apple Pay (FaceID)</option>
              <option value="google_pay">🌐 Google Pay (1-Click)</option>
              <option value="iris">🇬🇷 <?= $isEl ? 'Ελληνικό IRIS QR' : 'Greek IRIS QR' ?></option>
            </select>
            <button type="submit" class="btn btn-primary" style="flex:2; justify-content:center;">
              ⚡ <?= $isEl ? 'Επανενεργοποίηση / Πληρωμή' : 'Reactivate / Pay' ?> (€<?= number_format($monthlyTotal, 2) ?>)
            </button>
          </form>
        <?php elseif ($tenant['status'] !== 'active'): ?>
          <div style="margin-top:18px; padding:12px 14px; background:rgba(245,158,11,0.08); border:1px solid rgba(245,158,11,0.28); border-radius:10px; font-size:0.84rem; color:var(--text-muted);">
            <?= $isEl ? 'Για επανενεργοποίηση συνδρομής, ολοκληρώστε την πληρωμή σας μέσω τραπεζικής κατάθεσης / IRIS με αναφορά' : 'To reactivate your subscription, complete settlement via bank transfer / IRIS quoting slug' ?> <code><?= htmlspecialchars($slug) ?></code> <?= $isEl ? 'ή επικοινωνήστε με την υποστήριξη.' : 'or contact platform support.' ?>
          </div>
        <?php endif; ?>
      </div>

    </div>

    <!-- Modular Add-on Stack Customizer Card -->
    <div class="card" style="margin-bottom:24px;">
      <div class="card-title">
        <div>
          <span>🧩 <?= $isEl ? 'Πρόσθετα Υποσυστήματα Λέσχης' : 'Modular Feature Add-ons' ?></span>
          <div style="font-size:0.82rem; color:var(--text-muted); font-weight:400; margin-top:2px;">
            <?= $isEl ? 'Ενεργοποιήστε ή απενεργοποιήστε εξειδικευμένα εργαλεία δυναμικά χωρίς επανεγκατάσταση.' : 'Enable or disable specialized club tools dynamically without reinstalling.' ?>
          </div>
        </div>
      </div>

      <form method="POST">
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($billingCsrf) ?>"><input type="hidden" name="action" value="update_modules">
        
        <?php foreach ($modulePricing as $mKey => $mInfo): 
          $isSubscribed = in_array($mKey, $activeModules, true) || ($mKey === 'live_radar' && in_array('radar', $activeModules, true));
        ?>
          <div class="module-item">
            <div class="module-info">
              <span class="module-icon"><?= $mInfo['icon'] ?></span>
              <div>
                <div style="font-weight:700; font-size:0.95rem;">
                  <?= htmlspecialchars($mInfo['title']) ?> 
                  <span style="color:var(--accent-amber); font-size:0.85rem; margin-left:6px;">+€<?= $mInfo['price'] ?>/<?= $isEl ? 'μήνα' : 'mo' ?></span>
                </div>
                <div style="font-size:0.8rem; color:var(--text-dim); margin-top:2px;">
                  <?= htmlspecialchars($mInfo['desc']) ?>
                </div>
              </div>
            </div>

            <div>
              <label class="switch">
                <input type="checkbox" name="modules[<?= $mKey ?>]" value="1" <?= $isSubscribed ? 'checked' : '' ?>>
                <span class="slider"></span>
              </label>
            </div>
          </div>
        <?php endforeach; ?>

        <div style="display:flex; justify-content:flex-end; margin-top:18px;">
          <button type="submit" class="btn btn-primary">
            <?= $isEl ? 'Αποθήκευση Υποσυστημάτων' : 'Save Modular Stack Changes' ?>
          </button>
        </div>
      </form>
    </div>

    <?php if (get_saas_setting('referral_enabled', '1') === '1'):
      saas_ensure_marketing_tables($masterDb);
      $refStatsStmt = $masterDb->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(`reward_days`), 0) AS days FROM `saas_referrals` WHERE `referrer_tenant_id` = ?");
      $refStatsStmt->execute([$tenantId]);
      $refStats = $refStatsStmt->fetch() ?: ['cnt' => 0, 'days' => 0];
      $myRefCode = 'REF-' . strtoupper($slug);
      $myRefLink = 'https://' . SAAS_ROOT_DOMAIN . '/?ref=' . rawurlencode($slug);
      $refDiscPct = (int)(get_saas_setting('referral_discount_percent', '20') ?: 20);
      $refRewardDays = (int)(get_saas_setting('referral_reward_days', '30') ?: 30);
    ?>
    <!-- Club-to-Club Referral Program Card -->
    <div class="card" style="margin-bottom:24px; border-color:rgba(16,185,129,0.35);">
      <div class="card-title">
        <span>🤝 <?= $isEl ? 'Πρόγραμμα Σύστασης Λεσχών (+' . $refRewardDays . ' Δωρεάν Ημέρες)' : 'Refer a Brother Club (+' . $refRewardDays . ' Free Days)' ?></span>
        <span class="status-badge status-active"><?= (int)$refStats['cnt'] ?> <?= $isEl ? 'Συστάσεις' : 'Referred' ?> &bull; +<?= (int)$refStats['days'] ?>d</span>
      </div>
      <p style="font-size:0.86rem; color:var(--text-muted); margin-bottom:14px;">
        <?= $isEl
          ? "Μοιραστείτε τον σύνδεσμο ή τον κωδικό σας με άλλες λέσχες: κερδίζουν <strong>{$refDiscPct}% έκπτωση</strong> στην εγγραφή και εσείς παίρνετε αυτόματα <strong>+{$refRewardDays} δωρεάν ημέρες</strong> συνδρομής!"
          : "Share your link or referral code with another motorcycle club: they get <strong>{$refDiscPct}% OFF</strong> signup and you automatically earn <strong>+{$refRewardDays} free days</strong> added to your billing period!" ?>
      </p>
      <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:12px;">
        <div style="background:#0d1016; border:1px solid rgba(255,255,255,0.08); border-radius:10px; padding:12px 14px;">
          <div style="font-size:0.74rem; color:var(--text-dim); text-transform:uppercase; margin-bottom:4px;"><?= $isEl ? 'Σύνδεσμος Σύστασης' : 'Referral Share Link' ?></div>
          <div style="display:flex; gap:8px; align-items:center;">
            <code id="clubRefLink" style="flex:1; color:#38bdf8; word-break:break-all; font-size:0.82rem;"><?= htmlspecialchars($myRefLink) ?></code>
            <button type="button" class="btn btn-outline" style="padding:4px 10px; font-size:0.75rem;" onclick="navigator.clipboard?.writeText(document.getElementById('clubRefLink').textContent); this.textContent='✓';"><?= $isEl ? 'Αντιγραφή' : 'Copy' ?></button>
          </div>
        </div>
        <div style="background:#0d1016; border:1px solid rgba(255,255,255,0.08); border-radius:10px; padding:12px 14px;">
          <div style="font-size:0.74rem; color:var(--text-dim); text-transform:uppercase; margin-bottom:4px;"><?= $isEl ? 'Κωδικός Κουπονιού Σύστασης' : 'Referral Promo Code' ?></div>
          <div style="display:flex; gap:8px; align-items:center;">
            <code id="clubRefCode" style="flex:1; color:var(--accent-amber); font-weight:800; font-size:0.95rem;"><?= htmlspecialchars($myRefCode) ?></code>
            <button type="button" class="btn btn-outline" style="padding:4px 10px; font-size:0.75rem;" onclick="navigator.clipboard?.writeText(document.getElementById('clubRefCode').textContent); this.textContent='✓';"><?= $isEl ? 'Αντιγραφή' : 'Copy' ?></button>
          </div>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <!-- Invoices & Billing Receipts History -->
    <div class="card">
      <div class="card-title">
        <span>📄 <?= $isEl ? 'Τιμολόγια &amp; Αποδείξεις Πληρωμής' : 'Billing Invoices &amp; Payment Receipts' ?></span>
        <span style="font-size:0.8rem; color:var(--text-dim); font-weight:400;"><?= $isEl ? 'Επίσημες Αποδείξεις' : 'Official Tax Receipts' ?></span>
      </div>

      <div style="width:100%; overflow-x:auto; -webkit-overflow-scrolling:touch;">
      <table style="min-width:640px;">
        <thead>
          <tr>
            <th><?= $isEl ? 'Κωδ. Τιμολογίου' : 'Invoice ID' ?></th>
            <th><?= $isEl ? 'Ημερομηνία' : 'Billing Period' ?></th>
            <th><?= $isEl ? 'Ποσό' : 'Amount' ?></th>
            <th><?= $isEl ? 'Μέθοδος' : 'Gateway' ?></th>
            <th><?= $isEl ? 'Κατάσταση' : 'Status' ?></th>
            <th><?= $isEl ? 'Απόδειξη' : 'Receipt' ?></th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($invoices)): ?>
            <tr>
              <td colspan="6" style="text-align:center; color:var(--text-dim); padding:24px;">
                <?= $isEl ? 'Δεν έχει καταγραφεί ιστορικό χρεώσεων ακόμα.' : 'No billing history recorded yet.' ?>
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($invoices as $inv): ?>
              <tr>
                <td><code>#INV-<?= (int)$inv['id'] ?></code></td>
                <td><?= date($isEl ? 'd/m/Y' : 'M d, Y', strtotime($inv['created_at'])) ?></td>
                <td><strong>€<?= number_format($inv['amount_cents'] / 100, 2) ?></strong></td>
                <td><span style="text-transform:uppercase; font-size:0.8rem; color:var(--text-muted);"><?= htmlspecialchars($inv['payment_gateway']) ?></span></td>
                <td>
                  <span class="status-badge status-<?= $inv['status'] === 'paid' ? 'active' : 'suspended' ?>">
                    <?= strtoupper($inv['status']) ?>
                  </span>
                </td>
                <td>
                  <button class="btn btn-outline" style="padding:4px 10px; font-size:0.75rem;" onclick="viewReceipt(<?= (int)$inv['id'] ?>, '€<?= number_format($inv['amount_cents'] / 100, 2) ?>', '<?= date($isEl ? 'd/m/Y' : 'F j, Y', strtotime($inv['created_at'])) ?>', '<?= htmlspecialchars($tenant['club_name'], ENT_QUOTES) ?>')">
                    📄 <?= $isEl ? 'Εκτύπωση' : 'Print Receipt' ?>
                  </button>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
      </div>
    </div>

  </div>

  <!-- Receipt Printable Modal -->
  <div id="receiptModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.85); backdrop-filter:blur(6px); z-index:99999; align-items:center; justify-content:center; padding:20px;">
    <div style="background:#ffffff; color:#0b0d10; border-radius:12px; width:100%; max-width:540px; padding:32px; box-shadow:0 25px 60px rgba(0,0,0,0.9); font-family:'Plus Jakarta Sans',sans-serif;">
      
      <div style="display:flex; justify-content:space-between; align-items:flex-start; border-bottom:2px solid #e2e8f0; padding-bottom:16px; margin-bottom:20px;">
        <div>
          <h2 style="font-family:'Outfit',sans-serif; margin:0; font-size:1.5rem; color:#0b0d10;">⚡ EasyRide Clubs</h2>
          <div style="font-size:0.85rem; color:#64748b; margin-top:4px;"><?= $isEl ? 'Επίσημη Απόδειξη Συνδρομής &amp; Υπηρεσιών' : 'Official Membership &amp; Services Receipt' ?></div>
        </div>
        <div style="text-align:right;">
          <div style="font-size:0.9rem; font-weight:700;" id="modalReceiptId">#INV-001</div>
          <div style="font-size:0.8rem; color:#64748b;" id="modalReceiptDate">Oct 2, 2026</div>
        </div>
      </div>

      <div style="margin-bottom:20px;">
        <div style="font-size:0.8rem; text-transform:uppercase; color:#64748b; font-weight:700;"><?= $isEl ? 'ΠΡΟΣ:' : 'Billed To:' ?></div>
        <div style="font-size:1.1rem; font-weight:700; color:#0b0d10;" id="modalClubName">Athens Iron Riders MC</div>
        <div style="font-size:0.85rem; color:#64748b;"><?= $isEl ? 'Διεύθυνση Λέσχης:' : 'Club Address:' ?> <?= htmlspecialchars(saas_club_display_url($tenant['slug'])) ?></div>
      </div>

      <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:16px; margin-bottom:24px;">
        <div style="display:flex; justify-content:space-between; font-size:0.9rem; margin-bottom:8px;">
          <span><?= $isEl ? 'Μηνιαία Συνδρομή EasyRide Clubs' : 'EasyRide Clubs Monthly Pack' ?></span>
          <span style="font-weight:700;" id="modalReceiptAmount">€39.00</span>
        </div>
        <div style="display:flex; justify-content:space-between; font-size:0.85rem; color:#10b981; font-weight:600;">
          <span><?= $isEl ? 'Κατάσταση Πληρωμής:' : 'Payment Status:' ?></span>
          <span><?= $isEl ? 'ΕΞΟΦΛΗΘΗΚΕ' : 'PAID IN FULL' ?></span>
        </div>
      </div>

      <div style="display:flex; justify-content:flex-end; gap:12px;">
        <button onclick="window.print()" style="background:#0b0d10; color:#fff; border:none; padding:10px 18px; border-radius:6px; font-weight:700; cursor:pointer;">
          🖨️ <?= $isEl ? 'Εκτύπωση' : 'Print' ?>
        </button>
        <button onclick="document.getElementById('receiptModal').style.display='none'" style="background:#e2e8f0; color:#0b0d10; border:none; padding:10px 18px; border-radius:6px; font-weight:600; cursor:pointer;">
          <?= $isEl ? 'Κλείσιμο' : 'Close' ?>
        </button>
      </div>

    </div>
  </div>

  <script>
    function viewReceipt(invId, amount, date, clubName) {
      document.getElementById('modalReceiptId').textContent = '#INV-' + invId;
      document.getElementById('modalReceiptAmount').textContent = amount;
      document.getElementById('modalReceiptDate').textContent = date;
      document.getElementById('modalClubName').textContent = clubName;
      document.getElementById('receiptModal').style.display = 'flex';
    }
  </script>

</body>
</html>
