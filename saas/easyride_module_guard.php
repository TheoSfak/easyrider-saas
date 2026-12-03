<?php
/**
 * EasyRide Clubs SaaS — Modular Licensing & Feature Guard Helper
 *
 * Include this file in EasyRide core (e.g. includes/bootstrap.php or includes/functions.php):
 *   require_once __DIR__ . '/../saas/easyride_module_guard.php';
 */

declare(strict_types=1);

/**
 * Helper: resolves whether the active UI language is Greek ('el') across either Portal or App context.
 */
function easyride_guard_is_el(): bool {
    if (function_exists('app_lang')) {
        return app_lang() === 'el';
    }
    if (function_exists('site_lang')) {
        return site_lang() === 'el';
    }
    $lang = strtolower(trim((string)($_GET['lang'] ?? $_SESSION['app_lang'] ?? $_COOKIE['app_lang'] ?? $_SESSION['site_lang'] ?? $_COOKIE['site_lang'] ?? 'en')));
    return $lang === 'el';
}

/**
 * Checks if a specific SaaS module is active for the current tenant.
 *
 * Available modules:
 *   - 'core'        : Basic Roster, Calendar & Static GPX Route Planning (Always enabled)
 *   - 'live_radar'  : Real-time Sweeper/Buddy GPS Telemetry & Android Companion App
 *   - 'academy'     : Rider Academy, Safety Quizzes, Exams & Certificates
 *   - 'treasury'    : Club Dues Billing, IRIS QR bank payments & Automated PDF Receipts
 *   - 'inventory'   : Club Gear, Radios, Vests & Shelf Barcodes
 *   - 'domain'      : Custom White-Label Domain
 */
function easyride_has_module(string $module): bool {
    // In local dev/standalone mode, default to true
    if (!defined('EASYRIDE_SAAS_TENANT')) {
        return true;
    }

    $activeModules = $GLOBALS['EASYRIDE_TENANT_CONFIG']['modules'] ?? ['core'];
    if ($module === 'live_radar' || $module === 'radar') {
        return in_array('live_radar', $activeModules, true) || in_array('radar', $activeModules, true);
    }
    return in_array($module, $activeModules, true);
}

/**
 * Returns the maximum concurrent Live GPS Radar rider slots allowed by the tenant's GPS tier.
 * In standalone/dev mode, returns 0 (unlimited).
 */
function easyride_max_radar_riders(): int {
    if (!defined('EASYRIDE_SAAS_TENANT')) {
        return 0;
    }
    if (!easyride_has_module('live_radar')) {
        return 0;
    }
    return max(0, (int)($GLOBALS['EASYRIDE_TENANT_CONFIG']['max_radar_riders'] ?? 0));
}

/**
 * Checks whether adding or activating active non-guest members would exceed the tenant's plan limit.
 * Deactivated (`is_active = 0`) and soft-deleted (`deleted_at IS NOT NULL`) members are excluded.
 * Returns null if allowed, or an actionable error message if the quota is reached.
 */
function easyride_member_limit_error(?PDO $pdo = null, int $addingCount = 1): ?string {
    if (!defined('EASYRIDE_SAAS_TENANT')) {
        return null;
    }
    $maxMembers = (int)($GLOBALS['EASYRIDE_TENANT_CONFIG']['max_members'] ?? 0);
    if ($maxMembers <= 0 || $addingCount <= 0) {
        return null;
    }
    $db = $pdo ?? ($GLOBALS['pdo'] ?? null);
    if (!$db instanceof PDO) {
        return null;
    }
    $currentCount = (int)$db->query(
        "SELECT COUNT(*) FROM `users` WHERE `is_active` = 1 AND `deleted_at` IS NULL AND COALESCE(`is_guest`, 0) = 0"
    )->fetchColumn();
    if (($currentCount + $addingCount) > $maxMembers) {
        $slug = $GLOBALS['EASYRIDE_TENANT_CONFIG']['slug'] ?? '';
        $billingHint = ($slug !== '' && function_exists('saas_club_href'))
            ? saas_club_href($slug, 'billing')
            : '';
        if (easyride_guard_is_el()) {
            return "Το όριο ενεργών μελών του πακέτου σας ({$currentCount}/{$maxMembers}) έχει συμπληρωθεί. Απενεργοποιήστε ανενεργά μέλη ή αναβαθμίστε το πακέτο σας"
                . ($billingHint ? " ({$billingHint})" : "") . ".";
        }
        return "Your plan's active member limit ({$currentCount}/{$maxMembers}) has been reached. Deactivate inactive members or upgrade your plan"
            . ($billingHint ? " ({$billingHint})" : "") . ".";
    }
    return null;
}

/**
 * Guard function to protect a page. If the module is not active,
 * halts execution or renders an elegant upgrade prompt.
 */
