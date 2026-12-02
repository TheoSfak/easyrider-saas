<?php
/**
 * EasyRide - My Points & History
 */

require_once __DIR__ . '/bootstrap.php';
requireLogin();

if (getSetting('points_enabled', '1') !== '1') {
    setFlash('warning', _t('The points system is disabled.', 'Το σύστημα πόντων είναι απενεργοποιημένο.'));
    redirect('dashboard.php');
}

$pageTitle = _t('My Points', 'Οι Πόντοι μου');
$user = getCurrentUser();

$page = max(1, (int) get('page', 1));
$perPage = 20;

// Get points history
$total = dbFetchValue(
    "SELECT COUNT(*) FROM member_points WHERE user_id = ?",
    [$user['id']]
);
$pagination = paginate($total, $page, $perPage);

$pointsHistory = dbFetchAll(
    "SELECT vp.*, 
            CASE WHEN vp.pointable_type = 'App\\\\Models\\\\Shift' THEN m.title ELSE NULL END as shift_title,
            CASE WHEN vp.pointable_type = 'App\\\\Models\\\\Shift' THEN s.start_time ELSE NULL END as start_time,
            CASE WHEN vp.pointable_type = 'App\\\\Models\\\\Shift' THEN m.title ELSE NULL END as mission_title
     FROM member_points vp
     LEFT JOIN shifts s ON vp.pointable_type = 'App\\\\Models\\\\Shift' AND vp.pointable_id = s.id
     LEFT JOIN missions m ON s.mission_id = m.id
     WHERE vp.user_id = ?
     ORDER BY vp.created_at DESC
     LIMIT {$pagination['offset']}, {$pagination['per_page']}",
    [$user['id']]
);

// Get monthly breakdown
$monthlyPoints = dbFetchAll(
    "SELECT DATE_FORMAT(created_at, '%Y-%m') as month, SUM(points) as total
     FROM member_points
     WHERE user_id = ?
     GROUP BY month
     ORDER BY month DESC
     LIMIT 12",
    [$user['id']]
);

// Get rank
$rank = dbFetchValue(
    "SELECT COUNT(*) + 1 FROM users WHERE total_points > ? AND is_active = 1",
    [$user['total_points']]
);

$totalMembers = dbFetchValue("SELECT COUNT(*) FROM users WHERE is_active = 1");

// Stats
$thisMonth = dbFetchValue(
    "SELECT COALESCE(SUM(points), 0) FROM member_points 
     WHERE user_id = ? AND created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')",
    [$user['id']]
);

$thisYear = dbFetchValue(
    "SELECT COALESCE(SUM(points), 0) FROM member_points 
     WHERE user_id = ? AND YEAR(created_at) = YEAR(CURDATE())",
    [$user['id']]
);

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0">
        <i class="bi bi-star me-2"></i><?= _t('My Points', 'Οι Πόντοι μου') ?>
    </h1>
    <a href="leaderboard.php" class="btn btn-outline-warning">
        <i class="bi bi-trophy me-1"></i><?= _t('Leaderboard', 'Κατάταξη') ?>
    </a>
</div>

