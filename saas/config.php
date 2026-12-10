<?php
/**
 * EasyRide Clubs SaaS — Master Configuration & Database Connection
 */

declare(strict_types=1);

// Load gitignored local production overrides if present (Hostinger / Cloud VPS)
if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

if (!defined('SAAS_DB_HOST')) define('SAAS_DB_HOST', getenv('SAAS_DB_HOST') ?: '127.0.0.1');
if (!defined('SAAS_DB_PORT')) define('SAAS_DB_PORT', getenv('SAAS_DB_PORT') ?: '3306');
if (!defined('SAAS_DB_USER')) define('SAAS_DB_USER', getenv('SAAS_DB_USER') ?: 'root');
if (!defined('SAAS_DB_PASS')) define('SAAS_DB_PASS', getenv('SAAS_DB_PASS') ?: '');
if (!defined('SAAS_DB_NAME')) define('SAAS_DB_NAME', getenv('SAAS_DB_NAME') ?: 'easyride_saas_master');

if (!defined('SAAS_STRIPE_SECRET_KEY')) define('SAAS_STRIPE_SECRET_KEY', getenv('STRIPE_SECRET_KEY') ?: 'sk_test_easyride_mock_secret');
if (!defined('SAAS_STRIPE_WEBHOOK_SECRET')) define('SAAS_STRIPE_WEBHOOK_SECRET', getenv('STRIPE_WEBHOOK_SECRET') ?: 'whsec_easyride_mock_secret');
if (!defined('SAAS_IRIS_MERCHANT_ID')) define('SAAS_IRIS_MERCHANT_ID', getenv('IRIS_MERCHANT_ID') ?: 'IRIS_MOCK_MERCHANT_EZR');

// PayPal Payment Gateway Configuration
if (!defined('SAAS_PAYPAL_MODE')) define('SAAS_PAYPAL_MODE', getenv('PAYPAL_MODE') ?: 'sandbox');
if (!defined('SAAS_PAYPAL_CLIENT_ID')) define('SAAS_PAYPAL_CLIENT_ID', getenv('PAYPAL_CLIENT_ID') ?: '');
if (!defined('SAAS_PAYPAL_CLIENT_SECRET')) define('SAAS_PAYPAL_CLIENT_SECRET', getenv('PAYPAL_CLIENT_SECRET') ?: '');
if (!defined('SAAS_PAYPAL_WEBHOOK_ID')) define('SAAS_PAYPAL_WEBHOOK_ID', getenv('PAYPAL_WEBHOOK_ID') ?: '');

/**
 * Ensures `saas_tenants.table_prefix` exists and `db_name` is non-unique (required for shared-DB prefix mode).
 */
function saas_ensure_tenant_prefix_column(PDO $db): void {
    static $ensured = false;
    if ($ensured) {
        return;
    }
    try {
        if (!$db->query("SHOW COLUMNS FROM `saas_tenants` LIKE 'table_prefix'")->fetch()) {
            $db->exec("ALTER TABLE `saas_tenants` ADD COLUMN `table_prefix` VARCHAR(32) NOT NULL DEFAULT '' AFTER `db_pass`");
        }
        $idxRows = $db->query("SHOW INDEX FROM `saas_tenants` WHERE Column_name = 'db_name' AND Non_unique = 0")->fetchAll();
        foreach ($idxRows as $idx) {
            $keyName = (string)($idx['Key_name'] ?? '');
            if ($keyName !== '' && $keyName !== 'PRIMARY') {
                $db->exec("ALTER TABLE `saas_tenants` DROP INDEX `{$keyName}`");
            }
        }
        if (!$db->query("SHOW INDEX FROM `saas_tenants` WHERE Key_name = 'idx_db_name'")->fetch()) {
            $db->exec("ALTER TABLE `saas_tenants` ADD INDEX `idx_db_name` (`db_name`)");
        }
    } catch (Throwable $e) {
        // Ignore if table doesn't exist yet during installer bootstrap
    }
    $ensured = true;
}

/**
 * Returns the sanitized table prefix for a tenant record (empty string for dedicated DBs).
 */
function saas_tenant_table_prefix(array $tenant): string {
    $prefix = trim((string)($tenant['table_prefix'] ?? ''));
    return ($prefix !== '' && preg_match('/^[a-z0-9_]+$/', $prefix)) ? $prefix : '';
}

