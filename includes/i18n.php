<?php
/**
 * EasyRide Clubs SaaS — Lightweight Pure PHP i18n Engine
 * Defaults to English ('en') with instant Greek ('el') toggle
 */

class EasyRideSiteI18n {
    public const DEFAULT_LANG = 'en';

    public const SUPPORTED_LANGUAGES = [
        'en' => [
            'code'   => 'en',
            'name'   => 'English',
            'native' => 'English',
            'flag'   => '🇬🇧',
            'active' => true,
        ],
        'el' => [
            'code'   => 'el',
            'name'   => 'Greek',
            'native' => 'Ελληνικά',
            'flag'   => '🇬🇷',
            'active' => true,
        ],
        'de' => [
            'code'   => 'de',
            'name'   => 'German',
            'native' => 'Deutsch',
            'flag'   => '🇩🇪',
            'active' => false,
        ],
        'es' => [
            'code'   => 'es',
            'name'   => 'Spanish',
            'native' => 'Español',
            'flag'   => '🇪🇸',
            'active' => false,
        ],
        'fr' => [
            'code'   => 'fr',
            'name'   => 'French',
            'native' => 'Français',
            'flag'   => '🇫🇷',
            'active' => false,
        ],
        'it' => [
            'code'   => 'it',
            'name'   => 'Italian',
            'native' => 'Italiano',
            'flag'   => '🇮🇹',
            'active' => false,
        ],
    ];

    private static string $currentLang = self::DEFAULT_LANG;
    private static array $translations = [];
    private static array $fallbackTranslations = [];
    private static bool $initialized = false;

    public static function init(): void {
        if (self::$initialized) {
            return;
        }

        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }

        // 1. Language switch via URL ?lang=xx
        if (isset($_GET['lang'])) {
            $reqLang = strtolower(trim((string)$_GET['lang']));
            if (isset(self::SUPPORTED_LANGUAGES[$reqLang]) && (self::SUPPORTED_LANGUAGES[$reqLang]['active'] ?? false)) {
                self::$currentLang = $reqLang;
                $_SESSION['site_lang'] = $reqLang;

                if (!headers_sent()) {
                    setcookie('site_lang', $reqLang, time() + (86400 * 365), '/', '', false, false);
                }

                // Redirect cleanly without ?lang= param if GET request
                if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'GET' && !headers_sent()) {
                    $cleanUrl = self::getCleanUrl();
                    header("Location: {$cleanUrl}");
                    exit;
                }
            }
        }

        // 2. Resolve Active Language: Session -> Cookie -> Default ('en')
        if (!empty($_SESSION['site_lang']) && isset(self::SUPPORTED_LANGUAGES[$_SESSION['site_lang']])) {
            self::$currentLang = $_SESSION['site_lang'];
        } elseif (!empty($_COOKIE['site_lang']) && isset(self::SUPPORTED_LANGUAGES[$_COOKIE['site_lang']])) {
            self::$currentLang = $_COOKIE['site_lang'];
            $_SESSION['site_lang'] = self::$currentLang;
        } else {
            self::$currentLang = self::DEFAULT_LANG;
        }

        // 3. Load dictionaries
        self::loadDictionary(self::$currentLang);

        if (self::$currentLang !== self::DEFAULT_LANG) {
            self::loadFallback(self::DEFAULT_LANG);
        }

        self::$initialized = true;
    }

    public static function getLang(): string {
        if (!self::$initialized) {
            self::init();
        }
        return self::$currentLang;
    }

    private static function loadDictionary(string $lang): void {
        $file = dirname(__DIR__) . "/languages/{$lang}.php";
        if (is_file($file)) {
            $data = require $file;
            if (is_array($data)) {
                self::$translations = $data;
            }
        }
    }

    private static function loadFallback(string $lang): void {
        $file = dirname(__DIR__) . "/languages/{$lang}.php";
        if (is_file($file)) {
            $data = require $file;
            if (is_array($data)) {
                self::$fallbackTranslations = $data;
            }
        }
    }

    public static function translate(string $key, array $params = []): string {
        if (!self::$initialized) {
            self::init();
        }

        $text = self::$translations[$key]
            ?? self::$fallbackTranslations[$key]
            ?? $key;

        if (!empty($params)) {
            foreach ($params as $k => $v) {
                $text = str_replace([":{$k}", "{" . $k . "}"], (string)$v, $text);
            }
        }

        return $text;
    }

    public static function renderSwitcher(string $extraClass = ''): string {
        $current = self::getLang();
        $curData = self::SUPPORTED_LANGUAGES[$current] ?? self::SUPPORTED_LANGUAGES[self::DEFAULT_LANG];

        $html = '<div class="site-lang-dropdown ' . htmlspecialchars($extraClass) . '">';
        $html .= '<button type="button" class="site-lang-btn" id="siteLangToggle" aria-expanded="false" title="' . htmlspecialchars($curData['name']) . '">';
        $html .= '<span>' . $curData['flag'] . '</span> ';
        $html .= '<span class="site-lang-code">' . strtoupper($curData['code']) . '</span>';
        $html .= '<span class="site-lang-caret">▾</span>';
        $html .= '</button>';

        $html .= '<div class="site-lang-menu" id="siteLangMenu">';
        foreach (self::SUPPORTED_LANGUAGES as $code => $info) {
            if ($info['active']) {
                $isActive = ($code === $current);
                $url = self::getSwitchUrl($code);
                $activeClass = $isActive ? ' active' : '';
                $checkIcon = $isActive ? ' <span class="site-lang-check">✓</span>' : '';
                $html .= '<a href="' . htmlspecialchars($url) . '" class="site-lang-item' . $activeClass . '">';
                $html .= '<span>' . $info['flag'] . ' ' . htmlspecialchars($info['native']) . '</span>';
                $html .= $checkIcon;
                $html .= '</a>';
            } else {
                $html .= '<div class="site-lang-item disabled">';
                $html .= '<span>' . $info['flag'] . ' ' . htmlspecialchars($info['native']) . '</span>';
                $html .= '<span class="site-lang-soon">Soon</span>';
                $html .= '</div>';
            }
        }
        $html .= '</div>';
        $html .= '</div>';

        return $html;
    }

    private static function getCleanUrl(): string {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $parsed = parse_url($uri);
        $path = $parsed['path'] ?? '/';
        $query = [];
        if (!empty($parsed['query'])) {
            parse_str($parsed['query'], $query);
            unset($query['lang']);
        }
        return !empty($query) ? $path . '?' . http_build_query($query) : $path;
    }

    private static function getSwitchUrl(string $lang): string {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $parsed = parse_url($uri);
        $path = $parsed['path'] ?? '/';
        $query = [];
        if (!empty($parsed['query'])) {
            parse_str($parsed['query'], $query);
        }
        $query['lang'] = $lang;
        return $path . '?' . http_build_query($query);
    }
}

if (!function_exists('__')) {
    function __(string $key, array $params = []): string {
        return EasyRideSiteI18n::translate($key, $params);
    }
}

if (!function_exists('_e')) {
    function _e(string $key, array $params = []): void {
        echo EasyRideSiteI18n::translate($key, $params);
    }
}

if (!function_exists('site_lang')) {
    function site_lang(): string {
        return EasyRideSiteI18n::getLang();
    }
}

if (!function_exists('render_site_lang_switcher')) {
    function render_site_lang_switcher(string $extraClass = ''): string {
        return EasyRideSiteI18n::renderSwitcher($extraClass);
    }
}

// Auto-initialize when included
EasyRideSiteI18n::init();
