<?php
/**
 * EasyRide Clubs SaaS — Pricing & Plans Comparison (Bilingual EN/EL, Dynamic Catalog)
 * Pure PHP & Native MySQL
 */

require_once __DIR__ . '/includes/i18n.php';
$isGreek = (site_lang() === 'el');

$pageTitle = $isGreek
    ? 'Πακέτα Συνδρομής & Τιμοκατάλογος — EasyRide Clubs'
    : 'Subscription Plans & Pricing — EasyRide Clubs';
$pageDesc  = $isGreek
    ? 'Διαφανής τιμολόγηση ανάλογα με τα ενεργά μέλη της λέσχης σας: Rookie, Cruiser, Chapter και Federation με ξεχωριστή βάση δεδομένων + Ζωντανό Demo 24 ωρών.'
    : 'Transparent pricing for motorcycle clubs: Rookie, Cruiser, Chapter, and Federation packages with a dedicated DB per club plus a 24h auto-reset live demo.';
$activeNav  = 'pricing';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/saas/catalog.php';
$livePackages = saas_get_packages(true);
$liveGpsTiers = saas_get_gps_tiers(true);
$memberScale  = saas_get_member_scale_config();
$liveAddons   = array_values(array_filter(saas_get_addons(true), static fn($a) => $a['module_key'] !== 'radar'));
$rootDomain   = defined('SAAS_ROOT_DOMAIN') ? SAAS_ROOT_DOMAIN : 'theeasyride.eu';
?>

  <!-- Subpage Hero Banner -->
  <section class="page-hero">
    <div class="container">
      <div class="page-breadcrumb">
        <a href="index.php"><?= $isGreek ? 'Αρχική' : 'Home' ?></a> &bull; <span><?= $isGreek ? 'Πακέτα & Τιμές' : 'Pricing & Plans' ?></span>
      </div>
      <h1 class="page-hero-title">
        <?= $isGreek ? 'Διαφανής Τιμολόγηση' : 'Transparent Pricing' ?> <br>
        <span class="text-gradient"><?= $isGreek ? 'Ανάλογα με τα Μέλη της Λέσχης' : 'Scaled to Your Club Size' ?></span>
      </h1>
      <p class="page-hero-subtitle">
        <?= $isGreek
            ? 'Δοκιμάστε το ζωντανό Demo 24 ωρών ή επιλέξτε πακέτο βάσει ενεργών μελών. Κάθε λέσχη αποκτά τη δική της ξεχωριστή βάση δεδομένων στο ' . htmlspecialchars($rootDomain) . '/onoma.'
            : 'Test-drive our 24h auto-reset live demo or pick a plan matching your chapter size. Every club runs on a dedicated DB at ' . htmlspecialchars($rootDomain) . '/your-club.' ?>
      </p>
    </div>
  </section>

  <!-- Pricing Packages Section -->
  <section class="section pricing-section" id="pricing" style="padding-top:40px;">
    <div class="container">

      <?php require __DIR__ . '/includes/demo_banner.php'; ?>

      <!-- Monthly / Annual Toggle -->
      <div class="billing-toggle-wrapper">
        <span class="toggle-label active" id="monthlyLabel"><?= $isGreek ? 'Μηνιαία Χρέωση' : 'Monthly Billing' ?></span>
        <label class="switch">
          <input type="checkbox" id="billingSwitch">
          <span class="slider"></span>
        </label>
        <span class="toggle-label" id="annualLabel"><?= $isGreek ? 'Ετήσια Χρέωση' : 'Annual Billing' ?></span>
        <span class="save-pill"><?= $isGreek ? '2 Μήνες Δώρο' : '2 Months Free' ?></span>
      </div>

      <!-- Interactive Rider Count Calculator (50 -> 3,000 Members) -->
      <div class="rider-calculator-card">
        <div class="calc-title"><?= $isGreek ? 'Υπολογισμός Πακέτου βάσει Ενεργών Μελών (50 – ' . number_format($memberScale['max_members']) . ')' : 'Interactive Active Club Size Estimator (50 – ' . number_format($memberScale['max_members']) . ')' ?></div>
        <div class="calc-slider-container">
          <span style="font-size:0.9rem; color:var(--text-muted);"><?= $isGreek ? '50 Μέλη' : '50 Members' ?></span>
          <input type="range"
                 min="50"
                 max="<?= (int)$memberScale['max_members'] ?>"
                 step="50"
                 value="150"
                 data-scale-min="<?= (int)$memberScale['min_members'] ?>"
                 data-scale-step="<?= (int)$memberScale['step_members'] ?>"
                 data-scale-step-eur="<?= htmlspecialchars((string)$memberScale['step_monthly_eur']) ?>"
                 data-scale-base-slug="<?= htmlspecialchars($memberScale['base_slug']) ?>"
                 class="calc-slider"
                 id="riderSlider">
          <span style="font-size:0.9rem; color:var(--text-muted);"><?= number_format($memberScale['max_members']) ?> <?= $isGreek ? 'Μέλη' : 'Members' ?></span>
          <div class="calc-val-badge" id="riderSliderVal"><?= $isGreek ? '150 Μέλη' : '150 Members' ?></div>
        </div>
        <div style="margin-top:10px; font-size:0.78rem; color:var(--text-dim);">
          <?= $isGreek ? 'Μετράνε μόνο τα ενεργά μέλη (τα απενεργοποιημένα και διαγραμμένα δεν καταναλώνουν θέσεις).' : 'Counts active members only (deactivated & deleted members do not consume quota).' ?>
        </div>
        <div style="margin-top:10px; font-size:0.9rem; color:var(--accent-amber);" id="recommendedPlanBadge">
          <?= $isGreek ? 'Προτεινόμενο για 150 ενεργά μέλη:' : 'Recommended for 150 active members:' ?> <strong>Club 150 (€25/<?= $isGreek ? 'μήνα' : 'mo' ?>)</strong>
        </div>
      </div>

      <!-- Dynamic Package Cards from Backoffice Catalog -->
      <div class="pricing-grid">
        <?php foreach ($livePackages as $lp):
          $lpName = $isGreek ? $lp['name_el'] : $lp['name_en'];
          $lpDesc = $isGreek ? $lp['desc_el'] : $lp['desc_en'];
          $lpCap  = $lp['max_members'] >= 9999
            ? ($isGreek ? 'Απεριόριστοι Αναβάτες' : 'Unlimited Riders')
            : (($isGreek ? 'Έως ' : 'Up to ') . $lp['max_members'] . ($isGreek ? ' Ενεργά Μέλη' : ' Active Members'));
          $priceStr = rtrim(rtrim(number_format($lp['monthly_eur'], 2, '.', ''), '0'), '.');
          $salePrev = saas_get_package_sale_preview($lp, $__activeCampaign ?? null);
        ?>
          <div class="price-card <?= $lp['is_popular'] ? 'featured' : '' ?>"
               data-plan="<?= htmlspecialchars($lp['slug']) ?>"
               data-max-members="<?= (int)$lp['max_members'] ?>"
               data-monthly="<?= htmlspecialchars((string)$lp['monthly_eur']) ?>"
               data-annual="<?= htmlspecialchars((string)$lp['annual_eur']) ?>"
               id="card-<?= htmlspecialchars($lp['slug']) ?>">
            <?php if ($salePrev): ?>
              <div class="popular-badge" style="background:linear-gradient(135deg,#10b981,#059669); color:#fff;">
                <?= htmlspecialchars($isGreek ? $salePrev['save_label_el'] : $salePrev['save_label_en']) ?>
              </div>
            <?php elseif ($lp['is_popular']): ?>
              <div class="popular-badge"><?= $isGreek ? 'ΠΙΟ ΔΗΜΟΦΙΛΕΣ' : 'MOST POPULAR' ?></div>
            <?php endif; ?>
            <h3 class="card-plan-name"><?= htmlspecialchars($lpName) ?></h3>
            <p class="card-plan-desc"><?= htmlspecialchars($lpDesc) ?></p>
            <div class="card-price-wrap">
              <?php if ($salePrev): ?>
                <span style="text-decoration:line-through; color:#64748b; font-size:1.15rem; margin-right:6px;">€<?= htmlspecialchars($salePrev['original_str']) ?></span>
                <span class="card-currency" style="color:#10b981;">€</span>
                <span class="card-price" id="price-<?= htmlspecialchars($lp['slug']) ?>" style="color:#10b981;"><?= htmlspecialchars($salePrev['sale_str']) ?></span>
              <?php else: ?>
                <span class="card-currency">€</span>
                <span class="card-price" id="price-<?= htmlspecialchars($lp['slug']) ?>"><?= htmlspecialchars($priceStr) ?></span>
              <?php endif; ?>
              <span class="card-period" id="period-<?= htmlspecialchars($lp['slug']) ?>">/<?= $isGreek ? 'μήνα' : 'month' ?></span>
            </div>
            <div class="card-rider-limit"><?= htmlspecialchars($lpCap) ?></div>
            <ul class="card-features">
              <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg><span><?= $isGreek ? 'Διεύθυνση' : 'Folder URL' ?> (<?= htmlspecialchars($rootDomain) ?>/<?= $isGreek ? 'onoma' : 'your-club' ?>)</span></li>
              <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg><span><?= $isGreek ? 'Ξεχωριστή Βάση Δεδομένων' : 'Dedicated DB' ?></span></li>
              <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg><span><?= $isGreek ? 'Μόνο ενεργά μέλη στο όριο' : 'Active-only member count' ?></span></li>
              <?php foreach ($lp['included_modules'] as $incMod): if ($incMod === 'core') continue; ?>
                <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg><span><?= $isGreek ? 'Περιλαμβάνει ' : 'Includes ' ?><?= htmlspecialchars(strtoupper(str_replace('_', ' ', $incMod))) ?></span></li>
              <?php endforeach; ?>
            </ul>
            <button class="btn <?= $lp['is_popular'] ? 'btn-primary' : 'btn-secondary' ?> open-checkout-btn"
                    data-plan="<?= htmlspecialchars($lp['slug']) ?>"
                    data-max-members="<?= (int)$lp['max_members'] ?>"
                    <?= $salePrev ? ('data-coupon="' . htmlspecialchars($salePrev['coupon_code']) . '"') : '' ?>>
              <?= $lp['monthly_eur'] <= 0
                  ? ($isGreek ? 'Δωρεάν Έναρξη' : 'Start Free Forever')
                  : (($isGreek ? 'Επιλογή ' : 'Choose ') . htmlspecialchars($lpName)) ?>
            </button>
          </div>
        <?php endforeach; ?>
      </div>

      <!-- Separate Live GPS Radar Packages (5 / 10 / 15 / 20 / 30) -->
      <div style="margin-top:44px; background:rgba(16, 20, 28, 0.85); border:1px solid rgba(56, 189, 248, 0.3); border-radius:var(--radius-lg); padding:28px;">
        <div style="display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:12px; margin-bottom:20px;">
          <div>
            <span style="font-size:0.78rem; font-weight:700; text-transform:uppercase; letter-spacing:1px; color:#38bdf8;">
              📡 <?= $isGreek ? 'ΞΕΧΩΡΙΣΤΟ ΕΠΙΧΕΙΡΗΣΙΑΚΟ ΠΑΚΕΤΟ' : 'SEPARATE OPERATIONS ADD-ON' ?>
            </span>
            <h3 style="margin:6px 0 4px; font-family:'Outfit',sans-serif; font-size:1.5rem;">
              <?= $isGreek ? 'Πακέτα Live GPS Radar (5 – 30 Θέσεις)' : 'Live GPS Radar Tiers (5 – 30 Slots)' ?>
            </h3>
            <p style="margin:0; font-size:0.88rem; color:var(--text-muted);">
              <?= $isGreek
                  ? 'Πληρώστε μόνο για όσους αναβάτες χρειάζονται Live GPS στις διαδρομές σας — ανεξάρτητα από τα 200+ μέλη του ρόστερ σας. Με switch ανά μέλος & κοινό pool αν τρέχουν 2 εκδρομές την ίδια μέρα.'
                  : 'Pay only for riders who need Live GPS telemetry — independent of your club roster. Per-rider admin switch & shared pool across same-day rides.' ?>
            </p>
          </div>
          <a href="stack-calculator.php" class="btn btn-outline btn-sm"><?= $isGreek ? 'Συνδυασμός στο Calculator →' : 'Build Custom Stack →' ?></a>
        </div>
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:12px;">
          <?php foreach ($liveGpsTiers as $gt):
            $gName = $isGreek ? $gt['name_el'] : $gt['name_en'];
            $gDesc = $isGreek ? $gt['desc_el'] : $gt['desc_en'];
            $gPrice = rtrim(rtrim(number_format((float)$gt['monthly_eur'], 2, '.', ''), '0'), '.');
          ?>
            <div style="background:#090b0e; border:1px solid rgba(56, 189, 248, 0.25); border-radius:12px; padding:16px; display:flex; flex-direction:column; justify-content:space-between; gap:10px;">
              <div>
                <div style="font-weight:700; color:#38bdf8; font-size:1rem;"><?= htmlspecialchars($gName) ?></div>
                <div style="font-family:'Outfit',sans-serif; font-size:1.5rem; font-weight:800; color:#fff; margin:4px 0;">+€<?= $gPrice ?><span style="font-size:0.8rem; color:var(--text-dim);">/<?= $isGreek ? 'μήνα' : 'mo' ?></span></div>
                <div style="font-size:0.78rem; color:var(--text-muted);"><?= htmlspecialchars($gDesc) ?></div>
              </div>
              <button type="button" class="btn btn-secondary btn-sm open-checkout-btn" data-plan="club-150" data-radar-tier="<?= htmlspecialchars($gt['slug']) ?>" style="width:100%;">
                <?= $isGreek ? 'Επιλογή' : 'Select' ?>
              </button>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

    </div>
  </section>

  <!-- Complete Feature Comparison Matrix Table (Dynamic from Backoffice Packages) -->
  <section class="comparison-section">
    <div class="container">
      <div class="section-header">
        <span class="section-tag"><?= $isGreek ? 'Αναλυτική Σύγκριση' : 'Feature-by-Feature Breakdown' ?></span>
        <h2 class="section-title"><?= $isGreek ? 'Συγκρίνετε Όλα τα Πακέτα' : 'Compare All EasyRide Packages' ?></h2>
        <p class="section-desc"><?= $isGreek ? 'Δείτε αναλυτικά τι περιλαμβάνει κάθε πακέτο από το Backoffice.' : 'See exactly what is included in each tier before launching your instance.' ?></p>
      </div>

      <div class="matrix-table-wrap">
        <table class="matrix-table">
          <thead>
            <tr>
              <th style="width:30%;"><?= $isGreek ? 'Δυνατότητα / Υποσύστημα' : 'Feature / Capability' ?></th>
              <?php foreach ($livePackages as $lp): ?>
                <th><?= htmlspecialchars($isGreek ? $lp['name_el'] : $lp['name_en']) ?></th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td><strong><?= $isGreek ? 'Όριο Μελών' : 'Member Capacity' ?></strong></td>
              <?php foreach ($livePackages as $lp): ?>
                <td>
                  <?php if ($lp['max_members'] >= 9999): ?>
                    <strong><?= $isGreek ? 'Απεριόριστοι' : 'Unlimited' ?></strong>
                  <?php elseif ($lp['max_members'] == 1): ?>
                    <?= $isGreek ? '1 Αναβάτης' : '1 Rider' ?>
                  <?php else: ?>
                    <?= ($isGreek ? 'Έως ' : 'Up to ') . (int)$lp['max_members'] ?>
                  <?php endif; ?>
                </td>
              <?php endforeach; ?>
            </tr>
            <tr>
              <td><strong><?= $isGreek ? 'Διεύθυνση Φακέλου (' . htmlspecialchars($rootDomain) . '/onoma)' : 'Dedicated Club Folder URL (' . htmlspecialchars($rootDomain) . '/your-club)' ?></strong></td>
              <?php foreach ($livePackages as $lp): ?><td><span class="matrix-check">✓</span></td><?php endforeach; ?>
            </tr>
            <tr>
              <td><strong><?= $isGreek ? 'Ξεχωριστή Βάση Δεδομένων & Συνεδρία' : 'Dedicated DB & Session' ?></strong></td>
              <?php foreach ($livePackages as $lp): ?><td><span class="matrix-check">✓</span></td><?php endforeach; ?>
            </tr>
            <tr>
              <td><strong><?= $isGreek ? 'Mobile Ride Mode (Wake-Lock Οθόνης)' : 'Mobile Ride Mode (Handlebar Wake-Lock)' ?></strong></td>
              <?php foreach ($livePackages as $lp): ?><td><span class="matrix-check">✓</span></td><?php endforeach; ?>
            </tr>
            <tr>
              <td><strong><?= $isGreek ? 'Πολυήμερες Εκδρομές & Στάδια GPX' : 'Multi-Day Tours & Daily Stage Dispatch' ?></strong></td>
              <?php foreach ($livePackages as $lp): ?><td><span class="matrix-check">✓</span></td><?php endforeach; ?>
            </tr>
            <tr>
              <td><strong><?= $isGreek ? 'Μητρώο Μελών, Γκαράζ & ICE Αίματος' : 'Member Roster, Garage & ICE Blood Type' ?></strong></td>
              <?php foreach ($livePackages as $lp): ?>
                <td><?= $lp['max_members'] > 1 ? '<span class="matrix-check">✓</span>' : '<span class="matrix-cross">—</span>' ?></td>
              <?php endforeach; ?>
            </tr>
            <?php foreach ($liveAddons as $la):
              $mKey = $la['module_key'];
              $laName = $isGreek ? $la['name_el'] : $la['name_en'];
              $laPrice = rtrim(rtrim(number_format($la['monthly_eur'], 2, '.', ''), '0'), '.');
            ?>
              <tr>
                <td><strong><?= htmlspecialchars($laName) ?></strong></td>
                <?php foreach ($livePackages as $lp):
                  $inc = in_array($mKey, $lp['included_modules'], true) || ($mKey === 'radar' && in_array('live_radar', $lp['included_modules'], true));
                ?>
                  <td>
                    <?php if ($inc): ?>
                      <span class="matrix-check">✓ <?= $isGreek ? 'Περιλαμβάνεται' : 'Included' ?></span>
                    <?php elseif ($lp['monthly_eur'] <= 0): ?>
                      <span class="matrix-cross">—</span>
                    <?php else: ?>
                      <?= $isGreek ? 'Πρόσθετο' : 'Add-on' ?> (+€<?= $laPrice ?>)
                    <?php endif; ?>
                  </td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
            <tr>
              <td><strong><?= $isGreek ? 'Περίοδος Χάριτος Μη Πληρωμής' : 'Automated Non-Payment Grace Period' ?></strong></td>
              <?php foreach ($livePackages as $lp): ?>
                <td><span class="matrix-check">✓ <?= $isGreek ? '14 Ημέρες' : '14 Days' ?></span></td>
              <?php endforeach; ?>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </section>

  <!-- FAQ Section -->
  <section class="section" id="faq" style="background:#090b0e;">
    <div class="container">
      <div class="section-header">
        <span class="section-tag"><?= $isGreek ? 'Σαφείς Απαντήσεις' : 'Clear Answers' ?></span>
        <h2 class="section-title"><?= $isGreek ? 'Συχνές Ερωτήσεις' : 'Frequently Asked Questions' ?></h2>
        <p class="section-desc"><?= $isGreek ? 'Όλα όσα χρειάζεστε για την ενεργοποίηση της λέσχης σας.' : 'Everything you need to know about setting up your club on EasyRide.' ?></p>
      </div>

      <div class="faq-grid">
        <div class="faq-item open">
          <div class="faq-question">
            <span><?= $isGreek ? 'Πώς λειτουργεί η ξεχωριστή διεύθυνση κάθε λέσχης;' : 'How does the dedicated club instance work?' ?></span>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </div>
          <div class="faq-answer">
            <?= $isGreek
                ? 'Κάθε λέσχη αποκτά τη δική της ξεχωριστή εφαρμογή &amp; βάση δεδομένων στη διεύθυνση <code>' . htmlspecialchars($rootDomain) . '/creteriders</code>. Τα τηλέφωνα, οι μοτοσικλέτες και τα στίγματα GPS παραμένουν 100% ιδιωτικά.'
                : 'Each club gets its own dedicated instance and dedicated DB at <code>' . htmlspecialchars($rootDomain) . '/ironriders</code>. Member phone numbers, motorcycles, GPS logs, and treasury records stay 100% separate from other clubs.' ?>
          </div>
        </div>

        <div class="faq-item">
          <div class="faq-question">
            <span><?= $isGreek ? 'Τι συμβαίνει αν καθυστερήσει μια ανανέωση πληρωμής;' : 'What happens if our club forgets to renew or payment fails?' ?></span>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </div>
          <div class="faq-answer">
            <?= $isGreek
                ? 'Ενεργοποιείται αυτόματα <strong>Περίοδος Χάριτος</strong> (προεπιλογή 14 ημέρες), ώστε οι εκδρομές και το Ride Mode να συνεχίζουν κανονικά με ειδοποίηση ανανέωσης προς τον διαχειριστή.'
                : 'EasyRide includes an automated <strong>Grace Period</strong> (default 14 days, configurable in settings). During grace period, club rides and data remain active with a renewal banner before any lockout occurs.' ?>
          </div>
        </div>

        <div class="faq-item">
          <div class="faq-question">
            <span><?= $isGreek ? 'Μπορούμε να χρησιμοποιήσουμε δικό μας domain;' : 'Can we use our own custom domain like riders.ironridersmc.com?' ?></span>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </div>
          <div class="faq-answer">
            <?= $isGreek
                ? 'Ναι, το υποσύστημα Custom Domain υποστηρίζεται στο πακέτο Federation ή ως πρόσθετο σε οποιοδήποτε πακέτο λέσχης.'
                : 'Yes! Custom white-label domains are included in the Federation pack or available as an add-on via DNS CNAME routing.' ?>
          </div>
        </div>

        <div class="faq-item">
          <div class="faq-question">
            <span><?= $isGreek ? 'Ποιοι τρόποι πληρωμής υποστηρίζονται για τη λέσχη;' : 'Which payment gateways are supported?' ?></span>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </div>
          <div class="faq-answer">
            <?= $isGreek
                ? 'Υποστηρίζονται Apple Pay, Google Pay, κάρτες Stripe, PayPal, τραπεζική κατάθεση (IBAN / έμβασμα) και Ελληνικό IRIS QR με αυτόματη ενεργοποίηση.'
                : 'We support Apple Pay, Google Pay, Stripe cards, PayPal Checkout, and Bank Deposit (IBAN wire transfers) with instant automated activation.' ?>
          </div>
        </div>
      </div>
    </div>
  </section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
