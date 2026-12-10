<?php
/**
 * EasyRide Clubs SaaS — One-Time Production Installer Engine
 *
 * Pure PHP & Native MySQL installer shared by `install.php`.
 * Safely configures `saas/config.local.php`, creates all master DB tables
 * without `CREATE DATABASE` / `USE` conflicts on Hostinger hPanel, seeds
 * default packages/add-ons + Superadmin credentials, and locks `install.lock`.
 */

declare(strict_types=1);

/**
 * Normalizes a domain string (strips protocol, paths, and whitespace).
 */
function saas_installer_normalize_domain(string $rawDomain): string {
    $d = strtolower(trim($rawDomain));
    $d = preg_replace('#^https?://#i', '', $d) ?: '';
    $d = explode('/', $d)[0] ?? '';
    $d = preg_replace('/[^a-z0-9.\-:]/', '', $d) ?: '';
    return trim($d, '. ');
}

/**
 * Validates a MySQL identifier (database name).
 */
function saas_installer_valid_db_name(string $dbName): bool {
    return (bool)preg_match('/^[a-zA-Z0-9_$-]{1,64}$/', $dbName);
}

/**
 * Checks whether this installation is already locked or configured.
 */
function saas_installer_status(string $rootDir): array {
    $lockFile   = $rootDir . '/saas/install.lock';
    $configFile = $rootDir . '/saas/config.local.php';

    if (is_file($lockFile)) {
        $lockData = json_decode((string)@file_get_contents($lockFile), true) ?: [];
        return [
            'locked'      => true,
            'reason'      => 'lock_file',
            'lock_data'   => $lockData,
            'config_file' => is_file($configFile),
        ];
    }

    // Even if lock file was removed manually, refuse overwrite if config.local.php points to a configured DB
    if (is_file($configFile)) {
        require_once $configFile;
        $host = defined('SAAS_DB_HOST') ? (string)SAAS_DB_HOST : '127.0.0.1';
        $port = defined('SAAS_DB_PORT') ? (string)SAAS_DB_PORT : '3306';
        $name = defined('SAAS_DB_NAME') ? (string)SAAS_DB_NAME : '';
        $user = defined('SAAS_DB_USER') ? (string)SAAS_DB_USER : '';
        $pass = defined('SAAS_DB_PASS') ? (string)SAAS_DB_PASS : '';
        if ($name !== '' && $user !== '') {
            try {
                $pdo = new PDO(
                    "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
                    $user,
                    $pass,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );
                $hash = (string)($pdo->query("SELECT `setting_value` FROM `saas_settings` WHERE `setting_key` = 'admin_password_hash' LIMIT 1")->fetchColumn() ?: '');
                if ($hash !== '') {
                    return [
                        'locked'      => true,
                        'reason'      => 'configured_db',
                        'lock_data'   => ['db_name' => $name],
                        'config_file' => true,
                    ];
                }
            } catch (Throwable $ignore) {
                // Config exists cleanly but DB isn't initialized yet — allow installer to finish
            }
        }
    }

    return [
        'locked'      => false,
        'reason'      => null,
        'lock_data'   => [],
        'config_file' => is_file($configFile),
    ];
}

/**
 * Checks PHP version, required extensions, core SQL template, and writable paths.
 */
