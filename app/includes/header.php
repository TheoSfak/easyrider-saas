<?php
/**
 * EasyRide - Header Template
 */

if (!defined('VOLUNTEEROPS')) {
    die('Direct access not permitted');
}

$currentUser = getCurrentUser();
$currentPage = basename($_SERVER['PHP_SELF'], '.php');

// Get app settings for header
$appName = getSetting('app_name', 'EasyRide');
$appLogo = getSetting('app_logo', '');
$appDescription = getSetting('app_description', '');
if ($appDescription === 'Λέσχη Μοτοσικλετιστών' && function_exists('app_lang') && app_lang() === 'en') {
    $appDescription = 'Motorcycle Club Portal';
}
$__hasAcademyMod = !function_exists('easyride_has_module') || easyride_has_module('academy');
$__hasInventoryMod = !function_exists('easyride_has_module') || easyride_has_module('inventory');
$__hasTreasuryMod = !function_exists('easyride_has_module') || easyride_has_module('treasury');
$showTrainingNav = $__hasAcademyMod && getSetting('training_nav_enabled', $__hasAcademyMod ? '1' : '0') === '1';
// Exams are the optional half of the training module and stay off unless
// explicitly switched on (Settings → Γενικά → Εκπαίδευση).
$showExamsNav = $showTrainingNav && getSetting('training_exams_enabled', '0') === '1';
$showInventoryNav = $__hasInventoryMod && getSetting('inventory_nav_enabled', '0') === '1';
$showGamificationNav = getSetting('gamification_nav_enabled', '0') === '1';

