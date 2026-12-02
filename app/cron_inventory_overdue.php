<?php
/**
 * EasyRide - Overdue Inventory Booking Reminders (Run daily via cron)
 * Notifies admins (digest) and each member (personal reminder) about
 * inventory bookings that have become overdue.
 *
 * Usage: php cron_inventory_overdue.php
 * Cron:  0 8 * * * php /path/to/cron_inventory_overdue.php
 */

// CLI or manual admin trigger only
if (php_sapi_name() !== 'cli' && !defined('CRON_MANUAL_RUN')) {
    die('This script can only be run from command line.');
}

if (!defined('VOLUNTEEROPS')) {
    require_once __DIR__ . '/bootstrap.php';
}
require_once __DIR__ . '/includes/inventory-functions.php';

// Check if inventory tables exist
if (!inventoryTablesExist()) {
    echo "Inventory tables do not exist yet. Skipping.\n";
    return;
}

$activeBookings = dbFetchAll("
    SELECT b.id, b.item_id, b.user_id, b.created_at, b.expected_return_date,
           i.name AS item_name, i.barcode, u.name AS user_name
    FROM inventory_bookings b
    JOIN inventory_items i ON b.item_id = i.id
    JOIN users u ON b.user_id = u.id
    WHERE b.status = 'active'
");

$overdue = [];
foreach ($activeBookings as $booking) {
    $status = calculateOverdueStatus($booking['created_at'], $booking['expected_return_date']);
    if ($status['is_overdue']) {
        $booking['days_overdue'] = $status['days_overdue'];
        $overdue[] = $booking;
    }
}

if (empty($overdue)) {
    echo "No overdue inventory bookings found. Done.\n";
    return;
}

$inventoryUrl = rtrim(BASE_URL, '/') . '/inventory-book.php';

// =============================================
// Admin digest (all overdue bookings)
// =============================================
$adminMessage = _t(
    "⏰ OVERDUE INVENTORY BOOKINGS (" . count($overdue) . "):\n",
    "⏰ ΕΚΠΡΟΘΕΣΜΕΣ ΧΡΕΩΣΕΙΣ ΥΛΙΚΩΝ (" . count($overdue) . "):\n"
);
foreach ($overdue as $b) {
    $adminMessage .= _t(
        "• {$b['item_name']} ({$b['barcode']}) — {$b['user_name']}, {$b['days_overdue']} days overdue\n",
        "• {$b['item_name']} ({$b['barcode']}) — {$b['user_name']}, {$b['days_overdue']} ημέρες εκπρόθεσμο\n"
    );
}

$admins = dbFetchAll(
    "SELECT id, email, name FROM users WHERE role IN (?, ?) AND is_active = 1",
    [ROLE_SYSTEM_ADMIN, ROLE_DEPARTMENT_ADMIN]
);

$adminNotified = 0;
foreach ($admins as $admin) {
    sendNotification($admin['id'], _t('Overdue Inventory Bookings', 'Εκπρόθεσμες Χρεώσεις Υλικών'), $adminMessage, 'warning', 'inventory_overdue', 'inventory-book.php');
    $adminNotified++;

    if (!empty($admin['email'])) {
        try {
            sendNotificationEmail('inventory_overdue', $admin['email'], [
                'user_name'     => $admin['name'],
                'details'       => $adminMessage,
                'inventory_url' => $inventoryUrl,
            ]);
        } catch (\Exception $e) {
            echo "Email to {$admin['email']} failed: " . $e->getMessage() . "\n";
        }
    }
}

// =============================================
// Personal reminder per member (their own overdue items)
// =============================================
$byUser = [];
foreach ($overdue as $b) {
    $byUser[$b['user_id']][] = $b;
}

$memberNotified = 0;
foreach ($byUser as $userId => $bookings) {
    $member = dbFetchOne("SELECT id, name, email FROM users WHERE id = ?", [$userId]);
    if (!$member) continue;

    $memberMessage = _t(
        "You have " . count($bookings) . " overdue item(s) to return:\n",
        "Έχετε " . count($bookings) . " εκπρόθεσμο/α υλικό/ά προς επιστροφή:\n"
    );
    foreach ($bookings as $b) {
        $memberMessage .= _t(
            "• {$b['item_name']} ({$b['barcode']}) — {$b['days_overdue']} days overdue\n",
            "• {$b['item_name']} ({$b['barcode']}) — {$b['days_overdue']} ημέρες εκπρόθεσμο\n"
        );
    }

    sendNotification($member['id'], _t('Overdue Inventory Booking', 'Εκπρόθεσμη Χρέωση Υλικού'), $memberMessage, 'warning', 'inventory_overdue', 'inventory-book.php');
    $memberNotified++;

    if (!empty($member['email'])) {
        try {
            sendNotificationEmail('inventory_overdue', $member['email'], [
                'user_name'     => $member['name'],
                'details'       => $memberMessage,
                'inventory_url' => $inventoryUrl,
            ]);
        } catch (\Exception $e) {
            echo "Email to {$member['email']} failed: " . $e->getMessage() . "\n";
        }
    }
}

echo "Overdue inventory check completed.\n";
echo "Overdue bookings: " . count($overdue) . "\n";
echo "Admin notifications sent: {$adminNotified}\n";
echo "Member notifications sent: {$memberNotified}\n";
echo "Completed at: " . date('Y-m-d H:i:s') . "\n";
