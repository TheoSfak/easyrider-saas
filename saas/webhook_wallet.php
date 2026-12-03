<?php
/**
 * EasyRide Clubs SaaS — Apple Pay & Google Pay Digital Wallet Settlement Engine
 *
 * Processes tokenized cryptogram payment approvals from:
 *   - Apple Pay (FaceID / TouchID Secure Enclave)
 *   - Google Pay (Google Wallet Android / Web)
 *
 * 100% Pure PHP & Native MySQL (MariaDB/PDO) — Zero External Frameworks.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/provision_tenant.php';
require_once __DIR__ . '/payments.php';

class DigitalWalletWebhookHandler {

    public static function processWalletAuthorization(array $payload): array {
        $gateway = strtolower(trim($payload['gateway'] ?? ''));
        if (!in_array($gateway, ['apple_pay', 'google_pay'], true)) {
            throw new InvalidArgumentException("Invalid digital wallet gateway. Must be apple_pay or google_pay.");
        }

        $meta = $payload['metadata'] ?? [];
        if (is_string($meta)) {
            $meta = json_decode($meta, true) ?: [];
        }

        $slug = preg_replace('/[^a-z0-9-]/', '', strtolower($meta['slug'] ?? ($payload['slug'] ?? '')));
        if (empty($slug)) {
            throw new InvalidArgumentException("Tenant slug is required for digital wallet activation.");
        }

        $meta['slug']        = $slug;
        $meta['club_name']   = trim($meta['club_name'] ?? ($payload['club_name'] ?? ucfirst($slug) . " Club"));
        $meta['admin_email'] = trim($meta['admin_email'] ?? ($payload['admin_email'] ?? "admin@{$slug}." . SAAS_ROOT_DOMAIN));
        $meta['plan_id']     = trim($meta['plan_id'] ?? ($payload['plan_id'] ?? 'cruiser'));

        $tokenId = $payload['token_id'] ?? ($payload['session_id'] ?? (($gateway === 'apple_pay' ? 'AP-' : 'GP-') . strtoupper(bin2hex(random_bytes(6)))));
        $amountCents = (int)($payload['amount_cents'] ?? round((float)($payload['amount_eur'] ?? 39.00) * 100));

        $provisionResult = saas_complete_provision_and_login($meta, $gateway, $amountCents, (string)$tokenId);
        $gatewayTitle = $gateway === 'apple_pay' ? 'Apple Pay (FaceID/TouchID)' : 'Google Pay (1-Click Wallet)';

        return [
            'status'          => 'success',
            'gateway'         => $gateway,
            'gateway_title'   => $gatewayTitle,
            'tenant_slug'     => $slug,
            'token_id'        => $tokenId,
            'instance_url'    => $provisionResult['url'],
            'club_href'       => $provisionResult['club_href'],
            'magic_login_url' => $provisionResult['magic_login_url'],
            'admin_temp_pass' => $provisionResult['admin_temp_pass'],
            'amount_eur'      => $provisionResult['amount_eur'],
            'message'         => "Payment successfully verified via {$gatewayTitle}. Club vault provisioned and active!"
        ];
    }
}

// Direct Webhook HTTP Execution
if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $rawInput = file_get_contents('php://input');
    $payload  = json_decode($rawInput, true) ?: $_POST;

    // Digital wallet direct browser simulation is allowed strictly on localhost dev unless verified by a real processor token/HMAC
    if (!saas_is_local_dev()) {
        $sigHeader = (string)($_SERVER['HTTP_X_WALLET_SIGNATURE'] ?? '');
        $walletSecret = trim((string)get_saas_setting('stripe_webhook_secret', ''));
        $validSig = ($walletSecret !== '' && !str_contains($walletSecret, '...') && !str_contains($walletSecret, 'mock')
            && $sigHeader !== '' && hash_equals(hash_hmac('sha256', (string)$rawInput, $walletSecret), $sigHeader));
        if (!$validSig) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Digital wallet direct authorization requires gateway verification.']);
            exit;
        }
    }

    try {
        $result = DigitalWalletWebhookHandler::processWalletAuthorization($payload);
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
}
