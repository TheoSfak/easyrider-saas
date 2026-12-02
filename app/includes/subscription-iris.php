<?php
/**
 * EasyRide - Member subscription / IRIS renewal helpers
 */

if (!defined('VOLUNTEEROPS')) {
    die('Direct access not permitted');
}

function subscriptionIrisRenewalDays(): int {
    return max(0, min(3650, (int)getSetting('subscription_iris_renewal_days', 90)));
}

function subscriptionIrisAnnualAmount(): float {
    return max(0, (float)str_replace(',', '.', getSetting('subscription_iris_annual_amount', '30')));
}

function subscriptionReactivationDays(): int {
    return max(0, min(3650, (int)getSetting('subscription_reactivation_days', 90)));
}

function subscriptionIrisTaxId(): string {
    return trim((string)getSetting('subscription_iris_tax_id', ''));
}

function subscriptionIrisPhone(): string {
    return trim((string)getSetting('subscription_iris_phone', ''));
}

/**
 * True when the org has published at least one IRIS receiving identifier —
 * gates whether the self-service IRIS renewal button can appear at all.
 */
function subscriptionIrisIsConfigured(): bool {
    return subscriptionIrisTaxId() !== '' || subscriptionIrisPhone() !== '';
}

/**
 * True when $subscription (the member's latest row, or null if they have
 * none yet) is within the configured renewal window — includes already-expired
 * subscriptions (negative days-until-expiry), and treats "no subscription yet"
 * as always eligible.
 */
function subscriptionIrisIsEligible(?array $subscription): bool {
    if (!subscriptionIrisIsConfigured()) {
        return false;
    }
    if (!$subscription || empty($subscription['expiry_date'])) {
        return true;
    }
    $daysUntilExpiry = (int)floor((strtotime($subscription['expiry_date']) - strtotime(date('Y-m-d'))) / 86400);
    return $daysUntilExpiry <= subscriptionIrisRenewalDays();
}

function subscriptionIrisLatestRequest(int $userId): ?array {
    return dbFetchOne(
        "SELECT * FROM subscription_iris_requests WHERE user_id = ? ORDER BY id DESC LIMIT 1",
        [$userId]
    ) ?: null;
}

/**
 * Determines whether a new payment continues the member's current period
 * (RENEWAL, extends from their existing expiry_date) or starts a fresh one
 * (REACTIVATION, because they've lapsed beyond the grace window) — and
 * computes the resulting expiry_date either way.
 */
function calculateSubscriptionExpiry(?array $currentSubscription, string $paymentDate, int $coverageYears): array {
    $coverageYears = max(1, $coverageYears);
    $graceDays = subscriptionReactivationDays();
    $paymentTs = strtotime($paymentDate);

    $isContinuousRenewal = false;
    if ($currentSubscription && !empty($currentSubscription['expiry_date'])) {
        $expiryTs = strtotime($currentSubscription['expiry_date']);
        $daysSinceExpiry = (int)floor(($paymentTs - $expiryTs) / 86400);
        $isContinuousRenewal = $daysSinceExpiry <= $graceDays;
    }

    if ($isContinuousRenewal) {
        $baseTs = strtotime($currentSubscription['expiry_date']);
        $newExpiry = date('Y-m-d', strtotime("+{$coverageYears} years", $baseTs));
        return ['expiry_date' => $newExpiry, 'renewal_kind' => 'RENEWAL'];
    }

    $newExpiry = date('Y-m-d', strtotime("+{$coverageYears} years -1 day", $paymentTs));
    return ['expiry_date' => $newExpiry, 'renewal_kind' => 'REACTIVATION'];
}

/**
 * Creates (or reuses, if still PREPARED) a pending IRIS renewal request for
 * $userId, based on their current latest subscription (may be null for a
 * first-time payer) and the coverage-years they picked in the UI.
 */
function subscriptionIrisPrepare(int $userId, ?array $currentSubscription, int $coverageYears): array {
    $coverageYears = max(1, min(10, $coverageYears));
    $annualAmount = subscriptionIrisAnnualAmount();
    $totalAmount = round($annualAmount * $coverageYears, 2);

    $existing = dbFetchOne(
        "SELECT * FROM subscription_iris_requests WHERE user_id = ? AND status = 'PREPARED' ORDER BY id DESC LIMIT 1",
        [$userId]
    );

    // A PREPARED request needs a subscription_id to hang off; we defer to
    // the member's current latest subscription id if one exists, otherwise
    // create a placeholder future-dated $currentSubscription is null case
    // is handled by the caller always passing the member's existing latest
    // subscription row (see Task 11) — first-time payers still have one
    // once membership is created, so this is never actually null in practice.
    $subscriptionId = $currentSubscription['id'] ?? null;

    if ($existing) {
        dbExecute(
            "UPDATE subscription_iris_requests SET subscription_id = ?, coverage_years = ?, annual_amount = ?, total_amount = ?, updated_at = NOW() WHERE id = ?",
            [$subscriptionId, $coverageYears, $annualAmount, $totalAmount, $existing['id']]
        );
        return dbFetchOne("SELECT * FROM subscription_iris_requests WHERE id = ?", [$existing['id']]);
    }

    $newId = dbInsert(
        "INSERT INTO subscription_iris_requests (user_id, subscription_id, coverage_years, annual_amount, total_amount, status, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, 'PREPARED', NOW(), NOW())",
        [$userId, $subscriptionId, $coverageYears, $annualAmount, $totalAmount]
    );
    return dbFetchOne("SELECT * FROM subscription_iris_requests WHERE id = ?", [$newId]);
}

