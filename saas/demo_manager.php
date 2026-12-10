<?php
/**
 * EasyRide Clubs SaaS — Live Demo Sandbox Engine (`/{base}/demo`)
 *
 * Manages an isolated set of prefixed EasyRide tables (`demo_*`) inside the
 * single Master database (`SAAS_DB_NAME`), complete with:
 * - Transparent SQL table-prefix rewriting for all 82 EasyRide schema tables
 * - Admin & Rider demo credentials stored in `saas_settings`
 * - Automated 24-hour reset cycle + lazy check & cron support + live countdown
 *
 * Pure PHP & Native MySQL — Zero External Frameworks.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

if (!defined('SAAS_DEMO_SLUG')) {
    define('SAAS_DEMO_SLUG', 'demo');
}
if (!defined('SAAS_DEMO_PREFIX')) {
    define('SAAS_DEMO_PREFIX', 'demo_');
}

/**
 * Returns the exact list of EasyRide schema table names (extracted from template SQL).
 */
function saas_demo_table_names(): array {
    static $tables = null;
    if ($tables !== null) {
        return $tables;
    }

    $tpl = __DIR__ . '/easyride_template_schema.sql';
    $list = [];
    if (is_file($tpl)) {
        $sql = (string)file_get_contents($tpl);
        if (preg_match_all('/CREATE TABLE IF NOT EXISTS `([a-z0-9_]+)`/i', $sql, $m)) {
            $list = $m[1];
        }
    }

    // Defensive union for core dynamic tables
    $list = array_values(array_unique(array_merge($list, [
        'users', 'settings', 'migrations', 'missions', 'departments',
        'inventory_items', 'inventory_categories', 'inventory_locations',
        'inventory_bookings', 'inventory_kits', 'inventory_kit_items',
        'inventory_notes', 'inventory_shelf_items', 'email_logs',
        'member_pings', 'ride_events', 'ride_checklist_items', 'ride_rider_checklist',
        'member_subscriptions', 'subscription_iris_requests', 'participation_requests',
        'newsletter_presets', 'newsletters', 'newsletter_sends', 'newsletter_templates',
        'newsletter_unsubscribes', 'push_subscriptions', 'custom_roles', 'custom_role_permissions',
        'motorcycle_brands', 'motorcycle_models', 'member_profiles', 'member_positions',
    ])));

    // Longest first ensures deterministic matching
    usort($list, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
    $tables = $list;
    return $tables;
}

/**
 * Rewrites unprefixed EasyRide SQL queries/DDL to use the given table prefix (`demo_`).
 * Preserves normal SQL string literals `'...'` and `"..."` except inside
 * `INFORMATION_SCHEMA` / `SHOW TABLES LIKE` metadata queries.
 */
function saas_demo_rewrite_sql(string $sql, string $prefix = SAAS_DEMO_PREFIX): string {
    if ($prefix === '' || trim($sql) === '') {
        return $sql;
    }

    static $tableSet = null;
    if ($tableSet === null) {
        $tableSet = array_flip(saas_demo_table_names());
    }

    $isMetaQuery = (bool)(
        preg_match('/\bINFORMATION_SCHEMA\b/i', $sql) ||
        preg_match('/\bSHOW\s+TABLES\b/i', $sql)
    );
    $isCreateDdl = (bool)preg_match('/^\s*(?:CREATE|ALTER)\s+TABLE\b/i', $sql);

    $len = strlen($sql);
    $out = '';
    $i = 0;

    while ($i < $len) {
        $ch = $sql[$i];

        // 1. Line comments: -- ... or # ...
        if (($ch === '-' && ($i + 1 < $len) && $sql[$i + 1] === '-') || $ch === '#') {
            $nl = strpos($sql, "\n", $i);
            if ($nl === false) {
                $out .= substr($sql, $i);
                break;
            }
            $out .= substr($sql, $i, $nl - $i + 1);
            $i = $nl + 1;
            continue;
        }

        // 2. Block comments: /* ... */
        if ($ch === '/' && ($i + 1 < $len) && $sql[$i + 1] === '*') {
            $end = strpos($sql, '*/', $i + 2);
            if ($end === false) {
                $out .= substr($sql, $i);
                break;
            }
            $out .= substr($sql, $i, $end - $i + 2);
            $i = $end + 2;
            continue;
        }

        // 3. String literals: '...' or "..."
        if ($ch === "'" || $ch === '"') {
            $quote = $ch;
            $j = $i + 1;
            while ($j < $len) {
                if ($sql[$j] === '\\') {
                    $j += 2;
                    continue;
                }
                if ($sql[$j] === $quote) {
                    if ($j + 1 < $len && $sql[$j + 1] === $quote) {
                        $j += 2;
                        continue;
                    }
                    $j++;
                    break;
                }
                $j++;
            }
            $literal = substr($sql, $i, $j - $i);
            if ($isMetaQuery && $quote === "'") {
                $inner = substr($literal, 1, -1);
                if (isset($tableSet[$inner]) && !str_starts_with($inner, $prefix)) {
                    $literal = "'" . $prefix . $inner . "'";
                }
            }
            $out .= $literal;
            $i = $j;
            continue;
        }

        // 4. Backtick-quoted identifiers: `ident`
        if ($ch === '`') {
            $end = strpos($sql, '`', $i + 1);
            if ($end === false) {
                $out .= substr($sql, $i);
                break;
            }
            $ident = substr($sql, $i + 1, $end - $i - 1);
            $prevChar = $out !== '' ? substr($out, -1) : '';
            if ($prevChar !== '.' && !str_starts_with($ident, $prefix)) {
                if (isset($tableSet[$ident])) {
                    $ident = $prefix . $ident;
                } elseif ($isCreateDdl && preg_match('/\bCONSTRAINT\s+$/i', $out)) {
                    // Prevent FK constraint name collisions in the shared master DB
                    $ident = substr($prefix . $ident, 0, 64);
                }
            }
            $out .= '`' . $ident . '`';
            $i = $end + 1;
            continue;
        }

        // 5. Bare word identifiers
        if (ctype_alpha($ch) || $ch === '_') {
            $j = $i + 1;
            while ($j < $len && (ctype_alnum($sql[$j]) || $sql[$j] === '_')) {
                $j++;
            }
            $word = substr($sql, $i, $j - $i);
            $prevChar = $out !== '' ? substr($out, -1) : '';
            $nextChar = ($j < $len) ? $sql[$j] : '';
            if (
                $prevChar !== '.' &&
                ($nextChar !== '(' || preg_match('/\b(?:REFERENCES|INTO|TABLE|JOIN|FROM|UPDATE)\s+$/i', $out)) &&
                !str_starts_with($word, $prefix) &&
                isset($tableSet[$word])
            ) {
                $word = $prefix . $word;
            }
            $out .= $word;
            $i = $j;
            continue;
        }

        $out .= $ch;
        $i++;
    }

    return $out;
}

if (!class_exists('SaaSPrefixedStatement')) {
    class SaaSPrefixedStatement extends PDOStatement {
        protected string $tablePrefix = '';
        protected array $tableSet = [];

        protected function __construct(string $prefix = '', array $tableSet = []) {
            $this->tablePrefix = $prefix;
            $this->tableSet    = $tableSet;
        }

        #[\ReturnTypeWillChange]
        public function execute(?array $params = null) {
            if ($params !== null && $this->tablePrefix !== '' && stripos($this->queryString, 'INFORMATION_SCHEMA') !== false) {
                foreach ($params as $k => $v) {
                    if (is_string($v) && isset($this->tableSet[$v]) && !str_starts_with($v, $this->tablePrefix)) {
                        $params[$k] = $this->tablePrefix . $v;
                    }
                }
            }
            return parent::execute($params);
        }
    }
}

if (!class_exists('SaaSPrefixedPDO')) {
    class SaaSPrefixedPDO extends PDO {
        protected string $tablePrefix;

        public function __construct(string $dsn, ?string $username = null, ?string $password = null, ?array $options = null, string $prefix = SAAS_DEMO_PREFIX) {
            $this->tablePrefix = $prefix;
            $opts = $options ?? [];
            if ($this->tablePrefix !== '') {
                $opts[PDO::ATTR_STATEMENT_CLASS] = [SaaSPrefixedStatement::class, [$this->tablePrefix, array_flip(saas_demo_table_names())]];
            }
            parent::__construct($dsn, $username, $password, $opts);
        }

        #[\ReturnTypeWillChange]
        public function prepare(string $query, array $options = []) {
            $rewritten = saas_demo_rewrite_sql($query, $this->tablePrefix);
            return parent::prepare($rewritten, $options);
        }

        #[\ReturnTypeWillChange]
        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs) {
            $rewritten = saas_demo_rewrite_sql($query, $this->tablePrefix);
            if ($fetchMode === null) {
                return parent::query($rewritten);
            }
            return parent::query($rewritten, $fetchMode, ...$fetchModeArgs);
        }

        #[\ReturnTypeWillChange]
        public function exec(string $statement) {
            $rewritten = saas_demo_rewrite_sql($statement, $this->tablePrefix);
            return parent::exec($rewritten);
        }
    }
}

