<?php
/**
 * EasyRide Clubs SaaS — Automated Dunning & Grace Period Cron Engine
 *
 * Schedule daily on Hostinger / Linux cron:
 *   php /path/to/public_html/saas/cron_dunning.php
 *
 * Responsibilities:
 *   1. Transitions expired active paid subscriptions (`current_period_end < NOW()`)
 *      into `grace_period` (`grace_start_at = NOW()`).
 *   2. Scans all tenants in `grace_period` status.
 *   3. If elapsed < grace_period_days:
 *        -> Dispatches daily grace warning reminder via `saas_send_grace_warning_email()`
 *           (deduplicated to at most once per day per tenant).
 *   4. If elapsed >= grace_period_days:
 *        -> Automatically transitions status to `suspended` (locks instance).
 *        -> Dispatches suspension notice via `saas_send_suspension_email()`.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/demo_manager.php';
require_once __DIR__ . '/marketing.php';
require_once __DIR__ . '/retention.php';

class EasyRideDunningCron {

    public static function run(): array {
        $db = get_saas_master_db();
        saas_ensure_email_tables($db);
        saas_ensure_retention_schema($db);
        $logs = [];
        $logs[] = "[" . date('Y-m-d H:i:s') . "] Starting EasyRide SaaS Dunning & Demo Reset Cron Check...";

        // 0. Run scheduled 24-hour Live Demo reset if due
        try {
            $beforeCfg = saas_demo_get_config($db);
            $wasDue = time() >= (int)$beforeCfg['next_reset_ts'];
            saas_demo_ensure_ready($db);
            $logs[] = $wasDue
                ? "  [DEMO RESET] 24-hour sandbox timer expired — recreated all `demo_*` tables & sample data."
                : "  [DEMO OK] Next sandbox reset scheduled at " . $beforeCfg['next_reset_at'] . " UTC.";
        } catch (Throwable $demoErr) {
            $logs[] = "  [DEMO WARN] Could not verify/reset demo tables: " . $demoErr->getMessage();
        }

        // 1. Move overdue active paid subscriptions into grace_period automatically
        $expiredPaidStmt = $db->query("
            SELECT id, slug, club_name, admin_email, plan_id, grace_period_days, current_period_end
            FROM saas_tenants
            WHERE status = 'active'
              AND current_period_end IS NOT NULL
              AND current_period_end < NOW()
        ");
        $expiredPaid = $expiredPaidStmt->fetchAll();
        $enteredGraceCount = 0;

        foreach ($expiredPaid as $ep) {
            $db->prepare("UPDATE saas_tenants SET status = 'grace_period', grace_start_at = NOW() WHERE id = ?")
               ->execute([$ep['id']]);
            $enteredGraceCount++;
            $logs[] = "  [EXPIRED -> GRACE] {$ep['club_name']} ({$ep['slug']}): Billing period ended {$ep['current_period_end']}. Moved to grace period.";
        }

        // 2. Fetch all tenants in grace period
        $stmt = $db->query("
            SELECT id, slug, club_name, admin_email, status, grace_period_days, grace_start_at 
            FROM saas_tenants 
            WHERE status = 'grace_period'
        ");
        $graceTenants = $stmt->fetchAll();

        $processed = count($graceTenants);
        $suspendedCount = 0;
        $activeGraceCount = 0;
        $emailsDispatched = 0;

        $logs[] = "Found {$processed} tenant(s) currently in Grace Period.";

        foreach ($graceTenants as $t) {
            $slug = $t['slug'];
            $clubName = $t['club_name'];
            $adminEmail = $t['admin_email'];
            $graceDaysAllowed = max(1, (int)$t['grace_period_days']);

            if (empty($t['grace_start_at'])) {
                $initStmt = $db->prepare("UPDATE saas_tenants SET grace_start_at = NOW() WHERE id = ?");
                $initStmt->execute([$t['id']]);
                $t['grace_start_at'] = date('Y-m-d H:i:s');
            }

            $startDate = new DateTime($t['grace_start_at']);
            $now = new DateTime();
            $diff = $now->diff($startDate);
            $daysElapsed = $diff->invert ? 0 : (int)$diff->days;
            $daysRemaining = max(0, $graceDaysAllowed - $daysElapsed);

            if ($daysElapsed >= $graceDaysAllowed) {
                $suspendStmt = $db->prepare("UPDATE saas_tenants SET status = 'suspended', suspended_at = COALESCE(suspended_at, NOW()) WHERE id = ?");
                $suspendStmt->execute([$t['id']]);

                $mailRes = saas_send_suspension_email($t);
                $emailsDispatched++;
                $logs[] = "  [SUSPENDED] {$clubName} ({$slug}): Grace period expired ({$daysElapsed}/{$graceDaysAllowed} days). Email={$mailRes['status']} ({$adminEmail}).";
                $suspendedCount++;
            } else {
                $mailStatus = 'already-sent-today';
                if (!saas_email_sent_today((int)$t['id'], 'grace_warning', $db)) {
                    $mailRes = saas_send_grace_warning_email($t, $daysRemaining);
                    $mailStatus = $mailRes['status'];
                    $emailsDispatched++;
                }
                $logs[] = "  [GRACE WARNING] {$clubName} ({$slug}): {$daysRemaining} day(s) remaining / {$graceDaysAllowed}d. Email={$mailStatus} ({$adminEmail}).";
                $activeGraceCount++;
            }
        }

        $logs[] = "Cron Run Summary: {$enteredGraceCount} moved to grace, {$processed} evaluated, {$suspendedCount} suspended, {$activeGraceCount} active grace, {$emailsDispatched} email(s) processed.";

        // 3. Abandoned Checkout Recovery Emails
        $recoverySent = 0;
        try {
            $recRes = saas_send_abandoned_recovery_emails($db);
            $recoverySent = (int)($recRes['sent'] ?? 0);
            $logs[] = "  [RECOVERY] Evaluated " . (int)($recRes['evaluated'] ?? 0) . " pending checkout(s); dispatched {$recoverySent} recovery reminder(s).";
        } catch (Throwable $recErr) {
            $logs[] = "  [RECOVERY WARN] " . $recErr->getMessage();
        }

        // 4. Retention Warnings, Suspended Auto-Purge & DB Pool Recycling
        $retentionWarned = 0;
        $retentionPurged = 0;
        try {
            $retRes = saas_run_retention_cleanup($db);
            $retentionWarned = (int)($retRes['warned'] ?? 0);
            $retentionPurged = (int)($retRes['purged'] ?? 0);
            foreach (($retRes['logs'] ?? []) as $rLine) {
                $logs[] = $rLine;
            }
        } catch (Throwable $retErr) {
            $logs[] = "  [RETENTION WARN] " . $retErr->getMessage();
        }

        return [
            'status'            => 'success',
            'timestamp'         => date('Y-m-d H:i:s'),
            'entered_grace'     => $enteredGraceCount,
            'total_evaluated'   => $processed,
            'suspended'         => $suspendedCount,
            'active_in_grace'   => $activeGraceCount,
            'emails_dispatched' => $emailsDispatched,
            'recovery_sent'     => $recoverySent,
            'retention_warned'  => $retentionWarned,
            'retention_purged'  => $retentionPurged,
            'logs'              => $logs,
        ];
    }
}

// CLI Execution Support
if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $result = EasyRideDunningCron::run();
    echo implode("\n", $result['logs']) . "\n";
    exit(0);
}
