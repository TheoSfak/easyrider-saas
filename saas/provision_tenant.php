<?php
/**
 * EasyRide Clubs SaaS — Automated Tenant Provisioning Worker
 *
 * Provisions isolated per-club databases, imports template schema,
 * sets modular feature flags, and creates Road Captain admin credentials.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/catalog.php';

class EasyRideProvisioner {

    private static array $planLimits = [
        'solo'       => ['max_members' => 1,    'price' => 0,   'default_modules' => ['core']],
        'rookie'     => ['max_members' => 25,   'price' => 19,  'default_modules' => ['core']],
        'cruiser'    => ['max_members' => 50,   'price' => 39,  'default_modules' => ['core', 'live_radar', 'treasury']],
        'chapter'    => ['max_members' => 100,  'price' => 69,  'default_modules' => ['core', 'live_radar', 'academy', 'treasury', 'inventory']],
        'federation' => ['max_members' => 9999, 'price' => 119, 'default_modules' => ['core', 'live_radar', 'academy', 'treasury', 'inventory', 'domain']]
    ];

    /**
     * Executes end-to-end provisioning of a tenant instance in MySQL.
     */
    public static function provision(array $params): array {
        $slug = preg_replace('/[^a-z0-9-]/', '', strtolower(trim($params['slug'] ?? '')));
        $slug = trim($slug, '-');
        if (empty($slug)) {
            throw new InvalidArgumentException("Tenant slug is required.");
        }
        if (saas_is_reserved_slug($slug)) {
            throw new InvalidArgumentException("The club path '/{$slug}' is reserved by the platform.");
        }

        $clubName   = trim($params['name'] ?? ucfirst($slug) . " Club");
        $adminEmail = trim($params['email'] ?? "admin@{$slug}." . SAAS_ROOT_DOMAIN);
        $planId     = strtolower(trim((string)($params['plan'] ?? 'cruiser')));

        $catalogPkg = saas_get_package($planId);
        if (!$catalogPkg && !isset(self::$planLimits[$planId])) {
            $planId = 'rookie';
            $catalogPkg = saas_get_package($planId);
        }

        $defaultMods = $catalogPkg ? $catalogPkg['included_modules'] : (self::$planLimits[$planId]['default_modules'] ?? ['core']);
        $maxMembers  = $catalogPkg ? (int)$catalogPkg['max_members'] : (int)(self::$planLimits[$planId]['max_members'] ?? 25);

        // Determine modules
        $modules = $params['modules'] ?? $defaultMods;
        if (is_string($modules)) {
            $modules = array_filter(array_map('trim', explode(',', $modules)));
        }
        if (!in_array('core', $modules, true)) {
            array_unshift($modules, 'core');
        }
        $modules = array_values(array_unique($modules));
        $dbName       = "easyride_tenant_" . str_replace('-', '_', $slug);
        $tempPassword = $params['password'] ?? bin2hex(random_bytes(5));
        $logs         = [];

        // Connect to Master DB
        $masterDb = get_saas_master_db();
        $rootDb   = get_saas_root_db();

        // 1. Register in Master Registry
        $logs[] = "[1/5] Registering tenant in saas_master: " . saas_club_display_url($slug) . " (Plan: {$planId})";
        $stmt = $masterDb->prepare("
            INSERT INTO `saas_tenants` 
            (`slug`, `club_name`, `admin_email`, `db_name`, `db_user`, `db_pass`, `plan_id`, `max_members`, `modules`, `status`, `grace_period_days`)
            VALUES 
            (:slug, :name, :email, :db, :user, :pass, :plan, :max, :modules, 'active', 14)
            ON DUPLICATE KEY UPDATE 
                `club_name` = VALUES(`club_name`),
                `plan_id` = VALUES(`plan_id`),
                `max_members` = VALUES(`max_members`),
                `modules` = VALUES(`modules`),
                `status` = 'active',
                `grace_start_at` = NULL
        ");

        $stmt->execute([
            ':slug'    => $slug,
            ':name'    => $clubName,
            ':email'   => $adminEmail,
            ':db'      => $dbName,
            ':user'    => SAAS_DB_USER,
            ':pass'    => SAAS_DB_PASS,
            ':plan'    => $planId,
            ':max'     => $maxMembers,
            ':modules' => json_encode($modules)
        ]);

        $tenantId = (int)$masterDb->lastInsertId();
        if ($tenantId === 0) {
            $check = $masterDb->prepare("SELECT id FROM saas_tenants WHERE slug = ?");
            $check->execute([$slug]);
            $tenantId = (int)$check->fetchColumn();
        }

        // 2. Create Isolated Tenant Database (or claim from Hostinger hPanel `saas_db_pool` on Shared/Cloud)
        $dbUser = SAAS_DB_USER;
        $dbPass = SAAS_DB_PASS;
        try {
            $logs[] = "[2/5] Creating dedicated MySQL database: `{$dbName}`";
            $rootDb->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        } catch (PDOException $dbErr) {
            // Check if a pre-created database pool slot exists (for shared/cloud hPanel plans without CREATE DATABASE)
            $pool = null;
            try {
                $masterDb->exec("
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
                $pool = $masterDb->query("SELECT * FROM `saas_db_pool` WHERE `status` = 'available' ORDER BY `id` ASC LIMIT 1")->fetch();
            } catch (Throwable $ignore) {
                $pool = null;
            }

            if (!$pool) {
                throw new RuntimeException(
                    "MySQL user lacks CREATE DATABASE privilege and `saas_db_pool` has no available pre-created databases: " . $dbErr->getMessage()
                );
            }

            $dbName = (string)$pool['db_name'];
            $dbUser = (string)($pool['db_user'] ?: SAAS_DB_USER);
            $dbPass = (string)($pool['db_pass'] ?: SAAS_DB_PASS);
            $masterDb->prepare("UPDATE `saas_db_pool` SET `status` = 'assigned', `assigned_slug` = ?, `assigned_at` = NOW() WHERE `id` = ?")
                     ->execute([$slug, (int)$pool['id']]);
            $masterDb->prepare("UPDATE `saas_tenants` SET `db_name` = ?, `db_user` = ?, `db_pass` = ? WHERE `id` = ?")
                     ->execute([$dbName, $dbUser, $dbPass, $tenantId]);
            $logs[] = "    -> Claimed pre-created Hostinger DB pool slot: `{$dbName}`";
        }

        // 3. Import Base Template Schema
        $templatePath = __DIR__ . '/easyride_template_schema.sql';
        if (file_exists($templatePath)) {
            $logs[] = "[3/5] Importing EasyRide base tables into `{$dbName}`";
            
            // Connect to the tenant database specifically
            $tenantPdo = new PDO(
                "mysql:host=" . SAAS_DB_HOST . ";port=" . SAAS_DB_PORT . ";dbname={$dbName};charset=utf8mb4",
                $dbUser,
                $dbPass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );

            $schemaSql = file_get_contents($templatePath);
            // Strip DELIMITER trigger blocks cleanly
            $schemaSql = preg_replace('/DELIMITER\s+\$\$.*?DELIMITER\s+;/s', '', $schemaSql);

            // Split SQL statements respecting string literals and comments
            $statements = self::splitSqlStatements($schemaSql);

            $tenantPdo->exec("SET FOREIGN_KEY_CHECKS = 0");
            $executed = 0;

            foreach ($statements as $stmtSql) {
                if (strlen($stmtSql) > 5) {
                    try {
                        $tenantPdo->exec($stmtSql);
                        $executed++;
                    } catch (PDOException $e) {
                        if (strpos($e->getMessage(), 'already exists') === false &&
                            strpos($e->getMessage(), 'Duplicate') === false) {
                            $logs[] = "    [SQL Warn] " . substr($e->getMessage(), 0, 120);
                        }
                    }
                }
            }
            $tenantPdo->exec("SET FOREIGN_KEY_CHECKS = 1");
            $logs[] = "    -> Imported {$executed} base schema statements into `{$dbName}`";

            // 4. Create Initial Road Captain Admin User in tenant DB
            $passwordHash = password_hash($tempPassword, PASSWORD_BCRYPT);
            try {
                $userStmt = $tenantPdo->prepare("
                    INSERT INTO `users` (`name`, `email`, `password`, `role`, `member_type`)
                    VALUES (:name, :email, :pass, 'SYSTEM_ADMIN', 'RESCUER')
                    ON DUPLICATE KEY UPDATE `password` = VALUES(`password`)
                ");
                $userStmt->execute([
                    ':name'  => $clubName . " President",
                    ':email' => $adminEmail,
                    ':pass'  => $passwordHash
                ]);
                $logs[] = "[4/5] Created Road Captain administrator in `users` table";
            } catch (Exception $e) {
                $logs[] = "[4/5] Note: Admin user creation deferred ({$e->getMessage()})";
            }

            // 4b. Seed Tenant Club Name in `settings`
            try {
                $setStmt = $tenantPdo->prepare("
                    INSERT INTO `settings` (`setting_key`, `setting_value`)
                    VALUES ('app_name', :app_name)
                    ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
                ");
                $setStmt->execute([':app_name' => $clubName]);
            } catch (Exception $e) {
                // Ignore if settings table differs
            }
        } else {
            $logs[] = "[3/5] Warning: Schema template not found at {$templatePath}; skipped table imports.";
        }

        // 5. Activate Modular Feature Flags
        $logs[] = "[5/5] Activated Modules: [" . implode(', ', $modules) . "]";

        return [
            'status'          => 'success',
            'tenant_id'       => $tenantId,
            'slug'            => $slug,
            'url'             => saas_club_full_url($slug),
            'club_name'       => $clubName,
            'plan_id'         => $planId,
            'max_members'     => $maxMembers,
            'modules'         => $modules,
            'db_name'         => $dbName,
            'admin_email'     => $adminEmail,
            'admin_temp_pass' => $tempPassword,
            'provisioned_at'  => date('Y-m-d H:i:s'),
            'logs'            => $logs
        ];
    }

    /**
     * Quote-aware SQL statement splitter so semicolons inside HTML/CSS seed strings never break.
     */
    private static function splitSqlStatements(string $sql): array {
        $statements = [];
        $current    = '';
        $len        = strlen($sql);
        $inString   = false;
        $quoteChar  = '';

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

            if (!$inString) {
                // Skip -- single-line comments
                if ($ch === '-' && $next === '-') {
                    $eol = strpos($sql, "\n", $i);
                    $i = ($eol === false) ? $len : $eol;
                    continue;
                }
                // Skip /* ... */ block comments unless MySQL conditional /*! ... */
                if ($ch === '/' && $next === '*' && (($i + 2 < $len) ? $sql[$i + 2] !== '!' : true)) {
                    $end = strpos($sql, '*/', $i + 2);
                    $i = ($end === false) ? $len : $end + 1;
                    continue;
                }
                if ($ch === "'" || $ch === '"') {
                    $inString = true;
                    $quoteChar = $ch;
                } elseif ($ch === ';') {
                    $trimmed = trim($current);
                    if ($trimmed !== '') {
                        $statements[] = $trimmed;
                    }
                    $current = '';
                    continue;
                }
            } else {
                if ($ch === '\\') {
                    $current .= $ch . $next;
                    $i++;
                    continue;
                }
                if ($ch === $quoteChar) {
                    if ($next === $quoteChar) {
                        $current .= $ch . $next;
                        $i++;
                        continue;
                    }
                    $inString = false;
                }
            }

            $current .= $ch;
        }

        $trimmed = trim($current);
        if ($trimmed !== '') {
            $statements[] = $trimmed;
        }
        return $statements;
    }
}

// CLI Execution Support
if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $options = getopt('', ['slug:', 'name:', 'email:', 'plan:', 'modules:']);
    if (empty($options['slug'])) {
        echo "Usage: php provision_tenant.php --slug=<club-slug> [--name=<name>] [--email=<email>] [--plan=<plan>] [--modules=radar,treasury]\n";
        exit(1);
    }

    try {
        $result = EasyRideProvisioner::provision($options);
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]) . "\n";
        exit(1);
    }
}
