<?php
/**
 * EasyRide - Internationalization (i18n) Engine
 *
 * Lightweight, pure PHP multi-language system.
 * Default language: English (en)
 * Secondary language: Greek (el)
 * Expansion ready for: German (de), Spanish (es), French (fr), Italian (it)
 */

declare(strict_types=1);

if (!defined('VOLUNTEEROPS')) {
    die('Direct access not permitted');
}

class EasyRideI18n {

    public const DEFAULT_LANG = 'en';

    public const SUPPORTED_LANGUAGES = [
        'en' => [
            'name'        => 'English',
            'native'      => 'English',
            'flag'        => '🇬🇧',
            'locale'      => 'en_US',
            'active'      => true
        ],
        'el' => [
            'name'        => 'Greek',
            'native'      => 'Ελληνικά',
            'flag'        => '🇬🇷',
            'locale'      => 'el_GR',
            'active'      => true
        ],
        'de' => [
            'name'        => 'German',
            'native'      => 'Deutsch',
            'flag'        => '🇩🇪',
            'locale'      => 'de_DE',
            'active'      => false,
            'coming_soon' => true
        ],
        'es' => [
            'name'        => 'Spanish',
            'native'      => 'Español',
            'flag'        => '🇪🇸',
            'locale'      => 'es_ES',
            'active'      => false,
            'coming_soon' => true
        ],
        'fr' => [
            'name'        => 'French',
            'native'      => 'Français',
            'flag'        => '🇫🇷',
            'locale'      => 'fr_FR',
            'active'      => false,
            'coming_soon' => true
        ],
        'it' => [
            'name'        => 'Italian',
            'native'      => 'Italiano',
            'flag'        => '🇮🇹',
            'locale'      => 'it_IT',
            'active'      => false,
            'coming_soon' => true
        ]
    ];

    private static string $currentLang = self::DEFAULT_LANG;
    private static array $translations = [];
    private static array $fallbackTranslations = [];
    private static bool $initialized = false;

    /**
     * Initialize language detection and load dictionary.
     */
    public static function init(): void {
        if (self::$initialized) {
            return;
        }

        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            if (defined('SESSION_NAME')) {
                $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
                session_set_cookie_params([
                    'lifetime' => defined('SESSION_LIFETIME') ? SESSION_LIFETIME : 7200,
                    'path'     => '/',
                    'secure'   => $isSecure,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
                session_name(SESSION_NAME);
            }
            @session_start();
        }

        // 1. Language switch via URL ?lang=xx
        if (isset($_GET['lang'])) {
            $reqLang = strtolower(trim((string)$_GET['lang']));
            if (isset(self::SUPPORTED_LANGUAGES[$reqLang]) && (self::SUPPORTED_LANGUAGES[$reqLang]['active'] ?? false)) {
                self::$currentLang = $reqLang;
                $_SESSION['app_lang'] = $reqLang;

                if (!headers_sent()) {
                    setcookie('app_lang', $reqLang, time() + (86400 * 365), '/', '', false, false);
                }

                // If user logged in, persist to database if column exists
                if (function_exists('isLoggedIn') && isLoggedIn() && function_exists('getCurrentUserId') && function_exists('dbExecute')) {
                    try {
                        dbExecute("UPDATE users SET language = ? WHERE id = ?", [$reqLang, getCurrentUserId()]);
                    } catch (Throwable $e) {
                        // ignore if column doesn't exist yet
                    }
                }

                // Redirect cleanly without ?lang= param if GET request
                if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'GET' && !headers_sent()) {
                    $cleanUrl = self::getCleanUrl();
                    header("Location: {$cleanUrl}");
                    exit;
                }
            }
        }

        // 2. Resolve Active Language Priority: Session -> Cookie -> User DB -> Default (en)
        if (!empty($_SESSION['app_lang']) && isset(self::SUPPORTED_LANGUAGES[$_SESSION['app_lang']])) {
            self::$currentLang = $_SESSION['app_lang'];
        } elseif (!empty($_COOKIE['app_lang']) && isset(self::SUPPORTED_LANGUAGES[$_COOKIE['app_lang']])) {
            self::$currentLang = $_COOKIE['app_lang'];
            $_SESSION['app_lang'] = self::$currentLang;
        } elseif (function_exists('getCurrentUser')) {
            $u = getCurrentUser();
            if (!empty($u['language']) && isset(self::SUPPORTED_LANGUAGES[$u['language']])) {
                self::$currentLang = $u['language'];
                $_SESSION['app_lang'] = self::$currentLang;
            }
        }

        // 3. Load dictionaries
        self::loadDictionary(self::$currentLang);

        // Load fallback (English) if active is different
        if (self::$currentLang !== self::DEFAULT_LANG) {
            self::loadFallback(self::DEFAULT_LANG);
        }

        self::syncGlobalLabels();
        self::$initialized = true;
    }

