<?php
/**
 * EasyRide - Shift View & Manage Participants
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/ride-functions.php';
requireLogin();

$id = (int) get('id');
if (!$id) {
    redirect('shifts.php');
}

$shift = dbFetchOne(
    "SELECT s.*, m.title as mission_title, m.status as mission_status, m.department_id,
            m.description, m.location, m.end_datetime as mission_end_datetime,
            m.mission_type_id, m.responsible_user_id
     FROM shifts s
     JOIN missions m ON s.mission_id = m.id
     WHERE s.id = ?",
    [$id]
);

if (!$shift) {
    setFlash('error', _t('Participation round not found.', 'Ο Κύκλος Συμμετοχών δεν βρέθηκε.'));
    redirect('shifts.php');
}

$pageTitle = $shift['mission_title'] . ' - ' . formatDateTime($shift['start_time']);
$user = getCurrentUser();
$missionCompleted = ($shift['mission_status'] === STATUS_COMPLETED);
$canManageShifts = isAdmin() || hasPagePermission('shifts_manage');

// Τ.Ε.Π.: αποκλεισμός Κύκλου Συμμετοχών Τ.Ε.Π. για μη-εξουσιοδοτημένους
$missionTypeId = (int) $shift['mission_type_id'];
$missionResponsible = (int) $shift['responsible_user_id'];
if (isTepMission($missionTypeId) && !canSeeTep($missionResponsible)) {
    setFlash('error', _t('You do not have access to ER mission participation rounds.', 'Δεν έχετε πρόσβαση σε Κύκλους Συμμετοχών αποστολών Τ.Ε.Π.'));
    redirect('missions.php');
}
$canManage = $canManageShifts && !$missionCompleted;

// Get participants
$participants = dbFetchAll(
    "SELECT pr.*, u.name, u.email, u.phone, u.member_type
     FROM participation_requests pr
     JOIN users u ON pr.member_id = u.id
     WHERE pr.shift_id = ?
     ORDER BY pr.status ASC, pr.created_at ASC",
    [$id]
);

// QR check-in feature flag
$qrEnabled = getSetting('qr_checkin_enabled', '0') === '1';

// Check if current user has applied (checked for all roles including admin)
$myParticipation = null;
foreach ($participants as $p) {
    if ($p['member_id'] == $user['id']) {
        $myParticipation = $p;
        break;
    }
}

// Handle actions
if (isPost()) {
    verifyCsrf();
    $action = post('action');
    $prId = post('participation_id');

    // Block all management actions when mission is COMPLETED
    $adminActions = ['approve', 'reject', 'reactivate', 'mark_attended', 'delete', 'add_member', 'update_notes', 'approve_swap', 'reject_swap', 'toggle_participant_gps'];
    if ($missionCompleted && in_array($action, $adminActions)) {
        setFlash('error', _t('The ride is completed. First change the status to "Closed" to make changes.', 'Η αποστολή είναι ολοκληρωμένη. Αλλάξτε πρώτα την κατάσταση σε «Κλειστή» για να κάνετε αλλαγές.'));
        redirect('shift-view.php?id=' . $id);
    }

    switch ($action) {
        case 'apply':
            $missionExpired = in_array($shift['mission_status'], [STATUS_OPEN, STATUS_CLOSED]) && strtotime($shift['mission_end_datetime']) < time();
            if ($missionExpired && !$canManageShifts) {
                setFlash('error', _t('The ride is still open, but the scheduled time has passed. You cannot apply.', 'Η αποστολή είναι ακόμα ανοιχτή αλλά ο χρόνος διεξαγωγής έχει παρέλθει. Δεν μπορείτε να υποβάλετε αίτηση.'));
            } elseif ($shift['mission_status'] !== STATUS_OPEN) {
                setFlash('error', _t('The ride is not accepting applications.', 'Η αποστολή δεν δέχεται αιτήσεις.'));
            } elseif ($myParticipation) {
                setFlash('error', _t('You have already submitted an application.', 'Έχετε ήδη υποβάλει αίτηση.'));
            } else {
                dbInsert(
                    "INSERT INTO participation_requests 
                     (shift_id, member_id, status, notes, created_at, updated_at)
                     VALUES (?, ?, ?, ?, NOW(), NOW())",
                    [$id, $user['id'], PARTICIPATION_PENDING, post('notes')]
                );
                logAudit('apply', 'participation_requests', null, "Shift $id");
                setFlash('success', _t('Your application has been submitted.', 'Η αίτησή σας υποβλήθηκε.'));
            }
            break;
            
        case 'cancel':
            if ($myParticipation && $myParticipation['status'] === PARTICIPATION_PENDING) {
                dbExecute(
                    "UPDATE participation_requests SET status = '" . PARTICIPATION_CANCELED_BY_USER . "', updated_at = NOW() WHERE id = ?",
                    [$myParticipation['id']]
                );
                logAudit('cancel', 'participation_requests', $myParticipation['id']);
                setFlash('success', _t('Your application has been canceled.', 'Η αίτησή σας ακυρώθηκε.'));
            }
            break;
            
        case 'approve':
            if ($canManage) {
                // Get participation and member info for notification
                $prInfo = dbFetchOne(
                    "SELECT pr.member_id, u.name, u.email 
                     FROM participation_requests pr 
                     JOIN users u ON pr.member_id = u.id 
                     WHERE pr.id = ?",
                    [$prId]
                );
                
                dbExecute(
                    "UPDATE participation_requests SET status = ?, decided_by = ?, decided_at = NOW(), updated_at = NOW() WHERE id = ?",
                    [PARTICIPATION_APPROVED, $user['id'], $prId]
                );
                
                // Send notification
                if ($prInfo && isNotificationEnabled('participation_approved')) {
                    $gcalLink = buildGcalLink($shift['mission_title'], $shift['start_time'], $shift['end_time'], $shift['location'] ?: '');
                    // Send email
                    sendNotificationEmail('participation_approved', $prInfo['email'], [
                        'user_name'     => $prInfo['name'],
                        'mission_title' => $shift['mission_title'],
                        'shift_date'    => formatDateTime($shift['start_time'], 'd/m/Y'),
                        'shift_time'    => formatDateTime($shift['start_time'], 'H:i'),
                        'location'      => $shift['location'] ?: _t('To be announced', 'Θα ανακοινωθεί'),
                        'gcal_link'     => $gcalLink,
                    ]);
                    
                    // Send in-app notification
                    sendNotification(
                        $prInfo['member_id'],
                        _t('Your application was approved', 'Η αίτησή σας εγκρίθηκε'),
                        _t(
                            'Your application for the participation round "' . $shift['mission_title'] . '" on ' . formatDateTime($shift['start_time']) . ' was approved.',
                            'Η αίτησή σας για τον Κύκλο Συμμετοχών "' . $shift['mission_title'] . '" στις ' . formatDateTime($shift['start_time']) . ' εγκρίθηκε.'
                        ),
                        'info', '', 'shift-view.php?id=' . $id
                    );
                }
                
                logAudit('approve', 'participation_requests', $prId);
                setFlash('success', _t('Application approved.', 'Η αίτηση εγκρίθηκε.'));
            }
            break;
            
        case 'reject':
            if ($canManage) {
                $reason = post('reason');
                
                // Get member info for notification
                $prInfo = dbFetchOne(
                    "SELECT pr.member_id, u.name FROM participation_requests pr JOIN users u ON pr.member_id = u.id WHERE pr.id = ?",
                    [$prId]
                );
                
                dbExecute(
                    "UPDATE participation_requests SET status = '" . PARTICIPATION_REJECTED . "', rejection_reason = ?, decided_by = ?, decided_at = NOW(), updated_at = NOW() WHERE id = ?",
                    [$reason, $user['id'], $prId]
                );
                
                // Send notification to member
                if ($prInfo && isNotificationEnabled('participation_rejected')) {
                    // Get member email
                    $member = dbFetchOne("SELECT name, email FROM users WHERE id = ?", [$prInfo['member_id']]);
                    
                    // Send email
                    sendNotificationEmail('participation_rejected', $member['email'], [
                        'user_name' => $member['name'],
                        'mission_title' => $shift['mission_title'],
                        'shift_date' => formatDateTime($shift['start_time'], 'd/m/Y'),
                        'rejection_reason' => $reason ?: _t('No reason specified', 'Δεν αναφέρθηκε λόγος')
                    ]);
                    
                    // Send in-app notification
                    $message = _t(
                        'Your application for the participation round "' . $shift['mission_title'] . '" (' . formatDateTime($shift['start_time']) . ') was rejected.',
                        'Η αίτηση συμμετοχής σας στον Κύκλο Συμμετοχών "' . $shift['mission_title'] . '" (' . formatDateTime($shift['start_time']) . ') απορρίφθηκε.'
                    );
                    if ($reason) {
                        $message .= _t(' Reason: ', ' Αιτία: ') . $reason;
                    }
                    dbInsert(
                        "INSERT INTO notifications (user_id, type, title, message, data, created_at) VALUES (?, 'participation_rejected', ?, ?, ?, NOW())",
                        [
                            $prInfo['member_id'],
                            _t('Application Rejected', 'Απόρριψη Αίτησης'),
                            $message,
                            json_encode(['shift_id' => $id, 'reason' => $reason, 'url' => 'shift-view.php?id=' . $id])
                        ]
                    );
                }
                
                logAudit('reject', 'participation_requests', $prId, $reason);
                setFlash('success', _t('Application rejected and member notified.', 'Η αίτηση απορρίφθηκε και το μέλος ειδοποιήθηκε.'));
            }
            break;

        case 'reactivate':
            if ($canManage) {
                $pr = dbFetchOne(
                    "SELECT pr.*, u.name, u.email FROM participation_requests pr JOIN users u ON pr.member_id = u.id WHERE pr.id = ?",
                    [$prId]
                );

                if (!$pr) {
                    setFlash('error', _t('Application not found.', 'Δεν βρέθηκε η αίτηση.'));
                } else {
                    dbExecute(
                        "UPDATE participation_requests SET status = ?, rejection_reason = NULL, decided_by = ?, decided_at = NOW(), updated_at = NOW() WHERE id = ?",
                        [PARTICIPATION_APPROVED, $user['id'], $prId]
                    );

                    // Send email notification (reuse participation_approved template)
                    if (isNotificationEnabled('participation_approved')) {
                        $gcalLink = buildGcalLink($shift['mission_title'], $shift['start_time'], $shift['end_time'], $shift['location'] ?: '');
                        sendNotificationEmail('participation_approved', $pr['email'], [
                            'user_name'     => $pr['name'],
                            'mission_title' => $shift['mission_title'],
                            'shift_date'    => formatDateTime($shift['start_time'], 'd/m/Y'),
                            'shift_time'    => formatDateTime($shift['start_time'], 'H:i'),
                            'location'      => $shift['location'] ?: _t('To be announced', 'Θα ανακοινωθεί'),
                            'gcal_link'     => $gcalLink,
                        ]);
                    }

                    // In-app notification
                    sendNotification(
                        (int) $pr['member_id'],
                        _t('Participation Reactivated', 'Επανενεργοποίηση Συμμετοχής'),
                        _t(
                            'Your participation in the participation round "' . $shift['mission_title'] . '" (' . formatDateTime($shift['start_time']) . ') has been reactivated and is now approved.',
                            'Η συμμετοχή σας στον Κύκλο Συμμετοχών "' . $shift['mission_title'] . '" (' . formatDateTime($shift['start_time']) . ') επανενεργοποιήθηκε και είναι πλέον εγκεκριμένη.'
                        ),
                        'info', '', 'shift-view.php?id=' . $id
                    );

                    logAudit('reactivate', 'participation_requests', $prId, "Member: {$pr['member_id']}");
                    setFlash('success', _t('Member reactivated and notified.', 'Το μέλος επανενεργοποιήθηκε και ειδοποιήθηκε.'));
                }
            }
            break;
            
        case 'mark_attended':
            if ($canManage) {
                $actualHours = (float) post('actual_hours');

                db()->beginTransaction();
                try {
                    dbExecute(
                        "UPDATE participation_requests SET attended = 1, actual_hours = ?, updated_at = NOW() WHERE id = ?",
                        [$actualHours, $prId]
                    );

                    // Award points
                    $pr = dbFetchOne("SELECT * FROM participation_requests WHERE id = ?", [$prId]);
                    if ($pr && getSetting('points_enabled', '1') === '1') {
                        $hours = $actualHours ?: calculateShiftHours($shift);
                        $points = calculatePoints($shift, $hours);

                        dbInsert(
                            "INSERT INTO member_points 
                             (user_id, points, reason, description, pointable_type, pointable_id, created_at)
                             VALUES (?, ?, ?, ?, 'App\\\\Models\\\\Shift', ?, NOW())",
                            [$pr['member_id'], $points, 'shift_attendance', _t('Participation Round: ', 'Κύκλος Συμμετοχών: ') . $shift['mission_title'], $id]
                        );

                        dbExecute(
                            "UPDATE users SET total_points = total_points + ? WHERE id = ?",
                            [$points, $pr['member_id']]
                        );

                        logAudit('mark_attended', 'participation_requests', $prId, "Points: $points");
                    }
                    db()->commit();

                    // Check and award any newly earned achievements for the member
                    if ($pr) {
                        checkAndAwardAchievements((int)$pr['member_id']);
                    }

                    setFlash('success', getSetting('points_enabled', '1') === '1'
                        ? _t('Attendance recorded and points awarded.', 'Η παρουσία καταγράφηκε και δόθηκαν πόντοι.')
                        : _t('Attendance recorded successfully.', 'Η παρουσία καταγράφηκε επιτυχώς.'));
                } catch (Exception $e) {
                    db()->rollBack();
                    setFlash('error', _t('Error recording attendance. Please try again.', 'Σφάλμα κατά την καταγραφή παρουσίας. Παρακαλώ δοκιμάστε ξανά.'));
                }
            }
            break;

        case 'self_checkin':
            // Shift leader or admin self check-in via the "Είμαι Παρών" button
            if ($qrEnabled && $canManageShifts) {
                $selfPr = dbFetchOne(
                    "SELECT * FROM participation_requests WHERE shift_id = ? AND member_id = ? AND status = ?",
                    [$id, $user['id'], PARTICIPATION_APPROVED]
                );
                if ($selfPr && empty($selfPr['attendance_confirmed_at'])) {
                    dbExecute(
                        "UPDATE participation_requests pr
                         JOIN shifts s ON s.id = pr.shift_id
                         SET pr.attended = 1,
                             pr.actual_hours = COALESCE(pr.actual_hours, ROUND(TIMESTAMPDIFF(MINUTE, s.start_time, s.end_time) / 60, 2)),
                             pr.actual_start_time = COALESCE(pr.actual_start_time, TIME(s.start_time)),
                             pr.actual_end_time = COALESCE(pr.actual_end_time, TIME(s.end_time)),
                             pr.attendance_confirmed_at = NOW(),
                             pr.attendance_confirmed_by = ?,
                             pr.updated_at = NOW()
                         WHERE pr.id = ?",
                        [$user['id'], $selfPr['id']]
                    );
                    logAudit('self_checkin', 'participation_requests', $selfPr['id'], 'Shift leader self check-in');
                    setFlash('success', _t('Your attendance was recorded successfully.', 'Η παρουσία σας καταγράφηκε με επιτυχία.'));
                }
            }
            redirect('shift-view.php?id=' . $id);
            break;

        case 'delete':
            if ($canManage) {
                // Get all participants to notify them
                $affectedParticipants = dbFetchAll(
                    "SELECT pr.*, u.name, u.email 
                     FROM participation_requests pr 
                     JOIN users u ON pr.member_id = u.id 
                     WHERE pr.shift_id = ? AND pr.status IN (?, ?)",
                    [$id, PARTICIPATION_PENDING, PARTICIPATION_APPROVED]
                );
                
                db()->beginTransaction();
                try {
                    // Send bulk notification to affected members
                    if (isNotificationEnabled('mission_cancelled') && !empty($affectedParticipants)) {
                        $userIds = array_column($affectedParticipants, 'member_id');
                        sendBulkNotifications(
                            $userIds,
                            _t('Participation Round Canceled', 'Ακύρωση Κύκλου Συμμετοχών'),
                            _t(
                                'The participation round for ride "' . $shift['mission_title'] . '" (' . formatDateTime($shift['start_time']) . ') was deleted. Your application was automatically canceled.',
                                'Ο Κύκλος Συμμετοχών στην αποστολή "' . $shift['mission_title'] . '" (' . formatDateTime($shift['start_time']) . ') διαγράφηκε. Η αίτησή σας ακυρώθηκε αυτόματα.'
                            ),
                            'info', '', 'mission-view.php?id=' . $shift['mission_id']
                        );
                    }
                    
                    // Delete participation requests first
                    dbExecute("DELETE FROM participation_requests WHERE shift_id = ?", [$id]);
                    
                    // Delete the shift
                    dbExecute("DELETE FROM shifts WHERE id = ?", [$id]);
                    logAudit('delete', 'shifts', $id, 'Notified ' . count($affectedParticipants) . ' members');
                    
                    db()->commit();
                    
                    $msg = _t('Participation round deleted.', 'Ο Κύκλος Συμμετοχών διαγράφηκε.');
                    if (count($affectedParticipants) > 0) {
                        $msg .= _t(' Notified ' . count($affectedParticipants) . ' members.', ' Ειδοποιήθηκαν ' . count($affectedParticipants) . ' μέλη.');
                    }
                    setFlash('success', $msg);
                } catch (Exception $e) {
                    db()->rollBack();
                    setFlash('error', _t('Error deleting participation round.', 'Σφάλμα κατά τη διαγραφή του Κύκλου Συμμετοχών.'));
                }
                redirect('mission-view.php?id=' . $shift['mission_id']);
            }
            break;
            
        case 'add_member':
            if ($canManage) {
                $memberId = post('member_id');
                $notes = post('admin_notes');
                
                // Check if already in this shift (any status)
                $exists = dbFetchOne(
                    "SELECT id, status FROM participation_requests WHERE shift_id = ? AND member_id = ?",
                    [$id, $memberId]
                );
                
                if ($exists && in_array($exists['status'], [PARTICIPATION_APPROVED, PARTICIPATION_PENDING])) {
                    // Already active — block
                    setFlash('error', _t('Member already has an active application in this participation round.', 'Το μέλος έχει ήδη ενεργή αίτηση σε αυτόν τον Κύκλο Συμμετοχών.'));
                } else {
                    if ($exists) {
                        // Reactivate existing rejected/canceled record
                        dbExecute(
                            "UPDATE participation_requests 
                             SET status = ?, rejection_reason = NULL, admin_notes = ?, 
                                 decided_by = ?, decided_at = NOW(), updated_at = NOW() 
                             WHERE id = ?",
                            [PARTICIPATION_APPROVED, $notes, $user['id'], $exists['id']]
                        );
                    } else {
                        // Insert new record
                        dbInsert(
                            "INSERT INTO participation_requests 
                             (shift_id, member_id, status, admin_notes, decided_by, decided_at, created_at, updated_at)
                             VALUES (?, ?, ?, ?, ?, NOW(), NOW(), NOW())",
                            [$id, $memberId, PARTICIPATION_APPROVED, $notes, $user['id']]
                        );
                    }
                    
                    // Fetch member info for notification
                    $memberInfo = dbFetchOne("SELECT name, email FROM users WHERE id = ?", [$memberId]);
                    
                    // Send email notification
                    if ($memberInfo && !empty($memberInfo['email']) && isNotificationEnabled('admin_added_member')) {
                        $gcalLink = buildGcalLink($shift['mission_title'], $shift['start_time'], $shift['end_time'], $shift['location'] ?: '');
                        sendNotificationEmail(
                            'admin_added_member',
                            $memberInfo['email'],
                            [
                                'user_name'     => $memberInfo['name'],
                                'mission_title' => $shift['mission_title'],
                                'shift_date'    => formatDateTime($shift['start_time'], 'd/m/Y'),
                                'shift_time'    => formatDateTime($shift['start_time'], 'H:i') . ' - ' . formatDateTime($shift['end_time'], 'H:i'),
                                'location'      => $shift['location'] ?: _t('To be announced', 'Θα ανακοινωθεί'),
                                'admin_notes'   => $notes ?: _t('Added by the administrator.', 'Προστεθήκατε από τον διαχειριστή.'),
                                'gcal_link'     => $gcalLink,
                            ]
                        );
                    }
                    
                    // In-app notification
                    sendNotification(
                        (int) $memberId,
                        _t('Added to Participation Round', 'Τοποθετήθηκατε σε Κύκλο Συμμετοχών'),
                        _t('The administrator added you to the participation round: ', 'Ο διαχειριστής σας τοποθέτησε στον Κύκλο Συμμετοχών: ') . $shift['mission_title'] . ' - ' . formatDateTime($shift['start_time']),
                        'info', '', 'shift-view.php?id=' . $id
                    );
                    
                    logAudit('add_member', 'participation_requests', null, "Shift $id, User $memberId");
                    setFlash('success', _t('Member added to the participation round and notified via email.', 'Το μέλος προστέθηκε στον Κύκλο Συμμετοχών και ενημερώθηκε με email.'));
                }
            }
            break;
            
        case 'mass_add_members':
            if ($canManage) {
                $memberIds = post('member_ids');
                $notes = post('admin_notes');
                
                if (empty($memberIds) || !is_array($memberIds)) {
                    setFlash('error', _t('No member selected.', 'Δεν επιλέξατε κανένα μέλος.'));
                    redirect('shift-view.php?id=' . $id);
                }
                
                $addedCount = 0;
                $skippedCount = 0;
                
                foreach ($memberIds as $memberId) {
                    $memberId = (int) $memberId;
                    if (!$memberId) continue;
                    
                    // Check if already in this shift (any status)
                    $exists = dbFetchOne(
                        "SELECT id, status FROM participation_requests WHERE shift_id = ? AND member_id = ?",
                        [$id, $memberId]
                    );
                    
                    if ($exists && in_array($exists['status'], [PARTICIPATION_APPROVED, PARTICIPATION_PENDING])) {
                        // Already active — skip
                        $skippedCount++;
                        continue;
                    }
                    
                    if ($exists) {
                        // Reactivate existing rejected/canceled record
                        dbExecute(
                            "UPDATE participation_requests 
                             SET status = ?, rejection_reason = NULL, admin_notes = ?, 
                                 decided_by = ?, decided_at = NOW(), updated_at = NOW() 
                             WHERE id = ?",
                            [PARTICIPATION_APPROVED, $notes, $user['id'], $exists['id']]
                        );
                    } else {
                        // Insert new record
                        dbInsert(
                            "INSERT INTO participation_requests 
                             (shift_id, member_id, status, admin_notes, decided_by, decided_at, created_at, updated_at)
                             VALUES (?, ?, ?, ?, ?, NOW(), NOW(), NOW())",
                            [$id, $memberId, PARTICIPATION_APPROVED, $notes, $user['id']]
                        );
                    }
                    
                    $addedCount++;
                    
                    // Fetch member info for notification
                    $memberInfo = dbFetchOne("SELECT name, email FROM users WHERE id = ?", [$memberId]);
                    
                    // Send email notification
                    if ($memberInfo && !empty($memberInfo['email']) && isNotificationEnabled('admin_added_member')) {
                        $gcalLink = buildGcalLink($shift['mission_title'], $shift['start_time'], $shift['end_time'], $shift['location'] ?: '');
                        sendNotificationEmail(
                            'admin_added_member',
                            $memberInfo['email'],
                            [
                                'user_name'     => $memberInfo['name'],
                                'mission_title' => $shift['mission_title'],
                                'shift_date'    => formatDateTime($shift['start_time'], 'd/m/Y'),
                                'shift_time'    => formatDateTime($shift['start_time'], 'H:i') . ' - ' . formatDateTime($shift['end_time'], 'H:i'),
                                'location'      => $shift['location'] ?: _t('To be announced', 'Θα ανακοινωθεί'),
                                'admin_notes'   => $notes ?: _t('Added by the administrator.', 'Προστεθήκατε από τον διαχειριστή.'),
                                'gcal_link'     => $gcalLink,
                            ]
                        );
                    }
                    
                    // In-app notification
                    sendNotification(
                        (int) $memberId,
                        _t('Added to Participation Round', 'Τοποθετήθηκατε σε Κύκλο Συμμετοχών'),
                        _t('The administrator added you to the participation round: ', 'Ο διαχειριστής σας τοποθέτησε στον Κύκλο Συμμετοχών: ') . $shift['mission_title'] . ' - ' . formatDateTime($shift['start_time']),
                        'info', '', 'shift-view.php?id=' . $id
                    );
                }
                
                if ($addedCount > 0) {
                    logAudit('mass_add_members', 'participation_requests', null, "Shift $id, Added $addedCount users");
                    $msg = _t("Successfully added $addedCount members.", "Προστέθηκαν επιτυχώς $addedCount μέλη.");
                    if ($skippedCount > 0) {
                        $msg .= _t(" Skipped $skippedCount already in the participation round.", " Παραλείφθηκαν $skippedCount που ήταν ήδη στον Κύκλο Συμμετοχών.");
                    }
                    setFlash('success', $msg);
                } else {
                    setFlash('warning', _t('No members were added (all were already in the participation round).', 'Δεν προστέθηκε κανένας μέλος (ήταν όλοι ήδη στον Κύκλο Συμμετοχών).'));
                }
            }
            break;
            
        case 'update_notes':
            if ($canManage) {
                $newNotes = post('admin_notes');
                dbExecute(
                    "UPDATE participation_requests SET admin_notes = ?, updated_at = NOW() WHERE id = ?",
                    [$newNotes ?: null, $prId]
                );
                logAudit('update_notes', 'participation_requests', $prId);
                setFlash('success', _t('Comment updated.', 'Το σχόλιο ενημερώθηκε.'));
            }
            break;

        case 'approve_swap':
            if ($canManage) {
                $swapId = (int) post('swap_id');
                $swap = dbFetchOne(
                    "SELECT ssr.*, fu.name as from_name, fu.email as from_email, tu.name as to_name, tu.email as to_email
                     FROM shift_swap_requests ssr
                     JOIN users fu ON ssr.from_member_id = fu.id
                     JOIN users tu ON ssr.to_member_id = tu.id
                     WHERE ssr.id = ? AND ssr.shift_id = ? AND ssr.status = ?",
                    [$swapId, $id, SWAP_ACCEPTED]
                );
                if ($swap) {
                    $db = db();
                    $db->beginTransaction();
                    try {
                        // Cancel original member's participation
                        dbExecute(
                            "UPDATE participation_requests SET status = ?, updated_at = NOW() WHERE id = ?",
                            [PARTICIPATION_CANCELED_BY_USER, $swap['participation_id']]
                        );
                        // Approve replacement member (upsert)
                        $existingPr = dbFetchOne(
                            "SELECT id FROM participation_requests WHERE shift_id = ? AND member_id = ?",
                            [$id, $swap['to_member_id']]
                        );
                        if ($existingPr) {
                            dbExecute(
                                "UPDATE participation_requests SET status = ?, decided_by = ?, decided_at = NOW(), updated_at = NOW() WHERE id = ?",
                                [PARTICIPATION_APPROVED, $user['id'], $existingPr['id']]
                            );
                        } else {
                            dbInsert(
                                "INSERT INTO participation_requests (shift_id, member_id, status, decided_by, decided_at, created_at, updated_at) VALUES (?,?,?,?,NOW(),NOW(),NOW())",
                                [$id, $swap['to_member_id'], PARTICIPATION_APPROVED, $user['id']]
                            );
                        }
                        // Mark swap as approved
                        dbExecute(
                            "UPDATE shift_swap_requests SET status = ?, decided_by = ?, decided_at = NOW(), updated_at = NOW() WHERE id = ?",
                            [SWAP_APPROVED, $user['id'], $swapId]
                        );
                        $db->commit();
                        logAudit('approve_swap', 'shift_swap_requests', $swapId);

                        // Notify both members
                        $shiftInfo = $shift['start_time'];
                        $missionTitle = $shift['mission_title'] ?? _t('Ride', 'Αποστολή');
                        $vars = [
                            'mission_title' => $missionTitle,
                            'shift_date'    => formatDateTime($shift['start_time'], 'd/m/Y'),
                            'shift_time'    => formatDateTime($shift['start_time'], 'H:i') . ' - ' . formatDateTime($shift['end_time'], 'H:i'),
                        ];
                        if (!empty($swap['from_email']) && isNotificationEnabled('shift_swap_approved')) {
                            sendNotificationEmail('shift_swap_approved', $swap['from_email'],
                                array_merge($vars, ['user_name' => $swap['from_name'], 'replacement_name' => $swap['to_name']]));
                        }
                        if (!empty($swap['to_email']) && isNotificationEnabled('shift_swap_approved')) {
                            sendNotificationEmail('shift_swap_approved', $swap['to_email'],
                                array_merge($vars, ['user_name' => $swap['to_name'], 'replacement_name' => $swap['to_name']]));
                        }
                        sendNotification($swap['from_member_id'], _t('Swap Approved', 'Αντικατάσταση Εγκρίθηκε'),
                            _t('Your swap with ' . $swap['to_name'] . ' was approved by the administrator.', 'Η αντικατάστασή σας από τον/την ' . $swap['to_name'] . ' εγκρίθηκε από τον διαχειριστή.'),
                            'info', '', 'shift-view.php?id=' . $id);
                        sendNotification($swap['to_member_id'], _t('Your Participation Was Approved', 'Εγκρίθηκε η Συμμετοχή σας'),
                            _t('You were approved as a replacement for the participation round of ride: ' . $missionTitle . '.', 'Εγκριθήκατε ως αντικατάσταση για τον Κύκλο Συμμετοχών της αποστολής: ' . $missionTitle . '.'),
                            'info', '', 'shift-view.php?id=' . $id);

                        setFlash('success', _t('Swap approved successfully.', 'Η αντικατάσταση εγκρίθηκε επιτυχώς.'));
                    } catch (Exception $e) {
                        $db->rollBack();
                        setFlash('error', _t('Error approving swap.', 'Σφάλμα κατά την έγκριση αντικατάστασης.'));
                    }
                } else {
                    setFlash('error', _t('Swap request not found.', 'Δεν βρέθηκε το αίτημα αντικατάστασης.'));
                }
            }
            break;

        case 'reject_swap':
            if ($canManage) {
                $swapId = (int) post('swap_id');
                $swap = dbFetchOne(
                    "SELECT ssr.*, fu.name as from_name, tu.name as to_name
                     FROM shift_swap_requests ssr
                     JOIN users fu ON ssr.from_member_id = fu.id
                     JOIN users tu ON ssr.to_member_id = tu.id
                     WHERE ssr.id = ? AND ssr.shift_id = ? AND ssr.status = ?",
                    [$swapId, $id, SWAP_ACCEPTED]
                );
                if ($swap) {
                    dbExecute(
                        "UPDATE shift_swap_requests SET status = ?, decided_by = ?, decided_at = NOW(), updated_at = NOW() WHERE id = ?",
                        [SWAP_REJECTED, $user['id'], $swapId]
                    );
                    logAudit('reject_swap', 'shift_swap_requests', $swapId);
                    // Notify both
                    sendNotification($swap['from_member_id'], _t('Swap Request Rejected', 'Αίτημα Αντικατάστασης Απορρίφθηκε'),
                        _t('The administrator rejected your swap request.', 'Ο διαχειριστής απέρριψε το αίτημα αντικατάστασης σας.'),
                        'info', '', 'shift-view.php?id=' . $id);
                    sendNotification($swap['to_member_id'], _t('Swap Request Rejected', 'Αίτημα Αντικατάστασης Απορρίφθηκε'),
                        _t('The administrator rejected the swap request.', 'Ο διαχειριστής απέρριψε το αίτημα αντικατάστασης.'),
                        'info', '', 'shift-view.php?id=' . $id);
                    setFlash('warning', _t('Swap request rejected.', 'Το αίτημα αντικατάστασης απορρίφθηκε.'));
                }
            }
            break;

        case 'toggle_participant_gps':
            if ($canManage) {
                $enableGps = (int)post('gps_enabled', 0) === 1;
                $res = toggleParticipantGps((int)$prId, $enableGps, (int)$user['id']);
                if (post('ajax') === '1' || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode($res, JSON_UNESCAPED_UNICODE);
                    exit;
                }
                if ($res['ok']) {
                    setFlash('success', $enableGps
                        ? _t('Live GPS enabled for ' . ($res['member_name'] ?? 'member') . '.', 'Ενεργοποιήθηκε το Live GPS για τον/την ' . ($res['member_name'] ?? 'μέλος') . '.')
                        : _t('Live GPS disabled for ' . ($res['member_name'] ?? 'member') . '.', 'Απενεργοποιήθηκε το Live GPS για τον/την ' . ($res['member_name'] ?? 'μέλος') . '.'));
                } else {
                    setFlash('error', $res['error'] ?? _t('Could not update GPS setting.', 'Αδυναμία ενημέρωσης GPS.'));
                }
            }
            break;
    }
    
    redirect('shift-view.php?id=' . $id);
}

// Helpers
function calculateShiftHours($shift) {
    return (strtotime($shift['end_time']) - strtotime($shift['start_time'])) / 3600;
}

function calculatePoints($shift, $hours) {
    $points = $hours * POINTS_PER_HOUR;
    
    // Weekend multiplier
    $dayOfWeek = date('N', strtotime($shift['start_time']));
    if ($dayOfWeek >= 6) {
        $points *= WEEKEND_MULTIPLIER;
    }
    
    // Night multiplier (shifts starting after 22:00 or before 06:00)
    $hour = (int) date('H', strtotime($shift['start_time']));
    if ($hour >= 22 || $hour < 6) {
        $points *= NIGHT_MULTIPLIER;
    }
    
    return round($points);
}

// Counts
$approvedCount = 0;
$pendingCount = 0;
foreach ($participants as $p) {
    if ($p['status'] === PARTICIPATION_APPROVED) $approvedCount++;
    if ($p['status'] === PARTICIPATION_PENDING) $pendingCount++;
}

$isPast = strtotime($shift['end_time']) < time();
$isActive = strtotime($shift['start_time']) <= time() && strtotime($shift['end_time']) >= time();
$missionOverdue = in_array($shift['mission_status'], [STATUS_OPEN, STATUS_CLOSED]) && strtotime($shift['mission_end_datetime']) < time();

// Swap history for this shift — all statuses, visible to all users
$swapHistory = dbFetchAll(
    "SELECT ssr.*, fu.name as from_name, tu.name as to_name
     FROM shift_swap_requests ssr
     JOIN users fu ON ssr.from_member_id = fu.id
     JOIN users tu ON ssr.to_member_id = tu.id
     WHERE ssr.shift_id = ?
     ORDER BY ssr.created_at DESC",
    [$id]
);
// Pending swap requests awaiting admin approval (both parties agreed)
$pendingSwaps = [];
if ($canManage) {
    $pendingSwaps = array_values(array_filter($swapHistory, fn($s) => $s['status'] === SWAP_ACCEPTED));
}

// Get available members for manual add (exclude only PENDING/APPROVED — rejected/canceled can be re-added)
$availableMembers = [];
if ($canManage) {
    $activeIds = [];
    foreach ($participants as $p) {
        if (in_array($p['status'], [PARTICIPATION_PENDING, PARTICIPATION_APPROVED])) {
            $activeIds[] = (int) $p['member_id'];
        }
    }
    $excludeClause = '';
    if (!empty($activeIds)) {
        $excludeClause = 'AND id NOT IN (' . implode(',', $activeIds) . ')';
    }
    $availableMembers = dbFetchAll(
        "SELECT id, name, email, role FROM users 
         WHERE is_active = 1
           $excludeClause 
         ORDER BY name"
    );
}

// Lazy-generate QR token for this shift if not yet set (admin/leader only)
if ($qrEnabled && $canManage && empty($shift['qr_token'])) {
    $token = bin2hex(random_bytes(32));
    dbExecute("UPDATE shifts SET qr_token = ? WHERE id = ?", [$token, $id]);
    $shift['qr_token'] = $token;
}

$gpsFeatureEnabled = rideHasGpsEnabledColumn() && (!function_exists('easyride_has_module') || easyride_has_module('live_radar'));
$gpsQuota = $gpsFeatureEnabled ? getSharedGpsQuotaUsage((int)$shift['mission_id'], $id) : ['limit' => 0, 'used_total' => 0, 'used_other_missions' => 0, 'remaining' => null];

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-0"><?= h($pageTitle) ?></h1>
        <small class="text-muted">
            <?= _t('Ride:', 'Αποστολή:') ?> <a href="mission-view.php?id=<?= $shift['mission_id'] ?>"><?= h($shift['mission_title']) ?></a>
        </small>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <?php if ($qrEnabled && $canManage && !empty($shift['qr_token'])): ?>
            <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#qrModal">
                <i class="bi bi-qr-code me-1"></i>QR Check-in
            </button>
        <?php endif; ?>
        <?php if ($canManage): ?>
            <a href="shift-form.php?id=<?= $id ?>" class="btn btn-outline-primary">
                <i class="bi bi-pencil me-1"></i><?= _t('Edit', 'Επεξεργασία') ?>
            </a>
        <?php endif; ?>
        <a href="mission-view.php?id=<?= $shift['mission_id'] ?>" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i><?= _t('Back', 'Πίσω') ?>
        </a>
    </div>
</div>

<?= showFlash() ?>

<?php if ($missionCompleted && $canManageShifts): ?>
<div class="alert alert-warning d-flex align-items-center gap-2 mb-4">
    <i class="bi bi-lock-fill fs-5"></i>
    <div>
        <strong><?= _t('The ride is completed.', 'Η αποστολή είναι ολοκληρωμένη.') ?></strong>
        <?= _t('You cannot add/remove members or change attendance.', 'Δεν μπορείτε να προσθέσετε/αφαιρέσετε μέλη ή να αλλάξετε παρουσίες.') ?>
        <a href="mission-view.php?id=<?= $shift['mission_id'] ?>" class="alert-link"><?= _t('First change the status to "Closed"', 'Αλλάξτε πρώτα την κατάσταση σε «Κλειστή»') ?></a> <?= _t('to make changes.', 'για να κάνετε αλλαγές.') ?>
    </div>
</div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-8">
        <!-- Shift Details -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-clock me-1"></i><?= _t('Participation Round Details', 'Στοιχεία Κύκλου Συμμετοχών') ?></h5>
                <?php if ($isActive): ?>
                    <span class="badge bg-success fs-6"><i class="bi bi-play-fill me-1"></i><?= _t('In Progress', 'Σε εξέλιξη') ?></span>
                <?php elseif ($isPast): ?>
                    <span class="badge bg-secondary fs-6"><i class="bi bi-check me-1"></i><?= _t('Completed', 'Ολοκληρώθηκε') ?></span>
                <?php else: ?>
                    <span class="badge bg-primary fs-6"><i class="bi bi-clock me-1"></i><?= _t('Upcoming', 'Επερχόμενη') ?></span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if (!empty($shift['description'])): ?>
                    <p><?= nl2br(h($shift['description'])) ?></p>
                <?php endif; ?>
                
                <div class="row">
                    <div class="col-md-6">
                        <p><strong><i class="bi bi-calendar me-1"></i><?= _t('Start:', 'Έναρξη:') ?></strong><br>
                        <?= formatDateTime($shift['start_time']) ?></p>
                    </div>
                    <div class="col-md-6">
                        <p><strong><i class="bi bi-calendar-check me-1"></i><?= _t('End:', 'Λήξη:') ?></strong><br>
                        <?= formatDateTime($shift['end_time']) ?></p>
                    </div>
                </div>
                
                <p><strong><i class="bi bi-hourglass me-1"></i><?= _t('Duration:', 'Διάρκεια:') ?></strong> 
                    <?= number_format(calculateShiftHours($shift), 1) ?> <?= _t('hours', 'ώρες') ?></p>
                
                <?php if (!empty($shift['location'])): ?>
                    <p><strong><i class="bi bi-geo-alt me-1"></i><?= _t('Location:', 'Τοποθεσία:') ?></strong> <?= h($shift['location']) ?></p>
                <?php endif; ?>
                
                <p><strong><i class="bi bi-people me-1"></i><?= _t('Members:', 'Μέλη:') ?></strong> 
                    <?= $approvedCount ?> / <?= $shift['max_members'] ?>
                    (<?= _t('min.', 'ελάχ.') ?> <?= $shift['min_members'] ?>)
                </p>
                
                <?php if ($shift['notes'] && $canManage): ?>
                    <div class="alert alert-secondary">
                        <strong><?= _t('Notes:', 'Σημειώσεις:') ?></strong><br>
                        <?= nl2br(h($shift['notes'])) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Participants -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0">
                    <i class="bi bi-people me-1"></i><?= _t('Members', 'Μέλη') ?>
                    <?php if ($pendingCount > 0): ?>
                        <span class="badge bg-warning"><?= $pendingCount ?> <?= _t('pending', 'εκκρεμεί') ?></span>
                    <?php endif; ?>
                </h5>
                <?php if ($canManage && $gpsFeatureEnabled): ?>
                    <span class="badge bg-info text-dark" id="shiftGpsQuotaBadge">
                        <i class="bi bi-broadcast-pin me-1"></i>
                        <?= _t('Live GPS Slots:', 'Θέσεις Live GPS:') ?>
                        <strong><?= (int)$gpsQuota['used_total'] ?><?= $gpsQuota['limit'] > 0 ? '/' . (int)$gpsQuota['limit'] : '' ?></strong>
                        <?php if ($gpsQuota['used_other_missions'] > 0): ?>
                            <span class="ms-1">(+<?= (int)$gpsQuota['used_other_missions'] ?> <?= _t('in other same-day rides', 'σε άλλη σημερινή δράση') ?>)</span>
                        <?php endif; ?>
                    </span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if (empty($participants)): ?>
                    <p class="text-muted"><?= _t('No applications.', 'Δεν υπάρχουν αιτήσεις.') ?></p>
                <?php else: ?>
                    <?php
                    // Determine border accent colour per participation status
                    $statusBorderMap = [
                        PARTICIPATION_APPROVED           => '#198754',  // green
                        PARTICIPATION_PENDING            => '#f0ad4e',  // yellow
                        PARTICIPATION_REJECTED           => '#dc3545',  // red
                        PARTICIPATION_CANCELED_BY_USER   => '#6c757d',  // grey
                        PARTICIPATION_CANCELED_BY_ADMIN  => '#6c757d',  // grey
                    ];
                    ?>
                    <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-3 g-3">
                        <?php foreach ($participants as $p):
                            $accentColor = $statusBorderMap[$p['status']] ?? '#6c757d';
                        ?>
                        <div class="col">
                            <div class="card h-100 shadow-sm" style="border-left:4px solid <?= $accentColor ?>;border-radius:.6rem;">
                                <div class="card-body pb-2">
                                    <!-- Name row -->
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                        <div style="min-width:0;">
                                            <div class="fw-bold fs-6"><?= h($p['name']) ?></div>
                                            <div><?= memberTypeBadge($p['member_type'] ?? VTYPE_RESCUER) ?></div>
                                        </div>
                                        <div class="d-flex flex-column align-items-end gap-1" style="flex-shrink:0;min-width:max-content;">
                                            <?= statusBadge($p['status'], 'participation') ?>
                                            <?php if ($p['attended']): ?>
                                                <span class="badge bg-success"><i class="bi bi-check2-circle me-1"></i><?= _t('Present', 'Παρών') ?></span>
                                            <?php elseif (!empty($p['attendance_confirmed_at']) && (int)($p['attendance_confirmed_by'] ?? 0) === (int)$p['member_id']): ?>
                                                <span class="badge bg-info text-dark" title="QR check-in: <?= h(formatDateTime($p['attendance_confirmed_at'])) ?>"><i class="bi bi-qr-code me-1"></i>QR ✓</span>
                                            <?php elseif (!empty($p['attendance_confirmed_at'])): ?>
                                                <span class="badge bg-danger"><i class="bi bi-x-circle me-1"></i><?= _t('Absent', 'Απών') ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <!-- Phone (visible to all) -->
                                    <?php if ($p['phone']): ?>
                                    <div class="small mb-1">
                                        <i class="bi bi-telephone me-1 text-muted"></i><a href="tel:<?= h($p['phone']) ?>" class="text-decoration-none"><?= h($p['phone']) ?></a>
                                    </div>
                                    <?php endif; ?>
                                    <!-- Email (admins/shift leaders only) -->
                                    <?php if ($canManage): ?>
                                    <div class="text-muted small mb-1">
                                        <i class="bi bi-envelope me-1"></i><?= h($p['email']) ?>
                                    </div>
                                    <?php endif; ?>

                                    <!-- Application date -->
                                    <div class="text-muted small">
                                        <i class="bi bi-calendar3 me-1"></i><?= formatDate($p['created_at']) ?>
                                    </div>

                                    <!-- Member notes -->
                                    <?php if ($p['notes']): ?>
                                    <div class="mt-2 p-2 rounded small" style="background:#f8f9fa;border-left:3px solid #adb5bd">
                                        <i class="bi bi-quote me-1 text-muted"></i><?= h($p['notes']) ?>
                                    </div>
                                    <?php endif; ?>

                                    <!-- Admin notes -->
                                    <?php if ($canManage && $p['admin_notes']): ?>
                                    <div class="mt-2 p-2 rounded small" style="background:#fff8e1;border-left:3px solid #f0ad4e">
                                        <i class="bi bi-chat-left-text me-1 text-warning"></i><?= h($p['admin_notes']) ?>
                                    </div>
                                    <?php endif; ?>

                                    <!-- Actual hours (if attended) -->
                                    <?php if ($p['attended'] && $p['actual_hours']): ?>
                                    <div class="mt-2 text-success small fw-semibold">
                                        <i class="bi bi-clock me-1"></i><?= number_format($p['actual_hours'], 1) ?> <?= _t('hours recorded', 'ώρες καταγράφηκαν') ?>
                                    </div>
                                    <?php endif; ?>

                                    <!-- Attendance confirmation timestamp (visible to admin/leader) -->
                                    <?php if ($canManage && !empty($p['attendance_confirmed_at'])): ?>
                                    <?php $confirmedByMember = (int)($p['attendance_confirmed_by'] ?? 0) === (int)$p['member_id']; ?>
                                    <div class="mt-2 small <?= $confirmedByMember ? '' : 'text-muted' ?>" style="<?= $confirmedByMember ? 'color:#0dcaf0;' : '' ?>">
                                        <i class="bi <?= $confirmedByMember ? 'bi-qr-code' : 'bi-clipboard-check' ?> me-1"></i>
                                        <?= $confirmedByMember ? 'QR check-in' : _t('Attendance check', 'Έλεγχος παρουσίας') ?>:
                                        <strong><?= h(formatDateTime($p['attendance_confirmed_at'])) ?></strong>
                                    </div>
                                    <?php endif; ?>
                                </div>

                                <!-- Action footer (admins/shift leaders only) -->
                                <?php if ($canManage): ?>
                                <div class="card-footer bg-transparent pt-2 pb-2 d-flex gap-2 flex-wrap align-items-center">
                                    <!-- Admin notes button -->
                                    <button type="button" class="btn btn-sm btn-outline-secondary edit-notes-btn"
                                            data-id="<?= $p['id'] ?>"
                                            data-name="<?= h($p['name']) ?>"
                                            data-notes="<?= h($p['admin_notes']) ?>"
                                            title="<?= h(_t('Administrator comment', 'Σχόλιο διαχειριστή')) ?>">
                                        <i class="bi bi-chat-left-text <?= $p['admin_notes'] ? 'text-info' : '' ?>"></i>
                                    </button>

                                    <?php if ($p['status'] === PARTICIPATION_PENDING): ?>
                                        <form method="post" class="d-inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="approve">
                                            <input type="hidden" name="participation_id" value="<?= $p['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-success" title="<?= h(_t('Approve', 'Έγκριση')) ?>">
                                                <i class="bi bi-check-lg me-1"></i><?= _t('Approve', 'Έγκριση') ?>
                                            </button>
                                        </form>
                                        <button type="button" class="btn btn-sm btn-danger reject-btn"
                                                data-id="<?= $p['id'] ?>"
                                                data-name="<?= h($p['name']) ?>"
                                                data-type="reject"
                                                title="<?= h(_t('Reject', 'Απόρριψη')) ?>">
                                            <i class="bi bi-x-lg me-1"></i><?= _t('Reject', 'Απόρριψη') ?>
                                        </button>
                                    <?php elseif ($p['status'] === PARTICIPATION_APPROVED && !$p['attended']): ?>
                                        <?php if ($gpsFeatureEnabled):
                                            $pGpsOn = !empty($p['gps_enabled']);
                                            $pGpsBlocked = !$pGpsOn && $gpsQuota['limit'] > 0 && $gpsQuota['remaining'] === 0;
                                        ?>
                                        <form method="post" class="d-inline-flex align-items-center me-1">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="toggle_participant_gps">
                                            <input type="hidden" name="participation_id" value="<?= $p['id'] ?>">
                                            <input type="hidden" name="gps_enabled" value="<?= $pGpsOn ? '0' : '1' ?>">
                                            <div class="form-check form-switch mb-0">
                                                <input class="form-check-input" type="checkbox" role="switch"
                                                       id="gpsSwitch-<?= (int)$p['id'] ?>"
                                                       <?= $pGpsOn ? 'checked' : '' ?>
                                                       <?= $pGpsBlocked ? 'disabled title="' . h(_t('Shared GPS slot limit reached for today', 'Συμπληρώθηκε το όριο θέσεων GPS για σήμερα')) . '"' : '' ?>
                                                       onchange="this.form.submit()">
                                                <label class="form-check-label small fw-semibold <?= $pGpsOn ? 'text-primary' : 'text-muted' ?>" for="gpsSwitch-<?= (int)$p['id'] ?>">
                                                    GPS
                                                </label>
                                            </div>
                                        </form>
                                        <?php endif; ?>
                                        <?php if ($isPast): ?>
                                        <button type="button" class="btn btn-sm btn-primary attend-btn"
                                                data-id="<?= $p['id'] ?>"
                                                data-name="<?= h($p['name']) ?>"
                                                data-hours="<?= number_format(calculateShiftHours($shift), 1) ?>">
                                            <i class="bi bi-check2-circle me-1"></i><?= _t('Attendance', 'Παρουσία') ?>
                                        </button>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger reject-btn"
                                                data-id="<?= $p['id'] ?>"
                                                data-name="<?= h($p['name']) ?>"
                                                data-type="cancel"
                                                title="<?= h(_t('Cancel approval', 'Ακύρωση έγκρισης')) ?>">
                                            <i class="bi bi-x-lg me-1"></i><?= _t('Cancel', 'Ακύρωση') ?>
                                        </button>
                                    <?php elseif (in_array($p['status'], [PARTICIPATION_REJECTED, PARTICIPATION_CANCELED_BY_ADMIN, PARTICIPATION_CANCELED_BY_USER]) && !$p['attended']): ?>
                                        <button type="button" class="btn btn-sm btn-outline-success reactivate-btn"
                                                data-id="<?= $p['id'] ?>"
                                                data-name="<?= h($p['name']) ?>"
                                                title="<?= h(_t('Reactivate', 'Επανενεργοποίηση')) ?>">
                                            <i class="bi bi-arrow-clockwise me-1"></i><?= _t('Reactivate', 'Επανενεργοποίηση') ?>
                                        </button>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <div class="col-lg-4">
        <!-- Apply / My Status -->
        <?php if (!$canManageShifts): ?>
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-hand-index me-1"></i><?= _t('My Application', 'Η Αίτησή μου') ?></h5>
                </div>
                <div class="card-body">
                    <?php if ($myParticipation): ?>
                        <p><?= _t('Status:', 'Κατάσταση:') ?> <?= statusBadge($myParticipation['status']) ?></p>
                        
                        <?php if ($myParticipation['status'] === PARTICIPATION_PENDING): ?>
                            <form method="post">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="cancel">
                                <button type="submit" class="btn btn-outline-danger w-100" 
                                        onclick="return confirm(<?= json_encode(_t('Cancel your application?', 'Ακύρωση της αίτησής σας;'), JSON_UNESCAPED_UNICODE) ?>)">
                                    <i class="bi bi-x-circle me-1"></i><?= _t('Cancel Application', 'Ακύρωση Αίτησης') ?>
                                </button>
                            </form>
                        <?php elseif ($myParticipation['status'] === PARTICIPATION_APPROVED): ?>
                            <?php if (!empty($myParticipation['attendance_confirmed_at'])): ?>
                                <div class="alert alert-success mb-2">
                                    <i class="bi bi-qr-code me-1"></i>
                                    Check-in: <strong><?= formatDateTime($myParticipation['attendance_confirmed_at']) ?></strong>
                                </div>
                            <?php elseif ($qrEnabled && $canManageShifts): ?>
                                <div class="alert alert-success mb-2">
                                    <i class="bi bi-check-circle me-1"></i>
                                    <?= _t('Your participation has been approved!', 'Η συμμετοχή σας έχει εγκριθεί!') ?>
                                </div>
                                <form method="post">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="self_checkin">
                                    <button type="submit" class="btn btn-success w-100">
                                        <i class="bi bi-person-check me-1"></i><?= _t('I am Present', 'Είμαι Παρών') ?>
                                    </button>
                                </form>
                            <?php else: ?>
                                <div class="alert alert-success mb-0">
                                    <i class="bi bi-check-circle me-1"></i>
                                    <?= _t('Your participation has been approved!', 'Η συμμετοχή σας έχει εγκριθεί!') ?>
                                </div>
                            <?php endif; ?>
                        <?php elseif ($myParticipation['status'] === PARTICIPATION_REJECTED): ?>
                            <div class="alert alert-danger mb-0">
                                <i class="bi bi-x-circle me-1"></i>
                                <?= _t('The application was rejected.', 'Η αίτηση απορρίφθηκε.') ?>
                                <?php if ($myParticipation['rejection_reason']): ?>
                                    <br><small><?= h($myParticipation['rejection_reason']) ?></small>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    <?php elseif ($shift['mission_status'] === STATUS_OPEN && !$isPast && !$missionOverdue): ?>
                        <?php if ($approvedCount >= $shift['max_members']): ?>
                            <div class="alert alert-warning mb-0">
                                <i class="bi bi-exclamation-circle me-1"></i>
                                <?= _t('The participation round is full.', 'Ο Κύκλος Συμμετοχών είναι πλήρης.') ?>
                            </div>
                        <?php else: ?>
                            <form method="post">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="apply">
                                <div class="mb-3">
                                    <label class="form-label"><?= _t('Notes (optional)', 'Σημειώσεις (προαιρετικά)') ?></label>
                                    <textarea class="form-control" name="notes" rows="2"></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="bi bi-send me-1"></i><?= _t('Submit Application', 'Υποβολή Αίτησης') ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    <?php elseif ($missionOverdue && !$canManageShifts): ?>
                        <div class="alert alert-warning mb-0">
                            <i class="bi bi-clock-history me-1"></i>
                            <?= _t('The ride is still open, but <strong>the scheduled time has passed</strong>. You cannot apply.', 'Η αποστολή είναι ακόμα ανοιχτή αλλά <strong>ο χρόνος διεξαγωγής έχει παρέλθει</strong>. Δεν μπορείτε να υποβάλετε αίτηση.') ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted mb-0"><?= _t('You cannot submit an application at this time.', 'Δεν μπορείτε να υποβάλετε αίτηση αυτή τη στιγμή.') ?></p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        
        <?php if (getSetting('points_enabled', '1') === '1'): ?>
        <!-- Points Preview -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-star me-1"></i><?= _t('Points', 'Πόντοι') ?></h5>
            </div>
            <div class="card-body text-center">
                <h2 class="text-warning"><?= calculatePoints($shift, calculateShiftHours($shift)) ?></h2>
                <small class="text-muted"><?= _t('points for this Participation Round', 'πόντοι για αυτόν τον Κύκλο Συμμετοχών') ?></small>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Pending Swap Requests -->
        <?php if ($canManage && !empty($pendingSwaps)): ?>
        <div class="card mb-4 border-warning">
            <div class="card-header bg-warning text-dark">
                <h5 class="mb-0"><i class="bi bi-arrow-left-right me-1"></i><?= _t('Swap Requests &mdash; Awaiting Approval', 'Αιτήματα Αντικατάστασης &mdash; Αναμένουν Έγκριση') ?> (<?= count($pendingSwaps) ?>)</h5>
            </div>
            <div class="list-group list-group-flush">
                <?php foreach ($pendingSwaps as $sw): ?>
                <div class="list-group-item">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                        <div>
                            <strong><?= h($sw['from_name']) ?></strong>
                            <i class="bi bi-arrow-right mx-2 text-muted"></i>
                            <strong><?= h($sw['to_name']) ?></strong>
                            <?php if ($sw['message']): ?>
                            <div class="mt-1 p-2 rounded" style="background:#fff8e1;font-size:.85rem;border-left:3px solid #f0ad4e">
                                <i class="bi bi-quote me-1"></i><?= h($sw['message']) ?>
                            </div>
                            <?php endif; ?>
                            <small class="text-muted d-block mt-1"><?= _t('Responded:', 'Απαντήθηκε:') ?> <?= $sw['to_member_responded_at'] ? formatDateTime($sw['to_member_responded_at']) : '&mdash;' ?></small>
                        </div>
                        <div class="d-flex gap-2">
                            <form method="post">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="approve_swap">
                                <input type="hidden" name="swap_id" value="<?= $sw['id'] ?>">
                                <button class="btn btn-sm btn-success">
                                    <i class="bi bi-check-lg me-1"></i><?= _t('Approve', 'Έγκριση') ?>
                                </button>
                            </form>
                            <form method="post" onsubmit="return confirm(<?= json_encode(_t('Reject request?', 'Απόρριψη αιτήματος;'), JSON_UNESCAPED_UNICODE) ?>)">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="reject_swap">
                                <input type="hidden" name="swap_id" value="<?= $sw['id'] ?>">
                                <button class="btn btn-sm btn-outline-danger">
                                    <i class="bi bi-x-lg me-1"></i><?= _t('Reject', 'Απόρριψη') ?>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Swap History (visible to all users) -->
        <?php if (!empty($swapHistory)): ?>
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-arrow-left-right me-1"></i><?= _t('Swap History', 'Ιστορικό Αντικαταστάσεων') ?></h5>
            </div>
            <div class="list-group list-group-flush">
                <?php 
                $swapStatusLabels = [
                    SWAP_PENDING_RESPONSE => ['label' => _t('Awaiting acceptance', 'Αναμονή αποδοχής'), 'class' => 'bg-secondary'],
                    SWAP_ACCEPTED         => ['label' => _t('Pending approval', 'Αναμένει έγκριση'),  'class' => 'bg-warning text-dark'],
                    SWAP_APPROVED         => ['label' => _t('Approved', 'Εγκρίθηκε'),         'class' => 'bg-success'],
                    SWAP_REJECTED         => ['label' => _t('Rejected', 'Απορρίφθηκε'),       'class' => 'bg-danger'],
                    SWAP_CANCELED         => ['label' => _t('Canceled', 'Ακυρώθηκε'),         'class' => 'bg-secondary'],
                ];
                foreach ($swapHistory as $sw): 
                    $sl = $swapStatusLabels[$sw['status']] ?? ['label' => $sw['status'], 'class' => 'bg-secondary'];
                ?>
                <div class="list-group-item">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-1 mb-1">
                        <small>
                            <strong><?= h($sw['from_name']) ?></strong>
                            <i class="bi bi-arrow-right mx-1 text-muted"></i>
                            <strong><?= h($sw['to_name']) ?></strong>
                        </small>
                        <span class="badge <?= $sl['class'] ?>"><?= $sl['label'] ?></span>
                    </div>
                    <?php if ($sw['message'] && ($canManage || $sw['from_member_id'] == getCurrentUserId() || $sw['to_member_id'] == getCurrentUserId())): ?>
                    <div class="p-2 rounded mt-1" style="background:#fff8e1;font-size:.8rem;border-left:3px solid #f0ad4e">
                        <i class="bi bi-quote me-1 text-muted"></i><?= h($sw['message']) ?>
                    </div>
                    <?php endif; ?>
                    <small class="text-muted d-block mt-1"><?= formatDateTime($sw['created_at']) ?></small>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Admin Actions -->
        <?php if ($canManage): ?>
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-person-plus me-1"></i><?= _t('Add Members', 'Προσθήκη Μελών') ?></h5>
                </div>
                <div class="card-body">
                    <?php if (empty($availableMembers)): ?>
                        <p class="text-muted mb-0"><?= _t('No available members.', 'Δεν υπάρχουν διαθέσιμα μέλη.') ?></p>
                    <?php elseif ($approvedCount >= $shift['max_members']): ?>
                        <p class="text-warning mb-0"><i class="bi bi-exclamation-triangle me-1"></i><?= _t('The participation round is full.', 'Ο Κύκλος Συμμετοχών είναι πλήρης.') ?></p>
                    <?php else: ?>
                        <div class="d-grid gap-2">
                            <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addMemberModal">
                                <i class="bi bi-person-plus me-1"></i><?= _t('Single Add', 'Μεμονωμένη Προσθήκη') ?>
                            </button>
                            <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#massAddMemberModal">
                                <i class="bi bi-people me-1"></i><?= _t('Bulk Add', 'Μαζική Προσθήκη') ?>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="card border-danger">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0"><i class="bi bi-exclamation-triangle me-1"></i><?= _t('Danger Zone', 'Επικίνδυνες Ενέργειες') ?></h5>
                </div>
                <div class="card-body">
                    <button type="button" class="btn btn-outline-danger w-100" data-bs-toggle="modal" data-bs-target="#deleteShiftModal">
                        <i class="bi bi-trash me-1"></i><?= _t('Delete Participation Round', 'Διαγραφή Κύκλου Συμμετοχών') ?>
                    </button>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Add Member Modal -->
<?php if ($canManage && !empty($availableMembers)): ?>
<div class="modal fade" id="addMemberModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="add_member">
                
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-person-plus me-1"></i><?= _t('Add Member', 'Προσθήκη Μέλους') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
                    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet" />
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Select User', 'Επιλογή Χρήστη') ?> <span class="text-danger">*</span></label>
                        <select class="form-select" name="member_id" required id="memberSelect">
                            <option value=""><?= _t('Search user...', 'Αναζήτηση χρήστη...') ?></option>
                            <?php $locRoleLabelsShift = getLocalizedRoleLabels(); foreach ($availableMembers as $v): ?>
                                <option value="<?= $v['id'] ?>"><?= h($v['name']) ?> (<?= h($v['email']) ?>) — <?= h($locRoleLabelsShift[$v['role']] ?? $v['role']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Notes', 'Σημειώσεις') ?></label>
                        <textarea class="form-control" name="admin_notes" rows="2" placeholder="<?= h(_t('Reason for manual assignment...', 'Λόγος χειροκίνητης ανάθεσης...')) ?>"></textarea>
                    </div>
                    <div class="alert alert-info mb-0">
                        <i class="bi bi-info-circle me-1"></i>
                        <?= _t('The member will be added directly as <strong>APPROVED</strong>.', 'Το μέλος θα προστεθεί απευθείας ως <strong>ΕΓΚΕΚΡΙΜΕΝΟ</strong>.') ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-success"><?= _t('Add', 'Προσθήκη') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Mass Add Members Modal -->
<div class="modal fade" id="massAddMemberModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="mass_add_members">
                
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-people me-1"></i><?= _t('Bulk Add Members', 'Μαζική Προσθήκη Μελών') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <input type="text" class="form-control" id="massAddSearch" placeholder="<?= h(_t('Search by name or email...', 'Αναζήτηση με όνομα ή email...')) ?>">
                    </div>
                    
                    <div class="mb-3 d-flex justify-content-between align-items-center">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="selectAllMembers">
                            <label class="form-check-label fw-bold" for="selectAllMembers">
                                <?= _t('Select All', 'Επιλογή Όλων') ?>
                            </label>
                        </div>
                        <span class="badge bg-primary" id="selectedCountBadge"><?= _t('0 selected', '0 επιλεγμένοι') ?></span>
                    </div>
                    
                    <div class="list-group mb-3" style="max-height: 300px; overflow-y: auto;" id="massAddList">
                        <?php foreach ($availableMembers as $v): ?>
                            <label class="list-group-item d-flex gap-2 align-items-center member-item">
                                <input class="form-check-input flex-shrink-0 member-checkbox" type="checkbox" name="member_ids[]" value="<?= $v['id'] ?>">
                                <span>
                                    <span class="member-name fw-bold"><?= h($v['name']) ?></span>
                                    <small class="text-muted member-email d-block"><?= h($v['email']) ?> — <?= h($locRoleLabelsShift[$v['role']] ?? $v['role']) ?></small>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Notes (shared for all)', 'Σημειώσεις (κοινές για όλους)') ?></label>
                        <textarea class="form-control" name="admin_notes" rows="2" placeholder="<?= h(_t('Reason for manual assignment...', 'Λόγος χειροκίνητης ανάθεσης...')) ?>"></textarea>
                    </div>
                    <div class="alert alert-info mb-0">
                        <i class="bi bi-info-circle me-1"></i>
                        <?= _t('Members will be added directly as <strong>APPROVED</strong> and will be notified.', 'Τα μέλη θα προστεθούν απευθείας ως <strong>ΕΓΚΕΚΡΙΜΕΝΑ</strong> και θα λάβουν ειδοποίηση.') ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-success" id="massAddSubmitBtn" disabled><?= _t('Add Selected', 'Προσθήκη Επιλεγμένων') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Single Notes Modal -->
<?php if ($canManage): ?>
<div class="modal fade" id="editNotesModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" id="notesForm">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="update_notes">
                <input type="hidden" name="participation_id" id="notesParticipationId">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-chat-left-text me-1"></i><?= _t('Administrator Comment', 'Σχόλιο Διαχειριστή') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p><?= _t('Comment for:', 'Σχόλιο για:') ?> <strong id="notesMemberName"></strong></p>
                    <textarea class="form-control" name="admin_notes" id="notesTextarea" rows="3" 
                              placeholder="<?= h(_t('Administrator comment...', 'Σχόλιο διαχειριστή...')) ?>"></textarea>
                    <small class="text-muted"><?= _t('Leave blank to delete the comment.', 'Αφήστε κενό για διαγραφή του σχολίου.') ?></small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-primary"><?= _t('Save', 'Αποθήκευση') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Single Reject Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" id="rejectForm">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="participation_id" id="rejectParticipationId">
                <div class="modal-header">
                    <h5 class="modal-title" id="rejectModalTitle"><?= _t('Reject Application', 'Απόρριψη Αίτησης') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p id="rejectModalText"><?= _t('Reject application of', 'Απόρριψη αίτησης του') ?> <strong id="rejectMemberName"></strong>;</p>
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Reason (optional)', 'Αιτιολογία (προαιρετική)') ?></label>
                        <textarea class="form-control" name="reason" id="rejectReason" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-danger" id="rejectSubmitBtn"><?= _t('Cancel Participation', 'Ακύρωση Συμμετοχής') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Single Attendance Modal -->
<div class="modal fade" id="attendModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" id="attendForm">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="mark_attended">
                <input type="hidden" name="participation_id" id="attendParticipationId">
                <div class="modal-header">
                    <h5 class="modal-title"><?= _t('Record Attendance', 'Καταγραφή Παρουσίας') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p><?= _t('Record attendance for', 'Καταγραφή παρουσίας για') ?> <strong id="attendMemberName"></strong></p>
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Actual Hours', 'Πραγματικές Ώρες') ?></label>
                        <input type="number" step="0.5" class="form-control" name="actual_hours" id="attendHours">
                        <small class="text-muted"><?= _t('Scheduled:', 'Προγραμματισμένες:') ?> <span id="attendScheduledHours"></span> <?= _t('hours', 'ώρες') ?></small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-success"><?= _t('Record', 'Καταγραφή') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reactivate Member Modal -->
<div class="modal fade" id="reactivateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" id="reactivateForm">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="reactivate">
                <input type="hidden" name="participation_id" id="reactivateParticipationId">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="bi bi-arrow-clockwise me-1"></i><?= _t('Reactivate Member', 'Επανενεργοποίηση Μέλους') ?></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p><?= _t('Do you want to reactivate the participation of', 'Θέλετε να επανενεργοποιήσετε τη συμμετοχή του') ?> <strong id="reactivateMemberName"></strong>;</p>
                    <div class="alert alert-info mb-0">
                        <i class="bi bi-info-circle me-1"></i>
                        <?= _t('The application will be set to <strong>APPROVED</strong> and the member will be notified via email.', 'Η αίτηση θα οριστεί ως <strong>ΕΓΚΕΚΡΙΜΕΝΗ</strong> και το μέλος θα ειδοποιηθεί με email.') ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Άκυρο') ?></button>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-arrow-clockwise me-1"></i><?= _t('Reactivate', 'Επανενεργοποίηση') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Shift Confirmation Modal -->
<?php 
$activeParticipants = array_filter($participants, function($p) {
    return in_array($p['status'], [PARTICIPATION_PENDING, PARTICIPATION_APPROVED]);
});
?>
<div class="modal fade" id="deleteShiftModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="bi bi-exclamation-triangle me-1"></i><?= _t('Delete Participation Round', 'Διαγραφή Κύκλου Συμμετοχών') ?></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger">
                        <i class="bi bi-exclamation-circle me-1"></i>
                        <?= _t('<strong>Warning!</strong> This action cannot be undone.', '<strong>Προσοχή!</strong> Αυτή η ενέργεια δεν μπορεί να αναιρεθεί.') ?>
                    </div>
                    
                    <?php if (count($activeParticipants) > 0): ?>
                        <div class="alert alert-warning">
                            <i class="bi bi-people me-1"></i>
                            <?= _t('<strong>The following ' . count($activeParticipants) . ' applications will be canceled:</strong>', '<strong>Οι παρακάτω ' . count($activeParticipants) . ' αιτήσεις θα ακυρωθούν:</strong>') ?>
                        </div>
                        <ul class="list-group mb-3">
                            <?php foreach ($activeParticipants as $p): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <span>
                                        <i class="bi bi-person me-1"></i><?= h($p['name']) ?>
                                    </span>
                                    <?php if ($p['status'] === PARTICIPATION_APPROVED): ?>
                                        <span class="badge bg-success"><?= _t('Approved', 'Εγκεκριμένη') ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-warning"><?= _t('Pending', 'Εκκρεμεί') ?></span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <p class="text-muted mb-0">
                            <i class="bi bi-bell me-1"></i>
                            <?= _t('Members will be automatically notified of the cancellation.', 'Τα μέλη θα ειδοποιηθούν αυτόματα για την ακύρωση.') ?>
                        </p>
                    <?php else: ?>
                        <p class="mb-0"><?= _t('The participation round has no active applications.', 'Ο Κύκλος Συμμετοχών δεν έχει ενεργές αιτήσεις συμμετοχής.') ?></p>
                    <?php endif; ?>
                    
                    <hr>
                    <p class="mb-0"><strong><?= _t('Are you sure you want to delete this Participation Round?', 'Είστε σίγουροι ότι θέλετε να διαγράψετε τον Κύκλο Συμμετοχών;') ?></strong></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-trash me-1"></i><?= _t('Delete', 'Διαγραφή') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($qrEnabled && $canManage && !empty($shift['qr_token'])): ?>
<!-- QR Check-in Modal -->
<div class="modal fade" id="qrModal" tabindex="-1" aria-labelledby="qrModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="qrModalLabel"><i class="bi bi-qr-code me-2"></i><?= _t('Participation Round QR Check-in', 'QR Check-in Κύκλου Συμμετοχών') ?></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center py-4">
                <?php
                $checkinUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
                    . '://' . $_SERVER['HTTP_HOST']
                    . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/checkin.php?token='
                    . urlencode($shift['qr_token']);
                ?>
                <p class="text-muted small mb-3">
                    <strong><?= h($shift['mission_title']) ?></strong><br>
                    <?= formatDateTime($shift['start_time']) ?> – <?= date('H:i', strtotime($shift['end_time'])) ?>
                </p>
                <div class="d-inline-block p-2 border rounded-3 bg-white shadow-sm mb-3" id="qrImageWrapper">
                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=220x220&ecc=M&data=<?= urlencode($checkinUrl) ?>"
                         width="220" height="220" alt="QR Check-in"
                         class="d-block mx-auto">
                </div>
                <p class="text-muted" style="font-size:.8rem; word-break:break-all;">
                    <i class="bi bi-link-45deg me-1"></i><?= h($checkinUrl) ?>
                </p>
                <?php if ($myParticipation && $myParticipation['status'] === PARTICIPATION_APPROVED): ?>
                <hr class="my-2">
                <?php if (!empty($myParticipation['attendance_confirmed_at'])): ?>
                    <div class="alert alert-success py-2 mb-0 small">
                        <i class="bi bi-check-circle-fill me-1"></i><?= _t('Check-in recorded:', 'Check-in καταγράφηκε:') ?> <strong><?= formatDateTime($myParticipation['attendance_confirmed_at']) ?></strong>
                    </div>
                <?php else: ?>
                    <form method="post" class="mt-2">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="self_checkin">
                        <button type="submit" class="btn btn-success w-100" data-bs-dismiss="modal">
                            <i class="bi bi-person-check me-1"></i><?= _t('I am Present (self check-in)', 'Είμαι Παρών (δικό μου check-in)') ?>
                        </button>
                    </form>
                <?php endif; ?>
                <?php endif; ?>
            </div>
            <div class="modal-footer justify-content-between">
                <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
                    <i class="bi bi-printer me-1"></i><?= _t('Print', 'Εκτύπωση') ?>
                </button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Close', 'Κλείσιμο') ?></button>
            </div>
        </div>
    </div>
</div>
<style>
@media print {
    body > *:not(#qrPrintArea) { display: none !important; }
    .modal { display: block !important; position: static !important; }
    .modal-dialog { box-shadow: none; }
    .modal-footer, .modal-header .btn-close { display: none !important; }
}
</style>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>

<?php if ($canManage): ?>
<script>
document.querySelectorAll('.edit-notes-btn').forEach(function(btn) {
    btn.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        var id = this.getAttribute('data-id');
        var name = this.getAttribute('data-name');
        var notes = this.getAttribute('data-notes');
        
        document.getElementById('notesParticipationId').value = id;
        document.getElementById('notesMemberName').textContent = name;
        document.getElementById('notesTextarea').value = notes || '';
        
        var modal = new bootstrap.Modal(document.getElementById('editNotesModal'));
        modal.show();
    });
});

// Reject buttons
document.querySelectorAll('.reject-btn').forEach(function(btn) {
    btn.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        var id = this.getAttribute('data-id');
        var name = this.getAttribute('data-name');
        var type = this.getAttribute('data-type');
        
        document.getElementById('rejectParticipationId').value = id;
        document.getElementById('rejectMemberName').textContent = name;
        document.getElementById('rejectReason').value = '';
        
        if (type === 'cancel') {
            document.getElementById('rejectModalTitle').textContent = <?= json_encode(_t('Cancel Approval', 'Ακύρωση Έγκρισης'), JSON_UNESCAPED_UNICODE) ?>;
            document.getElementById('rejectSubmitBtn').textContent = <?= json_encode(_t('Cancel', 'Ακύρωση'), JSON_UNESCAPED_UNICODE) ?>;
        } else {
            document.getElementById('rejectModalTitle').textContent = <?= json_encode(_t('Reject Application', 'Απόρριψη Αίτησης'), JSON_UNESCAPED_UNICODE) ?>;
            document.getElementById('rejectSubmitBtn').textContent = <?= json_encode(_t('Reject', 'Απόρριψη'), JSON_UNESCAPED_UNICODE) ?>;
        }
        
        var modal = new bootstrap.Modal(document.getElementById('rejectModal'));
        modal.show();
    });
});

// Reactivate buttons
document.querySelectorAll('.reactivate-btn').forEach(function(btn) {
    btn.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();

        document.getElementById('reactivateParticipationId').value = this.getAttribute('data-id');
        document.getElementById('reactivateMemberName').textContent = this.getAttribute('data-name');

        new bootstrap.Modal(document.getElementById('reactivateModal')).show();
    });
});

// Attend buttons
document.querySelectorAll('.attend-btn').forEach(function(btn) {
    btn.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        var id = this.getAttribute('data-id');
        var name = this.getAttribute('data-name');
        var hours = this.getAttribute('data-hours');
        
        document.getElementById('attendParticipationId').value = id;
        document.getElementById('attendMemberName').textContent = name;
        document.getElementById('attendHours').value = hours;
        document.getElementById('attendScheduledHours').textContent = hours;
        
        var modal = new bootstrap.Modal(document.getElementById('attendModal'));
        modal.show();
    });
});
</script>
<?php endif; ?>

<?php if ($canManage && !empty($availableMembers)): ?>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
$(document).ready(function() {
    $('#memberSelect').select2({
        theme: 'bootstrap-5',
        dropdownParent: $('#addMemberModal'),
        placeholder: <?= json_encode(_t('Type to search...', 'Πληκτρολογήστε για αναζήτηση...'), JSON_UNESCAPED_UNICODE) ?>,
        allowClear: true,
        language: {
            noResults: function() { return <?= json_encode(_t('No results found', 'Δεν βρέθηκαν αποτελέσματα'), JSON_UNESCAPED_UNICODE) ?>; },
            searching: function() { return <?= json_encode(_t('Searching...', 'Αναζήτηση...'), JSON_UNESCAPED_UNICODE) ?>; }
        }
    });
});

// Mass Add Members Logic
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('massAddSearch');
    const selectAllCheckbox = document.getElementById('selectAllMembers');
    const memberCheckboxes = document.querySelectorAll('.member-checkbox');
    const memberItems = document.querySelectorAll('.member-item');
    const selectedCountBadge = document.getElementById('selectedCountBadge');
    const submitBtn = document.getElementById('massAddSubmitBtn');

    if (!searchInput) return;

    // Filter members
    searchInput.addEventListener('input', function() {
        const term = this.value.toLowerCase();
        memberItems.forEach(item => {
            const name = item.querySelector('.member-name').textContent.toLowerCase();
            const email = item.querySelector('.member-email').textContent.toLowerCase();
            if (name.includes(term) || email.includes(term)) {
                item.style.display = '';
            } else {
                item.style.display = 'none';
            }
        });
        updateSelectAllState();
    });

    // Select All (only visible items)
    selectAllCheckbox.addEventListener('change', function() {
        const isChecked = this.checked;
        memberItems.forEach(item => {
            if (item.style.display !== 'none') {
                const cb = item.querySelector('.member-checkbox');
                cb.checked = isChecked;
            }
        });
        updateCount();
    });

    // Individual checkbox change
    memberCheckboxes.forEach(cb => {
        cb.addEventListener('change', function() {
            updateCount();
            updateSelectAllState();
        });
    });

    function updateCount() {
        const count = document.querySelectorAll('.member-checkbox:checked').length;
        selectedCountBadge.textContent = count + (count === 1 ? <?= json_encode(_t(' selected', ' επιλεγμένος'), JSON_UNESCAPED_UNICODE) ?> : <?= json_encode(_t(' selected', ' επιλεγμένοι'), JSON_UNESCAPED_UNICODE) ?>);
        submitBtn.disabled = count === 0;
    }

    function updateSelectAllState() {
        const visibleItems = Array.from(memberItems).filter(item => item.style.display !== 'none');
        const visibleChecked = visibleItems.filter(item => item.querySelector('.member-checkbox').checked);
        
        if (visibleItems.length === 0) {
            selectAllCheckbox.checked = false;
            selectAllCheckbox.indeterminate = false;
        } else if (visibleChecked.length === visibleItems.length) {
            selectAllCheckbox.checked = true;
            selectAllCheckbox.indeterminate = false;
        } else if (visibleChecked.length > 0) {
            selectAllCheckbox.checked = false;
            selectAllCheckbox.indeterminate = true;
        } else {
            selectAllCheckbox.checked = false;
            selectAllCheckbox.indeterminate = false;
        }
    }
});
</script>
<?php endif; ?>
