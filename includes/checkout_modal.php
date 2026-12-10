<?php
/**
 * EasyRide Clubs SaaS — Shared Provisioning & Checkout Modal Component
 */
require_once __DIR__ . '/../saas/config.php';
require_once __DIR__ . '/../saas/catalog.php';
require_once __DIR__ . '/../saas/payments.php';
$modalRootDomain = defined('SAAS_ROOT_DOMAIN') ? SAAS_ROOT_DOMAIN : 'theeasyride.eu';
$modalPackages = saas_get_packages(true);
$modalGpsTiers = saas_get_gps_tiers(true);
$modalScale    = saas_get_member_scale_config();
$modalIsEl     = (function_exists('site_lang') && site_lang() === 'el');

$modalIsLocalDev = saas_is_local_dev();
$modalGateways   = [];
if (get_saas_setting('stripe_enabled', '1') === '1' && ($modalIsLocalDev || saas_stripe_has_live_key())) {
    $modalGateways['stripe'] = '💳 Stripe (' . ($modalIsEl ? 'Κάρτες, Apple Pay & Google Pay' : 'Cards, Apple Pay & Google Pay') . ')';
}
if (get_saas_setting('paypal_enabled', '1') === '1' && ($modalIsLocalDev || saas_paypal_has_live_creds())) {
    $modalGateways['paypal'] = '🅿️ PayPal (' . ($modalIsEl ? 'Κάρτες / Λογαριασμός' : 'Express / Cards') . ')';
}
if ($modalIsLocalDev && get_saas_setting('apple_pay_enabled', '1') === '1') {
    $modalGateways['apple_pay'] = '🍎 Apple Pay (' . ($modalIsEl ? 'Άμεσα' : 'Instant') . ')';
}
if ($modalIsLocalDev && get_saas_setting('google_pay_enabled', '1') === '1') {
    $modalGateways['google_pay'] = '🌐 Google Pay (Wallet)';
}
if (get_saas_setting('bank_deposit_enabled', '1') === '1' && ($modalIsLocalDev || trim((string)get_saas_setting('bank_iban', '')) !== '')) {
    $modalGateways['bank_deposit'] = '🏦 ' . ($modalIsEl ? 'Τραπεζική Κατάθεση (IBAN)' : 'Bank Deposit (IBAN)');
}
if ($modalIsEl && get_saas_setting('iris_enabled', '1') === '1' && ($modalIsLocalDev || trim((string)get_saas_setting('iris_merchant_id', '')) !== '')) {
    $modalGateways['iris'] = '🇬🇷 Ελληνικό IRIS QR';
}
$modalDefaultGateway = $modalIsLocalDev && isset($modalGateways['apple_pay'])
    ? 'apple_pay'
    : (array_key_first($modalGateways) ?? '');
