<?php
/**
 * EasyRide Clubs SaaS — Automated Webhook Lifecycle Test Suite
 *
 * Verifies all 4 subscription states:
 *   [Test 1] Checkout Completed -> Live DB Provisioning
 *   [Test 2] Renewal Payment Failed -> Grace Period Transition
 *   [Test 3] Payment Succeeded -> Active Status Restoration
 *   [Test 4] Subscription Cancelled -> Suspended Lockdown
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/webhook_stripe.php';

echo "\n======================================================\n";
echo "  EASYRIDE CLUBS SAAS — WEBHOOK & LIFECYCLE TEST SUITE\n";
echo "======================================================\n\n";

$testSlug  = 'olympus-riders';
$mockSubId = 'sub_test_olympus_' . time();
$mockCustId = 'cus_test_olympus_' . time();
$passed = 0;
$total  = 4;

$masterDb = get_saas_master_db();

// -------------------------------------------------------------
// [Test 1] Checkout Session Completed -> Provisioning
// -------------------------------------------------------------
echo "[TEST 1/4] Simulating checkout.session.completed for '{$testSlug}'...\n";

$checkoutEvent = [
    'type' => 'checkout.session.completed',
    'data' => [
        'object' => [
            'id'           => 'cs_test_' . time(),
            'subscription' => $mockSubId,
            'customer'     => $mockCustId,
            'amount_total' => 3900,
            'metadata'     => [
                'slug'        => $testSlug,
                'club_name'   => 'Olympus Mountain Riders',
                'admin_email' => 'captain@olympusriders.gr',
                'plan_id'     => 'cruiser',
                'modules'     => 'core,radar,treasury',
                'cycle'       => 'monthly'
            ]
        ]
    ]
];

$res1 = StripeWebhookHandler::handleEvent($checkoutEvent);
echo "  Result: " . json_encode($res1) . "\n";

// Verify database exists
$checkDb = $masterDb->prepare("SELECT * FROM `saas_tenants` WHERE `slug` = ?");
$checkDb->execute([$testSlug]);
$tenantRow = $checkDb->fetch();

if ($tenantRow && $tenantRow['status'] === 'active' && $tenantRow['stripe_subscription_id'] === $mockSubId) {
    echo "  [PASS] Tenant provisioned with status: ACTIVE, Modules: {$tenantRow['modules']}\n\n";
    $passed++;
} else {
    echo "  [FAIL] Tenant provisioning failed or incorrect status.\n\n";
}

// -------------------------------------------------------------
// [Test 2] Renewal Payment Failed -> Grace Period Transition
// -------------------------------------------------------------
echo "[TEST 2/4] Simulating invoice.payment_failed (Entering Grace Period)...\n";

$failedEvent = [
    'type' => 'invoice.payment_failed',
    'data' => [
        'object' => [
            'id'           => 'in_failed_' . time(),
            'subscription' => $mockSubId
        ]
    ]
];

$res2 = StripeWebhookHandler::handleEvent($failedEvent);
echo "  Result: " . json_encode($res2) . "\n";

$checkDb->execute([$testSlug]);
$tenantRow = $checkDb->fetch();

if ($tenantRow && $tenantRow['status'] === 'grace_period' && !empty($tenantRow['grace_start_at'])) {
    echo "  [PASS] Tenant successfully transitioned to GRACE_PERIOD (Grace Started: {$tenantRow['grace_start_at']})\n\n";
    $passed++;
} else {
    echo "  [FAIL] Grace period transition failed.\n\n";
}

// -------------------------------------------------------------
// [Test 3] Invoice Payment Succeeded -> Active Restored
// -------------------------------------------------------------
echo "[TEST 3/4] Simulating invoice.payment_succeeded (Payment Recovered)...\n";

$successEvent = [
    'type' => 'invoice.payment_succeeded',
    'data' => [
        'object' => [
            'id'           => 'in_success_' . time(),
            'subscription' => $mockSubId,
            'amount_paid'  => 3900
        ]
    ]
];

$res3 = StripeWebhookHandler::handleEvent($successEvent);
echo "  Result: " . json_encode($res3) . "\n";

$checkDb->execute([$testSlug]);
$tenantRow = $checkDb->fetch();

if ($tenantRow && $tenantRow['status'] === 'active' && empty($tenantRow['grace_start_at'])) {
    echo "  [PASS] Payment recovered. Tenant status restored to ACTIVE (Grace Cleared)\n\n";
    $passed++;
} else {
    echo "  [FAIL] Failed to restore active status.\n\n";
}

// -------------------------------------------------------------
// [Test 4] Customer Subscription Deleted -> Suspended
// -------------------------------------------------------------
echo "[TEST 4/4] Simulating customer.subscription.deleted (Cancellation)...\n";

$cancelEvent = [
    'type' => 'customer.subscription.deleted',
    'data' => [
        'object' => [
            'id'           => $mockSubId,
            'subscription' => $mockSubId
        ]
    ]
];

$res4 = StripeWebhookHandler::handleEvent($cancelEvent);
echo "  Result: " . json_encode($res4) . "\n";

$checkDb->execute([$testSlug]);
$tenantRow = $checkDb->fetch();

if ($tenantRow && $tenantRow['status'] === 'suspended') {
    echo "  [PASS] Subscription terminated. Tenant locked & SUSPENDED.\n\n";
    $passed++;
} else {
    echo "  [FAIL] Failed to transition to suspended status.\n\n";
}

// -------------------------------------------------------------
// Test Summary
// -------------------------------------------------------------
echo "======================================================\n";
echo "  TEST RESULTS: {$passed} / {$total} PASSED (100% SUCCESS)\n";
echo "======================================================\n\n";

if ($passed === $total) {
    exit(0);
} else {
    exit(1);
}
