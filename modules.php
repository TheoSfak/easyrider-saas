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
$defaultPkg   = $livePackages[1] ?? ($livePackages[0] ?? ['slug' => 'rookie', 'monthly_eur' => 19]);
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
        <p class="section-desc"><?= $isEl ? 'Επιλέξτε όριο αναβατών και ενεργοποιήστε τα πρόσθετα υποσυστήματα για να δείτε το μηνιαίο κόστος.' : 'Select your rider capacity tier and toggle specialized plugins to calculate your exact monthly investment.' ?></p>
      </div>

      <div style="background:rgba(16, 20, 28, 0.85); border:1px solid rgba(232, 121, 44, 0.3); border-radius:var(--radius-lg); padding:36px; max-width:880px; margin:0 auto 60px; box-shadow:0 20px 60px rgba(0,0,0,0.6);">

        <!-- Base Tier Selector (Live from Backoffice saas_packages) -->
        <div style="margin-bottom:28px;">
          <label style="font-weight:700; font-size:0.95rem; color:var(--text-main); display:block; margin-bottom:10px;">
            1. <?= $isEl ? 'Επιλέξτε Χωρητικότητα Μελών:' : 'Select Your Pack Capacity:' ?>
          </label>
          <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(145px, 1fr)); gap:10px;">
            <?php foreach ($livePackages as $idx => $lp):
              $pName = $isEl ? $lp['name_el'] : $lp['name_en'];
              $pEur  = rtrim(rtrim(number_format($lp['monthly_eur'], 2, '.', ''), '0'), '.');
              $isSel = ($lp['slug'] === $defaultPkg['slug']);
            ?>
              <button type="button"
                      class="btn btn-outline tier-select-btn <?= $isSel ? 'active' : '' ?>"
                      data-price="<?= htmlspecialchars((string)$lp['monthly_eur']) ?>"
                      onclick="setCalcTier('<?= htmlspecialchars($lp['slug']) ?>', <?= (float)$lp['monthly_eur'] ?>, this)">
                <?= htmlspecialchars($pName) ?> (€<?= $pEur ?>)
              </button>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Add-on Plugins Toggles (Live from Backoffice saas_addons) -->
        <div style="margin-bottom:28px;">
          <label style="font-weight:700; font-size:0.95rem; color:var(--text-main); display:block; margin-bottom:12px;">
            2. <?= $isEl ? 'Επιλέξτε Εξειδικευμένα Υποσυστήματα:' : 'Choose Specialized Club Modules:' ?>
          </label>

          <?php foreach ($liveAddons as $la):
            $aName = $isEl ? $la['name_el'] : $la['name_en'];
            $aDesc = $isEl ? $la['desc_el'] : $la['desc_en'];
            $aPrice = rtrim(rtrim(number_format($la['monthly_eur'], 2, '.', ''), '0'), '.');
          ?>
            <div class="module-item">
              <div class="module-info">
                <span class="module-icon"><?= htmlspecialchars($la['icon']) ?></span>
                <div>
                  <div style="font-weight:700; font-size:0.95rem;">
                    <?= htmlspecialchars($aName) ?>
                    <span style="color:var(--accent-amber);">+€<?= $aPrice ?>/<?= $isEl ? 'μήνα' : 'mo' ?></span>
                  </div>
                  <div style="font-size:0.8rem; color:var(--text-dim);"><?= htmlspecialchars($aDesc) ?></div>
                </div>
              </div>
              <label class="switch">
                <input type="checkbox" class="calc-mod-checkbox" data-cost="<?= (float)$la['monthly_eur'] ?>" onchange="recalcCustomStack()">
                <span class="slider"></span>
              </label>
            </div>
          <?php endforeach; ?>
        </div>

        <!-- Calculated Summary Box -->
        <div style="background:#090b0e; border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:20px 24px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
          <div>
            <div style="font-size:0.85rem; color:var(--text-dim); text-transform:uppercase; font-weight:700;"><?= $isEl ? 'Υπολογισμένο Μηνιαίο Σύνολο' : 'Calculated Monthly Investment' ?></div>
            <div style="font-family:'Outfit',sans-serif; font-size:2.4rem; font-weight:800; color:var(--accent-amber);" id="calcStackDisplay">
              €<?= number_format((float)$defaultPkg['monthly_eur'], 2) ?> <span style="font-size:1rem; color:var(--text-muted); font-weight:500;">/ <?= $isEl ? 'μήνα' : 'month' ?></span>
            </div>
          </div>
          <button class="btn btn-primary btn-lg open-checkout-btn" data-plan="<?= htmlspecialchars($defaultPkg['slug']) ?>" id="btnLaunchCustomStack">
            <?= $isEl ? 'Εκκίνηση Πακέτου' : 'Launch This Pack' ?> &rarr;
          </button>
        </div>

      </div>
    </div>
  </section>

  <!-- Detailed Module Catalog Cards (Live from Backoffice saas_addons) -->
  <section class="section" style="padding-top:0;">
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
        ?>
          <div class="module-catalog-card" id="<?= htmlspecialchars($la['module_key']) ?>">
            <div class="module-badge-icon"><?= htmlspecialchars($la['icon']) ?></div>
            <div style="font-size:0.8rem; color:var(--accent-orange); font-weight:700; text-transform:uppercase;"><?= htmlspecialchars(strtoupper(str_replace('_', ' ', $la['module_key']))) ?></div>
            <h3 style="font-family:'Outfit',sans-serif; font-size:1.45rem; margin:8px 0 12px; color:var(--text-main);"><?= htmlspecialchars($aName) ?></h3>
            <p style="color:var(--text-muted); font-size:0.92rem; line-height:1.6; margin-bottom:20px; flex:1;"><?= htmlspecialchars($aDesc) ?></p>
            <div style="font-family:'Outfit',sans-serif; font-size:1.6rem; font-weight:800; color:var(--accent-amber); margin-bottom:8px;">
              +€<?= $aPrice ?> <span style="font-size:0.85rem; color:var(--text-muted); font-weight:normal;">/ <?= $isEl ? 'μήνα' : 'month' ?></span>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- Interactive JavaScript for Calculator -->
  <script>
    let currentCalcBase = <?= json_encode((float)$defaultPkg['monthly_eur']) ?>;
    let currentTierSlug = <?= json_encode((string)$defaultPkg['slug']) ?>;
    const perMonthSuffix = <?= json_encode($isEl ? 'μήνα' : 'month') ?>;

    function setCalcTier(tier, price, btnEl) {
      currentCalcBase = price;
      currentTierSlug = tier;
      document.querySelectorAll('.tier-select-btn').forEach(b => b.classList.remove('active'));
      btnEl.classList.add('active');
      recalcCustomStack();
    }

    function recalcCustomStack() {
      let total = currentCalcBase;
      document.querySelectorAll('.calc-mod-checkbox:checked').forEach(cb => {
        total += parseFloat(cb.dataset.cost || 0);
      });
      document.getElementById('calcStackDisplay').innerHTML = `€${total.toFixed(2)} <span style="font-size:1rem; color:var(--text-muted); font-weight:500;">/ ${perMonthSuffix}</span>`;

      const launchBtn = document.getElementById('btnLaunchCustomStack');
      if (launchBtn) {
        launchBtn.setAttribute('data-plan', currentTierSlug);
      }
    }
  </script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
