<?php
/**
 * EasyRide - Export Rides/Missions CSV Endpoint
 */
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/export-functions.php';

requireLogin();

$user = getCurrentUser();
$canViewAllMissions = isAdmin() || hasPagePermission('missions_view');

$status = get('status', STATUS_OPEN);
if (!$canViewAllMissions && $status !== STATUS_OPEN) {
    $status = STATUS_OPEN;
}

$filters = [
    'status'       => $status,
    'mission_type' => (int) get('mission_type', 0),
    'search'       => get('search', ''),
    'start_date'   => get('start_date', ''),
    'end_date'     => get('end_date', ''),
];

if (($user['role'] ?? '') === ROLE_DEPARTMENT_ADMIN && !empty($user['department_id'])) {
    $filters['department_id'] = (int) $user['department_id'];
} elseif (get('department_id', '') !== '') {
    $filters['department_id'] = (int) get('department_id', 0);
}

exportMissionsToCsv($filters);
