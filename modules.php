<?php
/**
 * EasyRide Clubs — Modular Add-on Ecosystem (Bilingual EN/EL, Dynamic Catalog)
 */

require_once __DIR__ . '/includes/i18n.php';
$isEl = (site_lang() === 'el');

$pageTitle = $isEl
    ? 'Πρόσθετα Υποσυστήματα & Plugins — EasyRide Clubs'
    : 'Modular Add-on Ecosystem — EasyRide Clubs';
$pageDesc  = $isEl
    ? 'Συνθέστε τα υποσυστήματα της λέσχης σας: Live Ραντάρ, Ακαδημία Αναβατών, Ταμείο & Συνδρομές, Αποθήκη Εξοπλισμού και Custom Domain.'
    : 'Build your tailored motorcycle club operating stack. Toggle Live Radar, Rider Academy, Club Treasury, Gear Inventory, and Custom Domain dynamically.';
$activeNav  = 'modules';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/saas/catalog.php';
$livePackages = saas_get_packages(true);
$liveAddons   = saas_get_addons(true);
$defaultPkg   = $livePackages[1] ?? ($livePackages[0] ?? ['slug' => 'club-50', 'monthly_eur' => 15]);
?>

  <!-- Subpage Hero Banner -->
  <section class="page-hero">
    <div class="container">
      <div class="page-breadcrumb">
        <a href="index.php"><?= $isEl ? 'Αρχική' : 'Home' ?></a> &bull; <span><?= $isEl ? 'Υποσυστήματα & Plugins' : 'Modular Add-ons' ?></span>
      </div>
      <h1 class="page-hero-title">
        <?= $isEl ? 'Ευέλικτη Σύνθεση &' : 'Custom Club Stack &' ?> <br>
        <span class="text-gradient"><?= $isEl ? 'Εξειδικευμένα Υποσυστήματα' : 'Specialized Feature Modules' ?></span>
      </h1>
      <p class="page-hero-subtitle">
        <?= $isEl
            ? 'Κάθε λέσχη έχει διαφορετικές ανάγκες. Επιλέξτε πακέτο μελών και προσθέστε μόνο τα plugins που χρειάζεται η ομάδα σας.'
            : 'Every motorcycle club operates differently. Select your member capacity tier and enable only the plugins your pack needs.' ?>
      </p>
    </div>
  </section>

  <!-- Interactive Modular Stack Calculator -->
  <section class="section" id="calculator" style="padding-top:50px;">
    <div class="container">
      <div class="section-header">
        <span class="section-tag"><?= $isEl ? 'Διαδραστικός Υπολογιστής' : 'Interactive Pricing Configurator' ?></span>
        <h2 class="section-title"><?= $isEl ? 'Σχεδιάστε το Πακέτο της Λέσχης σας' : 'Build Your Tailored Club Operating Stack' ?></h2>
        <p class="section-desc">
          <?= $isEl ? 'Επιλέξτε όριο αναβατών και ενεργοποιήστε τα πρόσθετα υποσυστήματα.' : 'Select your rider capacity tier and toggle specialized plugins to calculate your investment.' ?>
          <a href="stack-calculator.php" style="color:var(--accent-amber); font-weight:700; margin-left:6px;"><?= $isEl ? 'Άνοιγμα Αποκλειστικής Σελίδας Υπολογιστή →' : 'Open Full Stack Calculator Page →' ?></a>
        </p>
      </div>

      <?php require __DIR__ . '/includes/stack_calculator_widget.php'; ?>
    </div>
  </section>

  <!-- Detailed Module Catalog Cards (Live from Backoffice saas_addons) -->
  <section class="section" style="padding-top:20px;">
    <div class="container">
      <div class="section-header">
        <span class="section-tag"><?= $isEl ? 'Κατάλογος Υποσυστημάτων' : 'Feature Directory' ?></span>
        <h2 class="section-title"><?= $isEl ? 'Αναλυτικές Δυνατότητες EasyRide' : 'Deep Dive into EasyRide Modules' ?></h2>
      </div>

      <div class="module-catalog-grid">
        <?php foreach ($liveAddons as $la):
          $aName = $isEl ? $la['name_el'] : $la['name_en'];
          $aDesc = $isEl ? $la['desc_el'] : $la['desc_en'];
          $aPrice = rtrim(rtrim(number_format($la['monthly_eur'], 2, '.', ''), '0'), '.');
          $mKey = $la['module_key'];
          $detailHref = 'module-' . ($mKey === 'live_radar' ? 'radar' : $mKey) . '.php';
        ?>
          <div class="module-catalog-card" id="<?= htmlspecialchars($mKey) ?>">
            <div class="module-badge-icon"><?= htmlspecialchars($la['icon']) ?></div>
            <div style="font-size:0.8rem; color:var(--accent-orange); font-weight:700; text-transform:uppercase;"><?= htmlspecialchars(strtoupper(str_replace('_', ' ', $mKey))) ?></div>
            <h3 style="font-family:'Outfit',sans-serif; font-size:1.45rem; margin:8px 0 12px; color:var(--text-main);"><?= htmlspecialchars($aName) ?></h3>
            <p style="color:var(--text-muted); font-size:0.92rem; line-height:1.6; margin-bottom:20px; flex:1;"><?= htmlspecialchars($aDesc) ?></p>
            <div style="font-family:'Outfit',sans-serif; font-size:1.6rem; font-weight:800; color:var(--accent-amber); margin-bottom:14px;">
              +€<?= $aPrice ?> <span style="font-size:0.85rem; color:var(--text-muted); font-weight:normal;">/ <?= $isEl ? 'μήνα' : 'month' ?></span>
            </div>
            <a href="<?= htmlspecialchars($detailHref) ?>" class="btn btn-secondary btn-sm" style="width:100%; justify-content:center;">
              <?= $isEl ? 'Αναλυτική Παρουσίαση →' : 'Read Full Module Guide →' ?>
            </a>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
