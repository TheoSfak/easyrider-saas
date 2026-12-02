<?php
/**
 * EasyRide - Login Page
 */

require_once __DIR__ . '/bootstrap.php';

// Already logged in?
if (isLoggedIn()) {
    redirect('dashboard.php');
}

$error = '';

if (isPost()) {
    verifyCsrf();
    $email = post('email');
    $password = $_POST['password'] ?? ''; // Don't sanitize password
    
    if (empty($email) || empty($password)) {
        $error = __('login_fill_fields');
    } else {
        $result = login($email, $password);
        if ($result['success']) {
            // Maintenance mode: block non-admin logins
            if (getSetting('maintenance_mode', '0')) {
                $loggedUser = getCurrentUser();
                if ($loggedUser && !in_array($loggedUser['role'], [ROLE_SYSTEM_ADMIN, ROLE_DEPARTMENT_ADMIN])) {
                    logout();
                    $error = __('login_maintenance_notice');
                } else {
                    redirect('dashboard.php');
                }
            } else {
                redirect('dashboard.php');
            }
        } else {
            $error = $result['message'];
        }
    }
}

$flash = getFlash();
$appName = getSetting('app_name', 'EasyRide');
$appDescription = getSetting('app_description', (function_exists('app_lang') && app_lang() === 'el') ? 'Λέσχη Μοτοσικλετιστών' : 'Motorcycle Club Portal');
if ($appDescription === 'Λέσχη Μοτοσικλετιστών' && function_exists('app_lang') && app_lang() === 'en') {
    $appDescription = 'Motorcycle Club Portal';
}
$appLogo = getSetting('app_logo', '');
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(app_lang()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= __('login_title') ?> - <?= h($appName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?= rtrim(BASE_URL, '/') ?>/assets/css/theme.css?v=<?= APP_VERSION ?>" rel="stylesheet">
    <style>
        body {
            background: var(--auth-bg-gradient);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        .login-card {
            background: white;
            border-radius: 1rem;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            max-width: 400px;
            width: 100%;
        }
        .login-header {
            background: var(--auth-header-gradient);
            color: white;
            padding: 2rem;
            text-align: center;
            border-radius: 1rem 1rem 0 0;
        }
        .login-body {
            padding: 2rem;
        }
        .btn-login {
            background: var(--primary-gradient);
            border: none;
            padding: 0.75rem;
            font-weight: 500;
        }
        .btn-login:hover {
            background: var(--primary-gradient-hover);
        }
    </style>
</head>
<body>
    <div style="position:fixed;top:16px;right:16px;z-index:9999;"><?= render_lang_switcher() ?></div>
    <div class="py-4 w-100 d-flex justify-content-center">
    <div class="login-card">
        <div class="login-header">
            <?php if (!empty($appLogo) && file_exists(__DIR__ . '/uploads/logos/' . $appLogo)): ?>
                <img src="uploads/logos/<?= h($appLogo) ?>" alt="<?= h($appName) ?>" style="max-height: 60px; margin-bottom: 10px;">
                <h2><?= h($appName) ?></h2>
            <?php else: ?>
                <h2><i class="bi bi-heart-pulse me-2"></i><?= h($appName) ?></h2>
            <?php endif; ?>
            <p class="mb-0 opacity-75"><?= h($appDescription) ?></p>
        </div>
        <div class="login-body">
            <?php if (getSetting('maintenance_mode', '0')): ?>
                <div class="alert alert-warning">
                    <i class="bi bi-tools me-1"></i><?= _t('The system is in maintenance mode. Only administrators can log in.', 'Το σύστημα βρίσκεται σε λειτουργία συντήρησης. Μόνο διαχειριστές μπορούν να συνδεθούν.') ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($flash['error'])): ?>
                <div class="alert alert-danger"><?= h($flash['error']) ?></div>
            <?php endif; ?>
            <?php if (!empty($flash['success'])): ?>
                <div class="alert alert-success"><?= h($flash['success']) ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger"><?= h($error) ?></div>
            <?php endif; ?>
            
            <?php if (defined('DEMO_TABLE_PREFIX') && !empty($GLOBALS['EASYRIDE_DEMO_CONFIG'])):
                $dCfg = $GLOBALS['EASYRIDE_DEMO_CONFIG'];
                $dEl = (app_lang() === 'el');
            ?>
                <div class="alert mb-3" style="background:rgba(245,158,11,0.1); border:1px solid rgba(245,158,11,0.45); border-radius:10px; padding:12px 14px; color:#1e293b;">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <strong style="font-size:0.86rem; color:#9a3412;">
                            <i class="bi bi-lightning-charge-fill"></i>
                            <?= $dEl ? 'Ζωντανό Demo (Αυτόματο Reset 24ω)' : 'Live Demo Sandbox (24h Auto-Reset)' ?>
                        </strong>
                        <span class="badge bg-dark text-warning" style="font-family:monospace; font-size:0.78rem;">
                            <?= $dEl ? 'Reset σε' : 'Resets in' ?> <span data-demo-reset-ts="<?= (int)$dCfg['next_reset_ts'] ?>">--:--:--</span>
                        </span>
                    </div>
                    <div style="font-size:0.78rem; line-height:1.55;">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-1 mb-1">
                            <span><strong>Admin:</strong> <code><?= h($dCfg['admin_email']) ?></code> / <code><?= h($dCfg['admin_password']) ?></code></span>
                            <button type="button" class="btn btn-sm btn-outline-dark py-0 px-2 btn-demo-fill" style="font-size:0.72rem;"
                                    data-demo-email="<?= h($dCfg['admin_email']) ?>" data-demo-pass="<?= h($dCfg['admin_password']) ?>">
                                <?= $dEl ? 'Συμπλήρωση Admin' : 'Fill Admin' ?>
                            </button>
                        </div>
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-1">
                            <span><strong>Rider:</strong> <code><?= h($dCfg['user_email']) ?></code> / <code><?= h($dCfg['user_password']) ?></code></span>
                            <button type="button" class="btn btn-sm btn-outline-dark py-0 px-2 btn-demo-fill" style="font-size:0.72rem;"
                                    data-demo-email="<?= h($dCfg['user_email']) ?>" data-demo-pass="<?= h($dCfg['user_password']) ?>">
                                <?= $dEl ? 'Συμπλήρωση Μέλους' : 'Fill Rider' ?>
                            </button>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <form method="post" action="">
                <?= csrfField() ?>
                <div class="mb-3">
                    <label for="email" class="form-label">Email</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                        <input type="email" class="form-control" id="email" name="email" 
                               value="<?= h(post('email')) ?>" required autofocus>
                    </div>
                </div>
                
                <div class="mb-4">
                    <label for="password" class="form-label"><?= __('login_password') ?></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                        <input type="password" class="form-control" id="password" name="password" required>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary btn-login w-100">
                    <i class="bi bi-box-arrow-in-right me-2"></i><?= __('login_submit') ?>
                </button>
            </form>
            
            <div class="text-center mt-3">
                <a href="forgot-password.php" class="text-muted small">
                    <i class="bi bi-key me-1"></i><?= __('login_forgot_password') ?>
                </a>
            </div>
            
            <?php if (getSetting('registration_enabled', '1') && getSetting('show_register_button', '0')): ?>
            <hr class="my-3">
            <p class="text-center text-muted mb-0">
                <?= __('login_no_account') ?> <a href="register.php"><?= __('register_title') ?></a>
            </p>
            <?php endif; ?>
        </div>
    </div>
    </div><!-- /.py-4 wrapper -->

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <?php if (defined('DEMO_TABLE_PREFIX')): ?>
    <script>
      document.querySelectorAll('.btn-demo-fill').forEach(function(btn) {
        btn.addEventListener('click', function() {
          var e = document.getElementById('email');
          var p = document.getElementById('password');
          if (e) e.value = btn.getAttribute('data-demo-email') || '';
          if (p) p.value = btn.getAttribute('data-demo-pass') || '';
        });
      });
    </script>
    <?php endif; ?>
    <?php if (defined('DEMO_TABLE_PREFIX') && function_exists('saas_demo_countdown_script')) { echo saas_demo_countdown_script(); } ?>

    <footer class="text-center mt-4 pb-3" style="color:rgba(255,255,255,0.7);font-size:0.82rem">
        <div>&copy; <?= date('Y') ?> <?= h($appName) ?>. <?= __('footer_all_rights') ?></div>
        <div class="mt-1">Made with <span style="color:#e74c3c">&hearts;</span> by <strong>Theodore Sfakianakis</strong> &bull; Powered by <a href="https://activeweb.gr" target="_blank" rel="noopener" style="color:rgba(255,255,255,0.85)">ActiveWeb</a></div>
    </footer>
</body>
</html>
