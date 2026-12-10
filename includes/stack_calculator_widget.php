<?php
/**
 * EasyRide Clubs SaaS — Shared Interactive Stack Calculator Widget
 * Supports independent Club Member Capacity (50/150/300/500 + 500..3000 slider)
 * and Live GPS Radar Slots (Off / 5 / 10 / 15 / 20 / 30), plus Add-Ons.
 */
require_once __DIR__ . '/../saas/catalog.php';

$calcIsEl     = (function_exists('site_lang') && site_lang() === 'el');
$calcPackages = saas_get_packages(true);
$calcGpsTiers = saas_get_gps_tiers(true);
$calcScale    = saas_get_member_scale_config();
$calcAddons   = array_values(array_filter(saas_get_addons(true), static fn($a) => $a['module_key'] !== 'radar'));

$calcDefaultPkg = null;
foreach ($calcPackages as $lp) {
    if (!empty($lp['is_popular'])) {
        $calcDefaultPkg = $lp;
        break;
    }
}
if (!$calcDefaultPkg) {
    $calcDefaultPkg = $calcPackages[0] ?? ['slug' => 'club-50', 'max_members' => 50, 'monthly_eur' => 15, 'annual_eur' => 150, 'included_modules' => ['core']];
}
$calcDefaultGps = null;
foreach ($calcGpsTiers as $gt) {
    if ((int)$gt['max_radar_riders'] === 15 || (int)$gt['max_radar_riders'] === 20) {
        $calcDefaultGps = $gt;
        if ((int)$gt['max_radar_riders'] === 20) break;
    }
}
?>
<div id="stackCalculatorBox" style="background:rgba(16, 20, 28, 0.88); border:1px solid rgba(232, 121, 44, 0.35); border-radius:var(--radius-lg); padding:32px; max-width:940px; margin:0 auto; box-shadow:0 20px 60px rgba(0,0,0,0.6);">

  <!-- Cycle & Capacity Bar -->
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:14px; margin-bottom:20px;">
    <label style="font-weight:700; font-size:0.95rem; color:var(--text-main);">
      1. <?= $calcIsEl ? 'Επιλέξτε Χωρητικότητα Ενεργών Μελών Λέσχης (50 – 3.000):' : 'Select Active Club Members Capacity (50 – 3,000):' ?>
    </label>
    <div style="display:inline-flex; background:#090b0e; border:1px solid rgba(255,255,255,0.12); border-radius:999px; padding:4px; gap:4px;" id="calcCycleSwitch">
      <button type="button" class="btn btn-sm btn-primary calc-cycle-btn" data-cycle="monthly" aria-pressed="true" style="border-radius:999px; padding:6px 14px;">
        <?= $calcIsEl ? 'Μηνιαία' : 'Monthly' ?>
      </button>
      <button type="button" class="btn btn-sm btn-secondary calc-cycle-btn" data-cycle="annual" aria-pressed="false" style="border-radius:999px; padding:6px 14px;">
        <?= $calcIsEl ? 'Ετήσια (-17%)' : 'Annual (2 mo free)' ?>
      </button>
    </div>
  </div>

  <!-- Base Tiers -->
  <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(160px, 1fr)); gap:10px; margin-bottom:18px;">
    <?php foreach ($calcPackages as $lp):
      $pName = $calcIsEl ? $lp['name_el'] : $lp['name_en'];
      $pEur  = rtrim(rtrim(number_format((float)$lp['monthly_eur'], 2, '.', ''), '0'), '.');
      $isSel = ($lp['slug'] === $calcDefaultPkg['slug']);
      $modsJson = json_encode($lp['included_modules'] ?? ['core']);
      $salePrev = function_exists('saas_get_package_sale_preview') ? saas_get_package_sale_preview($lp, $GLOBALS['__activeCampaign'] ?? null) : null;
    ?>
      <button type="button"
              class="btn btn-outline tier-select-btn <?= $isSel ? 'active' : '' ?>"
              aria-pressed="<?= $isSel ? 'true' : 'false' ?>"
              data-slug="<?= htmlspecialchars($lp['slug']) ?>"
              data-max-members="<?= (int)$lp['max_members'] ?>"
              data-monthly="<?= (float)$lp['monthly_eur'] ?>"
              data-annual="<?= (float)$lp['annual_eur'] ?>"
              data-included="<?= htmlspecialchars($modsJson ?: '["core"]') ?>"
              onclick="selectStackTier(this)">
        <?= htmlspecialchars($pName) ?>
        <?php if ($salePrev): ?>
          (<s style="opacity:0.65;">€<?= htmlspecialchars($salePrev['original_str']) ?></s> <strong style="color:#10b981;">€<?= htmlspecialchars($salePrev['sale_str']) ?></strong>)
        <?php else: ?>
          (€<?= $pEur ?>)
        <?php endif; ?>
      </button>
    <?php endforeach; ?>
  </div>

  <?php if (!empty($calcScale['enabled'])): ?>
  <!-- Scale Member Slider (50 -> 3,000) -->
  <div style="background:#090b0e; border:1px solid rgba(255,255,255,0.08); border-radius:10px; padding:14px 18px; margin-bottom:26px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:8px;">
      <span style="font-size:0.85rem; color:var(--text-muted);">
        <?= $calcIsEl ? 'Μπάρα Ενεργών Μελών (έως ' . number_format($calcScale['max_members']) . ' μέλη — τα απενεργοποιημένα δεν μετράνε):' : 'Active Members Slider (up to ' . number_format($calcScale['max_members']) . ' — deactivated members excluded):' ?>
      </span>
      <strong style="color:var(--accent-amber); font-size:0.95rem;" id="calcScaleLabel">
        <?= (int)$calcDefaultPkg['max_members'] ?> <?= $calcIsEl ? 'ενεργά μέλη' : 'active members' ?>
      </strong>
    </div>
    <input type="range"
           id="calcMemberSlider"
           min="50"
           max="<?= (int)$calcScale['max_members'] ?>"
           step="50"
           value="<?= (int)$calcDefaultPkg['max_members'] ?>"
           style="width:100%; accent-color:#f2b134; cursor:pointer;">
    <div style="display:flex; justify-content:space-between; font-size:0.72rem; color:#64748b; margin-top:4px;">
      <span>50</span><span>150</span><span>300</span><span>500</span><span>1.500</span><span><?= number_format($calcScale['max_members']) ?></span>
    </div>
  </div>
  <?php endif; ?>

  <!-- Live GPS Radar Slots (Operations) -->
  <div style="margin-bottom:26px; background:rgba(56, 189, 248, 0.05); border:1px solid rgba(56, 189, 248, 0.28); border-radius:12px; padding:18px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
      <div>
        <label style="font-weight:700; font-size:0.95rem; color:#38bdf8; display:block;">
          2. 📡 <?= $calcIsEl ? 'Επιχειρησιακό / Live GPS Radar (Θέσεις ανά Ημέρα):' : 'Operations / Live GPS Radar (Concurrent Slots):' ?>
        </label>
        <div style="font-size:0.78rem; color:var(--text-dim);">
          <?= $calcIsEl
              ? 'Ανεξάρτητο από τα μέλη λέσχης. Ο διαχειριστής ενεργοποιεί με switch ποιοι συμμετέχοντες εκπέμπουν GPS (μοιράζεται αν έχετε 2+ εκδρομές την ίδια μέρα).'
              : 'Independent from club roster size. Admin toggles per-rider GPS switches; shared across concurrent same-day rides.' ?>
        </div>
      </div>
    </div>
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(120px, 1fr)); gap:8px;" id="calcGpsGrid">
      <button type="button"
              class="btn btn-outline calc-gps-btn <?= $calcDefaultGps === null ? 'active' : '' ?>"
              aria-pressed="<?= $calcDefaultGps === null ? 'true' : 'false' ?>"
              data-slug=""
              data-max="0"
              data-monthly="0"
              data-annual="0"
              onclick="selectStackGps(this)">
        <?= $calcIsEl ? 'Χωρίς GPS (€0)' : 'GPS Off (€0)' ?>
      </button>
      <?php foreach ($calcGpsTiers as $gt):
        $gPrice = rtrim(rtrim(number_format((float)$gt['monthly_eur'], 2, '.', ''), '0'), '.');
        $isGpsSel = ($calcDefaultGps && $calcDefaultGps['slug'] === $gt['slug']);
      ?>
        <button type="button"
                class="btn btn-outline calc-gps-btn <?= $isGpsSel ? 'active' : '' ?>"
                aria-pressed="<?= $isGpsSel ? 'true' : 'false' ?>"
                data-slug="<?= htmlspecialchars($gt['slug']) ?>"
                data-max="<?= (int)$gt['max_radar_riders'] ?>"
                data-monthly="<?= (float)$gt['monthly_eur'] ?>"
                data-annual="<?= (float)$gt['annual_eur'] ?>"
                onclick="selectStackGps(this)">
          <?= (int)$gt['max_radar_riders'] ?> GPS (+€<?= $gPrice ?>)
        </button>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Add-On Modules -->
  <div style="margin-bottom:28px;">
    <label style="font-weight:700; font-size:0.95rem; color:var(--text-main); display:block; margin-bottom:12px;">
      3. <?= $calcIsEl ? 'Ενεργοποιήστε Πρόσθετα Υποσυστήματα:' : 'Toggle Specialized Club Modules:' ?>
    </label>

    <?php foreach ($calcAddons as $la):
      $mKey   = $la['module_key'];
      $aName  = $calcIsEl ? $la['name_el'] : $la['name_en'];
      $aDesc  = $calcIsEl ? $la['desc_el'] : $la['desc_en'];
      $aPrice = rtrim(rtrim(number_format((float)$la['monthly_eur'], 2, '.', ''), '0'), '.');
      $pageHref = 'module-' . ($mKey === 'live_radar' ? 'radar' : $mKey) . '.php';
    ?>
      <div class="module-item" data-mod-row="<?= htmlspecialchars($mKey) ?>">
        <div class="module-info">
          <span class="module-icon"><?= htmlspecialchars($la['icon']) ?></span>
          <div>
            <div style="font-weight:700; font-size:0.95rem; display:flex; flex-wrap:wrap; align-items:center; gap:8px;">
              <a href="<?= htmlspecialchars($pageHref) ?>" style="color:inherit; text-decoration:underline; text-decoration-color:rgba(245,158,11,0.4);">
                <?= htmlspecialchars($aName) ?>
              </a>
              <span class="calc-mod-price-tag" data-base-price="<?= $aPrice ?>" style="color:var(--accent-amber);">+€<?= $aPrice ?>/<?= $calcIsEl ? 'μήνα' : 'mo' ?></span>
            </div>
            <div style="font-size:0.8rem; color:var(--text-dim);"><?= htmlspecialchars($aDesc) ?></div>
          </div>
        </div>
        <label class="switch">
          <input type="checkbox" class="calc-mod-checkbox" data-mod="<?= htmlspecialchars($mKey) ?>" data-cost="<?= (float)$la['monthly_eur'] ?>" onchange="recalcStackTotal()">
          <span class="slider"></span>
        </label>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Calculated Output Summary -->
  <div style="background:#090b0e; border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:20px 24px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
    <div>
      <div style="font-size:0.82rem; color:var(--text-dim); text-transform:uppercase; font-weight:700;" id="calcCycleLabel">
        <?= $calcIsEl ? 'Υπολογισμένο Μηνιαίο Σύνολο' : 'Calculated Monthly Investment' ?>
      </div>
      <div style="font-family:'Outfit',sans-serif; font-size:2.3rem; font-weight:800; color:var(--accent-amber);" id="calcStackDisplay">
        €<?= number_format((float)$calcDefaultPkg['monthly_eur'], 2) ?>
      </div>
      <div style="font-size:0.78rem; color:#94a3b8; margin-top:4px;" id="calcBreakdownNote"></div>
    </div>
    <button type="button" class="btn btn-primary btn-lg open-checkout-btn" data-plan="<?= htmlspecialchars($calcDefaultPkg['slug']) ?>" id="btnLaunchCustomStack">
      <?= $calcIsEl ? 'Εκκίνηση Πακέτου' : 'Launch This Pack' ?> &rarr;
    </button>
  </div>
