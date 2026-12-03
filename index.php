<?php
/**
 * EasyRide Clubs SaaS — Main Homepage (Tactical Telemetry Command, Bilingual EN/EL)
 * Pure PHP & Native MySQL
 */

require_once __DIR__ . '/includes/i18n.php';
$pageTitle = (site_lang() === 'el')
    ? 'EasyRide Clubs — Το Λειτουργικό Σύστημα για Λέσχες Μοτοσικλετιστών'
    : 'EasyRide Clubs — The Operating System for Motorcycle Clubs';
$pageDesc  = (site_lang() === 'el')
    ? 'Εξοπλίστε τη λέσχη σας με Mobile Ride Mode & Wake-Lock, live ραντάρ κομβόι, πολυήμερες εκδρομές, γκαράζ μελών & ICE επαφές και αυτοματοποιημένες συνδρομές.'
    : 'Empower your motorcycle club with mobile Ride Mode & Wake-Lock, live GPS formation radar, multi-day tour dispatch, member garage & ICE medical, and automated club dues.';
$activeNav = 'home';
$extraCss  = ['css/tactical-home.css'];
$bodyClass = 'tactical-page';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/saas/catalog.php';

$rootDomain   = defined('SAAS_ROOT_DOMAIN') ? SAAS_ROOT_DOMAIN : 'theeasyride.eu';
$isGreek      = (site_lang() === 'el');
$livePackages = saas_get_packages(true);
$liveGpsTiers = saas_get_gps_tiers(true);
$memberScale  = saas_get_member_scale_config();
$liveAddons   = array_values(array_filter(saas_get_addons(true), static fn($a) => $a['module_key'] !== 'radar'));

