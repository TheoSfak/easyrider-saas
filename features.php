<?php
/**
 * EasyRide Clubs — Core Features & Capabilities (Bilingual EN/EL)
 */

require_once __DIR__ . '/includes/i18n.php';
$isEl = (site_lang() === 'el');

$pageTitle = $isEl
    ? 'Βασικές Δυνατότητες Πλατφόρμας — EasyRide Clubs'
    : 'Core Platform Features — EasyRide Clubs';
$pageDesc  = $isEl
    ? 'Εξερευνήστε τις δυνατότητες του EasyRide: Mobile Ride Mode με Wake-Lock, Πολυήμερες Εκδρομές, Οδικοί Συνεργάτες SOS, Ζωντανό Ραντάρ & Συνδρομές.'
    : 'Explore EasyRide features: Mobile Ride Mode with Handlebar Wake-Lock, Multi-Day Tour Stages, Road Partners SOS Network, Formation Radar, and Automated Club Dues.';
$activeNav  = 'features';

require_once __DIR__ . '/includes/header.php';
?>

  <!-- Subpage Hero Banner -->
  <section class="page-hero">
    <div class="container">
      <div class="page-breadcrumb">
        <a href="index.php"><?= $isEl ? 'Αρχική' : 'Home' ?></a> &bull; <span><?= $isEl ? 'Δυνατότητες' : 'Platform Features' ?></span>
      </div>
      <h1 class="page-hero-title">
        <?= $isEl ? 'Σχεδιασμένο για Κομβόι,' : 'Engineered for Convoys,' ?> <br>
        <span class="text-gradient"><?= $isEl ? 'Δοκιμασμένο σε Ορεινά Περάσματα' : 'Tested on High Mountain Passes' ?></span>
      </h1>
      <p class="page-hero-subtitle">
        <?= $isEl
            ? 'Οι κοινές εφαρμογές GPS φτιάχτηκαν για μεμονωμένα αυτοκίνητα στην πόλη. Το EasyRide δίνει σε λέσχες, Road Captains και Ουραγούς εξειδικευμένα εργαλεία σχηματισμού και ασφάλειας.'
            : 'Consumer GPS tools are built for solo cars in city traffic. EasyRide gives motorcycle clubs, Road Captains, and Sweepers specialized tactical tools for coordinated formation and safety.' ?>
      </p>
    </div>
  </section>

  <!-- Feature 1: Mobile Ride Mode with Handlebar Wake-Lock -->
  <section class="feature-deep-dive" id="ridemode">
    <div class="container">
      <div class="feature-row">
        <div class="feature-media-box" style="padding:0; background:transparent;">
          <div class="app-screen-container">
            <div class="app-screen-topbar">
              <div style="display:flex; align-items:center; gap:8px;">
                <span class="radar-live-dot" style="background:#ef4444;"></span>
                <strong style="color:#ef4444; font-size:0.75rem;">LIVE RIDE MODE</strong>
                <span style="color:var(--text-dim);">•</span>
                <span style="color:#10b981; font-weight:700; font-size:0.75rem;">⚡ WAKE-LOCK: ON</span>
              </div>
              <div style="font-family:monospace; color:var(--text-dim); font-size:0.75rem;">
                <?= $isEl ? 'ΜΠΑΤΑΡΙΑ: 89%' : 'BATTERY: 89%' ?> • 38.049°N, 23.821°E
              </div>
            </div>
            <div class="app-screen-body">
              <div class="ride-mode-cockpit">
                <div class="cockpit-hud">
                  <div>
                    <div class="cockpit-hud-val">92</div>
                    <div class="cockpit-hud-lbl">KM/H</div>
                  </div>
                  <div>
                    <div class="cockpit-hud-val" style="color:var(--text-main);">NW 315°</div>
                    <div class="cockpit-hud-lbl"><?= $isEl ? 'Πορεία' : 'Heading' ?></div>
                  </div>
                  <div>
                    <div class="cockpit-hud-val" style="color:#34d399;">+840m</div>
                    <div class="cockpit-hud-lbl"><?= $isEl ? 'Υψόμετρο' : 'Altitude' ?></div>
                  </div>
                </div>

                <div style="background:#0e131d; border:1px solid rgba(255,255,255,0.06); border-radius:8px; padding:10px 14px; display:flex; justify-content:space-between; align-items:center; font-size:0.82rem;">
                  <span>🏍️ <strong><?= $isEl ? 'Σχηματισμός:' : 'Pack Formation:' ?></strong> <?= $isEl ? '18 Μοτοσικλέτες' : '18 Bikes (Staggered)' ?></span>
                  <span style="color:var(--accent-amber); font-weight:700;"><?= $isEl ? 'Πάσο Δελφών: 42 km' : 'Delphi Pass: 42 km' ?></span>
                </div>

                <div class="cockpit-action-grid">
                  <button type="button" class="cockpit-btn active-status">
                    <span>🟢</span> <?= $isEl ? 'ΣΤΟ ΔΡΟΜΟ' : 'EN ROUTE (OK)' ?>
                  </button>
                  <button type="button" class="cockpit-btn">
                    <span>☕</span> <?= $isEl ? 'ΣΤΑΣΗ' : 'PIT STOP' ?>
                  </button>
                  <button type="button" class="cockpit-btn" style="border-color:rgba(245,158,11,0.4);">
                    <span>⚠️</span> <?= $isEl ? 'ΕΜΕΙΝΑ ΠΙΣΩ' : 'FELL BEHIND' ?>
                  </button>
                  <button type="button" class="cockpit-btn" style="border-color:rgba(239,68,68,0.4); color:#f87171;">
                    <span>🔧</span> <?= $isEl ? 'ΒΛΑΒΗ / SOS' : 'BREAKDOWN / SOS' ?>
                  </button>
                </div>

                <div class="cockpit-sos-bar">
                  <div style="font-size:0.82rem;">
                    <strong style="color:#fff;">🚨 <?= $isEl ? 'Κοντινότερος Συνεργάτης:' : 'Nearest Road Partner:' ?></strong>
                    <div style="color:rgba(255,255,255,0.85); font-size:0.75rem;"><?= $isEl ? 'MotoTech Οδική Βοήθεια (Δελφοί 42 χλμ) — ~15 λεπτά' : 'MotoTech Recovery (Delphi km 42) — ~15m response' ?></div>
                  </div>
                  <button type="button" style="background:#ef4444; color:#fff; border:none; border-radius:6px; padding:6px 12px; font-weight:800; font-size:0.8rem; cursor:pointer;">
                    📞 <?= $isEl ? 'Κλήση 1-Κλικ' : '1-Tap Call' ?>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
        <div class="feature-content-box">
          <span class="section-tag"><?= $isEl ? 'Κονσόλα Αναβάτη' : 'Rider Cockpit' ?></span>
          <h3><?= $isEl ? 'Mobile Ride Mode με Wake-Lock Τιμονιού' : 'Mobile Ride Mode with Handlebar Wake-Lock' ?></h3>
          <p>
            <?= $isEl
                ? 'Σχεδιασμένο ειδικά για βάσεις κινητού στο τιμόνι. Μεγάλα κουμπιά υψηλής αντίθεσης που πατιούνται άνετα με γάντια οδήγησης.'
                : 'Designed specifically for smartphone mounts on motorcycle handlebars. High-contrast controls easy to tap with riding gloves at a glance.' ?>
          </p>
          <ul class="showcase-bullets">
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong><?= $isEl ? 'Hardware Screen Wake-Lock:' : 'Hardware Screen Wake-Lock:' ?></strong> <?= $isEl ? 'Αποτρέπει το σβήσιμο της οθόνης κατά τη διάρκεια ενεργών κομβόι.' : 'Prevents phone screens from sleeping during active convoy runs.' ?></span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong><?= $isEl ? 'Ενημέρωση Κατάστασης 1-Κλικ:' : '1-Tap Status Updates:' ?></strong> <?= $isEl ? 'Ειδοποιήστε άμεσα Road Captains για στάση, βλάβη ή ανάγκη ανασυγκρότησης.' : 'Notify Road Captains instantly if you stopped, fell behind, or need assistance.' ?></span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong><?= $isEl ? 'Checklist Πριν την Εκκίνηση:' : 'Pre-Ride Safety Checklist:' ?></strong> <?= $isEl ? 'Υποχρεωτικός έλεγχος ελαστικών, φώτων και εγγράφων πριν την αναχώρηση.' : 'Automated safety check before rolling out of the staging point.' ?></span>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </section>

  <!-- Feature 2: Multi-Day Tours & Daily Stage Dispatch -->
  <section class="feature-deep-dive" id="multiday">
    <div class="container">
      <div class="feature-row reverse">
        <div class="feature-media-box" style="padding:0; background:transparent;">
          <div class="app-screen-container">
            <div class="app-screen-topbar">
              <div style="display:flex; align-items:center; gap:8px;">
                <strong style="color:var(--accent-amber); font-size:0.8rem;">🗺️ <?= $isEl ? 'ΠΛΑΝΟ ΕΚΔΡΟΜΗΣ' : 'EXPEDITION DISPATCH' ?></strong>
                <span style="color:var(--text-dim);">•</span>
                <span style="color:var(--text-muted); font-size:0.75rem;">Pindus Alpine Rally</span>
              </div>
              <span style="background:rgba(16,185,129,0.15); color:#34d399; padding:2px 8px; border-radius:4px; font-size:0.72rem; font-weight:700;">
                <?= $isEl ? 'ΕΝΕΡΓΗ ΔΡΑΣΗ' : 'ACTIVE MISSION' ?>
              </span>
            </div>
            <div class="app-screen-body">
              <div class="tour-stage-tabs">
                <span class="stage-tab-pill active"><?= $isEl ? 'Ημέρα 1: Αθήνα → Δελφοί (184 km)' : 'Day 1: Athens → Delphi (184 km)' ?></span>
                <span class="stage-tab-pill"><?= $isEl ? 'Ημέρα 2: Δελφοί → Μετέωρα (210 km)' : 'Day 2: Delphi → Meteora (210 km)' ?></span>
                <span class="stage-tab-pill"><?= $isEl ? 'Ημέρα 3: Μετέωρα → Μέτσοβο (165 km)' : 'Day 3: Meteora → Metsovo (165 km)' ?></span>
              </div>

              <div class="tour-stats-bar">
                <div class="tour-stat-item"><strong>184.2 km</strong><span><?= $isEl ? 'Απόσταση' : 'Distance' ?></span></div>
                <div class="tour-stat-item"><strong>2h 45m</strong><span><?= $isEl ? 'Διάρκεια' : 'Ride Time' ?></span></div>
                <div class="tour-stat-item"><strong style="color:#34d399;">+1,120m</strong><span><?= $isEl ? 'Υψομετρική' : 'Elevation' ?></span></div>
                <div class="tour-stat-item"><strong style="color:var(--accent-amber);">24 <?= $isEl ? 'Μηχανές' : 'Bikes' ?></strong><span><?= $isEl ? 'Συμμετοχές' : 'Roster' ?></span></div>
              </div>

              <div style="background:#0d121c; border-radius:8px; border:1px solid rgba(255,255,255,0.06); padding:10px 14px; margin-bottom:12px; font-size:0.8rem; line-height:1.7;">
                <div style="display:flex; justify-content:space-between; border-bottom:1px solid rgba(255,255,255,0.05); padding-bottom:4px; margin-bottom:4px;">
                  <span>📍 <strong><?= $isEl ? 'Σημείο Συνάντησης:' : 'Muster Point:' ?></strong> Shell <?= $isEl ? 'Εθνικής Οδού χλμ 28' : 'Highway km 28' ?></span>
                  <span style="color:var(--accent-amber); font-weight:700;">08:30 <?= $isEl ? 'Αναχώρηση' : 'Departure' ?></span>
                </div>
                <div style="display:flex; justify-content:space-between; border-bottom:1px solid rgba(255,255,255,0.05); padding-bottom:4px; margin-bottom:4px;">
                  <span>☕ <strong><?= $isEl ? 'Στάση Καυσίμων & Καφέ:' : 'Pit & Fuel Stop:' ?></strong> <?= $isEl ? 'Κρύα Λιβαδειάς' : 'Livadeia Spring Cafe' ?></span>
                  <span style="color:var(--text-muted);">11:15 (45 min)</span>
                </div>
                <div style="display:flex; justify-content:space-between;">
                  <span>🏨 <strong><?= $isEl ? 'Διανυκτέρευση:' : 'Overnight Stay:' ?></strong> Amalia Hotel Delphi</span>
                  <span style="color:#10b981; font-weight:700;">24 <?= $isEl ? 'Δωμάτια' : 'Bikes Reserved' ?></span>
                </div>
              </div>

              <div style="display:flex; gap:10px;">
                <button type="button" class="btn btn-primary" style="flex:1; padding:8px 12px; font-size:0.82rem;">📥 <?= $isEl ? 'Λήψη GPX Σταδίου' : 'Download Stage GPX' ?></button>
                <button type="button" class="btn btn-outline" style="padding:8px 12px; font-size:0.82rem;">🔗 <code>PINDUS-26</code></button>
              </div>
            </div>
          </div>
        </div>
        <div class="feature-content-box">
          <span class="section-tag"><?= $isEl ? 'Εκδρομές & Touring' : 'Expeditions & Touring' ?></span>
          <h3><?= $isEl ? 'Πολυήμερες Εκδρομές & Στάδια' : 'Multi-Day Tours & Daily Stage Dispatch' ?></h3>
          <p>
            <?= $isEl
                ? 'Από κυριακάτικες βόλτες μέχρι πολυήμερα rallies, το EasyRide οργανώνει κάθε διαδρομή σε ξεκάθαρα ημερήσια στάδια.'
                : 'From afternoon canyon rides to week-long rallies, EasyRide organizes complex trips into clean daily stages.' ?>
          </p>
          <ul class="showcase-bullets">
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong><?= $isEl ? 'Διαίρεση Ημερήσιων Σταδίων:' : 'Daily Stage Division:' ?></strong> <?= $isEl ? 'Ξεχωριστοί χάρτες, υψομετρικά και καταλύματα ανά ημέρα.' : 'Separate route maps, distance metrics, and hotel checkpoints per day.' ?></span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong><?= $isEl ? 'Στάσεις Καυσίμων & Σημεία Συνάντησης:' : 'Fuel & Waypoint Stops:' ?></strong> <?= $isEl ? 'Προγραμματισμός στάσεων βάσει της μικρότερης αυτονομίας.' : 'Plan stops tailored around the smallest tank in the pack.' ?></span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong><?= $isEl ? 'Εξαγωγή σε Google Maps & GPX:' : 'Direct Navigation Sync:' ?></strong> <?= $isEl ? 'Άμεση αποστολή διαδρομής σε κινητό, Garmin ή OsmAnd.' : '1-click export to Google Maps, Garmin, or GPX on every rider device.' ?></span>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </section>

  <!-- Feature 3: Live Ride Radar & Sweeper Guard -->
  <section class="feature-deep-dive" id="radar">
    <div class="container">
      <div class="feature-row">
        <div class="feature-media-box" style="padding:0; background:transparent;">
          <div class="app-screen-container">
            <div class="app-screen-topbar">
              <div style="display:flex; align-items:center; gap:8px;">
                <span class="radar-live-dot"></span>
                <strong style="color:var(--danger); font-size:0.8rem;">TACTICAL OPS RADAR</strong>
                <span style="color:var(--text-dim);">•</span>
                <span style="font-size:0.75rem; color:var(--text-muted);"><?= $isEl ? 'Κανάλι: Ch 4' : 'Radio: Ch 4 Sub 12' ?></span>
              </div>
              <span style="font-family:monospace; font-size:0.75rem; color:var(--accent-amber);">18 <?= $isEl ? 'ΣΥΝΔΕΔΕΜΕΝΟΙ' : 'CONNECTED' ?></span>
            </div>
            <div class="app-screen-body" style="padding:14px 20px;">
              <div class="ui-mockup-radar" style="padding:16px; border-radius:10px; height:240px; margin-bottom:12px;">
                <div class="radar-header">
                  <span class="radar-live-indicator"><span class="radar-live-dot"></span> <?= $isEl ? 'ΣΧΗΜΑΤΙΣΜΟΣ: STAGGERED' : 'FORMATION: STAGGERED' ?></span>
                  <span style="font-size:0.75rem; color:var(--text-muted); font-family:monospace;">38.0492° N, 23.8211° E</span>
                </div>
                <div class="radar-map-sim" id="radarMapSim" style="margin:12px 0;">
                  <div class="rider-marker" style="top:20%; left:70%;">
                    <div class="marker-dot" style="background:#f59e0b; color:#f59e0b;"></div>
                    <span class="marker-label" style="color:#f59e0b;">👑 Road Captain (Theo) — 104 km/h</span>
                  </div>
                  <div class="rider-marker" style="top:45%; left:48%;">
                    <div class="marker-dot" style="background:#10b981; color:#10b981;"></div>
                    <span class="marker-label" style="color:#10b981;">🏍️ <?= $isEl ? 'Κορμός (8 μηχανές)' : 'Mid-Pack (8 bikes)' ?></span>
                  </div>
                  <div class="rider-marker" style="top:75%; left:22%;">
                    <div class="marker-dot" style="background:#ef4444; color:#ef4444;"></div>
                    <span class="marker-label" style="color:#ef4444;">🛡️ <?= $isEl ? 'Ουραγός (Γιώργος) — Κενό 1.1 km' : 'Sweeper (George) — Gap 1.1 km' ?></span>
                  </div>
                </div>
                <div style="display:flex; justify-content:space-between; font-size:0.75rem; color:var(--text-dim); border-top:1px solid rgba(255,255,255,0.08); padding-top:8px;">
                  <span><?= $isEl ? 'Ταχύτητα: 98 km/h' : 'Pack Speed: 98 km/h' ?></span>
                  <span><?= $isEl ? 'Εύρος: 1.1 km' : 'Spread: 1.1 km' ?></span>
                  <span style="color:#10b981; font-weight:700;">● <?= $isEl ? 'ΟΥΡΑΓΟΣ ΣΕ ΣΥΓΧΡΟΝΙΣΜΟ' : 'SWEEPER IN SYNC' ?></span>
                </div>
              </div>
              <div style="background:#0e131d; border:1px solid rgba(245,158,11,0.25); border-radius:8px; padding:8px 12px; display:flex; align-items:center; gap:10px; font-size:0.8rem;">
                <span>📢</span>
                <div style="color:var(--text-muted); flex:1;">
                  <strong>Road Captain:</strong> "<?= $isEl ? 'Χαλίκι στη δεξιά στροφή στο χλμ 52 — κλείστε αριστερά.' : 'Debris on right apex at km 52, shift staggered left.' ?>"
                </div>
                <span style="color:var(--text-dim); font-size:0.7rem; font-family:monospace;">12s</span>
              </div>
            </div>
          </div>
        </div>
        <div class="feature-content-box">
          <span class="section-tag"><?= $isEl ? 'Ασφάλεια & Σχηματισμός' : 'Safety & Formation' ?></span>
          <h3><?= $isEl ? 'Ζωντανό Ραντάρ Κομβόι & Τηλεμετρία Ουραγού' : 'Live Convoy Radar & Sweeper Telemetry' ?></h3>
          <p>
            <?= $isEl
                ? 'Παρακολουθήστε σε πραγματικό χρόνο τη συνοχή της ομάδας. Αν κάποιος μείνει πίσω σε διασταύρωση ή ορεινό πέρασμα, ο Road Captain ειδοποιείται άμεσα.'
                : 'Track group cohesion in real time. Road Captains and Sweepers spot gaps immediately in heavy traffic or mountain switchbacks.' ?>
          </p>
          <ul class="showcase-bullets">
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong><?= $isEl ? 'Ειδοποίηση Απόστασης Ουραγού:' : 'Sweeper Distance Guard:' ?></strong> <?= $isEl ? 'Αυτόματος συναγερμός όταν ανοίγει το κενό από το τέλος της πομπής.' : 'Automatic alert if rear guard separation exceeds safe pack distance.' ?></span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong><?= $isEl ? 'Κέντρο Live Επιχειρήσεων:' : 'Live Operations Dashboard:' ?></strong> <?= $isEl ? 'Θέση, ταχύτητα και κατάσταση κάθε αναβάτη σε ενιαίο χάρτη.' : 'Unified map displaying every rider speed, position, and formation state.' ?></span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong><?= $isEl ? 'Μηνύματα Κινδύνου Οδοστρώματος:' : 'Road Hazard Alerts:' ?></strong> <?= $isEl ? 'Γρήγορες ειδοποιήσεις για κινδύνους, βλάβες και ανασυγκρότηση.' : 'Fast convoy notifications for gravel hazards, halts, and regrouping.' ?></span>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </section>

  <!-- Feature 4: Member Garage, Treasury & After-Ride Reports -->
  <section class="feature-deep-dive" id="roster">
    <div id="treasury" style="position:relative; top:-80px;"></div>
    <div id="reports" style="position:relative; top:-80px;"></div>
    <div id="partners" style="position:relative; top:-80px;"></div>
    <div class="container">
      <div class="feature-row reverse">
        <div class="feature-media-box" style="padding:0; background:transparent;">
          <div class="app-screen-container">
            <div class="app-screen-topbar">
              <div style="display:flex; align-items:center; gap:8px;">
                <strong style="color:var(--text-main); font-size:0.8rem;">🏁 <?= $isEl ? 'ΑΝΑΦΟΡΑ ΔΙΑΔΡΟΜΗΣ & ΜΕΛΗ' : 'AFTER-RIDE DEBRIEF & ROSTER' ?></strong>
              </div>
              <span style="font-family:monospace; font-size:0.75rem; color:var(--accent-amber);">MISSION #133</span>
            </div>
            <div class="app-screen-body">
              <div style="background:#0d121c; border-radius:10px; padding:16px; margin-bottom:12px; border:1px solid rgba(255,255,255,0.06);">
                <div style="font-family:'Outfit',sans-serif; font-size:1.1rem; font-weight:800; color:#fff; margin-bottom:6px;">
                  <?= $isEl ? 'Διαδρομή: Ηράκλειο → Άγιος Νικόλαος (Κρήτη)' : 'Route: Heraklion → Agios Nikolaos (Crete)' ?>
                </div>
                <div style="font-size:0.75rem; color:var(--text-dim); margin-bottom:12px;">
                  Road Captain: Theo S. • Sweeper: George K. • 18 Motorcycles
                </div>
                <div style="display:grid; grid-template-columns:repeat(4, 1fr); gap:8px; text-align:center;">
                  <div style="background:#131926; padding:8px 4px; border-radius:6px;"><div style="font-family:'Outfit',sans-serif; font-size:1.1rem; font-weight:800; color:var(--accent-amber);">67.9 km</div><div style="font-size:0.65rem; color:var(--text-dim);"><?= $isEl ? 'ΑΠΟΣΤΑΣΗ' : 'DISTANCE' ?></div></div>
                  <div style="background:#131926; padding:8px 4px; border-radius:6px;"><div style="font-family:'Outfit',sans-serif; font-size:1.1rem; font-weight:800; color:#fff;">1h 14m</div><div style="font-size:0.65rem; color:var(--text-dim);"><?= $isEl ? 'ΧΡΟΝΟΣ' : 'DURATION' ?></div></div>
                  <div style="background:#131926; padding:8px 4px; border-radius:6px;"><div style="font-family:'Outfit',sans-serif; font-size:1.1rem; font-weight:800; color:#34d399;">55 km/h</div><div style="font-size:0.65rem; color:var(--text-dim);"><?= $isEl ? 'ΜΕΣΗ ΩΡ.' : 'AVG SPEED' ?></div></div>
                  <div style="background:#131926; padding:8px 4px; border-radius:6px;"><div style="font-family:'Outfit',sans-serif; font-size:1.1rem; font-weight:800; color:#60a5fa;">0</div><div style="font-size:0.65rem; color:var(--text-dim);"><?= $isEl ? 'ΣΥΜΒΑΝΤΑ' : 'INCIDENTS' ?></div></div>
                </div>
              </div>
              <div style="background:#090c12; border:1px solid rgba(255,255,255,0.06); border-radius:8px; padding:10px 14px; display:flex; justify-content:space-between; align-items:center;">
                <div style="font-size:0.78rem;">
                  <strong><?= $isEl ? 'Σύνδεσμος Replay:' : 'Replay Share Token:' ?></strong> <code>REPLAY-CRETE-133</code>
                </div>
                <span style="color:#10b981; font-weight:700; font-size:0.75rem;"><?= $isEl ? '● ΟΛΟΚΛΗΡΩΘΗΚΕ' : '● COMPLETED' ?></span>
              </div>
            </div>
          </div>
        </div>
        <div class="feature-content-box">
          <span class="section-tag"><?= $isEl ? 'Μητρώο, Ταμείο & Αναφορές' : 'Roster, Treasury & Debrief' ?></span>
          <h3><?= $isEl ? 'Γκαράζ Μελών, ICE Αίματος, Συνδρομές & Replay' : 'Member Garage, ICE Safety, Dues & Route Replay' ?></h3>
          <p>
            <?= $isEl
                ? 'Διαχειριστείτε μέλη, μοτοσικλέτες, επαφές έκτακτης ανάγκης (ICE), μηνιαίες συνδρομές (' . 'Ελληνικό IRIS QR, κάρτες, τράπεζα) και αυτόματες αναφορές διαδρομής.'
                : 'Manage members, motorcycle specs, emergency ICE & blood-type profiles, automated club dues (Stripe & SEPA bank receipts), and shareable post-ride GPS replays.' ?>
          </p>
          <div style="margin-top:20px;">
            <a href="pricing.php" class="btn btn-primary"><?= $isEl ? 'Δείτε Πακέτα & Τιμές' : 'View Packages & Pricing' ?> &rarr;</a>
          </div>
        </div>
      </div>
    </div>
  </section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
