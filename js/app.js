/**
 * EasyRide Clubs SaaS — Interactive Application Logic
 */

document.addEventListener('DOMContentLoaded', () => {
  initSiteLangDropdown();
  initSubdomainChecker();
  initBillingToggle();
  initRiderCalculator();
  initPricingModeTabs();
  initModularStackBuilder();
  initShowcaseTabs();
  initFaqAccordion();
  initCheckoutModal();
  initAdminPreview();
  initSimulatedRadar();
  initSafariMockupSwitcher();
  initHeroVehicleSlider();
  initFooterNewsletter();
});

// Pricing Data
const PRICING_DATA = {
  monthly: [
    { id: 'rookie', price: '19', period: '/month', riderLimit: 'Up to 25 Riders', billingNote: 'Billed monthly' },
    { id: 'cruiser', price: '39', period: '/month', riderLimit: 'Up to 50 Riders', billingNote: 'Billed monthly' },
    { id: 'chapter', price: '69', period: '/month', riderLimit: 'Up to 100 Riders', billingNote: 'Billed monthly' },
    { id: 'federation', price: '119', period: '/month', riderLimit: 'Unlimited Riders (100+)', billingNote: 'Billed monthly' }
  ],
  annual: [
    { id: 'rookie', price: '15', period: '/mo billed €180/yr', riderLimit: 'Up to 25 Riders', billingNote: 'Save €48/year' },
    { id: 'cruiser', price: '31', period: '/mo billed €372/yr', riderLimit: 'Up to 50 Riders', billingNote: 'Save €96/year' },
    { id: 'chapter', price: '55', period: '/mo billed €660/yr', riderLimit: 'Up to 100 Riders', billingNote: 'Save €168/year' },
    { id: 'federation', price: '95', period: '/mo billed €1,140/yr', riderLimit: 'Unlimited Riders (100+)', billingNote: 'Save €288/year' }
  ]
};

/**
 * 0. Site Language Switcher Dropdown
 */
function initSiteLangDropdown() {
  const toggle = document.getElementById('siteLangToggle');
  const dropdown = document.querySelector('.site-lang-dropdown');
  if (!toggle || !dropdown) return;

  toggle.addEventListener('click', (e) => {
    e.stopPropagation();
    dropdown.classList.toggle('open');
  });

  document.addEventListener('click', (e) => {
    if (!dropdown.contains(e.target)) {
      dropdown.classList.remove('open');
    }
  });
}

/**
 * 1. Subdomain & Club Slug Generator
 */
function initSubdomainChecker() {
  const input = document.getElementById('clubSlugInput');
  const feedback = document.getElementById('checkerFeedback');
  const modalSlug = document.getElementById('modalClubSlug');

  if (!input) return;

  function sanitize(val) {
    return val
      .toLowerCase()
      .trim()
      .replace(/[^a-z0-9-]/g, '-')
      .replace(/-+/g, '-')
      .replace(/^-|-$/g, '');
  }

  input.addEventListener('input', (e) => {
    let clean = sanitize(e.target.value);
    if (!clean) clean = 'your-club';
    const rootDomain = window.SAAS_ROOT_DOMAIN || 'theeasyride.eu';

    if (feedback && !document.getElementById('tacticalPackGrid')) {
      feedback.innerHTML = `
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
          <polyline points="20 6 9 17 4 12"></polyline>
        </svg>
        <span><strong>${rootDomain}/${clean}</strong> is available for instant launch!</span>
      `;
    }

    if (modalSlug) {
      modalSlug.value = clean;
    }
  });
}

/**
 * 2. Billing Toggle (Monthly / Annual)
 */
function initBillingToggle() {
  const toggle = document.getElementById('billingSwitch');
  const monthlyLabel = document.getElementById('monthlyLabel');
  const annualLabel = document.getElementById('annualLabel');
  if (!toggle) return;

  function updatePricing(isAnnual) {
    document.querySelectorAll('.price-card[data-plan]').forEach((card) => {
      const slug = card.dataset.plan;
      const monthly = parseFloat(card.dataset.monthly || '0');
      const annual = parseFloat(card.dataset.annual || String(monthly * 10));
      const priceEl = document.getElementById(`price-${slug}`);
      const periodEl = document.getElementById(`period-${slug}`);
      if (priceEl) {
        const shown = isAnnual ? Math.round(annual / 12) : monthly;
        priceEl.textContent = Number.isInteger(shown) ? String(shown) : shown.toFixed(2);
      }
      if (periodEl) {
        periodEl.textContent = isAnnual ? `/mo (€${Math.round(annual)}/yr)` : '/month';
      }
    });

    if (monthlyLabel && annualLabel) {
      if (isAnnual) {
        monthlyLabel.classList.remove('active');
        annualLabel.classList.add('active');
      } else {
        monthlyLabel.classList.add('active');
        annualLabel.classList.remove('active');
      }
    }
  }

  toggle.addEventListener('change', (e) => {
    updatePricing(e.target.checked);
  });
}

/**
 * 3. Interactive Rider Count Calculator (50 -> 3,000 Members)
 */
function initRiderCalculator() {
  const slider = document.getElementById('riderSlider');
  const valDisplay = document.getElementById('riderSliderVal');
  const recBadge = document.getElementById('recommendedPlanBadge');
  const cards = Array.from(document.querySelectorAll('.price-card[data-plan]'));

  if (!slider || !valDisplay || !cards.length) return;

  const scaleMin = parseInt(slider.dataset.scaleMin || '500', 10);
  const scaleStep = parseInt(slider.dataset.scaleStep || '250', 10);
  const scaleStepEur = parseFloat(slider.dataset.scaleStepEur || '10');
  const scaleBaseSlug = slider.dataset.scaleBaseSlug || 'club-500';

  function highlightPlan(val) {
    const sorted = cards.slice().sort((a, b) => parseInt(a.dataset.maxMembers || '0', 10) - parseInt(b.dataset.maxMembers || '0', 10));
    let chosen = sorted.find(c => parseInt(c.dataset.maxMembers || '0', 10) >= val) || sorted[sorted.length - 1];
    let effMax = parseInt(chosen.dataset.maxMembers || '50', 10);
    let effPrice = parseFloat(chosen.dataset.monthly || '15');

    if (val > scaleMin) {
      const baseCard = sorted.find(c => c.dataset.plan === scaleBaseSlug) || chosen;
      chosen = baseCard;
      const steps = Math.ceil(Math.max(0, val - scaleMin) / Math.max(1, scaleStep));
      effMax = scaleMin + (steps * scaleStep);
      effPrice = parseFloat(baseCard.dataset.monthly || '55') + (steps * scaleStepEur);
    }

    const targetId = chosen.dataset.plan;
    const planLabel = chosen.querySelector('.card-plan-name')?.textContent?.trim() || targetId;

    const isEl = document.documentElement.lang === 'el';
    valDisplay.textContent = `${val.toLocaleString()} ${isEl ? 'Μέλη' : 'Members'}`;
    if (recBadge) {
      recBadge.innerHTML = val > scaleMin
        ? (isEl
            ? `Κλιμάκωση (${effMax.toLocaleString()} ενεργά μέλη): <strong>${planLabel} Scale (€${effPrice}/μήνα)</strong>`
            : `Scale tier (${effMax.toLocaleString()} active members): <strong>${planLabel} Scale (€${effPrice}/mo)</strong>`)
        : (isEl
            ? `Προτεινόμενο για ${val.toLocaleString()} ενεργά μέλη: <strong>${planLabel} (€${effPrice}/μήνα)</strong>`
            : `Recommended for ${val.toLocaleString()} active members: <strong>${planLabel} (€${effPrice}/mo)</strong>`);
    }

    cards.forEach((card) => {
      const btn = card.querySelector('.open-checkout-btn');
      if (card.dataset.plan === targetId) {
        card.style.borderColor = 'var(--accent-amber)';
        card.style.boxShadow = '0 0 25px rgba(242, 177, 52, 0.4)';
        if (btn) btn.dataset.maxMembers = String(effMax);
      } else {
        card.style.borderColor = 'var(--border-subtle)';
        card.style.boxShadow = 'none';
        if (btn) btn.dataset.maxMembers = card.dataset.maxMembers || '0';
      }
    });
  }

  slider.addEventListener('input', (e) => {
    highlightPlan(parseInt(e.target.value, 10));
  });
}

/**
 * 3b. Pricing Mode Tabs (Bundles vs Custom Modular Stack)
 */
window.switchPricingMode = function(mode) {
  const btnBundles = document.getElementById('modeBundlesBtn');
  const btnCustom = document.getElementById('modeCustomBtn');
  const viewBundles = document.getElementById('bundlesPricingView');
  const viewCustom = document.getElementById('customStackPricingView');

  if (!btnBundles || !btnCustom || !viewBundles || !viewCustom) return;

  if (mode === 'bundles') {
    btnBundles.classList.add('active');
    btnCustom.classList.remove('active');
    viewBundles.style.display = 'block';
    viewCustom.style.display = 'none';
  } else {
    btnCustom.classList.add('active');
    btnBundles.classList.remove('active');
    viewBundles.style.display = 'none';
    viewCustom.style.display = 'block';
  }
};

function initPricingModeTabs() {
  const btnBundles = document.getElementById('modeBundlesBtn');
  const btnCustom = document.getElementById('modeCustomBtn');

  if (btnBundles) {
    btnBundles.addEventListener('click', () => window.switchPricingMode('bundles'));
  }
  if (btnCustom) {
    btnCustom.addEventListener('click', () => window.switchPricingMode('custom'));
  }
}

/**
 * 3c. Modular "Build Your Club Stack" Logic
 */
let customStackState = {
  basePlan: 'club-150',
  maxMembers: 150,
  radarTier: 'gps-20',
  basePrice: 25,
  baseName: 'Club 150',
  modules: new Set(['live_radar'])
};

const __appIsEl = () => document.documentElement.lang === 'el';
const MODULE_NAMES = {
  radar: __appIsEl() ? 'Live Ραντάρ (+€15)' : 'Live Ride Radar (+€15)',
  academy: __appIsEl() ? 'Ακαδημία Αναβατών (+€10)' : 'Rider Academy (+€10)',
  treasury: __appIsEl() ? 'Ταμείο & IRIS (+€10)' : 'Treasury & IRIS (+€10)',
  inventory: __appIsEl() ? 'Αποθήκη Λέσχης (+€8)' : 'Club Inventory (+€8)',
  domain: __appIsEl() ? 'Προσωπικό Domain (+€15)' : 'Custom Domain (+€15)'
};

function initModularStackBuilder() {
  const baseSelect = document.getElementById('customBasePlanSelect');
  const moduleCards = document.querySelectorAll('.module-card');
  const sumBaseName = document.getElementById('sumBaseName');
  const sumBasePrice = document.getElementById('sumBasePrice');
  const sumAddonsCount = document.getElementById('sumAddonsCount');
  const sumPillList = document.getElementById('sumPillList');
  const totalPriceEl = document.getElementById('customTotalPrice');
  const launchBtn = document.getElementById('btnLaunchCustomStack');

  if (!baseSelect || !moduleCards.length) return;

  function recalculateTotal() {
    let total = customStackState.basePrice;
    const selectedPills = ['<span class="module-pill" style="color:#10b981;">✓ Core Roster &amp; GPX</span>'];

    moduleCards.forEach((card) => {
      const mod = card.dataset.mod;
      const price = parseInt(card.dataset.price, 10);
      const isSelected = customStackState.modules.has(mod);

      const checkEl = card.querySelector('.module-checkbox-custom');
      if (isSelected) {
        card.classList.add('selected');
        if (checkEl) checkEl.textContent = '✓';
        total += price;

        let color = '#fff';
        if (mod === 'radar') color = 'var(--accent-amber)';
        else if (mod === 'academy') color = '#38bdf8';
        else if (mod === 'treasury') color = '#c084fc';
        else if (mod === 'inventory') color = '#f59e0b';

        selectedPills.push(`<span class="module-pill" style="color:${color};">✓ ${MODULE_NAMES[mod]}</span>`);
      } else {
        card.classList.remove('selected');
        if (checkEl) checkEl.textContent = '';
      }
    });

    const isEl = __appIsEl();
    if (sumBaseName) sumBaseName.textContent = customStackState.baseName;
    if (sumBasePrice) sumBasePrice.textContent = `€${customStackState.basePrice} / ${isEl ? 'μήνα' : 'month'}`;
    if (sumAddonsCount) sumAddonsCount.textContent = `${customStackState.modules.size} ${isEl ? 'Ενεργά' : 'Active'}`;
    if (sumPillList) sumPillList.innerHTML = selectedPills.join(' ');
    if (totalPriceEl) totalPriceEl.innerHTML = `€${total}<span style="font-size:0.9rem; color:var(--text-muted); font-family:sans-serif;">/${isEl ? 'μήνα' : 'mo'}</span>`;
  }

  // Base plan dropdown change
  baseSelect.addEventListener('change', (e) => {
    const opt = e.target.selectedOptions[0];
    customStackState.basePlan = opt.value;
    customStackState.basePrice = parseInt(opt.dataset.price, 10);
    customStackState.baseName = opt.textContent.split('—')[0].trim();
    recalculateTotal();
  });

  // Module cards toggle click
  moduleCards.forEach((card) => {
    card.addEventListener('click', () => {
      const mod = card.dataset.mod;
      if (customStackState.modules.has(mod)) {
        customStackState.modules.delete(mod);
      } else {
        customStackState.modules.add(mod);
      }
      recalculateTotal();
    });
  });

  // Launch button
  if (launchBtn) {
    launchBtn.addEventListener('click', () => {
      const modal = document.getElementById('checkoutModal');
      const planSelect = document.getElementById('modalPlanSelect');
      const formWrap = document.getElementById('modalFormWrap');
      const provView = document.getElementById('provisioningView');

      if (planSelect) planSelect.value = customStackState.basePlan;
      if (formWrap) formWrap.style.display = 'block';
      if (provView) provView.classList.remove('active');
      if (modal) modal.classList.add('active');
    });
  }

  recalculateTotal();
}