<!-- Stats Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card stats-card warning">
            <div class="card-body text-center">
                <h2 class="mb-0"><?= number_format($user['total_points']) ?></h2>
                <small class="text-muted"><?= _t('Total Points', 'Συνολικοί Πόντοι') ?></small>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card stats-card primary">
            <div class="card-body text-center">
                <h2 class="mb-0">#<?= $rank ?></h2>
                <small class="text-muted"><?= _t('Rank (out of ' . $totalMembers . ')', 'Κατάταξη (από ' . $totalMembers . ')') ?></small>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card stats-card success">
            <div class="card-body text-center">
                <h2 class="mb-0"><?= number_format($thisMonth) ?></h2>
                <small class="text-muted"><?= _t('This month', 'Αυτόν τον μήνα') ?></small>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card stats-card info">
            <div class="card-body text-center">
                <h2 class="mb-0"><?= number_format($thisYear) ?></h2>
                <small class="text-muted"><?= _t('This year', 'Φέτος') ?></small>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-lg-8">
        <!-- Points History -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-clock-history me-1"></i><?= _t('Points History', 'Ιστορικό Πόντων') ?></h5>
            </div>
            <div class="card-body">
                <?php if (empty($pointsHistory)): ?>
                    <p class="text-muted"><?= _t('You have not earned any points yet.', 'Δεν έχετε κερδίσει πόντους ακόμα.') ?></p>
                    <p><?= _t('Participate in shifts to earn points!', 'Συμμετέχετε σε Κύκλους Συμμετοχών για να κερδίσετε πόντους!') ?></p>
                    <a href="missions.php" class="btn btn-primary">
                        <i class="bi bi-search me-1"></i><?= _t('Browse Rides', 'Βρείτε Αποστολές') ?>
                    </a>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th><?= _t('Date', 'Ημ/νία') ?></th>
                                    <th><?= _t('Description', 'Περιγραφή') ?></th>
                                    <th><?= _t('Reason', 'Λόγος') ?></th>
                                    <th class="text-end"><?= _t('Points', 'Πόντοι') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pointsHistory as $ph): ?>
                                    <tr>
                                        <td><?= formatDate($ph['created_at']) ?></td>
                                        <td>
                                            <?php if ($ph['pointable_type'] === 'App\\Models\\Shift' && $ph['shift_title']): ?>
                                                <a href="shift-view.php?id=<?= $ph['pointable_id'] ?>">
                                                    <?= h($ph['shift_title']) ?>
                                                </a>
                                                <br><small class="text-muted"><?= h($ph['mission_title']) ?></small>
                                            <?php else: ?>
                                                <?= h($ph['description'] ?: $ph['reason']) ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= h($ph['reason'] ?: '-') ?></td>
                                        <td class="text-end">
                                            <strong class="text-success">+<?= $ph['points'] ?></strong>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?= paginationLinks($pagination) ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <div class="col-lg-4">
        <!-- Points Info -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-info-circle me-1"></i><?= _t('How do I earn points?', 'Πώς κερδίζω πόντους;') ?></h5>
            </div>
            <div class="card-body">
                <ul class="list-unstyled mb-0">
                    <li class="mb-2">
                        <strong><?= POINTS_PER_HOUR ?> <?= _t('points', 'πόντοι') ?></strong> <?= _t('per participation hour', 'ανά ώρα συμμετοχής') ?>
                    </li>
                    <li class="mb-2">
                        <strong>×<?= WEEKEND_MULTIPLIER ?></strong> <?= _t('for weekends', 'για Σαββατοκύριακα') ?>
                    </li>
                    <li class="mb-2">
                        <strong>×<?= NIGHT_MULTIPLIER ?></strong> <?= _t('for night shifts', 'για νυχτερινούς Κύκλους Συμμετοχών') ?>
                    </li>
                    <li class="mb-2">
                        <strong>×<?= MEDICAL_MULTIPLIER ?></strong> <?= _t('for medical missions', 'για ιατρικές αποστολές') ?>
                    </li>
                </ul>
            </div>
        </div>
        
        <!-- Monthly Breakdown -->
        <?php if (!empty($monthlyPoints)): ?>
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-graph-up me-1"></i><?= _t('Monthly Breakdown', 'Μηνιαία Ανάλυση') ?></h5>
            </div>
            <div class="card-body">
                <?php 
                $months = [
                    '01' => _t('Jan', 'Ιαν'), '02' => _t('Feb', 'Φεβ'), '03' => _t('Mar', 'Μαρ'), '04' => _t('Apr', 'Απρ'),
                    '05' => _t('May', 'Μαϊ'), '06' => _t('Jun', 'Ιουν'), '07' => _t('Jul', 'Ιουλ'), '08' => _t('Aug', 'Αυγ'),
                    '09' => _t('Sep', 'Σεπ'), '10' => _t('Oct', 'Οκτ'), '11' => _t('Nov', 'Νοε'), '12' => _t('Dec', 'Δεκ')
                ];
                $maxPoints = max(array_column($monthlyPoints, 'total')) ?: 1;
                ?>
                <?php foreach ($monthlyPoints as $mp): ?>
                    <?php 
                    $parts = explode('-', $mp['month']);
                    $monthName = $months[$parts[1]] . ' ' . $parts[0];
                    $percentage = ($mp['total'] / $maxPoints) * 100;
                    ?>
                    <div class="mb-2">
                        <div class="d-flex justify-content-between small mb-1">
                            <span><?= $monthName ?></span>
                            <strong><?= number_format($mp['total']) ?></strong>
                        </div>
                        <div class="progress" style="height: 8px;">
                            <div class="progress-bar bg-warning" style="width: <?= $percentage ?>%"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
