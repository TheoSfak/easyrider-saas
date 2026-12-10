/**
 * EasyRide Clubs SaaS — Unified Superadmin Backoffice Interactions
 * Pure Vanilla JS (guarded per page so every category page runs cleanly)
 */

async function apiCall(payload) {
  const res = await fetch('api.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload)
  });
  return res.json();
}

// --- 1. Platform, Grace Period & Security Settings ---
document.getElementById('btnSavePlatformSettings')?.addEventListener('click', async () => {
  const retEnabledEl = document.getElementById('retentionEnabled');
  const retDaysEl = document.getElementById('retentionSuspendedDays');
  const retWarnEl = document.getElementById('retentionWarnDays');
  const payload = {
    action: 'update_platform_settings',
    app_root_domain: document.getElementById('platformRootDomain').value.trim(),
    grace_period_default_days: parseInt(document.getElementById('graceDaysInput').value, 10),
    admin_email: document.getElementById('platformAdminEmail').value.trim(),
    admin_new_password: document.getElementById('platformAdminPass').value
  };
  if (retEnabledEl) payload.auto_purge_enabled = retEnabledEl.checked ? 1 : 0;
  if (retDaysEl) payload.auto_purge_suspended_days = parseInt(retDaysEl.value, 10) || 90;
  if (retWarnEl) payload.auto_purge_warn_days = parseInt(retWarnEl.value, 10) || 0;
  try {
    const data = await apiCall(payload);
    if (data.status === 'success') {
      alert('✓ ' + data.message);
      location.reload();
    } else {
      alert('Error: ' + data.message);
    }
  } catch (err) {
    alert('Network error: ' + err.message);
  }
});

// --- 2. Club Customers (Tenants) Directory ---
function filterTenantsTable() {
  const searchEl = document.getElementById('tenantSearchInput');
  const filterEl = document.getElementById('tenantStatusFilter');
  if (!searchEl || !filterEl) return;
  const q = (searchEl.value || '').trim().toLowerCase();
  const st = filterEl.value;
  document.querySelectorAll('.tenant-row').forEach((row) => {
    const matchQ = !q || (row.dataset.search || '').includes(q);
    const matchSt = !st || row.dataset.status === st;
    row.style.display = (matchQ && matchSt) ? '' : 'none';
  });
}
document.getElementById('tenantSearchInput')?.addEventListener('input', filterTenantsTable);
document.getElementById('tenantStatusFilter')?.addEventListener('change', filterTenantsTable);

async function toggleModule(tenantId, moduleName, btnEl) {
  try {
    const data = await apiCall({ action: 'toggle_tenant_module', tenant_id: tenantId, module: moduleName });
    if (data.status === 'success') {
      btnEl.classList.toggle('active', !!data.is_active);
    } else {
      alert('Error: ' + data.message);
    }
  } catch (err) {
    alert('Failed to toggle module: ' + err.message);
  }
}

async function setStatus(tenantId, newStatus) {
  if (!confirm(`Are you sure you want to change tenant status to ${newStatus.toUpperCase()}?`)) return;
  try {
    const data = await apiCall({ action: 'update_tenant_status', tenant_id: tenantId, status: newStatus });
    if (data.status === 'success') location.reload();
    else alert('Error: ' + data.message);
  } catch (err) {
    alert('Error: ' + err.message);
  }
}

async function extendGrace(tenantId) {
  try {
    const data = await apiCall({ action: 'extend_grace', tenant_id: tenantId });
    if (data.status === 'success') {
      alert(data.message);
      location.reload();
    } else {
      alert('Error: ' + data.message);
    }
  } catch (err) {
    alert('Error: ' + err.message);
  }
}

async function loginAsPresident(tenantId, clubName) {
  if (!confirm(`Impersonate Road Captain / President for "${clubName}"?\n\nYou will be logged into the club runtime instance with full administrative rights.`)) {
    return;
  }
  try {
    const data = await apiCall({ action: 'generate_magic_token', tenant_id: tenantId });
    if (data.status === 'success' && data.magic_url) {
      window.open(data.magic_url, '_blank');
    } else {
      alert('Magic Login Error: ' + (data.message || 'Unknown error'));
    }
  } catch (err) {
    alert('Failed to generate impersonation token: ' + err.message);
  }
}

function openCreateTenantModal() {
  const modal = document.getElementById('createTenantModal');
  if (modal) modal.style.display = 'flex';
}

async function submitCreateTenant() {
  const data = await apiCall({
    action: 'create_tenant',
    club_name: document.getElementById('newTenantName').value.trim(),
    slug: document.getElementById('newTenantSlug').value.trim(),
    admin_email: document.getElementById('newTenantEmail').value.trim(),
    plan_id: document.getElementById('newTenantPlan').value,
    max_members: parseInt(document.getElementById('newTenantMaxMembers').value || '0', 10),
    radar_tier_slug: document.getElementById('newTenantGpsTier').value
  });
  if (data.status === 'success') {
    alert('✓ ' + data.message + '\nTemp Password: ' + (data.data?.admin_temp_pass || ''));
    location.reload();
  } else {
    alert('Error: ' + data.message);
  }
}

function openEditTenantModal(t) {
  document.getElementById('editTenantId').value = t.id;
  document.getElementById('editTenantName').value = t.club_name;
  document.getElementById('editTenantEmail').value = t.admin_email;
  document.getElementById('editTenantPlan').value = t.plan_id;
  document.getElementById('editTenantMaxMembers').value = t.max_members;
  document.getElementById('editTenantGpsTier').value = t.radar_tier_slug || (t.max_radar_riders > 0 ? 'custom' : '');
  document.getElementById('editTenantMaxRadar').value = t.max_radar_riders || 0;
  document.getElementById('editTenantCustomDomain').value = t.custom_domain || '';
  document.getElementById('editTenantStatus').value = t.status;
  document.getElementById('editTenantGrace').value = t.grace_period_days || 14;
  document.getElementById('editTenantModal').style.display = 'flex';
}