</div>

<script>
(function() {
  var isEl = <?= json_encode($calcIsEl) ?>;
  var scaleCfg = <?= json_encode($calcScale) ?>;
  var packagesList = <?= json_encode(array_values($calcPackages)) ?>;
  var state = {
    slug: <?= json_encode((string)$calcDefaultPkg['slug']) ?>,
    maxMembers: <?= json_encode((int)$calcDefaultPkg['max_members']) ?>,
    monthly: <?= json_encode((float)$calcDefaultPkg['monthly_eur']) ?>,
    annual: <?= json_encode((float)$calcDefaultPkg['annual_eur']) ?>,
    included: <?= json_encode($calcDefaultPkg['included_modules'] ?? ['core']) ?>,
    gpsSlug: <?= json_encode($calcDefaultGps ? (string)$calcDefaultGps['slug'] : '') ?>,
    gpsMax: <?= json_encode($calcDefaultGps ? (int)$calcDefaultGps['max_radar_riders'] : 0) ?>,
    gpsMonthly: <?= json_encode($calcDefaultGps ? (float)$calcDefaultGps['monthly_eur'] : 0.0) ?>,
    gpsAnnual: <?= json_encode($calcDefaultGps ? (float)$calcDefaultGps['annual_eur'] : 0.0) ?>,
    cycle: 'monthly'
  };

  function calcEffectiveTierPricing(requestedMembers) {
    var sorted = packagesList.slice().sort(function(a, b) { return a.max_members - b.max_members; });
    var chosen = sorted[0];
    for (var i = 0; i < sorted.length; i++) {
      if (sorted[i].max_members >= requestedMembers) {
        chosen = sorted[i];
        break;
      }
      chosen = sorted[i];
    }
    var monthly = Number(chosen.monthly_eur);
    var annual  = Number(chosen.annual_eur);
    var effMax  = Number(chosen.max_members);

    if (scaleCfg.enabled && requestedMembers > Number(scaleCfg.min_members)) {
      var basePkg = packagesList.find(function(p) { return p.slug === scaleCfg.base_slug; }) || chosen;
      chosen = basePkg;
      var clamped = Math.min(Number(scaleCfg.max_members), Math.max(Number(scaleCfg.min_members), requestedMembers));
      var steps = Math.ceil(Math.max(0, clamped - Number(scaleCfg.min_members)) / Math.max(1, Number(scaleCfg.step_members)));
      effMax = Math.min(Number(scaleCfg.max_members), Number(scaleCfg.min_members) + (steps * Number(scaleCfg.step_members)));
      monthly = Number(basePkg.monthly_eur) + (steps * Number(scaleCfg.step_monthly_eur));
      annual  = Number(basePkg.annual_eur) + (steps * Number(scaleCfg.step_monthly_eur) * 10);
    }
    return { pkg: chosen, maxMembers: effMax, monthly: monthly, annual: annual };
  }

  window.selectStackTier = function(btn) {
    state.slug = btn.getAttribute('data-slug') || 'club-150';
    state.maxMembers = parseInt(btn.getAttribute('data-max-members') || '150', 10);
    state.monthly = parseFloat(btn.getAttribute('data-monthly') || '25');
    state.annual = parseFloat(btn.getAttribute('data-annual') || String(state.monthly * 10));
    try { state.included = JSON.parse(btn.getAttribute('data-included') || '["core"]'); } catch (e) { state.included = ['core']; }
    document.querySelectorAll('#stackCalculatorBox .tier-select-btn').forEach(function(b) {
      b.classList.remove('active');
      b.setAttribute('aria-pressed', 'false');
    });
    btn.classList.add('active');
    btn.setAttribute('aria-pressed', 'true');
    var slider = document.getElementById('calcMemberSlider');
    if (slider) slider.value = state.maxMembers;
    syncCheckboxesAndTotal();
  };

  window.selectStackGps = function(btn) {
    state.gpsSlug = btn.getAttribute('data-slug') || '';
    state.gpsMax = parseInt(btn.getAttribute('data-max') || '0', 10);
    state.gpsMonthly = parseFloat(btn.getAttribute('data-monthly') || '0');
    state.gpsAnnual = parseFloat(btn.getAttribute('data-annual') || '0');
    document.querySelectorAll('#calcGpsGrid .calc-gps-btn').forEach(function(b) {
      b.classList.remove('active');
      b.setAttribute('aria-pressed', 'false');
    });
    btn.classList.add('active');
    btn.setAttribute('aria-pressed', 'true');
    syncCheckboxesAndTotal();
  };

  var sliderEl = document.getElementById('calcMemberSlider');
  if (sliderEl) {
    sliderEl.addEventListener('input', function() {
      var val = parseInt(sliderEl.value, 10) || 50;
      var res = calcEffectiveTierPricing(val);
      state.slug = res.pkg.slug;
      state.maxMembers = res.maxMembers;
      state.monthly = res.monthly;
      state.annual = res.annual;
      state.included = res.pkg.included_modules || ['core'];
      document.querySelectorAll('#stackCalculatorBox .tier-select-btn').forEach(function(b) {
        var isTierActive = (b.getAttribute('data-slug') === state.slug);
        b.classList.toggle('active', isTierActive);
        b.setAttribute('aria-pressed', isTierActive ? 'true' : 'false');
      });
      syncCheckboxesAndTotal();
    });
  }

  document.querySelectorAll('#calcCycleSwitch .calc-cycle-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
      state.cycle = btn.getAttribute('data-cycle') === 'annual' ? 'annual' : 'monthly';
      document.querySelectorAll('#calcCycleSwitch .calc-cycle-btn').forEach(function(b) {
        var active = (b.getAttribute('data-cycle') === state.cycle);
        b.classList.toggle('btn-primary', active);
        b.classList.toggle('btn-secondary', !active);
        b.setAttribute('aria-pressed', active ? 'true' : 'false');
      });
      syncCheckboxesAndTotal();
    });
  });

  function syncCheckboxesAndTotal() {
    var addonExtraMonthly = 0;
    var activeNames = [];

    document.querySelectorAll('#stackCalculatorBox [data-mod-row]').forEach(function(row) {
      var modKey = row.getAttribute('data-mod-row');
      var cb = row.querySelector('.calc-mod-checkbox');
      var tag = row.querySelector('.calc-mod-price-tag');
      var cost = parseFloat(cb.getAttribute('data-cost') || '0');
      var bundled = state.included.indexOf(modKey) !== -1;

      if (bundled) {
        cb.checked = true;
        cb.disabled = true;
        if (tag) {
          tag.textContent = isEl ? '✓ Περιλαμβάνεται (€0)' : '✓ Included (€0)';
          tag.style.color = '#10b981';
        }
      } else {
        cb.disabled = false;
        if (tag) {
          var baseP = tag.getAttribute('data-base-price') || '0';
          tag.textContent = '+€' + baseP + '/' + (isEl ? 'μήνα' : 'mo');
          tag.style.color = 'var(--accent-amber)';
        }
        if (cb.checked) {
          addonExtraMonthly += cost;
          activeNames.push(modKey);
        }
      }
    });

    var scaleLbl = document.getElementById('calcScaleLabel');
    if (scaleLbl) {
      scaleLbl.textContent = state.maxMembers.toLocaleString() + (isEl ? ' ενεργά μέλη' : ' active members');
    }

    var cycleLabel = document.getElementById('calcCycleLabel');
    var displayEl  = document.getElementById('calcStackDisplay');
    var noteEl     = document.getElementById('calcBreakdownNote');
    var launchBtn  = document.getElementById('btnLaunchCustomStack');

    if (state.cycle === 'annual') {
      var annualTotal = state.annual + state.gpsAnnual + (addonExtraMonthly * 10);
      var equivMo = annualTotal / 12;
      if (cycleLabel) cycleLabel.textContent = isEl ? 'Υπολογισμένο Ετήσιο Σύνολο (2 Μήνες Δώρο)' : 'Calculated Annual Investment (2 Months Free)';
      if (displayEl) displayEl.innerHTML = '€' + equivMo.toFixed(2) + ' <span style="font-size:1rem; color:var(--text-muted); font-weight:500;">/ ' + (isEl ? 'μήνα' : 'mo') + ' (€' + annualTotal.toFixed(0) + '/' + (isEl ? 'έτος' : 'yr') + ')</span>';
    } else {
      var monthlyTotal = state.monthly + state.gpsMonthly + addonExtraMonthly;
      if (cycleLabel) cycleLabel.textContent = isEl ? 'Υπολογισμένο Μηνιαίο Σύνολο' : 'Calculated Monthly Investment';
      if (displayEl) displayEl.innerHTML = '€' + monthlyTotal.toFixed(2) + ' <span style="font-size:1rem; color:var(--text-muted); font-weight:500;">/ ' + (isEl ? 'μήνα' : 'month') + '</span>';
    }

    if (noteEl) {
      var gpsTxt = state.gpsMax > 0 ? (' + ' + state.gpsMax + ' Live GPS') : (isEl ? ' (Χωρίς Live GPS)' : ' (GPS Off)');
      var addonTxt = activeNames.length > 0 ? (' + ' + activeNames.length + ' add-on(s)') : '';
      noteEl.textContent = state.maxMembers.toLocaleString() + (isEl ? ' ενεργά μέλη' : ' active members') + gpsTxt + addonTxt;
    }

    if (launchBtn) {
      launchBtn.setAttribute('data-plan', state.slug);
      launchBtn.setAttribute('data-max-members', String(state.maxMembers));
      launchBtn.setAttribute('data-radar-tier', state.gpsSlug);
    }
    if (typeof customStackState !== 'undefined' && customStackState.modules) {
      customStackState.basePlan = state.slug;
      customStackState.maxMembers = state.maxMembers;
      customStackState.radarTier = state.gpsSlug;
      customStackState.modules.clear();
      activeNames.forEach(function(k) {
        customStackState.modules.add(k);
      });
      if (state.gpsMax > 0) {
        customStackState.modules.add('live_radar');
      }
      var modalCycle = document.getElementById('modalCycleSelect');
      if (modalCycle) modalCycle.value = state.cycle;
      var modalMax = document.getElementById('modalMaxMembers');
      if (modalMax) modalMax.value = String(state.maxMembers);
      var modalGps = document.getElementById('modalGpsTierSelect');
      if (modalGps) modalGps.value = state.gpsSlug;
    }
  }

  window.recalcStackTotal = syncCheckboxesAndTotal;
  document.addEventListener('DOMContentLoaded', syncCheckboxesAndTotal);
  syncCheckboxesAndTotal();
})();
</script>