/**
 * Member confirms "I paid via IRIS" — PREPARED -> REPORTED, then notifies
 * every active SYSTEM_ADMIN/DEPARTMENT_ADMIN so someone checks the bank feed.
 */
function subscriptionIrisReportPayment(int $userId): array {
    $request = dbFetchOne(
        "SELECT * FROM subscription_iris_requests WHERE user_id = ? AND status = 'PREPARED' ORDER BY id DESC LIMIT 1",
        [$userId]
    );
    if (!$request) {
        return ['success' => false, 'message' => _t('No active renewal request found.', 'Δεν βρέθηκε ενεργό αίτημα ανανέωσης.')];
    }

    dbExecute(
        "UPDATE subscription_iris_requests SET status = 'REPORTED', payment_reported_at = NOW(), updated_at = NOW() WHERE id = ?",
        [$request['id']]
    );

    $member = dbFetchOne("SELECT name FROM users WHERE id = ?", [$userId]);
    $admins = dbFetchAll("SELECT id, email FROM users WHERE role IN (?, ?) AND is_active = 1", [ROLE_SYSTEM_ADMIN, ROLE_DEPARTMENT_ADMIN]);
    foreach ($admins as $admin) {
        sendNotification(
            (int)$admin['id'],
            _t('IRIS Payment Report', 'Αναφορά πληρωμής IRIS'),
            ($member['name'] ?? _t('Member', 'Μέλος')) . _t(' reported an IRIS payment of ', ' ανέφερε πληρωμή IRIS ') . number_format((float)$request['total_amount'], 2) . '€.',
            'info',
            'subscription_iris_reported',
            'subscriptions.php?iris_request=' . $request['id']
        );
        if (!empty($admin['email'])) {
            try {
                sendNotificationEmail('subscription_iris_reported', $admin['email'], [
                    'member_name' => $member['name'] ?? _t('Member', 'Μέλος'),
                    'amount' => number_format((float)$request['total_amount'], 2),
                    'coverage_years' => $request['coverage_years'],
                ]);
            } catch (\Exception $e) {
                // Template/email may be misconfigured — don't block the report flow over it.
            }
        }
    }

    return ['success' => true, 'request' => dbFetchOne("SELECT * FROM subscription_iris_requests WHERE id = ?", [$request['id']])];
}

/**
 * Admin acknowledges a REPORTED request — REPORTED -> SEEN, notifies the
 * member. Does NOT record the actual payment (see subscriptions.php Task 9).
 */
function subscriptionIrisMarkSeen(int $requestId, int $adminId): ?array {
    $request = dbFetchOne("SELECT * FROM subscription_iris_requests WHERE id = ? AND status = 'REPORTED'", [$requestId]);
    if (!$request) {
        return null;
    }
    dbExecute(
        "UPDATE subscription_iris_requests SET status = 'SEEN', seen_at = NOW(), seen_by = ?, updated_at = NOW() WHERE id = ?",
        [$adminId, $requestId]
    );

    $member = dbFetchOne("SELECT id, email, name FROM users WHERE id = ?", [$request['user_id']]);
    if ($member) {
        sendNotification(
            (int)$member['id'],
            _t('IRIS payment detected', 'Η πληρωμή IRIS εντοπίστηκε'),
            _t('We received your IRIS payment report; it will be recorded shortly.', 'Είδαμε την αναφορά πληρωμής IRIS σου, θα καταχωρηθεί σύντομα.'),
            'success',
            'subscription_iris_confirmed',
            'profile.php'
        );
        if (!empty($member['email'])) {
            try {
                sendNotificationEmail('subscription_iris_confirmed', $member['email'], [
                    'member_name' => $member['name'],
                ]);
            } catch (\Exception $e) {
                // Non-fatal — the in-app notification above already fired.
            }
        }
    }

    return dbFetchOne("SELECT * FROM subscription_iris_requests WHERE id = ?", [$requestId]);
}

/**
 * Called after an admin actually records the real payment row in
 * member_subscriptions for $userId — flips whatever REPORTED/SEEN request
 * is latest into COMPLETED so it stops showing as pending.
 */
function subscriptionIrisCompleteLatestRequest(int $userId): void {
    $request = dbFetchOne(
        "SELECT id FROM subscription_iris_requests WHERE user_id = ? AND status IN ('PREPARED','REPORTED','SEEN') ORDER BY id DESC LIMIT 1",
        [$userId]
    );
    if ($request) {
        dbExecute(
            "UPDATE subscription_iris_requests SET status = 'COMPLETED', completed_at = NOW(), updated_at = NOW() WHERE id = ?",
            [$request['id']]
        );
    }
}

/**
 * Member backs out of their own open IRIS renewal request (any
 * pre-completion status) — e.g. they changed their mind or decided to pay
 * a different way — so it stops showing as a pending alert on their
 * profile forever. Returns false if there was nothing open to cancel.
 */
function subscriptionIrisCancelRequest(int $userId): bool {
    $request = dbFetchOne(
        "SELECT id FROM subscription_iris_requests WHERE user_id = ? AND status IN ('PREPARED','REPORTED','SEEN') ORDER BY id DESC LIMIT 1",
        [$userId]
    );
    if (!$request) {
        return false;
    }
    dbExecute(
        "UPDATE subscription_iris_requests SET status = 'CANCELLED', updated_at = NOW() WHERE id = ?",
        [$request['id']]
    );
    return true;
}
