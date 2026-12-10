<?php
/**
 * EasyRide Clubs SaaS — Global Footer Component
 * Pure PHP & Vanilla CSS
 */
?>

  <!-- Include Checkout Modal on all pages -->
  <?php require_once __DIR__ . '/checkout_modal.php'; ?>

  <!-- Global Footer -->
  <footer class="footer">
    <div class="container">
      <div class="footer-grid">
        
        <!-- Col 1: Brand & Mission -->
        <div class="footer-col footer-col-brand">
          <div class="brand-logo" style="margin-bottom:16px;">
            <img src="assets/images/logo.png" alt="EasyRide Logo" style="width:36px; height:36px;" onerror="this.src='assets/images/hero-mountain-lean.jpg'">
            <span>EasyRide <span class="highlight">Clubs</span></span>
          </div>
          <p style="font-size:0.88rem; line-height:1.7; color:var(--text-muted); margin-bottom:18px;">
            <?= __('footer_tagline') ?>
          </p>
          <div style="display:inline-flex; align-items:center; gap:8px; background:rgba(16, 185, 129, 0.1); border:1px solid rgba(16, 185, 129, 0.25); padding:4px 12px; border-radius:999px; font-size:0.75rem; color:#34d399; font-weight:600;">
            <span style="width:7px; height:7px; background:#10b981; border-radius:50%; box-shadow:0 0 8px #10b981;"></span>
            <span><?= __('footer_operational_status') ?></span>
          </div>
        </div>

        <?php
          $__fEl = (function_exists('site_lang') && site_lang() === 'el');
          require_once __DIR__ . '/../saas/module_pages_catalog.php';
          $__footerModules = saas_module_nav_entries($__fEl);
        ?>
        <!-- Col 2: Platform & Features -->
        <div class="footer-col">
          <h4><?= __('footer_platform_tools') ?></h4>
          <ul class="footer-links">
            <li><a href="features.php#multiday"><?= $__fEl ? 'Πολυήμερες Εκδρομές & Στάδια' : 'Multi-Day Tours &amp; Stages' ?></a></li>
            <li><a href="features.php#ridemode"><?= $__fEl ? 'Mobile Ride Mode & Wake-Lock' : 'Mobile Ride Mode &amp; Wake Lock' ?></a></li>
            <li><a href="features.php#radar"><?= $__fEl ? 'Ζωντανό Ραντάρ Κομβόι' : 'Live Formation Radar' ?></a></li>
            <li><a href="features.php#roster"><?= $__fEl ? 'Γκαράζ Μελών & Επαφές ICE' : 'Club Garage &amp; Emergency ICE' ?></a></li>
            <li><a href="features.php#treasury"><?= $__fEl ? 'Αυτοματοποιημένες Συνδρομές' : 'Automated Club Dues &amp; Treasury' ?></a></li>
            <li><a href="features.php#reports"><?= $__fEl ? 'Αναφορές & Replay Διαδρομής' : 'After-Ride Debrief Reports' ?></a></li>
          </ul>
        </div>

        <!-- Col 3: Modular Add-ons -->
        <div class="footer-col">
          <h4><?= __('footer_modular_addons') ?></h4>
          <ul class="footer-links">
            <?php foreach ($__footerModules as $fm): ?>
              <li><a href="<?= htmlspecialchars($fm['href']) ?>"><?= htmlspecialchars($fm['icon'] . ' ' . $fm['label']) ?></a></li>
            <?php endforeach; ?>
          </ul>
        </div>

        <!-- Col 4: Explore & Company -->
        <div class="footer-col">
          <h4><?= __('footer_explore_company') ?></h4>
          <ul class="footer-links">
            <li><a href="index.php"><?= __('nav_home') ?></a></li>
            <li><a href="features.php"><?= __('nav_features') ?></a></li>
            <li><a href="modules.php"><?= __('nav_modules') ?></a></li>
            <li><a href="pricing.php"><?= __('nav_pricing') ?></a></li>
            <li><a href="how-it-works.php"><?= __('nav_how_it_works') ?></a></li>
            <li><a href="about.php"><?= __('nav_about') ?></a></li>
            <li><a href="contact.php"><?= __('nav_contact') ?></a></li>
            <li><a href="admin/login.php" target="_blank" style="color:var(--accent-amber);"><?= __('btn_officer_portal') ?></a></li>
          </ul>
        </div>

      </div>

      <!-- SaaS Newsletter & Club Deals Capture -->
      <div style="margin-top:34px; background:linear-gradient(135deg, rgba(232,121,44,0.1) 0%, rgba(16,20,28,0.9) 100%); border:1px solid rgba(245,158,11,0.28); border-radius:14px; padding:20px 24px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div style="max-width:460px;">
          <div style="font-weight:800; font-size:1rem; color:#fff; margin-bottom:4px;">
            📬 <?= $__fEl ? 'Προσφορές Λεσχών &amp; Νέες Εκδόσεις EasyRide' : 'EasyRide Club Offers &amp; Release Updates' ?>
          </div>
          <div style="font-size:0.82rem; color:var(--text-muted);">
            <?= $__fEl ? 'Λάβετε εποχικά εκπτωτικά κουπόνια, αναβαθμίσεις GPS ραντάρ &amp; οδηγούς διαχείρισης λέσχης.' : 'Get seasonal promo codes, Live GPS radar updates, and motorcycle club ops guides.' ?>
          </div>
        </div>
        <form id="footerNewsletterForm" style="display:flex; gap:8px; flex-wrap:wrap; flex:1; max-width:460px; align-items:center;">
          <input type="email" id="footerNewsletterEmail" required placeholder="<?= $__fEl ? 'email@lesxi.gr' : 'captain@yourclub.com' ?>" style="flex:1; min-width:190px; background:#090b0e; border:1px solid rgba(255,255,255,0.14); color:#fff; padding:10px 14px; border-radius:8px; font-size:0.86rem;">
          <button type="submit" class="btn btn-primary btn-sm" id="btnFooterNewsletter" style="padding:10px 18px; white-space:nowrap;">
            <?= $__fEl ? 'Εγγραφή →' : 'Subscribe →' ?>
          </button>
          <div id="footerNewsletterMsg" style="display:none; width:100%; font-size:0.78rem; margin-top:4px;"></div>
        </form>
      </div>

      <!-- Payment Badges & Bottom Row -->
      <div style="margin-top:40px; padding-top:24px; border-top:1px solid rgba(255, 255, 255, 0.06); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div style="display:flex; align-items:center; gap:16px; flex-wrap:wrap;">
          <span style="font-size:0.75rem; text-transform:uppercase; color:var(--text-dim); font-weight:700;"><?= $__fEl ? 'Υποστηριζόμενοι Τρόποι:' : 'Supported Gateways:' ?></span>
          <span class="badge" style="background:#131720; border:1px solid rgba(255,255,255,0.08); color:var(--text-main); font-size:0.78rem; padding:4px 10px; border-radius:6px;">💳 Stripe (Visa &amp; Mastercard)</span>
          <?php if ($__fEl): ?>
            <span class="badge" style="background:#131720; border:1px solid rgba(255,255,255,0.08); color:#f2b134; font-size:0.78rem; padding:4px 10px; border-radius:6px;">🇬🇷 Ελληνικό IRIS, Apple Pay &amp; Google Pay</span>
          <?php else: ?>
            <span class="badge" style="background:#131720; border:1px solid rgba(255,255,255,0.08); color:#f2b134; font-size:0.78rem; padding:4px 10px; border-radius:6px;">🅿️ PayPal, Apple Pay &amp; Google Pay</span>
          <?php endif; ?>
          <span class="badge" style="background:#131720; border:1px solid rgba(255,255,255,0.08); color:#34d399; font-size:0.78rem; padding:4px 10px; border-radius:6px;">🔒 <?= $__fEl ? 'Κρυπτογράφηση 256-Bit SSL' : '256-Bit SSL Encryption' ?></span>
        </div>

        <div style="font-size:0.8rem; color:var(--text-dim);">
          <?= __('footer_encrypted_notice') ?>
        </div>
      </div>

      <div class="footer-bottom">
        <div><?= __('footer_copyright') ?></div>
        <div style="display:flex; gap:20px;">
          <a href="about.php"><?= __('footer_about_us') ?></a>
          <a href="pricing.php"><?= __('footer_pricing') ?></a>
          <a href="contact.php"><?= __('footer_contact_support') ?></a>
          <a href="admin/login.php" target="_blank"><?= __('footer_officer_portal') ?></a>
        </div>
      </div>
    </div>
  </footer>

  <script src="js/app.js?v=2.3"></script>
  
  <script>
    // Mobile navigation toggle
    const toggle = document.getElementById('mobileNavToggle');
    const nav = document.getElementById('navLinks');
    if (toggle && nav) {
      toggle.addEventListener('click', () => {
        nav.classList.toggle('mobile-open');
        toggle.classList.toggle('active');
      });
    }
    const modDd = document.getElementById('navModulesDropdown');
    const modToggle = document.getElementById('navModulesToggle');
    if (modDd && modToggle) {
      modToggle.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        modDd.classList.toggle('open');
      });
      document.addEventListener('click', (e) => {
        if (!modDd.contains(e.target)) modDd.classList.remove('open');
      });
    }
  </script>
</body>
</html>
