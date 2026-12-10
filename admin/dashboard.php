<?php
/**
 * EasyRide Clubs SaaS — Superadmin Master Overview
 * Pure PHP & Native MySQL
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$packages = saas_get_packages(false);
$packagesBySlug = [];
foreach ($packages as $p) {
    $packagesBySlug[$p['slug']] = $p;
}
$gpsTiers = saas_get_gps_tiers(false);
$gpsTiersBySlug = [];
foreach ($gpsTiers as $gt) {
    $gpsTiersBySlug[$gt['slug']] = $gt;
}
$addons = saas_get_addons(false);
$addonPriceMap = [];
foreach ($addons as $a) {
    $addonPriceMap[$a['module_key']] = (float)$a['monthly_eur'];
}

$tenants = $db->query("SELECT * FROM saas_tenants ORDER BY id DESC")->fetchAll();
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

$recentTenants = array_slice($tenants, 0, 5);
$recentInvoices = $db->query("
    SELECT i.*, COALESCE(t.club_name, i.club_name_snapshot, 'Purged Club') AS display_club_name
    FROM saas_invoices i
    LEFT JOIN saas_tenants t ON i.tenant_id = t.id
    ORDER BY i.id DESC
    LIMIT 5
")->fetchAll();

$pendingOrdersCount = $adminNavCounts['pending_orders'];
$couponsCount = $adminNavCounts['coupons'];
$leadsCount = $adminNavCounts['leads'];

$pageTitle = 'Master Overview';
$pageSubtitle = 'Platform KPIs, revenue telemetry & quick navigation across all Backoffice categories';
$activeNav = 'overview';

require __DIR__ . '/includes/layout_start.php';
?>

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
    <div class="kpi-val" style="color:#fff;"><?= number_format($totalMemberCapacity) ?></div>
  </div>
</div>

<?php if ($pendingOrdersCount > 0 || ($graceClubs + $suspendedClubs) > 0): ?>
<section class="data-card" style="margin-bottom:24px; border-color:rgba(245,158,11,0.45); background:linear-gradient(90deg, rgba(245,158,11,0.09) 0%, var(--bg-card) 100%);">
  <div style="padding:16px 22px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
    <div style="display:flex; align-items:center; gap:12px;">
      <span style="font-size:1.35rem;">⚠️</span>
      <div>
        <strong style="color:#fbbf24;">Attention Needed:</strong>
        <span style="color:var(--text-muted); font-size:0.86rem;">
          <?php if ($pendingOrdersCount > 0): ?>
            <strong><?= $pendingOrdersCount ?></strong> pending bank/IRIS order<?= $pendingOrdersCount === 1 ? '' : 's' ?> awaiting approval.
          <?php endif; ?>
          <?php if (($graceClubs + $suspendedClubs) > 0): ?>
            <strong><?= $graceClubs ?></strong> club<?= $graceClubs === 1 ? '' : 's' ?> in grace period, <strong><?= $suspendedClubs ?></strong> suspended.
          <?php endif; ?>
        </span>
      </div>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
      <?php if ($pendingOrdersCount > 0): ?>
        <a href="billing.php#pending-orders" class="btn-admin btn-admin-primary" style="text-decoration:none;">Review Pending Orders &rarr;</a>
      <?php endif; ?>
      <?php if (($graceClubs + $suspendedClubs) > 0): ?>
        <a href="clubs.php" class="btn-admin" style="text-decoration:none;">Manage Club Statuses &rarr;</a>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- Stats Breakdown Strip -->
<section class="data-card" style="margin-bottom:28px; padding:18px 22px;">
  <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:20px;">
    <div>
      <div style="font-size:0.78rem; text-transform:uppercase; color:var(--accent-amber); font-weight:700; margin-bottom:10px;">Clubs by Package</div>
      <div style="display:flex; flex-wrap:wrap; gap:8px;">
        <?php if (empty($planCounts)): ?>
          <span style="font-size:0.82rem; color:var(--text-dim);">No club customers provisioned yet.</span>
        <?php else: ?>
          <?php foreach ($planCounts as $pSlug => $cnt): ?>
            <span class="badge" style="background:rgba(255,255,255,0.06); color:#f8fafc; padding:6px 11px;">
              <?= htmlspecialchars($packagesBySlug[$pSlug]['name_en'] ?? ucfirst($pSlug)) ?>: <strong><?= (int)$cnt ?></strong>
            </span>
          <?php endforeach; ?>
        <?php endif; ?>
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

<!-- Categorized Backoffice Hub -->
<div style="margin-bottom:12px; display:flex; align-items:center; justify-content:space-between;">
  <h2 style="margin:0; font-family:var(--font-heading); font-size:1.05rem; color:var(--text-main);">Backoffice Categories</h2>
  <span style="font-size:0.8rem; color:var(--text-dim);">Jump directly to any management workspace</span>
</div>

<div class="category-hub-grid">
  <a href="clubs.php" class="category-hub-card">
    <div>
      <div class="category-hub-head">
        <div class="category-hub-icon">🏍️</div>
        <span class="badge badge-active"><?= $totalClubs ?> Clubs</span>
      </div>
      <div class="category-hub-title" style="margin-top:12px;">Club Customers &amp; Licensing</div>
      <div class="category-hub-desc" style="margin-top:4px;">Provision tenants, toggle Live Radar/Academy/Treasury/Inventory plugins, impersonate Club Presidents, and manage grace limits.</div>
    </div>
    <div class="category-hub-foot">
      <span>Open Clubs Directory</span>
      <span>&rarr;</span>
    </div>
  </a>

  <a href="billing.php" class="category-hub-card">
    <div>
      <div class="category-hub-head">
        <div class="category-hub-icon" style="background:rgba(16,185,129,0.12); border-color:rgba(16,185,129,0.28);">💳</div>
        <span class="badge <?= $pendingOrdersCount > 0 ? 'badge-grace' : 'badge-active' ?>">
          <?= $pendingOrdersCount > 0 ? ($pendingOrdersCount . ' Pending') : ('€' . number_format($totalCollectedEur, 0)) ?>
        </span>
      </div>
      <div class="category-hub-title" style="margin-top:12px;">Billing, Deposits &amp; Invoices</div>
      <div class="category-hub-desc" style="margin-top:4px;">Approve bank &amp; Greek IRIS wire orders, filter invoices by club or gateway, and record manual payments.</div>
    </div>
    <div class="category-hub-foot">
      <span>Open Billing Ledger</span>
      <span>&rarr;</span>
    </div>
  </a>

  <a href="catalog.php" class="category-hub-card">
    <div>
      <div class="category-hub-head">
        <div class="category-hub-icon" style="background:rgba(56,189,248,0.12); border-color:rgba(56,189,248,0.28);">📦</div>
        <span class="badge" style="background:rgba(56,189,248,0.14); color:#38bdf8;"><?= count($packages) ?> Plans &bull; <?= count($gpsTiers) ?> GPS</span>
      </div>
      <div class="category-hub-title" style="margin-top:12px;">Packages, GPS Tiers &amp; Add-Ons</div>
      <div class="category-hub-desc" style="margin-top:4px;">Configure membership tiers, Live GPS convoy slots, dynamic capacity slider pricing, and plugin add-ons.</div>
    </div>
    <div class="category-hub-foot">
      <span>Open Pricing Catalog</span>
      <span>&rarr;</span>
    </div>
  </a>

  <a href="marketing.php" class="category-hub-card">
    <div>
      <div class="category-hub-head">
        <div class="category-hub-icon" style="background:rgba(168,85,247,0.14); border-color:rgba(168,85,247,0.3);">📣</div>
        <span class="badge" style="background:rgba(168,85,247,0.14); color:#d8b4fe;"><?= $couponsCount ?> Coupons &bull; <?= $leadsCount ?> Leads</span>
      </div>
      <div class="category-hub-title" style="margin-top:12px;">Marketing Studio &amp; Coupons</div>
      <div class="category-hub-desc" style="margin-top:4px;">Manage discount vouchers, seasonal flash sales, club referral rewards, cart recovery &amp; newsletter broadcasts.</div>
    </div>
    <div class="category-hub-foot">
      <span>Open Marketing Studio</span>
      <span>&rarr;</span>
    </div>
  </a>

  <a href="gateways.php" class="category-hub-card">
    <div>
      <div class="category-hub-head">
        <div class="category-hub-icon" style="background:rgba(0,121,193,0.16); border-color:rgba(0,121,193,0.35);">🅿️</div>
        <span class="badge" style="background:rgba(255,255,255,0.06); color:#cbd5e1;">Checkout</span>
      </div>
      <div class="category-hub-title" style="margin-top:12px;">Payment Gateways &amp; Wallets</div>
      <div class="category-hub-desc" style="margin-top:4px;">Configure PayPal REST OAuth, Stripe webhooks, SEPA Bank IBAN, Greek IRIS QR, Apple Pay &amp; Google Pay.</div>
    </div>
    <div class="category-hub-foot">
      <span>Configure Gateways</span>
      <span>&rarr;</span>
    </div>
  </a>

  <a href="settings.php" class="category-hub-card">
    <div>
      <div class="category-hub-head">
        <div class="category-hub-icon" style="background:rgba(148,163,184,0.14); border-color:rgba(148,163,184,0.28);">⚙️</div>
        <span class="badge" style="background:rgba(255,255,255,0.06); color:#cbd5e1;">Core</span>
      </div>
      <div class="category-hub-title" style="margin-top:12px;">Platform, SMTP &amp; Live Demo</div>
      <div class="category-hub-desc" style="margin-top:4px;">Manage root domain, grace defaults, admin password, transactional SMTP, `/demo` sandbox &amp; email delivery logs.</div>
    </div>
    <div class="category-hub-foot">
      <span>Open System Settings</span>
      <span>&rarr;</span>
    </div>
  </a>

  <a href="health.php" class="category-hub-card">
    <div>
      <div class="category-hub-head">
        <div class="category-hub-icon" style="background:rgba(16,185,129,0.12); border-color:rgba(16,185,129,0.28);">🩺</div>
        <span class="badge badge-active">Diagnostics</span>
      </div>
      <div class="category-hub-title" style="margin-top:12px;">System Health &amp; DB Vaults</div>
      <div class="category-hub-desc" style="margin-top:4px;">Inspect PHP &amp; disk telemetry, manage the Hostinger DB pool, and audit table integrity for every club vault.</div>
    </div>
    <div class="category-hub-foot">
      <span>Inspect Infrastructure</span>
      <span>&rarr;</span>
    </div>
  </a>
</div>

<!-- Recent Activity Split -->
<div class="overview-split">
  <section class="data-card">
    <div class="data-header">
      <div class="data-title">🏍️ Recent Club Customers</div>
      <a href="clubs.php" class="btn-admin" style="text-decoration:none; font-size:0.78rem;">View All (<?= $totalClubs ?>) &rarr;</a>
    </div>
    <div class="table-wrap">
      <table class="custom-table">
        <thead>
          <tr>
            <th>Club</th>
            <th>Package</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($recentTenants)): ?>
            <tr><td colspan="4" style="text-align:center; color:var(--text-dim); padding:18px;">No clubs provisioned yet.</td></tr>
          <?php else: ?>
            <?php foreach ($recentTenants as $t):
              $statusClass = $t['status'] === 'grace_period' ? 'badge-grace' : ($t['status'] === 'suspended' ? 'badge-suspended' : 'badge-active');
            ?>
              <tr>
                <td>
                  <strong><?= htmlspecialchars($t['club_name']) ?></strong><br>
                  <code style="font-size:0.74rem;"><?= htmlspecialchars(saas_club_display_url($t['slug'])) ?></code>
                </td>
                <td><?= htmlspecialchars($packagesBySlug[$t['plan_id']]['name_en'] ?? $t['plan_id']) ?></td>
                <td><span class="badge <?= $statusClass ?>"><?= htmlspecialchars($t['status']) ?></span></td>
                <td>
                  <button type="button" class="btn-admin" style="padding:4px 8px; font-size:0.74rem;" onclick="loginAsPresident(<?= (int)$t['id'] ?>, '<?= htmlspecialchars(addslashes($t['club_name'])) ?>')">🔑 Login</button>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="data-card">
    <div class="data-header">
      <div class="data-title">💳 Latest Invoices</div>
      <a href="billing.php" class="btn-admin" style="text-decoration:none; font-size:0.78rem;">Open Billing &rarr;</a>
    </div>
    <div class="table-wrap">
      <table class="custom-table">
        <thead>
          <tr>
            <th>Invoice</th>
            <th>Club</th>
            <th>Amount</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($recentInvoices)): ?>
            <tr><td colspan="4" style="text-align:center; color:var(--text-dim); padding:18px;">No invoices recorded yet.</td></tr>
          <?php else: ?>
            <?php foreach ($recentInvoices as $inv): ?>
              <tr>
                <td>
                  <code>#INV-<?= (int)$inv['id'] ?></code><br>
                  <span style="font-size:0.72rem; color:var(--text-dim); text-transform:uppercase;"><?= htmlspecialchars($inv['payment_gateway']) ?></span>
                </td>
                <td>
                  <?= htmlspecialchars($inv['display_club_name']) ?>
                  <?php if (empty($inv['tenant_id'])): ?>
                    <span style="font-size:0.7rem; color:var(--text-dim);"> (purged)</span>
                  <?php endif; ?>
                </td>
                <td style="font-weight:700;">€<?= number_format($inv['amount_cents'] / 100, 2) ?></td>
                <td><span class="badge <?= $inv['status'] === 'paid' ? 'badge-active' : ($inv['status'] === 'open' ? 'badge-grace' : 'badge-suspended') ?>"><?= htmlspecialchars($inv['status']) ?></span></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
