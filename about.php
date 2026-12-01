<?php
/**
 * EasyRide Clubs — Our Story & Brotherhood
 */

$pageTitle = 'Our Story & Brotherhood — EasyRide Clubs';
$pageDesc  = 'The story behind EasyRide Clubs. Built by motorcycle riders to solve convoy communication, sweeper safety, and club administration across Europe.';
$activeNav  = 'about';

require_once __DIR__ . '/includes/header.php';
?>

  <!-- Subpage Hero Banner -->
  <section class="page-hero">
    <div class="container">
      <div class="page-breadcrumb">
        <a href="index.php">Home</a> &bull; <span>About Us</span>
      </div>
      <h1 class="page-hero-title">
        Born on Mountain Passes, <br>
        <span class="text-gradient">Forged for Brotherhood</span>
      </h1>
      <p class="page-hero-subtitle">
        We didn't build EasyRide in a generic software incubator. It was born during 500-kilometer alpine rallies, through rainstorms, broken throttles, and missed turns in deep mountain valleys.
      </p>
    </div>
  </section>

  <!-- Story Showcase with Photo -->
  <section class="section" style="padding-top:50px;">
    <div class="container">
      
      <div class="feature-row" style="margin-bottom:70px;">
        <div class="feature-media-box">
          <img src="assets/images/riders-brotherhood-summit.jpg" alt="Motorcycle Club Riders Gathered at Mountain Overlook Planning Route" class="feature-media-img" style="height:440px;">
        </div>
        <div class="feature-content-box">
          <span class="section-tag">Our Origin</span>
          <h3>Why We Built EasyRide</h3>
          <p>
            Every Road Captain knows the anxiety: You're leading 25 motorcycles through a winding mountain pass. A traffic light turns red, a truck cuts into the pack, or a rear tire punctures. By the time the message filters through radio static or phone chats, the rear guard is 5 kilometers behind.
          </p>
          <p>
            We realized that consumer mapping apps like Google Maps or Waze are designed for solo cars commuting to work, not motorcycle packs riding in staggered formation.
          </p>
          <p>
            EasyRide was created to bridge this gap: providing real-time formation radar, sweeper guard telemetry, multi-day tour stage dispatch, emergency road partner assistance, and automated dues collection—all under each club's private identity.
          </p>
        </div>
      </div>

      <!-- Core Values Grid -->
      <div class="section-header">
        <span class="section-tag">Guiding Principles</span>
        <h2 class="section-title">The EasyRide Code</h2>
      </div>

      <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(300px, 1fr)); gap:28px;">
        
        <div class="step-card">
          <div style="font-size:2rem; margin-bottom:12px;">🛡️</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.3rem; margin-bottom:10px;">Brotherhood &amp; Safety First</h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            Technology must protect the pack. Real-time sweeper tracking, emergency hazard alerts, 24/7 towing partner integration, and instant blood type/ICE access ensure every rider returns home safely.
          </p>
        </div>

        <div class="step-card">
          <div style="font-size:2rem; margin-bottom:12px;">🔒</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.3rem; margin-bottom:10px;">Absolute Privacy &amp; Data Sovereignty</h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            Motorcycle clubs value independence. That's why every club gets a private, encrypted vault completely isolated from other clubs. We never sell riding telemetry, member records, or location logs.
          </p>
        </div>

        <div class="step-card">
          <div style="font-size:2rem; margin-bottom:12px;">⚡</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.3rem; margin-bottom:10px;">Engineered for the Open Road</h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            Built to perform reliably on cell edges and mountain passes. Handlebar screen wake-lock, high-contrast outdoor readability, 1-tap status buttons, and low battery consumption keep your eyes on the road.
          </p>
        </div>

      </div>

    </div>
  </section>

  <!-- Community Endorsement Banner -->
  <section class="section" style="background:#090b0e; border-top:1px solid rgba(255,255,255,0.06); padding:60px 0 80px;">
    <div class="container" style="text-align:center;">
      <h2 style="font-family:'Outfit',sans-serif; font-size:2rem; margin-bottom:16px;">Trusted by Riding Clubs Across Europe</h2>
      <p style="color:var(--text-muted); max-width:640px; margin:0 auto 32px;">
        From the Pindus mountain twisties of Greece to the Swiss Alps and Spanish coastal highways, EasyRide powers brotherhood journeys.
      </p>
      <button class="btn btn-primary btn-lg open-checkout-btn" data-plan="cruiser">Start Your Club's Journey</button>
    </div>
  </section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
