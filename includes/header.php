<?php
/**
 * EasyRide Clubs SaaS — Global Header & Navigation
 * Pure PHP & Vanilla CSS
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/../saas/config.php';
require_once __DIR__ . '/../saas/marketing.php';
require_once __DIR__ . '/../saas/module_pages_catalog.php';
$__headerModules = saas_module_nav_entries(site_lang() === 'el');

// Capture Club Referral (`?ref=slug`) into a 30-day cookie
$__refParam = trim(preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_GET['ref'] ?? ''))), '-');
if ($__refParam !== '') {
    $__refTenant = saas_resolve_referrer_tenant($__refParam);
    if ($__refTenant) {
        @setcookie('ezr_ref', (string)$__refTenant['slug'], [
            'expires'  => time() + (30 * 86400),
            'path'     => '/',
            'secure'   => saas_is_https_request(),
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['ezr_ref'] = (string)$__refTenant['slug'];
    }
}
$__activeCampaign = saas_get_active_campaign();
$__autoCouponCode = ($__activeCampaign && !empty($__activeCampaign['auto_apply']) && !empty($__activeCampaign['coupon_code']))
    ? (string)$__activeCampaign['coupon_code']
    : '';
$__refSlugCookie = trim(preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_COOKIE['ezr_ref'] ?? ''))), '-');
$__activeRefCode = ($__refSlugCookie !== '' && saas_resolve_referrer_tenant($__refSlugCookie))
    ? ('REF-' . strtoupper($__refSlugCookie))
    : '';

$__hdrIsEl = (site_lang() === 'el');
if (!isset($pageTitle)) {
    $pageTitle = $__hdrIsEl
        ? 'EasyRide Clubs — Το Ολοκληρωμένο Σύστημα Λειτουργίας για Λέσχες Μοτοσικλετών'
        : 'EasyRide Clubs — The Complete Operating System for Motorcycle Clubs';
}
if (!isset($pageDesc)) {
    $pageDesc = $__hdrIsEl
        ? 'Εξοπλίστε τη λέσχη σας με Mobile Ride Mode, live GPS ραντάρ κομβόι, πολυήμερες εκδρομές και αυτοματοποιημένες συνδρομές.'
        : 'Empower your motorcycle club with real-time GPS formation radar, mobile ride mode, sweeper telemetry, multi-day expedition planning, and automated dues.';
}
if (!isset($activeNav)) {
    $activeNav = 'home';
}
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(site_lang()) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle) ?></title>
  <meta name="description" content="<?= htmlspecialchars($pageDesc) ?>">
  <link rel="icon" type="image/png" href="assets/images/logo.png">

  <!-- Inject Global SaaS Root Domain & Base Path for Frontend JS -->
  <script>
    window.SAAS_ROOT_DOMAIN = <?= json_encode(defined('SAAS_ROOT_DOMAIN') ? SAAS_ROOT_DOMAIN : 'theeasyride.eu') ?>;
    window.SAAS_BASE_PATH = <?= json_encode(saas_base_path()) ?>;
    window.SAAS_ACTIVE_COUPON = <?= json_encode($__autoCouponCode) ?>;
    window.SAAS_REF_CODE = <?= json_encode($__activeRefCode) ?>;
  </script>

  <!-- Google Fonts: Outfit (Bold Headings) & Plus Jakarta Sans (UI) -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700;800;900&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

  <link rel="stylesheet" href="css/style.css?v=<?= @filemtime(__DIR__ . '/../css/style.css') ?: '1' ?>">
  <?php if (!empty($extraCss) && is_array($extraCss)): ?>
    <?php foreach ($extraCss as $cssPath): ?>
      <link rel="stylesheet" href="<?= htmlspecialchars($cssPath) ?>?v=<?= @filemtime(__DIR__ . '/../' . $cssPath) ?: '1' ?>">
    <?php endforeach; ?>
  <?php endif; ?>
</head>
<body class="<?= !empty($bodyClass) ? htmlspecialchars($bodyClass) : '' ?>">

  <?php if ($__activeCampaign):
    $__cTitle = $__hdrIsEl ? ($__activeCampaign['title_el'] ?: $__activeCampaign['title_en']) : $__activeCampaign['title_en'];
    $__cBanner = $__hdrIsEl ? ($__activeCampaign['banner_text_el'] ?: $__activeCampaign['banner_text_en']) : $__activeCampaign['banner_text_en'];
    $__cBadge = $__hdrIsEl ? ($__activeCampaign['badge_text_el'] ?: $__activeCampaign['badge_text_en']) : $__activeCampaign['badge_text_en'];
    $__cCode = (string)($__activeCampaign['coupon_code'] ?? '');
  ?>
  <div id="saasPromoRibbon" style="background:linear-gradient(90deg, #1b1208 0%, #3a1f0a 50%, #1b1208 100%); border-bottom:1px solid rgba(245,158,11,0.45); color:#fff; padding:9px 16px; font-size:0.84rem; position:relative; z-index:1001;">
    <div class="container" style="display:flex; align-items:center; justify-content:center; gap:12px; flex-wrap:wrap; text-align:center;">
      <?php if ($__cBadge !== ''): ?>
        <span style="background:#f59e0b; color:#090b0e; font-weight:800; font-size:0.72rem; padding:2px 9px; border-radius:999px; letter-spacing:0.04em;"><?= htmlspecialchars($__cBadge) ?></span>
      <?php endif; ?>
      <span><strong><?= htmlspecialchars($__cTitle) ?></strong><?= $__cBanner !== '' ? (' — ' . htmlspecialchars($__cBanner)) : '' ?></span>
      <?php if ($__cCode !== ''): ?>
        <code style="background:rgba(0,0,0,0.45); border:1px dashed rgba(245,158,11,0.65); color:#fbbf24; padding:2px 8px; border-radius:6px; font-weight:800;"><?= htmlspecialchars($__cCode) ?></code>
      <?php endif; ?>
      <?php if (!empty($__activeCampaign['spots_left'])): ?>
        <span style="background:rgba(239,68,68,0.2); border:1px solid rgba(239,68,68,0.45); color:#fca5a5; font-size:0.74rem; padding:2px 8px; border-radius:999px; font-weight:700;">
          🔥 <?= (int)$__activeCampaign['spots_left'] ?> <?= $__hdrIsEl ? 'θέσεις έμειναν' : 'spots left' ?>
        </span>
      <?php endif; ?>
      <?php if (!empty($__activeCampaign['show_countdown']) && !empty($__activeCampaign['ends_at_ts'])): ?>
        <span style="font-family:monospace; color:#fde68a; background:rgba(0,0,0,0.35); padding:2px 8px; border-radius:6px; font-size:0.78rem;" data-campaign-ends="<?= (int)$__activeCampaign['ends_at_ts'] ?>">--d --:--:--</span>
      <?php endif; ?>
      <button type="button" class="btn btn-primary btn-sm open-checkout-btn" data-plan="club-150" data-coupon="<?= htmlspecialchars($__cCode) ?>" style="padding:4px 12px; font-size:0.76rem;">
        <?= $__hdrIsEl ? 'Ενεργοποίηση Προσφοράς →' : 'Claim Offer →' ?>
      </button>
      <button type="button" aria-label="Dismiss promo" onclick="document.getElementById('saasPromoRibbon').style.display='none';try{sessionStorage.setItem('ezr_promo_dismissed','<?= (int)$__activeCampaign['id'] ?>');}catch(e){}" style="background:none; border:none; color:#94a3b8; font-size:1.1rem; cursor:pointer; padding:0 4px;">&times;</button>
    </div>
  </div>
  <script>
    (function(){
      try {
        if (sessionStorage.getItem('ezr_promo_dismissed') === '<?= (int)$__activeCampaign['id'] ?>') {
          var r = document.getElementById('saasPromoRibbon');
          if (r) r.style.display = 'none';
        }
      } catch(e){}
      var cd = document.querySelector('#saasPromoRibbon [data-campaign-ends]');
      if (cd) {
        var endTs = parseInt(cd.getAttribute('data-campaign-ends'), 10) * 1000;
        var tick = function() {
          var diff = Math.max(0, Math.floor((endTs - Date.now()) / 1000));
          var d = Math.floor(diff / 86400);
          var h = Math.floor((diff % 86400) / 3600);
          var m = Math.floor((diff % 3600) / 60);
          var s = diff % 60;
          cd.textContent = (d > 0 ? d + 'd ' : '') + String(h).padStart(2,'0') + ':' + String(m).padStart(2,'0') + ':' + String(s).padStart(2,'0');
        };
        tick();
        setInterval(tick, 1000);
      }
    })();
  </script>
  <?php elseif ($__activeRefCode !== ''): ?>
  <div style="background:rgba(16,185,129,0.12); border-bottom:1px solid rgba(16,185,129,0.35); color:#d1fae5; padding:7px 16px; font-size:0.8rem; text-align:center;">
    🤝 <?= $__hdrIsEl ? 'Σύσταση από λέσχη:' : 'Referred by a brother club:' ?>
    <code style="color:#34d399; font-weight:800;"><?= htmlspecialchars($__activeRefCode) ?></code> —
    <?= $__hdrIsEl ? 'Η έκπτωση σύστασης θα εφαρμοστεί αυτόματα στο checkout!' : 'Your club referral discount will auto-apply at checkout!' ?>
  </div>
  <?php endif; ?>

  <!-- Global Navigation Bar -->
  <nav class="navbar" id="navbar">
    <div class="container nav-container">
      <a href="index.php" class="brand-logo" id="navLogo">
        <img src="assets/images/logo.png" alt="EasyRide Clubs Logo" onerror="this.src='assets/images/hero-mountain-lean.jpg'">
        <span>EasyRide <span class="highlight">Clubs</span></span>
      </a>

      <!-- Mobile Hamburger Toggle -->
      <button class="mobile-nav-toggle" id="mobileNavToggle" aria-label="Toggle navigation menu">
        <span></span>
        <span></span>
        <span></span>
      </button>

      <!-- Desktop Navigation Links -->
      <ul class="nav-links" id="navLinks">
        <li><a href="index.php" class="nav-link <?= $activeNav === 'home' ? 'active' : '' ?>"><?= __('nav_home') ?></a></li>
        <li><a href="features.php" class="nav-link <?= $activeNav === 'features' ? 'active' : '' ?>"><?= __('nav_features') ?></a></li>
        <li class="nav-item-dropdown" id="navModulesDropdown">
          <a href="modules.php" class="nav-link <?= $activeNav === 'modules' ? 'active' : '' ?>"><?= __('nav_modules') ?></a>
          <button type="button" class="nav-dropdown-caret" id="navModulesToggle" aria-label="Toggle Modules Submenu">&#9662;</button>
          <div class="nav-dropdown-menu">
            <?php foreach ($__headerModules as $hm): ?>
              <a href="<?= htmlspecialchars($hm['href']) ?>" class="nav-dropdown-item">
                <span style="font-size:1.1rem; line-height:1.2;"><?= htmlspecialchars($hm['icon']) ?></span>
                <span>
                  <span class="nd-title"><?= htmlspecialchars($hm['label']) ?></span>
                  <span class="nd-sub"><?= htmlspecialchars($hm['short']) ?></span>
                </span>
              </a>
            <?php endforeach; ?>
            <a href="modules.php" class="nav-dropdown-item" style="border-top:1px solid rgba(255,255,255,0.08); margin-top:4px; padding-top:10px;">
              <span style="font-size:1rem; line-height:1.2;">🧩</span>
              <span>
                <span class="nd-title" style="color:var(--accent-amber);"><?= site_lang() === 'el' ? 'Όλα τα Υποσυστήματα (Επισκόπηση)' : 'All Modules Overview' ?></span>
              </span>
            </a>
          </div>
        </li>
        <li><a href="pricing.php" class="nav-link <?= $activeNav === 'pricing' ? 'active' : '' ?>"><?= __('nav_pricing') ?></a></li>
        <li><a href="how-it-works.php" class="nav-link <?= $activeNav === 'how-it-works' ? 'active' : '' ?>"><?= __('nav_how_it_works') ?></a></li>
        <li><a href="about.php" class="nav-link <?= $activeNav === 'about' ? 'active' : '' ?>"><?= __('nav_about') ?></a></li>
        <li><a href="contact.php" class="nav-link <?= $activeNav === 'contact' ? 'active' : '' ?>"><?= __('nav_contact') ?></a></li>
        <li class="nav-mobile-actions">
          <div style="display:flex; gap:8px;">
            <a href="?lang=en" class="btn btn-sm <?= site_lang() === 'en' ? 'btn-primary' : 'btn-secondary' ?>" style="flex:1;">🇬🇧 English</a>
            <a href="?lang=el" class="btn btn-sm <?= site_lang() === 'el' ? 'btn-primary' : 'btn-secondary' ?>" style="flex:1;">🇬🇷 Ελληνικά</a>
          </div>
          <a href="admin/login.php" class="btn btn-secondary btn-sm" target="_blank">
            <?= __('btn_officer_portal') ?>
          </a>
          <button type="button" class="btn btn-primary btn-sm open-checkout-btn" data-plan="club-150">
            <?= __('btn_start_club') ?>
          </button>
        </li>
      </ul>

      <!-- Action Buttons & Language Switcher -->
      <div class="nav-actions">
        <?= render_site_lang_switcher() ?>
        <a href="admin/login.php" class="btn btn-secondary btn-sm" id="btnSaaSPreview" target="_blank" title="Club Officer & Admin Center">
          <?= __('btn_officer_portal') ?>
        </a>
        <button class="btn btn-primary btn-sm open-checkout-btn" data-plan="club-150" id="btnLaunchClubNav">
          <?= __('btn_start_club') ?>
        </button>
      </div>
    </div>
  </nav>
