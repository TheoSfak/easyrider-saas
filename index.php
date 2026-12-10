<?php
/**
 * EasyRide Clubs SaaS — Main Homepage (Visual-First Command, Bilingual EN/EL)
 * Pure PHP & Native MySQL
 */

require_once __DIR__ . '/saas/tenant_router.php';
$customDomainSlug = EasyRideTenantRouter::resolveCustomDomainSlug();
if ($customDomainSlug !== null) {
    header('Location: ' . saas_club_href($customDomainSlug));
    exit;
}

require_once __DIR__ . '/includes/i18n.php';
$isGreek   = (site_lang() === 'el');
$pageTitle = $isGreek
    ? 'EasyRide Clubs — Το Λειτουργικό Σύστημα για Λέσχες Μοτοσικλετιστών'
    : 'EasyRide Clubs — The Operating System for Motorcycle Clubs';
$pageDesc  = $isGreek
    ? 'Live GPS ραντάρ κομβόι, Ride Mode τιμονιού, πολυήμερες εκδρομές και συνδρομές μελών για κάθε λέσχη.'
    : 'Live GPS convoy radar, handlebar Ride Mode, multi-day tours, and club dues in one private portal.';
$activeNav = 'home';
$extraCss  = ['css/tactical-home.css'];
$bodyClass = 'tactical-page';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/saas/catalog.php';

$rootDomain   = defined('SAAS_ROOT_DOMAIN') ? SAAS_ROOT_DOMAIN : 'theeasyride.eu';
$livePackages = saas_get_packages(true);
$liveGpsTiers = saas_get_gps_tiers(true);
$memberScale  = saas_get_member_scale_config();
$liveAddons   = array_values(array_filter(saas_get_addons(true), static fn($a) => $a['module_key'] !== 'radar'));

// Hero 4-slide visual scenes
$heroScenes = [
    [
        'id'      => 'convoy',
        'thumb'   => $isGreek ? 'Κομβόι Δρόμου' : 'Road Convoy',
        'tag'     => $isGreek ? 'LIVE TELEMETRY • ΣΤΑΔΙΟ 02' : 'LIVE TELEMETRY • STAGE 02',
        'title'   => $isGreek ? 'Πραγματικός Έλεγχος Κομβόι & Ουραγού' : 'Full Pack Visibility & Sweeper Lock',
        'sub'     => $isGreek ? 'Ενεργό Live GPS για έως 30 αναβάτες' : 'Active Live GPS across up to 30 riders',
        'speed'   => '94 km/h',
        'gap'     => '310m OK',
        'status'  => $isGreek ? 'ΣΥΝΔΕΔΕΜΕΝΟ' : 'LIVE',
        'img'     => 'assets/images/hero-motorcycle-action.jpg',
    ],
    [
        'id'      => 'cockpit',
        'thumb'   => $isGreek ? 'Χάρτης GPS' : 'GPS Radar Map',
        'tag'     => $isGreek ? 'ΟΔΗΓΟΣ ΤΙΜΟΝΙΟΥ • WAKE-LOCK' : 'HANDLEBAR COCKPIT • WAKE-LOCK',
        'title'   => $isGreek ? 'Χάρτης Διαδρομής & Σημεία SOS' : 'Live Route Radar & 1-Tap SOS',
        'sub'     => $isGreek ? 'Offline αποθήκευση σε βουνά & τούνελ' : 'Auto-cached telemetry in mountain passes',
        'speed'   => '78 km/h',
        'gap'     => '18 Riders',
        'status'  => 'WAKE ON',
        'img'     => 'assets/images/cockpit-gps-route.jpg',
    ],
    [
        'id'      => 'tours',
        'thumb'   => $isGreek ? 'Ορεινά Περάσματα' : 'Alpine Passes',
        'tag'     => $isGreek ? 'ΠΟΛΥΗΜΕΡΕΣ ΕΚΔΡΟΜΕΣ & GPX' : 'MULTI-DAY TOURS & GPX',
        'title'   => $isGreek ? 'Στάδια Ημέρας, Καύσιμα & Ξενοδοχεία' : 'Daily Stages, Fuel & Hotel Pins',
        'sub'     => $isGreek ? 'RSVP μελών & κατανομή θέσεων' : 'Rider RSVPs & live roster dispatch',
        'speed'   => '142 km',
        'gap'     => '28 RSVP',
        'status'  => 'READY',
        'img'     => 'assets/images/hero-mountain-lean.jpg',
    ],
    [
        'id'      => 'overland',
        'thumb'   => $isGreek ? 'Στόλοι 4x4' : '4x4 Overland',
        'tag'     => $isGreek ? 'ΣΤΟΛΟΙ 4X4 & EXPEDITIONS' : '4X4 FLEETS & OVERLAND',
        'title'   => $isGreek ? 'Σαφάρι, Overland & Απεγκλωβισμός' : 'Desert Safari & Winch Recovery',
        'sub'     => $isGreek ? 'Ενιαίο ραντάρ για μοτο & 4x4 οχήματα' : 'Unified GPS & convoy safety off-road',
        'speed'   => '2,640 m',
        'gap'     => '14 Rigs',
        'status'  => 'TRACKED',
        'img'     => 'assets/images/safari-overland-fleet.jpg',
    ],
];

