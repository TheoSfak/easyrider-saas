<?php
/**
 * EasyRide Clubs SaaS — Superadmin Master Control Room
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
saas_require_admin_login();

require_once __DIR__ . '/../saas/config.php';
require_once __DIR__ . '/../saas/catalog.php';
require_once __DIR__ . '/../saas/coupons.php';
require_once __DIR__ . '/../saas/payments.php';
require_once __DIR__ . '/../saas/mailer.php';
require_once __DIR__ . '/../saas/demo_manager.php';

$db = get_saas_master_db();
saas_ensure_catalog_tables($db);
saas_ensure_coupon_tables($db);
saas_ensure_payment_tables($db);
saas_ensure_email_tables($db);
$demoCfg = saas_demo_ensure_ready($db);

// 1. Fetch Global Settings
$stmtSettings = $db->query("SELECT setting_key, setting_value FROM saas_settings");
$settings = $stmtSettings->fetchAll(PDO::FETCH_KEY_PAIR);
$defaultGraceDays = (int)($settings['grace_period_default_days'] ?? 14);
$appRootDomain = $settings['app_root_domain'] ?? SAAS_ROOT_DOMAIN;
$adminEmailSetting = $settings['admin_email'] ?? 'admin@easyrider.club';

// PayPal Configuration Settings
$paypalEnabled = (int)($settings['paypal_enabled'] ?? 1);
$paypalMode = $settings['paypal_mode'] ?? 'sandbox';
$paypalClientId = $settings['paypal_client_id'] ?? '';
$paypalClientSecret = $settings['paypal_client_secret'] ?? '';
$paypalWebhookId = $settings['paypal_webhook_id'] ?? '';
$paypalCurrency = $settings['paypal_currency'] ?? 'EUR';

// Digital Wallets: Google Pay & Apple Pay Settings
$gpayEnabled = (int)($settings['google_pay_enabled'] ?? 1);
$gpayEnv = $settings['google_pay_environment'] ?? 'TEST';
$gpayMerchantId = $settings['google_pay_merchant_id'] ?? '';
$gpayMerchantName = $settings['google_pay_merchant_name'] ?? 'EasyRide Clubs';

$applePayEnabled = (int)($settings['apple_pay_enabled'] ?? 1);
$applePayMerchantId = $settings['apple_pay_merchant_id'] ?? '';
$applePayDisplayName = $settings['apple_pay_display_name'] ?? 'EasyRide Motorcycle Clubs';

// Stripe & Bank Deposit Settings
$stripeEnabled = (int)($settings['stripe_enabled'] ?? 1);
$stripeMode = $settings['stripe_mode'] ?? 'test';
$stripePubKey = $settings['stripe_publishable_key'] ?? '';
$stripeSecKey = $settings['stripe_secret_key'] ?? '';
$stripeWhSecret = $settings['stripe_webhook_secret'] ?? '';
$bankEnabled = (int)($settings['bank_deposit_enabled'] ?? 1);
$bankHolder = $settings['bank_account_holder'] ?? 'EasyRide Clubs SaaS';
$bankName = $settings['bank_name'] ?? 'Eurobank / SEPA Business';
$bankIban = $settings['bank_iban'] ?? 'GR1601401010101002320000123';
$bankBic = $settings['bank_bic'] ?? 'ERBKGRAA';
$irisEnabled = (int)($settings['iris_enabled'] ?? 1);
$irisMerchantId = $settings['iris_merchant_id'] ?? '';
$irisRecipientName = $settings['iris_recipient_name'] ?? 'EasyRide Clubs SaaS';

// SMTP Transactional Email Settings
$smtpCfg = saas_get_smtp_config($db);

// Pending Bank Deposit / Gateway Orders
$pendingOrders = $db->query("SELECT * FROM `saas_pending_orders` WHERE `status` = 'pending' ORDER BY `id` DESC")->fetchAll();

// 2. Fetch Dynamic Catalog (Packages, GPS Tiers, Member Scale & Add-ons)
$packages = saas_get_packages(false);
$gpsTiers = saas_get_gps_tiers(false);
$addons = saas_get_addons(false);
$coupons = saas_get_coupons(false, $db);
$memberScale = saas_get_member_scale_config();
$packagesBySlug = [];
foreach ($packages as $pkg) {
    $packagesBySlug[$pkg['slug']] = $pkg;
}
$gpsTiersBySlug = [];
foreach ($gpsTiers as $gt) {
    $gpsTiersBySlug[$gt['slug']] = $gt;
}
$addonPriceMap = saas_get_addon_price_map(false);

// 3. Fetch Tenants
$stmtTenants = $db->query("SELECT * FROM saas_tenants ORDER BY id DESC");
$tenants = $stmtTenants->fetchAll();

// 4. Compute Metrics & Breakdowns
$totalClubs = count($tenants);
$activeClubs = 0;
$graceClubs = 0;
$suspendedClubs = 0;
$totalMRR = 0.0;
$totalMemberCapacity = 0;
$planCounts = [];

foreach ($tenants as $t) {
    if ($t['status'] === 'active') $activeClubs++;
    if ($t['status'] === 'grace_period') $graceClubs++;
    if ($t['status'] === 'suspended') $suspendedClubs++;

    $p = $t['plan_id'] ?? 'club-50';
    $planCounts[$p] = ($planCounts[$p] ?? 0) + 1;

    if ($t['status'] !== 'suspended' && $t['status'] !== 'archived') {
        $totalMRR += saas_calculate_tenant_mrr($t, $packagesBySlug, $addonPriceMap, $gpsTiersBySlug);
        $totalMemberCapacity += (int)$t['max_members'];
    }
}
$projectedARR = $totalMRR * 12;

$totalCollectedEur = ((int)$db->query("SELECT COALESCE(SUM(amount_cents), 0) FROM saas_invoices WHERE status = 'paid'")->fetchColumn()) / 100;
$gatewayStats = $db->query("
    SELECT payment_gateway, COUNT(*) AS cnt, COALESCE(SUM(CASE WHEN status = 'paid' THEN amount_cents ELSE 0 END), 0) AS paid_cents
    FROM saas_invoices
    GROUP BY payment_gateway
    ORDER BY paid_cents DESC
")->fetchAll();

// 5. Fetch Filtered Invoices
$invFilterClub = (int)($_GET['inv_club'] ?? 0);
$invFilterGateway = trim((string)($_GET['inv_gateway'] ?? ''));
$invFilterStatus = trim((string)($_GET['inv_status'] ?? ''));

$invSql = "SELECT i.*, t.club_name, t.slug FROM saas_invoices i LEFT JOIN saas_tenants t ON i.tenant_id = t.id WHERE 1=1";
$invParams = [];
if ($invFilterClub > 0) {
    $invSql .= " AND i.tenant_id = ?";
    $invParams[] = $invFilterClub;
}
if ($invFilterGateway !== '') {
    $invSql .= " AND i.payment_gateway = ?";
    $invParams[] = $invFilterGateway;
}
if ($invFilterStatus !== '') {
    $invSql .= " AND i.status = ?";
    $invParams[] = $invFilterStatus;
}
$invSql .= " ORDER BY i.id DESC LIMIT 100";
$stmtInvoices = $db->prepare($invSql);
$stmtInvoices->execute($invParams);
$invoices = $stmtInvoices->fetchAll();

// 6. Fetch Recent Transactional Email Delivery Logs
$emailLogs = $db->query("
    SELECT l.*, t.club_name
    FROM saas_email_logs l
    LEFT JOIN saas_tenants t ON l.tenant_id = t.id
    ORDER BY l.id DESC
    LIMIT 20
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>EasyRide — Master Club Operations &amp; Control Room</title>
  
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/admin.css?v=<?= @filemtime(__DIR__ . '/css/admin.css') ?: '1' ?>">
</head>
<body>

  <div class="admin-sidebar-backdrop" id="adminSidebarBackdrop"></div>

  <!-- Sidebar -->
  <aside class="admin-sidebar" id="adminSidebar">
    <div class="sidebar-brand">
      <span style="color:var(--accent-orange); font-size:1.5rem;">⚡</span>
      <span>EasyRide <span style="background:var(--accent-gradient); -webkit-background-clip:text; -webkit-text-fill-color:transparent;">Clubs</span></span>
    </div>

    <ul class="sidebar-nav">
      <li><a href="#overview" class="nav-item active">📊 Master Overview</a></li>
      <li><a href="#packages-mgr" class="nav-item">📦 Packages &amp; Plugins (<?= count($packages) ?>)</a></li>
      <li><a href="#coupons-mgr" class="nav-item">🎟️ Promo Coupons (<?= count($coupons) ?>)</a></li>
      <li><a href="#tenants" class="nav-item">🏍️ Club Customers (<?= $totalClubs ?>)</a></li>
      <li><a href="#invoices" class="nav-item">💳 Payments &amp; Invoices</a></li>
      <li><a href="#gateways" class="nav-item">🅿️ Gateways &amp; Wallets</a></li>
      <li><a href="#smtp-email" class="nav-item">✉️ SMTP &amp; Dunning Cron</a></li>
      <li><a href="#settings" class="nav-item">⚙️ Platform &amp; Security</a></li>
      <li><a href="#demo-sandbox" class="nav-item">🧪 Live Demo (/demo)</a></li>
      <li><a href="health.php" class="nav-item">🩺 Multi-Club System Health</a></li>
      <li><a href="../index.php" class="nav-item" target="_blank">🌐 View Public Portal</a></li>
    </ul>

    <div class="sidebar-footer">
      <div>Engine: High-Availability Vault</div>
      <div style="color:var(--success); margin-top:4px;">● Multi-Club Active</div>
    </div>
  </aside>

  <!-- Main Content Area -->
  <main class="admin-main">
    <header class="admin-topbar">
      <div style="display:flex; align-items:center; gap:10px;">
        <button type="button" class="admin-mobile-toggle" id="adminMobileToggle" aria-label="Toggle Menu">☰</button>
        <div class="topbar-title">Superadmin Master Control Center</div>
      </div>
      <div class="admin-topbar-actions">
        <button class="btn-admin" id="btnRunDunning" style="background:rgba(245,158,11,0.15); border-color:#f59e0b; color:#fbbf24; font-weight:700; display:inline-flex; align-items:center; gap:6px; white-space:nowrap;">
          <span>⚡</span> Run Dunning Check
        </button>
        <span style="font-size:0.82rem; color:var(--text-muted);">
          <strong style="color:var(--accent-amber);"><?= htmlspecialchars($_SESSION['saas_admin_email'] ?? 'Platform Owner') ?></strong>
        </span>
        <a href="login.php?logout=1" class="btn-admin" style="font-size:0.75rem; padding:5px 10px; white-space:nowrap; text-decoration:none;">Sign Out</a>
      </div>
    </header>

    <div class="admin-container" id="overview">
      
      <!-- Live Metrics KPI Grid -->
      <div class="kpi-grid" style="grid-template-columns:repeat(auto-fit, minmax(210px, 1fr));">
        <div class="kpi-card">
          <div class="kpi-label">Active Club Customers</div>
          <div class="kpi-val" style="color:var(--accent-amber);"><?= $activeClubs ?> <span style="font-size:1rem; color:var(--text-dim);">/ <?= $totalClubs ?></span></div>
        </div>

        <div class="kpi-card">
          <div class="kpi-label">Monthly Recurring (MRR)</div>
          <div class="kpi-val" style="color:var(--success);">€<?= number_format($totalMRR, 2) ?></div>
        </div>

        <div class="kpi-card">
          <div class="kpi-label">Projected Annual (ARR)</div>
          <div class="kpi-val" style="color:#38bdf8;">€<?= number_format($projectedARR, 0) ?></div>
        </div>

        <div class="kpi-card">
          <div class="kpi-label">Collected Payments</div>
          <div class="kpi-val" style="color:#a7f3d0;">€<?= number_format($totalCollectedEur, 2) ?></div>
        </div>

        <div class="kpi-card">
          <div class="kpi-label">Grace / Suspended</div>
          <div class="kpi-val" style="color:<?= ($graceClubs + $suspendedClubs) > 0 ? 'var(--warning)' : 'var(--text-muted)' ?>;"><?= $graceClubs ?> / <?= $suspendedClubs ?></div>
        </div>

        <div class="kpi-card">
          <div class="kpi-label">Licensed Rider Seats</div>
          <div class="kpi-val" id="kpiGraceDaysDisplay" style="color:#fff;"><?= number_format($totalMemberCapacity) ?></div>
        </div>
      </div>

      <!-- Stats Breakdown Strip -->
      <section class="data-card" style="margin-bottom:28px; padding:18px 22px;">
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:20px;">
          <div>
            <div style="font-size:0.78rem; text-transform:uppercase; color:var(--accent-amber); font-weight:700; margin-bottom:10px;">Clubs by Package</div>
            <div style="display:flex; flex-wrap:wrap; gap:8px;">
              <?php foreach ($planCounts as $pSlug => $cnt): ?>
                <span class="badge" style="background:rgba(255,255,255,0.06); color:#f8fafc; padding:6px 11px;">
                  <?= htmlspecialchars($packagesBySlug[$pSlug]['name_en'] ?? ucfirst($pSlug)) ?>: <strong><?= (int)$cnt ?></strong>
                </span>
              <?php endforeach; ?>
            </div>
          </div>
          <div>
            <div style="font-size:0.78rem; text-transform:uppercase; color:#38bdf8; font-weight:700; margin-bottom:10px;">Paid Revenue by Gateway</div>
            <div style="display:flex; flex-wrap:wrap; gap:8px;">
              <?php if (empty($gatewayStats)): ?>
                <span style="font-size:0.82rem; color:var(--text-dim);">No gateway transactions recorded yet.</span>
              <?php else: ?>
                <?php foreach ($gatewayStats as $gs): ?>
                  <span class="badge" style="background:rgba(56,189,248,0.1); border:1px solid rgba(56,189,248,0.25); color:#e2e8f0; padding:6px 11px; text-transform:uppercase;">
                    <?= htmlspecialchars($gs['payment_gateway']) ?>: <strong>€<?= number_format($gs['paid_cents'] / 100, 2) ?></strong> (<?= (int)$gs['cnt'] ?>)
                  </span>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </section>

      <!-- Master Platform, Grace Period & Security Card -->
      <section class="data-card" id="settings" style="margin-bottom:28px;">
        <div class="data-header">
          <div>
            <div class="data-title">⚙️ Platform Domain, Grace Period &amp; Superadmin Security</div>
            <div style="font-size:0.8rem; color:var(--text-dim);">Configure live folder domain (e.g. <code>theeasyride.eu</code>), non-payment grace days, and Backoffice credentials.</div>
          </div>
          <button type="button" class="btn-admin btn-admin-primary" id="btnSavePlatformSettings">💾 Save Platform Settings</button>
        </div>
        <div style="padding:22px; display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:16px;">
          <div>
            <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Platform Root Domain</label>
            <input type="text" id="platformRootDomain" value="<?= htmlspecialchars($appRootDomain) ?>" placeholder="theeasyride.eu" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm); font-family:monospace;">
          </div>
          <div>
            <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Default Grace Period (Days)</label>
            <input type="number" id="graceDaysInput" min="1" max="90" value="<?= $defaultGraceDays ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm);">
          </div>
          <div>
            <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Superadmin Login Email</label>
            <input type="email" id="platformAdminEmail" value="<?= htmlspecialchars($adminEmailSetting) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm);">
          </div>
          <div>
            <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">New Admin Password (Optional)</label>
            <input type="password" id="platformAdminPass" placeholder="Leave blank to keep current" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm);">
          </div>
        </div>
      </section>

      <!-- Live Demo Sandbox (/demo with demo_ table prefix & 24h auto-reset) -->
      <section class="data-card" id="demo-sandbox" style="margin-bottom:28px;">
        <div class="data-header">
          <div>
            <div class="data-title">🧪 Live Demo Sandbox (<code>/demo</code> &bull; Table Prefix: <code>demo_</code>)</div>
            <div style="font-size:0.8rem; color:var(--text-dim);">
              Runs inside <code><?= htmlspecialchars(SAAS_DB_NAME) ?></code> using <code>demo_*</code> prefixed tables &bull;
              Next Auto-Reset in <strong style="color:var(--accent-amber); font-family:monospace;" data-demo-reset-ts="<?= (int)$demoCfg['next_reset_ts'] ?>">--:--:--</strong>
            </div>
          </div>
          <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <a href="<?= htmlspecialchars($demoCfg['login_href']) ?>" target="_blank" class="btn-admin" style="text-decoration:none;">🔗 Open /demo</a>
            <button type="button" class="btn-admin" id="btnResetDemoNow" style="border-color:#f59e0b; color:#fbbf24;">🔄 Reset Demo DB Now</button>
            <button type="button" class="btn-admin btn-admin-primary" id="btnSaveDemoSettings">💾 Save &amp; Refresh Demo</button>
          </div>
        </div>
        <div style="padding:22px; display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:16px;">
          <div>
            <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Demo Status</label>
            <label style="display:flex; align-items:center; gap:8px; padding:10px 12px; background:var(--bg-input); border:1px solid var(--border-color); border-radius:var(--radius-sm); cursor:pointer;">
              <input type="checkbox" id="demoEnabledChk" <?= $demoCfg['enabled'] ? 'checked' : '' ?>>
              <span style="font-size:0.86rem; color:#fff;">Enable Public <code>/demo</code></span>
            </label>
          </div>
          <div>
            <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Auto-Reset Interval (Hours)</label>
            <input type="number" id="demoResetHours" min="1" max="168" value="<?= (int)$demoCfg['reset_hours'] ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm);">
          </div>
          <div>
            <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Demo Admin Email</label>
            <input type="email" id="demoAdminEmail" value="<?= htmlspecialchars($demoCfg['admin_email']) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm);">
          </div>
          <div>
            <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Demo Admin Password</label>
            <input type="text" id="demoAdminPassword" value="<?= htmlspecialchars($demoCfg['admin_password']) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm); font-family:monospace;">
          </div>
          <div>
            <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Demo Rider Email</label>
            <input type="email" id="demoUserEmail" value="<?= htmlspecialchars($demoCfg['user_email']) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm);">
          </div>
          <div>
            <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Demo Rider Password</label>
            <input type="text" id="demoUserPassword" value="<?= htmlspecialchars($demoCfg['user_password']) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm); font-family:monospace;">
          </div>
        </div>
        <div id="demoFeedback" style="display:none; margin:0 22px 18px; padding:10px 14px; border-radius:8px; font-size:0.84rem; font-weight:600;"></div>
      </section>

      <!-- Packages & Add-On Plugins Manager -->
      <section class="data-card" id="packages-mgr" style="margin-bottom:28px;">
        <div class="data-header">
          <div>
            <div class="data-title">📦 Member Packages &amp; Plugin Add-Ons Catalog</div>
            <div style="font-size:0.8rem; color:var(--text-dim);">Live catalog rendered on the public Portal, Checkout Modal, and Club Billing.</div>
          </div>
          <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <button type="button" class="btn-admin btn-admin-primary" onclick="openPackageModal()">+ New Member Package</button>
            <button type="button" class="btn-admin" onclick="openGpsTierModal()">+ New Live GPS Tier</button>
            <button type="button" class="btn-admin" onclick="openAddonModal()">+ New Plugin Add-On</button>
          </div>
        </div>

        <div class="table-wrap">
          <table class="custom-table">
            <thead>
              <tr>
                <th>Order</th>
                <th>Slug</th>
                <th>Package Name (EN / EL)</th>
                <th>Max Members</th>
                <th>Monthly / Annual</th>
                <th>Included Modules</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($packages as $pkg): ?>
                <tr>
                  <td><?= (int)$pkg['sort_order'] ?></td>
                  <td><code><?= htmlspecialchars($pkg['slug']) ?></code></td>
                  <td>
                    <strong><?= htmlspecialchars($pkg['name_en']) ?></strong>
                    <?php if ($pkg['is_popular']): ?><span class="badge badge-active" style="margin-left:4px;">Popular</span><?php endif; ?><br>
                    <span style="font-size:0.75rem; color:var(--text-dim);"><?= htmlspecialchars($pkg['name_el']) ?></span>
                  </td>
                  <td><strong><?= $pkg['max_members'] >= 9999 ? 'Unlimited' : (int)$pkg['max_members'] ?></strong></td>
                  <td>
                    <strong style="color:var(--accent-amber);">€<?= number_format($pkg['monthly_eur'], 2) ?></strong>/mo<br>
                    <span style="font-size:0.75rem; color:var(--text-dim);">€<?= number_format($pkg['annual_eur'], 2) ?>/yr</span>
                  </td>
                  <td style="font-size:0.76rem;"><code><?= htmlspecialchars(implode(', ', $pkg['included_modules'])) ?></code></td>
                  <td><span class="badge <?= $pkg['is_active'] ? 'badge-active' : 'badge-suspended' ?>"><?= $pkg['is_active'] ? 'Active' : 'Hidden' ?></span></td>
                  <td>
                    <div style="display:flex; gap:6px;">
                      <button type="button" class="btn-admin" style="padding:4px 8px;" onclick='openPackageModal(<?= json_encode($pkg, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>✏️ Edit</button>
                      <button type="button" class="btn-admin" style="padding:4px 8px; color:#f87171;" onclick="deletePackage(<?= (int)$pkg['id'] ?>, '<?= htmlspecialchars(addslashes($pkg['name_en'])) ?>')">🗑️</button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div style="padding:16px 24px 8px; font-size:0.85rem; font-weight:700; color:#38bdf8; border-top:1px solid var(--border-color); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
          <span>📡 Live GPS Radar Tiers (Separate Convoy / Operations Slots: 5 / 10 / 15 / 20 / 30)</span>
          <span style="font-size:0.75rem; font-weight:400; color:var(--text-dim);">Shared across active same-day rides per club</span>
        </div>
        <div class="table-wrap">
          <table class="custom-table">
            <thead>
              <tr>
                <th>Order</th>
                <th>Slug</th>
                <th>GPS Tier Name (EN / EL)</th>
                <th>Max Live GPS Riders</th>
                <th>Monthly / Annual</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($gpsTiers as $gt): ?>
                <tr>
                  <td><?= (int)$gt['sort_order'] ?></td>
                  <td><code><?= htmlspecialchars($gt['slug']) ?></code></td>
                  <td>
                    <strong><?= htmlspecialchars($gt['name_en']) ?></strong><br>
                    <span style="font-size:0.75rem; color:var(--text-dim);"><?= htmlspecialchars($gt['name_el']) ?></span>
                  </td>
                  <td><strong style="color:#38bdf8;"><?= (int)$gt['max_radar_riders'] ?> GPS slots</strong></td>
                  <td>
                    <strong style="color:var(--accent-amber);">+€<?= number_format($gt['monthly_eur'], 2) ?></strong>/mo<br>
                    <span style="font-size:0.75rem; color:var(--text-dim);">+€<?= number_format($gt['annual_eur'], 2) ?>/yr</span>
                  </td>
                  <td><span class="badge <?= $gt['is_active'] ? 'badge-active' : 'badge-suspended' ?>"><?= $gt['is_active'] ? 'Active' : 'Hidden' ?></span></td>
                  <td>
                    <div style="display:flex; gap:6px;">
                      <button type="button" class="btn-admin" style="padding:4px 8px;" onclick='openGpsTierModal(<?= json_encode($gt, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>✏️ Edit</button>
                      <button type="button" class="btn-admin" style="padding:4px 8px; color:#f87171;" onclick="deleteGpsTier(<?= (int)$gt['id'] ?>, '<?= htmlspecialchars(addslashes($gt['name_en'])) ?>')">🗑️</button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div style="padding:16px 24px; border-top:1px solid var(--border-color); background:rgba(15, 23, 42, 0.45);">
          <div style="font-size:0.85rem; font-weight:700; color:var(--accent-amber); margin-bottom:10px;">
            🎚️ Member Capacity Scale Slider (500 → 3,000 Active Members)
          </div>
          <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:10px; align-items:end;">
            <div>
              <label style="font-size:0.72rem; color:#94a3b8; display:block; margin-bottom:4px;">Base Tier Slug</label>
              <select id="scaleBaseSlug" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:7px; border-radius:6px; font-size:0.82rem;">
                <?php foreach ($packages as $pkg): ?>
                  <option value="<?= htmlspecialchars($pkg['slug']) ?>" <?= $pkg['slug'] === $memberScale['base_slug'] ? 'selected' : '' ?>><?= htmlspecialchars($pkg['name_en']) ?> (<?= (int)$pkg['max_members'] ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label style="font-size:0.72rem; color:#94a3b8; display:block; margin-bottom:4px;">Scale Starts At</label>
              <input id="scaleMinMembers" type="number" min="100" value="<?= (int)$memberScale['min_members'] ?>" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:7px; border-radius:6px; font-size:0.82rem;">
            </div>
            <div>
              <label style="font-size:0.72rem; color:#94a3b8; display:block; margin-bottom:4px;">Max Slider Members</label>
              <input id="scaleMaxMembers" type="number" min="500" max="10000" value="<?= (int)$memberScale['max_members'] ?>" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:7px; border-radius:6px; font-size:0.82rem;">
            </div>
            <div>
              <label style="font-size:0.72rem; color:#94a3b8; display:block; margin-bottom:4px;">Step (Members)</label>
              <input id="scaleStepMembers" type="number" min="50" value="<?= (int)$memberScale['step_members'] ?>" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:7px; border-radius:6px; font-size:0.82rem;">
            </div>
            <div>
              <label style="font-size:0.72rem; color:#94a3b8; display:block; margin-bottom:4px;">+EUR / Month per Step</label>
              <input id="scaleStepEur" type="number" step="0.5" min="0" value="<?= htmlspecialchars((string)$memberScale['step_monthly_eur']) ?>" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:7px; border-radius:6px; font-size:0.82rem;">
            </div>
            <div style="display:flex; gap:10px; align-items:center;">
              <label style="font-size:0.78rem; color:#cbd5e1; white-space:nowrap;"><input type="checkbox" id="scaleEnabled" <?= $memberScale['enabled'] ? 'checked' : '' ?>> Enabled</label>
              <button type="button" class="btn-admin btn-admin-primary" onclick="saveMemberScaleForm()">💾 Save Scale</button>
            </div>
          </div>
        </div>

        <div style="padding:16px 24px 8px; font-size:0.85rem; font-weight:700; color:var(--accent-amber); border-top:1px solid var(--border-color);">
          🧩 Plugin Add-Ons (Optional Paid Modules)
        </div>
        <div class="table-wrap">
          <table class="custom-table">
            <thead>
              <tr>
                <th>Order</th>
                <th>Module Key</th>
                <th>Plugin Name (EN / EL)</th>
                <th>Monthly Price</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($addons as $ad): ?>
                <tr>
                  <td><?= (int)$ad['sort_order'] ?></td>
                  <td><code><?= htmlspecialchars($ad['module_key']) ?></code></td>
                  <td>
                    <strong><?= htmlspecialchars($ad['icon'] . ' ' . $ad['name_en']) ?></strong><br>
                    <span style="font-size:0.75rem; color:var(--text-dim);"><?= htmlspecialchars($ad['name_el']) ?></span>
                  </td>
                  <td><strong style="color:var(--success);">+€<?= number_format($ad['monthly_eur'], 2) ?></strong>/mo</td>
                  <td><span class="badge <?= $ad['is_active'] ? 'badge-active' : 'badge-suspended' ?>"><?= $ad['is_active'] ? 'Active' : 'Hidden' ?></span></td>
                  <td>
                    <div style="display:flex; gap:6px;">
                      <button type="button" class="btn-admin" style="padding:4px 8px;" onclick='openAddonModal(<?= json_encode($ad, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>✏️ Edit</button>
                      <button type="button" class="btn-admin" style="padding:4px 8px; color:#f87171;" onclick="deleteAddon(<?= (int)$ad['id'] ?>, '<?= htmlspecialchars(addslashes($ad['name_en'])) ?>')">🗑️</button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Promo Coupons & Vouchers Manager -->
      <section class="data-card" id="coupons-mgr" style="margin-bottom:32px;">
        <div class="data-header" style="flex-wrap:wrap; gap:10px;">
          <div>
            <div class="data-title">🎟️ Promo Coupons &amp; Vouchers (<?= count($coupons) ?>)</div>
            <div style="font-size:0.8rem; color:var(--text-dim);">Create percentage discounts, fixed €100 credit vouchers, or free add-on / GPS module promo codes.</div>
          </div>
          <button type="button" class="btn-admin btn-admin-primary" onclick="openCouponModal()">+ New Coupon</button>
        </div>

        <div class="table-wrap">
          <table class="custom-table">
            <thead>
              <tr>
                <th>Code</th>
                <th>Type</th>
                <th>Benefit / Value</th>
                <th>Cycle Scope</th>
                <th>Uses</th>
                <th>Expires</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($coupons)): ?>
                <tr><td colspan="8" style="text-align:center; color:var(--text-dim); padding:20px;">No coupons created yet. Click <strong>+ New Coupon</strong> to create a % discount, fixed € credit, or free module code.</td></tr>
              <?php else: ?>
                <?php foreach ($coupons as $cp):
                  $isExpired = !empty($cp['expires_at']) && strtotime((string)$cp['expires_at']) < time();
                  $typeLabel = $cp['discount_type'] === 'percent' ? 'PERCENTAGE' : ($cp['discount_type'] === 'fixed' ? 'FIXED CREDIT' : 'FREE MODULE');
                  $valLabel = $cp['discount_type'] === 'percent'
                    ? ((int)$cp['discount_percent'] . '% OFF')
                    : ($cp['discount_type'] === 'fixed'
                        ? ('€' . number_format((float)$cp['discount_eur'], 2) . ' Credit')
                        : ('Free: ' . htmlspecialchars((string)$cp['free_module'])));
                  $usesLabel = (int)$cp['used_count'] . ' / ' . ((int)$cp['max_uses'] > 0 ? (int)$cp['max_uses'] : '∞');
                ?>
                  <tr>
                    <td>
                      <code style="color:var(--accent-amber); font-weight:800; font-size:0.9rem;"><?= htmlspecialchars($cp['code']) ?></code>
                      <?php if (!empty($cp['description'])): ?>
                        <br><span style="font-size:0.75rem; color:var(--text-dim);"><?= htmlspecialchars($cp['description']) ?></span>
                      <?php endif; ?>
                    </td>
                    <td><span class="badge" style="background:rgba(56,189,248,0.14); color:#38bdf8;"><?= $typeLabel ?></span></td>
                    <td><strong style="color:var(--success);"><?= $valLabel ?></strong></td>
                    <td style="text-transform:uppercase; font-size:0.78rem; color:var(--text-muted);"><?= htmlspecialchars($cp['applies_to_cycle']) ?></td>
                    <td><code><?= $usesLabel ?></code></td>
                    <td style="font-size:0.8rem; color:var(--text-dim);"><?= !empty($cp['expires_at']) ? htmlspecialchars(substr((string)$cp['expires_at'], 0, 10)) : 'Never' ?></td>
                    <td>
                      <?php if ($isExpired): ?>
                        <span class="badge badge-suspended">Expired</span>
                      <?php else: ?>
                        <span class="badge <?= $cp['is_active'] ? 'badge-active' : 'badge-suspended' ?>"><?= $cp['is_active'] ? 'Active' : 'Paused' ?></span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <div style="display:flex; gap:6px;">
                        <button type="button" class="btn-admin" style="padding:4px 8px;" onclick='openCouponModal(<?= json_encode($cp, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>✏️</button>
                        <button type="button" class="btn-admin" style="padding:4px 8px;" onclick="toggleCoupon(<?= (int)$cp['id'] ?>)" title="Toggle Active">⏯️</button>
                        <button type="button" class="btn-admin" style="padding:4px 8px; color:#f87171;" onclick="deleteCoupon(<?= (int)$cp['id'] ?>, '<?= htmlspecialchars(addslashes($cp['code'])) ?>')">🗑️</button>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Master Payment Gateway Configuration: PayPal -->
      <section class="data-card" id="gateways" style="margin-bottom:32px;">
        <div class="data-header" style="background:linear-gradient(90deg, rgba(0, 48, 135, 0.28) 0%, rgba(0, 121, 193, 0.18) 50%, rgba(20, 24, 33, 0.95) 100%);">
          <div style="display:flex; align-items:center; gap:14px;">
            <div style="width:42px; height:42px; border-radius:10px; background:linear-gradient(135deg, #003087 0%, #0079c1 100%); display:flex; align-items:center; justify-content:center; font-size:1.4rem; box-shadow:0 4px 12px rgba(0,121,193,0.35);">
              🅿️
            </div>
            <div>
              <div class="data-title" style="color:#f8fafc; display:flex; align-items:center; gap:10px;">
                PayPal Gateway Settings
                <span id="badgePayPalStatus" class="status-badge <?= $paypalEnabled ? 'badge-active' : 'badge-suspended' ?>" style="font-size:0.72rem; padding:3px 10px;">
                  <?= $paypalEnabled ? 'LIVE &amp; ACTIVE' : 'DISABLED' ?>
                </span>
                <span id="badgePayPalMode" class="status-badge" style="font-size:0.72rem; padding:3px 10px; background:rgba(0,121,193,0.22); color:#38bdf8; border:1px solid rgba(56,189,248,0.45);">
                  <?= strtoupper($paypalMode) ?>
                </span>
              </div>
              <div style="font-size:0.82rem; color:var(--text-dim); margin-top:2px;">
                Manage global PayPal express subscriptions, REST client API credentials, automated webhook listener, and currency.
              </div>
            </div>
          </div>
          <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <button type="button" class="btn-admin" id="btnTestPayPal" style="border-color:#0079c1; color:#38bdf8; font-weight:600;">
              ⚡ Test OAuth Credentials
            </button>
            <button type="button" class="btn-admin btn-admin-primary" id="btnSavePayPalSettings" style="background:#0079c1; border-color:#00457c; color:#fff; font-weight:700;">
              💾 Save PayPal Settings
            </button>
          </div>
        </div>

        <div style="padding:26px;">
          <form id="paypalSettingsForm" onsubmit="return false;">
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:22px; margin-bottom:22px;">
              
              <!-- Enable / Disable Toggle -->
              <div>
                <label style="display:block; font-size:0.84rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
                  Checkout Availability
                </label>
                <div style="display:flex; align-items:center; gap:12px; background:rgba(0,0,0,0.3); border:1px solid var(--border-color); padding:10px 14px; border-radius:var(--radius-sm); min-height:45px;">
                  <label style="position:relative; display:inline-block; width:44px; height:24px; margin:0; cursor:pointer;">
                    <input type="checkbox" id="ppEnabled" <?= $paypalEnabled ? 'checked' : '' ?> style="opacity:0; width:0; height:0;">
                    <span id="ppSliderEl" style="position:absolute; inset:0; background:<?= $paypalEnabled ? '#0079c1' : '#262c38' ?>; transition:.3s; border-radius:24px;">
                      <span style="position:absolute; content:''; height:18px; width:18px; left:3px; bottom:3px; background-color:#fff; transition:.3s; border-radius:50%; transform:<?= $paypalEnabled ? 'translateX(20px)' : 'translateX(0)' ?>;" id="ppSliderThumb"></span>
                    </span>
                  </label>
                  <span id="ppEnabledLabel" style="font-size:0.86rem; font-weight:600; color:<?= $paypalEnabled ? 'var(--success)' : 'var(--text-dim)' ?>;">
                    <?= $paypalEnabled ? 'Accepting PayPal in Club Checkout' : 'Disabled (Hidden in Checkout)' ?>
                  </span>
                </div>
              </div>

              <!-- Environment Mode -->
              <div>
                <label style="display:block; font-size:0.84rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
                  PayPal Processing Environment
                </label>
                <select id="ppMode" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 14px; border-radius:var(--radius-sm); font-size:0.9rem; min-height:45px;">
                  <option value="sandbox" <?= $paypalMode === 'sandbox' ? 'selected' : '' ?>>🧪 Sandbox (Mock &amp; Developer Testing)</option>
                  <option value="live" <?= $paypalMode === 'live' ? 'selected' : '' ?>>🚀 Live (Real Money &amp; Production Transactions)</option>
                </select>
              </div>

              <!-- Default Currency -->
              <div>
                <label style="display:block; font-size:0.84rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
                  Default Transaction Currency
                </label>
                <select id="ppCurrency" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 14px; border-radius:var(--radius-sm); font-size:0.9rem; min-height:45px;">
                  <option value="EUR" <?= $paypalCurrency === 'EUR' ? 'selected' : '' ?>>EUR (€) — Eurozone &amp; European MCs</option>
                  <option value="USD" <?= $paypalCurrency === 'USD' ? 'selected' : '' ?>>USD ($) — United States Dollar</option>
                  <option value="GBP" <?= $paypalCurrency === 'GBP' ? 'selected' : '' ?>>GBP (£) — British Pound</option>
                </select>
              </div>

            </div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(320px, 1fr)); gap:22px; margin-bottom:22px;">
              <!-- Client ID -->
              <div>
                <label style="display:block; font-size:0.84rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
                  PayPal REST App Client ID
                </label>
                <input type="text" id="ppClientId" value="<?= htmlspecialchars($paypalClientId) ?>" placeholder="e.g. sb_client_id_Afj384..." style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 14px; border-radius:var(--radius-sm); font-family:monospace; font-size:0.86rem; min-height:45px;">
                <div style="font-size:0.75rem; color:var(--text-dim); margin-top:4px;">Obtained from developer.paypal.com &gt; Apps &amp; Credentials</div>
              </div>

              <!-- Client Secret -->
              <div>
                <label style="display:block; font-size:0.84rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
                  PayPal REST App Secret Key
                </label>
                <div style="position:relative; display:flex; align-items:center;">
                  <input type="password" id="ppClientSecret" value="<?= htmlspecialchars($paypalClientSecret) ?>" placeholder="e.g. sb_secret_key_..." style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 42px 10px 14px; border-radius:var(--radius-sm); font-family:monospace; font-size:0.86rem; min-height:45px;">
                  <button type="button" onclick="toggleSecretVisibility('ppClientSecret', this)" style="position:absolute; right:12px; background:none; border:none; color:var(--text-dim); cursor:pointer; font-size:1.1rem;" title="Show/Hide">👁️</button>
                </div>
                <div style="font-size:0.75rem; color:var(--text-dim); margin-top:4px;">Securely encrypted in master MySQL database</div>
              </div>

              <!-- Webhook ID -->
              <div>
                <label style="display:block; font-size:0.84rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
                  PayPal Webhook ID
                </label>
                <input type="text" id="ppWebhookId" value="<?= htmlspecialchars($paypalWebhookId) ?>" placeholder="e.g. 7WH890123AB45678" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 14px; border-radius:var(--radius-sm); font-family:monospace; font-size:0.86rem; min-height:45px;">
                <div style="font-size:0.75rem; color:var(--text-dim); margin-top:4px;">Webhook endpoint ID for signature verification</div>
              </div>
            </div>

            <!-- Webhook Listener Endpoint Box -->
            <div style="background:#090b0e; border:1px solid rgba(0, 121, 193, 0.35); border-radius:var(--radius-sm); padding:16px 20px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:14px;">
              <div>
                <div style="font-size:0.82rem; font-weight:700; color:#38bdf8; display:flex; align-items:center; gap:6px;">
                  <span>🌐</span> PayPal Instant Webhook Listener URL:
                </div>
                <code id="ppWebhookUrlDisplay" style="color:var(--text-main); font-size:0.85rem; font-family:monospace; word-break:break-all;">
                  <?= htmlspecialchars((saas_is_https_request() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? SAAS_ROOT_DOMAIN) . saas_base_path() . '/saas/webhook_paypal.php') ?>
                </code>
              </div>
              <button type="button" class="btn-admin" onclick="copyWebhookUrl()" style="font-size:0.8rem; padding:8px 14px; background:rgba(0,121,193,0.15); border-color:#0079c1; color:#38bdf8;">
                📋 Copy Webhook URL
              </button>
            </div>

            <div id="ppAlertFeedback" style="display:none; margin-top:16px; padding:12px 16px; border-radius:var(--radius-sm); font-size:0.88rem; font-weight:600;"></div>
          </form>
        </div>
      </section>

      <!-- Master Digital Wallets Configuration: Apple Pay & Google Pay -->
      <section class="data-card" id="wallets" style="margin-bottom:32px;">
        <div class="data-header" style="background:linear-gradient(90deg, rgba(255, 255, 255, 0.08) 0%, rgba(66, 133, 244, 0.15) 50%, rgba(20, 24, 33, 0.95) 100%);">
          <div style="display:flex; align-items:center; gap:14px;">
            <div style="width:42px; height:42px; border-radius:10px; background:linear-gradient(135deg, #1f2937 0%, #111827 100%); display:flex; align-items:center; justify-content:center; font-size:1.3rem; border:1px solid rgba(255,255,255,0.15); box-shadow:0 4px 12px rgba(0,0,0,0.5);">
              🍎
            </div>
            <div>
              <div class="data-title" style="color:#f8fafc; display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                Apple Pay &amp; Google Pay Digital Wallets
                <span id="badgeAppleStatus" class="status-badge <?= $applePayEnabled ? 'badge-active' : 'badge-suspended' ?>" style="font-size:0.72rem; padding:3px 10px;">
                  APPLE PAY: <?= $applePayEnabled ? 'ACTIVE' : 'OFF' ?>
                </span>
                <span id="badgeGoogleStatus" class="status-badge <?= $gpayEnabled ? 'badge-active' : 'badge-suspended' ?>" style="font-size:0.72rem; padding:3px 10px; background:rgba(66,133,244,0.22); color:#60a5fa; border:1px solid rgba(96,165,250,0.45);">
                  GOOGLE PAY: <?= $gpayEnabled ? 'ACTIVE (' . $gpayEnv . ')' : 'OFF' ?>
                </span>
              </div>
              <div style="font-size:0.82rem; color:var(--text-dim); margin-top:2px;">
                Enable 1-touch FaceID, TouchID, and Google Wallet payments for instant club member provisioning.
              </div>
            </div>
          </div>
          <button type="button" class="btn-admin btn-admin-primary" id="btnSaveWalletSettings" style="background:#2563eb; border-color:#1d4ed8; color:#fff; font-weight:700;">
            💾 Save Wallet Settings
          </button>
        </div>

        <div style="padding:26px;">
          <form id="walletSettingsForm" onsubmit="return false;">
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(340px, 1fr)); gap:24px;">

              <!-- Apple Pay Column Card -->
              <div style="background:#0c0f16; border:1px solid rgba(255, 255, 255, 0.08); border-radius:var(--radius-md); padding:20px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; border-bottom:1px solid rgba(255,255,255,0.06); padding-bottom:12px;">
                  <div style="display:flex; align-items:center; gap:8px;">
                    <span style="font-size:1.3rem;">🍎</span>
                    <strong style="color:#fff; font-size:1rem;">Apple Pay (iOS &amp; Safari)</strong>
                  </div>
                  <label style="position:relative; display:inline-block; width:44px; height:24px; margin:0; cursor:pointer;">
                    <input type="checkbox" id="appleEnabled" <?= $applePayEnabled ? 'checked' : '' ?> style="opacity:0; width:0; height:0;">
                    <span id="appleSliderEl" style="position:absolute; inset:0; background:<?= $applePayEnabled ? '#10b981' : '#262c38' ?>; transition:.3s; border-radius:24px;">
                      <span style="position:absolute; content:''; height:18px; width:18px; left:3px; bottom:3px; background-color:#fff; transition:.3s; border-radius:50%; transform:<?= $applePayEnabled ? 'translateX(20px)' : 'translateX(0)' ?>;" id="appleSliderThumb"></span>
                    </span>
                  </label>
                </div>

                <div style="margin-bottom:14px;">
                  <label style="display:block; font-size:0.82rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
                    Apple Merchant Identifier
                  </label>
                  <input type="text" id="appleMerchantId" value="<?= htmlspecialchars($applePayMerchantId) ?>" placeholder="e.g. merchant.club.easyrider.saas" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:9px 12px; border-radius:var(--radius-sm); font-family:monospace; font-size:0.85rem;">
                  <div style="font-size:0.75rem; color:var(--text-dim); margin-top:4px;">Registered at developer.apple.com &gt; Identifiers &gt; Merchant IDs</div>
                </div>

                <div style="margin-bottom:14px;">
                  <label style="display:block; font-size:0.82rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
                    Apple Wallet Display Name
                  </label>
                  <input type="text" id="appleDisplayName" value="<?= htmlspecialchars($applePayDisplayName) ?>" placeholder="EasyRide Motorcycle Clubs" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:9px 12px; border-radius:var(--radius-sm); font-size:0.85rem;">
                  <div style="font-size:0.75rem; color:var(--text-dim); margin-top:4px;">Appears on member FaceID / TouchID payment sheet</div>
                </div>

                <div style="background:rgba(255,255,255,0.03); border:1px solid rgba(255,255,255,0.06); border-radius:var(--radius-sm); padding:10px 14px; font-size:0.78rem; color:var(--text-dim);">
                  🍏 <strong>Domain Association:</strong> Ready for HTTPS production domain verification.
                </div>
              </div>

              <!-- Google Pay Column Card -->
              <div style="background:#0c0f16; border:1px solid rgba(66, 133, 244, 0.25); border-radius:var(--radius-md); padding:20px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; border-bottom:1px solid rgba(255,255,255,0.06); padding-bottom:12px;">
                  <div style="display:flex; align-items:center; gap:8px;">
                    <span style="font-size:1.3rem;">🌐</span>
                    <strong style="color:#fff; font-size:1rem;">Google Pay (Android &amp; Chrome)</strong>
                  </div>
                  <label style="position:relative; display:inline-block; width:44px; height:24px; margin:0; cursor:pointer;">
                    <input type="checkbox" id="gpayEnabled" <?= $gpayEnabled ? 'checked' : '' ?> style="opacity:0; width:0; height:0;">
                    <span id="gpaySliderEl" style="position:absolute; inset:0; background:<?= $gpayEnabled ? '#3b82f6' : '#262c38' ?>; transition:.3s; border-radius:24px;">
                      <span style="position:absolute; content:''; height:18px; width:18px; left:3px; bottom:3px; background-color:#fff; transition:.3s; border-radius:50%; transform:<?= $gpayEnabled ? 'translateX(20px)' : 'translateX(0)' ?>;" id="gpaySliderThumb"></span>
                    </span>
                  </label>
                </div>

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px;">
                  <div>
                    <label style="display:block; font-size:0.82rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
                      Environment
                    </label>
                    <select id="gpayEnvironment" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:9px 12px; border-radius:var(--radius-sm); font-size:0.85rem;">
                      <option value="TEST" <?= $gpayEnv === 'TEST' ? 'selected' : '' ?>>TEST (Sandbox)</option>
                      <option value="PRODUCTION" <?= $gpayEnv === 'PRODUCTION' ? 'selected' : '' ?>>PRODUCTION (Live)</option>
                    </select>
                  </div>
                  <div>
                    <label style="display:block; font-size:0.82rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
                      Merchant Name
                    </label>
                    <input type="text" id="gpayMerchantName" value="<?= htmlspecialchars($gpayMerchantName) ?>" placeholder="EasyRide Clubs" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:9px 12px; border-radius:var(--radius-sm); font-size:0.85rem;">
                  </div>
                </div>

                <div style="margin-bottom:14px;">
                  <label style="display:block; font-size:0.82rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
                    Google Pay Merchant ID
                  </label>
                  <input type="text" id="gpayMerchantId" value="<?= htmlspecialchars($gpayMerchantId) ?>" placeholder="e.g. BCR2DN4TXEXAMPLE" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:9px 12px; border-radius:var(--radius-sm); font-family:monospace; font-size:0.85rem;">
                  <div style="font-size:0.75rem; color:var(--text-dim); margin-top:4px;">Obtained from pay.google.com/business/console</div>
                </div>

                <div style="background:rgba(66,133,244,0.06); border:1px solid rgba(66,133,244,0.18); border-radius:var(--radius-sm); padding:10px 14px; font-size:0.78rem; color:#93c5fd;">
                  ⚡ <strong>Google Pay API:</strong> Supports Visa, Mastercard, AMEX &amp; Discover tokenized cryptograms.
                </div>
              </div>

            </div>

            <div id="walletAlertFeedback" style="display:none; margin-top:18px; padding:12px 16px; border-radius:var(--radius-sm); font-size:0.88rem; font-weight:600;"></div>
          </form>
        </div>
      </section>

      <!-- Stripe & Bank Deposit (IBAN) Configuration -->
      <section class="data-card" id="stripe-bank" style="margin-bottom:32px;">
        <div class="data-header">
          <div>
            <div class="data-title">💳 Stripe Checkout &amp; 🏦 Bank Deposit (IBAN Wire) Settings</div>
            <div style="font-size:0.8rem; color:var(--text-dim);">Configure live Stripe API keys (with webhook verification) and your company IBAN for Bank Deposit registrations.</div>
          </div>
          <button type="button" class="btn-admin btn-admin-primary" id="btnSaveStripeBank">💾 Save Stripe &amp; Bank Settings</button>
        </div>
        <div style="padding:24px; display:grid; grid-template-columns:repeat(auto-fit, minmax(320px, 1fr)); gap:22px;">
          <div style="background:#0c0f16; border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:18px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
              <strong style="color:#fff;">💳 Stripe Gateway</strong>
              <label style="font-size:0.82rem;"><input type="checkbox" id="stEnabled" <?= $stripeEnabled ? 'checked' : '' ?>> Enabled</label>
            </div>
            <div style="display:grid; gap:10px;">
              <div>
                <label style="font-size:0.75rem; color:var(--text-dim);">Mode</label>
                <select id="stMode" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;">
                  <option value="test" <?= $stripeMode === 'test' ? 'selected' : '' ?>>Test Mode (sk_test_...)</option>
                  <option value="live" <?= $stripeMode === 'live' ? 'selected' : '' ?>>Live Production (sk_live_...)</option>
                </select>
              </div>
              <div><label style="font-size:0.75rem; color:var(--text-dim);">Publishable Key</label><input id="stPubKey" value="<?= htmlspecialchars($stripePubKey) ?>" placeholder="pk_test_..." style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px; font-family:monospace; font-size:0.82rem;"></div>
              <div><label style="font-size:0.75rem; color:var(--text-dim);">Secret Key</label><input id="stSecKey" type="password" value="<?= htmlspecialchars($stripeSecKey) ?>" placeholder="sk_test_..." style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px; font-family:monospace; font-size:0.82rem;"></div>
              <div><label style="font-size:0.75rem; color:var(--text-dim);">Webhook Signing Secret</label><input id="stWhSecret" type="password" value="<?= htmlspecialchars($stripeWhSecret) ?>" placeholder="whsec_..." style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px; font-family:monospace; font-size:0.82rem;"></div>
              <div style="background:#090b0e; border:1px solid rgba(255,255,255,0.08); border-radius:6px; padding:8px 10px; font-size:0.76rem; color:var(--text-dim);">
                Webhook URL: <code style="color:#f59e0b; word-break:break-all;"><?= htmlspecialchars((saas_is_https_request() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? SAAS_ROOT_DOMAIN) . saas_base_path() . '/saas/webhook_stripe.php') ?></code>
              </div>
            </div>
          </div>

          <div style="background:#0c0f16; border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:18px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
              <strong style="color:#fff;">🏦 Bank Deposit (SEPA / IBAN)</strong>
              <label style="font-size:0.82rem;"><input type="checkbox" id="bkEnabled" <?= $bankEnabled ? 'checked' : '' ?>> Enabled</label>
            </div>
            <div style="display:grid; gap:10px;">
              <div><label style="font-size:0.75rem; color:var(--text-dim);">Beneficiary / Account Holder</label><input id="bkHolder" value="<?= htmlspecialchars($bankHolder) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;"></div>
              <div><label style="font-size:0.75rem; color:var(--text-dim);">Bank Name</label><input id="bkName" value="<?= htmlspecialchars($bankName) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;"></div>
              <div><label style="font-size:0.75rem; color:var(--text-dim);">IBAN</label><input id="bkIban" value="<?= htmlspecialchars($bankIban) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px; font-family:monospace;"></div>
              <div><label style="font-size:0.75rem; color:var(--text-dim);">BIC / SWIFT</label><input id="bkBic" value="<?= htmlspecialchars($bankBic) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px; font-family:monospace;"></div>
            </div>
          </div>

          <div style="background:#0c0f16; border:1px solid rgba(56,189,248,0.22); border-radius:12px; padding:18px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
              <strong style="color:#fff;">🇬🇷 Greek IRIS Payments</strong>
              <label style="font-size:0.82rem;"><input type="checkbox" id="irisEnabled" <?= $irisEnabled ? 'checked' : '' ?>> Enabled</label>
            </div>
            <div style="display:grid; gap:10px;">
              <div><label style="font-size:0.75rem; color:var(--text-dim);">IRIS Merchant ID / AFM / Mobile</label><input id="irisMerchantId" value="<?= htmlspecialchars($irisMerchantId) ?>" placeholder="e.g. AFM or Business IRIS ID" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px; font-family:monospace;"></div>
              <div><label style="font-size:0.75rem; color:var(--text-dim);">IRIS Beneficiary Name</label><input id="irisRecipientName" value="<?= htmlspecialchars($irisRecipientName) ?>" placeholder="EasyRide Clubs SaaS" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;"></div>
              <div style="font-size:0.76rem; color:var(--text-dim); line-height:1.45;">Used for Greek IRIS QR checkout orders queued for Backoffice approval.</div>
            </div>
          </div>
        </div>
      </section>

      <!-- Transactional SMTP Email & Daily Dunning Cron Settings -->
      <section class="data-card" id="smtp-email" style="margin-bottom:32px;">
        <div class="data-header" style="flex-wrap:wrap; gap:12px;">
          <div>
            <div class="data-title">✉️ Transactional SMTP Email &amp; Daily Dunning Automation</div>
            <div style="font-size:0.8rem; color:var(--text-dim);">Dispatches welcome credentials, payment receipts, grace-period warnings, and suspension notices.</div>
          </div>
          <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            <input type="email" id="smtpTestRecipient" value="<?= htmlspecialchars($adminEmailSetting) ?>" placeholder="Test email address" style="background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px 12px; border-radius:6px; font-size:0.82rem; min-width:210px;">
            <button type="button" class="btn-admin" id="btnSendTestEmail">📨 Send Test Email</button>
            <button type="button" class="btn-admin btn-admin-primary" id="btnSaveSmtpSettings">💾 Save SMTP</button>
          </div>
        </div>
        <div style="padding:22px; display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:14px;">
          <div>
            <label style="font-size:0.75rem; color:var(--text-dim); display:block; margin-bottom:6px;">SMTP Transport</label>
            <label style="display:flex; align-items:center; gap:8px; font-size:0.86rem; background:var(--bg-input); border:1px solid var(--border-color); padding:9px 12px; border-radius:6px; cursor:pointer;">
              <input type="checkbox" id="smtpEnabled" <?= $smtpCfg['enabled'] ? 'checked' : '' ?>> Enable Live SMTP Delivery
            </label>
          </div>
          <div>
            <label style="font-size:0.75rem; color:var(--text-dim);">SMTP Host</label>
            <input type="text" id="smtpHost" value="<?= htmlspecialchars($smtpCfg['host']) ?>" placeholder="smtp.hostinger.com" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px; font-family:monospace;">
          </div>
          <div>
            <label style="font-size:0.75rem; color:var(--text-dim);">Port / Encryption</label>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
              <input type="number" id="smtpPort" value="<?= (int)$smtpCfg['port'] ?>" min="1" max="65535" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;">
              <select id="smtpEncryption" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;">
                <option value="tls" <?= $smtpCfg['encryption'] === 'tls' ? 'selected' : '' ?>>TLS (587)</option>
                <option value="ssl" <?= $smtpCfg['encryption'] === 'ssl' ? 'selected' : '' ?>>SSL (465)</option>
                <option value="none" <?= $smtpCfg['encryption'] === 'none' ? 'selected' : '' ?>>None</option>
              </select>
            </div>
          </div>
          <div>
            <label style="font-size:0.75rem; color:var(--text-dim);">SMTP Username</label>
            <input type="text" id="smtpUser" value="<?= htmlspecialchars($smtpCfg['user']) ?>" placeholder="noreply@theeasyride.eu" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;">
          </div>
          <div>
            <label style="font-size:0.75rem; color:var(--text-dim);">SMTP Password</label>
            <input type="password" id="smtpPass" value="<?= htmlspecialchars($smtpCfg['pass']) ?>" placeholder="SMTP password" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;">
          </div>
          <div>
            <label style="font-size:0.75rem; color:var(--text-dim);">From Email</label>
            <input type="email" id="smtpFromEmail" value="<?= htmlspecialchars($smtpCfg['from_email']) ?>" placeholder="noreply@theeasyride.eu" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;">
          </div>
          <div>
            <label style="font-size:0.75rem; color:var(--text-dim);">From Sender Name</label>
            <input type="text" id="smtpFromName" value="<?= htmlspecialchars($smtpCfg['from_name']) ?>" placeholder="EasyRide Clubs" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;">
          </div>
          <div>
            <label style="font-size:0.75rem; color:var(--text-dim);">Hostinger Daily Cron Command</label>
            <code style="display:block; background:#090b0e; border:1px solid rgba(245,158,11,0.3); color:#f2b134; padding:9px 10px; border-radius:6px; font-size:0.76rem; word-break:break-all;">0 3 * * * php <?= str_replace('\\', '/', dirname(__DIR__)) ?>/saas/cron_dunning.php</code>
          </div>
        </div>
        <div id="smtpFeedback" style="display:none; margin:0 22px 18px; padding:10px 14px; border-radius:8px; font-size:0.84rem; font-weight:600;"></div>
      </section>

      <!-- Tenants Management Table -->
      <section class="data-card" id="tenants">
        <div class="data-header" style="flex-wrap:wrap; gap:12px;">
          <div>
            <div class="data-title">🏍️ Club Customers Directory &amp; Modular Licensing</div>
            <span style="font-size:0.8rem; color:var(--text-dim);">Edit customer packages, toggle plugins, impersonate, or provision new clubs</span>
          </div>
          <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            <input type="text" id="tenantSearchInput" placeholder="Search club, slug or email..." style="background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:7px 12px; border-radius:6px; font-size:0.82rem;">
            <select id="tenantStatusFilter" style="background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:7px 10px; border-radius:6px; font-size:0.82rem;">
              <option value="">All Statuses</option>
              <option value="active">Active</option>
              <option value="grace_period">Grace Period</option>
              <option value="suspended">Suspended</option>
              <option value="archived">Archived</option>
            </select>
            <button type="button" class="btn-admin btn-admin-primary" onclick="openCreateTenantModal()">+ New Customer Club</button>
          </div>
        </div>

        <div class="table-wrap">
          <table class="custom-table">
            <thead>
              <tr>
                <th>Club Name</th>
                <th>Club URL</th>
                <th>Plan Tier</th>
                <th>Active Modular Add-ons (Click to Toggle)</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($tenants as $t): 
                $mods = json_decode($t['modules'] ?: '[]', true) ?: [];
                $statusClass = 'badge-active';
                if ($t['status'] === 'grace_period') $statusClass = 'badge-grace';
                if ($t['status'] === 'suspended') $statusClass = 'badge-suspended';
              ?>
              <tr id="tenantRow-<?= (int)$t['id'] ?>" class="tenant-row"
                  data-search="<?= htmlspecialchars(strtolower($t['club_name'] . ' ' . $t['slug'] . ' ' . $t['admin_email'])) ?>"
                  data-status="<?= htmlspecialchars($t['status']) ?>">
                <td>
                  <strong><?= htmlspecialchars($t['club_name']) ?></strong><br>
                  <span style="font-size:0.75rem; color:var(--text-dim);"><?= htmlspecialchars($t['admin_email']) ?></span>
                </td>
                <td>
                  <code><?= htmlspecialchars(saas_club_display_url($t['slug'])) ?></code>
                </td>
                <td>
                  <span style="text-transform:capitalize; font-weight:600; color:var(--text-main);"><?= htmlspecialchars($t['plan_id']) ?></span>
                  <div style="font-size:0.75rem; color:var(--text-dim);"><?= (int)$t['max_members'] ?> active members max</div>
                  <div style="font-size:0.74rem; color:<?= !empty($t['max_radar_riders']) ? '#38bdf8' : '#64748b' ?>;">
                    <?= !empty($t['max_radar_riders']) ? ('📡 ' . (int)$t['max_radar_riders'] . ' Live GPS slots') : '📡 GPS Off' ?>
                  </div>
                </td>
                <td>
                  <div style="display:flex; flex-wrap:wrap; gap:4px;">
                    <!-- Core (Fixed) -->
                    <span class="module-tag-btn active" style="cursor:default;" title="Core Platform Included">Core</span>
                    
                    <!-- Radar -->
                    <button class="module-tag-btn <?= (in_array('radar', $mods) || in_array('live_radar', $mods)) ? 'active' : '' ?>"
                            onclick="toggleModule(<?= (int)$t['id'] ?>, 'radar', this)">
                      📡 Radar
                    </button>

                    <!-- Academy -->
                    <button class="module-tag-btn <?= in_array('academy', $mods) ? 'active' : '' ?>"
                            onclick="toggleModule(<?= (int)$t['id'] ?>, 'academy', this)">
                      🎓 Academy
                    </button>

                    <!-- Treasury -->
                    <button class="module-tag-btn <?= in_array('treasury', $mods) ? 'active' : '' ?>"
                            onclick="toggleModule(<?= (int)$t['id'] ?>, 'treasury', this)">
                      💳 Treasury
                    </button>

                    <!-- Inventory -->
                    <button class="module-tag-btn <?= in_array('inventory', $mods) ? 'active' : '' ?>"
                            onclick="toggleModule(<?= (int)$t['id'] ?>, 'inventory', this)">
                      📦 Inventory
                    </button>
                  </div>
                </td>
                <td>
                  <span class="badge <?= $statusClass ?>" id="statusBadge-<?= (int)$t['id'] ?>">
                    <?= htmlspecialchars($t['status']) ?>
                  </span>
                  <?php if ($t['status'] === 'grace_period'): ?>
                    <div style="font-size:0.72rem; color:var(--warning); margin-top:4px;">
                      <?= (int)$t['grace_period_days'] ?>d grace limit
                    </div>
                  <?php endif; ?>
                </td>
                <td>
                  <div style="display:flex; flex-wrap:wrap; gap:5px; align-items:center;">
                    <!-- Superadmin Impersonation Magic Login -->
                    <button class="btn-admin" style="background:rgba(99,102,241,0.15); border-color:#6366f1; color:#a5b4fc; font-weight:600; padding:4px 8px;" onclick="loginAsPresident(<?= (int)$t['id'] ?>, '<?= htmlspecialchars(addslashes($t['club_name'])) ?>')" title="One-Click Impersonation Login as Road Captain">
                      🔑 Login as President
                    </button>

                    <!-- View Tenant Portal -->
                    <a href="<?= htmlspecialchars(saas_club_href($t['slug'])) ?>" target="_blank" class="btn-admin" style="padding:4px 8px; text-decoration:none;" title="Open Club Runtime Instance">
                      👁️ Portal
                    </a>

                    <!-- Edit / Delete Customer -->
                    <button type="button" class="btn-admin" style="padding:4px 8px;" onclick='openEditTenantModal(<?= json_encode($t, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Edit Customer & Package">
                      ✏️ Edit
                    </button>
                    <button type="button" class="btn-admin" style="padding:4px 8px; color:#f87171;" onclick="deleteTenant(<?= (int)$t['id'] ?>, '<?= htmlspecialchars(addslashes($t['club_name'])) ?>')" title="Remove Customer">
                      🗑️
                    </button>

                    <!-- Status actions -->
                    <?php if ($t['status'] === 'grace_period'): ?>
                      <button class="btn-admin" style="padding:4px 8px;" onclick="extendGrace(<?= (int)$t['id'] ?>)">+7d</button>
                      <button class="btn-admin btn-admin-primary" style="padding:4px 8px;" onclick="setStatus(<?= (int)$t['id'] ?>, 'active')">Restore</button>
                    <?php elseif ($t['status'] === 'suspended'): ?>
                      <button class="btn-admin btn-admin-primary" style="padding:4px 8px;" onclick="setStatus(<?= (int)$t['id'] ?>, 'active')">Unsuspend</button>
                    <?php else: ?>
                      <button class="btn-admin" style="padding:4px 8px;" onclick="setStatus(<?= (int)$t['id'] ?>, 'grace_period')" title="Simulate Failed Payment">Test Grace</button>
                      <button class="btn-admin" style="padding:4px 8px;" onclick="setStatus(<?= (int)$t['id'] ?>, 'suspended')">Lock</button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Pending Bank Deposits & Orders Approval Queue -->
      <section class="data-card" id="pending-orders" style="margin-top:32px; border-color:<?= count($pendingOrders) > 0 ? 'rgba(245,158,11,0.45)' : 'var(--border-color)' ?>;">
        <div class="data-header">
          <div>
            <div class="data-title">🏦 Pending Bank Deposits &amp; Approvals (<?= count($pendingOrders) ?>)</div>
            <span style="font-size:0.8rem; color:var(--text-dim);">Confirm cleared bank transfers to provision the club database and activate access immediately.</span>
          </div>
        </div>
        <div class="table-wrap">
          <table class="custom-table">
            <thead>
              <tr>
                <th>Order Ref</th>
                <th>Club &amp; Folder</th>
                <th>Package / Cycle</th>
                <th>Amount</th>
                <th>Gateway / Depositor Note</th>
                <th>Created</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($pendingOrders)): ?>
                <tr><td colspan="7" style="text-align:center; color:var(--text-dim); padding:18px;">No pending bank deposits waiting for approval.</td></tr>
              <?php else: ?>
                <?php foreach ($pendingOrders as $po): ?>
                  <tr>
                    <td><code><?= htmlspecialchars($po['order_ref']) ?></code></td>
                    <td>
                      <strong><?= htmlspecialchars($po['club_name']) ?></strong><br>
                      <code style="font-size:0.75rem;"><?= htmlspecialchars(saas_club_display_url($po['slug'])) ?></code>
                    </td>
                    <td>
                      <strong style="text-transform:capitalize;"><?= htmlspecialchars($po['plan_id']) ?></strong>
                      <span style="font-size:0.75rem; color:var(--text-dim);">(<?= htmlspecialchars($po['cycle']) ?>)</span>
                    </td>
                    <td><strong style="color:var(--accent-amber);">€<?= number_format($po['amount_cents'] / 100, 2) ?></strong></td>
                    <td style="font-size:0.8rem;">
                      <span class="badge" style="background:rgba(255,255,255,0.06); text-transform:uppercase;"><?= htmlspecialchars($po['gateway']) ?></span>
                      <?php if (!empty($po['deposit_note'])): ?>
                        <div style="color:var(--success); margin-top:4px;"><?= htmlspecialchars($po['deposit_note']) ?></div>
                      <?php endif; ?>
                    </td>
                    <td style="font-size:0.8rem; color:var(--text-dim);"><?= htmlspecialchars($po['created_at']) ?></td>
                    <td>
                      <div style="display:flex; gap:6px;">
                        <button type="button" class="btn-admin btn-admin-primary" style="padding:5px 10px;" onclick="approvePendingOrder(<?= (int)$po['id'] ?>, '<?= htmlspecialchars(addslashes($po['order_ref'])) ?>')">✓ Confirm &amp; Provision</button>
                        <button type="button" class="btn-admin" style="padding:5px 8px; color:#f87171;" onclick="cancelPendingOrder(<?= (int)$po['id'] ?>)">✕</button>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Invoices History Section -->
      <section class="data-card" id="invoices" style="margin-top:32px;">
        <div class="data-header" style="flex-wrap:wrap; gap:12px;">
          <div>
            <div class="data-title">💳 Payments &amp; Invoices Ledger</div>
            <span style="font-size:0.8rem; color:var(--success);">Filterable payment history + manual invoice recording</span>
          </div>
          <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            <form method="GET" action="#invoices" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin:0;">
              <select name="inv_club" style="background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:6px 10px; border-radius:6px; font-size:0.8rem;">
                <option value="0">All Clubs</option>
                <?php foreach ($tenants as $tn): ?>
                  <option value="<?= (int)$tn['id'] ?>" <?= $invFilterClub === (int)$tn['id'] ? 'selected' : '' ?>><?= htmlspecialchars($tn['club_name']) ?></option>
                <?php endforeach; ?>
              </select>
              <select name="inv_gateway" style="background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:6px 10px; border-radius:6px; font-size:0.8rem;">
                <option value="">All Gateways</option>
                <?php foreach (['stripe','paypal','apple_pay','google_pay','bank_deposit','iris','manual'] as $gw): ?>
                  <option value="<?= $gw ?>" <?= $invFilterGateway === $gw ? 'selected' : '' ?>><?= strtoupper($gw) ?></option>
                <?php endforeach; ?>
              </select>
              <select name="inv_status" style="background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:6px 10px; border-radius:6px; font-size:0.8rem;">
                <option value="">All Statuses</option>
                <?php foreach (['paid','open','uncollectible','refunded'] as $st): ?>
                  <option value="<?= $st ?>" <?= $invFilterStatus === $st ? 'selected' : '' ?>><?= strtoupper($st) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="btn-admin" style="padding:6px 12px;">Filter</button>
              <?php if ($invFilterClub || $invFilterGateway || $invFilterStatus): ?>
                <a href="dashboard.php#invoices" class="btn-admin" style="padding:6px 10px; text-decoration:none;">Reset</a>
              <?php endif; ?>
            </form>
            <button type="button" class="btn-admin btn-admin-primary" onclick="openRecordInvoiceModal()">+ Record Payment</button>
          </div>
        </div>

        <div class="table-wrap">
          <table class="custom-table">
            <thead>
              <tr>
                <th>Invoice ID</th>
                <th>Club Tenant</th>
                <th>Reference</th>
                <th>Amount</th>
                <th>Gateway</th>
                <th>Status</th>
                <th>Date</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($invoices)): ?>
                <tr><td colspan="8" style="text-align:center; color:var(--text-dim); padding:20px;">No matching invoices found.</td></tr>
              <?php else: ?>
                <?php foreach ($invoices as $inv): ?>
                  <tr>
                    <td><code>#INV-<?= (int)$inv['id'] ?></code></td>
                    <td><strong><?= htmlspecialchars($inv['club_name'] ?? 'Club') ?></strong></td>
                    <td style="font-size:0.78rem; color:var(--text-dim);"><code><?= htmlspecialchars($inv['gateway_invoice_id'] ?? '-') ?></code></td>
                    <td style="font-weight:700; color:var(--text-main);">€<?= number_format($inv['amount_cents'] / 100, 2) ?></td>
                    <td><span class="badge" style="background:rgba(255,255,255,0.06); text-transform:uppercase;"><?= htmlspecialchars($inv['payment_gateway']) ?></span></td>
                    <td><span class="badge <?= $inv['status'] === 'paid' ? 'badge-active' : ($inv['status'] === 'open' ? 'badge-grace' : 'badge-suspended') ?>"><?= htmlspecialchars($inv['status']) ?></span></td>
                    <td style="color:var(--text-dim); font-size:0.82rem;"><?= htmlspecialchars($inv['paid_at'] ?? $inv['created_at']) ?></td>
                    <td>
                      <select onchange="updateInvoiceStatus(<?= (int)$inv['id'] ?>, this.value)" style="background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:4px 8px; border-radius:6px; font-size:0.76rem;">
                        <?php foreach (['paid','open','uncollectible','refunded'] as $st): ?>
                          <option value="<?= $st ?>" <?= $inv['status'] === $st ? 'selected' : '' ?>><?= strtoupper($st) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Transactional Email Delivery Log -->
      <section class="data-card" id="email-logs" style="margin-top:32px;">
        <div class="data-header">
          <div>
            <div class="data-title">📬 Transactional Email Delivery Log</div>
            <span style="font-size:0.8rem; color:var(--text-dim);">Latest welcome credentials, receipts, grace warnings &amp; suspension notices (newest 20)</span>
          </div>
        </div>
        <div class="table-wrap">
          <table class="custom-table">
            <thead>
              <tr>
                <th>Time</th>
                <th>Club</th>
                <th>Type</th>
                <th>Recipient</th>
                <th>Subject</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($emailLogs)): ?>
                <tr><td colspan="6" style="text-align:center; color:var(--text-dim); padding:18px;">No transactional emails recorded yet.</td></tr>
              <?php else: ?>
                <?php foreach ($emailLogs as $el): ?>
                  <tr>
                    <td style="font-size:0.78rem; color:var(--text-dim);"><?= htmlspecialchars($el['created_at']) ?></td>
                    <td><?= htmlspecialchars($el['club_name'] ?? 'Platform') ?></td>
                    <td><span class="badge" style="background:rgba(255,255,255,0.06); text-transform:uppercase;"><?= htmlspecialchars($el['template_type']) ?></span></td>
                    <td style="font-size:0.82rem;"><?= htmlspecialchars($el['recipient']) ?></td>
                    <td style="font-size:0.82rem;"><?= htmlspecialchars($el['subject']) ?></td>
                    <td>
                      <span class="badge <?= $el['status'] === 'sent' ? 'badge-active' : ($el['status'] === 'logged' ? 'badge-grace' : 'badge-suspended') ?>" title="<?= htmlspecialchars($el['error_message'] ?? '') ?>">
                        <?= htmlspecialchars(strtoupper($el['status'])) ?>
                      </span>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

    </div>
  </main>

  <!-- Interactive JavaScript for Superadmin Actions -->
  <script>
    (function() {
      const __adminCsrf = <?= json_encode(saas_admin_csrf_token()) ?>;
      const __origFetch = window.fetch.bind(window);
      window.fetch = function(input, init) {
        const url = typeof input === 'string' ? input : (input && input.url ? input.url : '');
        if (url.indexOf('api.php') !== -1) {
          init = Object.assign({}, init || {});
          const hdrs = new Headers(init.headers || {});
          hdrs.set('X-Admin-CSRF', __adminCsrf);
          init.headers = hdrs;
        }
        return __origFetch(input, init);
      };
    })();
  </script>
  <script>
    // 1. Update Platform, Grace Period & Security Settings
    document.getElementById('btnSavePlatformSettings').addEventListener('click', async () => {
      const payload = {
        action: 'update_platform_settings',
        app_root_domain: document.getElementById('platformRootDomain').value.trim(),
        grace_period_default_days: parseInt(document.getElementById('graceDaysInput').value, 10),
        admin_email: document.getElementById('platformAdminEmail').value.trim(),
        admin_new_password: document.getElementById('platformAdminPass').value
      };
      try {
        const res = await fetch('api.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (data.status === 'success') {
          alert('✓ ' + data.message);
          location.reload();
        } else {
          alert('Error: ' + data.message);
        }
      } catch (err) {
        alert('Network error: ' + err.message);
      }
    });

    // Live Search & Status Filter on Tenants Table
    function filterTenantsTable() {
      const q = (document.getElementById('tenantSearchInput').value || '').trim().toLowerCase();
      const st = document.getElementById('tenantStatusFilter').value;
      document.querySelectorAll('.tenant-row').forEach(row => {
        const matchQ = !q || (row.dataset.search || '').includes(q);
        const matchSt = !st || row.dataset.status === st;
        row.style.display = (matchQ && matchSt) ? '' : 'none';
      });
    }
    document.getElementById('tenantSearchInput').addEventListener('input', filterTenantsTable);
    document.getElementById('tenantStatusFilter').addEventListener('change', filterTenantsTable);

    // 1b. PayPal Settings Interactive Handlers
    const ppEnabledCheckbox = document.getElementById('ppEnabled');
    const ppSliderEl = document.getElementById('ppSliderEl');
    const ppSliderThumb = document.getElementById('ppSliderThumb');
    const ppEnabledLabel = document.getElementById('ppEnabledLabel');

    if (ppEnabledCheckbox) {
      ppEnabledCheckbox.addEventListener('change', (e) => {
        const isChecked = e.target.checked;
        if (isChecked) {
          ppSliderEl.style.background = '#0079c1';
          ppSliderThumb.style.transform = 'translateX(20px)';
          ppEnabledLabel.textContent = 'Accepting PayPal in Club Checkout';
          ppEnabledLabel.style.color = 'var(--success)';
        } else {
          ppSliderEl.style.background = '#262c38';
          ppSliderThumb.style.transform = 'translateX(0)';
          ppEnabledLabel.textContent = 'Disabled (Hidden in Checkout)';
          ppEnabledLabel.style.color = 'var(--text-dim)';
        }
      });
    }

    function toggleSecretVisibility(inputId, btn) {
      const input = document.getElementById(inputId);
      if (!input) return;
      if (input.type === 'password') {
        input.type = 'text';
        btn.textContent = '🔒';
      } else {
        input.type = 'password';
        btn.textContent = '👁️';
      }
    }

    function copyWebhookUrl() {
      const urlText = document.getElementById('ppWebhookUrlDisplay').textContent.trim();
      navigator.clipboard.writeText(urlText).then(() => {
        showPPFeedback('✓ Webhook listener URL copied to clipboard!', 'success');
      }).catch(() => {
        prompt('Copy this Webhook URL:', urlText);
      });
    }

    function showPPFeedback(msg, type) {
      const fb = document.getElementById('ppAlertFeedback');
      if (!fb) return;
      fb.style.display = 'block';
      if (type === 'success') {
        fb.style.background = 'rgba(16, 185, 129, 0.15)';
        fb.style.border = '1px solid rgba(16, 185, 129, 0.35)';
        fb.style.color = '#34d399';
      } else if (type === 'warning') {
        fb.style.background = 'rgba(245, 158, 11, 0.15)';
        fb.style.border = '1px solid rgba(245, 158, 11, 0.35)';
        fb.style.color = '#fbbf24';
      } else {
        fb.style.background = 'rgba(239, 68, 68, 0.15)';
        fb.style.border = '1px solid rgba(239, 68, 68, 0.35)';
        fb.style.color = '#f87171';
      }
      fb.textContent = msg;
      setTimeout(() => { fb.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }, 50);
    }

    // Save PayPal Settings Button
    document.getElementById('btnSavePayPalSettings').addEventListener('click', async () => {
      const btn = document.getElementById('btnSavePayPalSettings');
      const originalText = btn.innerHTML;
      btn.innerHTML = '<span>⏳</span> Saving...';
      btn.disabled = true;

      const payload = {
        action: 'update_paypal_settings',
        paypal_enabled: document.getElementById('ppEnabled').checked ? 1 : 0,
        paypal_mode: document.getElementById('ppMode').value,
        paypal_currency: document.getElementById('ppCurrency').value,
        paypal_client_id: document.getElementById('ppClientId').value.trim(),
        paypal_client_secret: document.getElementById('ppClientSecret').value.trim(),
        paypal_webhook_id: document.getElementById('ppWebhookId').value.trim()
      };

      try {
        const res = await fetch('api.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload)
        });
        const data = await res.json();

        if (data.status === 'success') {
          showPPFeedback('✓ ' + data.message, 'success');
          const badgeStatus = document.getElementById('badgePayPalStatus');
          const badgeMode = document.getElementById('badgePayPalMode');
          if (badgeStatus) {
            badgeStatus.className = 'status-badge ' + (payload.paypal_enabled ? 'badge-active' : 'badge-suspended');
            badgeStatus.textContent = payload.paypal_enabled ? 'LIVE & ACTIVE' : 'DISABLED';
          }
          if (badgeMode) {
            badgeMode.textContent = payload.paypal_mode.toUpperCase();
          }
        } else {
          showPPFeedback('Error: ' + data.message, 'error');
        }
      } catch (err) {
        showPPFeedback('Network error: ' + err.message, 'error');
      } finally {
        btn.innerHTML = originalText;
        btn.disabled = false;
      }
    });

    // Test PayPal Credentials
    document.getElementById('btnTestPayPal').addEventListener('click', async () => {
      const btn = document.getElementById('btnTestPayPal');
      const originalText = btn.innerHTML;
      btn.innerHTML = '<span>⏳</span> Testing OAuth...';
      btn.disabled = true;

      const payload = {
        action: 'test_paypal_credentials',
        paypal_mode: document.getElementById('ppMode').value,
        paypal_client_id: document.getElementById('ppClientId').value.trim(),
        paypal_client_secret: document.getElementById('ppClientSecret').value.trim()
      };

      try {
        const res = await fetch('api.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload)
        });
        const data = await res.json();
        showPPFeedback(data.message, data.status === 'success' ? 'success' : (data.status === 'warning' ? 'warning' : 'error'));
      } catch (err) {
        showPPFeedback('Failed to test connection: ' + err.message, 'error');
      } finally {
        btn.innerHTML = originalText;
        btn.disabled = false;
      }
    });

    // 1c. Digital Wallets (Apple Pay & Google Pay) Interactive Handlers
    const appleCheckbox = document.getElementById('appleEnabled');
    const appleSliderEl = document.getElementById('appleSliderEl');
    const appleSliderThumb = document.getElementById('appleSliderThumb');

    if (appleCheckbox) {
      appleCheckbox.addEventListener('change', (e) => {
        const isChecked = e.target.checked;
        appleSliderEl.style.background = isChecked ? '#10b981' : '#262c38';
        appleSliderThumb.style.transform = isChecked ? 'translateX(20px)' : 'translateX(0)';
      });
    }

    const gpayCheckbox = document.getElementById('gpayEnabled');
    const gpaySliderEl = document.getElementById('gpaySliderEl');
    const gpaySliderThumb = document.getElementById('gpaySliderThumb');

    if (gpayCheckbox) {
      gpayCheckbox.addEventListener('change', (e) => {
        const isChecked = e.target.checked;
        gpaySliderEl.style.background = isChecked ? '#3b82f6' : '#262c38';
        gpaySliderThumb.style.transform = isChecked ? 'translateX(20px)' : 'translateX(0)';
      });
    }

    document.getElementById('btnSaveWalletSettings').addEventListener('click', async () => {
      const btn = document.getElementById('btnSaveWalletSettings');
      const originalText = btn.innerHTML;
      btn.innerHTML = '<span>⏳</span> Saving...';
      btn.disabled = true;

      const payload = {
        action: 'update_wallet_settings',
        apple_pay_enabled: document.getElementById('appleEnabled').checked ? 1 : 0,
        apple_pay_merchant_id: document.getElementById('appleMerchantId').value.trim(),
        apple_pay_display_name: document.getElementById('appleDisplayName').value.trim(),
        google_pay_enabled: document.getElementById('gpayEnabled').checked ? 1 : 0,
        google_pay_environment: document.getElementById('gpayEnvironment').value,
        google_pay_merchant_name: document.getElementById('gpayMerchantName').value.trim(),
        google_pay_merchant_id: document.getElementById('gpayMerchantId').value.trim()
      };

      try {
        const res = await fetch('api.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload)
        });
        const data = await res.json();

        const fb = document.getElementById('walletAlertFeedback');
        if (data.status === 'success') {
          fb.style.display = 'block';
          fb.style.background = 'rgba(16, 185, 129, 0.15)';
          fb.style.border = '1px solid rgba(16, 185, 129, 0.35)';
          fb.style.color = '#34d399';
          fb.textContent = '✓ ' + data.message;

          const badgeApple = document.getElementById('badgeAppleStatus');
          if (badgeApple) {
            badgeApple.className = 'status-badge ' + (payload.apple_pay_enabled ? 'badge-active' : 'badge-suspended');
            badgeApple.textContent = 'APPLE PAY: ' + (payload.apple_pay_enabled ? 'ACTIVE' : 'OFF');
          }
          const badgeGoogle = document.getElementById('badgeGoogleStatus');
          if (badgeGoogle) {
            badgeGoogle.className = 'status-badge ' + (payload.google_pay_enabled ? 'badge-active' : 'badge-suspended');
            badgeGoogle.textContent = 'GOOGLE PAY: ' + (payload.google_pay_enabled ? 'ACTIVE (' + payload.google_pay_environment + ')' : 'OFF');
          }
        } else {
          fb.style.display = 'block';
          fb.style.background = 'rgba(239, 68, 68, 0.15)';
          fb.style.border = '1px solid rgba(239, 68, 68, 0.35)';
          fb.style.color = '#f87171';
          fb.textContent = 'Error: ' + data.message;
        }
      } catch (err) {
        alert('Network error saving wallet settings: ' + err.message);
      } finally {
        btn.innerHTML = originalText;
        btn.disabled = false;
      }
    });

    // 2. Toggle Module for Tenant in real-time
    async function toggleModule(tenantId, moduleName, btnEl) {
      try {
        const res = await fetch('api.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'toggle_tenant_module', tenant_id: tenantId, module: moduleName })
        });
        const data = await res.json();
        if (data.status === 'success') {
          if (data.is_active) {
            btnEl.classList.add('active');
          } else {
            btnEl.classList.remove('active');
          }
        } else {
          alert('Error: ' + data.message);
        }
      } catch (err) {
        alert('Failed to toggle module: ' + err.message);
      }
    }

    // 3. Update Tenant Status (Active / Grace / Suspended)
    async function setStatus(tenantId, newStatus) {
      if (!confirm(`Are you sure you want to change tenant status to ${newStatus.toUpperCase()}?`)) return;
      try {
        const res = await fetch('api.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'update_tenant_status', tenant_id: tenantId, status: newStatus })
        });
        const data = await res.json();
        if (data.status === 'success') {
          location.reload();
        } else {
          alert('Error: ' + data.message);
        }
      } catch (err) {
        alert('Error: ' + err.message);
      }
    }

    // 4. Extend Grace Period (+7 Days)
    async function extendGrace(tenantId) {
      try {
        const res = await fetch('api.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'extend_grace', tenant_id: tenantId })
        });
        const data = await res.json();
        if (data.status === 'success') {
          alert(data.message);
          location.reload();
        }
      } catch (err) {
        alert('Error: ' + err.message);
      }
    }

    // 5. Trigger Dunning & Grace Period Automation
    document.getElementById('btnRunDunning').addEventListener('click', async () => {
      const btn = document.getElementById('btnRunDunning');
      const originalText = btn.innerHTML;
      btn.innerHTML = '<span>⏳</span> Processing...';
      btn.disabled = true;

      try {
        const res = await fetch('api.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'run_dunning_cron' })
        });
        const data = await res.json();
        
        // Populate modal
        document.getElementById('dunningTime').textContent = data.timestamp;
        document.getElementById('dunningEvaluated').textContent = data.total_evaluated;
        document.getElementById('dunningSuspended').textContent = data.suspended;
        document.getElementById('dunningGrace').textContent = data.active_in_grace;
        document.getElementById('dunningLogs').textContent = (data.logs || []).join("\n");

        document.getElementById('dunningModal').style.display = 'flex';
      } catch (err) {
        alert('Failed to execute Dunning automation: ' + err.message);
      } finally {
        btn.innerHTML = originalText;
        btn.disabled = false;
      }
    });

    // 6. Superadmin Impersonation: One-Click Magic Login
    async function loginAsPresident(tenantId, clubName) {
      if (!confirm(`Impersonate Road Captain / President for "${clubName}"?\n\nYou will be logged into the club runtime instance with full administrative rights.`)) {
        return;
      }

      try {
        const res = await fetch('api.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'generate_magic_token', tenant_id: tenantId })
        });
        const data = await res.json();

        if (data.status === 'success' && data.magic_url) {
          // Open magic login destination
          window.open(data.magic_url, '_blank');
        } else {
          alert('Magic Login Error: ' + (data.message || 'Unknown error'));
        }
      } catch (err) {
        alert('Failed to generate impersonation token: ' + err.message);
      }
    }

    function closeDunningModal() {
      document.getElementById('dunningModal').style.display = 'none';
      location.reload();
    }

    async function apiCall(payload) {
      const res = await fetch('api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      return res.json();
    }

    // 7. Packages CRUD
    function openPackageModal(pkg = null) {
      document.getElementById('pkgModalTitle').textContent = pkg ? 'Edit Member Package' : 'Create New Member Package';
      document.getElementById('pkgId').value = pkg ? pkg.id : 0;
      document.getElementById('pkgSlug').value = pkg ? pkg.slug : '';
      document.getElementById('pkgNameEn').value = pkg ? pkg.name_en : '';
      document.getElementById('pkgNameEl').value = pkg ? pkg.name_el : '';
      document.getElementById('pkgDescEn').value = pkg ? pkg.desc_en : '';
      document.getElementById('pkgDescEl').value = pkg ? pkg.desc_el : '';
      document.getElementById('pkgMaxMembers').value = pkg ? pkg.max_members : 50;
      document.getElementById('pkgMonthlyEur').value = pkg ? pkg.monthly_eur : 29;
      document.getElementById('pkgAnnualEur').value = pkg ? pkg.annual_eur : 290;
      document.getElementById('pkgBadgeEn').value = pkg ? pkg.badge_en : '';
      document.getElementById('pkgBadgeEl').value = pkg ? pkg.badge_el : '';
      document.getElementById('pkgSortOrder').value = pkg ? pkg.sort_order : 35;
      document.getElementById('pkgIsPopular').checked = pkg ? !!pkg.is_popular : false;
      document.getElementById('pkgIsActive').checked = pkg ? !!pkg.is_active : true;
      const mods = pkg ? (pkg.included_modules || ['core']) : ['core'];
      document.querySelectorAll('.pkg-mod-cb').forEach(cb => {
        cb.checked = mods.includes(cb.value);
      });
      document.getElementById('packageModal').style.display = 'flex';
    }
    async function savePackageForm() {
      const mods = Array.from(document.querySelectorAll('.pkg-mod-cb:checked')).map(c => c.value);
      const data = await apiCall({
        action: 'save_package',
        id: parseInt(document.getElementById('pkgId').value, 10),
        slug: document.getElementById('pkgSlug').value.trim(),
        name_en: document.getElementById('pkgNameEn').value.trim(),
        name_el: document.getElementById('pkgNameEl').value.trim(),
        desc_en: document.getElementById('pkgDescEn').value.trim(),
        desc_el: document.getElementById('pkgDescEl').value.trim(),
        max_members: parseInt(document.getElementById('pkgMaxMembers').value, 10),
        monthly_eur: parseFloat(document.getElementById('pkgMonthlyEur').value),
        annual_eur: parseFloat(document.getElementById('pkgAnnualEur').value),
        badge_en: document.getElementById('pkgBadgeEn').value.trim(),
        badge_el: document.getElementById('pkgBadgeEl').value.trim(),
        sort_order: parseInt(document.getElementById('pkgSortOrder').value, 10),
        is_popular: document.getElementById('pkgIsPopular').checked ? 1 : 0,
        is_active: document.getElementById('pkgIsActive').checked ? 1 : 0,
        included_modules: mods
      });
      if (data.status === 'success') location.reload();
      else alert('Error: ' + data.message);
    }
    async function deletePackage(id, name) {
      if (!confirm(`Delete package "${name}"?`)) return;
      const data = await apiCall({ action: 'delete_package', id });
      if (data.status === 'success') location.reload();
      else alert('Error: ' + data.message);
    }

    // 8. Add-Ons CRUD
    function openAddonModal(ad = null) {
      document.getElementById('addonModalTitle').textContent = ad ? 'Edit Plugin Add-On' : 'Create New Plugin Add-On';
      document.getElementById('addonId').value = ad ? ad.id : 0;
      document.getElementById('addonKey').value = ad ? ad.module_key : '';
      document.getElementById('addonIcon').value = ad ? ad.icon : '🔌';
      document.getElementById('addonNameEn').value = ad ? ad.name_en : '';
      document.getElementById('addonNameEl').value = ad ? ad.name_el : '';
      document.getElementById('addonDescEn').value = ad ? ad.desc_en : '';
      document.getElementById('addonDescEl').value = ad ? ad.desc_el : '';
      document.getElementById('addonMonthlyEur').value = ad ? ad.monthly_eur : 10;
      document.getElementById('addonSortOrder').value = ad ? ad.sort_order : 30;
      document.getElementById('addonIsActive').checked = ad ? !!ad.is_active : true;
      document.getElementById('addonModal').style.display = 'flex';
    }
    async function saveAddonForm() {
      const data = await apiCall({
        action: 'save_addon',
        id: parseInt(document.getElementById('addonId').value, 10),
        module_key: document.getElementById('addonKey').value.trim(),
        icon: document.getElementById('addonIcon').value.trim(),
        name_en: document.getElementById('addonNameEn').value.trim(),
        name_el: document.getElementById('addonNameEl').value.trim(),
        desc_en: document.getElementById('addonDescEn').value.trim(),
        desc_el: document.getElementById('addonDescEl').value.trim(),
        monthly_eur: parseFloat(document.getElementById('addonMonthlyEur').value),
        sort_order: parseInt(document.getElementById('addonSortOrder').value, 10),
        is_active: document.getElementById('addonIsActive').checked ? 1 : 0
      });
      if (data.status === 'success') location.reload();
      else alert('Error: ' + data.message);
    }
    async function deleteAddon(id, name) {
      if (!confirm(`Delete plugin "${name}"?`)) return;
      const data = await apiCall({ action: 'delete_addon', id });
      if (data.status === 'success') location.reload();
      else alert('Error: ' + data.message);
    }

    // 8b. Live GPS Tiers CRUD & Member Scale Config
    function openGpsTierModal(gt = null) {
      document.getElementById('gpsModalTitle').textContent = gt ? 'Edit Live GPS Tier' : 'Create Live GPS Tier';
      document.getElementById('gpsId').value = gt ? gt.id : 0;
      document.getElementById('gpsSlug').value = gt ? gt.slug : '';
      document.getElementById('gpsMaxRadar').value = gt ? gt.max_radar_riders : 10;
      document.getElementById('gpsNameEn').value = gt ? gt.name_en : '';
      document.getElementById('gpsNameEl').value = gt ? gt.name_el : '';
      document.getElementById('gpsDescEn').value = gt ? gt.desc_en : '';
      document.getElementById('gpsDescEl').value = gt ? gt.desc_el : '';
      document.getElementById('gpsMonthlyEur').value = gt ? gt.monthly_eur : 10;
      document.getElementById('gpsAnnualEur').value = gt ? gt.annual_eur : 100;
      document.getElementById('gpsSortOrder').value = gt ? gt.sort_order : 30;
      document.getElementById('gpsIsActive').checked = gt ? !!gt.is_active : true;
      document.getElementById('gpsTierModal').style.display = 'flex';
    }
    async function saveGpsTierForm() {
      const data = await apiCall({
        action: 'save_gps_tier',
        id: parseInt(document.getElementById('gpsId').value, 10),
        slug: document.getElementById('gpsSlug').value.trim(),
        max_radar_riders: parseInt(document.getElementById('gpsMaxRadar').value, 10),
        name_en: document.getElementById('gpsNameEn').value.trim(),
        name_el: document.getElementById('gpsNameEl').value.trim(),
        desc_en: document.getElementById('gpsDescEn').value.trim(),
        desc_el: document.getElementById('gpsDescEl').value.trim(),
        monthly_eur: parseFloat(document.getElementById('gpsMonthlyEur').value),
        annual_eur: parseFloat(document.getElementById('gpsAnnualEur').value),
        sort_order: parseInt(document.getElementById('gpsSortOrder').value, 10),
        is_active: document.getElementById('gpsIsActive').checked ? 1 : 0
      });
      if (data.status === 'success') location.reload();
      else alert('Error: ' + data.message);
    }
    async function deleteGpsTier(id, name) {
      if (!confirm(`Delete Live GPS tier "${name}"?`)) return;
      const data = await apiCall({ action: 'delete_gps_tier', id });
      if (data.status === 'success') location.reload();
      else alert('Error: ' + data.message);
    }

    // 8c. Promo Coupons CRUD
    function syncCouponTypeFields() {
      const t = document.getElementById('cpType').value;
      document.getElementById('cpPctWrap').style.display = (t === 'percent') ? 'block' : 'none';
      document.getElementById('cpEurWrap').style.display = (t === 'fixed') ? 'block' : 'none';
      document.getElementById('cpModWrap').style.display = (t === 'free_module') ? 'block' : 'none';
    }
    function openCouponModal(cp = null) {
      document.getElementById('couponModalTitle').textContent = cp ? 'Edit Promo Coupon' : 'Create Promo Coupon';
      document.getElementById('cpId').value = cp ? cp.id : 0;
      document.getElementById('cpCode').value = cp ? cp.code : '';
      document.getElementById('cpDesc').value = cp ? (cp.description || '') : '';
      document.getElementById('cpType').value = cp ? cp.discount_type : 'percent';
      document.getElementById('cpPct').value = cp ? (cp.discount_percent || 20) : 20;
      document.getElementById('cpEur').value = cp ? (cp.discount_eur || 100) : 100;
      document.getElementById('cpMod').value = cp && cp.free_module ? cp.free_module : 'treasury';
      document.getElementById('cpCycle').value = cp ? (cp.applies_to_cycle || 'all') : 'all';
      document.getElementById('cpMaxUses').value = cp ? (cp.max_uses || 0) : 0;
      document.getElementById('cpMinEur').value = cp ? (cp.min_amount_eur || 0) : 0;
      document.getElementById('cpExpires').value = (cp && cp.expires_at) ? String(cp.expires_at).slice(0, 10) : '';
      document.getElementById('cpIsActive').checked = cp ? !!cp.is_active : true;
      syncCouponTypeFields();
      document.getElementById('couponModal').style.display = 'flex';
    }
    async function saveCouponForm() {
      const data = await apiCall({
        action: 'save_coupon',
        id: parseInt(document.getElementById('cpId').value, 10) || 0,
        code: document.getElementById('cpCode').value.trim().toUpperCase(),
        description: document.getElementById('cpDesc').value.trim(),
        discount_type: document.getElementById('cpType').value,
        discount_percent: parseInt(document.getElementById('cpPct').value, 10) || 0,
        discount_eur: parseFloat(document.getElementById('cpEur').value) || 0,
        free_module: document.getElementById('cpMod').value,
        applies_to_cycle: document.getElementById('cpCycle').value,
        max_uses: parseInt(document.getElementById('cpMaxUses').value, 10) || 0,
        min_amount_eur: parseFloat(document.getElementById('cpMinEur').value) || 0,
        expires_at: document.getElementById('cpExpires').value,
        is_active: document.getElementById('cpIsActive').checked ? 1 : 0
      });
      if (data.status === 'success') location.reload();
      else alert('Error: ' + data.message);
    }
    async function toggleCoupon(id) {
      const data = await apiCall({ action: 'toggle_coupon', id });
      if (data.status === 'success') location.reload();
      else alert('Error: ' + data.message);
    }
    async function deleteCoupon(id, code) {
      if (!confirm(`Delete coupon "${code}"?`)) return;
      const data = await apiCall({ action: 'delete_coupon', id });
      if (data.status === 'success') location.reload();
      else alert('Error: ' + data.message);
    }
    async function saveMemberScaleForm() {
      const data = await apiCall({
        action: 'save_member_scale',
        enabled: document.getElementById('scaleEnabled').checked ? 1 : 0,
        base_slug: document.getElementById('scaleBaseSlug').value,
        min_members: parseInt(document.getElementById('scaleMinMembers').value, 10),
        max_members: parseInt(document.getElementById('scaleMaxMembers').value, 10),
        step_members: parseInt(document.getElementById('scaleStepMembers').value, 10),
        step_monthly_eur: parseFloat(document.getElementById('scaleStepEur').value)
      });
      if (data.status === 'success') alert('✓ ' + data.message);
      else alert('Error: ' + data.message);
    }

    // 9. Customers (Tenants) CRUD
    function openCreateTenantModal() {
      document.getElementById('createTenantModal').style.display = 'flex';
    }
    async function submitCreateTenant() {
      const data = await apiCall({
        action: 'create_tenant',
        club_name: document.getElementById('newTenantName').value.trim(),
        slug: document.getElementById('newTenantSlug').value.trim(),
        admin_email: document.getElementById('newTenantEmail').value.trim(),
        plan_id: document.getElementById('newTenantPlan').value,
        max_members: parseInt(document.getElementById('newTenantMaxMembers').value || '0', 10),
        radar_tier_slug: document.getElementById('newTenantGpsTier').value
      });
      if (data.status === 'success') {
        alert('✓ ' + data.message + '\nTemp Password: ' + (data.data?.admin_temp_pass || ''));
        location.reload();
      } else {
        alert('Error: ' + data.message);
      }
    }
    function openEditTenantModal(t) {
      document.getElementById('editTenantId').value = t.id;
      document.getElementById('editTenantName').value = t.club_name;
      document.getElementById('editTenantEmail').value = t.admin_email;
      document.getElementById('editTenantPlan').value = t.plan_id;
      document.getElementById('editTenantMaxMembers').value = t.max_members;
      document.getElementById('editTenantGpsTier').value = t.radar_tier_slug || (t.max_radar_riders > 0 ? 'custom' : '');
      document.getElementById('editTenantMaxRadar').value = t.max_radar_riders || 0;
      document.getElementById('editTenantCustomDomain').value = t.custom_domain || '';
      document.getElementById('editTenantStatus').value = t.status;
      document.getElementById('editTenantGrace').value = t.grace_period_days || 14;
      document.getElementById('editTenantModal').style.display = 'flex';
    }
    async function submitEditTenant() {
      const tierSel = document.getElementById('editTenantGpsTier').value;
      const data = await apiCall({
        action: 'update_tenant',
        tenant_id: parseInt(document.getElementById('editTenantId').value, 10),
        club_name: document.getElementById('editTenantName').value.trim(),
        admin_email: document.getElementById('editTenantEmail').value.trim(),
        plan_id: document.getElementById('editTenantPlan').value,
        max_members: parseInt(document.getElementById('editTenantMaxMembers').value, 10),
        radar_tier_slug: tierSel === 'custom' ? '' : tierSel,
        max_radar_riders: parseInt(document.getElementById('editTenantMaxRadar').value || '0', 10),
        max_radar_riders_override: 1,
        custom_domain: document.getElementById('editTenantCustomDomain').value.trim(),
        status: document.getElementById('editTenantStatus').value,
        grace_period_days: parseInt(document.getElementById('editTenantGrace').value, 10)
      });
      if (data.status === 'success') location.reload();
      else alert('Error: ' + data.message);
    }
    async function deleteTenant(id, name) {
      if (!confirm(`Remove customer "${name}" from saas_tenants?\n(Tenant database will be preserved unless you drop it manually.)`)) return;
      const data = await apiCall({ action: 'delete_tenant', tenant_id: id, drop_db: false });
      if (data.status === 'success') location.reload();
      else alert('Error: ' + data.message);
    }

    // 10. Invoices / Payments CRUD
    function openRecordInvoiceModal() {
      document.getElementById('recordInvoiceModal').style.display = 'flex';
    }
    async function submitRecordInvoice() {
      const data = await apiCall({
        action: 'record_invoice',
        tenant_id: parseInt(document.getElementById('invTenantId').value, 10),
        amount_eur: parseFloat(document.getElementById('invAmountEur').value),
        payment_gateway: document.getElementById('invGateway').value,
        status: document.getElementById('invStatus').value,
        gateway_invoice_id: document.getElementById('invRef').value.trim()
      });
      if (data.status === 'success') location.reload();
      else alert('Error: ' + data.message);
    }
    async function updateInvoiceStatus(invoiceId, status) {
      const data = await apiCall({ action: 'update_invoice_status', invoice_id: invoiceId, status });
      if (data.status === 'success') location.reload();
      else alert('Error: ' + data.message);
    }

    // 11. Stripe & Bank Deposit Settings + Pending Deposit Approval
    document.getElementById('btnSaveStripeBank').addEventListener('click', async () => {
      const data = await apiCall({
        action: 'update_stripe_bank_settings',
        stripe_enabled: document.getElementById('stEnabled').checked ? 1 : 0,
        stripe_mode: document.getElementById('stMode').value,
        stripe_publishable_key: document.getElementById('stPubKey').value.trim(),
        stripe_secret_key: document.getElementById('stSecKey').value.trim(),
        stripe_webhook_secret: document.getElementById('stWhSecret').value.trim(),
        bank_deposit_enabled: document.getElementById('bkEnabled').checked ? 1 : 0,
        bank_account_holder: document.getElementById('bkHolder').value.trim(),
        bank_name: document.getElementById('bkName').value.trim(),
        bank_iban: document.getElementById('bkIban').value.trim(),
        bank_bic: document.getElementById('bkBic').value.trim(),
        iris_enabled: document.getElementById('irisEnabled').checked ? 1 : 0,
        iris_merchant_id: document.getElementById('irisMerchantId').value.trim(),
        iris_recipient_name: document.getElementById('irisRecipientName').value.trim()
      });
      if (data.status === 'success') alert('✓ ' + data.message);
      else alert('Error: ' + data.message);
    });

    async function approvePendingOrder(orderId, ref) {
      if (!confirm(`Confirm payment received for ${ref} and provision the club instance now?`)) return;
      const data = await apiCall({ action: 'approve_pending_order', order_id: orderId });
      if (data.status === 'success') {
        alert('✓ ' + data.message + '\nClub URL: ' + (data.data?.url || '') + '\nTemp Password: ' + (data.data?.admin_temp_pass || ''));
        location.reload();
      } else {
        alert('Error: ' + data.message);
      }
    }

    async function cancelPendingOrder(orderId) {
      if (!confirm('Cancel this pending deposit order?')) return;
      const data = await apiCall({ action: 'cancel_pending_order', order_id: orderId });
      if (data.status === 'success') location.reload();
      else alert('Error: ' + data.message);
    }

    // 12. SMTP Transactional Email Settings & Test Dispatch
    document.getElementById('btnSaveSmtpSettings').addEventListener('click', async () => {
      const fb = document.getElementById('smtpFeedback');
      const data = await apiCall({
        action: 'update_smtp_settings',
        smtp_enabled: document.getElementById('smtpEnabled').checked ? 1 : 0,
        smtp_host: document.getElementById('smtpHost').value.trim(),
        smtp_port: parseInt(document.getElementById('smtpPort').value, 10) || 587,
        smtp_encryption: document.getElementById('smtpEncryption').value,
        smtp_user: document.getElementById('smtpUser').value.trim(),
        smtp_pass: document.getElementById('smtpPass').value,
        smtp_from_email: document.getElementById('smtpFromEmail').value.trim(),
        smtp_from_name: document.getElementById('smtpFromName').value.trim()
      });
      fb.style.display = 'block';
      fb.style.background = data.status === 'success' ? 'rgba(16,185,129,0.14)' : 'rgba(239,68,68,0.14)';
      fb.style.border = data.status === 'success' ? '1px solid rgba(16,185,129,0.35)' : '1px solid rgba(239,68,68,0.35)';
      fb.style.color = data.status === 'success' ? '#34d399' : '#f87171';
      fb.textContent = (data.status === 'success' ? '✓ ' : '✕ ') + data.message;
    });

    document.getElementById('btnSendTestEmail').addEventListener('click', async () => {
      const fb = document.getElementById('smtpFeedback');
      const recipient = document.getElementById('smtpTestRecipient').value.trim();
      const data = await apiCall({ action: 'send_test_email', recipient });
      fb.style.display = 'block';
      fb.style.background = data.status === 'success' ? 'rgba(56,189,248,0.14)' : 'rgba(239,68,68,0.14)';
      fb.style.border = data.status === 'success' ? '1px solid rgba(56,189,248,0.35)' : '1px solid rgba(239,68,68,0.35)';
      fb.style.color = data.status === 'success' ? '#7dd3fc' : '#f87171';
      fb.textContent = (data.status === 'success' ? '✓ ' : '✕ ') + data.message;
    });

    // 13. Responsive Mobile Drawer
    (function() {
      const sb = document.getElementById('adminSidebar');
      const bd = document.getElementById('adminSidebarBackdrop');
      const btn = document.getElementById('adminMobileToggle');
      if (!sb || !bd || !btn) return;
      const closeMenu = () => { sb.classList.remove('open'); bd.classList.remove('show'); };
      btn.addEventListener('click', () => {
        sb.classList.toggle('open');
        bd.classList.toggle('show');
      });
      bd.addEventListener('click', closeMenu);
      sb.querySelectorAll('a.nav-item').forEach(a => a.addEventListener('click', closeMenu));
    })();

    // 14. Live Demo Sandbox Settings & Manual Reset
    document.getElementById('btnSaveDemoSettings')?.addEventListener('click', async () => {
      const fb = document.getElementById('demoFeedback');
      const data = await apiCall({
        action: 'update_demo_settings',
        demo_enabled: document.getElementById('demoEnabledChk').checked ? 1 : 0,
        demo_reset_hours: parseInt(document.getElementById('demoResetHours').value, 10) || 24,
        demo_admin_email: document.getElementById('demoAdminEmail').value.trim(),
        demo_admin_password: document.getElementById('demoAdminPassword').value,
        demo_user_email: document.getElementById('demoUserEmail').value.trim(),
        demo_user_password: document.getElementById('demoUserPassword').value
      });
      fb.style.display = 'block';
      fb.style.background = data.status === 'success' ? 'rgba(16,185,129,0.14)' : 'rgba(239,68,68,0.14)';
      fb.style.border = data.status === 'success' ? '1px solid rgba(16,185,129,0.35)' : '1px solid rgba(239,68,68,0.35)';
      fb.style.color = data.status === 'success' ? '#34d399' : '#f87171';
      fb.textContent = (data.status === 'success' ? '✓ ' : '✕ ') + data.message;
      if (data.status === 'success' && data.data && data.data.next_reset_ts) {
        document.querySelectorAll('[data-demo-reset-ts]').forEach(el => el.setAttribute('data-demo-reset-ts', data.data.next_reset_ts));
      }
    });

    document.getElementById('btnResetDemoNow')?.addEventListener('click', async () => {
      if (!confirm('Reset the /demo sandbox database and re-seed fresh sample club data now?')) return;
      const fb = document.getElementById('demoFeedback');
      const data = await apiCall({ action: 'reset_demo_now' });
      fb.style.display = 'block';
      fb.style.background = data.status === 'success' ? 'rgba(245,158,11,0.14)' : 'rgba(239,68,68,0.14)';
      fb.style.border = data.status === 'success' ? '1px solid rgba(245,158,11,0.35)' : '1px solid rgba(239,68,68,0.35)';
      fb.style.color = data.status === 'success' ? '#fbbf24' : '#f87171';
      fb.textContent = (data.status === 'success' ? '✓ ' : '✕ ') + data.message;
      if (data.status === 'success' && data.data && data.data.next_reset_ts) {
        document.querySelectorAll('[data-demo-reset-ts]').forEach(el => el.setAttribute('data-demo-reset-ts', data.data.next_reset_ts));
      }
    });
  </script>
  <?= saas_demo_countdown_script() ?>

  <!-- Package CRUD Modal -->
  <div id="packageModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.82); z-index:99999; align-items:center; justify-content:center; padding:20px;">
    <div style="background:#151922; border:1px solid rgba(245,158,11,0.35); border-radius:16px; width:100%; max-width:620px; padding:24px; max-height:90vh; overflow-y:auto;">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
        <h3 id="pkgModalTitle" style="margin:0; color:#f2b134; font-family:'Outfit',sans-serif;">Member Package</h3>
        <button onclick="document.getElementById('packageModal').style.display='none'" style="background:none; border:none; color:#94a3b8; font-size:1.5rem; cursor:pointer;">&times;</button>
      </div>
      <input type="hidden" id="pkgId" value="0">
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:12px;">
        <div><label style="font-size:0.75rem; color:#94a3b8;">Slug</label><input id="pkgSlug" placeholder="crete-75" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Max Members</label><input id="pkgMaxMembers" type="number" min="1" value="50" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Name (EN)</label><input id="pkgNameEn" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Name (EL)</label><input id="pkgNameEl" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Monthly EUR</label><input id="pkgMonthlyEur" type="number" step="0.01" min="0" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Annual EUR</label><input id="pkgAnnualEur" type="number" step="0.01" min="0" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Badge (EN)</label><input id="pkgBadgeEn" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Badge (EL)</label><input id="pkgBadgeEl" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Description (EN)</label><input id="pkgDescEn" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Description (EL)</label><input id="pkgDescEl" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Sort Order</label><input id="pkgSortOrder" type="number" value="35" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div style="display:flex; gap:14px; align-items:center; padding-top:16px;">
          <label style="font-size:0.82rem;"><input type="checkbox" id="pkgIsPopular"> Popular</label>
          <label style="font-size:0.82rem;"><input type="checkbox" id="pkgIsActive" checked> Active</label>
        </div>
      </div>
      <div style="margin-bottom:16px;">
        <label style="font-size:0.75rem; color:#94a3b8; display:block; margin-bottom:6px;">Default Included Modules</label>
        <div style="display:flex; flex-wrap:wrap; gap:10px; font-size:0.82rem;">
          <label><input type="checkbox" class="pkg-mod-cb" value="core" checked> core</label>
          <label><input type="checkbox" class="pkg-mod-cb" value="live_radar"> live_radar</label>
          <label><input type="checkbox" class="pkg-mod-cb" value="treasury"> treasury</label>
          <label><input type="checkbox" class="pkg-mod-cb" value="academy"> academy</label>
          <label><input type="checkbox" class="pkg-mod-cb" value="inventory"> inventory</label>
          <label><input type="checkbox" class="pkg-mod-cb" value="domain"> domain</label>
        </div>
      </div>
      <div style="display:flex; justify-content:flex-end; gap:10px;">
        <button class="btn-admin" onclick="document.getElementById('packageModal').style.display='none'">Cancel</button>
        <button class="btn-admin btn-admin-primary" onclick="savePackageForm()">💾 Save Package</button>
      </div>
    </div>
  </div>

  <!-- Add-On Plugin CRUD Modal -->
  <div id="addonModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.82); z-index:99999; align-items:center; justify-content:center; padding:20px;">
    <div style="background:#151922; border:1px solid rgba(245,158,11,0.35); border-radius:16px; width:100%; max-width:540px; padding:24px;">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
        <h3 id="addonModalTitle" style="margin:0; color:#f2b134; font-family:'Outfit',sans-serif;">Plugin Add-On</h3>
        <button onclick="document.getElementById('addonModal').style.display='none'" style="background:none; border:none; color:#94a3b8; font-size:1.5rem; cursor:pointer;">&times;</button>
      </div>
      <input type="hidden" id="addonId" value="0">
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px;">
        <div><label style="font-size:0.75rem; color:#94a3b8;">Module Key</label><input id="addonKey" placeholder="gps_telemetry" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Icon Emoji</label><input id="addonIcon" value="🔌" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Name (EN)</label><input id="addonNameEn" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Name (EL)</label><input id="addonNameEl" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Desc (EN)</label><input id="addonDescEn" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Desc (EL)</label><input id="addonDescEl" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Monthly EUR</label><input id="addonMonthlyEur" type="number" step="0.01" min="0" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Sort Order</label><input id="addonSortOrder" type="number" value="30" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      </div>
      <label style="font-size:0.84rem; display:block; margin-bottom:16px;"><input type="checkbox" id="addonIsActive" checked> Active &amp; Visible in Portal</label>
      <div style="display:flex; justify-content:flex-end; gap:10px;">
        <button class="btn-admin" onclick="document.getElementById('addonModal').style.display='none'">Cancel</button>
        <button class="btn-admin btn-admin-primary" onclick="saveAddonForm()">💾 Save Add-On</button>
      </div>
    </div>
  </div>

  <!-- Live GPS Tier CRUD Modal -->
  <div id="gpsTierModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.82); z-index:99999; align-items:center; justify-content:center; padding:20px;">
    <div style="background:#151922; border:1px solid rgba(56,189,248,0.4); border-radius:16px; width:100%; max-width:560px; padding:24px; max-height:90vh; overflow-y:auto;">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
        <h3 id="gpsModalTitle" style="margin:0; color:#38bdf8; font-family:'Outfit',sans-serif;">Live GPS Tier</h3>
        <button onclick="document.getElementById('gpsTierModal').style.display='none'" style="background:none; border:none; color:#94a3b8; font-size:1.5rem; cursor:pointer;">&times;</button>
      </div>
      <input type="hidden" id="gpsId" value="0">
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px;">
        <div><label style="font-size:0.75rem; color:#94a3b8;">Slug</label><input id="gpsSlug" placeholder="gps-20" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Max Live GPS Riders</label><input id="gpsMaxRadar" type="number" min="1" value="20" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Name (EN)</label><input id="gpsNameEn" placeholder="GPS 20 Slots" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Name (EL)</label><input id="gpsNameEl" placeholder="GPS 20 Θέσεις" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Desc (EN)</label><input id="gpsDescEn" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Desc (EL)</label><input id="gpsDescEl" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Monthly EUR</label><input id="gpsMonthlyEur" type="number" step="0.01" min="0" value="18" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Annual EUR</label><input id="gpsAnnualEur" type="number" step="0.01" min="0" value="180" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Sort Order</label><input id="gpsSortOrder" type="number" value="30" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div style="display:flex; align-items:center; padding-top:16px;"><label style="font-size:0.84rem;"><input type="checkbox" id="gpsIsActive" checked> Active &amp; Visible</label></div>
      </div>
      <div style="display:flex; justify-content:flex-end; gap:10px;">
        <button class="btn-admin" onclick="document.getElementById('gpsTierModal').style.display='none'">Cancel</button>
        <button class="btn-admin btn-admin-primary" onclick="saveGpsTierForm()">💾 Save GPS Tier</button>
      </div>
    </div>
  </div>

  <!-- Promo Coupon Modal -->
  <div id="couponModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.82); z-index:99999; align-items:center; justify-content:center; padding:20px;">
    <div style="background:#151922; border:1px solid rgba(245,158,11,0.35); border-radius:16px; width:100%; max-width:540px; padding:24px;">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
        <h3 id="couponModalTitle" style="margin:0; color:#f2b134; font-family:'Outfit',sans-serif;">Create Promo Coupon</h3>
        <button type="button" onclick="document.getElementById('couponModal').style.display='none'" style="background:none; border:none; color:#94a3b8; font-size:1.3rem; cursor:pointer;">&times;</button>
      </div>
      <input type="hidden" id="cpId" value="0">
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px;">
        <div>
          <label style="font-size:0.75rem; color:#94a3b8;">Coupon Code</label>
          <input id="cpCode" placeholder="e.g. WELCOME20 or GIFT100" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px; text-transform:uppercase; font-family:monospace;">
        </div>
        <div>
          <label style="font-size:0.75rem; color:#94a3b8;">Coupon Type</label>
          <select id="cpType" onchange="syncCouponTypeFields()" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
            <option value="percent">Percentage Discount (%)</option>
            <option value="fixed">Fixed Price Voucher (€)</option>
            <option value="free_module">Free Add-On / GPS Module</option>
          </select>
        </div>
        <div id="cpPctWrap">
          <label style="font-size:0.75rem; color:#94a3b8;">Discount Percent (1–100%)</label>
          <input id="cpPct" type="number" min="1" max="100" value="20" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
        </div>
        <div id="cpEurWrap" style="display:none;">
          <label style="font-size:0.75rem; color:#94a3b8;">Fixed Credit Amount (EUR)</label>
          <input id="cpEur" type="number" step="0.01" min="0.50" value="100" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
        </div>
        <div id="cpModWrap" style="display:none;">
          <label style="font-size:0.75rem; color:#94a3b8;">Free Module / GPS Pack</label>
          <select id="cpMod" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
            <?php foreach ($addons as $ad): if ($ad['module_key'] === 'radar') continue; ?>
              <option value="<?= htmlspecialchars($ad['module_key']) ?>"><?= htmlspecialchars($ad['icon'] . ' ' . $ad['name_en']) ?> (€<?= number_format($ad['monthly_eur'], 2) ?>/mo)</option>
            <?php endforeach; ?>
            <?php foreach ($gpsTiers as $gt): ?>
              <option value="<?= htmlspecialchars($gt['slug']) ?>">📡 <?= htmlspecialchars($gt['name_en']) ?> (€<?= number_format($gt['monthly_eur'], 2) ?>/mo)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label style="font-size:0.75rem; color:#94a3b8;">Billing Cycle Scope</label>
          <select id="cpCycle" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
            <option value="all">All Cycles (Monthly &amp; Annual)</option>
            <option value="monthly">Monthly Only</option>
            <option value="annual">Annual Only</option>
          </select>
        </div>
        <div>
          <label style="font-size:0.75rem; color:#94a3b8;">Max Uses (0 = Unlimited)</label>
          <input id="cpMaxUses" type="number" min="0" value="0" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
        </div>
        <div>
          <label style="font-size:0.75rem; color:#94a3b8;">Min Order Amount (EUR, 0 = None)</label>
          <input id="cpMinEur" type="number" step="0.01" min="0" value="0" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
        </div>
        <div>
          <label style="font-size:0.75rem; color:#94a3b8;">Expires On (Optional)</label>
          <input id="cpExpires" type="date" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
        </div>
        <div>
          <label style="font-size:0.75rem; color:#94a3b8;">Description / Note</label>
          <input id="cpDesc" placeholder="e.g. Launch Partner €100 Credit" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
        </div>
        <div style="display:flex; align-items:center; padding-top:14px;">
          <label style="font-size:0.84rem;"><input type="checkbox" id="cpIsActive" checked> Active &amp; Redeemable</label>
        </div>
      </div>
      <div style="display:flex; justify-content:flex-end; gap:10px;">
        <button class="btn-admin" onclick="document.getElementById('couponModal').style.display='none'">Cancel</button>
        <button class="btn-admin btn-admin-primary" onclick="saveCouponForm()">💾 Save Coupon</button>
      </div>
    </div>
  </div>

  <!-- Create Customer Club Modal -->
  <div id="createTenantModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.82); z-index:99999; align-items:center; justify-content:center; padding:20px;">
    <div style="background:#151922; border:1px solid rgba(245,158,11,0.35); border-radius:16px; width:100%; max-width:480px; padding:24px;">
      <h3 style="margin:0 0 14px; color:#f2b134; font-family:'Outfit',sans-serif;">Provision New Customer Club</h3>
      <div style="display:grid; gap:10px; margin-bottom:16px;">
        <div><label style="font-size:0.75rem; color:#94a3b8;">Club Name</label><input id="newTenantName" placeholder="Crete Riders MC" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Folder Slug (<?= htmlspecialchars(SAAS_ROOT_DOMAIN) ?>/...)</label><input id="newTenantSlug" placeholder="creteriders" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Admin Email</label><input id="newTenantEmail" type="email" placeholder="captain@creteriders.gr" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
          <div>
            <label style="font-size:0.75rem; color:#94a3b8;">Member Package</label>
            <select id="newTenantPlan" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
              <?php foreach ($packages as $pkg): ?>
                <option value="<?= htmlspecialchars($pkg['slug']) ?>"><?= htmlspecialchars($pkg['name_en']) ?> (€<?= number_format($pkg['monthly_eur'], 0) ?>/mo)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label style="font-size:0.75rem; color:#94a3b8;">Max Members Override (Optional)</label>
            <input id="newTenantMaxMembers" type="number" min="0" placeholder="Auto from package" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
          </div>
        </div>
        <div>
          <label style="font-size:0.75rem; color:#94a3b8;">Live GPS Tier (Operations)</label>
          <select id="newTenantGpsTier" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
            <option value="">Off (Static GPX Only — €0)</option>
            <?php foreach ($gpsTiers as $gt): ?>
              <option value="<?= htmlspecialchars($gt['slug']) ?>"><?= htmlspecialchars($gt['name_en']) ?> (<?= (int)$gt['max_radar_riders'] ?> GPS — +€<?= number_format($gt['monthly_eur'], 0) ?>/mo)</option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div style="display:flex; justify-content:flex-end; gap:10px;">
        <button class="btn-admin" onclick="document.getElementById('createTenantModal').style.display='none'">Cancel</button>
        <button class="btn-admin btn-admin-primary" onclick="submitCreateTenant()">⚡ Provision Club</button>
      </div>
    </div>
  </div>

  <!-- Edit Customer Modal -->
  <div id="editTenantModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.82); z-index:99999; align-items:center; justify-content:center; padding:20px;">
    <div style="background:#151922; border:1px solid rgba(245,158,11,0.35); border-radius:16px; width:100%; max-width:520px; padding:24px;">
      <h3 style="margin:0 0 14px; color:#f2b134; font-family:'Outfit',sans-serif;">Edit Customer Club</h3>
      <input type="hidden" id="editTenantId">
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:16px;">
        <div><label style="font-size:0.75rem; color:#94a3b8;">Club Name</label><input id="editTenantName" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Admin Email</label><input id="editTenantEmail" type="email" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div>
          <label style="font-size:0.75rem; color:#94a3b8;">Member Package</label>
          <select id="editTenantPlan" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
            <?php foreach ($packages as $pkg): ?>
              <option value="<?= htmlspecialchars($pkg['slug']) ?>"><?= htmlspecialchars($pkg['name_en']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Max Active Members</label><input id="editTenantMaxMembers" type="number" min="1" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div>
          <label style="font-size:0.75rem; color:#94a3b8;">Live GPS Tier</label>
          <select id="editTenantGpsTier" onchange="if(this.value && this.value!=='custom'){var o=this.selectedOptions[0];document.getElementById('editTenantMaxRadar').value=o.dataset.max||'0';}else if(!this.value){document.getElementById('editTenantMaxRadar').value='0';}" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
            <option value="" data-max="0">GPS Off (0 slots)</option>
            <?php foreach ($gpsTiers as $gt): ?>
              <option value="<?= htmlspecialchars($gt['slug']) ?>" data-max="<?= (int)$gt['max_radar_riders'] ?>"><?= htmlspecialchars($gt['name_en']) ?> (<?= (int)$gt['max_radar_riders'] ?>)</option>
            <?php endforeach; ?>
            <option value="custom">Custom Slot Count</option>
          </select>
        </div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Max Live GPS Slots</label><input id="editTenantMaxRadar" type="number" min="0" value="0" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div>
          <label style="font-size:0.75rem; color:#94a3b8;">Status</label>
          <select id="editTenantStatus" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
            <option value="active">Active</option>
            <option value="grace_period">Grace Period</option>
            <option value="suspended">Suspended</option>
            <option value="archived">Archived</option>
          </select>
        </div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Grace Days</label><input id="editTenantGrace" type="number" min="1" max="90" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      </div>
      <div style="margin-bottom:16px;"><label style="font-size:0.75rem; color:#94a3b8;">Custom White-Label Domain (Optional)</label><input id="editTenantCustomDomain" placeholder="riders.myclub.gr" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div style="display:flex; justify-content:flex-end; gap:10px;">
        <button class="btn-admin" onclick="document.getElementById('editTenantModal').style.display='none'">Cancel</button>
        <button class="btn-admin btn-admin-primary" onclick="submitEditTenant()">💾 Save Customer</button>
      </div>
    </div>
  </div>

  <!-- Record Manual Payment Modal -->
  <div id="recordInvoiceModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.82); z-index:99999; align-items:center; justify-content:center; padding:20px;">
    <div style="background:#151922; border:1px solid rgba(245,158,11,0.35); border-radius:16px; width:100%; max-width:440px; padding:24px;">
      <h3 style="margin:0 0 14px; color:#f2b134; font-family:'Outfit',sans-serif;">Record Customer Payment</h3>
      <div style="display:grid; gap:10px; margin-bottom:16px;">
        <div>
          <label style="font-size:0.75rem; color:#94a3b8;">Customer Club</label>
          <select id="invTenantId" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
            <?php foreach ($tenants as $tn): ?>
              <option value="<?= (int)$tn['id'] ?>"><?= htmlspecialchars($tn['club_name']) ?> (<?= htmlspecialchars($tn['slug']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Amount (EUR)</label><input id="invAmountEur" type="number" step="0.01" value="39.00" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
        <div>
          <label style="font-size:0.75rem; color:#94a3b8;">Gateway</label>
          <select id="invGateway" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
            <option value="manual">Manual / Bank Transfer</option>
            <option value="stripe">Stripe</option>
            <option value="paypal">PayPal</option>
            <option value="iris">IRIS QR</option>
            <option value="apple_pay">Apple Pay</option>
            <option value="google_pay">Google Pay</option>
          </select>
        </div>
        <div>
          <label style="font-size:0.75rem; color:#94a3b8;">Status</label>
          <select id="invStatus" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
            <option value="paid">Paid (Also Activates Club)</option>
            <option value="open">Open / Pending</option>
          </select>
        </div>
        <div><label style="font-size:0.75rem; color:#94a3b8;">Reference / Transaction ID</label><input id="invRef" placeholder="BANK-2026-001" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      </div>
      <div style="display:flex; justify-content:flex-end; gap:10px;">
        <button class="btn-admin" onclick="document.getElementById('recordInvoiceModal').style.display='none'">Cancel</button>
        <button class="btn-admin btn-admin-primary" onclick="submitRecordInvoice()">💳 Record Invoice</button>
      </div>
    </div>
  </div>

  <!-- Dunning Automation Results Modal -->
  <div id="dunningModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.85); backdrop-filter:blur(6px); z-index:99999; align-items:center; justify-content:center; padding:20px;">
    <div style="background:#151922; border:1px solid rgba(245,158,11,0.3); border-radius:16px; width:100%; max-width:680px; max-height:90vh; display:flex; flex-direction:column; overflow:hidden; box-shadow:0 25px 60px rgba(0,0,0,0.7);">
      
      <!-- Modal Header -->
      <div style="padding:18px 24px; border-bottom:1px solid rgba(255,255,255,0.08); display:flex; justify-content:space-between; align-items:center; background:#10131a;">
        <div style="display:flex; align-items:center; gap:10px;">
          <span style="font-size:1.4rem;">⚡</span>
          <h3 style="margin:0; font-family:'Outfit',sans-serif; color:#f2b134; font-size:1.2rem;">Dunning &amp; Grace Period Engine Report</h3>
        </div>
        <button onclick="closeDunningModal()" style="background:none; border:none; color:var(--text-muted); font-size:1.5rem; cursor:pointer;">&times;</button>
      </div>

      <!-- Modal Body -->
      <div style="padding:24px; overflow-y:auto; flex:1;">
        <!-- KPI Row -->
        <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:12px; margin-bottom:20px;">
          <div style="background:#0c0e14; border:1px solid rgba(255,255,255,0.06); padding:12px; border-radius:10px; text-align:center;">
            <div style="font-size:0.75rem; color:var(--text-dim); text-transform:uppercase;">Evaluated</div>
            <div id="dunningEvaluated" style="font-size:1.4rem; font-weight:bold; color:var(--text-main);">0</div>
          </div>
          <div style="background:#0c0e14; border:1px solid rgba(255,255,255,0.06); padding:12px; border-radius:10px; text-align:center;">
            <div style="font-size:0.75rem; color:var(--text-dim); text-transform:uppercase;">In Grace</div>
            <div id="dunningGrace" style="font-size:1.4rem; font-weight:bold; color:var(--warning);">0</div>
          </div>
          <div style="background:#0c0e14; border:1px solid rgba(255,255,255,0.06); padding:12px; border-radius:10px; text-align:center;">
            <div style="font-size:0.75rem; color:var(--text-dim); text-transform:uppercase;">Suspended</div>
            <div id="dunningSuspended" style="font-size:1.4rem; font-weight:bold; color:#ef4444;">0</div>
          </div>
        </div>

        <div style="font-size:0.8rem; color:var(--text-dim); margin-bottom:8px;">Execution Timestamp: <span id="dunningTime" style="color:var(--text-main); font-weight:600;">-</span></div>

        <!-- Terminal Console Output -->
        <div style="font-size:0.8rem; font-weight:600; color:var(--accent-amber); margin-bottom:6px;">Daemon Console Output:</div>
        <pre id="dunningLogs" style="background:#080a0d; border:1px solid rgba(255,255,255,0.08); border-radius:8px; padding:14px; font-family:'Courier New', monospace; font-size:0.82rem; color:#10b981; line-height:1.5; max-height:260px; overflow-y:auto; white-space:pre-wrap; margin:0;"></pre>
      </div>

      <!-- Modal Footer -->
      <div style="padding:14px 24px; border-top:1px solid rgba(255,255,255,0.08); background:#10131a; display:flex; justify-content:flex-end;">
        <button class="btn-admin btn-admin-primary" onclick="closeDunningModal()">Close &amp; Refresh Dashboard</button>
      </div>

    </div>
  </div>

</body>
</html>
