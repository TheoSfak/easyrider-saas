<?php
/**
 * EasyRide Clubs SaaS — PayPal Webhook & IPN Lifecycle Engine
 *
 * Handles:
 *   1. CHECKOUT.ORDER.APPROVED / PAYMENT.CAPTURE.COMPLETED -> Provisions tenant & sets up club database
 *   2. BILLING.SUBSCRIPTION.ACTIVATED                     -> Activates / renews subscription
 *   3. BILLING.SUBSCRIPTION.PAYMENT.FAILED                -> Enters Grace Period (14 days before lockout)
 *   4. BILLING.SUBSCRIPTION.CANCELLED / SUSPENDED         -> Locks/Suspends club instance
 *   5. PAYMENT.SALE.COMPLETED                             -> Records recurring invoice & clears grace period
 *
 * 100% Pure PHP & Native MySQL (MariaDB/PDO) — Zero External Frameworks.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/provision_tenant.php';
require_once __DIR__ . '/payments.php';

class PayPalWebhookHandler {

    /**
     * Process an incoming PayPal Webhook Event.
     */
    public static function handleEvent(array $event): array {
        $eventType = strtoupper(trim($event['event_type'] ?? $event['type'] ?? ''));
        $resource  = $event['resource'] ?? $event['data']['object'] ?? [];
        $masterDb  = get_saas_master_db();

        switch ($eventType) {

            // 1. Initial Order Approved / Payment Captured -> Trigger Provisioning
            case 'CHECKOUT.ORDER.APPROVED':
            case 'PAYMENT.CAPTURE.COMPLETED':
            case 'CHECKOUT.SESSION.COMPLETED': // fallback compatibility
                
                // Extract metadata (could be custom_id, custom, or metadata object)
                $meta = [];
                if (!empty($resource['custom_id'])) {
                    $decoded = json_decode($resource['custom_id'], true);
                    if (is_array($decoded)) {
                        $meta = $decoded;
                    }
                }
                if (empty($meta) && !empty($resource['metadata'])) {
                    $meta = $resource['metadata'];
                }
                if (empty($meta) && !empty($resource['supplementary_data']['related_ids'])) {
                    $meta = $resource['supplementary_data']['related_ids'];
                }

                $slug = preg_replace('/[^a-z0-9-]/', '', strtolower($meta['slug'] ?? ($resource['custom_id'] ?? '')));
                
                if (empty($slug)) {
                    // Try to look up existing tenant by order id
                    $orderId = $resource['id'] ?? '';
                    $existingTenant = self::findTenantByPayPal($orderId);
                    if ($existingTenant) {
                        $slug = $existingTenant['slug'];
                    }
                }

                if (empty($slug)) {
                    return ['status' => 'ignored', 'reason' => 'No tenant slug identified in PayPal payload'];
                }

                $orderId = $resource['id'] ?? ('PAYID-' . strtoupper(bin2hex(random_bytes(8))));
                $subId   = $resource['billing_agreement_id'] ?? $resource['subscription_id'] ?? ('I-MOCK-' . strtoupper(bin2hex(random_bytes(6))));

                $amountCents = 3900;
                if (isset($resource['amount']['value'])) {
                    $amountCents = (int)round((float)$resource['amount']['value'] * 100);
                } elseif (isset($meta['total_cents'])) {
                    $amountCents = (int)$meta['total_cents'];
                }
                $currency = $resource['amount']['currency_code'] ?? ($meta['currency'] ?? 'EUR');

                $modules = !empty($meta['modules'])
                    ? (is_array($meta['modules']) ? $meta['modules'] : explode(',', (string)$meta['modules']))
                    : ['core', 'live_radar', 'treasury'];
                $meta['slug'] = $slug;
                $meta['modules'] = $modules;
                $provisionResult = saas_complete_provision_and_login(
                    $meta,
                    'paypal',
                    $amountCents,
                    (string)$orderId,
                    [
                        'paypal_order_id'        => $orderId,
                        'paypal_subscription_id' => $subId,
                    ],
                    (string)$currency
                );

                return [
                    'status'          => 'provisioned',
                    'tenant_slug'     => $slug,
                    'order_id'        => $orderId,
                    'instance'        => $provisionResult['url'],
                    'club_href'       => $provisionResult['club_href'],
                    'magic_login_url' => $provisionResult['magic_login_url'],
                    'admin_temp_pass' => $provisionResult['admin_temp_pass'],
                    'amount_eur'      => $provisionResult['amount_eur'],
                    'message'         => 'PayPal payment confirmed! Club instance activated successfully.'
                ];

            // 2. PayPal Recurring Subscription Activated
            case 'BILLING.SUBSCRIPTION.ACTIVATED':
                $subId = $resource['id'] ?? '';
                $tenant = self::findTenantByPayPal($subId);

                if (!$tenant) {
                    return ['status' => 'ignored', 'reason' => 'Tenant subscription not found for PayPal agreement'];
                }

                $stmt = $masterDb->prepare("
                    UPDATE `saas_tenants` 
                    SET `status` = 'active', 
                        `grace_start_at` = NULL,
                        `current_period_end` = DATE_ADD(NOW(), INTERVAL 1 MONTH)
                    WHERE `id` = ?
                ");
                $stmt->execute([$tenant['id']]);

                return [
                    'status'      => 'subscription_activated',
                    'tenant_slug' => $tenant['slug'],
                    'message'     => "PayPal subscription active. Club {$tenant['slug']} restored to full operational status."
                ];

            // 3. PayPal Subscription Payment Failed -> Enter Grace Period
            case 'BILLING.SUBSCRIPTION.PAYMENT.FAILED':
            case 'PAYMENT.SALE.DENIED':
                $subId = $resource['billing_agreement_id'] ?? ($resource['id'] ?? '');
                $tenant = self::findTenantByPayPal($subId);

                if (!$tenant) {
                    return ['status' => 'ignored', 'reason' => 'Tenant not found for failed PayPal subscription payment'];
                }

                $stmt = $masterDb->prepare("
                    UPDATE `saas_tenants` 
                    SET `status` = 'grace_period', `grace_start_at` = NOW() 
                    WHERE `id` = ?
                ");
                $stmt->execute([$tenant['id']]);

                return [
                    'status'            => 'grace_period_activated',
                    'tenant_slug'       => $tenant['slug'],
                    'grace_period_days' => (int)$tenant['grace_period_days'],
                    'message'           => "PayPal payment failed. Tenant transitioned to Grace Period ({$tenant['grace_period_days']} days)."
                ];

            // 4. Subscription Cancelled / Suspended -> Lock Instance
            case 'BILLING.SUBSCRIPTION.CANCELLED':
            case 'BILLING.SUBSCRIPTION.SUSPENDED':
            case 'BILLING.SUBSCRIPTION.EXPIRED':
                $subId = $resource['id'] ?? '';
                $tenant = self::findTenantByPayPal($subId);

                if (!$tenant) {
                    return ['status' => 'ignored', 'reason' => 'Tenant not found for cancelled PayPal subscription'];
                }

                $stmt = $masterDb->prepare("
                    UPDATE `saas_tenants` 
                    SET `status` = 'suspended' 
                    WHERE `id` = ?
                ");
                $stmt->execute([$tenant['id']]);

                return [
                    'status'      => 'suspended',
                    'tenant_slug' => $tenant['slug'],
                    'message'     => 'PayPal subscription cancelled. Tenant instance locked & suspended.'
                ];

            // 5. Recurring Sale / Renewal Payment Completed
            case 'PAYMENT.SALE.COMPLETED':
                $subId = $resource['billing_agreement_id'] ?? '';
                $tenant = self::findTenantByPayPal($subId);

                if (!$tenant) {
                    return ['status' => 'ignored', 'reason' => 'Tenant not found for recurring PayPal sale'];
                }

                $amountCents = (int)round((float)($resource['amount']['total'] ?? 39.00) * 100);
                $currency    = $resource['amount']['currency'] ?? 'EUR';
                $txnId       = $resource['id'] ?? ('TXN-' . time());

                $stmt = $masterDb->prepare("
                    UPDATE `saas_tenants` 
                    SET `status` = 'active', 
                        `grace_start_at` = NULL,
                        `current_period_end` = DATE_ADD(NOW(), INTERVAL 1 MONTH) 
                    WHERE `id` = ?
                ");
                $stmt->execute([$tenant['id']]);

                $invStmt = $masterDb->prepare("
                    INSERT INTO `saas_invoices` 
                    (`tenant_id`, `amount_cents`, `currency`, `payment_gateway`, `gateway_invoice_id`, `status`, `paid_at`)
                    VALUES (?, ?, ?, 'paypal', ?, 'paid', NOW())
                ");
                $invStmt->execute([$tenant['id'], $amountCents, $currency, $txnId]);

                return [
                    'status'      => 'active_renewed',
                    'tenant_slug' => $tenant['slug'],
                    'message'     => "PayPal renewal payment of €" . number_format($amountCents / 100, 2) . " processed successfully."
                ];

            default:
                return [
                    'status'  => 'ignored',
                    'reason'  => "Unhandled PayPal event type: {$eventType}"
                ];
        }
    }

    /**
     * Locate tenant by PayPal Order ID, Subscription ID, or Slug.
     */
    private static function findTenantByPayPal(string $identifier): ?array {
        if (empty($identifier)) return null;
        $db = get_saas_master_db();

        $stmt = $db->prepare("
            SELECT * FROM `saas_tenants` 
            WHERE `paypal_subscription_id` = ? 
               OR `paypal_order_id` = ? 
               OR `slug` = ? 
            LIMIT 1
        ");
        $stmt->execute([$identifier, $identifier, $identifier]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}

// Direct Webhook HTTP Execution
if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $payload = file_get_contents('php://input');
    $event   = json_decode($payload, true);

    if (!$event || (!isset($event['event_type']) && !isset($event['type']))) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid PayPal webhook payload. event_type is required.']);
        exit;
    }

    // Verify PayPal webhook signature outside localhost dev
    $webhookId = trim((string)get_saas_setting('paypal_webhook_id', ''));
    $hasLivePayPal = saas_paypal_has_live_creds() && $webhookId !== '';
    if ($hasLivePayPal) {
        $verifyBody = [
            'transmission_id'   => $_SERVER['HTTP_PAYPAL_TRANSMISSION_ID'] ?? '',
            'transmission_time' => $_SERVER['HTTP_PAYPAL_TRANSMISSION_TIME'] ?? '',
            'cert_url'          => $_SERVER['HTTP_PAYPAL_CERT_URL'] ?? '',
            'auth_algo'         => $_SERVER['HTTP_PAYPAL_AUTH_ALGO'] ?? '',
            'transmission_sig'  => $_SERVER['HTTP_PAYPAL_TRANSMISSION_SIG'] ?? '',
            'webhook_id'        => $webhookId,
            'webhook_event'     => $event,
        ];
        if ($verifyBody['transmission_sig'] === '' || $verifyBody['transmission_id'] === '') {
            http_response_code(401);
            echo json_encode(['error' => 'Missing PayPal webhook signature headers.']);
            exit;
        }
        try {
            $vRes = saas_paypal_api('POST', '/v1/notifications/verify-webhook-signature', $verifyBody);
            if (($vRes['json']['verification_status'] ?? '') !== 'SUCCESS') {
                http_response_code(401);
                echo json_encode(['error' => 'Invalid PayPal webhook signature.']);
                exit;
            }
        } catch (Throwable $e) {
            http_response_code(401);
            echo json_encode(['error' => 'PayPal webhook verification failed: ' . $e->getMessage()]);
            exit;
        }
    } elseif (!saas_is_local_dev()) {
        http_response_code(403);
        echo json_encode(['error' => 'PayPal webhook verification is not configured on this server.']);
        exit;
    }

    try {
        $result = PayPalWebhookHandler::handleEvent($event);
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
}