const SHOWCASE_TABS_DATA = {
  ridemode: {
    tag: 'Mobile Ride Mode (Handlebar Cockpit)',
    title: 'Screen Wake-Lock & 1-Tap Thumb Action Grid',
    desc: 'Engineered specifically for smartphone mounts on motorcycle handlebars. Keeps the display awake throughout the ride with high-contrast tactical visibility and oversized buttons accessible even with thick leather riding gloves.',
    bullets: [
      'Screen Wake-Lock API keeps map & HUD active without locking',
      'High-contrast outdoor interface readable under direct midday sun',
      '1-Tap status buttons: "En Route", "Pit Stop", "Fell Behind", "Breakdown SOS"',
      'Direct integration with 24/7 motorcycle mechanics and towing partners'
    ],
    render: () => `
      <div class="app-screen-container">
        <div class="app-screen-topbar">
          <div style="display:flex; align-items:center; gap:8px;">
            <span class="radar-live-dot" style="background:#ef4444;"></span>
            <strong style="color:#ef4444; font-size:0.75rem;">LIVE RIDE MODE</strong>
            <span style="color:var(--text-dim);">•</span>
            <span style="color:#10b981; font-weight:700; font-size:0.75rem;">⚡ WAKE-LOCK: ON</span>
          </div>
          <div style="font-family:monospace; color:var(--text-dim); font-size:0.75rem;">
            BATTERY: 89% • GPS: 38.049°N, 23.821°E
          </div>
        </div>
        <div class="app-screen-body">
          <div class="ride-mode-cockpit">
            <div class="cockpit-hud">
              <div>
                <div class="cockpit-hud-val">92</div>
                <div class="cockpit-hud-lbl">KM/H (Speed)</div>
              </div>
              <div>
                <div class="cockpit-hud-val" style="color:var(--text-main);">NW 315°</div>
                <div class="cockpit-hud-lbl">Heading</div>
              </div>
              <div>
                <div class="cockpit-hud-val" style="color:#34d399;">+840m</div>
                <div class="cockpit-hud-lbl">Altitude</div>
              </div>
            </div>

            <div style="background:#0e131d; border:1px solid rgba(255,255,255,0.06); border-radius:10px; padding:10px 14px; display:flex; justify-content:space-between; align-items:center; font-size:0.82rem;">
              <span>🏍️ <strong>Pack Staggered Formation:</strong> 18 Bikes</span>
              <span style="color:var(--accent-amber); font-weight:700;">Next Stop: Delphi Pass (42 km)</span>
            </div>

            <div class="cockpit-action-grid">
              <button type="button" class="cockpit-btn active-status">
                <span>🟢</span> ${document.documentElement.lang === 'el' ? 'ΣΤΟ ΔΡΟΜΟ' : 'EN ROUTE (OK)'}
              </button>
              <button type="button" class="cockpit-btn">
                <span>☕</span> ${document.documentElement.lang === 'el' ? 'ΣΤΑΣΗ' : 'PIT STOP'}
              </button>
              <button type="button" class="cockpit-btn" style="border-color:rgba(245,158,11,0.4);">
                <span>⚠️</span> ${document.documentElement.lang === 'el' ? 'ΕΜΕΙΝΑ ΠΙΣΩ' : 'FELL BEHIND'}
              </button>
              <button type="button" class="cockpit-btn" style="border-color:rgba(239,68,68,0.4); color:#f87171;">
                <span>🔧</span> ${document.documentElement.lang === 'el' ? 'ΒΛΑΒΗ / SOS' : 'BREAKDOWN / SOS'}
              </button>
            </div>

            <div class="cockpit-sos-bar">
              <div style="font-size:0.82rem;">
                <strong style="color:#fff;">🚨 Emergency Roadside Partner:</strong>
                <div style="color:rgba(255,255,255,0.85); font-size:0.75rem;">MotoTech Recovery (Delphi km 42) — ~15m response</div>
              </div>
              <button type="button" style="background:#ef4444; color:#fff; border:none; border-radius:6px; padding:6px 12px; font-weight:800; font-size:0.8rem; cursor:pointer;">
                📞 1-Tap Call
              </button>
            </div>
          </div>
        </div>
      </div>
    `
  },

  tour: {
    tag: 'Multi-Day Tours & Daily Stage Dispatch',
    title: 'Daily Stage Breakdown, Elevations & Muster Points',
    desc: 'Organize complex multi-day motorcycle expeditions with surgical precision. Divide rallies into individual daily stages with dedicated GPX routes, distance profiles, muster points, fuel stops, and hotel reservations.',
    bullets: [
      'Multi-day tabs with independent GPX elevation & curve telemetry',
      'Muster points with exact departure times and GPS coordinates',
      'Fuel stop planning calculated for the smallest tank in the pack',
      '1-Click GPX export directly to Garmin, TomTom, OsmAnd, or phone'
    ],
    render: () => `
      <div class="app-screen-container">
        <div class="app-screen-topbar">
          <div style="display:flex; align-items:center; gap:8px;">
            <strong style="color:var(--accent-amber); font-size:0.8rem;">🗺️ EXPEDITION DISPATCH</strong>
            <span style="color:var(--text-dim);">•</span>
            <span style="color:var(--text-muted); font-size:0.75rem;">Pindus Alpine Rally 2026</span>
          </div>
          <span style="background:rgba(16,185,129,0.15); color:#34d399; padding:2px 8px; border-radius:4px; font-size:0.72rem; font-weight:700;">
            ACTIVE MISSION
          </span>
        </div>
        <div class="app-screen-body">
          <div class="tour-stage-tabs">
            <span class="stage-tab-pill active">${document.documentElement.lang === 'el' ? 'Ημέρα 1: Αθήνα → Δελφοί (184 km)' : 'Day 1: Athens → Delphi (184 km)'}</span>
            <span class="stage-tab-pill">${document.documentElement.lang === 'el' ? 'Ημέρα 2: Δελφοί → Μετέωρα (210 km)' : 'Day 2: Delphi → Meteora (210 km)'}</span>
            <span class="stage-tab-pill">${document.documentElement.lang === 'el' ? 'Ημέρα 3: Μετέωρα → Μέτσοβο (165 km)' : 'Day 3: Meteora → Metsovo (165 km)'}</span>
          </div>

          <div class="tour-stats-bar">
            <div class="tour-stat-item">
              <strong>184.2 km</strong>
              <span>Stage Distance</span>
            </div>
            <div class="tour-stat-item">
              <strong>2h 45m</strong>
              <span>Estimated Ride Time</span>
            </div>
            <div class="tour-stat-item">
              <strong style="color:#34d399;">+1,120m</strong>
              <span>Elevation Gain</span>
            </div>
            <div class="tour-stat-item">
              <strong style="color:var(--accent-amber);">24 Bikes</strong>
              <span>Registered Roster</span>
            </div>
          </div>

          <div style="background:#0d121c; border-radius:10px; border:1px solid rgba(255,255,255,0.06); padding:12px; margin-bottom:14px; font-size:0.82rem; line-height:1.7;">
            <div style="display:flex; justify-content:space-between; border-bottom:1px solid rgba(255,255,255,0.05); padding-bottom:6px; margin-bottom:6px;">
              <span>📍 <strong>Muster Point:</strong> Shell National Road km 28</span>
              <span style="color:var(--accent-amber); font-weight:700;">08:30 Departure</span>
            </div>
            <div style="display:flex; justify-content:space-between; border-bottom:1px solid rgba(255,255,255,0.05); padding-bottom:6px; margin-bottom:6px;">
              <span>☕ <strong>Pit &amp; Fuel Stop:</strong> Livadeia Spring Water Cafe</span>
              <span style="color:var(--text-muted);">11:15 (45 min break)</span>
            </div>
            <div style="display:flex; justify-content:space-between;">
              <span>🏨 <strong>Overnight Stay:</strong> Amalia Hotel Delphi</span>
              <span style="color:#10b981; font-weight:700;">24 Bikes Reserved</span>
            </div>
          </div>

          <div style="display:flex; gap:10px;">
            <button type="button" class="btn btn-primary" style="flex:1; padding:8px 12px; font-size:0.82rem;">
              📥 Download Stage GPX File
            </button>
            <button type="button" class="btn btn-outline" style="padding:8px 12px; font-size:0.82rem;">
              🔗 Public Replay Token: <code>PINDUS-26</code>
            </button>
          </div>
        </div>
      </div>
    `
  },

  partners: {
    tag: 'Road Partners Directory (Emergency & Repairs)',
    title: 'Curated Motorcycle Garages, Tire Shops & 24/7 Towing',
    desc: 'Never leave a club member stranded on an isolated mountain pass. EasyRide integrates vetted motorcycle mechanics, specialized tire services, and flatbed recovery trucks directly onto your route map with instant 1-tap phone dispatch.',
    bullets: [
      'Directory of motorcycle mechanics, tire specialists, and 24/7 towing',
      'Real-time tire size stock verification (120/70, 180/55, 90/90-21)',
      '1-Tap emergency phone dialing directly from Ride Mode',
      'Distance and GPS navigation routing straight to the workshop'
    ],
    render: () => `
      <div class="app-screen-container">
        <div class="app-screen-topbar">
          <div style="display:flex; align-items:center; gap:8px;">
            <strong style="color:var(--accent-orange); font-size:0.8rem;">🛠️ ROAD PARTNERS DIRECTORY</strong>
            <span style="color:var(--text-dim);">•</span>
            <span style="font-size:0.75rem; color:var(--text-muted);">Delphi &amp; Parnassus Route Sector</span>
          </div>
          <span style="color:#10b981; font-weight:700; font-size:0.75rem;">● 14 PARTNERS READY</span>
        </div>
        <div class="app-screen-body">
          <div class="partner-filter-pills">
            <span class="partner-pill active">All (14)</span>
            <span class="partner-pill">🛠️ Garages (6)</span>
            <span class="partner-pill">🛞 Tire Specialists (4)</span>
            <span class="partner-pill">🚚 24/7 Towing (4)</span>
          </div>

          <div class="partner-card-item">
            <div>
              <div style="font-weight:700; font-size:0.9rem; color:var(--text-main);">
                MotoTech Garage &amp; Tire Express
                <span style="color:var(--accent-amber); font-size:0.75rem; margin-left:6px;">⭐ 4.9 (84)</span>
              </div>
              <div style="font-size:0.75rem; color:var(--text-muted); margin-top:2px;">
                📍 Delphi Highway km 42 • Stock: 120/70-17, 180/55-17, 90/90-21
              </div>
            </div>
            <div style="display:flex; gap:6px;">
              <button type="button" style="background:rgba(16,185,129,0.15); border:1px solid #10b981; color:#34d399; padding:6px 10px; border-radius:6px; font-weight:700; font-size:0.75rem; cursor:pointer;">
                📞 22650 22341
              </button>
            </div>
          </div>

          <div class="partner-card-item" style="border-color:rgba(239,68,68,0.25);">
            <div>
              <div style="font-weight:700; font-size:0.9rem; color:var(--text-main);">
                Hellas Moto Rescue 24/7 Towing
                <span style="background:rgba(239,68,68,0.15); color:#f87171; padding:2px 6px; border-radius:4px; font-size:0.7rem; margin-left:6px;">EMERGENCY FLATBED</span>
              </div>
              <div style="font-size:0.75rem; color:var(--text-muted); margin-top:2px;">
                📍 Hydraulic crane flatbed for heavy adventure/touring bikes • Response: ~15m
              </div>
            </div>
            <div>
              <button type="button" style="background:#ef4444; border:none; color:#fff; padding:6px 10px; border-radius:6px; font-weight:700; font-size:0.75rem; cursor:pointer;">
                🚨 1-Tap SOS
              </button>
            </div>
          </div>

          <div class="partner-card-item">
            <div>
              <div style="font-weight:700; font-size:0.9rem; color:var(--text-main);">
                Alpine High-Octane Shell &amp; Pack Lounge
              </div>
              <div style="font-size:0.75rem; color:var(--text-muted); margin-top:2px;">
                📍 100 RON V-Power fuel, tire pressure station, covered parking for 45 bikes
              </div>
            </div>
            <div>
              <span style="color:#10b981; font-weight:700; font-size:0.75rem;">OPEN NOW</span>
            </div>
          </div>

        </div>
      </div>
    `
  },

  radar: {
    tag: 'Live Ride Radar & Sweeper Telemetry',
    title: 'Formation Radar & Rear Guard Sweeper Telemetry',
    desc: 'Never lose a rider in twisties or traffic. EasyRide provides live GPS beaconing, automatic sweeper distance monitoring, road hazard warnings, and quick voice memo broadcasts directly through helmet communicators.',
    bullets: [
      'Sweeper & Road Captain live map position overlay with distance gap',
      'Automatic audible alarm if sweeper falls behind safe threshold',
      'Offline trail breadcrumbs when cellular signal drops in mountains',
      'Live voice memo broadcasts & road hazard alerts (gravel, oil, debris)'
    ],
    render: () => `
      <div class="app-screen-container">
        <div class="app-screen-topbar">
          <div style="display:flex; align-items:center; gap:8px;">
            <span class="radar-live-dot"></span>
            <strong style="color:var(--danger); font-size:0.8rem;">TACTICAL OPS RADAR</strong>
            <span style="color:var(--text-dim);">•</span>
            <span style="font-size:0.75rem; color:var(--text-muted);">Radio: Ch 4 Sub 12</span>
          </div>
          <span style="font-family:monospace; font-size:0.75rem; color:var(--accent-amber);">18 RIDERS CONNECTED</span>
        </div>
        <div class="app-screen-body" style="padding:14px 20px;">
          <div class="ui-mockup-radar" style="padding:16px; border-radius:10px; height:240px; margin-bottom:12px;">
            <div class="radar-header">
              <span class="radar-live-indicator"><span class="radar-live-dot"></span> FORMATION: STAGGERED</span>
              <span style="font-size:0.75rem; color:var(--text-muted); font-family:monospace;">GPS: 38.0492° N, 23.8211° E</span>
            </div>
            <div class="radar-map-sim" id="radarMapSim" style="margin:12px 0;">
              <div class="rider-marker" style="top:20%; left:70%;">
                <div class="marker-dot" style="background:#f59e0b; color:#f59e0b;"></div>
                <span class="marker-label" style="color:#f59e0b;">👑 Road Captain (Theo) - km 48.2 (104 km/h)</span>
              </div>
              <div class="rider-marker" style="top:45%; left:48%;">
                <div class="marker-dot" style="background:#10b981; color:#10b981;"></div>
                <span class="marker-label" style="color:#10b981;">🏍️ Mid-Pack (8 bikes) - km 47.7</span>
              </div>
              <div class="rider-marker" style="top:75%; left:22%;">
                <div class="marker-dot" style="background:#ef4444; color:#ef4444;"></div>
                <span class="marker-label" style="color:#ef4444;">🛡️ Sweeper (George) - km 47.1 (Gap: 1.1 km - OK)</span>
              </div>
            </div>
            <div style="display:flex; justify-content:space-between; font-size:0.75rem; color:var(--text-dim); border-top:1px solid rgba(255,255,255,0.08); padding-top:8px;">
              <span>Pack Speed: 98 km/h</span>
              <span>Formation Spread: 1.1 km</span>
              <span style="color:#10b981; font-weight:700;">● SWEEPER GUARD IN SYNC</span>
            </div>
          </div>

          <div style="background:#0e131d; border:1px solid rgba(245,158,11,0.25); border-radius:8px; padding:8px 12px; display:flex; align-items:center; gap:10px; font-size:0.8rem;">
            <span>📢</span>
            <div style="color:var(--text-muted); flex:1;">
              <strong>Road Captain Voice Memo:</strong> "Debris on right apex at km 52, shift formation to staggered left."
            </div>
            <span style="color:var(--text-dim); font-size:0.7rem; font-family:monospace;">12s ago</span>
          </div>
        </div>
      </div>
    `
  },

  academy: {
    tag: 'Rider Academy & Exam Question Pool',
    title: 'Safety Question Pool, Hand Signals & Certifications',
    desc: 'Standardize safety protocols across your entire membership. Train prospects and members with structured safety exams, interactive question pools, convoy formation rules, and Road Captain certification tracking.',
    bullets: [
      'Interactive motorcycle safety question pool & timed exams',
      'Convoy formation hand signals visual reference guide',
      'Road Captain safety inspection checklists and ride protocols',
      'Prospect progression tracking and official digital certificates'
    ],
    render: () => `
      <div class="app-screen-container">
        <div class="app-screen-topbar">
          <div style="display:flex; align-items:center; gap:8px;">
            <strong style="color:var(--accent-amber); font-size:0.8rem;">🎓 RIDER ACADEMY &amp; EXAM POOL</strong>
            <span style="color:var(--text-dim);">•</span>
            <span style="font-size:0.75rem; color:var(--text-muted);">Formation &amp; Safety Exam</span>
          </div>
          <span style="background:rgba(16,185,129,0.15); color:#34d399; padding:2px 8px; border-radius:4px; font-size:0.72rem; font-weight:700;">
            19/20 PASSED (95%)
          </span>
        </div>
        <div class="app-screen-body">
          <div class="academy-question-card">
            <div style="font-size:0.75rem; color:var(--accent-orange); font-weight:700; text-transform:uppercase; margin-bottom:6px;">
              Question 14 of 20 • Staggered Convoy Rules
            </div>
            <div style="font-size:0.95rem; font-weight:700; color:var(--text-main); margin-bottom:12px; line-height:1.5;">
              ${document.documentElement.lang === 'el'
                ? 'Σε ομαδικό σχηματισμό Staggered (ζιγκ-ζαγκ), ποια είναι η ελάχιστη χρονική απόσταση ασφαλείας από τον προπορευόμενο αναβάτη της ίδιας λωρίδας;'
                : 'In a staggered convoy formation, what is the minimum safe time gap to the rider directly ahead in your lane track?'}
            </div>

            <div class="quiz-opt">
              <span>⚪</span> ${document.documentElement.lang === 'el' ? 'A) 1 Δευτερόλεπτο ανεξαρτήτως ταχύτητας' : 'A) 1 Second regardless of speed'}
            </div>
            <div class="quiz-opt correct">
              <span>✅</span> ${document.documentElement.lang === 'el' ? 'B) 2 Δευτερόλεπτα (Σωστή απάντηση - Επαρκής χώρος φρεναρίσματος)' : 'B) 2 Seconds (Correct — Safe braking & reaction margin)'}
            </div>
            <div class="quiz-opt">
              <span>⚪</span> ${document.documentElement.lang === 'el' ? 'C) 5 Μέτρα απόσταση σταθερά' : 'C) 5 Meters fixed distance'}
            </div>
          </div>

          <div style="margin-top:14px; background:#0d121c; border-radius:8px; border:1px solid rgba(255,255,255,0.06); padding:10px 14px; display:flex; justify-content:space-between; align-items:center;">
            <div style="font-size:0.8rem;">
              <strong>Hand Signal Visual:</strong> ✋ ${document.documentElement.lang === 'el' ? 'Ανοιχτή παλάμη ψηλά = <em>ΣΤΑΣΗ ΠΟΜΠΗΣ</em>' : 'Open palm raised high = <em>CONVOY HALT / STOP</em>'}
            </div>
            <span style="color:var(--accent-amber); font-weight:700; font-size:0.75rem;">Road Captain Certified</span>
          </div>
        </div>
      </div>
    `
  },

  member: {
    tag: 'Member Garage & Digital Brotherhood Pass',
    title: 'Motorcycle Garage Specs & Scannable QR Brotherhood Card',
    desc: 'Consolidate member and motorcycle details in one secure place. Keep road names, chapter ranks, bike specifications (VIN, plate, model), and crucial emergency medical info (blood type, ICE contacts) instantly available via digital QR pass.',
    bullets: [
      'Motorcycle make, displacement, VIN, plate, and maintenance logs',
      'Emergency Medical ICE contacts & blood type for rapid first aid',
      'Digital member pass with scannable QR verification at rallies',
      'Club hierarchy permissions (President, VP, Road Captain, Prospect)'
    ],
    render: () => `
      <div class="app-screen-container">
        <div class="app-screen-topbar">
          <div style="display:flex; align-items:center; gap:8px;">
            <strong style="color:var(--text-main); font-size:0.8rem;">🆔 DIGITAL BROTHERHOOD PASS</strong>
            <span style="color:var(--text-dim);">•</span>
            <span style="font-size:0.75rem; color:#10b981; font-weight:700;">🟢 VERIFIED MEMBER</span>
          </div>
          <span style="font-family:monospace; font-size:0.75rem; color:var(--accent-amber);">CARD #001-2026</span>
        </div>
        <div class="app-screen-body">
          <div class="brotherhood-card">
            <div class="brotherhood-header">
              <div>
                <div style="font-family:'Outfit',sans-serif; font-size:1.15rem; font-weight:800; color:var(--text-main);">
                  OLYMPIA MOUNTAIN RIDERS MC
                </div>
                <div style="font-size:0.75rem; color:var(--accent-amber); text-transform:uppercase; font-weight:700; letter-spacing:0.5px;">
                  Central Greece Chapter • Est. 2018
                </div>
              </div>
              <div style="font-size:1.8rem;">⚡</div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-bottom:16px;">
              <div>
                <div style="font-size:0.7rem; color:var(--text-dim); text-transform:uppercase;">Member / Road Name</div>
                <div style="font-weight:700; font-size:0.95rem; color:#fff;">Theo Sfakianakis</div>
                <div style="font-size:0.75rem; color:var(--accent-orange); font-weight:600;">👑 Road Captain #001</div>
              </div>
              <div>
                <div style="font-size:0.7rem; color:var(--text-dim); text-transform:uppercase;">Registered Motorcycle</div>
                <div style="font-weight:700; font-size:0.95rem; color:#fff;">BMW R 1250 GS Adv</div>
                <div style="font-size:0.75rem; color:var(--text-muted);">Plate: IEK-4921 (2023)</div>
              </div>
            </div>

            <div style="background:#090c12; border:1px solid rgba(255,255,255,0.08); border-radius:8px; padding:10px 14px; display:flex; justify-content:space-between; align-items:center;">
              <div>
                <div style="font-size:0.7rem; color:var(--text-dim); text-transform:uppercase;">Emergency Medical / ICE</div>
                <div style="font-size:0.85rem; font-weight:700; color:#fff;">
                  Blood: <span style="color:#ef4444;">O+ Positive</span> • ICE: Maria S. (+30 697 123 4567)
                </div>
              </div>
              <div style="background:#fff; color:#000; padding:6px; border-radius:4px; font-weight:900; font-size:0.7rem; text-align:center;">
                [ QR PASS ]
              </div>
            </div>
          </div>
        </div>
      </div>
    `
  },

  treasury: {
    tag: 'Treasury & Greek IRIS QR / Stripe Dues',
    title: 'Automated Dues Collection, IRIS QR & Digital Receipts',
    desc: 'Eliminate awkward cash chasing at club meetings. Collect membership dues seamlessly via Greek IRIS mobile banking QR codes and Stripe card renewals, with automated PDF receipts and transparent financial ledger reporting.',
    bullets: [
      'Instant Greek IRIS SEPA QR code generation for mobile banking apps',
      'Automated recurring Stripe credit/debit card dues processing',
      'Digital PDF payment receipt generation with official club emblem',
      'Transparent club treasury balance sheet and dues audit trail'
    ],
    render: () => `
      <div class="app-screen-container">
        <div class="app-screen-topbar">
          <div style="display:flex; align-items:center; gap:8px;">
            <strong style="color:var(--accent-amber); font-size:0.8rem;">💳 CLUB TREASURY LEDGER</strong>
            <span style="color:var(--text-dim);">•</span>
            <span style="font-size:0.75rem; color:var(--text-muted);">Monthly Membership Dues</span>
          </div>
          <span style="color:#10b981; font-weight:700; font-size:0.75rem;">VAULT: €4,850.00</span>
        </div>
        <div class="app-screen-body">
          <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-bottom:14px;">
            <div style="background:#0d121c; border:1px solid rgba(255,255,255,0.08); border-radius:10px; padding:14px; text-align:center;">
              <div style="font-size:0.75rem; color:var(--text-dim); text-transform:uppercase; font-weight:700;">🇬🇷 Greek IRIS Mobile QR</div>
              <div style="background:#fff; color:#0b0d10; border-radius:8px; padding:10px; margin:10px auto; width:100px; height:100px; display:flex; flex-direction:column; align-items:center; justify-content:center; font-family:monospace; font-size:0.65rem; font-weight:800; border:2px dashed #000;">
                [ IRIS SEPA ]
                <span style="font-size:0.5rem; margin-top:4px;">SCAN VIA APP</span>
              </div>
              <div style="font-size:0.8rem; font-weight:700; color:var(--text-main);">Amount: €39.00</div>
              <div style="font-size:0.7rem; color:var(--text-dim);">Ref: RF88 9200 OLYMPIA-001</div>
            </div>

            <div style="background:#0d121c; border:1px solid rgba(255,255,255,0.08); border-radius:10px; padding:14px; display:flex; flex-direction:column; justify-content:space-between;">
              <div>
                <div style="font-size:0.75rem; color:var(--text-dim); text-transform:uppercase; font-weight:700;">Digital Receipt #INV-089</div>
                <div style="font-size:0.85rem; color:#fff; font-weight:700; margin-top:4px;">Cruiser Pack Monthly Dues</div>
                <div style="font-size:0.75rem; color:#10b981; font-weight:700; margin-top:2px;">● PAID IN FULL (IRIS TRANSFER)</div>
              </div>
              <div style="border-top:1px solid rgba(255,255,255,0.05); padding-top:10px; font-size:0.78rem; color:var(--text-muted);">
                <div>Billed to: <strong>Theo Sfakianakis</strong></div>
                <div>Date: <strong>Oct 2, 2026</strong> • Method: <strong>IRIS SEPA</strong></div>
              </div>
              <button type="button" class="btn btn-outline" style="width:100%; padding:6px 10px; font-size:0.75rem; margin-top:8px;">
                🖨️ Download PDF Receipt
              </button>
            </div>
          </div>

          <div style="background:#090c12; border-radius:8px; padding:10px 14px; display:flex; justify-content:space-between; font-size:0.8rem;">
            <span>Dues Collection Status: <strong>47 / 50 Members Paid (94%)</strong></span>
            <span style="color:#10b981; font-weight:700;">All Clear</span>
          </div>
        </div>
      </div>
    `
  },

  inventory: {
    tag: 'Club Depot & Gear Asset Management',
    title: 'Equipment Loan Tracking, Vests, Radios & Trauma Kits',
    desc: 'Never misplace club-owned assets again. Log sign-outs for two-way communicators, high-vis road captain vests, motorcycle first aid trauma kits, shelf locations, and club event banners.',
    bullets: [
      'Digital sign-out custody logs with return date reminders',
      'Radio frequency logs & battery charging status for club packs',
      'First-aid trauma kit consumable expiry alerts',
      'Club patch, rocker & regalia inventory tracking'
    ],
    render: () => `
      <div class="app-screen-container">
        <div class="app-screen-topbar">
          <div style="display:flex; align-items:center; gap:8px;">
            <strong style="color:var(--accent-orange); font-size:0.8rem;">📦 CLUB DEPOT &amp; INVENTORY</strong>
            <span style="color:var(--text-dim);">•</span>
            <span style="font-size:0.75rem; color:var(--text-muted);">Warehouse Shelf A1 - B4</span>
          </div>
          <span style="color:var(--accent-amber); font-weight:700; font-size:0.75rem;">32 ASSETS TRACKED</span>
        </div>
        <div class="app-screen-body">
          <div style="background:#0d121c; border:1px solid rgba(255,255,255,0.06); border-radius:10px; overflow:hidden;">
            <div class="depot-table-row" style="background:#131926; font-size:0.75rem; color:var(--text-dim); text-transform:uppercase; font-weight:700;">
              <span>Asset Item / Gear</span>
              <span>Shelf</span>
              <span>Custody / Loan Status</span>
            </div>

            <div class="depot-table-row">
              <div>
                <strong>📻 Midland G9 Pro Radios (4-pack)</strong>
                <div style="font-size:0.72rem; color:var(--text-dim);">Ch 4 Sub 12 programmed • 100% Battery</div>
              </div>
              <span style="font-family:monospace; color:var(--accent-amber);">Shelf A2</span>
              <span style="background:rgba(245,158,11,0.15); color:#fbbf24; padding:2px 8px; border-radius:4px; font-size:0.75rem; font-weight:700;">
                Loaned to: George (Sweeper)
              </span>
            </div>

            <div class="depot-table-row">
              <div>
                <strong>🦺 High-Vis Road Captain Reflective Vests</strong>
                <div style="font-size:0.72rem; color:var(--text-dim);">Class 3 EN ISO 20471 certified</div>
              </div>
              <span style="font-family:monospace; color:var(--accent-amber);">Shelf B1</span>
              <span style="color:#10b981; font-weight:700; font-size:0.75rem;">
                12 In Stock (Ready)
              </span>
            </div>

            <div class="depot-table-row">
              <div>
                <strong>🩹 Tactical Trauma &amp; Tourniquet Kit</strong>
                <div style="font-size:0.72rem; color:var(--text-dim);">Hemostatic gauze, tourniquets, chest seals</div>
              </div>
              <span style="font-family:monospace; color:var(--accent-amber);">Shelf C3</span>
              <span style="color:#34d399; font-weight:700; font-size:0.75rem;">
                Exp: 04/2028 (Inspected)
              </span>
            </div>

            <div class="depot-table-row" style="border-bottom:none;">
              <div>
                <strong>🏁 Club Feather Flags &amp; Rally Banners</strong>
                <div style="font-size:0.72rem; color:var(--text-dim);">3.5m outdoor stands with ground anchors</div>
              </div>
              <span style="font-family:monospace; color:var(--accent-amber);">Depot Box 4</span>
              <span style="color:#10b981; font-weight:700; font-size:0.75rem;">
                Available for Meet
              </span>
            </div>
          </div>
        </div>
      </div>
    `
  }
};

