<?php
/**
 * EasyRide Clubs SaaS — Shared Dedicated Module Detail Page Template
 * Expects `$moduleKey` to be defined by the entry script (e.g. `module-radar.php`).
 */

declare(strict_types=1);

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/../saas/config.php';
require_once __DIR__ . '/../saas/catalog.php';
require_once __DIR__ . '/../saas/module_pages_catalog.php';

$isEl = (site_lang() === 'el');
$spec = saas_get_module_page_spec((string)($moduleKey ?? ''), $isEl);
if (!$spec) {
    header('Location: modules.php');
    exit;
}

$liveAddons   = saas_get_addons(true);
$livePackages = saas_get_packages(true);

$addonPriceEur = 0.0;
$includedPlans = [];
foreach ($liveAddons as $la) {
    if ($la['module_key'] === $spec['addon_key']) {
        $addonPriceEur = (float)$la['monthly_eur'];
        break;
    }
}
foreach ($livePackages as $lp) {
    $mods = $lp['included_modules'] ?? [];
    if (in_array($spec['module_flag'], $mods, true) || in_array($spec['addon_key'], $mods, true)) {
        $includedPlans[] = $isEl ? $lp['name_el'] : $lp['name_en'];
    }
}

$pageTitle = $spec['title'] . ' — EasyRide Clubs';
$pageDesc  = $spec['subtitle'];
$activeNav = 'modules';
$navModules = saas_module_nav_entries($isEl);

require_once __DIR__ . '/header.php';
?>
<style>
  .mod-hero-grid { display:grid; grid-template-columns:minmax(0,1.1fr) minmax(0,0.9fr); gap:36px; align-items:center; }
  .mod-pillars-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:22px; }
  .mod-metrics-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:14px; margin:28px 0 0; }
  .mod-sibling-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:14px; }
  @media (max-width: 900px) {
    .mod-hero-grid { grid-template-columns:minmax(0,1fr); gap:24px; }
  }
