<?php
/**
 * EasyRide Clubs — Contact & Federation Requests (Bilingual EN/EL)
 */

require_once __DIR__ . '/includes/i18n.php';
require_once __DIR__ . '/saas/config.php';
require_once __DIR__ . '/saas/mailer.php';
$isEl = (site_lang() === 'el');

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    @session_start();
}
if (empty($_SESSION['contact_csrf'])) {
    $_SESSION['contact_csrf'] = bin2hex(random_bytes(32));
}
$contactCsrf = (string)$_SESSION['contact_csrf'];

$pageTitle = $isEl
    ? 'Επικοινωνία & Ομοσπονδίες — EasyRide Clubs'
    : 'Contact & Federation Requests — EasyRide Clubs';
$pageDesc  = $isEl
    ? 'Επικοινωνήστε με την ομάδα του EasyRide για onboarding ομοσπονδιών, ειδικά πακέτα μελών ή τεχνική υποστήριξη.'
    : 'Contact the EasyRide team for national motorcycle federation onboarding, custom domain setup, or enterprise pack clusters.';
$activeNav  = 'contact';

$feedbackSuccess = false;
$feedbackError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf  = (string)($_POST['_csrf'] ?? '');
    $contactName = trim($_POST['contact_name'] ?? '');
    $clubName    = trim($_POST['club_name'] ?? '');
    $email       = trim($_POST['email'] ?? '');
    $riderCount  = trim($_POST['rider_count'] ?? '25-50');
    $message     = trim($_POST['message'] ?? '');

    if (!hash_equals($contactCsrf, $postedCsrf)) {
        $feedbackError = $isEl
            ? 'Μη έγκυρο token ασφαλείας. Ανανεώστε τη σελίδα και δοκιμάστε ξανά.'
            : 'Invalid security token. Please refresh the page and try again.';
    } elseif (empty($contactName) || empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $feedbackError = $isEl
            ? 'Παρακαλούμε συμπληρώστε έγκυρο ονοματεπώνυμο και email.'
            : 'Please provide a valid name and email address.';
    } elseif (empty($message)) {
        $feedbackError = $isEl
            ? 'Παρακαλούμε γράψτε το μήνυμά σας.'
            : 'Please enter your message.';
    } else {
        try {
            $db = get_saas_master_db();
            $db->exec("
                CREATE TABLE IF NOT EXISTS `saas_contact_inquiries` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `contact_name` VARCHAR(160) NOT NULL,
                    `club_name` VARCHAR(160) NOT NULL DEFAULT '',
                    `email` VARCHAR(160) NOT NULL,
                    `rider_count` VARCHAR(40) NOT NULL DEFAULT '',
                    `message` TEXT NOT NULL,
                    `lang` VARCHAR(8) NOT NULL DEFAULT 'en',
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $db->prepare("
                INSERT INTO `saas_contact_inquiries` (`contact_name`, `club_name`, `email`, `rider_count`, `message`, `lang`)
                VALUES (?, ?, ?, ?, ?, ?)
            ")->execute([$contactName, $clubName, $email, $riderCount, $message, $isEl ? 'el' : 'en']);

            if (file_exists(__DIR__ . '/saas/marketing.php')) {
                require_once __DIR__ . '/saas/marketing.php';
                try {
                    saas_subscribe_lead($email, $clubName, $isEl ? 'el' : 'en', 'contact_form', $db);
                } catch (Throwable $ignore) {}
            }

            $adminEmail = get_saas_setting('admin_email', 'admin@easyrider.club') ?: 'admin@easyrider.club';
            $safeBody = saas_wrap_email_layout(
                'New Contact Inquiry — ' . $contactName,
                'CONTACT INQUIRY',
                '<p><strong>Name:</strong> ' . htmlspecialchars($contactName) . '</p>'
                . '<p><strong>Club:</strong> ' . htmlspecialchars($clubName) . '</p>'
                . '<p><strong>Email:</strong> ' . htmlspecialchars($email) . '</p>'
                . '<p><strong>Pack Size:</strong> ' . htmlspecialchars($riderCount) . '</p>'
                . '<hr style="border:none;border-top:1px solid rgba(255,255,255,0.1);margin:14px 0;">'
                . '<p>' . nl2br(htmlspecialchars($message)) . '</p>'
            );
            saas_send_email($adminEmail, 'EasyRide Inquiry: ' . ($clubName ?: $contactName), $safeBody, 'contact_inquiry', null);
        } catch (Throwable $e) {
            error_log('[EasyRide Contact] Inquiry persistence error: ' . $e->getMessage());
        }
        $feedbackSuccess = true;
    }
}

require_once __DIR__ . '/includes/header.php';
$rootDomain = defined('SAAS_ROOT_DOMAIN') ? SAAS_ROOT_DOMAIN : 'theeasyride.eu';
?>

  <!-- Subpage Hero Banner -->
  <section class="page-hero">
    <div class="container">
      <div class="page-breadcrumb">
        <a href="index.php"><?= $isEl ? 'Αρχική' : 'Home' ?></a> &bull; <span><?= $isEl ? 'Επικοινωνία' : 'Contact Us' ?></span>
      </div>
      <h1 class="page-hero-title">
        <?= $isEl ? 'Μιλήστε με την' : 'Connect With Our' ?> <br>
        <span class="text-gradient"><?= $isEl ? 'Τεχνική μας Ομάδα' : 'Road Captain Tech Team' ?></span>
      </h1>
      <p class="page-hero-subtitle">
        <?= $isEl
            ? 'Είτε χρειάζεστε καθοδήγηση για ομοσπονδία 200+ αναβατών είτε τεχνικές διευκρινίσεις, είμαστε στη διάθεσή σας.'
            : 'Whether you need custom onboarding for a 200-rider national federation or have technical questions, we are ready to assist.' ?>
      </p>
    </div>
  </section>

  <!-- Contact Form & Info Grid -->
  <section class="section" style="padding-top:50px;">
    <div class="container">

      <?php if ($feedbackSuccess): ?>
        <div style="background:rgba(16, 185, 129, 0.15); border:1px solid rgba(16, 185, 129, 0.35); color:#34d399; padding:20px; border-radius:12px; margin-bottom:30px; text-align:center;">
          <div style="font-size:1.3rem; font-weight:800; margin-bottom:6px;">🎉 <?= $isEl ? 'Το Μήνυμά σας Ελήφθη!' : 'Message Received!' ?></div>
          <p style="margin:0; font-size:0.95rem;">
            <?= $isEl
                ? 'Ευχαριστούμε, <strong>' . htmlspecialchars($contactName) . '</strong>. Η ομάδα μας θα απαντήσει στο <strong>' . htmlspecialchars($email) . '</strong> εντός 24 ωρών.'
                : 'Thank you, <strong>' . htmlspecialchars($contactName) . '</strong>. Our specialist team will reply to <strong>' . htmlspecialchars($email) . '</strong> within 24 hours.' ?>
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
          <h2 style="font-family:'Outfit',sans-serif; font-size:1.6rem; margin-bottom:8px;"><?= $isEl ? 'Αποστολή Αιτήματος' : 'Send Us an Inquiry' ?></h2>
          <p style="color:var(--text-muted); font-size:0.9rem; margin-bottom:24px;">
            <?= $isEl ? 'Συμπληρώστε τα στοιχεία της λέσχης σας και θα επικοινωνήσουμε άμεσα.' : 'Fill out the details below and we will get back to you promptly.' ?>
          </p>

          <form method="POST" action="contact.php">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($contactCsrf) ?>">
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:16px;">
              <div>
                <label class="form-label" for="contact_name"><?= $isEl ? 'Ονοματεπώνυμο / Βαθμός' : 'Your Name / Riding Rank' ?></label>
                <input type="text" id="contact_name" name="contact_name" class="form-input" placeholder="<?= $isEl ? 'π.χ. Θεόδωρος Σ. (Road Captain)' : 'e.g. Theo S. (Road Captain)' ?>" required>
              </div>
              <div>
                <label class="form-label" for="club_name"><?= $isEl ? 'Επίσημο Όνομα Λέσχης' : 'Official Club Name' ?></label>
                <input type="text" id="club_name" name="club_name" class="form-input" placeholder="e.g. Crete Riders MC" required>
              </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:16px;">
              <div>
                <label class="form-label" for="email"><?= $isEl ? 'Διεύθυνση Email' : 'Email Address' ?></label>
                <input type="email" id="email" name="email" class="form-input" placeholder="president@yourclub.com" required>
              </div>
              <div>
                <label class="form-label" for="rider_count"><?= $isEl ? 'Μέγεθος Λέσχης' : 'Estimated Pack Size' ?></label>
                <select id="rider_count" name="rider_count" class="form-input" style="background:#090b0e;">
                  <option value="1-25"><?= $isEl ? 'Μικρή Ομάδα (1 - 25 Αναβάτες)' : 'Small Crew (1 - 25 Riders)' ?></option>
                  <option value="25-50" selected><?= $isEl ? 'Μεσαία Λέσχη (25 - 50 Αναβάτες)' : 'Mid-Size Club (25 - 50 Riders)' ?></option>
                  <option value="50-100"><?= $isEl ? 'Μεγάλη Λέσχη (50 - 100 Αναβάτες)' : 'Large Chapter (50 - 100 Riders)' ?></option>
                  <option value="100-250"><?= $isEl ? 'Εθνική Ομοσπονδία (100 - 250 Αναβάτες)' : 'National Federation (100 - 250 Riders)' ?></option>
                  <option value="250+"><?= $isEl ? 'Πολυεθνικό Δίκτυο (250+ Αναβάτες)' : 'International Federation (250+ Riders)' ?></option>
                </select>
              </div>
            </div>

            <div class="form-group">
              <label class="form-label" for="message"><?= $isEl ? 'Πώς μπορούμε να βοηθήσουμε;' : 'How can we help your club?' ?></label>
              <textarea id="message" name="message" class="form-input" rows="5" placeholder="<?= $isEl ? 'Πείτε μας για τη λέσχη, τα μέλη και τις διαδρομές σας...' : "Tell us about your chapter, touring routes, or specific features you'd like to explore..." ?>" required></textarea>
            </div>

            <button type="submit" class="btn btn-primary btn-lg" style="width:100%; margin-top:10px;">
              <?= $isEl ? 'Αποστολή Αιτήματος' : 'Submit Inquiry' ?> &rarr;
            </button>
          </form>
        </div>

        <!-- Info & Live Support Card -->
        <div>
          <div class="contact-card" style="margin-bottom:24px;">
            <h3 style="font-family:'Outfit',sans-serif; font-size:1.3rem; margin-bottom:16px; color:var(--text-main);">
              <?= $isEl ? 'Άμεση Τεχνική Επικοινωνία' : 'Direct Technical Contact' ?>
            </h3>

            <div style="display:flex; align-items:flex-start; gap:12px; margin-bottom:16px;">
              <span style="font-size:1.4rem;">📧</span>
              <div>
                <div style="font-size:0.8rem; color:var(--text-dim); text-transform:uppercase; font-weight:700;"><?= $isEl ? 'Υποστήριξη Λεσχών' : 'Club Support Desk' ?></div>
                <div style="font-weight:600; color:var(--accent-amber);">support@<?= htmlspecialchars($rootDomain) ?></div>
              </div>
            </div>

            <div style="display:flex; align-items:flex-start; gap:12px; margin-bottom:16px;">
              <span style="font-size:1.4rem;">🏛️</span>
              <div>
                <div style="font-size:0.8rem; color:var(--text-dim); text-transform:uppercase; font-weight:700;"><?= $isEl ? 'Ομοσπονδίες & Δίκτυα' : 'Federation Consultation' ?></div>
                <div style="font-weight:600; color:var(--text-main);">federation@<?= htmlspecialchars($rootDomain) ?></div>
              </div>
            </div>

            <div style="display:flex; align-items:flex-start; gap:12px;">
              <span style="font-size:1.4rem;">⚡</span>
              <div>
                <div style="font-size:0.8rem; color:var(--text-dim); text-transform:uppercase; font-weight:700;"><?= $isEl ? 'Κατάσταση Πλατφόρμας' : 'Network & Dispatch Status' ?></div>
                <div style="font-size:0.88rem; color:#10b981; font-weight:600;">● <?= $isEl ? '100% Ενεργό • Κόμβος Υψηλής Διαθεσιμότητας' : '100% Operational • High-Availability Cluster' ?></div>
              </div>
            </div>
          </div>

          <div class="contact-card" style="background:#11151e; border-color:rgba(232, 121, 44, 0.2);">
            <div style="font-size:1.6rem; margin-bottom:10px;">⚡</div>
            <h4 style="font-family:'Outfit',sans-serif; font-size:1.15rem; margin-bottom:8px; color:var(--accent-amber);"><?= $isEl ? 'Άμεση Εκκίνηση Διαθέσιμη' : 'Instant Launch Available' ?></h4>
            <p style="font-size:0.88rem; color:var(--text-muted); line-height:1.6; margin-bottom:16px;">
              <?= $isEl
                  ? 'Δεν χρειάζεται αναμονή. Ενεργοποιήστε δωρεάν δοκιμή ή επιλέξτε πακέτο και μπείτε στην εφαρμογή σε 30 δευτερόλεπτα.'
                  : "Don't want to wait for an email response? You can launch a free instant instance or provision a paid package immediately online." ?>
            </p>
            <button class="btn btn-primary open-checkout-btn" data-plan="club-150" style="width:100%;">
              <?= $isEl ? 'Εκκίνηση Λέσχης σε 30 Δευτερόλεπτα' : 'Launch Club in 30 Seconds' ?>
            </button>
          </div>
        </div>

      </div>

    </div>
  </section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