function initShowcaseTabs() {
  const tabs = document.querySelectorAll('.tab-btn');
  const tagEl = document.getElementById('showcaseTag');
  const titleEl = document.getElementById('showcaseTitle');
  const descEl = document.getElementById('showcaseDesc');
  const bulletsEl = document.getElementById('showcaseBullets');
  const screenWrap = document.getElementById('showcaseScreenWrap');

  if (!tabs.length || !screenWrap) return;

  tabs.forEach((tab) => {
    tab.addEventListener('click', () => {
      tabs.forEach((t) => t.classList.remove('active'));
      tab.classList.add('active');

      const key = tab.dataset.tab;
      const data = SHOWCASE_TABS_DATA[key];
      if (!data) return;

      if (tagEl) tagEl.textContent = data.tag;
      if (titleEl) titleEl.textContent = data.title;
      if (descEl) descEl.textContent = data.desc;

      if (bulletsEl && data.bullets) {
        bulletsEl.innerHTML = data.bullets
          .map(
            (b) => `
          <li>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
              <polyline points="20 6 9 17 4 12"></polyline>
            </svg>
            <span>${b}</span>
          </li>
        `
          )
          .join('');
      }

      if (typeof data.render === 'function') {
        screenWrap.innerHTML = data.render();
      }
    });
  });
}