    /**
     * Refresh runtime global label maps once active language is resolved.
     */
    public static function syncGlobalLabels(): void {
        if (function_exists('getLocalizedRoleLabels')) {
            $GLOBALS['ROLE_LABELS'] = getLocalizedRoleLabels();
        }
        if (function_exists('getLocalizedStatusLabels')) {
            $GLOBALS['STATUS_LABELS'] = getLocalizedStatusLabels();
        }
        if (function_exists('getLocalizedParticipationLabels')) {
            $GLOBALS['PARTICIPATION_LABELS'] = getLocalizedParticipationLabels();
        }
        if (function_exists('getLocalizedMemberTypeLabels')) {
            $GLOBALS['MEMBER_TYPE_LABELS'] = getLocalizedMemberTypeLabels();
        }
    }

    /**
     * Get current active language code.
     */
    public static function getLang(): string {
        if (!self::$initialized) {
            self::init();
        }
        return self::$currentLang;
    }

    /**
     * Load translation file into memory.
     */
    private static function loadDictionary(string $lang): void {
        $file = dirname(__DIR__) . "/languages/{$lang}.php";
        if (is_file($file)) {
            $data = require $file;
            if (is_array($data)) {
                self::$translations = $data;
            }
        }
    }

    /**
     * Load English fallback dictionary.
     */
    private static function loadFallback(string $lang = 'en'): void {
        $file = dirname(__DIR__) . "/languages/{$lang}.php";
        if (is_file($file)) {
            $data = require $file;
            if (is_array($data)) {
                self::$fallbackTranslations = $data;
            }
        }
    }

    /**
     * Translate a key with optional parameter substitution.
     */
    public static function get(string $key, array $params = []): string {
        if (!self::$initialized) {
            self::init();
        }

        // Check active translations
        if (isset(self::$translations[$key])) {
            $text = self::$translations[$key];
        } elseif (isset(self::$fallbackTranslations[$key])) {
            $text = self::$fallbackTranslations[$key];
        } else {
            // Key not found in dictionary, return key itself
            $text = $key;
        }

        // Parameter substitution :param or {param}
        if (!empty($params)) {
            foreach ($params as $pKey => $pVal) {
                $valStr = (string)$pVal;
                $text = str_replace([":{$pKey}", "{{$pKey}}"], $valStr, $text);
            }
        }

        return $text;
    }

    /**
     * Strip ?lang= and &lang= from current URL for clean redirect.
     */
    private static function getCleanUrl(): string {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $parts = parse_url($uri);
        $path = $parts['path'] ?? '/';
        $query = [];
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $query);
            unset($query['lang']);
        }
        return $path . (!empty($query) ? '?' . http_build_query($query) : '');
    }

    /**
     * Render HTML dropdown language switcher for the navigation bar.
     */
    public static function renderSwitcher(string $extraClass = ''): string {
        $curr = self::getLang();
        $currData = self::SUPPORTED_LANGUAGES[$curr] ?? self::SUPPORTED_LANGUAGES['en'];
        $currentUrl = $_SERVER['REQUEST_URI'] ?? '/';
        $separator = (strpos($currentUrl, '?') !== false) ? '&' : '?';
        // Remove existing lang param if any
        $baseUrl = preg_replace('/([?&])lang=[^&]*(&|$)/', '$1', $currentUrl);
        $baseUrl = rtrim($baseUrl, '?&');
        $sep = (strpos($baseUrl, '?') !== false) ? '&' : '?';

        $html = '<div class="dropdown language-switcher ' . htmlspecialchars($extraClass) . '">';
        $html .= '<button class="btn btn-outline-secondary btn-sm dropdown-toggle d-flex align-items-center gap-1" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="' . htmlspecialchars($currData['name']) . '">';
        $html .= '<span>' . $currData['flag'] . '</span> ';
        $html .= '<span class="d-none d-md-inline text-uppercase font-monospace fw-bold" style="font-size:0.75rem;">' . htmlspecialchars($curr) . '</span>';
        $html .= '</button>';
        $html .= '<ul class="dropdown-menu dropdown-menu-end shadow-sm" style="min-width: 170px;">';

        foreach (self::SUPPORTED_LANGUAGES as $code => $info) {
            $isActive = ($code === $curr);
            $isAvailable = ($info['active'] ?? false);

            if ($isAvailable) {
                $link = htmlspecialchars($baseUrl . $sep . 'lang=' . $code);
                $html .= '<li>';
                $html .= '<a class="dropdown-item d-flex align-items-center justify-content-between ' . ($isActive ? 'active' : '') . '" href="' . $link . '">';
                $html .= '<span>' . $info['flag'] . ' ' . htmlspecialchars($info['native']) . '</span>';
                if ($isActive) {
                    $html .= '<i class="bi bi-check2 ms-2"></i>';
                }
                $html .= '</a>';
                $html .= '</li>';
            } else {
                $html .= '<li>';
                $html .= '<span class="dropdown-item disabled d-flex align-items-center justify-content-between text-muted" style="opacity:0.55;">';
                $html .= '<span>' . $info['flag'] . ' ' . htmlspecialchars($info['native']) . '</span>';
                $html .= '<small class="badge bg-dark text-muted" style="font-size:0.65rem;">Soon</small>';
                $html .= '</span>';
                $html .= '</li>';
            }
        }

        $html .= '</ul>';
        $html .= '</div>';

        return $html;
    }
}

