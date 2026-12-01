<?php
/**
 * EasyRide Clubs SaaS — Stripe Webhook Endpoint & Lifecycle Engine
 *
 * Handles:
 *   1. checkout.session.completed       -> Provisions tenant & sets up club database
 *   2. invoice.payment_failed           -> Enters Grace Period (X days before suspension)
 *   3. invoice.payment_succeeded        -> Restores active status & records invoice
 *   4. customer.subscription.deleted    -> Locks/Suspends club instance
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/provision_tenant.php';
require_once __DIR__ . '/payments.php';

class StripeWebhookHandler {

    public static function handleEvent(array $event): array {
        $eventType = $event['type'] ?? '';
        $dataObject = $event['data']['object'] ?? [];
        $masterDb = get_saas_master_db();

        switch ($eventType) {

            // 1. Initial Checkout Payment Completed -> Trigger Provisioning
            case 'checkout.session.completed':
                $meta = $dataObject['metadata'] ?? [];
                $slug = $meta['slug'] ?? '';
                if (empty($slug)) {
                    return ['status' => 'ignored', 'reason' => 'No tenant slug in metadata'];
                }

                $subId = $dataObject['subscription'] ?? ('sub_mock_' . bin2hex(random_bytes(6)));
                $custId = $dataObject['customer'] ?? ('cus_mock_' . bin2hex(random_bytes(6)));
                $amountCents = (int)($dataObject['amount_total'] ?? ($meta['total_cents'] ?? 3900));

                $provisionResult = saas_complete_provision_and_login(
                    $meta,
                    'stripe',
                    $amountCents,
                    (string)($dataObject['id'] ?? ('in_mock_' . time())),
                    [
                        'stripe_subscription_id' => $subId,
                        'stripe_customer_id'     => $custId,
                    ],
                    strtoupper((string)($dataObject['currency'] ?? 'EUR'))
                );

                return [
                    'status'          => 'provisioned',
                    'tenant_slug'     => $slug,
                    'instance'        => $provisionResult['url'],
                    'club_href'       => $provisionResult['club_href'],
                    'magic_login_url' => $provisionResult['magic_login_url'],
                    'admin_temp_pass' => $provisionResult['admin_temp_pass'],
                    'message'         => 'Club instance provisioned and activated successfully!'
                ];

            // 2. Renewal Payment Failed -> Enter Grace Period
            case 'invoice.payment_failed':
                $subId = $dataObject['subscription'] ?? '';
                $tenant = self::findTenantBySubscription($subId);
                if (!$tenant) {
                    return ['status' => 'ignored', 'reason' => 'Tenant subscription not found'];
                }

                $stmt = $masterDb->prepare("
                    UPDATE `saas_tenants` 
                    SET `status` = 'grace_period', `grace_start_at` = NOW() 
                    WHERE `id` = ?
                ");
                $stmt->execute([$tenant['id']]);

                return [
                    'status'             => 'grace_period_activated',
                    'tenant_slug'        => $tenant['slug'],
                    'grace_period_days'  => (int)$tenant['grace_period_days'],
                    'message'            => "Payment failed. Tenant transitioned to Grace Period ({$tenant['grace_period_days']} days)."
                ];

            // 3. Payment Succeeded (Renewal or Recovery) -> Restore Active Status
            case 'invoice.payment_succeeded':
                $subId = $dataObject['subscription'] ?? '';
                $tenant = self::findTenantBySubscription($subId);
                if (!$tenant) {
                    return ['status' => 'ignored', 'reason' => 'Tenant subscription not found'];
                }

                $stmt = $masterDb->prepare("
                    UPDATE `saas_tenants` 
                    SET `status` = 'active', `grace_start_at` = NULL 
                    WHERE `id` = ?
                ");
                $stmt->execute([$tenant['id']]);

                // Record renewal invoice
                $amountCents = (int)($dataObject['amount_paid'] ?? 3900);
                $invStmt = $masterDb->prepare("
                    INSERT INTO `saas_invoices` 
                    (`tenant_id`, `amount_cents`, `currency`, `payment_gateway`, `gateway_invoice_id`, `status`, `paid_at`)
                    VALUES (?, ?, 'EUR', 'stripe', ?, 'paid', NOW())
                ");
                $invStmt->execute([$tenant['id'], $amountCents, $dataObject['id'] ?? ('in_renewal_' . time())]);

                return [
                    'status'      => 'active_restored',
                    'tenant_slug' => $tenant['slug'],
                    'message'     => 'Renewal successful. Active status restored.'
                ];

            // 4. Subscription Cancelled / Deleted -> Suspend Instance
            case 'customer.subscription.deleted':
                $subId = $dataObject['id'] ?? ($dataObject['subscription'] ?? '');
                $tenant = self::findTenantBySubscription($subId);
                if (!$tenant) {
                    return ['status' => 'ignored', 'reason' => 'Tenant subscription not found'];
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
                    'message'     => 'Subscription ended. Tenant instance locked & suspended.'
                ];

            default:
                return ['status' => 'ignored', 'reason' => "Unhandled event type: {$eventType}"];
        }
    }

    private static function findTenantBySubscription(string $subId): ?array {
        if (empty($subId)) return null;
        $db = get_saas_master_db();
        $stmt = $db->prepare("SELECT * FROM `saas_tenants` WHERE `stripe_subscription_id` = ? LIMIT 1");
        $stmt->execute([$subId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}

// Webhook HTTP Execution
if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $payload = file_get_contents('php://input');
    $sigHeader = (string)($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');
    if (!saas_verify_stripe_signature((string)$payload, $sigHeader)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid Stripe webhook signature']);
        exit;
    }

    $event = json_decode((string)$payload, true);

    if (!$event || !isset($event['type'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid webhook payload']);
        exit;
    }

    try {
        $result = StripeWebhookHandler::handleEvent($event);
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
}
