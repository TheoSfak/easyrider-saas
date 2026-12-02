<?php
/**
 * EasyRide - Unified activity log for Ride Control (Action Room style)
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/ride-functions.php';
requireLogin();

header('Content-Type: application/json; charset=utf-8');

$respond = function (array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
};

$user = getCurrentUser();
$missionId = (int)get('mission_id');

if ($missionId <= 0) {
    $respond(['ok' => false, 'error' => _t('Ride not found.', 'Δεν βρέθηκε δράση.')], 422);
}

$mission = getRideMission($missionId);
if (!$mission || !canAccessRideMission($mission, $user)) {
    $respond(['ok' => false, 'error' => _t('You do not have access to this ride.', 'Δεν έχετε πρόσβαση σε αυτή τη δράση.')], 403);
}

$entries = array_map(function ($e) {
    $e['time'] = date('d/m H:i', $e['ts']);
    unset($e['ts']);
    return $e;
}, buildRideActivityLog($missionId, 200));

$respond(['ok' => true, 'entries' => $entries]);
