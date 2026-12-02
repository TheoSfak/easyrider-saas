<?php
/**
 * EasyRide - "Meeting point" dispatch tool for Ride Control (Action Room
 * style, simplified for a single-mission/no-teams roster): controller
 * drops one pin, every participant sees a live straight-line ETA to it
 * computed from their own last known ping. Only one active point per
 * mission at a time — dropping a new one implicitly resolves the old one.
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
$userId = (int)$user['id'];
$missionId = (int)get('mission_id', post('mission_id', 0));

if ($missionId <= 0) {
    $respond(['ok' => false, 'error' => _t('Ride not found.', 'Δεν βρέθηκε δράση.')], 422);
}

$mission = getRideMission($missionId);
if (!$mission || !canAccessRideMission($mission, $user)) {
    $respond(['ok' => false, 'error' => _t('You do not have access to this ride.', 'Δεν έχετε πρόσβαση σε αυτή τη δράση.')], 403);
}
$isController = isRideController($mission, $user);

if (isPost()) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        $respond(['ok' => false, 'error' => _t('Invalid request. Please refresh the page.', 'Μη έγκυρο αίτημα. Ανανεώστε τη σελίδα.')], 403);
    }
    if (!$isController) {
        $respond(['ok' => false, 'error' => _t('Only the controller can set a meeting point.', 'Μόνο ο ελεγκτής μπορεί να ορίσει σημείο συνάντησης.')], 403);
    }

    $action = post('action', 'create');

    if ($action === 'resolve') {
        dbExecute(
            "UPDATE mission_dispatch_points SET resolved_at = NOW() WHERE mission_id = ? AND resolved_at IS NULL",
            [$missionId]
        );
        $respond(['ok' => true]);
    }

    $lat = (float)post('lat');
    $lng = (float)post('lng');
    if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0.0 && $lng == 0.0)) {
        $respond(['ok' => false, 'error' => _t('Invalid coordinates.', 'Μη έγκυρες συντεταγμένες.')], 422);
    }
    $label = mb_substr(trim((string)post('label', '')), 0, 160);

    dbExecute(
        "UPDATE mission_dispatch_points SET resolved_at = NOW() WHERE mission_id = ? AND resolved_at IS NULL",
        [$missionId]
    );
    $pointId = dbInsert(
        "INSERT INTO mission_dispatch_points (mission_id, created_by, lat, lng, label) VALUES (?, ?, ?, ?, ?)",
        [$missionId, $userId, $lat, $lng, $label !== '' ? $label : null]
    );

    $respond(['ok' => true, 'id' => $pointId]);
}

$point = dbFetchOne(
    "SELECT id, lat, lng, label, created_at FROM mission_dispatch_points WHERE mission_id = ? AND resolved_at IS NULL ORDER BY id DESC LIMIT 1",
    [$missionId]
);

if (!$point) {
    $respond(['ok' => true, 'point' => null]);
}

$pointLat = (float)$point['lat'];
$pointLng = (float)$point['lng'];

$etas = [];
if ($isController) {
    $shiftIds = getRideShiftIds($missionId);
    if (!empty($shiftIds)) {
        $placeholders = implode(',', array_fill(0, count($shiftIds), '?'));
        $rows = dbFetchAll(
            "SELECT pr.member_id AS user_id, u.name,
                    (SELECT mp.lat FROM member_pings mp WHERE mp.user_id = pr.member_id AND mp.shift_id IN ($placeholders) ORDER BY mp.id DESC LIMIT 1) AS lat,
                    (SELECT mp.lng FROM member_pings mp WHERE mp.user_id = pr.member_id AND mp.shift_id IN ($placeholders) ORDER BY mp.id DESC LIMIT 1) AS lng
             FROM participation_requests pr
             JOIN users u ON u.id = pr.member_id
             WHERE pr.shift_id IN ($placeholders) AND pr.status = ?",
            array_merge($shiftIds, $shiftIds, $shiftIds, [PARTICIPATION_APPROVED])
        );
        foreach ($rows as $row) {
            if ($row['lat'] === null || $row['lng'] === null) {
                $etas[] = ['user_id' => (int)$row['user_id'], 'name' => $row['name'], 'distance_meters' => null, 'eta_minutes' => null];
                continue;
            }
            $distance = rideDistanceMeters($pointLat, $pointLng, (float)$row['lat'], (float)$row['lng']);
            $etas[] = [
                'user_id' => (int)$row['user_id'],
                'name' => $row['name'],
                'distance_meters' => round($distance),
                'distance_label' => rideFormatDistance($distance),
                'eta_minutes' => rideEstimateRouteMovingMinutes($distance),
            ];
        }
        usort($etas, fn($a, $b) => ($a['distance_meters'] ?? PHP_INT_MAX) <=> ($b['distance_meters'] ?? PHP_INT_MAX));
    }
} else {
    $participation = getRideParticipation($missionId, $userId);
    if ($participation) {
        $lastPing = dbFetchOne(
            "SELECT lat, lng FROM member_pings WHERE user_id = ? AND shift_id = ? ORDER BY id DESC LIMIT 1",
            [$userId, (int)$participation['shift_id']]
        );
        if ($lastPing) {
            $distance = rideDistanceMeters($pointLat, $pointLng, (float)$lastPing['lat'], (float)$lastPing['lng']);
            $etas[] = [
                'user_id' => $userId,
                'name' => $user['name'],
                'distance_meters' => round($distance),
                'distance_label' => rideFormatDistance($distance),
                'eta_minutes' => rideEstimateRouteMovingMinutes($distance),
            ];
        }
    }
}

$respond([
    'ok' => true,
    'point' => [
        'id' => (int)$point['id'],
        'lat' => $pointLat,
        'lng' => $pointLng,
        'label' => $point['label'],
        'nav_url' => 'https://www.google.com/maps/dir/?api=1&destination=' . urlencode($pointLat . ',' . $pointLng) . '&travelmode=driving',
    ],
    'etas' => $etas,
]);
