<?php
/**
 * EasyRide - Settings (SMTP, Email Templates, Notifications)
 */

require_once __DIR__ . '/bootstrap.php';
requireLogin();
requireRole([ROLE_SYSTEM_ADMIN]);

$pageTitle = _t('Settings', 'Ρυθμίσεις');

// Get active tab
$activeTab = get('tab', 'general');

// Get current settings
$settings = [];
$rows = dbFetchAll("SELECT setting_key, setting_value FROM settings");
foreach ($rows as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}
$inventoryEnabled = (!function_exists('easyride_has_module') || easyride_has_module('inventory')) && (($settings['inventory_nav_enabled'] ?? '0') === '1');

// Defaults
$defaults = [
    'app_name' => 'EasyRide',
    'app_description' => _t('Motorcycle Club Portal', 'Λέσχη Μοτοσικλετιστών'),
    'app_logo' => '',
    'admin_email' => '',
    'timezone' => 'Europe/Athens',
    'date_format' => 'd/m/Y',
    'registration_enabled' => '1',
    'show_register_button' => '0',
    'require_approval' => '0',
    'maintenance_mode' => '0',
    'session_timeout_minutes' => '120',
    'shift_reminder_hours' => '24',
    'resend_mission_hours_before' => '48',
    'resend_mission_enabled' => '1',
    'smtp_host' => '',
    'smtp_port' => '587',
    'smtp_username' => '',
    'smtp_password' => '',
    'smtp_encryption' => 'tls',
    'smtp_from_email' => '',
    'smtp_from_name' => 'EasyRide',
    'inventory_overdue_days' => '3',
    'inventory_barcode_prefix' => 'EZR',
    'inventory_require_location' => '0',
    'inventory_require_notes' => '0',
    'citizen_cert_notify_enabled' => '0',
    'citizen_cert_notify_3months' => '1',
    'citizen_cert_notify_1month' => '1',
    'citizen_cert_notify_1week' => '1',
    'citizen_cert_notify_expired' => '1',
    'google_maps_api_key' => '',
    'ride_ping_interval_seconds' => '10',
    'ride_off_route_threshold_meters' => '350',
    'ride_stationary_window_minutes' => '5',
    'ride_stationary_threshold_meters' => '35',
    'guest_waiver_text' => '',
    'points_enabled' => '1',
    'achievements_enabled' => '1',
    'gamification_nav_enabled' => '0',
    'org_president_name' => '',
    'org_secretary_name' => '',
];

foreach ($defaults as $key => $value) {
    if (!isset($settings[$key])) {
        $settings[$key] = $value;
    }
}

// Get notification settings
$notificationSettings = dbFetchAll("SELECT * FROM notification_settings ORDER BY name");

$testEmailResult = null;

/**
 * Run all health checks and return structured results
 */
function runHealthChecks() {
    $results = ['checks' => [], 'score' => 0, 'total' => 0, 'passed' => 0];
    
    // ── 1. SYSTEM ENVIRONMENT ──
    $env = [];
    
    // PHP version
    $phpVer = PHP_VERSION;
    $env[] = ['label' => 'PHP Version', 'value' => $phpVer, 
              'status' => version_compare($phpVer, '8.0.0', '>=') ? 'ok' : 'error',
              'detail' => version_compare($phpVer, '8.0.0', '>=') ? '' : _t('PHP ≥ 8.0 required', 'Απαιτείται PHP ≥ 8.0')];
    
    // PHP Extensions
    $requiredExt = ['pdo_mysql', 'mbstring', 'json', 'fileinfo', 'openssl'];
    $optionalExt = ['gd', 'zip', 'curl'];
    $missingReq = array_filter($requiredExt, fn($e) => !extension_loaded($e));
    $missingOpt = array_filter($optionalExt, fn($e) => !extension_loaded($e));
    $extCount = count($requiredExt) - count($missingReq);
    $env[] = ['label' => _t('PHP Extensions (required)', 'PHP Extensions (απαιτούμενα)'), 'value' => "$extCount/" . count($requiredExt),
              'status' => empty($missingReq) ? 'ok' : 'error',
              'detail' => empty($missingReq) ? _t('All installed', 'Όλα εγκατεστημένα') : _t('Missing: ', 'Λείπουν: ') . implode(', ', $missingReq)];
    if (!empty($missingOpt)) {
        $env[] = ['label' => _t('PHP Extensions (optional)', 'PHP Extensions (προαιρετικά)'), 'value' => (count($optionalExt) - count($missingOpt)) . '/' . count($optionalExt),
                  'status' => 'warning', 'detail' => _t('Missing: ', 'Λείπουν: ') . implode(', ', $missingOpt)];
    }
    
    // MySQL version
    try {
        $mysqlVer = dbFetchValue("SELECT VERSION()");
        $env[] = ['label' => 'MySQL Version', 'value' => $mysqlVer, 'status' => 'ok', 'detail' => ''];
    } catch (Exception $e) {
        $env[] = ['label' => 'MySQL Version', 'value' => 'N/A', 'status' => 'error', 'detail' => $e->getMessage()];
    }
    
    // Timezone sync
    $phpTz = date_default_timezone_get();
    try {
        $mysqlTz = dbFetchValue("SELECT @@session.time_zone");
        $phpOffset = (new DateTime('now', new DateTimeZone($phpTz)))->format('P');
        $tzMatch = ($mysqlTz === $phpOffset || $mysqlTz === $phpTz);
        $env[] = ['label' => 'Timezone Sync', 'value' => "PHP: $phpTz | MySQL: $mysqlTz",
                  'status' => $tzMatch ? 'ok' : 'warning',
                  'detail' => $tzMatch ? _t('Synchronized', 'Συγχρονισμένα') : _t('Timezone mismatch', 'Ασυμφωνία timezone')];
    } catch (Exception $e) {
        $env[] = ['label' => 'Timezone', 'value' => $phpTz, 'status' => 'warning', 'detail' => _t('Could not verify MySQL timezone', 'Δεν ήταν δυνατός ο έλεγχος MySQL timezone')];
    }
    
    // Debug mode
    $debugOn = defined('DEBUG_MODE') && DEBUG_MODE;
    $env[] = ['label' => 'Debug Mode', 'value' => $debugOn ? _t('ACTIVE', 'ΕΝΕΡΓΟ') : _t('Inactive', 'Ανενεργό'),
              'status' => $debugOn ? 'warning' : 'ok',
              'detail' => $debugOn ? _t('Disable in production', 'Απενεργοποιήστε το σε production') : ''];
    
    // PHP settings
    $env[] = ['label' => 'Memory Limit', 'value' => ini_get('memory_limit'), 'status' => 'ok', 'detail' => ''];
    $env[] = ['label' => 'Upload Max Size', 'value' => ini_get('upload_max_filesize'), 'status' => 'ok', 'detail' => ''];
    $env[] = ['label' => 'Post Max Size', 'value' => ini_get('post_max_size'), 'status' => 'ok', 'detail' => ''];
    $env[] = ['label' => 'Max Execution Time', 'value' => ini_get('max_execution_time') . 's', 'status' => 'ok', 'detail' => ''];
    
    // App version
    $env[] = ['label' => 'App Version', 'value' => APP_VERSION, 'status' => 'ok', 'detail' => ''];
    
    $results['checks']['environment'] = $env;
    
    // ── 2. FILE SYSTEM ──
    $fs = [];
    $dirs = [
        'uploads' => rtrim(appUploadPath(), '/\\'),
        'uploads/logos' => rtrim(appUploadPath('logos'), '/\\'),
        'uploads/documents' => rtrim(appUploadPath('documents'), '/\\'),
        'uploads/photos' => rtrim(appUploadPath('photos'), '/\\'),
        'uploads/profile_photos' => rtrim(appUploadPath('profile_photos'), '/\\'),
        'exports' => __DIR__ . '/exports',
    ];
    $missingDirs = 0;
    foreach ($dirs as $name => $path) {
        $exists = is_dir($path);
        $writable = $exists && is_writable($path);
        if (!$exists) {
            $fs[] = ['label' => $name . '/', 'value' => _t('Does not exist', 'Δεν υπάρχει'), 'status' => 'error', 'detail' => _t('Needs creation', 'Χρειάζεται δημιουργία')];
            $missingDirs++;
        } elseif (!$writable) {
            $fs[] = ['label' => $name . '/', 'value' => _t('Not writable', 'Μη εγγράψιμο'), 'status' => 'warning', 'detail' => _t('Check permissions', 'Ελέγξτε τα δικαιώματα')];
        } else {
            $fs[] = ['label' => $name . '/', 'value' => 'OK', 'status' => 'ok', 'detail' => _t('Writable', 'Εγγράψιμο')];
        }
    }
    
    // Disk space
    $freeSpace = @disk_free_space(__DIR__);
    if ($freeSpace !== false) {
        $freeGB = round($freeSpace / (1024*1024*1024), 1);
        $fs[] = ['label' => _t('Free disk space', 'Ελεύθερος χώρος δίσκου'), 'value' => $freeGB . ' GB',
                 'status' => $freeGB > 1 ? 'ok' : ($freeGB > 0.2 ? 'warning' : 'error'),
                 'detail' => $freeGB < 1 ? _t('Low free disk space', 'Χαμηλός ελεύθερος χώρος') : ''];
    }
    
    $results['checks']['filesystem'] = $fs;
    $results['missing_dirs'] = $missingDirs;
    
    // ── 3. DATABASE STRUCTURE ──
    $dbStruct = [];
    
    $expectedTables = [
        'achievements', 'audit_logs', 'certificate_types', 'citizen_certificate_types',
        'citizen_certificates', 'citizens', 'departments', 'documents', 'email_logs',
        'email_templates', 'exam_attempts', 'inventory_bookings', 'inventory_categories',
        'inventory_items', 'inventory_kit_items', 'inventory_kits', 'inventory_locations', 'inventory_notes',
        'inventory_shelf_items', 'mission_chat_messages', 'mission_debriefs', 'mission_types',
        'missions', 'newsletter_sends', 'newsletter_unsubscribes', 'newsletters',
        'notification_settings', 'notifications', 'participation_requests', 'password_reset_tokens',
        'quiz_attempts', 'settings', 'shifts', 'skill_categories', 'skills', 'subtasks',
        'task_assignments', 'task_comments', 'tasks', 'training_categories', 'training_exam_questions',
        'training_exams', 'training_materials', 'training_quiz_questions', 'training_quizzes',
        'training_user_progress', 'user_achievements', 'user_answers', 'user_notification_preferences',
        'user_skills', 'users', 'member_certificates', 'member_documents', 'member_pings',
        'member_points', 'member_positions',
        // additional tables
        'complaints', 'migrations', 'member_profiles',
    ];
    
    try {
        $actualTables = appShowTenantTables(db());
        $missing = array_diff($expectedTables, $actualTables);
        $extra = array_diff($actualTables, $expectedTables);
        
        $dbStruct[] = ['label' => _t('Database tables', 'Πίνακες βάσης'), 'value' => count($actualTables) . '/' . count($expectedTables) . ' ' . _t('expected', 'αναμενόμενοι'),
                       'status' => empty($missing) ? 'ok' : 'error',
                       'detail' => empty($missing) ? _t('All tables exist', 'Όλοι οι πίνακες υπάρχουν') : _t('Missing: ', 'Λείπουν: ') . implode(', ', $missing)];
        if (!empty($extra)) {
            $dbStruct[] = ['label' => _t('Extra tables', 'Επιπλέον πίνακες'), 'value' => count($extra),
                           'status' => 'warning', 'detail' => implode(', ', $extra)];
        }
    } catch (Exception $e) {
        $dbStruct[] = ['label' => _t('Database tables', 'Πίνακες βάσης'), 'value' => _t('Error', 'Σφάλμα'), 'status' => 'error', 'detail' => $e->getMessage()];
    }
    
    // Migration version
    try {
        $dbVersion = (int) dbFetchValue("SELECT setting_value FROM settings WHERE setting_key = 'db_schema_version'");
        $latestVersion = DB_SCHEMA_VERSION;
        $dbStruct[] = ['label' => 'Schema Version', 'value' => "$dbVersion / $latestVersion",
                       'status' => ($dbVersion >= $latestVersion) ? 'ok' : 'warning',
                       'detail' => ($dbVersion >= $latestVersion) ? _t('Up to date', 'Ενημερωμένο') : _t('Migrations pending', 'Εκκρεμούν migrations')];
    } catch (Exception $e) {
        $dbStruct[] = ['label' => 'Schema Version', 'value' => 'N/A', 'status' => 'warning', 'detail' => _t('Not found', 'Δεν βρέθηκε')];
    }
    
    // Table sizes
    try {
        $dbName = DB_NAME;
        $activePrefix = appTenantTablePrefix();
        if ($activePrefix !== '') {
            $likePrefix = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $activePrefix) . '%';
            $tableSizes = dbFetchAll("
                SELECT TABLE_NAME, TABLE_ROWS, 
                       ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024 / 1024, 2) AS size_mb,
                       ROUND(DATA_LENGTH / 1024 / 1024, 2) AS data_mb,
                       ROUND(INDEX_LENGTH / 1024 / 1024, 2) AS index_mb
                FROM INFORMATION_SCHEMA.TABLES 
                WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE ?
                ORDER BY (DATA_LENGTH + INDEX_LENGTH) DESC
            ", [$dbName, $likePrefix]);
            foreach ($tableSizes as &$tsRow) {
                $tName = (string)$tsRow['TABLE_NAME'];
                if (str_starts_with($tName, $activePrefix)) {
                    $tsRow['TABLE_NAME'] = substr($tName, strlen($activePrefix));
                }
            }
            unset($tsRow);
        } else {
            $tableSizes = dbFetchAll("
                SELECT TABLE_NAME, TABLE_ROWS, 
                       ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024 / 1024, 2) AS size_mb,
                       ROUND(DATA_LENGTH / 1024 / 1024, 2) AS data_mb,
                       ROUND(INDEX_LENGTH / 1024 / 1024, 2) AS index_mb
                FROM INFORMATION_SCHEMA.TABLES 
                WHERE TABLE_SCHEMA = ? 
                ORDER BY (DATA_LENGTH + INDEX_LENGTH) DESC
            ", [$dbName]);
        }
        
        $totalSize = 0;
        $totalRows = 0;
        $topTables = [];
        foreach ($tableSizes as $i => $ts) {
            $totalSize += (float)$ts['size_mb'];
            $totalRows += (int)$ts['TABLE_ROWS'];
            if ($i < 5) {
                $topTables[] = $ts['TABLE_NAME'] . ' (' . number_format($ts['TABLE_ROWS']) . ' rows, ' . $ts['size_mb'] . ' MB)';
            }
        }
        
        $dbStruct[] = ['label' => _t('Database size', 'Μέγεθος βάσης'), 'value' => round($totalSize, 2) . ' MB',
                       'status' => 'ok', 'detail' => number_format($totalRows) . ' ' . _t('total rows', 'συνολικές εγγραφές')];
        $dbStruct[] = ['label' => _t('Top 5 tables', 'Top 5 πίνακες'), 'value' => '',
                       'status' => 'ok', 'detail' => implode(' | ', $topTables)];
        
        $results['table_sizes'] = $tableSizes;
    } catch (Exception $e) {
        $dbStruct[] = ['label' => _t('Database size', 'Μέγεθος βάσης'), 'value' => 'N/A', 'status' => 'warning', 'detail' => $e->getMessage()];
    }
    
    $results['checks']['database'] = $dbStruct;
    
    // ── 4. DATA INTEGRITY ──
    $integrity = [];
    
    try {
        // Orphan participation_requests
        $orphanPR = (int) dbFetchValue("SELECT COUNT(*) FROM participation_requests pr LEFT JOIN shifts s ON pr.shift_id = s.id WHERE s.id IS NULL");
        $integrity[] = ['label' => _t('Orphan participations (shift deleted)', 'Ορφανές συμμετοχές (shift deleted)'), 'value' => $orphanPR,
                        'status' => $orphanPR === 0 ? 'ok' : 'warning', 'detail' => $orphanPR > 0 ? _t('Needs cleanup', 'Χρειάζεται καθαρισμός') : ''];
        
        // Orphan shifts
        $orphanShifts = (int) dbFetchValue("SELECT COUNT(*) FROM shifts sh LEFT JOIN missions m ON sh.mission_id = m.id WHERE m.id IS NULL");
        $integrity[] = ['label' => _t('Orphan participation rounds (mission deleted)', 'Ορφανοί Κύκλοι Συμμετοχών (mission deleted)'), 'value' => $orphanShifts,
                        'status' => $orphanShifts === 0 ? 'ok' : 'warning', 'detail' => $orphanShifts > 0 ? _t('Needs cleanup', 'Χρειάζεται καθαρισμός') : ''];
        
        // Orphan member_points
        $orphanPoints = (int) dbFetchValue("SELECT COUNT(*) FROM member_points vp LEFT JOIN users u ON vp.user_id = u.id WHERE u.id IS NULL");
        $integrity[] = ['label' => _t('Orphan points (user deleted)', 'Ορφανοί πόντοι (user deleted)'), 'value' => $orphanPoints,
                        'status' => $orphanPoints === 0 ? 'ok' : 'warning', 'detail' => $orphanPoints > 0 ? _t('Needs cleanup', 'Χρειάζεται καθαρισμός') : ''];
        
        // Orphan notifications
        $orphanNotif = (int) dbFetchValue("SELECT COUNT(*) FROM notifications n LEFT JOIN users u ON n.user_id = u.id WHERE u.id IS NULL");
        $integrity[] = ['label' => _t('Orphan notifications', 'Ορφανές ειδοποιήσεις'), 'value' => $orphanNotif,
                        'status' => $orphanNotif === 0 ? 'ok' : 'warning', 'detail' => $orphanNotif > 0 ? _t('Needs cleanup', 'Χρειάζεται καθαρισμός') : ''];
        
        // Users active but soft-deleted
        $ghostUsers = (int) dbFetchValue("SELECT COUNT(*) FROM users WHERE is_active = 1 AND deleted_at IS NOT NULL");
        $integrity[] = ['label' => _t('Inconsistency (active + deleted)', 'Ασυνέπεια (active + deleted)'), 'value' => $ghostUsers,
                        'status' => $ghostUsers === 0 ? 'ok' : 'warning', 'detail' => $ghostUsers > 0 ? _t('Users marked active and deleted', 'Χρήστες active αλλά deleted') : ''];
        
        // Duplicate emails
        $dupEmails = (int) dbFetchValue("SELECT COUNT(*) FROM (SELECT email, COUNT(*) c FROM users WHERE deleted_at IS NULL GROUP BY email HAVING c > 1) t");
        $integrity[] = ['label' => _t('Duplicate emails', 'Διπλότυπα emails'), 'value' => $dupEmails,
                        'status' => $dupEmails === 0 ? 'ok' : 'error', 'detail' => $dupEmails > 0 ? _t('Duplicate emails exist', 'Υπάρχουν διπλότυπα emails') : ''];
        
        // Approved decisions without decided_by
        $noDecider = (int) dbFetchValue("SELECT COUNT(*) FROM participation_requests WHERE status IN ('APPROVED','REJECTED') AND decided_by IS NULL");
        $integrity[] = ['label' => _t('Decisions without decided_by', 'Αποφάσεις χωρίς decided_by'), 'value' => $noDecider,
                        'status' => $noDecider === 0 ? 'ok' : 'warning', 'detail' => $noDecider > 0 ? _t('Historical data without decider', 'Ιστορικά δεδομένα χωρίς αποφασίζοντα') : ''];
        
        $totalOrphans = $orphanPR + $orphanShifts + $orphanPoints + $orphanNotif;
        $results['total_orphans'] = $totalOrphans;
        
    } catch (Exception $e) {
        $integrity[] = ['label' => _t('Integrity check', 'Έλεγχος ακεραιότητας'), 'value' => _t('Error', 'Σφάλμα'), 'status' => 'error', 'detail' => $e->getMessage()];
    }
    
    $results['checks']['integrity'] = $integrity;
    
    // ── 5. PERFORMANCE ──
    $perf = [];
    
    try {
        // Audit logs size
        $auditCount = (int) dbFetchValue("SELECT COUNT(*) FROM audit_logs");
        $perf[] = ['label' => _t('audit_logs entries', 'Εγγραφές audit_logs'), 'value' => number_format($auditCount),
                   'status' => $auditCount < 50000 ? 'ok' : ($auditCount < 100000 ? 'warning' : 'error'),
                   'detail' => $auditCount >= 50000 ? _t('Consider cleaning up old records', 'Σκεφτείτε καθαρισμό παλαιών εγγραφών') : ''];
        
        // Email logs size
        $emailLogCount = (int) dbFetchValue("SELECT COUNT(*) FROM email_logs");
        $perf[] = ['label' => _t('email_logs entries', 'Εγγραφές email_logs'), 'value' => number_format($emailLogCount),
                   'status' => $emailLogCount < 50000 ? 'ok' : ($emailLogCount < 100000 ? 'warning' : 'error'),
                   'detail' => $emailLogCount >= 50000 ? _t('Consider cleaning up old records', 'Σκεφτείτε καθαρισμό παλαιών εγγραφών') : ''];
        
        // Notifications unread ratio
        $totalNotif = (int) dbFetchValue("SELECT COUNT(*) FROM notifications");
        $unreadNotif = (int) dbFetchValue("SELECT COUNT(*) FROM notifications WHERE read_at IS NULL");
        $perf[] = ['label' => _t('Notifications (unread/total)', 'Ειδοποιήσεις (αδιάβαστες/σύνολο)'), 'value' => number_format($unreadNotif) . '/' . number_format($totalNotif),
                   'status' => ($totalNotif === 0 || ($unreadNotif / max($totalNotif, 1)) < 0.8) ? 'ok' : 'warning',
                   'detail' => ''];
        
    } catch (Exception $e) {
        $perf[] = ['label' => _t('Performance stats', 'Στατιστικά απόδοσης'), 'value' => _t('Error', 'Σφάλμα'), 'status' => 'error', 'detail' => $e->getMessage()];
    }
    
    $results['checks']['performance'] = $perf;
    
    // ── 6. CONFIG & SECURITY ──
    $security = [];
    
    // Admin email
    $adminEmail = getSetting('admin_email', '');
    $security[] = ['label' => 'Admin email', 'value' => !empty($adminEmail) ? $adminEmail : _t('Not configured', 'Μη ρυθμισμένο'),
                   'status' => !empty($adminEmail) ? 'ok' : 'warning', 'detail' => empty($adminEmail) ? _t('Configure in General settings', 'Ρυθμίστε στις Γενικές ρυθμίσεις') : ''];
    
    // SMTP
    $smtpHost = getSetting('smtp_host', '');
    $security[] = ['label' => 'SMTP Email', 'value' => !empty($smtpHost) ? $smtpHost : _t('Not configured', 'Μη ρυθμισμένο'),
                   'status' => !empty($smtpHost) ? 'ok' : 'warning', 'detail' => empty($smtpHost) ? _t('Emails are not sent', 'Τα email δεν αποστέλλονται') : ''];
    
    // System admins exist
    $adminCount = (int) dbFetchValue("SELECT COUNT(*) FROM users WHERE role = 'SYSTEM_ADMIN' AND is_active = 1 AND deleted_at IS NULL");
    $security[] = ['label' => 'System Admins', 'value' => $adminCount,
                   'status' => $adminCount >= 1 ? 'ok' : 'error', 'detail' => $adminCount === 0 ? _t('No active admin exists!', 'Δεν υπάρχει ενεργός admin!') : ''];
    
    // Maintenance mode
    $maintMode = getSetting('maintenance_mode', '0');
    $security[] = ['label' => _t('Maintenance mode', 'Λειτουργία συντήρησης'), 'value' => $maintMode === '1' ? _t('ACTIVE', 'ΕΝΕΡΓΗ') : _t('Inactive', 'Ανενεργή'),
                   'status' => $maintMode === '1' ? 'warning' : 'ok', 'detail' => $maintMode === '1' ? _t('Only admins have access', 'Μόνο admins έχουν πρόσβαση') : ''];
    
    // Email templates
    try {
        $totalTemplates = (int) dbFetchValue("SELECT COUNT(*) FROM email_templates");
        $emptyTemplates = (int) dbFetchValue("SELECT COUNT(*) FROM email_templates WHERE body_html IS NULL OR body_html = ''");
        $security[] = ['label' => 'Email templates', 'value' => $totalTemplates . ' templates',
                       'status' => $emptyTemplates === 0 ? 'ok' : 'warning',
                       'detail' => $emptyTemplates > 0 ? _t("$emptyTemplates empty templates", "$emptyTemplates κενά templates") : _t('All configured', 'Όλα ρυθμισμένα')];
    } catch (Exception $e) { /* skip */ }
    
    // Session lifetime
    $security[] = ['label' => 'Session Lifetime', 'value' => (defined('SESSION_LIFETIME') ? (SESSION_LIFETIME / 60) . ' ' . _t('min', 'λεπτά') : 'Default'),
                   'status' => 'ok', 'detail' => ''];
    
    $results['checks']['security'] = $security;
    
    // ── 7. HEALTH STATS ──
    $stats = [];
    try {
        $totalUsers = (int) dbFetchValue("SELECT COUNT(*) FROM users WHERE deleted_at IS NULL");
        $activeUsers = (int) dbFetchValue("SELECT COUNT(*) FROM users WHERE is_active = 1 AND deleted_at IS NULL");
        $deletedUsers = (int) dbFetchValue("SELECT COUNT(*) FROM users WHERE deleted_at IS NOT NULL");
        $stats[] = ['label' => _t('Users (active / total / deleted)', 'Χρήστες (ενεργοί / σύνολο / διαγραμμένοι)'), 'value' => "$activeUsers / $totalUsers / $deletedUsers", 'status' => 'ok', 'detail' => ''];
        
        $missionsByStatus = dbFetchAll("SELECT status, COUNT(*) as cnt FROM missions WHERE deleted_at IS NULL GROUP BY status");
        $missionStr = implode(', ', array_map(fn($m) => $m['status'] . ': ' . $m['cnt'], $missionsByStatus));
        $stats[] = ['label' => _t('Rides by status', 'Δράσεις κατά κατάσταση'), 'value' => $missionStr ?: _t('None', 'Δεν υπάρχουν'), 'status' => 'ok', 'detail' => ''];
        
        // Last audit entry
        $lastAudit = dbFetchValue("SELECT MAX(created_at) FROM audit_logs");
        $stats[] = ['label' => _t('Last action (audit)', 'Τελευταία ενέργεια (audit)'), 'value' => $lastAudit ? formatDateTime($lastAudit) : _t('Empty', 'Κενό'), 'status' => 'ok', 'detail' => ''];
        
        // Last cron run
        $lastCron = getSetting('cron_last_manual_run', '');
        $stats[] = ['label' => _t('Last cron run', 'Τελευταίο cron run'), 'value' => $lastCron ? formatDateTime($lastCron) : _t('Never', 'Ποτέ'), 
                    'status' => !empty($lastCron) ? 'ok' : 'warning', 'detail' => empty($lastCron) ? _t('Has never run', 'Δεν έχει τρέξει ποτέ') : ''];
        
    } catch (Exception $e) {
        $stats[] = ['label' => _t('Statistics', 'Στατιστικά'), 'value' => _t('Error', 'Σφάλμα'), 'status' => 'error', 'detail' => $e->getMessage()];
    }
    
    $results['checks']['stats'] = $stats;
    
    // ── CALCULATE SCORE ──
    $total = 0;
    $passed = 0;
    foreach ($results['checks'] as $category => $checks) {
        foreach ($checks as $check) {
            $total++;
            if ($check['status'] === 'ok') $passed++;
            elseif ($check['status'] === 'warning') $passed += 0.5;
        }
    }
    $results['total'] = $total;
    $results['passed'] = $passed;
    $results['score'] = $total > 0 ? round(($passed / $total) * 100) : 0;
    
    return $results;
}