function initSimulatedRadar() {
  // Little animated movement for radar simulation
  setInterval(() => {
    const markers = document.querySelectorAll('.rider-marker');
    markers.forEach((m) => {
      const offsetX = (Math.random() - 0.5) * 8;
      const offsetY = (Math.random() - 0.5) * 8;
      m.style.transform = `translate(${offsetX}px, ${offsetY}px)`;
    });
  }, 1200);
}

/**
 * 5. SaaS Superadmin Panel Live Demo (Grace Period Setting)
 */
function initAdminPreview() {
  const graceInput = document.getElementById('adminGraceInput');
  const graceDaysBadge = document.getElementById('graceDaysIndicator');
  const demoTableStatus = document.getElementById('demoTenantGraceStatus');
  const navItems = document.querySelectorAll('.admin-nav-item');

  if (graceInput && graceDaysBadge) {
    graceInput.addEventListener('input', (e) => {
      const days = parseInt(e.target.value, 10) || 0;
      const isEl = __appIsEl();
      graceDaysBadge.textContent = `${days} ${isEl ? 'Ημέρες' : 'Days'}`;
      if (demoTableStatus) {
        demoTableStatus.innerHTML = `<span class="status-badge status-grace">${isEl ? `Περίοδος Χάριτος (${days}ημ.)` : `Grace Period (${days}d remaining)`}</span>`;
      }
    });
  }

  navItems.forEach((item) => {
    item.addEventListener('click', () => {
      navItems.forEach((i) => i.classList.remove('active'));
      item.classList.add('active');
    });
  });

  // Admin module toggle simulator
  const toggleBtns = document.querySelectorAll('.btn-toggle-modules');
  toggleBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      const club = btn.dataset.club;
      let tagsContainer = null;
      if (club === 'athens') tagsContainer = document.getElementById('modulesAthens');
      if (club === 'vtwin') tagsContainer = document.getElementById('modulesVtwin');

      if (tagsContainer) {
        const radarTag = tagsContainer.querySelector('.t-tag:nth-child(2)');
        if (radarTag) {
          const isEl = __appIsEl();
          if (radarTag.classList.contains('active')) {
            radarTag.classList.remove('active');
            radarTag.style.opacity = '0.35';
            btn.textContent = isEl ? 'Ενεργοποίηση Ραντάρ' : 'Enable Radar';
          } else {
            radarTag.classList.add('active');
            radarTag.style.opacity = '1';
            btn.textContent = isEl ? 'Επεξεργασία Υποσυστημάτων' : 'Edit Modules';
          }
        }
      }
    });
  });
}

/**
 * 6. Interactive Instant Provisioning & Checkout Modal
 */
