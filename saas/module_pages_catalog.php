<?php
/**
 * EasyRide Clubs SaaS — Dedicated Module Pages Catalog & Navigation Registry
 *
 * Single source of truth for header dropdown, footer links, module hub cards,
 * and rich bilingual (EN / EL) deep-dive detail pages.
 */

declare(strict_types=1);

/**
 * Returns the 6 dedicated module & calculator navigation entries.
 */
function saas_module_nav_entries(bool $isEl): array {
    return [
        [
            'key'   => 'radar',
            'href'  => 'module-radar.php',
            'icon'  => '📡',
            'label' => $isEl ? 'Live Ραντάρ & Τηλεμετρία GPS' : 'Live Radar & GPS Telemetry',
            'short' => $isEl ? 'Κομβόι GPS, ουραγός & SOS τιμονιού' : 'Convoy GPS, sweeper lock & SOS pings',
        ],
        [
            'key'   => 'academy',
            'href'  => 'module-academy.php',
            'icon'  => '🎓',
            'label' => $isEl ? 'Ακαδημία & Κουίζ Αναβατών' : 'Rider Academy Quizzes',
            'short' => $isEl ? 'Μαθήματα ασφαλείας, εξετάσεις & πιστοποιητικά' : 'Safety courses, prospect exams & certificates',
        ],
        [
            'key'   => 'treasury',
            'href'  => 'module-treasury.php',
            'icon'  => '💳',
            'label' => $isEl ? 'Αυτοματοποιημένο Ταμείο & Συνδρομές' : 'Automated Treasury & Dues',
            'short' => $isEl ? 'Συνδρομές μελών, IRIS QR, κάρτες & αποδείξεις' : 'Club dues, Stripe/IRIS QR & PDF receipts',
        ],
        [
            'key'   => 'inventory',
            'href'  => 'module-inventory.php',
            'icon'  => '📦',
            'label' => $isEl ? 'Αποθήκη Εξοπλισμού & Παγίων Λέσχης' : 'Club Gear & Depot Inventory',
            'short' => $isEl ? 'Ασύρματοι, φαρμακεία, γιλέκα, barcodes & έλεγχος' : 'Radios, first-aid kits, barcodes & bookings',
        ],
        [
            'key'   => 'domain',
            'href'  => 'module-domain.php',
            'icon'  => '🌐',
            'label' => $isEl ? 'Προσωπικό White-Label Domain' : 'Custom White-label Domain',
            'short' => $isEl ? 'Δικό σας domain (members.yourclub.org) με SSL' : 'Your own domain (members.yourclub.org) + SSL',
        ],
        [
            'key'   => 'calculator',
            'href'  => 'stack-calculator.php',
            'icon'  => '🧮',
            'label' => $isEl ? 'Υπολογιστής Πακέτου & Add-Ons' : 'Interactive Stack Calculator',
            'short' => $isEl ? 'Υπολογίστε κόστος μελών + plugins σε πραγματικό χρόνο' : 'Estimate monthly/annual club tier + plugin stack',
        ],
    ];
}

/**
 * Returns full localized content specs for a dedicated module page.
 */
