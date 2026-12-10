<?php
/**
 * EasyRide Clubs SaaS — Payment Gateways & Digital Wallets
 * Pure PHP & Native MySQL
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

// PayPal Settings
$paypalEnabled      = (($settings['paypal_enabled'] ?? '0') === '1');
$paypalMode         = (($settings['paypal_mode'] ?? 'sandbox') === 'live') ? 'live' : 'sandbox';
$paypalCurrency     = strtoupper((string)($settings['paypal_currency'] ?? 'EUR'));
$paypalClientId     = (string)($settings['paypal_client_id'] ?? '');
$paypalClientSecret = (string)($settings['paypal_client_secret'] ?? '');
$paypalWebhookId    = (string)($settings['paypal_webhook_id'] ?? '');

// Apple Pay & Google Pay Digital Wallets
$applePayEnabled     = (($settings['apple_pay_enabled'] ?? '0') === '1');
$applePayMerchantId  = (string)($settings['apple_pay_merchant_id'] ?? '');
$applePayDisplayName = (string)($settings['apple_pay_display_name'] ?? 'EasyRide Motorcycle Clubs');

$gpayEnabled      = (($settings['google_pay_enabled'] ?? '0') === '1');
$gpayEnv          = (($settings['google_pay_environment'] ?? 'TEST') === 'PRODUCTION') ? 'PRODUCTION' : 'TEST';
$gpayMerchantName = (string)($settings['google_pay_merchant_name'] ?? 'EasyRide Clubs');
$gpayMerchantId   = (string)($settings['google_pay_merchant_id'] ?? '');

// Stripe, Bank Deposit (SEPA / IBAN) & Greek IRIS
$stripeEnabled  = (($settings['stripe_enabled'] ?? '0') === '1');
$stripeMode     = (($settings['stripe_mode'] ?? 'test') === 'live') ? 'live' : 'test';
$stripePubKey   = (string)($settings['stripe_publishable_key'] ?? '');
$stripeSecKey   = (string)($settings['stripe_secret_key'] ?? '');
$stripeWhSecret = (string)($settings['stripe_webhook_secret'] ?? '');

$bankEnabled = (($settings['bank_deposit_enabled'] ?? '0') === '1');
$bankHolder  = (string)($settings['bank_account_holder'] ?? 'EasyRide Clubs SaaS');
$bankName    = (string)($settings['bank_name'] ?? '');
$bankIban    = (string)($settings['bank_iban'] ?? '');
$bankBic     = (string)($settings['bank_bic'] ?? '');

$irisEnabled       = (($settings['iris_enabled'] ?? '0') === '1');
$irisMerchantId    = (string)($settings['iris_merchant_id'] ?? '');
$irisRecipientName = (string)($settings['iris_recipient_name'] ?? 'EasyRide Clubs SaaS');

$pageTitle = 'Gateways & Wallets';
$pageSubtitle = 'Configure PayPal, Apple Pay, Google Pay, Stripe Checkout, SEPA Bank Deposit & Greek IRIS';
$activeNav = 'gateways';
$sectionPills = [
    ['href' => '#gateways',    'icon' => '🅿️', 'label' => 'PayPal (' . ($paypalEnabled ? 'ON' : 'OFF') . ')'],
    ['href' => '#wallets',     'icon' => '🍎', 'label' => 'Apple Pay & Google Pay'],
    ['href' => '#stripe-bank', 'icon' => '💳', 'label' => 'Stripe, Bank IBAN & IRIS'],
];

require __DIR__ . '/includes/layout_start.php';
?>

<!-- Gateway Live Availability Summary -->
<section class="data-card" style="margin-bottom:26px; padding:16px 22px;">
  <div style="font-size:0.78rem; text-transform:uppercase; color:var(--text-dim); font-weight:700; margin-bottom:10px;">Active Storefront Checkout Methods</div>
  <div style="display:flex; flex-wrap:wrap; gap:10px;">
    <span class="badge <?= $paypalEnabled ? 'badge-active' : 'badge-suspended' ?>">🅿️ PayPal: <?= $paypalEnabled ? strtoupper($paypalMode) : 'OFF' ?></span>
    <span class="badge <?= $stripeEnabled ? 'badge-active' : 'badge-suspended' ?>">💳 Stripe: <?= $stripeEnabled ? strtoupper($stripeMode) : 'OFF' ?></span>
    <span class="badge <?= $applePayEnabled ? 'badge-active' : 'badge-suspended' ?>">🍎 Apple Pay: <?= $applePayEnabled ? 'ON' : 'OFF' ?></span>
    <span class="badge <?= $gpayEnabled ? 'badge-active' : 'badge-suspended' ?>">🌐 Google Pay: <?= $gpayEnabled ? $gpayEnv : 'OFF' ?></span>
    <span class="badge <?= $bankEnabled ? 'badge-active' : 'badge-suspended' ?>">🏦 SEPA Bank IBAN: <?= $bankEnabled ? 'ON' : 'OFF' ?></span>
    <span class="badge <?= $irisEnabled ? 'badge-active' : 'badge-suspended' ?>">🇬🇷 Greek IRIS: <?= $irisEnabled ? 'ON' : 'OFF' ?></span>
  </div>
</section>

<!-- Master Payment Gateway Configuration: PayPal -->
<section class="data-card" id="gateways" style="margin-bottom:28px;">
  <div class="data-header" style="background:linear-gradient(90deg, rgba(0, 48, 135, 0.28) 0%, rgba(0, 121, 193, 0.18) 50%, rgba(20, 24, 33, 0.95) 100%);">
    <div style="display:flex; align-items:center; gap:14px;">
      <div style="width:42px; height:42px; border-radius:10px; background:linear-gradient(135deg, #003087 0%, #0079c1 100%); display:flex; align-items:center; justify-content:center; font-size:1.4rem; box-shadow:0 4px 12px rgba(0,121,193,0.35);">
        🅿️
      </div>
      <div>
        <div class="data-title" style="color:#f8fafc; display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
          PayPal Gateway Settings
          <span id="badgePayPalStatus" class="status-badge <?= $paypalEnabled ? 'badge-active' : 'badge-suspended' ?>" style="font-size:0.72rem; padding:3px 10px;">
            <?= $paypalEnabled ? 'LIVE &amp; ACTIVE' : 'DISABLED' ?>
          </span>
          <span id="badgePayPalMode" class="status-badge" style="font-size:0.72rem; padding:3px 10px; background:rgba(0,121,193,0.22); color:#38bdf8; border:1px solid rgba(56,189,248,0.45);">
            <?= strtoupper($paypalMode) ?>
          </span>
        </div>
        <div style="font-size:0.82rem; color:var(--text-dim); margin-top:2px;">
          Manage global PayPal express subscriptions, REST client API credentials, automated webhook listener, and currency.
        </div>
      </div>
    </div>
    <div style="display:flex; gap:10px; flex-wrap:wrap;">
      <button type="button" class="btn-admin" id="btnTestPayPal" style="border-color:#0079c1; color:#38bdf8; font-weight:600;">
        ⚡ Test OAuth Credentials
      </button>
      <button type="button" class="btn-admin btn-admin-primary" id="btnSavePayPalSettings" style="background:#0079c1; border-color:#00457c; color:#fff; font-weight:700;">
        💾 Save PayPal Settings
      </button>
    </div>
  </div>

  <div style="padding:26px;">
    <form id="paypalSettingsForm" onsubmit="return false;">
      <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:22px; margin-bottom:22px;">
        <div>
          <label style="display:block; font-size:0.84rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
            Checkout Availability
          </label>
          <div style="display:flex; align-items:center; gap:12px; background:rgba(0,0,0,0.3); border:1px solid var(--border-color); padding:10px 14px; border-radius:var(--radius-sm); min-height:45px;">
            <label style="position:relative; display:inline-block; width:44px; height:24px; margin:0; cursor:pointer;">
              <input type="checkbox" id="ppEnabled" <?= $paypalEnabled ? 'checked' : '' ?> style="opacity:0; width:0; height:0;">
              <span id="ppSliderEl" style="position:absolute; inset:0; background:<?= $paypalEnabled ? '#0079c1' : '#262c38' ?>; transition:.3s; border-radius:24px;">
                <span style="position:absolute; content:''; height:18px; width:18px; left:3px; bottom:3px; background-color:#fff; transition:.3s; border-radius:50%; transform:<?= $paypalEnabled ? 'translateX(20px)' : 'translateX(0)' ?>;" id="ppSliderThumb"></span>
              </span>
            </label>
            <span id="ppEnabledLabel" style="font-size:0.86rem; font-weight:600; color:<?= $paypalEnabled ? 'var(--success)' : 'var(--text-dim)' ?>;">
              <?= $paypalEnabled ? 'Accepting PayPal in Club Checkout' : 'Disabled (Hidden in Checkout)' ?>
            </span>
          </div>
        </div>

        <div>
          <label style="display:block; font-size:0.84rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
            PayPal Processing Environment
          </label>
          <select id="ppMode" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 14px; border-radius:var(--radius-sm); font-size:0.9rem; min-height:45px;">
            <option value="sandbox" <?= $paypalMode === 'sandbox' ? 'selected' : '' ?>>🧪 Sandbox (Mock &amp; Developer Testing)</option>
            <option value="live" <?= $paypalMode === 'live' ? 'selected' : '' ?>>🚀 Live (Real Money &amp; Production Transactions)</option>
          </select>
        </div>

        <div>
          <label style="display:block; font-size:0.84rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
            Default Transaction Currency
          </label>
          <select id="ppCurrency" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 14px; border-radius:var(--radius-sm); font-size:0.9rem; min-height:45px;">
            <option value="EUR" <?= $paypalCurrency === 'EUR' ? 'selected' : '' ?>>EUR (€) — Eurozone &amp; European MCs</option>
            <option value="USD" <?= $paypalCurrency === 'USD' ? 'selected' : '' ?>>USD ($) — United States Dollar</option>
            <option value="GBP" <?= $paypalCurrency === 'GBP' ? 'selected' : '' ?>>GBP (£) — British Pound</option>
          </select>
        </div>
      </div>

      <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(320px, 1fr)); gap:22px; margin-bottom:22px;">
        <div>
          <label style="display:block; font-size:0.84rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
            PayPal REST App Client ID
          </label>
          <input type="text" id="ppClientId" value="<?= htmlspecialchars($paypalClientId) ?>" placeholder="e.g. sb_client_id_Afj384..." style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 14px; border-radius:var(--radius-sm); font-family:monospace; font-size:0.86rem; min-height:45px;">
          <div style="font-size:0.75rem; color:var(--text-dim); margin-top:4px;">Obtained from developer.paypal.com &gt; Apps &amp; Credentials</div>
        </div>

        <div>
          <label style="display:block; font-size:0.84rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
            PayPal REST App Secret Key
          </label>
          <div style="position:relative; display:flex; align-items:center;">
            <input type="password" id="ppClientSecret" value="<?= htmlspecialchars($paypalClientSecret) ?>" placeholder="e.g. sb_secret_key_..." style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 42px 10px 14px; border-radius:var(--radius-sm); font-family:monospace; font-size:0.86rem; min-height:45px;">
            <button type="button" onclick="toggleSecretVisibility('ppClientSecret', this)" style="position:absolute; right:12px; background:none; border:none; color:var(--text-dim); cursor:pointer; font-size:1.1rem;" title="Show/Hide">👁️</button>
          </div>
          <div style="font-size:0.75rem; color:var(--text-dim); margin-top:4px;">Securely stored in master MySQL database</div>
        </div>

        <div>
          <label style="display:block; font-size:0.84rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
            PayPal Webhook ID
          </label>
          <input type="text" id="ppWebhookId" value="<?= htmlspecialchars($paypalWebhookId) ?>" placeholder="e.g. 7WH890123AB45678" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 14px; border-radius:var(--radius-sm); font-family:monospace; font-size:0.86rem; min-height:45px;">
          <div style="font-size:0.75rem; color:var(--text-dim); margin-top:4px;">Webhook endpoint ID for signature verification</div>
        </div>
      </div>

      <div style="background:#090b0e; border:1px solid rgba(0, 121, 193, 0.35); border-radius:var(--radius-sm); padding:16px 20px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:14px;">
        <div>
          <div style="font-size:0.82rem; font-weight:700; color:#38bdf8; display:flex; align-items:center; gap:6px;">
            <span>🌐</span> PayPal Instant Webhook Listener URL:
          </div>
          <code id="ppWebhookUrlDisplay" style="color:var(--text-main); font-size:0.85rem; font-family:monospace; word-break:break-all;">
            <?= htmlspecialchars((saas_is_https_request() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? SAAS_ROOT_DOMAIN) . saas_base_path() . '/saas/webhook_paypal.php') ?>
          </code>
        </div>
        <button type="button" class="btn-admin" onclick="copyWebhookUrl()" style="font-size:0.8rem; padding:8px 14px; background:rgba(0,121,193,0.15); border-color:#0079c1; color:#38bdf8;">
          📋 Copy Webhook URL
        </button>
      </div>

      <div id="ppAlertFeedback" style="display:none; margin-top:16px; padding:12px 16px; border-radius:var(--radius-sm); font-size:0.88rem; font-weight:600;"></div>
    </form>
  </div>
</section>

<!-- Master Digital Wallets Configuration: Apple Pay & Google Pay -->
<section class="data-card" id="wallets" style="margin-bottom:28px;">
  <div class="data-header" style="background:linear-gradient(90deg, rgba(255, 255, 255, 0.08) 0%, rgba(66, 133, 244, 0.15) 50%, rgba(20, 24, 33, 0.95) 100%);">
    <div style="display:flex; align-items:center; gap:14px;">
      <div style="width:42px; height:42px; border-radius:10px; background:linear-gradient(135deg, #1f2937 0%, #111827 100%); display:flex; align-items:center; justify-content:center; font-size:1.3rem; border:1px solid rgba(255,255,255,0.15); box-shadow:0 4px 12px rgba(0,0,0,0.5);">
        🍎
      </div>
      <div>
        <div class="data-title" style="color:#f8fafc; display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
          Apple Pay &amp; Google Pay Digital Wallets
          <span id="badgeAppleStatus" class="status-badge <?= $applePayEnabled ? 'badge-active' : 'badge-suspended' ?>" style="font-size:0.72rem; padding:3px 10px;">
            APPLE PAY: <?= $applePayEnabled ? 'ACTIVE' : 'OFF' ?>
          </span>
          <span id="badgeGoogleStatus" class="status-badge <?= $gpayEnabled ? 'badge-active' : 'badge-suspended' ?>" style="font-size:0.72rem; padding:3px 10px; background:rgba(66,133,244,0.22); color:#60a5fa; border:1px solid rgba(96,165,250,0.45);">
            GOOGLE PAY: <?= $gpayEnabled ? 'ACTIVE (' . $gpayEnv . ')' : 'OFF' ?>
          </span>
        </div>
        <div style="font-size:0.82rem; color:var(--text-dim); margin-top:2px;">
          Enable 1-touch FaceID, TouchID, and Google Wallet payments for instant club member provisioning.
        </div>
      </div>
    </div>
    <button type="button" class="btn-admin btn-admin-primary" id="btnSaveWalletSettings" style="background:#2563eb; border-color:#1d4ed8; color:#fff; font-weight:700;">
      💾 Save Wallet Settings
    </button>
  </div>

  <div style="padding:26px;">
    <form id="walletSettingsForm" onsubmit="return false;">
      <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(340px, 1fr)); gap:24px;">
        <div style="background:#0c0f16; border:1px solid rgba(255, 255, 255, 0.08); border-radius:var(--radius-md); padding:20px;">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; border-bottom:1px solid rgba(255,255,255,0.06); padding-bottom:12px;">
            <div style="display:flex; align-items:center; gap:8px;">
              <span style="font-size:1.3rem;">🍎</span>
              <strong style="color:#fff; font-size:1rem;">Apple Pay (iOS &amp; Safari)</strong>
            </div>
            <label style="position:relative; display:inline-block; width:44px; height:24px; margin:0; cursor:pointer;">
              <input type="checkbox" id="appleEnabled" <?= $applePayEnabled ? 'checked' : '' ?> style="opacity:0; width:0; height:0;">
              <span id="appleSliderEl" style="position:absolute; inset:0; background:<?= $applePayEnabled ? '#10b981' : '#262c38' ?>; transition:.3s; border-radius:24px;">
                <span style="position:absolute; content:''; height:18px; width:18px; left:3px; bottom:3px; background-color:#fff; transition:.3s; border-radius:50%; transform:<?= $applePayEnabled ? 'translateX(20px)' : 'translateX(0)' ?>;" id="appleSliderThumb"></span>
              </span>
            </label>
          </div>

          <div style="margin-bottom:14px;">
            <label style="display:block; font-size:0.82rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
              Apple Merchant Identifier
            </label>
            <input type="text" id="appleMerchantId" value="<?= htmlspecialchars($applePayMerchantId) ?>" placeholder="e.g. merchant.club.easyrider.saas" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:9px 12px; border-radius:var(--radius-sm); font-family:monospace; font-size:0.85rem;">
            <div style="font-size:0.75rem; color:var(--text-dim); margin-top:4px;">Registered at developer.apple.com &gt; Identifiers &gt; Merchant IDs</div>
          </div>

          <div style="margin-bottom:14px;">
            <label style="display:block; font-size:0.82rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
              Apple Wallet Display Name
            </label>
            <input type="text" id="appleDisplayName" value="<?= htmlspecialchars($applePayDisplayName) ?>" placeholder="EasyRide Motorcycle Clubs" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:9px 12px; border-radius:var(--radius-sm); font-size:0.85rem;">
            <div style="font-size:0.75rem; color:var(--text-dim); margin-top:4px;">Appears on member FaceID / TouchID payment sheet</div>
          </div>

          <div style="background:rgba(255,255,255,0.03); border:1px solid rgba(255,255,255,0.06); border-radius:var(--radius-sm); padding:10px 14px; font-size:0.78rem; color:var(--text-dim);">
            🍏 <strong>Domain Association:</strong> Ready for HTTPS production domain verification.
          </div>
        </div>

        <div style="background:#0c0f16; border:1px solid rgba(66, 133, 244, 0.25); border-radius:var(--radius-md); padding:20px;">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; border-bottom:1px solid rgba(255,255,255,0.06); padding-bottom:12px;">
            <div style="display:flex; align-items:center; gap:8px;">
              <span style="font-size:1.3rem;">🌐</span>
              <strong style="color:#fff; font-size:1rem;">Google Pay (Android &amp; Chrome)</strong>
            </div>
            <label style="position:relative; display:inline-block; width:44px; height:24px; margin:0; cursor:pointer;">
              <input type="checkbox" id="gpayEnabled" <?= $gpayEnabled ? 'checked' : '' ?> style="opacity:0; width:0; height:0;">
              <span id="gpaySliderEl" style="position:absolute; inset:0; background:<?= $gpayEnabled ? '#3b82f6' : '#262c38' ?>; transition:.3s; border-radius:24px;">
                <span style="position:absolute; content:''; height:18px; width:18px; left:3px; bottom:3px; background-color:#fff; transition:.3s; border-radius:50%; transform:<?= $gpayEnabled ? 'translateX(20px)' : 'translateX(0)' ?>;" id="gpaySliderThumb"></span>
              </span>
            </label>
          </div>

          <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px;">
            <div>
              <label style="display:block; font-size:0.82rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
                Environment
              </label>
              <select id="gpayEnvironment" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:9px 12px; border-radius:var(--radius-sm); font-size:0.85rem;">
                <option value="TEST" <?= $gpayEnv === 'TEST' ? 'selected' : '' ?>>TEST (Sandbox)</option>
                <option value="PRODUCTION" <?= $gpayEnv === 'PRODUCTION' ? 'selected' : '' ?>>PRODUCTION (Live)</option>
              </select>
            </div>
            <div>
              <label style="display:block; font-size:0.82rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
                Merchant Name
              </label>
              <input type="text" id="gpayMerchantName" value="<?= htmlspecialchars($gpayMerchantName) ?>" placeholder="EasyRide Clubs" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:9px 12px; border-radius:var(--radius-sm); font-size:0.85rem;">
            </div>
          </div>

          <div style="margin-bottom:14px;">
            <label style="display:block; font-size:0.82rem; font-weight:700; color:var(--text-main); margin-bottom:6px;">
              Google Pay Merchant ID
            </label>
            <input type="text" id="gpayMerchantId" value="<?= htmlspecialchars($gpayMerchantId) ?>" placeholder="e.g. BCR2DN4TXEXAMPLE" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:9px 12px; border-radius:var(--radius-sm); font-family:monospace; font-size:0.85rem;">
            <div style="font-size:0.75rem; color:var(--text-dim); margin-top:4px;">Obtained from pay.google.com/business/console</div>
          </div>

          <div style="background:rgba(66,133,244,0.06); border:1px solid rgba(66,133,244,0.18); border-radius:var(--radius-sm); padding:10px 14px; font-size:0.78rem; color:#93c5fd;">
            ⚡ <strong>Google Pay API:</strong> Supports Visa, Mastercard, AMEX &amp; Discover tokenized cryptograms.
          </div>
        </div>
      </div>

      <div id="walletAlertFeedback" style="display:none; margin-top:18px; padding:12px 16px; border-radius:var(--radius-sm); font-size:0.88rem; font-weight:600;"></div>
    </form>
  </div>
</section>

<!-- Stripe, Bank Deposit (IBAN) & Greek IRIS Configuration -->
<section class="data-card" id="stripe-bank">
  <div class="data-header">
    <div>
      <div class="data-title">💳 Stripe Checkout, 🏦 Bank Deposit (IBAN) &amp; 🇬🇷 Greek IRIS</div>
      <div style="font-size:0.8rem; color:var(--text-dim);">Configure live Stripe API keys (with webhook verification), SEPA Bank Deposit IBAN, and Greek IRIS QR merchant details.</div>
    </div>
    <button type="button" class="btn-admin btn-admin-primary" id="btnSaveStripeBank">💾 Save Stripe, Bank &amp; IRIS</button>
  </div>
  <div style="padding:24px; display:grid; grid-template-columns:repeat(auto-fit, minmax(300px, 1fr)); gap:22px;">
    <div style="background:#0c0f16; border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:18px;">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
        <strong style="color:#fff;">💳 Stripe Gateway</strong>
        <label style="font-size:0.82rem;"><input type="checkbox" id="stEnabled" <?= $stripeEnabled ? 'checked' : '' ?>> Enabled</label>
      </div>
      <div style="display:grid; gap:10px;">
        <div>
          <label style="font-size:0.75rem; color:var(--text-dim);">Mode</label>
          <select id="stMode" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;">
            <option value="test" <?= $stripeMode === 'test' ? 'selected' : '' ?>>Test Mode (sk_test_...)</option>
            <option value="live" <?= $stripeMode === 'live' ? 'selected' : '' ?>>Live Production (sk_live_...)</option>
          </select>
        </div>
        <div><label style="font-size:0.75rem; color:var(--text-dim);">Publishable Key</label><input id="stPubKey" value="<?= htmlspecialchars($stripePubKey) ?>" placeholder="pk_test_..." style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px; font-family:monospace; font-size:0.82rem;"></div>
        <div><label style="font-size:0.75rem; color:var(--text-dim);">Secret Key</label><input id="stSecKey" type="password" value="<?= htmlspecialchars($stripeSecKey) ?>" placeholder="sk_test_..." style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px; font-family:monospace; font-size:0.82rem;"></div>
        <div><label style="font-size:0.75rem; color:var(--text-dim);">Webhook Signing Secret</label><input id="stWhSecret" type="password" value="<?= htmlspecialchars($stripeWhSecret) ?>" placeholder="whsec_..." style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px; font-family:monospace; font-size:0.82rem;"></div>
        <div style="background:#090b0e; border:1px solid rgba(255,255,255,0.08); border-radius:6px; padding:8px 10px; font-size:0.76rem; color:var(--text-dim);">
          Webhook URL: <code style="color:#f59e0b; word-break:break-all;"><?= htmlspecialchars((saas_is_https_request() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? SAAS_ROOT_DOMAIN) . saas_base_path() . '/saas/webhook_stripe.php') ?></code>
        </div>
      </div>
    </div>

    <div style="background:#0c0f16; border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:18px;">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
        <strong style="color:#fff;">🏦 Bank Deposit (SEPA / IBAN)</strong>
        <label style="font-size:0.82rem;"><input type="checkbox" id="bkEnabled" <?= $bankEnabled ? 'checked' : '' ?>> Enabled</label>
      </div>
      <div style="display:grid; gap:10px;">
        <div><label style="font-size:0.75rem; color:var(--text-dim);">Beneficiary / Account Holder</label><input id="bkHolder" value="<?= htmlspecialchars($bankHolder) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:var(--text-dim);">Bank Name</label><input id="bkName" value="<?= htmlspecialchars($bankName) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.75rem; color:var(--text-dim);">IBAN</label><input id="bkIban" value="<?= htmlspecialchars($bankIban) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px; font-family:monospace;"></div>
        <div><label style="font-size:0.75rem; color:var(--text-dim);">BIC / SWIFT</label><input id="bkBic" value="<?= htmlspecialchars($bankBic) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px; font-family:monospace;"></div>
      </div>
    </div>

    <div style="background:#0c0f16; border:1px solid rgba(56,189,248,0.22); border-radius:12px; padding:18px;">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
        <strong style="color:#fff;">🇬🇷 Greek IRIS Payments</strong>
        <label style="font-size:0.82rem;"><input type="checkbox" id="irisEnabled" <?= $irisEnabled ? 'checked' : '' ?>> Enabled</label>
      </div>
      <div style="display:grid; gap:10px;">
        <div><label style="font-size:0.75rem; color:var(--text-dim);">IRIS Merchant ID / AFM / Mobile</label><input id="irisMerchantId" value="<?= htmlspecialchars($irisMerchantId) ?>" placeholder="e.g. AFM or Business IRIS ID" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px; font-family:monospace;"></div>
        <div><label style="font-size:0.75rem; color:var(--text-dim);">IRIS Beneficiary Name</label><input id="irisRecipientName" value="<?= htmlspecialchars($irisRecipientName) ?>" placeholder="EasyRide Clubs SaaS" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;"></div>
        <div style="font-size:0.76rem; color:var(--text-dim); line-height:1.45;">Used for Greek IRIS QR checkout orders queued under <a href="billing.php#pending-orders" style="color:#38bdf8;">Billing &amp; Invoices</a> for approval.</div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