function initCheckoutModal() {
  const modal = document.getElementById('checkoutModal');
  const closeBtn = document.getElementById('modalCloseBtn');
  const openButtons = document.querySelectorAll('.open-checkout-btn');
  const planSelect = document.getElementById('modalPlanSelect');
  const gpsSelect = document.getElementById('modalGpsTierSelect');
  const maxMembersInput = document.getElementById('modalMaxMembers');
  const scaleBadge = document.getElementById('modalScaleBadge');
  const form = document.getElementById('provisioningForm');
  const formWrap = document.getElementById('modalFormWrap');
  const provView = document.getElementById('provisioningView');
  const provSlugDisplay = document.getElementById('provSlugDisplay');

  if (!modal) return;

  const paymentOptions = document.getElementById('modalPaymentOptions');
  const gatewayCol = document.getElementById('modalGatewayCol');
  const gatewaySelect = document.getElementById('modalGatewaySelect');
  const cycleSelect = document.getElementById('modalCycleSelect');
  const couponInput = document.getElementById('modalCouponInput');
  const btnApplyCoupon = document.getElementById('btnApplyCoupon');
  const btnClearCoupon = document.getElementById('btnClearCoupon');
  const couponFeedback = document.getElementById('modalCouponFeedback');
  const priceSummary = document.getElementById('modalPriceSummary');
  const summarySubtotal = document.getElementById('modalSummarySubtotal');
  const summaryDiscountRow = document.getElementById('modalSummaryDiscountRow');
  const summaryDiscountLabel = document.getElementById('modalSummaryDiscountLabel');
  const summaryDiscount = document.getElementById('modalSummaryDiscount');
  const summaryTotal = document.getElementById('modalSummaryTotal');
  const submitBtn = document.getElementById('btnSubmitProvision');

  let appliedCouponCode = '';

  const getApiBase = () => (typeof window.SAAS_BASE_PATH === 'string')
    ? window.SAAS_BASE_PATH
    : (window.location.pathname.includes('/easyride-saas') ? '/easyride-saas' : '');

  function updateScaleBadge(maxMembersVal, optMaxMembers) {
    if (!scaleBadge) return;
    const isEl = __appIsEl();
    const m = parseInt(maxMembersVal || '0', 10);
    const o = parseInt(optMaxMembers || '0', 10);
    if (m > o && m > 0) {
      scaleBadge.style.display = 'block';
      scaleBadge.textContent = isEl
        ? `🎚️ Επιλεγμένη Κλιμάκωση: Έως ${m.toLocaleString()} ενεργά μέλη`
        : `🎚️ Scale Capacity Selected: Up to ${m.toLocaleString()} active members`;
    } else {
      scaleBadge.style.display = 'none';
      scaleBadge.textContent = '';
    }
  }

  async function refreshCheckoutQuote(showFeedbackOnError = false) {
    const isEl = __appIsEl();
    const plan = planSelect ? planSelect.value : 'club-150';
    const maxMembers = maxMembersInput ? parseInt(maxMembersInput.value || '0', 10) : 0;
    const radarTier = gpsSelect ? gpsSelect.value : '';
    const cycle = cycleSelect ? cycleSelect.value : 'monthly';
    const modsArr = Array.from(customStackState.modules).filter(m => m !== 'radar' && m !== 'live_radar');
    if (radarTier) modsArr.push('live_radar');

    try {
      const res = await fetch(`${getApiBase()}/saas/checkout_session.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'validate_coupon',
          plan,
          max_members: maxMembers,
          radar_tier: radarTier,
          cycle,
          modules: modsArr,
          coupon_code: appliedCouponCode,
          lang: isEl ? 'el' : 'en'
        })
      });
      const q = await res.json();

      if (appliedCouponCode && q.status === 'error') {
        appliedCouponCode = '';
        if (btnClearCoupon) btnClearCoupon.style.display = 'none';
        if (couponFeedback && showFeedbackOnError) {
          couponFeedback.style.display = 'block';
          couponFeedback.style.color = '#f87171';
          couponFeedback.textContent = '✗ ' + (q.message || (isEl ? 'Μη έγκυρο κουπόνι.' : 'Invalid coupon.'));
        }
      } else if (appliedCouponCode && q.coupon_valid) {
        if (btnClearCoupon) btnClearCoupon.style.display = 'inline-flex';
        if (couponFeedback) {
          couponFeedback.style.display = 'block';
          couponFeedback.style.color = '#10b981';
          couponFeedback.textContent = `✓ ${q.coupon_code}: ${q.coupon_label}` + (q.coupon_description ? ` — ${q.coupon_description}` : '');
        }
      } else if (!appliedCouponCode && couponFeedback && !showFeedbackOnError) {
        couponFeedback.style.display = 'none';
      }

      if (priceSummary && q.subtotal_eur !== undefined) {
        priceSummary.style.display = 'block';
        if (summarySubtotal) summarySubtotal.textContent = `€${q.subtotal_eur}`;
        if (summaryDiscountRow) {
          if ((q.discount_cents || 0) > 0) {
            summaryDiscountRow.style.display = 'flex';
            if (summaryDiscountLabel) summaryDiscountLabel.textContent = q.coupon_label || (isEl ? 'Έκπτωση Κουπονιού' : 'Coupon Discount');
            if (summaryDiscount) summaryDiscount.textContent = `-€${q.discount_eur}`;
          } else {
            summaryDiscountRow.style.display = 'none';
          }
        }
        if (summaryTotal) summaryTotal.textContent = `€${q.final_eur}`;
      }

      const isZeroDue = (q.final_cents !== undefined && Number(q.final_cents) <= 0);
      const hasLiveGw = !gatewaySelect || gatewaySelect.dataset.hasGateways === '1';
      if (gatewayCol) gatewayCol.style.display = isZeroDue ? 'none' : 'block';
      if (paymentOptions) paymentOptions.style.gridTemplateColumns = isZeroDue ? '1fr' : '1fr 1fr';
      if (submitBtn) {
        submitBtn.disabled = (!isZeroDue && !hasLiveGw);
        submitBtn.textContent = isZeroDue
          ? (isEl ? 'Ενεργοποίηση Λέσχης Δωρεάν (€0)' : 'Activate Club Free (€0)')
          : (isEl ? 'Δημιουργία Λέσχης & Εκκίνηση' : 'Create Club & Start Instance');
      }
    } catch (ignore) {
      // Fallback to client-side UI check
    }
  }

  function updatePlanUI(plan) {
    const isEl = __appIsEl();
    const opt = planSelect ? Array.from(planSelect.options).find(o => o.value === plan) : null;
    const isFree = opt && parseFloat(opt.dataset.price || '1') === 0;
    const gpsPrice = gpsSelect ? parseFloat(gpsSelect.selectedOptions[0]?.dataset?.price || '0') : 0;
    if (isFree && gpsPrice === 0 && !appliedCouponCode) {
      if (gatewayCol) gatewayCol.style.display = 'none';
      if (submitBtn) submitBtn.textContent = isEl ? 'Δημιουργία Δωρεάν Λέσχης' : 'Create Instant Club';
    } else {
      if (gatewayCol) gatewayCol.style.display = 'block';
      if (submitBtn) submitBtn.textContent = isEl ? 'Δημιουργία Λέσχης & Εκκίνηση' : 'Create Club & Start Instance';
    }
    refreshCheckoutQuote(false);
  }

  if (planSelect) {
    planSelect.addEventListener('change', (e) => {
      const opt = planSelect.selectedOptions[0];
      const optMax = opt ? parseInt(opt.dataset.maxMembers || '0', 10) : 0;
      if (maxMembersInput) maxMembersInput.value = String(optMax);
      updateScaleBadge(optMax, optMax);
      updatePlanUI(e.target.value);
    });
  }
  if (gpsSelect) {
    gpsSelect.addEventListener('change', () => {
      updatePlanUI(planSelect ? planSelect.value : 'club-150');
    });
  }
  if (cycleSelect) {
    cycleSelect.addEventListener('change', () => {
      refreshCheckoutQuote(false);
    });
  }
  if (btnApplyCoupon && couponInput) {
    const applyFn = () => {
      const code = couponInput.value.trim().toUpperCase();
      if (!code) {
        appliedCouponCode = '';
        if (couponFeedback) couponFeedback.style.display = 'none';
        if (btnClearCoupon) btnClearCoupon.style.display = 'none';
        refreshCheckoutQuote(false);
        return;
      }
      appliedCouponCode = code;
      couponInput.value = code;
      refreshCheckoutQuote(true);
    };
    btnApplyCoupon.addEventListener('click', applyFn);
    couponInput.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        applyFn();
      }
    });
  }
  if (btnClearCoupon && couponInput) {
    btnClearCoupon.addEventListener('click', () => {
      appliedCouponCode = '';
      couponInput.value = '';
      if (couponFeedback) couponFeedback.style.display = 'none';
      btnClearCoupon.style.display = 'none';
      refreshCheckoutQuote(false);
    });
  }

  openButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      const plan = btn.dataset.plan || customStackState.basePlan || 'club-150';
      if (planSelect) planSelect.value = plan;
      const opt = planSelect ? planSelect.selectedOptions[0] : null;
      const optMax = opt ? parseInt(opt.dataset.maxMembers || '0', 10) : 0;
      const chosenMax = parseInt(btn.dataset.maxMembers || String(customStackState.maxMembers || optMax), 10) || optMax;
      if (maxMembersInput) maxMembersInput.value = String(chosenMax);
      updateScaleBadge(chosenMax, optMax);

      if (gpsSelect) {
        const chosenRadar = (btn.dataset.radarTier !== undefined)
          ? btn.dataset.radarTier
          : (customStackState.radarTier || '');
        gpsSelect.value = chosenRadar;
      }

      const prefillCode = (btn.dataset.coupon || window.SAAS_ACTIVE_COUPON || window.SAAS_REF_CODE || '').trim().toUpperCase();
      if (prefillCode && couponInput) {
        appliedCouponCode = prefillCode;
        couponInput.value = prefillCode;
        if (btnClearCoupon) btnClearCoupon.style.display = 'inline-flex';
      } else if (couponInput && !appliedCouponCode) {
        couponInput.value = '';
        if (couponFeedback) couponFeedback.style.display = 'none';
        if (btnClearCoupon) btnClearCoupon.style.display = 'none';
      }

      updatePlanUI(plan);

      const slugInput = document.getElementById('clubSlugInput');
      const modalSlug = document.getElementById('modalClubSlug');
      if (slugInput && modalSlug && slugInput.value) {
        modalSlug.value = slugInput.value;
      }

      formWrap.style.display = 'block';
      provView.classList.remove('active');
      modal.classList.add('active');
    });
  });

  if (closeBtn) {
    closeBtn.addEventListener('click', () => {
      modal.classList.remove('active');
    });
  }

  modal.addEventListener('click', (e) => {
    if (e.target === modal) modal.classList.remove('active');
  });

  if (form) {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const clubName = document.getElementById('modalClubName').value;
      let slug = document.getElementById('modalClubSlug').value || 'myclub';
      slug = slug.toLowerCase().replace(/[^a-z0-9-]/g, '-').replace(/-+/g, '-').replace(/^-|-$/g, '');
      const plan = planSelect ? planSelect.value : 'club-150';
      const maxMembers = maxMembersInput ? parseInt(maxMembersInput.value || '0', 10) : 0;
      const radarTier = gpsSelect ? gpsSelect.value : '';
      const adminEmail = document.getElementById('modalAdminEmail').value;
      const gateway = gatewaySelect ? gatewaySelect.value : 'stripe';
      const cycle = cycleSelect ? cycleSelect.value : 'monthly';
      const couponCode = appliedCouponCode || (couponInput ? couponInput.value.trim().toUpperCase() : '');

      // Switch to provisioning view
      formWrap.style.display = 'none';
      provView.classList.add('active');
      const rootDomain = window.SAAS_ROOT_DOMAIN || 'theeasyride.eu';
      if (provSlugDisplay) {
        provSlugDisplay.textContent = `https://${rootDomain}/${slug}`;
      }

      const s1 = document.getElementById('step-1');
      const s2 = document.getElementById('step-2');
      const s3 = document.getElementById('step-3');
      const s4 = document.getElementById('step-4');
      const successBox = document.getElementById('provSuccessBox');

      const apiBase = getApiBase();

      try {
        const modsArr = Array.from(customStackState.modules).filter(m => m !== 'radar' && m !== 'live_radar');
        if (radarTier) modsArr.push('live_radar');

        const payload = {
          name: clubName,
          slug: slug,
          email: adminEmail,
          plan: plan,
          max_members: maxMembers,
          radar_tier: radarTier,
          gateway: gateway,
          cycle: cycle,
          modules: modsArr,
          coupon_code: couponCode,
          lang: __appIsEl() ? 'el' : 'en'
        };

        const response = await fetch(`${apiBase}/saas/checkout_session.php`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload)
        });

        const data = await response.json();
        const isEl = __appIsEl();
        const cycleLabel = (cycle === 'annual') ? (isEl ? 'Ετήσιο' : 'annual') : (isEl ? 'Μηνιαίο' : 'monthly');

        if (data.status === 'error') {
          alert((isEl ? 'Σφάλμα Δημιουργίας: ' : 'Provisioning Error: ') + data.message);
          formWrap.style.display = 'block';
          provView.classList.remove('active');
          return;
        }

        const renderProvisionedCard = (headline, detailsObj) => {
          const tempPass = detailsObj.admin_temp_pass || '';
          const magicUrl = detailsObj.magic_login_url || `${apiBase}/${slug}`;
          const clubUrl  = detailsObj.club_href || `${apiBase}/${slug}`;
          const billUrl  = detailsObj.billing_href || `${apiBase}/${slug}/billing`;
          return `
            <div style="font-size:1.18rem; color:var(--success); font-weight:800; margin-bottom:10px;">${headline}</div>
            <div style="background:#090b0e; border:1px solid rgba(16,185,129,0.3); border-radius:10px; padding:14px; margin-bottom:16px; text-align:left; font-size:0.85rem; line-height:1.6;">
              <div>🛡️ <strong>${isEl ? 'Διεύθυνση:' : 'Instance:'}</strong> <code>${rootDomain}/${slug}</code></div>
              <div>👤 <strong>Road Captain:</strong> <code>${adminEmail}</code></div>
              ${tempPass ? `<div>🔑 <strong>${isEl ? 'Προσωρινός Κωδικός:' : 'Temp Password:'}</strong> <code>${tempPass}</code></div>` : ''}
            </div>
            <div style="display:flex; flex-direction:column; gap:10px;">
              <a href="${magicUrl}" target="_blank" class="btn btn-primary" style="width:100%; font-size:1rem; padding:12px;">
                🚀 ${isEl ? 'Άμεση Είσοδος στην Εφαρμογή Λέσχης' : 'Log In to Club App Now'} &rarr;
              </a>
              <a href="${clubUrl}" target="_blank" class="btn btn-secondary btn-sm" style="width:100%;">
                🌐 ${isEl ? 'Άνοιγμα URL Φακέλου' : 'Open Folder URL'} (${rootDomain}/${slug})
              </a>
              <a href="${billUrl}" target="_blank" class="btn btn-secondary btn-sm" style="width:100%; opacity:0.85;">
                ⚙️ ${isEl ? 'Ρυθμίσεις Λέσχης &amp; Χρέωση' : 'Club Settings &amp; Billing'}
              </a>
            </div>
          `;
        };

        // CASE A: Instant Free Tier (€0)
        if (data.type === 'free_instant') {
          if (s1) { s1.className = 'step-item done'; s1.innerHTML = `✓ ${isEl ? 'Η ιδιωτική βάση λέσχης αρχικοποιήθηκε' : 'Private Club Vault Initialized'}`; }
          if (s2) { s2.className = 'step-item done'; s2.innerHTML = `✓ ${isEl ? 'Ενεργοποίηση Ride Mode, Διαδρομών &amp; Road Captain' : 'Ride Mode, Routes &amp; Road Captain Activated'}`; }
          if (s3) { s3.className = 'step-item done'; s3.innerHTML = `✓ ${isEl ? 'Ενεργά Υποσυστήματα:' : 'Active Features:'} <strong>[${data.details.modules.join(', ')}]</strong>`; }
          if (s4) { s4.className = 'step-item done'; s4.innerHTML = `✓ ${isEl ? 'Διαχειριστής:' : 'Officer Admin:'} <code>${adminEmail}</code> (${isEl ? 'Κωδ:' : 'Pass:'} <code>${data.details.admin_temp_pass}</code>)`; }

          const spinner = document.querySelector('.spinner-wrap');
          if (spinner) spinner.style.display = 'none';
          const headlineTxt = data.coupon_code
            ? (isEl ? `🎉 Κουπόνι ${data.coupon_code} Ενεργοποιήθηκε!` : `🎉 Club Live via Coupon ${data.coupon_code}!`)
            : (isEl ? '🎉 Η Δωρεάν Λέσχη σας είναι Ενεργή!' : '🎉 Your Free Club Instance is Live!');
          if (successBox) {
            successBox.style.display = 'block';
            successBox.innerHTML = renderProvisionedCard(headlineTxt, data.details);
          }
          return;
        }

        // CASE B: Paid Plan (Apple Pay / Google Pay / PayPal / Stripe / Bank Deposit / IRIS)
        if (data.status === 'checkout_ready') {
          if (s1) { s1.className = 'step-item done'; s1.innerHTML = `✓ ${isEl ? 'Δημιουργία Συνεδρίας Συνδρομής:' : 'Subscription Session Created:'} <strong>€${data.amount_eur}</strong> (${cycleLabel})`; }
          if (s2) { s2.className = 'step-item done'; s2.innerHTML = `✓ ${isEl ? 'Επιλεγμένη Πύλη:' : 'Selected Gateway:'} <strong>${gateway.toUpperCase()}</strong>`; }
          if (s3) { s3.className = 'step-item current'; s3.innerHTML = `● ${isEl ? 'Αναμονή Επιβεβαίωσης Πληρωμής...' : 'Awaiting Payment Confirmation...'}`; }

          const spinner = document.querySelector('.spinner-wrap');
          if (spinner) spinner.style.display = 'none';

          if (successBox) {
            successBox.style.display = 'block';

            if (gateway === 'bank_deposit') {
              if (s3) { s3.className = 'step-item done'; s3.innerHTML = `✓ ${isEl ? 'Εκδόθηκε Κωδικός Τραπεζικής Κατάθεσης:' : 'Bank Deposit Reference Issued:'} <strong>${data.order_ref}</strong>`; }
              if (s4) { s4.className = 'step-item current'; s4.innerHTML = `● ${isEl ? 'Αναμονή Επιβεβαίωσης Εμβάσματος' : 'Awaiting Bank Transfer Clearance'}`; }

              successBox.innerHTML = `
                <div style="background:#090b0e; border:1px solid rgba(245,158,11,0.4); border-radius:14px; padding:18px; margin-bottom:14px; text-align:left; font-size:0.86rem; line-height:1.65;">
                  <div style="font-weight:800; color:var(--accent-amber); font-size:1rem; margin-bottom:10px;">🏦 ${isEl ? 'Τραπεζική Κατάθεση (Στοιχεία IBAN)' : 'Bank Deposit (IBAN / Wire Instructions)'}</div>
                  <div><strong>${isEl ? 'Δικαιούχος:' : 'Beneficiary:'}</strong> ${data.account_holder}</div>
                  <div><strong>${isEl ? 'Τράπεζα:' : 'Bank:'}</strong> ${data.bank_name}</div>
                  <div><strong>IBAN:</strong> <code style="color:#fff;">${data.iban}</code></div>
                  <div><strong>BIC / SWIFT:</strong> <code>${data.bic}</code></div>
                  <div><strong>${isEl ? 'Ποσό:' : 'Amount:'}</strong> <strong style="color:var(--success);">€${data.amount_eur}</strong> (${cycleLabel})</div>
                  <div><strong>${isEl ? 'Αιτιολογία Κατάθεσης:' : 'Required Reference:'}</strong> <code style="color:var(--accent-amber); font-weight:700;">${data.order_ref}</code></div>
                  <hr style="border:none; border-top:1px solid rgba(255,255,255,0.08); margin:12px 0;">
                  <label style="display:block; font-size:0.78rem; color:var(--text-muted); margin-bottom:6px;">${isEl ? 'Προαιρετικά: Εισάγετε τον κωδικό συναλλαγής / σημείωση εμβάσματος' : 'Optional: Paste your transfer transaction ID / sender note'}</label>
                  <div style="display:flex; gap:8px;">
                    <input type="text" id="depositNoteInput" placeholder="${isEl ? 'π.χ. Έμβασμα Eurobank #9921' : 'e.g. Sent from Eurobank Ref #9921'}" style="flex:1; background:#121620; border:1px solid rgba(255,255,255,0.14); color:#fff; padding:8px 10px; border-radius:8px; font-size:0.84rem;">
                    <button type="button" class="btn btn-primary btn-sm" id="btnSubmitDepositNote">${isEl ? 'Ειδοποίηση' : 'Notify Admin'}</button>
                  </div>
                  <div id="depositNoteFeedback" style="display:none; margin-top:8px; color:var(--success); font-size:0.82rem;"></div>
                </div>
              `;

              document.getElementById('btnSubmitDepositNote').addEventListener('click', async (e) => {
                const btn = e.currentTarget;
                const note = document.getElementById('depositNoteInput').value.trim();
                const fb = document.getElementById('depositNoteFeedback');
                btn.disabled = true;
                try {
                  const resNote = await fetch(`${apiBase}/saas/checkout_session.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'submit_deposit_note', slug: data.metadata ? data.metadata.slug : '', order_ref: data.order_ref, deposit_note: note })
                  });
                  const noteData = await resNote.json();
                  if (!resNote.ok || noteData.status === 'error') {
                    throw new Error(noteData.message || 'Failed to save transfer note.');
                  }
                  if (fb) {
                    fb.style.display = 'block';
                    fb.style.color = 'var(--success)';
                    fb.textContent = '✓ ' + (noteData.message || (isEl ? 'Η σημείωση κατάθεσης αποθηκεύτηκε.' : 'Transfer note saved.'));
                  }
                } catch (err) {
                  if (fb) {
                    fb.style.display = 'block';
                    fb.style.color = 'var(--danger, #ef4444)';
                    fb.textContent = '✗ ' + err.message;
                  }
                } finally {
                  btn.disabled = false;
                }
              });

            } else if (gateway === 'apple_pay') {
              successBox.innerHTML = `
                <div style="background:#000; border:1px solid rgba(255,255,255,0.25); border-radius:14px; padding:20px; margin-bottom:18px; text-align:left; box-shadow:0 12px 30px rgba(0,0,0,0.8);">
                  <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                    <div style="display:flex; align-items:center; gap:10px;">
                      <span style="font-size:1.6rem;">🍎</span>
                      <div>
                        <div style="font-weight:700; font-size:1.05rem; color:#fff;">Apple Pay</div>
                        <div style="font-size:0.75rem; color:#a1a1aa;">FaceID &bull; TouchID &bull; Secure Enclave</div>
                      </div>
                    </div>
                    <span style="background:rgba(255,255,255,0.12); color:#fff; font-size:0.75rem; font-weight:700; padding:3px 8px; border-radius:6px; border:1px solid rgba(255,255,255,0.2);">
                      SAFARI / iOS
                    </span>
                  </div>
                  <div style="font-size:0.86rem; color:var(--text-muted); margin-bottom:14px;">
                    ${isEl ? 'Έμπορος:' : 'Merchant:'} <strong>${data.display_name}</strong> | ${isEl ? 'Σύνολο:' : 'Total:'} <strong style="color:#fff; font-size:1.05rem;">€${data.amount_eur}</strong> (${cycleLabel})
                  </div>
                  <div style="display:flex; flex-direction:column; gap:10px;">
                    <button type="button" class="btn" id="btnExecuteApplePay" style="background:#fff; color:#000; font-weight:800; font-size:1rem; display:flex; align-items:center; justify-content:center; gap:8px; border:none; box-shadow:0 4px 18px rgba(255,255,255,0.2); padding:13px; border-radius:10px;">
                      <span style="font-size:1.2rem;"></span> ${isEl ? 'Πληρωμή με Apple Pay' : 'Pay with Apple Pay'}
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" id="btnSimulateApplePay" style="font-size:0.82rem; opacity:0.85;">
                      ⚡ ${isEl ? 'Άμεση Επαλήθευση FaceID &amp; Δημιουργία Λέσχης' : 'Instant Verify FaceID &amp; Provision Club'}
                    </button>
                  </div>
                </div>
              `;

              const handleApplePayConfirmation = async (btn, useNative = false) => {
                const origHtml = btn.innerHTML;
                btn.textContent = isEl ? 'Επαλήθευση TouchID / FaceID & Κρυπτογράφηση Λέσχης...' : 'Verifying TouchID / FaceID & Encrypting Club Vault...';
                btn.disabled = true;

                const finishWalletProvision = async (tokenId) => {
                  const hookRes = await fetch(`${apiBase}/saas/webhook_wallet.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ gateway: 'apple_pay', token_id: tokenId, amount_eur: data.amount_eur, metadata: data.metadata })
                  });
                  const hookData = await hookRes.json();
                  if (!hookRes.ok || hookData.status === 'error') {
                    throw new Error(hookData.message || 'Apple Pay provisioning failed.');
                  }
                  if (s3) { s3.className = 'step-item done'; s3.innerHTML = `✓ ${isEl ? 'Apple Pay Επιβεβαιώθηκε (Βιομετρική Έγκριση)' : 'Apple Pay Confirmed (Biometric Authorized)'}`; }
                  if (s4) { s4.className = 'step-item done'; s4.innerHTML = `✓ ${isEl ? 'Ιδιωτική Βάση Κρυπτογραφημένη &amp; Έτοιμη' : 'Private Vault Encrypted &amp; Ready'}`; }
                  successBox.innerHTML = renderProvisionedCard(isEl ? '🎉 Apple Pay Επιβεβαιώθηκε &amp; η Λέσχη είναι Ενεργή!' : '🎉 Apple Pay Confirmed &amp; Club Live!', hookData);
                };

                try {
                  let tokenId = data.session_id || ('AP-' + Date.now());
                  if (useNative && window.ApplePaySession && ApplePaySession.canMakePayments()) {
                    await new Promise((resolve, reject) => {
                      const apSession = new ApplePaySession(3, {
                        countryCode: data.country_code || 'GR',
                        currencyCode: data.currency_code || 'EUR',
                        supportedNetworks: ['visa', 'masterCard', 'amex'],
                        merchantCapabilities: ['supports3DS'],
                        total: { label: data.display_name || 'EasyRide Clubs', amount: String(data.amount_eur) }
                      });
                      apSession.onpaymentauthorized = async (ev) => {
                        try {
                          const tok = (ev.payment && ev.payment.token && ev.payment.token.transactionIdentifier) || tokenId;
                          await finishWalletProvision(tok);
                          apSession.completePayment(ApplePaySession.STATUS_SUCCESS);
                          resolve();
                        } catch (e) {
                          apSession.completePayment(ApplePaySession.STATUS_FAILURE);
                          reject(e);
                        }
                      };
                      apSession.oncancel = () => reject(new Error(isEl ? 'Η πληρωμή ακυρώθηκε.' : 'Apple Pay cancelled.'));
                      apSession.begin();
                    });
                  } else {
                    await finishWalletProvision(tokenId);
                  }
                } catch (err) {
                  alert(err.message);
                  btn.innerHTML = origHtml;
                  btn.disabled = false;
                }
              };

              document.getElementById('btnExecuteApplePay').addEventListener('click', (e) => handleApplePayConfirmation(e.currentTarget, true));
              document.getElementById('btnSimulateApplePay').addEventListener('click', (e) => handleApplePayConfirmation(e.currentTarget, false));

            } else if (gateway === 'google_pay') {
              successBox.innerHTML = `
                <div style="background:#11141c; border:1px solid #4285f4; border-radius:14px; padding:20px; margin-bottom:18px; text-align:left; box-shadow:0 12px 30px rgba(66,133,244,0.18);">
                  <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                    <div style="display:flex; align-items:center; gap:10px;">
                      <span style="font-size:1.6rem; color:#4285f4;">🌐</span>
                      <div>
                        <div style="font-weight:700; font-size:1.05rem; color:#fff;">Google Pay</div>
                        <div style="font-size:0.75rem; color:#93c5fd;">Google Wallet &bull; ${isEl ? 'Άμεση Πληρωμή 1-Κλικ' : '1-Click Checkout'}</div>
                      </div>
                    </div>
                    <span style="background:rgba(66,133,244,0.2); color:#60a5fa; font-size:0.75rem; font-weight:700; padding:3px 8px; border-radius:6px; border:1px solid rgba(96,165,250,0.4);">
                      ${(data.environment || 'TEST').toUpperCase()}
                    </span>
                  </div>
                  <div style="font-size:0.86rem; color:var(--text-muted); margin-bottom:14px;">
                    ${isEl ? 'Έμπορος:' : 'Merchant:'} <strong>${data.merchant_name}</strong> | ${isEl ? 'Σύνολο:' : 'Total:'} <strong style="color:var(--accent-amber); font-size:1.05rem;">€${data.amount_eur}</strong> (${cycleLabel})
                  </div>
                  <div style="display:flex; flex-direction:column; gap:10px;">
                    <button type="button" class="btn" id="btnExecuteGooglePay" style="background:#fff; color:#1f1f1f; font-weight:800; font-size:1rem; display:flex; align-items:center; justify-content:center; gap:8px; border:none; box-shadow:0 4px 18px rgba(66,133,244,0.25); padding:13px; border-radius:10px;">
                      <span style="font-weight:900; color:#4285f4;">G</span><span style="font-weight:900; color:#ea4335;">o</span><span style="font-weight:900; color:#fbbc05;">o</span><span style="font-weight:900; color:#4285f4;">g</span><span style="font-weight:900; color:#34a853;">l</span><span style="font-weight:900; color:#ea4335;">e</span> Pay €${data.amount_eur}
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" id="btnSimulateGooglePay" style="font-size:0.82rem; opacity:0.85;">
                      ⚡ ${isEl ? 'Άμεση Προσομοίωση Google Pay &amp; Δημιουργία' : 'Instant Simulate Google Pay &amp; Provision'}
                    </button>
                  </div>
                </div>
              `;

              const handleGooglePayConfirmation = async (btn) => {
                const origHtml = btn.innerHTML;
                btn.textContent = isEl ? 'Επαλήθευση Google Wallet & Δημιουργία Λέσχης...' : 'Verifying Google Wallet Cryptogram & Provisioning Vault...';
                btn.disabled = true;

                try {
                  const hookRes = await fetch(`${apiBase}/saas/webhook_wallet.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                      gateway: 'google_pay',
                      token_id: data.session_id || ('GP-' + Date.now()),
                      amount_eur: data.amount_eur,
                      metadata: data.metadata
                    })
                  });
                  const hookData = await hookRes.json();
                  if (!hookRes.ok || hookData.status === 'error') {
                    throw new Error(hookData.message || 'Google Pay provisioning failed.');
                  }
                  if (s3) { s3.className = 'step-item done'; s3.innerHTML = `✓ ${isEl ? 'Google Pay Επιβεβαιώθηκε' : 'Google Pay Confirmed (Token Cryptogram Verified)'}`; }
                  if (s4) { s4.className = 'step-item done'; s4.innerHTML = `✓ ${isEl ? 'Ιδιωτική Βάση Κρυπτογραφημένη &amp; Έτοιμη' : 'Private Vault Encrypted &amp; Ready'}`; }
                  successBox.innerHTML = renderProvisionedCard(isEl ? '🎉 Google Pay Επιβεβαιώθηκε &amp; η Λέσχη είναι Ενεργή!' : '🎉 Google Pay Confirmed &amp; Club Live!', hookData);
                } catch (err) {
                  alert(err.message);
                  btn.innerHTML = origHtml;
                  btn.disabled = false;
                }
              };

              document.getElementById('btnExecuteGooglePay').addEventListener('click', (e) => handleGooglePayConfirmation(e.currentTarget));
              document.getElementById('btnSimulateGooglePay').addEventListener('click', (e) => handleGooglePayConfirmation(e.currentTarget));

            } else if (gateway === 'paypal') {
              if (data.live_redirect && data.approval_url) {
                window.location.href = data.approval_url;
                return;
              }
              successBox.innerHTML = `
                <div style="background:#090b0e; border:1px solid #0079c1; border-radius:12px; padding:18px; margin-bottom:18px; text-align:left; box-shadow:0 8px 24px rgba(0,121,193,0.15);">
                  <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                    <div style="display:flex; align-items:center; gap:8px;">
                      <span style="font-size:1.6rem; color:#0079c1;">🅿️</span>
                      <span style="font-weight:700; font-size:1.05rem; color:#fff;">${isEl ? 'Πληρωμή μέσω PayPal' : 'PayPal Gateway Checkout'}</span>
                    </div>
                    <span style="background:rgba(0,121,193,0.22); color:#38bdf8; font-size:0.75rem; font-weight:700; padding:3px 8px; border-radius:6px; border:1px solid rgba(56,189,248,0.4);">
                      ${(data.mode || 'sandbox').toUpperCase()}
                    </span>
                  </div>
                  <div style="font-size:0.86rem; color:var(--text-muted); margin-bottom:12px;">
                    ${isEl ? 'Κωδ. Παραγγελίας:' : 'Order Reference:'} <code style="color:var(--accent-amber);">${data.order_id}</code> | ${isEl ? 'Χρέωση:' : 'Charge:'} <strong>€${data.amount_eur}</strong> (${cycleLabel})
                  </div>
                  <div style="display:flex; flex-direction:column; gap:10px;">
                    <button type="button" class="btn" id="btnExecutePayPalPayment" style="background:#ffc439; color:#003087; font-weight:800; font-size:0.95rem; display:flex; align-items:center; justify-content:center; gap:8px; border:none; box-shadow:0 4px 15px rgba(255,196,57,0.35); padding:12px;">
                      <span>🅿️</span> ${isEl ? `Έγκριση &amp; Πληρωμή €${data.amount_eur} με PayPal` : `Approve &amp; Pay €${data.amount_eur} with PayPal`}
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" id="btnSimulatePayPalWebhook" style="font-size:0.82rem; opacity:0.85;">
                      ⚡ ${isEl ? 'Άμεση Προσομοίωση PayPal &amp; Δημιουργία' : 'Instant Simulate PayPal Webhook &amp; Provision'}
                    </button>
                  </div>
                </div>
              `;

              const handlePayPalConfirmation = async (btn) => {
                const origHtml = btn.innerHTML;
                btn.textContent = isEl ? 'Επεξεργασία PayPal & Δημιουργία Λέσχης...' : 'Processing PayPal Authorization & Vault Provisioning...';
                btn.disabled = true;

                try {
                  const hookRes = await fetch(`${apiBase}/saas/webhook_paypal.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                      event_type: 'PAYMENT.CAPTURE.COMPLETED',
                      resource: {
                        id: data.order_id,
                        custom_id: JSON.stringify(data.metadata),
                        billing_agreement_id: 'I-PP-' + Date.now(),
                        amount: { value: String(data.amount_eur), currency_code: data.currency || 'EUR' }
                      }
                    })
                  });
                  const hookData = await hookRes.json();
                  if (!hookRes.ok || hookData.error) {
                    throw new Error(hookData.error || 'PayPal provisioning failed.');
                  }
                  if (s3) { s3.className = 'step-item done'; s3.innerHTML = `✓ ${isEl ? 'PayPal Webhook Ελήφθη: Πληρωμή Επιβεβαιώθηκε' : 'PayPal Webhook Received: Payment Confirmed'}`; }
                  if (s4) { s4.className = 'step-item done'; s4.innerHTML = `✓ ${isEl ? 'Ιδιωτική Βάση Κρυπτογραφημένη &amp; Έτοιμη' : 'Private Vault Encrypted &amp; Ready'}`; }
                  successBox.innerHTML = renderProvisionedCard(isEl ? '🎉 Πληρωμή PayPal Επιβεβαιώθηκε &amp; η Λέσχη είναι Ενεργή!' : '🎉 PayPal Payment Confirmed &amp; Club Live!', hookData);
                } catch (err) {
                  alert(err.message);
                  btn.innerHTML = origHtml;
                  btn.disabled = false;
                }
              };

              document.getElementById('btnExecutePayPalPayment').addEventListener('click', (e) => handlePayPalConfirmation(e.currentTarget));
              document.getElementById('btnSimulatePayPalWebhook').addEventListener('click', (e) => handlePayPalConfirmation(e.currentTarget));

            } else if (gateway === 'iris') {
              if (s3) { s3.className = 'step-item done'; s3.innerHTML = `✓ ${isEl ? 'Εκδόθηκε Κωδικός IRIS:' : 'IRIS Reference Issued:'} <strong>${data.payment_ref}</strong>`; }
              if (s4) { s4.className = 'step-item current'; s4.innerHTML = `● ${isEl ? 'Αναμονή Επιβεβαίωσης Πληρωμής IRIS' : 'Awaiting IRIS Transfer Confirmation'}`; }
              successBox.innerHTML = `
                <div style="background:#090b0e; border:1px solid rgba(56,189,248,0.4); border-radius:14px; padding:18px; margin-bottom:14px; text-align:left; font-size:0.86rem; line-height:1.65;">
                  <div style="font-weight:800; color:#38bdf8; font-size:1rem; margin-bottom:10px;">🇬🇷 ${isEl ? 'Πληρωμή μέσω Ελληνικού IRIS QR' : 'Greek IRIS Instant Payment'}</div>
                  ${data.recipient_name ? `<div><strong>${isEl ? 'Δικαιούχος:' : 'Beneficiary:'}</strong> ${data.recipient_name}</div>` : ''}
                  ${data.merchant_id ? `<div><strong>${isEl ? 'IRIS ID / ΑΦΜ:' : 'IRIS ID:'}</strong> <code>${data.merchant_id}</code></div>` : ''}
                  <div><strong>${isEl ? 'Ποσό:' : 'Amount:'}</strong> <strong style="color:var(--success);">€${data.amount_eur}</strong> (${cycleLabel})</div>
                  <div><strong>${isEl ? 'Κωδικός Αναφοράς:' : 'Payment Reference:'}</strong> <code style="color:var(--accent-amber); font-weight:700;">${data.payment_ref}</code></div>
                  <div style="margin-top:6px; font-size:0.8rem; color:var(--text-muted);">${data.instructions || ''}</div>
                  <div style="margin-top:8px; padding:8px; background:#121620; border-radius:8px; word-break:break-all;"><code>${data.qr_data}</code></div>
                  <hr style="border:none; border-top:1px solid rgba(255,255,255,0.08); margin:12px 0;">
                  <div style="display:flex; gap:8px;">
                    <input type="text" id="irisNoteInput" placeholder="${isEl ? 'Αρ. συναλλαγής IRIS (προαιρετικό)' : 'IRIS transaction ref (optional)'}" style="flex:1; background:#121620; border:1px solid rgba(255,255,255,0.14); color:#fff; padding:8px 10px; border-radius:8px; font-size:0.84rem;">
                    <button type="button" class="btn btn-primary btn-sm" id="btnSubmitIrisNote">${isEl ? 'Επιβεβαίωση IRIS' : 'Confirm IRIS'}</button>
                  </div>
                  <div id="irisNoteFeedback" style="display:none; margin-top:8px; font-size:0.82rem;"></div>
                </div>
              `;

              document.getElementById('btnSubmitIrisNote').addEventListener('click', async (e) => {
                const btn = e.currentTarget;
                const note = document.getElementById('irisNoteInput').value.trim();
                const fb = document.getElementById('irisNoteFeedback');
                btn.disabled = true;
                try {
                  const resNote = await fetch(`${apiBase}/saas/checkout_session.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'submit_deposit_note', slug: data.metadata ? data.metadata.slug : '', order_ref: data.order_ref || data.payment_ref, deposit_note: note || 'IRIS QR payment sent' })
                  });
                  const noteData = await resNote.json();
                  if (!resNote.ok || noteData.status === 'error') {
                    throw new Error(noteData.message || 'Failed to record IRIS confirmation.');
                  }
                  if (fb) {
                    fb.style.display = 'block';
                    fb.style.color = 'var(--success)';
                    fb.textContent = '✓ ' + (noteData.message || (isEl ? 'Η ειδοποίηση IRIS καταχωρήθηκε.' : 'IRIS notice recorded.'));
                  }
                } catch (err) {
                  if (fb) {
                    fb.style.display = 'block';
                    fb.style.color = 'var(--danger, #ef4444)';
                    fb.textContent = '✗ ' + err.message;
                  }
                } finally {
                  btn.disabled = false;
                }
              });

            } else {
              if (gateway === 'stripe' && data.live_redirect && data.checkout_url) {
                window.location.href = data.checkout_url;
                return;
              }
              const gatewayTitle = isEl ? 'Κάρτες Stripe' : 'Stripe Cards';
              successBox.innerHTML = `
                <div style="background:#090b0e; border:1px solid rgba(232,121,44,0.3); border-radius:12px; padding:18px; margin-bottom:18px; text-align:left;">
                  <div style="font-weight:700; color:var(--accent-amber); margin-bottom:6px;">💳 ${isEl ? 'Έτοιμο για Πληρωμή' : 'Ready for Payment'} (€${data.amount_eur})</div>
                  <div style="font-size:0.85rem; color:var(--text-muted); margin-bottom:12px;">${isEl ? 'Μέθοδος:' : 'Method:'} <strong>${gatewayTitle}</strong> | ${isEl ? 'Κύκλος:' : 'Cycle:'} ${cycleLabel}</div>
                  <button type="button" class="btn btn-primary" id="btnSimulateWebhookPayment" style="width:100%; font-size:0.92rem;">
                    ⚡ ${isEl ? 'Προσομοίωση Πληρωμής &amp; Άμεση Εκκίνηση' : 'Simulate Webhook Payment &amp; Provision Live'}
                  </button>
                </div>
              `;

              document.getElementById('btnSimulateWebhookPayment').addEventListener('click', async () => {
                const hookBtn = document.getElementById('btnSimulateWebhookPayment');
                const origText = hookBtn.textContent;
                hookBtn.textContent = isEl ? 'Ενεργοποίηση Λέσχης...' : 'Activating Club Instance...';
                hookBtn.disabled = true;

                try {
                  const hookRes = await fetch(`${apiBase}/saas/webhook_stripe.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                      type: 'checkout.session.completed',
                      data: {
                        object: {
                          id: data.session_id || ('cs_' + Date.now()),
                          subscription: 'sub_live_' + Date.now(),
                          customer: 'cus_live_' + Date.now(),
                          amount_total: Math.round(Number(data.amount_eur) * 100),
                          metadata: data.metadata
                        }
                      }
                    })
                  });
                  const hookData = await hookRes.json();
                  if (!hookRes.ok || hookData.error) {
                    throw new Error(hookData.error || 'Stripe provisioning failed.');
                  }

                  if (s3) { s3.className = 'step-item done'; s3.innerHTML = `✓ ${isEl ? 'Webhook Ελήφθη: Πληρωμή Επιβεβαιώθηκε' : 'Webhook Received: Payment Confirmed'}`; }
                  if (s4) { s4.className = 'step-item done'; s4.innerHTML = `✓ ${isEl ? 'Ιδιωτική Βάση Κρυπτογραφημένη &amp; Έτοιμη' : 'Private Vault Encrypted &amp; Ready'}`; }
                  successBox.innerHTML = renderProvisionedCard(isEl ? '🎉 Η Λέσχη σας Δημιουργήθηκε &amp; είναι Ενεργή!' : '🎉 Club Instance Successfully Live!', hookData);
                } catch (err) {
                  alert(err.message);
                  hookBtn.textContent = origText;
                  hookBtn.disabled = false;
                }
              });
            }
          }
        }

      } catch (err) {
        alert((__appIsEl() ? 'Σφάλμα δικτύου κατά τη σύνδεση με τον server: ' : 'Network error connecting to server: ') + err.message);
        formWrap.style.display = 'block';
        provView.classList.remove('active');
      }
    });
  }
}


