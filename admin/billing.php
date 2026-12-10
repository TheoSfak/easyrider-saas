<?php
/**
 * EasyRide Clubs SaaS — Billing, Pending Bank/IRIS Deposits & Invoices Ledger
 * Pure PHP & Native MySQL
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$tenants = $db->query("SELECT id, club_name, slug FROM saas_tenants ORDER BY club_name ASC")->fetchAll();
$pendingOrders = $db->query("SELECT * FROM saas_pending_orders WHERE status = 'pending' ORDER BY id DESC")->fetchAll();

$totalCollectedEur = ((int)$db->query("SELECT COALESCE(SUM(amount_cents), 0) FROM saas_invoices WHERE status = 'paid'")->fetchColumn()) / 100;
$openInvoicesEur   = ((int)$db->query("SELECT COALESCE(SUM(amount_cents), 0) FROM saas_invoices WHERE status = 'open'")->fetchColumn()) / 100;
$pendingSumCents   = 0;
foreach ($pendingOrders as $po) {
    $pendingSumCents += (int)($po['amount_cents'] ?? 0);
}

// Filterable Invoices Query
$invFilterClub    = (int)($_GET['inv_club'] ?? 0);
$invFilterGateway = trim((string)($_GET['inv_gateway'] ?? ''));
$invFilterStatus  = trim((string)($_GET['inv_status'] ?? ''));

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

$pageTitle = 'Billing & Invoices';
$pageSubtitle = 'Approve pending SEPA/IRIS transfers, audit transactions & record manual payments';
$activeNav = 'billing';
$sectionPills = [
    ['href' => '#pending-orders', 'icon' => '🏦', 'label' => 'Pending Approvals (' . count($pendingOrders) . ')'],
    ['href' => '#invoices',       'icon' => '💳', 'label' => 'Invoices Ledger (' . count($invoices) . ')'],
];

require __DIR__ . '/includes/layout_start.php';
?>

<div class="kpi-grid" style="grid-template-columns:repeat(auto-fit, minmax(190px, 1fr));">
  <div class="kpi-card">
    <div class="kpi-label">Collected Payments</div>
    <div class="kpi-val" style="color:var(--success);">€<?= number_format($totalCollectedEur, 2) ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Pending Bank / IRIS</div>
    <div class="kpi-val" style="color:<?= count($pendingOrders) > 0 ? 'var(--warning)' : 'var(--text-muted)' ?>;">
      <?= count($pendingOrders) ?> <span style="font-size:0.95rem; color:var(--text-dim);">(€<?= number_format($pendingSumCents / 100, 2) ?>)</span>
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Open Invoices</div>
    <div class="kpi-val" style="color:#38bdf8;">€<?= number_format($openInvoicesEur, 2) ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Showing Records</div>
    <div class="kpi-val" style="color:var(--text-main);"><?= count($invoices) ?></div>
  </div>
</div>

<!-- Pending Bank Deposits & Orders Approval Queue -->
<section class="data-card" id="pending-orders" style="margin-bottom:28px; border-color:<?= count($pendingOrders) > 0 ? 'rgba(245,158,11,0.45)' : 'var(--border-color)' ?>;">
  <div class="data-header">
    <div>
      <div class="data-title">🏦 Pending Bank Deposits &amp; IRIS Approvals (<?= count($pendingOrders) ?>)</div>
      <span style="font-size:0.8rem; color:var(--text-dim);">Confirm cleared bank or Greek IRIS transfers to provision the club database and activate access immediately.</span>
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
          <tr><td colspan="7" style="text-align:center; color:var(--text-dim); padding:20px;">No pending bank or IRIS deposits waiting for approval.</td></tr>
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
<section class="data-card" id="invoices">
  <div class="data-header" style="flex-wrap:wrap; gap:12px;">
    <div>
      <div class="data-title">💳 Payments &amp; Invoices Ledger</div>
      <span style="font-size:0.8rem; color:var(--success);">Filterable payment history + manual invoice recording</span>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
      <form method="GET" action="billing.php#invoices" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin:0;">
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
          <a href="billing.php#invoices" class="btn-admin" style="padding:6px 10px; text-decoration:none;">Reset</a>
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
              <td>
                <strong><?= htmlspecialchars($inv['club_name'] ?? $inv['club_name_snapshot'] ?? 'Purged Club') ?></strong>
                <?php if (empty($inv['tenant_id'])): ?>
                  <span style="font-size:0.7rem; color:var(--text-dim);"> (purged)</span>
                <?php endif; ?>
              </td>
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
      <button type="button" class="btn-admin" onclick="document.getElementById('recordInvoiceModal').style.display='none'">Cancel</button>
      <button type="button" class="btn-admin btn-admin-primary" onclick="submitRecordInvoice()">💳 Record Invoice</button>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
