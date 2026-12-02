<?php
/**
 * EasyRide - Full-ride GPS trail for the Ride Control "Πορεία Μέλους" picker
 * Controller-only: the whole point is watching OTHER members' movement.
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
$requestedUserId = get('user_id', '');

if ($missionId <= 0) {
    $respond(['ok' => false, 'error' => _t('Ride not found.', 'Δεν βρέθηκε δράση.')], 422);
}

$mission = getRideMission($missionId);
if (!$mission) {
    $respond(['ok' => false, 'error' => _t('Ride not found.', 'Δεν βρέθηκε δράση.')], 404);
}

if (!isRideController($mission, $user)) {
    $respond(['ok' => false, 'error' => _t('Only the controller can view member trails.', 'Μόνο ο ελεγκτής μπορεί να δει πορείες μελών.')], 403);
}

$shiftIds = getRideShiftIds($missionId);
if (empty($shiftIds)) {
    $respond(['ok' => true, 'tracks' => []]);
}

try {
    if (!ridePingTableExists()) {
        $respond(['ok' => true, 'tracks' => []]);
    }

    $placeholders = implode(',', array_fill(0, count($shiftIds), '?'));
    $params = $shiftIds;
    $userFilter = '';
    if ($requestedUserId !== 'all' && $requestedUserId !== '') {
        $userFilter = ' AND mp.user_id = ?';
        $params[] = (int)$requestedUserId;
    }

    $rows = dbFetchAll(
        "SELECT mp.user_id, mp.lat, mp.lng, mp.created_at, u.name AS user_name
         FROM member_pings mp
         LEFT JOIN users u ON u.id = mp.user_id
         WHERE mp.shift_id IN ($placeholders)
           {$userFilter}
         ORDER BY mp.user_id ASC, mp.created_at ASC",
        $params
    );
} catch (Exception $e) {
    $respond(['ok' => true, 'tracks' => []]);
}

$tracksByUser = [];
foreach ($rows as $row) {
    $lat = (float)$row['lat'];
    $lng = (float)$row['lng'];
    if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0.0 && $lng == 0.0)) {
        continue;
    }
    $uid = (int)$row['user_id'];
    if (!isset($tracksByUser[$uid])) {
        $tracksByUser[$uid] = [
            'user_id' => $uid,
            'name' => trim((string)($row['user_name'] ?? '')) ?: _t('Member', 'Μέλος'),
            'points' => [],
        ];
    }
    $tracksByUser[$uid]['points'][] = ['lat' => $lat, 'lng' => $lng];
}

$tracks = [];
$colorIndex = 0;
foreach ($tracksByUser as $track) {
    if (count($track['points']) < 2) {
        continue;
    }
    $track['color'] = rideReplayColor($colorIndex);
    $colorIndex++;
    $tracks[] = $track;
}

$respond(['ok' => true, 'tracks' => $tracks]);