// Unread notifications count + latest 5 for bell dropdown
$unreadNotifCount = 0;
$latestNotifications = [];
if (isLoggedIn()) {
    $uid = getCurrentUserId();
    $unreadNotifCount = (int) dbFetchValue(
        "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL", [$uid]
    );
    $latestNotifications = dbFetchAll(
        "SELECT id, type, title, message, created_at, read_at
         FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5", [$uid]
    );
}
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars(app_lang()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php if (isLoggedIn()): ?>
    <meta name="csrf-token" content="<?= h(csrfToken()) ?>">
    <?php endif; ?>
    <title><?= h($pageTitle ?? $appName) ?> - <?= h($appName) ?></title>
    
    <!-- PWA -->
    <link rel="manifest" href="<?= rtrim(BASE_URL, '/') ?>/manifest.json">
    <meta name="theme-color" content="#141110">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="<?= h($appName) ?>">
    <link rel="apple-touch-icon" href="<?= rtrim(BASE_URL, '/') ?>/assets/icons/icon-192.png">

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Flatpickr for date/time pickers -->
    <link href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Oswald:wght@500;600;700&display=swap" rel="stylesheet">
    <!-- EasyRide theme -->
    <link href="<?= rtrim(BASE_URL, '/') ?>/assets/css/theme.css?v=<?= APP_VERSION . '.' . (@filemtime(__DIR__ . '/../assets/css/theme.css') ?: '1') ?>" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <!-- Sortable.js for drag and drop -->
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.1/Sortable.min.js"></script>
</head>
<body>
<?php if (isPreviewMode()):
    $__pr = getPreviewRole();
    $__prName  = $__pr ? h($__pr['name'])  : __('unknown_role');
    $__prColor = $__pr ? h($__pr['color']) : '#6c757d';
?>
<div id="previewBanner" style="position:fixed;top:0;left:0;right:0;z-index:10000;background:#fff3cd;border-bottom:2px solid #ffc107;padding:8px 20px;display:flex;align-items:center;justify-content:space-between;box-shadow:0 2px 6px rgba(0,0,0,.1);">
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <i class="bi bi-eye-fill text-warning fs-5"></i>
        <strong><?= __('preview_role_banner') ?>:</strong>
        <span class="badge px-2 py-1" style="background-color:<?= $__prColor ?>;color:#fff;font-size:.85rem;"><?= $__prName ?></span>
        <small class="text-muted d-none d-sm-inline">— <?= __('preview_role_notice') ?></small>
    </div>
    <a href="?exit_preview=1" class="btn btn-warning btn-sm ms-3 flex-shrink-0">
        <i class="bi bi-x-circle me-1"></i><?= __('preview_exit') ?>
    </a>
</div>
<div id="previewSpacer" style="height:48px"></div>
<script>
(function(){
    var b=document.getElementById('previewBanner');
    var s=document.getElementById('previewSpacer');
    if(!b)return;
    var h=b.offsetHeight;
    if(s)s.style.height=h+'px';
    var sidebar=document.querySelector('.sidebar');
    if(sidebar)sidebar.style.marginTop=h+'px';
    var topnav=document.querySelector('.top-navbar');
    if(topnav){topnav.style.position='sticky';topnav.style.top='0';}
})();
</script>
<?php unset($__pr,$__prName,$__prColor); endif; ?>
    <!-- Sidebar Overlay (mobile) -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    
    <!-- Sidebar -->
    <nav class="sidebar" id="sidebar">
        <a href="dashboard.php" class="sidebar-brand">
            <i class="bi bi-signpost-split"></i>
            <div style="flex: 1;">
                <div style="font-size: 1.4rem; font-weight: 700;"><?= h($appName) ?></div>
                <?php if (!empty($appDescription)): ?>
                    <div style="font-size: 0.75rem; font-weight: 400; opacity: 0.85; margin-top: 0.25rem; line-height: 1.3;"><?= h($appDescription) ?></div>
                <?php endif; ?>
            </div>
        </a>
        
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'dashboard' ? 'active' : '' ?>" href="dashboard.php">
                    <i class="bi bi-speedometer2"></i> <?= __('nav_dashboard') ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'notifications' ? 'active' : '' ?>" href="notifications.php">
                    <i class="bi bi-bell"></i> <?= __('nav_notifications') ?>
                    <?php if ($unreadNotifCount > 0): ?>
                        <span class="badge bg-danger ms-1"><?= $unreadNotifCount > 99 ? '99+' : $unreadNotifCount ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <?php if (isSystemAdmin() || hasPagePermission('ops_dashboard')): ?>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'ops-dashboard' ? 'active' : '' ?>" href="ops-dashboard.php">
                    <i class="bi bi-broadcast text-danger"></i> <?= __('nav_ops_dashboard') ?>
                </a>
            </li>
            <?php endif; ?>
            
            <div class="sidebar-section"><?= __('section_rides') ?></div>
            
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'shift-calendar' ? 'active' : '' ?>" href="shift-calendar.php">
                    <i class="bi bi-calendar3"></i> <?= __('nav_shift_calendar') ?>
                </a>
            </li>
            <?php if (isSystemAdmin() || hasPagePermission('missions_view') || hasPagePermission('missions_manage')): ?>
            <li class="nav-item">
                <a class="nav-link <?= ($currentPage === 'missions' && get('status') === 'DRAFT') ? 'active' : '' ?>" href="missions.php?status=DRAFT">
                    <i class="bi bi-file-earmark-text text-secondary"></i> <?= __('nav_draft_rides') ?>
                </a>
            </li>
            <?php endif; ?>
            <li class="nav-item">
                <a class="nav-link <?= ($currentPage === 'missions' && get('status', 'OPEN') === 'OPEN') ? 'active' : '' ?>" href="missions.php?status=OPEN">
                    <i class="bi bi-flag-fill text-success"></i> <?= __('nav_rides_active') ?>
                </a>
            </li>
            <?php if (isSystemAdmin() || hasPagePermission('missions_view') || hasPagePermission('missions_manage')): ?>
            <li class="nav-item">
                <a class="nav-link <?= ($currentPage === 'missions' && get('status') === 'CLOSED') ? 'active' : '' ?>" href="missions.php?status=CLOSED">
                    <i class="bi bi-flag text-warning"></i> <?= __('nav_closed_rides') ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= ($currentPage === 'missions' && get('status') === 'COMPLETED') ? 'active' : '' ?>" href="missions.php?status=COMPLETED">
                    <i class="bi bi-flag-fill text-primary"></i> <?= __('nav_completed_rides') ?>
                </a>
            </li>
            <?php endif; ?>
            
            <div class="sidebar-section"><?= __('section_management') ?></div>
            
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'tasks' ? 'active' : '' ?>" href="tasks.php">
                    <i class="bi bi-list-task"></i> <?= __('nav_tasks') ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'participations' ? 'active' : '' ?>" href="participations.php">
                    <i class="bi bi-person-check"></i> <?= __('nav_participations') ?>
                </a>
            </li>
            
            <?php if ($showTrainingNav): ?>
            <div class="sidebar-section"><?= __('section_training') ?></div>
            
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'training' ? 'active' : '' ?>" href="training.php">
                    <i class="bi bi-book"></i> <?= __('nav_courses') ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'training-materials' ? 'active' : '' ?>" href="training-materials.php">
                    <i class="bi bi-file-earmark-pdf"></i> <?= __('nav_training_materials') ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'training-quizzes' ? 'active' : '' ?>" href="training-quizzes.php">
                    <i class="bi bi-puzzle"></i> <?= __('nav_quizzes') ?>
                </a>
            </li>
            <?php if ($showExamsNav && (isAdmin() || isTraineeRescuer())): ?>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'training-exams' ? 'active' : '' ?>" href="training-exams.php">
                    <i class="bi bi-award"></i> <?= __('nav_exams') ?>
                </a>
            </li>
            <?php endif; ?>
            
            <?php if (isSystemAdmin()): ?>
            <div class="sidebar-section"><?= __('section_training_admin') ?></div>
            
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'training-admin' ? 'active' : '' ?>" href="training-admin.php">
                    <i class="bi bi-gear"></i> <?= __('nav_training_admin') ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'exam-admin' ? 'active' : '' ?>" href="exam-admin.php">
                    <i class="bi bi-file-earmark-text"></i> <?= $showExamsNav ? __('nav_exam_admin') : __('nav_quizzes') ?>
                </a>
            </li>
            <?php if ($showExamsNav): ?>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'exam-form' ? 'active' : '' ?>" href="exam-form.php">
                    <i class="bi bi-plus-circle"></i> <?= __('nav_new_exam') ?>
                </a>
            </li>
            <?php endif; ?>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'quiz-form' ? 'active' : '' ?>" href="quiz-form.php">
                    <i class="bi bi-plus-circle"></i> <?= __('nav_new_quiz') ?>
                </a>
            </li>
            <?php if ($showExamsNav): ?>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'exam-statistics' ? 'active' : '' ?>" href="exam-statistics.php">
                    <i class="bi bi-bar-chart-line"></i> <?= __('nav_exam_stats') ?>
                </a>
            </li>
            <?php endif; ?>
            <li class="nav-item">
                <a class="nav-link <?= in_array($currentPage, ['questions-pool', 'exam-questions-admin', 'quiz-questions-admin']) ? 'active' : '' ?>" href="questions-pool.php">
                    <i class="bi bi-question-circle"></i> <?= __('nav_question_admin') ?>
                </a>
            </li>
            <?php endif; ?>
            <?php endif; ?>
            
            <?php if (isSystemAdmin() || hasPagePermission('members_manage') || hasPagePermission('members_view') || hasPagePermission('inactive_members') || hasPagePermission('positions_manage') || hasPagePermission('complaints_view') || hasPagePermission('complaints_manage')): ?>
            <div class="sidebar-section"><?= __('section_administration') ?></div>
            
            <?php if (isSystemAdmin() || hasPagePermission('members_manage') || hasPagePermission('members_view')): ?>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'members' ? 'active' : '' ?>" href="members.php">
                    <i class="bi bi-people"></i> <?= __('nav_members') ?>
                </a>
            </li>
            <?php endif; ?>
            <?php if (isSystemAdmin() || hasPagePermission('inactive_members')): ?>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'inactive-members' ? 'active' : '' ?>" href="inactive-members.php">
                    <i class="bi bi-person-x"></i> <?= __('nav_inactive_members') ?>
                </a>
            </li>
            <?php endif; ?>
            <?php if (isSystemAdmin() || hasPagePermission('positions_manage')): ?>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'member-positions' ? 'active' : '' ?>" href="member-positions.php">
                    <i class="bi bi-person-badge"></i> <?= __('nav_member_positions') ?>
                </a>
            </li>
            <?php endif; ?>
            <?php if (isSystemAdmin()): ?>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'mission-types' ? 'active' : '' ?>" href="mission-types.php">
                    <i class="bi bi-tags"></i> <?= __('nav_ride_types') ?>
                </a>
            </li>
            <?php endif; ?>
            <?php if (isSystemAdmin() || hasPagePermission('complaints_view') || hasPagePermission('complaints_manage')): ?>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'complaints' ? 'active' : '' ?>" href="complaints.php">
                    <i class="bi bi-chat-left-dots"></i> <?= __('nav_complaints') ?>
                </a>
            </li>
            <?php endif; ?>
            <?php endif; // Διοίκηση section ?>
            
            <?php if ($showInventoryNav && !isTraineeRescuer()): ?>
            <div class="sidebar-section"><?= __('section_inventory') ?></div>
            
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'inventory' ? 'active' : '' ?>" href="inventory.php">
                    <i class="bi bi-box-seam"></i> <?= __('nav_inventory') ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'inventory-kits' ? 'active' : '' ?>" href="inventory-kits.php">
                    <i class="bi bi-briefcase"></i> <?= __('nav_inventory_kits') ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'inventory-book' ? 'active' : '' ?>" href="inventory-book.php">
                    <i class="bi bi-upc-scan"></i> <?= __('nav_inventory_book') ?>
                </a>
            </li>
            <?php if (isSystemAdmin()): ?>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'inventory-notes' ? 'active' : '' ?>" href="inventory-notes.php">
                    <i class="bi bi-sticky"></i> <?= __('nav_inventory_notes') ?>
                </a>
            </li>
            <?php endif; ?>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'inventory-categories' ? 'active' : '' ?>" href="inventory-categories.php">
                    <i class="bi bi-tags"></i> <?= __('nav_inventory_categories') ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'inventory-locations' ? 'active' : '' ?>" href="inventory-locations.php">
                    <i class="bi bi-geo-alt"></i> <?= __('nav_inventory_locations') ?>
                </a>
            </li>
            <?php endif; // !isTraineeRescuer ?>
            
            <?php if ($showGamificationNav): ?>
            <div class="sidebar-section"><?= __('section_gamification') ?></div>
            
            <?php if (getSetting('points_enabled', '1') === '1'): ?>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'leaderboard' ? 'active' : '' ?>" href="leaderboard.php">
                    <i class="bi bi-trophy"></i> <?= __('nav_leaderboard') ?>
                </a>
            </li>
            <?php endif; ?>
            <?php if (getSetting('achievements_enabled', '1') === '1'): ?>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'achievements' ? 'active' : '' ?>" href="achievements.php">
                    <i class="bi bi-award"></i> <?= __('nav_achievements') ?>
                </a>
            </li>
            <?php endif; ?>
            <?php endif; ?>
            
            <div class="sidebar-section"><?= __('section_road') ?></div>

            <?php $apkPath = __DIR__ . '/../downloads/easyride-ridemode.apk'; $apkVersion = @filemtime($apkPath) ?: time(); ?>
            <li class="nav-item">
                <a class="nav-link" href="downloads/easyride-ridemode.apk?v=<?= $apkVersion ?>" download>
                    <i class="bi bi-phone"></i> <?= __('nav_android_app') ?>
                </a>
            </li>

            <?php
              $__showCitizensNav = isSystemAdmin() || hasPagePermission('citizens_view') || hasPagePermission('citizens_manage');
              $__showTreasuryNav = isAdmin() && $__hasTreasuryMod;
              if ($__showCitizensNav || $__showTreasuryNav):
            ?>
            <div class="sidebar-section"><?= __('section_subscriptions') ?></div>

            <?php if ($__showCitizensNav): ?>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'citizens' ? 'active' : '' ?>" href="citizens.php">
                    <i class="bi bi-person-vcard"></i> <?= __('nav_candidate_members') ?>
                </a>
            </li>
            <?php endif; ?>
            <?php if ($__showTreasuryNav): ?>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'subscriptions' ? 'active' : '' ?>" href="subscriptions.php">
                    <i class="bi bi-cash-coin"></i> <?= __('nav_member_subscriptions') ?>
                </a>
            </li>
            <?php endif; ?>
            <?php endif; ?>

            <?php if (isSystemAdmin()): ?>
            <div class="sidebar-section"><?= __('section_communication') ?></div>
            
            <li class="nav-item">
                <a class="nav-link <?= in_array($currentPage, ['newsletters', 'newsletter-form', 'newsletter-view', 'newsletter-log', 'newsletter-templates', 'newsletter-template-form', 'newsletter-presets', 'newsletter-preset-form']) ? 'active' : '' ?>" href="newsletters.php">
                    <i class="bi bi-envelope-paper"></i> <?= __('nav_newsletters') ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= in_array($currentPage, ['newsletter-presets', 'newsletter-preset-form']) ? 'active' : '' ?>" href="newsletter-presets.php">
                    <i class="bi bi-file-earmark-text"></i> <?= __('nav_newsletter_presets') ?>
                </a>
            </li>
            
            <div class="sidebar-section"><?= __('section_system') ?></div>
            
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'roles' ? 'active' : '' ?>" href="roles.php">
                    <i class="bi bi-shield-lock"></i> <?= __('nav_role_management') ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'audit' ? 'active' : '' ?>" href="audit.php">
                    <i class="bi bi-journal-text"></i> <?= __('nav_audit_log') ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'email-logs' ? 'active' : '' ?>" href="email-logs.php">
                    <i class="bi bi-envelope-check"></i> <?= __('nav_email_logs') ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'settings' ? 'active' : '' ?>" href="settings.php">
                    <i class="bi bi-gear"></i> <?= __('nav_settings') ?>
                </a>
            </li>
            <?php if (defined('EASYRIDE_SAAS_TENANT') && function_exists('saas_club_href')): ?>
            <li class="nav-item">
                <?php if (defined('DEMO_TABLE_PREFIX')): ?>
                <a class="nav-link" href="<?= h(saas_base_url() . 'pricing.php') ?>">
                    <i class="bi bi-rocket-takeoff text-warning"></i> <?= app_lang() === 'el' ? 'Αποκτήστε Δική σας Λέσχη' : 'Launch Your Club' ?>
                </a>
                <?php else: ?>
                <a class="nav-link" href="<?= h(saas_club_href(EASYRIDE_TENANT_SLUG, 'billing')) ?>">
                    <i class="bi bi-credit-card-2-front text-warning"></i> <?= app_lang() === 'el' ? 'Συνδρομή & Πακέτο' : 'Plan & Billing' ?>
                </a>
                <?php endif; ?>
            </li>
            <?php endif; ?>
            <?php endif; ?>
        </ul>
    </nav>
    
    <!-- Main Content -->
    <div class="main-content">
        <?php
        if (defined('EASYRIDE_SAAS_TENANT')) {
            if (defined('DEMO_TABLE_PREFIX') && !empty($GLOBALS['EASYRIDE_DEMO_CONFIG'])) {
                $dCfg = $GLOBALS['EASYRIDE_DEMO_CONFIG'];
                $dEl  = (app_lang() === 'el');
                echo '<div style="background:linear-gradient(90deg,#1f2937,#111827);border-bottom:1px solid rgba(245,158,11,0.35);color:#f8fafc;padding:9px 16px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;font-size:0.8rem;">';
                echo '<div style="display:flex;align-items:center;flex-wrap:wrap;gap:10px;">';
                echo '<span style="background:rgba(245,158,11,0.2);color:#fbbf24;border:1px solid rgba(245,158,11,0.45);padding:2px 8px;border-radius:999px;font-weight:700;">LIVE DEMO</span>';
                echo '<span><strong>Admin:</strong> <code style="color:#fde68a;">' . h($dCfg['admin_email']) . '</code> / <code style="color:#fde68a;">' . h($dCfg['admin_password']) . '</code></span>';
                echo '<span><strong>Rider:</strong> <code style="color:#93c5fd;">' . h($dCfg['user_email']) . '</code> / <code style="color:#93c5fd;">' . h($dCfg['user_password']) . '</code></span>';
                echo '</div>';
                echo '<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">';
                echo '<span style="background:#0b0f17;border:1px solid rgba(255,255,255,0.14);padding:3px 10px;border-radius:6px;font-family:monospace;color:#fbbf24;">' . ($dEl ? 'Reset σε ' : 'Next Reset: ') . '<strong data-demo-reset-ts="' . (int)$dCfg['next_reset_ts'] . '">--:--:--</strong></span>';
                echo '<a href="' . h(saas_base_url() . 'pricing.php') . '" style="background:#e8792c;color:#fff;padding:4px 12px;border-radius:6px;text-decoration:none;font-weight:700;">' . ($dEl ? 'Απόκτηση Λέσχης →' : 'Launch Your Club →') . '</a>';
                echo '</div></div>';
                if (function_exists('saas_demo_countdown_script')) {
                    echo saas_demo_countdown_script();
                }
            }
            if (function_exists('easyride_render_impersonation_banner')) {
                easyride_render_impersonation_banner();
            }
            if (function_exists('easyride_render_grace_period_banner')) {
                easyride_render_grace_period_banner();
            }
        }
        ?>
        <!-- Top Navbar -->
        <nav class="top-navbar d-flex align-items-center">
            <button class="btn btn-link sidebar-toggle p-0 me-2" onclick="if(typeof toggleSidebar==='function'){toggleSidebar();}else{document.getElementById('sidebar')?.classList.toggle('show');}">
                <i class="bi bi-list fs-4"></i>
            </button>
            <a href="dashboard.php" class="d-lg-none d-flex align-items-center text-decoration-none me-auto" style="gap:0.4rem;min-width:0;">
                <?php
                    $__logoPath = (defined('UPLOAD_PATH') ? rtrim(UPLOAD_PATH, '/') . '/' : __DIR__ . '/../uploads/') . 'logos/' . $appLogo;
                    if (!empty($appLogo) && file_exists($__logoPath)):
                ?>
                    <img src="uploads/logos/<?= h($appLogo) ?>" alt="" style="height:28px;width:auto;border-radius:6px;flex-shrink:0;">
                <?php else: ?>
                    <i class="bi bi-heart-pulse flex-shrink-0" style="font-size:1.3rem;color:var(--accent-color);"></i>
                <?php endif; ?>
                <span class="fw-bold text-truncate" style="font-size:0.95rem;color:#1e293b;"><?= h($appName) ?></span>
            </a>
            <div class="d-none d-lg-block me-auto"></div>
            
            <div class="d-flex align-items-center flex-shrink-0">
                <!-- Notification Bell -->
                <?= render_lang_switcher('me-3') ?>
                <div class="dropdown me-3">
                    <a class="btn btn-link text-dark position-relative p-1" href="notifications.php" id="notifBell"
                       data-bs-toggle="dropdown" aria-expanded="false" title="<?= __('notif_title') ?>">
                        <i class="bi bi-bell fs-5"></i>
                        <?php if ($unreadNotifCount > 0): ?>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger notif-badge" style="font-size:0.65rem;">
                                <?= $unreadNotifCount > 99 ? '99+' : $unreadNotifCount ?>
                            </span>
                        <?php endif; ?>
                    </a>
                    <div class="dropdown-menu dropdown-menu-end shadow-lg" style="width:min(360px, 95vw); max-height:420px; overflow-y:auto; right:0; left:auto;">
                        <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                            <h6 class="mb-0"><i class="bi bi-bell me-1"></i><?= __('notif_title') ?></h6>
                            <?php if ($unreadNotifCount > 0): ?>
                                <a href="notifications.php?action=mark_all_read" class="text-decoration-none small"><?= __('notif_mark_all_read') ?></a>
                            <?php endif; ?>
                        </div>
                        <?php if (empty($latestNotifications)): ?>
                            <div class="text-center text-muted py-4">
                                <i class="bi bi-bell-slash fs-3 d-block mb-2"></i>
                                <?= __('notif_empty') ?>
                            </div>
                        <?php else: ?>
                            <?php foreach ($latestNotifications as $notif): ?>
                                <a href="notifications.php?mark=<?= $notif['id'] ?>" class="dropdown-item py-2 px-3 border-bottom <?= empty($notif['read_at']) ? 'bg-light' : '' ?>" style="white-space:normal;">
                                    <div class="d-flex align-items-start">
                                        <div class="me-2 mt-1">
                                            <?php
                                            $iconClass = match($notif['type'] ?? 'info') {
                                                'success' => 'bi-check-circle-fill text-success',
                                                'warning' => 'bi-exclamation-triangle-fill text-warning',
                                                'danger', 'error' => 'bi-x-circle-fill text-danger',
                                                default => 'bi-info-circle-fill text-primary',
                                            };
                                            ?>
                                            <i class="bi <?= $iconClass ?>"></i>
                                        </div>
                                        <div class="flex-grow-1">
                                            <div class="fw-semibold small"><?= h($notif['title']) ?></div>
                                            <div class="text-muted small text-truncate" style="max-width:280px;"><?= h($notif['message']) ?></div>
                                            <div class="text-muted" style="font-size:0.7rem;"><?= formatDateTime($notif['created_at']) ?></div>
                                        </div>
                                        <?php if (empty($notif['read_at'])): ?>
                                            <span class="ms-1 mt-1"><i class="bi bi-circle-fill text-primary" style="font-size:0.5rem;"></i></span>
                                        <?php endif; ?>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                            <div class="text-center py-2">
                                <a href="notifications.php" class="text-decoration-none small"><?= __('notif_view_all') ?></a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="dropdown">
                    <button class="btn btn-link text-dark dropdown-toggle text-decoration-none" type="button" id="userDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                        <?php if (!empty($currentUser['profile_photo']) && file_exists(appUploadPath('avatars/' . $currentUser['profile_photo']))): ?>
                            <img src="<?= BASE_URL ?>/uploads/avatars/<?= h($currentUser['profile_photo']) ?>" class="rounded-circle me-1 flex-shrink-0" style="width:30px;height:30px;object-fit:cover;" alt="">
                        <?php else: ?>
                            <i class="bi bi-person-circle me-1 flex-shrink-0"></i>
                        <?php endif; ?>
                        <span class="user-name-text d-none d-sm-inline"><?= h($currentUser['name'] ?? __('user_anonymous')) ?></span>
                        <span class="user-type-badge d-none d-md-inline"><?= memberTypeBadge($currentUser['member_type'] ?? VTYPE_RESCUER) ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown" style="right: 0; left: auto;">
                        <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person me-2"></i><?= __('user_my_profile') ?></a></li>
                        <li><a class="dropdown-item" href="my-participations.php"><i class="bi bi-list-check me-2"></i><?= __('user_my_applications') ?></a></li>
                        <?php if (!empty($currentUser['custom_role_id'])): ?>
                        <li><a class="dropdown-item" href="my-permissions.php"><i class="bi bi-shield-check me-2"></i><?= __('user_my_permissions') ?></a></li>
                        <?php endif; ?>
                        <?php if (getSetting('points_enabled', '1') === '1'): ?>
                        <li><a class="dropdown-item" href="my-points.php"><i class="bi bi-star me-2"></i><?= __('user_my_points') ?></a></li>
                        <?php endif; ?>
                        <li><a class="dropdown-item" href="notification-preferences.php"><i class="bi bi-bell me-2"></i><?= __('user_notif_prefs') ?></a></li>
                        <li><a class="dropdown-item" href="complaint-form.php"><i class="bi bi-exclamation-triangle me-2"></i><?= __('user_report_complaint') ?></a></li>
                        <li><a class="dropdown-item" href="my-complaints.php"><i class="bi bi-chat-left-dots me-2"></i><?= __('user_my_complaints') ?></a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form action="logout.php" method="post" class="d-inline">
                                <?= csrfField() ?>
                                <button type="submit" class="dropdown-item text-danger">
                                    <i class="bi bi-box-arrow-right me-2"></i><?= __('user_sign_out') ?>
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </nav>
        
        <!-- Page Content -->
        <div class="content-wrapper">
            <?php if (!empty($appLogo) && file_exists(appUploadPath('logos/' . $appLogo))): ?>
                <div class="text-center mb-4" style="padding: 2rem 0;">
                    <img src="uploads/logos/<?= h($appLogo) ?>" alt="<?= h($appName) ?>" style="max-width: 200px; max-height: 150px; width: auto; height: auto; border-radius: 12px; box-shadow: 0 8px 16px rgba(0,0,0,0.15);">
                </div>
            <?php endif; ?>
            <?php displayFlash(); ?>
