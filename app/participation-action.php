<?php
/**
 * EasyRide - Quick Participation Actions
 * Handle quick approve/reject actions from dashboard
 * Uses POST + CSRF for security
 */

require_once __DIR__ . '/bootstrap.php';
requirePermission('members_manage');

if (!isPost()) {
    setFlash('error', _t('Invalid action.', 'Μη έγκυρη ενέργεια.'));
    redirect('dashboard.php');
}

verifyCsrf();

$id = post('id');
$action = post('action');

if (!$id || !in_array($action, ['approve', 'reject'])) {
    setFlash('error', _t('Invalid action.', 'Μη έγκυρη ενέργεια.'));
    redirect('dashboard.php');
}

$request = dbFetchOne(
    "SELECT pr.*, u.name as member_name, u.email as member_email, 
            s.start_time, s.end_time, m.title as mission_title, m.department_id, m.location
     FROM participation_requests pr
     JOIN users u ON pr.member_id = u.id
     JOIN shifts s ON pr.shift_id = s.id
     JOIN missions m ON s.mission_id = m.id
     WHERE pr.id = ?",
    [$id]
);

if (!$request) {
    setFlash('error', _t('Request not found.', 'Δεν βρέθηκε η αίτηση.'));
    redirect('dashboard.php');
}

// Check department access for department admins
$currentUser = getCurrentUser();
if ($currentUser['role'] === ROLE_DEPARTMENT_ADMIN && $currentUser['department_id']) {
    if ($request['department_id'] != $currentUser['department_id']) {
        setFlash('error', _t('You do not have permission to access this request.', 'Δεν έχετε δικαίωμα πρόσβασης σε αυτή την αίτηση.'));
        redirect('dashboard.php');
    }
}

if ($request['status'] !== PARTICIPATION_PENDING) {
    setFlash('error', _t('This request has already been processed.', 'Η αίτηση έχει ήδη επεξεργαστεί.'));
    redirect('dashboard.php');
}

try {
    if ($action === 'approve') {
        // Use transaction with row lock to prevent race condition (over-approval)
        db()->beginTransaction();
        try {
            // Lock approved rows for this shift to get accurate count
            $currentCount = dbFetchValue(
                "SELECT COUNT(*) FROM participation_requests 
                 WHERE shift_id = ? AND status = ? FOR UPDATE",
                [$request['shift_id'], PARTICIPATION_APPROVED]
            );
            
            $maxMembers = dbFetchValue(
                "SELECT max_members FROM shifts WHERE id = ?",
                [$request['shift_id']]
            );
            
            if ($currentCount >= $maxMembers) {
                db()->rollBack();
                setFlash('error', _t('Shift is full.', 'Ο Κύκλος Συμμετοχών είναι πλήρης.'));
                redirect('dashboard.php');
            }
            
            // Approve the request
            dbExecute(
                "UPDATE participation_requests 
                 SET status = ?, decided_by = ?, decided_at = NOW() 
                 WHERE id = ?",
                [PARTICIPATION_APPROVED, getCurrentUserId(), $id]
            );
            db()->commit();
        } catch (Exception $txEx) {
            db()->rollBack();
            throw $txEx;
        }
        
        // Send notification
        if (isNotificationEnabled('participation_approved')) {
            $member = dbFetchOne("SELECT name, email FROM users WHERE id = ?", [$request['member_id']]);
            
            sendNotificationEmail('participation_approved', $member['email'], [
                'user_name' => $member['name'],
                'mission_title' => $request['mission_title'],
                'shift_date' => formatDateTime($request['start_time'], 'd/m/Y'),
                'shift_time' => formatDateTime($request['start_time'], 'H:i'),
                'location' => $request['location'] ?: _t('To be announced', 'Θα ανακοινωθεί')
            ]);
            
            sendNotification(
                $request['member_id'],
                _t('Your request was approved', 'Η αίτησή σας εγκρίθηκε'),
                _t(
                    'Your participation request for "' . $request['mission_title'] . '" on ' . formatDateTime($request['start_time']) . ' has been approved.',
                    'Η αίτησή σας για τον Κύκλο Συμμετοχών "' . $request['mission_title'] . '" στις ' . formatDateTime($request['start_time']) . ' εγκρίθηκε.'
                ),
                'info', '', 'my-participations.php'
            );
        }
        
        logAudit('approve_participation', 'participation_requests', $id);
        setFlash('success', _t('Request approved successfully.', 'Η αίτηση εγκρίθηκε επιτυχώς.'));
        
    } else if ($action === 'reject') {
        $defaultRejectReason = _t('Request was rejected by the administrator', 'Η αίτηση απορρίφθηκε από τον διαχειριστή');
        dbExecute(
            "UPDATE participation_requests 
             SET status = ?, decided_by = ?, decided_at = NOW(), rejection_reason = ? 
             WHERE id = ?",
            [PARTICIPATION_REJECTED, getCurrentUserId(), $defaultRejectReason, $id]
        );
        
        if (isNotificationEnabled('participation_rejected')) {
            $member = dbFetchOne("SELECT name, email FROM users WHERE id = ?", [$request['member_id']]);
            
            sendNotificationEmail('participation_rejected', $member['email'], [
                'user_name' => $member['name'],
                'mission_title' => $request['mission_title'],
                'shift_date' => formatDateTime($request['start_time'], 'd/m/Y'),
                'rejection_reason' => $defaultRejectReason
            ]);
            
            sendNotification(
                $request['member_id'],
                _t('Your request was rejected', 'Η αίτησή σας απορρίφθηκε'),
                _t(
                    'Your participation request for "' . $request['mission_title'] . '" on ' . formatDateTime($request['start_time']) . ' was rejected. Reason: ' . $defaultRejectReason,
                    'Η αίτησή σας για τον Κύκλο Συμμετοχών "' . $request['mission_title'] . '" στις ' . formatDateTime($request['start_time']) . ' απορρίφθηκε. Λόγος: ' . $defaultRejectReason
                ),
                'info', '', 'my-participations.php'
            );
        }
        
        logAudit('reject_participation', 'participation_requests', $id);
        setFlash('warning', _t('Request rejected.', 'Η αίτηση απορρίφθηκε.'));
    }
} catch (Exception $e) {
    error_log('Participation action error: ' . $e->getMessage());
    setFlash('error', _t('An error occurred. Please try again.', 'Παρουσιάστηκε σφάλμα. Παρακαλώ δοκιμάστε ξανά.'));
}

redirect('dashboard.php');
