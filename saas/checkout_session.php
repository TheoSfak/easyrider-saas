<?php
/**
 * EasyRide Clubs SaaS — Checkout Session Handler
 *
 * Supports:
 *   - Free Tier (€0) -> Instant Provisioning + Magic Login
 *   - PayPal (Live REST Orders v2 or Sandbox)
 *   - Stripe (Live Checkout Sessions or Sandbox)
 *   - Bank Deposit (IBAN / Wire Transfer -> Pending Approval Queue)
 *   - Apple Pay & Google Pay (Wallet Sessions)
 *   - Greek IRIS QR (EL language)
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/coupons.php';
require_once __DIR__ . '/provision_tenant.php';
require_once __DIR__ . '/payments.php';

$rawInput = file_get_contents('php://input');
$input    = json_decode($rawInput, true) ?: $_POST;

$masterDb = get_saas_master_db();
saas_ensure_payment_tables($masterDb);

// Optional sub-action: attach customer deposit reference note to a pending Bank Deposit / IRIS order
if (($input['action'] ?? '') === 'submit_deposit_note') {
    $orderRef = trim((string)($input['order_ref'] ?? ''));
    $reqSlug  = trim(preg_replace('/[^a-z0-9-]/', '', strtolower((string)($input['slug'] ?? ''))), '-');
    $note     = mb_substr(trim((string)($input['deposit_note'] ?? '')), 0, 255);
    if ($orderRef === '') {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Order reference is required.']);
        exit;
    }
    $sql = "UPDATE `saas_pending_orders` SET `deposit_note` = ? WHERE `order_ref` = ? AND `status` = 'pending'";
    $params = [$note !== '' ? $note : 'Customer confirmed transfer sent', $orderRef];
    if ($reqSlug !== '') {
        $sql .= " AND `slug` = ?";
        $params[] = $reqSlug;
    }
    $stmt = $masterDb->prepare($sql);
    $stmt->execute($params);
    if ($stmt->rowCount() === 0) {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'Pending order not found or already processed.']);
        exit;
    }
    echo json_encode([
        'status'  => 'success',
        'message' => 'Transfer notice recorded. Our team will activate your club as soon as the deposit clears (or approve it in Backoffice).'
    ]);
    exit;
}

// Optional sub-action: validate coupon / compute live checkout quote
if (($input['action'] ?? '') === 'validate_coupon') {
    $quote = saas_calculate_checkout_quote($input, $masterDb);
    echo json_encode([
        'status'             => $quote['coupon_error'] !== null ? 'error' : 'success',
        'message'            => $quote['coupon_error'] ?? 'OK',
        'subtotal_cents'     => $quote['subtotal_cents'],
        'subtotal_eur'       => number_format($quote['subtotal_eur'], 2, '.', ''),
        'discount_cents'     => $quote['discount_cents'],
        'discount_eur'       => number_format($quote['discount_eur'], 2, '.', ''),
        'final_cents'        => $quote['final_cents'],
        'final_eur'          => number_format($quote['final_eur'], 2, '.', ''),
        'coupon_code'        => $quote['coupon_code'],
        'coupon_valid'       => $quote['coupon_valid'],
        'coupon_type'        => $quote['coupon_type'],
        'coupon_label'       => $quote['coupon_label'],
        'coupon_description' => $quote['coupon_description'],
        'modules'            => $quote['modules'],
        'radar_tier_slug'    => $quote['radar_tier_slug'],
        'max_radar_riders'   => $quote['max_radar_riders'],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

$slug          = trim(preg_replace('/[^a-z0-9-]/', '', strtolower(trim((string)($input['slug'] ?? '')))), '-');
$clubName      = trim((string)($input['name'] ?? ''));
$adminEmail    = trim((string)($input['email'] ?? ''));
$gateway       = strtolower(trim((string)($input['gateway'] ?? 'stripe')));

if ($slug === '' || $clubName === '' || $adminEmail === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Club Name, Club URL Slug, and Admin Email are required.']);
    exit;
}

if (saas_is_reserved_slug($slug)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => "The club address '/{$slug}' is reserved by the platform. Please choose a different slug."]);
    exit;
}

// Check if slug is already registered
try {
    $checkStmt = $masterDb->prepare("SELECT id FROM saas_tenants WHERE slug = ?");
    $checkStmt->execute([$slug]);
    if ($checkStmt->fetch()) {
        http_response_code(409);
        echo json_encode(['status' => 'error', 'message' => "The club address '" . saas_club_display_url($slug) . "' is already registered."]);
        exit;
    }
} catch (Exception $e) {
    // Proceed
}

$quote = saas_calculate_checkout_quote($input, $masterDb);
if (trim((string)($input['coupon_code'] ?? '')) !== '' && $quote['coupon_error'] !== null) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $quote['coupon_error']]);
    exit;
}

$pkg                 = $quote['package'];
$planId              = $quote['plan_id'];
$effectiveMaxMembers = $quote['max_members_override'];
$effectiveMaxRadar   = $quote['max_radar_riders'];
$effectiveRadarSlug  = $quote['radar_tier_slug'];
$selectedModules     = $quote['modules'];
$cycle               = $quote['cycle'];
$totalCharge         = $quote['final_eur'];
$totalCents          = $quote['final_cents'];
$appliedCouponCode   = $quote['coupon_code'];
$discountCents       = $quote['discount_cents'];
$referredBySlug      = $quote['referred_by_slug'] ?? '';

// CASE 1: Free Tier or 100%-Covered Coupon (€0) -> Instant Provisioning
if ($totalCents <= 0) {
    try {
        $settledGateway = $appliedCouponCode !== '' ? 'coupon' : 'manual';
        $settledRef = $appliedCouponCode !== ''
            ? ('COUPON-' . $appliedCouponCode . '-' . strtoupper($slug) . '-' . time())
            : ('FREE-' . strtoupper($slug) . '-' . time());

        $provisionResult = saas_complete_provision_and_login([
            'slug'                 => $slug,
            'club_name'            => $clubName,
            'admin_email'          => $adminEmail,
            'plan_id'              => $planId,
            'max_members_override' => $effectiveMaxMembers,
            'max_radar_riders'     => $effectiveMaxRadar,
            'radar_tier_slug'      => $effectiveRadarSlug,
            'modules'              => array_values(array_unique(array_merge($pkg ? $pkg['included_modules'] : ['core'], $selectedModules))),
            'cycle'                => $cycle,
            'coupon_code'          => $appliedCouponCode,
            'discount_cents'       => $discountCents,
            'referred_by_slug'     => $referredBySlug,
        ], $settledGateway, 0, $settledRef);

        echo json_encode([
            'status'       => 'success',
            'type'         => 'free_instant',
            'coupon_code'  => $appliedCouponCode,
            'coupon_label' => $quote['coupon_label'],
            'message'      => $appliedCouponCode !== ''
                ? "Coupon {$appliedCouponCode} applied — club provisioned instantly!"
                : 'Free club instance provisioned instantly!',
            'instance_url' => $provisionResult['url'],
            'details'      => $provisionResult
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Provisioning failed: ' . $e->getMessage()]);
        exit;
    }
}

$metadata = [
    'slug'                 => $slug,
    'club_name'            => $clubName,
    'admin_email'          => $adminEmail,
    'plan_id'              => $planId,
    'max_members_override' => $effectiveMaxMembers,
    'max_radar_riders'     => $effectiveMaxRadar,
    'radar_tier_slug'      => $effectiveRadarSlug,
    'modules'              => implode(',', $selectedModules),
    'cycle'                => $cycle,
    'total_cents'          => $totalCents,
    'coupon_code'          => $appliedCouponCode,
    'discount_cents'       => $discountCents,
    'referred_by_slug'     => $referredBySlug,
];

$originBase = saas_public_origin_base();

// CASE 2: Bank Deposit (SEPA / IBAN Wire Transfer -> Pending Approval)
if ($gateway === 'bank_deposit') {
    if (get_saas_setting('bank_deposit_enabled', '1') !== '1') {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Bank Deposit is currently disabled by administrator.']);
        exit;
    }
    $bankIban = trim((string)get_saas_setting('bank_iban', saas_is_local_dev() ? 'GR1601401010101002320000123' : ''));
    if ($bankIban === '' && !saas_is_local_dev()) {
        http_response_code(503);
        echo json_encode(['status' => 'error', 'message' => 'Bank Deposit IBAN is not configured yet.']);
        exit;
    }

    $orderRef = saas_save_pending_order([
        'slug'                 => $slug,
        'club_name'            => $clubName,
        'admin_email'          => $adminEmail,
        'plan_id'              => $planId,
        'max_members_override' => $effectiveMaxMembers,
        'max_radar_riders'     => $effectiveMaxRadar,
        'radar_tier_slug'      => $effectiveRadarSlug,
        'modules'              => $selectedModules,
        'cycle'                => $cycle,
        'amount_cents'         => $totalCents,
        'coupon_code'          => $appliedCouponCode,
        'discount_cents'       => $discountCents,
        'referred_by_slug'     => $referredBySlug,
        'currency'             => 'EUR',
        'gateway'              => 'bank_deposit',
    ]);

    echo json_encode([
        'status'         => 'checkout_ready',
        'gateway'        => 'bank_deposit',
        'order_ref'      => $orderRef,
        'amount_eur'     => number_format($totalCharge, 2, '.', ''),
        'currency'       => 'EUR',
        'cycle'          => $cycle,
        'bank_name'      => get_saas_setting('bank_name', 'Eurobank / SEPA Business'),
        'account_holder' => get_saas_setting('bank_account_holder', 'EasyRide Clubs SaaS'),
        'iban'           => $bankIban,
        'bic'            => get_saas_setting('bank_bic', 'ERBKGRAA'),
        'metadata'       => $metadata,
        'message'        => 'Bank deposit order created. Transfer with the reference code to activate your club.'
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// CASE 3: PayPal (Live REST v2 or Sandbox)
if ($gateway === 'paypal') {
    $paypalEnabled  = (get_saas_setting('paypal_enabled', '1') === '1');
    $paypalMode     = get_saas_setting('paypal_mode', 'sandbox');
    $paypalClientId = get_saas_setting('paypal_client_id', '');
    $paypalCurrency = get_saas_setting('paypal_currency', 'EUR');

    if (!$paypalEnabled) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'PayPal payment gateway is currently disabled by administrator.']);
        exit;
    }

    if (saas_paypal_has_live_creds()) {
        try {
            $returnUrl = $originBase . '/saas/checkout_return.php?gateway=paypal';
            $cancelUrl = $originBase . '/index.php?checkout=cancelled';
            $ppRes = saas_paypal_api('POST', '/v2/checkout/orders', [
                'intent'         => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => $slug,
                    'custom_id'    => json_encode($metadata),
                    'description'  => "EasyRide Clubs — {$clubName} ({$planId}, {$cycle})",
                    'amount'       => [
                        'currency_code' => $paypalCurrency,
                        'value'         => number_format($totalCharge, 2, '.', ''),
                    ],
                ]],
                'application_context' => [
                    'brand_name'          => 'EasyRide Clubs',
                    'landing_page'        => 'LOGIN',
                    'user_action'         => 'PAY_NOW',
                    'return_url'          => $returnUrl,
                    'cancel_url'          => $cancelUrl,
                ],
            ]);

            if ($ppRes['code'] >= 200 && $ppRes['code'] < 300 && !empty($ppRes['json']['id'])) {
                $orderId = (string)$ppRes['json']['id'];
                $approveUrl = '';
                foreach ($ppRes['json']['links'] ?? [] as $lnk) {
                    if (($lnk['rel'] ?? '') === 'approve') {
                        $approveUrl = (string)$lnk['href'];
                        break;
                    }
                }
                saas_save_pending_order([
                    'slug'                 => $slug,
                    'club_name'            => $clubName,
                    'admin_email'          => $adminEmail,
                    'plan_id'              => $planId,
                    'max_members_override' => $effectiveMaxMembers,
                    'max_radar_riders'     => $effectiveMaxRadar,
                    'radar_tier_slug'      => $effectiveRadarSlug,
                    'modules'              => $selectedModules,
                    'cycle'                => $cycle,
                    'amount_cents'         => $totalCents,
                    'coupon_code'          => $appliedCouponCode,
                    'discount_cents'       => $discountCents,
                    'referred_by_slug'     => $referredBySlug,
                    'currency'             => $paypalCurrency,
                    'gateway'              => 'paypal',
                    'gateway_session_id'   => $orderId,
                ]);

                echo json_encode([
                    'status'        => 'checkout_ready',
                    'gateway'       => 'paypal',
                    'live_redirect' => true,
                    'mode'          => $paypalMode,
                    'order_id'      => $orderId,
                    'approval_url'  => $approveUrl,
                    'amount_eur'    => $totalCharge,
                    'currency'      => $paypalCurrency,
                    'cycle'         => $cycle,
                    'metadata'      => $metadata,
                    'message'       => 'PayPal Checkout order created. Redirecting to PayPal approval.'
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
                exit;
            }
        } catch (Throwable $e) {
            // Fall through with explicit error if live credentials failed
            http_response_code(502);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
            exit;
        }
    }

    // Sandbox / Demo Fallback when PayPal REST Client Secret isn't configured yet
    if (!saas_is_local_dev()) {
        http_response_code(503);
        echo json_encode(['status' => 'error', 'message' => 'Live PayPal REST credentials are not configured yet.']);
        exit;
    }
    $orderId = 'ORDER-EZR-' . strtoupper(bin2hex(random_bytes(6)));
    $approvalUrl = ($paypalMode === 'live')
        ? "https://www.paypal.com/checkoutnow?token={$orderId}"
        : "https://www.sandbox.paypal.com/checkoutnow?token={$orderId}";

    echo json_encode([
        'status'        => 'checkout_ready',
        'gateway'       => 'paypal',
        'live_redirect' => false,
        'mode'          => $paypalMode,
        'client_id'     => $paypalClientId,
        'order_id'      => $orderId,
        'approval_url'  => $approvalUrl,
        'amount_eur'    => $totalCharge,
        'currency'      => $paypalCurrency,
        'cycle'         => $cycle,
        'metadata'      => $metadata,
        'message'       => 'PayPal sandbox session ready (enter REST keys in Backoffice for live PayPal redirect).'
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// CASE 4: Apple Pay
if ($gateway === 'apple_pay') {
    if (!saas_is_local_dev()) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Apple Pay is processed securely via Stripe Checkout in production.']);
        exit;
    }
    if (get_saas_setting('apple_pay_enabled', '1') !== '1') {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Apple Pay is currently disabled by administrator.']);
        exit;
    }

    $walletSessionId = 'ap_sess_' . bin2hex(random_bytes(8));
    echo json_encode([
        'status'                => 'checkout_ready',
        'gateway'               => 'apple_pay',
        'session_id'            => $walletSessionId,
        'merchant_id'           => get_saas_setting('apple_pay_merchant_id', 'merchant.club.easyrider.saas'),
        'display_name'          => get_saas_setting('apple_pay_display_name', 'EasyRide Motorcycle Clubs'),
        'country_code'          => 'GR',
        'currency_code'         => 'EUR',
        'amount_eur'            => $totalCharge,
        'supported_networks'    => ['visa', 'masterCard', 'amex'],
        'merchant_capabilities' => ['supports3DS'],
        'metadata'              => $metadata,
        'message'               => 'Apple Pay authorization ready for FaceID / TouchID confirmation.'
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// CASE 5: Google Pay
if ($gateway === 'google_pay') {
    if (!saas_is_local_dev()) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Google Pay is processed securely via Stripe Checkout in production.']);
        exit;
    }
    if (get_saas_setting('google_pay_enabled', '1') !== '1') {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Google Pay is currently disabled by administrator.']);
        exit;
    }

    $walletSessionId = 'gp_sess_' . bin2hex(random_bytes(8));
    echo json_encode([
        'status'                => 'checkout_ready',
        'gateway'               => 'google_pay',
        'session_id'            => $walletSessionId,
        'environment'           => get_saas_setting('google_pay_environment', 'TEST'),
        'merchant_id'           => get_saas_setting('google_pay_merchant_id', 'BCR2DN4TXEXAMPLE'),
        'merchant_name'         => get_saas_setting('google_pay_merchant_name', 'EasyRide Clubs SaaS'),
        'currency_code'         => 'EUR',
        'amount_eur'            => $totalCharge,
        'allowed_auth_methods'  => ['PAN_ONLY', 'CRYPTOGRAM_3DS'],
        'allowed_card_networks' => ['VISA', 'MASTERCARD', 'AMEX', 'DISCOVER'],
        'metadata'              => $metadata,
        'message'               => 'Google Pay authorization ready for 1-click wallet confirmation.'
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// CASE 6: Greek IRIS QR (Greek UI) -> Pending Approval Queue
if ($gateway === 'iris') {
    if (get_saas_setting('iris_enabled', '1') !== '1') {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Greek IRIS payment is currently disabled by administrator.']);
        exit;
    }
    $irisMerchantId = trim((string)get_saas_setting('iris_merchant_id', ''));
    if ($irisMerchantId === '') {
        if (!saas_is_local_dev()) {
            http_response_code(503);
            echo json_encode(['status' => 'error', 'message' => 'Greek IRIS Merchant ID is not configured yet.']);
            exit;
        }
        $irisMerchantId = SAAS_IRIS_MERCHANT_ID;
    }
    $irisRecipientName = trim((string)get_saas_setting('iris_recipient_name', 'EasyRide Clubs SaaS')) ?: 'EasyRide Clubs SaaS';
    $irisRef = saas_save_pending_order([
        'slug'                 => $slug,
        'club_name'            => $clubName,
        'admin_email'          => $adminEmail,
        'plan_id'              => $planId,
        'max_members_override' => $effectiveMaxMembers,
        'max_radar_riders'     => $effectiveMaxRadar,
        'radar_tier_slug'      => $effectiveRadarSlug,
        'modules'              => $selectedModules,
        'cycle'                => $cycle,
        'amount_cents'         => $totalCents,
        'coupon_code'          => $appliedCouponCode,
        'discount_cents'       => $discountCents,
        'referred_by_slug'     => $referredBySlug,
        'currency'             => 'EUR',
        'gateway'              => 'iris',
    ]);
    $qrPayload = 'IRIS://PAY?MERCHANT=' . rawurlencode($irisMerchantId) . '&AMOUNT=' . number_format($totalCharge, 2, '.', '') . "&REF={$irisRef}";

    echo json_encode([
        'status'         => 'checkout_ready',
        'gateway'        => 'iris',
        'order_ref'      => $irisRef,
        'payment_ref'    => $irisRef,
        'merchant_id'    => $irisMerchantId,
        'recipient_name' => $irisRecipientName,
        'amount_eur'     => number_format($totalCharge, 2, '.', ''),
        'qr_data'        => $qrPayload,
        'metadata'       => $metadata,
        'instructions'   => 'Scan via your Greek Banking App (Alpha Bank, Eurobank, NBG, Piraeus) using IRIS Payments.'
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// CASE 7: Stripe Checkout (Live API when secret key is configured, otherwise sandbox simulation)
if (get_saas_setting('stripe_enabled', '1') !== '1') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Stripe payment gateway is currently disabled by administrator.']);
    exit;
}

if (saas_stripe_has_live_key()) {
    try {
        $successUrl = $originBase . '/saas/checkout_return.php?gateway=stripe&session_id={CHECKOUT_SESSION_ID}';
        $cancelUrl  = $originBase . '/index.php?checkout=cancelled';
        $stripeParams = [
            'mode'                                          => 'payment',
            'success_url'                                   => $successUrl,
            'cancel_url'                                    => $cancelUrl,
            'customer_email'                                => $adminEmail,
            'client_reference_id'                           => $slug,
            'line_items[0][quantity]'                       => 1,
            'line_items[0][price_data][currency]'           => 'eur',
            'line_items[0][price_data][unit_amount]'        => $totalCents,
            'line_items[0][price_data][product_data][name]' => "EasyRide Clubs — {$clubName} ({$planId}, {$cycle})",
            'metadata[slug]'                                => $slug,
            'metadata[club_name]'                           => $clubName,
            'metadata[admin_email]'                         => $adminEmail,
            'metadata[plan_id]'                             => $planId,
            'metadata[max_members_override]'                => (string)$effectiveMaxMembers,
            'metadata[max_radar_riders]'                    => (string)$effectiveMaxRadar,
            'metadata[radar_tier_slug]'                     => $effectiveRadarSlug,
            'metadata[modules]'                             => implode(',', $selectedModules),
            'metadata[cycle]'                               => $cycle,
            'metadata[total_cents]'                         => (string)$totalCents,
            'metadata[coupon_code]'                         => $appliedCouponCode,
            'metadata[discount_cents]'                      => (string)$discountCents,
            'metadata[referred_by_slug]'                    => $referredBySlug,
        ];

        $stRes = saas_stripe_api('POST', '/checkout/sessions', $stripeParams);
        if ($stRes['code'] >= 200 && $stRes['code'] < 300 && !empty($stRes['json']['url'])) {
            $sessionId = (string)$stRes['json']['id'];
            saas_save_pending_order([
                'slug'                 => $slug,
                'club_name'            => $clubName,
                'admin_email'          => $adminEmail,
                'plan_id'              => $planId,
                'max_members_override' => $effectiveMaxMembers,
                'max_radar_riders'     => $effectiveMaxRadar,
                'radar_tier_slug'      => $effectiveRadarSlug,
                'modules'              => $selectedModules,
                'cycle'                => $cycle,
                'amount_cents'         => $totalCents,
                'coupon_code'          => $appliedCouponCode,
                'discount_cents'       => $discountCents,
                'referred_by_slug'     => $referredBySlug,
                'currency'             => 'EUR',
                'gateway'              => 'stripe',
                'gateway_session_id'   => $sessionId,
            ]);

            echo json_encode([
                'status'        => 'checkout_ready',
                'gateway'       => 'stripe',
                'live_redirect' => true,
                'session_id'    => $sessionId,
                'checkout_url'  => (string)$stRes['json']['url'],
                'amount_eur'    => $totalCharge,
                'cycle'         => $cycle,
                'metadata'      => $metadata,
                'message'       => 'Stripe Checkout session created. Redirecting to Stripe.'
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $errMsg = $stRes['json']['error']['message'] ?? ('Stripe HTTP ' . $stRes['code']);
        throw new RuntimeException($errMsg);
    } catch (Throwable $e) {
        http_response_code(502);
        echo json_encode(['status' => 'error', 'message' => 'Stripe API Error: ' . $e->getMessage()]);
        exit;
    }
}

if (!saas_is_local_dev()) {
    http_response_code(503);
    echo json_encode(['status' => 'error', 'message' => 'Live Stripe API keys are not configured yet.']);
    exit;
}

$sessionId = 'cs_ezr_' . bin2hex(random_bytes(10));
echo json_encode([
    'status'        => 'checkout_ready',
    'gateway'       => 'stripe',
    'live_redirect' => false,
    'session_id'    => $sessionId,
    'checkout_url'  => "https://checkout.stripe.com/c/pay/{$sessionId}",
    'amount_eur'    => $totalCharge,
    'cycle'         => $cycle,
    'metadata'      => $metadata,
    'message'       => 'Stripe sandbox session ready (enter sk_test_/sk_live_ key in Backoffice for live Stripe redirect).'
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
