<?php
/**
 * EasyRide Clubs SaaS — Packages, Live GPS Tiers, Member Scale & Plugin Add-Ons Catalog
 * Pure PHP & Native MySQL
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$packages    = saas_get_packages(false);
$gpsTiers    = saas_get_gps_tiers(false);
$addons      = saas_get_addons(false);
$memberScale = saas_get_member_scale_config();

$pageTitle = 'Packages & Catalog';
$pageSubtitle = 'Manage member tiers, Live GPS convoy slots, capacity slider pricing & plugin modules';
$activeNav = 'catalog';
$sectionPills = [
    ['href' => '#packages-mgr', 'icon' => '📦', 'label' => 'Member Packages (' . count($packages) . ')'],
    ['href' => '#gps-tiers',    'icon' => '📡', 'label' => 'Live GPS Tiers (' . count($gpsTiers) . ')'],
    ['href' => '#member-scale', 'icon' => '🎚️', 'label' => 'Capacity Scale Slider'],
    ['href' => '#addons-mgr',   'icon' => '🧩', 'label' => 'Plugin Add-Ons (' . count($addons) . ')'],
];

require __DIR__ . '/includes/layout_start.php';
?>

<!-- Packages & Add-On Plugins Manager -->
<section class="data-card" id="packages-mgr" style="margin-bottom:28px;">
  <div class="data-header">
    <div>
      <div class="data-title">📦 Member Packages &amp; Plan Tiers</div>
      <div style="font-size:0.8rem; color:var(--text-dim);">Live catalog rendered on the public Portal, Checkout Modal, and Club Billing.</div>
    </div>
    <div style="display:flex; gap:10px; flex-wrap:wrap;">
      <button type="button" class="btn-admin btn-admin-primary" onclick="openPackageModal()">+ New Member Package</button>
      <button type="button" class="btn-admin" onclick="openGpsTierModal()">+ New Live GPS Tier</button>
      <button type="button" class="btn-admin" onclick="openAddonModal()">+ New Plugin Add-On</button>
    </div>
  </div>

  <div class="table-wrap">
    <table class="custom-table">
      <thead>
        <tr>
          <th>Order</th>
          <th>Slug</th>
          <th>Package Name (EN / EL)</th>
          <th>Max Members</th>
          <th>Monthly / Annual</th>
          <th>Included Modules</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($packages as $pkg): ?>
          <tr>
            <td><?= (int)$pkg['sort_order'] ?></td>
            <td><code><?= htmlspecialchars($pkg['slug']) ?></code></td>
            <td>
              <strong><?= htmlspecialchars($pkg['name_en']) ?></strong>
              <?php if ($pkg['is_popular']): ?><span class="badge badge-active" style="margin-left:4px;">Popular</span><?php endif; ?><br>
              <span style="font-size:0.75rem; color:var(--text-dim);"><?= htmlspecialchars($pkg['name_el']) ?></span>
            </td>
            <td><strong><?= $pkg['max_members'] >= 9999 ? 'Unlimited' : (int)$pkg['max_members'] ?></strong></td>
            <td>
              <strong style="color:var(--accent-amber);">€<?= number_format($pkg['monthly_eur'], 2) ?></strong>/mo<br>
              <span style="font-size:0.75rem; color:var(--text-dim);">€<?= number_format($pkg['annual_eur'], 2) ?>/yr</span>
            </td>
            <td style="font-size:0.76rem;"><code><?= htmlspecialchars(implode(', ', $pkg['included_modules'])) ?></code></td>
            <td><span class="badge <?= $pkg['is_active'] ? 'badge-active' : 'badge-suspended' ?>"><?= $pkg['is_active'] ? 'Active' : 'Hidden' ?></span></td>
            <td>
              <div style="display:flex; gap:6px;">
                <button type="button" class="btn-admin" style="padding:4px 8px;" onclick='openPackageModal(<?= json_encode($pkg, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>✏️ Edit</button>
                <button type="button" class="btn-admin" style="padding:4px 8px; color:#f87171;" onclick="deletePackage(<?= (int)$pkg['id'] ?>, '<?= htmlspecialchars(addslashes($pkg['name_en'])) ?>')">🗑️</button>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Live GPS Radar Tiers -->
<section class="data-card" id="gps-tiers" style="margin-bottom:28px;">
  <div class="data-header">
    <div>
      <div class="data-title">📡 Live GPS Radar Tiers (Convoy &amp; Operations Slots)</div>
      <div style="font-size:0.8rem; color:var(--text-dim);">Shared concurrent live riders across active same-day rides per club (5 / 10 / 15 / 20 / 30).</div>
    </div>
    <button type="button" class="btn-admin btn-admin-primary" onclick="openGpsTierModal()">+ New Live GPS Tier</button>
  </div>
  <div class="table-wrap">
    <table class="custom-table">
      <thead>
        <tr>
          <th>Order</th>
          <th>Slug</th>
          <th>GPS Tier Name (EN / EL)</th>
          <th>Max Live GPS Riders</th>
          <th>Monthly / Annual</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($gpsTiers as $gt): ?>
          <tr>
            <td><?= (int)$gt['sort_order'] ?></td>
            <td><code><?= htmlspecialchars($gt['slug']) ?></code></td>
            <td>
              <strong><?= htmlspecialchars($gt['name_en']) ?></strong><br>
              <span style="font-size:0.75rem; color:var(--text-dim);"><?= htmlspecialchars($gt['name_el']) ?></span>
            </td>
            <td><strong style="color:#38bdf8;"><?= (int)$gt['max_radar_riders'] ?> GPS slots</strong></td>
            <td>
              <strong style="color:var(--accent-amber);">+€<?= number_format($gt['monthly_eur'], 2) ?></strong>/mo<br>
              <span style="font-size:0.75rem; color:var(--text-dim);">+€<?= number_format($gt['annual_eur'], 2) ?>/yr</span>
            </td>
            <td><span class="badge <?= $gt['is_active'] ? 'badge-active' : 'badge-suspended' ?>"><?= $gt['is_active'] ? 'Active' : 'Hidden' ?></span></td>
            <td>
              <div style="display:flex; gap:6px;">
                <button type="button" class="btn-admin" style="padding:4px 8px;" onclick='openGpsTierModal(<?= json_encode($gt, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>✏️ Edit</button>
                <button type="button" class="btn-admin" style="padding:4px 8px; color:#f87171;" onclick="deleteGpsTier(<?= (int)$gt['id'] ?>, '<?= htmlspecialchars(addslashes($gt['name_en'])) ?>')">🗑️</button>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Member Capacity Scale Slider -->
<section class="data-card" id="member-scale" style="margin-bottom:28px;">
  <div class="data-header">
    <div>
      <div class="data-title">🎚️ Member Capacity Scale Slider (500 &rarr; 3,000+ Active Members)</div>
      <div style="font-size:0.8rem; color:var(--text-dim);">Incremental capacity pricing steps displayed on the interactive public pricing calculator.</div>
    </div>
    <button type="button" class="btn-admin btn-admin-primary" onclick="saveMemberScaleForm()">💾 Save Scale Settings</button>
  </div>
  <div style="padding:22px; display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:14px; align-items:end;">
    <div>
      <label style="font-size:0.75rem; color:#94a3b8; display:block; margin-bottom:5px;">Base Tier Slug</label>
      <select id="scaleBaseSlug" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:9px; border-radius:6px; font-size:0.84rem;">
        <?php foreach ($packages as $pkg): ?>
          <option value="<?= htmlspecialchars($pkg['slug']) ?>" <?= $pkg['slug'] === $memberScale['base_slug'] ? 'selected' : '' ?>><?= htmlspecialchars($pkg['name_en']) ?> (<?= (int)$pkg['max_members'] ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label style="font-size:0.75rem; color:#94a3b8; display:block; margin-bottom:5px;">Scale Starts At</label>
      <input id="scaleMinMembers" type="number" min="100" value="<?= (int)$memberScale['min_members'] ?>" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:9px; border-radius:6px; font-size:0.84rem;">
    </div>
    <div>
      <label style="font-size:0.75rem; color:#94a3b8; display:block; margin-bottom:5px;">Max Slider Members</label>
      <input id="scaleMaxMembers" type="number" min="500" max="10000" value="<?= (int)$memberScale['max_members'] ?>" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:9px; border-radius:6px; font-size:0.84rem;">
    </div>
    <div>
      <label style="font-size:0.75rem; color:#94a3b8; display:block; margin-bottom:5px;">Step (Members)</label>
      <input id="scaleStepMembers" type="number" min="50" value="<?= (int)$memberScale['step_members'] ?>" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:9px; border-radius:6px; font-size:0.84rem;">
    </div>
    <div>
      <label style="font-size:0.75rem; color:#94a3b8; display:block; margin-bottom:5px;">+EUR / Month per Step</label>
      <input id="scaleStepEur" type="number" step="0.5" min="0" value="<?= htmlspecialchars((string)$memberScale['step_monthly_eur']) ?>" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:9px; border-radius:6px; font-size:0.84rem;">
    </div>
    <div style="display:flex; align-items:center; padding:8px 0;">
      <label style="font-size:0.84rem; color:#cbd5e1; white-space:nowrap;"><input type="checkbox" id="scaleEnabled" <?= $memberScale['enabled'] ? 'checked' : '' ?>> Slider Enabled</label>
    </div>
  </div>
</section>

<!-- Plugin Add-Ons -->
<section class="data-card" id="addons-mgr">
  <div class="data-header">
    <div>
      <div class="data-title">🧩 Plugin Add-Ons (Optional Paid Modules)</div>
      <div style="font-size:0.8rem; color:var(--text-dim);">Optional feature modules clubs can attach to any plan.</div>
    </div>
    <button type="button" class="btn-admin btn-admin-primary" onclick="openAddonModal()">+ New Plugin Add-On</button>
  </div>
  <div class="table-wrap">
    <table class="custom-table">
      <thead>
        <tr>
          <th>Order</th>
          <th>Module Key</th>
          <th>Plugin Name (EN / EL)</th>
          <th>Monthly Price</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($addons as $ad): ?>
          <tr>
            <td><?= (int)$ad['sort_order'] ?></td>
            <td><code><?= htmlspecialchars($ad['module_key']) ?></code></td>
            <td>
              <strong><?= htmlspecialchars($ad['icon'] . ' ' . $ad['name_en']) ?></strong><br>
              <span style="font-size:0.75rem; color:var(--text-dim);"><?= htmlspecialchars($ad['name_el']) ?></span>
            </td>
            <td><strong style="color:var(--success);">+€<?= number_format($ad['monthly_eur'], 2) ?></strong>/mo</td>
            <td><span class="badge <?= $ad['is_active'] ? 'badge-active' : 'badge-suspended' ?>"><?= $ad['is_active'] ? 'Active' : 'Hidden' ?></span></td>
            <td>
              <div style="display:flex; gap:6px;">
                <button type="button" class="btn-admin" style="padding:4px 8px;" onclick='openAddonModal(<?= json_encode($ad, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>✏️ Edit</button>
                <button type="button" class="btn-admin" style="padding:4px 8px; color:#f87171;" onclick="deleteAddon(<?= (int)$ad['id'] ?>, '<?= htmlspecialchars(addslashes($ad['name_en'])) ?>')">🗑️</button>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Package CRUD Modal -->
<div id="packageModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.82); z-index:99999; align-items:center; justify-content:center; padding:20px;">
  <div style="background:#151922; border:1px solid rgba(245,158,11,0.35); border-radius:16px; width:100%; max-width:620px; padding:24px; max-height:90vh; overflow-y:auto;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
      <h3 id="pkgModalTitle" style="margin:0; color:#f2b134; font-family:'Outfit',sans-serif;">Member Package</h3>
      <button type="button" onclick="document.getElementById('packageModal').style.display='none'" style="background:none; border:none; color:#94a3b8; font-size:1.5rem; cursor:pointer;">&times;</button>
    </div>
    <input type="hidden" id="pkgId" value="0">
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:12px;">
      <div><label style="font-size:0.75rem; color:#94a3b8;">Slug</label><input id="pkgSlug" placeholder="crete-75" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Max Members</label><input id="pkgMaxMembers" type="number" min="1" value="50" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Name (EN)</label><input id="pkgNameEn" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Name (EL)</label><input id="pkgNameEl" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Monthly EUR</label><input id="pkgMonthlyEur" type="number" step="0.01" min="0" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Annual EUR</label><input id="pkgAnnualEur" type="number" step="0.01" min="0" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Badge (EN)</label><input id="pkgBadgeEn" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Badge (EL)</label><input id="pkgBadgeEl" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Description (EN)</label><input id="pkgDescEn" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Description (EL)</label><input id="pkgDescEl" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Sort Order</label><input id="pkgSortOrder" type="number" value="35" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div style="display:flex; gap:14px; align-items:center; padding-top:16px;">
        <label style="font-size:0.82rem;"><input type="checkbox" id="pkgIsPopular"> Popular</label>
        <label style="font-size:0.82rem;"><input type="checkbox" id="pkgIsActive" checked> Active</label>
      </div>
    </div>
    <div style="margin-bottom:16px;">
      <label style="font-size:0.75rem; color:#94a3b8; display:block; margin-bottom:6px;">Default Included Modules</label>
      <div style="display:flex; flex-wrap:wrap; gap:10px; font-size:0.82rem;">
        <label><input type="checkbox" class="pkg-mod-cb" value="core" checked> core</label>
        <label><input type="checkbox" class="pkg-mod-cb" value="live_radar"> live_radar</label>
        <label><input type="checkbox" class="pkg-mod-cb" value="treasury"> treasury</label>
        <label><input type="checkbox" class="pkg-mod-cb" value="academy"> academy</label>
        <label><input type="checkbox" class="pkg-mod-cb" value="inventory"> inventory</label>
        <label><input type="checkbox" class="pkg-mod-cb" value="domain"> domain</label>
      </div>
    </div>
    <div style="display:flex; justify-content:flex-end; gap:10px;">
      <button type="button" class="btn-admin" onclick="document.getElementById('packageModal').style.display='none'">Cancel</button>
      <button type="button" class="btn-admin btn-admin-primary" onclick="savePackageForm()">💾 Save Package</button>
    </div>
  </div>
</div>

<!-- Add-On Plugin CRUD Modal -->
<div id="addonModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.82); z-index:99999; align-items:center; justify-content:center; padding:20px;">
  <div style="background:#151922; border:1px solid rgba(245,158,11,0.35); border-radius:16px; width:100%; max-width:540px; padding:24px;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
      <h3 id="addonModalTitle" style="margin:0; color:#f2b134; font-family:'Outfit',sans-serif;">Plugin Add-On</h3>
      <button type="button" onclick="document.getElementById('addonModal').style.display='none'" style="background:none; border:none; color:#94a3b8; font-size:1.5rem; cursor:pointer;">&times;</button>
    </div>
    <input type="hidden" id="addonId" value="0">
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px;">
      <div><label style="font-size:0.75rem; color:#94a3b8;">Module Key</label><input id="addonKey" placeholder="gps_telemetry" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Icon Emoji</label><input id="addonIcon" value="🔌" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Name (EN)</label><input id="addonNameEn" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Name (EL)</label><input id="addonNameEl" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Desc (EN)</label><input id="addonDescEn" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Desc (EL)</label><input id="addonDescEl" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Monthly EUR</label><input id="addonMonthlyEur" type="number" step="0.01" min="0" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Sort Order</label><input id="addonSortOrder" type="number" value="30" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
    </div>
    <label style="font-size:0.84rem; display:block; margin-bottom:16px;"><input type="checkbox" id="addonIsActive" checked> Active &amp; Visible in Portal</label>
    <div style="display:flex; justify-content:flex-end; gap:10px;">
      <button type="button" class="btn-admin" onclick="document.getElementById('addonModal').style.display='none'">Cancel</button>
      <button type="button" class="btn-admin btn-admin-primary" onclick="saveAddonForm()">💾 Save Add-On</button>
    </div>
  </div>
</div>

<!-- Live GPS Tier CRUD Modal -->
<div id="gpsTierModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.82); z-index:99999; align-items:center; justify-content:center; padding:20px;">
  <div style="background:#151922; border:1px solid rgba(56,189,248,0.4); border-radius:16px; width:100%; max-width:560px; padding:24px; max-height:90vh; overflow-y:auto;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
      <h3 id="gpsModalTitle" style="margin:0; color:#38bdf8; font-family:'Outfit',sans-serif;">Live GPS Tier</h3>
      <button type="button" onclick="document.getElementById('gpsTierModal').style.display='none'" style="background:none; border:none; color:#94a3b8; font-size:1.5rem; cursor:pointer;">&times;</button>
    </div>
    <input type="hidden" id="gpsId" value="0">
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px;">
      <div><label style="font-size:0.75rem; color:#94a3b8;">Slug</label><input id="gpsSlug" placeholder="gps-20" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Max Live GPS Riders</label><input id="gpsMaxRadar" type="number" min="1" value="20" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Name (EN)</label><input id="gpsNameEn" placeholder="GPS 20 Slots" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Name (EL)</label><input id="gpsNameEl" placeholder="GPS 20 Θέσεις" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Desc (EN)</label><input id="gpsDescEn" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Desc (EL)</label><input id="gpsDescEl" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Monthly EUR</label><input id="gpsMonthlyEur" type="number" step="0.01" min="0" value="18" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Annual EUR</label><input id="gpsAnnualEur" type="number" step="0.01" min="0" value="180" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Sort Order</label><input id="gpsSortOrder" type="number" value="30" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div style="display:flex; align-items:center; padding-top:16px;"><label style="font-size:0.84rem;"><input type="checkbox" id="gpsIsActive" checked> Active &amp; Visible</label></div>
    </div>
    <div style="display:flex; justify-content:flex-end; gap:10px;">
      <button type="button" class="btn-admin" onclick="document.getElementById('gpsTierModal').style.display='none'">Cancel</button>
      <button type="button" class="btn-admin btn-admin-primary" onclick="saveGpsTierForm()">💾 Save GPS Tier</button>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