async function submitEditTenant() {
  const tierSel = document.getElementById('editTenantGpsTier').value;
  const data = await apiCall({
    action: 'update_tenant',
    tenant_id: parseInt(document.getElementById('editTenantId').value, 10),
    club_name: document.getElementById('editTenantName').value.trim(),
    admin_email: document.getElementById('editTenantEmail').value.trim(),
    plan_id: document.getElementById('editTenantPlan').value,
    max_members: parseInt(document.getElementById('editTenantMaxMembers').value, 10),
    radar_tier_slug: tierSel === 'custom' ? '' : tierSel,
    max_radar_riders: parseInt(document.getElementById('editTenantMaxRadar').value || '0', 10),
    max_radar_riders_override: 1,
    custom_domain: document.getElementById('editTenantCustomDomain').value.trim(),
    status: document.getElementById('editTenantStatus').value,
    grace_period_days: parseInt(document.getElementById('editTenantGrace').value, 10)
  });
  if (data.status === 'success') location.reload();
  else alert('Error: ' + data.message);
}

function deleteTenant(id, name) {
  const modal = document.getElementById('deleteTenantModal');
  if (modal) {
    document.getElementById('delTenantId').value = id;
    document.getElementById('delTenantName').textContent = name;
    modal.style.display = 'flex';
    return;
  }
  if (!confirm(`Remove customer "${name}" from saas_tenants?\n(Tenant database will be preserved unless purged.)`)) return;
  confirmDeleteTenantById(id, false);
}

async function confirmDeleteTenant(wipeDb) {
  const id = parseInt(document.getElementById('delTenantId').value, 10);
  const name = document.getElementById('delTenantName').textContent;
  if (wipeDb && !confirm(`PERMANENT ACTION: Wipe database tables & uploaded files for "${name}" and recycle any DB pool slot?`)) {
    return;
  }
  document.getElementById('deleteTenantModal').style.display = 'none';
  await confirmDeleteTenantById(id, wipeDb);
}

async function confirmDeleteTenantById(id, wipeDb) {
  const data = await apiCall({ action: 'delete_tenant', tenant_id: id, drop_db: !!wipeDb });
  if (data.status === 'success') {
    if (wipeDb && data.message) alert('✓ ' + data.message);
    location.reload();
  } else {
    alert('Error: ' + data.message);
  }
}

// --- 3. Billing, Invoices & Pending Deposits ---
function openRecordInvoiceModal() {
  const modal = document.getElementById('recordInvoiceModal');
  if (modal) modal.style.display = 'flex';
}

async function submitRecordInvoice() {
  const data = await apiCall({
    action: 'record_invoice',
    tenant_id: parseInt(document.getElementById('invTenantId').value, 10),
    amount_eur: parseFloat(document.getElementById('invAmountEur').value),
    payment_gateway: document.getElementById('invGateway').value,
    status: document.getElementById('invStatus').value,
    gateway_invoice_id: document.getElementById('invRef').value.trim()
  });
  if (data.status === 'success') location.reload();
  else alert('Error: ' + data.message);
}

async function updateInvoiceStatus(invoiceId, status) {
  const data = await apiCall({ action: 'update_invoice_status', invoice_id: invoiceId, status });
  if (data.status === 'success') location.reload();
  else alert('Error: ' + data.message);
}

async function approvePendingOrder(orderId, ref) {
  if (!confirm(`Confirm payment received for ${ref} and provision the club instance now?`)) return;
  const data = await apiCall({ action: 'approve_pending_order', order_id: orderId });
  if (data.status === 'success') {
    alert('✓ ' + data.message + '\nClub URL: ' + (data.data?.url || '') + '\nTemp Password: ' + (data.data?.admin_temp_pass || ''));
    location.reload();
  } else {
    alert('Error: ' + data.message);
  }
}

async function cancelPendingOrder(orderId) {
  if (!confirm('Cancel this pending deposit order?')) return;
  const data = await apiCall({ action: 'cancel_pending_order', order_id: orderId });
  if (data.status === 'success') location.reload();
  else alert('Error: ' + data.message);
}

// --- 4. Catalog (Packages, GPS Tiers, Scale Slider, Add-Ons) ---
function openPackageModal(pkg = null) {
  document.getElementById('pkgModalTitle').textContent = pkg ? 'Edit Member Package' : 'Create New Member Package';
  document.getElementById('pkgId').value = pkg ? pkg.id : 0;
  document.getElementById('pkgSlug').value = pkg ? pkg.slug : '';
  document.getElementById('pkgNameEn').value = pkg ? pkg.name_en : '';
  document.getElementById('pkgNameEl').value = pkg ? pkg.name_el : '';
  document.getElementById('pkgDescEn').value = pkg ? pkg.desc_en : '';
  document.getElementById('pkgDescEl').value = pkg ? pkg.desc_el : '';
  document.getElementById('pkgMaxMembers').value = pkg ? pkg.max_members : 50;
  document.getElementById('pkgMonthlyEur').value = pkg ? pkg.monthly_eur : 29;
  document.getElementById('pkgAnnualEur').value = pkg ? pkg.annual_eur : 290;
  document.getElementById('pkgBadgeEn').value = pkg ? pkg.badge_en : '';
  document.getElementById('pkgBadgeEl').value = pkg ? pkg.badge_el : '';
  document.getElementById('pkgSortOrder').value = pkg ? pkg.sort_order : 35;
  document.getElementById('pkgIsPopular').checked = pkg ? !!pkg.is_popular : false;
  document.getElementById('pkgIsActive').checked = pkg ? !!pkg.is_active : true;
  const mods = pkg ? (pkg.included_modules || ['core']) : ['core'];
  document.querySelectorAll('.pkg-mod-cb').forEach((cb) => {
    cb.checked = mods.includes(cb.value);
  });
  document.getElementById('packageModal').style.display = 'flex';
}

