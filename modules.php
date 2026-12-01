<?php
/**
 * EasyRide Clubs — Modular Add-on Ecosystem
 */

$pageTitle = 'Modular Add-on Ecosystem — EasyRide Clubs';
$pageDesc  = 'Build your tailored motorcycle club operating stack. Add Multi-Day Tours, Mobile Ride Mode, Road Partners Network, Live Radar, and Automated Dues dynamically.';
$activeNav  = 'modules';

require_once __DIR__ . '/includes/header.php';
?>

  <!-- Subpage Hero Banner -->
  <section class="page-hero">
    <div class="container">
      <div class="page-breadcrumb">
        <a href="index.php">Home</a> &bull; <span>Modular Add-ons</span>
      </div>
      <h1 class="page-hero-title">
        Custom Club Stack &amp; <br>
        <span class="text-gradient">Specialized Feature Modules</span>
      </h1>
      <p class="page-hero-subtitle">
        Every motorcycle club operates differently. A touring club prioritizes multi-day stage dispatch and live GPS formation radar, while an established MC focuses on automated dues collection and road partner garages. Enable only what your pack needs.
      </p>
    </div>
  </section>

  <!-- Interactive Modular Stack Calculator -->
  <section class="section" id="calculator" style="padding-top:50px;">
    <div class="container">
      <div class="section-header">
        <span class="section-tag">Interactive Pricing Configurator</span>
        <h2 class="section-title">Build Your Tailored Club Operating Stack</h2>
        <p class="section-desc">Select your rider capacity tier and toggle specialized extensions to calculate your exact monthly investment.</p>
      </div>

      <div style="background:rgba(16, 20, 28, 0.85); border:1px solid rgba(232, 121, 44, 0.3); border-radius:var(--radius-lg); padding:36px; max-width:880px; margin:0 auto 60px; box-shadow:0 20px 60px rgba(0,0,0,0.6);">
        
        <!-- Base Tier Selector -->
        <div style="margin-bottom:28px;">
          <label style="font-weight:700; font-size:0.95rem; color:var(--text-main); display:block; margin-bottom:10px;">
            1. Select Your Pack Capacity:
          </label>
          <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(140px, 1fr)); gap:10px;">
            <button type="button" class="btn btn-outline tier-select-btn" data-price="0" data-riders="1" onclick="setCalcTier('solo', 0, this)">
              Solo (€0)
            </button>
            <button type="button" class="btn btn-outline tier-select-btn active" data-price="19" data-riders="25" onclick="setCalcTier('rookie', 19, this)">
              Rookie (€19)
            </button>
            <button type="button" class="btn btn-outline tier-select-btn" data-price="39" data-riders="50" onclick="setCalcTier('cruiser', 39, this)">
              Cruiser (€39)
            </button>
            <button type="button" class="btn btn-outline tier-select-btn" data-price="69" data-riders="100" onclick="setCalcTier('chapter', 69, this)">
              Chapter (€69)
            </button>
            <button type="button" class="btn btn-outline tier-select-btn" data-price="119" data-riders="250" onclick="setCalcTier('federation', 119, this)">
              Federation (€119)
            </button>
          </div>
        </div>

        <!-- Modules Toggles -->
        <div style="margin-bottom:28px;">
          <label style="font-weight:700; font-size:0.95rem; color:var(--text-main); display:block; margin-bottom:12px;">
            2. Choose Specialized Club Modules:
          </label>

          <!-- Module 1: Radar -->
          <div class="module-item">
            <div class="module-info">
              <span class="module-icon">📡</span>
              <div>
                <div style="font-weight:700; font-size:0.95rem;">Live Ride Radar &amp; Sweeper Telemetry <span style="color:var(--accent-amber);">+€15/mo</span></div>
                <div style="font-size:0.8rem; color:var(--text-dim);">Live GPS convoy tracking, sweeper rear guard alarms, and voice broadcasts.</div>
              </div>
            </div>
            <label class="switch">
              <input type="checkbox" class="calc-mod-checkbox" data-cost="15" checked onchange="recalcCustomStack()">
              <span class="slider"></span>
            </label>
          </div>

          <!-- Module 2: Multi-Day Tours -->
          <div class="module-item">
            <div class="module-info">
              <span class="module-icon">🗺️</span>
              <div>
                <div style="font-weight:700; font-size:0.95rem;">Multi-Day Tour &amp; Stage Dispatch Planner <span style="color:var(--accent-amber);">+€12/mo</span></div>
                <div style="font-size:0.8rem; color:var(--text-dim);">Multi-day itineraries, daily stages with elevation/distance stats, and muster points.</div>
              </div>
            </div>
            <label class="switch">
              <input type="checkbox" class="calc-mod-checkbox" data-cost="12" checked onchange="recalcCustomStack()">
              <span class="slider"></span>
            </label>
          </div>

          <!-- Module 3: Road Partners -->
          <div class="module-item">
            <div class="module-info">
              <span class="module-icon">🛠️</span>
              <div>
                <div style="font-weight:700; font-size:0.95rem;">Road Partners &amp; 24/7 Emergency Directory <span style="color:var(--accent-amber);">+€10/mo</span></div>
                <div style="font-size:0.8rem; color:var(--text-dim);">Verified motorcycle mechanics, tire shops, and towing services with 1-tap SOS call.</div>
              </div>
            </div>
            <label class="switch">
              <input type="checkbox" class="calc-mod-checkbox" data-cost="10" checked onchange="recalcCustomStack()">
              <span class="slider"></span>
            </label>
          </div>

          <!-- Module 4: Academy -->
          <div class="module-item">
            <div class="module-info">
              <span class="module-icon">🎓</span>
              <div>
                <div style="font-weight:700; font-size:0.95rem;">Rider Academy &amp; Safety Question Pool <span style="color:var(--accent-amber);">+€10/mo</span></div>
                <div style="font-size:0.8rem; color:var(--text-dim);">Rider certifications, formation hand signals, and interactive safety exams.</div>
              </div>
            </div>
            <label class="switch">
              <input type="checkbox" class="calc-mod-checkbox" data-cost="10" onchange="recalcCustomStack()">
              <span class="slider"></span>
            </label>
          </div>

          <!-- Module 5: Treasury -->
          <div class="module-item">
            <div class="module-info">
              <span class="module-icon">💳</span>
              <div>
                <div style="font-weight:700; font-size:0.95rem;">Club Treasury &amp; Automated Dues (Stripe / SEPA) <span style="color:var(--accent-amber);">+€10/mo</span></div>
                <div style="font-size:0.8rem; color:var(--text-dim);">SEPA bank transfer reconciliation, recurring card payments &amp; digital receipts.</div>
              </div>
            </div>
            <label class="switch">
              <input type="checkbox" class="calc-mod-checkbox" data-cost="10" checked onchange="recalcCustomStack()">
              <span class="slider"></span>
            </label>
          </div>

          <!-- Module 6: Inventory -->
          <div class="module-item">
            <div class="module-info">
              <span class="module-icon">📦</span>
              <div>
                <div style="font-weight:700; font-size:0.95rem;">Club Depot &amp; Gear Inventory <span style="color:var(--accent-amber);">+€8/mo</span></div>
                <div style="font-size:0.8rem; color:var(--text-dim);">Club patches, safety vests, communication radios, and equipment loan tracking.</div>
              </div>
            </div>
            <label class="switch">
              <input type="checkbox" class="calc-mod-checkbox" data-cost="8" onchange="recalcCustomStack()">
              <span class="slider"></span>
            </label>
          </div>

          <!-- Module 7: Domain -->
          <div class="module-item">
            <div class="module-info">
              <span class="module-icon">🌐</span>
              <div>
                <div style="font-weight:700; font-size:0.95rem;">Custom Club White-Label Domain <span style="color:var(--accent-amber);">+€15/mo</span></div>
                <div style="font-size:0.8rem; color:var(--text-dim);">Use riders.yourclub.com with custom club crest and bank-grade SSL encryption.</div>
              </div>
            </div>
            <label class="switch">
              <input type="checkbox" class="calc-mod-checkbox" data-cost="15" onchange="recalcCustomStack()">
              <span class="slider"></span>
            </label>
          </div>
        </div>

        <!-- Calculated Summary Box -->
        <div style="background:#090b0e; border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:20px 24px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
          <div>
            <div style="font-size:0.85rem; color:var(--text-dim); text-transform:uppercase; font-weight:700;">Calculated Monthly Investment</div>
            <div style="font-family:'Outfit',sans-serif; font-size:2.4rem; font-weight:800; color:var(--accent-amber);" id="calcStackDisplay">
              €66.00 <span style="font-size:1rem; color:var(--text-muted); font-weight:500;">/ month</span>
            </div>
          </div>
          <button class="btn btn-primary btn-lg open-checkout-btn" data-plan="rookie" id="btnLaunchCustomStack">
            Launch This Pack &rarr;
          </button>
        </div>

      </div>

    </div>
  </section>

  <!-- Detailed Module Catalog Cards -->
  <section class="section" style="padding-top:0;">
    <div class="container">
      <div class="section-header">
        <span class="section-tag">Feature Directory</span>
        <h2 class="section-title">Deep Dive into EasyRide Capabilities</h2>
      </div>

      <div class="module-catalog-grid">
        
        <!-- Module Card 1: Radar -->
        <div class="module-catalog-card" id="live_radar">
          <div class="module-badge-icon">📡</div>
          <div style="font-size:0.8rem; color:var(--accent-orange); font-weight:700; text-transform:uppercase;">FORMATION &amp; SAFETY</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.5rem; margin:8px 0 12px; color:var(--text-main);">Live Ride Radar &amp; Sweeper Telemetry</h3>
          <p style="color:var(--text-muted); font-size:0.92rem; line-height:1.6; margin-bottom:20px; flex:1;">
            Transforms motorcycle convoys into a connected tactical unit. The Road Captain tracks formation speed, distances between riders, and receives instant sweeper breakdown alerts.
          </p>
          <div style="font-family:'Outfit',sans-serif; font-size:1.6rem; font-weight:800; color:var(--accent-amber); margin-bottom:16px;">+€15 <span style="font-size:0.85rem; color:var(--text-muted); font-weight:normal;">/ month</span></div>
          <ul style="list-style:none; padding:0; margin:0 0 20px; font-size:0.85rem; color:var(--text-muted); line-height:1.8;">
            <li>✓ Sweeper distance &amp; pack separation alarms</li>
            <li>✓ Live GPS coordinate telemetry on high-contrast map</li>
            <li>✓ 1-tap emergency breakdown broadcasts</li>
            <li>✓ Automatic formation status indicators</li>
          </ul>
        </div>

        <!-- Module Card 2: Multi-Day Tours -->
        <div class="module-catalog-card" id="multiday_tours">
          <div class="module-badge-icon">🗺️</div>
          <div style="font-size:0.8rem; color:var(--accent-orange); font-weight:700; text-transform:uppercase;">TOURING &amp; RALLIES</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.5rem; margin:8px 0 12px; color:var(--text-main);">Multi-Day Tours &amp; Daily Stage Dispatch</h3>
          <p style="color:var(--text-muted); font-size:0.92rem; line-height:1.6; margin-bottom:20px; flex:1;">
            Plan comprehensive cross-country expeditions. Road Captains organize trips day-by-day with independent GPX routes, overnight lodging, fuel stops, and muster points.
          </p>
          <div style="font-family:'Outfit',sans-serif; font-size:1.6rem; font-weight:800; color:var(--accent-amber); margin-bottom:16px;">+€12 <span style="font-size:0.85rem; color:var(--text-muted); font-weight:normal;">/ month</span></div>
          <ul style="list-style:none; padding:0; margin:0 0 20px; font-size:0.85rem; color:var(--text-muted); line-height:1.8;">
            <li>✓ Multi-day stage tabs with individual GPX tracks</li>
            <li>✓ Stage distance, duration &amp; elevation profile badges</li>
            <li>✓ Muster points, fuel stops &amp; overnight hotels</li>
            <li>✓ 1-click GPX download directly to navigation devices</li>
          </ul>
        </div>

        <!-- Module Card 3: Road Partners -->
        <div class="module-catalog-card" id="road_partners">
          <div class="module-badge-icon">🛠️</div>
          <div style="font-size:0.8rem; color:var(--accent-orange); font-weight:700; text-transform:uppercase;">EMERGENCY &amp; REPAIR</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.5rem; margin:8px 0 12px; color:var(--text-main);">Road Partners &amp; 24/7 SOS Network</h3>
          <p style="color:var(--text-muted); font-size:0.92rem; line-height:1.6; margin-bottom:20px; flex:1;">
            Never leave a rider stranded. A curated directory of trusted motorcycle garages, tire shops, and 24/7 roadside recovery services displayed directly along your ride route.
          </p>
          <div style="font-family:'Outfit',sans-serif; font-size:1.6rem; font-weight:800; color:var(--accent-amber); margin-bottom:16px;">+€10 <span style="font-size:0.85rem; color:var(--text-muted); font-weight:normal;">/ month</span></div>
          <ul style="list-style:none; padding:0; margin:0 0 20px; font-size:0.85rem; color:var(--text-muted); line-height:1.8;">
            <li>✓ Vetted motorcycle garages &amp; tire specialists</li>
            <li>✓ 24/7 roadside towing &amp; recovery contacts</li>
            <li>✓ Instant 1-tap phone dispatch during emergencies</li>
            <li>✓ Integrated into Live Ride Mode map view</li>
          </ul>
        </div>

        <!-- Module Card 4: Academy -->
        <div class="module-catalog-card" id="academy">
          <div class="module-badge-icon">🎓</div>
          <div style="font-size:0.8rem; color:var(--accent-orange); font-weight:700; text-transform:uppercase;">TRAINING &amp; EDUCATION</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.5rem; margin:8px 0 12px; color:var(--text-main);">Rider Academy &amp; Safety Question Pool</h3>
          <p style="color:var(--text-muted); font-size:0.92rem; line-height:1.6; margin-bottom:20px; flex:1;">
            Train prospects and members on staggered convoy spacing, emergency braking, counter-steering techniques, and road captain hand gestures.
          </p>
          <div style="font-family:'Outfit',sans-serif; font-size:1.6rem; font-weight:800; color:var(--accent-amber); margin-bottom:16px;">+€10 <span style="font-size:0.85rem; color:var(--text-muted); font-weight:normal;">/ month</span></div>
          <ul style="list-style:none; padding:0; margin:0 0 20px; font-size:0.85rem; color:var(--text-muted); line-height:1.8;">
            <li>✓ Interactive safety quizzes &amp; exam question pool</li>
            <li>✓ Club convoy hand signal interactive guide</li>
            <li>✓ Certified Road Captain pre-ride safety checklists</li>
            <li>✓ Prospect training progression tracking</li>
          </ul>
        </div>

        <!-- Module Card 5: Treasury -->
        <div class="module-catalog-card" id="treasury">
          <div class="module-badge-icon">💳</div>
          <div style="font-size:0.8rem; color:var(--accent-orange); font-weight:700; text-transform:uppercase;">FINANCE &amp; DUES</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.5rem; margin:8px 0 12px; color:var(--text-main);">Club Treasury &amp; Automated Dues</h3>
          <p style="color:var(--text-muted); font-size:0.92rem; line-height:1.6; margin-bottom:20px; flex:1;">
            Empower your club treasurer with automated dues collection, SEPA bank transfers, Stripe card renewals, and digital receipts.
          </p>
          <div style="font-family:'Outfit',sans-serif; font-size:1.6rem; font-weight:800; color:var(--accent-amber); margin-bottom:16px;">+€10 <span style="font-size:0.85rem; color:var(--text-muted); font-weight:normal;">/ month</span></div>
          <ul style="list-style:none; padding:0; margin:0 0 20px; font-size:0.85rem; color:var(--text-muted); line-height:1.8;">
            <li>✓ Instant SEPA &amp; bank transfer tracking</li>
            <li>✓ Automated recurring card dues via Stripe</li>
            <li>✓ Printable PDF payment receipts for members</li>
            <li>✓ Complete financial ledger &amp; exportable records</li>
          </ul>
        </div>

        <!-- Module Card 6: Inventory -->
        <div class="module-catalog-card" id="inventory">
          <div class="module-badge-icon">📦</div>
          <div style="font-size:0.8rem; color:var(--accent-orange); font-weight:700; text-transform:uppercase;">DEPOT &amp; ASSETS</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.5rem; margin:8px 0 12px; color:var(--text-main);">Club Depot &amp; Gear Inventory</h3>
          <p style="color:var(--text-muted); font-size:0.92rem; line-height:1.6; margin-bottom:20px; flex:1;">
            Keep track of club patches, high-vis road captain vests, two-way walkie-talkies, and mechanical repair toolkits loaned out to members.
          </p>
          <div style="font-family:'Outfit',sans-serif; font-size:1.6rem; font-weight:800; color:var(--accent-amber); margin-bottom:16px;">+€8 <span style="font-size:0.85rem; color:var(--text-muted); font-weight:normal;">/ month</span></div>
          <ul style="list-style:none; padding:0; margin:0 0 20px; font-size:0.85rem; color:var(--text-muted); line-height:1.8;">
            <li>✓ Asset custody &amp; member sign-out records</li>
            <li>✓ Club patch, rocker &amp; vest inventory management</li>
            <li>✓ Radio frequency &amp; communications log</li>
            <li>✓ Emergency first-aid kit shelf expiry alerts</li>
          </ul>
        </div>

        <!-- Module Card 7: Domain -->
        <div class="module-catalog-card" id="domain">
          <div class="module-badge-icon">🌐</div>
          <div style="font-size:0.8rem; color:var(--accent-orange); font-weight:700; text-transform:uppercase;">BRANDING &amp; IDENTITY</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.5rem; margin:8px 0 12px; color:var(--text-main);">Custom White-Label Club Domain</h3>
          <p style="color:var(--text-muted); font-size:0.92rem; line-height:1.6; margin-bottom:20px; flex:1;">
            Operate under your own club's identity (e.g. <code>riders.ironridersmc.com</code>) with dedicated club crest, custom colors, and enterprise encryption.
          </p>
          <div style="font-family:'Outfit',sans-serif; font-size:1.6rem; font-weight:800; color:var(--accent-amber); margin-bottom:16px;">+€15 <span style="font-size:0.85rem; color:var(--text-muted); font-weight:normal;">/ month</span></div>
          <ul style="list-style:none; padding:0; margin:0 0 20px; font-size:0.85rem; color:var(--text-muted); line-height:1.8;">
            <li>✓ Dedicated custom CNAME domain mapping</li>
            <li>✓ Automated end-to-end SSL encryption</li>
            <li>✓ Club emblem and custom colors throughout</li>
            <li>✓ Branded member email notification dispatch</li>
          </ul>
        </div>

      </div>
    </div>
  </section>

  <!-- Interactive JavaScript for Calculator -->
  <script>
    let currentCalcBase = 19;
    let currentTierSlug = 'rookie';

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
      document.getElementById('calcStackDisplay').innerHTML = `€${total.toFixed(2)} <span style="font-size:1rem; color:var(--text-muted); font-weight:500;">/ month</span>`;
      
      const launchBtn = document.getElementById('btnLaunchCustomStack');
      if (launchBtn) {
        launchBtn.setAttribute('data-plan', currentTierSlug);
      }
    }
  </script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
