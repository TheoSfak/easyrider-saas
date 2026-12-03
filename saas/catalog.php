<?php
/**
 * EasyRide Clubs SaaS — Dynamic Packages & Add-Ons Catalog Engine
 *
 * Single source of truth for member packages (`saas_packages`) and plugin add-ons (`saas_addons`).
 * Automatically ensures catalog tables exist and upgrades legacy ENUM columns safely.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Ensures `saas_packages`, `saas_addons`, and flexible `saas_tenants.plan_id` exist.
 */
function saas_ensure_catalog_tables(?PDO $db = null): void {
    static $ensured = false;
    if ($ensured) {
        return;
    }

    $db = $db ?? get_saas_master_db();

    // 1. Packages Table
    $db->exec("
        CREATE TABLE IF NOT EXISTS `saas_packages` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `slug` VARCHAR(64) NOT NULL UNIQUE,
            `name_en` VARCHAR(100) NOT NULL,
            `name_el` VARCHAR(100) NOT NULL,
            `desc_en` VARCHAR(255) NOT NULL DEFAULT '',
            `desc_el` VARCHAR(255) NOT NULL DEFAULT '',
            `max_members` INT UNSIGNED NOT NULL DEFAULT 25,
            `monthly_price_cents` INT UNSIGNED NOT NULL DEFAULT 0,
            `annual_price_cents` INT UNSIGNED NOT NULL DEFAULT 0,
            `included_modules` JSON NOT NULL,
            `badge_en` VARCHAR(64) NOT NULL DEFAULT '',
            `badge_el` VARCHAR(64) NOT NULL DEFAULT '',
            `is_popular` TINYINT(1) NOT NULL DEFAULT 0,
            `sort_order` INT NOT NULL DEFAULT 10,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 2. Add-On Plugins Table
    $db->exec("
        CREATE TABLE IF NOT EXISTS `saas_addons` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `module_key` VARCHAR(64) NOT NULL UNIQUE,
            `icon` VARCHAR(16) NOT NULL DEFAULT '🔌',
            `name_en` VARCHAR(100) NOT NULL,
            `name_el` VARCHAR(100) NOT NULL,
            `desc_en` VARCHAR(255) NOT NULL DEFAULT '',
            `desc_el` VARCHAR(255) NOT NULL DEFAULT '',
            `monthly_price_cents` INT UNSIGNED NOT NULL DEFAULT 0,
            `sort_order` INT NOT NULL DEFAULT 10,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 2b. Live GPS Radar Tiers Table (`5 / 10 / 15 / 20 / 30` slots, editable in Backoffice)
    $db->exec("
        CREATE TABLE IF NOT EXISTS `saas_gps_tiers` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `slug` VARCHAR(64) NOT NULL UNIQUE,
            `name_en` VARCHAR(100) NOT NULL,
            `name_el` VARCHAR(100) NOT NULL,
            `desc_en` VARCHAR(255) NOT NULL DEFAULT '',
            `desc_el` VARCHAR(255) NOT NULL DEFAULT '',
            `max_radar_riders` INT UNSIGNED NOT NULL DEFAULT 5,
            `monthly_price_cents` INT UNSIGNED NOT NULL DEFAULT 0,
            `annual_price_cents` INT UNSIGNED NOT NULL DEFAULT 0,
            `sort_order` INT NOT NULL DEFAULT 10,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // 3. Ensure `saas_tenants` has flexible `plan_id`, `max_radar_riders`, and `radar_tier_slug`
    try {
        $colStmt = $db->query("SHOW COLUMNS FROM `saas_tenants` LIKE 'plan_id'");
        $col = $colStmt->fetch();
        if ($col && stripos((string)($col['Type'] ?? ''), 'enum') !== false) {
            $db->exec("ALTER TABLE `saas_tenants` MODIFY `plan_id` VARCHAR(64) NOT NULL DEFAULT 'club-50'");
        }
        $radarCol = $db->query("SHOW COLUMNS FROM `saas_tenants` LIKE 'max_radar_riders'")->fetch();
        if (!$radarCol) {
            $db->exec("ALTER TABLE `saas_tenants` ADD COLUMN `max_radar_riders` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `max_members`");
        }
        $radarSlugCol = $db->query("SHOW COLUMNS FROM `saas_tenants` LIKE 'radar_tier_slug'")->fetch();
        if (!$radarSlugCol) {
            $db->exec("ALTER TABLE `saas_tenants` ADD COLUMN `radar_tier_slug` VARCHAR(64) NOT NULL DEFAULT '' AFTER `max_radar_riders`");
        }
    } catch (Throwable $e) {
        // Ignore if table doesn't exist yet during fresh install
    }

    // 3b. Ensure default Member Scale settings exist in `saas_settings` (500 -> 3000 slider)
    try {
        $scaleDefaults = [
            'member_scale_enabled'            => '1',
            'member_scale_min'                => '500',
            'member_scale_max'                => '3000',
            'member_scale_step'               => '250',
            'member_scale_step_monthly_cents' => '1000',
            'member_scale_base_slug'          => 'club-500',
        ];
        $scaleStmt = $db->prepare("INSERT IGNORE INTO `saas_settings` (`setting_key`, `setting_value`) VALUES (?, ?)");
        foreach ($scaleDefaults as $sk => $sv) {
            $scaleStmt->execute([$sk, $sv]);
        }
    } catch (Throwable $ignore) {
    }

    // Retire legacy 1-user free 'solo' tier (replaced by the /demo 24h sandbox)
    try {
        $db->exec("DELETE FROM `saas_packages` WHERE `slug` = 'solo' AND `monthly_price_cents` = 0");
    } catch (Throwable $ignore) {
    }

    // 4. Seed Default Packages if Empty, or perform one-time v2 tier split migration
    $pkgCount = (int)$db->query("SELECT COUNT(*) FROM `saas_packages`")->fetchColumn();
    $v2Seeded = false;
    try {
        $v2Val = $db->query("SELECT `setting_value` FROM `saas_settings` WHERE `setting_key` = 'catalog_v2_seeded' LIMIT 1")->fetchColumn();
        $v2Seeded = ($v2Val === '1');
    } catch (Throwable $ignore) {
    }

    $v2Defaults = [
        ['club-50',  'Club 50',  'Club 50',  'Up to 50 active members, garage, ICE cards & static GPX routes.', 'Έως 50 ενεργά μέλη, γκαράζ, κάρτες ICE & στατικές διαδρομές GPX.', 50,  1500, 15000, '["core"]', 'Starter',       'Αρχικό',      0, 10],
        ['club-150', 'Club 150', 'Club 150', 'Up to 150 active members, officer roles, events & newsletters.', 'Έως 150 ενεργά μέλη, ρόλοι αξιωματικών, εκδηλώσεις & newsletters.', 150, 2500, 25000, '["core"]', 'Most Popular',  'Δημοφιλές',   1, 20],
        ['club-300', 'Club 300', 'Club 300', 'Up to 300 active members for large chapters & multi-day tours.', 'Έως 300 ενεργά μέλη για μεγάλες λέσχες & πολυήμερες εκδρομές.',    300, 3900, 39000, '["core"]', 'Large Club',    'Μεγάλη Λέσχη', 0, 30],
        ['club-500', 'Club 500', 'Club 500', 'Up to 500 active members (scalable up to 3,000 via slider).',    'Έως 500 ενεργά μέλη (επεκτάσιμο έως 3.000 από τη μπάρα).',         500, 5500, 55000, '["core"]', 'Scale Ready',   'Επεκτάσιμο',  0, 40],
    ];

    if ($pkgCount === 0) {
        $seedPkg = $db->prepare("
            INSERT INTO `saas_packages`
            (`slug`, `name_en`, `name_el`, `desc_en`, `desc_el`, `max_members`, `monthly_price_cents`, `annual_price_cents`, `included_modules`, `badge_en`, `badge_el`, `is_popular`, `sort_order`, `is_active`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
        ");
        foreach ($v2Defaults as $row) {
            $seedPkg->execute($row);
        }
        try {
            $db->prepare("INSERT INTO `saas_settings` (`setting_key`, `setting_value`) VALUES ('catalog_v2_seeded', '1') ON DUPLICATE KEY UPDATE `setting_value` = '1'")->execute();
        } catch (Throwable $ignore) {}
    } elseif (!$v2Seeded) {
        $upsertPkg = $db->prepare("
            INSERT INTO `saas_packages`
            (`slug`, `name_en`, `name_el`, `desc_en`, `desc_el`, `max_members`, `monthly_price_cents`, `annual_price_cents`, `included_modules`, `badge_en`, `badge_el`, `is_popular`, `sort_order`, `is_active`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE
                `name_en` = VALUES(`name_en`), `name_el` = VALUES(`name_el`),
                `desc_en` = VALUES(`desc_en`), `desc_el` = VALUES(`desc_el`),
                `max_members` = VALUES(`max_members`),
                `monthly_price_cents` = VALUES(`monthly_price_cents`),
                `annual_price_cents` = VALUES(`annual_price_cents`),
                `included_modules` = VALUES(`included_modules`),
                `badge_en` = VALUES(`badge_en`), `badge_el` = VALUES(`badge_el`),
                `is_popular` = VALUES(`is_popular`), `sort_order` = VALUES(`sort_order`),
                `is_active` = 1
        ");
        foreach ($v2Defaults as $row) {
            $upsertPkg->execute($row);
        }

        // Map legacy default tenants smoothly without losing existing active modules/capacities
        $legacyMap = [
            'rookie'     => 'club-50',
            'cruiser'    => 'club-150',
            'chapter'    => 'club-300',
            'federation' => 'club-500',
        ];
        try {
            foreach ($legacyMap as $oldSlug => $newSlug) {
                $db->prepare("UPDATE `saas_tenants` SET `plan_id` = ? WHERE `plan_id` = ?")->execute([$newSlug, $oldSlug]);
                $inUse = (int)$db->query("SELECT COUNT(*) FROM `saas_tenants` WHERE `plan_id` = " . $db->quote($oldSlug))->fetchColumn();
                if ($inUse === 0) {
                    $db->prepare("DELETE FROM `saas_packages` WHERE `slug` = ?")->execute([$oldSlug]);
                } else {
                    $db->prepare("UPDATE `saas_packages` SET `is_active` = 0 WHERE `slug` = ?")->execute([$oldSlug]);
                }
            }
            // Tenants that already had Live Radar active receive default 20 GPS slots
            $tRows = $db->query("SELECT `id`, `modules`, `max_radar_riders` FROM `saas_tenants`")->fetchAll();
            $upRadar = $db->prepare("UPDATE `saas_tenants` SET `max_radar_riders` = 20, `radar_tier_slug` = 'gps-20' WHERE `id` = ?");
            foreach ($tRows as $tr) {
                $mods = json_decode((string)($tr['modules'] ?? '[]'), true) ?: [];
                if ((in_array('live_radar', $mods, true) || in_array('radar', $mods, true)) && (int)$tr['max_radar_riders'] === 0) {
                    $upRadar->execute([(int)$tr['id']]);
                }
            }
        } catch (Throwable $ignore) {}

        // Mark flat radar add-on inactive because Live GPS now uses tiered `saas_gps_tiers`
        try {
            $db->exec("UPDATE `saas_addons` SET `is_active` = 0 WHERE `module_key` = 'radar'");
        } catch (Throwable $ignore) {}

        try {
            $db->prepare("INSERT INTO `saas_settings` (`setting_key`, `setting_value`) VALUES ('catalog_v2_seeded', '1') ON DUPLICATE KEY UPDATE `setting_value` = '1'")->execute();
        } catch (Throwable $ignore) {}
    }

    // 4b. Seed Default Live GPS Tiers (`5 / 10 / 15 / 20 / 30`) if Empty
    $gpsCount = (int)$db->query("SELECT COUNT(*) FROM `saas_gps_tiers`")->fetchColumn();
    if ($gpsCount === 0) {
        $seedGps = $db->prepare("
            INSERT INTO `saas_gps_tiers`
            (`slug`, `name_en`, `name_el`, `desc_en`, `desc_el`, `max_radar_riders`, `monthly_price_cents`, `annual_price_cents`, `sort_order`, `is_active`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
        ");
        $defaultGpsTiers = [
            ['gps-5',  'GPS 5 Slots',  'GPS 5 Θέσεις',  'Road Captain + up to 5 live GPS riders.',  'Αρχηγός + έως 5 αναβάτες με Live GPS.',   5,  600,  6000,  10],
            ['gps-10', 'GPS 10 Slots', 'GPS 10 Θέσεις', 'Road Captain + up to 10 live GPS riders.', 'Αρχηγός + έως 10 αναβάτες με Live GPS.',  10, 1000, 10000, 20],
            ['gps-15', 'GPS 15 Slots', 'GPS 15 Θέσεις', 'Road Captain + up to 15 live GPS riders.', 'Αρχηγός + έως 15 αναβάτες με Live GPS.',  15, 1400, 14000, 30],
            ['gps-20', 'GPS 20 Slots', 'GPS 20 Θέσεις', 'Road Captain + up to 20 live GPS riders.', 'Αρχηγός + έως 20 αναβάτες με Live GPS.',  20, 1800, 18000, 40],
            ['gps-30', 'GPS 30 Slots', 'GPS 30 Θέσεις', 'Road Captain + up to 30 live GPS riders.', 'Αρχηγός + έως 30 αναβάτες με Live GPS.',  30, 2500, 25000, 50],
        ];
        foreach ($defaultGpsTiers as $gRow) {
            $seedGps->execute($gRow);
        }
    }

    // 5. Seed Default Add-Ons if Empty (flat radar disabled in favor of `saas_gps_tiers`)
    $addonCount = (int)$db->query("SELECT COUNT(*) FROM `saas_addons`")->fetchColumn();
    if ($addonCount === 0) {
        $seedAddon = $db->prepare("
            INSERT INTO `saas_addons`
            (`module_key`, `icon`, `name_en`, `name_el`, `desc_en`, `desc_el`, `monthly_price_cents`, `sort_order`, `is_active`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $defaultAddons = [
            ['radar',     '📡', 'Live Formation Radar',        'Live Ραντάρ Σχηματισμού',     'Real-time GPS convoy telemetry & sweeper distance alarms.', 'Live τηλεμετρία GPS κομβόι & ειδοποιήσεις απόστασης ουραγού.', 1800, 10, 0],
            ['treasury',  '💳', 'Club Treasury & Dues',        'Ταμείο & Ελληνικό IRIS QR',   'Automated dues collection, bank transfers & PDF receipts.', 'Αυτοματοποιημένες συνδρομές, IRIS QR, κάρτες & αποδείξεις PDF.', 1000, 20, 1],
            ['academy',   '🎓', 'Rider Safety Academy',        'Ακαδημία Ασφάλειας',          'Training courses, prospect quizzes & safety certifications.', 'Μαθήματα ασφαλείας, κουίζ υποψηφίων & πιστοποιήσεις.', 1000, 30, 1],
            ['inventory', '📦', 'Gear & Patch Depot',          'Αποθήκη Εξοπλισμού & Patches','Track club vests, intercom radios, first-aid kits & patches.', 'Διαχείριση γιλέκων, ασυρμάτων, φαρμακείων & patches λέσχης.', 800, 40, 1],
            ['domain',    '🌐', 'Custom White-Label Domain',   'Προσωπικό White-Label Domain','Connect your own club domain with automated SSL.', 'Σύνδεση δικού σας domain λέσχης με αυτόματο SSL.', 1500, 50, 1],
        ];
        foreach ($defaultAddons as $row) {
            $seedAddon->execute($row);
        }
    }

    $ensured = true;
}

/**
 * Normalizes a package row from MySQL into convenient EUR and array fields.
 */
function saas_normalize_package(array $row): array {
    $monthlyCents = (int)$row['monthly_price_cents'];
    $annualCents  = (int)$row['annual_price_cents'];
    $mods = json_decode((string)($row['included_modules'] ?? '["core"]'), true);
    if (!is_array($mods) || empty($mods)) {
        $mods = ['core'];
    }

    return [
        'id'                  => (int)$row['id'],
        'slug'                => (string)$row['slug'],
        'name_en'             => (string)$row['name_en'],
        'name_el'             => (string)$row['name_el'],
        'desc_en'             => (string)$row['desc_en'],
        'desc_el'             => (string)$row['desc_el'],
        'max_members'         => (int)$row['max_members'],
        'monthly_price_cents' => $monthlyCents,
        'annual_price_cents'  => $annualCents,
        'monthly_eur'         => round($monthlyCents / 100, 2),
        'annual_eur'          => round($annualCents / 100, 2),
        'annual_per_mo_eur'   => $annualCents > 0 ? round(($annualCents / 100) / 12, 0) : 0,
        'included_modules'    => array_values(array_unique($mods)),
        'badge_en'            => (string)$row['badge_en'],
        'badge_el'            => (string)$row['badge_el'],
        'is_popular'          => ((int)$row['is_popular']) === 1,
        'sort_order'          => (int)$row['sort_order'],
        'is_active'           => ((int)$row['is_active']) === 1,
    ];
}

/**
 * Fetches packages from `saas_packages`.
 */
function saas_get_packages(bool $activeOnly = true): array {
    $db = get_saas_master_db();
    saas_ensure_catalog_tables($db);

    $sql = "SELECT * FROM `saas_packages`" . ($activeOnly ? " WHERE `is_active` = 1" : "") . " ORDER BY `sort_order` ASC, `monthly_price_cents` ASC, `id` ASC";
    $rows = $db->query($sql)->fetchAll();
    return array_map('saas_normalize_package', $rows);
}

/**
 * Fetches a single package by slug.
 */
function saas_get_package(string $slug): ?array {
    $db = get_saas_master_db();
    saas_ensure_catalog_tables($db);

    $stmt = $db->prepare("SELECT * FROM `saas_packages` WHERE `slug` = ? LIMIT 1");
    $stmt->execute([strtolower(trim($slug))]);
    $row = $stmt->fetch();
    return $row ? saas_normalize_package($row) : null;
}

/**
 * Normalizes an add-on row from MySQL.
 */
function saas_normalize_addon(array $row): array {
    $cents = (int)$row['monthly_price_cents'];
    return [
        'id'                  => (int)$row['id'],
        'module_key'          => (string)$row['module_key'],
        'icon'                => (string)$row['icon'],
        'name_en'             => (string)$row['name_en'],
        'name_el'             => (string)$row['name_el'],
        'desc_en'             => (string)$row['desc_en'],
        'desc_el'             => (string)$row['desc_el'],
        'monthly_price_cents' => $cents,
        'monthly_eur'         => round($cents / 100, 2),
        'sort_order'          => (int)$row['sort_order'],
        'is_active'           => ((int)$row['is_active']) === 1,
    ];
}

/**
 * Fetches add-on plugins from `saas_addons`.
 */
function saas_get_addons(bool $activeOnly = true): array {
    $db = get_saas_master_db();
    saas_ensure_catalog_tables($db);

    $sql = "SELECT * FROM `saas_addons`" . ($activeOnly ? " WHERE `is_active` = 1" : "") . " ORDER BY `sort_order` ASC, `id` ASC";
    $rows = $db->query($sql)->fetchAll();
    return array_map('saas_normalize_addon', $rows);
}

/**
 * Returns module_key => monthly EUR map (including 'live_radar' alias for 'radar').
 */
function saas_get_addon_price_map(bool $activeOnly = false): array {
    $map = [];
    foreach (saas_get_addons($activeOnly) as $addon) {
        $map[$addon['module_key']] = $addon['monthly_eur'];
        if ($addon['module_key'] === 'radar') {
            $map['live_radar'] = $addon['monthly_eur'];
        }
    }
    return $map;
}

/**
 * Normalizes a Live GPS tier row from MySQL.
 */
function saas_normalize_gps_tier(array $row): array {
    $monthlyCents = (int)$row['monthly_price_cents'];
    $annualCents  = (int)$row['annual_price_cents'];
    return [
        'id'                  => (int)$row['id'],
        'slug'                => (string)$row['slug'],
        'name_en'             => (string)$row['name_en'],
        'name_el'             => (string)$row['name_el'],
        'desc_en'             => (string)$row['desc_en'],
        'desc_el'             => (string)$row['desc_el'],
        'max_radar_riders'    => (int)$row['max_radar_riders'],
        'monthly_price_cents' => $monthlyCents,
        'annual_price_cents'  => $annualCents,
        'monthly_eur'         => round($monthlyCents / 100, 2),
        'annual_eur'          => round($annualCents / 100, 2),
        'sort_order'          => (int)$row['sort_order'],
        'is_active'           => ((int)$row['is_active']) === 1,
    ];
}

/**
 * Fetches Live GPS Radar tiers (`5 / 10 / 15 / 20 / 30` slots) from `saas_gps_tiers`.
 */
function saas_get_gps_tiers(bool $activeOnly = true): array {
    $db = get_saas_master_db();
    saas_ensure_catalog_tables($db);

    $sql = "SELECT * FROM `saas_gps_tiers`" . ($activeOnly ? " WHERE `is_active` = 1" : "") . " ORDER BY `sort_order` ASC, `max_radar_riders` ASC, `id` ASC";
    $rows = $db->query($sql)->fetchAll();
    return array_map('saas_normalize_gps_tier', $rows);
}

/**
 * Fetches a single GPS tier by slug.
 */
function saas_get_gps_tier(string $slug): ?array {
    $slug = strtolower(trim($slug));
    if ($slug === '' || $slug === 'none' || $slug === 'off') {
        return null;
    }
    $db = get_saas_master_db();
    saas_ensure_catalog_tables($db);

    $stmt = $db->prepare("SELECT * FROM `saas_gps_tiers` WHERE `slug` = ? LIMIT 1");
    $stmt->execute([$slug]);
    $row = $stmt->fetch();
    return $row ? saas_normalize_gps_tier($row) : null;
}

/**
 * Finds the smallest active GPS tier covering at least `$maxRadarRiders` (or exact match).
 */
function saas_get_gps_tier_by_capacity(int $maxRadarRiders, bool $activeOnly = false): ?array {
    if ($maxRadarRiders <= 0) {
        return null;
    }
    $tiers = saas_get_gps_tiers($activeOnly);
    foreach ($tiers as $t) {
        if ((int)$t['max_radar_riders'] === $maxRadarRiders) {
            return $t;
        }
    }
    foreach ($tiers as $t) {
        if ((int)$t['max_radar_riders'] >= $maxRadarRiders) {
            return $t;
        }
    }
    return !empty($tiers) ? end($tiers) : null;
}

/**
 * Returns Backoffice-configured Member Scale Slider parameters (500 -> 3000 members).
 */
function saas_get_member_scale_config(): array {
    $db = get_saas_master_db();
    saas_ensure_catalog_tables($db);

    $defaults = [
        'enabled'            => true,
        'min_members'        => 500,
        'max_members'        => 3000,
        'step_members'       => 250,
        'step_monthly_cents' => 1000,
        'base_slug'          => 'club-500',
    ];

    try {
        $rows = $db->query("SELECT `setting_key`, `setting_value` FROM `saas_settings` WHERE `setting_key` LIKE 'member_scale_%'")
            ->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
        if (isset($rows['member_scale_enabled'])) {
            $defaults['enabled'] = ($rows['member_scale_enabled'] === '1');
        }
        if (!empty($rows['member_scale_min'])) {
            $defaults['min_members'] = max(100, (int)$rows['member_scale_min']);
        }
        if (!empty($rows['member_scale_max'])) {
            $defaults['max_members'] = max($defaults['min_members'], (int)$rows['member_scale_max']);
        }
        if (!empty($rows['member_scale_step'])) {
            $defaults['step_members'] = max(50, (int)$rows['member_scale_step']);
        }
        if (isset($rows['member_scale_step_monthly_cents'])) {
            $defaults['step_monthly_cents'] = max(0, (int)$rows['member_scale_step_monthly_cents']);
        }
        if (!empty($rows['member_scale_base_slug'])) {
            $defaults['base_slug'] = (string)$rows['member_scale_base_slug'];
        }
    } catch (Throwable $ignore) {
    }

    $defaults['step_monthly_eur'] = round($defaults['step_monthly_cents'] / 100, 2);
    return $defaults;
}

/**
 * Resolves package + optional scale member capacity (500 -> 3000) and computes pricing.
 */
function saas_calculate_member_tier_price(string $planId, int $requestedMaxMembers = 0, ?array $packagesBySlug = null): array {
    if ($packagesBySlug === null) {
        $packagesBySlug = [];
        foreach (saas_get_packages(false) as $p) {
            $packagesBySlug[$p['slug']] = $p;
        }
    }

    $planId = strtolower(trim($planId));
    $pkg = $packagesBySlug[$planId] ?? null;
    if (!$pkg && !empty($packagesBySlug)) {
        $pkg = reset($packagesBySlug);
        $planId = $pkg['slug'];
    }

    $baseMax     = $pkg ? (int)$pkg['max_members'] : 50;
    $baseMonthly = $pkg ? (float)$pkg['monthly_eur'] : 15.0;
    $baseAnnual  = $pkg ? (float)$pkg['annual_eur'] : ($baseMonthly * 10);

    $scale = saas_get_member_scale_config();
    $effectiveMax = $requestedMaxMembers > 0 ? max($baseMax, $requestedMaxMembers) : $baseMax;
    $isScaled = false;

    if ($scale['enabled'] && $requestedMaxMembers > $scale['min_members']) {
        $scaleBasePkg = $packagesBySlug[$scale['base_slug']] ?? $pkg;
        if ($scaleBasePkg) {
            $pkg         = $scaleBasePkg;
            $planId      = $scaleBasePkg['slug'];
            $baseMax     = (int)$scaleBasePkg['max_members'];
            $baseMonthly = (float)$scaleBasePkg['monthly_eur'];
            $baseAnnual  = (float)$scaleBasePkg['annual_eur'];
        }
        $clamped = min($scale['max_members'], max($scale['min_members'], $requestedMaxMembers));
        // Snap up to nearest step above min_members
        $steps = (int)ceil(max(0, $clamped - $scale['min_members']) / max(1, $scale['step_members']));
        $effectiveMax = $scale['min_members'] + ($steps * $scale['step_members']);
        $effectiveMax = min($scale['max_members'], max($baseMax, $effectiveMax));
        if ($steps > 0) {
            $extraMo = $steps * $scale['step_monthly_eur'];
            $baseMonthly += $extraMo;
            $baseAnnual  += ($extraMo * 10);
            $isScaled = true;
        }
    }

    return [
        'plan_id'     => $planId,
        'package'     => $pkg,
        'max_members' => $effectiveMax,
        'monthly_eur' => round($baseMonthly, 2),
        'annual_eur'  => round($baseAnnual, 2),
        'is_scaled'   => $isScaled,
    ];
}

/**
 * Computes a tenant's monthly recurring revenue using live catalog packages, member scale, GPS tier & add-ons.
 */
function saas_calculate_tenant_mrr(array $tenant, array $packagesBySlug, array $addonPriceMap, ?array $gpsTiersBySlug = null): float {
    if (($tenant['status'] ?? '') === 'suspended' || ($tenant['status'] ?? '') === 'archived') {
        return 0.0;
    }

    $planId = (string)($tenant['plan_id'] ?? 'club-50');
    $tierCalc = saas_calculate_member_tier_price($planId, (int)($tenant['max_members'] ?? 0), $packagesBySlug);
    $pkg = $tierCalc['package'];
    $included = $pkg ? $pkg['included_modules'] : ['core'];

    // Normalize included aliases ('live_radar' == 'radar')
    $includedSet = array_flip($included);
    if (isset($includedSet['live_radar'])) {
        $includedSet['radar'] = true;
    }
    if (isset($includedSet['radar'])) {
        $includedSet['live_radar'] = true;
    }

    $mrr = (float)$tierCalc['monthly_eur'];
    $mods = json_decode((string)($tenant['modules'] ?? '[]'), true) ?: [];
    $counted = [];

    // GPS Radar Tier pricing (separate from base members)
    $hasRadar = in_array('live_radar', $mods, true) || in_array('radar', $mods, true) || ((int)($tenant['max_radar_riders'] ?? 0) > 0);
    if ($hasRadar && !isset($includedSet['radar'])) {
        if ($gpsTiersBySlug === null) {
            $gpsTiersBySlug = [];
            foreach (saas_get_gps_tiers(false) as $gt) {
                $gpsTiersBySlug[$gt['slug']] = $gt;
            }
        }
        $rSlug = (string)($tenant['radar_tier_slug'] ?? '');
        $gpsTier = ($rSlug !== '' && isset($gpsTiersBySlug[$rSlug])) ? $gpsTiersBySlug[$rSlug] : null;
        if (!$gpsTier && !empty($tenant['max_radar_riders'])) {
            $gpsTier = saas_get_gps_tier_by_capacity((int)$tenant['max_radar_riders'], false);
        }
        if ($gpsTier) {
            $mrr += (float)$gpsTier['monthly_eur'];
            $counted['radar'] = true;
        }
    }

    foreach ($mods as $m) {
        $canonical = ($m === 'live_radar') ? 'radar' : $m;
        if ($canonical === 'core' || isset($counted[$canonical]) || isset($includedSet[$m])) {
            continue;
        }
        $counted[$canonical] = true;
        if (isset($addonPriceMap[$m])) {
            $mrr += (float)$addonPriceMap[$m];
        } elseif (isset($addonPriceMap[$canonical])) {
            $mrr += (float)$addonPriceMap[$canonical];
        }
    }

    return $mrr;
}