/**
 * Global translation helpers
 */
function __(string $key, array $params = []): string {
    return EasyRideI18n::get($key, $params);
}

function _e(string $key, array $params = []): void {
    echo htmlspecialchars(EasyRideI18n::get($key, $params), ENT_QUOTES, 'UTF-8');
}

function app_lang(): string {
    return EasyRideI18n::getLang();
}

function app_languages(): array {
    return EasyRideI18n::SUPPORTED_LANGUAGES;
}

function render_lang_switcher(string $extraClass = ''): string {
    return EasyRideI18n::renderSwitcher($extraClass);
}

if (!function_exists('_t')) {
    /**
     * Inline bilingual helper: returns English by default or Greek when active language is 'el'.
     */
    function _t(string $en, string $el): string {
        return app_lang() === 'el' ? $el : $en;
    }
}

if (!function_exists('localizeSeed')) {
    /**
     * Translates known default seeded database values (EN <-> EL) while leaving custom club entries untouched.
     * Supports both legacy Greek seed rows and current English template schema seed rows.
     */
    function localizeSeed(?string $value, string $domain = 'auto'): string {
        $raw = (string)$value;
        if ($raw === '') {
            return '';
        }
        $trimmed = trim($raw);
        $isEl = (app_lang() === 'el');

        // Canonical dictionary: each entry = [en, el], keyed by all known variants (lowercased UTF-8)
        static $index = null;
        if ($index === null) {
            $pairs = [
                // ── Mission / Ride Types (names + descriptions) ──
                ['Club Ride', 'Βόλτα Λέσχης', ['club ride', 'βόλτα', 'βόλτα λέσχης', 'εθελοντική']],
                ['Multi-Day Tour', 'Πολυήμερη Εκδρομή', ['multi-day tour', 'εκδρομή', 'πολυήμερη εκδρομή', 'υγειονομική']],
                ['Chapter Briefing', 'Ενημέρωση / Συνάντηση', ['chapter briefing', 'συνάντηση', 'ενημέρωση / συνάντηση', 'εκπαιδευτική']],
                ['Support / Escort', 'Υποστήριξη / Συνοδεία', ['support / escort', 'υποστήριξη', 'υποστήριξη / συνοδεία', 'διασωστική']],
                ['Club Event', 'Εκδήλωση Λέσχης', ['club event', 'εκδήλωση', 'εκδήλωση λέσχης']],
                ['Training Ride', 'Εκπαιδευτική Διαδρομή', ['training ride', 'εκπαιδευτική διαδρομή']],

                ['Organized member group ride', 'Οργανωμένη διαδρομή μελών', ['organized member group ride', 'οργανωμένη διαδρομή μελών']],
                ['Long-distance ride or multi-day expedition', 'Μεγαλύτερη διαδρομή ή πολυήμερη εξόρμηση', ['long-distance ride or multi-day expedition', 'μεγαλύτερη διαδρομή ή πολυήμερη εξόρμηση']],
                ['Club meeting or rider safety briefing', 'Συνάντηση λέσχης ή ενημέρωση μελών', ['club meeting or rider safety briefing', 'συνάντηση λέσχης ή ενημέρωση μελών']],
                ['Ride with roadside recovery & coordination support', 'Δράση με ανάγκη συντονισμού και υποστήριξης', ['ride with roadside recovery & coordination support', 'δράση με ανάγκη συντονισμού και υποστήριξης']],
                ['Social gathering, rally presence or partner event', 'Εκδήλωση, παρουσία ή συνεργασία λέσχης', ['social gathering, rally presence or partner event', 'εκδήλωση, παρουσία ή συνεργασία λέσχης']],
                ['Group riding formation & road safety practice', 'Εξάσκηση ομαδικής οδήγησης και road safety', ['group riding formation & road safety practice', 'εξάσκηση ομαδικής οδήγησης και road safety']],

                // ── Departments / Chapters ──
                ['Main Chapter', 'Κεντρικό Τμήμα', ['main chapter', 'κεντρικό τμήμα']],
                ['General club rides and pack operations', 'Γενικές διαδρομές λέσχης και επιχειρήσεις ομάδας', ['general club rides and pack operations', 'γενικές διαδρομές λέσχης και επιχειρήσεις ομάδας']],
                ['Road Team', 'Ομάδα Δρόμου', ['road team', 'ομάδα δρόμου']],
                ['Route planning and Road Captains', 'Σχεδιασμός διαδρομών και Road Captains', ['route planning and road captains', 'σχεδιασμός διαδρομών και road captains']],
                ['Roadside Support', 'Οδική Υποστήριξη', ['roadside support', 'οδική υποστήριξη']],
                ['Mechanical assistance, workshops and support stops', 'Μηχανολογική βοήθεια, συνεργεία και στάσεις υποστήριξης', ['mechanical assistance, workshops and support stops', 'μηχανολογική βοήθεια, συνεργεία και στάσεις υποστήριξης']],
                ['Events & Rallies', 'Εκδηλώσεις & Συναντήσεις', ['events & rallies', 'εκδηλώσεις & συναντήσεις']],
                ['Meetups, rallies and public events', 'Συναντήσεις, rallies και δημόσιες εκδηλώσεις', ['meetups, rallies and public events', 'συναντήσεις, rallies και δημόσιες εκδηλώσεις']],
                ['Athens Road Pack', 'Ομάδα Δρόμου Αθήνας', ['athens road pack', 'ομάδα δρόμου αθήνας']],
                ['Sunday mountain & coastal group rides', 'Κυριακάτικες ορεινές & παραλιακές διαδρομές', ['sunday mountain & coastal group rides']],
                ['Adventure & Overland', 'Περιπέτεια & Overland', ['adventure & overland', 'περιπέτεια & overland']],
                ['Multi-day dual-sport & 4x4 expeditions', 'Πολυήμερες εκδρομές dual-sport & 4x4', ['multi-day dual-sport & 4x4 expeditions']],

                // ── Member Positions ──
                ['Chapter Captain', 'Αρχηγός Ομάδας (Captain)', ['chapter captain', 'αρχηγός ομάδας', 'αρχηγός ομάδας (captain)']],
                ['Club Secretary', 'Γραμματέας Λέσχης', ['club secretary', 'γραμματέας', 'γραμματέας λέσχης']],
                ['Safety Instructor', 'Εκπαιδευτής Ασφαλείας', ['safety instructor', 'εκπαιδευτής', 'εκπαιδευτής ασφαλείας']],
                ['Club Treasurer', 'Ταμίας Λέσχης', ['club treasurer', 'ταμίας', 'ταμίας λέσχης']],

                // ── Skills & Skill Categories ──
                ['First Aid', 'Πρώτες Βοήθειες', ['first aid', 'πρώτες βοήθειες']],
                ['Medical Response', 'Ιατρική Ανταπόκριση', ['medical response', 'ιατρική ανταπόκριση']],
                ['Driving', 'Οδήγηση', ['driving', 'οδήγηση']],
                ['Motorcycle Riding', 'Οδήγηση Μοτοσικλέτας', ['motorcycle riding', 'οδήγηση μοτοσικλέτας']],
                ['Event Planning', 'Οργάνωση Εκδηλώσεων', ['event planning', 'οργάνωση εκδηλώσεων']],
                ['Crisis Coordination', 'Συντονισμός Κρίσεων', ['crisis coordination', 'συντονισμός κρίσεων']],
                ['Communications', 'Επικοινωνίες', ['communications', 'επικοινωνίες']],
                ['Foreign Languages', 'Ξένες Γλώσσες', ['foreign languages', 'ξένες γλώσσες']],
                ['Photography', 'Φωτογραφία', ['photography', 'φωτογραφία']],
                ['IT & Navigation', 'Πληροφορική & Πλοήγηση', ['it & navigation', 'πληροφορική & πλοήγηση']],
                ['Health', 'Υγεία', ['health', 'υγεία']],
                ['Transport', 'Μεταφορές & Οδήγηση', ['transport', 'μεταφορές & οδήγηση', 'μεταφορές']],
                ['Operations', 'Επιχειρήσεις', ['operations', 'επιχειρήσεις']],
                ['General', 'Γενικά', ['general', 'γενικά']],
                ['Technical', 'Τεχνικά', ['technical', 'τεχνικά']],

                // ── Certificate Types ──
                ['First Aid (BLS)', 'Πρώτες Βοήθειες (BLS)', ['first aid (bls)', 'πρώτες βοήθειες (bls)']],
                ['Basic Life Support First-Aid Certification', 'Πιστοποίηση Βασικής Υποστήριξης Ζωής & Πρώτων Βοηθειών', ['basic life support first-aid certification']],
                ['Basic Life Support & Automated External Defibrillator', 'Βασική Υποστήριξη Ζωής & Αυτόματος Εξωτερικός Απινιδωτής', ['basic life support & automated external defibrillator']],
                ['Driving / Motorcycle License', 'Δίπλωμα Οδήγησης / Μοτοσικλέτας', ['driving / motorcycle license', 'δίπλωμα οδήγησης', 'δίπλωμα οδήγησης / μοτοσικλέτας']],
                ['Valid motorcycle / motor vehicle license', 'Έγκυρο δίπλωμα οδήγησης μοτοσικλέτας / οχήματος', ['valid motorcycle / motor vehicle license']],
                ['Prehospital Trauma Life Support', 'Προνοσοκομειακή Υποστήριξη Τραύματος', ['prehospital trauma life support']],

                // ── Inventory Categories & Locations ──
                ['First-Aid Kits', 'Φαρμακεία', ['first-aid kits', 'φαρμακεία']],
                ['Medical Equipment', 'Ιατρικός Εξοπλισμός', ['medical equipment', 'ιατρικός εξοπλισμός']],
                ['Tents & Gear', 'Σκηνές & Εξοπλισμός', ['tents & gear', 'σκηνές & εξοπλισμός']],
                ['Training Gear', 'Εκπαιδευτικό Υλικό', ['training gear', 'εκπαιδευτικό υλικό']],
                ['Intercom Radios', 'Ασύρματοι Ενδοεπικοινωνίας', ['intercom radios', 'ασύρματοι', 'ασύρματοι ενδοεπικοινωνίας']],
                ['Support Vehicles', 'Οχήματα Υποστήριξης', ['support vehicles', 'οχήματα', 'οχήματα υποστήριξης']],
                ['Main Depot', 'Κεντρική Αποθήκη', ['main depot', 'κεντρική αποθήκη']],
                ['Primary club equipment depot', 'Κύρια αποθήκη εξοπλισμού λέσχης', ['primary club equipment depot']],
                ['Mobile Rig Storage', 'Κινητή Μονάδα Υποστήριξης', ['mobile rig storage', 'κινητή μονάδα', 'κινητή μονάδα υποστήριξης']],
                ['Onboard support vehicle storage', 'Αποθήκευση οχήματος υποστήριξης', ['onboard support vehicle storage']],
                ['HQ Office', 'Γραφεία Λέσχης', ['hq office', 'γραφείο', 'γραφεία λέσχης']],
                ['Clubhouse & administration office', 'Εντευκτήριο & γραφείο διοίκησης', ['clubhouse & administration office']],

                // ── Achievements ──
                ['First Ride Stage', 'Πρώτο Σκέλος Διαδρομής', ['first ride stage', 'πρώτη βάρδια']],
                ['Complete your first ride stage', 'Ολοκληρώστε το πρώτο σας σκέλος διαδρομής', ['complete your first ride stage']],
                ['First Club Ride', 'Πρώτη Βόλτα Λέσχης', ['first club ride', 'πρώτη αποστολή']],
                ['Complete your first club ride', 'Ολοκληρώστε την πρώτη σας διαδρομή λέσχης', ['complete your first club ride']],
                ['5 Ride Stages', '5 Σκέλη Διαδρομών', ['5 ride stages']],
                ['Complete 5 ride stages', 'Ολοκληρώστε 5 σκέλη διαδρομών', ['complete 5 ride stages']],
                ['10 Ride Stages', '10 Σκέλη Διαδρομών', ['10 ride stages']],
                ['Complete 10 ride stages', 'Ολοκληρώστε 10 σκέλη διαδρομών', ['complete 10 ride stages']],
                ['25 Ride Stages', '25 Σκέλη Διαδρομών', ['25 ride stages']],
                ['Complete 25 ride stages', 'Ολοκληρώστε 25 σκέλη διαδρομών', ['complete 25 ride stages']],
                ['50 Ride Stages', '50 Σκέλη Διαδρομών', ['50 ride stages']],
                ['Complete 50 ride stages', 'Ολοκληρώστε 50 σκέλη διαδρομών', ['complete 50 ride stages']],
                ['100 Ride Stages', '100 Σκέλη Διαδρομών', ['100 ride stages']],
                ['Complete 100 ride stages', 'Ολοκληρώστε 100 σκέλη διαδρομών', ['complete 100 ride stages']],
                ['3 Club Rides', '3 Βόλτες Λέσχης', ['3 club rides']],
                ['Complete 3 club rides', 'Ολοκληρώστε 3 βόλτες λέσχης', ['complete 3 club rides']],
                ['10 Club Rides', '10 Βόλτες Λέσχης', ['10 club rides']],
                ['Complete 10 club rides', 'Ολοκληρώστε 10 βόλτες λέσχης', ['complete 10 club rides']],
                ['25 Club Rides', '25 Βόλτες Λέσχης', ['25 club rides']],
                ['Complete 25 club rides', 'Ολοκληρώστε 25 βόλτες λέσχης', ['complete 25 club rides']],
                ['50 Club Rides', '50 Βόλτες Λέσχης', ['50 club rides']],
                ['Complete 50 club rides', 'Ολοκληρώστε 50 βόλτες λέσχης', ['complete 50 club rides']],
                ['10 Saddle Hours', '10 Ώρες Σέλας', ['10 saddle hours']],
                ['50 Saddle Hours', '50 Ώρες Σέλας', ['50 saddle hours']],
                ['100 Saddle Hours', '100 Ώρες Σέλας', ['100 saddle hours']],
                ['250 Saddle Hours', '250 Ώρες Σέλας', ['250 saddle hours']],
                ['500 Saddle Hours', '500 Ώρες Σέλας', ['500 saddle hours']],
                ['1000 Saddle Hours', '1000 Ώρες Σέλας', ['1000 saddle hours']],
                ['Log 10 hours on club rides & events', 'Καταγράψτε 10 ώρες σε διαδρομές & εκδηλώσεις', ['log 10 hours on club rides & events']],
                ['Log 50 hours on club rides & events', 'Καταγράψτε 50 ώρες σε διαδρομές & εκδηλώσεις', ['log 50 hours on club rides & events']],
                ['Log 100 hours on club rides & events', 'Καταγράψτε 100 ώρες σε διαδρομές & εκδηλώσεις', ['log 100 hours on club rides & events']],
                ['Log 250 hours on club rides & events', 'Καταγράψτε 250 ώρες σε διαδρομές & εκδηλώσεις', ['log 250 hours on club rides & events']],
                ['Log 500 hours on club rides & events', 'Καταγράψτε 500 ώρες σε διαδρομές & εκδηλώσεις', ['log 500 hours on club rides & events']],
                ['Log 1000 hours on club rides & events', 'Καταγράψτε 1000 ώρες σε διαδρομές & εκδηλώσεις', ['log 1000 hours on club rides & events']],
                ['100 Points', '100 Πόντοι', ['100 points']],
                ['500 Points', '500 Πόντοι', ['500 points']],
                ['1000 Points', '1000 Πόντοι', ['1000 points']],
                ['2000 Points', '2000 Πόντοι', ['2000 points']],
                ['5000 Points', '5000 Πόντοι', ['5000 points']],
                ['Earn 100 rider points', 'Κερδίστε 100 πόντους αναβάτη', ['earn 100 rider points']],
                ['Earn 500 rider points', 'Κερδίστε 500 πόντους αναβάτη', ['earn 500 rider points']],
                ['Earn 1000 rider points', 'Κερδίστε 1000 πόντους αναβάτη', ['earn 1000 rider points']],
                ['Earn 2000 rider points', 'Κερδίστε 2000 πόντους αναβάτη', ['earn 2000 rider points']],
                ['Earn 5000 rider points', 'Κερδίστε 5000 πόντους αναβάτη', ['earn 5000 rider points']],
                ['Weekend Warrior', 'Αναβάτης Σαββατοκύριακου', ['weekend warrior']],
                ['Complete 10 weekend ride stages', 'Ολοκληρώστε 10 διαδρομές Σαββατοκύριακου', ['complete 10 weekend ride stages']],
                ['Night Rider', 'Νυχτερινός Αναβάτης', ['night rider']],
                ['Complete 10 night ride stages', 'Ολοκληρώστε 10 νυχτερινές διαδρομές', ['complete 10 night ride stages']],
                ['Dawn Patrol', 'Πρωινή Περίπολος', ['dawn patrol']],
                ['Complete 5 stages departing before 08:00', 'Ολοκληρώστε 5 διαδρομές με αναχώρηση πριν τις 08:00', ['complete 5 stages departing before 08:00']],
                ['Dedicated Rider', 'Αφοσιωμένος Αναβάτης', ['dedicated rider']],
                ['Participate across 5+ different months', 'Συμμετάσχετε σε 5+ διαφορετικούς μήνες', ['participate across 5+ different months']],
                ['Loyal Member', 'Πιστό Μέλος', ['loyal member']],
                ['Active club member for 1+ year', 'Ενεργό μέλος λέσχης για 1+ έτος', ['active club member for 1+ year']],
                ['Veteran Road Rider', 'Βετεράνος Δρόμου', ['veteran road rider']],
                ['Complete 250+ hours and 50+ club rides', 'Ολοκληρώστε 250+ ώρες και 50+ διαδρομές λέσχης', ['complete 250+ hours and 50+ club rides']],
                ['500 Kilometers', '500 Χιλιόμετρα', ['500 kilometers']],
                ['1000 Kilometers', '1000 Χιλιόμετρα', ['1000 kilometers']],
                ['2500 Kilometers', '2500 Χιλιόμετρα', ['2500 kilometers']],
                ['5000 Kilometers', '5000 Χιλιόμετρα', ['5000 kilometers']],
                ['10000 Kilometers', '10000 Χιλιόμετρα', ['10000 kilometers']],
                ['Cover 500 km on organized club rides', 'Καλύψτε 500 χλμ σε οργανωμένες διαδρομές', ['cover 500 km on organized club rides']],
                ['Cover 1000 km on organized club rides', 'Καλύψτε 1000 χλμ σε οργανωμένες διαδρομές', ['cover 1000 km on organized club rides']],
                ['Cover 2500 km on organized club rides', 'Καλύψτε 2500 χλμ σε οργανωμένες διαδρομές', ['cover 2500 km on organized club rides']],
                ['Cover 5000 km on organized club rides', 'Καλύψτε 5000 χλμ σε οργανωμένες διαδρομές', ['cover 5000 km on organized club rides']],
                ['Cover 10000 km on organized club rides', 'Καλύψτε 10000 χλμ σε οργανωμένες διαδρομές', ['cover 10000 km on organized club rides']],

                // ── Notification Settings ──
                ['New Club Ride', 'Νέα Διαδρομή Λέσχης', ['new club ride', 'νέα αποστολή', 'νέα διαδρομή λέσχης']],
                ['When a new club ride is published', 'Όταν δημοσιεύεται νέα διαδρομή λέσχης', ['when a new club ride is published', 'όταν δημιουργείται νέα αποστολή']],
                ['Participation Approved', 'Έγκριση Συμμετοχής', ['participation approved', 'έγκριση συμμετοχής']],
                ['When a member ride request is approved', 'Όταν εγκρίνεται αίτηση συμμετοχής μέλους', ['when a member ride request is approved']],
                ['Participation Declined', 'Απόρριψη Συμμετοχής', ['participation declined', 'απόρριψη συμμετοχής']],
                ['When a member ride request is declined', 'Όταν απορρίπτεται αίτηση συμμετοχής μέλους', ['when a member ride request is declined']],
                ['Stage Reminder', 'Υπενθύμιση Σκέλους', ['stage reminder', 'υπενθύμιση βάρδιας']],
                ['One day before ride departure', 'Μία ημέρα πριν την αναχώρηση', ['one day before ride departure']],
                ['Ride Canceled', 'Ακύρωση Διαδρομής', ['ride canceled', 'ακύρωση αποστολής']],
                ['When a scheduled ride is canceled', 'Όταν ακυρώνεται προγραμματισμένη διαδρομή', ['when a scheduled ride is canceled']],
                ['Stage Canceled', 'Ακύρωση Σκέλους', ['stage canceled', 'ακύρωση βάρδιας']],
                ['When a ride stage is canceled', 'Όταν ακυρώνεται ένα σκέλος διαδρομής', ['when a ride stage is canceled']],
                ['Points Earned', 'Κέρδος Πόντων', ['points earned', 'κέρδος πόντων']],
                ['When a rider earns reward points', 'Όταν ένα μέλος κερδίζει πόντους', ['when a rider earns reward points', 'όταν το μέλος κερδίζει πόντους']],
                ['Welcome', 'Καλωσόρισμα', ['welcome', 'καλωσόρισμα']],
                ['After a new member account is registered', 'Μετά την εγγραφή νέου μέλους', ['after a new member account is registered', 'όταν γίνεται νέος χρήστης']],
                ['Added by Officer', 'Προσθήκη από Διαχειριστή', ['added by officer', 'προσθήκη από διαχειριστή']],
                ['When an officer assigns a member directly to a ride stage', 'Όταν διαχειριστής προσθέτει μέλος απευθείας σε σκέλος', ['when an officer assigns a member directly to a ride stage', 'όταν ο διαχειριστής προσθέτει μέλος απευθείας σε βάρδια']],
                ['Certificate Expiry Reminder', 'Υπενθύμιση Λήξης Πιστοποιητικού', ['certificate expiry reminder']],
                ['When a member safety certificate is nearing expiration', 'Όταν πιστοποιητικό μέλους πλησιάζει τη λήξη', ['when a member safety certificate is nearing expiration']],
                ['Task Assigned', 'Ανάθεση Εργασίας', ['task assigned', 'ανάθεση εργασίας']],
                ['When a club task is assigned to a member', 'Όταν ανατίθεται εργασία σε μέλος', ['when a club task is assigned to a member']],
                ['Task Comment', 'Σχόλιο σε Εργασία', ['task comment', 'σχόλιο σε εργασία']],
                ['When a new comment is posted on a task', 'Όταν προστίθεται νέο σχόλιο σε εργασία', ['when a new comment is posted on a task']],
                ['Task Deadline Reminder', 'Υπενθύμιση Προθεσμίας Εργασίας', ['task deadline reminder']],
                ['When a task deadline is within 24 hours', 'Όταν η προθεσμία εργασίας είναι εντός 24 ωρών', ['when a task deadline is within 24 hours']],
                ['Task Status Changed', 'Αλλαγή Κατάστασης Εργασίας', ['task status changed']],
                ['When a task status changes', 'Όταν αλλάζει η κατάσταση μιας εργασίας', ['when a task status changes']],
                ['Subtask Completed', 'Ολοκλήρωση Υποεργασίας', ['subtask completed']],
                ['When a task checklist item is completed', 'Όταν ολοκληρώνεται υποεργασία', ['when a task checklist item is completed']],
                ['Ride Needs Riders', 'Διαδρομή Χρειάζεται Αναβάτες', ['ride needs riders', 'αποστολή χρειάζεται μέλη']],
                ['When an upcoming ride still needs additional participants', 'Όταν επερχόμενη διαδρομή χρειάζεται επιπλέον συμμετοχές', ['when an upcoming ride still needs additional participants']],
                ['Medical Shelf Expiry Notice', 'Ειδοποίηση Λήξης Ειδών', ['medical shelf expiry notice']],
                ['When stocked medical shelf items are expiring soon', 'Όταν αποθέματα ραφιού λήγουν σύντομα', ['when stocked medical shelf items are expiring soon']],
                ['Overdue Gear Checkout', 'Εκπρόθεσμη Επιστροφή Υλικού', ['overdue gear checkout']],
                ['When checked-out club equipment passes its return due date', 'Όταν εξοπλισμός ξεπερνά την ημερομηνία επιστροφής', ['when checked-out club equipment passes its return due date']],
                ['Ride Reminder', 'Υπενθύμιση Διαδρομής', ['ride reminder']],
                ['When an officer sends an open-ride reminder', 'Όταν διαχειριστής στέλνει υπενθύμιση ανοιχτής διαδρομής', ['when an officer sends an open-ride reminder']],
                ['New Feedback Report (Admin)', 'Νέα Αναφορά / Παράπονο (Admin)', ['new feedback report (admin)', 'νέο παράπονο (admin)']],
                ['Notifies officers when a new member report is submitted', 'Ειδοποιεί τους διαχειριστές για νέα αναφορά μέλους', ['notifies officers when a new member report is submitted']],
                ['Feedback Response', 'Απάντηση σε Αναφορά', ['feedback response', 'απάντηση παραπόνου']],
                ['Notifies the member when an officer replies to their report', 'Ειδοποιεί το μέλος για απάντηση διαχειριστή', ['notifies the member when an officer replies to their report']],
                ['Stage Swap Requested', 'Αίτημα Αντικατάστασης Σκέλους', ['stage swap requested']],
                ['When a member requests to swap a ride stage', 'Όταν μέλος ζητά αντικατάσταση σε σκέλος διαδρομής', ['when a member requests to swap a ride stage']],
                ['Stage Swap Accepted', 'Αποδοχή Αντικατάστασης', ['stage swap accepted']],
                ['When the replacement member accepts the swap request', 'Όταν ο αντικαταστάτης αποδέχεται το αίτημα', ['when the replacement member accepts the swap request']],
                ['Stage Swap Approved', 'Έγκριση Αντικατάστασης', ['stage swap approved']],
                ['When an officer approves a stage swap', 'Όταν διαχειριστής εγκρίνει την αντικατάσταση', ['when an officer approves a stage swap']],

                // ── Training Categories (common Greek/English seed rows) ──
                ['Rescue', 'Διάσωση', ['rescue', 'διάσωση']],
                ['Rescue and extraction techniques', 'Τεχνικές διάσωσης και απεγκλωβισμού', ['τεχνικές διάσωσης και απεγκλωβισμού']],
                ['Road Safety', 'Οδική Ασφάλεια', ['road safety', 'οδική ασφάλεια']],
            ];

            $index = [];
            foreach ($pairs as $entry) {
                [$enVal, $elVal, $aliases] = $entry;
                $pair = ['en' => $enVal, 'el' => $elVal];
                $index[mb_strtolower($enVal, 'UTF-8')] = $pair;
                $index[mb_strtolower($elVal, 'UTF-8')] = $pair;
                foreach ($aliases as $al) {
                    $index[mb_strtolower($al, 'UTF-8')] = $pair;
                }
            }
        }

        $key = mb_strtolower($trimmed, 'UTF-8');
        if (isset($index[$key])) {
            return $isEl ? $index[$key]['el'] : $index[$key]['en'];
        }
        return $raw;
    }
}

// Auto-initialize when file is included
EasyRideI18n::init();
