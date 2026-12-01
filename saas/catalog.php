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

    // 3. Ensure `saas_tenants.plan_id` is VARCHAR(64) so custom Backoffice packages are allowed
    try {
        $colStmt = $db->query("SHOW COLUMNS FROM `saas_tenants` LIKE 'plan_id'");
        $col = $colStmt->fetch();
        if ($col && stripos((string)($col['Type'] ?? ''), 'enum') !== false) {
            $db->exec("ALTER TABLE `saas_tenants` MODIFY `plan_id` VARCHAR(64) NOT NULL DEFAULT 'rookie'");
        }
    } catch (Throwable $e) {
        // Ignore if table doesn't exist yet during fresh install
    }

    // 4. Seed Default Packages if Empty
    $pkgCount = (int)$db->query("SELECT COUNT(*) FROM `saas_packages`")->fetchColumn();
    if ($pkgCount === 0) {
        $seedPkg = $db->prepare("
            INSERT INTO `saas_packages`
            (`slug`, `name_en`, `name_el`, `desc_en`, `desc_el`, `max_members`, `monthly_price_cents`, `annual_price_cents`, `included_modules`, `badge_en`, `badge_el`, `is_popular`, `sort_order`, `is_active`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
        ");

        $defaults = [
            ['solo', 'Solo Rider', 'Solo Rider', 'Free 1-rider test drive with Handlebar Ride Mode & GPX routes.', 'Δωρεάν δοκιμή 1 αναβάτη με Ride Mode τιμονιού & διαδρομές GPX.', 1, 0, 0, '["core"]', 'Free Test Drive', 'Δωρεάν Δοκιμή', 0, 10],
            ['rookie', 'Rookie Pack', 'Rookie Pack', 'Core operations, member garage, ICE medical cards & multi-day tours.', 'Βασική λειτουργία, γκαράζ μελών, κάρτες ICE & πολυήμερες εκδρομές.', 25, 1900, 19000, '["core"]', 'Core + Garage + ICE', 'Βασικό + Γκαράζ + ICE', 0, 20],
            ['cruiser', 'Cruiser Pack', 'Cruiser Pack', 'Built for active chapters with officer roles, radar & dues support.', 'Ιδανικό για ενεργές λέσχες με ρόλους αξιωματικών & ραντάρ.', 50, 3900, 39000, '["core","live_radar","treasury"]', 'Most Popular', 'Πιο Δημοφιλές', 1, 30],
            ['chapter', 'Chapter Pack', 'Chapter Pack', 'Full suite for regional chapters including Academy & Gear Depot.', 'Πλήρης σουίτα για μεγάλα παραρτήματα με Ακαδημία & Αποθήκη.', 100, 6900, 69000, '["core","live_radar","academy","treasury","inventory"]', 'Full Suite', 'Πλήρης Σουίτα', 0, 40],
            ['federation', 'Federation Pack', 'Federation Pack', 'Unlimited riders, multi-chapter support, custom domain & VIP SLA.', 'Απεριόριστοι αναβάτες, πολλαπλά παραρτήματα, custom domain & VIP.', 9999, 11900, 119000, '["core","live_radar","academy","treasury","inventory","domain"]', 'VIP + Custom Domain', 'VIP + Custom Domain', 0, 50],
        ];
        foreach ($defaults as $row) {
            $seedPkg->execute($row);
        }
    }

    // 5. Seed Default Add-Ons if Empty
    $addonCount = (int)$db->query("SELECT COUNT(*) FROM `saas_addons`")->fetchColumn();
    if ($addonCount === 0) {
        $seedAddon = $db->prepare("
            INSERT INTO `saas_addons`
            (`module_key`, `icon`, `name_en`, `name_el`, `desc_en`, `desc_el`, `monthly_price_cents`, `sort_order`, `is_active`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
        ");

        $defaultAddons = [
            ['radar', '📡', 'Live Formation Radar', 'Live Ραντάρ Σχηματισμού', 'Real-time GPS convoy telemetry & sweeper distance alarms.', 'Live τηλεμετρία GPS κομβόι & ειδοποιήσεις απόστασης ουραγού.', 1500, 10],
            ['treasury', '💳', 'Club Treasury & Dues', 'Ταμείο & Ελληνικό IRIS QR', 'Automated dues collection, bank transfers & PDF receipts.', 'Αυτοματοποιημένες συνδρομές, IRIS QR, κάρτες & αποδείξεις PDF.', 1000, 20],
            ['academy', '🎓', 'Rider Safety Academy', 'Ακαδημία Ασφάλειας', 'Training courses, prospect quizzes & safety certifications.', 'Μαθήματα ασφαλείας, κουίζ υποψηφίων & πιστοποιήσεις.', 1000, 30],
            ['inventory', '📦', 'Gear & Patch Depot', 'Αποθήκη Εξοπλισμού & Patches', 'Track club vests, intercom radios, first-aid kits & patches.', 'Διαχείριση γιλέκων, ασυρμάτων, φαρμακείων & patches λέσχης.', 800, 40],
            ['domain', '🌐', 'Custom White-Label Domain', 'Προσωπικό White-Label Domain', 'Connect your own club domain with automated SSL.', 'Σύνδεση δικού σας domain λέσχης με αυτόματο SSL.', 1500, 50],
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
 * Computes a tenant's monthly recurring revenue using live catalog packages + add-ons.
 */
function saas_calculate_tenant_mrr(array $tenant, array $packagesBySlug, array $addonPriceMap): float {
    if (($tenant['status'] ?? '') === 'suspended' || ($tenant['status'] ?? '') === 'archived') {
        return 0.0;
    }

    $planId = (string)($tenant['plan_id'] ?? 'rookie');
    $pkg = $packagesBySlug[$planId] ?? null;
    $baseEur = $pkg ? (float)$pkg['monthly_eur'] : 19.0;
    $included = $pkg ? $pkg['included_modules'] : ['core'];

    // Normalize included aliases ('live_radar' == 'radar')
    $includedSet = array_flip($included);
    if (isset($includedSet['live_radar'])) {
        $includedSet['radar'] = true;
    }
    if (isset($includedSet['radar'])) {
        $includedSet['live_radar'] = true;
    }

    $mrr = $baseEur;
    $mods = json_decode((string)($tenant['modules'] ?? '[]'), true) ?: [];
    $counted = [];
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
