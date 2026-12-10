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
        'club-50'    => ['max_members' => 50,   'price' => 15, 'default_modules' => ['core']],
        'club-150'   => ['max_members' => 150,  'price' => 25, 'default_modules' => ['core']],
        'club-300'   => ['max_members' => 300,  'price' => 39, 'default_modules' => ['core']],
        'club-500'   => ['max_members' => 500,  'price' => 55, 'default_modules' => ['core']],
        // Legacy aliases for backwards compatibility
        'rookie'     => ['max_members' => 50,   'price' => 15, 'default_modules' => ['core']],
        'cruiser'    => ['max_members' => 150,  'price' => 25, 'default_modules' => ['core']],
        'chapter'    => ['max_members' => 300,  'price' => 39, 'default_modules' => ['core']],
        'federation' => ['max_members' => 500,  'price' => 55, 'default_modules' => ['core']],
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
        $planId     = strtolower(trim((string)($params['plan'] ?? 'club-150')));

        $catalogPkg = saas_get_package($planId);
        if (!$catalogPkg && !isset(self::$planLimits[$planId])) {
            $planId = 'club-50';
            $catalogPkg = saas_get_package($planId);
        }

        $defaultMods = $catalogPkg ? $catalogPkg['included_modules'] : (self::$planLimits[$planId]['default_modules'] ?? ['core']);
        $tierCalc    = saas_calculate_member_tier_price($planId, (int)($params['max_members'] ?? 0));
        $planId      = $tierCalc['plan_id'];
        $maxMembers  = (int)$tierCalc['max_members'];

        // Resolve Live GPS Radar Tier (`5 / 10 / 15 / 20 / 30`)
        $radarTierSlug  = strtolower(trim((string)($params['radar_tier'] ?? '')));
        $maxRadarRiders = max(0, (int)($params['max_radar_riders'] ?? 0));
        $gpsTier = $radarTierSlug !== '' ? saas_get_gps_tier($radarTierSlug) : ($maxRadarRiders > 0 ? saas_get_gps_tier_by_capacity($maxRadarRiders) : null);
        if ($gpsTier) {
            $radarTierSlug  = $gpsTier['slug'];
            $maxRadarRiders = (int)$gpsTier['max_radar_riders'];
        } elseif ($maxRadarRiders === 0) {
            $radarTierSlug = '';
        }

        // Determine modules
        $modules = $params['modules'] ?? $defaultMods;
        if (is_string($modules)) {
            $modules = array_filter(array_map('trim', explode(',', $modules)));
        }
        if ($maxRadarRiders > 0 && !in_array('live_radar', $modules, true) && !in_array('radar', $modules, true)) {
            $modules[] = 'live_radar';
        }
        if ($maxRadarRiders === 0) {
            $modules = array_values(array_diff($modules, ['live_radar', 'radar']));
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
        saas_ensure_catalog_tables($masterDb);
        saas_ensure_tenant_prefix_column($masterDb);

        // Prevent overwriting an existing active club & resetting its Road Captain password on duplicate replay
        $allowOverwrite = !empty($params['allow_overwrite']);
        $existingStmt = $masterDb->prepare("SELECT * FROM `saas_tenants` WHERE `slug` = ? LIMIT 1");
        $existingStmt->execute([$slug]);
        $existingTenant = $existingStmt->fetch();
        if ($existingTenant && !$allowOverwrite) {
            $existingMods = json_decode((string)($existingTenant['modules'] ?? '[]'), true) ?: ['core'];
            return [
                'status'              => 'success',
                'already_provisioned' => true,
                'tenant_id'           => (int)$existingTenant['id'],
                'slug'                => $existingTenant['slug'],
                'url'                 => saas_club_full_url($existingTenant['slug']),
                'club_name'           => $existingTenant['club_name'],
                'plan_id'             => $existingTenant['plan_id'],
                'max_members'         => (int)$existingTenant['max_members'],
                'max_radar_riders'    => (int)($existingTenant['max_radar_riders'] ?? 0),
                'radar_tier_slug'     => (string)($existingTenant['radar_tier_slug'] ?? ''),
                'modules'             => $existingMods,
                'db_name'             => $existingTenant['db_name'],
                'table_prefix'        => saas_tenant_table_prefix($existingTenant),
                'admin_email'         => $existingTenant['admin_email'],
                'admin_temp_pass'     => '(existing account preserved)',
                'provisioned_at'      => $existingTenant['created_at'] ?? date('Y-m-d H:i:s'),
                'logs'                => ["[1/5] Tenant '{$slug}' already provisioned; preserved existing DB & credentials."]
            ];
        }

        // 1. Register in Master Registry
        $logs[] = "[1/5] Registering tenant in saas_master: " . saas_club_display_url($slug) . " (Plan: {$planId}, Members: {$maxMembers}, GPS: {$maxRadarRiders})";
        $stmt = $masterDb->prepare("
            INSERT INTO `saas_tenants` 
            (`slug`, `club_name`, `admin_email`, `db_name`, `db_user`, `db_pass`, `plan_id`, `max_members`, `max_radar_riders`, `radar_tier_slug`, `modules`, `status`, `grace_period_days`)
            VALUES 
            (:slug, :name, :email, :db, :user, :pass, :plan, :max, :max_radar, :radar_slug, :modules, 'active', 14)
            ON DUPLICATE KEY UPDATE 
                `club_name` = VALUES(`club_name`),
                `plan_id` = VALUES(`plan_id`),
                `max_members` = VALUES(`max_members`),
                `max_radar_riders` = VALUES(`max_radar_riders`),
                `radar_tier_slug` = VALUES(`radar_tier_slug`),
                `modules` = VALUES(`modules`),
                `status` = 'active',
                `grace_start_at` = NULL
        ");

        $stmt->execute([
            ':slug'       => $slug,
            ':name'       => $clubName,
            ':email'      => $adminEmail,
            ':db'         => $dbName,
            ':user'       => SAAS_DB_USER,
            ':pass'       => SAAS_DB_PASS,
            ':plan'       => $planId,
            ':max'        => $maxMembers,
            ':max_radar'  => $maxRadarRiders,
            ':radar_slug' => $radarTierSlug,
            ':modules'    => json_encode($modules)
        ]);

        $tenantId = (int)$masterDb->lastInsertId();
        if ($tenantId === 0) {
            $check = $masterDb->prepare("SELECT id FROM saas_tenants WHERE slug = ?");
            $check->execute([$slug]);
            $tenantId = (int)$check->fetchColumn();
        }

        // 2. Create Isolated Tenant Database (or claim `saas_db_pool` slot, or fall back to prefixed tables inside Master DB)
        $dbUser = SAAS_DB_USER;
        $dbPass = SAAS_DB_PASS;
        $tablePrefix = '';
        try {
            if (!empty($params['force_prefix'])) {
                throw new PDOException('Forced prefix-mode provisioning');
            }
            $logs[] = "[2/5] Creating dedicated MySQL database: `{$dbName}`";
            $rootDb->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        } catch (PDOException $dbErr) {
            // Check if a pre-created database pool slot exists (for shared/cloud hPanel plans without CREATE DATABASE)
            $pool = null;
            try {
                saas_ensure_db_pool_table($masterDb);
                $pool = $masterDb->query("SELECT * FROM `saas_db_pool` WHERE `status` = 'available' ORDER BY `id` ASC LIMIT 1")->fetch();
            } catch (Throwable $ignore) {
                $pool = null;
            }

            if ($pool) {
                $dbName = (string)$pool['db_name'];
                $dbUser = (string)($pool['db_user'] ?: SAAS_DB_USER);
                $dbPass = (string)($pool['db_pass'] ?: SAAS_DB_PASS);
                $masterDb->prepare("UPDATE `saas_db_pool` SET `status` = 'assigned', `assigned_slug` = ?, `assigned_at` = NOW() WHERE `id` = ?")
                         ->execute([$slug, (int)$pool['id']]);
                $masterDb->prepare("UPDATE `saas_tenants` SET `db_name` = ?, `db_user` = ?, `db_pass` = ?, `table_prefix` = '' WHERE `id` = ?")
                         ->execute([$dbName, $dbUser, $dbPass, $tenantId]);
                $logs[] = "    -> Claimed pre-created Hostinger DB pool slot: `{$dbName}`";
            } else {
                // Automatic Shared-DB Table-Prefix Fallback (zero manual DB pre-creation required)
                $tablePrefix = 'c' . $tenantId . '_';
                $dbName = SAAS_DB_NAME;
                $dbUser = SAAS_DB_USER;
                $dbPass = SAAS_DB_PASS;
                $masterDb->prepare("UPDATE `saas_tenants` SET `db_name` = ?, `db_user` = ?, `db_pass` = ?, `table_prefix` = ? WHERE `id` = ?")
                         ->execute([$dbName, $dbUser, $dbPass, $tablePrefix, $tenantId]);
                $logs[] = "    -> CREATE DATABASE unavailable & DB pool empty; auto-provisioned prefixed tables (`{$tablePrefix}*`) inside `{$dbName}`";
            }
        }

        // 3. Import Base Template Schema
        $templatePath = __DIR__ . '/easyride_template_schema.sql';
        if (file_exists($templatePath)) {
            $logs[] = "[3/5] Importing EasyRide base tables into `{$dbName}`" . ($tablePrefix !== '' ? " (prefix `{$tablePrefix}`)" : '');

            $tenantPdo = saas_open_tenant_pdo([
                'db_name'      => $dbName,
                'db_user'      => $dbUser,
                'db_pass'      => $dbPass,
                'table_prefix' => $tablePrefix,
            ]);

            $schemaSql = file_get_contents($templatePath);
            // Strip DELIMITER trigger blocks cleanly (supports both ;; and $$ delimiters)
            $schemaSql = preg_replace('/DELIMITER\s+(?:;;|\$\$).*?DELIMITER\s*;/si', '', $schemaSql) ?: $schemaSql;

            // Split SQL statements respecting string literals and comments
            $statements = self::splitSqlStatements($schemaSql);

            $tenantPdo->exec("SET FOREIGN_KEY_CHECKS = 0");
            $executed = 0;

            foreach ($statements as $stmtSql) {
                $trimmedStmt = trim($stmtSql);
                if (strlen($trimmedStmt) > 5 && stripos($trimmedStmt, 'DELIMITER') !== 0) {
                    try {
                        $tenantPdo->exec($trimmedStmt);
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

            // 4. Create Initial Road Captain Admin User in tenant DB (marked email-verified)
            $passwordHash = password_hash($tempPassword, PASSWORD_BCRYPT);
            try {
                $userStmt = $tenantPdo->prepare("
                    INSERT INTO `users` (`name`, `email`, `password`, `role`, `member_type`, `email_verified_at`)
                    VALUES (:name, :email, :pass, 'SYSTEM_ADMIN', 'RESCUER', NOW())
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

            // 4b. Seed Tenant Club Name & Module Navigation Flags in `settings`
            try {
                $setStmt = $tenantPdo->prepare("
                    INSERT INTO `settings` (`setting_key`, `setting_value`)
                    VALUES (:k, :v)
                    ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
                ");
                $seedSettings = [
                    'app_name'              => $clubName,
                    'inventory_nav_enabled' => in_array('inventory', $modules, true) ? '1' : '0',
                    'training_nav_enabled'  => in_array('academy', $modules, true) ? '1' : '0',
                ];
                foreach ($seedSettings as $sk => $sv) {
                    $setStmt->execute([':k' => $sk, ':v' => $sv]);
                }
            } catch (Exception $e) {
                // Ignore if settings table differs
            }

            // 4c. Ensure isolated tenant upload subdirectories exist
            $tenantUploadRoot = dirname(__DIR__) . '/app/uploads/tenants/' . $slug . '/';
            foreach (['', 'logos/', 'documents/', 'photos/', 'profile_photos/', 'training/materials/'] as $subDir) {
                if (!is_dir($tenantUploadRoot . $subDir)) {
                    @mkdir($tenantUploadRoot . $subDir, 0755, true);
                }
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
            'plan_id'          => $planId,
            'max_members'      => $maxMembers,
            'max_radar_riders' => $maxRadarRiders,
            'radar_tier_slug'  => $radarTierSlug,
            'modules'          => $modules,
            'db_name'         => $dbName,
            'table_prefix'    => $tablePrefix,
            'admin_email'     => $adminEmail,
            'admin_temp_pass' => $tempPassword,
            'provisioned_at'  => date('Y-m-d H:i:s'),
            'logs'            => $logs
        ];
    }

    /**
     * Quote-aware SQL statement splitter so semicolons inside HTML/CSS seed strings never break.
     */
    public static function splitSqlStatements(string $sql): array {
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