/**
 * Fetches live Demo Sandbox configuration, credentials, and 24-hour countdown metadata.
 */
function saas_demo_get_config(?PDO $db = null): array {
    $pdo = $db ?? get_saas_master_db();
    $domain = defined('SAAS_ROOT_DOMAIN') ? SAAS_ROOT_DOMAIN : 'theeasyride.eu';

    $defaults = [
        'demo_enabled'        => '1',
        'demo_reset_hours'    => '24',
        'demo_admin_email'    => 'admin@demo.' . $domain,
        'demo_admin_password' => 'DemoAdmin2026!',
        'demo_user_email'     => 'rider@demo.' . $domain,
        'demo_user_password'  => 'DemoRider2026!',
        'demo_last_reset_at'  => '',
        'demo_next_reset_at'  => '',
    ];

    $rows = [];
    try {
        $rows = $pdo->query("SELECT `setting_key`, `setting_value` FROM `saas_settings` WHERE `setting_key` LIKE 'demo_%'")
            ->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    } catch (Throwable $ignore) {
        $rows = [];
    }

    $cfg = array_merge($defaults, array_filter($rows, static fn($v) => $v !== null && $v !== ''));
    $resetHours = max(1, min(168, (int)$cfg['demo_reset_hours']));

    $nowTs = time();
    $nextResetTs = !empty($cfg['demo_next_reset_at']) ? (int)strtotime($cfg['demo_next_reset_at'] . ' UTC') : 0;
    if ($nextResetTs <= 0) {
        $nextResetTs = $nowTs + ($resetHours * 3600);
    }

    return [
        'enabled'           => ($cfg['demo_enabled'] === '1'),
        'slug'              => SAAS_DEMO_SLUG,
        'prefix'            => SAAS_DEMO_PREFIX,
        'reset_hours'       => $resetHours,
        'admin_email'       => (string)$cfg['demo_admin_email'],
        'admin_password'    => (string)$cfg['demo_admin_password'],
        'user_email'        => (string)$cfg['demo_user_email'],
        'user_password'     => (string)$cfg['demo_user_password'],
        'last_reset_at'     => (string)$cfg['demo_last_reset_at'],
        'next_reset_at'     => gmdate('Y-m-d H:i:s', $nextResetTs),
        'next_reset_ts'     => $nextResetTs,
        'seconds_remaining' => max(0, $nextResetTs - $nowTs),
        'club_display_url'  => saas_club_display_url(SAAS_DEMO_SLUG),
        'club_href'         => saas_club_href(SAAS_DEMO_SLUG),
        'login_href'        => saas_club_href(SAAS_DEMO_SLUG, 'login.php'),
    ];
}