/**
 * 7. FAQ Accordion
 */
function initFaqAccordion() {
  const faqItems = document.querySelectorAll('.faq-item');
  faqItems.forEach((item) => {
    const q = item.querySelector('.faq-question');
    if (!q) return;
    q.addEventListener('click', () => {
      const isOpen = item.classList.contains('open');
      faqItems.forEach((i) => i.classList.remove('open'));
      if (!isOpen) item.classList.add('open');
    });
  });
}

/**
 * 8. Safari Runs, 4x4 Fleets & Off-Road Expeditions Mockup Switcher
 */
const SAFARI_MOCKUPS_EN = {
  overland: {
    id: 'overland',
    badge: 'MOCKUP 01 • OVERLAND EXPEDITION FLEET',
    title: 'Alpine Overland Convoys & High-Altitude Mountain Passes',
    desc: 'Purpose-built for heavy 4x4 overland rigs, Toyota Land Cruisers, Land Rover Defenders, and roof-tent fleets. Coordinates staggered convoy spacing on narrow cliff edges, river fordings, and zero-coverage valleys with offline topographical radar.',
    image: 'assets/images/safari-overland-fleet.jpg',
    hudTop: 'LEAD SCOUT 4X4 • 2,640M ELEVATION',
    hudRight: '✓ 14 RIGS IN STAGGERED FORMATION',
    stat1Lbl: 'Ground Clearance / Water',
    stat1Val: '65 cm Fording Depth',
    stat2Lbl: 'Convoy Incline / Pitch',
    stat2Val: '24° Incline • 2,640m',
    stat3Lbl: 'Winch Recovery Sweeper',
    stat3Val: 'Locked (Trailing 80m)',
    spec1: 'Overland 4x4 Rigs & Campers',
    spec2: '45m Dust & Braking Distance',
    spec3: 'Offline Topo GPX + Ridge Elevations',
    spec4: 'Heavy Winch Recovery Sweeper Truck'
  },
  desert: {
    id: 'desert',
    badge: 'MOCKUP 02 • DESERT SAFARI & RALLIES',
    title: 'Commercial Desert Safari Runs & High-Speed Dune Convoys',
    desc: 'Engineered for commercial desert tour operators, dune buggy fleets, and open-sand rally stages with passenger manifests. Coordinates high-speed spaced dune tracks, passenger manifests, guide lead vehicles, heat telemetry, and automated excursion ticketing.',
    image: 'assets/images/desert-safari-rally.jpg',
    hudTop: 'DESERT STAGE 04 • 84 KM/H',
    hudRight: '✓ 8 BUGGIES & 4 TRUCKS IN CONVOY',
    stat1Lbl: 'Passenger Manifest',
    stat1Val: '28 Pax Confirmed / 3 Guides',
    stat2Lbl: 'Dune Bearing & Compass',
    stat2Val: '198° SSW • Crest Safe',
    stat3Lbl: 'Engine Heat & Coolant',
    stat3Val: 'Optimal (88°C Avg)',
    spec1: 'Commercial Safari Trucks & Buggies',
    spec2: '80m High-Speed Dune Spacing',
    spec3: 'Open Desert Waypoint Compass & Dunes',
    spec4: 'Lead Guide Beacon + Dual Sweeper Rigs'
  },
  mud: {
    id: 'mud',
    badge: 'MOCKUP 03 • OFF-ROAD TROPHY & EXHIBITIONS',
    title: 'Extreme Mud Trophy Exhibitions & Heavy Winch Recovery Ops',
    desc: 'Tailored for extreme 4x4 challenge trials, winch competitions, rock crawling, and heavy recovery coordination. Coordinates technical obstacle bottlenecks, winch anchor safety perimeters, roll-angle alerts, and sweeper tractor recovery dispatch.',
    image: 'assets/images/offroad-mud-trophy.jpg',
    hudTop: 'WINCH ANCHOR DEPLOYED • 12,000 LBS',
    hudRight: '⚠️ EXTREME MUD BOG STAGE',
    stat1Lbl: 'Vehicle Tilt / Roll',
    stat1Val: '28° Roll • 32° Pitch (Safe)',
    stat2Lbl: 'Obstacle Progression',
    stat2Val: 'Gate 04 / 06 Cleared',
    stat3Lbl: 'Recovery Sweeper Status',
    stat3Val: 'On-Scene (Unimog 6x6)',
    spec1: 'Modified Crawlers & Trophy Trucks',
    spec2: 'Obstacle Gate Staggered Queue',
    spec3: 'Contour Elevation & Winch Anchor Points',
    spec4: 'Heavy Tractor / Unimog 6x6 Extraction'
  }
};

