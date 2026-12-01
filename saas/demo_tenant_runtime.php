<?php
/**
 * EasyRide Clubs SaaS — Tenant Runtime Demo & Verification Endpoint
 *
 * Test URLs:
 *   - http://localhost:8090/saas/demo_tenant_runtime.php?club=ironriders     (Active Club)
 *   - http://localhost:8090/saas/demo_tenant_runtime.php?club=spartan         (Grace Period Club)
 *   - http://localhost:8090/saas/demo_tenant_runtime.php?club=olympus-riders (Suspended Club)
 */

declare(strict_types=1);

require_once __DIR__ . '/tenant_router.php';

$boot = EasyRideTenantRouter::boot();
$tenant = $boot['tenant'];
$pdo    = $boot['pdo'];

// Fetch users from the tenant's isolated database
$usersStmt = $pdo->query("SELECT name, email, role FROM users LIMIT 10");
$users = $usersStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($tenant['club_name']) ?> — EasyRide Portal</title>
  <style>
    body { background: #0c0e14; color: #f8fafc; font-family: -apple-system, BlinkMacSystemFont, sans-serif; margin: 0; padding: 0; }
    .container { max-width: 900px; margin: 40px auto; padding: 0 20px; }
    .card { background: #151922; border: 1px solid rgba(255,255,255,0.08); border-radius: 14px; padding: 28px; margin-bottom: 24px; }
    h1 { color: #f2b134; margin-top: 0; }
    .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 0.75rem; font-weight: bold; text-transform: uppercase; }
    .badge-active { background: rgba(16,185,129,0.2); color: #10b981; }
    .badge-grace { background: rgba(245,158,11,0.2); color: #f59e0b; }
    .module-pill { display: inline-block; padding: 3px 8px; border-radius: 6px; font-size: 0.8rem; background: rgba(232,121,44,0.15); color: #f2b134; margin: 2px; }
    table { width: 100%; border-collapse: collapse; margin-top: 14px; }
    th, td { text-align: left; padding: 10px; border-bottom: 1px solid rgba(255,255,255,0.06); font-size: 0.9rem; }
    th { color: #94a3b8; font-size: 0.78rem; text-transform: uppercase; }
  </style>
</head>
<body>

  <!-- 1. Impersonation Banner (if Superadmin is logged in as President) -->
  <?php easyride_render_impersonation_banner(); ?>

  <!-- 2. Grace Period Notice Banner (Auto-renders if tenant is in grace) -->
  <?php easyride_render_grace_period_banner(); ?>

  <div class="container">
    <div class="card">
      <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
          <h1>🏍️ <?= htmlspecialchars($tenant['club_name']) ?></h1>
          <p style="color:#94a3b8; margin:0;">
            Club URL: <code><?= htmlspecialchars(saas_club_display_url($tenant['slug'])) ?></code> | 
            Database: <code><?= htmlspecialchars($tenant['db_name']) ?></code>
          </p>
        </div>
        <div style="display:flex; align-items:center; gap:12px;">
          <a href="<?= htmlspecialchars(saas_club_href($tenant['slug'], 'billing')) ?>" style="background:rgba(232,121,44,0.15); border:1px solid #e8792c; color:#f2b134; padding:6px 14px; border-radius:8px; text-decoration:none; font-size:0.82rem; font-weight:600; display:inline-flex; align-items:center; gap:6px;">
            💳 Subscription &amp; Billing
          </a>
          <span class="badge badge-<?= $tenant['status'] === 'active' ? 'active' : 'grace' ?>">
            Status: <?= strtoupper($tenant['status']) ?>
          </span>
        </div>
      </div>
    </div>

    <!-- Active Modules Demonstration -->
    <div class="card">
      <h3>Active Licensed Modules</h3>
      <p style="color:#94a3b8; font-size:0.88rem;">These modular feature flags are enforced by <code>easyride_has_module()</code>:</p>
      <div>
        <?php foreach ($tenant['modules'] as $m): ?>
          <span class="module-pill">✓ <?= htmlspecialchars(strtoupper($m)) ?></span>
        <?php endforeach; ?>
      </div>

      <div style="margin-top:20px; padding:16px; background:#0e1117; border-radius:8px; font-size:0.88rem;">
        <div><strong>Radar Module Check:</strong> <?= easyride_has_module('radar') || easyride_has_module('live_radar') ? '<span style="color:#10b981;">✓ Live GPS Radar & Sweeper Active</span>' : '<span style="color:#ef4444;">✗ Locked (Static GPX Route Planning Only)</span>' ?></div>
        <div style="margin-top:6px;"><strong>Academy Module Check:</strong> <?= easyride_has_module('academy') ? '<span style="color:#10b981;">✓ Rider Quizzes & Safety Exams Active</span>' : '<span style="color:#94a3b8;">○ Not subscribed (Upgrade Available)</span>' ?></div>
        <div style="margin-top:6px;"><strong>Treasury Module Check:</strong> <?= easyride_has_module('treasury') ? '<span style="color:#10b981;">✓ Automated Dues & IRIS QR Active</span>' : '<span style="color:#94a3b8;">○ Not subscribed</span>' ?></div>
      </div>
    </div>

    <!-- Isolated Database Users Query -->
    <div class="card">
      <h3>Isolated Database Members Roster (Table: <code>users</code>)</h3>
      <table>
        <thead>
          <tr>
            <th>Member Name</th>
            <th>Email</th>
            <th>Role</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u): ?>
            <tr>
              <td><strong><?= htmlspecialchars($u['name']) ?></strong></td>
              <td><?= htmlspecialchars($u['email']) ?></td>
              <td><span style="color:#f2b134; font-weight:bold;"><?= htmlspecialchars($u['role']) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div style="text-align:center; color:#64748b; font-size:0.8rem;">
      EasyRide Clubs — Dedicated Private Club Vault Instance
    </div>
  </div>

</body>
</html>
