<?php
/**
 * EasyRide Clubs SaaS — Superadmin API Endpoint
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../saas/config.php';
require_once __DIR__ . '/../saas/catalog.php';
require_once __DIR__ . '/../saas/coupons.php';
require_once __DIR__ . '/../saas/marketing.php';
require_once __DIR__ . '/../saas/provision_tenant.php';
require_once __DIR__ . '/../saas/payments.php';
require_once __DIR__ . '/../saas/mailer.php';
require_once __DIR__ . '/../saas/demo_manager.php';
require_once __DIR__ . '/../saas/retention.php';

if (!saas_is_admin_logged_in()) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized. Superadmin session required.']);
    exit;
}

$raw = file_get_contents('php://input');
$input = json_decode($raw, true) ?: $_POST;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfTok = (string)($_SERVER['HTTP_X_ADMIN_CSRF'] ?? $input['_csrf'] ?? '');
    if (!saas_verify_admin_csrf($csrfTok)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Invalid or missing CSRF token. Refresh the dashboard and retry.']);
        exit;
    }
}

$action = $input['action'] ?? $_GET['action'] ?? '';

$db = get_saas_master_db();
saas_ensure_catalog_tables($db);
saas_ensure_payment_tables($db);

try {
    switch ($action) {

        // 1. Update Global Grace Period Duration
        case 'update_grace_days':
            $days = max(1, min(90, (int)($input['days'] ?? 14)));
            $stmt = $db->prepare("
                INSERT INTO `saas_settings` (`setting_key`, `setting_value`) 
                VALUES ('grace_period_default_days', ?)
                ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
            ");
            $stmt->execute([(string)$days]);

            echo json_encode(['status' => 'success', 'grace_period_days' => $days, 'message' => "Default grace period updated to {$days} days."]);
            break;

        // 1b. Update PayPal Gateway Settings
        case 'update_paypal_settings':
            $enabled = !empty($input['paypal_enabled']) ? '1' : '0';
            $mode = ($input['paypal_mode'] ?? 'sandbox') === 'live' ? 'live' : 'sandbox';
            $clientId = trim((string)($input['paypal_client_id'] ?? ''));
            $clientSecret = trim((string)($input['paypal_client_secret'] ?? ''));
            $webhookId = trim((string)($input['paypal_webhook_id'] ?? ''));
            $currency = strtoupper(trim((string)($input['paypal_currency'] ?? 'EUR')));
            if (!in_array($currency, ['EUR', 'USD', 'GBP'], true)) {
                $currency = 'EUR';
            }

            $settingsToSave = [
                'paypal_enabled'       => $enabled,
                'paypal_mode'          => $mode,
                'paypal_client_id'     => $clientId,
                'paypal_client_secret' => $clientSecret,
                'paypal_webhook_id'    => $webhookId,
                'paypal_currency'      => $currency
            ];

            $stmt = $db->prepare("
                INSERT INTO `saas_settings` (`setting_key`, `setting_value`) 
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
            ");

            foreach ($settingsToSave as $k => $v) {
                $stmt->execute([$k, $v]);
            }

            echo json_encode([
                'status'  => 'success',
                'message' => 'PayPal Gateway configuration saved successfully.',
                'data'    => [
                    'paypal_enabled'   => $enabled === '1',
                    'paypal_mode'      => $mode,
                    'paypal_client_id' => $clientId,
                    'paypal_webhook_id'=> $webhookId,
                    'paypal_currency'  => $currency
                ]
            ]);
            break;

        // 1c. Test PayPal Credentials & API Connectivity
        case 'test_paypal_credentials':
            $mode = ($input['paypal_mode'] ?? 'sandbox') === 'live' ? 'live' : 'sandbox';
            $clientId = trim((string)($input['paypal_client_id'] ?? ''));
            $clientSecret = trim((string)($input['paypal_client_secret'] ?? ''));

            if (empty($clientId) || empty($clientSecret)) {
                echo json_encode([
                    'status' => 'warning',
                    'message' => 'PayPal Client ID and Secret are empty or in mock mode. Enter live/sandbox credentials to verify with PayPal OAuth.'
                ]);
                break;
            }

            $endpoint = $mode === 'live'
                ? 'https://api-m.paypal.com/v1/oauth2/token'
                : 'https://api-m.sandbox.paypal.com/v1/oauth2/token';

            if (function_exists('curl_init')) {
                $ch = curl_init($endpoint);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => 'grant_type=client_credentials',
                    CURLOPT_USERPWD        => "{$clientId}:{$clientSecret}",
                    CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Accept-Language: en_US'],
                    CURLOPT_TIMEOUT        => 10,
                    CURLOPT_SSL_VERIFYPEER => true
                ]);
                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $err = curl_error($ch);
                curl_close($ch);

                if ($httpCode === 200) {
                    $json = json_decode($response, true);
                    echo json_encode([
                        'status'  => 'success',
                        'message' => '✓ PayPal authentication successful! Verified with ' . strtoupper($mode) . ' endpoint.',
                        'scope'   => $json['scope'] ?? 'standard'
                    ]);
                } else {
                    $errObj = json_decode($response, true);
                    $errMsg = $errObj['error_description'] ?? ($errObj['message'] ?? ($err ?: "HTTP status {$httpCode}"));
                    echo json_encode([
                        'status'  => 'error',
                        'message' => "PayPal API returned {$errMsg} (HTTP {$httpCode})"
                    ]);
                }
            } else {
                echo json_encode([
                    'status'  => 'notice',
                    'message' => 'cURL not available on server, credentials stored.'
                ]);
            }
            break;

        // 1d. Update Google Pay & Apple Pay Digital Wallet Settings
        case 'update_wallet_settings':
            $gpayEnabled = !empty($input['google_pay_enabled']) ? '1' : '0';
            $gpayEnv = ($input['google_pay_environment'] ?? 'TEST') === 'PRODUCTION' ? 'PRODUCTION' : 'TEST';
            $gpayMerchantId = trim((string)($input['google_pay_merchant_id'] ?? ''));
            $gpayMerchantName = trim((string)($input['google_pay_merchant_name'] ?? 'EasyRide Clubs'));

            $applePayEnabled = !empty($input['apple_pay_enabled']) ? '1' : '0';
            $applePayMerchantId = trim((string)($input['apple_pay_merchant_id'] ?? ''));
            $applePayDisplayName = trim((string)($input['apple_pay_display_name'] ?? 'EasyRide Motorcycle Clubs'));

            $walletSettings = [
                'google_pay_enabled'       => $gpayEnabled,
                'google_pay_environment'   => $gpayEnv,
                'google_pay_merchant_id'   => $gpayMerchantId,
                'google_pay_merchant_name' => $gpayMerchantName,
                'apple_pay_enabled'        => $applePayEnabled,
                'apple_pay_merchant_id'    => $applePayMerchantId,
                'apple_pay_display_name'   => $applePayDisplayName
            ];

            $stmt = $db->prepare("
                INSERT INTO `saas_settings` (`setting_key`, `setting_value`) 
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
            ");

            foreach ($walletSettings as $k => $v) {
                $stmt->execute([$k, $v]);
            }

            echo json_encode([
                'status'  => 'success',
                'message' => 'Google Pay & Apple Pay digital wallet settings saved successfully.',
                'data'    => $walletSettings
            ]);
            break;

        // 2. Toggle Module for a Tenant
        case 'toggle_tenant_module':
            $tenantId = (int)($input['tenant_id'] ?? 0);
            $module = preg_replace('/[^a-z0-9_]/', '', strtolower($input['module'] ?? ''));

            if ($tenantId <= 0 || empty($module)) {
                throw new InvalidArgumentException("Tenant ID and module slug required.");
            }

            $stmt = $db->prepare("SELECT `modules`, `max_radar_riders` FROM `saas_tenants` WHERE `id` = ?");
            $stmt->execute([$tenantId]);
            $tRow = $stmt->fetch();
            $currentModules = json_decode(($tRow['modules'] ?? '') ?: '[]', true) ?: [];

            if (in_array($module, $currentModules, true) || ($module === 'radar' && in_array('live_radar', $currentModules, true))) {
                // Remove module (Core cannot be removed)
                if ($module !== 'core') {
                    $remove = ($module === 'radar' || $module === 'live_radar') ? ['radar', 'live_radar'] : [$module];
                    $currentModules = array_values(array_diff($currentModules, $remove));
                    $toggledState = false;
                } else {
                    $toggledState = true;
                }
            } else {
                // Add module
                $currentModules[] = ($module === 'radar') ? 'live_radar' : $module;
                $toggledState = true;
            }

            if ($module === 'radar' || $module === 'live_radar') {
                $newRadarMax = $toggledState ? max(5, (int)($tRow['max_radar_riders'] ?? 0) ?: 10) : 0;
                $matchedGps  = $newRadarMax > 0 ? saas_get_gps_tier_by_capacity($newRadarMax, false) : null;
                $newRadarSlug = $matchedGps ? $matchedGps['slug'] : ($newRadarMax > 0 ? 'gps-' . $newRadarMax : '');
                $update = $db->prepare("UPDATE `saas_tenants` SET `modules` = ?, `max_radar_riders` = ?, `radar_tier_slug` = ? WHERE `id` = ?");
                $update->execute([json_encode(array_values(array_unique($currentModules))), $newRadarMax, $newRadarSlug, $tenantId]);
            } else {
                $update = $db->prepare("UPDATE `saas_tenants` SET `modules` = ? WHERE `id` = ?");
                $update->execute([json_encode(array_values(array_unique($currentModules))), $tenantId]);
            }

            echo json_encode([
                'status'         => 'success',
                'tenant_id'      => $tenantId,
                'module'         => $module,
                'is_active'      => $toggledState,
                'active_modules' => $currentModules,
                'message'        => "Module '{$module}' " . ($toggledState ? 'activated' : 'deactivated') . " successfully."
            ]);
            break;

        // 3. Update Tenant Status (Active / Grace / Suspended)
        case 'update_tenant_status':
            $tenantId = (int)($input['tenant_id'] ?? 0);
            $newStatus = strtolower($input['status'] ?? 'active');
            $allowed = ['active', 'grace_period', 'suspended', 'archived'];

            if (!in_array($newStatus, $allowed, true) || $tenantId <= 0) {
                throw new InvalidArgumentException("Invalid status or tenant ID.");
            }

            saas_ensure_retention_schema($db);
            $graceStart = ($newStatus === 'grace_period') ? date('Y-m-d H:i:s') : null;
            $suspSql = ($newStatus === 'suspended') ? 'COALESCE(`suspended_at`, NOW())' : 'NULL';
            $warnSql = ($newStatus === 'suspended') ? '`purge_warned_at`' : 'NULL';
            $stmt = $db->prepare("UPDATE `saas_tenants` SET `status` = ?, `grace_start_at` = ?, `suspended_at` = {$suspSql}, `purge_warned_at` = {$warnSql} WHERE `id` = ?");
            $stmt->execute([$newStatus, $graceStart, $tenantId]);

            echo json_encode([
                'status'     => 'success',
                'tenant_id'  => $tenantId,
                'new_status' => $newStatus,
                'message'    => "Tenant status updated to: " . strtoupper($newStatus)
            ]);
            break;

        // 4. Extend Grace Period (+7 Days)
        case 'extend_grace':
            $tenantId = (int)($input['tenant_id'] ?? 0);
            $stmt = $db->prepare("UPDATE `saas_tenants` SET `grace_period_days` = `grace_period_days` + 7 WHERE `id` = ?");
            $stmt->execute([$tenantId]);

            $getDays = $db->prepare("SELECT `grace_period_days` FROM `saas_tenants` WHERE `id` = ?");
            $getDays->execute([$tenantId]);
            $newDays = (int)$getDays->fetchColumn();

            echo json_encode([
                'status'            => 'success',
                'tenant_id'         => $tenantId,
                'grace_period_days' => $newDays,
                'message'           => "Grace period extended by +7 days (Total: {$newDays} days)."
            ]);
            break;

        // 5. Run Dunning & Grace Period Automation
        case 'run_dunning_cron':
            require_once __DIR__ . '/../saas/cron_dunning.php';
            $cronResult = EasyRideDunningCron::run();
            echo json_encode($cronResult);
            break;

        // 6. Generate Superadmin Magic Login Token (Impersonation)
        case 'generate_magic_token':
            $tenantId = (int)($input['tenant_id'] ?? 0);
            if ($tenantId <= 0) {
                throw new InvalidArgumentException("Tenant ID is required.");
            }

            // Verify tenant exists
            $tStmt = $db->prepare("SELECT id, slug, club_name, admin_email FROM saas_tenants WHERE id = ?");
            $tStmt->execute([$tenantId]);
            $tenant = $tStmt->fetch();

            if (!$tenant) {
                throw new RuntimeException("Tenant not found.");
            }

            // Generate cryptographically secure one-time token
            $token = bin2hex(random_bytes(32));
            $adminEmail = $_SESSION['saas_admin_email'] ?? 'superadmin';

            $tokenStmt = $db->prepare("
                INSERT INTO saas_magic_tokens (token, tenant_id, created_by, expires_at)
                VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE))
            ");
            $tokenStmt->execute([$token, $tenantId, $adminEmail]);

            // Construct relative redirect URL
            $magicUrl = "../saas/magic_login.php?token={$token}";

            echo json_encode([
                'status'     => 'success',
                'tenant_id'  => $tenantId,
                'club_name'  => $tenant['club_name'],
                'slug'       => $tenant['slug'],
                'magic_url'  => $magicUrl,
                'expires_in' => '15 minutes',
                'message'    => "Impersonation magic token generated for {$tenant['club_name']}."
            ]);
            break;

        // 7. Packages CRUD (Create / Update)
        case 'save_package':
            $id = (int)($input['id'] ?? 0);
            $slug = trim(preg_replace('/[^a-z0-9-]/', '', strtolower((string)($input['slug'] ?? ''))), '-');
            $nameEn = trim((string)($input['name_en'] ?? ''));
            $nameEl = trim((string)($input['name_el'] ?? $nameEn));
            $descEn = trim((string)($input['desc_en'] ?? ''));
            $descEl = trim((string)($input['desc_el'] ?? $descEn));
            $maxMembers = max(1, (int)($input['max_members'] ?? 25));
            $monthlyCents = max(0, (int)round((float)($input['monthly_eur'] ?? 0) * 100));
            $annualCents = max(0, (int)round((float)($input['annual_eur'] ?? ($monthlyCents / 100 * 10)) * 100));
            $badgeEn = trim((string)($input['badge_en'] ?? ''));
            $badgeEl = trim((string)($input['badge_el'] ?? $badgeEn));
            $isPopular = !empty($input['is_popular']) ? 1 : 0;
            $sortOrder = (int)($input['sort_order'] ?? 50);
            $isActive = isset($input['is_active']) ? (!empty($input['is_active']) ? 1 : 0) : 1;

            $mods = $input['included_modules'] ?? ['core'];
            if (is_string($mods)) {
                $mods = array_filter(array_map('trim', explode(',', $mods)));
            }
            if (!in_array('core', $mods, true)) {
                array_unshift($mods, 'core');
            }
            $modsJson = json_encode(array_values(array_unique($mods)));

            if ($slug === '' || $nameEn === '') {
                throw new InvalidArgumentException("Package slug and English name are required.");
            }

            if ($id > 0) {
                $stmt = $db->prepare("
                    UPDATE `saas_packages`
                    SET `slug` = ?, `name_en` = ?, `name_el` = ?, `desc_en` = ?, `desc_el` = ?,
                        `max_members` = ?, `monthly_price_cents` = ?, `annual_price_cents` = ?,
                        `included_modules` = ?, `badge_en` = ?, `badge_el` = ?,
                        `is_popular` = ?, `sort_order` = ?, `is_active` = ?
                    WHERE `id` = ?
                ");
                $stmt->execute([$slug, $nameEn, $nameEl, $descEn, $descEl, $maxMembers, $monthlyCents, $annualCents, $modsJson, $badgeEn, $badgeEl, $isPopular, $sortOrder, $isActive, $id]);
                $msg = "Package '{$nameEn}' updated.";
            } else {
                $stmt = $db->prepare("
                    INSERT INTO `saas_packages`
                    (`slug`, `name_en`, `name_el`, `desc_en`, `desc_el`, `max_members`, `monthly_price_cents`, `annual_price_cents`, `included_modules`, `badge_en`, `badge_el`, `is_popular`, `sort_order`, `is_active`)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$slug, $nameEn, $nameEl, $descEn, $descEl, $maxMembers, $monthlyCents, $annualCents, $modsJson, $badgeEn, $badgeEl, $isPopular, $sortOrder, $isActive]);
                $id = (int)$db->lastInsertId();
                $msg = "Package '{$nameEn}' created.";
            }

            echo json_encode(['status' => 'success', 'id' => $id, 'message' => $msg]);
            break;

        // 8. Delete Package
        case 'delete_package':
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException("Package ID required.");
            }
            $slugStmt = $db->prepare("SELECT `slug` FROM `saas_packages` WHERE `id` = ?");
            $slugStmt->execute([$id]);
            $pkgSlug = $slugStmt->fetchColumn();
            if ($pkgSlug) {
                $inUse = $db->prepare("SELECT COUNT(*) FROM `saas_tenants` WHERE `plan_id` = ?");
                $inUse->execute([$pkgSlug]);
                if ((int)$inUse->fetchColumn() > 0) {
                    throw new RuntimeException("Cannot delete package '{$pkgSlug}' while clubs are assigned to it. Reassign those clubs first or deactivate the package.");
                }
            }
            $db->prepare("DELETE FROM `saas_packages` WHERE `id` = ?")->execute([$id]);
            echo json_encode(['status' => 'success', 'message' => 'Package deleted.']);
            break;

        // 9. Add-On Plugins CRUD (Create / Update)
        case 'save_addon':
            $id = (int)($input['id'] ?? 0);
            $moduleKey = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($input['module_key'] ?? '')));
            $icon = trim((string)($input['icon'] ?? '🔌')) ?: '🔌';
            $nameEn = trim((string)($input['name_en'] ?? ''));
            $nameEl = trim((string)($input['name_el'] ?? $nameEn));
            $descEn = trim((string)($input['desc_en'] ?? ''));
            $descEl = trim((string)($input['desc_el'] ?? $descEn));
            $monthlyCents = max(0, (int)round((float)($input['monthly_eur'] ?? 0) * 100));
            $sortOrder = (int)($input['sort_order'] ?? 50);
            $isActive = isset($input['is_active']) ? (!empty($input['is_active']) ? 1 : 0) : 1;

            if ($moduleKey === '' || $nameEn === '') {
                throw new InvalidArgumentException("Module key and English name are required.");
            }

            if ($id > 0) {
                $stmt = $db->prepare("
                    UPDATE `saas_addons`
                    SET `module_key` = ?, `icon` = ?, `name_en` = ?, `name_el` = ?, `desc_en` = ?, `desc_el` = ?,
                        `monthly_price_cents` = ?, `sort_order` = ?, `is_active` = ?
                    WHERE `id` = ?
                ");
                $stmt->execute([$moduleKey, $icon, $nameEn, $nameEl, $descEn, $descEl, $monthlyCents, $sortOrder, $isActive, $id]);
                $msg = "Add-on '{$nameEn}' updated.";
            } else {
                $stmt = $db->prepare("
                    INSERT INTO `saas_addons`
                    (`module_key`, `icon`, `name_en`, `name_el`, `desc_en`, `desc_el`, `monthly_price_cents`, `sort_order`, `is_active`)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$moduleKey, $icon, $nameEn, $nameEl, $descEn, $descEl, $monthlyCents, $sortOrder, $isActive]);
                $id = (int)$db->lastInsertId();
                $msg = "Add-on '{$nameEn}' created.";
            }

            echo json_encode(['status' => 'success', 'id' => $id, 'message' => $msg]);
            break;

        // 10. Delete Add-On
        case 'delete_addon':
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException("Add-on ID required.");
            }
            $db->prepare("DELETE FROM `saas_addons` WHERE `id` = ?")->execute([$id]);
            echo json_encode(['status' => 'success', 'message' => 'Add-on deleted.']);
            break;

        // 10b. Live GPS Tiers CRUD (Create / Update)
        case 'save_gps_tier':
            $id = (int)($input['id'] ?? 0);
            $slug = trim(preg_replace('/[^a-z0-9-]/', '', strtolower((string)($input['slug'] ?? ''))), '-');
            $nameEn = trim((string)($input['name_en'] ?? ''));
            $nameEl = trim((string)($input['name_el'] ?? $nameEn));
            $descEn = trim((string)($input['desc_en'] ?? ''));
            $descEl = trim((string)($input['desc_el'] ?? $descEn));
            $maxRadar = max(1, (int)($input['max_radar_riders'] ?? 10));
            $monthlyCents = max(0, (int)round((float)($input['monthly_eur'] ?? 0) * 100));
            $annualCents = max(0, (int)round((float)($input['annual_eur'] ?? ($monthlyCents / 100 * 10)) * 100));
            $sortOrder = (int)($input['sort_order'] ?? 30);
            $isActive = isset($input['is_active']) ? (!empty($input['is_active']) ? 1 : 0) : 1;

            if ($slug === '' || $nameEn === '') {
                throw new InvalidArgumentException("GPS tier slug and English name are required.");
            }

            if ($id > 0) {
                $stmt = $db->prepare("
                    UPDATE `saas_gps_tiers`
                    SET `slug` = ?, `name_en` = ?, `name_el` = ?, `desc_en` = ?, `desc_el` = ?,
                        `max_radar_riders` = ?, `monthly_price_cents` = ?, `annual_price_cents` = ?,
                        `sort_order` = ?, `is_active` = ?
                    WHERE `id` = ?
                ");
                $stmt->execute([$slug, $nameEn, $nameEl, $descEn, $descEl, $maxRadar, $monthlyCents, $annualCents, $sortOrder, $isActive, $id]);
                $msg = "GPS tier '{$nameEn}' updated.";
            } else {
                $stmt = $db->prepare("
                    INSERT INTO `saas_gps_tiers`
                    (`slug`, `name_en`, `name_el`, `desc_en`, `desc_el`, `max_radar_riders`, `monthly_price_cents`, `annual_price_cents`, `sort_order`, `is_active`)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$slug, $nameEn, $nameEl, $descEn, $descEl, $maxRadar, $monthlyCents, $annualCents, $sortOrder, $isActive]);
                $id = (int)$db->lastInsertId();
                $msg = "GPS tier '{$nameEn}' created.";
            }
            echo json_encode(['status' => 'success', 'id' => $id, 'message' => $msg]);
            break;

        // 10c. Delete Live GPS Tier
        case 'delete_gps_tier':
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException("GPS tier ID required.");
            }
            $db->prepare("DELETE FROM `saas_gps_tiers` WHERE `id` = ?")->execute([$id]);
            echo json_encode(['status' => 'success', 'message' => 'GPS tier deleted.']);
            break;

        // 10d. Save Member Scale Slider Config (500 -> 3000)
        case 'save_member_scale':
            $enabled = !empty($input['enabled']) ? '1' : '0';
            $minM    = max(100, (int)($input['min_members'] ?? 500));
            $maxM    = max($minM, min(10000, (int)($input['max_members'] ?? 3000)));
            $stepM   = max(50, (int)($input['step_members'] ?? 250));
            $stepCents = max(0, (int)round((float)($input['step_monthly_eur'] ?? 10) * 100));
            $baseSlug  = trim(preg_replace('/[^a-z0-9-]/', '', strtolower((string)($input['base_slug'] ?? 'club-500'))), '-') ?: 'club-500';

            $up = $db->prepare("
                INSERT INTO `saas_settings` (`setting_key`, `setting_value`)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
            ");
            foreach ([
                'member_scale_enabled'            => $enabled,
                'member_scale_min'                => (string)$minM,
                'member_scale_max'                => (string)$maxM,
                'member_scale_step'               => (string)$stepM,
                'member_scale_step_monthly_cents' => (string)$stepCents,
                'member_scale_base_slug'          => $baseSlug,
            ] as $k => $v) {
                $up->execute([$k, $v]);
            }
            echo json_encode(['status' => 'success', 'message' => 'Member scale slider settings saved.']);
            break;

        // 11. Create Customer (Tenant) from Backoffice
        case 'create_tenant':
            $slug = trim(preg_replace('/[^a-z0-9-]/', '', strtolower((string)($input['slug'] ?? ''))), '-');
            $clubName = trim((string)($input['club_name'] ?? ''));
            $adminEmail = trim((string)($input['admin_email'] ?? ''));
            $planId = strtolower(trim((string)($input['plan_id'] ?? 'club-150')));
            $maxMembers = max(0, (int)($input['max_members'] ?? 0));
            $radarTier = strtolower(trim((string)($input['radar_tier_slug'] ?? '')));
            $maxRadar = max(0, (int)($input['max_radar_riders'] ?? 0));

            if ($slug === '' || $clubName === '' || $adminEmail === '') {
                throw new InvalidArgumentException("Club name, folder slug, and admin email are required.");
            }

            $res = EasyRideProvisioner::provision([
                'slug'             => $slug,
                'name'             => $clubName,
                'email'            => $adminEmail,
                'plan'             => $planId,
                'max_members'      => $maxMembers,
                'radar_tier'       => $radarTier,
                'max_radar_riders' => $maxRadar,
            ]);
            echo json_encode([
                'status'  => 'success',
                'message' => "Club '{$clubName}' provisioned at " . saas_club_display_url($slug),
                'data'    => $res
            ]);
            break;

        // 12. Update Customer (Tenant) Details & Package
        case 'update_tenant':
            $tenantId = (int)($input['tenant_id'] ?? 0);
            $clubName = trim((string)($input['club_name'] ?? ''));
            $adminEmail = trim((string)($input['admin_email'] ?? ''));
            $planId = strtolower(trim((string)($input['plan_id'] ?? 'club-50')));
            $maxMembers = max(1, (int)($input['max_members'] ?? 50));
            $radarTierSlug = strtolower(trim((string)($input['radar_tier_slug'] ?? '')));
            $maxRadarRiders = max(0, (int)($input['max_radar_riders'] ?? 0));
            $customDomain = trim((string)($input['custom_domain'] ?? ''));
            $status = strtolower(trim((string)($input['status'] ?? 'active')));
            $graceDays = max(1, min(90, (int)($input['grace_period_days'] ?? 14)));

            if ($tenantId <= 0 || $clubName === '' || $adminEmail === '') {
                throw new InvalidArgumentException("Tenant ID, club name, and admin email are required.");
            }
            if (!in_array($status, ['active', 'grace_period', 'suspended', 'archived'], true)) {
                $status = 'active';
            }

            // Sync GPS tier slug & modules cleanly
            if ($radarTierSlug !== '' && $radarTierSlug !== 'off') {
                $gTier = saas_get_gps_tier($radarTierSlug);
                if ($gTier && !isset($input['max_radar_riders_override'])) {
                    $maxRadarRiders = (int)$gTier['max_radar_riders'];
                }
            } elseif ($maxRadarRiders === 0) {
                $radarTierSlug = '';
            }

            $curModsStmt = $db->prepare("SELECT `modules` FROM `saas_tenants` WHERE `id` = ?");
            $curModsStmt->execute([$tenantId]);
            $curMods = json_decode($curModsStmt->fetchColumn() ?: '[]', true) ?: ['core'];
            if ($maxRadarRiders > 0) {
                if (!in_array('live_radar', $curMods, true) && !in_array('radar', $curMods, true)) {
                    $curMods[] = 'live_radar';
                }
            } else {
                $curMods = array_values(array_diff($curMods, ['live_radar', 'radar']));
                $radarTierSlug = '';
            }

            saas_ensure_retention_schema($db);
            $graceStartSql = ($status === 'grace_period') ? 'COALESCE(`grace_start_at`, NOW())' : 'NULL';
            $suspAtSql = ($status === 'suspended') ? 'COALESCE(`suspended_at`, NOW())' : 'NULL';
            $warnAtSql = ($status === 'suspended') ? '`purge_warned_at`' : 'NULL';
            $stmt = $db->prepare("
                UPDATE `saas_tenants`
                SET `club_name` = ?, `admin_email` = ?, `plan_id` = ?, `max_members` = ?,
                    `max_radar_riders` = ?, `radar_tier_slug` = ?, `modules` = ?,
                    `custom_domain` = ?, `status` = ?, `grace_period_days` = ?,
                    `grace_start_at` = {$graceStartSql},
                    `suspended_at` = {$suspAtSql},
                    `purge_warned_at` = {$warnAtSql}
                WHERE `id` = ?
            ");
            $stmt->execute([
                $clubName,
                $adminEmail,
                $planId,
                $maxMembers,
                $maxRadarRiders,
                $radarTierSlug,
                json_encode(array_values(array_unique($curMods))),
                $customDomain !== '' ? $customDomain : null,
                $status,
                $graceDays,
                $tenantId
            ]);

            echo json_encode(['status' => 'success', 'message' => "Customer '{$clubName}' updated successfully."]);
            break;

        // 13. Delete or Full Purge Customer (Tenant) + Optional DB Pool Recycling
        case 'delete_tenant':
            $tenantId = (int)($input['tenant_id'] ?? 0);
            $dropDb = !empty($input['drop_db']);
            if ($tenantId <= 0) {
                throw new InvalidArgumentException("Tenant ID is required.");
            }
            $purgeRes = saas_purge_tenant($db, $tenantId, $dropDb, 'manual_backoffice');
            $dbRes = $purgeRes['db_result'];
            $detail = "DB preserved";
            if ($dropDb) {
                if (!empty($dbRes['pool_recycled'])) {
                    $detail = "DB wiped ({$dbRes['tables_dropped']} tables) & pool slot recycled back to available";
                } elseif (!empty($dbRes['db_dropped'])) {
                    $detail = "Dedicated database dropped";
                } else {
                    $detail = "{$dbRes['tables_dropped']} tables dropped";
                }
                if (!empty($purgeRes['uploads_deleted'])) {
                    $detail .= ", uploads removed";
                }
            }
            echo json_encode([
                'status'  => 'success',
                'data'    => $purgeRes,
                'message' => "Customer '{$purgeRes['club_name']}' removed ({$detail})."
            ]);
            break;

        // 14. Record Manual Payment / Invoice
        case 'record_invoice':
            $tenantId = (int)($input['tenant_id'] ?? 0);
            $amountCents = max(0, (int)round((float)($input['amount_eur'] ?? 0) * 100));
            $gateway = strtolower(trim((string)($input['payment_gateway'] ?? 'manual')));
            $status = strtolower(trim((string)($input['status'] ?? 'paid')));
            $ref = trim((string)($input['gateway_invoice_id'] ?? ('MAN-' . time())));

            if ($tenantId <= 0 || $amountCents <= 0) {
                throw new InvalidArgumentException("Valid customer and positive amount are required.");
            }
            if (!in_array($gateway, ['stripe', 'iris', 'paypal', 'google_pay', 'apple_pay', 'manual'], true)) {
                $gateway = 'manual';
            }
            if (!in_array($status, ['paid', 'open', 'uncollectible', 'refunded'], true)) {
                $status = 'paid';
            }

            $paidAt = ($status === 'paid') ? date('Y-m-d H:i:s') : null;
            $stmt = $db->prepare("
                INSERT INTO `saas_invoices` (`tenant_id`, `amount_cents`, `currency`, `payment_gateway`, `gateway_invoice_id`, `status`, `paid_at`)
                VALUES (?, ?, 'EUR', ?, ?, ?, ?)
            ");
            $stmt->execute([$tenantId, $amountCents, $gateway, $ref, $status, $paidAt]);

            if ($status === 'paid') {
                $db->prepare("UPDATE `saas_tenants` SET `status` = 'active', `grace_start_at` = NULL, `current_period_end` = DATE_ADD(NOW(), INTERVAL 1 MONTH) WHERE `id` = ?")->execute([$tenantId]);
                $tRow = $db->prepare("SELECT id, slug, club_name, admin_email FROM `saas_tenants` WHERE `id` = ? LIMIT 1");
                $tRow->execute([$tenantId]);
                if ($tData = $tRow->fetch()) {
                    saas_send_payment_receipt_email((int)$tData['id'], (string)$tData['admin_email'], (string)$tData['club_name'], (string)$tData['slug'], $amountCents, $gateway, $ref);
                }
            }

            echo json_encode(['status' => 'success', 'id' => (int)$db->lastInsertId(), 'message' => "Payment recorded (€" . number_format($amountCents / 100, 2) . ")."]);
            break;

        // 15. Update Invoice Status
        case 'update_invoice_status':
            $invId = (int)($input['invoice_id'] ?? 0);
            $status = strtolower(trim((string)($input['status'] ?? 'paid')));
            if ($invId <= 0 || !in_array($status, ['paid', 'open', 'uncollectible', 'refunded'], true)) {
                throw new InvalidArgumentException("Valid invoice ID and status required.");
            }
            $paidAtSql = ($status === 'paid') ? 'COALESCE(`paid_at`, NOW())' : '`paid_at`';
            $stmt = $db->prepare("UPDATE `saas_invoices` SET `status` = ?, `paid_at` = {$paidAtSql} WHERE `id` = ?");
            $stmt->execute([$status, $invId]);
            echo json_encode(['status' => 'success', 'message' => "Invoice #{$invId} marked as " . strtoupper($status) . "."]);
            break;

        // 16. Update Platform Domain & Superadmin Credentials
        case 'update_platform_settings':
            $rootDomain = strtolower(trim((string)($input['app_root_domain'] ?? '')));
            $graceDays = max(1, min(90, (int)($input['grace_period_default_days'] ?? 14)));
            $adminEmail = trim((string)($input['admin_email'] ?? ''));
            $newPass = trim((string)($input['admin_new_password'] ?? ''));

            $up = $db->prepare("
                INSERT INTO `saas_settings` (`setting_key`, `setting_value`)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
            ");
            if ($rootDomain !== '') {
                $up->execute(['app_root_domain', $rootDomain]);
            }
            $up->execute(['grace_period_default_days', (string)$graceDays]);
            if (array_key_exists('auto_purge_enabled', $input)) {
                $up->execute(['auto_purge_enabled', !empty($input['auto_purge_enabled']) ? '1' : '0']);
            }
            if (array_key_exists('auto_purge_suspended_days', $input)) {
                $purgeDays = max(7, min(3650, (int)$input['auto_purge_suspended_days']));
                $up->execute(['auto_purge_suspended_days', (string)$purgeDays]);
            }
            if (array_key_exists('auto_purge_warn_days', $input)) {
                $warnDays = max(0, min(60, (int)$input['auto_purge_warn_days']));
                $up->execute(['auto_purge_warn_days', (string)$warnDays]);
            }
            if ($adminEmail !== '') {
                $up->execute(['admin_email', $adminEmail]);
                $_SESSION['saas_admin_email'] = $adminEmail;
            }
            if ($newPass !== '') {
                if (strlen($newPass) < 6) {
                    throw new InvalidArgumentException("New admin password must be at least 6 characters.");
                }
                $up->execute(['admin_password_hash', password_hash($newPass, PASSWORD_BCRYPT)]);
            }

            echo json_encode(['status' => 'success', 'message' => 'Platform & security settings saved.']);
            break;

        // 17. Update Stripe & Bank Deposit (IBAN) Settings
        case 'update_stripe_bank_settings':
            $pairs = [
                'stripe_enabled'         => !empty($input['stripe_enabled']) ? '1' : '0',
                'stripe_mode'            => (($input['stripe_mode'] ?? 'test') === 'live') ? 'live' : 'test',
                'stripe_publishable_key' => trim((string)($input['stripe_publishable_key'] ?? '')),
                'stripe_secret_key'      => trim((string)($input['stripe_secret_key'] ?? '')),
                'stripe_webhook_secret'  => trim((string)($input['stripe_webhook_secret'] ?? '')),
                'bank_deposit_enabled'   => !empty($input['bank_deposit_enabled']) ? '1' : '0',
                'bank_account_holder'    => trim((string)($input['bank_account_holder'] ?? 'EasyRide Clubs SaaS')),
                'bank_name'              => trim((string)($input['bank_name'] ?? '')),
                'bank_iban'              => strtoupper(preg_replace('/\s+/', '', (string)($input['bank_iban'] ?? ''))),
                'bank_bic'               => strtoupper(trim((string)($input['bank_bic'] ?? ''))),
                'iris_enabled'           => !empty($input['iris_enabled']) ? '1' : '0',
                'iris_merchant_id'       => trim((string)($input['iris_merchant_id'] ?? '')),
                'iris_recipient_name'    => trim((string)($input['iris_recipient_name'] ?? 'EasyRide Clubs SaaS')),
            ];
            $up = $db->prepare("
                INSERT INTO `saas_settings` (`setting_key`, `setting_value`)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
            ");
            foreach ($pairs as $k => $v) {
                $up->execute([$k, $v]);
            }
            echo json_encode(['status' => 'success', 'message' => 'Stripe & Bank Deposit settings saved successfully.']);
            break;

        // 18. Approve Pending Bank Deposit & Provision Club
        case 'approve_pending_order':
            $orderId = (int)($input['order_id'] ?? 0);
            if ($orderId <= 0) {
                throw new InvalidArgumentException("Pending order ID is required.");
            }
            $oStmt = $db->prepare("SELECT * FROM `saas_pending_orders` WHERE `id` = ? LIMIT 1");
            $oStmt->execute([$orderId]);
            $order = $oStmt->fetch();
            if (!$order) {
                throw new RuntimeException("Pending order not found.");
            }
            if ($order['status'] !== 'pending') {
                throw new RuntimeException("Order is already {$order['status']}.");
            }

            $meta = [
                'slug'                 => $order['slug'],
                'club_name'            => $order['club_name'],
                'admin_email'          => $order['admin_email'],
                'plan_id'              => $order['plan_id'],
                'max_members_override' => (int)($order['max_members_override'] ?? 0),
                'max_radar_riders'     => (int)($order['max_radar_riders'] ?? 0),
                'radar_tier_slug'      => (string)($order['radar_tier_slug'] ?? ''),
                'modules'              => json_decode((string)$order['modules'], true) ?: ['core'],
                'cycle'                => $order['cycle'],
                'coupon_code'          => (string)($order['coupon_code'] ?? ''),
                'discount_cents'       => (int)($order['discount_cents'] ?? 0),
                'referred_by_slug'     => (string)($order['referred_by_slug'] ?? ''),
            ];

            $res = saas_complete_provision_and_login(
                $meta,
                (string)$order['gateway'],
                (int)$order['amount_cents'],
                (string)$order['order_ref'],
                [],
                (string)$order['currency']
            );

            echo json_encode([
                'status'  => 'success',
                'message' => "Deposit {$order['order_ref']} confirmed & '{$order['club_name']}' provisioned!",
                'data'    => $res
            ]);
            break;

        // 19. Cancel Pending Bank Deposit Order
        case 'cancel_pending_order':
            $orderId = (int)($input['order_id'] ?? 0);
            if ($orderId <= 0) {
                throw new InvalidArgumentException("Pending order ID is required.");
            }
            $db->prepare("UPDATE `saas_pending_orders` SET `status` = 'cancelled' WHERE `id` = ? AND `status` = 'pending'")->execute([$orderId]);
            echo json_encode(['status' => 'success', 'message' => 'Pending order cancelled.']);
            break;

        // 20. Save SMTP Transactional Email Settings
        case 'update_smtp_settings':
            $pairs = [
                'smtp_enabled'    => !empty($input['smtp_enabled']) ? '1' : '0',
                'smtp_host'       => trim((string)($input['smtp_host'] ?? '')),
                'smtp_port'       => (string)max(1, min(65535, (int)($input['smtp_port'] ?? 587))),
                'smtp_encryption' => in_array(strtolower((string)($input['smtp_encryption'] ?? 'tls')), ['tls', 'ssl', 'none'], true)
                    ? strtolower((string)$input['smtp_encryption'])
                    : 'tls',
                'smtp_user'       => trim((string)($input['smtp_user'] ?? '')),
                'smtp_pass'       => (string)($input['smtp_pass'] ?? ''),
                'smtp_from_email' => trim((string)($input['smtp_from_email'] ?? '')),
                'smtp_from_name'  => trim((string)($input['smtp_from_name'] ?? 'EasyRide Clubs')),
            ];
            $up = $db->prepare("
                INSERT INTO `saas_settings` (`setting_key`, `setting_value`)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
            ");
            foreach ($pairs as $k => $v) {
                $up->execute([$k, $v]);
            }
            echo json_encode(['status' => 'success', 'message' => 'SMTP transactional email settings saved.']);
            break;

        // 21. Send Test Transactional Email
        case 'send_test_email':
            $toEmail = trim((string)($input['recipient'] ?? ($_SESSION['saas_admin_email'] ?? '')));
            if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Please enter a valid recipient email address for the test.');
            }
            $html = saas_wrap_email_layout(
                'SMTP Connectivity Verified',
                'TEST EMAIL',
                '<p>This is a live test email from your <strong>EasyRide Clubs SaaS</strong> Backoffice.</p><p>Sent at: <code>' . date('Y-m-d H:i:s') . '</code></p>'
            );
            $mailRes = saas_send_email($toEmail, 'EasyRide Clubs — SMTP Test Message', $html, 'test', null);
            $msg = ($mailRes['status'] === 'sent')
                ? "Test email dispatched via SMTP to {$toEmail}."
                : (($mailRes['status'] === 'logged')
                    ? "SMTP is disabled — message safely recorded in Email Delivery Log for {$toEmail}."
                    : "SMTP delivery failed: " . ($mailRes['error'] ?? 'Unknown error'));
            echo json_encode([
                'status' => $mailRes['status'] === 'failed' ? 'error' : 'success',
                'delivery_status' => $mailRes['status'],
                'message' => $msg,
            ]);
            break;

        // 22. Add Pre-Created Tenant DB Slot to Hostinger DB Pool
        case 'add_db_pool_slot':
            saas_ensure_db_pool_table($db);
            $poolDbName = trim((string)($input['db_name'] ?? ''));
            $poolDbUser = trim((string)($input['db_user'] ?? ''));
            $poolDbPass = (string)($input['db_pass'] ?? '');

            if (!preg_match('/^[a-zA-Z0-9_$-]{1,64}$/', $poolDbName) || $poolDbUser === '') {
                throw new InvalidArgumentException('Valid database name and username are required.');
            }

            // Verify live MySQL connectivity before adding the pool slot
            try {
                new PDO(
                    "mysql:host=" . SAAS_DB_HOST . ";port=" . SAAS_DB_PORT . ";dbname={$poolDbName};charset=utf8mb4",
                    $poolDbUser,
                    $poolDbPass,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );
            } catch (PDOException $e) {
                throw new RuntimeException("Could not connect to database '{$poolDbName}' with user '{$poolDbUser}': " . $e->getMessage());
            }

            $chk = $db->prepare("SELECT id FROM `saas_db_pool` WHERE `db_name` = ? LIMIT 1");
            $chk->execute([$poolDbName]);
            if ($chk->fetch()) {
                throw new InvalidArgumentException("Database '{$poolDbName}' is already registered in the DB pool.");
            }

            $ins = $db->prepare("INSERT INTO `saas_db_pool` (`db_name`, `db_user`, `db_pass`, `status`) VALUES (?, ?, ?, 'available')");
            $ins->execute([$poolDbName, $poolDbUser, $poolDbPass]);

            echo json_encode([
                'status'  => 'success',
                'id'      => (int)$db->lastInsertId(),
                'message' => "Verified connection and added '{$poolDbName}' to the DB pool.",
            ]);
            break;

        // 23. Remove Unused Available Slot from Hostinger DB Pool
        case 'delete_db_pool_slot':
            saas_ensure_db_pool_table($db);
            $slotId = (int)($input['id'] ?? 0);
            if ($slotId <= 0) {
                throw new InvalidArgumentException('Valid pool slot ID is required.');
            }
            $del = $db->prepare("DELETE FROM `saas_db_pool` WHERE `id` = ? AND `status` = 'available'");
            $del->execute([$slotId]);
            if ($del->rowCount() === 0) {
                throw new RuntimeException('Slot not found or already assigned to a live club.');
            }
            echo json_encode(['status' => 'success', 'message' => 'Pool slot removed.']);
            break;

        // 24. Save Live Demo Sandbox Settings (/demo)
        case 'update_demo_settings':
            $demoAdminEmail = trim((string)($input['demo_admin_email'] ?? ''));
            $demoAdminPass  = trim((string)($input['demo_admin_password'] ?? ''));
            $demoUserEmail  = trim((string)($input['demo_user_email'] ?? ''));
            $demoUserPass   = trim((string)($input['demo_user_password'] ?? ''));
            $resetHours     = max(1, min(168, (int)($input['demo_reset_hours'] ?? 24)));
            $enabled        = !empty($input['demo_enabled']) ? '1' : '0';

            if (!filter_var($demoAdminEmail, FILTER_VALIDATE_EMAIL) || !filter_var($demoUserEmail, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Valid Admin and Rider demo emails are required.');
            }
            if (strlen($demoAdminPass) < 6 || strlen($demoUserPass) < 6) {
                throw new InvalidArgumentException('Demo passwords must be at least 6 characters.');
            }

            $up = $db->prepare("
                INSERT INTO `saas_settings` (`setting_key`, `setting_value`)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
            ");
            foreach ([
                'demo_enabled'        => $enabled,
                'demo_reset_hours'    => (string)$resetHours,
                'demo_admin_email'    => $demoAdminEmail,
                'demo_admin_password' => $demoAdminPass,
                'demo_user_email'     => $demoUserEmail,
                'demo_user_password'  => $demoUserPass,
            ] as $k => $v) {
                $up->execute([$k, $v]);
            }

            // Immediately sync active demo_* users passwords so new credentials work right away
            $resetRes = saas_demo_reset($db);
            echo json_encode([
                'status'  => 'success',
                'message' => "Demo settings saved & sandbox reset ({$resetRes['tables_created']} demo_ tables refreshed).",
                'data'    => $resetRes,
            ]);
            break;

        // 25. Manually Trigger Immediate Demo DB Reset
        case 'reset_demo_now':
            $resetRes = saas_demo_reset($db);
            echo json_encode([
                'status'  => 'success',
                'message' => "Live Demo sandbox wiped & re-seeded ({$resetRes['tables_created']} demo_ tables). Next auto-reset scheduled in 24h.",
                'data'    => $resetRes,
            ]);
            break;

        // 26. Promo Coupons CRUD
        case 'save_coupon':
            saas_ensure_coupon_tables($db);
            $id            = (int)($input['id'] ?? 0);
            $code          = saas_normalize_coupon_code((string)($input['code'] ?? ''));
            $description   = trim((string)($input['description'] ?? ''));
            $discountType  = strtolower(trim((string)($input['discount_type'] ?? 'percent')));
            $discountPct   = max(0, min(100, (int)($input['discount_percent'] ?? 0)));
            $discountCents = max(0, (int)round((float)($input['discount_eur'] ?? 0) * 100));
            $freeModule    = strtolower(trim((string)($input['free_module'] ?? '')));
            $plansRaw      = $input['applies_to_plans'] ?? [];
            if (is_string($plansRaw)) {
                $plansRaw = array_filter(array_map('trim', explode(',', $plansRaw)));
            }
            $plansArr      = array_values(array_unique(array_filter(array_map(
                static fn($s) => preg_replace('/[^a-z0-9-]/', '', strtolower((string)$s)),
                is_array($plansRaw) ? $plansRaw : []
            ))));
            $appliesPlans  = implode(',', $plansArr);
            $cycleScope    = strtolower(trim((string)($input['applies_to_cycle'] ?? 'all')));
            $minCents      = max(0, (int)round((float)($input['min_amount_eur'] ?? 0) * 100));
            $maxUses       = max(0, (int)($input['max_uses'] ?? 0));
            $startsRaw     = trim((string)($input['starts_at'] ?? ''));
            $startsAt      = $startsRaw !== '' ? date('Y-m-d 00:00:00', strtotime($startsRaw)) : null;
            $expiresRaw    = trim((string)($input['expires_at'] ?? ''));
            $expiresAt     = $expiresRaw !== '' ? date('Y-m-d 23:59:59', strtotime($expiresRaw)) : null;
            $isActive      = isset($input['is_active']) ? (!empty($input['is_active']) ? 1 : 0) : 1;

            if ($code === '') {
                throw new InvalidArgumentException('Coupon code is required (A-Z, 0-9, -, _).');
            }
            if (!in_array($discountType, ['percent', 'fixed', 'free_module'], true)) {
                throw new InvalidArgumentException('Invalid coupon discount type.');
            }
            if (!in_array($cycleScope, ['all', 'monthly', 'annual'], true)) {
                $cycleScope = 'all';
            }
            if ($discountType === 'percent' && ($discountPct < 1 || $discountPct > 100)) {
                throw new InvalidArgumentException('Percentage discount must be between 1% and 100%.');
            }
            if ($discountType === 'fixed' && $discountCents <= 0) {
                throw new InvalidArgumentException('Fixed coupon amount must be greater than €0.');
            }
            if ($discountType === 'free_module' && $freeModule === '') {
                throw new InvalidArgumentException('Please select which module or GPS tier is free.');
            }

            if ($id > 0) {
                $stmt = $db->prepare("
                    UPDATE `saas_coupons`
                    SET `code` = ?, `description` = ?, `discount_type` = ?, `discount_percent` = ?, `discount_cents` = ?,
                        `free_module` = ?, `applies_to_plans` = ?, `applies_to_cycle` = ?, `min_amount_cents` = ?, `max_uses` = ?, `starts_at` = ?, `expires_at` = ?, `is_active` = ?
                    WHERE `id` = ?
                ");
                $stmt->execute([$code, $description, $discountType, $discountPct, $discountCents, $freeModule, $appliesPlans, $cycleScope, $minCents, $maxUses, $startsAt, $expiresAt, $isActive, $id]);
                $msg = "Coupon '{$code}' updated.";
            } else {
                $stmt = $db->prepare("
                    INSERT INTO `saas_coupons`
                    (`code`, `description`, `discount_type`, `discount_percent`, `discount_cents`, `free_module`, `applies_to_plans`, `applies_to_cycle`, `min_amount_cents`, `max_uses`, `starts_at`, `expires_at`, `is_active`)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$code, $description, $discountType, $discountPct, $discountCents, $freeModule, $appliesPlans, $cycleScope, $minCents, $maxUses, $startsAt, $expiresAt, $isActive]);
                $id = (int)$db->lastInsertId();
                $msg = "Coupon '{$code}' created.";
            }
            echo json_encode(['status' => 'success', 'id' => $id, 'message' => $msg]);
            break;

        case 'toggle_coupon':
            saas_ensure_coupon_tables($db);
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('Coupon ID required.');
            }
            $db->prepare("UPDATE `saas_coupons` SET `is_active` = 1 - `is_active` WHERE `id` = ?")->execute([$id]);
            echo json_encode(['status' => 'success', 'message' => 'Coupon status updated.']);
            break;

        case 'delete_coupon':
            saas_ensure_coupon_tables($db);
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('Coupon ID required.');
            }
            $db->prepare("DELETE FROM `saas_coupons` WHERE `id` = ?")->execute([$id]);
            echo json_encode(['status' => 'success', 'message' => 'Coupon deleted.']);
            break;

        // 27. Seasonal / Flash Sale Campaigns CRUD
        case 'save_campaign':
            saas_ensure_marketing_tables($db);
            $id           = (int)($input['id'] ?? 0);
            $slug         = trim(preg_replace('/[^a-z0-9-]/', '-', strtolower((string)($input['slug'] ?? ''))), '-');
            $titleEn      = trim((string)($input['title_en'] ?? ''));
            $titleEl      = trim((string)($input['title_el'] ?? $titleEn));
            $bannerEn     = trim((string)($input['banner_text_en'] ?? ''));
            $bannerEl     = trim((string)($input['banner_text_el'] ?? $bannerEn));
            $badgeEn      = trim((string)($input['badge_text_en'] ?? ''));
            $badgeEl      = trim((string)($input['badge_text_el'] ?? $badgeEn));
            $couponCode   = saas_normalize_coupon_code((string)($input['coupon_code'] ?? ''));
            $autoApply    = !empty($input['auto_apply']) ? 1 : 0;
            $showCount    = !empty($input['show_countdown']) ? 1 : 0;
            $startsRaw    = trim((string)($input['starts_at'] ?? ''));
            $startsAt     = $startsRaw !== '' ? date('Y-m-d 00:00:00', strtotime($startsRaw)) : null;
            $endsRaw      = trim((string)($input['ends_at'] ?? ''));
            $endsAt       = $endsRaw !== '' ? date('Y-m-d 23:59:59', strtotime($endsRaw)) : null;
            $isActive     = isset($input['is_active']) ? (!empty($input['is_active']) ? 1 : 0) : 1;

            if ($titleEn === '') {
                throw new InvalidArgumentException('Campaign English title is required.');
            }
            if ($slug === '') {
                $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($titleEn)), '-') ?: ('campaign-' . time());
            }

            if ($id > 0) {
                $stmt = $db->prepare("
                    UPDATE `saas_campaigns`
                    SET `slug` = ?, `title_en` = ?, `title_el` = ?, `banner_text_en` = ?, `banner_text_el` = ?,
                        `badge_text_en` = ?, `badge_text_el` = ?, `coupon_code` = ?, `auto_apply` = ?,
                        `show_countdown` = ?, `starts_at` = ?, `ends_at` = ?, `is_active` = ?
                    WHERE `id` = ?
                ");
                $stmt->execute([$slug, $titleEn, $titleEl, $bannerEn, $bannerEl, $badgeEn, $badgeEl, $couponCode, $autoApply, $showCount, $startsAt, $endsAt, $isActive, $id]);
                $msg = "Campaign '{$titleEn}' updated.";
            } else {
                $stmt = $db->prepare("
                    INSERT INTO `saas_campaigns`
                    (`slug`, `title_en`, `title_el`, `banner_text_en`, `banner_text_el`, `badge_text_en`, `badge_text_el`, `coupon_code`, `auto_apply`, `show_countdown`, `starts_at`, `ends_at`, `is_active`)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$slug, $titleEn, $titleEl, $bannerEn, $bannerEl, $badgeEn, $badgeEl, $couponCode, $autoApply, $showCount, $startsAt, $endsAt, $isActive]);
                $id = (int)$db->lastInsertId();
                $msg = "Campaign '{$titleEn}' created.";
            }
            echo json_encode(['status' => 'success', 'id' => $id, 'message' => $msg]);
            break;

        case 'toggle_campaign':
            saas_ensure_marketing_tables($db);
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('Campaign ID required.');
            }
            $db->prepare("UPDATE `saas_campaigns` SET `is_active` = 1 - `is_active` WHERE `id` = ?")->execute([$id]);
            echo json_encode(['status' => 'success', 'message' => 'Campaign status updated.']);
            break;

        case 'delete_campaign':
            saas_ensure_marketing_tables($db);
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('Campaign ID required.');
            }
            $db->prepare("DELETE FROM `saas_campaigns` WHERE `id` = ?")->execute([$id]);
            echo json_encode(['status' => 'success', 'message' => 'Campaign deleted.']);
            break;

        // 28. Save Referral & Abandoned Recovery Settings
        case 'save_marketing_settings':
            saas_ensure_marketing_tables($db);
            $refEnabled  = !empty($input['referral_enabled']) ? '1' : '0';
            $refPct      = max(1, min(100, (int)($input['referral_discount_percent'] ?? 20)));
            $refDays     = max(1, min(365, (int)($input['referral_reward_days'] ?? 30)));
            $recEnabled  = !empty($input['abandoned_recovery_enabled']) ? '1' : '0';
            $recHours    = max(1, min(168, (int)($input['abandoned_recovery_hours'] ?? 24)));
            $recCoupon   = saas_normalize_coupon_code((string)($input['abandoned_recovery_coupon'] ?? ''));

            $up = $db->prepare("
                INSERT INTO `saas_settings` (`setting_key`, `setting_value`)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
            ");
            foreach ([
                'referral_enabled'           => $refEnabled,
                'referral_discount_percent'  => (string)$refPct,
                'referral_reward_days'       => (string)$refDays,
                'abandoned_recovery_enabled' => $recEnabled,
                'abandoned_recovery_hours'   => (string)$recHours,
                'abandoned_recovery_coupon'  => $recCoupon,
            ] as $k => $v) {
                $up->execute([$k, $v]);
            }
            echo json_encode(['status' => 'success', 'message' => 'Referral & recovery automation settings saved.']);
            break;

        // 29. Delete Promotional Lead
        case 'delete_lead':
            saas_ensure_marketing_tables($db);
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('Lead ID required.');
            }
            $db->prepare("DELETE FROM `saas_leads` WHERE `id` = ?")->execute([$id]);
            echo json_encode(['status' => 'success', 'message' => 'Lead removed.']);
            break;

        // 30. Send Promotional Email Broadcast
        case 'send_broadcast':
            saas_ensure_marketing_tables($db);
            $audience  = strtolower(trim((string)($input['audience'] ?? 'all_leads')));
            $subjectEn = trim((string)($input['subject_en'] ?? ''));
            $subjectEl = trim((string)($input['subject_el'] ?? $subjectEn));
            $bodyEn    = trim((string)($input['body_en'] ?? ''));
            $bodyEl    = trim((string)($input['body_el'] ?? $bodyEn));
            $promoCode = saas_normalize_coupon_code((string)($input['promo_code'] ?? ''));

            if ($subjectEn === '' || $bodyEn === '') {
                throw new InvalidArgumentException('English email subject and message body are required.');
            }

            $recipients = []; // email => ['email' => ..., 'lang' => ..., 'tenant_id' => ..., 'unsub_token' => ...]
            if (in_array($audience, ['all_leads', 'all_contacts'], true)) {
                $rows = $db->query("SELECT `email`, `lang`, `unsubscribe_token` FROM `saas_leads` WHERE `status` = 'subscribed'")->fetchAll() ?: [];
                foreach ($rows as $r) {
                    $em = strtolower(trim((string)$r['email']));
                    if (filter_var($em, FILTER_VALIDATE_EMAIL)) {
                        $recipients[$em] = ['email' => $em, 'lang' => $r['lang'] ?: 'en', 'tenant_id' => null, 'unsub_token' => (string)$r['unsubscribe_token']];
                    }
                }
            }
            if (in_array($audience, ['active_tenants', 'all_contacts'], true)) {
                $rows = $db->query("SELECT `id`, `admin_email` FROM `saas_tenants` WHERE `status` = 'active'")->fetchAll() ?: [];
                foreach ($rows as $r) {
                    $em = strtolower(trim((string)$r['admin_email']));
                    if (filter_var($em, FILTER_VALIDATE_EMAIL) && !isset($recipients[$em])) {
                        $recipients[$em] = ['email' => $em, 'lang' => 'en', 'tenant_id' => (int)$r['id'], 'unsub_token' => ''];
                    }
                }
            }
            if (in_array($audience, ['winback_tenants', 'all_contacts'], true)) {
                $rows = $db->query("SELECT `id`, `admin_email` FROM `saas_tenants` WHERE `status` IN ('grace_period', 'suspended')")->fetchAll() ?: [];
                foreach ($rows as $r) {
                    $em = strtolower(trim((string)$r['admin_email']));
                    if (filter_var($em, FILTER_VALIDATE_EMAIL) && !isset($recipients[$em])) {
                        $recipients[$em] = ['email' => $em, 'lang' => 'en', 'tenant_id' => (int)$r['id'], 'unsub_token' => ''];
                    }
                }
            }

            $sentCount = 0;
            $failCount = 0;
            $portalUrl = 'https://' . SAAS_ROOT_DOMAIN . '/pricing.php';

            foreach ($recipients as $rc) {
                $useEl = ($rc['lang'] === 'el' && $subjectEl !== '' && $bodyEl !== '');
                $subj  = $useEl ? $subjectEl : $subjectEn;
                $body  = $useEl ? $bodyEl : $bodyEn;
                $promoHtml = $promoCode !== ''
                    ? "<p style=\"background:rgba(242,177,52,0.14);border:1px dashed rgba(242,177,52,0.5);padding:12px 14px;border-radius:10px;\">"
                        . ($useEl ? 'Κωδικός Προσφοράς: ' : 'Promo Code: ')
                        . "<strong style=\"color:#f2b134;font-family:monospace;font-size:15px;\">{$promoCode}</strong></p>"
                    : '';
                $unsubHtml = $rc['unsub_token'] !== ''
                    ? "<p style=\"font-size:11px;color:#64748b;margin-top:18px;\"><a href=\"https://" . htmlspecialchars(SAAS_ROOT_DOMAIN) . "/saas/marketing_api.php?action=unsubscribe&token=" . urlencode($rc['unsub_token']) . "\" style=\"color:#94a3b8;\">Unsubscribe from promotional emails</a></p>"
                    : '';

                $html = saas_wrap_email_layout(
                    $subj,
                    'EASYRIDE PROMO',
                    "<div>" . nl2br(htmlspecialchars($body)) . "</div>{$promoHtml}"
                    . "<p style=\"margin-top:16px;\"><a href=\"" . htmlspecialchars($portalUrl) . "\" style=\"display:inline-block;background:#e8792c;color:#fff;padding:11px 20px;border-radius:8px;text-decoration:none;font-weight:700;\">"
                    . ($useEl ? 'Εκμεταλλευτείτε την Προσφορά →' : 'View Offer & Launch Club →') . "</a></p>{$unsubHtml}"
                );

                $mailRes = saas_send_email($rc['email'], $subj, $html, 'promo_broadcast', $rc['tenant_id']);
                if (in_array($mailRes['status'] ?? '', ['sent', 'logged'], true)) {
                    $sentCount++;
                } else {
                    $failCount++;
                }
            }

            $db->prepare("
                INSERT INTO `saas_broadcasts` (`audience`, `subject_en`, `subject_el`, `sent_count`, `failed_count`, `created_by`)
                VALUES (?, ?, ?, ?, ?, ?)
            ")->execute([$audience, $subjectEn, $subjectEl, $sentCount, $failCount, (string)($_SESSION['saas_admin_email'] ?? 'superadmin')]);

            echo json_encode([
                'status'  => 'success',
                'sent'    => $sentCount,
                'failed'  => $failCount,
                'total'   => count($recipients),
                'message' => "Broadcast processed for " . count($recipients) . " recipient(s): {$sentCount} dispatched/logged, {$failCount} failed.",
            ]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => "Unknown action: {$action}"]);
            break;
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
