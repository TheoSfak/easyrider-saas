<?php
/**
 * EasyRide Clubs SaaS — Promo Coupons & Vouchers Engine
 *
 * Supports three coupon types:
 *   - 'percent'     : Percentage discount (1–100%) on checkout total
 *   - 'fixed'       : Fixed EUR voucher/credit (e.g. €100 off checkout total)
 *   - 'free_module' : Unlocks an add-on plugin or Live GPS tier at €0
 *
 * Pure PHP & Native MySQL — Zero External Frameworks.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/catalog.php';

/**
 * Ensures `saas_coupons` and `saas_coupon_redemptions` tables exist idempotently.
 */
function saas_ensure_coupon_tables(?PDO $db = null): void {
    static $ensured = false;
    if ($ensured) {
        return;
    }

    $db = $db ?? get_saas_master_db();

    $db->exec("
        CREATE TABLE IF NOT EXISTS `saas_coupons` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `code` VARCHAR(64) NOT NULL UNIQUE,
            `description` VARCHAR(255) NOT NULL DEFAULT '',
            `discount_type` ENUM('percent', 'fixed', 'free_module') NOT NULL DEFAULT 'percent',
            `discount_percent` TINYINT UNSIGNED NOT NULL DEFAULT 0,
            `discount_cents` INT UNSIGNED NOT NULL DEFAULT 0,
            `free_module` VARCHAR(64) NOT NULL DEFAULT '',
            `applies_to_plans` VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'Empty = all plans, or CSV slugs e.g. club-300,club-500',
            `applies_to_cycle` ENUM('all', 'monthly', 'annual') NOT NULL DEFAULT 'all',
            `min_amount_cents` INT UNSIGNED NOT NULL DEFAULT 0,
            `max_uses` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = unlimited',
            `used_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `starts_at` DATETIME NULL,
            `expires_at` DATETIME NULL,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_code_active` (`code`, `is_active`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Idempotent column upgrades for existing installations
    try {
        if (!$db->query("SHOW COLUMNS FROM `saas_coupons` LIKE 'applies_to_plans'")->fetch()) {
            $db->exec("ALTER TABLE `saas_coupons` ADD COLUMN `applies_to_plans` VARCHAR(255) NOT NULL DEFAULT '' AFTER `free_module`");
        }
        if (!$db->query("SHOW COLUMNS FROM `saas_coupons` LIKE 'starts_at'")->fetch()) {
            $db->exec("ALTER TABLE `saas_coupons` ADD COLUMN `starts_at` DATETIME NULL AFTER `used_count`");
        }
    } catch (Throwable $ignore) {
    }

    $db->exec("
        CREATE TABLE IF NOT EXISTS `saas_coupon_redemptions` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `coupon_id` INT UNSIGNED NOT NULL,
            `coupon_code` VARCHAR(64) NOT NULL,
            `tenant_id` INT UNSIGNED NULL,
            `slug` VARCHAR(64) NOT NULL,
            `order_ref` VARCHAR(128) NOT NULL DEFAULT '',
            `discount_cents` INT UNSIGNED NOT NULL DEFAULT 0,
            `final_cents` INT UNSIGNED NOT NULL DEFAULT 0,
            `redeemed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_coupon_slug` (`coupon_id`, `slug`),
            INDEX `idx_order_ref` (`order_ref`),
            FOREIGN KEY (`coupon_id`) REFERENCES `saas_coupons`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $ensured = true;
}

/**
 * Normalizes a promo code string to uppercase alphanumeric + hyphens/underscores.
 */
function saas_normalize_coupon_code(string $code): string {
    $clean = strtoupper(trim($code));
    $clean = preg_replace('/[^A-Z0-9_-]/', '', $clean) ?: '';
    return substr($clean, 0, 64);
}

/**
 * Fetches all coupons from `saas_coupons`.
 */
function saas_get_coupons(bool $activeOnly = false, ?PDO $db = null): array {
    $db = $db ?? get_saas_master_db();
    saas_ensure_coupon_tables($db);

    $sql = "SELECT * FROM `saas_coupons`" . ($activeOnly ? " WHERE `is_active` = 1" : "") . " ORDER BY `id` DESC";
    $rows = $db->query($sql)->fetchAll() ?: [];
    foreach ($rows as &$r) {
        $r['id']               = (int)$r['id'];
        $r['discount_percent'] = (int)$r['discount_percent'];
        $r['discount_cents']   = (int)$r['discount_cents'];
        $r['discount_eur']     = round($r['discount_cents'] / 100, 2);
        $r['min_amount_cents'] = (int)$r['min_amount_cents'];
        $r['min_amount_eur']   = round($r['min_amount_cents'] / 100, 2);
        $r['max_uses']         = (int)$r['max_uses'];
        $r['used_count']       = (int)$r['used_count'];
        $r['is_active']        = ((int)$r['is_active']) === 1;
    }
    unset($r);
    return $rows;
}

/**
 * Computes complete checkout pricing (package + scale + GPS + add-ons) and optionally applies a coupon code.
 */
function saas_calculate_checkout_quote(array $input, ?PDO $db = null): array {
    $db = $db ?? get_saas_master_db();
    saas_ensure_catalog_tables($db);
    saas_ensure_coupon_tables($db);

    $addonPriceMap = saas_get_addon_price_map(true);
    $planId        = strtolower(trim((string)($input['plan'] ?? 'club-150')));
    $reqMaxMembers = max(0, (int)($input['max_members'] ?? 0));
    $radarTierSlug = strtolower(trim((string)($input['radar_tier'] ?? '')));
    $reqMaxRadar   = max(0, (int)($input['max_radar_riders'] ?? 0));
    $cycle         = strtolower(trim((string)($input['cycle'] ?? 'monthly'))) === 'annual' ? 'annual' : 'monthly';
    $isEl          = !empty($input['lang']) ? ($input['lang'] === 'el') : (function_exists('site_lang') && site_lang() === 'el');

    $tierCalc = saas_calculate_member_tier_price($planId, $reqMaxMembers);
    $pkg      = $tierCalc['package'];
    $planId   = $tierCalc['plan_id'];
    $effectiveMaxMembers = (int)$tierCalc['max_members'];

    $selectedModules = $input['modules'] ?? [];
    if (is_string($selectedModules)) {
        $selectedModules = array_filter(array_map('trim', explode(',', $selectedModules)));
    }
    if (!is_array($selectedModules)) {
        $selectedModules = [];
    }
    $selectedModules = array_values(array_unique(array_filter(array_map('strval', $selectedModules))));

    $gpsTier = $radarTierSlug !== ''
        ? saas_get_gps_tier($radarTierSlug)
        : ($reqMaxRadar > 0 ? saas_get_gps_tier_by_capacity($reqMaxRadar, true) : null);

    $effectiveRadarSlug = $gpsTier ? $gpsTier['slug'] : '';
    $effectiveMaxRadar  = $gpsTier ? (int)$gpsTier['max_radar_riders'] : 0;

    if ($effectiveMaxRadar > 0) {
        if (!in_array('live_radar', $selectedModules, true) && !in_array('radar', $selectedModules, true)) {
            $selectedModules[] = 'live_radar';
        }
    } else {
        $selectedModules = array_values(array_diff($selectedModules, ['live_radar', 'radar']));
    }

    $baseMonthly = (float)$tierCalc['monthly_eur'];
    $baseAnnual  = (float)$tierCalc['annual_eur'];
    $includedSet = array_flip($pkg ? $pkg['included_modules'] : ['core']);

    $calcPricing = static function (array $mods, ?array $gTier) use ($baseMonthly, $baseAnnual, $includedSet, $addonPriceMap, $cycle): array {
        $addonsMo = $gTier ? (float)$gTier['monthly_eur'] : 0.0;
        $addonsAn = $gTier ? (float)$gTier['annual_eur'] : 0.0;
        foreach ($mods as $mod) {
            $canonical = ($mod === 'live_radar') ? 'radar' : $mod;
            if ($canonical === 'core' || $canonical === 'radar' || isset($includedSet[$mod]) || isset($includedSet[$canonical])) {
                continue;
            }
            if (isset($addonPriceMap[$mod])) {
                $addonsMo += (float)$addonPriceMap[$mod];
                $addonsAn += (float)$addonPriceMap[$mod] * 10;
            }
        }
        $totalEur = ($cycle === 'annual') ? ($baseAnnual + $addonsAn) : ($baseMonthly + $addonsMo);
        return [
            'monthly_total' => round($baseMonthly + $addonsMo, 2),
            'total_eur'     => round($totalEur, 2),
            'total_cents'   => (int)round($totalEur * 100),
        ];
    };

    $rawQuote = $calcPricing($selectedModules, $gpsTier);
    $subtotalCents = $rawQuote['total_cents'];
    $discountCents = 0;
    $finalCents    = $subtotalCents;
    $couponCode     = saas_normalize_coupon_code((string)($input['coupon_code'] ?? ''));
    $reqSlug        = trim(preg_replace('/[^a-z0-9-]/', '', strtolower((string)($input['slug'] ?? ''))), '-');
    $couponData     = null;
    $couponError    = null;
    $couponLabelEn  = '';
    $couponLabelEl  = '';
    $referredBySlug = '';

    // Auto-apply active campaign coupon if user did not enter one explicitly
    if ($couponCode === '' && !isset($input['coupon_code']) && function_exists('saas_get_active_campaign')) {
        // Explicit auto-campaign handled by caller/modal via coupon_code
    }

    if ($couponCode !== '') {
        // Check Club-to-Club Referral Code first (`REF-{SLUG}`)
        if (str_starts_with($couponCode, 'REF-') && file_exists(__DIR__ . '/marketing.php')) {
            require_once __DIR__ . '/marketing.php';
            $refTenant = saas_resolve_referrer_tenant($couponCode, $reqSlug, $db);
            if (!$refTenant) {
                $couponError = $isEl ? 'Μη έγκυρος κωδικός σύστασης λέσχης.' : 'Referral club code is invalid or inactive.';
            } else {
                $refPct = max(1, min(100, (int)(get_saas_setting('referral_discount_percent', '20') ?: 20)));
                $discountCents  = (int)round($subtotalCents * $refPct / 100);
                $finalCents     = max(0, $subtotalCents - $discountCents);
                $referredBySlug = (string)$refTenant['slug'];
                $couponLabelEn  = "Referral from {$refTenant['club_name']} ({$refPct}% OFF)";
                $couponLabelEl  = "Σύσταση από {$refTenant['club_name']} (-{$refPct}%)";
                $couponData     = [
                    'discount_type' => 'referral',
                    'description'   => "Club Referral ({$refTenant['slug']})",
                ];
            }
        } else {
        $stmt = $db->prepare("SELECT * FROM `saas_coupons` WHERE `code` = ? LIMIT 1");
        $stmt->execute([$couponCode]);
        $coupon = $stmt->fetch();

        $allowedPlans = [];
        if ($coupon && trim((string)($coupon['applies_to_plans'] ?? '')) !== '') {
            $allowedPlans = array_filter(array_map('trim', explode(',', strtolower((string)$coupon['applies_to_plans']))));
        }

        if (!$coupon || ((int)$coupon['is_active']) !== 1) {
            $couponError = $isEl ? 'Ο κωδικός κουπονιού δεν βρέθηκε ή είναι ανενεργός.' : 'Coupon code not found or inactive.';
        } elseif (!empty($coupon['starts_at']) && strtotime((string)$coupon['starts_at']) > time()) {
            $couponError = $isEl ? 'Αυτό το κουπόνι δεν έχει ξεκινήσει ακόμα.' : 'This promotional offer has not started yet.';
        } elseif (!empty($coupon['expires_at']) && strtotime((string)$coupon['expires_at']) < time()) {
            $couponError = $isEl ? 'Αυτό το κουπόνι έχει λήξει.' : 'This coupon has expired.';
        } elseif ((int)$coupon['max_uses'] > 0 && (int)$coupon['used_count'] >= (int)$coupon['max_uses']) {
            $couponError = $isEl ? 'Το κουπόνι έχει εξαντλήσει το όριο χρήσεων.' : 'This coupon has reached its redemption limit.';
        } elseif (!empty($allowedPlans) && !in_array(strtolower($planId), $allowedPlans, true)) {
            $plansPretty = implode(', ', array_map('strtoupper', $allowedPlans));
            $couponError = $isEl
                ? "Το κουπόνι ισχύει μόνο για τα πακέτα: {$plansPretty}."
                : "This coupon applies only to plan(s): {$plansPretty}.";
        } elseif (($coupon['applies_to_cycle'] ?? 'all') !== 'all' && $coupon['applies_to_cycle'] !== $cycle) {
            $reqCycleLabel = $coupon['applies_to_cycle'] === 'annual'
                ? ($isEl ? 'ετήσιο κύκλο' : 'annual billing')
                : ($isEl ? 'μηνιαίο κύκλο' : 'monthly billing');
            $couponError = $isEl
                ? "Αυτό το κουπόνι ισχύει μόνο για {$reqCycleLabel}."
                : "This coupon applies only to {$reqCycleLabel}.";
        } elseif ((int)$coupon['min_amount_cents'] > 0 && $subtotalCents < (int)$coupon['min_amount_cents']) {
            $minEur = number_format(((int)$coupon['min_amount_cents']) / 100, 2);
            $couponError = $isEl
                ? "Απαιτείται ελάχιστο ποσό παραγγελίας €{$minEur}."
                : "Minimum order of €{$minEur} required for this coupon.";
        } else {
            $type = (string)$coupon['discount_type'];
            if ($type === 'percent') {
                $pct = max(1, min(100, (int)$coupon['discount_percent']));
                $discountCents = (int)round($subtotalCents * $pct / 100);
                $finalCents    = max(0, $subtotalCents - $discountCents);
                $couponLabelEn = "{$pct}% OFF";
                $couponLabelEl = "Έκπτωση {$pct}%";
            } elseif ($type === 'fixed') {
                $creditCents   = max(0, (int)$coupon['discount_cents']);
                $discountCents = min($subtotalCents, $creditCents);
                $finalCents    = max(0, $subtotalCents - $discountCents);
                $creditEur     = number_format($creditCents / 100, 2);
                $couponLabelEn = "€{$creditEur} Credit";
                $couponLabelEl = "Κουπόνι €{$creditEur}";
            } elseif ($type === 'free_module') {
                $freeKey = strtolower(trim((string)$coupon['free_module']));
                if (str_starts_with($freeKey, 'gps-')) {
                    $freeGps = saas_get_gps_tier($freeKey);
                    if (!$freeGps) {
                        $couponError = $isEl ? 'Το GPS πακέτο του κουπονιού δεν είναι διαθέσιμο.' : 'Coupon GPS tier is unavailable.';
                    } else {
                        $freeValueCents = (int)round((($cycle === 'annual') ? (float)$freeGps['annual_eur'] : (float)$freeGps['monthly_eur']) * 100);
                        // Upgrade GPS tier if coupon provides >= current selected GPS slots
                        if ((int)$freeGps['max_radar_riders'] >= $effectiveMaxRadar) {
                            $gpsTier            = $freeGps;
                            $effectiveRadarSlug = $freeGps['slug'];
                            $effectiveMaxRadar  = (int)$freeGps['max_radar_riders'];
                            if (!in_array('live_radar', $selectedModules, true)) {
                                $selectedModules[] = 'live_radar';
                            }
                        }
                        $withModuleQuote = $calcPricing($selectedModules, $gpsTier);
                        $subtotalCents   = $withModuleQuote['total_cents'];
                        $discountCents   = min($subtotalCents, $freeValueCents);
                        $finalCents      = max(0, $subtotalCents - $discountCents);
                        $couponLabelEn   = "Free {$freeGps['name_en']}";
                        $couponLabelEl   = "Δωρεάν {$freeGps['name_el']}";
                    }
                } elseif ($freeKey !== '' && isset($addonPriceMap[$freeKey])) {
                    if (!in_array($freeKey, $selectedModules, true)) {
                        $selectedModules[] = $freeKey;
                    }
                    $modMonthly    = (float)$addonPriceMap[$freeKey];
                    $modValueCents = (int)round((($cycle === 'annual') ? ($modMonthly * 10) : $modMonthly) * 100);
                    $withModQuote  = $calcPricing($selectedModules, $gpsTier);
                    $subtotalCents = $withModQuote['total_cents'];
                    $discountCents = min($subtotalCents, $modValueCents);
                    $finalCents    = max(0, $subtotalCents - $discountCents);

                    $addonsAll = saas_get_addons(false);
                    $modNameEn = ucfirst($freeKey);
                    $modNameEl = ucfirst($freeKey);
                    foreach ($addonsAll as $ad) {
                        if ($ad['module_key'] === $freeKey) {
                            $modNameEn = $ad['name_en'];
                            $modNameEl = $ad['name_el'];
                            break;
                        }
                    }
                    $couponLabelEn = "Free Module: {$modNameEn}";
                    $couponLabelEl = "Δωρεάν Υποσύστημα: {$modNameEl}";
                } else {
                    $couponError = $isEl ? 'Το υποσύστημα του κουπονιού δεν βρέθηκε.' : 'Coupon target module is unavailable.';
                }
            }

            if ($couponError === null) {
                $couponData = $coupon;
            }
        }
        }
    }

    return [
        'plan_id'              => $planId,
        'package'              => $pkg,
        'max_members_override' => $effectiveMaxMembers,
        'max_radar_riders'     => $effectiveMaxRadar,
        'radar_tier_slug'      => $effectiveRadarSlug,
        'modules'              => array_values(array_unique($selectedModules)),
        'cycle'                => $cycle,
        'base_monthly'         => $baseMonthly,
        'subtotal_cents'       => $subtotalCents,
        'subtotal_eur'         => round($subtotalCents / 100, 2),
        'discount_cents'       => $discountCents,
        'discount_eur'         => round($discountCents / 100, 2),
        'final_cents'          => $finalCents,
        'final_eur'            => round($finalCents / 100, 2),
        'coupon_code'          => $couponData ? $couponCode : '',
        'coupon_valid'         => $couponData !== null,
        'coupon_error'         => $couponError,
        'coupon_type'          => $couponData ? (string)$couponData['discount_type'] : '',
        'coupon_label'         => $isEl ? $couponLabelEl : $couponLabelEn,
        'coupon_description'   => $couponData ? (string)($couponData['description'] ?? '') : '',
        'referred_by_slug'     => $referredBySlug,
    ];
}

/**
 * Idempotently records a coupon redemption and increments `used_count`.
 */
function saas_record_coupon_redemption(
    string $couponCode,
    ?int $tenantId,
    string $slug,
    string $orderRef,
    int $discountCents,
    int $finalCents,
    ?PDO $db = null
): void {
    $code = saas_normalize_coupon_code($couponCode);
    if ($code === '') {
        return;
    }

    $db = $db ?? get_saas_master_db();
    saas_ensure_coupon_tables($db);

    $cStmt = $db->prepare("SELECT `id` FROM `saas_coupons` WHERE `code` = ? LIMIT 1");
    $cStmt->execute([$code]);
    $couponId = (int)$cStmt->fetchColumn();
    if ($couponId <= 0) {
        return;
    }

    // Idempotency: do not double-count if same order_ref or same slug already redeemed this coupon
    $dup = $db->prepare("
        SELECT `id` FROM `saas_coupon_redemptions`
        WHERE `coupon_id` = ? AND (`slug` = ? OR (`order_ref` != '' AND `order_ref` = ?))
        LIMIT 1
    ");
    $dup->execute([$couponId, $slug, $orderRef]);
    if ($dup->fetch()) {
        return;
    }

    $db->prepare("
        INSERT INTO `saas_coupon_redemptions`
        (`coupon_id`, `coupon_code`, `tenant_id`, `slug`, `order_ref`, `discount_cents`, `final_cents`)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ")->execute([$couponId, $code, $tenantId, $slug, $orderRef, max(0, $discountCents), max(0, $finalCents)]);

    $db->prepare("UPDATE `saas_coupons` SET `used_count` = `used_count` + 1 WHERE `id` = ?")->execute([$couponId]);
}
