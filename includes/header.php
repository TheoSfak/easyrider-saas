<?php
/**
 * EasyRide Clubs SaaS — Global Header & Navigation
 * Pure PHP & Vanilla CSS
 */

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/../saas/config.php';
require_once __DIR__ . '/../saas/module_pages_catalog.php';
$__headerModules = saas_module_nav_entries(site_lang() === 'el');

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