/**
 * Escapes LIKE wildcards (`\`, `%`, `_`) for SHOW TABLES LIKE / INFORMATION_SCHEMA filters.
 */
function saas_escape_like(string $value): string {
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
}

/**
 * Opens a PDO connection to a tenant vault, wrapping with SaaSPrefixedPDO if `table_prefix` is set.
 */
function saas_open_tenant_pdo(array $tenant, ?string $overrideDbName = null): PDO {
    $dbName = $overrideDbName ?? (string)$tenant['db_name'];
    $creds  = saas_tenant_db_credentials($tenant);
    $prefix = saas_tenant_table_prefix($tenant);
    $dsn    = "mysql:host=" . SAAS_DB_HOST . ";port=" . SAAS_DB_PORT . ";dbname={$dbName};charset=utf8mb4";

    if ($prefix !== '') {
        require_once __DIR__ . '/demo_manager.php';
        return new SaaSPrefixedPDO($dsn, $creds['user'], $creds['pass'], saas_pdo_options(), $prefix);
    }

    return new PDO($dsn, $creds['user'], $creds['pass'], saas_pdo_options());
}

/**
 * Resolves tenant DB credentials (supports pre-created pool users or master MySQL user).
 */
function saas_tenant_db_credentials(array $tenant): array {
    $u = trim((string)($tenant['db_user'] ?? ''));
    // Legacy/seeded placeholder users fall back to platform SAAS_DB_USER/PASS
    if ($u !== '' && !in_array($u, ['root', 'easyride_user'], true)) {
        return ['user' => $u, 'pass' => (string)($tenant['db_pass'] ?? SAAS_DB_PASS)];
    }
    return ['user' => SAAS_DB_USER, 'pass' => SAAS_DB_PASS];
}

/**
 * Returns reserved root path slugs that cannot be registered as club folders.
 */
function saas_reserved_slugs(): array {
    return [
        'admin', 'saas', 'app', 'assets', 'css', 'js', 'includes', 'languages',
        'api', 'www', 'club', 'clubs', 'c', 'billing', 'index',
        'features', 'modules', 'pricing', 'how-it-works', 'about', 'contact',
        'login', 'logout', 'register', 'dashboard', 'health', 'webhook',
        'webhooks', 'cron', 'robots', 'sitemap', 'favicon', 'mockups',
        'forgot-password', 'reset-password', 'verify-email', 'guest-join', 'install', 'demo',
        'module-radar', 'module-academy', 'module-treasury', 'module-inventory', 'module-domain', 'stack-calculator'
    ];
}

/**
 * Ensures the Hostinger shared/cloud DB pool table exists in the master DB.
 */