async function savePackageForm() {
  const mods = Array.from(document.querySelectorAll('.pkg-mod-cb:checked')).map((c) => c.value);
  const data = await apiCall({
    action: 'save_package',
    id: parseInt(document.getElementById('pkgId').value, 10),
    slug: document.getElementById('pkgSlug').value.trim(),
    name_en: document.getElementById('pkgNameEn').value.trim(),
    name_el: document.getElementById('pkgNameEl').value.trim(),
    desc_en: document.getElementById('pkgDescEn').value.trim(),
    desc_el: document.getElementById('pkgDescEl').value.trim(),
    max_members: parseInt(document.getElementById('pkgMaxMembers').value, 10),
    monthly_eur: parseFloat(document.getElementById('pkgMonthlyEur').value),
    annual_eur: parseFloat(document.getElementById('pkgAnnualEur').value),
    badge_en: document.getElementById('pkgBadgeEn').value.trim(),
    badge_el: document.getElementById('pkgBadgeEl').value.trim(),
    sort_order: parseInt(document.getElementById('pkgSortOrder').value, 10),
    is_popular: document.getElementById('pkgIsPopular').checked ? 1 : 0,
    is_active: document.getElementById('pkgIsActive').checked ? 1 : 0,
    included_modules: mods
  });
  if (data.status === 'success') location.reload();
  else alert('Error: ' + data.message);
}

async function deletePackage(id, name) {
  if (!confirm(`Delete package "${name}"?`)) return;
  const data = await apiCall({ action: 'delete_package', id });
  if (data.status === 'success') location.reload();
  else alert('Error: ' + data.message);
}

function openAddonModal(ad = null) {
  document.getElementById('addonModalTitle').textContent = ad ? 'Edit Plugin Add-On' : 'Create New Plugin Add-On';
  document.getElementById('addonId').value = ad ? ad.id : 0;
  document.getElementById('addonKey').value = ad ? ad.module_key : '';
  document.getElementById('addonIcon').value = ad ? ad.icon : '🔌';
  document.getElementById('addonNameEn').value = ad ? ad.name_en : '';
  document.getElementById('addonNameEl').value = ad ? ad.name_el : '';
  document.getElementById('addonDescEn').value = ad ? ad.desc_en : '';
  document.getElementById('addonDescEl').value = ad ? ad.desc_el : '';
  document.getElementById('addonMonthlyEur').value = ad ? ad.monthly_eur : 10;
  document.getElementById('addonSortOrder').value = ad ? ad.sort_order : 30;
  document.getElementById('addonIsActive').checked = ad ? !!ad.is_active : true;
  document.getElementById('addonModal').style.display = 'flex';
}

async function saveAddonForm() {
  const data = await apiCall({
    action: 'save_addon',
    id: parseInt(document.getElementById('addonId').value, 10),
    module_key: document.getElementById('addonKey').value.trim(),
    icon: document.getElementById('addonIcon').value.trim(),
    name_en: document.getElementById('addonNameEn').value.trim(),
    name_el: document.getElementById('addonNameEl').value.trim(),
    desc_en: document.getElementById('addonDescEn').value.trim(),
    desc_el: document.getElementById('addonDescEl').value.trim(),
    monthly_eur: parseFloat(document.getElementById('addonMonthlyEur').value),
    sort_order: parseInt(document.getElementById('addonSortOrder').value, 10),
    is_active: document.getElementById('addonIsActive').checked ? 1 : 0
  });
  if (data.status === 'success') location.reload();
  else alert('Error: ' + data.message);
}

async function deleteAddon(id, name) {
  if (!confirm(`Delete plugin "${name}"?`)) return;
  const data = await apiCall({ action: 'delete_addon', id });
  if (data.status === 'success') location.reload();
  else alert('Error: ' + data.message);
}

function openGpsTierModal(gt = null) {
  document.getElementById('gpsModalTitle').textContent = gt ? 'Edit Live GPS Tier' : 'Create Live GPS Tier';
  document.getElementById('gpsId').value = gt ? gt.id : 0;
  document.getElementById('gpsSlug').value = gt ? gt.slug : '';
  document.getElementById('gpsMaxRadar').value = gt ? gt.max_radar_riders : 10;
  document.getElementById('gpsNameEn').value = gt ? gt.name_en : '';
  document.getElementById('gpsNameEl').value = gt ? gt.name_el : '';
  document.getElementById('gpsDescEn').value = gt ? gt.desc_en : '';
  document.getElementById('gpsDescEl').value = gt ? gt.desc_el : '';
  document.getElementById('gpsMonthlyEur').value = gt ? gt.monthly_eur : 10;
  document.getElementById('gpsAnnualEur').value = gt ? gt.annual_eur : 100;
  document.getElementById('gpsSortOrder').value = gt ? gt.sort_order : 30;
  document.getElementById('gpsIsActive').checked = gt ? !!gt.is_active : true;
  document.getElementById('gpsTierModal').style.display = 'flex';
}

async function saveGpsTierForm() {
  const data = await apiCall({
    action: 'save_gps_tier',
    id: parseInt(document.getElementById('gpsId').value, 10),
    slug: document.getElementById('gpsSlug').value.trim(),
    max_radar_riders: parseInt(document.getElementById('gpsMaxRadar').value, 10),
    name_en: document.getElementById('gpsNameEn').value.trim(),
    name_el: document.getElementById('gpsNameEl').value.trim(),
    desc_en: document.getElementById('gpsDescEn').value.trim(),
    desc_el: document.getElementById('gpsDescEl').value.trim(),
    monthly_eur: parseFloat(document.getElementById('gpsMonthlyEur').value),
    annual_eur: parseFloat(document.getElementById('gpsAnnualEur').value),
    sort_order: parseInt(document.getElementById('gpsSortOrder').value, 10),
    is_active: document.getElementById('gpsIsActive').checked ? 1 : 0
  });
  if (data.status === 'success') location.reload();
  else alert('Error: ' + data.message);
}

