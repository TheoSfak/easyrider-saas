<?php
/**
 * EasyRide Clubs SaaS — Shared Live Demo Sandbox & 24h Countdown Showcase Card
 * Included on public portal pages (`index.php`, `pricing.php`).
 */
require_once __DIR__ . '/../saas/config.php';
require_once __DIR__ . '/../saas/demo_manager.php';

$demoCfg  = saas_demo_get_config();
$demoIsEl = (function_exists('site_lang') && site_lang() === 'el');
$demoHref = $demoCfg['login_href'];
?>
<div class="demo-showcase-card" style="background:linear-gradient(135deg, rgba(232,121,44,0.12) 0%, rgba(16,20,28,0.96) 55%); border:1px solid rgba(245,158,11,0.38); border-radius:16px; padding:22px 24px; margin:22px 0 28px; box-shadow:0 14px 36px rgba(0,0,0,0.35);">
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:14px;">
    <div>
      <span style="display:inline-block; background:rgba(245,158,11,0.18); color:#fbbf24; border:1px solid rgba(245,158,11,0.4); font-size:0.74rem; font-weight:800; padding:3px 10px; border-radius:999px; letter-spacing:0.04em; margin-bottom:6px;">
        &#9889; <?= $demoIsEl ? 'ΖΩΝΤΑΝΟ DEMO • ΕΠΑΝΑΦΟΡΑ ΚΑΘΕ ' . (int)$demoCfg['reset_hours'] . ' ΩΡΕΣ' : 'LIVE SANDBOX DEMO • RESETS EVERY ' . (int)$demoCfg['reset_hours'] . 'H' ?>
      </span>
      <h3 style="margin:0; font-family:'Outfit',sans-serif; font-size:1.3rem; color:#fff;">
        <?= $demoIsEl ? 'Δοκιμάστε Όλη την Εφαρμογή Λέσχης Πριν Εγγραφείτε' : 'Test-Drive the Full Club App Before Subscribing' ?>
      </h3>
      <div style="font-size:0.84rem; color:#94a3b8; margin-top:4px;">
        <?= $demoIsEl ? 'Ξεχωριστό περιβάλλον demo στο' : 'Dedicated sandbox instance at' ?>
        <code style="color:#fbbf24; background:rgba(0,0,0,0.35); padding:2px 7px; border-radius:6px;"><?= htmlspecialchars($demoCfg['club_display_url']) ?></code>
      </div>
    </div>

    <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
      <div style="background:#090b0f; border:1px solid rgba(245,158,11,0.35); border-radius:10px; padding:8px 14px; text-align:center;">
        <div style="font-size:0.68rem; text-transform:uppercase; letter-spacing:0.06em; color:#94a3b8;"><?= $demoIsEl ? 'Επόμενο Reset σε' : 'Next Reset In' ?></div>
        <div style="font-family:monospace; font-size:1.1rem; font-weight:800; color:#fbbf24;" data-demo-reset-ts="<?= (int)$demoCfg['next_reset_ts'] ?>">--:--:--</div>
      </div>
      <a href="<?= htmlspecialchars($demoHref) ?>" class="btn btn-primary">
        <?= $demoIsEl ? 'Άνοιγμα Ζωντανού Demo →' : 'Launch Live Demo →' ?>
      </a>
    </div>
  </div>

  <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:12px;">
    <div style="background:rgba(9,11,15,0.75); border:1px solid rgba(255,255,255,0.08); border-radius:10px; padding:12px 14px;">
      <div style="font-size:0.72rem; font-weight:700; text-transform:uppercase; color:#fbbf24; margin-bottom:4px;">
        <?= $demoIsEl ? 'Λογαριασμός Διαχειριστή (Admin / Road Captain)' : 'Admin Login (Road Captain)' ?>
      </div>
      <div style="font-size:0.84rem; color:#e2e8f0; word-break:break-all;">
        Email: <code><?= htmlspecialchars($demoCfg['admin_email']) ?></code><br>
        <?= $demoIsEl ? 'Κωδικός' : 'Password' ?>: <code><?= htmlspecialchars($demoCfg['admin_password']) ?></code>
      </div>
    </div>
    <div style="background:rgba(9,11,15,0.75); border:1px solid rgba(255,255,255,0.08); border-radius:10px; padding:12px 14px;">
      <div style="font-size:0.72rem; font-weight:700; text-transform:uppercase; color:#38bdf8; margin-bottom:4px;">
        <?= $demoIsEl ? 'Λογαριασμός Μέλους (Rider)' : 'Member Login (Rider)' ?>
      </div>
      <div style="font-size:0.84rem; color:#e2e8f0; word-break:break-all;">
        Email: <code><?= htmlspecialchars($demoCfg['user_email']) ?></code><br>
        <?= $demoIsEl ? 'Κωδικός' : 'Password' ?>: <code><?= htmlspecialchars($demoCfg['user_password']) ?></code>
      </div>
    </div>
  </div>
</div>
<?= saas_demo_countdown_script() ?>
