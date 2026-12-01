<?php
/**
 * EasyRide Clubs — Contact & Federation Requests
 */

$pageTitle = 'Contact & Federation Requests — EasyRide Clubs';
$pageDesc  = 'Contact the EasyRide team. Inquire about national motorcycle federation onboarding, custom club domain setup, or enterprise pack clusters.';
$activeNav  = 'contact';

$feedbackSuccess = false;
$feedbackError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $contactName = trim($_POST['contact_name'] ?? '');
    $clubName    = trim($_POST['club_name'] ?? '');
    $email       = trim($_POST['email'] ?? '');
    $riderCount  = trim($_POST['rider_count'] ?? '25-50');
    $message     = trim($_POST['message'] ?? '');

    if (empty($contactName) || empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $feedbackError = 'Please provide a valid name and email address.';
    } else {
        $feedbackSuccess = true;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

  <!-- Subpage Hero Banner -->
  <section class="page-hero">
    <div class="container">
      <div class="page-breadcrumb">
        <a href="index.php">Home</a> &bull; <span>Contact Us</span>
      </div>
      <h1 class="page-hero-title">
        Connect With Our <br>
        <span class="text-gradient">Road Captain Tech Team</span>
      </h1>
      <p class="page-hero-subtitle">
        Whether you need a custom onboarding session for a 200-rider national federation, private cloud deployment assistance, or have technical questions, we are ready to assist.
      </p>
    </div>
  </section>

  <!-- Contact Form & Info Grid -->
  <section class="section" style="padding-top:50px;">
    <div class="container">

      <?php if ($feedbackSuccess): ?>
        <div style="background:rgba(16, 185, 129, 0.15); border:1px solid rgba(16, 185, 129, 0.35); color:#34d399; padding:20px; border-radius:12px; margin-bottom:30px; text-align:center;">
          <div style="font-size:1.3rem; font-weight:800; margin-bottom:6px;">🎉 Message Received!</div>
          <p style="margin:0; font-size:0.95rem;">
            Thank you, <strong><?= htmlspecialchars($contactName) ?></strong>. A senior EasyRide technical specialist will review your club's request and respond to <strong><?= htmlspecialchars($email) ?></strong> within 24 hours.
          </p>
        </div>
      <?php elseif ($feedbackError): ?>
        <div style="background:rgba(239, 68, 68, 0.15); border:1px solid rgba(239, 68, 68, 0.35); color:#f87171; padding:16px; border-radius:12px; margin-bottom:30px; text-align:center;">
          <?= htmlspecialchars($feedbackError) ?>
        </div>
      <?php endif; ?>

      <div class="contact-grid">
        
        <!-- Contact Form Card -->
        <div class="contact-card">
          <h2 style="font-family:'Outfit',sans-serif; font-size:1.6rem; margin-bottom:8px;">Send Us an Inquiry</h2>
          <p style="color:var(--text-muted); font-size:0.9rem; margin-bottom:24px;">
            Fill out the details below and we will get back to you promptly.
          </p>

          <form method="POST" action="contact.php">
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:16px;">
              <div>
                <label class="form-label" for="contact_name">Your Name / Riding Rank</label>
                <input type="text" id="contact_name" name="contact_name" class="form-input" placeholder="e.g. Theo S. (Road Captain)" required>
              </div>
              <div>
                <label class="form-label" for="club_name">Official Club Name</label>
                <input type="text" id="club_name" name="club_name" class="form-input" placeholder="e.g. Iron Riders MC" required>
              </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:16px;">
              <div>
                <label class="form-label" for="email">Email Address</label>
                <input type="email" id="email" name="email" class="form-input" placeholder="president@yourclub.com" required>
              </div>
              <div>
                <label class="form-label" for="rider_count">Estimated Pack Size</label>
                <select id="rider_count" name="rider_count" class="form-input" style="background:#090b0e;">
                  <option value="1-25">Small Crew (1 - 25 Riders)</option>
                  <option value="25-50" selected>Mid-Size Club (25 - 50 Riders)</option>
                  <option value="50-100">Large Chapter (50 - 100 Riders)</option>
                  <option value="100-250">National Federation (100 - 250 Riders)</option>
                  <option value="250+">International Federation (250+ Riders)</option>
                </select>
              </div>
            </div>

            <div class="form-group">
              <label class="form-label" for="message">How can we help your club?</label>
              <textarea id="message" name="message" class="form-input" rows="5" placeholder="Tell us about your chapter, touring routes, or specific features you'd like to explore..." required></textarea>
            </div>

            <button type="submit" class="btn btn-primary btn-lg" style="width:100%; margin-top:10px;">
              Submit Inquiry &rarr;
            </button>
          </form>
        </div>

        <!-- Info & Live Support Card -->
        <div>
          <div class="contact-card" style="margin-bottom:24px;">
            <h3 style="font-family:'Outfit',sans-serif; font-size:1.3rem; margin-bottom:16px; color:var(--text-main);">
              Direct Technical Contact
            </h3>
            
            <div style="display:flex; align-items:flex-start; gap:12px; margin-bottom:16px;">
              <span style="font-size:1.4rem;">📧</span>
              <div>
                <div style="font-size:0.8rem; color:var(--text-dim); text-transform:uppercase; font-weight:700;">Club Support Desk</div>
                <div style="font-weight:600; color:var(--accent-amber);">support@easyrider.club</div>
              </div>
            </div>

            <div style="display:flex; align-items:flex-start; gap:12px; margin-bottom:16px;">
              <span style="font-size:1.4rem;">🏛️</span>
              <div>
                <div style="font-size:0.8rem; color:var(--text-dim); text-transform:uppercase; font-weight:700;">Federation Consultation</div>
                <div style="font-weight:600; color:var(--text-main);">federation@easyrider.club</div>
              </div>
            </div>

            <div style="display:flex; align-items:flex-start; gap:12px;">
              <span style="font-size:1.4rem;">⚡</span>
              <div>
                <div style="font-size:0.8rem; color:var(--text-dim); text-transform:uppercase; font-weight:700;">Network &amp; Dispatch Status</div>
                <div style="font-size:0.88rem; color:#10b981; font-weight:600;">● 100% Operational • High-Availability Cluster</div>
              </div>
            </div>
          </div>

          <div class="contact-card" style="background:#11151e; border-color:rgba(232, 121, 44, 0.2);">
            <div style="font-size:1.6rem; margin-bottom:10px;">⚡</div>
            <h4 style="font-family:'Outfit',sans-serif; font-size:1.15rem; margin-bottom:8px; color:var(--accent-amber);">Instant Launch Available</h4>
            <p style="font-size:0.88rem; color:var(--text-muted); line-height:1.6; margin-bottom:16px;">
              Don't want to wait for an email response? You can launch a free instant instance or provision a paid package immediately online.
            </p>
            <button class="btn btn-primary open-checkout-btn" data-plan="cruiser" style="width:100%;">
              Launch Club in 30 Seconds
            </button>
          </div>
        </div>

      </div>

    </div>
  </section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