async function deleteGpsTier(id, name) {
  if (!confirm(`Delete Live GPS tier "${name}"?`)) return;
  const data = await apiCall({ action: 'delete_gps_tier', id });
  if (data.status === 'success') location.reload();
  else alert('Error: ' + data.message);
}

async function saveMemberScaleForm() {
  const data = await apiCall({
    action: 'save_member_scale',
    enabled: document.getElementById('scaleEnabled').checked ? 1 : 0,
    base_slug: document.getElementById('scaleBaseSlug').value,
    min_members: parseInt(document.getElementById('scaleMinMembers').value, 10),
    max_members: parseInt(document.getElementById('scaleMaxMembers').value, 10),
    step_members: parseInt(document.getElementById('scaleStepMembers').value, 10),
    step_monthly_eur: parseFloat(document.getElementById('scaleStepEur').value)
  });
  if (data.status === 'success') alert('✓ ' + data.message);
  else alert('Error: ' + data.message);
}

// --- 5. Promo Coupons & Marketing Studio ---
function syncCouponTypeFields() {
  const tEl = document.getElementById('cpType');
  if (!tEl) return;
  const t = tEl.value;
  document.getElementById('cpPctWrap').style.display = (t === 'percent') ? 'block' : 'none';
  document.getElementById('cpEurWrap').style.display = (t === 'fixed') ? 'block' : 'none';
  document.getElementById('cpModWrap').style.display = (t === 'free_module') ? 'block' : 'none';
}

function openCouponModal(cp = null) {
  document.getElementById('couponModalTitle').textContent = cp ? 'Edit Promo Coupon' : 'Create Promo Coupon';
  document.getElementById('cpId').value = cp ? cp.id : 0;
  document.getElementById('cpCode').value = cp ? cp.code : '';
  document.getElementById('cpDesc').value = cp ? (cp.description || '') : '';
  document.getElementById('cpType').value = cp ? cp.discount_type : 'percent';
  document.getElementById('cpPct').value = cp ? (cp.discount_percent || 20) : 20;
  document.getElementById('cpEur').value = cp ? (cp.discount_eur || 100) : 100;
  document.getElementById('cpMod').value = cp && cp.free_module ? cp.free_module : 'treasury';
  document.getElementById('cpCycle').value = cp ? (cp.applies_to_cycle || 'all') : 'all';
  document.getElementById('cpMaxUses').value = cp ? (cp.max_uses || 0) : 0;
  document.getElementById('cpMinEur').value = cp ? (cp.min_amount_eur || 0) : 0;
  document.getElementById('cpStarts').value = (cp && cp.starts_at) ? String(cp.starts_at).slice(0, 10) : '';
  document.getElementById('cpExpires').value = (cp && cp.expires_at) ? String(cp.expires_at).slice(0, 10) : '';
  document.getElementById('cpIsActive').checked = cp ? !!cp.is_active : true;
  const targetPlans = (cp && cp.applies_to_plans) ? String(cp.applies_to_plans).split(',').map((s) => s.trim()).filter(Boolean) : [];
  document.querySelectorAll('.cp-plan-cb').forEach((cb) => { cb.checked = targetPlans.includes(cb.value); });
  syncCouponTypeFields();
  document.getElementById('couponModal').style.display = 'flex';
}

async function saveCouponForm() {
  const targetPlans = Array.from(document.querySelectorAll('.cp-plan-cb:checked')).map((c) => c.value);
  const data = await apiCall({
    action: 'save_coupon',
    id: parseInt(document.getElementById('cpId').value, 10) || 0,
    code: document.getElementById('cpCode').value.trim().toUpperCase(),
    description: document.getElementById('cpDesc').value.trim(),
    discount_type: document.getElementById('cpType').value,
    discount_percent: parseInt(document.getElementById('cpPct').value, 10) || 0,
    discount_eur: parseFloat(document.getElementById('cpEur').value) || 0,
    free_module: document.getElementById('cpMod').value,
    applies_to_plans: targetPlans,
    applies_to_cycle: document.getElementById('cpCycle').value,
    max_uses: parseInt(document.getElementById('cpMaxUses').value, 10) || 0,
    min_amount_eur: parseFloat(document.getElementById('cpMinEur').value) || 0,
    starts_at: document.getElementById('cpStarts').value,
    expires_at: document.getElementById('cpExpires').value,
    is_active: document.getElementById('cpIsActive').checked ? 1 : 0
  });
  if (data.status === 'success') location.reload();
  else alert('Error: ' + data.message);
}

async function toggleCoupon(id) {
  const data = await apiCall({ action: 'toggle_coupon', id });
  if (data.status === 'success') location.reload();
  else alert('Error: ' + data.message);
}

async function deleteCoupon(id, code) {
  if (!confirm(`Delete coupon "${code}"?`)) return;
  const data = await apiCall({ action: 'delete_coupon', id });
  if (data.status === 'success') location.reload();
  else alert('Error: ' + data.message);
}

