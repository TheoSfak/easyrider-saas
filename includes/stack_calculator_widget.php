<?php
/**
 * EasyRide Clubs SaaS — Shared Interactive Stack Calculator Widget
 * Reused on both `modules.php` and `stack-calculator.php`.
 */
require_once __DIR__ . '/../saas/catalog.php';

$calcIsEl     = (function_exists('site_lang') && site_lang() === 'el');
$calcPackages = saas_get_packages(true);
$calcAddons   = saas_get_addons(true);

$calcDefaultPkg = null;
foreach ($calcPackages as $lp) {
    if (!empty($lp['is_popular'])) {
        $calcDefaultPkg = $lp;
        break;
    }
}
if (!$calcDefaultPkg) {
    $calcDefaultPkg = $calcPackages[0] ?? ['slug' => 'rookie', 'monthly_eur' => 19, 'annual_eur' => 190, 'included_modules' => ['core']];
}
?>
<div id="stackCalculatorBox" style="background:rgba(16, 20, 28, 0.88); border:1px solid rgba(232, 121, 44, 0.35); border-radius:var(--radius-lg); padding:32px; max-width:920px; margin:0 auto; box-shadow:0 20px 60px rgba(0,0,0,0.6);">

  <!-- Cycle & Capacity Bar -->
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:14px; margin-bottom:22px;">
    <label style="font-weight:700; font-size:0.95rem; color:var(--text-main);">
      1. <?= $calcIsEl ? 'Επιλέξτε Χωρητικότητα Μελών:' : 'Select Your Pack Capacity:' ?>
    </label>
    <div style="display:inline-flex; background:#090b0e; border:1px solid rgba(255,255,255,0.12); border-radius:999px; padding:4px; gap:4px;" id="calcCycleSwitch">
      <button type="button" class="btn btn-sm btn-primary calc-cycle-btn" data-cycle="monthly" style="border-radius:999px; padding:6px 14px;">
        <?= $calcIsEl ? 'Μηνιαία' : 'Monthly' ?>
      </button>
      <button type="button" class="btn btn-sm btn-secondary calc-cycle-btn" data-cycle="annual" style="border-radius:999px; padding:6px 14px;">
        <?= $calcIsEl ? 'Ετήσια (-17%)' : 'Annual (2 mo free)' ?>
      </button>
    </div>
  </div>

  <!-- Base Tiers -->
  <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(160px, 1fr)); gap:10px; margin-bottom:28px;">
    <?php foreach ($calcPackages as $lp):
      $pName = $calcIsEl ? $lp['name_el'] : $lp['name_en'];
      $pEur  = rtrim(rtrim(number_format((float)$lp['monthly_eur'], 2, '.', ''), '0'), '.');
      $isSel = ($lp['slug'] === $calcDefaultPkg['slug']);
      $modsJson = json_encode($lp['included_modules'] ?? ['core']);
    ?>
      <button type="button"
              class="btn btn-outline tier-select-btn <?= $isSel ? 'active' : '' ?>"
              data-slug="<?= htmlspecialchars($lp['slug']) ?>"
              data-monthly="<?= (float)$lp['monthly_eur'] ?>"
              data-annual="<?= (float)$lp['annual_eur'] ?>"
              data-included="<?= htmlspecialchars($modsJson ?: '["core"]') ?>"
              onclick="selectStackTier(this)">
        <?= htmlspecialchars($pName) ?> (€<?= $pEur ?>)
      </button>
    <?php endforeach; ?>
  </div>

  <!-- Add-On Modules -->
  <div style="margin-bottom:28px;">
    <label style="font-weight:700; font-size:0.95rem; color:var(--text-main); display:block; margin-bottom:12px;">
      2. <?= $calcIsEl ? 'Ενεργοποιήστε Πρόσθετα Υποσυστήματα:' : 'Toggle Specialized Club Modules:' ?>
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
  var state = {
    slug: <?= json_encode((string)$calcDefaultPkg['slug']) ?>,
    monthly: <?= json_encode((float)$calcDefaultPkg['monthly_eur']) ?>,
    annual: <?= json_encode((float)$calcDefaultPkg['annual_eur']) ?>,
    included: <?= json_encode($calcDefaultPkg['included_modules'] ?? ['core']) ?>,
    cycle: 'monthly'
  };

  function hasIncluded(modKey) {
    if (state.included.indexOf(modKey) !== -1) return true;
    if (modKey === 'radar' && state.included.indexOf('live_radar') !== -1) return true;
    return false;
  }

  window.selectStackTier = function(btn) {
    state.slug = btn.getAttribute('data-slug') || 'cruiser';
    state.monthly = parseFloat(btn.getAttribute('data-monthly') || '39');
    state.annual = parseFloat(btn.getAttribute('data-annual') || String(state.monthly * 10));
    try { state.included = JSON.parse(btn.getAttribute('data-included') || '["core"]'); } catch (e) { state.included = ['core']; }
    document.querySelectorAll('#stackCalculatorBox .tier-select-btn').forEach(function(b) { b.classList.remove('active'); });
    btn.classList.add('active');
    syncCheckboxesAndTotal();
  };

  document.querySelectorAll('#calcCycleSwitch .calc-cycle-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
      state.cycle = btn.getAttribute('data-cycle') === 'annual' ? 'annual' : 'monthly';
      document.querySelectorAll('#calcCycleSwitch .calc-cycle-btn').forEach(function(b) {
        var active = (b.getAttribute('data-cycle') === state.cycle);
        b.classList.toggle('btn-primary', active);
        b.classList.toggle('btn-secondary', !active);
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
      var bundled = hasIncluded(modKey);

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

    var cycleLabel = document.getElementById('calcCycleLabel');
    var displayEl  = document.getElementById('calcStackDisplay');
    var noteEl     = document.getElementById('calcBreakdownNote');
    var launchBtn  = document.getElementById('btnLaunchCustomStack');

    if (state.cycle === 'annual') {
      var annualTotal = state.annual + (addonExtraMonthly * 10);
      var equivMo = annualTotal / 12;
      if (cycleLabel) cycleLabel.textContent = isEl ? 'Υπολογισμένο Ετήσιο Σύνολο (2 Μήνες Δώρο)' : 'Calculated Annual Investment (2 Months Free)';
      if (displayEl) displayEl.innerHTML = '€' + equivMo.toFixed(2) + ' <span style="font-size:1rem; color:var(--text-muted); font-weight:500;">/ ' + (isEl ? 'μήνα' : 'mo') + ' (€' + annualTotal.toFixed(0) + '/' + (isEl ? 'έτος' : 'yr') + ')</span>';
    } else {
      var monthlyTotal = state.monthly + addonExtraMonthly;
      if (cycleLabel) cycleLabel.textContent = isEl ? 'Υπολογισμένο Μηνιαίο Σύνολο' : 'Calculated Monthly Investment';
      if (displayEl) displayEl.innerHTML = '€' + monthlyTotal.toFixed(2) + ' <span style="font-size:1rem; color:var(--text-muted); font-weight:500;">/ ' + (isEl ? 'μήνα' : 'month') + '</span>';
    }

    if (noteEl) {
      noteEl.textContent = addonExtraMonthly > 0
        ? (isEl ? 'Βασικό πακέτο + ' + activeNames.length + ' επιπλέον add-on(s)' : 'Base tier + ' + activeNames.length + ' extra add-on(s)')
        : (isEl ? 'Όλα τα επιλεγμένα καλύπτονται από το πακέτο βάσης' : 'Selected capabilities covered by base tier');
    }

    if (launchBtn) {
      launchBtn.setAttribute('data-plan', state.slug);
    }
    if (typeof customStackState !== 'undefined' && customStackState.modules) {
      customStackState.basePlan = state.slug;
      customStackState.modules.clear();
      activeNames.forEach(function(k) {
        customStackState.modules.add(k === 'radar' ? 'live_radar' : k);
      });
      var modalCycle = document.getElementById('modalCycleSelect');
      if (modalCycle) modalCycle.value = state.cycle;
    }
  }

  window.recalcStackTotal = syncCheckboxesAndTotal;
  document.addEventListener('DOMContentLoaded', syncCheckboxesAndTotal);
  syncCheckboxesAndTotal();
})();
</script>