const SAFARI_MOCKUPS_EL = {
  overland: {
    id: 'overland',
    badge: 'MOCKUP 01 • ΣΤΟΛΟΣ EXPEDITION & OVERLAND',
    title: 'Αλπικά Κομβόι Overland & Υψηλά Ορεινά Περάσματα',
    desc: 'Σχεδιασμένο για βαριά 4x4 overland, Toyota Land Cruiser, Land Rover Defender και στόλους roof-tent. Συντονίζει σκαλωτές αποστάσεις κομβόι σε στενές χαράδρες, περάσματα ποταμών και κοιλάδες χωρίς σήμα με offline τοπογραφικό ραντάρ.',
    image: 'assets/images/safari-overland-fleet.jpg',
    hudTop: 'ΕΠΙΚΕΦΑΛΗΣ 4X4 • 2.640Μ ΥΨΟΜΕΤΡΟ',
    hudRight: '✓ 14 ΟΧΗΜΑΤΑ ΣΕ ΣΧΗΜΑΤΙΣΜΟ',
    stat1Lbl: 'Απόσταση Εδάφους / Νερού',
    stat1Val: 'Βύθισμα 65 εκ.',
    stat2Lbl: 'Κλίση Κομβόι',
    stat2Val: '24° Κλίση • 2.640μ',
    stat3Lbl: 'Ουραγός Βαρούλκου',
    stat3Val: 'Κλειδωμένος (80μ πίσω)',
    spec1: 'Οχήματα Overland 4x4 & Campers',
    spec2: '45μ Απόσταση Σκόνης & Φρεναρίσματος',
    spec3: 'Offline Τοπογραφικό GPX & Υψόμετρα',
    spec4: 'Βαρύ Όχημα Ουραγού με Βαρούλκο'
  },
  desert: {
    id: 'desert',
    badge: 'MOCKUP 02 • DESERT SAFARI & RALLIES',
    title: 'Εμπορικές Διαδρομές Safari Ερήμου & Κομβόι Αμμόλοφων',
    desc: 'Κατασκευασμένο για διοργανωτές desert safari, στόλους buggy και αγωνιστικά stages άμμου. Συντονίζει αποστάσεις υψηλής ταχύτητας, λίστες επιβατών, οχήματα οδηγών και αυτοματοποιημένα εισιτήρια εκδρομών.',
    image: 'assets/images/desert-safari-rally.jpg',
    hudTop: 'ΕΙΔΙΚΗ ΕΡΗΜΟΥ 04 • 84 ΧΛΜ/Ω',
    hudRight: '✓ 8 BUGGIES & 4 ΦΟΡΤΗΓΑ ΣΕ ΚΟΜΒΟΪ',
    stat1Lbl: 'Λίστα Επιβατών',
    stat1Val: '28 Επιβάτες / 3 Οδηγοί',
    stat2Lbl: 'Πυξίδα & Αμμόλοφοι',
    stat2Val: '198° ΝΔ • Ασφαλής Κορυφή',
    stat3Lbl: 'Θερμοκρασία Κινητήρα',
    stat3Val: 'Βέλτιστη (88°C Μ.Ο.)',
    spec1: 'Εμπορικά Φορτηγά Safari & Buggies',
    spec2: '80μ Απόσταση Υψηλής Ταχύτητας',
    spec3: 'Πυξίδα Waypoints & Αμμόλοφων',
    spec4: 'Φάρος Οδηγού + Διπλός Ουραγός'
  },
  mud: {
    id: 'mud',
    badge: 'MOCKUP 03 • OFF-ROAD TROPHY & ΕΠΙΔΕΙΞΕΙΣ',
    title: 'Ακραίες Διοργανώσεις Mud Trophy & Απεγκλωβισμός',
    desc: 'Εξειδικευμένο για αγώνες 4x4 trial, διαγωνισμούς βαρούλκου, rock crawling και συντονισμό βαριάς ανάκτησης. Παρακολουθεί εμπόδια, περιμέτρους ασφαλείας βαρούλκου, ειδοποιήσεις κλίσης και αποστολή οχήματος υποστήριξης.',
    image: 'assets/images/offroad-mud-trophy.jpg',
    hudTop: 'ΒΑΡΟΥΛΚΟ ΣΕ ΕΝΕΡΓΕΙΑ • 12.000 LBS',
    hudRight: '⚠️ ΕΙΔΙΚΗ ΒΑΡΙΑΣ ΛΑΣΠΗΣ',
    stat1Lbl: 'Κλίση Οχήματος',
    stat1Val: '28° Πλάγια • 32° Εμπρός',
    stat2Lbl: 'Πρόοδος Εμποδίων',
    stat2Val: 'Πύλη 04 / 06 Ολοκληρώθηκε',
    stat3Lbl: 'Ουραγός Διάσωσης',
    stat3Val: 'Επί Τόπου (Unimog 6x6)',
    spec1: 'Τροποποιημένα Crawlers & Trophy 4x4',
    spec2: 'Διαχείριση Αναμονής σε Πύλες',
    spec3: 'Υψομετρικά & Σημεία Βαρούλκου',
    spec4: 'Βαρύ Τρακτέρ / Unimog 6x6 Ανάκτησης'
  }
};