function openCampaignModal(cm = null) {
  document.getElementById('campaignModalTitle').textContent = cm ? 'Edit Seasonal Campaign' : 'Create Seasonal Campaign';
  document.getElementById('cmId').value = cm ? cm.id : 0;
  document.getElementById('cmSlug').value = cm ? (cm.slug || '') : '';
  document.getElementById('cmTitleEn').value = cm ? (cm.title_en || '') : '';
  document.getElementById('cmTitleEl').value = cm ? (cm.title_el || '') : '';
  document.getElementById('cmBannerEn').value = cm ? (cm.banner_text_en || '') : '';
  document.getElementById('cmBannerEl').value = cm ? (cm.banner_text_el || '') : '';
  document.getElementById('cmBadgeEn').value = cm ? (cm.badge_text_en || '') : 'FLASH SALE';
  document.getElementById('cmBadgeEl').value = cm ? (cm.badge_text_el || '') : 'ΠΡΟΣΦΟΡΑ';
  document.getElementById('cmCoupon').value = cm ? (cm.coupon_code || '') : '';
  document.getElementById('cmStarts').value = (cm && cm.starts_at) ? String(cm.starts_at).slice(0, 10) : '';
  document.getElementById('cmEnds').value = (cm && cm.ends_at) ? String(cm.ends_at).slice(0, 10) : '';
  document.getElementById('cmAutoApply').checked = cm ? !!cm.auto_apply : true;
  document.getElementById('cmCountdown').checked = cm ? !!cm.show_countdown : true;
  document.getElementById('cmIsActive').checked = cm ? !!cm.is_active : true;
  document.getElementById('campaignModal').style.display = 'flex';
}

async function saveCampaignForm() {
  const data = await apiCall({
    action: 'save_campaign',
    id: parseInt(document.getElementById('cmId').value, 10) || 0,
    slug: document.getElementById('cmSlug').value.trim(),
    title_en: document.getElementById('cmTitleEn').value.trim(),
    title_el: document.getElementById('cmTitleEl').value.trim(),
    banner_text_en: document.getElementById('cmBannerEn').value.trim(),
    banner_text_el: document.getElementById('cmBannerEl').value.trim(),
    badge_text_en: document.getElementById('cmBadgeEn').value.trim(),
    badge_text_el: document.getElementById('cmBadgeEl').value.trim(),
    coupon_code: document.getElementById('cmCoupon').value.trim().toUpperCase(),
    starts_at: document.getElementById('cmStarts').value,
    ends_at: document.getElementById('cmEnds').value,
    auto_apply: document.getElementById('cmAutoApply').checked ? 1 : 0,
    show_countdown: document.getElementById('cmCountdown').checked ? 1 : 0,
    is_active: document.getElementById('cmIsActive').checked ? 1 : 0
  });
  if (data.status === 'success') location.reload();
  else alert('Error: ' + data.message);
}

async function toggleCampaign(id) {
  const data = await apiCall({ action: 'toggle_campaign', id });
  if (data.status === 'success') location.reload();
  else alert('Error: ' + data.message);
}

async function deleteCampaign(id, title) {
  if (!confirm(`Delete campaign "${title}"?`)) return;
  const data = await apiCall({ action: 'delete_campaign', id });
  if (data.status === 'success') location.reload();
  else alert('Error: ' + data.message);
}

async function deleteLead(id) {
  if (!confirm('Remove this newsletter lead?')) return;
  const data = await apiCall({ action: 'delete_lead', id });
  if (data.status === 'success') location.reload();
  else alert('Error: ' + data.message);
}

document.getElementById('btnSaveMarketingSettings')?.addEventListener('click', async () => {
  const data = await apiCall({
    action: 'save_marketing_settings',
    referral_enabled: document.getElementById('mktRefEnabled').checked ? 1 : 0,
    referral_discount_percent: parseInt(document.getElementById('mktRefPct').value, 10) || 20,
    referral_reward_days: parseInt(document.getElementById('mktRefDays').value, 10) || 30,
    abandoned_recovery_enabled: document.getElementById('mktRecEnabled').checked ? 1 : 0,
    abandoned_recovery_hours: parseInt(document.getElementById('mktRecHours').value, 10) || 24,
    abandoned_recovery_coupon: document.getElementById('mktRecCoupon').value.trim().toUpperCase()
  });
  if (data.status === 'success') alert('✓ ' + data.message);
  else alert('Error: ' + data.message);
});

document.getElementById('btnSendBroadcast')?.addEventListener('click', async () => {
  const btn = document.getElementById('btnSendBroadcast');
  const fb = document.getElementById('bcFeedback');
  if (!confirm('Send this promotional broadcast to the selected audience?')) return;
  btn.disabled = true;
  try {
    const data = await apiCall({
      action: 'send_broadcast',
      audience: document.getElementById('bcAudience').value,
      promo_code: document.getElementById('bcPromoCode').value.trim().toUpperCase(),
      subject_en: document.getElementById('bcSubjEn').value.trim(),
      subject_el: document.getElementById('bcSubjEl').value.trim(),
      body_en: document.getElementById('bcBodyEn').value.trim(),
      body_el: document.getElementById('bcBodyEl').value.trim()
    });
    fb.style.display = 'block';
    fb.style.color = data.status === 'success' ? '#10b981' : '#f87171';
    fb.textContent = (data.status === 'success' ? '✓ ' : '✗ ') + data.message;
  } finally {
    btn.disabled = false;
  }
});

// --- 6. Payment Gateways & Digital Wallets ---
const ppEnabledCheckbox = document.getElementById('ppEnabled');
const ppSliderEl = document.getElementById('ppSliderEl');
const ppSliderThumb = document.getElementById('ppSliderThumb');
const ppEnabledLabel = document.getElementById('ppEnabledLabel');

ppEnabledCheckbox?.addEventListener('change', (e) => {
  const isChecked = e.target.checked;
  if (isChecked) {
    ppSliderEl.style.background = '#0079c1';
    ppSliderThumb.style.transform = 'translateX(20px)';
    ppEnabledLabel.textContent = 'Accepting PayPal in Club Checkout';
    ppEnabledLabel.style.color = 'var(--success)';
  } else {
    ppSliderEl.style.background = '#262c38';
    ppSliderThumb.style.transform = 'translateX(0)';
    ppEnabledLabel.textContent = 'Disabled (Hidden in Checkout)';
    ppEnabledLabel.style.color = 'var(--text-dim)';
  }
});

