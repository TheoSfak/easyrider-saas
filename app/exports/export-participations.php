<?php
/**
 * EasyRide - Export Participations CSV Endpoint
 */
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/export-functions.php';

requireLogin();

$currentUser = getCurrentUser();
$isAdmin = isAdmin();
$isShiftLeader = hasRole(ROLE_SHIFT_LEADER);

if (!$isAdmin && !$isShiftLeader) {
    setFlash('error', _t('Access denied.', 'Δεν έχετε δικαίωμα πρόσβασης.'));
    redirect('../participations.php');
}

$filters = [
    'status'     => get('status', ''),
    'mission_id' => (int) get('mission', 0),
];

if (($currentUser['role'] ?? '') === ROLE_DEPARTMENT_ADMIN && !empty($currentUser['department_id'])) {
    $filters['department_id'] = (int) $currentUser['department_id'];
}

exportParticipationsToCsv($filters);