window.selectSafariMockup = function(key) {
  const dict = __appIsEl() ? SAFARI_MOCKUPS_EL : SAFARI_MOCKUPS_EN;
  const data = dict[key];
  if (!data) return;

  // Update tabs
  document.querySelectorAll('.safari-tab-btn').forEach(btn => {
    btn.classList.toggle('active', btn.getAttribute('data-mockup') === key);
  });

  // Update cards
  document.querySelectorAll('.safari-mockup-card').forEach(card => {
    card.classList.toggle('selected', card.getAttribute('data-mockup-target') === key);
  });

  // Update image with smooth fade
  const img = document.getElementById('safariFeaturedImg');
  if (img) {
    img.style.opacity = '0.3';
    setTimeout(() => {
      img.src = data.image;
      img.style.opacity = '1';
    }, 150);
  }

  // Update HUD elements
  const hudTop = document.getElementById('safariHudTopText');
  if (hudTop) hudTop.textContent = data.hudTop;

  const hudRight = document.getElementById('safariHudRightText');
  if (hudRight) hudRight.textContent = data.hudRight;

  const s1Val = document.getElementById('hudStat1');
  if (s1Val) {
    const parentBox = s1Val.closest('.hud-stat-box');
    if (parentBox) {
      const lbl = parentBox.querySelector('.hud-stat-lbl');
      if (lbl) lbl.textContent = data.stat1Lbl;
    }
    s1Val.textContent = data.stat1Val;
  }

  const s2Val = document.getElementById('hudStat2');
  if (s2Val) {
    const parentBox = s2Val.closest('.hud-stat-box');
    if (parentBox) {
      const lbl = parentBox.querySelector('.hud-stat-lbl');
      if (lbl) lbl.textContent = data.stat2Lbl;
    }
    s2Val.textContent = data.stat2Val;
  }

  const s3Val = document.getElementById('hudStat3');
  if (s3Val) {
    const parentBox = s3Val.closest('.hud-stat-box');
    if (parentBox) {
      const lbl = parentBox.querySelector('.hud-stat-lbl');
      if (lbl) lbl.textContent = data.stat3Lbl;
    }
    s3Val.textContent = data.stat3Val;
  }

  // Update text
  const tag = document.getElementById('safariDetailTag');
  if (tag) tag.innerHTML = `<span>⚡ ${data.badge}</span>`;

  const title = document.getElementById('safariDetailTitle');
  if (title) title.textContent = data.title;

  const desc = document.getElementById('safariDetailDesc');
  if (desc) desc.textContent = data.desc;

  // Update specs
  const sp1 = document.getElementById('specVal1');
  if (sp1) sp1.textContent = data.spec1;
  const sp2 = document.getElementById('specVal2');
  if (sp2) sp2.textContent = data.spec2;
  const sp3 = document.getElementById('specVal3');
  if (sp3) sp3.textContent = data.spec3;
  const sp4 = document.getElementById('specVal4');
  if (sp4) sp4.textContent = data.spec4;
};

function initSafariMockupSwitcher() {
  document.querySelectorAll('.safari-tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const mockup = btn.getAttribute('data-mockup');
      if (window.selectSafariMockup) window.selectSafariMockup(mockup);
    });
  });

  document.querySelectorAll('.safari-mockup-card').forEach(card => {
    card.addEventListener('click', (e) => {
      const mockup = card.getAttribute('data-mockup-target');
      if (window.selectSafariMockup) window.selectSafariMockup(mockup);
    });
  });
}

/**
 * 9. Hero Multi-Vehicle Fleet Slider (Motorcycles, 4x4 Overland, Mud Trophy, Desert Safari)
 */
function initHeroVehicleSlider() {
  const card = document.getElementById('heroSliderCard');
  if (!card) return;

  const slides = card.querySelectorAll('.hero-slide');
  const tabs = document.querySelectorAll('.hero-slider-tab');
  const dots = document.querySelectorAll('#heroSlideDots .hero-dot');
  const prevBtn = document.getElementById('heroSlidePrev');
  const nextBtn = document.getElementById('heroSlideNext');

  let currentSlide = 0;
  const totalSlides = slides.length;
  let autoSlideTimer = null;

  function showSlide(index) {
    if (index < 0) index = totalSlides - 1;
    if (index >= totalSlides) index = 0;
    currentSlide = index;

    slides.forEach((s, i) => {
      s.classList.toggle('active', i === currentSlide);
    });

    tabs.forEach((t) => {
      const tabIdx = parseInt(t.getAttribute('data-slide'), 10);
      t.classList.toggle('active', tabIdx === currentSlide);
    });

    dots.forEach((d) => {
      const dotIdx = parseInt(d.getAttribute('data-slide'), 10);
      d.classList.toggle('active', dotIdx === currentSlide);
    });
  }

  // Next & Prev buttons
  if (nextBtn) {
    nextBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      showSlide(currentSlide + 1);
      resetAutoSlide();
    });
  }

  if (prevBtn) {
    prevBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      showSlide(currentSlide - 1);
      resetAutoSlide();
    });
  }

  // Tabs click
  tabs.forEach((tab) => {
    tab.addEventListener('click', () => {
      const idx = parseInt(tab.getAttribute('data-slide'), 10);
      showSlide(idx);
      resetAutoSlide();
    });
  });

  // Dots click
  dots.forEach((dot) => {
    dot.addEventListener('click', () => {
      const idx = parseInt(dot.getAttribute('data-slide'), 10);
      showSlide(idx);
      resetAutoSlide();
    });
  });

  // Auto-play every 5 seconds
  function startAutoSlide() {
    stopAutoSlide();
    autoSlideTimer = setInterval(() => {
      showSlide(currentSlide + 1);
    }, 5000);
  }

  function stopAutoSlide() {
    if (autoSlideTimer) {
      clearInterval(autoSlideTimer);
      autoSlideTimer = null;
    }
  }

  function resetAutoSlide() {
    stopAutoSlide();
    startAutoSlide();
  }

  // Pause on hover
  card.addEventListener('mouseenter', stopAutoSlide);
  card.addEventListener('mouseleave', startAutoSlide);

  startAutoSlide();
}

function initFooterNewsletter() {
  const form = document.getElementById('footerNewsletterForm');
  const emailInp = document.getElementById('footerNewsletterEmail');
  const msgBox = document.getElementById('footerNewsletterMsg');
  const btn = document.getElementById('btnFooterNewsletter');
  if (!form || !emailInp) return;

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const email = emailInp.value.trim();
    if (!email) return;
    if (btn) btn.disabled = true;
    const apiBase = (typeof window.SAAS_BASE_PATH === 'string')
      ? window.SAAS_BASE_PATH
      : (window.location.pathname.includes('/easyride-saas') ? '/easyride-saas' : '');

    try {
      const res = await fetch(`${apiBase}/saas/marketing_api.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'subscribe_lead',
          email,
          lang: __appIsEl() ? 'el' : 'en',
          source: 'footer'
        })
      });
      const data = await res.json();
      if (msgBox) {
        msgBox.style.display = 'block';
        msgBox.style.color = data.status === 'success' ? '#10b981' : '#f87171';
        msgBox.textContent = (data.status === 'success' ? '✓ ' : '✗ ') + (data.message || '');
      }
      if (data.status === 'success') emailInp.value = '';
    } catch (err) {
      if (msgBox) {
        msgBox.style.display = 'block';
        msgBox.style.color = '#f87171';
        msgBox.textContent = '✗ ' + err.message;
      }
    } finally {
      if (btn) btn.disabled = false;
    }
  });
}