function toggleSecretVisibility(inputId, btn) {
  const input = document.getElementById(inputId);
  if (!input) return;
  if (input.type === 'password') {
    input.type = 'text';
    btn.textContent = '🔒';
  } else {
    input.type = 'password';
    btn.textContent = '👁️';
  }
}

function showPPFeedback(msg, type) {
  const fb = document.getElementById('ppAlertFeedback');
  if (!fb) return;
  fb.style.display = 'block';
  if (type === 'success') {
    fb.style.background = 'rgba(16, 185, 129, 0.15)';
    fb.style.border = '1px solid rgba(16, 185, 129, 0.35)';
    fb.style.color = '#34d399';
  } else if (type === 'warning') {
    fb.style.background = 'rgba(245, 158, 11, 0.15)';
    fb.style.border = '1px solid rgba(245, 158, 11, 0.35)';
    fb.style.color = '#fbbf24';
  } else {
    fb.style.background = 'rgba(239, 68, 68, 0.15)';
    fb.style.border = '1px solid rgba(239, 68, 68, 0.35)';
    fb.style.color = '#f87171';
  }
  fb.textContent = msg;
  setTimeout(() => { fb.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }, 50);
}

function copyWebhookUrl() {
  const el = document.getElementById('ppWebhookUrlDisplay');
  if (!el) return;
  const urlText = el.textContent.trim();
  navigator.clipboard.writeText(urlText).then(() => {
    showPPFeedback('✓ Webhook listener URL copied to clipboard!', 'success');
  }).catch(() => {
    prompt('Copy this Webhook URL:', urlText);
  });
}

document.getElementById('btnSavePayPalSettings')?.addEventListener('click', async () => {
  const btn = document.getElementById('btnSavePayPalSettings');
  const originalText = btn.innerHTML;
  btn.innerHTML = '<span>⏳</span> Saving...';
  btn.disabled = true;

  const payload = {
    action: 'update_paypal_settings',
    paypal_enabled: document.getElementById('ppEnabled').checked ? 1 : 0,
    paypal_mode: document.getElementById('ppMode').value,
    paypal_currency: document.getElementById('ppCurrency').value,
    paypal_client_id: document.getElementById('ppClientId').value.trim(),
    paypal_client_secret: document.getElementById('ppClientSecret').value.trim(),
    paypal_webhook_id: document.getElementById('ppWebhookId').value.trim()
  };

  try {
    const data = await apiCall(payload);
    if (data.status === 'success') {
      showPPFeedback('✓ ' + data.message, 'success');
      const badgeStatus = document.getElementById('badgePayPalStatus');
      const badgeMode = document.getElementById('badgePayPalMode');
      if (badgeStatus) {
        badgeStatus.className = 'status-badge ' + (payload.paypal_enabled ? 'badge-active' : 'badge-suspended');
        badgeStatus.textContent = payload.paypal_enabled ? 'LIVE & ACTIVE' : 'DISABLED';
      }
      if (badgeMode) {
        badgeMode.textContent = payload.paypal_mode.toUpperCase();
      }
    } else {
      showPPFeedback('Error: ' + data.message, 'error');
    }
  } catch (err) {
    showPPFeedback('Network error: ' + err.message, 'error');
  } finally {
    btn.innerHTML = originalText;
    btn.disabled = false;
  }
});

document.getElementById('btnTestPayPal')?.addEventListener('click', async () => {
  const btn = document.getElementById('btnTestPayPal');
  const originalText = btn.innerHTML;
  btn.innerHTML = '<span>⏳</span> Testing OAuth...';
  btn.disabled = true;

  const payload = {
    action: 'test_paypal_credentials',
    paypal_mode: document.getElementById('ppMode').value,
    paypal_client_id: document.getElementById('ppClientId').value.trim(),
    paypal_client_secret: document.getElementById('ppClientSecret').value.trim()
  };

  try {
    const data = await apiCall(payload);
    showPPFeedback(data.message, data.status === 'success' ? 'success' : (data.status === 'warning' ? 'warning' : 'error'));
  } catch (err) {
    showPPFeedback('Failed to test connection: ' + err.message, 'error');
  } finally {
    btn.innerHTML = originalText;
    btn.disabled = false;
  }
});

document.getElementById('appleEnabled')?.addEventListener('change', (e) => {
  const isChecked = e.target.checked;
  document.getElementById('appleSliderEl').style.background = isChecked ? '#10b981' : '#262c38';
  document.getElementById('appleSliderThumb').style.transform = isChecked ? 'translateX(20px)' : 'translateX(0)';
});

document.getElementById('gpayEnabled')?.addEventListener('change', (e) => {
  const isChecked = e.target.checked;
  document.getElementById('gpaySliderEl').style.background = isChecked ? '#3b82f6' : '#262c38';
  document.getElementById('gpaySliderThumb').style.transform = isChecked ? 'translateX(20px)' : 'translateX(0)';
});

