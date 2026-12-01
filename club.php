<?php
/**
 * EasyRide Clubs SaaS — Dedicated Club Instance Runtime Portal
 *
 * Runs inside the isolated tenant environment with MariaDB Database-per-Tenant isolation.
 * Pure PHP & Native MySQL — Zero Frameworks.
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/saas/config.php';
require_once __DIR__ . '/saas/tenant_router.php';
require_once __DIR__ . '/saas/easyride_module_guard.php';

// 1. Boot Multi-Tenant Router & Validate License
$boot = EasyRideTenantRouter::boot();

if (empty($boot['is_tenant'])) {
    // If accessed without a club parameter, redirect to first active club or home
    $masterDb = get_saas_master_db();
    $firstClub = $masterDb->query("SELECT slug FROM saas_tenants WHERE status = 'active' ORDER BY id ASC LIMIT 1")->fetchColumn();
    $target = $firstClub ? "club.php?club={$firstClub}" : "index.php";
    header("Location: {$target}");
    exit;
}

$tenant = $boot['tenant'];
$pdo    = $boot['pdo'];
$activeModules = $tenant['modules'];

// 2. Fetch Members & Officers from Tenant Database
$users = [];
try {
    $userStmt = $pdo->query("SELECT id, name, email, role, phone, is_active FROM users ORDER BY id ASC LIMIT 25");
    $users = $userStmt->fetchAll();
} catch (PDOException $e) {
    $users = [];
}

// 3. Current active view (default: radar if enabled, otherwise roster)
$defaultView = (easyride_has_module('radar') || easyride_has_module('live_radar')) ? 'radar' : 'roster';
$view = $_GET['view'] ?? $defaultView;

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <base href="<?= htmlspecialchars(saas_base_url()) ?>">
  <title><?= htmlspecialchars($tenant['club_name']) ?> — EasyRide Portal</title>

  <!-- Google Fonts: Outfit & Plus Jakarta Sans -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

  <link rel="stylesheet" href="css/style.css">

  <style>
    :root {
      --club-accent: #e8792c;
      --club-gold: #f2b134;
    }
    body {
      background: #090b0e;
      color: #f8fafc;
      font-family: 'Plus Jakarta Sans', sans-serif;
      min-height: 100vh;
      margin: 0;
      padding: 0;
    }

    .club-header-bar {
      background: rgba(14, 18, 26, 0.95);
      border-bottom: 1px solid rgba(255, 255, 255, 0.08);
      padding: 16px 24px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 16px;
      position: sticky;
      top: 0;
      z-index: 1000;
      backdrop-filter: blur(14px);
    }

    .club-brand {
      display: flex;
      align-items: center;
      gap: 14px;
    }
    .club-emblem {
      width: 44px;
      height: 44px;
      background: var(--accent-gradient);
      border-radius: 10px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.4rem;
      box-shadow: 0 4px 15px rgba(232, 121, 44, 0.4);
    }
    .club-name {
      font-family: 'Outfit', sans-serif;
      font-size: 1.3rem;
      font-weight: 700;
      margin: 0;
      color: #fff;
    }
    .club-subdomain {
      font-size: 0.8rem;
      color: #94a3b8;
      font-family: monospace;
    }

    .club-nav-tabs {
      display: flex;
      gap: 6px;
      background: #090b0e;
      padding: 4px;
      border-radius: 10px;
      border: 1px solid rgba(255, 255, 255, 0.06);
    }
    .club-tab-link {
      padding: 8px 16px;
      border-radius: 8px;
      font-size: 0.85rem;
      font-weight: 600;
      color: #94a3b8;
      text-decoration: none;
      transition: all 0.2s;
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }
    .club-tab-link:hover {
      color: #fff;
      background: rgba(255, 255, 255, 0.05);
    }
    .club-tab-link.active {
      color: #0b0d10;
      background: var(--accent-gradient);
      font-weight: 700;
    }

    .club-main-container {
      max-width: 1200px;
      margin: 32px auto;
      padding: 0 20px 60px;
    }

    .panel-card {
      background: #11151e;
      border: 1px solid rgba(255, 255, 255, 0.08);
      border-radius: 14px;
      padding: 28px;
      margin-bottom: 24px;
      box-shadow: 0 15px 35px rgba(0, 0, 0, 0.5);
    }

    .radar-cockpit {
      height: 480px;
      background: radial-gradient(circle at 50% 50%, rgba(232, 121, 44, 0.08) 0%, #080a0e 70%);
      border: 1px solid rgba(232, 121, 44, 0.25);
      border-radius: 12px;
      position: relative;
      overflow: hidden;
      box-shadow: inset 0 0 60px rgba(0, 0, 0, 0.8);
    }

    .radar-sweep-beam {
      position: absolute;
      top: 50%;
      left: 50%;
      width: 240px;
      height: 240px;
      border-radius: 50%;
      border: 1px dashed rgba(242, 177, 52, 0.3);
      transform: translate(-50%, -50%);
      animation: rotate-beam 8s linear infinite;
    }
    @keyframes rotate-beam {
      from { transform: translate(-50%, -50%) rotate(0deg); }
      to { transform: translate(-50%, -50%) rotate(360deg); }
    }

    .radar-blip {
      position: absolute;
      display: flex;
      align-items: center;
      gap: 8px;
      cursor: pointer;
      transition: transform 0.2s;
    }
    .radar-blip:hover {
      transform: scale(1.15);
      z-index: 10;
    }
    .blip-dot {
      width: 14px;
      height: 14px;
      border-radius: 50%;
      box-shadow: 0 0 12px currentColor;
    }
    .blip-title {
      font-size: 0.78rem;
      font-weight: 700;
      background: rgba(11, 14, 20, 0.88);
      padding: 3px 8px;
      border-radius: 6px;
      border: 1px solid rgba(255, 255, 255, 0.1);
      white-space: nowrap;
    }

    .locked-card {
      background: rgba(26, 18, 16, 0.85);
      border: 1px solid rgba(239, 68, 68, 0.4);
      border-radius: 14px;
      padding: 40px;
      text-align: center;
      max-width: 580px;
      margin: 40px auto;
    }

    table.club-table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 14px;
    }
    table.club-table th, table.club-table td {
      padding: 12px 14px;
      text-align: left;
      border-bottom: 1px solid rgba(255, 255, 255, 0.06);
      font-size: 0.9rem;
    }
    table.club-table th {
      color: #94a3b8;
      font-size: 0.75rem;
      text-transform: uppercase;
    }
  </style>
</head>
<body>

  <!-- 1. Superadmin Impersonation Banner (If active) -->
  <?php easyride_render_impersonation_banner(); ?>

  <!-- 2. Non-Payment Grace Period Banner (If active) -->
  <?php easyride_render_grace_period_banner(); ?>

  <!-- Club Header Navigation -->
  <header class="club-header-bar">
    <div class="club-brand">
      <div class="club-emblem">⚡</div>
      <div>
        <h1 class="club-name"><?= htmlspecialchars($tenant['club_name']) ?></h1>
        <div class="club-subdomain">
          <code><?= htmlspecialchars(saas_club_display_url($tenant['slug'])) ?></code> &bull; 
          <span style="color:#10b981; font-weight:600;">🔒 Private Encrypted Vault</span>
        </div>
      </div>
    </div>

    <!-- Navigation Tabs -->
    <nav class="club-nav-tabs">
      <a href="<?= htmlspecialchars(saas_club_href($tenant['slug'])) ?>?view=radar" class="club-tab-link <?= $view === 'radar' ? 'active' : '' ?>">
        📡 Ride Radar
      </a>
      <a href="<?= htmlspecialchars(saas_club_href($tenant['slug'])) ?>?view=roster" class="club-tab-link <?= $view === 'roster' ? 'active' : '' ?>">
        👥 Roster (<?= count($users) ?>)
      </a>
      <a href="<?= htmlspecialchars(saas_club_href($tenant['slug'])) ?>?view=treasury" class="club-tab-link <?= $view === 'treasury' ? 'active' : '' ?>">
        💳 Treasury
      </a>
      <a href="<?= htmlspecialchars(saas_club_href($tenant['slug'])) ?>?view=academy" class="club-tab-link <?= $view === 'academy' ? 'active' : '' ?>">
        🎓 Academy
      </a>
      <a href="<?= htmlspecialchars(saas_club_href($tenant['slug'], 'billing')) ?>" class="club-tab-link" style="color:var(--accent-gold);">
        ⚙️ Plan &amp; Billing
      </a>
    </nav>

    <div>
      <span class="badge" style="background:rgba(16, 185, 129, 0.15); color:#10b981; border:1px solid rgba(16,185,129,0.3); padding:6px 12px; border-radius:999px; font-size:0.75rem; font-weight:700; text-transform:uppercase;">
        <?= htmlspecialchars($tenant['plan_id']) ?> TIER
      </span>
    </div>
  </header>

  <main class="club-main-container">

    <!-- VIEW 1: RADAR / FORMATION CONVOY -->
    <?php if ($view === 'radar'): ?>
      <?php if (!easyride_has_module('radar') && !easyride_has_module('live_radar')): ?>
        <!-- Module Locked Upgrade Screen -->
        <div class="locked-card">
          <div style="font-size:3.5rem; margin-bottom:14px;">📡</div>
          <h2 style="font-family:'Outfit',sans-serif; color:#f2b134; margin:0 0 12px;">Live Ride Radar is Locked</h2>
          <p style="color:#94a3b8; font-size:0.95rem; line-height:1.6; margin-bottom:24px;">
            Your club is currently on the <strong><?= strtoupper($tenant['plan_id']) ?></strong> plan which includes static GPX route planning. To enable live GPS telemetry, sweeper distance alerts, and convoy formation tracking, add the Live Radar module.
          </p>
          <a href="<?= htmlspecialchars(saas_club_href($tenant['slug'], 'billing')) ?>" class="btn btn-primary">
            Enable Live Radar Module (+€15/mo)
          </a>
        </div>
      <?php else: ?>
        <!-- Active Live Radar Cockpit -->
        <div class="panel-card">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
            <div>
              <h2 style="font-family:'Outfit',sans-serif; font-size:1.4rem; margin:0 0 4px; color:#f8fafc;">
                📡 Active Convoy Radar &amp; Sweeper Guard
              </h2>
              <div style="font-size:0.85rem; color:#94a3b8;">
                Real-time telemetry &bull; Formation: Staggered Double &bull; Next Regroup: 24 km
              </div>
            </div>

            <!-- Road Captain Action Controls -->
            <div style="display:flex; gap:10px;">
              <button class="btn btn-sm" style="background:rgba(245, 158, 11, 0.15); border:1px solid #f59e0b; color:#fbbf24;" onclick="alert('⚠️ Hazard Warning broadcasted to pack: Road Debris in Turn 3!')">
                🚨 Broadcast Hazard
              </button>
              <button class="btn btn-sm" style="background:rgba(239, 68, 68, 0.15); border:1px solid #ef4444; color:#f87171;" onclick="alert('🚨 Regroup Alert Sent: Sweeper has halted!')">
                🛑 Halt Convoy
              </button>
            </div>
          </div>

          <!-- Radar Canvas Cockpit -->
          <div class="radar-cockpit">
            <div class="radar-sweep-beam"></div>

            <!-- Road Captain Blip -->
            <div class="radar-blip" style="top:25%; left:62%;" title="Road Captain — Point Rider">
              <div class="blip-dot" style="background:#f59e0b; color:#f59e0b;"></div>
              <span class="blip-title" style="color:#fbbf24;">⚡ Road Captain (Lead &bull; 92 km/h)</span>
            </div>

            <!-- Wingman / Buddy Blip -->
            <div class="radar-blip" style="top:44%; left:48%;" title="Wingman Buddy 1">
              <div class="blip-dot" style="background:#10b981; color:#10b981;"></div>
              <span class="blip-title" style="color:#34d399;">🏍️ Wingman (Formation Staggered)</span>
            </div>

            <!-- Mid Pack Blip -->
            <div class="radar-blip" style="top:58%; left:36%;" title="Mid-Pack Convoy">
              <div class="blip-dot" style="background:#3b82f6; color:#3b82f6;"></div>
              <span class="blip-title" style="color:#93c5fd;">🏍️ Pack Rider (In Range)</span>
            </div>

            <!-- Sweeper Blip (Rear Guard) -->
            <div class="radar-blip" style="top:78%; left:22%;" title="Sweeper — Rear Guard">
              <div class="blip-dot" style="background:#ef4444; color:#ef4444;"></div>
              <span class="blip-title" style="color:#f87171;">🛡️ Sweeper Guard (280m Gap &bull; All Clear)</span>
            </div>

            <!-- Telemetry HUD Bottom Overlay -->
            <div style="position:absolute; bottom:16px; left:16px; right:16px; background:rgba(9, 11, 14, 0.88); backdrop-filter:blur(10px); border:1px solid rgba(255,255,255,0.08); border-radius:8px; padding:12px 18px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; font-size:0.85rem;">
              <div>Formation Speed: <strong style="color:#10b981;">92 km/h</strong></div>
              <div>Convoy Length: <strong>410 meters</strong></div>
              <div>Rear Sweeper Guard: <strong style="color:#10b981;">CONNECTED</strong></div>
              <div>Elevation: <strong>1,840m (Pindus Pass)</strong></div>
            </div>
          </div>
        </div>
      <?php endif; ?>

    <!-- VIEW 2: ROSTER & GARAGE -->
    <?php elseif ($view === 'roster'): ?>
      <div class="panel-card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
          <div>
            <h2 style="font-family:'Outfit',sans-serif; font-size:1.4rem; margin:0 0 4px;">
              👥 Member Roster &amp; Motorcycle Registry
            </h2>
            <div style="font-size:0.85rem; color:#94a3b8;">
              Isolated Table: <code>users</code> in Database: <code><?= htmlspecialchars($tenant['db_name']) ?></code>
            </div>
          </div>
          <span style="font-size:0.85rem; color:var(--accent-gold); font-weight:600;">
            <?= count($users) ?> / <?= (int)$tenant['max_members'] ?> Members Enrolled
          </span>
        </div>

        <table class="club-table">
          <thead>
            <tr>
              <th>ID</th>
              <th>Member Name</th>
              <th>Email</th>
              <th>Rank / Role</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($users as $u): ?>
              <tr>
                <td><code>#<?= (int)$u['id'] ?></code></td>
                <td><strong><?= htmlspecialchars($u['name']) ?></strong></td>
                <td style="color:#94a3b8;"><?= htmlspecialchars($u['email']) ?></td>
                <td><span style="color:var(--accent-gold); font-weight:700;"><?= htmlspecialchars($u['role']) ?></span></td>
                <td><span style="color:#10b981; font-size:0.8rem; font-weight:600;">● ACTIVE</span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

    <!-- VIEW 3: TREASURY -->
    <?php elseif ($view === 'treasury'): ?>
      <?php if (!easyride_has_module('treasury')): ?>
        <div class="locked-card">
          <div style="font-size:3.5rem; margin-bottom:14px;">💳</div>
          <h2 style="font-family:'Outfit',sans-serif; color:#f2b134; margin:0 0 12px;">Club Treasury is Locked</h2>
          <p style="color:#94a3b8; font-size:0.95rem; line-height:1.6; margin-bottom:24px;">
            Automate your club dues, generate Greek IRIS bank transfer QR codes, and issue instant tax receipts by adding the Club Treasury module.
          </p>
          <a href="<?= htmlspecialchars(saas_club_href($tenant['slug'], 'billing')) ?>" class="btn btn-primary">
            Enable Treasury Module (+€10/mo)
          </a>
        </div>
      <?php else: ?>
        <div class="panel-card">
          <h2 style="font-family:'Outfit',sans-serif; font-size:1.4rem; margin:0 0 16px;">💳 Automated Club Treasury &amp; Dues Collection</h2>
          <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:20px; margin-bottom:24px;">
            <div style="background:#090b0e; border:1px solid rgba(255,255,255,0.08); padding:20px; border-radius:10px;">
              <div style="font-size:0.8rem; color:#94a3b8; text-transform:uppercase;">Monthly Dues Pool</div>
              <div style="font-size:1.8rem; font-weight:800; color:#10b981; font-family:'Outfit',sans-serif;">€1,250.00</div>
              <div style="font-size:0.8rem; color:#64748b; margin-top:4px;">100% On-Time Collection</div>
            </div>
            <div style="background:#090b0e; border:1px solid rgba(255,255,255,0.08); padding:20px; border-radius:10px;">
              <div style="font-size:0.8rem; color:#94a3b8; text-transform:uppercase;">Active Gateway</div>
              <div style="font-size:1.3rem; font-weight:700; color:#f2b134; margin-top:4px;">Greek IRIS QR + Stripe</div>
              <div style="font-size:0.8rem; color:#10b981; margin-top:4px;">● Connected</div>
            </div>
          </div>
        </div>
      <?php endif; ?>

    <!-- VIEW 4: ACADEMY -->
    <?php elseif ($view === 'academy'): ?>
      <?php if (!easyride_has_module('academy')): ?>
        <div class="locked-card">
          <div style="font-size:3.5rem; margin-bottom:14px;">🎓</div>
          <h2 style="font-family:'Outfit',sans-serif; color:#f2b134; margin:0 0 12px;">Rider Academy is Locked</h2>
          <p style="color:#94a3b8; font-size:0.95rem; line-height:1.6; margin-bottom:24px;">
            Train new members on group riding rules, emergency braking, hand signals, and first aid by adding the Rider Academy module.
          </p>
          <a href="<?= htmlspecialchars(saas_club_href($tenant['slug'], 'billing')) ?>" class="btn btn-primary">
            Enable Academy Module (+€10/mo)
          </a>
        </div>
      <?php else: ?>
        <div class="panel-card">
          <h2 style="font-family:'Outfit',sans-serif; font-size:1.4rem; margin:0 0 16px;">🎓 Rider Safety Academy &amp; Quizzes</h2>
          <p style="color:#94a3b8; font-size:0.9rem;">Course materials, certified exam questions, and prospect progress tracking.</p>
        </div>
      <?php endif; ?>
    <?php endif; ?>

  </main>

  <footer style="text-align:center; padding:24px; color:#64748b; font-size:0.8rem; border-top:1px solid rgba(255,255,255,0.06);">
    <?= htmlspecialchars($tenant['club_name']) ?> &bull; Powered by EasyRide Clubs &bull; Private Encrypted Instance
  </footer>

</body>
</html>