function easyride_require_module(string $module, string $moduleTitle = '', string $upgradeUrl = ''): void {
    if (easyride_has_module($module)) {
        return;
    }

    if ($upgradeUrl === '') {
        $slug = $GLOBALS['EASYRIDE_TENANT_CONFIG']['slug'] ?? '';
        $upgradeUrl = ($slug !== '' && function_exists('saas_club_href'))
            ? saas_club_href($slug, 'billing')
            : ((function_exists('saas_base_path') ? saas_base_path() : '') . '/saas/club_billing.php');
    }

    $title = $moduleTitle ?: ucfirst(str_replace('_', ' ', $module));
    $isEl  = easyride_guard_is_el();
    $descEnMap = [
        'live_radar' => 'Activate this add-on to unlock live formation tracking, GPS radar, and high-frequency telemetry for your club rides.',
        'academy'    => 'Activate this add-on to unlock Rider Safety Academy courses, training quizzes, exams, and rider safety certificates.',
        'treasury'   => 'Activate this add-on to unlock Club Treasury, automated member dues tracking, IRIS requests, and PDF receipts.',
        'inventory'  => 'Activate this add-on to unlock Gear & Patch Depot inventory, barcode checkouts, kits, and depot locations.',
        'domain'     => 'Activate this add-on to unlock custom white-label club domain routing with automated SSL.',
    ];
    $descElMap = [
        'live_radar' => 'Ενεργοποιήστε αυτό το πρόσθετο για να ξεκλειδώσετε το Live GPS Radar, την παρακολούθηση κομβόι και την τηλεμετρία διαδρομών.',
        'academy'    => 'Ενεργοποιήστε αυτό το πρόσθετο για να ξεκλειδώσετε την Ακαδημία Αναβατών, τα εκπαιδευτικά υλικά, τα τεστ και τα πιστοποιητικά.',
        'treasury'   => 'Ενεργοποιήστε αυτό το πρόσθετο για να ξεκλειδώσετε το Ταμείο Λέσχης, τις ετήσιες συνδρομές μελών, το IRIS και τις αποδείξεις.',
        'inventory'  => 'Ενεργοποιήστε αυτό το πρόσθετο για να ξεκλειδώσετε την Αποθήκη Εξοπλισμού, τα σετ (kits), τα barcodes και τις χρεώσεις υλικού.',
        'domain'     => 'Ενεργοποιήστε αυτό το πρόσθετο για να συνδέσετε το δικό σας custom white-label domain με αυτόματο SSL.',
    ];
    $canonicalMod = ($module === 'radar') ? 'live_radar' : $module;
    $descEn = $descEnMap[$canonicalMod] ?? 'Activate this add-on in your Club Billing Portal to unlock these specialized club tools.';
    $descEl = $descElMap[$canonicalMod] ?? 'Ενεργοποιήστε αυτό το πρόσθετο στην Πύλη Λέσχης για να ξεκλειδώσετε αυτά τα εργαλεία.';
    
    // Render upgrade modal / screen
    ?>
    <!DOCTYPE html>
    <html lang="<?= $isEl ? 'el' : 'en' ?>">
    <head>
        <meta charset="UTF-8">
        <title><?= $isEl ? 'Απαιτείται Υποσύστημα' : 'Module Required' ?> — <?= htmlspecialchars($title) ?></title>
        <style>
            body {
                background: #0d1017;
                color: #f8fafc;
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                display: flex;
                align-items: center;
                justify-content: center;
                min-height: 100vh;
                margin: 0;
                padding: 20px;
                box-sizing: border-box;
            }
            .lock-card {
                background: #141722;
                border: 1px solid rgba(232, 121, 44, 0.4);
                border-radius: 16px;
                max-width: 520px;
                width: 100%;
                padding: 36px;
                text-align: center;
                box-shadow: 0 20px 50px rgba(0,0,0,0.8), 0 0 30px rgba(232, 121, 44, 0.15);
            }
            .lock-icon {
                font-size: 3rem;
                margin-bottom: 16px;
            }
            h2 {
                color: #f2b134;
                margin: 0 0 12px;
                font-size: 1.6rem;
            }
            p {
                color: #94a3b8;
                font-size: 0.95rem;
                line-height: 1.6;
                margin-bottom: 24px;
            }
            .upgrade-btn {
                display: inline-block;
                background: linear-gradient(135deg, #e8792c 0%, #f2b134 100%);
                color: #120e0a;
                font-weight: 700;
                text-decoration: none;
                padding: 12px 28px;
                border-radius: 10px;
                font-size: 1rem;
                transition: transform 0.2s ease;
            }
            .upgrade-btn:hover {
                transform: translateY(-2px);
            }
            .back-link {
                display: block;
                margin-top: 16px;
                color: #64748b;
                text-decoration: none;
                font-size: 0.85rem;
            }
        </style>
    </head>
    <body>
        <div class="lock-card">
            <div class="lock-icon">🔒</div>
            <h2><?= htmlspecialchars($title) ?> — <?= $isEl ? 'Κλειδωμένο Υποσύστημα' : 'Module Locked' ?></h2>
            <p>
                <?php if ($isEl): ?>
                    Η συνδρομή της λέσχης σας δεν περιλαμβάνει το υποσύστημα <strong><?= htmlspecialchars($title) ?></strong>.
                    <?= htmlspecialchars($descEl) ?>
                <?php else: ?>
                    Your club subscription currently does not include the <strong><?= htmlspecialchars($title) ?></strong> module.
                    <?= htmlspecialchars($descEn) ?>
                <?php endif; ?>
            </p>
            <a href="<?= htmlspecialchars($upgradeUrl) ?>" class="upgrade-btn"><?= $isEl ? 'Ενεργοποίηση στην Πύλη Λέσχης' : 'Activate Module in Club Portal' ?></a>
            <a href="javascript:history.back()" class="back-link">← <?= $isEl ? 'Επιστροφή στον Πίνακα Ελέγχου' : 'Return to Dashboard' ?></a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

/**
 * Renders a grace period alert banner at the top of the club dashboard
 * if the tenant's payment renewal is overdue.
 */
function easyride_render_grace_period_banner(): void {
    if (!isset($GLOBALS['EASYRIDE_TENANT_CONFIG']['status']) || $GLOBALS['EASYRIDE_TENANT_CONFIG']['status'] !== 'grace_period') {
        return;
    }

    $daysLeft = $GLOBALS['EASYRIDE_TENANT_CONFIG']['grace_days_remaining'] ?? 7;
    $slug = $GLOBALS['EASYRIDE_TENANT_CONFIG']['slug'] ?? '';
    $billingHref = function_exists('saas_club_href')
        ? saas_club_href($slug, 'billing')
        : ('club_billing.php?club=' . urlencode($slug));
    $isEl = easyride_guard_is_el();
    ?>
    <div class="saas-grace-banner" style="background:linear-gradient(90deg, #b45309 0%, #d97706 100%); color:#fff; padding:10px 18px; font-size:0.88rem; font-weight:600; text-align:center; width:100%; box-shadow:0 2px 10px rgba(0,0,0,0.2);">
        <?php if ($isEl): ?>
            ⚠️ <strong>Ειδοποίηση Συνδρομής:</strong> Η μηνιαία ανανέωση έχει καθυστερήσει. Η λέσχη βρίσκεται σε <strong>Περίοδο Χάριτος (απομένουν <?= (int)$daysLeft ?> ημέρες)</strong>.
            <a href="<?= htmlspecialchars($billingHref) ?>" style="color:#fef08a; text-decoration:underline; margin-left:8px; font-weight:700;">Ενημέρωση Πληρωμής</a>
        <?php else: ?>
            ⚠️ <strong>Subscription Notice:</strong> Your monthly renewal is overdue. Your club instance is in a <strong>Grace Period (<?= (int)$daysLeft ?> days remaining)</strong>. 
            <a href="<?= htmlspecialchars($billingHref) ?>" style="color:#fef08a; text-decoration:underline; margin-left:8px; font-weight:700;">Update Payment Method</a>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Renders an impersonation notice bar cleanly inside main-content top when Superadmin is logged in as Club President
 */
function easyride_render_impersonation_banner(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (empty($_SESSION['is_impersonating'])) {
        return;
    }

    $presName = $_SESSION['user_name'] ?? 'Road Captain';
    $slug = $_SESSION['tenant_slug'] ?? ($GLOBALS['EASYRIDE_TENANT_CONFIG']['slug'] ?? '');
    $billingHref = function_exists('saas_club_href')
        ? saas_club_href($slug, 'billing')
        : ('club_billing.php?club=' . urlencode($slug));
    $exitHref = (function_exists('saas_base_path') ? saas_base_path() : '') . '/saas/magic_login.php?exit_impersonation=1&club=' . urlencode($slug);
    $isEl = easyride_guard_is_el();
    ?>
    <div class="saas-impersonation-banner" style="background:linear-gradient(90deg, #3730a3 0%, #6366f1 100%); color:#fff; padding:8px 16px; font-size:0.84rem; font-weight:600; text-align:center; width:100%; box-shadow:0 3px 10px rgba(0,0,0,0.22); display:flex; align-items:center; justify-content:center; gap:12px; flex-wrap:wrap;">
        <span>👑 <strong><?= $isEl ? 'Λειτουργία Superadmin:' : 'Superadmin Mode:' ?></strong> <?= $isEl ? 'Συνδεδεμένος ως' : 'Impersonating' ?> <strong><?= htmlspecialchars($presName) ?></strong></span>
        <a href="<?= htmlspecialchars($billingHref) ?>" style="background:rgba(255,255,255,0.22); color:#fff; padding:3px 10px; border-radius:6px; text-decoration:none; font-size:0.78rem; white-space:nowrap;">💳 <?= $isEl ? 'Πύλη Συνδρομής Λέσχης' : 'Club Billing Portal' ?></a>
        <a href="<?= htmlspecialchars($exitHref) ?>" style="background:#dc2626; color:#fff; padding:3px 10px; border-radius:6px; text-decoration:none; font-size:0.78rem; font-weight:700; white-space:nowrap;">🚪 <?= $isEl ? 'Επιστροφή στο Superadmin' : 'Return to Superadmin' ?></a>
    </div>
    <?php
}

