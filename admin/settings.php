<?php
/**
 * EasyRide Clubs SaaS — Platform Domain, Security, SMTP, Live Demo & Email Logs
 * Pure PHP & Native MySQL
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$demoCfg           = saas_demo_ensure_ready($db);
$retentionCfg      = saas_get_retention_config($db);
$appRootDomain     = (string)($settings['app_root_domain'] ?? SAAS_ROOT_DOMAIN);
$defaultGraceDays  = (int)($settings['grace_period_default_days'] ?? 14);
$adminEmailSetting = (string)($settings['admin_email'] ?? ($_SESSION['saas_admin_email'] ?? SAAS_SUPERADMIN_EMAIL));
$smtpCfg           = saas_get_smtp_config($db);

$emailLogs = $db->query("
    SELECT l.*, t.club_name
    FROM saas_email_logs l
    LEFT JOIN saas_tenants t ON l.tenant_id = t.id
    ORDER BY l.id DESC
    LIMIT 20
")->fetchAll();

$pageTitle = 'Platform, SMTP & Demo';
$pageSubtitle = 'Root domain, grace period defaults, Backoffice security, transactional SMTP & /demo sandbox';
$activeNav = 'settings';
$sectionPills = [
    ['href' => '#settings',     'icon' => '⚙️', 'label' => 'Platform & Security'],
    ['href' => '#smtp-email',   'icon' => '✉️', 'label' => 'SMTP & Dunning Cron'],
    ['href' => '#demo-sandbox', 'icon' => '🧪', 'label' => 'Live Demo (/demo)'],
    ['href' => '#email-logs',   'icon' => '📬', 'label' => 'Email Delivery Log (' . count($emailLogs) . ')'],
];

require __DIR__ . '/includes/layout_start.php';
?>

<!-- Master Platform, Grace Period & Security Card -->
<section class="data-card" id="settings" style="margin-bottom:28px;">
  <div class="data-header">
    <div>
      <div class="data-title">⚙️ Platform Domain, Grace Period &amp; Superadmin Security</div>
      <div style="font-size:0.8rem; color:var(--text-dim);">Configure live folder domain (e.g. <code>theeasyride.eu</code>), non-payment grace days, and Backoffice credentials.</div>
    </div>
    <button type="button" class="btn-admin btn-admin-primary" id="btnSavePlatformSettings">💾 Save Platform Settings</button>
  </div>
  <div style="padding:22px; display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:16px;">
    <div>
      <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Platform Root Domain</label>
      <input type="text" id="platformRootDomain" value="<?= htmlspecialchars($appRootDomain) ?>" placeholder="theeasyride.eu" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm); font-family:monospace;">
    </div>
    <div>
      <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Default Grace Period (Days)</label>
      <input type="number" id="graceDaysInput" min="1" max="90" value="<?= $defaultGraceDays ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm);">
    </div>
    <div>
      <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Superadmin Login Email</label>
      <input type="email" id="platformAdminEmail" value="<?= htmlspecialchars($adminEmailSetting) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm);">
    </div>
    <div>
      <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">New Admin Password (Optional)</label>
      <input type="password" id="platformAdminPass" placeholder="Leave blank to keep current" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm);">
    </div>
  </div>
  <div style="padding:0 22px 22px; border-top:1px solid rgba(255,255,255,0.06); margin-top:4px; padding-top:18px;">
    <div style="font-size:0.84rem; font-weight:700; color:var(--accent-amber); margin-bottom:10px;">
      ♻️ Suspended Club Retention &amp; Auto-Purge (Daily Cron DB Recycling)
    </div>
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:16px; align-items:end;">
      <div>
        <label style="display:block; font-size:0.76rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Auto-Purge Expired Clubs</label>
        <label style="display:flex; align-items:center; gap:8px; padding:10px 12px; background:var(--bg-input); border:1px solid var(--border-color); border-radius:var(--radius-sm); cursor:pointer;">
          <input type="checkbox" id="retentionEnabled" <?= $retentionCfg['enabled'] ? 'checked' : '' ?>>
          <span style="font-size:0.84rem; color:#fff;">Enable Automatic Cleanup &amp; Pool Recycling</span>
        </label>
      </div>
      <div>
        <label style="display:block; font-size:0.76rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Purge After Days Suspended</label>
        <input type="number" id="retentionSuspendedDays" min="7" max="3650" value="<?= (int)$retentionCfg['suspended_days'] ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm);">
      </div>
      <div>
        <label style="display:block; font-size:0.76rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Warning Email (Days Before Purge)</label>
        <input type="number" id="retentionWarnDays" min="0" max="60" value="<?= (int)$retentionCfg['warn_days'] ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm);">
      </div>
    </div>
    <div style="font-size:0.76rem; color:var(--text-dim); margin-top:8px;">
      When enabled, suspended clubs receive a final notice N days before deletion, then their tables/uploads are wiped and any Hostinger DB Pool slot returns to <code>AVAILABLE</code> while paid invoices stay preserved.
    </div>
  </div>
</section>

<!-- Transactional SMTP Email & Daily Dunning Cron Settings -->
<section class="data-card" id="smtp-email" style="margin-bottom:28px;">
  <div class="data-header" style="flex-wrap:wrap; gap:12px;">
    <div>
      <div class="data-title">✉️ Transactional SMTP Email &amp; Daily Dunning Automation</div>
      <div style="font-size:0.8rem; color:var(--text-dim);">Dispatches welcome credentials, payment receipts, grace-period warnings, and suspension notices.</div>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
      <input type="email" id="smtpTestRecipient" value="<?= htmlspecialchars($adminEmailSetting) ?>" placeholder="Test email address" style="background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px 12px; border-radius:6px; font-size:0.82rem; min-width:210px;">
      <button type="button" class="btn-admin" id="btnSendTestEmail">📨 Send Test Email</button>
      <button type="button" class="btn-admin btn-admin-primary" id="btnSaveSmtpSettings">💾 Save SMTP</button>
    </div>
  </div>
  <div style="padding:22px; display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:14px;">
    <div>
      <label style="font-size:0.75rem; color:var(--text-dim); display:block; margin-bottom:6px;">SMTP Transport</label>
      <label style="display:flex; align-items:center; gap:8px; font-size:0.86rem; background:var(--bg-input); border:1px solid var(--border-color); padding:9px 12px; border-radius:6px; cursor:pointer;">
        <input type="checkbox" id="smtpEnabled" <?= $smtpCfg['enabled'] ? 'checked' : '' ?>> Enable Live SMTP Delivery
      </label>
    </div>
    <div>
      <label style="font-size:0.75rem; color:var(--text-dim);">SMTP Host</label>
      <input type="text" id="smtpHost" value="<?= htmlspecialchars($smtpCfg['host']) ?>" placeholder="smtp.hostinger.com" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px; font-family:monospace;">
    </div>
    <div>
      <label style="font-size:0.75rem; color:var(--text-dim);">Port / Encryption</label>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
        <input type="number" id="smtpPort" value="<?= (int)$smtpCfg['port'] ?>" min="1" max="65535" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;">
        <select id="smtpEncryption" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;">
          <option value="tls" <?= $smtpCfg['encryption'] === 'tls' ? 'selected' : '' ?>>TLS (587)</option>
          <option value="ssl" <?= $smtpCfg['encryption'] === 'ssl' ? 'selected' : '' ?>>SSL (465)</option>
          <option value="none" <?= $smtpCfg['encryption'] === 'none' ? 'selected' : '' ?>>None</option>
        </select>
      </div>
    </div>
    <div>
      <label style="font-size:0.75rem; color:var(--text-dim);">SMTP Username</label>
      <input type="text" id="smtpUser" value="<?= htmlspecialchars($smtpCfg['user']) ?>" placeholder="noreply@theeasyride.eu" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;">
    </div>
    <div>
      <label style="font-size:0.75rem; color:var(--text-dim);">SMTP Password</label>
      <input type="password" id="smtpPass" value="<?= htmlspecialchars($smtpCfg['pass']) ?>" placeholder="SMTP password" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;">
    </div>
    <div>
      <label style="font-size:0.75rem; color:var(--text-dim);">From Email</label>
      <input type="email" id="smtpFromEmail" value="<?= htmlspecialchars($smtpCfg['from_email']) ?>" placeholder="noreply@theeasyride.eu" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;">
    </div>
    <div>
      <label style="font-size:0.75rem; color:var(--text-dim);">From Sender Name</label>
      <input type="text" id="smtpFromName" value="<?= htmlspecialchars($smtpCfg['from_name']) ?>" placeholder="EasyRide Clubs" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:8px; border-radius:6px;">
    </div>
    <div>
      <label style="font-size:0.75rem; color:var(--text-dim);">Hostinger Daily Cron Command</label>
      <code style="display:block; background:#090b0e; border:1px solid rgba(245,158,11,0.3); color:#f2b134; padding:9px 10px; border-radius:6px; font-size:0.76rem; word-break:break-all;">0 3 * * * php <?= str_replace('\\', '/', dirname(__DIR__)) ?>/saas/cron_dunning.php</code>
    </div>
  </div>
  <div id="smtpFeedback" style="display:none; margin:0 22px 18px; padding:10px 14px; border-radius:8px; font-size:0.84rem; font-weight:600;"></div>
</section>

<!-- Live Demo Sandbox (/demo with demo_ table prefix & 24h auto-reset) -->
<section class="data-card" id="demo-sandbox" style="margin-bottom:28px;">
  <div class="data-header">
    <div>
      <div class="data-title">🧪 Live Demo Sandbox (<code>/demo</code> &bull; Table Prefix: <code>demo_</code>)</div>
      <div style="font-size:0.8rem; color:var(--text-dim);">
        Runs inside <code><?= htmlspecialchars(SAAS_DB_NAME) ?></code> using <code>demo_*</code> prefixed tables &bull;
        Next Auto-Reset in <strong style="color:var(--accent-amber); font-family:monospace;" data-demo-reset-ts="<?= (int)$demoCfg['next_reset_ts'] ?>">--:--:--</strong>
      </div>
    </div>
    <div style="display:flex; gap:10px; flex-wrap:wrap;">
      <a href="<?= htmlspecialchars($demoCfg['login_href']) ?>" target="_blank" class="btn-admin" style="text-decoration:none;">🔗 Open /demo</a>
      <button type="button" class="btn-admin" id="btnResetDemoNow" style="border-color:#f59e0b; color:#fbbf24;">🔄 Reset Demo DB Now</button>
      <button type="button" class="btn-admin btn-admin-primary" id="btnSaveDemoSettings">💾 Save &amp; Refresh Demo</button>
    </div>
  </div>
  <div style="padding:22px; display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:16px;">
    <div>
      <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Demo Status</label>
      <label style="display:flex; align-items:center; gap:8px; padding:10px 12px; background:var(--bg-input); border:1px solid var(--border-color); border-radius:var(--radius-sm); cursor:pointer;">
        <input type="checkbox" id="demoEnabledChk" <?= $demoCfg['enabled'] ? 'checked' : '' ?>>
        <span style="font-size:0.86rem; color:#fff;">Enable Public <code>/demo</code></span>
      </label>
    </div>
    <div>
      <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Auto-Reset Interval (Hours)</label>
      <input type="number" id="demoResetHours" min="1" max="168" value="<?= (int)$demoCfg['reset_hours'] ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm);">
    </div>
    <div>
      <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Demo Admin Email</label>
      <input type="email" id="demoAdminEmail" value="<?= htmlspecialchars($demoCfg['admin_email']) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm);">
    </div>
    <div>
      <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Demo Admin Password</label>
      <input type="text" id="demoAdminPassword" value="<?= htmlspecialchars($demoCfg['admin_password']) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm); font-family:monospace;">
    </div>
    <div>
      <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Demo Rider Email</label>
      <input type="email" id="demoUserEmail" value="<?= htmlspecialchars($demoCfg['user_email']) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm);">
    </div>
    <div>
      <label style="display:block; font-size:0.78rem; font-weight:700; color:var(--text-muted); margin-bottom:6px; text-transform:uppercase;">Demo Rider Password</label>
      <input type="text" id="demoUserPassword" value="<?= htmlspecialchars($demoCfg['user_password']) ?>" style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); color:#fff; padding:10px 12px; border-radius:var(--radius-sm); font-family:monospace;">
    </div>
  </div>
  <div id="demoFeedback" style="display:none; margin:0 22px 18px; padding:10px 14px; border-radius:8px; font-size:0.84rem; font-weight:600;"></div>
</section>

<!-- Transactional Email Delivery Log -->
<section class="data-card" id="email-logs">
  <div class="data-header">
    <div>
      <div class="data-title">📬 Transactional Email Delivery Log</div>
      <span style="font-size:0.8rem; color:var(--text-dim);">Latest welcome credentials, receipts, grace warnings &amp; suspension notices (newest 20)</span>
    </div>
  </div>
  <div class="table-wrap">
    <table class="custom-table">
      <thead>
        <tr>
          <th>Time</th>
          <th>Club</th>
          <th>Type</th>
          <th>Recipient</th>
          <th>Subject</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($emailLogs)): ?>
          <tr><td colspan="6" style="text-align:center; color:var(--text-dim); padding:18px;">No transactional emails recorded yet.</td></tr>
        <?php else: ?>
          <?php foreach ($emailLogs as $el): ?>
            <tr>
              <td style="font-size:0.78rem; color:var(--text-dim);"><?= htmlspecialchars($el['created_at']) ?></td>
              <td><?= htmlspecialchars($el['club_name'] ?? 'Platform') ?></td>
              <td><span class="badge" style="background:rgba(255,255,255,0.06); text-transform:uppercase;"><?= htmlspecialchars($el['template_type']) ?></span></td>
              <td style="font-size:0.82rem;"><?= htmlspecialchars($el['recipient']) ?></td>
              <td style="font-size:0.82rem;"><?= htmlspecialchars($el['subject']) ?></td>
              <td>
                <span class="badge <?= $el['status'] === 'sent' ? 'badge-active' : ($el['status'] === 'logged' ? 'badge-grace' : 'badge-suspended') ?>" title="<?= htmlspecialchars($el['error_message'] ?? '') ?>">
                  <?= htmlspecialchars(strtoupper($el['status'])) ?>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php
$extraFooterHtml = saas_demo_countdown_script();
require __DIR__ . '/includes/layout_end.php';
?>
