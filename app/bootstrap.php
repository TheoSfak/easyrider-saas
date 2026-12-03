<?php
/**
 * EasyRide - Bootstrap file
 * Include this at the top of every page
 */

define('VOLUNTEEROPS', true);

// Load configuration
require_once __DIR__ . '/config.php';

// Prevent PHP's default Session Garbage Collection from causing intermittent 5-7s pauses on shared hosting
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE && !headers_sent()) {
    @ini_set('session.gc_probability', '0');
}

// Global exception/fatal handlers — must load before anything that can throw
require_once __DIR__ . '/includes/error-handler.php';

// Load core includes
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/i18n.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/includes/email.php';
require_once __DIR__ . '/includes/webpush.php';

// Domain-specific helper modules: skip parsing on high-frequency GPS ping/poll endpoints
$__scriptName = basename($_SERVER['SCRIPT_NAME'] ?? '');
$__isHighFrequencyEndpoint = str_starts_with($__scriptName, 'api-ride-') || $__scriptName === 'ping-location.php';
if (!$__isHighFrequencyEndpoint) {
    require_once __DIR__ . '/includes/newsletter-functions.php';
    require_once __DIR__ . '/includes/training-functions.php';
}
unset($__scriptName, $__isHighFrequencyEndpoint);

require_once __DIR__ . '/includes/achievements-functions.php';
// inventory-functions.php is loaded on-demand by inventory pages and branches.php only

// Schema migrations run from two sanctioned entry points, both serialised
// by the same named DB lock: the CLI runner
// (`php scripts/maintenance/migrate.php`), and — for any deploy mechanism,
// including production's actual path (Hostinger's native Git auto-deploy
// on every push to main) — the schema-version-cache check right below,
// which catches the very next ordinary request after any deploy replaces
// the files. (The admin "Ενημέρωση Τώρα" UI and the GitHub-webhook receiver
// that used to be a third/fourth entry point were removed as redundant
// once Hostinger's native Git deploy was confirmed to be what actually
// ships code to production — see includes/updater.php's own docblock.)

// CLI commands need the application services but must not create an HTTP
// session, send headers, or be redirected by maintenance mode.
if (PHP_SAPI === 'cli') {
    return;
}

// Cheap no-op on the overwhelming majority of requests: one file read,
// comparing the code's current DB_SCHEMA_VERSION against the version last
// confirmed applied to the database. They only differ right after a deploy
// changed the files on disk — by ANY mechanism, since this doesn't rely on
// a marker written by one specific deploy path. That request pays for a
// real DB check (and applies the migration if one is owed); every other
// request is a single cheap file read.
$__schemaMarkerFile = defined('EASYRIDE_SAAS_TENANT')
    ? __DIR__ . '/logs/.schema-version-' . EASYRIDE_TENANT_SLUG
    : __DIR__ . '/logs/.schema-version-checked';
$__lastVerifiedSchema = is_file($__schemaMarkerFile)
    ? (int) trim((string) @file_get_contents($__schemaMarkerFile))
    : 0;
if ($__lastVerifiedSchema !== DB_SCHEMA_VERSION) {
    try {
        require_once __DIR__ . '/includes/updater.php';
        runPendingMigrationsIfNeeded(false); // no flash — an arbitrary visitor triggered this
    } catch (Throwable $e) {
        error_log('[EasyRide] Pending-migration auto-run failed: ' . $e->getMessage());
    }
}
unset($__lastVerifiedSchema);

// Start session
initSession();

// Security headers — prevent clickjacking, MIME-sniffing, XSS
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(self), microphone=(), geolocation=(self)');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net https://unpkg.com; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://unpkg.com https://fonts.googleapis.com; img-src 'self' data: https:; font-src 'self' https://cdn.jsdelivr.net https://fonts.gstatic.com; connect-src 'self' https://cdn.jsdelivr.net https://unpkg.com https://*.push.services.mozilla.com https://fcm.googleapis.com https://updates.push.services.mozilla.com; worker-src 'self'");
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

// Maintenance mode — only admins can access
$__currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
$__maintenanceExcluded = ['login.php', 'logout.php', 'install.php', 'replay-share.php', 'certificate-verify.php', 'mission-certificate-print.php', 'cron_daily.php', 'cron_shift_reminders.php', 'cron_task_reminders.php', 'cron_shelf_expiry.php', 'cron_incomplete_missions.php', 'cron_subscription_expiry.php'];
if (getSetting('maintenance_mode', '0') && !in_array($__currentScript, $__maintenanceExcluded)) {
    if (isLoggedIn()) {
        $__mUser = getCurrentUser();
        if ($__mUser && $__mUser['role'] !== ROLE_SYSTEM_ADMIN) {
            setFlash('warning', (function_exists('_t') ? _t('The system is under maintenance. Please try again later.', 'Το σύστημα βρίσκεται σε συντήρηση. Παρακαλώ δοκιμάστε αργότερα.') : 'The system is under maintenance. Please try again later.'));
            logout();
            redirect('login.php');
        }
    } elseif ($__currentScript !== 'login.php') {
        setFlash('warning', (function_exists('_t') ? _t('The system is under maintenance. Please try again later.', 'Το σύστημα βρίσκεται σε συντήρηση. Παρακαλώ δοκιμάστε αργότερα.') : 'The system is under maintenance. Please try again later.'));
        redirect('login.php');
    }
}
unset($__currentScript, $__maintenanceExcluded);

// Single-mission guest accounts (self-joined via guest-join.php) may only ever
// see Ride Control for their one mission — never any other page. Checked by
// prefix rather than an exact filename list so a new api-ride-*.php/
// export-ride-*.php endpoint is automatically allowed without anyone having
// to remember to update a second list here.
if (isLoggedIn() && isGuest()) {
    $__guestUser = getCurrentUser();
    $__guestMissionId = (int) ($__guestUser['guest_mission_id'] ?? 0);
    $__guestMissionStatus = $__guestMissionId ? dbFetchValue("SELECT status FROM missions WHERE id = ?", [$__guestMissionId]) : null;

    if (!in_array($__guestMissionStatus, [STATUS_OPEN, STATUS_CLOSED], true)) {
        dbExecute("UPDATE users SET is_active = 0, updated_at = NOW() WHERE id = ?", [$__guestUser['id']]);
        logAudit('guest_access_expired', 'users', $__guestUser['id']);
        logout();
        redirect('guest-join.php?ended=1');
    }

    $__guestScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $__guestAllowed = $__guestScript === 'ride-mode.php'
        || $__guestScript === 'logout.php'
        || str_starts_with($__guestScript, 'api-ride-')
        || str_starts_with($__guestScript, 'export-ride-');

    if (!$__guestAllowed) {
        redirect('ride-mode.php?mission_id=' . $__guestMissionId);
    }
    unset($__guestUser, $__guestMissionId, $__guestMissionStatus, $__guestScript, $__guestAllowed);
}

// Role preview mode: handle exit request
if (isLoggedIn() && isset($_GET['exit_preview'])) {
    unset($_SESSION['preview_role_id']);
    redirect('roles.php');
}

