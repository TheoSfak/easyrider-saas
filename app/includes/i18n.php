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

        self::$initialized = true;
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

// Auto-initialize when file is included
EasyRideI18n::init();
