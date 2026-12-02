<?php
/**
 * EasyRide Clubs SaaS — One-Time Production Setup Wizard
 *
 * Run once on Hostinger / VPS after deploying files from GitHub:
 *   https://theeasyride.eu/install.php
 * Automatically writes `saas/config.local.php`, initializes the Master DB
 * schema + packages/add-ons + Superadmin account, and locks itself via `saas/install.lock`.
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/saas/installer_core.php';

$rootDir = __DIR__;
$status  = saas_installer_status($rootDir);

// Detect web base path cleanly without requiring config.php yet
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$baseHref  = ($scriptDir === '/' || $scriptDir === '\\' || $scriptDir === '.') ? '/' : rtrim($scriptDir, '/') . '/';

if ($status['locked']) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'message' => 'Installer is locked. EasyRide SaaS is already installed.']);
        exit;
    }
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title>EasyRide SaaS — Installer Locked</title>
      <link rel="preconnect" href="https://fonts.googleapis.com">
      <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600&display=swap" rel="stylesheet">
      <style>
        body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:24px; background:radial-gradient(circle at top,#181f2c 0%,#0b0e14 70%); color:#f1f5f9; font-family:'Plus Jakarta Sans',sans-serif; }
        .card { max-width:540px; width:100%; background:#121620; border:1px solid rgba(16,185,129,0.35); border-radius:18px; padding:34px; box-shadow:0 24px 60px rgba(0,0,0,0.65); }
        h1 { font-family:'Outfit',sans-serif; margin:0 0 10px; font-size:1.6rem; color:#10b981; }
        p { color:#94a3b8; line-height:1.6; font-size:0.95rem; }
        .meta { background:#0b0e14; border:1px solid rgba(255,255,255,0.08); border-radius:10px; padding:14px 16px; margin:18px 0; font-size:0.86rem; color:#cbd5e1; }
        .actions { display:flex; flex-wrap:wrap; gap:10px; margin-top:20px; }
        .btn { display:inline-flex; align-items:center; justify-content:center; padding:11px 18px; border-radius:10px; font-weight:700; text-decoration:none; font-size:0.9rem; }
        .btn-primary { background:#e8792c; color:#fff; }
        .btn-ghost { background:rgba(255,255,255,0.06); border:1px solid rgba(255,255,255,0.14); color:#f8fafc; }
      </style>
    </head>
    <body>
      <div class="card">
        <h1>&#128274; EasyRide SaaS Already Installed</h1>
        <p>The setup wizard is locked to protect your live database and Superadmin credentials. Subsequent updates from GitHub (<code>git pull</code> via Hostinger) will keep your configuration safe.</p>
        <div class="meta">
          <div><strong>Lock reason:</strong> <?= htmlspecialchars((string)$status['reason']) ?></div>
          <?php if (!empty($status['lock_data']['domain'])): ?>
            <div><strong>Domain:</strong> <?= htmlspecialchars((string)$status['lock_data']['domain']) ?></div>
          <?php endif; ?>
          <?php if (!empty($status['lock_data']['db_name'])): ?>
            <div><strong>Master DB:</strong> <code><?= htmlspecialchars((string)$status['lock_data']['db_name']) ?></code></div>
          <?php endif; ?>
          <?php if (!empty($status['lock_data']['installed_at'])): ?>
            <div><strong>Installed at:</strong> <?= htmlspecialchars((string)$status['lock_data']['installed_at']) ?></div>
          <?php endif; ?>
        </div>
        <div class="actions">
          <a class="btn btn-primary" href="<?= htmlspecialchars($baseHref) ?>admin/login.php">Open Superadmin Backoffice &rarr;</a>
          <a class="btn btn-ghost" href="<?= htmlspecialchars($baseHref) ?>">Open Public Portal</a>
        </div>
      </div>
    </body>
    </html>
    <?php
    exit;
}

// Not locked — load SaaS schema modules safely
require_once $rootDir . '/saas/config.php';
require_once $rootDir . '/saas/catalog.php';
require_once $rootDir . '/saas/payments.php';
require_once $rootDir . '/saas/mailer.php';

if (empty($_SESSION['saas_install_csrf'])) {
    $_SESSION['saas_install_csrf'] = bin2hex(random_bytes(16));
}
$csrfToken = $_SESSION['saas_install_csrf'];

// AJAX DB connection test endpoint
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'test_db') {
    header('Content-Type: application/json; charset=utf-8');
    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Session expired. Please reload the page.']);
        exit;
    }
    try {
        $conn = saas_installer_connect_db([
            'db_host'   => $_POST['db_host'] ?? '127.0.0.1',
            'db_port'   => $_POST['db_port'] ?? '3306',
            'db_name'   => $_POST['db_name'] ?? '',
            'db_user'   => $_POST['db_user'] ?? '',
            'db_pass'   => $_POST['db_pass'] ?? '',
            'create_db' => !empty($_POST['create_db']),
        ]);
        echo json_encode([
            'status'          => 'success',
            'existing_tables' => $conn['existing_tables'],
            'can_create_db'   => $conn['can_create_db'],
            'mode_label'      => $conn['mode_label'],
            'message'         => "Connected cleanly! Tables currently in DB: {$conn['existing_tables']}. Tenant DB mode: {$conn['mode_label']}.",
        ]);
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

$preflight = saas_installer_preflight($rootDir);
$detectedHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? 'theeasyride.eu'));
$detectedDomain = (strpos($detectedHost, 'localhost') !== false || strpos($detectedHost, '127.0.0.1') !== false)
    ? 'theeasyride.eu'
    : saas_installer_normalize_domain($detectedHost);

$form = [
    'db_host'        => trim((string)($_POST['db_host'] ?? '127.0.0.1')),
    'db_port'        => trim((string)($_POST['db_port'] ?? '3306')),
    'db_name'        => trim((string)($_POST['db_name'] ?? '')),
    'db_user'        => trim((string)($_POST['db_user'] ?? '')),
    'db_pass'        => (string)($_POST['db_pass'] ?? ''),
    'create_db'      => !empty($_POST['create_db']),
    'root_domain'    => trim((string)($_POST['root_domain'] ?? $detectedDomain)),
    'admin_email'    => trim((string)($_POST['admin_email'] ?? ('admin@' . ($detectedDomain ?: 'theeasyride.eu')))),
    'admin_password' => (string)($_POST['admin_password'] ?? ''),
];

$installError  = '';
$installResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'install') {
    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $installError = 'Invalid security token. Please refresh and try again.';
    } elseif (!$preflight['all_ok']) {
        $installError = 'One or more preflight server requirements failed. Fix them before installing.';
    } elseif ($form['admin_password'] !== (string)($_POST['admin_password_confirm'] ?? '')) {
        $installError = 'Superadmin password confirmation does not match.';
    } else {
        try {
            $conn = saas_installer_connect_db($form);
            $schemaMeta = saas_installer_install_schema($conn['pdo'], $form);
            $schemaMeta['provisioning_mode'] = $conn['can_create_db'] ? 'AUTO CREATE_DB' : 'POOL MODE';

            saas_installer_write_files($rootDir, $form, $schemaMeta);
            $installResult = [
                'domain'            => $schemaMeta['domain'],
                'admin_email'       => $schemaMeta['admin_email'],
                'db_name'           => $form['db_name'],
                'table_count'       => $schemaMeta['table_count'],
                'can_create_db'     => $conn['can_create_db'],
                'provisioning_mode' => $conn['mode_label'],
                'root_path'         => str_replace('\\', '/', $rootDir),
            ];
        } catch (Throwable $e) {
            $installError = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>EasyRide Clubs SaaS — Production Setup Installer</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    body {
      margin: 0;
      min-height: 100vh;
      background: radial-gradient(circle at top right, #1f1612 0%, #0b0e14 55%);
      color: #f1f5f9;
      font-family: 'Plus Jakarta Sans', sans-serif;
      padding: 32px 16px;
    }
    .wrap { max-width: 900px; margin: 0 auto; }
    .hero { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:14px; margin-bottom:24px; }
    .brand { display:flex; align-items:center; gap:12px; }
    .brand-mark { width:44px; height:44px; border-radius:12px; background:linear-gradient(135deg,#e8792c,#f59e0b); display:flex; align-items:center; justify-content:center; font-size:1.35rem; font-weight:800; color:#fff; box-shadow:0 8px 24px rgba(232,121,44,0.35); }
    h1 { font-family:'Outfit',sans-serif; margin:0; font-size:1.65rem; }
    .sub { color:#94a3b8; font-size:0.9rem; margin-top:4px; }
    .pill { background:rgba(245,158,11,0.12); border:1px solid rgba(245,158,11,0.35); color:#fbbf24; padding:6px 12px; border-radius:999px; font-size:0.78rem; font-weight:700; }
    .card {
      background: #121620;
      border: 1px solid rgba(255,255,255,0.09);
      border-radius: 16px;
      padding: 24px;
      margin-bottom: 20px;
      box-shadow: 0 18px 45px rgba(0,0,0,0.45);
    }
    .card-title { font-family:'Outfit',sans-serif; font-size:1.1rem; font-weight:700; margin:0 0 14px; display:flex; align-items:center; gap:8px; }
    .checks-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(250px, 1fr)); gap:10px; }
    .chk-row { background:rgba(255,255,255,0.03); border:1px solid rgba(255,255,255,0.06); border-radius:10px; padding:10px 12px; display:flex; justify-content:space-between; align-items:center; gap:8px; font-size:0.82rem; }
    .ok { color:#10b981; font-weight:700; }
    .bad { color:#ef4444; font-weight:700; }
    .form-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(230px, 1fr)); gap:14px; }
    label { display:block; font-size:0.78rem; font-weight:600; color:#cbd5e1; margin-bottom:6px; }
    input[type="text"], input[type="email"], input[type="password"] {
      width:100%; background:#0a0d13; border:1px solid rgba(255,255,255,0.14); color:#fff;
      padding:10px 12px; border-radius:9px; font-size:0.9rem; font-family:inherit;
    }
    input:focus { outline:none; border-color:#e8792c; }
    .hint { font-size:0.75rem; color:#94a3b8; margin-top:5px; }
    .check-inline { display:flex; align-items:center; gap:8px; margin-top:12px; font-size:0.84rem; color:#cbd5e1; cursor:pointer; }
    .btn-row { display:flex; flex-wrap:wrap; gap:12px; align-items:center; margin-top:18px; }
    .btn {
      border:none; border-radius:10px; padding:11px 20px; font-weight:700; font-size:0.92rem; cursor:pointer;
      display:inline-flex; align-items:center; gap:8px; text-decoration:none; font-family:inherit;
    }
    .btn-primary { background:linear-gradient(135deg,#e8792c,#f59e0b); color:#fff; box-shadow:0 8px 24px rgba(232,121,44,0.3); }
    .btn-secondary { background:rgba(255,255,255,0.08); color:#f8fafc; border:1px solid rgba(255,255,255,0.16); }
    .btn:disabled { opacity:0.55; cursor:not-allowed; }
    .alert { border-radius:10px; padding:12px 15px; font-size:0.88rem; margin-bottom:16px; }
    .alert-err { background:rgba(239,68,68,0.12); border:1px solid rgba(239,68,68,0.4); color:#fca5a5; }
    .alert-ok { background:rgba(16,185,129,0.12); border:1px solid rgba(16,185,129,0.4); color:#6ee7b7; }
    .alert-warn { background:rgba(245,158,11,0.12); border:1px solid rgba(245,158,11,0.4); color:#fde68a; }
    code { background:rgba(255,255,255,0.08); padding:2px 6px; border-radius:5px; font-size:0.84em; }
  </style>
</head>
<body>
  <div class="wrap">
    <div class="hero">
      <div class="brand">
        <div class="brand-mark">&#127949;</div>
        <div>
          <h1>EasyRide Clubs SaaS — One-Time Installer</h1>
          <div class="sub">Initializes Master MySQL schema, <code>saas/config.local.php</code>, packages catalog &amp; Superadmin login.</div>
        </div>
      </div>
      <div class="pill">Git-Safe Setup (config.local.php ignored by git pull)</div>
    </div>

    <?php if ($installResult !== null): ?>
      <div class="card" style="border-color:rgba(16,185,129,0.45);">
        <h2 class="card-title" style="color:#10b981;">&#9989; Installation Complete &amp; Locked</h2>
        <p style="color:#cbd5e1; line-height:1.6;">
          Your master database schema (<strong><?= (int)$installResult['table_count'] ?> tables</strong>), default packages &amp; add-ons, and Superadmin account are configured in <code><?= htmlspecialchars($installResult['db_name']) ?></code>.
          <code>saas/config.local.php</code> and <code>saas/install.lock</code> are created and gitignored, so future Hostinger Git pulls from <code>main</code> will update code safely without overwriting your credentials.
        </p>

        <?php if ($installResult['can_create_db']): ?>
          <div class="alert alert-ok">
            <strong>Tenant DB Mode: AUTO CREATE_DB</strong> — Your MySQL user can automatically create a separate database whenever a new motorcycle club signs up.
          </div>
        <?php else: ?>
          <div class="alert alert-warn">
            <strong>Tenant DB Mode: POOL MODE (Hostinger hPanel)</strong> — Your MySQL user cannot run <code>CREATE DATABASE</code> directly. Before customers sign up, create empty tenant databases in Hostinger hPanel &rarr; MySQL and register them in <strong>Admin &rarr; System Health &amp; DB Pool Manager</strong>.
          </div>
        <?php endif; ?>

        <div class="alert" style="background:#0b0e14; border:1px solid rgba(255,255,255,0.08); color:#cbd5e1;">
          <div style="margin-bottom:6px;"><strong>Recommended Post-Install Checks:</strong></div>
          <div>1. Daily Dunning Cron: <code>php <?= htmlspecialchars($installResult['root_path']) ?>/saas/cron_dunning.php</code></div>
          <div>2. Stripe Webhook: <code>https://<?= htmlspecialchars($installResult['domain']) ?>/saas/webhook_stripe.php</code></div>
          <div>3. PayPal Webhook: <code>https://<?= htmlspecialchars($installResult['domain']) ?>/saas/webhook_paypal.php</code></div>
        </div>

        <div class="btn-row">
          <a class="btn btn-primary" href="<?= htmlspecialchars($baseHref) ?>admin/login.php">Sign In to Superadmin Backoffice &rarr;</a>
          <a class="btn btn-secondary" href="<?= htmlspecialchars($baseHref) ?>admin/health.php">Open DB Pool &amp; Health</a>
          <a class="btn btn-secondary" href="<?= htmlspecialchars($baseHref) ?>">View Public Portal</a>
        </div>
      </div>
    <?php else: ?>

      <?php if ($installError !== ''): ?>
        <div class="alert alert-err"><strong>Installation Error:</strong> <?= htmlspecialchars($installError) ?></div>
      <?php endif; ?>

      <!-- Preflight Checks -->
      <div class="card">
        <div class="card-title">1. Server Preflight Checks</div>
        <div class="checks-grid">
          <?php foreach ($preflight['checks'] as $chk): ?>
            <div class="chk-row">
              <span><?= htmlspecialchars($chk['label']) ?></span>
              <span class="<?= $chk['ok'] ? 'ok' : 'bad' ?>"><?= $chk['ok'] ? '&#10003; ' : '&#10007; ' ?><?= htmlspecialchars($chk['detail']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Setup Form -->
      <form method="POST" id="installForm" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="action" value="install">

        <div class="card">
          <div class="card-title">2. Hostinger / MySQL Master Database</div>
          <div class="form-grid">
            <div>
              <label for="db_host">MySQL Host</label>
              <input type="text" id="db_host" name="db_host" value="<?= htmlspecialchars($form['db_host']) ?>" required>
              <div class="hint">Usually <code>127.0.0.1</code> or <code>localhost</code> on Hostinger.</div>
            </div>
            <div>
              <label for="db_port">MySQL Port</label>
              <input type="text" id="db_port" name="db_port" value="<?= htmlspecialchars($form['db_port']) ?>" required>
            </div>
            <div>
              <label for="db_name">Master Database Name</label>
              <input type="text" id="db_name" name="db_name" value="<?= htmlspecialchars($form['db_name']) ?>" placeholder="u123456789_easyride_master" required>
              <div class="hint">Create this empty DB in Hostinger hPanel first.</div>
            </div>
            <div>
              <label for="db_user">MySQL Username</label>
              <input type="text" id="db_user" name="db_user" value="<?= htmlspecialchars($form['db_user']) ?>" placeholder="u123456789_admin" required>
            </div>
            <div>
              <label for="db_pass">MySQL Password</label>
              <input type="password" id="db_pass" name="db_pass" value="<?= htmlspecialchars($form['db_pass']) ?>" placeholder="MySQL user password">
            </div>
          </div>

          <label class="check-inline">
            <input type="checkbox" id="create_db" name="create_db" value="1" <?= $form['create_db'] ? 'checked' : '' ?>>
            Attempt <code>CREATE DATABASE IF NOT EXISTS</code> (only for VPS/root users; leave unchecked on Hostinger Shared/Cloud hPanel)
          </label>

          <div class="btn-row">
            <button type="button" class="btn btn-secondary" id="btnTestDb">&#128268; Test MySQL Connection</button>
          </div>
          <div id="dbTestBox" class="alert" style="display:none; margin-top:14px; margin-bottom:0;"></div>
        </div>

        <div class="card">
          <div class="card-title">3. Platform Domain &amp; Superadmin Account</div>
          <div class="form-grid">
            <div>
              <label for="root_domain">Primary Platform Domain</label>
              <input type="text" id="root_domain" name="root_domain" value="<?= htmlspecialchars($form['root_domain']) ?>" placeholder="theeasyride.eu" required>
              <div class="hint">No <code>https://</code> or trailing slash (e.g. <code>theeasyride.eu</code>).</div>
            </div>
            <div>
              <label for="admin_email">Superadmin Login Email</label>
              <input type="email" id="admin_email" name="admin_email" value="<?= htmlspecialchars($form['admin_email']) ?>" required>
            </div>
            <div>
              <label for="admin_password">Superadmin Password (min 8 chars)</label>
              <input type="password" id="admin_password" name="admin_password" minlength="8" required>
            </div>
            <div>
              <label for="admin_password_confirm">Confirm Superadmin Password</label>
              <input type="password" id="admin_password_confirm" name="admin_password_confirm" minlength="8" required>
            </div>
          </div>

          <div class="btn-row">
            <button type="submit" class="btn btn-primary" <?= $preflight['all_ok'] ? '' : 'disabled' ?>>
              &#128640; Install EasyRide SaaS &amp; Lock Installer
            </button>
          </div>
        </div>
      </form>
    <?php endif; ?>
  </div>

  <script>
    const testBtn = document.getElementById('btnTestDb');
    if (testBtn) {
      testBtn.addEventListener('click', async () => {
        const box = document.getElementById('dbTestBox');
        const fd = new FormData();
        fd.append('action', 'test_db');
        fd.append('csrf_token', <?= json_encode($csrfToken) ?>);
        fd.append('db_host', document.getElementById('db_host').value.trim());
        fd.append('db_port', document.getElementById('db_port').value.trim());
        fd.append('db_name', document.getElementById('db_name').value.trim());
        fd.append('db_user', document.getElementById('db_user').value.trim());
        fd.append('db_pass', document.getElementById('db_pass').value);
        if (document.getElementById('create_db').checked) {
          fd.append('create_db', '1');
        }

        testBtn.disabled = true;
        box.style.display = 'none';
        try {
          const res = await fetch('install.php', { method: 'POST', body: fd });
          const data = await res.json();
          box.className = 'alert ' + (res.ok && data.status === 'success' ? 'alert-ok' : 'alert-err');
          box.textContent = data.message || 'Connection test completed.';
          box.style.display = 'block';
        } catch (err) {
          box.className = 'alert alert-err';
          box.textContent = 'Request failed: ' + err.message;
          box.style.display = 'block';
        } finally {
          testBtn.disabled = false;
        }
      });
    }
  </script>
</body>
</html>
