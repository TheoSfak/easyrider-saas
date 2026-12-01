<?php
/**
 * EasyRide Clubs — How It Works
 */

$pageTitle = 'How It Works — EasyRide Clubs';
$pageDesc  = 'See how EasyRide powers your motorcycle club from setup to live road convoy. Mobile Ride Mode, multi-day tours, member garage, and automated dues in 5 simple steps.';
$activeNav  = 'how-it-works';

require_once __DIR__ . '/includes/header.php';
?>

  <!-- Subpage Hero Banner -->
  <section class="page-hero">
    <div class="container">
      <div class="page-breadcrumb">
        <a href="index.php">Home</a> &bull; <span>How It Works</span>
      </div>
      <h1 class="page-hero-title">
        From Setup to Road Convoy <br>
        <span class="text-gradient">In 5 Simple Steps</span>
      </h1>
      <p class="page-hero-subtitle">
        See how EasyRide simplifies member onboarding, multi-day tour planning, mobile Ride Mode with handlebar wake-lock, and automated dues collection for your club.
      </p>
    </div>
  </section>

  <!-- Step-by-Step Provisioning Journey -->
  <section class="section" style="padding-top:40px;">
    <div class="container">
      <div class="section-header">
        <span class="section-tag">Step-by-Step Onboarding</span>
        <h2 class="section-title">How Your Club Gets Rolling</h2>
        <p class="section-desc">Automated, effortless, and fully operational without technical complexity.</p>
      </div>

      <div class="timeline-grid">
        
        <!-- Step 1 -->
        <div class="step-card">
          <div class="step-num-badge">01</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.35rem; margin-bottom:10px;">Claim Your Club Address</h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            Enter your official club name and choose a unique address (e.g. <code><?= htmlspecialchars(defined('SAAS_ROOT_DOMAIN') ? SAAS_ROOT_DOMAIN : 'easyrider.club') ?>/ironriders</code>). You can also link your custom domain (e.g. <code>riders.yourclub.gr</code>) at any time.
          </p>
        </div>

        <!-- Step 2 -->
        <div class="step-card">
          <div class="step-num-badge">02</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.35rem; margin-bottom:10px;">Instant Space Activation</h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            Your dedicated private club portal is launched in seconds with its own encrypted data vault. The Road Captain administrator account is instantly ready for dispatch.
          </p>
        </div>

        <!-- Step 3 -->
        <div class="step-card">
          <div class="step-num-badge">03</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.35rem; margin-bottom:10px;">Onboard Members &amp; Garage</h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            Share an invite link with your members. Riders register their motorcycles, plate numbers, medical emergency contacts (ICE), blood types, and receive their digital membership card.
          </p>
        </div>

        <!-- Step 4 -->
        <div class="step-card">
          <div class="step-num-badge">04</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.35rem; margin-bottom:10px;">Plan Multi-Day Tours &amp; Stages</h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            Design single-day sprints or multi-day rallies. Organize daily stages (Day 1, Day 2 tabs), hotel and muster stops, fuel checkpoints, and connect nearby road partner garages.
          </p>
        </div>

        <!-- Step 5 -->
        <div class="step-card">
          <div class="step-num-badge">05</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.35rem; margin-bottom:10px;">Roll Out with Ride Mode</h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            Mount your smartphone on the handlebars. Enjoy hardware screen wake-lock, live convoy radar, 1-tap status buttons (OK, Breakdown, Regroup), and automated member dues.
          </p>
        </div>

      </div>
    </div>
  </section>

  <!-- Reliability & Privacy Architecture -->
  <section class="section" style="background:#090b0e; border-top:1px solid rgba(255,255,255,0.06);">
    <div class="container">
      <div class="section-header">
        <span class="section-tag">Privacy &amp; Reliability</span>
        <h2 class="section-title">Built for Brotherhood on the Open Road</h2>
        <p class="section-desc">Designed to protect your club's privacy and keep the pack connected anywhere.</p>
      </div>

      <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(300px, 1fr)); gap:32px;">
        
        <div style="background:#131720; border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:28px;">
          <div style="font-size:2rem; margin-bottom:12px;">🛡️</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.25rem; color:var(--text-main); margin-bottom:10px;">Private Encrypted Club Vault</h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            Your member roster, emergency medical contacts, vehicle VINs, and treasury ledger belong 100% to your club. Zero data sharing, zero tracking for third parties, and complete data sovereignty.
          </p>
        </div>

        <div style="background:#131720; border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:28px;">
          <div style="font-size:2rem; margin-bottom:12px;">⚡</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.25rem; color:var(--text-main); margin-bottom:10px;">Real-Time GPS &amp; Mountain Caching</h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            Blazing fast telemetry updates keep the Road Captain and Sweeper synchronized. When cell signals fade in deep valleys, offline trail breadcrumbs preserve the route until signal returns.
          </p>
        </div>

        <div style="background:#131720; border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:28px;">
          <div style="font-size:2rem; margin-bottom:12px;">⏱️</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.25rem; color:var(--text-main); margin-bottom:10px;">Grace Period &amp; Rally Protection</h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            Failed payment renewals never cause sudden lockout. A 14-day automatic grace window ensures that weekend club runs, multi-day rallies, and road trips are never abruptly interrupted.
          </p>
        </div>

      </div>

      <div style="text-align:center; margin-top:50px;">
        <button class="btn btn-primary btn-lg open-checkout-btn" data-plan="cruiser">Launch Your Club Now</button>
      </div>

    </div>
  </section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