</style>

  <!-- Module Hero -->
  <section class="page-hero" style="padding-bottom:46px;">
    <div class="container">
      <div class="page-breadcrumb" style="margin-bottom:20px;">
        <a href="index.php"><?= $isEl ? 'Αρχική' : 'Home' ?></a> &bull;
        <a href="modules.php"><?= $isEl ? 'Υποσυστήματα' : 'Modules' ?></a> &bull;
        <span><?= htmlspecialchars($spec['title']) ?></span>
      </div>

      <div class="mod-hero-grid">
        <div>
          <span class="section-tag" style="margin-bottom:12px;"><?= htmlspecialchars($spec['badge']) ?></span>
          <h1 class="page-hero-title" style="text-align:left; font-size:clamp(2rem,4vw,3rem); margin-bottom:16px;">
            <?= htmlspecialchars($spec['icon']) ?> <span class="text-gradient"><?= htmlspecialchars($spec['title']) ?></span>
          </h1>
          <p class="page-hero-subtitle" style="text-align:left; margin:0 0 22px; max-width:none;">
            <?= htmlspecialchars($spec['subtitle']) ?>
          </p>

          <div style="display:flex; flex-wrap:wrap; gap:12px; align-items:center; margin-bottom:22px;">
            <span style="background:rgba(245,158,11,0.16); border:1px solid rgba(245,158,11,0.4); color:#fbbf24; padding:7px 14px; border-radius:999px; font-weight:800; font-size:0.88rem;">
              +€<?= htmlspecialchars(rtrim(rtrim(number_format($addonPriceEur, 2, '.', ''), '0'), '.')) ?> / <?= $isEl ? 'μήνα (Add-On)' : 'month (Add-On)' ?>
            </span>
            <?php if (!empty($includedPlans)): ?>
              <span style="background:rgba(16,185,129,0.14); border:1px solid rgba(16,185,129,0.35); color:#6ee7b7; padding:7px 14px; border-radius:999px; font-weight:700; font-size:0.82rem;">
                &#10003; <?= $isEl ? 'Περιλαμβάνεται στα: ' : 'Included free in: ' ?><?= htmlspecialchars(implode(', ', $includedPlans)) ?>
              </span>
            <?php endif; ?>
          </div>

          <div style="display:flex; flex-wrap:wrap; gap:12px;">
            <button type="button" class="btn btn-primary open-checkout-btn" data-plan="club-150">
              <?= $isEl ? 'Ενεργοποίηση σε Νέα Λέσχη →' : 'Launch Club With This Module →' ?>
            </button>
            <a href="<?= htmlspecialchars(saas_club_href('demo')) ?>" class="btn btn-secondary">
              <?= $isEl ? 'Δοκιμή στο Live Demo (/demo)' : 'Try Live in /demo' ?>
            </a>
            <a href="stack-calculator.php" class="btn btn-secondary">
              🧮 <?= $isEl ? 'Υπολογιστής Κόστους' : 'Stack Calculator' ?>
            </a>
          </div>
        </div>

        <div style="background:#10141c; border:1px solid rgba(255,255,255,0.1); border-radius:18px; overflow:hidden; box-shadow:0 24px 60px rgba(0,0,0,0.55);">
          <img src="<?= htmlspecialchars($spec['hero_img']) ?>" alt="<?= htmlspecialchars($spec['title']) ?>" style="width:100%; height:290px; object-fit:cover; display:block;">
          <div style="padding:18px 20px; border-top:1px solid rgba(255,255,255,0.08); font-size:0.88rem; color:#cbd5e1; line-height:1.6;">
            <?= htmlspecialchars($spec['overview']) ?>
          </div>
        </div>
      </div>

      <div class="mod-metrics-grid">
        <?php foreach ($spec['metrics'] as $met): ?>
          <div style="background:#121620; border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:16px 18px;">
            <div style="font-family:'Outfit',sans-serif; font-size:1.3rem; font-weight:800; color:#f2b134; margin-bottom:4px;"><?= htmlspecialchars($met['val']) ?></div>
            <div style="font-size:0.82rem; color:#94a3b8;"><?= htmlspecialchars($met['lbl']) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- 4 Deep-Dive Pillars -->
  <section class="section">
    <div class="container">
      <div class="section-header">
        <span class="section-tag"><?= $isEl ? 'Αναλυτική Παρουσίαση' : 'Detailed Breakdown' ?></span>
        <h2 class="section-title"><?= $isEl ? 'Τι Περιλαμβάνει & Πώς Βοηθά τη Λέσχη' : 'What It Does & How Your Club Uses It' ?></h2>
      </div>

      <div class="mod-pillars-grid">
        <?php foreach ($spec['pillars'] as $pil): ?>
          <div style="background:#121620; border:1px solid rgba(255,255,255,0.08); border-radius:16px; padding:26px;">
            <div style="font-size:2rem; margin-bottom:12px;"><?= htmlspecialchars($pil['icon']) ?></div>
            <h3 style="font-family:'Outfit',sans-serif; font-size:1.22rem; margin:0 0 10px; color:#fff;"><?= htmlspecialchars($pil['title']) ?></h3>
            <p style="margin:0; font-size:0.9rem; color:#94a3b8; line-height:1.65;"><?= htmlspecialchars($pil['desc']) ?></p>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- Step-by-Step Workflow & FAQ -->
  <section class="section" style="background:#090b0e; border-top:1px solid rgba(255,255,255,0.06);">
    <div class="container">
      <div class="mod-hero-grid" style="align-items:start;">
        <div style="background:#121620; border:1px solid rgba(255,255,255,0.08); border-radius:16px; padding:28px;">
          <span class="section-tag" style="margin-bottom:10px;"><?= $isEl ? 'Ροή Εργασίας στην Εφαρμογή' : 'Real In-App Workflow' ?></span>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.35rem; margin:0 0 16px; color:#fff;">
            <?= $isEl ? 'Βήμα-Βήμα Λειτουργία' : 'Step-by-Step Operational Flow' ?>
          </h3>
          <div style="display:flex; flex-direction:column; gap:12px;">
            <?php foreach ($spec['workflows'] as $wf): ?>
              <div style="background:#0b0e14; border:1px solid rgba(255,255,255,0.07); border-radius:10px; padding:12px 14px; font-size:0.9rem; color:#e2e8f0; line-height:1.55;">
                <?= htmlspecialchars($wf) ?>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div style="background:#121620; border:1px solid rgba(255,255,255,0.08); border-radius:16px; padding:28px;">
          <span class="section-tag" style="margin-bottom:10px;">FAQ</span>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.35rem; margin:0 0 16px; color:#fff;">
            <?= $isEl ? 'Συχνές Ερωτήσεις Υποσυστήματος' : 'Module Questions & Integration' ?>
          </h3>
          <div style="display:flex; flex-direction:column; gap:14px;">
            <?php foreach ($spec['faqs'] as $fq): ?>
              <div style="background:#0b0e14; border:1px solid rgba(255,255,255,0.07); border-radius:10px; padding:14px 16px;">
                <div style="font-weight:700; color:#fbbf24; margin-bottom:6px; font-size:0.95rem;"><?= htmlspecialchars($fq['q']) ?></div>
                <div style="font-size:0.88rem; color:#94a3b8; line-height:1.6;"><?= htmlspecialchars($fq['a']) ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Explore Other Dedicated Modules -->
  <section class="section">
    <div class="container">
      <div class="section-header">
        <span class="section-tag"><?= $isEl ? 'Ολοκληρωμένο Οικοσύστημα' : 'Full Ecosystem' ?></span>
        <h2 class="section-title"><?= $isEl ? 'Εξερευνήστε Όλα τα Υποσυστήματα' : 'Explore All Dedicated Modules & Tools' ?></h2>
      </div>
      <div class="mod-sibling-grid">
        <?php foreach ($navModules as $nm):
          $isCurrent = ($nm['key'] === $spec['key']);
        ?>
          <a href="<?= htmlspecialchars($nm['href']) ?>" style="text-decoration:none; background:<?= $isCurrent ? 'rgba(232,121,44,0.14)' : '#121620' ?>; border:1px solid <?= $isCurrent ? 'rgba(232,121,44,0.55)' : 'rgba(255,255,255,0.08)' ?>; border-radius:14px; padding:18px; display:block; color:inherit;">
            <div style="font-size:1.4rem; margin-bottom:6px;"><?= htmlspecialchars($nm['icon']) ?></div>
            <div style="font-family:'Outfit',sans-serif; font-weight:700; font-size:1rem; color:#fff; margin-bottom:4px;"><?= htmlspecialchars($nm['label']) ?></div>
            <div style="font-size:0.8rem; color:#94a3b8; line-height:1.45;"><?= htmlspecialchars($nm['short']) ?></div>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

<?php require_once __DIR__ . '/footer.php'; ?>