// Concise 6-tab visual spotlight payload
$tacticalCaps = [
    'radar' => [
        'tab'     => $isGreek ? '📡 Live GPS Ραντάρ' : '📡 Live GPS Radar',
        'tag'     => $isGreek ? 'ΕΠΙΧΕΙΡΗΣΙΑΚΟ (5–30 ΘΕΣΕΙΣ)' : 'OPERATIONS (5–30 SLOTS)',
        'title'   => $isGreek ? 'Ζωντανός Χάρτης Κομβόι & Ουραγού' : 'Real-Time Convoy & Sweeper Map',
        'desc'    => $isGreek
            ? 'Ελέγξτε όλο το κομβόι σε έναν χάρτη με switch ενεργοποίησης ανά συμμετέχοντα.'
            : 'Track Road Captain, pack riders, and Sweeper on one live map with per-rider switches.',
        'bullets' => $isGreek
            ? ['Offline αποθήκευση στίγματος σε κοιλάδες', '1-Tap ειδοποιήσεις Βλάβης, Καυσίμων & SOS', 'Κοινό pool θέσεων GPS σε παράλληλες εκδρομές']
            : ['Automatic GPS buffering through dead zones', '1-tap Breakdown, Fuel Stop & SOS signals', 'Shared GPS slot pool across concurrent same-day rides'],
        'img'     => 'assets/images/cockpit-gps-route.jpg',
        'href'    => 'module-radar.php',
    ],
    'ridemode' => [
        'tab'     => $isGreek ? '📱 Ride Mode Τιμονιού' : '📱 Handlebar Ride Mode',
        'tag'     => $isGreek ? 'ΒΑΣΙΚΟ ΥΠΟΣΥΣΤΗΜΑ' : 'CORE INCLUDED',
        'title'   => $isGreek ? 'Μεγάλα Κουμπιά για Γάντια & Ήλιο' : 'Glove-Friendly Wake-Lock Screen',
        'desc'    => $isGreek
            ? 'Κρατά την οθόνη ενεργή πάνω στο τιμόνι με άμεση επικοινωνία προς τους αρχηγούς.'
            : 'Keeps the phone screen awake on the handlebar with instant telemetry status buttons.',
        'bullets' => $isGreek
            ? ['Hardware Screen Wake-Lock κατά τη διαδρομή', 'Άμεση αποστολή φωνητικών μηνυμάτων', 'Κοντινότεροι συνεργάτες οδικής στον χάρτη']
            : ['Hardware Wake-Lock active during rides', 'Instant push-to-talk / voice updates', 'Nearby roadside assistance pinned live'],
        'img'     => 'assets/images/hero-mountain-lean.jpg',
        'href'    => 'features.php',
    ],
    'tours' => [
        'tab'     => $isGreek ? '🗺️ Πολυήμερες Εκδρομές' : '🗺️ Multi-Day Tours',
        'tag'     => $isGreek ? 'ΒΑΣΙΚΟ ΥΠΟΣΥΣΤΗΜΑ' : 'CORE INCLUDED',
        'title'   => $isGreek ? 'Στάδια Ημερών, GPX & Συμμετοχές' : 'Daily Stages, GPX & Rider RSVPs',
        'desc'    => $isGreek
            ? 'Οργανώστε πολυήμερα ταξίδια με ξενοδοχεία, σημεία συνάντησης και replay διαδρομής.'
            : 'Plan weekend runs and multi-day rallies with GPX routes, hotels, and ride replays.',
        'bullets' => $isGreek
            ? ['Αυτόματα αρχεία GPX & ημερήσιο πρόγραμμα', 'Εγκρίσεις συμμετοχής & κάλυψη θέσεων', 'Δημόσιο Replay χάρτη μετά τη λήξη']
            : ['Downloadable GPX tracks per daily stage', 'One-click participation approval & capacity bars', 'Shareable post-ride replay map'],
        'img'     => 'assets/images/convoy-pack-ride.jpg',
        'href'    => 'features.php',
    ],
    'treasury' => [
        'tab'     => $isGreek ? '💳 Ταμείο & Συνδρομές' : '💳 Treasury & Dues',
        'tag'     => $isGreek ? 'ΠΡΟΣΘΕΤΟ (+€10/ΜΗΝΑ)' : 'ADD-ON (+€10/MO)',
        'title'   => $isGreek ? 'Αυτόματες Συνδρομές & Αποδείξεις' : 'Automated Club Dues & Receipts',
        'desc'    => $isGreek
            ? 'Εισπράξτε ετήσιες συνδρομές με υπενθυμίσεις λήξης, Stripe και Ελληνικό IRIS QR.'
            : 'Collect member dues with automated expiry reminders, Stripe cards, and instant PDF receipts.',
        'bullets' => $isGreek
            ? ['Ελληνικό IRIS QR + κάρτες + μετρητά', 'Εκτυπώσιμες αποδείξεις με αρίθμηση', 'Ειδοποιήσεις πριν τη λήξη συνδρομής']
            : ['Stripe, SEPA, and IRIS QR payment tracking', 'Instant numbered PDF dues receipts', 'Scheduled renewal reminders to members'],
        'img'     => 'assets/images/riders-brotherhood-summit.jpg',
        'href'    => 'module-treasury.php',
    ],
    'roster' => [
        'tab'     => $isGreek ? '🏍️ Γκαράζ & ICE' : '🏍️ Garage & ICE Vault',
        'tag'     => $isGreek ? 'ΒΑΣΙΚΟ ΥΠΟΣΥΣΤΗΜΑ' : 'CORE INCLUDED',
        'title'   => $isGreek ? 'Μητρώο Μελών, Οχήματα & Υγεία ICE' : 'Club Roster, Bikes & ICE Medical',
        'desc'    => $isGreek
            ? 'Όλα τα ενεργά μέλη, οι μοτοσικλέτες και τα τηλέφωνα ανάγκης σε ασφαλή βάση.'
            : 'Manage active members, motorcycle plates, blood types, and ICE emergency contacts securely.',
        'bullets' => $isGreek
            ? ['Μόνο τα ενεργά μέλη μετράνε στο πλάνο', 'Αυτόματος έλεγχος ορίου & ρόλοι αξιωματικών', 'Κρυπτογραφημένη κάρτα ICE για Road Captains']
            : ['Only active members count toward tier quota', 'Granular officer roles & custom permissions', 'Protected ICE emergency contacts for captains'],
        'img'     => 'assets/images/offroad-mountain-trail.jpg',
        'href'    => 'modules.php',
    ],
    'safari' => [
        'tab'     => $isGreek ? '🚙 4x4 Overland & Safari' : '🚙 4x4 Overland & Safari',
        'tag'     => $isGreek ? 'ΣΤΟΛΟΙ & OFF-ROAD' : 'FLEET & OFF-ROAD',
        'title'   => $isGreek ? 'Κομβόι 4x4, Σαφάρι & Απεγκλωβισμός' : '4x4 Safari Fleets & Winch Ops',
        'desc'    => $isGreek
            ? 'Ιδανικό και για τουριστικούς στόλους 4x4, αποστολές βουνού και mud trials.'
            : 'Built just as tough for 4x4 overland expeditions, dune safaris, and mud trophy stages.',
        'bullets' => $isGreek
            ? ['Σκαλωτές αποστάσεις σκόνης & ορατότητας', 'Συντονισμός οχήματος υποστήριξης (Unimog / 4x4)', 'Offline τοπογραφικό GPS εκτός δικτύου']
            : ['Dust-gap convoy telemetry & passenger manifests', 'Recovery winch & trailing sweeper dispatch', 'Offline mountain & desert waypoint navigation'],
        'img'     => 'assets/images/offroad-mud-trophy.jpg',
        'href'    => 'features.php',
    ],
];
?>

  <!-- Cinematic Visual Hero -->
  <header class="tactical-hero" id="hero">
    <div class="hero-backdrop" aria-hidden="true">
      <img id="heroBgImg" src="assets/images/hero-motorcycle-action.jpg" alt="">
    </div>

    <div class="container tactical-hero-grid">
      <div>
        <div class="status-chip"><span class="pulse-dot"></span> <?= $isGreek ? 'Multi-Club Cloud • EN / EL' : 'Multi-Club Cloud • Dedicated DB' ?></div>
        <h1>
          <?= $isGreek ? 'Ελέγξτε Κάθε Διαδρομή.' : 'Command Every Ride.' ?><br>
          <span class="tactical-grad-text"><?= $isGreek ? 'Όλα σε Μία Πύλη.' : 'Lead the Pack Live.' ?></span>
        </h1>
        <p class="tactical-hero-sub">
          <?= $isGreek
              ? 'Live GPS ραντάρ κομβόι, Ride Mode τιμονιού, πολυήμερες εκδρομές και συνδρομές μελών σε μία ιδιωτική εφαρμογή λέσχης.'
              : 'Live GPS convoy radar, handlebar Ride Mode, multi-day tours, and club dues in one private portal.' ?>
        </p>

        <div class="claim-box" id="domainChecker">
          <div class="claim-row">
            <span class="claim-prefix tactical-mono"><?= htmlspecialchars($rootDomain) ?>/</span>
            <input type="text" id="clubSlugInput" class="claim-input" placeholder="creteriders" value="creteriders" spellcheck="false" autocomplete="off" aria-label="Club URL slug">
            <a href="#packages" class="btn btn-primary btn-sm"><?= $isGreek ? 'Επιλογή Πακέτου →' : 'Launch Club →' ?></a>
          </div>
        </div>

        <div class="hero-cta-row">
          <a href="<?= htmlspecialchars(saas_club_href('demo')) ?>" class="btn btn-primary">
            ⚡ <?= $isGreek ? 'Δοκιμή Ζωντανού Demo' : 'Open Live Demo' ?>
          </a>
          <a href="#capabilities" class="btn btn-secondary">
            <?= $isGreek ? 'Δείτε τις Οθόνες' : 'Explore Platform' ?>
          </a>
        </div>

        <div class="tactical-trust">
          <span class="trust-pill">📡 <?= $isGreek ? '5–30 Live GPS Θέσεις' : '5–30 Live GPS Slots' ?></span>
          <span class="trust-pill">📱 <?= $isGreek ? 'Wake-Lock Τιμονιού' : 'Handlebar Wake-Lock' ?></span>
          <span class="trust-pill">🔒 <?= $isGreek ? 'Ξεχωριστή Βάση MySQL' : 'Isolated MySQL Vault' ?></span>
        </div>
      </div>

      <!-- Oversized Interactive Hero Visual Showcase -->
      <div class="hero-visual-wrap">
        <div class="cockpit-card">
          <div class="cockpit-img-wrap">
            <img id="heroStageImg" src="<?= htmlspecialchars($heroScenes[0]['img']) ?>" alt="EasyRide Live Telemetry">
            <div class="cockpit-overlay-hud">
              <div class="cockpit-top-pills">
                <span class="hud-tag tactical-mono" id="heroStageTag"><?= htmlspecialchars($heroScenes[0]['tag']) ?></span>
                <span class="hud-live-badge tactical-mono" id="heroStageUrl">● <?= htmlspecialchars($rootDomain) ?>/creteriders</span>
              </div>

              <div class="hud-bottom-strip">
                <div class="hud-caption">
                  <strong id="heroStageTitle"><?= htmlspecialchars($heroScenes[0]['title']) ?></strong>
                  <span id="heroStageSub"><?= htmlspecialchars($heroScenes[0]['sub']) ?></span>
                </div>
                <div class="hud-stats">
                  <div class="hud-stat"><div class="k"><?= $isGreek ? 'ΤΑΧΥΤΗΤΑ' : 'PACE' ?></div><div class="v" id="heroStat1"><?= htmlspecialchars($heroScenes[0]['speed']) ?></div></div>
                  <div class="hud-stat"><div class="k"><?= $isGreek ? 'ΚΟΜΒΟΪ' : 'SPREAD' ?></div><div class="v" style="color:var(--t-green);" id="heroStat2"><?= htmlspecialchars($heroScenes[0]['gap']) ?></div></div>
                  <div class="hud-stat"><div class="k">STATUS</div><div class="v" style="color:var(--t-amber);" id="heroStat3"><?= htmlspecialchars($heroScenes[0]['status']) ?></div></div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="hero-thumbs" id="heroSceneThumbs">
          <?php foreach ($heroScenes as $idx => $hs): ?>
            <button type="button" class="hero-thumb <?= $idx === 0 ? 'active' : '' ?>" data-scene="<?= $idx ?>">
              <img src="<?= htmlspecialchars($hs['img']) ?>" alt="<?= htmlspecialchars($hs['thumb']) ?>">
              <span><?= htmlspecialchars($hs['thumb']) ?></span>
            </button>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </header>

  <!-- Compact 4-Stat Strip -->
  <section class="metrics-bar">
    <div class="container metrics-grid">
      <div class="metric-cell"><strong>50–3,000</strong><span><?= $isGreek ? 'Ενεργά Μέλη Λέσχης' : 'Active Club Members' ?></span></div>
      <div class="metric-cell"><strong>5–30 GPS</strong><span><?= $isGreek ? 'Θέσεις Live Ραντάρ' : 'Concurrent Radar Slots' ?></span></div>
      <div class="metric-cell"><strong>&lt; 30s</strong><span><?= $isGreek ? 'Άμεση Ενεργοποίηση' : 'Instant Club Provisioning' ?></span></div>
      <div class="metric-cell"><strong>100%</strong><span><?= $isGreek ? 'Απομονωμένη Βάση' : 'Dedicated DB Vault' ?></span></div>
    </div>
  </section>

  <!-- Visual Feature Spotlight (Minimal Text, Big Photography) -->
  <section class="t-section" id="capabilities">
    <div class="container">
      <div class="t-sec-head">
        <div>
          <span class="t-sec-kicker"><?= $isGreek ? 'Μέσα στην Εφαρμογή' : 'Platform Spotlight' ?></span>
          <h2 class="t-sec-title"><?= $isGreek ? 'Όλα Όσα Χρειάζεται η Λέσχη' : 'Built for the Open Road' ?></h2>
        </div>
        <a href="features.php" class="btn btn-outline btn-sm"><?= $isGreek ? 'Όλες οι Λειτουργίες →' : 'All Features →' ?></a>
      </div>

      <div class="cap-pill-bar" id="capTabsHome">
        <?php $first = true; foreach ($tacticalCaps as $capKey => $capData): ?>
          <button type="button" class="cap-tab <?= $first ? 'active' : '' ?>" data-cap="<?= htmlspecialchars($capKey) ?>">
            <?= htmlspecialchars($capData['tab']) ?>
          </button>
        <?php $first = false; endforeach; ?>
      </div>

      <div class="cap-stage">
        <div class="cap-stage-media">
          <img id="capImgHome" src="<?= htmlspecialchars($tacticalCaps['radar']['img']) ?>" alt="Platform Preview">
        </div>
        <div class="cap-stage-body">
          <span class="t-sec-kicker" id="capTagHome"><?= htmlspecialchars($tacticalCaps['radar']['tag']) ?></span>
          <h3 id="capTitleHome"><?= htmlspecialchars($tacticalCaps['radar']['title']) ?></h3>
          <p id="capDescHome"><?= htmlspecialchars($tacticalCaps['radar']['desc']) ?></p>
          <ul class="cap-bullets" id="capListHome">
            <?php foreach ($tacticalCaps['radar']['bullets'] as $b): ?>
              <li><?= htmlspecialchars($b) ?></li>
            <?php endforeach; ?>
          </ul>
          <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <a href="#packages" class="btn btn-primary btn-sm"><?= $isGreek ? 'Προσθήκη στο Πακέτο' : 'Configure Plan' ?></a>
            <a href="<?= htmlspecialchars($tacticalCaps['radar']['href']) ?>" id="capMoreLink" class="btn btn-secondary btn-sm"><?= $isGreek ? 'Λεπτομέρειες →' : 'Learn More →' ?></a>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Big Visual Club & 4x4 Gallery -->
  <section class="t-section" id="fleet-examples" style="padding-top:0;">
    <div class="container">
      <div class="t-sec-head">
        <div>
          <span class="t-sec-kicker"><?= $isGreek ? 'Πραγματική Δράση' : 'Field Scenarios' ?></span>
          <h2 class="t-sec-title"><?= $isGreek ? 'Μοτοσικλέτες, Overland 4x4 & Σαφάρι' : 'Motorcycle Chapters & 4x4 Fleets' ?></h2>
        </div>
        <a href="how-it-works.php" class="btn btn-outline btn-sm"><?= $isGreek ? 'Πώς Λειτουργεί →' : 'How It Works →' ?></a>
      </div>

      <div class="gallery-grid">
        <div class="gal-card">
          <img src="assets/images/hero-motorcycle-action.jpg" alt="Crete Riders MC">
          <div class="gal-card-overlay">
            <span class="url tactical-mono"><?= htmlspecialchars($rootDomain) ?>/creteriders</span>
            <h4><?= $isGreek ? 'Λέσχες Μοτοσικλετιστών' : 'Motorcycle Chapters' ?></h4>
            <p><?= $isGreek ? 'Live ραντάρ & συνδρομές' : 'Live convoy radar & dues' ?></p>
          </div>
        </div>
        <div class="gal-card">
          <img src="assets/images/safari-overland-fleet.jpg" alt="4x4 Overland">
          <div class="gal-card-overlay">
            <span class="url tactical-mono"><?= htmlspecialchars($rootDomain) ?>/pindus-4x4</span>
            <h4><?= $isGreek ? 'Αποστολές 4x4 Overland' : '4x4 Overland Expeditions' ?></h4>
            <p><?= $isGreek ? 'Offline διαδρομές & winch' : 'Offline valleys & winch ops' ?></p>
          </div>
        </div>
        <div class="gal-card">
          <img src="assets/images/desert-safari-rally.jpg" alt="Desert Safari">
          <div class="gal-card-overlay">
            <span class="url tactical-mono"><?= htmlspecialchars($rootDomain) ?>/sahara-fleet</span>
            <h4><?= $isGreek ? 'Εμπορικά Σαφάρι Ερήμου' : 'Commercial Desert Safari' ?></h4>
            <p><?= $isGreek ? 'Λίστες επιβατών & στόλος' : 'Passenger manifests & fleet beacons' ?></p>
          </div>
        </div>
        <div class="gal-card">
          <img src="assets/images/offroad-mud-trophy.jpg" alt="Mud Trophy">
          <div class="gal-card-overlay">
            <span class="url tactical-mono"><?= htmlspecialchars($rootDomain) ?>/mud-trophy</span>
            <h4><?= $isGreek ? 'Off-Road Trials & Rallies' : 'Off-Road Trials & Rallies' ?></h4>
            <p><?= $isGreek ? 'Έλεγχος πυλών & διάσωση' : 'Gate stages & recovery truck dispatch' ?></p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Member-Based Packages + Live GPS Configurator -->
  <section class="t-section" id="packages" style="background:rgba(255,255,255,0.015); border-top:1px solid var(--t-border); border-bottom:1px solid var(--t-border);">
    <div class="container">
      <div class="t-sec-head">
        <div>
          <span class="t-sec-kicker"><?= $isGreek ? 'Ευέλικτη Τιμολόγηση' : 'Modular Pricing' ?></span>
          <h2 class="t-sec-title"><?= $isGreek ? 'Επιλέξτε Μέλη & Θέσεις Live GPS' : 'Size Your Roster & Live GPS Slots' ?></h2>
        </div>
        <a href="pricing.php" class="btn btn-outline btn-sm"><?= $isGreek ? 'Πλήρης Πίνακας Πακέτων →' : 'Full Comparison Matrix →' ?></a>
      </div>

      <div class="config-layout">
        <div>
          <div class="slider-card">
            <div class="slider-top">
              <div>
                <span style="font-size:0.82rem; color:var(--t-muted);"><?= __('est_members_lbl') ?></span>
                <strong class="tactical-display" style="font-size:1.45rem; color:var(--t-amber); margin-left:8px;"><span id="tacticalMemberCount">150</span> <?= __('riders_unit') ?></strong>
                <span style="font-size:0.74rem; color:#94a3b8; display:block;"><?= $isGreek ? 'Μόνο ενεργά μέλη — slider έως ' . number_format($memberScale['max_members']) : 'Active members only — slider up to ' . number_format($memberScale['max_members']) ?></span>
              </div>
              <div class="cycle-switch" id="tacticalCycleSwitch">
                <button type="button" class="cycle-btn active" data-cycle="monthly"><?= __('pricing_monthly') ?></button>
                <button type="button" class="cycle-btn" data-cycle="annual"><?= __('pricing_annual') ?></button>
              </div>
            </div>
            <input type="range" min="50" max="<?= (int)$memberScale['max_members'] ?>" step="50" value="150" id="tacticalMemberSlider" class="member-range">
          </div>

          <div class="pack-grid" id="tacticalPackGrid" style="grid-template-columns:repeat(<?= min(6, max(1, count($livePackages))) ?>, 1fr);">
            <?php
              $defaultPkg = null;
              foreach ($livePackages as $lp) {
                  if ($lp['is_popular']) { $defaultPkg = $lp; break; }
              }
              if (!$defaultPkg && !empty($livePackages)) {
                  $defaultPkg = $livePackages[min(1, count($livePackages) - 1)];
              }
              $defaultPkgSlug = $defaultPkg['slug'] ?? 'club-150';

              foreach ($livePackages as $lp):
                $lpName = $isGreek ? $lp['name_el'] : $lp['name_en'];
                $lpNote = $isGreek ? $lp['badge_el'] : $lp['badge_en'];
                $lpCap  = $lp['max_members'] >= 9999
                  ? __('cap_unlim_riders')
                  : ($lp['max_members'] == 1 ? __('cap_1_rider') : (($isGreek ? 'Έως ' : 'Up to ') . $lp['max_members'] . ' ' . __('riders_unit')));
                $isActivePkg = ($lp['slug'] === $defaultPkgSlug);
                $salePrev = saas_get_package_sale_preview($lp, $__activeCampaign ?? null);
            ?>
              <div class="pack-card <?= $isActivePkg ? 'active' : '' ?>"
                   data-pack="<?= htmlspecialchars($lp['slug']) ?>"
                   data-price="<?= htmlspecialchars((string)$lp['monthly_eur']) ?>"
                   data-annual="<?= htmlspecialchars((string)$lp['annual_eur']) ?>"
                   data-max-members="<?= (int)$lp['max_members'] ?>"
                   data-name="<?= htmlspecialchars($lpName) ?>"
                   data-cap="<?= htmlspecialchars($lpCap) ?>">
                <div class="pack-name"><?= htmlspecialchars($lpName) ?></div>
                <div class="pack-cap"><?= htmlspecialchars($lpCap) ?></div>
                <div class="pack-price">
                  <?php if ($salePrev): ?>
                    <span style="text-decoration:line-through; color:#64748b; font-size:0.82rem; margin-right:4px;">€<?= htmlspecialchars($salePrev['original_str']) ?></span>
                    <span style="color:#10b981;">€<?= htmlspecialchars($salePrev['sale_str']) ?></span>
                  <?php else: ?>
                    €<?= rtrim(rtrim(number_format($lp['monthly_eur'], 2, '.', ''), '0'), '.') ?>
                  <?php endif; ?>
                  <small>/<?= $isGreek ? 'μήνα' : 'mo' ?></small>
                </div>
                <div class="pack-note" style="<?= $salePrev ? 'color:#10b981;font-weight:700;' : '' ?>">
                  <?= htmlspecialchars($salePrev ? ($isGreek ? $salePrev['save_label_el'] : $salePrev['save_label_en']) : ($lpNote ?: ($isGreek ? 'Πακέτο Λέσχης' : 'Club Pack'))) ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>

          <!-- Separate Live GPS Radar Tiers (5 / 10 / 15 / 20 / 30) -->
          <div style="margin:18px 0; background:rgba(56, 189, 248, 0.05); border:1px solid rgba(56, 189, 248, 0.25); border-radius:12px; padding:16px;">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
              <h3 class="tactical-display" style="font-size:1rem; margin:0; color:#38bdf8;">
                📡 <?= $isGreek ? 'Live GPS Radar (Θέσεις ανά Ημέρα)' : 'Live GPS Radar (Concurrent Slots)' ?>
              </h3>
              <span style="font-size:0.74rem; color:var(--t-muted);">
                <?= $isGreek ? 'Switch ανά συμμετέχοντα από admin' : 'Per-rider admin switch' ?>
              </span>
            </div>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(105px, 1fr)); gap:8px;" id="tacticalGpsGrid">
              <button type="button"
                      class="pack-card"
                      style="padding:10px 8px; text-align:center;"
                      data-gps-slug=""
                      data-gps-max="0"
                      data-gps-price="0"
                      data-gps-annual="0"
                      data-gps-name="<?= $isGreek ? 'Χωρίς GPS' : 'GPS Off' ?>">
                <div class="pack-name" style="font-size:0.84rem;"><?= $isGreek ? 'Χωρίς GPS' : 'GPS Off' ?></div>
                <div class="pack-price" style="font-size:1rem;">€0</div>
              </button>
              <?php
                $defaultGps = null;
                foreach ($liveGpsTiers as $gt) {
                    if ((int)$gt['max_radar_riders'] === 20 || (int)$gt['max_radar_riders'] === 15) {
                        $defaultGps = $gt;
                        if ((int)$gt['max_radar_riders'] === 20) break;
                    }
                }
                foreach ($liveGpsTiers as $gt):
                  $isGpsActive = ($defaultGps && $defaultGps['slug'] === $gt['slug']);
                  $gPriceStr = rtrim(rtrim(number_format((float)$gt['monthly_eur'], 2, '.', ''), '0'), '.');
              ?>
                <button type="button"
                        class="pack-card <?= $isGpsActive ? 'active' : '' ?>"
                        style="padding:10px 8px; text-align:center;"
                        data-gps-slug="<?= htmlspecialchars($gt['slug']) ?>"
                        data-gps-max="<?= (int)$gt['max_radar_riders'] ?>"
                        data-gps-price="<?= htmlspecialchars((string)$gt['monthly_eur']) ?>"
                        data-gps-annual="<?= htmlspecialchars((string)$gt['annual_eur']) ?>"
                        data-gps-name="<?= (int)$gt['max_radar_riders'] ?> GPS">
                  <div class="pack-name" style="font-size:0.84rem;"><?= (int)$gt['max_radar_riders'] ?> GPS</div>
                  <div class="pack-price" style="font-size:1rem;">+€<?= $gPriceStr ?><small>/<?= $isGreek ? 'μήνα' : 'mo' ?></small></div>
                </button>
              <?php endforeach; ?>
            </div>
          </div>

          <h3 class="tactical-display" style="font-size:1.05rem; margin-bottom:10px;"><?= __('addons_heading') ?></h3>
          <div class="addons-grid" id="tacticalAddonsGrid">
            <?php foreach ($liveAddons as $la):
              if ($la['module_key'] === 'domain') continue;
              $laName = $isGreek ? $la['name_el'] : $la['name_en'];
              $laChecked = in_array($la['module_key'], ['treasury'], true);
              $laPriceStr = rtrim(rtrim(number_format($la['monthly_eur'], 2, '.', ''), '0'), '.');
            ?>
              <label class="addon-card <?= $laChecked ? 'active' : '' ?>">
                <div>
                  <strong style="display:block; font-size:0.88rem;"><?= htmlspecialchars($la['icon'] . ' ' . $laName) ?></strong>
                  <small style="color:var(--t-muted);">+€<?= $laPriceStr ?>/<?= $isGreek ? 'μήνα' : 'mo' ?></small>
                </div>
                <input type="checkbox" <?= $laChecked ? 'checked' : '' ?>
                       data-mod="<?= htmlspecialchars($la['module_key']) ?>"
                       data-addon="<?= htmlspecialchars($laName) ?>"
                       data-price="<?= htmlspecialchars((string)$la['monthly_eur']) ?>">
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <aside class="summary-card">
          <div class="t-sec-kicker" style="margin-bottom:4px;"><?= __('sum_kicker') ?></div>
          <h3 class="tactical-display" style="font-size:1.2rem; margin-bottom:12px;"><?= __('sum_title') ?></h3>
          <div class="summary-line"><span><?= __('sum_url') ?></span><strong class="tactical-mono" style="color:var(--t-amber);" id="tacticalSumUrl"><?= htmlspecialchars($rootDomain) ?>/creteriders</strong></div>
          <div class="summary-line"><span><?= __('sum_pack') ?></span><strong id="tacticalSumPack"><?= htmlspecialchars($isGreek ? ($defaultPkg['name_el'] ?? 'Club 150') : ($defaultPkg['name_en'] ?? 'Club 150')) ?></strong></div>
          <div class="summary-line"><span>📡 <?= $isGreek ? 'Θέσεις Live GPS' : 'Live GPS Slots' ?></span><strong id="tacticalSumGps" style="color:#38bdf8;"><?= $defaultGps ? ((int)$defaultGps['max_radar_riders'] . ' GPS') : ($isGreek ? 'Χωρίς GPS' : 'GPS Off') ?></strong></div>
          <div class="summary-line"><span><?= __('sum_addons') ?></span><strong id="tacticalSumAddons" style="text-align:right; max-width:170px;"></strong></div>
          <div class="summary-line"><span><?= __('sum_cycle') ?></span><strong id="tacticalSumCycle"><?= __('pricing_monthly') ?></strong></div>
          <div class="summary-total">
            <span style="color:var(--t-muted); font-size:0.85rem;"><?= __('sum_total_lbl') ?></span>
            <span class="amt" id="tacticalSumTotal">€64<small style="font-size:0.85rem; color:var(--t-muted);">/mo</small></span>
          </div>
          <button type="button" class="btn btn-primary open-checkout-btn" data-plan="<?= htmlspecialchars($defaultPkgSlug) ?>" id="tacticalLaunchBtn" style="width:100%;"><?= __('sum_launch_btn') ?></button>
        </aside>
      </div>

      <div style="margin-top:28px;">
        <?php require __DIR__ . '/includes/demo_banner.php'; ?>
      </div>
    </div>
  </section>

  <script>
    (function() {
      const HERO_SCENES = <?= json_encode($heroScenes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
      const TACTICAL_CAPS = <?= json_encode($tacticalCaps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
      const rootDomain = <?= json_encode($rootDomain) ?>;
      const monthlyLbl = <?= json_encode(__('pricing_monthly')) ?>;
      const annualLbl = <?= json_encode(__('pricing_annual')) ?>;
      const coreOnlyLbl = <?= json_encode($isGreek ? 'Μόνο Βασικό' : 'Core Only') ?>;

      // 0. Hero Interactive Visual Stage + Gentle Auto-Rotate
      let heroIdx = 0;
      let heroTimer = null;
      function showHeroScene(index) {
        const s = HERO_SCENES[index];
        if (!s) return;
        heroIdx = index;
        document.getElementById('heroStageImg').src = s.img;
        document.getElementById('heroBgImg').src = s.img;
        document.getElementById('heroStageTag').textContent = s.tag;
        document.getElementById('heroStageTitle').textContent = s.title;
        document.getElementById('heroStageSub').textContent = s.sub;
        document.getElementById('heroStat1').textContent = s.speed;
        document.getElementById('heroStat2').textContent = s.gap;
        document.getElementById('heroStat3').textContent = s.status;
        document.querySelectorAll('#heroSceneThumbs .hero-thumb').forEach((btn, i) => {
          btn.classList.toggle('active', i === index);
        });
      }
      document.querySelectorAll('#heroSceneThumbs .hero-thumb').forEach(btn => {
        btn.addEventListener('click', () => {
          const i = Number(btn.dataset.scene || 0);
          showHeroScene(i);
          if (heroTimer) clearInterval(heroTimer);
        });
      });
      heroTimer = setInterval(() => {
        showHeroScene((heroIdx + 1) % HERO_SCENES.length);
      }, 6500);

      // 1. Capabilities Tabs
      document.querySelectorAll('#capTabsHome .cap-tab').forEach(btn => {
        btn.addEventListener('click', () => {
          document.querySelectorAll('#capTabsHome .cap-tab').forEach(b => b.classList.remove('active'));
          btn.classList.add('active');
          const c = TACTICAL_CAPS[btn.dataset.cap];
          if (!c) return;
          document.getElementById('capTagHome').textContent = c.tag;
          document.getElementById('capTitleHome').textContent = c.title;
          document.getElementById('capDescHome').textContent = c.desc;
          document.getElementById('capListHome').innerHTML = c.bullets.map(x => {
            const li = document.createElement('li');
            li.textContent = x;
            return li.outerHTML;
          }).join('');
          document.getElementById('capImgHome').src = c.img;
          const moreLink = document.getElementById('capMoreLink');
          if (moreLink && c.href) moreLink.href = c.href;
        });
      });

      // 2. Configurator + Sync with Global Checkout Modal & customStackState
      const scaleCfg = <?= json_encode($memberScale) ?>;
      const activeCard = document.querySelector('#tacticalPackGrid .pack-card.active') || document.querySelector('#tacticalPackGrid .pack-card');
      const activeGps = document.querySelector('#tacticalGpsGrid .pack-card.active') || document.querySelector('#tacticalGpsGrid .pack-card');
      const cfg = {
        slug: 'creteriders',
        pack: activeCard ? activeCard.dataset.pack : 'club-150',
        packName: activeCard ? activeCard.dataset.name : 'Club 150',
        cap: activeCard ? activeCard.dataset.cap : 'Up to 150',
        maxMembers: activeCard ? Number(activeCard.dataset.maxMembers) : 150,
        base: activeCard ? Number(activeCard.dataset.price) : 25,
        annualBase: activeCard ? Number(activeCard.dataset.annual) : 250,
        radarTier: activeGps ? (activeGps.dataset.gpsSlug || '') : '',
        gpsMax: activeGps ? Number(activeGps.dataset.gpsMax || 0) : 0,
        gpsPrice: activeGps ? Number(activeGps.dataset.gpsPrice || 0) : 0,
        gpsAnnual: activeGps ? Number(activeGps.dataset.gpsAnnual || 0) : 0,
        gpsName: activeGps ? (activeGps.dataset.gpsName || 'GPS Off') : 'GPS Off',
        cycle: 'monthly'
      };

      function syncToModalState() {
        const launchBtn = document.getElementById('tacticalLaunchBtn');
        if (launchBtn) {
          launchBtn.dataset.plan = cfg.pack;
          launchBtn.dataset.maxMembers = String(cfg.maxMembers);
          launchBtn.dataset.radarTier = cfg.radarTier;
        }
        const cycleSelect = document.getElementById('modalCycleSelect');
        if (cycleSelect) cycleSelect.value = cfg.cycle;
        const modalSlug = document.getElementById('modalClubSlug');
        if (modalSlug) modalSlug.value = cfg.slug;

        if (typeof customStackState !== 'undefined' && customStackState.modules) {
          customStackState.basePlan = cfg.pack;
          customStackState.maxMembers = cfg.maxMembers;
          customStackState.radarTier = cfg.radarTier;
          customStackState.modules.clear();
          document.querySelectorAll('#tacticalAddonsGrid input:checked').forEach(inp => {
            if (inp.dataset.mod) customStackState.modules.add(inp.dataset.mod);
          });
          if (cfg.gpsMax > 0) {
            customStackState.modules.add('live_radar');
          }
        }
      }

      function renderTacticalSummary() {
        const addonEls = Array.from(document.querySelectorAll('#tacticalAddonsGrid input:checked'));
        const addonNames = addonEls.map(i => i.dataset.addon);
        const addonSum = addonEls.reduce((s, i) => s + Number(i.dataset.price), 0);
        const monthly = cfg.base + cfg.gpsPrice + addonSum;
        const annualMonthlyEq = Math.round(((cfg.annualBase || cfg.base * 10) + (cfg.gpsAnnual || cfg.gpsPrice * 10) + addonSum * 10) / 12);
        const shown = cfg.cycle === 'annual' ? annualMonthlyEq : monthly;

        const heroStageUrl = document.getElementById('heroStageUrl');
        if (heroStageUrl) heroStageUrl.textContent = `● ${rootDomain}/${cfg.slug}`;
        const sumUrl = document.getElementById('tacticalSumUrl');
        if (sumUrl) sumUrl.textContent = `${rootDomain}/${cfg.slug}`;

        document.getElementById('tacticalSumPack').textContent = `${cfg.packName} (${cfg.cap})`;
        const sumGps = document.getElementById('tacticalSumGps');
        if (sumGps) sumGps.textContent = cfg.gpsMax > 0 ? `${cfg.gpsName} (+€${cfg.gpsPrice}/mo)` : cfg.gpsName;
        document.getElementById('tacticalSumAddons').textContent = !addonNames.length ? coreOnlyLbl : addonNames.join(', ');
        document.getElementById('tacticalSumCycle').textContent = cfg.cycle === 'annual' ? annualLbl : monthlyLbl;
        document.getElementById('tacticalSumTotal').innerHTML = `€${shown}<small style="font-size:0.85rem; color:var(--t-muted);">/mo</small>`;

        syncToModalState();
      }

      const slugInput = document.getElementById('clubSlugInput');
      if (slugInput) {
        slugInput.addEventListener('input', e => {
          cfg.slug = e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, '-').replace(/-+/g, '-').replace(/^-|-$/g, '') || 'creteriders';
          renderTacticalSummary();
        });
      }

      function selectPack(key, overrideMaxMembers = 0) {
        document.querySelectorAll('#tacticalPackGrid .pack-card').forEach(c => {
          const match = c.dataset.pack === key;
          c.classList.toggle('active', match);
          if (match) {
            cfg.pack = key;
            cfg.packName = c.dataset.name;
            cfg.base = Number(c.dataset.price);
            cfg.annualBase = Number(c.dataset.annual);
            cfg.maxMembers = Number(c.dataset.maxMembers);
            cfg.cap = c.dataset.cap;

            if (scaleCfg.enabled && overrideMaxMembers > Number(scaleCfg.min_members)) {
              const clamped = Math.min(Number(scaleCfg.max_members), Math.max(Number(scaleCfg.min_members), overrideMaxMembers));
              const steps = Math.ceil(Math.max(0, clamped - Number(scaleCfg.min_members)) / Math.max(1, Number(scaleCfg.step_members)));
              const effMax = Math.min(Number(scaleCfg.max_members), Number(scaleCfg.min_members) + (steps * Number(scaleCfg.step_members)));
              if (steps > 0) {
                cfg.maxMembers = effMax;
                cfg.cap = `${effMax.toLocaleString()} <?= __('riders_unit') ?>`;
                cfg.base += steps * Number(scaleCfg.step_monthly_eur);
                cfg.annualBase += steps * Number(scaleCfg.step_monthly_eur) * 10;
              }
            }
          }
        });
        renderTacticalSummary();
      }

      document.querySelectorAll('#tacticalPackGrid .pack-card').forEach(c => {
        c.addEventListener('click', () => {
          const sl = document.getElementById('tacticalMemberSlider');
          const m = Number(c.dataset.maxMembers || 150);
          if (sl) sl.value = String(m);
          const cnt = document.getElementById('tacticalMemberCount');
          if (cnt) cnt.textContent = m.toLocaleString();
          selectPack(c.dataset.pack, 0);
        });
      });

      document.querySelectorAll('#tacticalGpsGrid .pack-card').forEach(btn => {
        btn.addEventListener('click', () => {
          document.querySelectorAll('#tacticalGpsGrid .pack-card').forEach(b => b.classList.remove('active'));
          btn.classList.add('active');
          cfg.radarTier = btn.dataset.gpsSlug || '';
          cfg.gpsMax = Number(btn.dataset.gpsMax || 0);
          cfg.gpsPrice = Number(btn.dataset.gpsPrice || 0);
          cfg.gpsAnnual = Number(btn.dataset.gpsAnnual || 0);
          cfg.gpsName = btn.dataset.gpsName || 'GPS Off';
          renderTacticalSummary();
        });
      });

      const slider = document.getElementById('tacticalMemberSlider');
      if (slider) {
        slider.addEventListener('input', e => {
          const v = Number(e.target.value);
          document.getElementById('tacticalMemberCount').textContent = v.toLocaleString();
          const cards = Array.from(document.querySelectorAll('#tacticalPackGrid .pack-card'))
            .sort((a, b) => Number(a.dataset.maxMembers) - Number(b.dataset.maxMembers));
          const chosen = (scaleCfg.enabled && v > Number(scaleCfg.min_members))
            ? (cards.find(c => c.dataset.pack === scaleCfg.base_slug) || cards[cards.length - 1])
            : (cards.find(c => Number(c.dataset.maxMembers) >= v) || cards[cards.length - 1]);
          if (chosen) selectPack(chosen.dataset.pack, v);
        });
      }

      document.querySelectorAll('#tacticalCycleSwitch .cycle-btn').forEach(btn => {
        btn.addEventListener('click', () => {
          document.querySelectorAll('#tacticalCycleSwitch .cycle-btn').forEach(b => b.classList.remove('active'));
          btn.classList.add('active');
          cfg.cycle = btn.dataset.cycle;
          renderTacticalSummary();
        });
      });

      document.querySelectorAll('#tacticalAddonsGrid input').forEach(inp => {
        inp.addEventListener('change', () => {
          inp.closest('.addon-card').classList.toggle('active', inp.checked);
          renderTacticalSummary();
        });
      });

      const launchBtn = document.getElementById('tacticalLaunchBtn');
      if (launchBtn) {
        launchBtn.addEventListener('click', () => {
          syncToModalState();
        });
      }

      document.addEventListener('DOMContentLoaded', renderTacticalSummary);
    })();
  </script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
