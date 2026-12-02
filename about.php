<?php
/**
 * EasyRide Clubs — Our Story & Brotherhood (Bilingual EN/EL)
 */

require_once __DIR__ . '/includes/i18n.php';
$isEl = (site_lang() === 'el');

$pageTitle = $isEl
    ? 'Η Ιστορία & Φιλοσοφία μας — EasyRide Clubs'
    : 'Our Story & Brotherhood — EasyRide Clubs';
$pageDesc  = $isEl
    ? 'Η ιστορία πίσω από το EasyRide Clubs. Φτιαγμένο από μοτοσικλετιστές για ασφαλή επικοινωνία κομβόι και οργάνωση λεσχών στην Ευρώπη.'
    : 'The story behind EasyRide Clubs. Built by motorcycle riders to solve convoy communication, sweeper safety, and club administration across Europe.';
$activeNav  = 'about';

require_once __DIR__ . '/includes/header.php';
?>

  <!-- Subpage Hero Banner -->
  <section class="page-hero">
    <div class="container">
      <div class="page-breadcrumb">
        <a href="index.php"><?= $isEl ? 'Αρχική' : 'Home' ?></a> &bull; <span><?= $isEl ? 'Σχετικά με εμάς' : 'About Us' ?></span>
      </div>
      <h1 class="page-hero-title">
        <?= $isEl ? 'Γεννημένο στα Ορεινά Περάσματα,' : 'Born on Mountain Passes,' ?> <br>
        <span class="text-gradient"><?= $isEl ? 'Φτιαγμένο για την Αδελφότητα' : 'Forged for Brotherhood' ?></span>
      </h1>
      <p class="page-hero-subtitle">
        <?= $isEl
            ? 'Δεν χτίσαμε το EasyRide σε ένα γραφείο. Γεννήθηκε μέσα σε διαδρομές 500 χιλιομέτρων, βροχές, απρόοπτες βλάβες και κομβόι που έπρεπε να μένουν ενωμένα.'
            : "We didn't build EasyRide in a generic software incubator. It was born during 500-kilometer alpine rallies, through rainstorms, broken throttles, and missed turns in deep mountain valleys." ?>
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
          <span class="section-tag"><?= $isEl ? 'Η Αφετηρία μας' : 'Our Origin' ?></span>
          <h3><?= $isEl ? 'Γιατί Δημιουργήσαμε το EasyRide' : 'Why We Built EasyRide' ?></h3>
          <p>
            <?= $isEl
                ? 'Κάθε Road Captain γνωρίζει το άγχος: οδηγείς 25 μοτοσικλέτες σε ένα κλειστό ορεινό πάσο. Ένα φανάρι, ένα φορτηγό ή ένα σκασμένο λάστιχο αρκεί για να κοπεί ο ουραγός 5 χιλιόμετρα πίσω.'
                : "Every Road Captain knows the anxiety: You're leading 25 motorcycles through a winding mountain pass. A traffic light turns red, a truck cuts into the pack, or a rear tire punctures, leaving the rear guard kilometers behind." ?>
          </p>
          <p>
            <?= $isEl
                ? 'Οι κοινές εφαρμογές πλοήγησης σχεδιάστηκαν για μεμονωμένα αυτοκίνητα στην πόλη — όχι για λέσχες μοτοσικλετιστών σε οργανωμένο σχηματισμό.'
                : 'We realized that consumer mapping apps are designed for solo cars commuting to work, not motorcycle packs riding in staggered formation.' ?>
          </p>
          <p>
            <?= $isEl
                ? 'Το EasyRide καλύπτει αυτό το κενό: live ραντάρ σχηματισμού, τηλεμετρία ουραγού, πολυήμερες εκδρομές, συνεργεία έκτακτης ανάγκης και συνδρομές μελών — κάτω από το δικό σας όνομα.'
                : "EasyRide was created to bridge this gap: real-time formation radar, sweeper telemetry, multi-day tour dispatch, road partner rescue, and automated club dues—under each club's private folder URL." ?>
          </p>
        </div>
      </div>

      <!-- Core Values Grid -->
      <div class="section-header">
        <span class="section-tag"><?= $isEl ? 'Αρχές Σχεδιασμού' : 'Guiding Principles' ?></span>
        <h2 class="section-title"><?= $isEl ? 'Ο Κώδικας του EasyRide' : 'The EasyRide Code' ?></h2>
      </div>

      <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(300px, 1fr)); gap:28px;">

        <div class="step-card">
          <div style="font-size:2rem; margin-bottom:12px;">🛡️</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.3rem; margin-bottom:10px;"><?= $isEl ? 'Πρώτα η Ασφάλεια της Ομάδας' : 'Brotherhood & Safety First' ?></h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            <?= $isEl
                ? 'Ζωντανή επιτήρηση ουραγού, άμεσες ειδοποιήσεις κινδύνου, δίκτυο οδικής βοήθειας και άμεση πρόσβαση σε ομάδα αίματος & ICE για να γυρίζουν όλοι ασφαλείς.'
                : 'Technology must protect the pack. Real-time sweeper tracking, hazard alerts, 24/7 towing partners, and instant blood type / ICE access keep every rider safe.' ?>
          </p>
        </div>

        <div class="step-card">
          <div style="font-size:2rem; margin-bottom:12px;">🔒</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.3rem; margin-bottom:10px;"><?= $isEl ? 'Απόλυτη Ιδιωτικότητα Δεδομένων' : 'Absolute Data Sovereignty' ?></h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            <?= $isEl
                ? 'Κάθε λέσχη διατηρεί τη δική της απομονωμένη βάση δεδομένων. Δεν μοιραζόμαστε ποτέ διαδρομές, τηλέφωνα μελών ή οικονομικά στοιχεία.'
                : 'Motorcycle clubs value independence. Every club runs inside its own isolated database. We never share riding telemetry, member records, or location logs.' ?>
          </p>
        </div>

        <div class="step-card">
          <div style="font-size:2rem; margin-bottom:12px;">⚡</div>
          <h3 style="font-family:'Outfit',sans-serif; font-size:1.3rem; margin-bottom:10px;"><?= $isEl ? 'Φτιαγμένο για τον Ανοιχτό Δρόμο' : 'Engineered for the Open Road' ?></h3>
          <p style="color:var(--text-muted); font-size:0.9rem; line-height:1.6;">
            <?= $isEl
                ? 'Υψηλή αντίθεση για ήλιο και γάντια, hardware Wake-Lock οθόνης στο τιμόνι και ελάχιστη κατανάλωση μπαταρίας.'
                : 'Handlebar screen wake-lock, glove-friendly high-contrast buttons, and low battery footprint keep your focus on the tarmac.' ?>
          </p>
        </div>

      </div>

    </div>
  </section>

  <!-- Community Endorsement Banner -->
  <section class="section" style="background:#090b0e; border-top:1px solid rgba(255,255,255,0.06); padding:60px 0 80px;">
    <div class="container" style="text-align:center;">
      <h2 style="font-family:'Outfit',sans-serif; font-size:2rem; margin-bottom:16px;"><?= $isEl ? 'Εμπιστοσύνη από Λέσχες σε Όλη την Ευρώπη' : 'Trusted by Riding Clubs Across Europe' ?></h2>
      <p style="color:var(--text-muted); max-width:640px; margin:0 auto 32px;">
        <?= $isEl
            ? 'Από την Πίνδο και την Κρήτη μέχρι τις Άλπεις και τα παράλια της Μεσογείου, το EasyRide οργανώνει κάθε ομαδική διαδρομή.'
            : 'From mountain switchbacks to cross-country European rallies, EasyRide powers organized brotherhood journeys.' ?>
      </p>
      <button class="btn btn-primary btn-lg open-checkout-btn" data-plan="cruiser"><?= $isEl ? 'Ξεκινήστε τη Λέσχη σας' : "Start Your Club's Journey" ?></button>
    </div>
  </section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
