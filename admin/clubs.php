<?php
/**
 * EasyRide Clubs SaaS — Club Customers & Modular Licensing
 * Pure PHP & Native MySQL
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$packages = saas_get_packages(false);
$gpsTiers = saas_get_gps_tiers(false);
$tenants  = $db->query("SELECT * FROM saas_tenants ORDER BY id DESC")->fetchAll();

$totalClubs = count($tenants);
$activeClubs = 0;
$graceClubs = 0;
$suspendedClubs = 0;
foreach ($tenants as $t) {
    if ($t['status'] === 'active') $activeClubs++;
    if ($t['status'] === 'grace_period') $graceClubs++;
    if ($t['status'] === 'suspended') $suspendedClubs++;
}

$pageTitle = 'Club Customers';
$pageSubtitle = 'Directory, modular add-on licensing, status controls & Road Captain impersonation';
$activeNav = 'clubs';

require __DIR__ . '/includes/layout_start.php';
?>

<div class="kpi-grid" style="grid-template-columns:repeat(auto-fit, minmax(180px, 1fr));">
  <div class="kpi-card">
    <div class="kpi-label">Total Clubs</div>
    <div class="kpi-val" style="color:var(--text-main);"><?= $totalClubs ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Active</div>
    <div class="kpi-val" style="color:var(--success);"><?= $activeClubs ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">In Grace Period</div>
    <div class="kpi-val" style="color:var(--warning);"><?= $graceClubs ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Suspended</div>
    <div class="kpi-val" style="color:var(--danger);"><?= $suspendedClubs ?></div>
  </div>
</div>

<!-- Tenants Management Table -->
<section class="data-card" id="tenants">
  <div class="data-header" style="flex-wrap:wrap; gap:12px;">
    <div>
      <div class="data-title">🏍️ Club Customers Directory &amp; Modular Licensing</div>
      <span style="font-size:0.8rem; color:var(--text-dim);">Edit customer packages, toggle plugins, impersonate, or provision new clubs</span>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
      <input type="text" id="tenantSearchInput" placeholder="Search club, slug or email..." style="background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:7px 12px; border-radius:6px; font-size:0.82rem;">
      <select id="tenantStatusFilter" style="background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:7px 10px; border-radius:6px; font-size:0.82rem;">
        <option value="">All Statuses</option>
        <option value="active">Active</option>
        <option value="grace_period">Grace Period</option>
        <option value="suspended">Suspended</option>
        <option value="archived">Archived</option>
      </select>
      <button type="button" class="btn-admin btn-admin-primary" onclick="openCreateTenantModal()">+ New Customer Club</button>
    </div>
  </div>

  <div class="table-wrap">
    <table class="custom-table">
      <thead>
        <tr>
          <th>Club Name</th>
          <th>Club URL</th>
          <th>Plan Tier</th>
          <th>Active Modular Add-ons (Click to Toggle)</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($tenants)): ?>
          <tr><td colspan="6" style="text-align:center; color:var(--text-dim); padding:24px;">No club customers found yet.</td></tr>
        <?php else: ?>
          <?php foreach ($tenants as $t):
            $mods = json_decode($t['modules'] ?: '[]', true) ?: [];
            $statusClass = 'badge-active';
            if ($t['status'] === 'grace_period') $statusClass = 'badge-grace';
            if ($t['status'] === 'suspended') $statusClass = 'badge-suspended';
          ?>
          <tr id="tenantRow-<?= (int)$t['id'] ?>" class="tenant-row"
              data-search="<?= htmlspecialchars(strtolower($t['club_name'] . ' ' . $t['slug'] . ' ' . $t['admin_email'])) ?>"
              data-status="<?= htmlspecialchars($t['status']) ?>">
            <td>
              <strong><?= htmlspecialchars($t['club_name']) ?></strong><br>
              <span style="font-size:0.75rem; color:var(--text-dim);"><?= htmlspecialchars($t['admin_email']) ?></span>
            </td>
            <td>
              <code><?= htmlspecialchars(saas_club_display_url($t['slug'])) ?></code>
            </td>
            <td>
              <span style="text-transform:capitalize; font-weight:600; color:var(--text-main);"><?= htmlspecialchars($t['plan_id']) ?></span>
              <div style="font-size:0.75rem; color:var(--text-dim);"><?= (int)$t['max_members'] ?> active members max</div>
              <div style="font-size:0.74rem; color:<?= !empty($t['max_radar_riders']) ? '#38bdf8' : '#64748b' ?>;">
                <?= !empty($t['max_radar_riders']) ? ('📡 ' . (int)$t['max_radar_riders'] . ' Live GPS slots') : '📡 GPS Off' ?>
              </div>
            </td>
            <td>
              <div style="display:flex; flex-wrap:wrap; gap:4px;">
                <span class="module-tag-btn active" style="cursor:default;" title="Core Platform Included">Core</span>
                <button type="button" class="module-tag-btn <?= (in_array('radar', $mods) || in_array('live_radar', $mods)) ? 'active' : '' ?>"
                        onclick="toggleModule(<?= (int)$t['id'] ?>, 'radar', this)">
                  📡 Radar
                </button>
                <button type="button" class="module-tag-btn <?= in_array('academy', $mods) ? 'active' : '' ?>"
                        onclick="toggleModule(<?= (int)$t['id'] ?>, 'academy', this)">
                  🎓 Academy
                </button>
                <button type="button" class="module-tag-btn <?= in_array('treasury', $mods) ? 'active' : '' ?>"
                        onclick="toggleModule(<?= (int)$t['id'] ?>, 'treasury', this)">
                  💳 Treasury
                </button>
                <button type="button" class="module-tag-btn <?= in_array('inventory', $mods) ? 'active' : '' ?>"
                        onclick="toggleModule(<?= (int)$t['id'] ?>, 'inventory', this)">
                  📦 Inventory
                </button>
              </div>
            </td>
            <td>
              <span class="badge <?= $statusClass ?>" id="statusBadge-<?= (int)$t['id'] ?>">
                <?= htmlspecialchars($t['status']) ?>
              </span>
              <?php if ($t['status'] === 'grace_period'): ?>
                <div style="font-size:0.72rem; color:var(--warning); margin-top:4px;">
                  <?= (int)$t['grace_period_days'] ?>d grace limit
                </div>
              <?php endif; ?>
            </td>
            <td>
              <div style="display:flex; flex-wrap:wrap; gap:5px; align-items:center;">
                <button type="button" class="btn-admin" style="background:rgba(99,102,241,0.15); border-color:#6366f1; color:#a5b4fc; font-weight:600; padding:4px 8px;" onclick="loginAsPresident(<?= (int)$t['id'] ?>, '<?= htmlspecialchars(addslashes($t['club_name'])) ?>')" title="One-Click Impersonation Login as Road Captain">
                  🔑 Login as President
                </button>
                <a href="<?= htmlspecialchars(saas_club_href($t['slug'])) ?>" target="_blank" class="btn-admin" style="padding:4px 8px; text-decoration:none;" title="Open Club Runtime Instance">
                  👁️ Portal
                </a>
                <button type="button" class="btn-admin" style="padding:4px 8px;" onclick='openEditTenantModal(<?= json_encode($t, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Edit Customer &amp; Package">
                  ✏️ Edit
                </button>
                <button type="button" class="btn-admin" style="padding:4px 8px; color:#f87171;" onclick="deleteTenant(<?= (int)$t['id'] ?>, '<?= htmlspecialchars(addslashes($t['club_name'])) ?>')" title="Remove Customer">
                  🗑️
                </button>
                <?php if ($t['status'] === 'grace_period'): ?>
                  <button type="button" class="btn-admin" style="padding:4px 8px;" onclick="extendGrace(<?= (int)$t['id'] ?>)">+7d</button>
                  <button type="button" class="btn-admin btn-admin-primary" style="padding:4px 8px;" onclick="setStatus(<?= (int)$t['id'] ?>, 'active')">Restore</button>
                <?php elseif ($t['status'] === 'suspended'): ?>
                  <button type="button" class="btn-admin btn-admin-primary" style="padding:4px 8px;" onclick="setStatus(<?= (int)$t['id'] ?>, 'active')">Unsuspend</button>
                <?php else: ?>
                  <button type="button" class="btn-admin" style="padding:4px 8px;" onclick="setStatus(<?= (int)$t['id'] ?>, 'grace_period')" title="Simulate Failed Payment">Test Grace</button>
                  <button type="button" class="btn-admin" style="padding:4px 8px;" onclick="setStatus(<?= (int)$t['id'] ?>, 'suspended')">Lock</button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Create Customer Club Modal -->
<div id="createTenantModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.82); z-index:99999; align-items:center; justify-content:center; padding:20px;">
  <div style="background:#151922; border:1px solid rgba(245,158,11,0.35); border-radius:16px; width:100%; max-width:480px; padding:24px;">
    <h3 style="margin:0 0 14px; color:#f2b134; font-family:'Outfit',sans-serif;">Provision New Customer Club</h3>
    <div style="display:grid; gap:10px; margin-bottom:16px;">
      <div><label style="font-size:0.75rem; color:#94a3b8;">Club Name</label><input id="newTenantName" placeholder="Crete Riders MC" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Folder Slug (<?= htmlspecialchars(SAAS_ROOT_DOMAIN) ?>/...)</label><input id="newTenantSlug" placeholder="creteriders" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Admin Email</label><input id="newTenantEmail" type="email" placeholder="captain@creteriders.gr" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
        <div>
          <label style="font-size:0.75rem; color:#94a3b8;">Member Package</label>
          <select id="newTenantPlan" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
            <?php foreach ($packages as $pkg): ?>
              <option value="<?= htmlspecialchars($pkg['slug']) ?>"><?= htmlspecialchars($pkg['name_en']) ?> (€<?= number_format($pkg['monthly_eur'], 0) ?>/mo)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label style="font-size:0.75rem; color:#94a3b8;">Max Members Override (Optional)</label>
          <input id="newTenantMaxMembers" type="number" min="0" placeholder="Auto from package" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
        </div>
      </div>
      <div>
        <label style="font-size:0.75rem; color:#94a3b8;">Live GPS Tier (Operations)</label>
        <select id="newTenantGpsTier" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
          <option value="">Off (Static GPX Only — €0)</option>
          <?php foreach ($gpsTiers as $gt): ?>
            <option value="<?= htmlspecialchars($gt['slug']) ?>"><?= htmlspecialchars($gt['name_en']) ?> (<?= (int)$gt['max_radar_riders'] ?> GPS — +€<?= number_format($gt['monthly_eur'], 0) ?>/mo)</option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div style="display:flex; justify-content:flex-end; gap:10px;">
      <button type="button" class="btn-admin" onclick="document.getElementById('createTenantModal').style.display='none'">Cancel</button>
      <button type="button" class="btn-admin btn-admin-primary" onclick="submitCreateTenant()">⚡ Provision Club</button>
    </div>
  </div>
</div>

<!-- Edit Customer Modal -->
<div id="editTenantModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.82); z-index:99999; align-items:center; justify-content:center; padding:20px;">
  <div style="background:#151922; border:1px solid rgba(245,158,11,0.35); border-radius:16px; width:100%; max-width:520px; padding:24px;">
    <h3 style="margin:0 0 14px; color:#f2b134; font-family:'Outfit',sans-serif;">Edit Customer Club</h3>
    <input type="hidden" id="editTenantId">
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:16px;">
      <div><label style="font-size:0.75rem; color:#94a3b8;">Club Name</label><input id="editTenantName" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Admin Email</label><input id="editTenantEmail" type="email" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div>
        <label style="font-size:0.75rem; color:#94a3b8;">Member Package</label>
        <select id="editTenantPlan" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
          <?php foreach ($packages as $pkg): ?>
            <option value="<?= htmlspecialchars($pkg['slug']) ?>"><?= htmlspecialchars($pkg['name_en']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Max Active Members</label><input id="editTenantMaxMembers" type="number" min="1" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div>
        <label style="font-size:0.75rem; color:#94a3b8;">Live GPS Tier</label>
        <select id="editTenantGpsTier" onchange="if(this.value && this.value!=='custom'){var o=this.selectedOptions[0];document.getElementById('editTenantMaxRadar').value=o.dataset.max||'0';}else if(!this.value){document.getElementById('editTenantMaxRadar').value='0';}" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
          <option value="" data-max="0">GPS Off (0 slots)</option>
          <?php foreach ($gpsTiers as $gt): ?>
            <option value="<?= htmlspecialchars($gt['slug']) ?>" data-max="<?= (int)$gt['max_radar_riders'] ?>"><?= htmlspecialchars($gt['name_en']) ?> (<?= (int)$gt['max_radar_riders'] ?>)</option>
          <?php endforeach; ?>
          <option value="custom">Custom Slot Count</option>
        </select>
      </div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Max Live GPS Slots</label><input id="editTenantMaxRadar" type="number" min="0" value="0" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div>
        <label style="font-size:0.75rem; color:#94a3b8;">Status</label>
        <select id="editTenantStatus" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
          <option value="active">Active</option>
          <option value="grace_period">Grace Period</option>
          <option value="suspended">Suspended</option>
          <option value="archived">Archived</option>
        </select>
      </div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Grace Days</label><input id="editTenantGrace" type="number" min="1" max="90" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
    </div>
    <div style="margin-bottom:16px;"><label style="font-size:0.75rem; color:#94a3b8;">Custom White-Label Domain (Optional)</label><input id="editTenantCustomDomain" placeholder="riders.myclub.gr" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
    <div style="display:flex; justify-content:flex-end; gap:10px;">
      <button type="button" class="btn-admin" onclick="document.getElementById('editTenantModal').style.display='none'">Cancel</button>
      <button type="button" class="btn-admin btn-admin-primary" onclick="submitEditTenant()">💾 Save Customer</button>
    </div>
  </div>
</div>

<!-- Delete / Purge Customer Modal -->
<div id="deleteTenantModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.84); z-index:99999; align-items:center; justify-content:center; padding:20px;">
  <div style="background:#151922; border:1px solid rgba(239,68,68,0.45); border-radius:16px; width:100%; max-width:500px; padding:24px;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
      <h3 style="margin:0; color:#f87171; font-family:'Outfit',sans-serif;">Remove Club Customer</h3>
      <button type="button" onclick="document.getElementById('deleteTenantModal').style.display='none'" style="background:none; border:none; color:#94a3b8; font-size:1.5rem; cursor:pointer;">&times;</button>
    </div>
    <input type="hidden" id="delTenantId" value="0">
    <p style="font-size:0.88rem; color:var(--text-main); margin:0 0 14px; line-height:1.5;">
      Choose how to remove <strong id="delTenantName" style="color:var(--accent-amber);">Club</strong>. Paid invoice records stay safely preserved for accounting either way.
    </p>
    <div style="display:grid; gap:10px; margin-bottom:16px;">
      <div style="background:#0c0e14; border:1px solid rgba(255,255,255,0.1); border-radius:10px; padding:12px 14px;">
        <strong style="color:#fff; font-size:0.86rem;">Option A — Unlink Only (Keep Database &amp; Files)</strong>
        <div style="font-size:0.78rem; color:var(--text-dim); margin-top:3px;">Takes the club portal offline, while keeping its database tables and uploaded files intact for archival recovery.</div>
      </div>
      <div style="background:rgba(239,68,68,0.08); border:1px solid rgba(239,68,68,0.35); border-radius:10px; padding:12px 14px;">
        <strong style="color:#fca5a5; font-size:0.86rem;">Option B — Full Purge &amp; Recycle DB Slot</strong>
        <div style="font-size:0.78rem; color:#fecaca; margin-top:3px;">Drops all club tables (or dedicated DB), deletes uploaded club files, and returns any Hostinger DB Pool slot back to <code>AVAILABLE</code> for the next customer.</div>
      </div>
    </div>
    <div style="display:flex; justify-content:flex-end; gap:10px; flex-wrap:wrap;">
      <button type="button" class="btn-admin" onclick="document.getElementById('deleteTenantModal').style.display='none'">Cancel</button>
      <button type="button" class="btn-admin" onclick="confirmDeleteTenant(false)">Unlink Only (Keep DB)</button>
      <button type="button" class="btn-admin" style="background:#dc2626; border-color:#b91c1c; color:#fff; font-weight:700;" onclick="confirmDeleteTenant(true)">🗑️ Full Purge &amp; Recycle DB</button>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