?>
<!-- Interactive Provisioning & Setup Modal -->
<div class="modal-overlay" id="checkoutModal">
  <div class="modal-card">
    <button class="modal-close" id="modalCloseBtn" aria-label="Close modal">&times;</button>
    
    <!-- Input Form Wrap -->
    <div id="modalFormWrap">
      <h3 class="modal-title"><?= __('checkout_title') ?></h3>
      <p class="modal-desc"><?= __('checkout_desc') ?></p>

      <form id="provisioningForm">
        <div class="form-group">
          <label class="form-label" for="modalClubName"><?= __('checkout_club_name') ?></label>
          <input type="text" id="modalClubName" class="form-input" placeholder="e.g. Athens Iron Riders MC" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="modalClubSlug"><?= __('checkout_subdomain') ?></label>
          <div style="display:flex; align-items:center; background:#090b0e; border:1px solid var(--border-subtle); border-radius:var(--radius-md); padding:0 12px;">
            <span style="color:var(--accent-amber); font-family:monospace; font-size:0.9rem; white-space:nowrap;"><?= htmlspecialchars($modalRootDomain) ?>/</span>
            <input type="text" id="modalClubSlug" class="form-input" style="border:none; padding-inline:2px;" placeholder="creteriders" required>
          </div>
        </div>

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
          <div class="form-group">
            <label class="form-label" for="modalPlanSelect"><?= __('checkout_plan_tier') ?></label>
            <select id="modalPlanSelect" class="form-input" style="background:#090b0e;">
              <?php foreach ($modalPackages as $mp):
                $mpName = $modalIsEl ? $mp['name_el'] : $mp['name_en'];
                $mpCap = $mp['max_members'] >= 9999
                  ? ($modalIsEl ? 'Απεριόριστοι' : 'Unlimited')
                  : (($modalIsEl ? 'Έως ' : 'Up to ') . $mp['max_members'] . ($modalIsEl ? ' ενεργά μέλη' : ' active members'));
                $mpPrice = '€' . rtrim(rtrim(number_format($mp['monthly_eur'], 2, '.', ''), '0'), '.') . '/mo';
              ?>
                <option value="<?= htmlspecialchars($mp['slug']) ?>"
                        data-price="<?= htmlspecialchars((string)$mp['monthly_eur']) ?>"
                        data-max-members="<?= (int)$mp['max_members'] ?>"
                        <?= $mp['is_popular'] ? 'selected' : '' ?>>
                  <?= htmlspecialchars($mpName) ?> (<?= htmlspecialchars($mpCap) ?>) — <?= htmlspecialchars($mpPrice) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label" for="modalGpsTierSelect"><?= $modalIsEl ? 'Live GPS Ραντάρ (Επιχειρησιακό)' : 'Live GPS Radar Slots' ?></label>
            <select id="modalGpsTierSelect" class="form-input" style="background:#090b0e;">
              <option value="" data-max="0" data-price="0"><?= $modalIsEl ? 'Χωρίς Live GPS (€0)' : 'GPS Off — Static GPX (€0)' ?></option>
              <?php foreach ($modalGpsTiers as $gt):
                $gName = $modalIsEl ? $gt['name_el'] : $gt['name_en'];
                $gPrice = '+€' . rtrim(rtrim(number_format($gt['monthly_eur'], 2, '.', ''), '0'), '.') . '/mo';
              ?>
                <option value="<?= htmlspecialchars($gt['slug']) ?>"
                        data-max="<?= (int)$gt['max_radar_riders'] ?>"
                        data-price="<?= htmlspecialchars((string)$gt['monthly_eur']) ?>">
                  📡 <?= htmlspecialchars($gName) ?> — <?= htmlspecialchars($gPrice) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <input type="hidden" id="modalMaxMembers" value="0">
        <div id="modalScaleBadge" style="display:none; font-size:0.8rem; color:var(--accent-amber); margin:-8px 0 12px; padding:6px 10px; background:rgba(245,158,11,0.1); border:1px solid rgba(245,158,11,0.3); border-radius:8px;"></div>

        <div id="modalPaymentOptions" style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px; align-items:end;">
          <div id="modalGatewayCol">
            <label class="form-label" for="modalGatewaySelect"><?= __('checkout_payment_method') ?></label>
            <select id="modalGatewaySelect" class="form-input" data-has-gateways="<?= empty($modalGateways) ? '0' : '1' ?>" style="background:#090b0e; height:48px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" <?= empty($modalGateways) ? 'disabled' : '' ?>>
              <?php if (empty($modalGateways)): ?>
                <option value="" selected><?= $modalIsEl ? 'Ρύθμιση πυλών πληρωμής σε εξέλιξη' : 'Payment gateways not yet configured' ?></option>
              <?php else: ?>
                <?php foreach ($modalGateways as $gwKey => $gwLabel): ?>
                  <option value="<?= htmlspecialchars($gwKey) ?>" <?= $gwKey === $modalDefaultGateway ? 'selected' : '' ?>><?= htmlspecialchars($gwLabel) ?></option>
                <?php endforeach; ?>
              <?php endif; ?>
            </select>
          </div>
          <div>
            <label class="form-label" for="modalCycleSelect"><?= __('checkout_billing_cycle') ?></label>
            <select id="modalCycleSelect" class="form-input" style="background:#090b0e; height:48px;">
              <option value="monthly"><?= __('pricing_monthly') ?></option>
              <option value="annual"><?= __('pricing_annual') ?></option>
            </select>
          </div>
        </div>

        <div class="form-group" style="margin-bottom:14px;">
          <label class="form-label" for="modalCouponInput"><?= $modalIsEl ? 'Κωδικός Κουπονιού / Promo (Προαιρετικό)' : 'Promo / Coupon Code (Optional)' ?></label>
          <div style="display:flex; gap:8px; align-items:center;">
            <input type="text" id="modalCouponInput" class="form-input" placeholder="<?= $modalIsEl ? 'π.χ. WELCOME20, CREDIT100' : 'e.g. WELCOME20, CREDIT100' ?>" style="text-transform:uppercase; font-family:monospace; letter-spacing:0.04em;">
            <button type="button" class="btn btn-secondary btn-sm" id="btnApplyCoupon" style="height:44px; white-space:nowrap; padding:0 16px;"><?= $modalIsEl ? 'Εφαρμογή' : 'Apply' ?></button>
            <button type="button" class="btn btn-secondary btn-sm" id="btnClearCoupon" style="display:none; height:44px; padding:0 12px;" title="<?= $modalIsEl ? 'Αφαίρεση κουπονιού' : 'Remove coupon' ?>">&times;</button>
          </div>
          <div id="modalCouponFeedback" style="display:none; font-size:0.8rem; margin-top:6px; font-weight:600;"></div>
        </div>

        <div id="modalPriceSummary" style="display:none; background:#090b0e; border:1px solid rgba(255,255,255,0.1); border-radius:10px; padding:10px 14px; margin-bottom:14px; font-size:0.84rem;">
          <div style="display:flex; justify-content:space-between; color:var(--text-muted);">
            <span><?= $modalIsEl ? 'Υποσύνολο' : 'Subtotal' ?></span>
            <span id="modalSummarySubtotal">€0.00</span>
          </div>
          <div id="modalSummaryDiscountRow" style="display:none; justify-content:space-between; color:#10b981; margin-top:4px; font-weight:600;">
            <span id="modalSummaryDiscountLabel"><?= $modalIsEl ? 'Έκπτωση Κουπονιού' : 'Coupon Discount' ?></span>
            <span id="modalSummaryDiscount">-€0.00</span>
          </div>
          <div style="display:flex; justify-content:space-between; color:#fff; font-weight:800; font-size:0.96rem; border-top:1px solid rgba(255,255,255,0.08); margin-top:6px; padding-top:6px;">
            <span><?= $modalIsEl ? 'Πληρωτέο Σήμερα' : 'Total Due Today' ?></span>
            <span id="modalSummaryTotal" style="color:var(--accent-amber);">€0.00</span>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="modalAdminEmail"><?= __('checkout_president_email') ?></label>
          <input type="email" id="modalAdminEmail" class="form-input" placeholder="president@yourclub.com" required>
        </div>

        <button type="submit" class="btn btn-primary" id="btnSubmitProvision" style="width:100%; margin-top:12px;" <?= empty($modalGateways) ? 'disabled' : '' ?>><?= __('checkout_btn_submit') ?></button>
      </form>
    </div>

    <!-- Provisioning Animation View -->
    <div class="provisioning-view" id="provisioningView">
      <h3 class="modal-title"><?= $modalIsEl ? 'Δημιουργία Περιβάλλοντος Λέσχης...' : 'Provisioning Your Club Instance...' ?></h3>
      <p class="modal-desc" id="provSlugDisplay">https://<?= htmlspecialchars($modalRootDomain) ?>/creteriders</p>
      
      <div class="spinner-wrap"></div>

      <ul class="steps-list">
        <li class="step-item current" id="step-1">
          <span>●</span> <?= $modalIsEl ? 'Αρχικοποίηση ξεχωριστής κρυπτογραφημένης βάσης δεδομένων...' : 'Initializing dedicated encrypted DB...' ?>
        </li>
        <li class="step-item" id="step-2">
          <span>○</span> <?= $modalIsEl ? 'Ενεργοποίηση Ride Mode, εκδρομών & ρόλων διοίκησης...' : 'Activating ride mode, multi-day tours & officer roles...' ?>
        </li>
        <li class="step-item" id="step-3">
          <span>○</span> <?= $modalIsEl ? 'Ασφάλιση διεύθυνσης φακέλου λέσχης με SSL...' : 'Securing club portal path with bank-grade encryption...' ?>
        </li>
        <li class="step-item" id="step-4">
          <span>○</span> <?= $modalIsEl ? 'Δημιουργία λογαριασμού Road Captain & Διαχειριστή...' : 'Creating Road Captain & Officer credentials...' ?>
        </li>
      </ul>

      <div id="provSuccessBox" style="display:none; margin-top:24px; text-align:center;">
        <div style="font-size:1.1rem; color:var(--success); font-weight:700; margin-bottom:12px;">🎉 <?= $modalIsEl ? 'Η Λέσχη Δημιουργήθηκε!' : 'Instance Successfully Created!' ?></div>
        <p style="font-size:0.88rem; color:var(--text-muted); margin-bottom:18px;"><?= $modalIsEl ? 'Η ιδιωτική εφαρμογή της λέσχης σας είναι πλέον έτοιμη για την πρώτη σας διαδρομή.' : 'Your dedicated club portal is now live and waiting for your first ride dispatch.' ?></p>
        <a href="#" id="provEnterClubBtn" class="btn btn-primary" style="width:100%;"><?= $modalIsEl ? 'Είσοδος στο Πάνελ Λέσχης' : 'Enter Club Dashboard' ?></a>
      </div>
    </div>

  </div>
</div>