/**
 * Returns a virtual tenant record compatible with `EasyRideTenantRouter`.
 */
function saas_demo_get_tenant_record(?PDO $db = null): array {
    $cfg = saas_demo_get_config($db);
    return [
        'id'                 => 0,
        'slug'               => SAAS_DEMO_SLUG,
        'club_name'          => 'EasyRide Live Demo MC',
        'admin_email'        => $cfg['admin_email'],
        'db_name'            => SAAS_DB_NAME,
        'db_user'            => SAAS_DB_USER,
        'db_pass'            => SAAS_DB_PASS,
        'plan_id'            => 'club-300',
        'max_members'        => 300,
        'max_radar_riders'   => 20,
        'radar_tier_slug'    => 'gps-20',
        'modules'            => json_encode(['core', 'live_radar', 'academy', 'treasury', 'inventory', 'domain']),
        'custom_domain'      => null,
        'status'             => 'active',
        'grace_period_days'  => 14,
        'grace_start_at'     => null,
        'current_period_end' => date('Y-m-d H:i:s', $cfg['next_reset_ts']),
        'table_prefix'       => SAAS_DEMO_PREFIX,
        'is_demo'            => true,
    ];
}

/**
 * Rebuilds all `demo_*` tables cleanly in `SAAS_DB_NAME`, seeds demo users & data,
 * and schedules the next reset (`now + reset_hours`).
 */
