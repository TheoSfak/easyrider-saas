<?php
/**
 * EasyRide Clubs SaaS — Dynamic Multi-Tenant Router & Session Bootstrapper
 *
 * Resolves club instance from Host header (subdomain/custom domain) or query/path,
 * connects to isolated tenant database, checks dunning/grace period status,
 * and sets up active module feature flags.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/easyride_module_guard.php';

class EasyRideTenantRouter {

    /**
     * Resolves the current tenant from the incoming HTTP request (folder path primary, query fallback).
     */
    public static function resolveSlug(): ?string {
        // 0. CLI mode (--club=<slug> or EASYRIDE_CLUB_SLUG env var)
        if (PHP_SAPI === 'cli') {
            $cliClub = '';
            $envClub = getenv('EASYRIDE_CLUB_SLUG');
            if (is_string($envClub) && $envClub !== '') {
                $cliClub = $envClub;
            } elseif (!empty($GLOBALS['argv']) && is_array($GLOBALS['argv'])) {
                foreach ($GLOBALS['argv'] as $arg) {
                    if (is_string($arg) && str_starts_with($arg, '--club=')) {
                        $cliClub = substr($arg, 7);
                        break;
                    }
                }
            }
            if ($cliClub !== '') {
                $slug = preg_replace('/[^a-z0-9-]/', '', strtolower(trim($cliClub)));
                if ($slug === 'demo') {
                    return 'demo';
                }
                return ($slug !== '' && !saas_is_reserved_slug($slug)) ? $slug : null;
            }
            return null;
        }

        // 1. Explicit query parameter (rewrite target from .htaccess or local testing)
        if (!empty($_GET['club'])) {
            $slug = preg_replace('/[^a-z0-9-]/', '', strtolower(trim($_GET['club'])));
            if ($slug === 'demo') {
                return 'demo';
            }
            if (!empty($slug) && !saas_is_reserved_slug($slug)) {
                return $slug;
            }
            return null;
        }

        // 2. Folder-based path resolution (e.g. theeasyride.eu/creteriders or /easyride-saas/creteriders)
        $uri  = $_SERVER['REQUEST_URI'] ?? '';
        $path = parse_url($uri, PHP_URL_PATH) ?: '';
        $base = saas_base_path();
        if ($base !== '' && stripos($path, $base) === 0) {
            $path = substr($path, strlen($base));
        }
        $path = trim($path, '/');

        if ($path !== '') {
            // Root PHP files (e.g. index.php, pricing.php) are platform pages, not tenant slugs
            $segments = explode('/', $path);
            $firstSeg = strtolower($segments[0] ?? '');

            if ($firstSeg !== '' && !str_contains($firstSeg, '.')) {
                // Legacy aliases: /club/{slug}, /clubs/{slug}, /c/{slug}
                if (in_array($firstSeg, ['club', 'clubs', 'c'], true) && !empty($segments[1])) {
                    $slug = preg_replace('/[^a-z0-9-]/', '', strtolower($segments[1]));
                    if ($slug === 'demo') {
                        return 'demo';
                    }
                    return ($slug !== '' && !saas_is_reserved_slug($slug)) ? $slug : null;
                }

                // Primary folder path: /{slug}, /{slug}/billing, /{slug}/dashboard.php, etc.
                $slug = preg_replace('/[^a-z0-9-]/', '', $firstSeg);
                if ($slug === 'demo') {
                    return 'demo';
                }
                if ($slug === $firstSeg && !saas_is_reserved_slug($slug)) {
                    return $slug;
                }
            }
        }

        // 3. Custom domain root / resolution via HTTP_HOST
        $customSlug = self::resolveCustomDomainSlug();
        if ($customSlug !== null) {
            return $customSlug;
        }

        return null;
    }

    /**
     * Resolves a tenant slug when the incoming HTTP_HOST matches a configured custom_domain.
     */
    public static function resolveCustomDomainSlug(): ?string {
        if (PHP_SAPI === 'cli') {
            return null;
        }
        $host = strtolower(preg_replace('/:\d+$/', '', trim((string)($_SERVER['HTTP_HOST'] ?? ''))));
        $rootDomain = strtolower(defined('SAAS_ROOT_DOMAIN') ? SAAS_ROOT_DOMAIN : 'theeasyride.eu');
        if ($host === '' || in_array($host, ['localhost', '127.0.0.1', $rootDomain, 'www.' . $rootDomain], true)) {
            return null;
        }
        try {
            $masterDb = get_saas_master_db();
            $stmt = $masterDb->prepare("SELECT `slug` FROM `saas_tenants` WHERE LOWER(`custom_domain`) = ? LIMIT 1");
            $stmt->execute([$host]);
            $matchedSlug = $stmt->fetchColumn();
            if (is_string($matchedSlug) && $matchedSlug !== '') {
                return $matchedSlug;
            }
        } catch (Throwable $e) {
            return null;
        }
        return null;
    }

    /**
     * Boots the tenant environment, connects to tenant DB, and validates license.
     */
    public static function boot(): array {
        $slug = self::resolveSlug();
        if (!$slug) {
            // Not a tenant request (Root SaaS landing page or admin)
            return ['is_tenant' => false];
        }

        $masterDb = get_saas_master_db();

        if ($slug === 'demo') {
            require_once __DIR__ . '/demo_manager.php';
            $demoCfg = saas_demo_ensure_ready($masterDb);
            if (!$demoCfg['enabled']) {
                if (PHP_SAPI === 'cli') {
                    fwrite(STDERR, "Demo tenant is disabled.\n");
                    exit(1);
                }
                self::renderTenantNotFound($slug);
                exit;
            }
            $tenant = saas_demo_get_tenant_record($masterDb);
            $GLOBALS['EASYRIDE_DEMO_CONFIG'] = $demoCfg;
        } else {
            $stmt = $masterDb->prepare("SELECT * FROM `saas_tenants` WHERE `slug` = ? OR `custom_domain` = ? LIMIT 1");
            $stmt->execute([$slug, $_SERVER['HTTP_HOST'] ?? '']);
            $tenant = $stmt->fetch();

            if (!$tenant) {
                if (PHP_SAPI === 'cli') {
                    fwrite(STDERR, "Tenant not found: {$slug}\n");
                    exit(1);
                }
                self::renderTenantNotFound($slug);
                exit;
            }
        }

        // Check Tenant Status (Suspended / Grace Period / Active)
        $allowSuspendedCli = (PHP_SAPI === 'cli' && getenv('EASYRIDE_CLI_ALLOW_SUSPENDED') === '1');
        if (($tenant['status'] === 'suspended' || $tenant['status'] === 'archived') && !$allowSuspendedCli) {
            if (PHP_SAPI === 'cli') {
                fwrite(STDERR, "Tenant '{$slug}' is {$tenant['status']}; skipped.\n");
                exit(0);
            }
            self::renderSuspendedScreen($tenant);
            exit;
        }

        // Calculate Remaining Grace Days if in Grace Period
        $graceDaysRemaining = 0;
        if ($tenant['status'] === 'grace_period' && !empty($tenant['grace_start_at'])) {
            $graceStart = new DateTime($tenant['grace_start_at']);
            $now = new DateTime();
            $elapsedDays = (int)$now->diff($graceStart)->days;
            $graceDaysRemaining = max(0, (int)$tenant['grace_period_days'] - $elapsedDays);

            // If grace period elapsed with zero days remaining, auto-transition to suspended
            if ($graceDaysRemaining === 0 && $elapsedDays >= (int)$tenant['grace_period_days']) {
                $up = $masterDb->prepare("UPDATE `saas_tenants` SET `status` = 'suspended' WHERE `id` = ?");
                $up->execute([$tenant['id']]);
                if (PHP_SAPI === 'cli') {
                    fwrite(STDERR, "Tenant '{$slug}' grace period expired; suspended and skipped.\n");
                    exit(0);
                }
                self::renderSuspendedScreen($tenant);
                exit;
            }
        }

        // Parse Active Modules
        $activeModules = json_decode($tenant['modules'] ?: '[]', true) ?: ['core'];

        // Define SaaS Tenant Runtime Globals for EasyRide
        define('EASYRIDE_SAAS_TENANT', true);
        define('EASYRIDE_TENANT_SLUG', $tenant['slug']);
        define('EASYRIDE_TENANT_NAME', $tenant['club_name']);

        $dbCreds = saas_tenant_db_credentials($tenant);

        $GLOBALS['EASYRIDE_TENANT_CONFIG'] = [
            'id'                   => (int)$tenant['id'],
            'slug'                 => $tenant['slug'],
            'club_name'            => $tenant['club_name'],
            'admin_email'          => $tenant['admin_email'],
            'plan_id'              => $tenant['plan_id'],
            'max_members'          => (int)$tenant['max_members'],
            'max_radar_riders'     => (int)($tenant['max_radar_riders'] ?? 0),
            'radar_tier_slug'      => (string)($tenant['radar_tier_slug'] ?? ''),
            'modules'              => $activeModules,
            'status'               => $tenant['status'],
            'grace_days_remaining' => $graceDaysRemaining,
            'db_name'              => $tenant['db_name'],
            'db_user'              => $dbCreds['user'],
            'db_pass'              => $dbCreds['pass'],
            'is_demo'              => !empty($tenant['is_demo']),
            'table_prefix'         => (string)($tenant['table_prefix'] ?? ''),
        ];

        // Connect to Tenant Database
        $tenantPdo = new PDO(
            "mysql:host=" . SAAS_DB_HOST . ";port=" . SAAS_DB_PORT . ";dbname={$tenant['db_name']};charset=utf8mb4",
            $dbCreds['user'],
            $dbCreds['pass'],
            saas_pdo_options()
        );

        $GLOBALS['pdo'] = $tenantPdo;

        return [
            'is_tenant' => true,
            'tenant'    => $GLOBALS['EASYRIDE_TENANT_CONFIG'],
            'pdo'       => $tenantPdo
        ];
    }

    private static function renderTenantNotFound(string $slug): void {
        http_response_code(404);
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
          <meta charset="UTF-8">
          <title>Club Not Found — EasyRide Clubs</title>
          <style>
            body { background: #0a0c10; color: #f8fafc; font-family: sans-serif; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin:0; }
            .box { background: #141822; padding: 40px; border-radius: 16px; border: 1px solid rgba(255,255,255,0.1); text-align: center; max-width: 480px; }
            h1 { color: #f2b134; margin-bottom: 12px; }
            a { color: #e8792c; text-decoration: none; font-weight: bold; }
          </style>
        </head>
        <body>
          <div class="box">
            <h1>404 — Club Not Found</h1>
            <p>The club address <strong><?= htmlspecialchars(saas_club_display_url($slug)) ?></strong> is not registered.</p>
            <p><a href="<?= htmlspecialchars(saas_base_url()) ?>">Claim this club address on EasyRide Clubs →</a></p>
          </div>
        </body>
        </html>
        <?php
    }

    private static function renderSuspendedScreen(array $tenant): void {
        http_response_code(402);
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
          <meta charset="UTF-8">
          <title>Club Suspended — <?= htmlspecialchars($tenant['club_name']) ?></title>
          <style>
            body { background: #0a0c10; color: #f8fafc; font-family: sans-serif; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin:0; }
            .box { background: #181416; padding: 44px; border-radius: 18px; border: 1px solid rgba(239, 68, 68, 0.4); text-align: center; max-width: 520px; box-shadow: 0 0 50px rgba(239,68,68,0.2); }
            h1 { color: #ef4444; margin-bottom: 12px; }
            p { color: #94a3b8; line-height: 1.6; margin-bottom: 24px; }
            .btn { display: inline-block; background: linear-gradient(135deg, #e8792c 0%, #f2b134 100%); color: #120e0a; font-weight: bold; padding: 12px 28px; border-radius: 10px; text-decoration: none; }
          </style>
        </head>
        <body>
          <div class="box">
            <div style="font-size:3.5rem; margin-bottom:12px;">🔒</div>
            <h1>Club Instance Suspended</h1>
            <p>
              Access to <strong><?= htmlspecialchars($tenant['club_name']) ?></strong> is currently suspended due to an overdue subscription payment.
            </p>
            <p>
              All club records, GPS routes, and member data remain safely preserved. To reactivate instant access for your members, the Club President can renew the subscription below.
            </p>
            <a href="<?= htmlspecialchars(saas_club_href($tenant['slug'], 'billing')) ?>" class="btn">Renew Club Subscription</a>
          </div>
        </body>
        </html>
        <?php
    }
}