function saas_get_module_page_spec(string $key, bool $isEl): ?array {
    $specs = [
        'radar' => [
            'key'        => 'radar',
            'addon_key'  => 'radar',
            'module_flag'=> 'live_radar',
            'icon'       => '📡',
            'hero_img'   => 'assets/images/cockpit-gps-route.jpg',
            'badge'      => $isEl ? 'ΠΡΟΣΘΕΤΟ ΥΠΟΣΥΣΤΗΜΑ • ΖΩΝΤΑΝΗ ΤΗΛΕΜΕΤΡΙΑ' : 'ADD-ON MODULE • REAL-TIME TELEMETRY',
            'title'      => $isEl ? 'Live Ραντάρ & Τηλεμετρία GPS' : 'Live Radar & GPS Telemetry',
            'subtitle'   => $isEl
                ? 'Παρακολουθήστε όλο το κομβόι σε ζωντανό χάρτη, κρατήστε τον ουραγό (Sweeper) συνδεδεμένο και λάβετε ειδοποιήσεις βλάβης ή SOS με 1 πάτημα.'
                : 'Keep the entire riding pack visible on one live map, lock in your Sweeper distance, and receive 1-tap breakdown or SOS alerts directly on handlebar screens.',
            'overview'   => $isEl
                ? 'Οι απλές εφαρμογές χάρτη φτιάχτηκαν για μεμονωμένα αυτοκίνητα, όχι για ομάδες μοτοσικλετών σε ανοιχτό δρόμο. Το Live Radar της EasyRide συνδέει τον Road Captain, τον Ουραγό και κάθε αναβάτη μέσα από το mobile Ride Mode, με αυτόματη διατήρηση στίγματος όταν χάνεται το σήμα στα βουνά.'
                : 'Consumer navigation apps are built for single cars commuting to work — not motorcycle packs riding in staggered formation. EasyRide Live Radar connects the Road Captain, Sweeper, and every participating rider in real time inside Ride Mode, queuing telemetry automatically across mountain dead zones.',
            'metrics'    => $isEl
                ? [
                    ['val' => '1-Tap', 'lbl' => 'Κατάσταση OK / Βλάβη / Καύσιμα / SOS'],
                    ['val' => 'Road Captain + Sweeper', 'lbl' => 'Έλεγχος αποστάσεων & ουράς ομάδας'],
                    ['val' => 'Offline Queue', 'lbl' => 'Αποθήκευση στίγματος σε κοιλάδες & τούνελ'],
                    ['val' => 'Replay', 'lbl' => 'Κοινόχρηστη ανασκόπηση διαδρομής μετά το πέρας'],
                ]
                : [
                    ['val' => '1-Tap', 'lbl' => 'Glove-friendly OK / Fuel / Fault / SOS signals'],
                    ['val' => 'Lead + Sweeper', 'lbl' => 'Continuous tail lock & pack spread view'],
                    ['val' => 'Offline Buffer', 'lbl' => 'Queues GPS pings automatically in mountain valleys'],
                    ['val' => 'Trip Replay', 'lbl' => 'Post-ride map debrief & shareable route token'],
                ],
            'pillars'    => $isEl
                ? [
                    ['icon' => '🧭', 'title' => 'Κονσόλα Road Captain & Ουραγού', 'desc' => 'Ο Road Captain βλέπει μπροστά και ο Ουραγός (Sweeper) πίσω. Αν κάποια μοτοσικλέτα μείνει πίσω πάνω από το όριο απόστασης, το κέντρο ελέγχου προειδοποιεί άμεσα.'],
                    ['icon' => '📱', 'title' => 'Mobile Ride Mode με Wake-Lock', 'desc' => 'Η οθόνη του κινητού στο τιμόνι παραμένει ενεργή με μεγάλα κουμπιά υψηλής αντίθεσης, σχεδιασμένα για γάντια μηχανής και έντονη ηλιοφάνεια.'],
                    ['icon' => '🚨', 'title' => 'Άμεσα Σήματα SOS & ICE Προβολή', 'desc' => 'Με ένα πάτημα σε Βλάβη ή SOS μεταδίδονται οι ακριβείς συντεταγμένες στην ομάδα και εμφανίζεται άμεσα η ομάδα αίματος & το τηλέφωνο ICE.'],
                    ['icon' => '🗺️', 'title' => 'Σημεία Ενδιαφέροντος, GPX & Συνεργάτες', 'desc' => 'Πρατήρια καυσίμων, ξενοδοχεία, σημεία συνάντησης και συνεργαζόμενα συνεργεία/οδικές εμφανίζονται καρφιτσωμένα επάνω στον ίδιο χάρτη.'],
                ]
                : [
                    ['icon' => '🧭', 'title' => 'Road Captain & Sweeper Guard', 'desc' => 'Dedicated Lead and Sweeper assignment per ride. Immediately spot riders who fall behind due to missed turns, traffic lights, or mechanical stops.'],
                    ['icon' => '📱', 'title' => 'Handlebar Ride Mode + Wake-Lock', 'desc' => 'Prevents screen sleep while mounted on handlebars and presents oversized high-contrast actions designed for riding gloves and bright sunlight.'],
                    ['icon' => '🚨', 'title' => 'Instant Breakdown & SOS + ICE Lookup', 'desc' => 'One tap broadcasts GPS coordinates alongside bike plate, blood type, allergies, and emergency ICE phone contact to Officers on duty.'],
                    ['icon' => '🗺️', 'title' => 'Stage Checkpoints & Partner Pinpoints', 'desc' => 'Fuel stops, hotel stages, muster points, and vetted roadside repair partners stay pinned directly alongside your live convoy overlay.'],
                ],
            'workflows'  => $isEl
                ? [
                    '1. Ο Road Captain ανοίγει την εκδρομή και ενεργοποιεί το Live Ride Radar.',
                    '2. Τα εγκεκριμένα μέλη πατούν «Ride Mode» στο κινητό τους μόλις ξεκινήσει η διαδρομή.',
                    '3. Οι συντεταγμένες GPS, η κατάσταση («OK», «Χρειάζομαι καύσιμα», «Βλάβη») και τα σημεία χάρτη ενημερώνονται ζωντανά.',
                    '4. Μετά την άφιξη, η λέσχη κρατά πλήρες αρχείο χιλιομέτρων, αναφορά συμμετοχής και replay της διαδρομής.',
                ]
                : [
                    '1. Road Captain creates a tour or stage and enables Live Formation Radar.',
                    '2. Confirmed riders open Ride Mode from their smartphone handlebars before roll-out.',
                    '3. Live positions, Sweeper spread, and 1-tap rider status signals stream cleanly with low battery draw.',
                    '4. After arrival, officers export ride logs, telemetry reports, and shareable replay summaries.',
                ],
            'faqs'       => $isEl
                ? [
                    ['q' => 'Καταναλώνει πολύ μπαταρία ή δεδομένα;', 'a' => 'Όχι. Η συχνότητα GPS (ping-location) είναι βελτιστοποιημένη για ολοήμερες εκδρομές και στέλνει ελαφρά πακέτα JSON μόνο όταν η διαδρομή είναι ενεργή.'],
                    ['q' => 'Ποια πακέτα το περιλαμβάνουν ήδη;', 'a' => 'Περιλαμβάνεται δωρεάν στα πακέτα Cruiser, Chapter και Federation, ή προστίθεται ως μεμονωμένο add-on στο Rookie Pack.'],
                ]
                : [
                    ['q' => 'Will this drain smartphone batteries on all-day rallies?', 'a' => 'No. GPS polling intervals and lightweight endpoints (`ping-location.php`) are tuned specifically for touring days with minimal battery and data usage.'],
                    ['q' => 'Which subscription plans already include Live Radar?', 'a' => 'Cruiser, Chapter, and Federation plans already include Live Radar at no extra cost; Rookie clubs can add it on demand anytime.'],
                ],
        ],
        'academy' => [
            'key'        => 'academy',
            'addon_key'  => 'academy',
            'module_flag'=> 'academy',
            'icon'       => '🎓',
            'hero_img'   => 'assets/images/riders-brotherhood-summit.jpg',
            'badge'      => $isEl ? 'ΠΡΟΣΘΕΤΟ ΥΠΟΣΥΣΤΗΜΑ • ΕΚΠΑΙΔΕΥΣΗ & ΑΣΦΑΛΕΙΑ' : 'ADD-ON MODULE • SAFETY & CERTIFICATION',
            'title'      => $isEl ? 'Ακαδημία Αναβατών & Κουίζ Ασφάλειας' : 'Rider Academy & Safety Quizzes',
            'subtitle'   => $isEl
                ? 'Εκπαιδεύστε νέους υποψηφίους (Prospects) και αναβάτες σε σήματα χεριών κομβόι, οδήγηση σε σχήμα ζικ-ζακ, πρώτες βοήθειες και εξετάσεις πιστοποίησης.'
                : 'Standardize pack discipline for prospects and full riders with curated PDF manuals, interactive quizzes, timed exams, and expiring safety certificates.',
            'overview'   => $isEl
                ? 'Η ασφαλής ομαδική οδήγηση δεν αφήνεται στην τύχη. Με την Ακαδημία της EasyRide ανεβάζετε τους κανόνες της λέσχης, υλικό για σήματα πορείας και πρώτες βοήθειες (BLS/PHTLS), φτιάχνετε κουίζ εξάσκησης και εκδίδετε πιστοποιητικά με αυτόματη υπενθύμιση ανανέωσης.'
                : 'Coordinated group riding starts before riders ever turn a key. EasyRide Rider Academy lets officers publish training PDFs, build question pools for formation hand signals and safety protocols, track exam pass rates, and automate renewal reminders before certificates expire.',
            'metrics'    => $isEl
                ? [
                    ['val' => 'PDF Library', 'lbl' => 'Εγχειρίδια σήματος & κανονισμοί λέσχης'],
                    ['val' => 'Quizzes & Exams', 'lbl' => 'Χρονομετρημένες εξετάσεις & αυτόματη βαθμολογία'],
                    ['val' => 'Certificates', 'lbl' => 'Πιστοποιητικά BLS / Α΄ Βοηθειών / Διπλώματος'],
                    ['val' => 'Auto Alerts', 'lbl' => 'Ειδοποιήσεις πριν λήξει κάθε πιστοποίηση'],
                ]
                : [
                    ['val' => 'Training Hub', 'lbl' => 'Categorized riding manuals & PDF materials'],
                    ['val' => 'Question Bank', 'lbl' => 'Reusable pools for quizzes & timed exams'],
                    ['val' => 'Certificates', 'lbl' => 'BLS, First-Aid & license tracking per rider'],
                    ['val' => 'Expiry Alerts', 'lbl' => 'First-notice & urgent reminders before lapse'],
                ],
            'pillars'    => $isEl
                ? [
                    ['icon' => '📚', 'title' => 'Βιβλιοθήκη Εκπαιδευτικού Υλικού', 'desc' => 'Οργανώστε PDFs, οδηγούς σχηματισμού (staggered riding), πλάνα ορεινών εκδρομών και εσωτερικούς κανονισμούς ανά κατηγορία εκπαίδευσης.'],
                    ['icon' => '❓', 'title' => 'Τράπεζα Ερωτήσεων & Κουίζ Εξάσκησης', 'desc' => 'Δημιουργήστε ερωτήσεις πολλαπλής επιλογής για σήματα Road Captain, προσπεράσεις ομάδας και αντιμετώπιση βλάβης για συνεχή εξάσκηση.'],
                    ['icon' => '⏱️', 'title' => 'Επίσημες Εξετάσεις & Στατιστικά', 'desc' => 'Ορίστε όριο χρόνου και ποσοστό επιτυχίας για νέους υποψηφίους (Prospects) με αναλυτικά αποτελέσματα ανά αναβάτη και εξαγωγή CSV/Excel.'],
                    ['icon' => '📜', 'title' => 'Μητρώο Πιστοποιητικών & Λήξεων', 'desc' => 'Καταχωρήστε ημερομηνίες ισχύος για διπλώματα οδήγησης, BLS/AED ή πιστοποιήσεις Πρώτων Βοηθειών με αυτόματη ειδοποίηση πριν τη λήξη.'],
                ]
                : [
                    ['icon' => '📚', 'title' => 'Structured Training Materials Library', 'desc' => 'Upload official club PDF handbooks, staggered-formation diagrams, and mountain safety SOPs organized cleanly by training category.'],
                    ['icon' => '❓', 'title' => 'Interactive Practice Quizzes', 'desc' => 'Keep riders sharp on hand signals, lane-blocking rules, and emergency stops using instant-feedback practice quizzes built from your Question Pool.'],
                    ['icon' => '⏱️', 'title' => 'Timed Certification Exams & Analytics', 'desc' => 'Run formal prospect onboarding exams with configurable time limits, automatic grading, and per-question statistics export.'],
                    ['icon' => '📜', 'title' => 'Member Certificate Expiry Tracking', 'desc' => 'Track First-Aid, BLS/AED, or rider endorsement validity dates for every member with scheduled advance email reminders.'],
                ],
            'workflows'  => $isEl
                ? [
                    '1. Ο Υπεύθυνος Εκπαίδευσης ανεβάζει το εγχειρίδιο ασφαλείας της λέσχης στα Εκπαιδευτικά Υλικά.',
                    '2. Τα υποψήφια μέλη μελετούν και ολοκληρώνουν το online Quiz Σχηματισμού Κομβόι από το κινητό τους.',
                    '3. Οι επιτυχόντες προχωρούν στην επίσημη εξέταση και καταχωρούνται αυτόματα τα αποτελέσματά τους.',
                    '4. Το σύστημα παρακολουθεί τυχόν πιστοποιητικά πρώτων βοηθειών και ειδοποιεί έγκαιρα για ανανέωση.',
                ]
                : [
                    '1. Training Officer uploads club formation manuals and hand-signal guides into Training Materials.',
                    '2. New riders and prospects take practice quizzes directly from mobile or desktop.',
                    '3. Candidates complete timed safety exams (`training-exams.php`) with instant officer verification.',
                    '4. Earned safety certificates appear on each member card with automated expiry notifications.',
                ],
            'faqs'       => $isEl
                ? [
                    ['q' => 'Μπορούν τα μέλη να δουν τα κουίζ από το κινητό τους;', 'a' => 'Ναι, όλη η Ακαδημία (υλικά PDF, κουίζ και εξετάσεις) είναι πλήρως responsive σε κινητά και tablets.'],
                    ['q' => 'Ποια πακέτα περιλαμβάνουν την Ακαδημία;', 'a' => 'Περιλαμβάνεται έτοιμη στα πακέτα Chapter Pack και Federation Pack, ενώ ενεργοποιείται προαιρετικά στα Rookie και Cruiser.'],
                ]
                : [
                    ['q' => 'Can prospects complete quizzes and exams on smartphones?', 'a' => 'Yes — course downloads, practice quizzes, and timed exams are fully mobile-responsive inside every club workspace.'],
                    ['q' => 'Which packages include Rider Academy?', 'a' => 'Rider Academy is bundled free in Chapter and Federation tiers, or toggleable anytime as an add-on for Rookie and Cruiser clubs.'],
                ],
        ],
        'treasury' => [
            'key'        => 'treasury',
            'addon_key'  => 'treasury',
            'module_flag'=> 'treasury',
            'icon'       => '💳',
            'hero_img'   => 'assets/images/hero-mountain-lean.jpg',
            'badge'      => $isEl ? 'ΠΡΟΣΘΕΤΟ ΥΠΟΣΥΣΤΗΜΑ • ΟΙΚΟΝΟΜΙΚΑ ΛΕΣΧΗΣ' : 'ADD-ON MODULE • MEMBER DUES & TREASURY',
            'title'      => $isEl ? 'Αυτοματοποιημένο Ταμείο & Συνδρομές Λέσχης' : 'Automated Club Treasury & Dues',
            'subtitle'   => $isEl
                ? 'Εισπράξτε ετήσιες ή μηνιαίες συνδρομές μελών με ένα καθαρό βιβλίο ταμείου, αιτήματα IRIS QR / τραπέζης, έκδοση αποδείξεων PDF και αυτόματες υπενθυμίσεις λήξης.'
                : 'Replace messy spreadsheets with automated member dues tracking, 1-click bank/IRIS proof approvals, printable PDF receipts, and advance renewal reminders.',
            'overview'   => $isEl
                ? 'Ο Ταμίας της λέσχης δεν χρειάζεται πια να ψάχνει ποιος πλήρωσε σε Excel και μηνύματα Viber. Το υποσύστημα Ταμείου καταγράφει κάθε συνδρομή μέλους (ανανεώσεις 1+ ετών ή επανενεργοποιήσεις), υποστηρίζει έλεγχο αποδεικτικών πληρωμής, παράγει επίσημη απόδειξη PDF και στέλνει αυτόματες υπενθυμίσεις πριν τη λήξη.'
                : 'Club Treasurers no longer have to chase spreadsheets and chat screenshots. Automated Treasury records every member dues payment, tracks renewal vs. reactivation periods, handles bank transfer / IRIS request verification, generates numbered PDF receipts (`subscription-receipt.php`), and emails 3-month, 1-month, and 1-week renewal reminders.',
            'metrics'    => $isEl
                ? [
                    ['val' => 'PDF Receipts', 'lbl' => 'Αυτόματη αριθμημένη απόδειξη ανά πληρωμή'],
                    ['val' => '3m / 1m / 1w', 'lbl' => 'Αυτόματες υπενθυμίσεις λήξης συνδρομής'],
                    ['val' => 'IRIS & Transfers', 'lbl' => 'Ροή υποβολής & έγκρισης αποδεικτικών'],
                    ['val' => 'Clean Ledger', 'lbl' => 'Μηδενικές διπλοχρεώσεις & πλήρες ιστορικό'],
                ]
                : [
                    ['val' => 'PDF Receipts', 'lbl' => 'Branded printable receipt per payment'],
                    ['val' => '3m / 1m / 1w', 'lbl' => 'Automated expiry reminder schedule'],
                    ['val' => 'Upload Proofs', 'lbl' => 'Member transfer/IRIS proof queue'],
                    ['val' => 'Audit Ready', 'lbl' => 'Complete member ledger & payment history'],
                ],
            'pillars'    => $isEl
                ? [
                    ['icon' => '🧾', 'title' => 'Καθολικό Συνδρομών & Ιστορικό Μέλους', 'desc' => 'Κάθε πληρωμή συνδέεται με ημερομηνία πληρωμής, κάλυψη ετών (1+ έτη), μέθοδο, αριθμό απόδειξης και κατάσταση ανανέωσης.'],
                    ['icon' => '🏦', 'title' => 'Ελληνικό IRIS QR & Τραπεζικά Αποδεικτικά', 'desc' => 'Τα μέλη υποβάλλουν αίτημα συνδρομής με το αποδεικτικό κατάθεσης ή IRIS, και ο Ταμίας εγκρίνει με 1 κλικ καταχωρώντας αυτόματα τη συνδρομή.'],
                    ['icon' => '📄', 'title' => 'Επίσημες Αποδείξεις Πληρωμής PDF', 'desc' => 'Κάθε επιβεβαιωμένη συναλλαγή παράγει άμεσα εκτυπώσιμη απόδειξη με στοιχεία λέσχης, ποσό και χρονική ισχύ.'],
                    ['icon' => '🔔', 'title' => 'Έγκαιρες Υπενθυμίσεις Λήξης (Cron)', 'desc' => 'Το σύστημα αποστέλλει email ειδοποίησης 3 μήνες, 1 μήνα και 1 εβδομάδα πριν τη λήξη, μειώνοντας δραστικά τις καθυστερήσεις.'],
                ]
                : [
                    ['icon' => '🧾', 'title' => 'Single-Source Member Dues Ledger', 'desc' => 'Track payment date, coverage duration (multi-year renewals or reactivations), payment method, receipt number, and treasurer notes.'],
                    ['icon' => '🏦', 'title' => 'SEPA / IRIS Bank Proof Approval Workflow', 'desc' => 'Members submit payment receipts or bank transfer confirmations directly in-app for 1-click Treasurer verification and automatic renewal.'],
                    ['icon' => '📄', 'title' => 'Instant Branded PDF Receipts', 'desc' => 'Generate clean, numbered PDF payment receipts (`subscription-receipt.php`) ready for club accounting or member archives.'],
                    ['icon' => '🔔', 'title' => 'Automated Expiry Notifications', 'desc' => 'Zero manual chasing — built-in cron scheduling alerts members 3 months, 1 month, 1 week before, and on expiration day.'],
                ],
            'workflows'  => $isEl
                ? [
                    '1. Ο Ταμίας ορίζει το ετήσιο ποσό συνδρομής και τους τρόπους πληρωμής στις ρυθμίσεις λέσχης.',
                    '2. Όταν πλησιάζει η λήξη, ο αναβάτης λαμβάνει ειδοποίηση και ανεβάζει αποδεικτικό κατάθεσης/IRIS ή πληρώνει δια ζώσης.',
                    '3. Με την έγκριση του Ταμία, η ημερομηνία λήξης ανανεώνεται και εκδίδεται άμεσα απόδειξη PDF.',
                    '4. Στο Ταμείο εμφανίζεται ανά πάσα στιγμή ποια μέλη είναι ταμειακώς ενήμερα και ποια εκκρεμούν.',
                ]
                : [
                    '1. Treasurer configures club dues cycles and bank / payment instructions inside the club portal.',
                    '2. Members receive automatic advance renewal notices and upload payment confirmation if paying via transfer.',
                    '3. Officer approves with one click — member expiry advances and an official receipt PDF becomes downloadable.',
                    '4. Dashboard KPIs immediately reflect active paid vs. expiring riders.',
                ],
            'faqs'       => $isEl
                ? [
                    ['q' => 'Μπορεί να αποθηκευτεί το αρχείο της απόδειξης κατάθεσης;', 'a' => 'Ναι, το υποσύστημα αποθηκεύει με ασφάλεια το συνημμένο αποδεικτικό στον απομονωμένο φάκελο της λέσχης σας (`app/uploads/tenants/{slug}`).'],
                    ['q' => 'Ποια πακέτα το περιλαμβάνουν;', 'a' => 'Περιλαμβάνεται στα πακέτα Cruiser, Chapter και Federation ή προστίθεται ως add-on στο Rookie Pack.'],
                ]
                : [
                    ['q' => 'Are uploaded transfer proofs kept strictly private to our club?', 'a' => 'Yes. Uploaded receipt proofs are stored exclusively inside your club’s private uploads folder and isolated database records.'],
                    ['q' => 'Which subscription plans already include Treasury?', 'a' => 'Treasury is bundled free in Cruiser, Chapter, and Federation plans, and available as an optional add-on for Rookie clubs.'],
                ],
        ],
        'inventory' => [
            'key'        => 'inventory',
            'addon_key'  => 'inventory',
            'module_flag'=> 'inventory',
            'icon'       => '📦',
            'hero_img'   => 'assets/images/offroad-mountain-trail.jpg',
            'badge'      => $isEl ? 'ΠΡΟΣΘΕΤΟ ΥΠΟΣΥΣΤΗΜΑ • ΔΙΑΧΕΙΡΙΣΗ ΥΛΙΚΟΥ' : 'ADD-ON MODULE • CLUB GEAR & DEPOT',
            'title'      => $isEl ? 'Αποθήκη Εξοπλισμού & Παγίων Λέσχης' : 'Club Gear & Depot Inventory',
            'subtitle'   => $isEl
                ? 'Παρακολουθήστε ασυρμάτους, φαρμακεία εκδρομών, γιλέκα, patches, σκηνές και κιτ ανάσυρσης με barcodes, χρεώσεις σε μέλη και ειδοποιήσεις επιστροφής.'
                : 'Control club intercoms, first-aid kits, safety vests, patches, recovery winches, and shelf items using barcodes, member checkouts, and overdue return alerts.',
            'overview'   => $isEl
                ? 'Κάθε λέσχη μοιράζεται πολύτιμο εξοπλισμό στις εξορμήσεις της — πομποδέκτες VHF/ενδοεπικοινωνίας, φαρμακεία, φακούς, ιμάντες ρυμούλκησης ή εκτυπωμένα patches. Η Αποθήκη Εξοπλισμού σάς επιτρέπει να βλέπετε ανά πάσα στιγμή ποιο μέλος έχει τι, πότε πρέπει να το επιστρέψει και ποια υλικά ραφιού λήγουν (π.χ. αποστειρωμένα είδη φαρμακείου).'
                : 'Clubs invest heavily in shared pack assets — intercom radios, medical kits, recovery winches, reflective vests, and patches. Club Gear & Depot Inventory tracks every asset and kit by barcode and storage location, logs who checked out gear for a ride, flags overdue returns automatically, and monitors expiry dates for consumable medical shelf supplies.',
            'metrics'    => $isEl
                ? [
                    ['val' => 'Barcodes & Labels', 'lbl' => 'Εκτύπωση ετικετών & γρήγορο σκανάρισμα'],
                    ['val' => 'Gear Kits', 'lbl' => 'Ομαδοποίηση σε τσάντες φαρμακείου & κιτ'],
                    ['val' => 'Quick Checkouts', 'lbl' => 'Χρέωση & επιστροφή σε δευτερόλεπτα'],
                    ['val' => 'Shelf Expiry', 'lbl' => 'Έλεγχος ημερομηνίας λήξης αναλωσίμων'],
                ]
                : [
                    ['val' => 'Barcode Labels', 'lbl' => 'Printable barcodes & fast lookup'],
                    ['val' => 'Pack Kits', 'lbl' => 'Group items into dispatchable expedition kits'],
                    ['val' => 'Member Loans', 'lbl' => 'Instant booking & due-date return logs'],
                    ['val' => 'Shelf Audits', 'lbl' => 'Consumable expiry tracking for medical supplies'],
                ],
            'pillars'    => $isEl
                ? [
                    ['icon' => '🏷️', 'title' => 'Barcodes, Κατηγορίες & Αποθήκες', 'desc' => 'Οργανώστε τον εξοπλισμό ανά κατηγορία και τοποθεσία αποθήκης/παραρτήματος, με εκτυπώσιμες ετικέτες barcode (`inventory-label.php`).'],
                    ['icon' => '🤝', 'title' => 'Χρεώσεις Υλικών σε Αναβάτες (`Quick Book`)', 'desc' => 'Χρεώστε ασυρμάτους ή φαρμακεία σε συγκεκριμένο μέλος με προβλεπόμενη ημερομηνία επιστροφής — μηδέν χαμένα αντικείμενα μετά τις βόλτες.'],
                    ['icon' => '🧰', 'title' => 'Έτοιμα Κιτ Εκδρομής (`Inventory Kits`)', 'desc' => 'Συνδυάστε πολλαπλά είδη σε ένα σετ (π.χ. «Τσάντα Ουραγού #1») ώστε να χρεώνεται με ένα κλικ πριν την αναχώρηση.'],
                    ['icon' => '💊', 'title' => 'Έλεγχος Λήξης Αναλωσίμων Ραφιού', 'desc' => 'Ειδική καταγραφή παρτίδων φαρμακείου (γάζες, επίδεσμοι, αντισηπτικά) με αυτόματη ειδοποίηση πριν λήξουν.'],
                ]
                : [
                    ['icon' => '🏷️', 'title' => 'Barcodes, Categories & Locations', 'desc' => 'Organize equipment by category and storage depot, and print scannable barcode labels (`inventory-label.php`) directly from your browser.'],
                    ['icon' => '🤝', 'title' => 'Fast Member Checkouts & Overdue Alerts', 'desc' => 'Log who checked out a club radio, kit, or winch gear with expected return dates — automatic cron emails warn officers if gear goes overdue.'],
                    ['icon' => '🧰', 'title' => 'Multi-Item Expedition Kits', 'desc' => 'Bundle multiple tools, vests, and radios into one Sweeper or Medic Kit (`inventory-kits.php`) for rapid roll-out checkouts.'],
                    ['icon' => '💊', 'title' => 'Medical Shelf & Expiry Monitoring', 'desc' => 'Track consumable shelf items separately with automatic advance alerts before first-aid components expire.'],
                ],
            'workflows'  => $isEl
                ? [
                    '1. Καταχωρείτε τα πάγια της λέσχης (ασυρμάτους, φαρμακεία, γιλέκα) με αυτόματο πρόθεμα barcode (π.χ. EZR-101).',
                    '2. Πριν την εκδρομή, ο Υπεύθυνος Υλικού χρεώνει τα κιτ στους οδηγούς/ουραγούς σε 10 δευτερόλεπτα.',
                    '3. Όταν επιστραφούν, σημειώνεται η παραλαβή και τυχόν ανάγκη συντήρησης/ανεφοδιασμού.',
                    '4. Αν κάποιο υλικό καθυστερήσει ή πλησιάζει λήξη φαρμακείου, αποστέλλεται αυτόματη ειδοποίηση.',
                ]
                : [
                    '1. Officers catalog club assets or bundle expedition kits with printable `EZR` barcode stickers.',
                    '2. Before a tour, Quartermasters book kits out to Lead/Sweeper riders using `inventory-book.php`.',
                    '3. Returned items are checked back in with condition notes; damaged gear moves cleanly to maintenance status.',
                    '4. Scheduled checks alert officers automatically about overdue returns or expiring first-aid supplies.',
                ],
            'faqs'       => $isEl
                ? [
                    ['q' => 'Μπορούμε να εκτυπώσουμε λίστες απογραφής;', 'a' => 'Ναι, παρέχονται έτοιμες εκτυπώσιμες προβολές απογραφής (`inventory-print.php`) και υλικών ραφιού (`inventory-shelf-print.php`).'],
                    ['q' => 'Σε ποια πακέτα περιλαμβάνεται;', 'a' => 'Περιλαμβάνεται έτοιμο στα Chapter Pack και Federation Pack ή ως πρόσθετο σε μικρότερα πακέτα.'],
                ]
                : [
                    ['q' => 'Can we print warehouse audit sheets and barcode labels?', 'a' => 'Yes — dedicated printable asset sheets (`inventory-print.php`), shelf audits, and barcode sticker generators are built in.'],
                    ['q' => 'Which packages already bundle Club Inventory?', 'a' => 'Club Gear & Depot Inventory is included in Chapter and Federation packages, and toggleable as an add-on on Rookie and Cruiser.'],
                ],
        ],
        'domain' => [
            'key'        => 'domain',
            'addon_key'  => 'domain',
            'module_flag'=> 'domain',
            'icon'       => '🌐',
            'hero_img'   => 'assets/images/hero-motorcycle-action.jpg',
            'badge'      => $isEl ? 'ΠΡΟΣΘΕΤΟ ΥΠΟΣΥΣΤΗΜΑ • WHITE-LABEL ΤΑΥΤΟΤΗΤΑ' : 'ADD-ON MODULE • WHITE-LABEL BRANDING',
            'title'      => $isEl ? 'Προσωπικό White-Label Domain Λέσχης' : 'Custom White-Label Club Domain',
            'subtitle'   => $isEl
                ? 'Προσφέρετε στα μέλη σας την πύλη της λέσχης απευθείας στο δικό σας domain (π.χ. members.yourclub.org) αντί για address φακέλου, με πλήρες HTTPS/SSL και custom branding.'
                : 'Serve your entire EasyRide club workspace on your own custom domain (e.g. `members.yourclub.org`) with HTTPS encryption, club crest branding, and zero third-party URLs.',
            'overview'   => $isEl
                ? 'Κάθε νέα λέσχη ξεκινά άμεσα με καθαρή διεύθυνση φακέλου `theeasyride.eu/to-onoma-sas` χωρίς να απαιτείται καμία ρύθμιση DNS. Για μεγάλες λέσχες, παραρτήματα ή εμπορικούς στόλους που θέλουν 100% δική τους ταυτότητα, το White-Label Domain συνδέει το δικό σας domain απευθείας στην ξεχωριστή βάση δεδομένων της λέσχης σας.'
                : 'Every EasyRide club starts live immediately at `theeasyride.eu/your-club` without DNS setup. For established chapters, federations, or commercial tour operators who require 100% own-domain branding, Custom White-Label Domain routes `members.yourclub.org` directly to your dedicated database and club uploads vault.',
            'metrics'    => $isEl
                ? [
                    ['val' => 'Own Domain', 'lbl' => 'Π.χ. app.yourclub.eu ή members.club.gr'],
                    ['val' => 'HTTPS / SSL', 'lbl' => 'Κρυπτογραφημένη σύνδεση για όλους'],
                    ['val' => 'Club Crest', 'lbl' => 'Έμβλημα λέσχης σε οθόνη εισόδου & emails'],
                    ['val' => 'Keep Folder URL', 'lbl' => 'Συμβατό παράλληλα με τη βασική διαδρομή'],
                ]
                : [
                    ['val' => 'Your Domain', 'lbl' => 'Serve login & Ride Mode at `app.yourclub.org`'],
                    ['val' => 'SSL Ready', 'lbl' => 'Encrypted HTTPS transport & session isolation'],
                    ['val' => 'Full Identity', 'lbl' => 'Your logo, club name, and PWA home icon'],
                    ['val' => 'Zero Downtime', 'lbl' => 'Seamless routing via `saas_tenants.custom_domain`'],
                ],
            'pillars'    => $isEl
                ? [
                    ['icon' => '🏷️', 'title' => '100% Επαγγελματική Ταυτότητα Λέσχης', 'desc' => 'Τα μέλη αποθηκεύουν την εφαρμογή PWA στο κινητό τους από το δικό σας domain, με το έμβλημα και το όνομα της λέσχης σας.'],
                    ['icon' => '🔀', 'title' => 'Αυτόματη Αναγνώριση Domain στον Δρομολογητή', 'desc' => 'Ο Multi-Tenant Router της EasyRide ελέγχει αυτόματα το `$_SERVER["HTTP_HOST"]` έναντι του custom domain της λέσχης σας.'],
                    ['icon' => '🔒', 'title' => 'Απομονωμένη Συνεδρία & Ασφάλεια', 'desc' => 'Ξεχωριστό session cookie ανά λέσχη, ασφαλές HTTPS και κλειδωμένα αρχεία μεταφορτώσεων (uploads) αποκλειστικά για το παράρτημά σας.'],
                    ['icon' => '✉️', 'title' => 'Συνεπείς Σύνδεσμοι σε Ειδοποιήσεις', 'desc' => 'Οι προσκλήσεις, τα links εκδρομών και τα emails ανανέωσης παραπέμπουν καθαρά στη διεύθυνση της λέσχης σας.'],
                ]
                : [
                    ['icon' => '🏷️', 'title' => 'True Own-Brand Rider Experience', 'desc' => 'Members bookmark and install the mobile Ride Mode PWA directly under your club’s domain, logo crest, and club title.'],
                    ['icon' => '🔀', 'title' => 'Host-Aware Multi-Tenant Routing', 'desc' => 'EasyRide’s router resolves incoming host headers dynamically to your club’s dedicated database vault with zero extra infrastructure.'],
                    ['icon' => '🔒', 'title' => 'Isolated Cookies & Uploads Security', 'desc' => 'Strict HTTPS framing, isolated per-club session cookies, and private member document/photo storage directories.'],
                    ['icon' => '✉️', 'title' => 'Seamless Compatibility', 'desc' => 'Works hand-in-hand with `theeasyride.eu/{your-slug}` — existing links keep functioning even after enabling your custom domain.'],
                ],
            'workflows'  => $isEl
                ? [
                    '1. Ενεργοποιείτε το Custom White-Label Domain κατά την εγγραφή ή από το Federation Pack.',
                    '2. Προσθέτετε μια εγγραφή DNS (A / CNAME) στον domain registrar σας προς τον server της πλατφόρμας.',
                    '3. Η ομάδα μας συνδέει το SSL πιστοποιητικό και ορίζει το domain στην καρτέλα της λέσχης στο Backoffice.',
                    '4. Τα μέλη σας συνδέονται πλέον απευθείας μέσω `https://app.yourclub.eu`.',
                ]
                : [
                    '1. Select the Custom White-Label Domain add-on (or pick the Federation plan where it is included).',
                    '2. Point an A or CNAME DNS record from `app.yourclub.org` in your domain registrar.',
                    '3. Bind SSL in hosting control and map `custom_domain` cleanly in the platform Backoffice.',
                    '4. Your entire membership logs in directly on your club’s own web address.',
                ],
            'faqs'       => $isEl
                ? [
                    ['q' => 'Ποιο πακέτο το περιλαμβάνει δωρεάν;', 'a' => 'Περιλαμβάνεται αυτόματα στο Federation Pack, ενώ μπορεί να προστεθεί προαιρετικά σε οποιοδήποτε πακέτο.'],
                    ['q' => 'Χρειάζεται να μεταφέρουμε όλο το site της λέσχης;', 'a' => 'Όχι! Μπορείτε να κρατήσετε την κύρια ιστοσελίδα σας στο `yourclub.org` και να συνδέσετε μόνο ένα subdomain όπως `app.yourclub.org` ή `members.yourclub.org`.'],
                ]
                : [
                    ['q' => 'Do we have to move our club’s public website?', 'a' => 'No. Keep your main marketing site wherever it lives (`yourclub.org`) and simply point a subdomain like `members.yourclub.org` to EasyRide.'],
                    ['q' => 'Which package includes Custom Domain?', 'a' => 'Custom White-Label Domain is included in the Federation Pack and available as an add-on for smaller chapters.'],
                ],
        ],
    ];

    return $specs[$key] ?? null;
}
