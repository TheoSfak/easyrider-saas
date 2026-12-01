<?php
/**
 * EasyRide - Daily Reminders (All-in-One)
 * Run this script once daily via Windows Task Scheduler or cron
 *
 * Usage:
 * php C:\xampp\htdocs\easyride\cron_daily.php
 */

// CLI only - prevent web access
if (php_sapi_name() !== 'cli') {
    die('This script can only be run from command line.');
}

require_once __DIR__ . '/bootstrap.php';

echo "==============================================\n";
echo "EasyRide - Daily Reminders\n";
echo "Started at: " . date('Y-m-d H:i:s') . "\n";
echo "==============================================\n\n";

// 1. Task Deadline Reminders
echo "[1/7] Processing Task Deadline Reminders...\n";
include __DIR__ . '/cron_task_reminders.php';
echo "\n";

// 2. Shift Reminders
echo "[2/7] Processing Shift Reminders...\n";
include __DIR__ . '/cron_shift_reminders.php';
echo "\n";

// 3. Incomplete Mission Alerts
echo "[3/7] Processing Incomplete Mission Alerts...\n";
include __DIR__ . '/cron_incomplete_missions.php';
echo "\n";

// 4. Shelf Item Expiry Reminders (skipped when the Απόθεμα/inventory module is disabled)
echo "[4/7] Processing Shelf Item Expiry Reminders...\n";
if (getSetting('inventory_nav_enabled', '0') === '1') {
    include __DIR__ . '/cron_shelf_expiry.php';
} else {
    echo "Skipped: inventory module is disabled.\n";
}
echo "\n";

// 5. Overdue Inventory Booking Reminders (skipped when the Απόθεμα/inventory module is disabled)
echo "[5/7] Processing Overdue Inventory Booking Reminders...\n";
if (getSetting('inventory_nav_enabled', '0') === '1') {
    include __DIR__ . '/cron_inventory_overdue.php';
} else {
    echo "Skipped: inventory module is disabled.\n";
}
echo "\n";

// 6. Citizen Certificate Expiry Reminders
echo "[6/7] Processing Citizen Certificate Expiry Reminders...\n";
include __DIR__ . '/cron_citizen_cert_expiry.php';
echo "\n";

// 7. Member Subscription Expiry Reminders
echo "[7/7] Processing Member Subscription Expiry Reminders...\n";
include __DIR__ . '/cron_subscription_expiry.php';
echo "\n";

echo "==============================================\n";
echo "All reminders completed successfully!\n";
echo "Finished at: " . date('Y-m-d H:i:s') . "\n";
echo "==============================================\n";