function saas_installer_preflight(string $rootDir): array {
    $phpOk = version_compare(PHP_VERSION, '8.0.0', '>=');
    $checks = [
        [
            'label'  => 'PHP Version >= 8.0',
            'ok'     => $phpOk,
            'detail' => 'Detected PHP ' . PHP_VERSION,
        ],
    ];

    foreach (['pdo', 'pdo_mysql', 'mysqli', 'json', 'mbstring', 'openssl', 'curl'] as $ext) {
        $loaded = extension_loaded($ext);
        $checks[] = [
            'label'  => "PHP Extension: {$ext}",
            'ok'     => $loaded,
            'detail' => $loaded ? 'Loaded' : 'Missing',
        ];
    }

    $tplFile = $rootDir . '/saas/easyride_template_schema.sql';
    $tplOk = is_file($tplFile) && is_readable($tplFile);
    $checks[] = [
        'label'  => 'Tenant SQL Blueprint (saas/easyride_template_schema.sql)',
        'ok'     => $tplOk,
        'detail' => $tplOk ? number_format((int)filesize($tplFile) / 1024, 1) . ' KB ready' : 'Missing or unreadable',
    ];

    $writablePaths = [
        'saas'                => 'saas/ (writes config.local.php & install.lock)',
        'app/uploads/tenants' => 'app/uploads/tenants/ (club media)',
        'app/logs'            => 'app/logs/ (runtime logs)',
        'app/cache'           => 'app/cache/ (cached templates)',
    ];

    foreach ($writablePaths as $rel => $label) {
        $full = $rootDir . '/' . $rel;
        if (!is_dir($full)) {
            @mkdir($full, 0775, true);
        }
        $writable = is_dir($full) && is_writable($full);
        $checks[] = [
            'label'  => $label,
            'ok'     => $writable,
            'detail' => $writable ? 'Writable' : 'Not writable (chmod 755/775 required)',
        ];
    }

    $allOk = true;
    foreach ($checks as $c) {
        if (!$c['ok']) {
            $allOk = false;
            break;
        }
    }

    return ['all_ok' => $allOk, 'checks' => $checks];
}

/**
 * Connects to the configured MySQL database and detects provisioning mode.
 */
function saas_installer_connect_db(array $cfg): array {
    $host     = trim((string)($cfg['db_host'] ?? '127.0.0.1'));
    $port     = trim((string)($cfg['db_port'] ?? '3306'));
    $dbName   = trim((string)($cfg['db_name'] ?? ''));
    $dbUser   = trim((string)($cfg['db_user'] ?? ''));
    $dbPass   = (string)($cfg['db_pass'] ?? '');
    $createDb = !empty($cfg['create_db']);

    if ($host === '' || $port === '' || $dbName === '' || $dbUser === '') {
        throw new InvalidArgumentException('MySQL host, port, database name, and username are required.');
    }
    if (!ctype_digit($port)) {
        throw new InvalidArgumentException('MySQL port must be numeric (typically 3306).');
    }
    if (!saas_installer_valid_db_name($dbName)) {
        throw new InvalidArgumentException('Database name contains unsupported characters.');
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci',
    ];

    if ($createDb) {
        $rootPdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $dbUser, $dbPass, $options);
        $rootPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass, $options);
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $canCreateDb = function_exists('saas_mysql_can_create_db')
        ? saas_mysql_can_create_db($pdo)
        : false;

    $poolCount = 0;
    if (in_array('saas_db_pool', $tables, true)) {
        $poolCount = (int)$pdo->query("SELECT COUNT(*) FROM `saas_db_pool` WHERE `status` = 'available'")->fetchColumn();
    }

    return [
        'pdo'            => $pdo,
        'existing_tables'=> count($tables),
        'can_create_db'  => $canCreateDb,
        'pool_available' => $poolCount,
        'mode_label'     => $canCreateDb ? 'AUTO CREATE_DB' : "POOL MODE ({$poolCount} free slots)",
    ];
}

/**
 * Installs all Master SaaS tables, default settings, packages/add-ons, and Superadmin account.
 */
