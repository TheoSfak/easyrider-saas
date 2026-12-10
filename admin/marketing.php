<?php
/**
 * EasyRide Clubs SaaS — Marketing Studio, Promo Coupons & Leads
 * Pure PHP & Native MySQL
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$packages  = saas_get_packages(false);
$gpsTiers  = saas_get_gps_tiers(false);
$addons    = saas_get_addons(false);
$coupons   = saas_get_coupons(false, $db);
$campaigns = saas_get_campaigns($db);
$leads     = $db->query("SELECT * FROM saas_leads ORDER BY id DESC")->fetchAll();
$broadcasts = $db->query("SELECT * FROM saas_broadcasts ORDER BY id DESC LIMIT 10")->fetchAll();
$referralsTotal = (int)$db->query("SELECT COUNT(*) FROM saas_referrals")->fetchColumn();

$activeClubs    = (int)$db->query("SELECT COUNT(*) FROM saas_tenants WHERE status = 'active'")->fetchColumn();
$graceClubs     = (int)$db->query("SELECT COUNT(*) FROM saas_tenants WHERE status = 'grace_period'")->fetchColumn();
$suspendedClubs = (int)$db->query("SELECT COUNT(*) FROM saas_tenants WHERE status = 'suspended'")->fetchColumn();

$refEnabled    = (($settings['referral_enabled'] ?? '1') === '1');
$refDiscPct    = (int)($settings['referral_discount_percent'] ?? 20);
$refRewardDays = (int)($settings['referral_reward_days'] ?? 30);
$recEnabled    = (($settings['abandoned_recovery_enabled'] ?? '1') === '1');
$recHours      = (int)($settings['abandoned_recovery_hours'] ?? 24);
$recCoupon     = (string)($settings['abandoned_recovery_coupon'] ?? '');

$pageTitle = 'Marketing & Coupons';
$pageSubtitle = 'Promo vouchers, seasonal flash sales, referrals, cart recovery & email broadcasts';
$activeNav = 'marketing';
$sectionPills = [
    ['href' => '#coupons-mgr',        'icon' => '🎟️', 'label' => 'Promo Coupons (' . count($coupons) . ')'],
    ['href' => '#marketing-mgr',      'icon' => '🔥', 'label' => 'Seasonal Campaigns (' . count($campaigns) . ')'],
    ['href' => '#referrals-recovery', 'icon' => '🤝', 'label' => 'Referrals & Recovery'],
    ['href' => '#broadcast-leads',    'icon' => '✉️', 'label' => 'Broadcasts & Leads (' . count($leads) . ')'],
];

require __DIR__ . '/includes/layout_start.php';
?>

<!-- Promo Coupons & Vouchers Manager -->
<section class="data-card" id="coupons-mgr" style="margin-bottom:28px;">
  <div class="data-header" style="flex-wrap:wrap; gap:10px;">
    <div>
      <div class="data-title">🎟️ Promo Coupons &amp; Vouchers (<?= count($coupons) ?>)</div>
      <div style="font-size:0.8rem; color:var(--text-dim);">Create percentage discounts, fixed €100 credit vouchers, or free add-on / GPS module promo codes.</div>
    </div>
    <button type="button" class="btn-admin btn-admin-primary" onclick="openCouponModal()">+ New Coupon</button>
  </div>

  <div class="table-wrap">
    <table class="custom-table">
      <thead>
        <tr>
          <th>Code</th>
          <th>Type</th>
          <th>Benefit / Value</th>
          <th>Plans &amp; Cycle</th>
          <th>Uses</th>
          <th>Expires</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($coupons)): ?>
          <tr><td colspan="8" style="text-align:center; color:var(--text-dim); padding:20px;">No coupons created yet. Click <strong>+ New Coupon</strong> to create a % discount, fixed € credit, or free module code.</td></tr>
        <?php else: ?>
          <?php foreach ($coupons as $cp):
            $isExpired = !empty($cp['expires_at']) && strtotime((string)$cp['expires_at']) < time();
            $typeLabel = $cp['discount_type'] === 'percent' ? 'PERCENTAGE' : ($cp['discount_type'] === 'fixed' ? 'FIXED CREDIT' : 'FREE MODULE');
            $valLabel = $cp['discount_type'] === 'percent'
              ? ((int)$cp['discount_percent'] . '% OFF')
              : ($cp['discount_type'] === 'fixed'
                  ? ('€' . number_format((float)$cp['discount_eur'], 2) . ' Credit')
                  : ('Free: ' . htmlspecialchars((string)$cp['free_module'])));
            $usesLabel = (int)$cp['used_count'] . ' / ' . ((int)$cp['max_uses'] > 0 ? (int)$cp['max_uses'] : '∞');
          ?>
            <tr>
              <td>
                <code style="color:var(--accent-amber); font-weight:800; font-size:0.9rem;"><?= htmlspecialchars($cp['code']) ?></code>
                <?php if (!empty($cp['description'])): ?>
                  <br><span style="font-size:0.75rem; color:var(--text-dim);"><?= htmlspecialchars($cp['description']) ?></span>
                <?php endif; ?>
              </td>
              <td><span class="badge" style="background:rgba(56,189,248,0.14); color:#38bdf8;"><?= $typeLabel ?></span></td>
              <td><strong style="color:var(--success);"><?= $valLabel ?></strong></td>
              <td style="text-transform:uppercase; font-size:0.76rem; color:var(--text-muted);">
                <?= htmlspecialchars(!empty($cp['applies_to_plans']) ? strtoupper((string)$cp['applies_to_plans']) : 'ALL PLANS') ?><br>
                <span style="color:var(--text-dim);"><?= htmlspecialchars($cp['applies_to_cycle']) ?></span>
              </td>
              <td><code><?= $usesLabel ?></code></td>
              <td style="font-size:0.8rem; color:var(--text-dim);"><?= !empty($cp['expires_at']) ? htmlspecialchars(substr((string)$cp['expires_at'], 0, 10)) : 'Never' ?></td>
              <td>
                <?php if ($isExpired): ?>
                  <span class="badge badge-suspended">Expired</span>
                <?php else: ?>
                  <span class="badge <?= $cp['is_active'] ? 'badge-active' : 'badge-suspended' ?>"><?= $cp['is_active'] ? 'Active' : 'Paused' ?></span>
                <?php endif; ?>
              </td>
              <td>
                <div style="display:flex; gap:6px;">
                  <button type="button" class="btn-admin" style="padding:4px 8px;" onclick='openCouponModal(<?= json_encode($cp, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>✏️</button>
                  <button type="button" class="btn-admin" style="padding:4px 8px;" onclick="toggleCoupon(<?= (int)$cp['id'] ?>)" title="Toggle Active">⏯️</button>
                  <button type="button" class="btn-admin" style="padding:4px 8px; color:#f87171;" onclick="deleteCoupon(<?= (int)$cp['id'] ?>, '<?= htmlspecialchars(addslashes($cp['code'])) ?>')">🗑️</button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Marketing Studio: Seasonal Campaigns, Referrals, Recovery & Broadcasts -->
<section class="data-card" id="marketing-mgr">
  <div class="data-header" style="flex-wrap:wrap; gap:10px;">
    <div>
      <div class="data-title">📣 Marketing Studio: Seasonal Campaigns, Referrals, Recovery &amp; Newsletter</div>
      <div style="font-size:0.8rem; color:var(--text-dim);">Run flash sales with strikethrough pricing &amp; countdown ribbon, manage club referrals (<?= $referralsTotal ?> completed), abandoned checkout recovery, and email broadcasts.</div>
    </div>
    <button type="button" class="btn-admin btn-admin-primary" onclick="openCampaignModal()">+ New Seasonal Campaign</button>
  </div>

  <!-- 1. Seasonal / Flash Campaigns Table -->
  <div style="padding:16px 24px 8px; font-size:0.85rem; font-weight:700; color:var(--accent-amber);">
    🔥 Seasonal &amp; Flash Sale Campaigns (Portal Top Ribbon + Auto Strikethrough)
  </div>
  <div class="table-wrap" style="border-bottom:1px solid var(--border-color);">
    <table class="custom-table">
      <thead>
        <tr>
          <th>Campaign</th>
          <th>Coupon</th>
          <th>Window</th>
          <th>Auto Sale</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($campaigns)): ?>
          <tr><td colspan="6" style="text-align:center; color:var(--text-dim); padding:16px;">No seasonal campaigns configured yet.</td></tr>
        <?php else: ?>
          <?php foreach ($campaigns as $cm): ?>
            <tr>
              <td>
                <strong><?= htmlspecialchars($cm['title_en']) ?></strong>
                <?php if (!empty($cm['badge_text_en'])): ?><span class="badge" style="margin-left:6px; background:rgba(245,158,11,0.18); color:#fbbf24;"><?= htmlspecialchars($cm['badge_text_en']) ?></span><?php endif; ?>
                <br><span style="font-size:0.75rem; color:var(--text-dim);"><?= htmlspecialchars($cm['banner_text_en']) ?></span>
              </td>
              <td><code><?= htmlspecialchars($cm['coupon_code'] ?: '—') ?></code></td>
              <td style="font-size:0.78rem; color:var(--text-dim);">
                <?= !empty($cm['starts_at']) ? htmlspecialchars(substr((string)$cm['starts_at'], 0, 10)) : 'Now' ?> &rarr;
                <?= !empty($cm['ends_at']) ? htmlspecialchars(substr((string)$cm['ends_at'], 0, 10)) : 'Ongoing' ?>
              </td>
              <td><?= $cm['auto_apply'] ? '<span style="color:#10b981;font-weight:700;">YES (Strikethrough)</span>' : '<span style="color:var(--text-dim);">Banner Only</span>' ?></td>
              <td><span class="badge <?= $cm['is_active'] ? 'badge-active' : 'badge-suspended' ?>"><?= $cm['is_active'] ? 'Active' : 'Paused' ?></span></td>
              <td>
                <div style="display:flex; gap:6px;">
                  <button type="button" class="btn-admin" style="padding:4px 8px;" onclick='openCampaignModal(<?= json_encode($cm, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>✏️</button>
                  <button type="button" class="btn-admin" style="padding:4px 8px;" onclick="toggleCampaign(<?= (int)$cm['id'] ?>)">⏯️</button>
                  <button type="button" class="btn-admin" style="padding:4px 8px; color:#f87171;" onclick="deleteCampaign(<?= (int)$cm['id'] ?>, '<?= htmlspecialchars(addslashes($cm['title_en'])) ?>')">🗑️</button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- 2. Referral Program & Abandoned Checkout Recovery Settings -->
  <div id="referrals-recovery" style="padding:20px 24px; border-bottom:1px solid var(--border-color); display:grid; grid-template-columns:repeat(auto-fit, minmax(290px, 1fr)); gap:18px; align-items:end;">
    <div style="background:#0c0f16; border:1px solid rgba(16,185,129,0.22); border-radius:12px; padding:16px;">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
        <strong style="color:#fff;">🤝 Club-to-Club Referral Program</strong>
        <label style="font-size:0.8rem;"><input type="checkbox" id="mktRefEnabled" <?= $refEnabled ? 'checked' : '' ?>> Enabled</label>
      </div>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
        <div><label style="font-size:0.72rem; color:var(--text-dim);">New Club Discount (%)</label><input id="mktRefPct" type="number" min="1" max="100" value="<?= $refDiscPct ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.72rem; color:var(--text-dim);">Referrer Reward (Days)</label><input id="mktRefDays" type="number" min="1" max="365" value="<?= $refRewardDays ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;"></div>
      </div>
    </div>
    <div style="background:#0c0f16; border:1px solid rgba(56,189,248,0.22); border-radius:12px; padding:16px;">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
        <strong style="color:#fff;">🛒 Abandoned Checkout Recovery (Cron)</strong>
        <label style="font-size:0.8rem;"><input type="checkbox" id="mktRecEnabled" <?= $recEnabled ? 'checked' : '' ?>> Enabled</label>
      </div>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
        <div><label style="font-size:0.72rem; color:var(--text-dim);">Delay (Hours)</label><input id="mktRecHours" type="number" min="1" max="168" value="<?= $recHours ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;"></div>
        <div><label style="font-size:0.72rem; color:var(--text-dim);">Recovery Coupon (Optional)</label><input id="mktRecCoupon" value="<?= htmlspecialchars($recCoupon) ?>" placeholder="FINISH15" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px; text-transform:uppercase; font-family:monospace;"></div>
      </div>
    </div>
    <div>
      <button type="button" class="btn-admin btn-admin-primary" id="btnSaveMarketingSettings" style="width:100%; padding:12px;">💾 Save Referral &amp; Recovery</button>
    </div>
  </div>

  <!-- 3. Promotional Newsletter Broadcast & Leads -->
  <div id="broadcast-leads" style="padding:20px 24px; display:grid; grid-template-columns:repeat(auto-fit, minmax(340px, 1fr)); gap:22px;">
    <div style="background:#0c0f16; border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:18px;">
      <strong style="color:#fff; display:block; margin-bottom:12px;">✉️ Send Promotional Broadcast Email</strong>
      <div style="display:grid; gap:10px;">
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
          <div>
            <label style="font-size:0.72rem; color:var(--text-dim);">Audience Segment</label>
            <select id="bcAudience" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;">
              <option value="all_leads">Newsletter Leads (<?= count(array_filter($leads, static fn($l) => $l['status'] === 'subscribed')) ?>)</option>
              <option value="active_tenants">Active Club Presidents (<?= $activeClubs ?>)</option>
              <option value="winback_tenants">Grace / Suspended Win-Back (<?= $graceClubs + $suspendedClubs ?>)</option>
              <option value="all_contacts">All Leads &amp; Clubs (Deduplicated)</option>
            </select>
          </div>
          <div>
            <label style="font-size:0.72rem; color:var(--text-dim);">Highlight Coupon (Optional)</label>
            <input id="bcPromoCode" placeholder="SPRING25" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px; text-transform:uppercase; font-family:monospace;">
          </div>
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
          <div><label style="font-size:0.72rem; color:var(--text-dim);">Subject (EN)</label><input id="bcSubjEn" placeholder="Spring Riding Promo — 25% Off" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;"></div>
          <div><label style="font-size:0.72rem; color:var(--text-dim);">Subject (EL)</label><input id="bcSubjEl" placeholder="Ανοιξιάτικη Προσφορά — -25%" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;"></div>
        </div>
        <div><label style="font-size:0.72rem; color:var(--text-dim);">Message Body (EN)</label><textarea id="bcBodyEn" rows="3" placeholder="Equip your motorcycle club with Live GPS Radar..." style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;"></textarea></div>
        <div><label style="font-size:0.72rem; color:var(--text-dim);">Message Body (EL — Optional)</label><textarea id="bcBodyEl" rows="2" placeholder="Εξοπλίστε τη λέσχη σας..." style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;"></textarea></div>
        <button type="button" class="btn-admin btn-admin-primary" id="btnSendBroadcast">🚀 Send Promotional Broadcast</button>
        <div id="bcFeedback" style="display:none; font-size:0.82rem; font-weight:600;"></div>
      </div>
    </div>

    <div style="background:#0c0f16; border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:18px; max-height:440px; overflow:auto;">
      <strong style="color:#fff; display:block; margin-bottom:10px;">📋 Captured Leads &amp; Newsletter Subscribers (<?= count($leads) ?>)</strong>
      <table class="custom-table" style="font-size:0.8rem;">
        <thead><tr><th>Email</th><th>Source / Lang</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <?php if (empty($leads)): ?>
            <tr><td colspan="4" style="text-align:center; color:var(--text-dim); padding:16px;">No newsletter leads captured yet.</td></tr>
          <?php else: ?>
            <?php foreach ($leads as $ld): ?>
              <tr>
                <td>
                  <strong><?= htmlspecialchars($ld['email']) ?></strong>
                  <?php if (!empty($ld['club_name'])): ?><br><span style="color:var(--text-dim); font-size:0.74rem;"><?= htmlspecialchars($ld['club_name']) ?></span><?php endif; ?>
                </td>
                <td><code><?= htmlspecialchars($ld['source']) ?></code> &bull; <?= strtoupper((string)$ld['lang']) ?></td>
                <td><span class="badge <?= $ld['status'] === 'subscribed' ? 'badge-active' : 'badge-suspended' ?>"><?= strtoupper($ld['status']) ?></span></td>
                <td><button type="button" class="btn-admin" style="padding:2px 7px; color:#f87171;" onclick="deleteLead(<?= (int)$ld['id'] ?>)">🗑️</button></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>

      <?php if (!empty($broadcasts)): ?>
        <div style="margin-top:18px; padding-top:14px; border-top:1px solid rgba(255,255,255,0.08);">
          <strong style="color:#fff; font-size:0.84rem; display:block; margin-bottom:8px;">📤 Recent Broadcast Runs</strong>
          <?php foreach ($broadcasts as $bc): ?>
            <div style="display:flex; justify-content:space-between; font-size:0.76rem; padding:4px 0; color:var(--text-dim); border-bottom:1px solid rgba(255,255,255,0.04);">
              <span><?= htmlspecialchars($bc['subject_en']) ?> (<code><?= htmlspecialchars($bc['audience']) ?></code>)</span>
              <span style="color:#10b981;"><?= (int)$bc['sent_count'] ?> sent</span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- Promo Coupon Modal -->
<div id="couponModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.82); z-index:99999; align-items:center; justify-content:center; padding:20px;">
  <div style="background:#151922; border:1px solid rgba(245,158,11,0.35); border-radius:16px; width:100%; max-width:540px; padding:24px;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
      <h3 id="couponModalTitle" style="margin:0; color:#f2b134; font-family:'Outfit',sans-serif;">Create Promo Coupon</h3>
      <button type="button" onclick="document.getElementById('couponModal').style.display='none'" style="background:none; border:none; color:#94a3b8; font-size:1.3rem; cursor:pointer;">&times;</button>
    </div>
    <input type="hidden" id="cpId" value="0">
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px;">
      <div>
        <label style="font-size:0.75rem; color:#94a3b8;">Coupon Code</label>
        <input id="cpCode" placeholder="e.g. WELCOME20 or GIFT100" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px; text-transform:uppercase; font-family:monospace;">
      </div>
      <div>
        <label style="font-size:0.75rem; color:#94a3b8;">Coupon Type</label>
        <select id="cpType" onchange="syncCouponTypeFields()" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
          <option value="percent">Percentage Discount (%)</option>
          <option value="fixed">Fixed Price Voucher (€)</option>
          <option value="free_module">Free Add-On / GPS Module</option>
        </select>
      </div>
      <div id="cpPctWrap">
        <label style="font-size:0.75rem; color:#94a3b8;">Discount Percent (1–100%)</label>
        <input id="cpPct" type="number" min="1" max="100" value="20" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
      </div>
      <div id="cpEurWrap" style="display:none;">
        <label style="font-size:0.75rem; color:#94a3b8;">Fixed Credit Amount (EUR)</label>
        <input id="cpEur" type="number" step="0.01" min="0.50" value="100" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
      </div>
      <div id="cpModWrap" style="display:none;">
        <label style="font-size:0.75rem; color:#94a3b8;">Free Module / GPS Pack</label>
        <select id="cpMod" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
          <?php foreach ($addons as $ad): if ($ad['module_key'] === 'radar') continue; ?>
            <option value="<?= htmlspecialchars($ad['module_key']) ?>"><?= htmlspecialchars($ad['icon'] . ' ' . $ad['name_en']) ?> (€<?= number_format($ad['monthly_eur'], 2) ?>/mo)</option>
          <?php endforeach; ?>
          <?php foreach ($gpsTiers as $gt): ?>
            <option value="<?= htmlspecialchars($gt['slug']) ?>">📡 <?= htmlspecialchars($gt['name_en']) ?> (€<?= number_format($gt['monthly_eur'], 2) ?>/mo)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label style="font-size:0.75rem; color:#94a3b8;">Billing Cycle Scope</label>
        <select id="cpCycle" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
          <option value="all">All Cycles (Monthly &amp; Annual)</option>
          <option value="monthly">Monthly Only</option>
          <option value="annual">Annual Only</option>
        </select>
      </div>
      <div>
        <label style="font-size:0.75rem; color:#94a3b8;">Max Uses (0 = Unlimited)</label>
        <input id="cpMaxUses" type="number" min="0" value="0" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
      </div>
      <div>
        <label style="font-size:0.75rem; color:#94a3b8;">Min Order Amount (EUR, 0 = None)</label>
        <input id="cpMinEur" type="number" step="0.01" min="0" value="0" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
      </div>
      <div>
        <label style="font-size:0.75rem; color:#94a3b8;">Starts On (Optional)</label>
        <input id="cpStarts" type="date" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
      </div>
      <div>
        <label style="font-size:0.75rem; color:#94a3b8;">Expires On (Optional)</label>
        <input id="cpExpires" type="date" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
      </div>
      <div style="grid-column:span 2;">
        <label style="font-size:0.75rem; color:#94a3b8; display:block; margin-bottom:6px;">Target Packages (leave all unchecked for All Plans, e.g. check only Club 500)</label>
        <div style="display:flex; gap:12px; flex-wrap:wrap; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); padding:8px 10px; border-radius:6px;">
          <?php foreach ($packages as $pkg): ?>
            <label style="font-size:0.8rem;"><input type="checkbox" class="cp-plan-cb" value="<?= htmlspecialchars($pkg['slug']) ?>"> <?= htmlspecialchars($pkg['name_en']) ?></label>
          <?php endforeach; ?>
        </div>
      </div>
      <div>
        <label style="font-size:0.75rem; color:#94a3b8;">Description / Note</label>
        <input id="cpDesc" placeholder="e.g. Club 500 Launch Promo" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;">
      </div>
      <div style="display:flex; align-items:center; padding-top:14px;">
        <label style="font-size:0.84rem;"><input type="checkbox" id="cpIsActive" checked> Active &amp; Redeemable</label>
      </div>
    </div>
    <div style="display:flex; justify-content:flex-end; gap:10px;">
      <button type="button" class="btn-admin" onclick="document.getElementById('couponModal').style.display='none'">Cancel</button>
      <button type="button" class="btn-admin btn-admin-primary" onclick="saveCouponForm()">💾 Save Coupon</button>
    </div>
  </div>
</div>

<!-- Seasonal / Flash Campaign Modal -->
<div id="campaignModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.82); z-index:99999; align-items:center; justify-content:center; padding:20px;">
  <div style="background:#151922; border:1px solid rgba(245,158,11,0.35); border-radius:16px; width:100%; max-width:580px; padding:24px; max-height:92vh; overflow-y:auto;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
      <h3 id="campaignModalTitle" style="margin:0; color:#f2b134; font-family:'Outfit',sans-serif;">Create Seasonal Campaign</h3>
      <button type="button" onclick="document.getElementById('campaignModal').style.display='none'" style="background:none; border:none; color:#94a3b8; font-size:1.3rem; cursor:pointer;">&times;</button>
    </div>
    <input type="hidden" id="cmId" value="0">
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px;">
      <div><label style="font-size:0.75rem; color:#94a3b8;">Slug (Optional)</label><input id="cmSlug" placeholder="spring-riding-2026" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Linked Coupon Code</label><input id="cmCoupon" placeholder="SPRING25" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px; text-transform:uppercase; font-family:monospace;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Title (EN)</label><input id="cmTitleEn" placeholder="Spring Riding Season Sale" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Title (EL)</label><input id="cmTitleEl" placeholder="Ανοιξιάτικη Προσφορά Λεσχών" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Banner Text (EN)</label><input id="cmBannerEn" placeholder="25% off Club 500 & annual packs" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Banner Text (EL)</label><input id="cmBannerEl" placeholder="-25% στο πακέτο Club 500" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Badge (EN)</label><input id="cmBadgeEn" placeholder="FLASH SALE" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Badge (EL)</label><input id="cmBadgeEl" placeholder="ΠΡΟΣΦΟΡΑ" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Starts On (Optional)</label><input id="cmStarts" type="date" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
      <div><label style="font-size:0.75rem; color:#94a3b8;">Ends On (Countdown)</label><input id="cmEnds" type="date" style="width:100%; background:#0c0e14; border:1px solid rgba(255,255,255,0.12); color:#fff; padding:8px; border-radius:6px;"></div>
    </div>
    <div style="display:flex; gap:16px; flex-wrap:wrap; margin-bottom:16px; font-size:0.84rem;">
      <label><input type="checkbox" id="cmAutoApply" checked> Auto-apply discount &amp; show strikethrough pricing</label>
      <label><input type="checkbox" id="cmCountdown" checked> Show countdown timer</label>
      <label><input type="checkbox" id="cmIsActive" checked> Active now</label>
    </div>
    <div style="display:flex; justify-content:flex-end; gap:10px;">
      <button type="button" class="btn-admin" onclick="document.getElementById('campaignModal').style.display='none'">Cancel</button>
      <button type="button" class="btn-admin btn-admin-primary" onclick="saveCampaignForm()">💾 Save Campaign</button>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