if (isPost()) {
    verifyCsrf();
    $action = post('action', 'save_general');
    
    if ($action === 'save_general') {
        // Handle logo upload
        if (!empty($_FILES['app_logo']['name'])) {
            $file = $_FILES['app_logo'];
            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $maxSize = 2 * 1024 * 1024; // 2MB

            // Detect MIME from actual file content, not browser-supplied header
            if (class_exists('finfo')) {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $detectedMime = $finfo->file($file['tmp_name']);
            } else {
                $detectedMime = mime_content_type($file['tmp_name']);
            }
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            if (!in_array($detectedMime, $allowedTypes) || !in_array($ext, $allowedExtensions)) {
                setFlash('error', _t('Invalid file type. Allowed: JPG, PNG, GIF, WebP.', 'Μη αποδεκτός τύπος αρχείου. Επιτρέπονται: JPG, PNG, GIF, WebP.'));
                redirect('settings.php?tab=general');
            }
            
            if ($file['size'] > $maxSize) {
                setFlash('error', _t('File is too large. Maximum size: 2MB.', 'Το αρχείο είναι πολύ μεγάλο. Μέγιστο μέγεθος: 2MB.'));
                redirect('settings.php?tab=general');
            }
            
            // Create logos directory if it doesn't exist
            $uploadDir = appUploadPath('logos/');
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            
            // Delete old logo if exists
            $oldLogo = $settings['app_logo'] ?? '';
            if (!empty($oldLogo) && file_exists($uploadDir . $oldLogo)) {
                unlink($uploadDir . $oldLogo);
            }
            
            // Generate unique filename (use already-validated extension)
            $newFilename = 'logo_' . time() . '.' . $ext;
            
            if (move_uploaded_file($file['tmp_name'], $uploadDir . $newFilename)) {
                // Save logo setting
                $exists = dbFetchValue("SELECT COUNT(*) FROM settings WHERE setting_key = 'app_logo'");
                if ($exists) {
                    dbExecute("UPDATE settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = 'app_logo'", [$newFilename]);
                } else {
                    dbInsert("INSERT INTO settings (setting_key, setting_value, created_at, updated_at) VALUES ('app_logo', ?, NOW(), NOW())", [$newFilename]);
                }
                $settings['app_logo'] = $newFilename;

                // Keep the PWA install icon in sync with the newly-uploaded logo.
                require_once __DIR__ . '/includes/pwa-icons.php';
                if (!regeneratePwaIconsFromImage($uploadDir . $newFilename)) {
                    error_log('regeneratePwaIconsFromImage failed for ' . $uploadDir . $newFilename);
                    setFlash('warning', _t('Logo saved, but updating PWA icons failed.', 'Το λογότυπο αποθηκεύτηκε, αλλά η ενημέρωση των εικονιδίων PWA απέτυχε.'));
                }
            } else {
                setFlash('error', _t('Error saving the file.', 'Σφάλμα κατά την αποθήκευση του αρχείου.'));
                redirect('settings.php?tab=general');
            }
        }
        
        // Handle logo deletion
        if (post('delete_logo') === '1') {
            $uploadDir = appUploadPath('logos/');
            $oldLogo = $settings['app_logo'] ?? '';
            if (!empty($oldLogo) && file_exists($uploadDir . $oldLogo)) {
                unlink($uploadDir . $oldLogo);
            }
            dbExecute("UPDATE settings SET setting_value = '', updated_at = NOW() WHERE setting_key = 'app_logo'");
            $settings['app_logo'] = '';
        }
        
        // Save general settings
        $fieldsToUpdate = [
            'app_name', 'app_description', 'admin_email', 'timezone', 'date_format',
            'registration_enabled', 'show_register_button', 'require_approval', 'maintenance_mode',
            'session_timeout_minutes',
            'shift_reminder_hours', 'resend_mission_hours_before', 'resend_mission_enabled',
            'qr_checkin_enabled',
            'points_enabled', 'achievements_enabled', 'gamification_nav_enabled',
            'inventory_nav_enabled',
            'openweathermap_api_key',
            'google_maps_api_key',
            'org_president_name', 'org_secretary_name',
        ];

        foreach ($fieldsToUpdate as $field) {
            $value = isset($_POST[$field]) ? $_POST[$field] : '';

            if (in_array($field, ['registration_enabled', 'show_register_button', 'require_approval', 'maintenance_mode', 'resend_mission_enabled', 'qr_checkin_enabled', 'points_enabled', 'achievements_enabled', 'gamification_nav_enabled', 'inventory_nav_enabled'])) {
                $value = isset($_POST[$field]) ? '1' : '0';
            }

            // Trim the API keys to avoid whitespace issues from copy-paste
            if (in_array($field, ['openweathermap_api_key', 'google_maps_api_key'])) {
                $value = trim($value);

                // Don't overwrite API key if form was submitted empty (acts like a "keep existing" field)
                if (empty($value) && !empty($settings[$field] ?? '')) {
                    continue;
                }
            }
            
            $exists = dbFetchValue("SELECT COUNT(*) FROM settings WHERE setting_key = ?", [$field]);
            
            if ($exists) {
                dbExecute("UPDATE settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = ?", [$value, $field]);
            } else {
                dbInsert("INSERT INTO settings (setting_key, setting_value, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$field, $value]);
            }
            
            $settings[$field] = $value;
        }
        
        // Clear settings cache after update
        clearSettingsCache();
        
        logAudit('update_settings', 'settings', null, _t('General settings', 'Γενικές ρυθμίσεις'));
        setFlash('success', _t('General settings saved.', 'Οι γενικές ρυθμίσεις αποθηκεύτηκαν.'));
        redirect('settings.php?tab=general');
        
    } elseif ($action === 'save_smtp') {
        // Save SMTP settings
        $smtpFields = ['smtp_host', 'smtp_port', 'smtp_username', 'smtp_password', 'smtp_encryption', 'smtp_from_email', 'smtp_from_name'];
        
        foreach ($smtpFields as $field) {
            $value = post($field, '');
            
            // Don't overwrite password if empty
            if ($field === 'smtp_password' && empty($value) && !empty($settings['smtp_password'])) {
                continue;
            }
            
            $exists = dbFetchValue("SELECT COUNT(*) FROM settings WHERE setting_key = ?", [$field]);
            
            if ($exists) {
                dbExecute("UPDATE settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = ?", [$value, $field]);
            } else {
                dbInsert("INSERT INTO settings (setting_key, setting_value, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$field, $value]);
            }
            
            $settings[$field] = $value;
        }
        
        // Clear settings cache after update
        clearSettingsCache();
        
        logAudit('update_settings', 'settings', null, _t('SMTP Settings', 'Ρυθμίσεις SMTP'));
        setFlash('success', _t('SMTP settings saved.', 'Οι ρυθμίσεις SMTP αποθηκεύτηκαν.'));
        redirect('settings.php?tab=smtp');
        
    } elseif ($action === 'send_test_email') {
        $testTo = post('test_email', '');
        if (!empty($testTo) && filter_var($testTo, FILTER_VALIDATE_EMAIL)) {
            $testEmailResult = sendTestEmail($testTo);
        } else {
            $testEmailResult = ['success' => false, 'message' => _t('Invalid email address', 'Μη έγκυρη διεύθυνση email')];
        }
        $activeTab = 'smtp';
        
    } elseif ($action === 'save_ride') {
        $rideFields = [
            'ride_ping_interval_seconds' => ['min' => 5, 'max' => 300, 'default' => 10],
            'ride_off_route_threshold_meters' => ['min' => 20, 'max' => 5000, 'default' => 350],
            'ride_stationary_window_minutes' => ['min' => 1, 'max' => 60, 'default' => 5],
            'ride_stationary_threshold_meters' => ['min' => 3, 'max' => 500, 'default' => 35],
        ];

        foreach ($rideFields as $field => $bounds) {
            $value = (int)post($field, $bounds['default']);
            if ($value < $bounds['min'] || $value > $bounds['max']) {
                $value = $bounds['default'];
            }

            $exists = dbFetchValue("SELECT COUNT(*) FROM settings WHERE setting_key = ?", [$field]);
            if ($exists) {
                dbExecute("UPDATE settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = ?", [$value, $field]);
            } else {
                dbInsert("INSERT INTO settings (setting_key, setting_value, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$field, $value]);
            }
            $settings[$field] = $value;
        }

        $waiverText = trim(post('guest_waiver_text', ''));
        if ($waiverText !== '') {
            $exists = dbFetchValue("SELECT COUNT(*) FROM settings WHERE setting_key = 'guest_waiver_text'");
            if ($exists) {
                dbExecute("UPDATE settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = 'guest_waiver_text'", [$waiverText]);
            } else {
                dbInsert("INSERT INTO settings (setting_key, setting_value, created_at, updated_at) VALUES ('guest_waiver_text', ?, NOW(), NOW())", [$waiverText]);
            }
            $settings['guest_waiver_text'] = $waiverText;
        }

        clearSettingsCache();
        logAudit('update_settings', 'settings', null, _t('Ride Control Settings', 'Ρυθμίσεις Ride Control'));
        setFlash('success', _t('Ride Control settings saved.', 'Οι ρυθμίσεις Ride Control αποθηκεύτηκαν.'));
        redirect('settings.php?tab=ride');

    } elseif ($action === 'save_inventory' && $inventoryEnabled) {
        // Save inventory settings
        $invFields = ['inventory_overdue_days', 'inventory_barcode_prefix', 'inventory_require_location', 'inventory_require_notes'];
        
        foreach ($invFields as $field) {
            $value = isset($_POST[$field]) ? $_POST[$field] : '';
            
            if (in_array($field, ['inventory_require_location', 'inventory_require_notes'])) {
                $value = isset($_POST[$field]) ? '1' : '0';
            }
            
            $exists = dbFetchValue("SELECT COUNT(*) FROM settings WHERE setting_key = ?", [$field]);
            if ($exists) {
                dbExecute("UPDATE settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = ?", [$value, $field]);
            } else {
                dbInsert("INSERT INTO settings (setting_key, setting_value, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$field, $value]);
            }
            $settings[$field] = $value;
        }
        
        clearSettingsCache();
        logAudit('update_settings', 'settings', null, _t('Inventory Settings', 'Ρυθμίσεις Αποθέματος'));
        setFlash('success', _t('Inventory settings saved.', 'Οι ρυθμίσεις αποθέματος αποθηκεύτηκαν.'));
        redirect('settings.php?tab=inventory');
        
    } elseif ($action === 'save_citizens') {
        // Save member subscription notification settings
        $citizenFields = [
            'citizen_cert_notify_enabled',
            'citizen_cert_notify_3months',
            'citizen_cert_notify_1month',
            'citizen_cert_notify_1week',
            'citizen_cert_notify_expired',
        ];
        
        foreach ($citizenFields as $field) {
            $value = isset($_POST[$field]) ? '1' : '0';
            
            $exists = dbFetchValue("SELECT COUNT(*) FROM settings WHERE setting_key = ?", [$field]);
            if ($exists) {
                dbExecute("UPDATE settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = ?", [$value, $field]);
            } else {
                dbInsert("INSERT INTO settings (setting_key, setting_value, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$field, $value]);
            }
            $settings[$field] = $value;
        }
        
        clearSettingsCache();
        logAudit('update_settings', 'settings', null, _t('Subscription Notification Settings', 'Ρυθμίσεις Συνδρομών'));
        setFlash('success', _t('Subscription notification settings saved.', 'Οι ρυθμίσεις συνδρομών αποθηκεύτηκαν.'));
        redirect('settings.php?tab=citizens');

    } elseif ($action === 'save_dues') {
        $values = [
            'subscription_iris_annual_amount' => (string)max(0, (float)str_replace(',', '.', post('subscription_iris_annual_amount', '30'))),
            'subscription_reactivation_days'  => (string)max(0, min(3650, (int)post('subscription_reactivation_days', 90))),
            'subscription_iris_renewal_days'  => (string)max(0, min(3650, (int)post('subscription_iris_renewal_days', 90))),
            'subscription_iris_tax_id'        => trim(preg_replace('/\D+/', '', post('subscription_iris_tax_id', ''))),
            'subscription_iris_phone'         => trim(preg_replace('/[^0-9+]+/', '', post('subscription_iris_phone', ''))),
        ];
        foreach ($values as $key => $value) {
            $exists = dbFetchValue("SELECT COUNT(*) FROM settings WHERE setting_key = ?", [$key]);
            if ($exists) {
                dbExecute("UPDATE settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = ?", [$value, $key]);
            } else {
                dbInsert("INSERT INTO settings (setting_key, setting_value, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$key, $value]);
            }
            $settings[$key] = $value;
        }
        clearSettingsCache();
        logAudit('update_settings', 'settings', null, _t('Member Dues Settings', 'Ρυθμίσεις Συνδρομών Μελών'));
        setFlash('success', _t('Member dues settings saved.', 'Οι ρυθμίσεις συνδρομών μελών αποθηκεύτηκαν.'));
        redirect('settings.php?tab=dues');

    } elseif ($action === 'save_notifications') {
        // Save notification settings
        foreach ($_POST['notifications'] ?? [] as $code => $enabled) {
            dbExecute("UPDATE notification_settings SET email_enabled = ?, updated_at = NOW() WHERE code = ?", 
                [$enabled ? 1 : 0, $code]);
        }
        
        // Handle unchecked checkboxes
        $allCodes = dbFetchAll("SELECT code FROM notification_settings");
        foreach ($allCodes as $row) {
            if (!isset($_POST['notifications'][$row['code']])) {
                dbExecute("UPDATE notification_settings SET email_enabled = 0, updated_at = NOW() WHERE code = ?", 
                    [$row['code']]);
            }
        }
        
        // Clear settings cache after notification update
        clearSettingsCache();
        
        logAudit('update_settings', 'notification_settings', null, _t('Notification settings', 'Ρυθμίσεις ειδοποιήσεων'));
        setFlash('success', _t('Notification settings saved.', 'Οι ρυθμίσεις ειδοποιήσεων αποθηκεύτηκαν.'));
        redirect('settings.php?tab=notifications');

    } elseif ($action === 'run_cron') {
        $cronJob = post('cron_job', 'all');
        
        // Capture output from cron scripts
        ob_start();
        $startTime = microtime(true);
        $results = [];
        
        // Allow cron scripts to run from web context
        if (!defined('CRON_MANUAL_RUN')) {
            define('CRON_MANUAL_RUN', true);
        }
        
        $cronJobs = [
            'task_reminders'      => ['file' => 'cron_task_reminders.php',      'label' => _t('Task Reminders', 'Υπενθυμίσεις Εργασιών')],
            'shift_reminders'     => ['file' => 'cron_shift_reminders.php',     'label' => _t('Round Reminders', 'Υπενθυμίσεις Κύκλων Συμμετοχών')],
            'incomplete_missions' => ['file' => 'cron_incomplete_missions.php', 'label' => _t('Incomplete Rides', 'Ελλιπείς Δράσεις')],
            'citizen_cert_expiry' => ['file' => 'cron_citizen_cert_expiry.php', 'label' => _t('Subscription Alerts', 'Ειδοποιήσεις Συνδρομών')],
            'subscription_expiry' => ['file' => 'cron_subscription_expiry.php', 'label' => _t('Member Dues Reminders', 'Υπενθυμίσεις Συνδρομών Μελών')],
        ];
        
        $jobsToRun = ($cronJob === 'all') ? array_keys($cronJobs) : [$cronJob];
        
        foreach ($jobsToRun as $jobKey) {
            if (!isset($cronJobs[$jobKey])) continue;
            $job = $cronJobs[$jobKey];
            $file = __DIR__ . '/' . $job['file'];
            if (!file_exists($file)) {
                $results[$jobKey] = ['label' => $job['label'], 'status' => 'error', 'output' => _t('File not found: ', 'Αρχείο δεν βρέθηκε: ') . $job['file']];
                continue;
            }
            ob_start();
            try {
                include $file;
                $output = ob_get_clean();
                $results[$jobKey] = ['label' => $job['label'], 'status' => 'success', 'output' => $output];
            } catch (Exception $e) {
                $output = ob_get_clean();
                $results[$jobKey] = ['label' => $job['label'], 'status' => 'error', 'output' => $output . ' Error: ' . $e->getMessage()];
            }
        }
        
        $elapsed = round(microtime(true) - $startTime, 2);
        ob_end_clean();
        
        // Save last run timestamp
        $lastRunKey = 'cron_last_manual_run';
        $exists = dbFetchValue("SELECT COUNT(*) FROM settings WHERE setting_key = ?", [$lastRunKey]);
        $lastRunValue = date('Y-m-d H:i:s');
        if ($exists) {
            dbExecute("UPDATE settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = ?", [$lastRunValue, $lastRunKey]);
        } else {
            dbInsert("INSERT INTO settings (setting_key, setting_value, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$lastRunKey, $lastRunValue]);
        }
        
        // Store results in session for display
        $_SESSION['cron_results'] = $results;
        $_SESSION['cron_elapsed'] = $elapsed;
        
        $jobLabel = ($cronJob === 'all') ? _t('All jobs', 'Όλες οι εργασίες') : ($cronJobs[$cronJob]['label'] ?? $cronJob);
        logAudit('run_cron', 'system', null, _t('Manual execution: ', 'Χειροκίνητη εκτέλεση: ') . $jobLabel);
        setFlash('success', _t("Execution completed in {$elapsed}s.", "Η εκτέλεση ολοκληρώθηκε σε {$elapsed}s."));
        redirect('settings.php?tab=cron');
        
    } elseif ($action === 'run_health_check') {
        // Run health checks — results stored in session
        $_SESSION['health_results'] = runHealthChecks();
        $_SESSION['health_ran'] = true;
        logAudit('health_check', 'system', null, _t('Health check executed', 'Εκτέλεση ελέγχου υγείας'));
        redirect('settings.php?tab=health');

    } elseif ($action === 'health_fix_dirs') {
        $dirs = [
            rtrim(appUploadPath(), '/\\'),
            rtrim(appUploadPath('logos'), '/\\'),
            rtrim(appUploadPath('documents'), '/\\'),
            rtrim(appUploadPath('photos'), '/\\'),
            rtrim(appUploadPath('profile_photos'), '/\\'),
            __DIR__ . '/exports',
        ];
        $created = 0;
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
                $created++;
            }
        }
        logAudit('health_fix', 'system', null, _t("Created $created folders", "Δημιουργία $created φακέλων"));
        setFlash('success', _t("Successfully created $created folders.", "Δημιουργήθηκαν $created φάκελοι επιτυχώς."));
        redirect('settings.php?tab=health');

    } elseif ($action === 'health_fix_orphans') {
        $fixed = 0;
        // Orphan participation_requests (shift deleted)
        $fixed += dbExecute("DELETE pr FROM participation_requests pr LEFT JOIN shifts s ON pr.shift_id = s.id WHERE s.id IS NULL");
        // Orphan shifts (mission deleted)
        $fixed += dbExecute("DELETE sh FROM shifts sh LEFT JOIN missions m ON sh.mission_id = m.id WHERE m.id IS NULL");
        // Orphan member_points (user deleted)
        $fixed += dbExecute("DELETE vp FROM member_points vp LEFT JOIN users u ON vp.user_id = u.id WHERE u.id IS NULL");
        // Orphan notifications (user deleted)
        $fixed += dbExecute("DELETE n FROM notifications n LEFT JOIN users u ON n.user_id = u.id WHERE u.id IS NULL");
        // Orphan user_achievements (user deleted)
        $fixed += dbExecute("DELETE ua FROM user_achievements ua LEFT JOIN users u ON ua.user_id = u.id WHERE u.id IS NULL");
        logAudit('health_fix', 'system', null, _t("Cleaned up $fixed orphan records", "Καθαρισμός $fixed ορφανών εγγραφών"));
        setFlash('success', _t("Cleaned up $fixed orphan records.", "Καθαρίστηκαν $fixed ορφανές εγγραφές."));
        redirect('settings.php?tab=health');

    } elseif ($action === 'health_optimize') {
        $tables = appShowTenantTables(db());
        $optimized = 0;
        foreach ($tables as $table) {
            try {
                db()->exec("OPTIMIZE TABLE `$table`");
                $optimized++;
            } catch (Exception $e) { /* skip */ }
        }
        logAudit('health_optimize', 'system', null, _t("OPTIMIZE TABLE on $optimized tables", "OPTIMIZE TABLE σε $optimized πίνακες"));
        setFlash('success', _t("Successfully optimized $optimized tables.", "Βελτιστοποιήθηκαν $optimized πίνακες επιτυχώς."));
        redirect('settings.php?tab=health');

    } elseif ($action === 'health_analyze') {
        $tables = appShowTenantTables(db());
        $analyzed = 0;
        foreach ($tables as $table) {
            try {
                db()->exec("ANALYZE TABLE `$table`");
                $analyzed++;
            } catch (Exception $e) { /* skip */ }
        }
        logAudit('health_analyze', 'system', null, _t("ANALYZE TABLE on $analyzed tables", "ANALYZE TABLE σε $analyzed πίνακες"));
        setFlash('success', _t("Statistics analysis on $analyzed tables completed.", "Ανάλυση στατιστικών σε $analyzed πίνακες ολοκληρώθηκε."));
        redirect('settings.php?tab=health');

    } elseif ($action === 'health_cleanup_logs') {
        $months = (int) post('cleanup_months', 6);
        if ($months < 1) $months = 1;
        $deleted = dbExecute("DELETE FROM audit_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL ? MONTH)", [$months]);
        logAudit('health_cleanup', 'audit_logs', null, _t("Deleted $deleted records older than $months months", "Διαγραφή $deleted εγγραφών παλαιότερων $months μηνών"));
        setFlash('success', _t("Deleted $deleted audit log records older than $months months.", "Διαγράφηκαν $deleted εγγραφές audit log παλαιότερες $months μηνών."));
        redirect('settings.php?tab=health');

    } elseif ($action === 'health_cleanup_email_logs') {
        $months = (int) post('cleanup_months', 6);
        if ($months < 1) $months = 1;
        $deleted = dbExecute("DELETE FROM email_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL ? MONTH)", [$months]);
        logAudit('health_cleanup', 'email_logs', null, _t("Deleted $deleted email logs older than $months months", "Διαγραφή $deleted email logs παλαιότερων $months μηνών"));
        setFlash('success', _t("Deleted $deleted email log records older than $months months.", "Διαγράφηκαν $deleted εγγραφές email log παλαιότερες $months μηνών."));
        redirect('settings.php?tab=health');

    } elseif ($action === 'reset_data') {
        $confirmation = post('confirmation', '');
        if ($confirmation !== 'DELETE') {
            setFlash('error', _t('You must type DELETE to confirm.', 'Πρέπει να πληκτρολογήσετε DELETE για επιβεβαίωση.'));
            redirect('settings.php?tab=reset');
        }

        try {
            db()->beginTransaction();

            // Mission activity
            dbExecute("DELETE FROM mission_chat_messages");
            dbExecute("DELETE FROM mission_debriefs");
            dbExecute("DELETE FROM participation_requests");
            dbExecute("DELETE FROM shifts");
            dbExecute("UPDATE missions SET deleted_at = NOW() WHERE deleted_at IS NULL");
            dbExecute("DELETE FROM missions");

            // Legacy gamification data
            dbExecute("DELETE FROM member_points");
            dbExecute("DELETE FROM user_achievements");
            dbExecute("UPDATE users SET total_points = 0, monthly_points = 0");

            // Legacy training history
            dbExecute("DELETE FROM user_answers");
            dbExecute("DELETE FROM exam_attempts");
            dbExecute("DELETE FROM quiz_attempts");
            dbExecute("DELETE FROM training_user_progress");

            // Notifications & audit trail
            dbExecute("DELETE FROM notifications");
            dbExecute("DELETE FROM audit_logs");

            db()->commit();

            logAudit('reset_data', 'system', null, _t('Data reset — full cleanup', 'Επαναφορά δεδομένων — πλήρης καθαρισμός'));
            setFlash('success', _t('Data reset completed successfully. The system is ready.', 'Η επαναφορά δεδομένων ολοκληρώθηκε επιτυχώς. Το σύστημα είναι έτοιμο.'));
            redirect('settings.php?tab=reset');
        } catch (Exception $e) {
            db()->rollBack();
            setFlash('error', _t('Error during reset: ', 'Σφάλμα κατά την επαναφορά: ') . h($e->getMessage()));
            redirect('settings.php?tab=reset');
        }
    } elseif ($action === 'approve_moto_brand') {
        $brandId = (int) post('brand_id');
        dbExecute("UPDATE motorcycle_brands SET is_approved = 1 WHERE id = ?", [$brandId]);
        logAudit('approve', 'motorcycle_brands', $brandId);
        setFlash('success', _t('Brand approved.', 'Η μάρκα εγκρίθηκε.'));
        redirect('settings.php?tab=general');
    } elseif ($action === 'reject_moto_brand') {
        $brandId = (int) post('brand_id');
        dbExecute("DELETE FROM motorcycle_brands WHERE id = ?", [$brandId]);
        logAudit('reject', 'motorcycle_brands', $brandId);
        setFlash('success', _t('Brand rejected.', 'Η μάρκα απορρίφθηκε.'));
        redirect('settings.php?tab=general');
    } elseif ($action === 'approve_moto_model') {
        $modelId = (int) post('model_id');
        dbExecute("UPDATE motorcycle_models SET is_approved = 1 WHERE id = ?", [$modelId]);
        logAudit('approve', 'motorcycle_models', $modelId);
        setFlash('success', _t('Model approved.', 'Το μοντέλο εγκρίθηκε.'));
        redirect('settings.php?tab=general');
    } elseif ($action === 'reject_moto_model') {
        $modelId = (int) post('model_id');
        dbExecute("DELETE FROM motorcycle_models WHERE id = ?", [$modelId]);
        logAudit('reject', 'motorcycle_models', $modelId);
        setFlash('success', _t('Model rejected.', 'Το μοντέλο απορρίφθηκε.'));
        redirect('settings.php?tab=general');
    }
}

// Refresh notification settings
$notificationSettings = dbFetchAll("SELECT * FROM notification_settings ORDER BY name");

// Pending motorcycle brands/models for admin approval
$pendingMotoBrands = dbFetchAll("SELECT id, name, created_at FROM motorcycle_brands WHERE is_approved = 0 ORDER BY created_at ASC");
foreach ($pendingMotoBrands as &$pb) {
    $pb['usage_count'] = (int) dbFetchValue("SELECT COUNT(*) FROM users WHERE motorcycle_brand_id = ?", [$pb['id']]);
}
unset($pb);

$pendingMotoModels = dbFetchAll(
    "SELECT m.id, m.name, m.created_at, b.name AS brand_name
     FROM motorcycle_models m
     JOIN motorcycle_brands b ON m.brand_id = b.id
     WHERE m.is_approved = 0
     ORDER BY m.created_at ASC"
);
foreach ($pendingMotoModels as &$pm) {
    $pm['usage_count'] = (int) dbFetchValue("SELECT COUNT(*) FROM users WHERE motorcycle_model_id = ?", [$pm['id']]);
}
unset($pm);

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0">
        <i class="bi bi-gear me-2"></i><?= _t('System Settings', 'Ρυθμίσεις Συστήματος') ?>
    </h1>
</div>

<?= showFlash() ?>

<?php if ($testEmailResult): ?>
    <div class="alert alert-<?= $testEmailResult['success'] ? 'success' : 'danger' ?> alert-dismissible fade show">
        <strong><?= $testEmailResult['success'] ? _t('Success!', 'Επιτυχία!') : _t('Error!', 'Σφάλμα!') ?></strong>
        <?= h($testEmailResult['message']) ?>
        <?php if (!empty($testEmailResult['log'])): ?>
            <hr>
            <details>
                <summary><?= _t('SMTP Details', 'Λεπτομέρειες SMTP') ?></summary>
                <pre class="mb-0 mt-2" style="font-size: 12px;"><?php foreach ($testEmailResult['log'] as $line): echo h($line) . "\n"; endforeach; ?></pre>
            </details>
        <?php endif; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Tabs -->
<ul class="nav nav-tabs mb-4" role="tablist">
    <li class="nav-item">
        <a class="nav-link <?= $activeTab === 'general' ? 'active' : '' ?>" href="settings.php?tab=general">
            <i class="bi bi-sliders me-1"></i><?= _t('General', 'Γενικά') ?>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $activeTab === 'smtp' ? 'active' : '' ?>" href="settings.php?tab=smtp">
            <i class="bi bi-envelope me-1"></i>SMTP Email
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $activeTab === 'ride' ? 'active' : '' ?>" href="settings.php?tab=ride">
            <i class="bi bi-signpost-split me-1"></i>Ride Control
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $activeTab === 'templates' ? 'active' : '' ?>" href="settings.php?tab=templates">
            <i class="bi bi-file-earmark-code me-1"></i>Email Templates
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $activeTab === 'notifications' ? 'active' : '' ?>" href="settings.php?tab=notifications">
            <i class="bi bi-bell me-1"></i><?= _t('Notifications', 'Ειδοποιήσεις') ?>
        </a>
    </li>
    <?php if ($inventoryEnabled): ?>
    <li class="nav-item">
        <a class="nav-link <?= $activeTab === 'inventory' ? 'active' : '' ?>" href="settings.php?tab=inventory">
            <i class="bi bi-box-seam me-1"></i><?= _t('Inventory', 'Απόθεμα') ?>
        </a>
    </li>
    <?php endif; ?>
    <li class="nav-item">
        <a class="nav-link <?= $activeTab === 'citizens' ? 'active' : '' ?>" href="settings.php?tab=citizens">
            <i class="bi bi-person-vcard me-1"></i><?= _t('Subscriptions', 'Συνδρομές') ?>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $activeTab === 'dues' ? 'active' : '' ?>" href="settings.php?tab=dues">
            <i class="bi bi-cash-coin me-1"></i><?= _t('Member Dues', 'Συνδρομές Μελών') ?>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $activeTab === 'cron' ? 'active' : '' ?>" href="settings.php?tab=cron">
            <i class="bi bi-clock-history me-1"></i>Cron Jobs
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $activeTab === 'health' ? 'active' : '' ?>" href="settings.php?tab=health">
            <i class="bi bi-heart-pulse me-1"></i><?= _t('App Health', 'Υγεία Εφαρμογής') ?>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $activeTab === 'reset' ? 'active' : '' ?> text-danger fw-semibold" href="settings.php?tab=reset">
            <i class="bi bi-trash3 me-1"></i><?= _t('Reset', 'Επαναφορά') ?>
        </a>
    </li>
</ul>

<!-- General Settings Tab -->
<?php if ($activeTab === 'general'): ?>
<form method="post" enctype="multipart/form-data">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="save_general">
    
    <div class="row">
        <div class="col-lg-6">
            <!-- General Settings -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-sliders me-1"></i><?= _t('General Settings', 'Γενικές Ρυθμίσεις') ?></h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Application Name', 'Όνομα Εφαρμογής') ?></label>
                        <input type="text" class="form-control" name="app_name" value="<?= h($settings['app_name']) ?>">
                    </div>
                    
                    <!-- Logo Upload -->
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Logo', 'Λογότυπο') ?></label>
                        <?php if (!empty($settings['app_logo']) && file_exists(appUploadPath('logos/') . $settings['app_logo'])): ?>
                            <div class="mb-2 p-3 bg-light rounded d-flex align-items-center">
                                <img src="uploads/logos/<?= h($settings['app_logo']) ?>" alt="Logo" style="max-height: 50px; max-width: 150px;" class="me-3">
                                <div>
                                    <small class="text-muted d-block"><?= h($settings['app_logo']) ?></small>
                                    <label class="form-check-label">
                                        <input type="checkbox" name="delete_logo" value="1" class="form-check-input">
                                        <span class="text-danger"><?= _t('Delete logo', 'Διαγραφή λογότυπου') ?></span>
                                    </label>
                                </div>
                            </div>
                        <?php endif; ?>
                        <input type="file" class="form-control" name="app_logo" accept="image/*">
                        <small class="text-muted"><?= _t('Max: 2MB. Types: JPG, PNG, GIF, SVG, WebP', 'Μέγιστο: 2MB. Τύποι: JPG, PNG, GIF, SVG, WebP') ?></small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Description', 'Περιγραφή') ?></label>
                        <textarea class="form-control" name="app_description" rows="2"><?= h($settings['app_description']) ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Administrator Email', 'Email Διαχειριστή') ?></label>
                        <input type="email" class="form-control" name="admin_email" value="<?= h($settings['admin_email']) ?>">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><?= _t('President', 'Πρόεδρος') ?> <span class="text-muted fw-normal">(<?= _t('for Participation Certificates', 'για Βεβαιώσεις Συμμετοχής') ?>)</span></label>
                            <input type="text" class="form-control" name="org_president_name" value="<?= h($settings['org_president_name'] ?? '') ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><?= _t('General Secretary', 'Γενικός Γραμματέας') ?> <span class="text-muted fw-normal">(<?= _t('for Participation Certificates', 'για Βεβαιώσεις Συμμετοχής') ?>)</span></label>
                            <input type="text" class="form-control" name="org_secretary_name" value="<?= h($settings['org_secretary_name'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><?= _t('Timezone', 'Ζώνη Ώρας') ?></label>
                            <select class="form-select" name="timezone">
                                <option value="Europe/Athens" <?= $settings['timezone'] === 'Europe/Athens' ? 'selected' : '' ?>><?= _t('Greece (Athens)', 'Ελλάδα (Athens)') ?></option>
                                <option value="Europe/London" <?= $settings['timezone'] === 'Europe/London' ? 'selected' : '' ?>>UK (London)</option>
                                <option value="UTC" <?= $settings['timezone'] === 'UTC' ? 'selected' : '' ?>>UTC</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><?= _t('Date Format', 'Μορφή Ημ/νίας') ?></label>
                            <select class="form-select" name="date_format">
                                <option value="d/m/Y" <?= $settings['date_format'] === 'd/m/Y' ? 'selected' : '' ?>>31/12/2024</option>
                                <option value="Y-m-d" <?= $settings['date_format'] === 'Y-m-d' ? 'selected' : '' ?>>2024-12-31</option>
                                <option value="d.m.Y" <?= $settings['date_format'] === 'd.m.Y' ? 'selected' : '' ?>>31.12.2024</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Access Settings -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-shield-lock me-1"></i><?= _t('Access', 'Πρόσβαση') ?></h5>
                </div>
                <div class="card-body">
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="registration_enabled" id="regEnabled"
                               <?= $settings['registration_enabled'] === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="regEnabled">
                            <?= _t('Allow new user registration', 'Επιτρέπεται η εγγραφή νέων χρηστών') ?>
                        </label>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="show_register_button" id="showRegBtn"
                               <?= ($settings['show_register_button'] ?? '0') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="showRegBtn">
                            <?= _t('Show register button on login page', 'Εμφάνιση κουμπιού εγγραφής στη σελίδα σύνδεσης') ?>
                        </label>
                        <div class="form-text"><?= _t('If disabled, users will not see a registration link on the login page.', 'Αν είναι απενεργοποιημένο, οι χρήστες δεν βλέπουν σύνδεσμο εγγραφής στο login.') ?></div>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="require_approval" id="reqApproval"
                               <?= $settings['require_approval'] === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="reqApproval">
                            <?= _t('Require approval for new accounts', 'Απαιτείται έγκριση νέων λογαριασμών') ?>
                        </label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="maintenance_mode" id="maintenance"
                               <?= $settings['maintenance_mode'] === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label text-danger" for="maintenance">
                            <strong><?= _t('Maintenance Mode', 'Λειτουργία Συντήρησης') ?></strong> (<?= _t('only administrators have access', 'μόνο διαχειριστές έχουν πρόσβαση') ?>)
                        </label>
                    </div>
                    <hr>
                    <div class="mb-0">
                        <label class="form-label" for="sessionTimeout"><i class="bi bi-clock-history me-1"></i><?= _t('Auto-logout after inactivity (minutes)', 'Αυτόματη αποσύνδεση μετά από αδράνεια (λεπτά)') ?></label>
                        <input type="number" class="form-control" name="session_timeout_minutes" id="sessionTimeout"
                               value="<?= h($settings['session_timeout_minutes'] ?? '120') ?>" min="5" max="1440" style="max-width:200px;">
                        <div class="form-text"><?= _t('If the user is inactive for this many minutes, they are logged out automatically. (5-1440 minutes)', 'Αν ο χρήστης είναι ανενεργός για τόσα λεπτά, αποσυνδέεται αυτόματα. (5-1440 λεπτά)') ?></div>
                    </div>
                </div>
            </div>

            <!-- Points & Achievements -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-trophy me-1"></i><?= _t('Points &amp; Achievements', 'Πόντοι &amp; Επιτεύγματα') ?></h5>
                </div>
                <div class="card-body">
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="points_enabled" id="pointsEnabled"
                               <?= ($settings['points_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="pointsEnabled">
                            <?= _t('Enable points', 'Ενεργοποίηση πόντων') ?>
                        </label>
                        <div class="form-text"><?= _t('Members earn points when attendance is recorded in a participation round.', 'Τα μέλη κερδίζουν πόντους όταν καταγράφεται παρουσία σε κύκλο συμμετοχών.') ?></div>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="achievements_enabled" id="achievementsEnabled"
                               <?= ($settings['achievements_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="achievementsEnabled">
                            <?= _t('Enable achievements (badges)', 'Ενεργοποίηση επιτευγμάτων (badges)') ?>
                        </label>
                        <div class="form-text"><?= _t('Award <a href="achievements.php">achievements</a> for milestones (rides, missions, hours, kilometers, etc.).', 'Απονομή <a href="achievements.php">επιτευγμάτων</a> για ορόσημα (βόλτες, αποστολές, ώρες, χιλιόμετρα κ.λπ.).') ?></div>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="gamification_nav_enabled" id="gamificationNavEnabled"
                               <?= ($settings['gamification_nav_enabled'] ?? '0') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="gamificationNavEnabled">
                            <?= _t('Show in navigation menu (Leaderboard, Achievements)', 'Εμφάνιση στο μενού (Βαθμολογία, Επιτεύγματα)') ?>
                        </label>
                        <div class="form-text"><?= _t('Without this, points/achievements continue to be calculated, but members do not see any related menu links.', 'Χωρίς αυτό, οι πόντοι/επιτεύγματα συνεχίζουν να υπολογίζονται αλλά τα μέλη δεν βλέπουν κανέναν σχετικό σύνδεσμο.') ?></div>
                    </div>
                </div>
            </div>

            <!-- Inventory Module -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-box-seam me-1"></i><?= _t('Equipment Inventory', 'Απόθεμα Υλικών') ?></h5>
                </div>
                <div class="card-body">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="inventory_nav_enabled" id="inventoryNavEnabled"
                               <?= ($settings['inventory_nav_enabled'] ?? '0') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="inventoryNavEnabled">
                            <?= _t('Enable equipment inventory system (QR checkouts/returns)', 'Ενεργοποίηση συστήματος υλικών (QR χρεώσεις/επιστροφές)') ?>
                        </label>
                        <div class="form-text"><?= _t('Shows the "Inventory" menu to full members (not trainees) and unlocks the "Inventory" settings tab below.', 'Εμφανίζει το μενού "Απόθεμα" στα κανονικά μέλη (όχι στα δοκιμαστικά) και ξεκλειδώνει την καρτέλα ρυθμίσεων "Απόθεμα" παρακάτω.') ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <!-- Notification Settings -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-bell me-1"></i><?= _t('Notification Settings', 'Ρυθμίσεις Ειδοποιήσεων') ?></h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="shift_reminder_hours" class="form-label"><?= _t('Participation Round / Ride Reminder (hours before)', 'Υπενθύμιση Κύκλου Συμμετοχών / Διαδρομής (ώρες πριν)') ?></label>
                        <input type="number" class="form-control" id="shift_reminder_hours" name="shift_reminder_hours" 
                               value="<?= h($settings['shift_reminder_hours']) ?>" min="1" max="168" required>
                        <small class="text-muted"><?= _t('How many hours before the ride participation round to send a reminder (default: 24)', 'Πόσες ώρες πριν τον Κύκλο Συμμετοχών της δράσης να στέλνεται υπενθύμιση (προεπιλογή: 24)') ?></small>
                    </div>
                    
                    <hr>
                    
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="resend_mission_enabled" id="resendMission"
                               <?= $settings['resend_mission_enabled'] === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="resendMission">
                            <strong><?= _t('Resend Ride if not yet filled', 'Ξαναστείλε Δράση αν δεν έχει συμπληρωθεί') ?></strong>
                        </label>
                    </div>
                    
                    <div class="mb-3">
                        <label for="resend_mission_hours_before" class="form-label"><?= _t('Resend Ride (hours before)', 'Ξαναστείλε Δράση (ώρες πριν)') ?></label>
                        <input type="number" class="form-control" id="resend_mission_hours_before" name="resend_mission_hours_before" 
                               value="<?= h($settings['resend_mission_hours_before']) ?>" min="1" max="720" required>
                        <small class="text-muted"><?= _t('If a participation round is not full, email members X hours before (default: 48)', 'Αν ένας κύκλος συμμετοχών δεν έχει συμπληρωθεί, στείλε email προς τα μέλη Χ ώρες πριν (προεπιλογή: 48)') ?></small>
                    </div>
                    
                    <hr>
                    <h6 class="text-muted"><i class="bi bi-terminal me-1"></i>Cron Jobs (Linux)</h6>
                    <p class="small text-muted mb-2"><?= _t('Add the following commands to crontab (<code>crontab -e</code>). Adjust the path for your server:', 'Προσθέστε τις παρακάτω εντολές στο crontab (<code>crontab -e</code>). Αλλάξτε το path ανάλογα με τον server σας:') ?></p>
                    <div class="bg-dark text-light p-3 rounded small" style="font-family: monospace; white-space: pre-wrap;">
# <?= _t('All active clubs daily tasks (08:00)', 'Καθημερινές εργασίες για όλες τις ενεργές λέσχες (08:00)') ?>
0 8 * * * /usr/bin/php /path/to/easyride-saas/saas/cron_all_tenants.php --script=cron_daily.php

# <?= _t('SaaS Dunning & 24h Demo Reset (01:00)', 'Έλεγχος συνδρομών SaaS & επαναφορά Demo (01:00)') ?>
0 1 * * * /usr/bin/php /path/to/easyride-saas/saas/cron_dunning.php

# <?= _t('Single-club participation round reminders (every 6 hours)', 'Υπενθυμίσεις Κύκλων Συμμετοχών για συγκεκριμένη λέσχη (κάθε 6 ώρες)') ?>
0 */6 * * * /usr/bin/php /path/to/easyride-saas/app/cron_shift_reminders.php --club=<?= htmlspecialchars(defined('EASYRIDE_TENANT_SLUG') ? EASYRIDE_TENANT_SLUG : 'your-club') ?></div>
                    <small class="text-muted mt-2 d-block">
                        <i class="bi bi-info-circle me-1"></i><?= _t('Replace <code>/path/to/easyride-saas</code> with the full installation path on your server.', 'Αντικαταστήστε <code>/path/to/easyride-saas</code> με το πλήρες path εγκατάστασης στον server σας.') ?>
                    </small>
                </div>
            </div>
            
            <!-- System Info -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-info-circle me-1"></i><?= _t('System Information', 'Πληροφορίες Συστήματος') ?></h5>
                </div>
                <div class="card-body">
                    <table class="table table-sm mb-0">
                        <tr>
                            <td><?= _t('Version', 'Έκδοση') ?></td>
                            <td><strong><?= APP_VERSION ?></strong></td>
                        </tr>
                        <tr>
                            <td>PHP</td>
                            <td><?= PHP_VERSION ?></td>
                        </tr>
                        <tr>
                            <td>MySQL</td>
                            <td><?= dbFetchValue("SELECT VERSION()") ?></td>
                        </tr>
                        <tr>
                            <td><?= _t('Users', 'Χρήστες') ?></td>
                            <td><?= dbFetchValue("SELECT COUNT(*) FROM users WHERE is_active = 1") ?></td>
                        </tr>
                        <tr>
                            <td><?= _t('Rides', 'Δράσεις') ?></td>
                            <td><?= dbFetchValue("SELECT COUNT(*) FROM missions WHERE deleted_at IS NULL") ?></td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- Weather API Settings -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-cloud-sun me-1"></i><?= _t('Weather Settings', 'Ρυθμίσεις Καιρού') ?></h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label" for="weatherApiKey">OpenWeatherMap API Key</label>
                        <input type="password" class="form-control" id="weatherApiKey"
                               name="openweathermap_api_key"
                               autocomplete="new-password"
                               placeholder="<?= !empty($settings['openweathermap_api_key'] ?? '') ? '••••••••' : _t('Enter your API key', 'Εισάγετε το API key σας') ?>">
                        <div class="form-text">
                            <?= _t('Required to display weather forecasts on rides.', 'Απαιτείται για την εμφάνιση πρόβλεψης καιρού στις δράσεις.') ?>
                            <a href="https://openweathermap.org/appid" target="_blank" rel="noopener noreferrer"><?= _t('Free signup on OpenWeatherMap', 'Δωρεάν εγγραφή στο OpenWeatherMap') ?></a>
                        </div>
                    </div>
                    <?php if (!empty($settings['openweathermap_api_key'] ?? '')): ?>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <div class="alert alert-success py-1 px-2 mb-0 small flex-grow-1">
                            <i class="bi bi-check-circle me-1"></i><?= _t('API Key is configured', 'API Key έχει οριστεί') ?>
                        </div>
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="btnTestWeatherKey">
                            <i class="bi bi-plug me-1"></i><?= _t('Test connection', 'Έλεγχος σύνδεσης') ?>
                        </button>
                    </div>
                    <div id="weatherTestResult" class="mt-2" style="display:none;"></div>
                    <?php else: ?>
                    <div class="alert alert-secondary py-1 px-2 mb-0 small">
                        <i class="bi bi-info-circle me-1"></i><?= _t('Without an API key, weather forecasts are hidden on rides', 'Χωρίς API key η πρόβλεψη καιρού δεν εμφανίζεται στις δράσεις') ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Google Maps Routing Settings -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-sign-turn-right me-1"></i><?= _t('Google Route Planning', 'Google Routing Διαδρομών') ?></h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label" for="googleMapsApiKey">Google Maps API Key</label>
                        <input type="password" class="form-control" id="googleMapsApiKey"
                               name="google_maps_api_key"
                               autocomplete="new-password"
                               placeholder="<?= !empty($settings['google_maps_api_key'] ?? '') ? '••••••••' : _t('Enter your API key', 'Εισάγετε το API key σας') ?>">
                        <div class="form-text">
                            <?= _t('With an API key, routes snap to roads (Routes API) with real distance and riding time. Requires an enabled <strong>Routes API</strong> in <a href="https://console.cloud.google.com/google/maps-apis" target="_blank" rel="noopener noreferrer">Google Cloud Console</a>.', 'Με API key οι διαδρομές «κουμπώνουν» στους δρόμους (Routes API) με πραγματική απόσταση και χρόνο οδήγησης. Απαιτεί ενεργό <strong>Routes API</strong> στο <a href="https://console.cloud.google.com/google/maps-apis" target="_blank" rel="noopener noreferrer">Google Cloud Console</a>.') ?>
                        </div>
                        <button class="btn btn-sm btn-outline-secondary mt-2" type="button" data-bs-toggle="collapse" data-bs-target="#mapsApiKeyGuide">
                            <i class="bi bi-question-circle me-1"></i><?= _t('How do I get an API Key?', 'Πώς βγάζω το API Key;') ?>
                        </button>
                        <div class="collapse mt-2" id="mapsApiKeyGuide">
                            <div class="card card-body bg-light small">
                                <p class="fw-semibold mb-2"><?= _t('Step by step — Google Cloud Console', 'Βήμα προς βήμα — Google Cloud Console') ?></p>
                                <ol class="mb-2 ps-3">
                                    <li class="mb-2">
                                        <?= _t('Create (or select) a project in <a href="https://console.cloud.google.com/projectcreate" target="_blank" rel="noopener noreferrer">Google Cloud Console — New Project</a>.', 'Δημιούργησε (ή επίλεξε) ένα project στο <a href="https://console.cloud.google.com/projectcreate" target="_blank" rel="noopener noreferrer">Google Cloud Console — New Project</a>.') ?>
                                    </li>
                                    <li class="mb-2">
                                        <?= _t('Enable a billing account for the project (required by Google, includes free monthly credit): <a href="https://console.cloud.google.com/billing" target="_blank" rel="noopener noreferrer">Billing</a>.', 'Ενεργοποίησε billing account για το project (απαιτείται από τη Google, υπάρχει δωρεάν μηνιαίο credit): <a href="https://console.cloud.google.com/billing" target="_blank" rel="noopener noreferrer">Billing</a>.') ?>
                                    </li>
                                    <li class="mb-2">
                                        <?= _t('Enable the <strong>Routes API</strong> for the project: <a href="https://console.cloud.google.com/apis/library/routes.googleapis.com" target="_blank" rel="noopener noreferrer">Routes API — Enable</a>.', 'Ενεργοποίησε το <strong>Routes API</strong> για το project: <a href="https://console.cloud.google.com/apis/library/routes.googleapis.com" target="_blank" rel="noopener noreferrer">Routes API — Enable</a>.') ?>
                                    </li>
                                    <li class="mb-2">
                                        <?= _t('Create an API key from the credentials page: <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener noreferrer">Credentials → Create Credentials → API key</a>.', 'Δημιούργησε API key από τη σελίδα credentials: <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener noreferrer">Credentials → Create Credentials → API key</a>.') ?>
                                    </li>
                                    <li class="mb-2">
                                        <?= _t('(Recommended) Restrict the key so it only works with the <strong>Routes API</strong> — click the key you just created in <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener noreferrer">Credentials</a> and under "API restrictions" choose "Restrict key" → Routes API.', '(Συνιστάται) Περιόρισε το key ώστε να δουλεύει μόνο με το <strong>Routes API</strong> — κάνε κλικ στο key που μόλις δημιούργησες, στο <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener noreferrer">Credentials</a> και κάτω από «API restrictions» επίλεξε «Restrict key» → Routes API.') ?>
                                    </li>
                                    <li>
                                        <?= _t('Copy the key (format <code>AIza...</code>) and paste it above, then click Save.', 'Αντίγραψε το key (μορφή <code>AIza...</code>) και επικόλλησέ το εδώ πάνω, μετά πάτα Αποθήκευση.') ?>
                                    </li>
                                </ol>
                                <p class="mb-0 text-muted">
                                    <?= _t('Without an API key, EasyRide continues working normally — calculating distance/time via straight-line estimates instead of road routing.', 'Χωρίς API key το EasyRide συνεχίζει να λειτουργεί κανονικά — υπολογίζει απόσταση/χρόνο με εκτίμηση σε ευθεία γραμμή αντί για πραγματική διαδρομή.') ?>
                                </p>
                            </div>
                        </div>
                    </div>
                    <?php if (!empty($settings['google_maps_api_key'] ?? '')): ?>
                    <div class="alert alert-success py-1 px-2 mb-0 small">
                        <i class="bi bi-check-circle me-1"></i><?= _t('API Key is configured — new routes will be calculated via Google', 'API Key έχει οριστεί — οι νέες διαδρομές θα υπολογίζονται μέσω Google') ?>
                    </div>
                    <?php else: ?>
                    <div class="alert alert-secondary py-1 px-2 mb-0 small">
                        <i class="bi bi-info-circle me-1"></i><?= _t('Without an API key, straight-line distance/time estimates are used', 'Χωρίς API key χρησιμοποιείται η εκτίμηση απόστασης/χρόνου σε ευθεία γραμμή') ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

            <!-- QR Check-in Settings -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-qr-code me-1"></i><?= _t('QR Attendance Check-in', 'QR Check-in Παρουσίας') ?></h5>
                </div>
                <div class="card-body">
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="qr_checkin_enabled" id="qrCheckinEnabled"
                               <?= ($settings['qr_checkin_enabled'] ?? '0') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="qrCheckinEnabled">
                            <strong><?= _t('Enable QR Check-in', 'Ενεργοποίηση QR Check-in') ?></strong>
                        </label>
                    </div>
                    <div class="form-text">
                        <?= _t('When enabled, each participation round gets a unique QR code. The leader opens the QR and members scan it for automatic attendance check-in.', 'Όταν είναι ενεργό, κάθε κύκλος συμμετοχών αποκτά μοναδικό QR κωδικό. Ο υπεύθυνος ανοίγει το QR και τα μέλη σκανάρουν για αυτόματο check-in παρουσίας.') ?>
                    </div>
                </div>
            </div>
    </div>
    </div>
    
    <div class="card">
        <div class="card-body">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i><?= _t('Save Settings', 'Αποθήκευση Ρυθμίσεων') ?>
            </button>
        </div>
    </div>
</form>

<?php if (!empty($pendingMotoBrands) || !empty($pendingMotoModels)): ?>
<div class="card mb-4">
    <div class="card-header">
        <h5 class="mb-0"><i class="bi bi-bicycle me-1"></i><?= _t('Motorcycle Brands/Models — Pending Approvals', 'Μάρκες/Μοντέλα Μηχανών — Εκκρεμείς Εγκρίσεις') ?></h5>
    </div>
    <div class="card-body">
        <?php foreach ($pendingMotoBrands as $pb): ?>
            <div class="d-flex justify-content-between align-items-center border-bottom py-2">
                <div>
                    <strong><?= h($pb['name']) ?></strong>
                    <span class="badge bg-secondary ms-1"><?= _t('Brand', 'Μάρκα') ?></span>
                    <br><small class="text-muted"><?= _t('Used by ' . $pb['usage_count'] . ' member(s)', 'Χρησιμοποιείται από ' . $pb['usage_count'] . ' μέλος/μέλη') ?></small>
                </div>
                <div>
                    <form method="post" class="d-inline">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="approve_moto_brand">
                        <input type="hidden" name="brand_id" value="<?= $pb['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-success"><?= _t('Approve', 'Έγκριση') ?></button>
                    </form>
                    <form method="post" class="d-inline js-confirm-submit" data-confirm-message="<?= h(($pb['usage_count'] > 0 ? _t('Used by ' . $pb['usage_count'] . ' member(s) — their field will be cleared. ', 'Χρησιμοποιείται από ' . $pb['usage_count'] . ' μέλος/μέλη — θα αδειάσει το πεδίο τους. ') : '') . _t('Reject brand ' . $pb['name'] . '?', 'Απόρριψη της μάρκας ' . $pb['name'] . ';')) ?>">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="reject_moto_brand">
                        <input type="hidden" name="brand_id" value="<?= $pb['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger"><?= _t('Reject', 'Απόρριψη') ?></button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
        <?php foreach ($pendingMotoModels as $pm): ?>
            <div class="d-flex justify-content-between align-items-center border-bottom py-2">
                <div>
                    <strong><?= h($pm['brand_name']) ?> / <?= h($pm['name']) ?></strong>
                    <span class="badge bg-info ms-1"><?= _t('Model', 'Μοντέλο') ?></span>
                    <br><small class="text-muted"><?= _t('Used by ' . $pm['usage_count'] . ' member(s)', 'Χρησιμοποιείται από ' . $pm['usage_count'] . ' μέλος/μέλη') ?></small>
                </div>
                <div>
                    <form method="post" class="d-inline">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="approve_moto_model">
                        <input type="hidden" name="model_id" value="<?= $pm['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-success"><?= _t('Approve', 'Έγκριση') ?></button>
                    </form>
                    <form method="post" class="d-inline js-confirm-submit" data-confirm-message="<?= h(($pm['usage_count'] > 0 ? _t('Used by ' . $pm['usage_count'] . ' member(s) — their field will be cleared. ', 'Χρησιμοποιείται από ' . $pm['usage_count'] . ' μέλος/μέλη — θα αδειάσει το πεδίο τους. ') : '') . _t('Reject model ' . $pm['name'] . '?', 'Απόρριψη του μοντέλου ' . $pm['name'] . ';')) ?>">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="reject_moto_model">
                        <input type="hidden" name="model_id" value="<?= $pm['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger"><?= _t('Reject', 'Απόρριψη') ?></button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<script>
document.querySelectorAll('form.js-confirm-submit').forEach(function (f) {
    f.addEventListener('submit', function (e) {
        if (!confirm(f.dataset.confirmMessage)) e.preventDefault();
    });
});
</script>
<?php endif; ?>

<?php endif; ?>

<!-- SMTP Settings Tab -->
<?php if ($activeTab === 'smtp'): ?>
<div class="row">
    <div class="col-lg-8">
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_smtp">
            
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-envelope me-1"></i><?= _t('SMTP Settings', 'Ρυθμίσεις SMTP') ?></h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-8 mb-3">
                            <label class="form-label">SMTP Host</label>
                            <input type="text" class="form-control" name="smtp_host" 
                                   value="<?= h($settings['smtp_host']) ?>" 
                                   placeholder="<?= _t('e.g. smtp.gmail.com, smtp.mail.yahoo.com', 'π.χ. smtp.gmail.com, smtp.mail.yahoo.com') ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Port</label>
                            <input type="number" class="form-control" name="smtp_port" 
                                   value="<?= h($settings['smtp_port']) ?>">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Username</label>
                            <input type="text" class="form-control" name="smtp_username" 
                                   value="<?= h($settings['smtp_username']) ?>"
                                   placeholder="<?= _t('e.g. your@email.com', 'π.χ. your@email.com') ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" class="form-control" name="smtp_password" 
                                   autocomplete="new-password"
                                   placeholder="<?= !empty($settings['smtp_password']) ? '••••••••' : '' ?>">
                            <small class="text-muted"><?= _t('Leave blank to keep the existing password', 'Αφήστε κενό για να διατηρηθεί ο υπάρχων κωδικός') ?></small>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Encryption', 'Κρυπτογράφηση') ?></label>
                        <select class="form-select" name="smtp_encryption">
                            <option value="tls" <?= $settings['smtp_encryption'] === 'tls' ? 'selected' : '' ?>><?= _t('TLS (Recommended - Port 587)', 'TLS (Συνιστάται - Port 587)') ?></option>
                            <option value="ssl" <?= $settings['smtp_encryption'] === 'ssl' ? 'selected' : '' ?>>SSL (Port 465)</option>
                            <option value="none" <?= $settings['smtp_encryption'] === 'none' ? 'selected' : '' ?>><?= _t('None', 'Καμία') ?></option>
                        </select>
                    </div>
                    
                    <hr>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><?= _t('Sender Email', 'Email Αποστολέα') ?></label>
                            <input type="email" class="form-control" name="smtp_from_email" 
                                   value="<?= h($settings['smtp_from_email']) ?>"
                                   placeholder="<?= _t('e.g. noreply@theeasyride.eu', 'π.χ. noreply@theeasyride.eu') ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><?= _t('Sender Name', 'Όνομα Αποστολέα') ?></label>
                            <input type="text" class="form-control" name="smtp_from_name" 
                                   value="<?= h($settings['smtp_from_name']) ?>">
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i><?= _t('Save', 'Αποθήκευση') ?>
                    </button>
                </div>
            </div>
        </form>
        
        <!-- Test Email -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-send me-1"></i><?= _t('Test Email', 'Δοκιμαστικό Email') ?></h5>
            </div>
            <div class="card-body">
                <form method="post" class="row g-3 align-items-end">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="send_test_email">
                    <div class="col-md-8">
                        <label class="form-label"><?= _t('Recipient Email', 'Email Παραλήπτη') ?></label>
                        <input type="email" class="form-control" name="test_email" 
                               value="<?= h($settings['admin_email'] ?? '') ?>"
                               placeholder="<?= _t('Enter email to test', 'Εισάγετε email για δοκιμή') ?>">
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-outline-primary w-100" <?= empty($settings['smtp_host']) ? 'disabled' : '' ?>>
                            <i class="bi bi-envelope-paper me-1"></i><?= _t('Send Test', 'Αποστολή Δοκιμής') ?>
                        </button>
                    </div>
                </form>
                <?php if (empty($settings['smtp_host'])): ?>
                    <div class="alert alert-warning mt-3 mb-0">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        <?= _t('Fill in and save the SMTP settings first', 'Συμπληρώστε και αποθηκεύστε πρώτα τις ρυθμίσεις SMTP') ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-question-circle me-1"></i><?= _t('Instructions', 'Οδηγίες') ?></h5>
            </div>
            <div class="card-body">
                <h6>Gmail</h6>
                <ul class="small">
                    <li>Host: smtp.gmail.com</li>
                    <li>Port: <?= _t('587 (TLS) or 465 (SSL)', '587 (TLS) ή 465 (SSL)') ?></li>
                    <li><?= _t('Use an App Password', 'Χρησιμοποιήστε App Password') ?></li>
                </ul>
                
                <h6>Yahoo</h6>
                <ul class="small">
                    <li>Host: smtp.mail.yahoo.com</li>
                    <li>Port: 587 (TLS)</li>
                </ul>
                
                <h6>Outlook/Office 365</h6>
                <ul class="small">
                    <li>Host: smtp.office365.com</li>
                    <li>Port: 587 (TLS)</li>
                </ul>
                
                <div class="alert alert-info mb-0">
                    <i class="bi bi-info-circle me-1"></i>
                    <small><?= _t('For Gmail/Yahoo you may need to enable "App Passwords" or "Less secure apps"', 'Για Gmail/Yahoo μπορεί να χρειαστεί να ενεργοποιήσετε "App Passwords" ή "Less secure apps"') ?></small>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Email Templates Tab -->
<?php if ($activeTab === 'templates'): ?>
<?php $templates = getEmailTemplates(); ?>
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="bi bi-file-earmark-code me-1"></i>Email Templates</h5>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th><?= _t('Name', 'Όνομα') ?></th>
                        <th><?= _t('Subject', 'Θέμα') ?></th>
                        <th><?= _t('Description', 'Περιγραφή') ?></th>
                        <th><?= _t('Status', 'Κατάσταση') ?></th>
                        <th class="text-end"><?= _t('Actions', 'Ενέργειες') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($templates as $template): ?>
                    <tr>
                        <td><strong><?= h($template['name']) ?></strong></td>
                        <td><code><?= h($template['subject']) ?></code></td>
                        <td class="text-muted small"><?= h($template['description']) ?></td>
                        <td>
                            <?php if ($template['is_active']): ?>
                                <span class="badge bg-success"><?= _t('Active', 'Ενεργό') ?></span>
                            <?php else: ?>
                                <span class="badge bg-secondary"><?= _t('Inactive', 'Ανενεργό') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <a href="email-template-edit.php?id=<?= $template['id'] ?>" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-pencil"></i> <?= _t('Edit', 'Επεξεργασία') ?>
                            </a>
                            <button type="button" class="btn btn-sm btn-outline-secondary" 
                                    onclick="previewTemplate(<?= $template['id'] ?>)">
                                <i class="bi bi-eye"></i> <?= _t('Preview', 'Προεπισκόπηση') ?>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Preview Modal -->
<div class="modal fade" id="previewModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= _t('Email Preview', 'Προεπισκόπηση Email') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <iframe id="previewFrame" style="width: 100%; height: 500px; border: none;"></iframe>
            </div>
        </div>
    </div>
</div>

<script>
function previewTemplate(id) {
    document.getElementById('previewFrame').src = 'email-template-preview.php?id=' + id;
    new bootstrap.Modal(document.getElementById('previewModal')).show();
}
</script>
<?php endif; ?>

<!-- Notifications Settings Tab -->
<?php if ($activeTab === 'notifications'): ?>
<form method="post">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="save_notifications">
    
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0"><i class="bi bi-bell me-1"></i><?= _t('Email Notification Settings', 'Ρυθμίσεις Ειδοποιήσεων Email') ?></h5>
        </div>
        <div class="card-body">
            <p class="text-muted mb-4">
                <?= _t('Select which notifications will be sent via email to users.', 'Επιλέξτε ποιες ειδοποιήσεις θα στέλνονται μέσω email στους χρήστες.') ?>
            </p>
            
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width: 60px;">Email</th>
                            <th><?= _t('Notification', 'Ειδοποίηση') ?></th>
                            <th><?= _t('Description', 'Περιγραφή') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($notificationSettings as $ns): ?>
                        <tr>
                            <td>
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" 
                                           name="notifications[<?= h($ns['code']) ?>]" 
                                           value="1"
                                           <?= $ns['email_enabled'] ? 'checked' : '' ?>
                                           id="notif_<?= h($ns['code']) ?>">
                                </div>
                            </td>
                            <td>
                                <label for="notif_<?= h($ns['code']) ?>" class="mb-0">
                                    <strong><?= h(localizeSeed($ns['name'])) ?></strong>
                                </label>
                            </td>
                            <td class="text-muted"><?= h(localizeSeed($ns['description'])) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <?php if (!isEmailConfigured()): ?>
            <div class="alert alert-warning">
                <i class="bi bi-exclamation-triangle me-1"></i>
                <strong><?= _t('Warning:', 'Προσοχή:') ?></strong> <?= _t('SMTP settings are not configured.', 'Δεν έχουν ρυθμιστεί οι παράμετροι SMTP.') ?> 
                <a href="settings.php?tab=smtp"><?= _t('Configure SMTP settings', 'Ρυθμίστε τα SMTP settings') ?></a> <?= _t('for notifications to work.', 'για να λειτουργήσουν οι ειδοποιήσεις.') ?>
            </div>
            <?php endif; ?>
        </div>
        <div class="card-footer">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i><?= _t('Save Settings', 'Αποθήκευση Ρυθμίσεων') ?>
            </button>
        </div>
    </div>
</form>
<?php endif; ?>

<!-- Ride Control Settings Tab -->
<?php if ($activeTab === 'ride'): ?>
<div class="row">
    <div class="col-lg-7">
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_ride">

            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-signpost-split me-1"></i><?= _t('Ride Control Settings', 'Ρυθμίσεις Ride Control') ?></h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Ping interval (seconds)', 'Συχνότητα αποστολής στίγματος (δευτερόλεπτα)') ?></label>
                        <input type="number" class="form-control" name="ride_ping_interval_seconds"
                               value="<?= h($settings['ride_ping_interval_seconds']) ?>" min="5" max="300">
                        <small class="text-muted"><?= _t('How often (in seconds) the member device sends its location during a ride (default: 10). Lower value = more live updates but higher battery/data usage.', 'Κάθε πόσα δευτερόλεπτα στέλνει η συσκευή του μέλους το στίγμα του κατά τη διάρκεια μιας δράσης (προεπιλογή: 10). Μικρότερη τιμή = πιο ζωντανή εικόνα αλλά περισσότερη κατανάλωση μπαταρίας/δεδομένων.') ?></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Off-route distance threshold (meters)', 'Απόσταση εκτός διαδρομής (μέτρα)') ?></label>
                        <input type="number" class="form-control" name="ride_off_route_threshold_meters"
                               value="<?= h($settings['ride_off_route_threshold_meters']) ?>" min="20" max="5000">
                        <small class="text-muted"><?= _t('Distance from the planned route above which a member is considered off-route and a warning is shown to the controller (default: 350). Can be overridden per ride type on the Mission Types page.', 'Πάνω από πόσα μέτρα απόστασης από τη σχεδιασμένη διαδρομή θεωρείται ότι το μέλος βγήκε εκτός πορείας και εμφανίζεται προειδοποίηση στον ελεγκτή (προεπιλογή: 350). Μπορεί να παρακαμφθεί ανά τύπο δράσης από τη σελίδα Τύποι Δράσεων.') ?></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Stationary check window (minutes)', 'Παράθυρο ελέγχου ακινησίας (λεπτά)') ?></label>
                        <input type="number" class="form-control" name="ride_stationary_window_minutes"
                               value="<?= h($settings['ride_stationary_window_minutes']) ?>" min="1" max="60">
                        <small class="text-muted"><?= _t('For how many minutes to check whether a member has moved before flagging them as stationary — e.g. possible breakdown or fall (default: 5).', 'Για πόσα λεπτά ελέγχεται αν το μέλος έχει μετακινηθεί, πριν θεωρηθεί ακινητοποιημένο — π.χ. πιθανή βλάβη ή πτώση (προεπιλογή: 5).') ?></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Stationary distance threshold (meters)', 'Απόσταση ακινησίας (μέτρα)') ?></label>
                        <input type="number" class="form-control" name="ride_stationary_threshold_meters"
                               value="<?= h($settings['ride_stationary_threshold_meters']) ?>" min="3" max="500">
                        <small class="text-muted"><?= _t('If the member has not moved more than this distance within the window above, they are considered stationary (default: 35). Does not trigger if they set a status like "Break"/SOS/Breakdown.', 'Αν το μέλος δεν έχει μετακινηθεί περισσότερο από αυτή την απόσταση μέσα στο παραπάνω παράθυρο, θεωρείται ακινητοποιημένο (προεπιλογή: 35). Δεν μετράει αν έχει δηλώσει κατάσταση όπως "Στάση"/SOS/Βλάβη.') ?></small>
                    </div>
                    <hr>
                    <div class="mb-1">
                        <label class="form-label"><?= _t('Liability Waiver Text (Guests)', 'Κείμενο Αποποίησης Ευθύνης (Φίλοι)') ?></label>
                        <textarea class="form-control" name="guest_waiver_text" rows="5"><?= h($settings['guest_waiver_text']) ?></textarea>
                        <small class="text-muted"><?= _t('Displayed on the join page when a guest (non-member) joins a ride via link/QR. <strong>Note:</strong> this is not legal advice — review by a lawyer is recommended before relying on it legally.', 'Εμφανίζεται στη σελίδα εγγραφής όταν ένας φίλος (μη-μέλος) μπαίνει σε μια δράση μέσω συνδέσμου/QR. <strong>Προσοχή:</strong> δεν αποτελεί νομική συμβουλή — προτείνεται επισκόπηση από δικηγόρο πριν βασιστείτε νομικά σε αυτό.') ?></small>
                    </div>
                    <div class="alert alert-info small mb-0">
                        <i class="bi bi-info-circle me-1"></i>
                        <?= _t('These are the global (default) values for the entire app. Each <a href="mission-types.php">Mission Type</a> can optionally define its own values that override these — e.g. a slow ride with photo stops needs a longer stationary window than a rally.', 'Αυτές είναι οι γενικές (προεπιλεγμένες) τιμές για όλη την εφαρμογή. Κάθε <a href="mission-types.php">Τύπος Δράσης</a> μπορεί προαιρετικά να ορίσει τις δικές του τιμές που υπερισχύουν αυτών — π.χ. μια αργή βόλτα με φωτογραφικές στάσεις χρειάζεται μεγαλύτερο παράθυρο ακινησίας από ένα ράλι.') ?>
                    </div>
                </div>
                <div class="card-footer">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i><?= _t('Save Settings', 'Αποθήκευση Ρυθμίσεων') ?>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Inventory Settings Tab -->
<?php if ($activeTab === 'inventory' && $inventoryEnabled): ?>
<?php
$invLocations = dbFetchAll("SELECT * FROM inventory_locations WHERE is_active = 1 ORDER BY name");
$invStats = [
    'total_items' => (int)dbFetchValue("SELECT COUNT(*) FROM inventory_items WHERE is_active = 1"),
    'booked' => (int)dbFetchValue("SELECT COUNT(*) FROM inventory_items WHERE status = 'booked' AND is_active = 1"),
    'locations' => count($invLocations),
];
?>
<div class="row">
    <div class="col-lg-7">
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_inventory">
            
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-box-seam me-1"></i><?= _t('Inventory Settings', 'Ρυθμίσεις Αποθέματος') ?></h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Days until overdue (red)', 'Ημέρες μέχρι εκπρόθεσμο (κόκκινο)') ?></label>
                        <input type="number" class="form-control" name="inventory_overdue_days" 
                               value="<?= h($settings['inventory_overdue_days']) ?>" min="1" max="365">
                        <small class="text-muted"><?= _t('Days without return before showing as overdue (default: 3). Applied when no return date is set.', 'Μετά από πόσες ημέρες χωρίς επιστροφή εμφανίζεται ως εκπρόθεσμο (προεπιλογή: 3). Εφαρμόζεται όταν δεν έχει οριστεί ημερομηνία επιστροφής.') ?></small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Barcode Prefix', 'Πρόθεμα Barcode') ?></label>
                        <input type="text" class="form-control" name="inventory_barcode_prefix"
                               value="<?= h($settings['inventory_barcode_prefix']) ?>" maxlength="10" pattern="[A-Za-z0-9]{1,10}">
                        <small class="text-muted"><?= _t('Used when auto-generating barcodes for new items (e.g. EZR000001).', 'Χρησιμοποιείται στην αυτόματη δημιουργία barcode για νέα υλικά (π.χ. EZR000001).') ?></small>
                    </div>

                    <hr>
                    
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="inventory_require_location" id="invReqLoc"
                               <?= $settings['inventory_require_location'] === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="invReqLoc">
                            <?= _t('Require location on item form', 'Υποχρεωτική τοποθεσία στη φόρμα υλικού') ?>
                        </label>
                        <small class="text-muted d-block"><?= _t('If enabled, location will be required when creating/editing an item.', 'Αν είναι ενεργό, η τοποθεσία θα είναι υποχρεωτική κατά τη δημιουργία/επεξεργασία υλικού.') ?></small>
                    </div>
                    
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="inventory_require_notes" id="invReqNotes"
                               <?= $settings['inventory_require_notes'] === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="invReqNotes">
                            <?= _t('Require notes on checkout', 'Υποχρεωτικές σημειώσεις στη χρέωση') ?>
                        </label>
                        <small class="text-muted d-block"><?= _t('If enabled, notes will be required when checking out equipment.', 'Αν είναι ενεργό, οι σημειώσεις θα είναι υποχρεωτικές κατά τη χρέωση υλικού.') ?></small>
                    </div>
                </div>
                <div class="card-footer">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i><?= _t('Save', 'Αποθήκευση') ?>
                    </button>
                </div>
            </div>
        </form>
    </div>
    
    <div class="col-lg-5">
        <!-- Inventory Stats -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-bar-chart me-1"></i><?= _t('Inventory Statistics', 'Στατιστικά Αποθέματος') ?></h5>
            </div>
            <div class="card-body">
                <table class="table table-sm mb-0">
                    <tr>
                        <td><?= _t('Total Items', 'Σύνολο Υλικών') ?></td>
                        <td class="text-end"><strong><?= $invStats['total_items'] ?></strong></td>
                    </tr>
                    <tr>
                        <td><?= _t('Checked Out', 'Χρεωμένα') ?></td>
                        <td class="text-end"><strong class="text-warning"><?= $invStats['booked'] ?></strong></td>
                    </tr>
                    <tr>
                        <td><?= _t('Locations', 'Τοποθεσίες') ?></td>
                        <td class="text-end"><strong><?= $invStats['locations'] ?></strong></td>
                    </tr>
                </table>
            </div>
        </div>
        
        <!-- Quick Links -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-link-45deg me-1"></i><?= _t('Quick Management', 'Γρήγορη Διαχείριση') ?></h5>
            </div>
            <div class="card-body d-grid gap-2">
                <a href="inventory-categories.php" class="btn btn-outline-primary">
                    <i class="bi bi-tags me-1"></i><?= _t('Item Categories', 'Κατηγορίες Υλικών') ?>
                </a>
                <a href="inventory-notes.php" class="btn btn-outline-primary">
                    <i class="bi bi-sticky me-1"></i><?= _t('Notes / Shortages', 'Σημειώσεις / Ελλείψεις') ?>
                </a>
                <a href="inventory.php" class="btn btn-outline-secondary">
                    <i class="bi bi-box-seam me-1"></i><?= _t('All Items', 'Όλα τα Υλικά') ?>
                </a>
            </div>
        </div>
        
        <!-- Locations List -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-geo-alt me-1"></i><?= _t('Locations', 'Τοποθεσίες') ?> (<?= count($invLocations) ?>)</h5>
            </div>
            <div class="card-body p-0">
                <?php if (empty($invLocations)): ?>
                    <p class="text-muted text-center py-3"><?= _t('No locations found.', 'Δεν υπάρχουν τοποθεσίες.') ?></p>
                <?php else: ?>
                    <div class="list-group list-group-flush" style="max-height: 300px; overflow-y: auto;">
                        <?php foreach ($invLocations as $loc): ?>
                            <div class="list-group-item d-flex justify-content-between align-items-center py-2">
                                <div>
                                    <strong><?= h(localizeSeed($loc['name'])) ?></strong>
                                </div>
                                <span class="badge bg-secondary"><?= h($loc['location_type']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($activeTab === 'cron'): ?>
<?php
$cronJobs = [
    'task_reminders'      => ['label' => _t('Task Reminders', 'Υπενθυμίσεις Εργασιών'),          'icon' => 'bi-list-task',          'desc' => _t('Notifies assignees about tasks due within 24 hours.', 'Ειδοποιεί τους υπεύθυνους για εργασίες με προθεσμία εντός 24 ωρών.'), 'color' => 'primary'],
    'shift_reminders'     => ['label' => _t('Round Reminders', 'Υπενθυμίσεις Κύκλων Συμμετοχών'), 'icon' => 'bi-alarm',              'desc' => _t('Notifies approved members about ride participation rounds within ' . h($settings['shift_reminder_hours'] ?? '24') . ' hours.', 'Ειδοποιεί τα εγκεκριμένα μέλη για κύκλους συμμετοχών δράσεων εντός ' . h($settings['shift_reminder_hours'] ?? '24') . ' ωρών.'), 'color' => 'info'],
    'incomplete_missions' => ['label' => _t('Incomplete Rides', 'Ελλιπείς Δράσεις'),              'icon' => 'bi-people',             'desc' => _t('Notifies members about rides that still need participants (within ' . h($settings['resend_mission_hours_before'] ?? '48') . ' hours).', 'Ειδοποιεί μέλη για δράσεις που χρειάζονται ακόμα συμμετοχές (εντός ' . h($settings['resend_mission_hours_before'] ?? '48') . ' ωρών).'), 'color' => 'warning'],
    'citizen_cert_expiry' => ['label' => _t('Subscription Alerts', 'Ειδοποιήσεις Συνδρομών'),    'icon' => 'bi-person-vcard',       'desc' => _t('Sends subscription expiry alerts (3m, 1m, 1w, expired).', 'Στέλνει ειδοποιήσεις λήξης συνδρομών (3μ, 1μ, 1εβδ, ληγμένες).'), 'color' => 'secondary'],
    'subscription_expiry' => ['label' => _t('Member Dues Reminders', 'Υπενθυμίσεις Συνδρομών Μελών'), 'icon' => 'bi-cash-coin',       'desc' => _t('Sends annual membership dues expiry reminders (3m, 1m, 1w, expired) to the member and admins.', 'Στέλνει υπενθυμίσεις λήξης ετήσιας συνδρομής μέλους (3μ, 1μ, 1εβδ, ληγμένες) στο μέλος και τους admins.'), 'color' => 'primary'],
];
$lastManualRun = getSetting('cron_last_manual_run', '');
$cronResults = $_SESSION['cron_results'] ?? null;
$cronElapsed = $_SESSION['cron_elapsed'] ?? null;
unset($_SESSION['cron_results'], $_SESSION['cron_elapsed']);
?>
<div class="row">
    <div class="col-lg-8">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i><?= _t('Manual Cron Jobs Execution', 'Χειροκίνητη Εκτέλεση Cron Jobs') ?></h5>
                <form method="post" class="d-inline">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="run_cron">
                    <input type="hidden" name="cron_job" value="all">
                    <button type="submit" class="btn btn-primary" onclick="return confirm(<?= json_encode(_t('Run all cron jobs?', 'Εκτέλεση όλων των cron jobs;')) ?>)">
                        <i class="bi bi-play-fill me-1"></i><?= _t('Run All', 'Εκτέλεση Όλων') ?>
                    </button>
                </form>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3">
                    <i class="bi bi-info-circle me-1"></i>
                    <?= _t('The jobs below are EasyRide\'s active automations and run via <code>cron_daily.php</code>. You can run them manually at any time.', 'Οι παρακάτω εργασίες είναι οι ενεργές αυτοματοποιήσεις του EasyRide και εκτελούνται μέσω του <code>cron_daily.php</code>. Μπορείτε να τις εκτελέσετε χειροκίνητα ανά πάσα στιγμή.') ?>
                </p>

                <?php if ($lastManualRun): ?>
                <div class="alert alert-light py-2 mb-3">
                    <i class="bi bi-clock me-1"></i>
                    <strong><?= _t('Last manual execution:', 'Τελευταία χειροκίνητη εκτέλεση:') ?></strong> <?= h(formatDateTime($lastManualRun)) ?>
                    <?php if ($cronElapsed): ?>
                        <span class="text-muted">(<?= h($cronElapsed) ?>s)</span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <?php if ($cronResults): ?>
                <div class="mb-4">
                    <h6><i class="bi bi-terminal me-1"></i><?= _t('Last Execution Results:', 'Αποτελέσματα Τελευταίας Εκτέλεσης:') ?></h6>
                    <?php foreach ($cronResults as $key => $result): ?>
                    <div class="card mb-2 border-<?= $result['status'] === 'success' ? 'success' : 'danger' ?>">
                        <div class="card-header py-2 bg-<?= $result['status'] === 'success' ? 'success' : 'danger' ?> bg-opacity-10">
                            <i class="bi <?= $result['status'] === 'success' ? 'bi-check-circle text-success' : 'bi-x-circle text-danger' ?> me-1"></i>
                            <strong><?= h($result['label']) ?></strong>
                        </div>
                        <div class="card-body py-2">
                            <pre class="mb-0" style="font-size: 12px; white-space: pre-wrap;"><?= h(trim($result['output'])) ?></pre>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th><?= _t('Job', 'Εργασία') ?></th>
                                <th><?= _t('Description', 'Περιγραφή') ?></th>
                                <th class="text-end" style="width: 140px;"><?= _t('Action', 'Ενέργεια') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cronJobs as $key => $job): ?>
                            <tr>
                                <td>
                                    <span class="badge bg-<?= $job['color'] ?> me-2"><i class="bi <?= $job['icon'] ?>"></i></span>
                                    <strong><?= h($job['label']) ?></strong>
                                </td>
                                <td class="text-muted small"><?= $job['desc'] ?></td>
                                <td class="text-end">
                                    <form method="post" class="d-inline">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="run_cron">
                                        <input type="hidden" name="cron_job" value="<?= h($key) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-<?= $job['color'] ?>">
                                            <i class="bi bi-play-fill me-1"></i><?= _t('Run', 'Εκτέλεση') ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-info-circle me-2"></i><?= _t('Information', 'Πληροφορίες') ?></h5>
            </div>
            <div class="card-body">
                <h6><?= _t('Automatic execution', 'Αυτόματη εκτέλεση') ?></h6>
                <p class="small text-muted">
                    <?= _t('For daily automatic execution, configure in Windows Task Scheduler:', 'Για καθημερινή αυτόματη εκτέλεση, ρυθμίστε στο Windows Task Scheduler:') ?>
                </p>
                <div class="bg-dark text-light p-2 rounded mb-3" style="font-size: 12px;">
                    <code class="text-light">php C:\xampp\htdocs\easyride-saas\saas\cron_all_tenants.php</code>
                </div>

                <h6><?= _t('Related settings', 'Σχετικές ρυθμίσεις') ?></h6>
                <ul class="list-unstyled small">
                    <li class="mb-1">
                        <i class="bi bi-gear me-1"></i>
                        <strong><?= _t('Round reminder hours:', 'Ώρες υπενθύμισης Κύκλου Συμμετοχών:') ?></strong> <?= h($settings['shift_reminder_hours'] ?? '24') ?>h
                        <a href="settings.php?tab=general" class="ms-1"><i class="bi bi-pencil-square"></i></a>
                    </li>
                    <li class="mb-1">
                        <i class="bi bi-gear me-1"></i>
                        <strong><?= _t('Hours before incomplete rides:', 'Ώρες πριν ελλιπείς δράσεις:') ?></strong> <?= h($settings['resend_mission_hours_before'] ?? '48') ?>h
                        <a href="settings.php?tab=general" class="ms-1"><i class="bi bi-pencil-square"></i></a>
                    </li>
                    <li class="mb-1">
                        <i class="bi bi-gear me-1"></i>
                        <strong><?= _t('Incomplete ride alerts:', 'Ειδοποιήσεις ελλιπών δράσεων:') ?></strong>
                        <?= ($settings['resend_mission_enabled'] ?? '1') === '1' ? '<span class="text-success">' . _t('Yes', 'Ναι') . '</span>' : '<span class="text-danger">' . _t('No', 'Όχι') . '</span>' ?>
                    </li>
                </ul>

                <h6 class="mt-3"><?= _t('Email Notifications', 'Ειδοποιήσεις Email') ?></h6>
                <p class="small text-muted mb-2"><?= _t('You can enable/disable emails from the <a href="settings.php?tab=notifications">Notifications</a> tab.', 'Μπορείτε να ενεργοποιήσετε/απενεργοποιήσετε τα email από την καρτέλα <a href="settings.php?tab=notifications">Ειδοποιήσεις</a>.') ?></p>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Subscriptions Settings Tab -->
<?php if ($activeTab === 'citizens'): ?>
<?php
$citizenStats = [
    'total_candidates' => (int)dbFetchValue("SELECT COUNT(*) FROM citizens"),
    'total_certs' => (int)dbFetchValue("SELECT COUNT(*) FROM citizen_certificates"),
    'expired_certs' => (int)dbFetchValue("SELECT COUNT(*) FROM citizen_certificates WHERE expiry_date IS NOT NULL AND expiry_date < CURDATE()"),
    'expiring_3m' => (int)dbFetchValue("SELECT COUNT(*) FROM citizen_certificates WHERE expiry_date IS NOT NULL AND expiry_date >= CURDATE() AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 3 MONTH)"),
];
?>
<div class="row">
    <div class="col-lg-7">
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_citizens">
            
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-bell me-1"></i><?= _t('Subscription Expiry Notifications', 'Ειδοποιήσεις Λήξης Συνδρομών') ?></h5>
                </div>
                <div class="card-body">
                    <div class="form-check form-switch mb-4">
                        <input class="form-check-input" type="checkbox" name="citizen_cert_notify_enabled" id="citizenNotifyEnabled"
                               <?= ($settings['citizen_cert_notify_enabled'] ?? '0') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label fw-bold" for="citizenNotifyEnabled">
                            <?= _t('Enable automatic expiry notifications', 'Ενεργοποίηση αυτόματων ειδοποιήσεων λήξης') ?>
                        </label>
                        <small class="text-muted d-block"><?= _t('When enabled, the system sends email notifications before subscriptions expire.', 'Αν είναι ενεργό, το σύστημα θα στέλνει email ειδοποιήσεις πριν τη λήξη συνδρομών.') ?></small>
                    </div>
                    
                    <hr>
                    <h6 class="text-muted mb-3"><i class="bi bi-clock-history me-1"></i><?= _t('Notification Schedule', 'Χρόνοι Ειδοποίησης') ?></h6>
                    <p class="small text-muted mb-3"><?= _t('Choose when email notifications should be sent:', 'Επιλέξτε πότε θα στέλνεται email ειδοποίηση:') ?></p>
                    
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="citizen_cert_notify_3months" id="citizenNotify3m"
                               <?= ($settings['citizen_cert_notify_3months'] ?? '1') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="citizenNotify3m">
                            <span class="badge bg-info text-dark me-1"><?= _t('3 months', '3 μήνες') ?></span> <?= _t('before expiry', 'πριν τη λήξη') ?>
                        </label>
                    </div>
                    
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="citizen_cert_notify_1month" id="citizenNotify1m"
                               <?= ($settings['citizen_cert_notify_1month'] ?? '1') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="citizenNotify1m">
                            <span class="badge bg-warning text-dark me-1"><?= _t('1 month', '1 μήνα') ?></span> <?= _t('before expiry', 'πριν τη λήξη') ?>
                        </label>
                    </div>
                    
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="citizen_cert_notify_1week" id="citizenNotify1w"
                               <?= ($settings['citizen_cert_notify_1week'] ?? '1') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="citizenNotify1w">
                            <span class="badge bg-warning text-dark me-1"><?= _t('1 week', '1 εβδομάδα') ?></span> <?= _t('before expiry', 'πριν τη λήξη') ?>
                        </label>
                    </div>
                    
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="citizen_cert_notify_expired" id="citizenNotifyExpired"
                               <?= ($settings['citizen_cert_notify_expired'] ?? '1') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="citizenNotifyExpired">
                            <span class="badge bg-danger me-1"><?= _t('On expiry', 'Κατά τη λήξη') ?></span> (<?= _t('expiry date', 'ημέρα λήξης') ?>)
                        </label>
                    </div>
                </div>
                <div class="card-footer">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i><?= _t('Save', 'Αποθήκευση') ?>
                    </button>
                </div>
            </div>
        </form>
    </div>
    
    <div class="col-lg-5">
        <!-- Stats -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-bar-chart me-1"></i><?= _t('Subscription Statistics', 'Στατιστικά Συνδρομών') ?></h5>
            </div>
            <div class="card-body">
                <table class="table table-sm mb-0">
                    <tr>
                        <td><?= _t('Candidate Members', 'Υποψήφια Μέλη') ?></td>
                        <td class="text-end"><strong><?= $citizenStats['total_candidates'] ?></strong></td>
                    </tr>
                    <tr>
                        <td><?= _t('Total Subscriptions', 'Σύνολο Συνδρομών') ?></td>
                        <td class="text-end"><strong><?= $citizenStats['total_certs'] ?></strong></td>
                    </tr>
                    <tr>
                        <td><?= _t('Expired Subscriptions', 'Ληγμένες Συνδρομές') ?></td>
                        <td class="text-end"><strong class="text-danger"><?= $citizenStats['expired_certs'] ?></strong></td>
                    </tr>
                    <tr>
                        <td><?= _t('Expiring in 3 months', 'Λήγουν σε 3 μήνες') ?></td>
                        <td class="text-end"><strong class="text-warning"><?= $citizenStats['expiring_3m'] ?></strong></td>
                    </tr>
                </table>
            </div>
        </div>
        
        <!-- Quick Links -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-link-45deg me-1"></i><?= _t('Quick Management', 'Γρήγορη Διαχείριση') ?></h5>
            </div>
            <div class="card-body d-grid gap-2">
                <a href="citizens.php" class="btn btn-outline-primary">
                    <i class="bi bi-person-vcard me-1"></i><?= _t('Candidate Members', 'Υποψήφια Μέλη') ?>
                </a>
                <a href="citizen-certificates.php" class="btn btn-outline-primary">
                    <i class="bi bi-file-earmark-medical me-1"></i><?= _t('Subscription Expiries', 'Λήξεις Συνδρομών') ?>
                </a>
                <a href="citizen-certificate-types.php" class="btn btn-outline-primary">
                    <i class="bi bi-tags me-1"></i><?= _t('Subscription Types', 'Τύποι Συνδρομών') ?>
                </a>
            </div>
        </div>
        
        <!-- Color Legend -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-palette me-1"></i><?= _t('Color Legend', 'Υπόμνημα Χρωμάτων') ?></h5>
            </div>
            <div class="card-body">
                <div class="d-flex align-items-center mb-2">
                    <span class="badge bg-info text-dark me-2" style="width: 80px;"><?= _t('Blue', 'Μπλε') ?></span>
                    <small><?= _t('Expires in 6 months or less', 'Λήγει σε 6 μήνες ή λιγότερο') ?></small>
                </div>
                <div class="d-flex align-items-center mb-2">
                    <span class="badge bg-warning text-dark me-2" style="width: 80px;"><?= _t('Yellow', 'Κίτρινο') ?></span>
                    <small><?= _t('Expires in 3 months or less', 'Λήγει σε 3 μήνες ή λιγότερο') ?></small>
                </div>
                <div class="d-flex align-items-center">
                    <span class="badge bg-danger me-2" style="width: 80px;"><?= _t('Red', 'Κόκκινο') ?></span>
                    <small><?= _t('Expired subscription', 'Ληγμένη συνδρομή') ?></small>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($activeTab === 'dues'): ?>
<div class="row">
    <div class="col-lg-7">
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_dues">
            <div class="card">
                <div class="card-header"><h5 class="mb-0"><i class="bi bi-cash-coin me-1"></i><?= _t('Annual Membership Dues', 'Ετήσια Συνδρομή Μέλους') ?></h5></div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label" for="duesAnnualAmount"><?= _t('Annual amount (€)', 'Ετήσιο ποσό (€)') ?></label>
                        <input type="number" class="form-control" id="duesAnnualAmount" name="subscription_iris_annual_amount" min="0" step="0.01" value="<?= h($settings['subscription_iris_annual_amount'] ?? '30') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="duesReactivationDays"><?= _t('Reactivation grace period (days)', 'Περίοδος χάριτος επανενεργοποίησης (ημέρες)') ?></label>
                        <input type="number" class="form-control" id="duesReactivationDays" name="subscription_reactivation_days" min="0" max="3650" value="<?= h($settings['subscription_reactivation_days'] ?? '90') ?>" required>
                        <div class="form-text"><?= _t('Payment within these days after expiry extends the subscription; afterwards it counts as a new subscription from the payment date.', 'Πληρωμή μέσα σε αυτές τις ημέρες μετά τη λήξη επεκτείνει τη συνδρομή· μετά θεωρείται νέα συνδρομή από την ημερομηνία πληρωμής.') ?></div>
                    </div>
                </div>
            </div>
            <div class="card mt-3">
                <div class="card-header"><h5 class="mb-0"><i class="bi bi-phone-vibrate me-1"></i><?= _t('Subscription Renewal via IRIS', 'Ανανέωση συνδρομής με IRIS') ?></h5></div>
                <div class="card-body">
                    <p class="text-muted"><?= _t('The member notifies about the IRIS payment and the admin confirms actual receipt before recording the subscription. Fill in at least one of the two fields below to enable IRIS renewal in member profiles.', 'Το μέλος ενημερώνεται για την πληρωμή IRIS και ο admin επιβεβαιώνει την πραγματική είσπραξη πριν καταχωρηθεί η συνδρομή. Συμπληρώστε τουλάχιστον ένα από τα δύο παρακάτω ώστε να ενεργοποιηθεί η ανανέωση IRIS στο προφίλ των μελών.') ?></p>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="duesIrisTaxId"><?= _t('IRIS payment Tax ID (AFM)', 'ΑΦΜ πληρωμής IRIS') ?></label>
                            <input type="text" class="form-control" id="duesIrisTaxId" name="subscription_iris_tax_id" inputmode="numeric" maxlength="20" value="<?= h($settings['subscription_iris_tax_id'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="duesIrisPhone"><?= _t('IRIS payment phone', 'Τηλέφωνο πληρωμής IRIS') ?></label>
                            <input type="text" class="form-control" id="duesIrisPhone" name="subscription_iris_phone" inputmode="tel" maxlength="20" value="<?= h($settings['subscription_iris_phone'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="duesIrisRenewalDays"><?= _t('Renewal available before expiry (days)', 'Διαθέσιμη ανανέωση πριν από (ημέρες)') ?></label>
                            <input type="number" class="form-control" id="duesIrisRenewalDays" name="subscription_iris_renewal_days" min="0" max="3650" value="<?= h($settings['subscription_iris_renewal_days'] ?? '90') ?>" required>
                        </div>
                    </div>
                </div>
                <div class="card-footer"><button class="btn btn-primary"><i class="bi bi-check-lg me-1"></i><?= _t('Save', 'Αποθήκευση') ?></button></div>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($activeTab === 'health'): ?>
<?php
$healthResults = $_SESSION['health_results'] ?? null;
$healthRan = $_SESSION['health_ran'] ?? false;
unset($_SESSION['health_results'], $_SESSION['health_ran']);
?>

<!-- Action Buttons -->
<div class="d-flex gap-2 mb-4 flex-wrap">
    <form method="post" class="d-inline">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="run_health_check">
        <button type="submit" class="btn btn-primary btn-lg">
            <i class="bi bi-heart-pulse me-2"></i><?= _t('Run Health Check', 'Εκτέλεση Ελέγχου Υγείας') ?>
        </button>
    </form>
    <form method="post" class="d-inline" onsubmit="return confirm(<?= json_encode(_t('Run OPTIMIZE TABLE on all tables?', 'Εκτέλεση OPTIMIZE TABLE σε όλους τους πίνακες;')) ?>)">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="health_optimize">
        <button type="submit" class="btn btn-outline-success">
            <i class="bi bi-rocket-takeoff me-1"></i>Optimize Tables
        </button>
    </form>
    <form method="post" class="d-inline">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="health_analyze">
        <button type="submit" class="btn btn-outline-info">
            <i class="bi bi-bar-chart me-1"></i>Analyze Tables
        </button>
    </form>
</div>

<?php if ($healthRan && $healthResults): ?>
<!-- Overall Score -->
<div class="card mb-4 <?= $healthResults['score'] >= 90 ? 'border-success' : ($healthResults['score'] >= 70 ? 'border-warning' : 'border-danger') ?>">
    <div class="card-body text-center py-4">
        <h4 class="mb-3"><?= _t('Overall Health Score', 'Συνολική Βαθμολογία Υγείας') ?></h4>
        <div class="d-flex justify-content-center align-items-center gap-3">
            <?php
            $scoreColor = $healthResults['score'] >= 90 ? 'success' : ($healthResults['score'] >= 70 ? 'warning' : 'danger');
            $scoreIcon = $healthResults['score'] >= 90 ? 'bi-check-circle-fill' : ($healthResults['score'] >= 70 ? 'bi-exclamation-triangle-fill' : 'bi-x-circle-fill');
            ?>
            <i class="bi <?= $scoreIcon ?> text-<?= $scoreColor ?>" style="font-size: 3rem;"></i>
            <div>
                <span class="display-3 fw-bold text-<?= $scoreColor ?>"><?= $healthResults['score'] ?>%</span>
                <div class="text-muted"><?= $healthResults['passed'] ?> / <?= $healthResults['total'] ?> <?= _t('checks', 'έλεγχοι') ?></div>
            </div>
        </div>
        <div class="progress mt-3 mx-auto" style="max-width: 500px; height: 12px;">
            <div class="progress-bar bg-<?= $scoreColor ?>" style="width: <?= $healthResults['score'] ?>%"></div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-lg-6">
        <!-- 1. System Environment -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-cpu me-1"></i><?= _t('System Environment', 'Περιβάλλον Συστήματος') ?></h5>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm table-hover mb-0">
                    <tbody>
                    <?php foreach ($healthResults['checks']['environment'] ?? [] as $check): ?>
                        <tr>
                            <td class="ps-3" style="width:40%"><?= h($check['label']) ?></td>
                            <td>
                                <?php if ($check['status'] === 'ok'): ?>
                                    <span class="badge bg-success"><i class="bi bi-check-lg"></i></span>
                                <?php elseif ($check['status'] === 'warning'): ?>
                                    <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle"></i></span>
                                <?php else: ?>
                                    <span class="badge bg-danger"><i class="bi bi-x-lg"></i></span>
                                <?php endif; ?>
                                <strong><?= h($check['value']) ?></strong>
                                <?php if (!empty($check['detail'])): ?>
                                    <small class="text-muted d-block"><?= h($check['detail']) ?></small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 3. Database Structure -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-database me-1"></i><?= _t('Database - Structure', 'Βάση Δεδομένων - Δομή') ?></h5>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm table-hover mb-0">
                    <tbody>
                    <?php foreach ($healthResults['checks']['database'] ?? [] as $check): ?>
                        <tr>
                            <td class="ps-3" style="width:40%"><?= h($check['label']) ?></td>
                            <td>
                                <?php if ($check['status'] === 'ok'): ?>
                                    <span class="badge bg-success"><i class="bi bi-check-lg"></i></span>
                                <?php elseif ($check['status'] === 'warning'): ?>
                                    <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle"></i></span>
                                <?php else: ?>
                                    <span class="badge bg-danger"><i class="bi bi-x-lg"></i></span>
                                <?php endif; ?>
                                <strong><?= h($check['value']) ?></strong>
                                <?php if (!empty($check['detail'])): ?>
                                    <small class="text-muted d-block"><?= h($check['detail']) ?></small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 5. Performance -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-speedometer2 me-1"></i><?= _t('Performance', 'Απόδοση') ?></h5>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm table-hover mb-0">
                    <tbody>
                    <?php foreach ($healthResults['checks']['performance'] ?? [] as $check): ?>
                        <tr>
                            <td class="ps-3" style="width:40%"><?= h($check['label']) ?></td>
                            <td>
                                <?php if ($check['status'] === 'ok'): ?>
                                    <span class="badge bg-success"><i class="bi bi-check-lg"></i></span>
                                <?php elseif ($check['status'] === 'warning'): ?>
                                    <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle"></i></span>
                                <?php else: ?>
                                    <span class="badge bg-danger"><i class="bi bi-x-lg"></i></span>
                                <?php endif; ?>
                                <strong><?= h($check['value']) ?></strong>
                                <?php if (!empty($check['detail'])): ?>
                                    <small class="text-muted d-block"><?= h($check['detail']) ?></small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer">
                <div class="d-flex gap-2 flex-wrap">
                    <form method="post" class="d-inline">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="health_cleanup_logs">
                        <input type="hidden" name="cleanup_months" value="6">
                        <button type="submit" class="btn btn-sm btn-outline-warning" onclick="return confirm(<?= json_encode(_t('Delete audit logs older than 6 months?', 'Διαγραφή audit logs παλαιότερων 6 μηνών;')) ?>)">
                            <i class="bi bi-trash me-1"></i><?= _t('Cleanup Audit Log (&gt; 6m)', 'Καθαρισμός Audit Log (&gt; 6μ)') ?>
                        </button>
                    </form>
                    <form method="post" class="d-inline">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="health_cleanup_email_logs">
                        <input type="hidden" name="cleanup_months" value="6">
                        <button type="submit" class="btn btn-sm btn-outline-warning" onclick="return confirm(<?= json_encode(_t('Delete email logs older than 6 months?', 'Διαγραφή email logs παλαιότερων 6 μηνών;')) ?>)">
                            <i class="bi bi-trash me-1"></i><?= _t('Cleanup Email Log (&gt; 6m)', 'Καθαρισμός Email Log (&gt; 6μ)') ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <!-- 2. File System -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-folder me-1"></i><?= _t('File System', 'Σύστημα Αρχείων') ?></h5>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm table-hover mb-0">
                    <tbody>
                    <?php foreach ($healthResults['checks']['filesystem'] ?? [] as $check): ?>
                        <tr>
                            <td class="ps-3" style="width:40%"><code><?= h($check['label']) ?></code></td>
                            <td>
                                <?php if ($check['status'] === 'ok'): ?>
                                    <span class="badge bg-success"><i class="bi bi-check-lg"></i></span>
                                <?php elseif ($check['status'] === 'warning'): ?>
                                    <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle"></i></span>
                                <?php else: ?>
                                    <span class="badge bg-danger"><i class="bi bi-x-lg"></i></span>
                                <?php endif; ?>
                                <strong><?= h($check['value']) ?></strong>
                                <?php if (!empty($check['detail'])): ?>
                                    <small class="text-muted d-block"><?= h($check['detail']) ?></small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (($healthResults['missing_dirs'] ?? 0) > 0): ?>
            <div class="card-footer">
                <form method="post" class="d-inline">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="health_fix_dirs">
                    <button type="submit" class="btn btn-sm btn-warning">
                        <i class="bi bi-folder-plus me-1"></i><?= _t('Create Folders', 'Δημιουργία Φακέλων') ?> (<?= $healthResults['missing_dirs'] ?>)
                    </button>
                </form>
            </div>
            <?php endif; ?>
        </div>

        <!-- 4. Data Integrity -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-link-45deg me-1"></i><?= _t('Data Integrity', 'Ακεραιότητα Δεδομένων') ?></h5>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm table-hover mb-0">
                    <tbody>
                    <?php foreach ($healthResults['checks']['integrity'] ?? [] as $check): ?>
                        <tr>
                            <td class="ps-3" style="width:50%"><?= h($check['label']) ?></td>
                            <td>
                                <?php if ($check['status'] === 'ok'): ?>
                                    <span class="badge bg-success"><i class="bi bi-check-lg"></i></span>
                                <?php elseif ($check['status'] === 'warning'): ?>
                                    <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle"></i></span>
                                <?php else: ?>
                                    <span class="badge bg-danger"><i class="bi bi-x-lg"></i></span>
                                <?php endif; ?>
                                <strong><?= h($check['value']) ?></strong>
                                <?php if (!empty($check['detail'])): ?>
                                    <small class="text-muted d-block"><?= h($check['detail']) ?></small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (($healthResults['total_orphans'] ?? 0) > 0): ?>
            <div class="card-footer">
                <form method="post" class="d-inline" onsubmit="return confirm(<?= json_encode(_t($healthResults['total_orphans'] . ' orphan records will be deleted. Continue?', 'Θα διαγραφούν ' . $healthResults['total_orphans'] . ' ορφανές εγγραφές. Συνέχεια;')) ?>)">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="health_fix_orphans">
                    <button type="submit" class="btn btn-sm btn-warning">
                        <i class="bi bi-trash me-1"></i><?= _t('Cleanup Orphans', 'Καθαρισμός Ορφανών') ?> (<?= $healthResults['total_orphans'] ?>)
                    </button>
                </form>
            </div>
            <?php endif; ?>
        </div>

        <!-- 6. Config & Security -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-shield-lock me-1"></i><?= _t('Config &amp; Security', 'Ρυθμίσεις &amp; Ασφάλεια') ?></h5>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm table-hover mb-0">
                    <tbody>
                    <?php foreach ($healthResults['checks']['security'] ?? [] as $check): ?>
                        <tr>
                            <td class="ps-3" style="width:40%"><?= h($check['label']) ?></td>
                            <td>
                                <?php if ($check['status'] === 'ok'): ?>
                                    <span class="badge bg-success"><i class="bi bi-check-lg"></i></span>
                                <?php elseif ($check['status'] === 'warning'): ?>
                                    <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle"></i></span>
                                <?php else: ?>
                                    <span class="badge bg-danger"><i class="bi bi-x-lg"></i></span>
                                <?php endif; ?>
                                <strong><?= h($check['value']) ?></strong>
                                <?php if (!empty($check['detail'])): ?>
                                    <small class="text-muted d-block"><?= h($check['detail']) ?></small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 7. Health Stats -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-graph-up me-1"></i><?= _t('Health Statistics', 'Στατιστικά Υγείας') ?></h5>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm table-hover mb-0">
                    <tbody>
                    <?php foreach ($healthResults['checks']['stats'] ?? [] as $check): ?>
                        <tr>
                            <td class="ps-3" style="width:50%"><?= h($check['label']) ?></td>
                            <td>
                                <?php if ($check['status'] === 'ok'): ?>
                                    <span class="badge bg-success"><i class="bi bi-check-lg"></i></span>
                                <?php elseif ($check['status'] === 'warning'): ?>
                                    <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle"></i></span>
                                <?php else: ?>
                                    <span class="badge bg-danger"><i class="bi bi-x-lg"></i></span>
                                <?php endif; ?>
                                <strong><?= h($check['value']) ?></strong>
                                <?php if (!empty($check['detail'])): ?>
                                    <small class="text-muted d-block"><?= h($check['detail']) ?></small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Table Sizes Detail -->
<?php if (!empty($healthResults['table_sizes'])): ?>
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="bi bi-table me-1"></i><?= _t('Table Sizes', 'Μεγέθη Πινάκων') ?></h5>
        <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#tableSizesCollapse">
            <i class="bi bi-chevron-down me-1"></i><?= _t('Show/Hide', 'Εμφάνιση/Απόκρυψη') ?>
        </button>
    </div>
    <div class="collapse" id="tableSizesCollapse">
        <div class="card-body p-0">
            <table class="table table-sm table-striped table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3"><?= _t('Table', 'Πίνακας') ?></th>
                        <th class="text-end"><?= _t('Rows', 'Εγγραφές') ?></th>
                        <th class="text-end">Data (MB)</th>
                        <th class="text-end">Index (MB)</th>
                        <th class="text-end"><?= _t('Total (MB)', 'Σύνολο (MB)') ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($healthResults['table_sizes'] as $ts): ?>
                    <tr>
                        <td class="ps-3"><code><?= h($ts['TABLE_NAME']) ?></code></td>
                        <td class="text-end"><?= number_format($ts['TABLE_ROWS']) ?></td>
                        <td class="text-end"><?= $ts['data_mb'] ?></td>
                        <td class="text-end"><?= $ts['index_mb'] ?></td>
                        <td class="text-end"><strong><?= $ts['size_mb'] ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<?php else: ?>
<!-- No results yet -->
<div class="text-center py-5">
    <i class="bi bi-heart-pulse text-muted" style="font-size: 4rem;"></i>
    <h4 class="text-muted mt-3"><?= _t('Application Health Check', 'Έλεγχος Υγείας Εφαρμογής') ?></h4>
    <p class="text-muted"><?= _t('Click <strong>"Run Health Check"</strong> for a complete system diagnostic.', 'Πατήστε <strong>«Εκτέλεση Ελέγχου Υγείας»</strong> για πλήρη διαγνωστικό έλεγχο του συστήματος.') ?></p>
    <p class="text-muted small">
        <?= _t('Checks: PHP/MySQL environment, file system, database structure, data integrity,<br>performance, security settings, and operational statistics.', 'Ελέγχονται: Περιβάλλον PHP/MySQL, σύστημα αρχείων, δομή βάσης, ακεραιότητα δεδομένων,<br>απόδοση, ρυθμίσεις ασφαλείας και στατιστικά λειτουργίας.') ?>
    </p>
</div>
<?php endif; ?>
<?php endif; ?>

<?php if ($activeTab === 'reset'): ?>
<div class="row justify-content-center">
    <div class="col-lg-7">
        <div class="card border-danger">
            <div class="card-header bg-danger text-white">
                <h5 class="mb-0"><i class="bi bi-exclamation-triangle-fill me-2"></i><?= _t('System Data Reset', 'Επαναφορά Δεδομένων Συστήματος') ?></h5>
            </div>
            <div class="card-body">
                <div class="alert alert-warning">
                    <strong><i class="bi bi-exclamation-triangle me-1"></i><?= _t('Warning — Irreversible action!', 'Προσοχή — Μη αναστρέψιμη ενέργεια!') ?></strong>
                    <p class="mb-0 mt-1"><?= _t('This action will permanently delete operational data. Users, settings, roles, and subscriptions are <strong>not</strong> affected.', 'Αυτή η ενέργεια θα διαγράψει μόνιμα τα λειτουργικά δεδομένα. Οι χρήστες, οι ρυθμίσεις, οι ρόλοι και οι συνδρομές <strong>δεν</strong> επηρεάζονται.') ?></p>
                </div>

                <h6 class="text-danger mt-3 mb-2"><i class="bi bi-trash3 me-1"></i><?= _t('What will be deleted:', 'Τι θα διαγραφεί:') ?></h6>
                <div class="row">
                    <div class="col-md-6">
                        <ul class="list-group list-group-flush mb-3">
                            <li class="list-group-item py-1"><i class="bi bi-x-circle-fill text-danger me-2"></i><?= _t('All rides &amp; participation rounds', 'Όλες οι δράσεις &amp; κύκλοι συμμετοχών') ?></li>
                            <li class="list-group-item py-1"><i class="bi bi-x-circle-fill text-danger me-2"></i><?= _t('Participation requests &amp; attendance', 'Αιτήσεις συμμετοχής &amp; παρουσίες') ?></li>
                            <li class="list-group-item py-1"><i class="bi bi-x-circle-fill text-danger me-2"></i><?= _t('Ride chats &amp; debriefs', 'Συζητήσεις δράσεων &amp; απολογισμοί') ?></li>
                            <li class="list-group-item py-1"><i class="bi bi-x-circle-fill text-danger me-2"></i><?= _t('Legacy points history, if any', 'Παλιό ιστορικό πόντων, αν υπάρχει') ?></li>
                        </ul>
                    </div>
                    <div class="col-md-6">
                        <ul class="list-group list-group-flush mb-3">
                            <li class="list-group-item py-1"><i class="bi bi-x-circle-fill text-danger me-2"></i><?= _t('Legacy training history, if any', 'Παλιό ιστορικό εκπαιδεύσεων, αν υπάρχει') ?></li>
                            <li class="list-group-item py-1"><i class="bi bi-x-circle-fill text-danger me-2"></i><?= _t('Notifications', 'Ειδοποιήσεις') ?></li>
                            <li class="list-group-item py-1"><i class="bi bi-x-circle-fill text-danger me-2"></i><?= _t('Audit log', 'Αρχείο ενεργειών (audit log)') ?></li>
                        </ul>
                    </div>
                </div>

                <h6 class="text-success mt-2 mb-2"><i class="bi bi-shield-check me-1"></i><?= _t('What is preserved:', 'Τι διατηρείται:') ?></h6>
                <ul class="list-group list-group-flush mb-4">
                    <li class="list-group-item py-1 text-success"><i class="bi bi-check-circle-fill me-2"></i><?= _t('All users &amp; accounts', 'Όλοι οι χρήστες &amp; λογαριασμοί') ?></li>
                    <li class="list-group-item py-1 text-success"><i class="bi bi-check-circle-fill me-2"></i><?= _t('Roles, permissions, and member profiles', 'Ρόλοι, δικαιώματα και προφίλ μελών') ?></li>
                    <li class="list-group-item py-1 text-success"><i class="bi bi-check-circle-fill me-2"></i><?= _t('Partners and road POIs', 'Συνεργάτες και σημεία δρόμου') ?></li>
                    <li class="list-group-item py-1 text-success"><i class="bi bi-check-circle-fill me-2"></i><?= _t('Member subscriptions', 'Συνδρομές μελών') ?></li>
                    <li class="list-group-item py-1 text-success"><i class="bi bi-check-circle-fill me-2"></i><?= _t('System settings and email templates', 'Ρυθμίσεις συστήματος και email templates') ?></li>
                </ul>

                <form method="post" id="resetForm" onsubmit="return confirmReset()">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="reset_data">
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-danger"><?= _t('To confirm, type <code>DELETE</code>:', 'Για επιβεβαίωση, πληκτρολογήστε <code>DELETE</code>:') ?></label>
                        <input type="text" class="form-control border-danger" name="confirmation"
                               id="resetConfirmInput" autocomplete="off"
                               placeholder="<?= _t('Type DELETE', 'Πληκτρολογήστε DELETE') ?>">
                    </div>
                    <button type="submit" class="btn btn-danger" id="resetBtn" disabled>
                        <i class="bi bi-trash3-fill me-1"></i><?= _t('Execute Reset', 'Εκτέλεση Επαναφοράς') ?>
                    </button>
                    <a href="settings.php?tab=general" class="btn btn-secondary ms-2"><?= _t('Cancel', 'Ακύρωση') ?></a>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('resetConfirmInput').addEventListener('input', function() {
    document.getElementById('resetBtn').disabled = (this.value !== 'DELETE');
});
function confirmReset() {
    return confirm(<?= json_encode(_t('FINAL CONFIRMATION: Are you absolutely sure? This action is IRREVERSIBLE.', 'ΤΕΛΕΥΤΑΙΑ ΕΠΙΒΕΒΑΙΩΣΗ: Είστε απολύτως σίγουροι; Αυτή η ενέργεια είναι ΜΗ ΑΝΑΣΤΡΕΨΙΜΗ.')) ?>);
}
</script>
<?php endif; ?>

<?php if (!empty($settings['openweathermap_api_key'] ?? '')): ?>
<script>
document.getElementById('btnTestWeatherKey') && document.getElementById('btnTestWeatherKey').addEventListener('click', function() {
    var btn = this;
    var result = document.getElementById('weatherTestResult');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>' + <?= json_encode(_t('Testing...', 'Έλεγχος...')) ?>;
    result.style.display = 'none';

    fetch('api-weather-test.php', { method: 'POST', headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            result.style.display = '';
            if (data.ok) {
                result.innerHTML = '<div class="alert alert-success py-1 px-2 small mb-0"><i class="bi bi-check-circle me-1"></i>' + data.message + '</div>';
            } else {
                result.innerHTML = '<div class="alert alert-danger py-1 px-2 small mb-0"><i class="bi bi-exclamation-triangle me-1"></i>' + data.message + '</div>';
            }
        })
        .catch(function() {
            result.style.display = '';
            result.innerHTML = '<div class="alert alert-danger py-1 px-2 small mb-0"><i class="bi bi-exclamation-triangle me-1"></i>' + <?= json_encode(_t('Connection failed', 'Αποτυχία επικοινωνίας')) ?> + '</div>';
        })
        .finally(function() {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-plug me-1"></i>' + <?= json_encode(_t('Test connection', 'Έλεγχος σύνδεσης')) ?>;
        });
});
</script>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
