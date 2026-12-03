<?php
/**
 * EasyRide Clubs — Dedicated Interactive Stack Calculator Page
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/i18n.php';
require_once __DIR__ . '/saas/config.php';
require_once __DIR__ . '/saas/catalog.php';
require_once __DIR__ . '/saas/module_pages_catalog.php';

$isEl = (site_lang() === 'el');
$pageTitle = $isEl
    ? 'Υπολογιστής Πακέτου & Προσθέτων (Stack Calculator) — EasyRide Clubs'
    : 'Interactive Stack Calculator — EasyRide Clubs';
$pageDesc = $isEl
    ? 'Υπολογίστε το ακριβές μηνιαίο ή ετήσιο κόστος για τη λέσχη σας συνδυάζοντας μέλη και εξειδικευμένα πρόσθετα (Add-Ons).'
    : 'Calculate your exact monthly or annual EasyRide club investment based on rider capacity and modular add-on capabilities.';
$activeNav = 'modules';
$navModules = saas_module_nav_entries($isEl);

require_once __DIR__ . '/includes/header.php';
?>
<style>
  .calc-explain-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:18px; margin-top:32px; }
</style>

  <section class="page-hero" style="padding-bottom:40px;">
    <div class="container">
      <div class="page-breadcrumb">
        <a href="index.php"><?= $isEl ? 'Αρχική' : 'Home' ?></a> &bull;
        <a href="modules.php"><?= $isEl ? 'Υποσυστήματα' : 'Modules' ?></a> &bull;
        <span><?= $isEl ? 'Υπολογιστής Πακέτου' : 'Interactive Stack Calculator' ?></span>
      </div>

      <h1 class="page-hero-title">
        🧮 <?= $isEl ? 'Διαδραστικός Υπολογιστής' : 'Interactive Club' ?> <br>
        <span class="text-gradient"><?= $isEl ? 'Πακέτου & Προσθέτων (Stack Calculator)' : 'Stack Calculator' ?></span>
      </h1>
      <p class="page-hero-subtitle">
        <?= $isEl
            ? 'Επιλέξτε χωρητικότητα ενεργών μελών λέσχης (50, 150, 300 ή 500–3.000), ξεχωριστές θέσεις Live GPS (5–30), μηνιαία ή ετήσια χρέωση (2 μήνες δώρο) και τα υποσυστήματα που χρειάζεστε.'
            : 'Choose your active club member capacity tier (50, 150, 300 or 500–3,000), separate Live GPS Radar slots (5–30), Monthly or Annual billing (2 months free), and the modules your club needs.' ?>
      </p>

      <div class="calc-explain-grid">
        <div style="background:#121620; border:1px solid rgba(255,255,255,0.08); border-radius:14px; padding:20px;">
          <div style="font-size:1.4rem; margin-bottom:8px;">📊</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.05rem; margin:0 0 6px; color:#fff;"><?= $isEl ? 'Ξεχωριστή Χρέωση Μελών & Live GPS' : 'Split Roster & Live GPS Pricing' ?></h3>
          <p style="margin:0; font-size:0.86rem; color:#94a3b8; line-height:1.55;">
            <?= $isEl
                ? 'Πληρώστε για τα ενεργά μέλη της λέσχης (τα ανενεργά δεν μετράνε) και επιλέξτε ανεξάρτητα 5–30 θέσεις Live GPS για τις εκδρομές σας.'
                : 'Scale your active club roster up to 3,000 members (deactivated excluded) while sizing Live GPS Radar telemetry strictly to your on-road pack.' ?>
          </p>
        </div>
        <div style="background:#121620; border:1px solid rgba(255,255,255,0.08); border-radius:14px; padding:20px;">
          <div style="font-size:1.4rem; margin-bottom:8px;">🔄</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.05rem; margin:0 0 6px; color:#fff;"><?= $isEl ? 'Μηνιαία ή Ετήσια Ευελιξία' : 'Monthly vs. Annual Savings' ?></h3>
          <p style="margin:0; font-size:0.86rem; color:#94a3b8; line-height:1.55;">
            <?= $isEl
                ? 'Κάντε εναλλαγή με ένα κλικ ανάμεσα σε Μηνιαία και Ετήσια χρέωση (10 μήνες στην τιμή των 12 — κερδίζετε 2 μήνες δωρεάν).'
                : 'Toggle instantaneously between flexible Monthly billing and Annual billing (10 months priced for 12 — 2 full months free).' ?>
          </p>
        </div>
        <div style="background:#121620; border:1px solid rgba(255,255,255,0.08); border-radius:14px; padding:20px;">
          <div style="font-size:1.4rem; margin-bottom:8px;">🚀</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.05rem; margin:0 0 6px; color:#fff;"><?= $isEl ? 'Άμεση Μεταφορά στο Checkout' : '1-Click Checkout Sync' ?></h3>
          <p style="margin:0; font-size:0.86rem; color:#94a3b8; line-height:1.55;">
            <?= $isEl
                ? 'Η επιλεγμένη σύνθεση μεταφέρεται αυτόματα στο παράθυρο εγγραφής για Stripe, PayPal, Apple/Google Pay ή Τραπεζική Κατάθεση / IRIS.'
                : 'Clicking Launch This Pack opens provisioning with your exact tier, add-on stack, and billing cycle pre-configured.' ?>
          </p>
        </div>
      </div>
    </div>
  </section>

  <section class="section" style="padding-top:20px;">
    <div class="container">
      <?php require __DIR__ . '/includes/stack_calculator_widget.php'; ?>
      <?php require __DIR__ . '/includes/demo_banner.php'; ?>
    </div>
  </section>

  <!-- Links to Dedicated Modules -->
  <section class="section" style="padding-top:10px;">
    <div class="container">
      <div class="section-header">
        <span class="section-tag"><?= $isEl ? 'Αναλυτικές Σελίδες' : 'Module Deep Dives' ?></span>
        <h2 class="section-title"><?= $isEl ? 'Τι Προσφέρει Κάθε Υποσύστημα' : 'Inspect Each Module Before Choosing' ?></h2>
      </div>
      <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:14px;">
        <?php foreach ($navModules as $nm): if ($nm['key'] === 'calculator') continue; ?>
          <a href="<?= htmlspecialchars($nm['href']) ?>" style="text-decoration:none; background:#121620; border:1px solid rgba(255,255,255,0.08); border-radius:14px; padding:18px; color:inherit; display:block;">
            <div style="font-size:1.4rem; margin-bottom:6px;"><?= htmlspecialchars($nm['icon']) ?></div>
            <div style="font-family:'Outfit',sans-serif; font-weight:700; font-size:1rem; color:#fff; margin-bottom:4px;"><?= htmlspecialchars($nm['label']) ?></div>
            <div style="font-size:0.8rem; color:#94a3b8; line-height:1.45;"><?= htmlspecialchars($nm['short']) ?></div>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
