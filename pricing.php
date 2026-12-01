<?php
/**
 * EasyRide Clubs SaaS — Pricing & Plans Comparison
 * Pure PHP & Native MySQL
 */

$pageTitle = 'Subscription Plans & Pricing — EasyRide Clubs';
$pageDesc  = 'Transparent pricing for motorcycle clubs. Free Solo tier, Rookie, Cruiser, Chapter, and Federation packages. Includes interactive comparison matrix and FAQ.';
$activeNav  = 'pricing';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/saas/catalog.php';
$livePackages = saas_get_packages(true);
$isGreek = (site_lang() === 'el');
?>

  <!-- Subpage Hero Banner -->
  <section class="page-hero">
    <div class="container">
      <div class="page-breadcrumb">
        <a href="index.php">Home</a> &bull; <span>Pricing &amp; Plans</span>
      </div>
      <h1 class="page-hero-title">
        Transparent Pricing <br>
        <span class="text-gradient">Scaled to Your Club Size</span>
      </h1>
      <p class="page-hero-subtitle">
        Start for free with solo exploration, or scale up as your riding chapter expands. No surprise fees. Dedicated isolated database on all tiers.
      </p>
    </div>
  </section>

  <!-- Pricing Packages Section -->
  <section class="section pricing-section" id="pricing" style="padding-top:40px;">
    <div class="container">

      <!-- Monthly / Annual Toggle -->
      <div class="billing-toggle-wrapper">
        <span class="toggle-label active" id="monthlyLabel">Monthly Billing</span>
        <label class="switch">
          <input type="checkbox" id="billingSwitch">
          <span class="slider"></span>
        </label>
        <span class="toggle-label" id="annualLabel">Annual Billing</span>
        <span class="save-pill">2 Months Free</span>
      </div>

      <!-- Interactive Rider Count Calculator -->
      <div class="rider-calculator-card">
        <div class="calc-title">Interactive Club Size Estimator</div>
        <div class="calc-slider-container">
          <span style="font-size:0.9rem; color:var(--text-muted);">1 Rider</span>
          <input type="range" min="1" max="150" value="45" class="calc-slider" id="riderSlider">
          <span style="font-size:0.9rem; color:var(--text-muted);">150+ Riders</span>
          <div class="calc-val-badge" id="riderSliderVal">45 Riders</div>
        </div>
        <div style="margin-top:14px; font-size:0.9rem; color:var(--accent-amber);" id="recommendedPlanBadge">
          Recommended for 45 riders: <strong>Cruiser Pack (€39/mo)</strong>
        </div>
      </div>

      <!-- Dynamic Package Cards from Backoffice Catalog -->
      <div class="pricing-grid">
        <?php foreach ($livePackages as $lp):
          $lpName = $isGreek ? $lp['name_el'] : $lp['name_en'];
          $lpDesc = $isGreek ? $lp['desc_el'] : $lp['desc_en'];
          $lpCap  = $lp['max_members'] >= 9999
            ? ($isGreek ? 'Απεριόριστοι Αναβάτες' : 'Unlimited Riders')
            : ($lp['max_members'] == 1 ? ($isGreek ? '1 Μέλος (Δωρεάν)' : '1 Member (Free Forever)') : (($isGreek ? 'Έως ' : 'Up to ') . $lp['max_members'] . ($isGreek ? ' Ενεργοί Αναβάτες' : ' Active Riders')));
          $priceStr = rtrim(rtrim(number_format($lp['monthly_eur'], 2, '.', ''), '0'), '.');
        ?>
          <div class="price-card <?= $lp['is_popular'] ? 'featured' : '' ?>" data-plan="<?= htmlspecialchars($lp['slug']) ?>" id="card-<?= htmlspecialchars($lp['slug']) ?>">
            <?php if ($lp['is_popular']): ?><div class="popular-badge">MOST POPULAR</div><?php endif; ?>
            <h3 class="card-plan-name"><?= htmlspecialchars($lpName) ?></h3>
            <p class="card-plan-desc"><?= htmlspecialchars($lpDesc) ?></p>
            <div class="card-price-wrap">
              <span class="card-currency">€</span>
              <span class="card-price" id="price-<?= htmlspecialchars($lp['slug']) ?>"><?= htmlspecialchars($priceStr) ?></span>
              <span class="card-period" id="period-<?= htmlspecialchars($lp['slug']) ?>">/month</span>
            </div>
            <div class="card-rider-limit"><?= htmlspecialchars($lpCap) ?></div>
            <ul class="card-features">
              <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg><span>Folder URL (<?= htmlspecialchars(SAAS_ROOT_DOMAIN) ?>/your-club)</span></li>
              <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg><span>Isolated Club Database</span></li>
              <?php foreach ($lp['included_modules'] as $incMod): if ($incMod === 'core') continue; ?>
                <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg><span>Includes <?= htmlspecialchars(strtoupper(str_replace('_', ' ', $incMod))) ?></span></li>
              <?php endforeach; ?>
            </ul>
            <button class="btn <?= $lp['is_popular'] ? 'btn-primary' : 'btn-secondary' ?> open-checkout-btn" data-plan="<?= htmlspecialchars($lp['slug']) ?>">
              <?= $lp['monthly_eur'] <= 0 ? 'Start Free Forever' : ('Choose ' . htmlspecialchars($lpName)) ?>
            </button>
          </div>
        <?php endforeach; ?>
      </div>

    </div>
  </section>

  <!-- Complete Feature Comparison Matrix Table -->
  <section class="comparison-section">
    <div class="container">
      <div class="section-header">
        <span class="section-tag">Feature-by-Feature Breakdown</span>
        <h2 class="section-title">Compare All EasyRide Packages</h2>
        <p class="section-desc">See exactly what is included in each tier before launching your instance.</p>
      </div>

      <div class="matrix-table-wrap">
        <table class="matrix-table">
          <thead>
            <tr>
              <th style="width:30%;">Feature / Capability</th>
              <th>Solo</th>
              <th>Rookie</th>
              <th>Cruiser</th>
              <th>Chapter</th>
              <th>Federation</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td><strong>Member Capacity</strong></td>
              <td>1 Rider</td>
              <td>Up to 25</td>
              <td>Up to 50</td>
              <td>Up to 100</td>
              <td><strong>Unlimited</strong></td>
            </tr>
            <tr>
              <td><strong>Dedicated Club Folder URL (<?= htmlspecialchars(defined('SAAS_ROOT_DOMAIN') ? SAAS_ROOT_DOMAIN : 'easyrider.club') ?>/your-club)</strong></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
            </tr>
            <tr>
              <td><strong>Private Encrypted Club Vault</strong></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
            </tr>
            <tr>
              <td><strong>Mobile Ride Mode (Handlebar Wake-Lock)</strong></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
            </tr>
            <tr>
              <td><strong>Multi-Day Tours &amp; Daily Stage Dispatch</strong></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
            </tr>
            <tr>
              <td><strong>Live Ride Radar &amp; GPS Telemetry</strong></td>
              <td><span class="matrix-cross">—</span></td>
              <td>Static Route</td>
              <td><span class="matrix-check">✓ Live Real-time</span></td>
              <td><span class="matrix-check">✓ Live Real-time</span></td>
              <td><span class="matrix-check">✓ Live Real-time</span></td>
            </tr>
            <tr>
              <td><strong>Sweeper Distance Guard Alarms</strong></td>
              <td><span class="matrix-cross">—</span></td>
              <td><span class="matrix-cross">—</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
            </tr>
            <tr>
              <td><strong>Road Partners &amp; Emergency Breakdown Directory</strong></td>
              <td><span class="matrix-cross">—</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
            </tr>
            <tr>
              <td><strong>Member Roster &amp; Motorcycle Garage</strong></td>
              <td><span class="matrix-cross">—</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
            </tr>
            <tr>
              <td><strong>Emergency ICE Contacts &amp; Blood Type</strong></td>
              <td><span class="matrix-cross">—</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
            </tr>
            <tr>
              <td><strong>Automated Dues (Stripe &amp; SEPA)</strong></td>
              <td><span class="matrix-cross">—</span></td>
              <td><span class="matrix-cross">—</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
            </tr>
            <tr>
              <td><strong>After-Ride Debrief Reports &amp; Replay Sharing</strong></td>
              <td><span class="matrix-cross">—</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
              <td><span class="matrix-check">✓</span></td>
            </tr>
            <tr>
              <td><strong>Rider Safety Academy &amp; Quizzes</strong></td>
              <td><span class="matrix-cross">—</span></td>
              <td><span class="matrix-cross">—</span></td>
              <td>Add-on (+€10)</td>
              <td><span class="matrix-check">✓ Included</span></td>
              <td><span class="matrix-check">✓ Included</span></td>
            </tr>
            <tr>
              <td><strong>Club Gear &amp; Asset Inventory Depot</strong></td>
              <td><span class="matrix-cross">—</span></td>
              <td><span class="matrix-cross">—</span></td>
              <td>Add-on (+€8)</td>
              <td><span class="matrix-check">✓ Included</span></td>
              <td><span class="matrix-check">✓ Included</span></td>
            </tr>
            <tr>
              <td><strong>Custom White-Label Domain (riders.mc.com)</strong></td>
              <td><span class="matrix-cross">—</span></td>
              <td><span class="matrix-cross">—</span></td>
              <td>Add-on (+€15)</td>
              <td>Add-on (+€15)</td>
              <td><span class="matrix-check">✓ Included</span></td>
            </tr>
            <tr>
              <td><strong>Automated Non-Payment Grace Period Policy</strong></td>
              <td><span class="matrix-check">✓ 14 Days</span></td>
              <td><span class="matrix-check">✓ 14 Days</span></td>
              <td><span class="matrix-check">✓ 14 Days</span></td>
              <td><span class="matrix-check">✓ 14 Days</span></td>
              <td><span class="matrix-check">✓ Configurable</span></td>
            </tr>
            <tr>
              <td><strong>Support SLA</strong></td>
              <td>Community</td>
              <td>Email (48h)</td>
              <td>Standard (24h)</td>
              <td>Priority (12h)</td>
              <td><strong>VIP 24/7 Hotline</strong></td>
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
        <span class="section-tag">Clear Answers</span>
        <h2 class="section-title">Frequently Asked Questions</h2>
        <p class="section-desc">Everything you need to know about setting up your club on EasyRide.</p>
      </div>

      <div class="faq-grid">
        <div class="faq-item open">
          <div class="faq-question">
            <span>How does the dedicated club instance work?</span>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </div>
          <div class="faq-answer">
            Each club gets their own isolated instance with an isolated database (e.g. <code><?= htmlspecialchars(defined('SAAS_ROOT_DOMAIN') ? SAAS_ROOT_DOMAIN : 'easyrider.club') ?>/ironriders</code>). Your members' personal phone numbers, motorcycles, GPS logs, and treasury records are completely isolated from all other clubs.
          </div>
        </div>

        <div class="faq-item">
          <div class="faq-question">
            <span>What happens if our club forgets to renew or payment fails?</span>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </div>
          <div class="faq-answer">
            We understand riding season can be unpredictable! EasyRide includes an automated <strong>Grace Period</strong> (default 14 days, configurable in settings). During grace period, your club rides and data remain active with a friendly renewal banner. Only after the grace period ends without payment is access temporarily suspended.
          </div>
        </div>

        <div class="faq-item">
          <div class="faq-question">
            <span>Can we use our own custom domain like riders.ironridersmc.com?</span>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </div>
          <div class="faq-answer">
            Yes! Custom white-label domains are supported on the Federation pack. You simply point a CNAME DNS record to our cloud cluster, and our automated SSL engine handles the Let's Encrypt certificate automatically.
          </div>
        </div>

        <div class="faq-item">
          <div class="faq-question">
            <span>Can we collect member dues through EasyRide?</span>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"></polyline></svg>
          </div>
          <div class="faq-answer">
            Yes. EasyRide has built-in integration for Stripe (credit/debit cards), PayPal, and SEPA bank payments, issuing automatic digital PDF receipts and updating your club treasury ledger instantly.
          </div>
        </div>
      </div>
    </div>
  </section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