// Bilingual 8-capability deck payload for interactive stage
$tacticalCaps = [
    'radar' => [
        'tag'     => $isGreek ? 'ΥΠΟΣΥΣΤΗΜΑ: LIVE_RADAR (5–30 ΘΕΣΕΙΣ GPS)' : 'MODULE: LIVE_RADAR (5–30 GPS SLOTS)',
        'title'   => $isGreek ? 'Live Ραντάρ Κομβόι & Έλεγχος Απόστασης Ουραγού' : 'Real-Time Convoy Radar & Sweeper Distance Guard',
        'desc'    => $isGreek
            ? 'Παρακολουθήστε Lead Road Captain, Wingmen και Ουραγό σε πραγματικό χρόνο. Αυτόματες ειδοποιήσεις αν η απόσταση του κομβόι ξεπεράσει το όριο ασφαλείας.'
            : 'Track Lead Road Captain, Wingmen, and Trailing Sweeper in real time. Automatic alerts trigger if pack spacing exceeds your safety threshold.',
        'bullets' => $isGreek
            ? ['Live τηλεμετρία GPS με offline αποθήκευση διαδρομής σε κοιλάδες', 'Ειδοποίηση κινδύνου & σήμα ανασυγκρότησης με 1 πάτημα', 'Ειδική ειδοποίηση στον Ουραγό αν μείνει πίσω αναβάτης']
            : ['Live GPS telemetry with offline valley breadcrumb caching', '1-tap Hazard Broadcast & Convoy Halt signals to all phones', 'Dedicated Sweeper alert when any rider drops behind'],
        'img'     => 'assets/images/cockpit-gps-route.jpg',
    ],
    'ridemode' => [
        'tag'     => $isGreek ? 'ΠΕΡΙΛΑΜΒΑΝΕΤΑΙ ΣΤΟ ΒΑΣΙΚΟ' : 'INCLUDED IN CORE',
        'title'   => $isGreek ? 'Κινητό Ride Mode Τιμονιού & Wake-Lock Οθόνης' : 'Mobile Handlebar Ride Mode & Screen Wake-Lock',
        'desc'    => $isGreek
            ? 'Πίνακας υψηλής αντίθεσης σχεδιασμένος για γάντια και ήλιο. Κρατά την οθόνη ενεργή με μεγάλα κουμπιά κατάστασης 1-tap.'
            : 'High-contrast handlebar cockpit built for gloves and sunlight. Keeps the display awake with large 1-tap status controls.',
        'bullets' => $isGreek
            ? ['Hardware Wake-Lock κρατά το GPS ενεργό σε μεγάλες διαδρομές', 'Κουμπιά 1-Tap: OK, Βλάβη, Καύσιμα & Ανασυγκρότηση', 'Φωνητικά μηνύματα απευθείας στους αξιωματικούς του κομβόι']
            : ['Hardware Wake-Lock keeps GPS active on long mountain passes', '1-Tap OK, Breakdown, Fuel Stop & Regroup signals', 'Voice memo broadcast directly to pack officers'],
        'img'     => 'assets/images/hero-motorcycle-action.jpg',
    ],
    'tours' => [
        'tag'     => $isGreek ? 'ΠΕΡΙΛΑΜΒΑΝΕΤΑΙ ΣΤΟ ΒΑΣΙΚΟ' : 'INCLUDED IN CORE',
        'title'   => $isGreek ? 'Πολυήμερες Εκδρομές, Στάδια & Αρχεία GPX' : 'Multi-Day Tours, Daily Stages & GPX Dispatch',
        'desc'    => $isGreek
            ? 'Οργανώστε πολυήμερα ράλι με καρτέλες Ημέρας 1 / 2 / 3, ξενοδοχεία, στάσεις ανεφοδιασμού και διαδρομές GPX.'
            : 'Organize multi-day rallies with Day 1 / Day 2 / Day 3 stage tabs, hotel pins, fuel checkpoints, and downloadable GPX tracks.',
        'bullets' => $isGreek
            ? ['Δομημένα ημερήσια στάδια με αντίστροφη μέτρηση εκκίνησης', 'Δηλώσεις συμμετοχής (RSVP) & κατανομή δωματίων', 'Αναφορές μετά τη διαδρομή & κοινή χρήση replay']
            : ['Structured daily stages with departure countdowns', 'Attendance RSVP & rooming / passenger manifest', 'After-ride debrief reports & replay sharing'],
        'img'     => 'assets/images/convoy-pack-ride.jpg',
    ],
    'treasury' => [
        'tag'     => $isGreek ? 'ΥΠΟΣΥΣΤΗΜΑ: TREASURY (+€10/ΜΗΝΑ)' : 'MODULE: TREASURY (+€10/MO)',
        'title'   => $isGreek ? 'Αυτοματοποιημένες Συνδρομές, Ελληνικό IRIS QR & Stripe' : 'Automated Club Dues, Stripe Cards & PDF Receipts',
        'desc'    => $isGreek
            ? 'Εισπράξτε ετήσιες ή μηνιαίες συνδρομές μελών εύκολα με άμεση επιβεβαίωση πληρωμής μέσω IRIS QR ή Stripe και αποδείξεις PDF.'
            : 'Collect annual or monthly club membership dues effortlessly with instant payment confirmation via Stripe or SEPA and downloadable PDF receipts.',
        'bullets' => $isGreek
            ? ['Σάρωση Ελληνικού IRIS QR + υποστήριξη καρτών Stripe', 'Ατομική καρτέλα πληρωμών & υπενθυμίσεις λήξης', 'Μηδενική χειροκίνητη διαχείριση σε spreadsheets']
            : ['Stripe recurring cards + SEPA bank transfer matching', 'Per-member ledger & automated renewal reminders', 'Zero manual spreadsheet reconciliation'],
        'img'     => 'assets/images/riders-brotherhood-summit.jpg',
    ],
    'roster' => [
        'tag'     => $isGreek ? 'ΠΕΡΙΛΑΜΒΑΝΕΤΑΙ ΣΤΟ ΒΑΣΙΚΟ' : 'INCLUDED IN CORE',
        'title'   => $isGreek ? 'Γκαράζ Μελών, Κάρτα ICE & Οδικοί Συνεργάτες' : 'Member Garage, Emergency ICE & Road Partners',
        'desc'    => $isGreek
            ? 'Αποθηκεύστε μοτοσικλέτες, πινακίδες, ομάδες αίματος, τηλέφωνα ανάγκης ICE και συνεργαζόμενα συνεργεία οδικής βοήθειας.'
            : 'Store member motorcycles, license plates, blood types, ICE contacts, and verified breakdown partner garages along your route.',
        'bullets' => $isGreek
            ? ['Κρυπτογραφημένη κάρτα ICE προσβάσιμη στους Road Captains', 'Κατάλογος συνεργαζόμενων συνεργείων & γερανών', 'Ρόλοι αξιωματικών: Πρόεδρος, Road Captain, Ουραγός, Ταμίας']
            : ['Encrypted ICE medical card accessible to Road Captains', 'Road Partner directory for towing & mechanics', 'Officer roles: President, Road Captain, Sweeper, Treasurer'],
        'img'     => 'assets/images/hero-mountain-lean.jpg',
    ],
    'academy' => [
        'tag'     => $isGreek ? 'ΥΠΟΣΥΣΤΗΜΑ: ACADEMY (+€10/ΜΗΝΑ)' : 'MODULE: ACADEMY (+€10/MO)',
        'title'   => $isGreek ? 'Ακαδημία Ασφάλειας Αναβατών, Κουίζ & Πιστοποιήσεις' : 'Rider Safety Academy, Quizzes & Certifications',
        'desc'    => $isGreek
            ? 'Εκπαιδεύστε νέους αναβάτες και υποψηφίους σε κανόνες ομαδικής οδήγησης, σήματα χεριών και εξετάσεις ασφαλείας.'
            : 'Onboard prospects and new riders with structured group-riding manuals, hand-signal tests, and safety scorecards.',
        'bullets' => $isGreek
            ? ['Διαδραστικά τεστ ασφαλείας & υποχρεωτικά briefings', 'Σήματα πιστοποίησης στο προφίλ κάθε μέλους', 'Ενιαίοι κανόνες σχηματισμού σε όλη τη λέσχη']
            : ['Interactive safety quizzes & mandatory ride briefings', 'Track completion badges on member profiles', 'Reduce convoy incidents with standardized hand signals'],
        'img'     => 'assets/images/offroad-mountain-trail.jpg',
    ],
    'inventory' => [
        'tag'     => $isGreek ? 'ΥΠΟΣΥΣΤΗΜΑ: INVENTORY (+€8/ΜΗΝΑ)' : 'MODULE: INVENTORY (+€8/MO)',
        'title'   => $isGreek ? 'Αποθήκη Εξοπλισμού, Patches, Ασύρματοι & Φαρμακεία' : 'Club Gear Depot, Patches, Radios & First-Aid Kits',
        'desc'    => $isGreek
            ? 'Παρακολουθήστε ενδοεπικοινωνίες λέσχης, φωσφορούχα γιλέκα, φαρμακεία και κεντημένα σήματα σε κάθε αποθήκη.'
            : 'Track club-owned intercoms, high-vis vests, trauma kits, and embroidered patches across every chapter shelf.',
        'bullets' => $isGreek
            ? ['Χρέωση εξοπλισμού σε Road Captains & Ουραγούς', 'Έλεγχος αποθέματος για patches & εφόδια λέσχης', 'Ιστορικό παράδοσης / παραλαβής ανά εκδρομή']
            : ['Assign gear custody to Road Captains & Sweepers', 'Track stock levels for club merchandise & patches', 'Audit check-in / check-out logs per event'],
        'img'     => 'assets/images/offroad-mud-trophy.jpg',
    ],
    'safari' => [
        'tag'     => $isGreek ? 'ΕΤΟΙΜΟ ΓΙΑ ΣΤΟΛΟΥΣ 4X4' : 'FLEET & 4X4 READY',
        'title'   => $isGreek ? '4x4 Overland, Σαφάρι Ερήμου & Απεγκλωβισμός Winch' : '4x4 Overland, Desert Safari & Winch Recovery',
        'desc'    => $isGreek
            ? 'Σχεδιασμένο πέρα από τους δύο τροχούς για τουριστικούς στόλους σαφάρι, αποστολές overland και αγώνες mud trophy.'
            : 'Purpose-built beyond two wheels for safari tour operators, overland expeditions, and mud trophy events.',
        'bullets' => $isGreek
            ? ['Λίστες επιβατών & σήματα οχημάτων οδηγών', 'Σημεία αγκύρωσης εργάτη (winch) & οχήματα ανάσυρσης', 'Offline τοπογραφικοί χάρτες σε απομονωμένες διαδρομές']
            : ['Passenger manifest & guide lead beacons', 'Winch anchor points & recovery truck dispatch', 'Offline topographical contours in zero-signal valleys'],
        'img'     => 'assets/images/safari-overland-fleet.jpg',
    ],
];
?>

  <!-- Tactical Hero Section -->
  <header class="tactical-hero" id="hero">
    <div class="container tactical-hero-grid">
      <div>
        <div class="status-chip"><span class="pulse-dot"></span> <?= __('hero_pill') ?></div>
        <h1><?= __('hero_title_1') ?> <br><span class="tactical-grad-text"><?= __('hero_title_2') ?></span></h1>
        <p class="tactical-hero-sub">
          <?= __('hero_subtitle') ?> <code class="tactical-mono" style="color:var(--t-amber);"><?= htmlspecialchars($rootDomain) ?>/creteriders</code>.
        </p>

        <div class="claim-box" id="domainChecker">
          <label class="claim-label" for="clubSlugInput"><?= __('hero_claim_address') ?></label>
          <div class="claim-row">
            <span class="claim-prefix tactical-mono">https://<strong><?= htmlspecialchars($rootDomain) ?>/</strong></span>
            <input type="text" id="clubSlugInput" class="claim-input" placeholder="creteriders" value="creteriders" spellcheck="false" autocomplete="off">
            <a href="#packages" class="btn btn-primary btn-sm"><?= __('hero_claim_btn') ?></a>
          </div>
          <div class="claim-meta">
            <span id="checkerFeedback">&#10003; <strong class="tactical-mono" id="liveAddrText"><?= htmlspecialchars($rootDomain) ?>/creteriders</strong> <?= __('hero_available_msg') ?></span>
            <span style="color:var(--t-muted);"><?= $isGreek ? 'Θέλετε πρώτα δοκιμή;' : 'Want to test first?' ?> <a href="<?= htmlspecialchars(saas_club_href('demo')) ?>" style="color:var(--t-amber); font-weight:700;"><?= $isGreek ? 'Άνοιγμα Ζωντανού Demo →' : 'Open Live Demo →' ?></a></span>
          </div>
        </div>

        <div class="tactical-trust">
          <span class="trust-pill"><?= __('hero_badge_wakelock') ?></span>
          <span class="trust-pill"><?= __('hero_badge_radar') ?></span>
          <span class="trust-pill"><?= __('hero_badge_gateways') ?></span>
          <span class="trust-pill"><?= __('hero_badge_safari') ?></span>
          <span class="trust-pill"><?= __('hero_badge_vault') ?></span>
        </div>
      </div>

      <div class="cockpit-card">
        <div class="cockpit-top">
          <span class="tactical-mono" style="color:var(--t-amber);"><?= __('cockpit_live_preview') ?> &bull; <span id="previewUrlTop"><?= htmlspecialchars($rootDomain) ?>/creteriders</span></span>
          <span style="color:var(--t-green); font-weight:700;"><?= __('cockpit_db_isolated') ?></span>
        </div>
        <div class="cockpit-img-wrap">
          <img src="assets/images/hero-motorcycle-action.jpg" alt="EasyRide Convoy Telemetry">
          <div class="cockpit-overlay-hud">
            <span class="hud-tag tactical-mono"><?= __('cockpit_hud_tag') ?></span>
            <div class="hud-stats">
              <div class="hud-stat"><div class="k"><?= __('cockpit_speed_lbl') ?></div><div class="v">94 km/h</div></div>
              <div class="hud-stat"><div class="k"><?= __('cockpit_spread_lbl') ?></div><div class="v" style="color:var(--t-green);">310m OK</div></div>
              <div class="hud-stat"><div class="k"><?= __('cockpit_sweeper_lbl') ?></div><div class="v" style="color:var(--t-amber);"><?= __('cockpit_connected') ?></div></div>
            </div>
          </div>
        </div>
        <div class="cockpit-footer">
          <span><?= __('cockpit_footer_left') ?></span>
          <strong style="color:#fff;"><?= __('cockpit_footer_right') ?></strong>
        </div>
      </div>
    </div>
  </header>

  <!-- Telemetry Metrics Bar -->
  <section class="metrics-bar">
    <div class="container metrics-grid">
      <div class="metric-cell"><strong><?= __('metric_1_val') ?></strong><span><?= __('metric_1_lbl') ?></span></div>
      <div class="metric-cell"><strong><?= __('metric_2_val') ?></strong><span><?= __('metric_2_lbl') ?></span></div>
      <div class="metric-cell"><strong><?= __('metric_3_val') ?></strong><span><?= __('metric_3_lbl') ?></span></div>
      <div class="metric-cell"><strong><?= __('metric_4_val') ?></strong><span><?= __('metric_4_lbl') ?></span></div>
    </div>
  </section>

  <!-- Interactive 8-Capability Deck -->
  <section class="t-section" id="capabilities">
    <div class="container">
      <div class="t-sec-head">
        <span class="t-sec-kicker"><?= __('cap_kicker') ?></span>
        <h2 class="t-sec-title"><?= __('cap_title') ?></h2>
        <p class="t-sec-desc"><?= __('cap_desc') ?></p>
      </div>

      <div class="cap-deck">
        <div class="cap-tabs" id="capTabsHome">
          <button type="button" class="cap-tab active" data-cap="radar">
            <div><strong><?= __('cap_tab_radar_t') ?></strong><small><?= __('cap_tab_radar_s') ?></small></div>
            <span class="tag"><?= __('cap_tag_addon') ?></span>
          </button>
          <button type="button" class="cap-tab" data-cap="ridemode">
            <div><strong><?= __('cap_tab_ridemode_t') ?></strong><small><?= __('cap_tab_ridemode_s') ?></small></div>
            <span class="tag"><?= __('cap_tag_core') ?></span>
          </button>
          <button type="button" class="cap-tab" data-cap="tours">
            <div><strong><?= __('cap_tab_tours_t') ?></strong><small><?= __('cap_tab_tours_s') ?></small></div>
            <span class="tag"><?= __('cap_tag_core') ?></span>
          </button>
          <button type="button" class="cap-tab" data-cap="treasury">
            <div><strong><?= __('cap_tab_treasury_t') ?></strong><small><?= __('cap_tab_treasury_s') ?></small></div>
            <span class="tag"><?= __('cap_tag_addon') ?></span>
          </button>
          <button type="button" class="cap-tab" data-cap="roster">
            <div><strong><?= __('cap_tab_roster_t') ?></strong><small><?= __('cap_tab_roster_s') ?></small></div>
            <span class="tag"><?= __('cap_tag_core') ?></span>
          </button>
          <button type="button" class="cap-tab" data-cap="academy">
            <div><strong><?= __('cap_tab_academy_t') ?></strong><small><?= __('cap_tab_academy_s') ?></small></div>
            <span class="tag"><?= __('cap_tag_addon') ?></span>
          </button>
          <button type="button" class="cap-tab" data-cap="inventory">
            <div><strong><?= __('cap_tab_inventory_t') ?></strong><small><?= __('cap_tab_inventory_s') ?></small></div>
            <span class="tag"><?= __('cap_tag_addon') ?></span>
          </button>
          <button type="button" class="cap-tab" data-cap="safari">
            <div><strong><?= __('cap_tab_safari_t') ?></strong><small><?= __('cap_tab_safari_s') ?></small></div>
            <span class="tag"><?= __('cap_tag_fleet') ?></span>
          </button>
        </div>

        <div class="cap-stage">
          <div class="cap-stage-body">
            <span class="t-sec-kicker" id="capTagHome"><?= htmlspecialchars($tacticalCaps['radar']['tag']) ?></span>
            <h3 id="capTitleHome"><?= htmlspecialchars($tacticalCaps['radar']['title']) ?></h3>
            <p id="capDescHome"><?= htmlspecialchars($tacticalCaps['radar']['desc']) ?></p>
            <ul class="cap-bullets" id="capListHome">
              <?php foreach ($tacticalCaps['radar']['bullets'] as $b): ?>
                <li><?= htmlspecialchars($b) ?></li>
              <?php endforeach; ?>
            </ul>
            <div><a href="#packages" class="btn btn-primary"><?= __('cap_cta') ?></a></div>
          </div>
          <div class="cap-stage-media">
            <img id="capImgHome" src="<?= htmlspecialchars($tacticalCaps['radar']['img']) ?>" alt="Capability Preview">
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Live App Screen Examples -->
  <section class="t-section" id="examples" style="background:rgba(255,255,255,0.015); border-top:1px solid var(--t-border); border-bottom:1px solid var(--t-border);">
    <div class="container">
      <div class="t-sec-head">
        <span class="t-sec-kicker"><?= __('ex_kicker') ?></span>
        <h2 class="t-sec-title"><?= __('ex_title') ?></h2>
        <p class="t-sec-desc"><?= __('ex_desc') ?> <code class="tactical-mono" style="color:var(--t-amber);"><?= htmlspecialchars($rootDomain) ?>/creteriders</code>.</p>
      </div>

      <div class="examples-grid">
        <div class="example-card">
          <div class="example-head">
            <strong class="tactical-mono" style="color:var(--t-amber);"><?= __('ex1_head') ?></strong>
            <span style="color:var(--t-green);"><?= __('ex1_badge') ?></span>
          </div>
          <div class="example-body">
            <img src="assets/images/hero-mountain-lean.jpg" alt="Mountain Ride Mode" class="example-photo-mini">
            <div class="mini-row"><span><?= __('ex1_r1_k') ?></span><strong><?= __('ex1_r1_v') ?></strong></div>
            <div class="mini-row"><span><?= __('ex1_r2_k') ?></span><strong><?= __('ex1_r2_v') ?></strong></div>
            <div class="mini-row"><span><?= __('ex1_r3_k') ?></span><strong><?= __('ex1_r3_v') ?></strong></div>
            <div class="btn-row-demo">
              <div class="demo-tap" style="border-color:var(--t-green); color:var(--t-green);"><?= __('ex1_b1') ?></div>
              <div class="demo-tap" style="border-color:var(--t-amber); color:var(--t-amber);"><?= __('ex1_b2') ?></div>
              <div class="demo-tap" style="border-color:var(--t-orange); color:var(--t-orange);"><?= __('ex1_b3') ?></div>
              <div class="demo-tap" style="border-color:var(--t-red); color:var(--t-red);"><?= __('ex1_b4') ?></div>
            </div>
          </div>
        </div>

        <div class="example-card">
          <div class="example-head">
            <strong class="tactical-mono" style="color:var(--t-amber);"><?= __('ex2_head') ?></strong>
            <span><?= __('ex2_badge') ?></span>
          </div>
          <div class="example-body">
            <img src="assets/images/convoy-pack-ride.jpg" alt="Convoy Stage" class="example-photo-mini">
            <div class="mini-row"><span><?= __('ex2_r1_k') ?></span><strong><?= __('ex2_r1_v') ?></strong></div>
            <div class="mini-row"><span><?= __('ex2_r2_k') ?></span><strong><?= __('ex2_r2_v') ?></strong></div>
            <div class="mini-row"><span><?= __('ex2_r3_k') ?></span><strong><?= __('ex2_r3_v') ?></strong></div>
            <div class="mini-row"><span><?= __('ex2_r4_k') ?></span><strong style="color:var(--t-green);"><?= __('ex2_r4_v') ?></strong></div>
          </div>
        </div>

        <div class="example-card">
          <div class="example-head">
            <strong class="tactical-mono" style="color:var(--t-amber);"><?= __('ex3_head') ?></strong>
            <span><?= __('ex3_badge') ?></span>
          </div>
          <div class="example-body">
            <img src="assets/images/riders-brotherhood-summit.jpg" alt="Brotherhood Summit" class="example-photo-mini">
            <div class="mini-row"><span><?= __('ex3_r1_k') ?></span><strong><?= __('ex3_r1_v') ?></strong></div>
            <div class="mini-row"><span><?= __('ex3_r2_k') ?></span><strong><?= __('ex3_r2_v') ?></strong></div>
            <div class="mini-row"><span><?= __('ex3_r3_k') ?></span><strong style="color:var(--t-red);"><?= __('ex3_r3_v') ?></strong></div>
            <div class="mini-row"><span><?= __('ex3_r4_k') ?></span><strong><?= __('ex3_r4_v') ?></strong></div>
          </div>
        </div>

        <div class="example-card">
          <div class="example-head">
            <strong class="tactical-mono" style="color:var(--t-amber);"><?= __('ex4_head') ?></strong>
            <span style="color:var(--t-green);"><?= __('ex4_badge') ?></span>
          </div>
          <div class="example-body">
            <img src="assets/images/offroad-mountain-trail.jpg" alt="Mountain Trail" class="example-photo-mini">
            <div class="mini-row"><span><?= __('ex4_r1_k') ?></span><strong><?= __('ex4_r1_v') ?></strong></div>
            <div class="mini-row"><span><?= __('ex4_r2_k') ?></span><strong style="color:var(--t-green);"><?= __('ex4_r2_v') ?></strong></div>
            <div class="mini-row"><span><?= __('ex4_r3_k') ?></span><strong><?= __('ex4_r3_v') ?></strong></div>
            <div class="mini-row"><span><?= __('ex4_r4_k') ?></span><strong style="color:var(--t-amber);"><?= __('ex4_r4_v') ?></strong></div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Photo Gallery: Club & Fleet Examples -->
  <section class="t-section" id="fleet-examples">
    <div class="container">
      <div class="t-sec-head">
        <span class="t-sec-kicker"><?= __('gal_kicker') ?></span>
        <h2 class="t-sec-title"><?= __('gal_title') ?></h2>
        <p class="t-sec-desc"><?= __('gal_desc') ?></p>
      </div>
      <div class="gallery-grid">
        <div class="gal-card">
          <img src="assets/images/hero-motorcycle-action.jpg" alt="Crete Riders MC">
          <div class="gal-card-body">
            <span class="url tactical-mono"><?= htmlspecialchars($rootDomain) ?>/creteriders</span>
            <h4><?= __('gal1_t') ?></h4>
            <p><?= __('gal1_d') ?></p>
          </div>
        </div>
        <div class="gal-card">
          <img src="assets/images/safari-overland-fleet.jpg" alt="4x4 Overland">
          <div class="gal-card-body">
            <span class="url tactical-mono"><?= htmlspecialchars($rootDomain) ?>/pindus-4x4</span>
            <h4><?= __('gal2_t') ?></h4>
            <p><?= __('gal2_d') ?></p>
          </div>
        </div>
        <div class="gal-card">
          <img src="assets/images/desert-safari-rally.jpg" alt="Desert Safari">
          <div class="gal-card-body">
            <span class="url tactical-mono"><?= htmlspecialchars($rootDomain) ?>/sahara-fleet</span>
            <h4><?= __('gal3_t') ?></h4>
            <p><?= __('gal3_d') ?></p>
          </div>
        </div>
        <div class="gal-card">
          <img src="assets/images/offroad-mud-trophy.jpg" alt="Mud Trophy">
          <div class="gal-card-body">
            <span class="url tactical-mono"><?= htmlspecialchars($rootDomain) ?>/mud-trophy</span>
            <h4><?= __('gal4_t') ?></h4>
            <p><?= __('gal4_d') ?></p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Member-Based Packages + Add-ons Configurator -->
  <section class="t-section" id="packages" style="background:rgba(255,255,255,0.015); border-top:1px solid var(--t-border); border-bottom:1px solid var(--t-border);">
    <div class="container">
      <div class="t-sec-head">
        <span class="t-sec-kicker"><?= __('pricing_badge') ?></span>
        <h2 class="t-sec-title"><?= __('pricing_title') ?></h2>
        <p class="t-sec-desc"><?= __('pricing_subtitle') ?></p>
      </div>

      <div class="config-layout">
        <div>
          <div class="slider-card">
            <div class="slider-top">
              <div>
                <span style="font-size:0.82rem; color:var(--t-muted);"><?= __('est_members_lbl') ?></span>
                <strong class="tactical-display" style="font-size:1.45rem; color:var(--t-amber); margin-left:8px;"><span id="tacticalMemberCount">150</span> <?= __('riders_unit') ?></strong>
                <span style="font-size:0.74rem; color:#94a3b8; display:block;"><?= $isGreek ? 'Μετράνε μόνο τα ενεργά μέλη — slider έως ' . number_format($memberScale['max_members']) : 'Counts active members only — slider up to ' . number_format($memberScale['max_members']) ?></span>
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
                <div class="pack-price">€<?= rtrim(rtrim(number_format($lp['monthly_eur'], 2, '.', ''), '0'), '.') ?><small>/mo</small></div>
                <div class="pack-note"><?= htmlspecialchars($lpNote ?: ($isGreek ? 'Πακέτο Λέσχης' : 'Club Pack')) ?></div>
              </div>
            <?php endforeach; ?>
          </div>

          <!-- Separate Live GPS Radar Tiers (5 / 10 / 15 / 20 / 30) -->
          <div style="margin:22px 0; background:rgba(56, 189, 248, 0.05); border:1px solid rgba(56, 189, 248, 0.25); border-radius:12px; padding:16px;">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
              <h3 class="tactical-display" style="font-size:1.05rem; margin:0; color:#38bdf8;">
                📡 <?= $isGreek ? 'Επιχειρησιακό / Live GPS Radar (Θέσεις ανά Ημέρα)' : 'Operations / Live GPS Radar (Concurrent Slots)' ?>
              </h3>
              <span style="font-size:0.75rem; color:var(--t-muted);">
                <?= $isGreek ? 'Switch ανά μέλος από admin • Μοιράζεται σε ταυτόχρονες εκδρομές' : 'Admin switch per rider • Shared across same-day rides' ?>
              </span>
            </div>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(110px, 1fr)); gap:8px;" id="tacticalGpsGrid">
              <button type="button"
                      class="pack-card"
                      style="padding:10px 8px; text-align:center;"
                      data-gps-slug=""
                      data-gps-max="0"
                      data-gps-price="0"
                      data-gps-annual="0"
                      data-gps-name="<?= $isGreek ? 'Χωρίς GPS' : 'GPS Off' ?>">
                <div class="pack-name" style="font-size:0.85rem;"><?= $isGreek ? 'Χωρίς GPS' : 'GPS Off' ?></div>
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
                  <div class="pack-name" style="font-size:0.85rem;"><?= (int)$gt['max_radar_riders'] ?> GPS</div>
                  <div class="pack-price" style="font-size:1rem;">+€<?= $gPriceStr ?><small>/mo</small></div>
                </button>
              <?php endforeach; ?>
            </div>
          </div>

          <h3 class="tactical-display" style="font-size:1.15rem; margin-bottom:12px;"><?= __('addons_heading') ?></h3>
          <div class="addons-grid" id="tacticalAddonsGrid">
            <?php foreach ($liveAddons as $la):
              if ($la['module_key'] === 'domain') continue;
              $laName = $isGreek ? $la['name_el'] : $la['name_en'];
              $laDesc = $isGreek ? $la['desc_el'] : $la['desc_en'];
              if (!$isGreek && stripos($laDesc, 'IRIS') !== false) {
                  $laDesc = 'Automated dues collection, bank transfers & PDF receipts.';
              }
              $laChecked = in_array($la['module_key'], ['treasury'], true);
              $laPriceStr = rtrim(rtrim(number_format($la['monthly_eur'], 2, '.', ''), '0'), '.');
            ?>
              <label class="addon-card <?= $laChecked ? 'active' : '' ?>">
                <div>
                  <strong style="display:block; font-size:0.9rem;"><?= htmlspecialchars($la['icon'] . ' ' . $laName) ?></strong>
                  <small style="color:var(--t-muted);"><?= htmlspecialchars($laDesc) ?> (+€<?= $laPriceStr ?>/<?= $isGreek ? 'μήνα' : 'mo' ?>)</small>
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
          <h3 class="tactical-display" style="font-size:1.25rem; margin-bottom:14px;"><?= __('sum_title') ?></h3>
          <div class="summary-line"><span><?= __('sum_url') ?></span><strong class="tactical-mono" style="color:var(--t-amber);" id="tacticalSumUrl"><?= htmlspecialchars($rootDomain) ?>/creteriders</strong></div>
          <div class="summary-line"><span><?= __('sum_pack') ?></span><strong id="tacticalSumPack"><?= htmlspecialchars($isGreek ? ($defaultPkg['name_el'] ?? 'Club 150') : ($defaultPkg['name_en'] ?? 'Club 150')) ?></strong></div>
          <div class="summary-line"><span>📡 <?= $isGreek ? 'Θέσεις Live GPS' : 'Live GPS Slots' ?></span><strong id="tacticalSumGps" style="color:#38bdf8;"><?= $defaultGps ? ((int)$defaultGps['max_radar_riders'] . ' GPS') : ($isGreek ? 'Χωρίς GPS' : 'GPS Off') ?></strong></div>
          <div class="summary-line"><span><?= __('sum_addons') ?></span><strong id="tacticalSumAddons" style="text-align:right; max-width:170px;"></strong></div>
          <div class="summary-line"><span><?= __('sum_cycle') ?></span><strong id="tacticalSumCycle"><?= __('pricing_monthly') ?></strong></div>
          <div class="summary-line"><span><?= __('sum_gateways_lbl') ?></span><strong style="text-align:right; max-width:170px;"><?= __('sum_gateways_val') ?></strong></div>
          <div class="summary-total">
            <span style="color:var(--t-muted); font-size:0.85rem;"><?= __('sum_total_lbl') ?></span>
            <span class="amt" id="tacticalSumTotal">€64<small style="font-size:0.85rem; color:var(--t-muted);">/mo</small></span>
          </div>
          <button type="button" class="btn btn-primary open-checkout-btn" data-plan="<?= htmlspecialchars($defaultPkgSlug) ?>" id="tacticalLaunchBtn" style="width:100%;"><?= __('sum_launch_btn') ?></button>
          <p style="font-size:0.74rem; color:var(--t-muted); margin-top:10px; text-align:center;">
            <?= __('sum_hint') ?> <span class="tactical-mono" id="tacticalSumHintUrl"><?= htmlspecialchars($rootDomain) ?>/creteriders</span>
          </p>
        </aside>
      </div>

      <?php require __DIR__ . '/includes/demo_banner.php'; ?>

      <!-- Matrix Table (Dynamic from Backoffice Packages) -->
      <div class="matrix-wrap">
        <table class="t-matrix">
          <thead>
            <tr>
              <th><?= $isGreek ? 'Δυνατότητα / Υποσύστημα' : 'Capability / Feature' ?></th>
              <?php foreach ($livePackages as $lp): ?>
                <th><?= htmlspecialchars($isGreek ? $lp['name_el'] : $lp['name_en']) ?> (€<?= rtrim(rtrim(number_format($lp['monthly_eur'], 2, '.', ''), '0'), '.') ?>)</th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td><strong><?= $isGreek ? 'Όριο Μελών (Backoffice)' : 'Member Capacity (Backoffice)' ?></strong></td>
              <?php foreach ($livePackages as $lp): ?>
                <td><?= $lp['max_members'] >= 9999 ? __('cap_unlim_riders') : ($lp['max_members'] == 1 ? __('cap_1_rider') : (($isGreek ? 'Έως ' : 'Up to ') . $lp['max_members'])) ?></td>
              <?php endforeach; ?>
            </tr>
            <tr>
              <td><strong><?= $isGreek ? ('Διεύθυνση Φακέλου (' . htmlspecialchars($rootDomain) . '/onoma)') : ('Dedicated Folder URL (' . htmlspecialchars($rootDomain) . '/your-club)') ?></strong></td>
              <?php foreach ($livePackages as $lp): ?><td>&#10003;</td><?php endforeach; ?>
            </tr>
            <tr>
              <td><strong><?= $isGreek ? 'Ride Mode Wake-Lock & Πολυήμερες Εκδρομές' : 'Ride Mode Wake-Lock & Multi-Day Tours' ?></strong></td>
              <?php foreach ($livePackages as $lp): ?><td>&#10003;</td><?php endforeach; ?>
            </tr>
            <tr>
              <td><strong><?= $isGreek ? 'Γκαράζ Μελών, ICE Αίματος & Συνεργάτες' : 'Member Garage, ICE Blood Type & Partners' ?></strong></td>
              <?php foreach ($livePackages as $lp): ?><td><?= $lp['max_members'] > 1 ? '&#10003;' : '—' ?></td><?php endforeach; ?>
            </tr>
            <?php foreach ($liveAddons as $la):
              if ($la['module_key'] === 'domain') continue;
              $mKey = $la['module_key'];
              $laName = $isGreek ? $la['name_el'] : $la['name_en'];
              $laPrice = rtrim(rtrim(number_format($la['monthly_eur'], 2, '.', ''), '0'), '.');
            ?>
              <tr>
                <td><strong><?= htmlspecialchars($laName) ?></strong></td>
                <?php foreach ($livePackages as $lp):
                  $inc = in_array($mKey, $lp['included_modules'], true) || ($mKey === 'radar' && in_array('live_radar', $lp['included_modules'], true));
                ?>
                  <td>
                    <?php if ($inc): ?>
                      &#10003; <?= $isGreek ? 'Περιλαμβάνεται' : 'Included' ?>
                    <?php elseif ($lp['monthly_eur'] <= 0): ?>
                      —
                    <?php else: ?>
                      <?= $isGreek ? 'Πρόσθετο' : 'Add-on' ?> (+€<?= $laPrice ?>)
                    <?php endif; ?>
                  </td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>

  <!-- Backoffice + Direct Club App Login Architecture -->
  <section class="t-section" id="backoffice">
    <div class="container">
      <div class="t-sec-head">
        <span class="t-sec-kicker"><?= __('bo_kicker') ?></span>
        <h2 class="t-sec-title"><?= __('bo_title') ?></h2>
        <p class="t-sec-desc"><?= __('bo_desc') ?></p>
      </div>

      <div class="dual-grid">
        <div class="ui-window">
          <div class="ui-bar">
            <strong class="tactical-mono" style="color:var(--t-amber);"><?= __('bo_win_bar') ?></strong>
            <span style="color:var(--t-green);">SUPERADMIN</span>
          </div>
          <div style="padding:20px;">
            <div class="mini-row"><span><?= $isGreek ? 'Πακέτο' : 'Tier' ?>: <strong>Club 50</strong> (50 <?= __('riders_unit') ?>)</span><strong style="color:var(--t-amber);">€15 / <?= $isGreek ? 'μήνα' : 'mo' ?></strong></div>
            <div class="mini-row"><span><?= $isGreek ? 'Πακέτο' : 'Tier' ?>: <strong>Club 150</strong> (150 <?= __('riders_unit') ?>)</span><strong style="color:var(--t-amber);">€25 / <?= $isGreek ? 'μήνα' : 'mo' ?></strong></div>
            <div class="mini-row"><span><?= $isGreek ? 'Πακέτο' : 'Tier' ?>: <strong>Club 300</strong> (300 <?= __('riders_unit') ?>)</span><strong style="color:var(--t-green);">€39 / <?= $isGreek ? 'μήνα' : 'mo' ?></strong></div>
            <div class="mini-row"><span><?= $isGreek ? 'Επιχειρησιακό' : 'Operations' ?>: <strong>Live GPS (5–30 <?= $isGreek ? 'θέσεις' : 'slots' ?>)</strong></span><strong>+€6–€25 / <?= $isGreek ? 'μήνα' : 'mo' ?></strong></div>
            <div class="mini-row"><span><?= $isGreek ? 'Πρόσθετο' : 'Add-On' ?>: <strong><?= __('cap_tab_treasury_t') ?></strong></span><strong>+€10 / <?= $isGreek ? 'μήνα' : 'mo' ?></strong></div>
            <div style="margin-top:14px; display:flex; gap:10px;">
              <a href="admin/login.php" class="btn btn-primary btn-sm" target="_blank"><?= __('btn_officer_portal') ?></a>
            </div>
          </div>
        </div>

        <div class="ui-window">
          <div class="ui-bar">
            <strong class="tactical-mono" style="color:var(--t-green);"><?= __('bo_login_bar') ?> &bull; <span id="loginPreviewUrl"><?= htmlspecialchars($rootDomain) ?>/creteriders</span></strong>
            <span><?= __('bo_vault_lbl') ?></span>
          </div>
          <div style="padding:20px;">
            <div style="display:flex; align-items:center; gap:12px; margin-bottom:14px;">
              <img src="assets/images/club-badge-source.png" alt="Club Crest" style="width:46px; height:46px; border-radius:10px; object-fit:cover; border:1px solid var(--t-border-amber);">
              <div>
                <strong class="tactical-display" style="font-size:1.1rem;"><?= $isGreek ? 'Crete Riders MC — Πύλη Λέσχης' : 'Crete Riders MC — Club Portal' ?></strong>
                <div style="font-size:0.78rem; color:var(--t-muted);">DB: <code class="tactical-mono">easyride_tenant_creteriders</code></div>
              </div>
            </div>
            <div class="mini-row"><span><?= $isGreek ? 'Email Road Captain' : 'Road Captain Email' ?></span><strong class="tactical-mono">captain@creteriders.gr</strong></div>
            <div class="mini-row"><span><?= $isGreek ? 'Ρόλοι Πρόσβασης' : 'Role Access' ?></span><strong>President / Road Captain / Sweeper / Rider</strong></div>
            <div style="margin-top:14px; display:flex; gap:10px; flex-wrap:wrap;">
              <a href="<?= htmlspecialchars(saas_club_href('demo')) ?>" class="btn btn-primary btn-sm" style="flex:1;"><?= $isGreek ? 'Άνοιγμα Ζωντανού Demo (/demo) →' : 'Open Live Demo (/demo) →' ?></a>
              <a href="pricing.php" class="btn btn-secondary btn-sm"><?= __('bo_btn_billing') ?></a>
            </div>
          </div>
        </div>
      </div>

      <div class="t-faq-grid">
        <div class="t-faq-card"><h4><?= __('faq1_q') ?></h4><p><?= __('faq1_a') ?></p></div>
        <div class="t-faq-card"><h4><?= __('faq2_q') ?></h4><p><?= __('faq2_a') ?></p></div>
        <div class="t-faq-card"><h4><?= __('faq3_q') ?></h4><p><?= __('faq3_a') ?></p></div>
        <div class="t-faq-card"><h4><?= __('faq4_q') ?></h4><p><?= __('faq4_a') ?></p></div>
      </div>
    </div>
  </section>

  <script>
    (function() {
      const TACTICAL_CAPS = <?= json_encode($tacticalCaps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
      const rootDomain = <?= json_encode($rootDomain) ?>;
      const availMsg = <?= json_encode(__('hero_available_msg')) ?>;
      const monthlyLbl = <?= json_encode(__('pricing_monthly')) ?>;
      const annualLbl = <?= json_encode(__('pricing_annual')) ?>;
      const coreOnlyLbl = <?= json_encode($isGreek ? 'Μόνο Βασικό' : 'Core Only') ?>;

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

        const feedback = document.getElementById('checkerFeedback');
        if (feedback) {
          feedback.innerHTML = `&#10003; <strong class="tactical-mono">${rootDomain}/${cfg.slug}</strong> ${availMsg}`;
        }
        const previewTop = document.getElementById('previewUrlTop');
        if (previewTop) previewTop.textContent = `${rootDomain}/${cfg.slug}`;
        const sumUrl = document.getElementById('tacticalSumUrl');
        if (sumUrl) sumUrl.textContent = `${rootDomain}/${cfg.slug}`;
        const sumHint = document.getElementById('tacticalSumHintUrl');
        if (sumHint) sumHint.textContent = `${rootDomain}/${cfg.slug}`;
        const loginUrl = document.getElementById('loginPreviewUrl');
        if (loginUrl) loginUrl.textContent = `${rootDomain}/${cfg.slug}`;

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
