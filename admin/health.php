<?php
/**
 * EasyRide Clubs SaaS — Superadmin System Health & Database Diagnostics
 * Pure PHP & Native MySQL
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
saas_require_admin_login();

require_once __DIR__ . '/../saas/config.php';

$masterDb = get_saas_master_db();

// 1. System checks
$phpVersion = PHP_VERSION;
$pdoMysqlLoaded = extension_loaded('pdo_mysql');
$diskFree = disk_free_space(__DIR__);
$diskFreeMb = round($diskFree / 1024 / 1024, 2);

// Check Hostinger / MySQL provisioning capabilities (CREATE DATABASE grant vs DB pool)
$canCreateDb = false;
try {
    $grants = $masterDb->query("SHOW GRANTS FOR CURRENT_USER()")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($grants as $g) {
        if (stripos($g, 'ALL PRIVILEGES ON *.*') !== false || stripos($g, 'CREATE ON *.*') !== false || stripos($g, 'GRANT CREATE,') !== false) {
            $canCreateDb = true;
            break;
        }
    }
} catch (Throwable $ignore) {
    $canCreateDb = false;
}

$poolAvailable = 0;
try {
    $poolAvailable = (int)$masterDb->query("SELECT COUNT(*) FROM `saas_db_pool` WHERE `status` = 'available'")->fetchColumn();
} catch (Throwable $ignore) {
    $poolAvailable = 0;
}

// 2. Fetch all tenants
$stmt = $masterDb->query("SELECT * FROM saas_tenants ORDER BY id ASC");
$tenants = $stmt->fetchAll();

$diagnostics = [];
$totalHealthy = 0;
$totalIssues = 0;

foreach ($tenants as $t) {
    $dbName = $t['db_name'];
    $creds = saas_tenant_db_credentials($t);
    $slug = $t['slug'];
    $isOk = false;
    $errorMsg = null;
    $tableCount = 0;
    $userCount = 0;

    try {
        $tPdo = new PDO(
            "mysql:host=" . SAAS_DB_HOST . ";port=" . SAAS_DB_PORT . ";dbname={$dbName};charset=utf8mb4",
            $creds['user'],
            $creds['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $tables = $tPdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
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
        'tenant'      => $t,
        'is_healthy'  => $isOk,
        'table_count' => $tableCount,
        'user_count'  => $userCount,
        'error'       => $errorMsg,
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>EasyRide — Multi-Club System Health</title>
  <link rel="stylesheet" href="css/admin.css?v=<?= @filemtime(__DIR__ . '/css/admin.css') ?: '1' ?>">
  <style>
    .health-ok { color: #10b981; font-weight: bold; }
    .health-err { color: #ef4444; font-weight: bold; }
    .stat-pill { display: inline-block; padding: 4px 10px; border-radius: 6px; font-size: 0.8rem; background: rgba(255,255,255,0.06); margin-right: 6px; }
  </style>
</head>
<body>

  <main class="admin-main" style="width:100%;">
    <!-- Topbar -->
    <header class="admin-topbar" style="margin-bottom:20px;">
      <div class="topbar-title">Multi-Club Operations Health &amp; Diagnostics</div>
      <div>
        <a href="dashboard.php" class="btn-admin btn-admin-primary" style="text-decoration:none; white-space:nowrap;">&larr; Return to Control Center</a>
      </div>
    </header>

    <div class="admin-container">
    
    <!-- Environment KPI Grid -->
    <div class="kpi-grid">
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
        <div class="kpi-val" style="font-size:1.15rem; color:<?= ($canCreateDb || $poolAvailable > 0) ? '#10b981' : '#f59e0b' ?>;">
          <?= $canCreateDb ? 'AUTO CREATE_DB' : "POOL MODE ({$poolAvailable} free)" ?>
        </div>
      </div>
    </div>

    <!-- Tenants Database Integrity Table -->
    <section class="data-card">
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
                <td><code><?= htmlspecialchars($t['db_name']) ?></code></td>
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

    </div>
  </main>

</body>
</html>
