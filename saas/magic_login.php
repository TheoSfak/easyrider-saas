<?php
/**
 * EasyRide Clubs SaaS — Superadmin Impersonation / One-Time Magic Login Engine
 *
 * Validates a cryptographically secure one-time token, connects to the
 * tenant's isolated database, establishes an authenticated Road Captain session,
 * and seamlessly redirects into the tenant instance.
 *
 * Pure PHP & Native MySQL (MariaDB/PDO) — Zero External Frameworks.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Starts a session scoped to a specific tenant slug (matching EasyRide app's SESSION_NAME).
 */
function saas_start_tenant_session(string $slug): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $sessionName = 'EZR_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $slug);
    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 7200,
        'path'     => '/',
        'secure'   => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name($sessionName);
    session_start();
}

// Handle Exit Impersonation Request
if (isset($_GET['exit_impersonation'])) {
    $exitSlug = preg_replace('/[^a-z0-9-]/', '', strtolower(trim($_GET['club'] ?? '')));
    if ($exitSlug !== '') {
        saas_start_tenant_session($exitSlug);
    } elseif (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    unset(
        $_SESSION['is_impersonating'],
        $_SESSION['impersonator_admin'],
        $_SESSION['impersonated_tenant_id'],
        $_SESSION['impersonated_tenant_slug'],
        $_SESSION['tenant_id'],
        $_SESSION['tenant_slug'],
        $_SESSION['tenant_club_name'],
        $_SESSION['user_id'],
        $_SESSION['user_name'],
        $_SESSION['user_email'],
        $_SESSION['user_role'],
        $_SESSION['role'],
        $_SESSION['login_time'],
        $_SESSION['last_activity']
    );
    // Redirect back to Superadmin dashboard
    header('Location: ../admin/dashboard.php');
    exit;
}

$token = trim($_GET['token'] ?? '');
$dest  = trim($_GET['dest'] ?? 'runtime'); // 'runtime' or 'billing'

if (empty($token) || !preg_match('/^[a-f0-9]{64}$/i', $token)) {
    render_error_screen("Invalid Token", "The impersonation link is invalid or malformed.");
}

$masterDb = get_saas_master_db();

// 1. Verify token in master database
$stmt = $masterDb->prepare("
    SELECT m.id AS token_id, m.token, m.tenant_id, m.created_by, m.used, m.expires_at,
           t.slug, t.club_name, t.admin_email, t.db_name, t.status, t.plan_id
    FROM saas_magic_tokens m
    JOIN saas_tenants t ON m.tenant_id = t.id
    WHERE m.token = ?
");
$stmt->execute([$token]);
$record = $stmt->fetch();

if (!$record) {
    render_error_screen("Token Not Found", "This magic login link does not exist or has already been purged.");
}

if ((int)$record['used'] === 1) {
    render_error_screen("Token Already Consumed", "This one-time magic login link has already been used for security.");
}

if (strtotime($record['expires_at']) < time()) {
    render_error_screen("Token Expired", "This magic login link expired. Magic links are only valid for 15 minutes.");
}

// 2. Invalidate token immediately (Single-Use Guarantee)
$consumeStmt = $masterDb->prepare("UPDATE saas_magic_tokens SET used = 1 WHERE id = ?");
$consumeStmt->execute([$record['token_id']]);

// 3. Connect to the Tenant's Isolated Database
$tenantDbName = $record['db_name'];
$tenantPdo = null;

try {
    $tenantPdo = new PDO(
        "mysql:host=" . SAAS_DB_HOST . ";dbname={$tenantDbName};charset=utf8mb4",
        SAAS_DB_USER,
        SAAS_DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    // If db doesn't match standard name, fallback to easyride_tenant_[slug]
    $fallbackDb = 'easyride_tenant_' . str_replace('-', '_', $record['slug']);
    try {
        $tenantPdo = new PDO(
            "mysql:host=" . SAAS_DB_HOST . ";dbname={$fallbackDb};charset=utf8mb4",
            SAAS_DB_USER,
            SAAS_DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
    } catch (PDOException $e2) {
        render_error_screen("Database Unreachable", "Could not connect to tenant database '{$tenantDbName}': " . $e2->getMessage());
    }
}

// 4. Locate Road Captain / President User
$president = null;

// Search by registered admin email
$userStmt = $tenantPdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
$userStmt->execute([$record['admin_email']]);
$president = $userStmt->fetch();

// Fallback to SYSTEM_ADMIN role
if (!$president) {
    $adminStmt = $tenantPdo->query("SELECT * FROM users WHERE role = 'SYSTEM_ADMIN' ORDER BY id ASC LIMIT 1");
    $president = $adminStmt->fetch();
}

// Fallback to first user in table
if (!$president) {
    $firstStmt = $tenantPdo->query("SELECT * FROM users ORDER BY id ASC LIMIT 1");
    $president = $firstStmt->fetch();
}

// If no users exist, create default road captain on the fly
if (!$president) {
    $insertPresident = $tenantPdo->prepare("
        INSERT INTO users (name, email, password, role, is_active)
        VALUES (?, ?, ?, 'SYSTEM_ADMIN', 1)
    ");
    $insertPresident->execute([
        $record['club_name'] . ' Road Captain',
        $record['admin_email'],
        password_hash('easyrider2026', PASSWORD_BCRYPT)
    ]);
    $userId = (int)$tenantPdo->lastInsertId();
    $president = [
        'id'    => $userId,
        'name'  => $record['club_name'] . ' Road Captain',
        'email' => $record['admin_email'],
        'role'  => 'SYSTEM_ADMIN',
    ];
}

// 5. Establish Authenticated Tenant Session
saas_start_tenant_session($record['slug']);
session_regenerate_id(true);
$_SESSION['csrf_token']               = bin2hex(random_bytes(32));
$_SESSION['user_id']                  = (int)$president['id'];
$_SESSION['user_name']                = $president['name'];
$_SESSION['user_email']               = $president['email'];
$_SESSION['user_role']                = $president['role'] ?? 'SYSTEM_ADMIN';
$_SESSION['role']                     = $president['role'] ?? 'SYSTEM_ADMIN';
$_SESSION['login_time']               = time();
$_SESSION['last_activity']            = time();
$_SESSION['tenant_id']                = (int)$record['tenant_id'];
$_SESSION['tenant_slug']              = $record['slug'];
$_SESSION['tenant_club_name']         = $record['club_name'];
$_SESSION['is_impersonating']         = true;
$_SESSION['impersonator_admin']       = $record['created_by'];
$_SESSION['impersonation_started_at'] = date('Y-m-d H:i:s');

// 6. Redirect to Destination
$redirectTarget = ($dest === 'billing')
    ? saas_club_href($record['slug'], 'billing')
    : saas_club_href($record['slug'], 'dashboard.php');

header("Location: {$redirectTarget}");
exit;

/**
 * Render sleek biker dark error screen
 */
function render_error_screen(string $title, string $message): void {
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8">
      <title>Magic Login Failed — EasyRide SaaS</title>
      <style>
        body { background: #0c0e14; color: #f8fafc; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 20px; box-sizing: border-box; }
        .box { background: #151922; border: 1px solid rgba(239, 68, 68, 0.3); border-radius: 16px; padding: 40px; max-width: 500px; text-align: center; box-shadow: 0 20px 40px rgba(0,0,0,0.6); }
        .icon { font-size: 3.5rem; margin-bottom: 16px; }
        h1 { color: #f87171; margin: 0 0 12px; font-size: 1.6rem; }
        p { color: #94a3b8; font-size: 0.95rem; line-height: 1.5; margin: 0 0 24px; }
        .btn { display: inline-block; background: #e8792c; color: #fff; font-weight: 700; text-decoration: none; padding: 12px 24px; border-radius: 8px; transition: background 0.2s; font-size: 0.9rem; }
        .btn:hover { background: #d0661e; }
      </style>
    </head>
    <body>
      <div class="box">
        <div class="icon">🔒</div>
        <h1><?= htmlspecialchars($title) ?></h1>
        <p><?= htmlspecialchars($message) ?></p>
        <a href="../admin/dashboard.php" class="btn">Return to Master Control Center</a>
      </div>
    </body>
    </html>
    <?php
    exit;
}
