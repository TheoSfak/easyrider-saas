<?php
/**
 * EasyRide Clubs SaaS — Unified Payment Gateways, Signature Verification & Provisioning Settlement
 *
 * Supports: PayPal (REST v2), Stripe (Checkout + HMAC Webhook), Bank Deposit (IBAN Pending Queue),
 * Google Pay, and Apple Pay.
 *
 * Pure PHP & Native MySQL — Zero External Frameworks.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/coupons.php';
require_once __DIR__ . '/marketing.php';
require_once __DIR__ . '/provision_tenant.php';
require_once __DIR__ . '/mailer.php';

/**
 * Ensures payment-related tables (`saas_pending_orders`) and flexible invoice gateway column exist.
 */
function saas_ensure_payment_tables(?PDO $db = null): void {
    static $ensured = false;
    if ($ensured) {
        return;
    }

    $db = $db ?? get_saas_master_db();
    saas_ensure_catalog_tables($db);
    saas_ensure_coupon_tables($db);

    $db->exec("
        CREATE TABLE IF NOT EXISTS `saas_pending_orders` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `order_ref` VARCHAR(64) NOT NULL UNIQUE,
            `slug` VARCHAR(64) NOT NULL,
            `club_name` VARCHAR(128) NOT NULL,
            `admin_email` VARCHAR(128) NOT NULL,
            `plan_id` VARCHAR(64) NOT NULL DEFAULT 'club-150',
            `max_members_override` INT UNSIGNED NOT NULL DEFAULT 0,
            `max_radar_riders` INT UNSIGNED NOT NULL DEFAULT 0,
            `radar_tier_slug` VARCHAR(64) NOT NULL DEFAULT '',
            `modules` JSON NOT NULL,
            `cycle` VARCHAR(16) NOT NULL DEFAULT 'monthly',
            `amount_cents` INT UNSIGNED NOT NULL DEFAULT 0,
            `coupon_code` VARCHAR(64) NOT NULL DEFAULT '',
            `discount_cents` INT UNSIGNED NOT NULL DEFAULT 0,
            `referred_by_slug` VARCHAR(64) NOT NULL DEFAULT '',
            `currency` VARCHAR(3) NOT NULL DEFAULT 'EUR',
            `gateway` VARCHAR(32) NOT NULL DEFAULT 'bank_deposit',
            `gateway_session_id` VARCHAR(128) NULL,
            `deposit_note` VARCHAR(255) NULL,
            `status` ENUM('pending', 'approved', 'cancelled', 'expired') NOT NULL DEFAULT 'pending',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `approved_at` DATETIME NULL,
            `recovery_sent_at` DATETIME NULL,
            INDEX `idx_slug` (`slug`),
            INDEX `idx_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Allow any gateway string (including 'bank_deposit') in saas_invoices & ensure order tier columns
    try {
        $colStmt = $db->query("SHOW COLUMNS FROM `saas_invoices` LIKE 'payment_gateway'");
        $col = $colStmt->fetch();
        if ($col && stripos((string)($col['Type'] ?? ''), 'enum') !== false) {
            $db->exec("ALTER TABLE `saas_invoices` MODIFY `payment_gateway` VARCHAR(32) NOT NULL DEFAULT 'stripe'");
        }
        if (!$db->query("SHOW COLUMNS FROM `saas_pending_orders` LIKE 'max_members_override'")->fetch()) {
            $db->exec("ALTER TABLE `saas_pending_orders` ADD COLUMN `max_members_override` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `plan_id`");
        }
        if (!$db->query("SHOW COLUMNS FROM `saas_pending_orders` LIKE 'max_radar_riders'")->fetch()) {
            $db->exec("ALTER TABLE `saas_pending_orders` ADD COLUMN `max_radar_riders` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `max_members_override`");
        }
        if (!$db->query("SHOW COLUMNS FROM `saas_pending_orders` LIKE 'radar_tier_slug'")->fetch()) {
            $db->exec("ALTER TABLE `saas_pending_orders` ADD COLUMN `radar_tier_slug` VARCHAR(64) NOT NULL DEFAULT '' AFTER `max_radar_riders`");
        }
        if (!$db->query("SHOW COLUMNS FROM `saas_pending_orders` LIKE 'coupon_code'")->fetch()) {
            $db->exec("ALTER TABLE `saas_pending_orders` ADD COLUMN `coupon_code` VARCHAR(64) NOT NULL DEFAULT '' AFTER `amount_cents`");
        }
        if (!$db->query("SHOW COLUMNS FROM `saas_pending_orders` LIKE 'discount_cents'")->fetch()) {
            $db->exec("ALTER TABLE `saas_pending_orders` ADD COLUMN `discount_cents` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `coupon_code`");
        }
        if (!$db->query("SHOW COLUMNS FROM `saas_pending_orders` LIKE 'referred_by_slug'")->fetch()) {
            $db->exec("ALTER TABLE `saas_pending_orders` ADD COLUMN `referred_by_slug` VARCHAR(64) NOT NULL DEFAULT '' AFTER `discount_cents`");
        }
        if (!$db->query("SHOW COLUMNS FROM `saas_pending_orders` LIKE 'recovery_sent_at'")->fetch()) {
            $db->exec("ALTER TABLE `saas_pending_orders` ADD COLUMN `recovery_sent_at` DATETIME NULL AFTER `approved_at`");
        }
    } catch (Throwable $e) {
        // Ignore if table doesn't exist yet
    }

    $ensured = true;
}

/**
 * Saves or updates a single pending order (for Bank Deposit, Stripe Checkout, or PayPal Order).
 */
function saas_save_pending_order(array $order): string {
    $db = get_saas_master_db();
    saas_ensure_payment_tables($db);

    $ref = $order['order_ref'] ?? ('EZR-' . strtoupper(preg_replace('/[^a-z0-9]/i', '', $order['slug'])) . '-' . strtoupper(bin2hex(random_bytes(3))));
    $modules = $order['modules'] ?? ['core'];
    if (is_string($modules)) {
        $modules = array_values(array_filter(array_map('trim', explode(',', $modules))));
    }

    $stmt = $db->prepare("
        INSERT INTO `saas_pending_orders`
        (`order_ref`, `slug`, `club_name`, `admin_email`, `plan_id`, `max_members_override`, `max_radar_riders`, `radar_tier_slug`, `modules`, `cycle`, `amount_cents`, `coupon_code`, `discount_cents`, `referred_by_slug`, `currency`, `gateway`, `gateway_session_id`, `status`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
        ON DUPLICATE KEY UPDATE
            `club_name` = VALUES(`club_name`),
            `admin_email` = VALUES(`admin_email`),
            `plan_id` = VALUES(`plan_id`),
            `max_members_override` = VALUES(`max_members_override`),
            `max_radar_riders` = VALUES(`max_radar_riders`),
            `radar_tier_slug` = VALUES(`radar_tier_slug`),
            `modules` = VALUES(`modules`),
            `cycle` = VALUES(`cycle`),
            `amount_cents` = VALUES(`amount_cents`),
            `coupon_code` = VALUES(`coupon_code`),
            `discount_cents` = VALUES(`discount_cents`),
            `referred_by_slug` = VALUES(`referred_by_slug`),
            `gateway` = VALUES(`gateway`),
            `gateway_session_id` = VALUES(`gateway_session_id`),
            `status` = 'pending'
    ");
    $stmt->execute([
        $ref,
        $order['slug'],
        $order['club_name'],
        $order['admin_email'],
        $order['plan_id'],
        (int)($order['max_members_override'] ?? 0),
        (int)($order['max_radar_riders'] ?? 0),
        (string)($order['radar_tier_slug'] ?? ''),
        json_encode($modules),
        $order['cycle'] ?? 'monthly',
        (int)$order['amount_cents'],
        saas_normalize_coupon_code((string)($order['coupon_code'] ?? '')),
        max(0, (int)($order['discount_cents'] ?? 0)),
        trim((string)($order['referred_by_slug'] ?? '')),
        $order['currency'] ?? 'EUR',
        $order['gateway'] ?? 'bank_deposit',
        $order['gateway_session_id'] ?? null,
    ]);

    return $ref;
}

/**
 * Executes an HTTP JSON/form request via cURL.
 */
function saas_http_request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 15): array {
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP cURL extension is required for live payment gateway calls.');
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }

    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($resp === false) {
        throw new RuntimeException("Gateway HTTP error: {$err}");
    }

    return [
        'code' => $code,
        'raw'  => $resp,
        'json' => json_decode($resp, true),
    ];
}

/**
 * Checks whether Stripe live/test API credentials are configured (not mock placeholder).
 */
function saas_stripe_has_live_key(): bool {
    $enabled = get_saas_setting('stripe_enabled', '1') === '1';
    if (!$enabled) {
        return false;
    }
    $key = trim((string)get_saas_setting('stripe_secret_key', ''));
    if ($key === '' || str_contains($key, '...') || str_contains($key, 'mock')) {
        return false;
    }
    return str_starts_with($key, 'sk_test_') || str_starts_with($key, 'sk_live_');
}

/**
 * Calls Stripe REST API using configured secret key.
 */
function saas_stripe_api(string $method, string $path, array $formParams = []): array {
    $secret = trim((string)get_saas_setting('stripe_secret_key', ''));
    if ($secret === '') {
        throw new RuntimeException('Stripe Secret Key is not configured.');
    }

    $url = 'https://api.stripe.com/v1/' . ltrim($path, '/');
    $body = !empty($formParams) ? http_build_query($formParams) : null;
    if (strtoupper($method) === 'GET' && $body !== null) {
        $url .= '?' . $body;
        $body = null;
    }

    return saas_http_request($method, $url, [
        'Authorization: Bearer ' . $secret,
        'Content-Type: application/x-www-form-urlencoded',
    ], $body);
}

/**
 * Verifies Stripe-Signature HMAC-SHA256 webhook header when a real webhook secret is configured.
 */
function saas_verify_stripe_signature(string $rawPayload, string $sigHeader): bool {
    $secret = trim((string)get_saas_setting('stripe_webhook_secret', ''));
    $isPlaceholder = ($secret === '' || str_contains($secret, '...') || str_contains($secret, 'mock'));
    if ($isPlaceholder) {
        // Mock/dev simulation is permitted strictly on local dev hosts (never in production)
        return function_exists('saas_is_local_dev') && saas_is_local_dev();
    }
    if ($sigHeader === '') {
        return false;
    }

    $timestamp = null;
    $signatures = [];
    foreach (explode(',', $sigHeader) as $part) {
        $kv = explode('=', trim($part), 2);
        if (count($kv) === 2) {
            if ($kv[0] === 't') $timestamp = $kv[1];
            if ($kv[0] === 'v1') $signatures[] = $kv[1];
        }
    }
    if (!$timestamp || empty($signatures)) {
        return false;
    }
    if (abs(time() - (int)$timestamp) > 300) {
        return false;
    }

    $expected = hash_hmac('sha256', $timestamp . '.' . $rawPayload, $secret);
    foreach ($signatures as $sig) {
        if (hash_equals($expected, $sig)) {
            return true;
        }
    }
    return false;
}

/**
 * Checks whether PayPal REST credentials are configured.
 */
function saas_paypal_has_live_creds(): bool {
    if (get_saas_setting('paypal_enabled', '1') !== '1') {
        return false;
    }
    $id  = trim((string)get_saas_setting('paypal_client_id', ''));
    $sec = trim((string)get_saas_setting('paypal_client_secret', ''));
    if ($id === '' || $sec === '') {
        return false;
    }
    foreach (['...', 'mock', 'sb_client_', 'sb_secret_', 'easyri'] as $placeholder) {
        if (stripos($id, $placeholder) !== false || stripos($sec, $placeholder) !== false) {
            return false;
        }
    }
    return true;
}

/**
 * Returns PayPal API base URL for sandbox or live mode.
 */
function saas_paypal_base_url(): string {
    $mode = get_saas_setting('paypal_mode', 'sandbox');
    return $mode === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
}

/**
 * Obtains an OAuth2 access token from PayPal.
 */
function saas_paypal_access_token(): string {
    $id  = trim((string)get_saas_setting('paypal_client_id', ''));
    $sec = trim((string)get_saas_setting('paypal_client_secret', ''));
    $res = saas_http_request('POST', saas_paypal_base_url() . '/v1/oauth2/token', [
        'Authorization: Basic ' . base64_encode("{$id}:{$sec}"),
        'Accept: application/json',
        'Content-Type: application/x-www-form-urlencoded',
    ], 'grant_type=client_credentials');

    if ($res['code'] !== 200 || empty($res['json']['access_token'])) {
        $msg = $res['json']['error_description'] ?? ('HTTP ' . $res['code']);
        throw new RuntimeException("PayPal OAuth failed: {$msg}");
    }
    return (string)$res['json']['access_token'];
}

/**
 * Calls PayPal REST API with Bearer OAuth token.
 */
function saas_paypal_api(string $method, string $path, ?array $payload = null): array {
    $token = saas_paypal_access_token();
    $body  = $payload !== null ? json_encode($payload) : null;
    return saas_http_request($method, saas_paypal_base_url() . '/' . ltrim($path, '/'), [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'Accept: application/json',
    ], $body);
}

/**
 * Builds the current request's absolute origin + base path for return/cancel URLs.
 */
function saas_public_origin_base(): string {
    $scheme = saas_is_https_request() ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? SAAS_ROOT_DOMAIN;
    return $scheme . '://' . $host . saas_base_path();
}

/**
 * Idempotently provisions/activates a tenant, records paid invoice, updates pending orders,
 * and issues a one-time Road Captain magic login URL.
 */
function saas_complete_provision_and_login(
    array $meta,
    string $gateway,
    int $amountCents,
    string $gatewayInvoiceId,
    array $extraCols = [],
    string $currency = 'EUR'
): array {
    $db = get_saas_master_db();
    saas_ensure_payment_tables($db);

    $slug = trim(preg_replace('/[^a-z0-9-]/', '', strtolower((string)($meta['slug'] ?? ''))), '-');
    if ($slug === '') {
        throw new InvalidArgumentException('Tenant slug is required.');
    }

    $modules = $meta['modules'] ?? ['core'];
    if (is_string($modules)) {
        $modules = array_values(array_filter(array_map('trim', explode(',', $modules))));
    }

    $cycle = strtolower((string)($meta['cycle'] ?? 'monthly'));
    $intervalSql = ($cycle === 'annual') ? 'INTERVAL 1 YEAR' : 'INTERVAL 1 MONTH';

    // 1. Provision or fetch tenant
    $provisionResult = EasyRideProvisioner::provision([
        'slug'             => $slug,
        'name'             => $meta['club_name'] ?? ucfirst($slug) . ' Club',
        'email'            => $meta['admin_email'] ?? "admin@{$slug}." . SAAS_ROOT_DOMAIN,
        'plan'             => $meta['plan_id'] ?? 'club-150',
        'max_members'      => (int)($meta['max_members_override'] ?? ($meta['max_members'] ?? 0)),
        'radar_tier'       => (string)($meta['radar_tier_slug'] ?? ($meta['radar_tier'] ?? '')),
        'max_radar_riders' => (int)($meta['max_radar_riders'] ?? 0),
        'modules'          => $modules,
    ]);
    $tenantId = (int)$provisionResult['tenant_id'];

    // 2. Update subscription / order identifiers & active period
    $setParts = [
        "`status` = 'active'",
        "`grace_start_at` = NULL",
        "`current_period_end` = DATE_ADD(NOW(), {$intervalSql})",
    ];
    $execParams = [];
    foreach (['stripe_customer_id', 'stripe_subscription_id', 'paypal_order_id', 'paypal_subscription_id'] as $col) {
        if (!empty($extraCols[$col])) {
            $setParts[] = "`{$col}` = ?";
            $execParams[] = (string)$extraCols[$col];
        }
    }
    $execParams[] = $tenantId;
    $db->prepare("UPDATE `saas_tenants` SET " . implode(', ', $setParts) . " WHERE `id` = ?")->execute($execParams);

    // 3. Record invoice idempotently (avoid duplicate rows for same gateway_invoice_id)
    $dupCheck = $db->prepare("SELECT id FROM `saas_invoices` WHERE `tenant_id` = ? AND `gateway_invoice_id` = ? LIMIT 1");
    $dupCheck->execute([$tenantId, $gatewayInvoiceId]);
    $isNewSettlement = !$dupCheck->fetch();
    if ($isNewSettlement) {
        $db->prepare("
            INSERT INTO `saas_invoices`
            (`tenant_id`, `amount_cents`, `currency`, `payment_gateway`, `gateway_invoice_id`, `status`, `paid_at`)
            VALUES (?, ?, ?, ?, ?, 'paid', NOW())
        ")->execute([$tenantId, max(0, $amountCents), strtoupper($currency), $gateway, $gatewayInvoiceId]);
    }

    // 4. Mark any pending order for this slug/order_ref as approved
    $db->prepare("
        UPDATE `saas_pending_orders`
        SET `status` = 'approved', `approved_at` = NOW()
        WHERE (`slug` = ? OR `gateway_session_id` = ?) AND `status` = 'pending'
    ")->execute([$slug, $gatewayInvoiceId]);

    // 4b. Record coupon redemption & club-to-club referral reward if applicable
    if ($isNewSettlement && !empty($meta['coupon_code'])) {
        try {
            saas_record_coupon_redemption(
                (string)$meta['coupon_code'],
                $tenantId,
                $slug,
                $gatewayInvoiceId,
                (int)($meta['discount_cents'] ?? 0),
                max(0, $amountCents),
                $db
            );
        } catch (Throwable $e) {
            error_log('[EasyRide Coupons] Redemption log error: ' . $e->getMessage());
        }
    }
    $referredBy = trim((string)($meta['referred_by_slug'] ?? ''));
    if ($referredBy === '' && !empty($meta['coupon_code']) && str_starts_with(strtoupper((string)$meta['coupon_code']), 'REF-')) {
        $referredBy = strtolower(substr((string)$meta['coupon_code'], 4));
    }
    if ($isNewSettlement && $referredBy !== '') {
        try {
            saas_process_referral_reward(
                $tenantId,
                $slug,
                $referredBy,
                (int)($meta['discount_cents'] ?? 0),
                $db
            );
        } catch (Throwable $e) {
            error_log('[EasyRide Referrals] Reward error: ' . $e->getMessage());
        }
    }

    // 5. Generate 1-time Road Captain magic login token (valid 30 mins)
    $magicToken = bin2hex(random_bytes(32));
    $db->prepare("
        INSERT INTO `saas_magic_tokens` (`token`, `tenant_id`, `created_by`, `expires_at`)
        VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))
    ")->execute([$magicToken, $tenantId, 'checkout:' . $gateway]);

    // 6. Dispatch transactional welcome & payment receipt emails (non-blocking)
    if ($isNewSettlement) {
        try {
            saas_send_welcome_email($provisionResult);
            if ($amountCents > 0) {
                saas_send_payment_receipt_email(
                    $tenantId,
                    (string)$provisionResult['admin_email'],
                    (string)$provisionResult['club_name'],
                    $slug,
                    $amountCents,
                    $gateway,
                    $gatewayInvoiceId,
                    $currency
                );
            }
        } catch (Throwable $e) {
            error_log('[EasyRide Payments] Email dispatch error: ' . $e->getMessage());
        }
    }

    $provisionResult['magic_login_url'] = saas_base_path() . "/saas/magic_login.php?token={$magicToken}";
    $provisionResult['club_href'] = saas_club_href($slug);
    $provisionResult['billing_href'] = saas_club_href($slug, 'billing');
    $provisionResult['gateway_invoice_id'] = $gatewayInvoiceId;
    $provisionResult['amount_eur'] = number_format($amountCents / 100, 2);

    return $provisionResult;
}
