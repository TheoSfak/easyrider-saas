<?php
/**
 * EasyRide - Member View
 */

require_once __DIR__ . '/bootstrap.php';
requirePermission('members_view');

$id = (int) get('id');
if (!$id) {
    redirect('members.php');
}

$member = dbFetchOne(
    "SELECT u.*,
            vp.name as position_name, vp.color as position_color, vp.icon as position_icon,
            mb.name as motorcycle_brand_name, mm.name as motorcycle_model_name
     FROM users u
     LEFT JOIN member_positions vp ON u.position_id = vp.id
     LEFT JOIN motorcycle_brands mb ON u.motorcycle_brand_id = mb.id
     LEFT JOIN motorcycle_models mm ON u.motorcycle_model_id = mm.id
     WHERE u.id = ?",
    [$id]
);

if (!$member) {
    setFlash('error', _t('Member not found.', 'Το μέλος δεν βρέθηκε.'));
    redirect('members.php');
}

$pageTitle = $member['name'];
$canManageMembers = isAdmin() || hasPagePermission('members_manage');

// Handle actions
if (isPost()) {
    verifyCsrf();
    $action = post('action');
    
    if ($action === 'delete_personal_data') {
        // GDPR-compliant personal data deletion
        // Only system admins can delete personal data
        if (!isSystemAdmin()) {
            setFlash('error', _t('You do not have permission for this action.', 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.'));
            redirect('member-view.php?id=' . $id);
        }
        
        // Anonymize user data
        $anonymizedEmail = 'deleted_' . $id . '_' . time() . '@deleted.local';
        
        db()->beginTransaction();
        try {
            dbExecute(
                "UPDATE users SET 
                 name = ?, 
                 email = ?, 
                 phone = NULL, 
                 is_active = 0,
                 updated_at = NOW() 
                 WHERE id = ?",
                [_t('[Deleted User]', '[Διαγραμμένος Χρήστης]'), $anonymizedEmail, $id]
            );
            
            // Delete member profile
            dbExecute("DELETE FROM member_profiles WHERE user_id = ?", [$id]);
            
            // Delete user skills
            dbExecute("DELETE FROM user_skills WHERE user_id = ?", [$id]);
            
            // Delete user achievements
            dbExecute("DELETE FROM user_achievements WHERE user_id = ?", [$id]);
            
            // Delete notifications
            dbExecute("DELETE FROM notifications WHERE user_id = ?", [$id]);
            
            logAudit('delete_personal_data', 'users', $id, 'GDPR data deletion');
            
            db()->commit();
            setFlash('success', _t('Personal data deleted successfully.', 'Τα προσωπικά δεδομένα διαγράφηκαν επιτυχώς.'));
        } catch (Exception $e) {
            db()->rollBack();
            setFlash('error', _t('Error deleting personal data.', 'Σφάλμα κατά τη διαγραφή προσωπικών δεδομένων.'));
        }
        redirect('members.php');
    }

    if ($action === 'upload_document') {
        if (!$canManageMembers) {
            setFlash('error', _t('You do not have permission for this action.', 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.'));
            redirect('member-view.php?id=' . $id);
        }
        if (empty($_FILES['doc_files']['name'][0])) {
            setFlash('error', _t('Please select at least one file.', 'Παρακαλώ επιλέξτε τουλάχιστον ένα αρχείο.'));
            redirect('member-view.php?id=' . $id . '#documents');
        }
        $allowedMime = ['application/pdf', 'image/jpeg', 'image/png', 'image/gif',
                        'image/webp', 'application/msword',
                        'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
        $allowedExt  = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'doc', 'docx'];
        $destDir     = __DIR__ . '/uploads/member-docs/';
        if (!is_dir($destDir)) mkdir($destDir, 0755, true);
        $uploadedCount = 0;
        $errors        = [];
        $fileCount     = count($_FILES['doc_files']['name']);
        for ($i = 0; $i < $fileCount; $i++) {
            if (empty($_FILES['doc_files']['tmp_name'][$i])) continue;
            $tmpName  = $_FILES['doc_files']['tmp_name'][$i];
            $origName = basename($_FILES['doc_files']['name'][$i]);
            $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            if (class_exists('finfo')) {
                $fi   = new finfo(FILEINFO_MIME_TYPE);
                $mime = $fi->file($tmpName);
            } else {
                $mime = mime_content_type($tmpName);
            }
            if (!in_array($ext, $allowedExt) || !in_array($mime, $allowedMime)) {
                $errors[] = _t('Disallowed file type: ', 'Μη επιτρεπτός τύπος: ') . $origName;
                continue;
            }
            $maxSize = 15 * 1024 * 1024; // 15MB
            if ($_FILES['doc_files']['size'][$i] > $maxSize) {
                $errors[] = _t('File size exceeded (15MB): ', 'Υπέρβαση μεγέθους (15MB): ') . $origName;
                continue;
            }
            $label      = pathinfo($origName, PATHINFO_FILENAME);
            $storedName = 'vdoc_' . $id . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (!move_uploaded_file($tmpName, $destDir . $storedName)) {
                $errors[] = _t('Failed to save: ', 'Αποτυχία αποθήκευσης: ') . $origName;
                continue;
            }
            dbInsert(
                "INSERT INTO member_documents (user_id, label, original_name, stored_name, mime_type, file_size, uploaded_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
                [$id, $label, $origName, $storedName, $mime, $_FILES['doc_files']['size'][$i], getCurrentUserId()]
            );
            logAudit('upload_document', 'member_documents', $id, $origName);
            $uploadedCount++;
        }
        if ($uploadedCount > 0) {
            $msg = _t('Successfully uploaded ' . $uploadedCount . ' file(s).', 'Ανέβηκαν επιτυχώς ' . $uploadedCount . ' αρχεία.');
            if (!empty($errors)) $msg .= ' ' . _t('Errors: ', 'Σφάλματα: ') . implode(', ', $errors);
            setFlash('success', $msg);
        } else {
            setFlash('error', _t('No files were uploaded.', 'Κανένα αρχείο δεν ανέβηκε.') . (!empty($errors) ? ' ' . implode(', ', $errors) : ''));
        }
        redirect('member-view.php?id=' . $id . '#documents');
    }

    if ($action === 'delete_document') {
        if (!$canManageMembers) {
            setFlash('error', _t('You do not have permission for this action.', 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.'));
            redirect('member-view.php?id=' . $id);
        }
        $docId = (int) post('doc_id');
        $doc   = dbFetchOne("SELECT * FROM member_documents WHERE id = ? AND user_id = ?", [$docId, $id]);
        if ($doc) {
            $filePath = __DIR__ . '/uploads/member-docs/' . $doc['stored_name'];
            if (file_exists($filePath)) unlink($filePath);
            dbExecute("DELETE FROM member_documents WHERE id = ?", [$docId]);
            logAudit('delete_document', 'member_documents', $docId, $doc['label']);
            setFlash('success', _t('File deleted.', 'Το αρχείο διαγράφηκε.'));
        }
        redirect('member-view.php?id=' . $id . '#documents');
    }

    if ($action === 'upload_photo') {
        if (!$canManageMembers) {
            setFlash('error', _t('You do not have permission for this action.', 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.'));
            redirect('member-view.php?id=' . $id);
        }
        if (!empty($_FILES['photo']['name']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['photo'];
            $allowedMime = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            if (!in_array($mime, $allowedMime)) {
                setFlash('error', _t('Only image files are allowed (JPG, PNG, GIF, WebP).', 'Επιτρέπονται μόνο αρχεία εικόνας (JPG, PNG, GIF, WebP).'));
            } elseif ($file['size'] > 5 * 1024 * 1024) {
                setFlash('error', _t('File cannot be larger than 5MB.', 'Το αρχείο δεν μπορεί να είναι μεγαλύτερο από 5MB.'));
            } else {
                $src = match($mime) {
                    'image/jpeg' => imagecreatefromjpeg($file['tmp_name']),
                    'image/png'  => imagecreatefrompng($file['tmp_name']),
                    'image/gif'  => imagecreatefromgif($file['tmp_name']),
                    'image/webp' => imagecreatefromwebp($file['tmp_name']),
                    default      => false,
                };
                if ($src) {
                    $srcW = imagesx($src);
                    $srcH = imagesy($src);
                    $cropSize = min($srcW, $srcH);
                    $cropX = (int)(($srcW - $cropSize) / 2);
                    $cropY = (int)(($srcH - $cropSize) / 2);
                    $dst = imagecreatetruecolor(250, 250);
                    imagecopyresampled($dst, $src, 0, 0, $cropX, $cropY, 250, 250, $cropSize, $cropSize);
                    $filename = $id . '.jpg';
                    $savePath = __DIR__ . '/uploads/avatars/' . $filename;
                    $avatarDir = dirname($savePath);
                    if (!is_dir($avatarDir)) {
                        mkdir($avatarDir, 0755, true);
                    }
                    imagejpeg($dst, $savePath, 90);
                    imagedestroy($src);
                    imagedestroy($dst);
                    dbExecute("UPDATE users SET profile_photo = ?, updated_at = NOW() WHERE id = ?", [$filename, $id]);
                    logAudit('upload_photo', 'users', $id);
                    setFlash('success', _t('Profile photo updated.', 'Η φωτογραφία προφίλ ενημερώθηκε.'));
                } else {
                    setFlash('error', _t('Unable to process the image.', 'Αδυναμία επεξεργασίας της εικόνας.'));
                }
            }
        } elseif (post('delete_photo') === '1') {
            $oldFile = __DIR__ . '/uploads/avatars/' . $id . '.jpg';
            if (file_exists($oldFile)) unlink($oldFile);
            dbExecute("UPDATE users SET profile_photo = NULL, updated_at = NOW() WHERE id = ?", [$id]);
            logAudit('delete_photo', 'users', $id);
            setFlash('success', _t('Photo deleted.', 'Η φωτογραφία διαγράφηκε.'));
        }
        redirect('member-view.php?id=' . $id);
    }

    if ($action === 'update_member_since') {
        if (!$canManageMembers) {
            setFlash('error', _t('You do not have permission for this action.', 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.'));
            redirect('member-view.php?id=' . $id);
        }
        $newDate = post('member_since_date', '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $newDate) || !strtotime($newDate)) {
            setFlash('error', _t('Invalid date.', 'Μη έγκυρη ημερομηνία.'));
        } else {
            dbExecute("UPDATE users SET created_at = ? WHERE id = ?", [$newDate . ' 00:00:00', $id]);
            logAudit('update_member_since', 'users', $id, _t('Changed member since date to ' . $newDate, 'Αλλαγή ημερομηνίας μέλους σε ' . $newDate));
            setFlash('success', _t('Member since date updated.', 'Η ημερομηνία μέλους ενημερώθηκε.'));
        }
        redirect('member-view.php?id=' . $id);
    }

}

// Get profile
$profile = dbFetchOne("SELECT * FROM member_profiles WHERE user_id = ?", [$id]);

// Get documents
$documents = dbFetchAll(
    "SELECT vd.*, u.name as uploader_name FROM member_documents vd
     LEFT JOIN users u ON vd.uploaded_by = u.id
     WHERE vd.user_id = ? ORDER BY vd.created_at DESC",
    [$id]
);

// Get achievements
$achievements = [];
if (getSetting('achievements_enabled', '1') === '1') {
    $achievements = dbFetchAll(
        "SELECT a.*, ua.earned_at FROM achievements a
         JOIN user_achievements ua ON a.id = ua.achievement_id
         WHERE ua.user_id = ?
         ORDER BY ua.earned_at DESC",
        [$id]
    );
}

// Get recent participations
$participations = dbFetchAll(
    "SELECT pr.*, s.start_time, s.end_time, m.title as mission_title
     FROM participation_requests pr
     JOIN shifts s ON pr.shift_id = s.id
     JOIN missions m ON s.mission_id = m.id
     WHERE pr.member_id = ?
     ORDER BY s.start_time DESC
     LIMIT 20",
    [$id]
);

// Get stats
$stats = [
    'total_shifts' => dbFetchValue(
        "SELECT COUNT(*) FROM participation_requests WHERE member_id = ? AND status = '" . PARTICIPATION_APPROVED . "'",
        [$id]
    ),
    'attended_shifts' => dbFetchValue(
        "SELECT COUNT(*) FROM participation_requests WHERE member_id = ? AND attended = 1",
        [$id]
    ),
    'total_hours' => dbFetchValue(
        "SELECT COALESCE(SUM(actual_hours), 0) FROM participation_requests WHERE member_id = ? AND attended = 1",
        [$id]
    ),
    'pending_requests' => dbFetchValue(
        "SELECT COUNT(*) FROM participation_requests WHERE member_id = ? AND status = '" . PARTICIPATION_PENDING . "'",
        [$id]
    ),
];

// Τ.Ε.Π. hours (only relevant for TRAINEE_RESCUER)
$tepHours = 0;
$tepGoal = (int) getSetting('prereq_tep_hours_goal', '40');
$tepPct = 0;
$tepColor = 'danger';
if (($member['member_type'] ?? '') === VTYPE_TRAINEE) {
    $tepHours = (float) dbFetchValue(
        "SELECT COALESCE(SUM(
            CASE WHEN pr.actual_hours IS NOT NULL THEN pr.actual_hours
            ELSE TIMESTAMPDIFF(HOUR, s.start_time, s.end_time) END
        ), 0)
        FROM participation_requests pr
        JOIN shifts s ON pr.shift_id = s.id
        JOIN missions m ON s.mission_id = m.id
        WHERE pr.member_id = ? AND pr.status = ? AND pr.attended = 1
          AND m.mission_type_id = ?",
        [$id, PARTICIPATION_APPROVED, getTepMissionTypeId()]
    );
    $tepPct = $tepGoal > 0 ? min(100, round(($tepHours / $tepGoal) * 100)) : 0;
    $tepColor = $tepHours >= $tepGoal ? 'success' : ($tepHours >= 25 ? 'info' : ($tepHours >= 10 ? 'warning' : 'danger'));
}

// Points history
$pointsHistory = dbFetchAll(
    "SELECT vp.*, 
            CASE WHEN vp.pointable_type = 'App\\\\Models\\\\Shift' THEN s.id ELSE NULL END as shift_id,
            CASE WHEN vp.pointable_type = 'App\\\\Models\\\\Shift' THEN m.title ELSE NULL END as shift_title
     FROM member_points vp
     LEFT JOIN shifts s ON vp.pointable_type = 'App\\\\Models\\\\Shift' AND vp.pointable_id = s.id
     LEFT JOIN missions m ON s.mission_id = m.id
     WHERE vp.user_id = ?
     ORDER BY vp.created_at DESC
     LIMIT 10",
    [$id]
);

// Active inventory bookings for this member
$activeBookings = [];
if (function_exists('inventoryTablesExist') && inventoryTablesExist()) {
    $activeBookings = getUserActiveBookings($id);
} elseif (file_exists(__DIR__ . '/includes/inventory-functions.php')) {
    require_once __DIR__ . '/includes/inventory-functions.php';
    if (inventoryTablesExist()) {
        $activeBookings = getUserActiveBookings($id);
    }
}

include __DIR__ . '/includes/header.php';
?>

<style>
/* Member Profile Beautification */
.hero-profile {
    background: var(--primary-gradient);
    border-radius: 1rem;
    padding: 1.5rem;
    color: #fff;
    margin-bottom: 1.5rem;
    box-shadow: 0 8px 32px rgba(232,121,44,.25);
    position: relative;
    overflow: hidden;
}
.hero-profile::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -20%;
    width: 300px;
    height: 300px;
    background: rgba(255,255,255,.06);
    border-radius: 50%;
}
.hero-profile .hero-avatar {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    object-fit: cover;
    border: 3px solid rgba(255,255,255,.4);
    box-shadow: 0 4px 15px rgba(0,0,0,.2);
}
.hero-profile .hero-avatar-placeholder {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background: rgba(255,255,255,.15);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 2rem;
    border: 3px solid rgba(255,255,255,.4);
}
.hero-profile .hero-actions .btn {
    border-color: rgba(255,255,255,.4);
    color: #fff;
    backdrop-filter: blur(4px);
    background: rgba(255,255,255,.1);
    font-size: .82rem;
    padding: .35rem .75rem;
}
.hero-profile .hero-actions .btn:hover {
    background: rgba(255,255,255,.25);
    border-color: rgba(255,255,255,.7);
}
.vp-stat-card {
    border: none;
    border-radius: .75rem;
    box-shadow: 0 2px 12px rgba(0,0,0,.06);
    transition: transform .2s, box-shadow .2s;
    overflow: hidden;
}
.vp-stat-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 6px 20px rgba(0,0,0,.1);
}
.vp-stat-card .stat-icon {
    width: 42px;
    height: 42px;
    border-radius: .6rem;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
    color: #fff;
    flex-shrink: 0;
}
.vp-stat-card .stat-value {
    font-size: 1.5rem;
    font-weight: 700;
    line-height: 1;
}
.vp-card {
    border: none;
    border-radius: .75rem;
    box-shadow: 0 2px 12px rgba(0,0,0,.05);
    transition: box-shadow .2s;
    overflow: hidden;
}
.vp-card:hover { box-shadow: 0 4px 18px rgba(0,0,0,.09); }
.vp-card .card-header {
    background: #fff;
    border-bottom: 2px solid #eee;
    padding: .75rem 1rem;
}
.vp-card .card-header h5 { font-size: .95rem; font-weight: 600; }
.vp-card.border-accent-primary .card-header { border-bottom-color: var(--accent-color); }
.vp-card.border-accent-success .card-header { border-bottom-color: #10b981; }
.vp-card.border-accent-info .card-header { border-bottom-color: #06b6d4; }
.vp-card.border-accent-warning .card-header { border-bottom-color: #f59e0b; }
.vp-card.border-accent-danger .card-header { border-bottom-color: #ef4444; }
.vp-card.border-accent-secondary .card-header { border-bottom-color: #6c757d; }
.vp-info-label { color: #6c757d; font-size: .82rem; margin-bottom: .15rem; }
.vp-info-value { font-weight: 500; font-size: .92rem; margin-bottom: .75rem; }
@media (max-width: 768px) {
    .hero-profile { padding: 1rem; text-align: center; }
    .hero-profile .d-flex { flex-direction: column; gap: .75rem; }
    .hero-profile .hero-actions { justify-content: center !important; flex-wrap: wrap; }
    .vp-stat-card .card-body { padding: .65rem !important; }
    .vp-stat-card .stat-value { font-size: 1.2rem; }
}
</style>

<!-- Hero Profile Header -->
<div class="hero-profile">
    <div class="d-flex align-items-center gap-3">
        <?php
        $vpPhoto = $member['profile_photo'] ?? null;
        $vpPhotoExists = $vpPhoto && file_exists(__DIR__ . '/uploads/avatars/' . $vpPhoto);
        ?>
        <?php if ($vpPhotoExists): ?>
            <img src="<?= BASE_URL ?>/uploads/avatars/<?= h($vpPhoto) ?>?t=<?= time() ?>" class="hero-avatar" alt="">
        <?php else: ?>
            <div class="hero-avatar-placeholder"><i class="bi bi-person-fill"></i></div>
        <?php endif; ?>
        <div class="flex-grow-1">
            <h1 class="h4 mb-1 text-white fw-bold">
                <?= h($member['name']) ?>
                <?= memberTypeBadge($member['member_type'] ?? VTYPE_RESCUER) ?>
                <?php if (!empty($member['position_name'])): ?>
                    <span class="badge bg-<?= h($member['position_color'] ?? 'secondary') ?> ms-1" style="font-size:.7rem">
                        <?php if ($member['position_icon']): ?><i class="<?= h($member['position_icon']) ?> me-1"></i><?php endif; ?>
                        <?= h(localizeSeed($member['position_name'])) ?>
                    </span>
                <?php endif; ?>
            </h1>
            <div style="opacity:.85">
                <i class="bi bi-envelope me-1"></i><?= h($member['email']) ?>
                <?php if ($member['phone']): ?>
                    <span class="ms-3"><i class="bi bi-telephone me-1"></i><?php if ($member['phone']): ?><a href="tel:<?= h($member['phone']) ?>" style="color:#fff !important; text-decoration:none;"><?= h($member['phone']) ?></a><?php else: ?>-<?php endif; ?></span>
                <?php endif; ?>
            </div>
            <div class="mt-1">
                <?php if ($member['is_active']): ?>
                    <span class="badge bg-success" style="font-size:.72rem"><i class="bi bi-check-circle me-1"></i><?= _t('Active', 'Ενεργός') ?></span>
                <?php else: ?>
                    <span class="badge bg-secondary" style="font-size:.72rem"><?= _t('Inactive', 'Ανενεργός') ?></span>
                <?php endif; ?>
                <?= roleBadge($member['role']) ?>
                <span class="badge bg-light text-dark ms-1" style="font-size:.72rem"><i class="bi bi-calendar3 me-1"></i><?= _t('Member since', 'Μέλος από') ?> <?= formatDate($member['created_at']) ?><?php if ($canManageMembers): ?> <a href="#" data-bs-toggle="modal" data-bs-target="#memberSinceModal" style="color:#6c757d;" title="<?= _t('Change date', 'Αλλαγή ημερομηνίας') ?>"><i class="bi bi-pencil-square"></i></a><?php endif; ?></span>
            </div>
        </div>
        <div class="hero-actions d-flex gap-2 flex-shrink-0">
            <a href="member-form.php?id=<?= $id ?>" class="btn btn-sm"><i class="bi bi-pencil me-1"></i><?= _t('Edit', 'Επεξεργασία') ?></a>
            <a href="member-report.php?id=<?= $id ?>" target="_blank" class="btn btn-sm"><i class="bi bi-file-earmark-text me-1"></i><?= _t('Report', 'Αναφορά') ?></a>
            <?php if (isSystemAdmin()): ?>
                <button type="button" class="btn btn-sm" data-bs-toggle="modal" data-bs-target="#deleteDataModal">
                    <i class="bi bi-shield-x me-1"></i><?= _t('Delete Data', 'Διαγραφή Δεδομένων') ?>
                </button>
            <?php endif; ?>
            <a href="members.php" class="btn btn-sm"><i class="bi bi-arrow-left me-1"></i><?= _t('Back', 'Πίσω') ?></a>
        </div>
    </div>
</div>

<?php if (($member['member_type'] ?? '') === VTYPE_TRAINEE): ?>
<!-- Τ.Ε.Π. Hours Progress Bar (only for trainee rescuers) -->
<div class="card vp-card mb-4" style="border-left: 4px solid var(--bs-<?= $tepColor ?>)">
    <div class="card-body py-3">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div>
                <i class="bi bi-hospital text-<?= $tepColor ?> me-1"></i>
                <strong><?= _t('ER Hours', 'Ώρες Τ.Ε.Π.') ?></strong>
                <span class="text-muted ms-2 d-none d-md-inline">(<?= _t('goal:', 'στόχος:') ?> <?= $tepGoal ?> <?= _t('hours', 'ώρες') ?>)</span>
                <span class="badge bg-secondary ms-1"><?= _t('Emergency Department', 'Τμήμα Επειγόντων') ?></span>
            </div>
            <div>
                <span class="badge bg-<?= $tepColor ?> fs-6"><?= number_format($tepHours, 1) ?> / <?= $tepGoal ?> <?= _t('hours', 'ώρες') ?></span>
                <?php if ($tepHours >= $tepGoal): ?>
                    <i class="bi bi-check-circle-fill text-success ms-1" title="<?= _t('Goal completed!', 'Ολοκλήρωσε τον στόχο!') ?>"></i>
                <?php endif; ?>
            </div>
        </div>
        <div class="progress" style="height: 22px;">
            <div class="progress-bar bg-<?= $tepColor ?><?= $tepHours < $tepGoal ? ' progress-bar-striped progress-bar-animated' : '' ?>"
                 role="progressbar" style="width: <?= $tepPct ?>%"
                 aria-valuenow="<?= $tepHours ?>" aria-valuemin="0" aria-valuemax="<?= $tepGoal ?>">
                <?= $tepPct ?>%
            </div>
        </div>
        <?php if ($tepHours < $tepGoal): ?>
            <small class="text-muted mt-1 d-block"><?= _t('<strong>' . number_format($tepGoal - $tepHours, 1) . '</strong> hours remaining out of ' . $tepGoal . ' required on ER rides.', 'Απομένουν <strong>' . number_format($tepGoal - $tepHours, 1) . '</strong> ώρες από τις ' . $tepGoal . ' απαιτούμενες σε αποστολές Τ.Ε.Π.') ?></small>
        <?php else: ?>
            <small class="text-success mt-1 d-block"><i class="bi bi-check-lg"></i> <?= _t('The trainee has completed the ' . $tepGoal . '-hour ER goal!', 'Ο δόκιμος έχει ολοκληρώσει τον στόχο των ' . $tepGoal . ' ωρών Τ.Ε.Π.!') ?></small>
        <?php endif; ?>
    </div>
</div>
<?php endif; // VTYPE_TRAINEE ?>

<!-- Stats Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card vp-stat-card">
            <div class="card-body d-flex align-items-center gap-3 py-3 px-3">
                <div class="stat-icon" style="background:var(--primary-gradient)"><i class="bi bi-calendar2-check"></i></div>
                <div>
                    <div class="stat-value text-dark"><?= $stats['total_shifts'] ?></div>
                    <small class="text-muted"><?= _t('Shifts', 'Κύκλοι Συμμετοχών') ?></small>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card vp-stat-card">
            <div class="card-body d-flex align-items-center gap-3 py-3 px-3">
                <div class="stat-icon" style="background:linear-gradient(135deg,#10b981,#059669)"><i class="bi bi-person-check"></i></div>
                <div>
                    <div class="stat-value text-dark"><?= $stats['attended_shifts'] ?></div>
                    <small class="text-muted"><?= _t('Attendances', 'Παρουσίες') ?></small>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card vp-stat-card">
            <div class="card-body d-flex align-items-center gap-3 py-3 px-3">
                <div class="stat-icon" style="background:linear-gradient(135deg,#06b6d4,#0891b2)"><i class="bi bi-clock-history"></i></div>
                <div>
                    <div class="stat-value text-dark"><?= number_format($stats['total_hours'], 1) ?></div>
                    <small class="text-muted"><?= _t('Hours', 'Ώρες') ?></small>
                </div>
            </div>
        </div>
    </div>
    <?php if (getSetting('points_enabled', '1') === '1'): ?>
    <div class="col-6 col-md-3">
        <div class="card vp-stat-card">
            <div class="card-body d-flex align-items-center gap-3 py-3 px-3">
                <div class="stat-icon" style="background:linear-gradient(135deg,#f59e0b,#d97706)"><i class="bi bi-star-fill"></i></div>
                <div>
                    <div class="stat-value text-dark"><?= number_format($member['total_points']) ?></div>
                    <small class="text-muted"><?= _t('Points', 'Πόντοι') ?></small>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<div class="row">
    <div class="col-lg-8">
        <?php if (!isGuest($member)): ?>
        <?php
        $memberSubscription = dbFetchOne("SELECT * FROM member_subscriptions WHERE user_id = ? ORDER BY expiry_date DESC, id DESC LIMIT 1", [$id]);
        $subscriptionHistory = $canManageMembers
            ? dbFetchAll("SELECT * FROM member_subscriptions WHERE user_id = ? ORDER BY payment_date DESC, id DESC", [$id])
            : [];
        $irisRequestHistory = $canManageMembers
            ? dbFetchAll("SELECT sir.*, seen_by_user.name AS seen_by_name
                          FROM subscription_iris_requests sir
                          LEFT JOIN users seen_by_user ON seen_by_user.id = sir.seen_by
                          WHERE sir.user_id = ? ORDER BY sir.id DESC LIMIT 5", [$id])
            : [];
        $vDaysLeft = $memberSubscription ? (int) floor((strtotime($memberSubscription['expiry_date']) - strtotime(date('Y-m-d'))) / 86400) : null;
        $vSubColor = $vDaysLeft === null ? 'secondary' : ($vDaysLeft < 0 ? 'danger' : ($vDaysLeft <= 7 ? 'danger' : ($vDaysLeft <= 30 ? 'warning' : ($vDaysLeft <= 90 ? 'info' : 'success'))));
        ?>
        <div class="card vp-card border-accent-<?= $vSubColor ?> mb-4" id="subscription">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0"><i class="bi bi-cash-coin text-<?= $vSubColor ?> me-2"></i><?= _t('Annual Subscription', 'Ετήσια Συνδρομή') ?></h5>
                <?php if ($canManageMembers): ?>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#memberPaymentHistoryModal">
                        <i class="bi bi-clock-history me-1"></i><?= _t('Payments', 'Πληρωμές') ?> <span class="badge text-bg-primary ms-1"><?= count($subscriptionHistory) ?></span>
                    </button>
                    <a class="btn btn-sm btn-primary" href="subscriptions.php?<?= h(http_build_query(['user_id' => $id, 'open_payment' => 1])) ?>">
                        <i class="bi bi-plus-lg me-1"></i><?= _t('New payment', 'Νέα πληρωμή') ?>
                    </a>
                </div>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if (!$memberSubscription): ?>
                <div class="alert alert-warning mb-0"><?= _t('No subscription recorded.', 'Δεν υπάρχει καταχωρημένη συνδρομή.') ?></div>
                <?php else: ?>
                <div class="d-flex justify-content-between align-items-center">
                    <strong><?= _t('Expires:', 'Λήξη:') ?> <?= h(formatDate($memberSubscription['expiry_date'])) ?></strong>
                    <span class="badge bg-<?= $vSubColor ?>"><?= $vDaysLeft < 0 ? _t('Expired', 'Ληγμένη') : $vDaysLeft . ' ' . _t('days', 'ημέρες') ?></span>
                </div>
                <div class="progress mt-2" style="height:8px"><div class="progress-bar bg-<?= $vSubColor ?>" style="width:<?= max(0, min(100, (int) round((($vDaysLeft ?? 0) / 365) * 100))) ?>%"></div></div>
                <div class="small text-muted mt-2"><?= _t('Last payment:', 'Τελευταία πληρωμή:') ?> <?= h(formatDate($memberSubscription['payment_date'])) ?></div>
                <?php endif; ?>

                <?php if ($canManageMembers && !empty($irisRequestHistory)): ?>
                <hr>
                <h6 class="small text-muted"><?= _t('IRIS Request History', 'Ιστορικό αιτημάτων IRIS') ?></h6>
                <div class="small">
                    <?php foreach ($irisRequestHistory as $irisReq): ?>
                    <div class="d-flex justify-content-between border-bottom py-1">
                        <span><?= h(formatDateTime($irisReq['created_at'])) ?> — <?= (int) $irisReq['coverage_years'] ?><?= _t('yr.', 'έτ.') ?> <?= number_format((float) $irisReq['total_amount'], 2) ?>€</span>
                        <span class="badge bg-secondary"><?= h($irisReq['status']) ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($canManageMembers): ?>
        <?php
        $paymentHistoryRows = $subscriptionHistory;
        $paymentHistoryModalId = 'memberPaymentHistoryModal';
        $paymentReceiptModalId = 'memberPaymentReceiptModal';
        $paymentHistoryTitle = _t('Subscription payments — ', 'Πληρωμές συνδρομής — ') . $member['name'];
        include __DIR__ . '/includes/subscription-payment-history-modal.php';
        ?>
        <?php endif; ?>
        <?php endif; ?>

        <!-- Profile Info -->
        <div class="card vp-card border-accent-primary mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-person-vcard text-primary me-2"></i><?= _t('Profile Details', 'Στοιχεία Προφίλ') ?></h5>
            </div>
            <div class="card-body">
                <div class="row g-2">
                    <div class="col-md-6">
                        <div class="vp-info-label"><i class="bi bi-telephone me-1"></i><?= _t('Phone', 'Τηλέφωνο') ?></div>
                        <div class="vp-info-value"><?= h($member['phone'] ?: '-') ?></div>
                    </div>
                    <div class="col-md-6">
                        <div class="vp-info-label"><i class="bi bi-card-text me-1"></i><?= _t('ID Card', 'Ταυτότητα') ?></div>
                        <div class="vp-info-value"><?= h($member['id_card'] ?: '-') ?></div>
                        <div class="vp-info-label"><i class="bi bi-receipt me-1"></i><?= _t('Tax ID (TIN)', 'ΑΦΜ') ?></div>
                        <div class="vp-info-value"><?= h($member['afm'] ?: '-') ?></div>
                        <?php if (!empty($member['position_name'])): ?>
                        <div class="vp-info-label"><i class="bi bi-person-gear me-1"></i><?= _t('Position / Role', 'Θέση / Ρόλος') ?></div>
                        <div class="vp-info-value">
                            <span class="badge bg-<?= h($member['position_color'] ?? 'secondary') ?>">
                                <?php if ($member['position_icon']): ?><i class="<?= h($member['position_icon']) ?> me-1"></i><?php endif; ?>
                                <?= h(localizeSeed($member['position_name'])) ?>
                            </span>
                        </div>
                        <?php endif; ?>
                        <div class="vp-info-label"><i class="bi bi-hash me-1"></i><?= _t('Social Security No. (AMKA)', 'Α.Μ.Κ.Α.') ?></div>
                        <div class="vp-info-value"><?= h($member['amka'] ?: '-') ?></div>
                        <div class="vp-info-label"><i class="bi bi-car-front me-1"></i><?= _t('Driving License / Vehicle', 'Άδεια Οδήγησης / Όχημα') ?></div>
                        <div class="vp-info-value"><?= h($member['driving_license'] ?: '-') ?> <?= $member['vehicle_plate'] ? '/ ' . h($member['vehicle_plate']) : '' ?></div>
                        <?php if (!empty($member['motorcycle_brand_name'])): ?>
                        <div class="vp-info-label"><i class="bi bi-bicycle me-1"></i><?= _t('Motorcycle', 'Μηχανή') ?></div>
                        <div class="vp-info-value"><?= h($member['motorcycle_brand_name']) ?><?= $member['motorcycle_model_name'] ? ' / ' . h($member['motorcycle_model_name']) : '' ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <?php if (!empty($member['club_registry_number'])): ?>
                <hr class="my-3">
                <div class="vp-info-label"><i class="bi bi-journal-text me-1"></i><?= _t('Club Registry Number', 'Αρ. Μητρώου Λέσχης') ?></div>
                <div class="vp-info-value"><?= h($member['club_registry_number']) ?></div>
                <?php endif; ?>

                <?php if ($profile): ?>
                <hr>
                <h6 class="text-muted mb-3"><i class="bi bi-person-lines-fill me-1"></i><?= _t('Member Profile', 'Προφίλ Μέλους') ?></h6>
                <div class="row">
                    <div class="col-md-6">
                        <p><strong><?= _t('Blood Type:', 'Ομάδα Αίματος:') ?></strong> <?= h(($profile['blood_type'] ?? '') ?: '-') ?></p>
                        <p><strong><?= _t('Address:', 'Διεύθυνση:') ?></strong>
                            <?php
                                $addrParts = array_filter([
                                    $profile['address'] ?? '',
                                    $profile['city'] ?? '',
                                    $profile['postal_code'] ?? '',
                                ]);
                                echo $addrParts ? h(implode(', ', $addrParts)) : '-';
                            ?>
                        </p>
                        <?php if (!empty($profile['bio'])): ?>
                        <p><strong><?= _t('Bio:', 'Βιογραφικό:') ?></strong><br><?= nl2br(h($profile['bio'])) ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-6">
                        <p><strong><?= _t('Emergency Contact:', 'Επαφή Έκτακτης Ανάγκης:') ?></strong><br>
                            <?= h(($profile['emergency_contact_name'] ?? '') ?: '-') ?>
                            <?= !empty($profile['emergency_contact_phone']) ? ' (' . h($profile['emergency_contact_phone']) . ')' : '' ?>
                        </p>
                        <p><strong><?= _t('Availability:', 'Διαθεσιμότητα:') ?></strong><br>
                            <?php if ($profile['available_weekdays'] ?? 0): ?><span class="badge bg-info me-1"><?= _t('Weekdays', 'Καθημερινές') ?></span><?php endif; ?>
                            <?php if ($profile['available_weekends'] ?? 0): ?><span class="badge bg-info me-1"><?= _t('Weekends', 'Σαββατοκύριακα') ?></span><?php endif; ?>
                            <?php if ($profile['available_nights'] ?? 0): ?><span class="badge bg-secondary me-1"><?= _t('Nights', 'Νυχτερινές') ?></span><?php endif; ?>
                            <?php if (!($profile['available_weekdays'] ?? 0) && !($profile['available_weekends'] ?? 0) && !($profile['available_nights'] ?? 0)): ?><span class="text-muted">-</span><?php endif; ?>
                        </p>
                    </div>
                </div>
                <?php else: ?>
                <hr>
                <h6 class="text-muted mb-3"><i class="bi bi-person-lines-fill me-1"></i><?= _t('Member Profile', 'Προφίλ Μέλους') ?></h6>
                <div class="row">
                    <div class="col-md-6">
                        <p><strong><?= _t('Blood Type:', 'Ομάδα Αίματος:') ?></strong> -</p>
                        <p><strong><?= _t('Address:', 'Διεύθυνση:') ?></strong> -</p>
                    </div>
                    <div class="col-md-6">
                        <p><strong><?= _t('Emergency Contact:', 'Επαφή Έκτακτης Ανάγκης:') ?></strong> -</p>
                        <p><strong><?= _t('Availability:', 'Διαθεσιμότητα:') ?></strong> -</p>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Participations -->
        <div class="card vp-card border-accent-success mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-calendar-check text-success me-2"></i><?= _t('Recent Participations', 'Πρόσφατες Συμμετοχές') ?></h5>
            </div>
            <div class="card-body">
                <?php if (empty($participations)): ?>
                    <p class="text-muted"><?= _t('No participations yet.', 'Δεν υπάρχουν συμμετοχές.') ?></p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th><?= _t('Shift', 'Κύκλος Συμμετοχών') ?></th>
                                    <th><?= _t('Ride', 'Αποστολή') ?></th>
                                    <th><?= _t('Date', 'Ημ/νία') ?></th>
                                    <th><?= _t('Status', 'Κατάσταση') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($participations as $p): ?>
                                    <tr>
                                        <td>
                                            <a href="shift-view.php?id=<?= $p['shift_id'] ?>">
                                                <?= h($p['mission_title']) ?> - <?= formatDateTime($p['start_time'], 'H:i') ?>
                                            </a>
                                        </td>
                                        <td><?= h($p['mission_title']) ?></td>
                                        <td><?= formatDate($p['start_time']) ?></td>
                                        <td>
                                            <?= statusBadge($p['status']) ?>
                                            <?php if ($p['attended']): ?>
                                                <span class="badge bg-success"><i class="bi bi-check"></i></span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($activeBookings)): ?>
        <!-- Assigned Inventory Items -->
        <div class="card vp-card border-accent-primary mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-box-seam text-primary me-2"></i><?= _t('Assigned Equipment', 'Χρεωμένα Υλικά') ?></h5>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-primary rounded-pill"><?= count($activeBookings) ?></span>
                    <a href="inventory.php" class="btn btn-sm btn-outline-primary"><i class="bi bi-box-seam me-1"></i><?= _t('Inventory', 'Αποθήκη') ?></a>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Barcode</th>
                                <th><?= _t('Item', 'Υλικό') ?></th>
                                <th><?= _t('Checked Out', 'Ημ. Χρέωσης') ?></th>
                                <th><?= _t('Expected Return', 'Αναμ. Επιστροφή') ?></th>
                                <th><?= _t('Status', 'Κατάσταση') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($activeBookings as $bk):
                                $overdue = $bk['status'] === 'overdue';
                                $expectedReturn = $bk['expected_return_date'] ?? null;
                            ?>
                            <tr class="<?= $overdue ? 'table-danger' : '' ?>">
                                <td><code class="text-primary"><?= h($bk['barcode']) ?></code></td>
                                <td>
                                    <a href="inventory-view.php?id=<?= $bk['item_id'] ?>" class="text-decoration-none fw-medium">
                                        <?= h($bk['item_name']) ?>
                                    </a>
                                </td>
                                <td><small><?= formatDate($bk['created_at']) ?></small></td>
                                <td>
                                    <?php if ($expectedReturn): ?>
                                        <small class="<?= $overdue ? 'text-danger fw-bold' : '' ?>">
                                            <?= formatDate($expectedReturn) ?>
                                        </small>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($overdue): ?>
                                        <span class="badge bg-danger"><i class="bi bi-exclamation-triangle me-1"></i><?= _t('Overdue', 'Εκπρόθεσμη') ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-primary"><?= _t('Active', 'Ενεργή') ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <div class="col-lg-4">
        <!-- Profile Photo -->
        <div class="card vp-card border-accent-primary mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-camera text-primary me-2"></i><?= _t('Profile Photo', 'Φωτογραφία Προφίλ') ?></h5>
            </div>
            <div class="card-body text-center">
                <?php
                $memberPhoto = $member['profile_photo'] ?? null;
                $photoExists = $memberPhoto && file_exists(__DIR__ . '/uploads/avatars/' . $memberPhoto);
                ?>
                <?php if ($photoExists): ?>
                    <img src="<?= BASE_URL ?>/uploads/avatars/<?= h($memberPhoto) ?>?t=<?= time() ?>"
                         class="rounded-circle mb-3" style="width:120px;height:120px;object-fit:cover;" alt="">
                <?php else: ?>
                    <div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center mx-auto mb-3"
                         style="width:120px;height:120px;font-size:3rem;">
                        <i class="bi bi-person-fill"></i>
                    </div>
                <?php endif; ?>
                <h5 class="mb-1"><?= h($member['name']) ?></h5>
                <small class="text-muted d-block mb-3"><?= h($member['email']) ?></small>

                <?php if ($canManageMembers): ?>
                    <form method="post" enctype="multipart/form-data">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="upload_photo">
                        <div class="mb-2">
                            <input type="file" class="form-control form-control-sm" name="photo" accept="image/*" required>
                            <div class="form-text"><?= _t('JPG, PNG, GIF, WebP — max 5MB', 'JPG, PNG, GIF, WebP — μέγιστο 5MB') ?></div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm w-100">
                            <i class="bi bi-upload me-1"></i><?= _t('Upload', 'Ανέβασμα') ?>
                        </button>
                    </form>
                    <?php if ($photoExists): ?>
                        <form method="post" class="mt-2">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="upload_photo">
                            <input type="hidden" name="delete_photo" value="1">
                            <button type="submit" class="btn btn-outline-danger btn-sm w-100"
                                    onclick="return confirm('<?= _t('Delete photo?', 'Διαγραφή φωτογραφίας;') ?>')">
                                <i class="bi bi-trash me-1"></i><?= _t('Delete', 'Διαγραφή') ?>
                            </button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Achievements -->
        <?php if (getSetting('achievements_enabled', '1') === '1'): ?>
        <div class="card vp-card border-accent-warning mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-trophy text-warning me-2"></i><?= _t('Achievements', 'Επιτεύγματα') ?></h5>
            </div>
            <div class="card-body">
                <?php if (empty($achievements)): ?>
                    <p class="text-muted"><?= _t('No achievements yet.', 'Δεν υπάρχουν επιτεύγματα.') ?></p>
                <?php else: ?>
                    <?php foreach ($achievements as $ach): ?>
                        <div class="d-flex align-items-center mb-2">
                            <span class="fs-4 me-2"><?= h($ach['icon'] ?: '🏆') ?></span>
                            <div>
                                <strong><?= h(localizeSeed($ach['name'])) ?></strong>
                                <br><small class="text-muted"><?= formatDate($ach['earned_at']) ?></small>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Documents -->
        <?php
            $docCount   = count($documents);
            $docsPreview = array_slice($documents, 0, 5);
        ?>
        <div class="card vp-card border-accent-danger mb-4" id="documents">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    <i class="bi bi-folder2-open text-danger me-2"></i><?= _t('Files & Documents', 'Αρχεία & Έγγραφα') ?>
                    <?php if ($docCount > 0): ?>
                    <span class="badge bg-secondary ms-1"><?= $docCount ?></span>
                    <?php endif; ?>
                </h5>
                <div class="d-flex gap-2">
                    <?php if ($docCount > 5): ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#allDocsModal">
                        <i class="bi bi-list-ul me-1"></i><?= _t('All', 'Όλα') ?> (<?= $docCount ?>)
                    </button>
                    <?php endif; ?>
                    <?php if ($canManageMembers): ?>
                    <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#uploadDocModal">
                        <i class="bi bi-upload me-1"></i><?= _t('Upload', 'Ανέβασμα') ?>
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-body p-0">
                <?php if (empty($documents)): ?>
                    <p class="text-muted p-3 mb-0"><?= _t('No files uploaded.', 'Δεν υπάρχουν αρχεία.') ?></p>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($docsPreview as $doc): ?>
                            <?php
                                $isImage = str_starts_with($doc['mime_type'], 'image/');
                                $icon    = $isImage ? 'bi-file-image text-info' : 'bi-file-pdf text-danger';
                                if ($doc['mime_type'] === 'application/msword' || $doc['mime_type'] === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
                                    $icon = 'bi-file-word text-primary';
                                }
                                $sizeKb = round($doc['file_size'] / 1024);
                            ?>
                            <li class="list-group-item">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div class="text-truncate me-2" style="max-width:220px">
                                        <i class="bi <?= $icon ?> me-1"></i>
                                        <a href="member-doc-download.php?id=<?= $doc['id'] ?>&member=<?= $id ?>" target="_blank" class="fw-semibold text-decoration-none">
                                            <?= h($doc['original_name']) ?>
                                        </a>
                                        <br>
                                        <small class="text-muted"><?= $sizeKb ?>KB &middot; <?= formatDate($doc['created_at']) ?></small>
                                    </div>
                                    <?php if ($canManageMembers): ?>
                                    <form method="post" onsubmit="return confirm('<?= _t('Delete file?', 'Διαγραφή αρχείου;') ?>')" class="flex-shrink-0">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete_document">
                                        <input type="hidden" name="doc_id" value="<?= $doc['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($docCount > 5): ?>
                    <div class="p-2 text-center border-top">
                        <button type="button" class="btn btn-sm btn-link text-secondary" data-bs-toggle="modal" data-bs-target="#allDocsModal">
                            <i class="bi bi-chevron-down me-1"></i><?= _t('Show all ' . $docCount . ' files', 'Εμφάνιση όλων των ' . $docCount . ' αρχείων') ?>
                        </button>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <?php if (getSetting('points_enabled', '1') === '1'): ?>
        <!-- Points History -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-star me-1"></i><?= _t('Points History', 'Ιστορικό Πόντων') ?></h5>
            </div>
            <div class="card-body">
                <?php if (empty($pointsHistory)): ?>
                    <p class="text-muted"><?= _t('No points yet.', 'Δεν υπάρχουν πόντοι.') ?></p>
                <?php else: ?>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($pointsHistory as $ph): ?>
                            <li class="mb-2 pb-2 border-bottom">
                                <strong class="text-success">+<?= $ph['points'] ?> <?= _t('points', 'πόντοι') ?></strong>
                                <br><small class="text-muted">
                                    <?= h($ph['shift_title'] ?: $ph['description']) ?>
                                    <br><?= formatDate($ph['created_at']) ?>
                                </small>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; // points_enabled ?>
    </div>
</div>

<!-- Upload Document Modal -->
<?php if ($canManageMembers): ?>
<div class="modal fade" id="uploadDocModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-upload me-2"></i><?= _t('Upload Files', 'Ανέβασμα Αρχείων') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" enctype="multipart/form-data">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="upload_document">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><?= _t('Files', 'Αρχεία') ?> <span class="text-danger">*</span></label>
                        <input type="file" name="doc_files[]" id="docFilesInput" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.gif,.webp,.doc,.docx" multiple required>
                        <div class="form-text"><?= _t('Allowed types: PDF, JPG, PNG, DOC, DOCX. Max size per file: 15MB. You can select multiple files at once.', 'Επιτρεπτοί τύποι: PDF, JPG, PNG, DOC, DOCX. Μέγιστο μέγεθος ανά αρχείο: 15MB. Μπορείτε να επιλέξετε πολλά αρχεία ταυτόχρονα.') ?></div>
                    </div>
                    <div id="selectedFilesList" class="d-none">
                        <label class="form-label fw-semibold text-muted small"><?= _t('Selected files:', 'Επιλεγμένα αρχεία:') ?></label>
                        <ul class="list-unstyled small mb-0" id="fileNamesUl"></ul>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-success"><i class="bi bi-upload me-1"></i><?= _t('Upload', 'Ανέβασμα') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- All Documents Modal -->
<?php if (!empty($documents)): ?>
<div class="modal fade" id="allDocsModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-folder2-open me-2"></i><?= _t('All Files', 'Όλα τα Αρχεία') ?> <span class="badge bg-secondary"><?= $docCount ?></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0" style="max-height: 60vh; overflow-y: auto;">
                <!-- Search -->
                <div class="p-3 border-bottom bg-light">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="text" id="docSearchInput" class="form-control" placeholder="<?= _t('Search file...', 'Αναζήτηση αρχείου...') ?>" autocomplete="off">
                        <span class="input-group-text text-muted" id="docSearchCount"><?= $docCount ?> <?= _t('files', 'αρχεία') ?></span>
                    </div>
                </div>
                <!-- File table -->
                <div class="table-responsive">
                    <table class="table table-hover table-sm mb-0" id="allDocsTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width:40%"><?= _t('File', 'Αρχείο') ?></th>
                                <th><?= _t('Size', 'Μέγεθος') ?></th>
                                <th><?= _t('Date', 'Ημερομηνία') ?></th>
                                <th><?= _t('Uploaded By', 'Ανέβηκε από') ?></th>
                                <?php if ($canManageMembers): ?><th></th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($documents as $doc): ?>
                            <?php
                                $isImage = str_starts_with($doc['mime_type'], 'image/');
                                $icon    = $isImage ? 'bi-file-image text-info' : 'bi-file-pdf text-danger';
                                if ($doc['mime_type'] === 'application/msword' || $doc['mime_type'] === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
                                    $icon = 'bi-file-word text-primary';
                                }
                                $sizeKb = round($doc['file_size'] / 1024);
                            ?>
                            <tr class="doc-row">
                                <td>
                                    <i class="bi <?= $icon ?> me-1"></i>
                                    <a href="member-doc-download.php?id=<?= $doc['id'] ?>&member=<?= $id ?>" target="_blank" class="fw-semibold text-decoration-none doc-name">
                                        <?= h($doc['original_name']) ?>
                                    </a>
                                </td>
                                <td class="text-muted small align-middle"><?= $sizeKb ?>KB</td>
                                <td class="text-muted small align-middle"><?= formatDate($doc['created_at']) ?></td>
                                <td class="text-muted small align-middle"><?= h($doc['uploader_name']) ?></td>
                                <?php if ($canManageMembers): ?>
                                <td class="align-middle">
                                    <form method="post" onsubmit="return confirm('<?= _t('Delete file?', 'Διαγραφή αρχείου;') ?>')">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete_document">
                                        <input type="hidden" name="doc_id" value="<?= $doc['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-1">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div id="noDocsFound" class="d-none text-center text-muted py-4"><i class="bi bi-search me-1"></i><?= _t('No files found.', 'Δεν βρέθηκαν αρχεία.') ?></div>
            </div>
            <div class="modal-footer justify-content-between">
                <small class="text-muted"><?= _t('Total:', 'Σύνολο:') ?> <?= $docCount ?> <?= _t('files', 'αρχεία') ?></small>
                <?php if ($canManageMembers): ?>
                <button type="button" class="btn btn-sm btn-success" data-bs-dismiss="modal" data-bs-toggle="modal" data-bs-target="#uploadDocModal">
                    <i class="bi bi-upload me-1"></i><?= _t('Upload new', 'Ανέβασμα νέων') ?>
                </button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Delete Personal Data Modal -->
<div class="modal fade" id="deleteDataModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="bi bi-shield-x me-2"></i><?= _t('Delete Personal Data (GDPR)', 'Διαγραφή Προσωπικών Δεδομένων (GDPR)') ?></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger">
                    <i class="bi bi-exclamation-triangle me-2"></i>
                    <strong><?= _t('Warning:', 'Προειδοποίηση:') ?></strong> <?= _t('This action is permanent and cannot be undone!', 'Αυτή η ενέργεια είναι μόνιμη και δεν μπορεί να αναιρεθεί!') ?>
                </div>
                <p><strong><?= _t('The following data will be deleted:', 'Θα διαγραφούν τα ακόλουθα δεδομένα:') ?></strong></p>
                <ul>
                    <li><?= _t('Name and contact information (will be replaced with "[Deleted User]")', 'Όνομα και στοιχεία επικοινωνίας (θα αντικατασταθούν με "[Διαγραμμένος Χρήστης]")') ?></li>
                    <li><?= _t('Member profile (bio, address, emergency contact)', 'Προφίλ μέλους (βιογραφικό, διεύθυνση, επαφή έκτακτης ανάγκης)') ?></li>
                    <li><?= _t('Achievements', 'Επιτεύγματα') ?></li>
                    <li><?= _t('Notifications', 'Ειδοποιήσεις') ?></li>
                </ul>
                <p class="text-muted"><small><i class="bi bi-info-circle me-1"></i><?= _t('Ride and shift participations will be retained for statistical purposes, linked to the anonymized user.', 'Οι συμμετοχές σε αποστολές και Κύκλους Συμμετοχών θα διατηρηθούν για στατιστικούς λόγους, αλλά θα συνδεθούν με ανωνυμοποιημένο χρήστη.') ?></small></p>
                <p class="mb-0"><?= _t('Are you sure you want to delete the personal data of', 'Είστε σίγουροι ότι θέλετε να διαγράψετε τα προσωπικά δεδομένα του') ?> <strong><?= h($member['name']) ?></strong>;</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="bi bi-x me-1"></i><?= _t('Cancel', 'Ακύρωση') ?>
                </button>
                <form method="post" class="d-inline">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="delete_personal_data">
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-shield-x me-1"></i><?= _t('Permanently Delete Data', 'Οριστική Διαγραφή Δεδομένων') ?>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php if ($canManageMembers): ?>
<!-- Member Since Date Edit Modal -->
<div class="modal fade" id="memberSinceModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="update_member_since">
                <div class="modal-header">
                    <h6 class="modal-title"><i class="bi bi-calendar3 me-2"></i><?= _t('Member Since Date', 'Ημερομηνία Μέλους') ?></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label"><?= _t('Member since', 'Μέλος από') ?></label>
                    <input type="date" class="form-control" name="member_since_date" value="<?= date('Y-m-d', strtotime($member['created_at'])) ?>" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg me-1"></i><?= _t('Save', 'Αποθήκευση') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // --- Upload preview ---
    const uploadInput = document.getElementById('docFilesInput');
    if (uploadInput) {
        uploadInput.addEventListener('change', function () {
            const list = document.getElementById('selectedFilesList');
            const ul   = document.getElementById('fileNamesUl');
            ul.innerHTML = '';
            if (this.files.length > 0) {
                Array.from(this.files).forEach(function (f) {
                    const li = document.createElement('li');
                    li.innerHTML = '<i class="bi bi-file-earmark me-1"></i>' + f.name +
                        ' <span class="text-muted">(' + (f.size > 1048576
                            ? (f.size / 1048576).toFixed(1) + ' MB'
                            : Math.round(f.size / 1024) + ' KB') + ')</span>';
                    ul.appendChild(li);
                });
                list.classList.remove('d-none');
            } else {
                list.classList.add('d-none');
            }
        });
    }

    // --- All-docs modal live search ---
    const searchInput = document.getElementById('docSearchInput');
    if (searchInput) {
        searchInput.addEventListener('input', function () {
            const q       = this.value.trim().toLowerCase();
            const rows    = document.querySelectorAll('#allDocsTable .doc-row');
            const counter = document.getElementById('docSearchCount');
            const noFound = document.getElementById('noDocsFound');
            let visible   = 0;
            rows.forEach(function (row) {
                const name = row.querySelector('.doc-name').textContent.trim().toLowerCase();
                if (!q || name.includes(q)) {
                    row.classList.remove('d-none');
                    visible++;
                } else {
                    row.classList.add('d-none');
                }
            });
            counter.textContent = visible + ' <?= _t('files', 'αρχεία') ?>';
            noFound.classList.toggle('d-none', visible > 0);
            document.querySelector('#allDocsTable').classList.toggle('d-none', visible === 0);
        });

        // Reset search when modal closes
        const allDocsModal = document.getElementById('allDocsModal');
        if (allDocsModal) {
            allDocsModal.addEventListener('hidden.bs.modal', function () {
                searchInput.value = '';
                searchInput.dispatchEvent(new Event('input'));
            });
        }
    }

});
</script>