document.getElementById('btnSaveWalletSettings')?.addEventListener('click', async () => {
  const btn = document.getElementById('btnSaveWalletSettings');
  const originalText = btn.innerHTML;
  btn.innerHTML = '<span>⏳</span> Saving...';
  btn.disabled = true;

  const payload = {
    action: 'update_wallet_settings',
    apple_pay_enabled: document.getElementById('appleEnabled').checked ? 1 : 0,
    apple_pay_merchant_id: document.getElementById('appleMerchantId').value.trim(),
    apple_pay_display_name: document.getElementById('appleDisplayName').value.trim(),
    google_pay_enabled: document.getElementById('gpayEnabled').checked ? 1 : 0,
    google_pay_environment: document.getElementById('gpayEnvironment').value,
    google_pay_merchant_name: document.getElementById('gpayMerchantName').value.trim(),
    google_pay_merchant_id: document.getElementById('gpayMerchantId').value.trim()
  };

  try {
    const data = await apiCall(payload);
    const fb = document.getElementById('walletAlertFeedback');
    if (data.status === 'success') {
      fb.style.display = 'block';
      fb.style.background = 'rgba(16, 185, 129, 0.15)';
      fb.style.border = '1px solid rgba(16, 185, 129, 0.35)';
      fb.style.color = '#34d399';
      fb.textContent = '✓ ' + data.message;

      const badgeApple = document.getElementById('badgeAppleStatus');
      if (badgeApple) {
        badgeApple.className = 'status-badge ' + (payload.apple_pay_enabled ? 'badge-active' : 'badge-suspended');
        badgeApple.textContent = 'APPLE PAY: ' + (payload.apple_pay_enabled ? 'ACTIVE' : 'OFF');
      }
      const badgeGoogle = document.getElementById('badgeGoogleStatus');
      if (badgeGoogle) {
        badgeGoogle.className = 'status-badge ' + (payload.google_pay_enabled ? 'badge-active' : 'badge-suspended');
        badgeGoogle.textContent = 'GOOGLE PAY: ' + (payload.google_pay_enabled ? 'ACTIVE (' + payload.google_pay_environment + ')' : 'OFF');
      }
    } else {
      fb.style.display = 'block';
      fb.style.background = 'rgba(239, 68, 68, 0.15)';
      fb.style.border = '1px solid rgba(239, 68, 68, 0.35)';
      fb.style.color = '#f87171';
      fb.textContent = 'Error: ' + data.message;
    }
  } catch (err) {
    alert('Network error saving wallet settings: ' + err.message);
  } finally {
    btn.innerHTML = originalText;
    btn.disabled = false;
  }
});

document.getElementById('btnSaveStripeBank')?.addEventListener('click', async () => {
  const data = await apiCall({
    action: 'update_stripe_bank_settings',
    stripe_enabled: document.getElementById('stEnabled').checked ? 1 : 0,
    stripe_mode: document.getElementById('stMode').value,
    stripe_publishable_key: document.getElementById('stPubKey').value.trim(),
    stripe_secret_key: document.getElementById('stSecKey').value.trim(),
    stripe_webhook_secret: document.getElementById('stWhSecret').value.trim(),
    bank_deposit_enabled: document.getElementById('bkEnabled').checked ? 1 : 0,
    bank_account_holder: document.getElementById('bkHolder').value.trim(),
    bank_name: document.getElementById('bkName').value.trim(),
    bank_iban: document.getElementById('bkIban').value.trim(),
    bank_bic: document.getElementById('bkBic').value.trim(),
    iris_enabled: document.getElementById('irisEnabled').checked ? 1 : 0,
    iris_merchant_id: document.getElementById('irisMerchantId').value.trim(),
    iris_recipient_name: document.getElementById('irisRecipientName').value.trim()
  });
  if (data.status === 'success') alert('✓ ' + data.message);
  else alert('Error: ' + data.message);
});

// --- 7. SMTP & Live Demo Sandbox ---
document.getElementById('btnSaveSmtpSettings')?.addEventListener('click', async () => {
  const fb = document.getElementById('smtpFeedback');
  const data = await apiCall({
    action: 'update_smtp_settings',
    smtp_enabled: document.getElementById('smtpEnabled').checked ? 1 : 0,
    smtp_host: document.getElementById('smtpHost').value.trim(),
    smtp_port: parseInt(document.getElementById('smtpPort').value, 10) || 587,
    smtp_encryption: document.getElementById('smtpEncryption').value,
    smtp_user: document.getElementById('smtpUser').value.trim(),
    smtp_pass: document.getElementById('smtpPass').value,
    smtp_from_email: document.getElementById('smtpFromEmail').value.trim(),
    smtp_from_name: document.getElementById('smtpFromName').value.trim()
  });
  fb.style.display = 'block';
  fb.style.background = data.status === 'success' ? 'rgba(16,185,129,0.14)' : 'rgba(239,68,68,0.14)';
  fb.style.border = data.status === 'success' ? '1px solid rgba(16,185,129,0.35)' : '1px solid rgba(239,68,68,0.35)';
  fb.style.color = data.status === 'success' ? '#34d399' : '#f87171';
  fb.textContent = (data.status === 'success' ? '✓ ' : '✕ ') + data.message;
});

document.getElementById('btnSendTestEmail')?.addEventListener('click', async () => {
  const fb = document.getElementById('smtpFeedback');
  const recipient = document.getElementById('smtpTestRecipient').value.trim();
  const data = await apiCall({ action: 'send_test_email', recipient });
  fb.style.display = 'block';
  fb.style.background = data.status === 'success' ? 'rgba(56,189,248,0.14)' : 'rgba(239,68,68,0.14)';
  fb.style.border = data.status === 'success' ? '1px solid rgba(56,189,248,0.35)' : '1px solid rgba(239,68,68,0.35)';
  fb.style.color = data.status === 'success' ? '#7dd3fc' : '#f87171';
  fb.textContent = (data.status === 'success' ? '✓ ' : '✕ ') + data.message;
});