function saas_installer_install_schema(PDO $pdo, array $opts): array {
    $domain     = saas_installer_normalize_domain((string)($opts['root_domain'] ?? 'theeasyride.eu')) ?: 'theeasyride.eu';
    $adminEmail = trim((string)($opts['admin_email'] ?? ''));
    $adminPass  = (string)($opts['admin_password'] ?? '');

    if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Please provide a valid Superadmin email address.');
    }
    if (strlen($adminPass) < 8) {
        throw new InvalidArgumentException('Superadmin password must be at least 8 characters long.');
    }

    // Core Master Tables (created directly in target database — no CREATE DATABASE / USE)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `saas_settings` (
            `setting_key` VARCHAR(64) PRIMARY KEY,
            `setting_value` TEXT NULL,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `saas_tenants` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `slug` VARCHAR(64) NOT NULL UNIQUE COMMENT 'Club folder slug (e.g. theeasyride.eu/ironriders)',
            `club_name` VARCHAR(128) NOT NULL,
            `admin_email` VARCHAR(128) NOT NULL,
            `db_name` VARCHAR(64) NOT NULL,
            `db_user` VARCHAR(64) NOT NULL,
            `db_pass` VARCHAR(128) NOT NULL,
            `table_prefix` VARCHAR(32) NOT NULL DEFAULT '',
            `plan_id` VARCHAR(64) NOT NULL DEFAULT 'club-50',
            `max_members` INT UNSIGNED NOT NULL DEFAULT 50,
            `max_radar_riders` INT UNSIGNED NOT NULL DEFAULT 0,
            `radar_tier_slug` VARCHAR(64) NOT NULL DEFAULT '',
            `modules` JSON NOT NULL,
            `custom_domain` VARCHAR(128) NULL UNIQUE,
            `status` ENUM('active', 'grace_period', 'suspended', 'archived') NOT NULL DEFAULT 'active',
            `grace_period_days` SMALLINT UNSIGNED NOT NULL DEFAULT 14,
            `grace_start_at` DATETIME NULL,
            `current_period_end` DATETIME NULL,
            `stripe_customer_id` VARCHAR(128) NULL,
            `stripe_subscription_id` VARCHAR(128) NULL,
            `paypal_order_id` VARCHAR(128) NULL,
            `paypal_subscription_id` VARCHAR(128) NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_slug` (`slug`),
            INDEX `idx_db_name` (`db_name`),
            INDEX `idx_status` (`status`),
            INDEX `idx_custom_domain` (`custom_domain`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `saas_invoices` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `tenant_id` INT UNSIGNED NOT NULL,
            `amount_cents` INT UNSIGNED NOT NULL,
            `currency` VARCHAR(3) NOT NULL DEFAULT 'EUR',
            `payment_gateway` VARCHAR(32) NOT NULL DEFAULT 'stripe',
            `gateway_invoice_id` VARCHAR(128) NULL,
            `status` ENUM('paid', 'open', 'uncollectible', 'refunded') NOT NULL DEFAULT 'paid',
            `paid_at` DATETIME NULL,
            `pdf_receipt_url` VARCHAR(255) NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (`tenant_id`) REFERENCES `saas_tenants`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `saas_magic_tokens` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `token` VARCHAR(64) NOT NULL UNIQUE,
            `tenant_id` INT UNSIGNED NOT NULL,
            `created_by` VARCHAR(128) NOT NULL,
            `used` TINYINT(1) NOT NULL DEFAULT 0,
            `expires_at` DATETIME NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_token` (`token`),
            FOREIGN KEY (`tenant_id`) REFERENCES `saas_tenants`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Shared idempotent schemas for DB Pool, Catalog (Packages & Add-ons), Coupons, Payments & Email Logs
    saas_ensure_db_pool_table($pdo);
    saas_ensure_catalog_tables($pdo);
    require_once __DIR__ . '/coupons.php';
    saas_ensure_coupon_tables($pdo);
    require_once __DIR__ . '/marketing.php';
    saas_ensure_marketing_tables($pdo);
    saas_ensure_payment_tables($pdo);
    saas_ensure_email_tables($pdo);
    require_once __DIR__ . '/retention.php';
    saas_ensure_retention_schema($pdo);

    // Seed baseline defaults without clobbering existing configured keys
    $defaults = [
        ['grace_period_default_days', '14'],
        ['stripe_enabled', '1'],
        ['stripe_mode', 'test'],
        ['stripe_publishable_key', ''],
        ['stripe_secret_key', ''],
        ['stripe_webhook_secret', ''],
        ['paypal_enabled', '1'],
        ['paypal_mode', 'sandbox'],
        ['paypal_client_id', ''],
        ['paypal_client_secret', ''],
        ['paypal_webhook_id', ''],
        ['paypal_currency', 'EUR'],
        ['google_pay_enabled', '1'],
        ['google_pay_merchant_id', ''],
        ['google_pay_merchant_name', 'EasyRide Clubs'],
        ['apple_pay_enabled', '1'],
        ['apple_pay_merchant_id', ''],
        ['allow_free_solo_tier', '0'],
        ['bank_deposit_enabled', '1'],
        ['bank_account_holder', 'EasyRide Clubs SaaS'],
        ['bank_name', 'Eurobank / SEPA Business'],
        ['bank_iban', ''],
        ['bank_bic', ''],
        ['iris_enabled', '1'],
        ['iris_merchant_id', ''],
        ['iris_recipient_name', 'EasyRide Clubs SaaS'],
        ['smtp_enabled', '0'],
        ['smtp_host', ''],
        ['smtp_port', '587'],
        ['smtp_encryption', 'tls'],
        ['smtp_user', ''],
        ['smtp_pass', ''],
        ['smtp_from_email', 'noreply@' . $domain],
        ['smtp_from_name', 'EasyRide Clubs'],
    ];

    $insIgnore = $pdo->prepare("INSERT IGNORE INTO `saas_settings` (`setting_key`, `setting_value`) VALUES (?, ?)");
    foreach ($defaults as [$k, $v]) {
        $insIgnore->execute([$k, $v]);
    }

    // Explicitly save chosen production domain & Superadmin account
    $upsert = $pdo->prepare("
        INSERT INTO `saas_settings` (`setting_key`, `setting_value`)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
    ");
    require_once __DIR__ . '/demo_manager.php';

    $upsert->execute(['app_root_domain', $domain]);
    $upsert->execute(['admin_email', $adminEmail]);
    $upsert->execute(['admin_password_hash', password_hash($adminPass, PASSWORD_BCRYPT)]);

    // Provision `/demo` (`demo_*` prefixed tables in this same Master DB) + 24h countdown
    saas_demo_reset($pdo, [
        'admin_email' => 'admin@demo.' . $domain,
        'user_email'  => 'rider@demo.' . $domain,
    ]);

    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN) ?: [];
    return [
        'domain'      => $domain,
        'admin_email' => $adminEmail,
        'table_count' => count($tables),
        'tables'      => $tables,
    ];
}

