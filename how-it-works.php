<?php
/**
 * EasyRide Clubs — How It Works & Automated Onboarding (Bilingual EN/EL)
 */

require_once __DIR__ . '/includes/i18n.php';
$isEl = (site_lang() === 'el');

$pageTitle = $isEl
    ? 'Πώς Λειτουργεί & Αυτοματοποιημένη Ενεργοποίηση — EasyRide Clubs'
    : 'How It Works & Automated Onboarding — EasyRide Clubs';
$pageDesc  = $isEl
    ? 'Δείτε πώς το EasyRide απλοποιεί την εγγραφή μελών, τον σχεδιασμό πολυήμερων εκδρομών, το Mobile Ride Mode και την είσπραξη συνδρομών.'
    : 'See how EasyRide simplifies member onboarding, multi-day tour planning, mobile Ride Mode with handlebar wake-lock, and automated dues collection for your club.';
$activeNav  = 'how-it-works';

require_once __DIR__ . '/includes/header.php';
$rootDomain = defined('SAAS_ROOT_DOMAIN') ? SAAS_ROOT_DOMAIN : 'theeasyride.eu';
?>

  <!-- Subpage Hero Banner -->
  <section class="page-hero">
    <div class="container">
      <div class="page-breadcrumb">
        <a href="index.php"><?= $isEl ? 'Αρχική' : 'Home' ?></a> &bull; <span><?= $isEl ? 'Πώς Λειτουργεί' : 'How It Works' ?></span>
      </div>
      <h1 class="page-hero-title">
        <?= $isEl ? 'Από την Εγγραφή στο' : 'From Sign-Up to' ?> <br>
        <span class="text-gradient"><?= $isEl ? 'Πρώτο Κομβόι σε Δευτερόλεπτα' : 'First Convoy in Seconds' ?></span>
      </h1>
      <p class="page-hero-subtitle">
        <?= $isEl
            ? 'Χωρίς εγκαταστάσεις διακομιστή, χωρίς στήσιμο βάσης δεδομένων. Διαλέξτε τη διεύθυνση φακέλου της λέσχης σας, ενεργοποιήστε τα υποσυστήματά σας και εκκινήστε άμεσα.'
            : 'No manual server installs, no database setup, and zero IT hassle. Claim your club folder address, select your modules, and ride together.' ?>
      </p>
    </div>
  </section>

  <!-- 5-Step Onboarding Pipeline -->
  <section class="section" style="padding-top:40px;">
    <div class="container">
      <div class="section-header">
        <span class="section-tag"><?= $isEl ? 'Βήμα-Βήμα Ενεργοποίηση' : 'Step-by-Step Onboarding' ?></span>
        <h2 class="section-title"><?= $isEl ? 'Πώς Ξεκινά η Λέσχη σας' : 'How Your Club Gets Rolling' ?></h2>
        <p class="section-desc"><?= $isEl ? 'Αυτοματοποιημένη, γρήγορη διαδικασία χωρίς τεχνική πολυπλοκότητα.' : 'Automated, effortless, and fully operational without technical complexity.' ?></p>
      </div>

      <div class="timeline-grid">

        <!-- Step 1 -->
        <div class="step-card">
          <div class="step-num-badge">01</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.35rem; margin-bottom:10px;"><?= $isEl ? 'Επιλέξτε Διεύθυνση Λέσχης' : 'Claim Your Club Address' ?></h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            <?= $isEl
                ? 'Εισάγετε το επίσημο όνομα της λέσχης και επιλέξτε τη μοναδική σας διεύθυνση (π.χ. <code>' . htmlspecialchars($rootDomain) . '/creteriders</code>). Μπορείτε επίσης να συνδέσετε το δικό σας domain.'
                : 'Enter your official club name and choose a unique folder address (e.g. <code>' . htmlspecialchars($rootDomain) . '/creteriders</code>). You can also link your own custom domain at any time.' ?>
          </p>
        </div>

        <!-- Step 2 -->
        <div class="step-card">
          <div class="step-num-badge">02</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.35rem; margin-bottom:10px;"><?= $isEl ? 'Άμεση Ενεργοποίηση Χώρου' : 'Instant Space Activation' ?></h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            <?= $isEl
                ? 'Η ιδιωτική πύλη της λέσχης σας στήνεται αυτόματα σε δευτερόλεπτα με δική της απομονωμένη βάση δεδομένων και έτοιμο λογαριασμό Road Captain.'
                : 'Your dedicated private club app launches in seconds with its own isolated database and ready Road Captain administrator account.' ?>
          </p>
        </div>

        <!-- Step 3 -->
        <div class="step-card">
          <div class="step-num-badge">03</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.35rem; margin-bottom:10px;"><?= $isEl ? 'Εγγραφή Μελών & Γκαράζ' : 'Onboard Members & Garage' ?></h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            <?= $isEl
                ? 'Προσθέστε τα μέλη ή εισάγετε CSV. Οι αναβάτες καταχωρούν μοτοσικλέτες, πινακίδες, επαφές έκτακτης ανάγκης (ICE) και ομάδα αίματος.'
                : 'Invite members or import via CSV. Riders register their motorcycles, license plates, emergency ICE contacts, blood types, and digital club passes.' ?>
          </p>
        </div>

        <!-- Step 4 -->
        <div class="step-card">
          <div class="step-num-badge">04</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.35rem; margin-bottom:10px;"><?= $isEl ? 'Σχεδιασμός Πολυήμερων Εκδρομών' : 'Plan Multi-Day Tours & Stages' ?></h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            <?= $isEl
                ? 'Οργανώστε μονοήμερες εξορμήσεις ή πολυήμερα rallies με ξεχωριστά στάδια ανά ημέρα, σημεία συνάντησης, στάσεις ανεφοδιασμού και αρχεία GPX.'
                : 'Design single-day runs or multi-day rallies. Organize daily stages, hotel and muster points, fuel stops, and road partner garages.' ?>
          </p>
        </div>

        <!-- Step 5 -->
        <div class="step-card">
          <div class="step-num-badge">05</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.35rem; margin-bottom:10px;"><?= $isEl ? 'Εκκίνηση με Mobile Ride Mode' : 'Roll Out with Ride Mode' ?></h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            <?= $isEl
                ? 'Στηρίξτε το κινητό στο τιμόνι με Wake-Lock οθόνης, ζωντανό ραντάρ κομβόι, κουμπιά κατάστασης 1-πατήματος (OK, Βλάβη, SOS) και αυτόματες συνδρομές.'
                : 'Mount your smartphone on the handlebars. Enjoy hardware screen wake-lock, live convoy radar, 1-tap status buttons, and automated dues.' ?>
          </p>
        </div>

      </div>
    </div>
  </section>

  <!-- Reliability & Privacy Architecture -->
  <section class="section" style="background:#090b0e; border-top:1px solid rgba(255,255,255,0.06);">
    <div class="container">
      <div class="section-header">
        <span class="section-tag"><?= $isEl ? 'Ιδιωτικότητα & Αξιοπιστία' : 'Privacy & Reliability' ?></span>
        <h2 class="section-title"><?= $isEl ? 'Φτιαγμένο για Λέσχες στον Ανοιχτό Δρόμο' : 'Built for Brotherhood on the Open Road' ?></h2>
        <p class="section-desc"><?= $isEl ? 'Σχεδιασμένο για απόλυτη ασφάλεια δεδομένων και αδιάλειπτη επικοινωνία.' : 'Designed to protect your club privacy and keep the pack connected anywhere.' ?></p>
      </div>

      <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(300px, 1fr)); gap:32px;">

        <div style="background:#131720; border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:28px;">
          <div style="font-size:2rem; margin-bottom:12px;">🛡️</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.25rem; color:var(--text-main); margin-bottom:10px;"><?= $isEl ? 'Απομονωμένη Βάση Δεδομένων Λέσχης' : 'Private Isolated Club Vault' ?></h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            <?= $isEl
                ? 'Τα μέλη σας, οι ιατρικές επαφές ICE, οι πινακίδες και το ταμείο ανήκουν 100% στη λέσχη σας — απομονωμένα από κάθε άλλον πελάτη.'
                : 'Your member roster, emergency medical contacts, vehicle plates, and treasury ledger remain 100% isolated inside your own dedicated database.' ?>
          </p>
        </div>

        <div style="background:#131720; border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:28px;">
          <div style="font-size:2rem; margin-bottom:12px;">⚡</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.25rem; color:var(--text-main); margin-bottom:10px;"><?= $isEl ? 'Live Τηλεμετρία & Αντοχή σε Κοιλάδες' : 'Real-Time GPS & Mountain Resilience' ?></h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            <?= $isEl
                ? 'Γρήγορη ενημέρωση θέσης Road Captain και Ουραγού. Όταν χάνεται το σήμα στα βουνά, η εφαρμογή διατηρεί τα στίγματα μέχρι να επανέλθει.'
                : 'Fast telemetry keeps Road Captain and Sweeper synchronized. When cell signal drops in valleys, local trail caching keeps route data intact.' ?>
          </p>
        </div>

        <div style="background:#131720; border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:28px;">
          <div style="font-size:2rem; margin-bottom:12px;">⏱️</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.25rem; color:var(--text-main); margin-bottom:10px;"><?= $isEl ? 'Περίοδος Χάριτος & Προστασία Εκδρομών' : 'Grace Period & Rally Protection' ?></h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            <?= $isEl
                ? 'Μια αποτυχημένη ανανέωση κάρτας δεν κλειδώνει ξαφνικά τη λέσχη. Περίοδος χάριτος 14 ημερών προστατεύει κάθε προγραμματισμένη εκδρομή.'
                : 'Failed payment renewals never cause abrupt lockouts. An automatic 14-day grace period keeps weekend rides and multi-day tours running smoothly.' ?>
          </p>
        </div>

      </div>

      <div style="text-align:center; margin-top:50px;">
        <button class="btn btn-primary btn-lg open-checkout-btn" data-plan="cruiser"><?= $isEl ? 'Εκκινήστε τη Λέσχη σας Τώρα' : 'Launch Your Club Now' ?></button>
      </div>

    </div>
  </section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