function saas_demo_reset(?PDO $db = null, array $overrideSettings = []): array {
    $pdo = $db ?? get_saas_master_db();
    $tplPath = __DIR__ . '/easyride_template_schema.sql';
    if (!is_file($tplPath)) {
        throw new RuntimeException('Template SQL schema not found at saas/easyride_template_schema.sql.');
    }

    require_once __DIR__ . '/provision_tenant.php';

    // Serialize resets so concurrent visitors never corrupt DDL
    $locked = false;
    try {
        $locked = (int)$pdo->query("SELECT GET_LOCK('easyride_demo_reset', 10)")->fetchColumn() === 1;
    } catch (Throwable $ignore) {
        $locked = false;
    }

    try {
        $cfg = saas_demo_get_config($pdo);
        $resetHours = isset($overrideSettings['reset_hours'])
            ? max(1, min(168, (int)$overrideSettings['reset_hours']))
            : (int)$cfg['reset_hours'];
        $adminEmail = trim((string)($overrideSettings['admin_email'] ?? $cfg['admin_email']));
        $adminPass  = (string)($overrideSettings['admin_password'] ?? $cfg['admin_password']);
        $userEmail  = trim((string)($overrideSettings['user_email'] ?? $cfg['user_email']));
        $userPass   = (string)($overrideSettings['user_password'] ?? $cfg['user_password']);

        // 1. Drop all existing `demo_*` tables only (never touches `saas_*`)
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $existing = $pdo->query("SHOW TABLES LIKE 'demo\_%'")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        foreach ($existing as $tbl) {
            if (str_starts_with((string)$tbl, SAAS_DEMO_PREFIX)) {
                $pdo->exec("DROP TABLE IF EXISTS `{$tbl}`");
            }
        }

        // 2. Recreate all 82 prefixed tables from blueprint schema
        $rawSql = (string)file_get_contents($tplPath);
        $rawSql = preg_replace('/DELIMITER\s+(?:;;|\$\$).*?DELIMITER\s*;/si', '', $rawSql) ?: $rawSql;
        $statements = EasyRideProvisioner::splitSqlStatements($rawSql);
        $createdCount = 0;

        foreach ($statements as $stmtSql) {
            $trimmed = trim($stmtSql);
            if ($trimmed === '' || strlen($trimmed) <= 5 || stripos($trimmed, 'DELIMITER') === 0) {
                continue;
            }
            $prefixedSql = saas_demo_rewrite_sql($trimmed, SAAS_DEMO_PREFIX);
            $pdo->exec($prefixedSql);
            if (stripos($trimmed, 'CREATE TABLE') !== false) {
                $createdCount++;
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        // 3. Seed Demo Club Identity Settings
        $p = SAAS_DEMO_PREFIX;
        $setUp = $pdo->prepare("
            INSERT INTO `{$p}settings` (`setting_key`, `setting_value`)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
        ");
        foreach ([
            ['app_name', 'EasyRide Live Demo MC'],
            ['site_name', 'EasyRide Live Demo MC'],
            ['org_name', 'EasyRide Live Demo MC'],
            ['club_name', 'EasyRide Live Demo MC'],
            ['app_description', 'Live 24h Auto-Reset Sandbox Club'],
            ['registration_enabled', '0'],
            ['show_register_button', '0'],
        ] as [$k, $v]) {
            $setUp->execute([$k, $v]);
        }

        // 4. Seed Chapters / Departments & Clean Mission Types
        $pdo->exec("
            INSERT INTO `{$p}departments` (`id`, `name`, `description`, `is_active`) VALUES
            (1, 'Athens Road Pack', 'Sunday mountain & coastal group rides', 1),
            (2, 'Adventure & Overland', 'Multi-day dual-sport & 4x4 expeditions', 1)
            ON DUPLICATE KEY UPDATE `name` = VALUES(`name`)
        ");
        $pdo->exec("
            INSERT INTO `{$p}mission_types` (`id`, `name`, `description`, `color`, `icon`, `sort_order`) VALUES
            (1, 'Club Ride', 'Organized member group ride', 'primary', 'bi-signpost-split', 1),
            (2, 'Multi-Day Tour', 'Long-distance ride or multi-day expedition', 'success', 'bi-map', 2),
            (3, 'Chapter Briefing', 'Club meeting or rider safety briefing', 'info', 'bi-people', 3),
            (4, 'Support / Escort', 'Ride with roadside recovery & coordination support', 'warning', 'bi-tools', 4),
            (5, 'Club Event', 'Social gathering, rally presence or partner event', 'purple', 'bi-calendar-event', 5),
            (6, 'Training Ride', 'Group riding formation & road safety practice', 'teal', 'bi-arrow-repeat', 6)
            ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `description` = VALUES(`description`)
        ");

        // 5. Seed Demo Users (Admin + Regular Member + Realistic Pack Roster)
        $adminHash = password_hash($adminPass, PASSWORD_BCRYPT);
        $userHash  = password_hash($userPass, PASSWORD_BCRYPT);
        $riderHash = password_hash('DemoPack2026!', PASSWORD_BCRYPT);

        $uIns = $pdo->prepare("
            INSERT INTO `{$p}users`
            (`id`, `name`, `email`, `password`, `phone`, `vehicle_plate`, `role`, `department_id`, `is_active`, `approval_status`, `total_points`, `monthly_points`, `email_verified_at`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 'APPROVED', ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
              `name` = VALUES(`name`),
              `email` = VALUES(`email`),
              `password` = VALUES(`password`),
              `role` = VALUES(`role`),
              `is_active` = 1,
              `deleted_at` = NULL
        ");

        $uIns->execute([1, 'Nikos Papadakis (Demo Admin)', $adminEmail, $adminHash, '+30 694 111 2201', 'EZR-001', 'SYSTEM_ADMIN', 1, 1450, 260]);
        $uIns->execute([2, 'Giannis Kouris (Demo Rider)', $userEmail, $userHash, '+30 697 333 4402', 'EZR-002', 'VOLUNTEER', 1, 680, 140]);
        $uIns->execute([3, 'Costas Vlahos (Sweeper)', 'sweeper@demo.theeasyride.eu', $riderHash, '+30 693 555 0103', 'ATT-412', 'SHIFT_LEADER', 1, 920, 180]);
        $uIns->execute([4, 'Elena Stavrou (Treasurer)', 'treasurer@demo.theeasyride.eu', $riderHash, '+30 698 777 0104', 'KTE-809', 'DEPARTMENT_ADMIN', 2, 1120, 195]);
        $uIns->execute([5, 'Markos Dimitriou', 'markos@demo.theeasyride.eu', $riderHash, '+30 694 222 0105', 'XNK-774', 'VOLUNTEER', 2, 410, 90]);

        // 6. Seed Sample Rides / Missions (1 upcoming OPEN, 1 COMPLETED)
        $mIns = $pdo->prepare("
            INSERT INTO `{$p}missions`
            (`id`, `department_id`, `title`, `description`, `location`, `start_datetime`, `end_datetime`, `status`, `created_by`, `responsible_user_id`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 1)
            ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `status` = VALUES(`status`)
        ");
        $nextSatStart = date('Y-m-d 09:00:00', strtotime('+3 days'));
        $nextSatEnd   = date('Y-m-d 18:00:00', strtotime('+3 days'));
        $pastSunStart = date('Y-m-d 08:30:00', strtotime('-5 days'));
        $pastSunEnd   = date('Y-m-d 17:30:00', strtotime('-5 days'));

        $mIns->execute([1, 1, 'Peloponnese Coast & Mountain Tour', 'Weekend staggered formation ride with fuel & coffee checkpoint.', 'Corinth Canal Muster Point', $nextSatStart, $nextSatEnd, 'OPEN']);
        $mIns->execute([2, 2, 'Evia Pine Forest Overland Run', 'Completed gravel & mountain pass expedition with full sweeper telemetry.', 'Chalkida Bridge North', $pastSunStart, $pastSunEnd, 'COMPLETED']);

        // 7. Seed Shifts, Participation Requests & Treasury Subscription Samples
        $shIns = $pdo->prepare("
            INSERT INTO `{$p}shifts` (`id`, `mission_id`, `start_time`, `end_time`, `max_members`, `min_members`)
            VALUES (?, ?, ?, ?, 25, 2)
            ON DUPLICATE KEY UPDATE `start_time` = VALUES(`start_time`)
        ");
        $shIns->execute([1, 1, $nextSatStart, $nextSatEnd]);
        $shIns->execute([2, 2, $pastSunStart, $pastSunEnd]);

        $pdo->exec("
            INSERT IGNORE INTO `{$p}participation_requests` (`shift_id`, `member_id`, `status`, `attended`) VALUES
            (1, 1, 'APPROVED', 0), (1, 2, 'APPROVED', 0), (1, 3, 'APPROVED', 0), (1, 4, 'APPROVED', 0), (2, 2, 'APPROVED', 1)
        ");

        $subIns = $pdo->prepare("
            INSERT INTO `{$p}member_subscriptions` (`user_id`, `payment_date`, `expiry_date`, `amount`, `payment_method`, `receipt_number`, `created_by`)
            VALUES (?, ?, ?, ?, ?, ?, 1)
        ");
        $subIns->execute([2, date('Y-m-d', strtotime('-20 days')), date('Y-m-d', strtotime('+345 days')), 60.00, 'Stripe Card', 'DEMO-2026-002']);
        $subIns->execute([3, date('Y-m-d', strtotime('-15 days')), date('Y-m-d', strtotime('+350 days')), 60.00, 'IRIS QR', 'DEMO-2026-003']);

        // 8. Cache App Schema Version so `/demo` skips auto-migration DDL overhead
        $schemaVersion = 100;
        $appConfig = @file_get_contents(dirname(__DIR__) . '/app/config.php');
        if ($appConfig && preg_match("/define\('DB_SCHEMA_VERSION',\s*(\d+)\)/", $appConfig, $vm)) {
            $schemaVersion = (int)$vm[1];
        }
        $setUp->execute(['db_schema_version', (string)$schemaVersion]);
        $logDir = dirname(__DIR__) . '/app/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0750, true);
        }
        @file_put_contents($logDir . '/.schema-version-' . SAAS_DEMO_SLUG, (string)$schemaVersion);

        // 9. Persist Demo Config & 24h Next Reset Window
        $nowUtc  = time();
        $nextUtc = $nowUtc + ($resetHours * 3600);
        $up = $pdo->prepare("
            INSERT INTO `saas_settings` (`setting_key`, `setting_value`)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
        ");
        foreach ([
            'demo_enabled'        => '1',
            'demo_reset_hours'    => (string)$resetHours,
            'demo_admin_email'    => $adminEmail,
            'demo_admin_password' => $adminPass,
            'demo_user_email'     => $userEmail,
            'demo_user_password'  => $userPass,
            'demo_last_reset_at'  => gmdate('Y-m-d H:i:s', $nowUtc),
            'demo_next_reset_at'  => gmdate('Y-m-d H:i:s', $nextUtc),
        ] as $k => $v) {
            $up->execute([$k, $v]);
        }

        return [
            'tables_created' => $createdCount,
            'last_reset_at'  => gmdate('Y-m-d H:i:s', $nowUtc),
            'next_reset_at'  => gmdate('Y-m-d H:i:s', $nextUtc),
            'next_reset_ts'  => $nextUtc,
        ];
    } catch (Throwable $e) {
        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        } catch (Throwable $ignore) {
        }
        throw $e;
    } finally {
        if ($locked) {
            try {
                $pdo->query("SELECT RELEASE_LOCK('easyride_demo_reset')");
            } catch (Throwable $ignore) {
            }
        }
    }
}

/**
 * Ensures the `/demo` tables exist and triggers an automatic reset if the 24h window expired.
 */
function saas_demo_ensure_ready(?PDO $db = null): array {
    $pdo = $db ?? get_saas_master_db();
    $cfg = saas_demo_get_config($pdo);

    $needsReset = false;
    try {
        $hasUsersTable = (bool)$pdo->query("SHOW TABLES LIKE 'demo\_users'")->fetchColumn();
        if (!$hasUsersTable) {
            $needsReset = true;
        }
    } catch (Throwable $ignore) {
        $needsReset = true;
    }

    if (!$needsReset && empty($cfg['last_reset_at'])) {
        $needsReset = true;
    }

    if (!$needsReset && time() >= (int)$cfg['next_reset_ts']) {
        $needsReset = true;
    }

    if ($needsReset) {
        saas_demo_reset($pdo);
        $cfg = saas_demo_get_config($pdo);
    }

    return $cfg;
}

/**
 * Emits shared lightweight countdown updater script (once per HTML response).
 */
function saas_demo_countdown_script(): string {
    static $printed = false;
    if ($printed) {
        return '';
    }
    $printed = true;

    return <<<'HTML'
<script>
(function() {
  if (window.__easyrideDemoCountdownInit) return;
  window.__easyrideDemoCountdownInit = true;
  function fmt(sec) {
    sec = Math.max(0, Math.floor(sec));
    var h = String(Math.floor(sec / 3600)).padStart(2, '0');
    var m = String(Math.floor((sec % 3600) / 60)).padStart(2, '0');
    var s = String(sec % 60).padStart(2, '0');
    return h + ':' + m + ':' + s;
  }
  function tick() {
    var now = Math.floor(Date.now() / 1000);
    document.querySelectorAll('[data-demo-reset-ts]').forEach(function(el) {
      var target = parseInt(el.getAttribute('data-demo-reset-ts') || '0', 10);
      var diff = Math.max(0, target - now);
      el.textContent = fmt(diff);
    });
  }
  tick();
  setInterval(tick, 1000);
})();
</script>
HTML;
}