/**
 * Writes `saas/config.local.php` and `saas/install.lock` cleanly.
 */
function saas_installer_write_files(string $rootDir, array $cfg, array $installMeta): void {
    $configFile = $rootDir . '/saas/config.local.php';
    $lockFile   = $rootDir . '/saas/install.lock';

    $host   = var_export((string)$cfg['db_host'], true);
    $port   = var_export((string)$cfg['db_port'], true);
    $name   = var_export((string)$cfg['db_name'], true);
    $user   = var_export((string)$cfg['db_user'], true);
    $pass   = var_export((string)$cfg['db_pass'], true);
    $domain = var_export((string)$installMeta['domain'], true);
    $ts     = gmdate('c');

    $php = <<<PHP
<?php
/**
 * EasyRide Clubs SaaS — Production Local Configuration
 * Generated automatically by install.php on {$ts}
 * Gitignored so Hostinger Git auto-deployments never overwrite live credentials.
 */

define('SAAS_DB_HOST', {$host});
define('SAAS_DB_PORT', {$port});
define('SAAS_DB_NAME', {$name});
define('SAAS_DB_USER', {$user});
define('SAAS_DB_PASS', {$pass});
define('SAAS_ROOT_DOMAIN', {$domain});
PHP;

    if (@file_put_contents($configFile, $php . "\n", LOCK_EX) === false) {
        throw new RuntimeException('Failed to write saas/config.local.php. Check folder permissions.');
    }

    $lockPayload = json_encode([
        'installed_at'      => $ts,
        'domain'            => $installMeta['domain'],
        'db_name'           => $cfg['db_name'],
        'provisioning_mode' => $installMeta['provisioning_mode'],
        'tables_created'    => $installMeta['table_count'],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

    if (@file_put_contents($lockFile, $lockPayload . "\n", LOCK_EX) === false) {
        throw new RuntimeException('Failed to write saas/install.lock. Check folder permissions.');
    }
}
