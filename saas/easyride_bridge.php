<?php
/**
 * EasyRide Clubs SaaS — Core Application Bridge & Gating Middleware
 *
 * To connect your standalone EasyRide installation into the multi-tenant SaaS:
 * Simply include this file at the top of EasyRide's `includes/bootstrap.php` or `config.php`:
 *
 *   require_once __DIR__ . '/../saas/easyride_bridge.php';
 */

declare(strict_types=1);

require_once __DIR__ . '/tenant_router.php';

// 1. Boot Tenant Router if running in SaaS context
$boot = EasyRideTenantRouter::boot();

if (!empty($boot['is_tenant'])) {
    $tenant = $boot['tenant'];
    $slug   = $tenant['slug'];

    // Define demo table prefix STRICTLY when running inside `/demo`; otherwise apply tenant prefix if shared-DB mode
    if (!empty($tenant['is_demo']) && !defined('DEMO_TABLE_PREFIX')) {
        define('DEMO_TABLE_PREFIX', (string)($tenant['table_prefix'] ?? 'demo_'));
    } elseif (($tenantTablePrefix = saas_tenant_table_prefix($tenant)) !== '' && !defined('TENANT_TABLE_PREFIX')) {
        define('TENANT_TABLE_PREFIX', $tenantTablePrefix);
    }

    // Override DB credentials dynamically to the tenant's isolated MySQL database
    if (!defined('DB_HOST')) define('DB_HOST', SAAS_DB_HOST);
    if (!defined('DB_PORT')) define('DB_PORT', SAAS_DB_PORT);
    if (!defined('DB_NAME')) define('DB_NAME', $tenant['db_name']);
    if (!defined('DB_USER')) define('DB_USER', $tenant['db_user'] ?? SAAS_DB_USER);
    if (!defined('DB_PASS')) define('DB_PASS', $tenant['db_pass'] ?? SAAS_DB_PASS);

    // Folder-based tenant BASE_URL (e.g. https://theeasyride.eu/creteriders)
    if (!defined('BASE_URL')) {
        $scheme = saas_is_https_request() ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        define('BASE_URL', $scheme . '://' . $host . saas_club_href($slug));
    }
    if (!defined('SITE_URL')) {
        define('SITE_URL', BASE_URL);
    }

    // Per-club isolated PHP session cookie name
    if (!defined('SESSION_NAME')) {
        define('SESSION_NAME', 'EZR_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $slug));
    }

    // Per-club isolated upload paths inside /app/uploads/tenants/{slug}/
    $tenantUploadDir = dirname(__DIR__) . '/app/uploads/tenants/' . $slug . '/';
    if (!is_dir($tenantUploadDir)) {
        @mkdir($tenantUploadDir, 0755, true);
    }
    if (!is_dir($tenantUploadDir . 'training/materials/')) {
        @mkdir($tenantUploadDir . 'training/materials/', 0755, true);
    }
    if (!defined('UPLOAD_PATH')) {
        define('UPLOAD_PATH', $tenantUploadDir);
    }
    if (!defined('TRAINING_UPLOAD_PATH')) {
        define('TRAINING_UPLOAD_PATH', $tenantUploadDir . 'training/materials/');
    }

    // Per-tenant schema check cache so migrations track each club DB independently
    if (!defined('SCHEMA_VERSION_CACHE_FILE')) {
        define('SCHEMA_VERSION_CACHE_FILE', dirname(__DIR__) . '/app/logs/.schema-version-' . $slug);
    }

    // Module protection map for EasyRide core pages
    $currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');

    $moduleRouteGuards = [
        'ride-mode.php'               => ['module' => 'live_radar', 'title' => 'Live Ride Radar & Sweeper Telemetry'],
        'ride-report.php'             => ['module' => 'live_radar', 'title' => 'Live Ride Telemetry Reports'],
        'ops-dashboard.php'           => ['module' => 'live_radar', 'title' => 'Live Ride Operations Control'],
        'export-ride-activity.php'    => ['module' => 'live_radar', 'title' => 'Live Ride Telemetry Activity Export'],
        'ping-location.php'           => ['module' => 'live_radar', 'title' => 'Live GPS Telemetry'],
        'training.php'                => ['module' => 'academy',    'title' => 'Rider Academy & Safety Training'],
        'training-admin.php'          => ['module' => 'academy',    'title' => 'Rider Academy Admin'],
        'training-materials.php'      => ['module' => 'academy',    'title' => 'Rider Academy Courses'],
        'training-material-download.php' => ['module' => 'academy', 'title' => 'Rider Academy Materials'],
        'training-exams.php'          => ['module' => 'academy',    'title' => 'Rider Safety Exams'],
        'training-quizzes.php'        => ['module' => 'academy',    'title' => 'Rider Quizzes'],
        'exam-admin.php'              => ['module' => 'academy',    'title' => 'Rider Safety Exams Admin'],
        'exam-form.php'               => ['module' => 'academy',    'title' => 'Rider Safety Exams'],
        'exam-questions-admin.php'    => ['module' => 'academy',    'title' => 'Exam Question Bank'],
        'exam-results.php'            => ['module' => 'academy',    'title' => 'Exam Results'],
        'exam-statistics.php'         => ['module' => 'academy',    'title' => 'Exam Statistics'],
        'exam-statistics-export.php'  => ['module' => 'academy',    'title' => 'Exam Statistics Export'],
        'exam-take.php'               => ['module' => 'academy',    'title' => 'Take Safety Exam'],
        'quiz-form.php'               => ['module' => 'academy',    'title' => 'Quiz Builder'],
        'quiz-questions-admin.php'    => ['module' => 'academy',    'title' => 'Quiz Questions'],
        'quiz-results.php'            => ['module' => 'academy',    'title' => 'Quiz Results'],
        'quiz-take.php'               => ['module' => 'academy',    'title' => 'Take Quiz'],
        'questions-pool.php'          => ['module' => 'academy',    'title' => 'Academy Question Pool'],
        'certificates.php'            => ['module' => 'academy',    'title' => 'Safety Certificates'],
        'certificate-types.php'       => ['module' => 'academy',    'title' => 'Certificate Types'],
        'subscriptions.php'           => ['module' => 'treasury',   'title' => 'Club Treasury & Automated Dues'],
        'subscription-receipt.php'    => ['module' => 'treasury',   'title' => 'Treasury Dues Receipts'],
        'inventory.php'               => ['module' => 'inventory',  'title' => 'Club Gear & Asset Inventory'],
        'inventory-form.php'          => ['module' => 'inventory',  'title' => 'Inventory Item Editor'],
        'inventory-view.php'          => ['module' => 'inventory',  'title' => 'Inventory Asset View'],
        'inventory-book.php'          => ['module' => 'inventory',  'title' => 'Inventory Quick Booking'],
        'inventory-kits.php'          => ['module' => 'inventory',  'title' => 'Inventory Kits & Vests'],
        'inventory-kit-form.php'      => ['module' => 'inventory',  'title' => 'Inventory Kit Editor'],
        'inventory-categories.php'    => ['module' => 'inventory',  'title' => 'Inventory Categories'],
        'inventory-locations.php'     => ['module' => 'inventory',  'title' => 'Inventory Locations'],
        'inventory-notes.php'         => ['module' => 'inventory',  'title' => 'Inventory Notes'],
        'inventory-label.php'         => ['module' => 'inventory',  'title' => 'Inventory Barcodes'],
        'inventory-print.php'         => ['module' => 'inventory',  'title' => 'Inventory Printout'],
        'inventory-shelf.php'         => ['module' => 'inventory',  'title' => 'Inventory Shelf Audit'],
        'inventory-shelf-print.php'   => ['module' => 'inventory',  'title' => 'Shelf Barcode Printout'],
    ];

    if (str_starts_with($currentPage, 'api-ride-') && !easyride_has_module('live_radar')) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Live Ride Radar add-on is not enabled for this club.']);
        exit;
    }

    if (isset($moduleRouteGuards[$currentPage])) {
        $guard = $moduleRouteGuards[$currentPage];
        easyride_require_module($guard['module'], $guard['title']);
    }
}
