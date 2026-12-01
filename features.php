<?php
/**
 * EasyRide Clubs — Core Features & Capabilities
 */

$pageTitle = 'Core Platform Features — EasyRide Clubs';
$pageDesc  = 'Explore EasyRide features: Mobile Ride Mode with Handlebar Wake-Lock, Multi-Day Tour Stages, Road Partners SOS Network, Formation Radar, and Automated Club Dues.';
$activeNav  = 'features';

require_once __DIR__ . '/includes/header.php';
?>

  <!-- Subpage Hero Banner -->
  <section class="page-hero">
    <div class="container">
      <div class="page-breadcrumb">
        <a href="index.php">Home</a> &bull; <span>Platform Features</span>
      </div>
      <h1 class="page-hero-title">
        Engineered for Convoys, <br>
        <span class="text-gradient">Tested on High Mountain Passes</span>
      </h1>
      <p class="page-hero-subtitle">
        Consumer GPS tools are built for solo cars in city traffic. EasyRide gives motorcycle clubs, Road Captains, and Sweepers the specialized tactical tools required for coordinated group formation and emergency safety.
      </p>
    </div>
  </section>

  <!-- Feature 1: Mobile Ride Mode with Handlebar Wake-Lock -->
  <section class="feature-deep-dive" id="ridemode">
    <div class="container">
      <div class="feature-row">
        <div class="feature-media-box" style="padding:0; background:transparent;">
          <!-- Authentic App Screen: Handlebar Ride Mode -->
          <div class="app-screen-container">
            <div class="app-screen-topbar">
              <div style="display:flex; align-items:center; gap:8px;">
                <span class="radar-live-dot" style="background:#ef4444;"></span>
                <strong style="color:#ef4444; font-size:0.75rem;">LIVE RIDE MODE</strong>
                <span style="color:var(--text-dim);">•</span>
                <span style="color:#10b981; font-weight:700; font-size:0.75rem;">⚡ WAKE-LOCK: ON</span>
              </div>
              <div style="font-family:monospace; color:var(--text-dim); font-size:0.75rem;">
                BATTERY: 89% • 38.049°N, 23.821°E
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
                    <div class="cockpit-hud-lbl">Heading</div>
                  </div>
                  <div>
                    <div class="cockpit-hud-val" style="color:#34d399;">+840m</div>
                    <div class="cockpit-hud-lbl">Altitude</div>
                  </div>
                </div>

                <div style="background:#0e131d; border:1px solid rgba(255,255,255,0.06); border-radius:8px; padding:10px 14px; display:flex; justify-content:space-between; align-items:center; font-size:0.82rem;">
                  <span>🏍️ <strong>Pack Formation:</strong> 18 Bikes (Staggered)</span>
                  <span style="color:var(--accent-amber); font-weight:700;">Delphi Pass: 42 km</span>
                </div>

                <div class="cockpit-action-grid">
                  <button type="button" class="cockpit-btn active-status">
                    <span>🟢</span> ΣΤΟ ΔΡΟΜΟ (En Route)
                  </button>
                  <button type="button" class="cockpit-btn">
                    <span>☕</span> ΣΤΑΣΗ (Pit Stop)
                  </button>
                  <button type="button" class="cockpit-btn" style="border-color:rgba(245,158,11,0.4);">
                    <span>⚠️</span> ΕΜΕΙΝΑ ΠΙΣΩ (Fell Behind)
                  </button>
                  <button type="button" class="cockpit-btn" style="border-color:rgba(239,68,68,0.4); color:#f87171;">
                    <span>🔧</span> ΒΛΑΒΗ / SOS (Breakdown)
                  </button>
                </div>

                <div class="cockpit-sos-bar">
                  <div style="font-size:0.82rem;">
                    <strong style="color:#fff;">🚨 Nearest Road Partner:</strong>
                    <div style="color:rgba(255,255,255,0.85); font-size:0.75rem;">MotoTech Recovery (Delphi km 42) — ~15m response</div>
                  </div>
                  <button type="button" style="background:#ef4444; color:#fff; border:none; border-radius:6px; padding:6px 12px; font-weight:800; font-size:0.8rem; cursor:pointer;">
                    📞 1-Tap Call
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
        <div class="feature-content-box">
          <span class="section-tag">Rider Cockpit</span>
          <h3>Mobile Ride Mode with Handlebar Wake-Lock</h3>
          <p>
            Designed specifically for smartphone mounts on motorcycle handlebars. Riders get clear, high-contrast controls that can be operated with riding gloves at a glance.
          </p>
          <ul class="showcase-bullets">
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Hardware Screen Wake-Lock:</strong> Prevents phone screens from sleeping during active convoy runs.</span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>1-Tap Status Updates:</strong> Let Road Captains know instantly if you are on the way, at the stop, all OK, or experiencing mechanical failure.</span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Pre-Ride Safety Checklist:</strong> Automated mandatory inspection checklist before rolling out of the staging point.</span>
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
          <!-- Authentic App Screen: Multi-Day Stage Dispatcher -->
          <div class="app-screen-container">
            <div class="app-screen-topbar">
              <div style="display:flex; align-items:center; gap:8px;">
                <strong style="color:var(--accent-amber); font-size:0.8rem;">🗺️ EXPEDITION DISPATCH</strong>
                <span style="color:var(--text-dim);">•</span>
                <span style="color:var(--text-muted); font-size:0.75rem;">Pindus Alpine Rally 2026</span>
              </div>
              <span style="background:rgba(16,185,129,0.15); color:#34d399; padding:2px 8px; border-radius:4px; font-size:0.72rem; font-weight:700;">
                ACTIVE MISSION
              </span>
            </div>
            <div class="app-screen-body">
              <div class="tour-stage-tabs">
                <span class="stage-tab-pill active">Day 1: Αθήνα → Δελφοί (184 km)</span>
                <span class="stage-tab-pill">Day 2: Δελφοί → Μετέωρα (210 km)</span>
                <span class="stage-tab-pill">Day 3: Μετέωρα → Μέτσοβο (165 km)</span>
              </div>

              <div class="tour-stats-bar">
                <div class="tour-stat-item">
                  <strong>184.2 km</strong>
                  <span>Distance</span>
                </div>
                <div class="tour-stat-item">
                  <strong>2h 45m</strong>
                  <span>Ride Time</span>
                </div>
                <div class="tour-stat-item">
                  <strong style="color:#34d399;">+1,120m</strong>
                  <span>Elevation</span>
                </div>
                <div class="tour-stat-item">
                  <strong style="color:var(--accent-amber);">24 Bikes</strong>
                  <span>Roster</span>
                </div>
              </div>

              <div style="background:#0d121c; border-radius:8px; border:1px solid rgba(255,255,255,0.06); padding:10px 14px; margin-bottom:12px; font-size:0.8rem; line-height:1.7;">
                <div style="display:flex; justify-content:space-between; border-bottom:1px solid rgba(255,255,255,0.05); padding-bottom:4px; margin-bottom:4px;">
                  <span>📍 <strong>Muster Point:</strong> Shell National Road km 28</span>
                  <span style="color:var(--accent-amber); font-weight:700;">08:30 Departure</span>
                </div>
                <div style="display:flex; justify-content:space-between; border-bottom:1px solid rgba(255,255,255,0.05); padding-bottom:4px; margin-bottom:4px;">
                  <span>☕ <strong>Pit &amp; Fuel Stop:</strong> Livadeia Spring Water Cafe</span>
                  <span style="color:var(--text-muted);">11:15 (45 min break)</span>
                </div>
                <div style="display:flex; justify-content:space-between;">
                  <span>🏨 <strong>Overnight Stay:</strong> Amalia Hotel Delphi</span>
                  <span style="color:#10b981; font-weight:700;">24 Bikes Reserved</span>
                </div>
              </div>

              <div style="display:flex; gap:10px;">
                <button type="button" class="btn btn-primary" style="flex:1; padding:8px 12px; font-size:0.82rem;">
                  📥 Download Stage GPX
                </button>
                <button type="button" class="btn btn-outline" style="padding:8px 12px; font-size:0.82rem;">
                  🔗 Token: <code>PINDUS-26</code>
                </button>
              </div>
            </div>
          </div>
        </div>
        <div class="feature-content-box">
          <span class="section-tag">Expeditions &amp; Touring</span>
          <h3>Multi-Day Tours &amp; Daily Stage Dispatch</h3>
          <p>
            From single-afternoon canyon carving to week-long cross-country rallies, EasyRide organizes complex journeys into clear daily stages.
          </p>
          <ul class="showcase-bullets">
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Daily Stage Division (Day 1, Day 2, Day 3 Tabs):</strong> Each day features distinct route maps, distance &amp; duration calculations, and overnight hotel / muster points.</span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Waypoint &amp; Fuel Stop Planning:</strong> Design scenic photo stops, twisty bypasses, and fuel intervals based on the smallest tank in the pack.</span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Direct Navigation Sync:</strong> 1-click export to Google Maps, Garmin, or GPX files directly on every rider's device.</span>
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
          <!-- Authentic App Screen: Tactical Ops Radar -->
          <div class="app-screen-container">
            <div class="app-screen-topbar">
              <div style="display:flex; align-items:center; gap:8px;">
                <span class="radar-live-dot"></span>
                <strong style="color:var(--danger); font-size:0.8rem;">TACTICAL OPS RADAR</strong>
                <span style="color:var(--text-dim);">•</span>
                <span style="font-size:0.75rem; color:var(--text-muted);">Radio: Ch 4 Sub 12</span>
              </div>
              <span style="font-family:monospace; font-size:0.75rem; color:var(--accent-amber);">18 RIDERS CONNECTED</span>
            </div>
            <div class="app-screen-body" style="padding:14px 20px;">
              <div class="ui-mockup-radar" style="padding:16px; border-radius:10px; height:240px; margin-bottom:12px;">
                <div class="radar-header">
                  <span class="radar-live-indicator"><span class="radar-live-dot"></span> FORMATION: STAGGERED</span>
                  <span style="font-size:0.75rem; color:var(--text-muted); font-family:monospace;">GPS: 38.0492° N, 23.8211° E</span>
                </div>
                <div class="radar-map-sim" id="radarMapSim" style="margin:12px 0;">
                  <div class="rider-marker" style="top:20%; left:70%;">
                    <div class="marker-dot" style="background:#f59e0b; color:#f59e0b;"></div>
                    <span class="marker-label" style="color:#f59e0b;">👑 Road Captain (Theo) - km 48.2 (104 km/h)</span>
                  </div>
                  <div class="rider-marker" style="top:45%; left:48%;">
                    <div class="marker-dot" style="background:#10b981; color:#10b981;"></div>
                    <span class="marker-label" style="color:#10b981;">🏍️ Mid-Pack (8 bikes) - km 47.7</span>
                  </div>
                  <div class="rider-marker" style="top:75%; left:22%;">
                    <div class="marker-dot" style="background:#ef4444; color:#ef4444;"></div>
                    <span class="marker-label" style="color:#ef4444;">🛡️ Sweeper (George) - km 47.1 (Gap: 1.1 km - OK)</span>
                  </div>
                </div>
                <div style="display:flex; justify-content:space-between; font-size:0.75rem; color:var(--text-dim); border-top:1px solid rgba(255,255,255,0.08); padding-top:8px;">
                  <span>Pack Speed: 98 km/h</span>
                  <span>Formation Spread: 1.1 km</span>
                  <span style="color:#10b981; font-weight:700;">● SWEEPER GUARD IN SYNC</span>
                </div>
              </div>

              <div style="background:#0e131d; border:1px solid rgba(245,158,11,0.25); border-radius:8px; padding:8px 12px; display:flex; align-items:center; gap:10px; font-size:0.8rem;">
                <span>📢</span>
                <div style="color:var(--text-muted); flex:1;">
                  <strong>Road Captain Voice Memo:</strong> "Debris on right apex at km 52, shift formation to staggered left."
                </div>
                <span style="color:var(--text-dim); font-size:0.7rem; font-family:monospace;">12s ago</span>
              </div>
            </div>
          </div>
        </div>
        <div class="feature-content-box">
          <span class="section-tag">Safety &amp; Formation</span>
          <h3>Live Convoy Radar &amp; Sweeper Telemetry</h3>
          <p>
            During group rides, losing a rider in heavy traffic or mountain hairpin switchbacks can break formation or endanger lives. EasyRide gives Road Captains and Sweepers real-time situational awareness.
          </p>
          <ul class="showcase-bullets">
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Sweeper Distance Guard:</strong> Automated alarm if the rear guard falls beyond safe pack distance.</span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Live Operations Dashboard:</strong> Real-time command center displaying every rider's location, speed, and formation status.</span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Voice Memos &amp; Road Alerts:</strong> Fast broadcast channel for road hazards, gravel alerts, and fuel halts.</span>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </section>

  <!-- Feature 4: Road Partners & Emergency Rescue -->
  <section class="feature-deep-dive" id="partners">
    <div class="container">
      <div class="feature-row reverse">
        <div class="feature-media-box" style="padding:0; background:transparent;">
          <!-- Authentic App Screen: Road Partners Directory -->
          <div class="app-screen-container">
            <div class="app-screen-topbar">
              <div style="display:flex; align-items:center; gap:8px;">
                <strong style="color:var(--accent-orange); font-size:0.8rem;">🛠️ ROAD PARTNERS DIRECTORY</strong>
                <span style="color:var(--text-dim);">•</span>
                <span style="font-size:0.75rem; color:var(--text-muted);">Delphi Route Sector</span>
              </div>
              <span style="color:#10b981; font-weight:700; font-size:0.75rem;">● 14 PARTNERS READY</span>
            </div>
            <div class="app-screen-body">
              <div class="partner-filter-pills">
                <span class="partner-pill active">All (14)</span>
                <span class="partner-pill">🛠️ Garages (6)</span>
                <span class="partner-pill">🛞 Tires (4)</span>
                <span class="partner-pill">🚚 24/7 Towing (4)</span>
              </div>

              <div class="partner-card-item">
                <div>
                  <div style="font-weight:700; font-size:0.88rem; color:var(--text-main);">
                    MotoTech Garage &amp; Tire Express
                    <span style="color:var(--accent-amber); font-size:0.75rem; margin-left:6px;">⭐ 4.9 (84)</span>
                  </div>
                  <div style="font-size:0.72rem; color:var(--text-muted); margin-top:2px;">
                    📍 Delphi Highway km 42 • Stock: 120/70-17, 180/55-17, 90/90-21
                  </div>
                </div>
                <button type="button" style="background:rgba(16,185,129,0.15); border:1px solid #10b981; color:#34d399; padding:5px 8px; border-radius:6px; font-weight:700; font-size:0.72rem; cursor:pointer;">
                  📞 Call Shop
                </button>
              </div>

              <div class="partner-card-item" style="border-color:rgba(239,68,68,0.25);">
                <div>
                  <div style="font-weight:700; font-size:0.88rem; color:var(--text-main);">
                    Hellas Moto Rescue 24/7 Flatbed Towing
                    <span style="background:rgba(239,68,68,0.15); color:#f87171; padding:2px 6px; border-radius:4px; font-size:0.68rem; margin-left:6px;">EMERGENCY</span>
                  </div>
                  <div style="font-size:0.72rem; color:var(--text-muted); margin-top:2px;">
                    📍 Hydraulic crane for heavy adventure/cruiser bikes • ~15m response
                  </div>
                </div>
                <button type="button" style="background:#ef4444; border:none; color:#fff; padding:5px 8px; border-radius:6px; font-weight:700; font-size:0.72rem; cursor:pointer;">
                  🚨 1-Tap SOS
                </button>
              </div>

              <div class="partner-card-item">
                <div>
                  <div style="font-weight:700; font-size:0.88rem; color:var(--text-main);">
                    Alpine High-Octane Shell &amp; Pack Lounge
                  </div>
                  <div style="font-size:0.72rem; color:var(--text-muted); margin-top:2px;">
                    📍 100 RON fuel, tire pressure station, pack parking for 45 bikes
                  </div>
                </div>
                <span style="color:#10b981; font-weight:700; font-size:0.72rem;">OPEN NOW</span>
              </div>
            </div>
          </div>
        </div>
        <div class="feature-content-box">
          <span class="section-tag">Emergency &amp; Rescue</span>
          <h3>Club Road Partners &amp; SOS Breakdown Assistance</h3>
          <p>
            When a motorcycle breaks down on a remote mountain pass, every second counts. EasyRide connects your club with vetted road partners.
          </p>
          <ul class="showcase-bullets">
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Nearby Assistance Points:</strong> Vetted garages, tire shops, and recovery trailers appear directly on riders' maps in Ride Mode.</span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>1-Tap SOS Incident Broadcast:</strong> Instantly alerts Road Captains and Sweepers with exact GPS coordinates and breakdown description.</span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Tire Stock Intelligence:</strong> Road Captains can verify in advance which shop has adventure or sport-touring tires in stock along the route.</span>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </section>

  <!-- Feature 5: Member Garage, Hierarchy & Emergency ICE -->
  <section class="feature-deep-dive" id="roster">
    <div class="container">
      <div class="feature-row">
        <div class="feature-media-box" style="padding:0; background:transparent;">
          <!-- Authentic App Screen: Brotherhood Pass & Garage -->
          <div class="app-screen-container">
            <div class="app-screen-topbar">
              <div style="display:flex; align-items:center; gap:8px;">
                <strong style="color:var(--text-main); font-size:0.8rem;">🆔 DIGITAL BROTHERHOOD PASS</strong>
                <span style="color:var(--text-dim);">•</span>
                <span style="font-size:0.75rem; color:#10b981; font-weight:700;">🟢 VERIFIED MEMBER</span>
              </div>
              <span style="font-family:monospace; font-size:0.75rem; color:var(--accent-amber);">CARD #001-2026</span>
            </div>
            <div class="app-screen-body">
              <div class="brotherhood-card">
                <div class="brotherhood-header">
                  <div>
                    <div style="font-family:'Outfit',sans-serif; font-size:1.15rem; font-weight:800; color:var(--text-main);">
                      OLYMPIA MOUNTAIN RIDERS MC
                    </div>
                    <div style="font-size:0.75rem; color:var(--accent-amber); text-transform:uppercase; font-weight:700; letter-spacing:0.5px;">
                      Central Greece Chapter • Est. 2018
                    </div>
                  </div>
                  <div style="font-size:1.8rem;">⚡</div>
                </div>

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-bottom:14px;">
                  <div>
                    <div style="font-size:0.7rem; color:var(--text-dim); text-transform:uppercase;">Member / Road Name</div>
                    <div style="font-weight:700; font-size:0.92rem; color:#fff;">Theo Sfakianakis</div>
                    <div style="font-size:0.75rem; color:var(--accent-orange); font-weight:600;">👑 Road Captain #001</div>
                  </div>
                  <div>
                    <div style="font-size:0.7rem; color:var(--text-dim); text-transform:uppercase;">Registered Motorcycle</div>
                    <div style="font-weight:700; font-size:0.92rem; color:#fff;">BMW R 1250 GS Adv</div>
                    <div style="font-size:0.75rem; color:var(--text-muted);">Plate: IEK-4921 (2023)</div>
                  </div>
                </div>

                <div style="background:#090c12; border:1px solid rgba(255,255,255,0.08); border-radius:8px; padding:10px 14px; display:flex; justify-content:space-between; align-items:center;">
                  <div>
                    <div style="font-size:0.7rem; color:var(--text-dim); text-transform:uppercase;">Emergency Medical / ICE</div>
                    <div style="font-size:0.82rem; font-weight:700; color:#fff;">
                      Blood: <span style="color:#ef4444;">O+ Positive</span> • ICE: Maria S. (+30 697...)
                    </div>
                  </div>
                  <div style="background:#fff; color:#000; padding:6px 10px; border-radius:4px; font-weight:900; font-size:0.7rem; text-align:center;">
                    [ QR PASS ]
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
        <div class="feature-content-box">
          <span class="section-tag">Roster &amp; Garage</span>
          <h3>Member Profiles, Garage &amp; Emergency ICE</h3>
          <p>
            Maintain complete visibility over active riders, prospects, road captains, and their registered motorcycles.
          </p>
          <ul class="showcase-bullets">
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Medical &amp; Emergency ICE:</strong> Instant access to blood types and emergency contacts in case of accident.</span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Motorcycle Specs &amp; Expiries:</strong> Keep track of vehicle models, VIN, inspection dates, and insurance policies.</span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Officer Hierarchy &amp; QR Cards:</strong> President, Vice President, Road Captain, Treasurer, and digital member ID cards.</span>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </section>

  <!-- Feature 6: Treasury & Automated Dues -->
  <section class="feature-deep-dive" id="treasury">
    <div class="container">
      <div class="feature-row reverse">
        <div class="feature-media-box" style="padding:0; background:transparent;">
          <!-- Authentic App Screen: Automated Dues & Receipts -->
          <div class="app-screen-container">
            <div class="app-screen-topbar">
              <div style="display:flex; align-items:center; gap:8px;">
                <strong style="color:var(--accent-amber); font-size:0.8rem;">💳 CLUB TREASURY LEDGER</strong>
                <span style="color:var(--text-dim);">•</span>
                <span style="font-size:0.75rem; color:var(--text-muted);">Monthly Dues</span>
              </div>
              <span style="color:#10b981; font-weight:700; font-size:0.75rem;">VAULT: €4,850.00</span>
            </div>
            <div class="app-screen-body">
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:12px;">
                <div style="background:#0d121c; border:1px solid rgba(255,255,255,0.08); border-radius:10px; padding:12px; text-align:center;">
                  <div style="font-size:0.75rem; color:var(--text-dim); text-transform:uppercase; font-weight:700;">💳 SEPA / Instant Bank</div>
                  <div style="background:#fff; color:#0b0d10; border-radius:8px; padding:8px; margin:8px auto; width:88px; height:88px; display:flex; flex-direction:column; align-items:center; justify-content:center; font-family:monospace; font-size:0.6rem; font-weight:800; border:2px dashed #000;">
                    [ SEPA QR ]
                    <span style="font-size:0.5rem; margin-top:2px;">SCAN TO PAY</span>
                  </div>
                  <div style="font-size:0.85rem; font-weight:700; color:var(--text-main);">Amount: €39.00</div>
                  <div style="font-size:0.68rem; color:var(--text-dim);">Ref: RF88 9200 OLYMPIA-001</div>
                </div>

                <div style="background:#0d121c; border:1px solid rgba(255,255,255,0.08); border-radius:10px; padding:12px; display:flex; flex-direction:column; justify-content:space-between;">
                  <div>
                    <div style="font-size:0.75rem; color:var(--text-dim); text-transform:uppercase; font-weight:700;">Digital Receipt #INV-089</div>
                    <div style="font-size:0.85rem; color:#fff; font-weight:700; margin-top:4px;">Cruiser Pack Monthly Dues</div>
                    <div style="font-size:0.72rem; color:#10b981; font-weight:700; margin-top:2px;">● PAID IN FULL (BANK / CARD)</div>
                  </div>
                  <div style="border-top:1px solid rgba(255,255,255,0.05); padding-top:8px; font-size:0.75rem; color:var(--text-muted);">
                    <div>Member: <strong>Theo Sfakianakis</strong></div>
                    <div>Date: <strong>Oct 2, 2026</strong></div>
                  </div>
                  <button type="button" class="btn btn-outline" style="width:100%; padding:5px 8px; font-size:0.72rem; margin-top:6px;">
                    🖨️ PDF Receipt
                  </button>
                </div>
              </div>

              <div style="background:#090c12; border-radius:8px; padding:10px 14px; display:flex; justify-content:space-between; font-size:0.8rem;">
                <span>Dues Collection: <strong>47 / 50 Members Paid (94%)</strong></span>
                <span style="color:#10b981; font-weight:700;">Ledger Balanced</span>
              </div>
            </div>
          </div>
        </div>
        <div class="feature-content-box">
          <span class="section-tag">Finance &amp; Treasury</span>
          <h3>Automated Dues Collection &amp; Instant Receipts</h3>
          <p>
            Chasing club members for monthly dues or tour rally tickets is frustrating. EasyRide automates the entire payment lifecycle.
          </p>
          <ul class="showcase-bullets">
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Instant SEPA &amp; Bank Transfers:</strong> Direct bank-to-bank mobile payments with automated member ledger matching.</span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Stripe Recurring Subscriptions:</strong> Automated monthly renewals with automatic digital PDF tax receipts.</span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Auditable Treasury Ledger:</strong> Complete balance tracking for club expenses, rally gear, and fuel pool.</span>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </section>

  <!-- Feature 7: After-Ride Reports & Replay Sharing -->
  <section class="feature-deep-dive" id="reports">
    <div class="container">
      <div class="feature-row">
        <div class="feature-media-box" style="padding:0; background:transparent;">
          <!-- Authentic App Screen: Ride Debrief & Replay -->
          <div class="app-screen-container">
            <div class="app-screen-topbar">
              <div style="display:flex; align-items:center; gap:8px;">
                <strong style="color:var(--text-main); font-size:0.8rem;">🏁 AFTER-RIDE DEBRIEF REPORT</strong>
                <span style="color:var(--text-dim);">•</span>
                <span style="color:#10b981; font-size:0.75rem; font-weight:700;">STATUS: COMPLETED</span>
              </div>
              <span style="font-family:monospace; font-size:0.75rem; color:var(--accent-amber);">MISSION #133</span>
            </div>
            <div class="app-screen-body">
              <div style="background:#0d121c; border-radius:10px; padding:16px; margin-bottom:12px; border:1px solid rgba(255,255,255,0.06);">
                <div style="font-family:'Outfit',sans-serif; font-size:1.1rem; font-weight:800; color:#fff; margin-bottom:6px;">
                  Διαδρομή: Ηράκλειο &rarr; Άγιος Νικόλαος (Κρήτη)
                </div>
                <div style="font-size:0.75rem; color:var(--text-dim); margin-bottom:12px;">
                  Road Captain: Theo Sfakianakis • Sweeper: George K. • Convoys: 18 Motorcycles
                </div>

                <div style="display:grid; grid-template-columns:repeat(4, 1fr); gap:8px; text-align:center;">
                  <div style="background:#131926; padding:8px 4px; border-radius:6px;">
                    <div style="font-family:'Outfit',sans-serif; font-size:1.1rem; font-weight:800; color:var(--accent-amber);">67.9 km</div>
                    <div style="font-size:0.65rem; color:var(--text-dim); text-transform:uppercase;">Distance</div>
                  </div>
                  <div style="background:#131926; padding:8px 4px; border-radius:6px;">
                    <div style="font-family:'Outfit',sans-serif; font-size:1.1rem; font-weight:800; color:#fff;">1h 14m</div>
                    <div style="font-size:0.65rem; color:var(--text-dim); text-transform:uppercase;">Moving Time</div>
                  </div>
                  <div style="background:#131926; padding:8px 4px; border-radius:6px;">
                    <div style="font-family:'Outfit',sans-serif; font-size:1.1rem; font-weight:800; color:#34d399;">55 km/h</div>
                    <div style="font-size:0.65rem; color:var(--text-dim); text-transform:uppercase;">Avg Speed</div>
                  </div>
                  <div style="background:#131926; padding:8px 4px; border-radius:6px;">
                    <div style="font-family:'Outfit',sans-serif; font-size:1.1rem; font-weight:800; color:#60a5fa;">0 Incidents</div>
                    <div style="font-size:0.65rem; color:var(--text-dim); text-transform:uppercase;">Safety</div>
                  </div>
                </div>
              </div>

              <div style="background:#090c12; border:1px solid rgba(255,255,255,0.06); border-radius:8px; padding:10px 14px; display:flex; justify-content:space-between; align-items:center;">
                <div style="font-size:0.78rem;">
                  <strong>Public Replay Token:</strong> <code>REPLAY-HERAKLION-133</code>
                </div>
                <button type="button" class="btn btn-outline" style="padding:4px 10px; font-size:0.72rem;">
                  🔗 Copy Share Link
                </button>
              </div>
            </div>
          </div>
        </div>
        <div class="feature-content-box">
          <span class="section-tag">Debriefs &amp; Media</span>
          <h3>After-Ride Reports &amp; Replay Sharing</h3>
          <p>
            When the ride ends, the story doesn't. EasyRide automatically generates a comprehensive ride debrief with telemetry analytics.
          </p>
          <ul class="showcase-bullets">
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Automated Debrief Summaries:</strong> Total kilometers covered, average formation speeds, and checklist completion notes.</span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Public Replay Share Links:</strong> Generate web links allowing riders to replay the route, elevation profile, and photo stops.</span>
            </li>
            <li>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
              <span><strong>Digital Tour Certificates:</strong> Automatically issue official club ride certificates to participating members.</span>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </section>

  <!-- CTA Box -->
  <section class="section" style="padding:40px 0 80px;">
    <div class="container" style="text-align:center;">
      <h2 style="font-family:'Outfit',sans-serif; font-size:2.2rem; margin-bottom:12px;">Experience EasyRide with Your Club</h2>
      <p style="color:var(--text-muted); margin-bottom:28px;">Start on the free Solo tier or configure your custom club stack today.</p>
      <div style="display:flex; justify-content:center; gap:16px;">
        <button class="btn btn-primary btn-lg open-checkout-btn" data-plan="cruiser">Launch Your Club</button>
        <a href="pricing.php" class="btn btn-secondary btn-lg">View All Pricing Plans</a>
      </div>
    </div>
  </section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