function saas_ensure_db_pool_table(PDO $db): void {
    $db->exec("
        CREATE TABLE IF NOT EXISTS `saas_db_pool` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `db_name` VARCHAR(64) NOT NULL UNIQUE,
            `db_user` VARCHAR(64) NOT NULL,
            `db_pass` VARCHAR(128) NOT NULL DEFAULT '',
            `status` ENUM('available', 'assigned') NOT NULL DEFAULT 'available',
            `assigned_slug` VARCHAR(64) NULL,
            `assigned_at` DATETIME NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

/**
 * Checks whether the current MySQL user has global CREATE DATABASE privileges.
 */
function saas_mysql_can_create_db(PDO $db): bool {
    try {
        $grants = $db->query("SHOW GRANTS FOR CURRENT_USER()")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($grants as $g) {
            if (stripos($g, 'ALL PRIVILEGES ON *.*') !== false || stripos($g, 'CREATE ON *.*') !== false || stripos($g, 'GRANT CREATE,') !== false) {
                return true;
            }
        }
    } catch (Throwable $e) {
        return false;
    }
    return false;
}

/**
 * Checks whether a slug is reserved by the platform.
 */
function saas_is_reserved_slug(string $slug): bool {
    $clean = preg_replace('/[^a-z0-9-]/', '', strtolower(trim($slug)));
    return $clean === '' || in_array($clean, saas_reserved_slugs(), true);
}

/**
 * Computes the web base path for this installation (e.g. '/easyride-saas' on XAMPP, '' on root domain).
 */
function saas_base_path(): string {
    static $basePath = null;
    if ($basePath !== null) {
        return $basePath;
    }

    $projectRoot = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: '');
    $docRoot     = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');

    if ($projectRoot !== '' && $docRoot !== '') {
        $docRoot = rtrim($docRoot, '/');
        if (stripos($projectRoot, $docRoot) === 0) {
            $rel = substr($projectRoot, strlen($docRoot));
            $basePath = rtrim($rel ?: '', '/');
            return $basePath;
        }
    }

    $basePath = '';
    return $basePath;
}

/**
 * Returns the HTML <base> href ending with '/'.
 */
function saas_base_url(): string {
    $path = saas_base_path();
    return ($path === '' ? '' : $path) . '/';
}

/**
 * Returns the display folder address for a club (e.g. 'theeasyride.eu/creteriders').
 */
function saas_club_display_url(string $slug): string {
    return SAAS_ROOT_DOMAIN . '/' . rawurlencode($slug);
}

/**
 * Returns the canonical HTTPS folder URL for a club (e.g. 'https://theeasyride.eu/creteriders').
 */
function saas_club_full_url(string $slug): string {
    return 'https://' . saas_club_display_url($slug);
}

/**
 * Returns a local/environment-aware href to a club folder or subpath (e.g. '/easyride-saas/creteriders' or '/creteriders/billing').
 */
function saas_club_href(string $slug, string $subpath = ''): string {
    $base = saas_base_path() . '/' . rawurlencode($slug);
    if ($subpath !== '') {
        $base .= '/' . ltrim($subpath, '/');
    }
    return $base;
}

/**
 * Fetch a persistent setting from saas_settings with fallback.
 */
function get_saas_setting(string $key, ?string $default = null): ?string {
    static $cache = null;
    if ($cache === null) {
        try {
            $db = get_saas_master_db();
            $stmt = $db->query("SELECT setting_key, setting_value FROM saas_settings");
            $cache = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
        } catch (Throwable $e) {
            $cache = [];
        }
    }
    return $cache[$key] ?? $default;
}

/**
 * Returns standardized PDO options forcing utf8mb4_unicode_ci session collation.
 */
function saas_pdo_options(array $extra = []): array {
    return $extra + [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci',
    ];
}

/**
 * Returns a PDO connection to the SaaS Master Database.
 */
function get_saas_master_db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host=" . SAAS_DB_HOST . ";port=" . SAAS_DB_PORT . ";dbname=" . SAAS_DB_NAME . ";charset=utf8mb4";
        $pdo = new PDO($dsn, SAAS_DB_USER, SAAS_DB_PASS, saas_pdo_options());
    }
    return $pdo;
}

/**
 * Returns a PDO connection to the MySQL server root (without specifying dbname).
 * Used when creating/dropping tenant databases.
 */
function get_saas_root_db(): PDO {
    $dsn = "mysql:host=" . SAAS_DB_HOST . ";port=" . SAAS_DB_PORT . ";charset=utf8mb4";
    return new PDO($dsn, SAAS_DB_USER, SAAS_DB_PASS, saas_pdo_options());
}

// Resolve root domain from env or saas_settings (with safe fallback)
if (!defined('SAAS_ROOT_DOMAIN')) {
    $envDomain = getenv('SAAS_ROOT_DOMAIN');
    $dbDomain  = $envDomain ? $envDomain : get_saas_setting('app_root_domain', 'theeasyride.eu');
    define('SAAS_ROOT_DOMAIN', trim((string)($dbDomain ?: 'theeasyride.eu')));
}

/**
 * Returns true strictly when executing on a local development host (localhost / 127.0.0.1).
 */
function saas_is_local_dev(): bool {
    $serverName = strtolower(trim((string)($_SERVER['SERVER_NAME'] ?? '')));
    $httpHost   = strtolower(preg_replace('/:\d+$/', '', trim((string)($_SERVER['HTTP_HOST'] ?? ''))));
    return in_array($serverName, ['localhost', '127.0.0.1'], true)
        || in_array($httpHost, ['localhost', '127.0.0.1'], true);
}

function saas_is_https_request(): bool {
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((string)($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }
    return strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/**
 * Starts a session scoped to a specific tenant slug (matching EasyRide app's SESSION_NAME).
 */
if (!function_exists('saas_start_tenant_session')) {
    function saas_start_tenant_session(string $slug): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $sessionName = 'EZR_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $slug);
        $isSecure = saas_is_https_request();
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
}
