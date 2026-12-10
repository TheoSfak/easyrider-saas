<?php
/**
 * EasyRide Clubs SaaS — Superadmin System Health & Database Diagnostics
 * Pure PHP & Native MySQL
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$masterDb = $db;

// 1. System checks
$phpVersion = PHP_VERSION;
$pdoMysqlLoaded = extension_loaded('pdo_mysql');
$diskFree = disk_free_space(__DIR__);
$diskFreeMb = round($diskFree / 1024 / 1024, 2);

// Check Hostinger / MySQL provisioning capabilities (CREATE DATABASE grant vs DB pool vs Auto Prefix)
saas_ensure_db_pool_table($masterDb);
saas_ensure_tenant_prefix_column($masterDb);
$canCreateDb = saas_mysql_can_create_db($masterDb);

$poolRows = $masterDb->query("
    SELECT `id`, `db_name`, `db_user`, `status`, `assigned_slug`, `assigned_at`
    FROM `saas_db_pool`
    ORDER BY `status` ASC, `id` ASC
")->fetchAll() ?: [];

$poolAvailable = 0;
foreach ($poolRows as $pr) {
    if (($pr['status'] ?? '') === 'available') {
        $poolAvailable++;
    }
}

// 2. Fetch all tenants
$stmt = $masterDb->query("SELECT * FROM saas_tenants ORDER BY id ASC");
$tenants = $stmt->fetchAll();

$diagnostics = [];
$totalHealthy = 0;
$totalIssues = 0;

foreach ($tenants as $t) {
    $tPrefix = saas_tenant_table_prefix($t);
    $isOk = false;
    $errorMsg = null;
    $tableCount = 0;
    $userCount = 0;

    try {
        $tPdo = saas_open_tenant_pdo($t);
        if ($tPrefix !== '') {
            $like = saas_escape_like($tPrefix) . '%';
            $tables = $tPdo->query("SHOW TABLES LIKE " . $tPdo->quote($like))->fetchAll(PDO::FETCH_COLUMN);
        } else {
            $tables = $tPdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        }
        $tableCount = count($tables);

        $users = $tPdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
        $userCount = (int)$users;
        $isOk = true;
        $totalHealthy++;
    } catch (PDOException $e) {
        $errorMsg = $e->getMessage();
        $totalIssues++;
    }

    $diagnostics[] = [
        'tenant'       => $t,
        'table_prefix' => $tPrefix,
        'is_healthy'   => $isOk,
        'table_count'  => $tableCount,
        'user_count'   => $userCount,
        'error'        => $errorMsg,
    ];
}

$pageTitle = 'System Health & DB';
$pageSubtitle = 'PHP runtime telemetry, Hostinger DB Pool Manager & tenant vault integrity checks';
$activeNav = 'health';
$sectionPills = [
    ['href' => '#health-kpis', 'icon' => '🩺', 'label' => 'Telemetry Overview'],
    ['href' => '#db-pool',     'icon' => '🗄️', 'label' => 'Hostinger DB Pool (' . $poolAvailable . ' free)'],
    ['href' => '#vault-audit', 'icon' => '🔐', 'label' => 'Club Vault Integrity (' . $totalHealthy . '/' . count($tenants) . ')'],
];
$extraHeadHtml = '<style>
  .health-ok { color: #10b981; font-weight: bold; }
  .health-err { color: #ef4444; font-weight: bold; }
  .stat-pill { display: inline-block; padding: 4px 10px; border-radius: 6px; font-size: 0.8rem; background: rgba(255,255,255,0.06); margin-right: 6px; }
</style>';

require __DIR__ . '/includes/layout_start.php';
?>

<!-- Environment KPI Grid -->
<div class="kpi-grid" id="health-kpis">
  <div class="kpi-card">
    <div class="kpi-label">Runtime Engine</div>
    <div class="kpi-val" style="color:var(--accent-amber);"><?= htmlspecialchars($phpVersion) ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Database Connector</div>
    <div class="kpi-val" style="color:#10b981;"><?= $pdoMysqlLoaded ? 'ENABLED' : 'DISABLED' ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Free Server Disk Space</div>
    <div class="kpi-val" style="color:var(--text-main);"><?= number_format($diskFreeMb, 0) ?> MB</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Club Vaults Status</div>
    <div class="kpi-val" style="color:<?= $totalIssues === 0 ? '#10b981' : '#f59e0b' ?>;">
      <?= $totalHealthy ?> / <?= count($tenants) ?> Healthy
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Tenant DB Provisioning</div>
    <div class="kpi-val" style="font-size:1.1rem; color:#10b981;">
      <?= $canCreateDb ? 'AUTO CREATE_DB' : ($poolAvailable > 0 ? "POOL + AUTO PREFIX ({$poolAvailable} free)" : 'AUTO PREFIX MODE (Shared DB)') ?>
    </div>
  </div>
</div>

<!-- Hostinger Shared/Cloud Pre-Created DB Pool Manager -->
<section class="data-card" id="db-pool" style="margin-bottom:24px;">
  <div class="data-header">
    <div class="data-title">Hostinger DB Pool Manager (Shared / Cloud Hosting)</div>
    <span style="font-size:0.8rem; color:var(--text-dim);">
      <?= $canCreateDb
        ? 'Optional on this server (AUTO CREATE_DB is enabled)'
        : 'Optional: pre-created DBs are used first; if empty, new clubs auto-provision via isolated prefixed tables inside ' . htmlspecialchars(SAAS_DB_NAME) ?>
    </span>
  </div>

  <div style="padding:18px 22px; border-bottom:1px solid var(--border-color);">
    <form id="poolAddForm" autocomplete="off" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); gap:12px; align-items:end;">
      <div>
        <label style="display:block; font-size:0.75rem; color:var(--text-dim); margin-bottom:5px;">Pre-Created DB Name</label>
        <input type="text" id="poolDbName" name="pool_db_name" autocomplete="off" placeholder="u123456789_club01" required style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:9px 11px; border-radius:6px; font-size:0.85rem;">
      </div>
      <div>
        <label style="display:block; font-size:0.75rem; color:var(--text-dim); margin-bottom:5px;">MySQL Username</label>
        <input type="text" id="poolDbUser" name="pool_db_user" autocomplete="off" readonly onfocus="this.removeAttribute('readonly')" placeholder="u123456789_club01" required style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:9px 11px; border-radius:6px; font-size:0.85rem;">
      </div>
      <div>
        <label style="display:block; font-size:0.75rem; color:var(--text-dim); margin-bottom:5px;">MySQL Password</label>
        <input type="password" id="poolDbPass" name="pool_db_pass" autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly')" placeholder="Database password" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:9px 11px; border-radius:6px; font-size:0.85rem;">
      </div>
      <div>
        <button type="submit" class="btn-admin btn-admin-primary" id="btnAddPoolSlot" style="width:100%;">Test &amp; Add Pool DB</button>
      </div>
    </form>
    <div id="poolFeedback" style="display:none; margin-top:12px; padding:10px 14px; border-radius:8px; font-size:0.84rem; font-weight:600;"></div>
  </div>

  <div class="table-wrap">
    <table class="custom-table">
      <thead>
        <tr>
          <th>DB Name</th>
          <th>DB User</th>
          <th>Status</th>
          <th>Assigned Club</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($poolRows)): ?>
          <tr>
            <td colspan="5" style="color:var(--text-dim); text-align:center; padding:18px;">
              No pooled databases registered yet.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($poolRows as $pr): ?>
            <tr>
              <td><code><?= htmlspecialchars($pr['db_name']) ?></code></td>
              <td><code><?= htmlspecialchars($pr['db_user']) ?></code></td>
              <td>
                <span class="badge badge-<?= $pr['status'] === 'available' ? 'active' : 'grace' ?>">
                  <?= strtoupper((string)$pr['status']) ?>
                </span>
              </td>
              <td><?= $pr['assigned_slug'] ? '<code>' . htmlspecialchars((string)$pr['assigned_slug']) . '</code>' : '—' ?></td>
              <td>
                <?php if ($pr['status'] === 'available'): ?>
                  <button type="button" class="btn-admin btn-del-pool" data-id="<?= (int)$pr['id'] ?>" style="font-size:0.75rem; padding:4px 10px; color:#fca5a5; border-color:rgba(239,68,68,0.4);">Remove</button>
                <?php else: ?>
                  <span style="font-size:0.75rem; color:var(--text-dim);">In Use</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Tenants Database Integrity Table -->
<section class="data-card" id="vault-audit">
  <div class="data-header">
    <div class="data-title">Club Instance Vault Integrity Audit</div>
    <span style="font-size:0.8rem; color:var(--text-dim);">Live verification on encrypted instance vaults</span>
  </div>

  <div class="table-wrap">
    <table class="custom-table">
      <thead>
        <tr>
          <th>Club Instance</th>
          <th>Database Name</th>
          <th>Status</th>
          <th>Tables Integrity</th>
          <th>Members Enrolled</th>
          <th>Connectivity</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($diagnostics as $d):
          $t = $d['tenant'];
        ?>
          <tr>
            <td>
              <strong><?= htmlspecialchars($t['club_name']) ?></strong><br>
              <code style="font-size:0.75rem;"><?= htmlspecialchars(saas_club_display_url($t['slug'])) ?></code>
            </td>
            <td>
              <code><?= htmlspecialchars($t['db_name']) ?></code>
              <?php if (!empty($d['table_prefix'])): ?>
                <br><span class="stat-pill" style="font-size:0.72rem; color:#38bdf8;">prefix: <?= htmlspecialchars($d['table_prefix']) ?></span>
              <?php endif; ?>
            </td>
            <td>
              <span class="badge badge-<?= $t['status'] === 'active' ? 'active' : ($t['status'] === 'grace_period' ? 'grace' : 'suspended') ?>">
                <?= strtoupper($t['status']) ?>
              </span>
            </td>
            <td>
              <?php if ($d['is_healthy']): ?>
                <span class="stat-pill" style="color:#10b981;">✓ <?= (int)$d['table_count'] ?> Tables</span>
              <?php else: ?>
                <span class="health-err">✗ Unreachable</span>
              <?php endif; ?>
            </td>
            <td>
              <span class="stat-pill"><?= (int)$d['user_count'] ?> Users</span>
            </td>
            <td>
              <?php if ($d['is_healthy']): ?>
                <span class="health-ok">● Connected (OK)</span>
              <?php else: ?>
                <span class="health-err">Error: <?= htmlspecialchars($d['error']) ?></span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
