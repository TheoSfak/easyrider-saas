<?php
/**
 * EasyRide Clubs SaaS — Shared Superadmin Backoffice Bootstrap
 * Initializes auth, database, core domain modules, settings, and sidebar badge counts.
 * Pure PHP & Native MySQL
 */

declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
saas_require_admin_login();

require_once __DIR__ . '/../../saas/config.php';
require_once __DIR__ . '/../../saas/catalog.php';
require_once __DIR__ . '/../../saas/coupons.php';
require_once __DIR__ . '/../../saas/marketing.php';
require_once __DIR__ . '/../../saas/payments.php';
require_once __DIR__ . '/../../saas/mailer.php';
require_once __DIR__ . '/../../saas/demo_manager.php';
require_once __DIR__ . '/../../saas/retention.php';

$db = get_saas_master_db();
saas_ensure_catalog_tables($db);
saas_ensure_coupon_tables($db);
saas_ensure_marketing_tables($db);
saas_ensure_payment_tables($db);
saas_ensure_email_tables($db);
saas_ensure_retention_schema($db);

$settings = $db->query("SELECT setting_key, setting_value FROM saas_settings")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

// Shared lightweight sidebar counts across all categorized Backoffice pages
$adminNavCounts = [
    'clubs'          => (int)$db->query("SELECT COUNT(*) FROM saas_tenants")->fetchColumn(),
    'grace_alerts'   => (int)$db->query("SELECT COUNT(*) FROM saas_tenants WHERE status IN ('grace_period', 'suspended')")->fetchColumn(),
    'pending_orders' => (int)$db->query("SELECT COUNT(*) FROM saas_pending_orders WHERE status = 'pending'")->fetchColumn(),
    'packages'       => (int)$db->query("SELECT COUNT(*) FROM saas_packages")->fetchColumn(),
    'coupons'        => (int)$db->query("SELECT COUNT(*) FROM saas_coupons")->fetchColumn(),
    'campaigns'      => (int)$db->query("SELECT COUNT(*) FROM saas_campaigns WHERE is_active = 1")->fetchColumn(),
    'leads'          => (int)$db->query("SELECT COUNT(*) FROM saas_leads WHERE status = 'subscribed'")->fetchColumn(),
];
