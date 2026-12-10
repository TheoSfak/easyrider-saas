<?php
/**
 * EasyRide Clubs SaaS — Superadmin Login Screen (Pure PHP)
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../saas/config.php';

$error = '';
$isLocalDev = saas_is_local_dev();
$hasCustomHash = get_saas_setting('admin_password_hash', '') !== '';
$prefillDefault = ($isLocalDev && !$hasCustomHash);

if (isset($_GET['logout'])) {
    $_SESSION['saas_superadmin_authenticated'] = false;
    session_destroy();
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');

    $configuredEmail = get_saas_setting('admin_email', 'admin@easyrider.club') ?: 'admin@easyrider.club';
    $configuredHash  = get_saas_setting('admin_password_hash', '');

    $validCreds = false;
    if ($configuredHash !== '') {
        $validCreds = (strcasecmp($email, $configuredEmail) === 0 && password_verify($password, $configuredHash));
    } else {
        $validCreds = (strcasecmp($email, $configuredEmail) === 0 && $password === 'easyrider2026');
    }

    if ($validCreds || ($isLocalDev && isset($_POST['quick_demo_login']))) {
        $_SESSION['saas_superadmin_authenticated'] = true;
        $_SESSION['saas_admin_email'] = $email ?: $configuredEmail;
        header('Location: dashboard.php');
        exit;
    } else {
        $error = 'Invalid administrative credentials.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Officer &amp; Superadmin Login — EasyRide Platform</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/admin.css">
  <style>
    body {
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: 100vh;
      background: radial-gradient(circle at center, #161b26 0%, #0a0c10 100%);
    }
    .login-card {
      background: #121620;
      border: 1px solid rgba(232, 121, 44, 0.35);
      border-radius: 18px;
      padding: 40px;
      max-width: 440px;
      width: 100%;
      box-shadow: 0 25px 60px rgba(0,0,0,0.8), 0 0 40px rgba(232, 121, 44, 0.15);
    }
    .form-group { margin-bottom: 20px; }
    .form-label { display: block; font-size: 0.82rem; font-weight: 700; color: #f2e4d0; margin-bottom: 8px; text-transform: uppercase; }
    .form-input {
      width: 100%;
      background: #090b0e;
      border: 1px solid rgba(255,255,255,0.12);
      border-radius: 8px;
      padding: 12px 14px;
      color: #fff;
      font-size: 0.95rem;
      outline: none;
    }
    .form-input:focus { border-color: var(--accent-orange); }
  </style>
</head>
<body>

  <div class="login-card">
    <div style="text-align:center; margin-bottom:28px;">
      <div style="font-size:2.8rem; margin-bottom:4px;">⚡</div>
      <h2 style="font-family:'Outfit', sans-serif; font-size:1.8rem; margin-bottom:4px;">
        EasyRide <span style="background:var(--accent-gradient); -webkit-background-clip:text; -webkit-text-fill-color:transparent;">Clubs</span>
      </h2>
      <p style="color:var(--text-muted); font-size:0.88rem;">Federation &amp; Master Operations Control</p>
    </div>

    <?php if ($error): ?>
      <div style="background:rgba(239,68,68,0.15); border:1px solid #ef4444; color:#ef4444; padding:10px 14px; border-radius:8px; font-size:0.85rem; margin-bottom:20px;">
        <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>

    <form method="POST">
      <div class="form-group">
        <label class="form-label">Admin Email</label>
        <input type="email" name="email" class="form-input" value="<?= $prefillDefault ? 'admin@easyrider.club' : '' ?>" placeholder="admin@theeasyride.eu" required>
      </div>

      <div class="form-group">
        <label class="form-label">Password</label>
        <input type="password" name="password" class="form-input" value="<?= $prefillDefault ? 'easyrider2026' : '' ?>" placeholder="Enter Superadmin password" required>
      </div>

      <button type="submit" class="btn-admin btn-admin-primary" style="width:100%; padding:12px; font-size:1rem; margin-top:8px;">
        Log In to Master Dashboard
      </button>

      <?php if ($isLocalDev): ?>
        <div style="margin-top:16px; text-align:center;">
          <button type="submit" name="quick_demo_login" value="1" class="btn-admin" style="width:100%; font-size:0.85rem; background:transparent; border-color:rgba(255,255,255,0.15); color:var(--text-muted);">
            🚀 1-Click Quick Demo Login (Localhost)
          </button>
        </div>
      <?php endif; ?>
    </form>
  </div>

</body>
</html>