document.getElementById('btnSaveDemoSettings')?.addEventListener('click', async () => {
  const fb = document.getElementById('demoFeedback');
  const data = await apiCall({
    action: 'update_demo_settings',
    demo_enabled: document.getElementById('demoEnabledChk').checked ? 1 : 0,
    demo_reset_hours: parseInt(document.getElementById('demoResetHours').value, 10) || 24,
    demo_admin_email: document.getElementById('demoAdminEmail').value.trim(),
    demo_admin_password: document.getElementById('demoAdminPassword').value,
    demo_user_email: document.getElementById('demoUserEmail').value.trim(),
    demo_user_password: document.getElementById('demoUserPassword').value
  });
  fb.style.display = 'block';
  fb.style.background = data.status === 'success' ? 'rgba(16,185,129,0.14)' : 'rgba(239,68,68,0.14)';
  fb.style.border = data.status === 'success' ? '1px solid rgba(16,185,129,0.35)' : '1px solid rgba(239,68,68,0.35)';
  fb.style.color = data.status === 'success' ? '#34d399' : '#f87171';
  fb.textContent = (data.status === 'success' ? '✓ ' : '✕ ') + data.message;
  if (data.status === 'success' && data.data && data.data.next_reset_ts) {
    document.querySelectorAll('[data-demo-reset-ts]').forEach((el) => el.setAttribute('data-demo-reset-ts', data.data.next_reset_ts));
  }
});

document.getElementById('btnResetDemoNow')?.addEventListener('click', async () => {
  if (!confirm('Reset the /demo sandbox database and re-seed fresh sample club data now?')) return;
  const fb = document.getElementById('demoFeedback');
  const data = await apiCall({ action: 'reset_demo_now' });
  fb.style.display = 'block';
  fb.style.background = data.status === 'success' ? 'rgba(245,158,11,0.14)' : 'rgba(239,68,68,0.14)';
  fb.style.border = data.status === 'success' ? '1px solid rgba(245,158,11,0.35)' : '1px solid rgba(239,68,68,0.35)';
  fb.style.color = data.status === 'success' ? '#fbbf24' : '#f87171';
  fb.textContent = (data.status === 'success' ? '✓ ' : '✕ ') + data.message;
  if (data.status === 'success' && data.data && data.data.next_reset_ts) {
    document.querySelectorAll('[data-demo-reset-ts]').forEach((el) => el.setAttribute('data-demo-reset-ts', data.data.next_reset_ts));
  }
});

// --- 8. Hostinger DB Pool Manager (health.php) ---
const poolForm = document.getElementById('poolAddForm');
const poolFb = document.getElementById('poolFeedback');

function showPoolFeedback(ok, msg) {
  if (!poolFb) return;
  poolFb.style.display = 'block';
  poolFb.style.background = ok ? 'rgba(16,185,129,0.14)' : 'rgba(239,68,68,0.14)';
  poolFb.style.border = ok ? '1px solid rgba(16,185,129,0.4)' : '1px solid rgba(239,68,68,0.4)';
  poolFb.style.color = ok ? '#6ee7b7' : '#fca5a5';
  poolFb.textContent = msg;
}

poolForm?.addEventListener('submit', async (e) => {
  e.preventDefault();
  const btn = document.getElementById('btnAddPoolSlot');
  btn.disabled = true;
  try {
    const data = await apiCall({
      action: 'add_db_pool_slot',
      db_name: document.getElementById('poolDbName').value.trim(),
      db_user: document.getElementById('poolDbUser').value.trim(),
      db_pass: document.getElementById('poolDbPass').value
    });
    if (data.status === 'success') {
      showPoolFeedback(true, data.message);
      setTimeout(() => location.reload(), 650);
    } else {
      showPoolFeedback(false, data.message || 'Failed to add pool DB.');
    }
  } catch (err) {
    showPoolFeedback(false, 'Network error: ' + err.message);
  } finally {
    btn.disabled = false;
  }
});

document.querySelectorAll('.btn-del-pool').forEach((btn) => {
  btn.addEventListener('click', async () => {
    if (!confirm('Remove this unused DB pool slot?')) return;
    const data = await apiCall({ action: 'delete_db_pool_slot', id: Number(btn.dataset.id) });
    if (data.status === 'success') location.reload();
    else showPoolFeedback(false, data.message || 'Could not remove slot.');
  });
});

// --- 9. Global Dunning Trigger + Responsive Mobile Drawer ---
document.getElementById('btnRunDunning')?.addEventListener('click', async () => {
  const btn = document.getElementById('btnRunDunning');
  const originalText = btn.innerHTML;
  btn.innerHTML = '<span>⏳</span> Processing...';
  btn.disabled = true;

  try {
    const data = await apiCall({ action: 'run_dunning_cron' });
    document.getElementById('dunningTime').textContent = data.timestamp;
    document.getElementById('dunningEvaluated').textContent = data.total_evaluated;
    document.getElementById('dunningSuspended').textContent = data.suspended;
    document.getElementById('dunningGrace').textContent = data.active_in_grace;
    document.getElementById('dunningLogs').textContent = (data.logs || []).join('\n');
    document.getElementById('dunningModal').style.display = 'flex';
  } catch (err) {
    alert('Failed to execute Dunning automation: ' + err.message);
  } finally {
    btn.innerHTML = originalText;
    btn.disabled = false;
  }
});

function closeDunningModal() {
  const modal = document.getElementById('dunningModal');
  if (modal) modal.style.display = 'none';
  location.reload();
}

(function initAdminMobileDrawer() {
  const sb = document.getElementById('adminSidebar');
  const bd = document.getElementById('adminSidebarBackdrop');
  const btn = document.getElementById('adminMobileToggle');
  if (!sb || !bd || !btn) return;
  const closeMenu = () => {
    sb.classList.remove('open');
    bd.classList.remove('show');
  };
  btn.addEventListener('click', () => {
    sb.classList.toggle('open');
    bd.classList.toggle('show');
  });
  bd.addEventListener('click', closeMenu);
  sb.querySelectorAll('a.nav-item').forEach((a) => a.addEventListener('click', closeMenu));
})();
