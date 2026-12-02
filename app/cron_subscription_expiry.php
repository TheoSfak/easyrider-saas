<?php
/**
 * EasyRide - Member Subscription Expiry Reminders (Run daily via cron)
 * Notifies both the member and all admins at 4 thresholds: 3 months, 1 month,
 * 1 week before expiry, and on/after expiry. Each threshold fires once per
 * subscription (tracked via reminder_sent_3m/1m/1w/expired) then never again
 * unless the subscription's expiry_date changes (which resets all 4 flags —
 * see subscriptions.php's edit_subscription handler, Task 6).
 */

if (php_sapi_name() !== 'cli' && !defined('CRON_MANUAL_RUN')) {
    die('This script can only be run from command line.');
}

require_once __DIR__ . '/bootstrap.php';

$intervals = [
    ['days' => 90, 'col' => 'reminder_sent_3m',      'code' => 'subscription_expiry_3months'],
    ['days' => 30, 'col' => 'reminder_sent_1m',      'code' => 'subscription_expiry_1month'],
    ['days' => 7,  'col' => 'reminder_sent_1w',      'code' => 'subscription_expiry_1week'],
    ['days' => 0,  'col' => 'reminder_sent_expired', 'code' => 'subscription_expiry_expired'],
];

$admins = dbFetchAll("SELECT id, email, name FROM users WHERE role IN (?, ?) AND is_active = 1", [ROLE_SYSTEM_ADMIN, ROLE_DEPARTMENT_ADMIN]);
$totalNotified = 0;

foreach ($intervals as $interval) {
    $days = $interval['days'];
    $col = $interval['col'];
    $code = $interval['code'];

    if ($days > 0) {
        $rows = dbFetchAll(
            "SELECT ms.*, u.name AS member_name, u.email AS member_email
             FROM member_subscriptions ms
             JOIN users u ON u.id = ms.user_id
             WHERE ms.id = (SELECT id FROM member_subscriptions WHERE user_id = ms.user_id ORDER BY expiry_date DESC, id DESC LIMIT 1)
               AND ms.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ? DAY)
               AND ms.{$col} = 0
               AND (u.is_guest = 0 OR u.is_guest IS NULL)
               AND u.deleted_at IS NULL",
            [$days]
        );
    } else {
        $rows = dbFetchAll(
            "SELECT ms.*, u.name AS member_name, u.email AS member_email
             FROM member_subscriptions ms
             JOIN users u ON u.id = ms.user_id
             WHERE ms.id = (SELECT id FROM member_subscriptions WHERE user_id = ms.user_id ORDER BY expiry_date DESC, id DESC LIMIT 1)
               AND ms.expiry_date < CURDATE()
               AND ms.{$col} = 0
               AND (u.is_guest = 0 OR u.is_guest IS NULL)
               AND u.deleted_at IS NULL"
        );
    }

    foreach ($rows as $row) {
        $daysLeft = max(0, (int) floor((strtotime($row['expiry_date']) - time()) / 86400));

        sendNotification(
            (int) $row['user_id'],
            _t('Subscription Expiry', 'Λήξη Συνδρομής'),
            _t(
                'Your annual subscription expires on ' . formatDate($row['expiry_date']) . '.',
                'Η ετήσια συνδρομή σου λήγει στις ' . formatDate($row['expiry_date']) . '.'
            ),
            'warning',
            $code,
            'profile.php#subscription'
        );
        if (!empty($row['member_email'])) {
            try {
                sendNotificationEmail($code, $row['member_email'], [
                    'member_name' => $row['member_name'],
                    'expiry_date' => formatDate($row['expiry_date']),
                    'days_remaining' => $daysLeft,
                ]);
            } catch (\Exception $e) {
                echo "Email to {$row['member_email']} failed: " . $e->getMessage() . "\n";
            }
        }

        $adminIds = array_column($admins, 'id');
        if (!empty($adminIds)) {
            sendBulkNotifications(
                $adminIds,
                _t('Member Subscription Expiry', 'Λήξη Συνδρομής Μέλους'),
                _t(
                    $row['member_name'] . ' — expires on ' . formatDate($row['expiry_date']) . '.',
                    $row['member_name'] . ' — λήγει στις ' . formatDate($row['expiry_date']) . '.'
                ),
                'info',
                $code,
                'subscriptions.php?user_id=' . $row['user_id'] . '&open_payment=1'
            );
        }

        dbExecute("UPDATE member_subscriptions SET {$col} = 1 WHERE id = ?", [$row['id']]);
        $totalNotified++;
    }

    echo "{$code}: " . count($rows) . " processed\n";
}

echo "Total subscriptions notified: {$totalNotified}\n";
echo "Completed at: " . date('Y-m-d H:i:s') . "\n";
