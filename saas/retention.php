<?php
/**
 * EasyRide Clubs SaaS — Tenant Retention, Full Purge & DB Pool Recycling
 * Pure PHP & Native MySQL
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/mailer.php';

/**
 * Idempotently upgrades schema for suspended retention timestamps & invoice snapshots.
 */
function saas_ensure_retention_schema(?PDO $db = null): void {
    static $ensured = false;
    if ($ensured) {
        return;
    }

    $pdo = $db ?? get_saas_master_db();
    saas_ensure_db_pool_table($pdo);

    // 1. Add retention tracking columns to saas_tenants
    foreach ([
        'suspended_at'    => "ALTER TABLE `saas_tenants` ADD COLUMN `suspended_at` DATETIME NULL AFTER `grace_start_at`",
        'purge_warned_at' => "ALTER TABLE `saas_tenants` ADD COLUMN `purge_warned_at` DATETIME NULL AFTER `suspended_at`",
    ] as $col => $ddl) {
        try {
            $has = $pdo->query("SHOW COLUMNS FROM `saas_tenants` LIKE " . $pdo->quote($col))->fetch();
            if (!$has) {
                $pdo->exec($ddl);
            }
        } catch (Throwable $ignore) {
        }
    }

    // 2. Preserve financial invoices when a tenant is purged (snapshot + ON DELETE SET NULL)
    try {
        foreach ([
            'club_name_snapshot' => "ALTER TABLE `saas_invoices` ADD COLUMN `club_name_snapshot` VARCHAR(128) NULL AFTER `tenant_id`",
            'club_slug_snapshot' => "ALTER TABLE `saas_invoices` ADD COLUMN `club_slug_snapshot` VARCHAR(64) NULL AFTER `club_name_snapshot`",
        ] as $col => $ddl) {
            $has = $pdo->query("SHOW COLUMNS FROM `saas_invoices` LIKE " . $pdo->quote($col))->fetch();
            if (!$has) {
                $pdo->exec($ddl);
            }
        }

        // Backfill snapshots for existing invoices
        $pdo->exec("
            UPDATE `saas_invoices` i
            INNER JOIN `saas_tenants` t ON i.`tenant_id` = t.`id`
            SET i.`club_name_snapshot` = COALESCE(NULLIF(i.`club_name_snapshot`, ''), t.`club_name`),
                i.`club_slug_snapshot` = COALESCE(NULLIF(i.`club_slug_snapshot`, ''), t.`slug`)
            WHERE i.`club_name_snapshot` IS NULL OR i.`club_name_snapshot` = ''
        ");

        // Replace ON DELETE CASCADE FK with ON DELETE SET NULL if present
        $fkStmt = $pdo->query("
            SELECT rc.`CONSTRAINT_NAME`, rc.`DELETE_RULE`
            FROM `information_schema`.`REFERENTIAL_CONSTRAINTS` rc
            WHERE rc.`CONSTRAINT_SCHEMA` = DATABASE()
              AND rc.`TABLE_NAME` = 'saas_invoices'
              AND rc.`REFERENCED_TABLE_NAME` = 'saas_tenants'
            LIMIT 1
        ");
        $fk = $fkStmt ? $fkStmt->fetch() : false;
        if ($fk && strtoupper((string)($fk['DELETE_RULE'] ?? '')) !== 'SET NULL') {
            $fkName = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$fk['CONSTRAINT_NAME']);
            if ($fkName !== '') {
                $pdo->exec("ALTER TABLE `saas_invoices` DROP FOREIGN KEY `{$fkName}`");
            }
            $pdo->exec("ALTER TABLE `saas_invoices` MODIFY COLUMN `tenant_id` INT UNSIGNED NULL");
            $pdo->exec("
                ALTER TABLE `saas_invoices`
                ADD CONSTRAINT `fk_saas_invoices_tenant_setnull`
                FOREIGN KEY (`tenant_id`) REFERENCES `saas_tenants`(`id`) ON DELETE SET NULL
            ");
        }
    } catch (Throwable $ignore) {
    }

    // 3. Seed conservative defaults (disabled until owner enables auto-purge)
    try {
        $ins = $pdo->prepare("INSERT IGNORE INTO `saas_settings` (`setting_key`, `setting_value`) VALUES (?, ?)");
        foreach ([
            'auto_purge_enabled'        => '0',
            'auto_purge_suspended_days' => '90',
            'auto_purge_warn_days'      => '7',
        ] as $k => $v) {
            $ins->execute([$k, $v]);
        }
    } catch (Throwable $ignore) {
    }

    $ensured = true;
}

/**
 * Returns current retention / auto-purge configuration.
 */
function saas_get_retention_config(?PDO $db = null): array {
    $pdo = $db ?? get_saas_master_db();
    try {
        $rows = $pdo->query("
            SELECT `setting_key`, `setting_value`
            FROM `saas_settings`
            WHERE `setting_key` IN ('auto_purge_enabled', 'auto_purge_suspended_days', 'auto_purge_warn_days')
        ")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    } catch (Throwable $e) {
        $rows = [];
    }

    return [
        'enabled'        => (($rows['auto_purge_enabled'] ?? '0') === '1'),
        'suspended_days' => max(7, min(3650, (int)($rows['auto_purge_suspended_days'] ?? 90))),
        'warn_days'      => max(0, min(60, (int)($rows['auto_purge_warn_days'] ?? 7))),
    ];
}

/**
 * Recursively deletes a directory strictly inside `$allowedParent`.
 */
function saas_delete_directory_tree(string $targetDir, string $allowedParent): bool {
    $realParent = realpath($allowedParent);
    $realTarget = realpath($targetDir);
    if ($realParent === false || $realTarget === false) {
        return false;
    }

    $realParent = rtrim($realParent, DIRECTORY_SEPARATOR);
    $realTarget = rtrim($realTarget, DIRECTORY_SEPARATOR);

    // Must be a strict child directory, never the parent itself
    if ($realTarget === $realParent || !str_starts_with($realTarget, $realParent . DIRECTORY_SEPARATOR)) {
        return false;
    }

    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($realTarget, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $path = $item->getPathname();
        if ($item->isDir() && !$item->isLink()) {
            @rmdir($path);
        } else {
            @unlink($path);
        }
    }
    return @rmdir($realTarget);
}

/**
 * Drops all tables & views inside a standalone tenant/pool PDO.
 */
function saas_drop_all_tables_in_pdo(PDO $tPdo): int {
    $rows = $tPdo->query("SHOW FULL TABLES")->fetchAll(PDO::FETCH_NUM) ?: [];
    if (empty($rows)) {
        return 0;
    }

    $dropped = 0;
    $tPdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        foreach ($rows as $row) {
            $tbl = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($row[0] ?? ''));
            $type = strtoupper((string)($row[1] ?? 'BASE TABLE'));
            if ($tbl === '') {
                continue;
            }
            if ($type === 'VIEW') {
                $tPdo->exec("DROP VIEW IF EXISTS `{$tbl}`");
            } else {
                $tPdo->exec("DROP TABLE IF EXISTS `{$tbl}`");
            }
            $dropped++;
        }
    } finally {
        $tPdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
    return $dropped;
}

/**
 * Wipes a tenant's isolated data (prefixed tables, pooled DB, or auto-created DB)
 * and releases pooled Hostinger DB slots back to `'available'`.
 */
function saas_wipe_tenant_database(PDO $db, array $tenantRow): array {
    $dbName   = trim((string)($tenantRow['db_name'] ?? ''));
    $tPrefix  = saas_tenant_table_prefix($tenantRow);
    $isMaster = ($dbName === '' || strcasecmp($dbName, SAAS_DB_NAME) === 0);

    // Case A: Shared-DB Table Prefix Isolation (drop ONLY matching prefix tables)
    if ($tPrefix !== '') {
        $tPdo = saas_open_tenant_pdo([
            'db_name'      => $dbName !== '' ? $dbName : SAAS_DB_NAME,
            'db_user'      => $tenantRow['db_user'] ?? SAAS_DB_USER,
            'db_pass'      => $tenantRow['db_pass'] ?? SAAS_DB_PASS,
            'table_prefix' => '',
        ]);
        $like = saas_escape_like($tPrefix) . '%';
        $prefixedTables = $tPdo->query("SHOW TABLES LIKE " . $tPdo->quote($like))->fetchAll(PDO::FETCH_COLUMN) ?: [];

        $dropped = 0;
        if (!empty($prefixedTables)) {
            $tPdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            try {
                foreach ($prefixedTables as $tbl) {
                    $tblStr = (string)$tbl;
                    if (str_starts_with($tblStr, $tPrefix)) {
                        $safeTbl = preg_replace('/[^a-zA-Z0-9_]/', '', $tblStr);
                        if ($safeTbl !== '') {
                            $tPdo->exec("DROP TABLE IF EXISTS `{$safeTbl}`");
                            $dropped++;
                        }
                    }
                }
            } finally {
                $tPdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            }
        }

        return [
            'mode'           => 'table_prefix',
            'tables_dropped' => $dropped,
            'pool_recycled'  => false,
            'db_dropped'     => false,
        ];
    }

    // Never drop or wipe the Master DB without a tenant table prefix
    if ($isMaster) {
        return [
            'mode'           => 'protected_master',
            'tables_dropped' => 0,
            'pool_recycled'  => false,
            'db_dropped'     => false,
        ];
    }

    // Case B: Pooled Hostinger DB — empty all tables and recycle slot back to available
    $poolStmt = $db->prepare("SELECT `id`, `db_name`, `db_user`, `db_pass` FROM `saas_db_pool` WHERE `db_name` = ? LIMIT 1");
    $poolStmt->execute([$dbName]);
    $poolRow = $poolStmt->fetch();

    if ($poolRow) {
        $poolUser = trim((string)($poolRow['db_user'] ?? '')) ?: (string)($tenantRow['db_user'] ?? SAAS_DB_USER);
        $poolPass = (string)($poolRow['db_pass'] ?? '');
        if ($poolPass === '' && !empty($tenantRow['db_pass'])) {
            $poolPass = (string)$tenantRow['db_pass'];
        }

        $tPdo = saas_open_tenant_pdo([
            'db_name'      => $dbName,
            'db_user'      => $poolUser,
            'db_pass'      => $poolPass,
            'table_prefix' => '',
        ]);
        $dropped = saas_drop_all_tables_in_pdo($tPdo);
        $remaining = count($tPdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN) ?: []);

        $recycled = false;
        if ($remaining === 0) {
            $db->prepare("
                UPDATE `saas_db_pool`
                SET `status` = 'available', `assigned_slug` = NULL, `assigned_at` = NULL
                WHERE `id` = ?
            ")->execute([(int)$poolRow['id']]);
            $recycled = true;
        }

        return [
            'mode'           => 'db_pool',
            'tables_dropped' => $dropped,
            'pool_recycled'  => $recycled,
            'db_dropped'     => false,
        ];
    }

    // Case C: Dedicated auto-created database (`easyride_tenant_*`)
    if (preg_match('/^easyride_tenant_[a-z0-9_]+$/', $dbName)) {
        $rootDb = get_saas_root_db();
        $rootDb->exec("DROP DATABASE IF EXISTS `{$dbName}`");
        return [
            'mode'           => 'dedicated_db',
            'tables_dropped' => 0,
            'pool_recycled'  => false,
            'db_dropped'     => true,
        ];
    }

    // Case D: Standalone non-pooled external/custom DB — drop all its tables safely
    $tPdo = saas_open_tenant_pdo([
        'db_name'      => $dbName,
        'db_user'      => $tenantRow['db_user'] ?? SAAS_DB_USER,
        'db_pass'      => $tenantRow['db_pass'] ?? SAAS_DB_PASS,
        'table_prefix' => '',
    ]);
    $dropped = saas_drop_all_tables_in_pdo($tPdo);

    return [
        'mode'           => 'standalone_db',
        'tables_dropped' => $dropped,
        'pool_recycled'  => false,
        'db_dropped'     => false,
    ];
}

/**
 * Deletes a tenant from `saas_tenants` (preserving invoice snapshots),
 * and optionally wipes its DB/tables, deletes tenant uploads, and recycles any pool DB.
 */
function saas_purge_tenant(PDO $db, int $tenantId, bool $wipeData = true, string $reason = 'manual'): array {
    saas_ensure_retention_schema($db);

    $tStmt = $db->prepare("
        SELECT `id`, `slug`, `club_name`, `admin_email`, `db_name`, `db_user`, `db_pass`, `table_prefix`, `status`
        FROM `saas_tenants`
        WHERE `id` = ?
        LIMIT 1
    ");
    $tStmt->execute([$tenantId]);
    $tRow = $tStmt->fetch();

    if (!$tRow) {
        throw new RuntimeException('Customer not found.');
    }

    $slug = strtolower(trim((string)$tRow['slug']));
    if ($slug === 'demo') {
        throw new RuntimeException('The built-in /demo sandbox cannot be purged from customer tenants.');
    }

    // Snapshot club name & slug on invoices before ON DELETE SET NULL detaches tenant_id
    $db->prepare("
        UPDATE `saas_invoices`
        SET `club_name_snapshot` = COALESCE(NULLIF(`club_name_snapshot`, ''), ?),
            `club_slug_snapshot` = COALESCE(NULLIF(`club_slug_snapshot`, ''), ?)
        WHERE `tenant_id` = ?
    ")->execute([$tRow['club_name'], $tRow['slug'], $tenantId]);

    $dbResult = [
        'mode'           => 'skipped',
        'tables_dropped' => 0,
        'pool_recycled'  => false,
        'db_dropped'     => false,
    ];
    $uploadsDeleted = false;

    if ($wipeData) {
        $dbResult = saas_wipe_tenant_database($db, $tRow);

        if ($slug !== '' && preg_match('/^[a-z0-9][a-z0-9-]*$/', $slug)) {
            $uploadsBase = dirname(__DIR__) . '/app/uploads/tenants';
            $uploadsDeleted = saas_delete_directory_tree($uploadsBase . DIRECTORY_SEPARATOR . $slug, $uploadsBase);
        }
    }

    // Remove the tenant record last so DB/files are cleaned cleanly before the row disappears
    $db->prepare("DELETE FROM `saas_tenants` WHERE `id` = ?")->execute([$tenantId]);

    return [
        'tenant_id'       => $tenantId,
        'club_name'       => (string)$tRow['club_name'],
        'slug'            => $slug,
        'reason'          => $reason,
        'wiped'           => $wipeData,
        'uploads_deleted' => $uploadsDeleted,
        'db_result'       => $dbResult,
    ];
}

/**
 * Evaluates suspended tenants against retention policy:
 *  - Sends a single pre-purge warning email `warn_days` before deletion.
 *  - Auto-purges & recycles DBs once suspended longer than `suspended_days`.
 */
function saas_run_retention_cleanup(PDO $db): array {
    saas_ensure_retention_schema($db);
    $cfg = saas_get_retention_config($db);

    $summary = [
        'enabled' => $cfg['enabled'],
        'warned'  => 0,
        'purged'  => 0,
        'logs'    => [],
    ];

    if (!$cfg['enabled']) {
        $summary['logs'][] = "  [RETENTION] Auto-purge disabled (retained manually until Backoffice purge).";
        return $summary;
    }

    // Backfill missing suspended_at on legacy suspended rows cleanly
    $db->exec("
        UPDATE `saas_tenants`
        SET `suspended_at` = COALESCE(`updated_at`, `grace_start_at`, NOW())
        WHERE `status` = 'suspended' AND `suspended_at` IS NULL
    ");

    $suspended = $db->query("
        SELECT `id`, `slug`, `club_name`, `admin_email`, `suspended_at`, `purge_warned_at`
        FROM `saas_tenants`
        WHERE `status` = 'suspended' AND `slug` <> 'demo' AND `suspended_at` IS NOT NULL
        ORDER BY `suspended_at` ASC
    ")->fetchAll() ?: [];

    $now = new DateTime();
    foreach ($suspended as $t) {
        $suspDate = new DateTime((string)$t['suspended_at']);
        $diff = $suspDate->diff($now);
        $daysSuspended = $diff->invert ? 0 : (int)$diff->days;
        $daysUntilPurge = max(0, $cfg['suspended_days'] - $daysSuspended);

        if ($daysSuspended >= $cfg['suspended_days']) {
            try {
                $res = saas_purge_tenant($db, (int)$t['id'], true, 'auto_retention');
                $summary['purged']++;
                $dbInfo = $res['db_result'];
                $recycleNote = !empty($dbInfo['pool_recycled']) ? ' + DB pool recycled' : (!empty($dbInfo['db_dropped']) ? ' + DB dropped' : (" + {$dbInfo['tables_dropped']} tables dropped"));
                $summary['logs'][] = "  [PURGED] {$t['club_name']} ({$t['slug']}): Suspended {$daysSuspended}d >= {$cfg['suspended_days']}d limit{$recycleNote}.";
            } catch (Throwable $e) {
                $summary['logs'][] = "  [PURGE ERR] {$t['club_name']} ({$t['slug']}): " . $e->getMessage();
            }
            continue;
        }

        if ($cfg['warn_days'] > 0 && $daysUntilPurge <= $cfg['warn_days'] && empty($t['purge_warned_at'])) {
            $mailRes = saas_send_purge_warning_email($t, $daysUntilPurge);
            $db->prepare("UPDATE `saas_tenants` SET `purge_warned_at` = NOW() WHERE `id` = ?")->execute([(int)$t['id']]);
            $summary['warned']++;
            $summary['logs'][] = "  [PURGE NOTICE] {$t['club_name']} ({$t['slug']}): {$daysUntilPurge}d until auto-purge. Email={$mailRes['status']} ({$t['admin_email']}).";
        }
    }

    if ($summary['warned'] === 0 && $summary['purged'] === 0) {
        $summary['logs'][] = "  [RETENTION] Checked " . count($suspended) . " suspended club(s); none due for warning or purge (limit: {$cfg['suspended_days']}d).";
    }

    return $summary;
}
