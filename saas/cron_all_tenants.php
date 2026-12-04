<?php
/**
 * EasyRide Clubs SaaS — Multi-Tenant Cron Dispatcher
 *
 * Iterates over all active / grace-period tenants in `saas_tenants` and runs
 * the requested app cron script (`cron_daily.php` by default) in an isolated
 * PHP subprocess per tenant (`--club=<slug>`).
 *
 * Schedule daily on Linux / Hostinger / Task Scheduler:
 *   php /path/to/easyride-saas/saas/cron_all_tenants.php
 *   php /path/to/easyride-saas/saas/cron_all_tenants.php --script=cron_shift_reminders.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    die('CLI execution only.');
}

require_once __DIR__ . '/config.php';

$opts = getopt('', ['script::', 'club::', 'include-demo']);
$scriptName = basename((string)($opts['script'] ?? 'cron_daily.php'));
$allowedScripts = [
    'cron_daily.php',
    'cron_task_reminders.php',
    'cron_shift_reminders.php',
    'cron_incomplete_missions.php',
    'cron_shelf_expiry.php',
    'cron_inventory_overdue.php',
    'cron_citizen_cert_expiry.php',
    'cron_subscription_expiry.php',
];

if (!in_array($scriptName, $allowedScripts, true)) {
    fwrite(STDERR, "Unsupported cron script: {$scriptName}\n");
    exit(1);
}

$scriptPath = dirname(__DIR__) . '/app/' . $scriptName;
if (!is_file($scriptPath)) {
    fwrite(STDERR, "Cron script not found: {$scriptPath}\n");
    exit(1);
}

$db = get_saas_master_db();
$onlyClub = preg_replace('/[^a-z0-9-]/', '', strtolower(trim((string)($opts['club'] ?? ''))));
$includeDemo = isset($opts['include-demo']);

if ($onlyClub !== '') {
    $stmt = $db->prepare("SELECT slug, club_name, status FROM saas_tenants WHERE slug = ? LIMIT 1");
    $stmt->execute([$onlyClub]);
    $tenants = $stmt->fetchAll();
} else {
    $sql = "SELECT slug, club_name, status FROM saas_tenants WHERE status IN ('active', 'grace_period')";
    if (!$includeDemo) {
        $sql .= " AND slug != 'demo'";
    }
    $sql .= " ORDER BY id ASC";
    $tenants = $db->query($sql)->fetchAll();
}

echo "[" . date('Y-m-d H:i:s') . "] Running {$scriptName} across " . count($tenants) . " tenant(s)\n";

$failures = 0;
foreach ($tenants as $t) {
    $slug = (string)$t['slug'];
    echo "---> Tenant: {$slug} ({$t['club_name']}, {$t['status']})\n";
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($scriptPath) . ' ' . escapeshellarg('--club=' . $slug);
    $out = [];
    $code = 0;
    exec($cmd . ' 2>&1', $out, $code);
    foreach ($out as $line) {
        echo "     {$line}\n";
    }
    if ($code !== 0) {
        $failures++;
        fwrite(STDERR, "     [WARN] Exit code {$code} for tenant {$slug}\n");
    }
}

echo "[" . date('Y-m-d H:i:s') . "] Completed. Failures: {$failures}\n";
exit($failures > 0 ? 1 : 0);
