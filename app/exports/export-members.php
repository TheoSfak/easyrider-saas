<?php
/**
 * EasyRide - Export Members CSV Endpoint
 */
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/export-functions.php';

requirePermission('members_manage');

$user = getCurrentUser();
$filters = [
    'role' => get('role', ''),
];

if (($user['role'] ?? '') === ROLE_DEPARTMENT_ADMIN && !empty($user['department_id'])) {
    $filters['department_id'] = (int) $user['department_id'];
}

exportMembersToCsv($filters);
