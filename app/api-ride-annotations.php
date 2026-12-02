<?php
/**
 * EasyRide - Live map annotation tool for Ride Control (Action Room style)
 * Freehand lines and text labels on the shared live map. Drawing is
 * controller-only; every approved participant can see them (read-only).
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
$missionId = (int)get('mission_id', post('mission_id', 0));

if ($missionId <= 0) {
    $respond(['ok' => false, 'error' => _t('Ride not found.', 'Δεν βρέθηκε δράση.')], 422);
}

$mission = getRideMission($missionId);
if (!$mission || !canAccessRideMission($mission, $user)) {
    $respond(['ok' => false, 'error' => _t('You do not have access to this ride.', 'Δεν έχετε πρόσβαση σε αυτή τη δράση.')], 403);
}

if (isPost()) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        $respond(['ok' => false, 'error' => _t('Invalid request. Please refresh the page.', 'Μη έγκυρο αίτημα. Ανανεώστε τη σελίδα.')], 403);
    }
    if (!isRideController($mission, $user)) {
        $respond(['ok' => false, 'error' => _t('Only the controller can draw on the map.', 'Μόνο ο ελεγκτής μπορεί να σχεδιάσει στον χάρτη.')], 403);
    }

    $action = post('action', 'create');

    if ($action === 'clear') {
        dbExecute("DELETE FROM mission_map_annotations WHERE mission_id = ?", [$missionId]);
        $respond(['ok' => true]);
    }

    if ($action === 'delete') {
        $annotationId = (int)post('annotation_id', 0);
        dbExecute("DELETE FROM mission_map_annotations WHERE id = ? AND mission_id = ?", [$annotationId, $missionId]);
        $respond(['ok' => true]);
    }

    $type = post('type', '');
    if (!in_array($type, ['line', 'text'], true)) {
        $respond(['ok' => false, 'error' => _t('Invalid annotation type.', 'Μη έγκυρος τύπος σημείωσης.')], 422);
    }

    $rawPoints = json_decode((string)post('points', '[]'), true);
    if (!is_array($rawPoints) || count($rawPoints) < 1) {
        $respond(['ok' => false, 'error' => _t('No points provided.', 'Δεν δόθηκαν σημεία.')], 422);
    }
    $points = [];
    foreach ($rawPoints as $point) {
        if (!is_array($point) || !isset($point['lat'], $point['lng']) || !is_numeric($point['lat']) || !is_numeric($point['lng'])) {
            continue;
        }
        $lat = (float)$point['lat'];
        $lng = (float)$point['lng'];
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            continue;
        }
        $points[] = ['lat' => $lat, 'lng' => $lng];
        if (count($points) >= 500) {
            break;
        }
    }
    if (($type === 'line' && count($points) < 2) || ($type === 'text' && count($points) < 1)) {
        $respond(['ok' => false, 'error' => _t('Insufficient points for this annotation type.', 'Ανεπαρκή σημεία για αυτόν τον τύπο σημείωσης.')], 422);
    }

    $textLabel = $type === 'text' ? mb_substr(trim((string)post('text_label', '')), 0, 200) : null;
    if ($type === 'text' && $textLabel === '') {
        $respond(['ok' => false, 'error' => _t('Text label is empty.', 'Το κείμενο είναι κενό.')], 422);
    }

    $color = post('color', '#dc3545');
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
        $color = '#dc3545';
    }

    $annotationId = dbInsert(
        "INSERT INTO mission_map_annotations (mission_id, user_id, type, points, text_label, color) VALUES (?, ?, ?, ?, ?, ?)",
        [$missionId, (int)$user['id'], $type, json_encode($points), $textLabel, $color]
    );

    $respond(['ok' => true, 'id' => $annotationId]);
}

$rows = dbFetchAll(
    "SELECT id, user_id, type, points, text_label, color FROM mission_map_annotations WHERE mission_id = ? ORDER BY id ASC",
    [$missionId]
);
$annotations = array_map(fn($row) => [
    'id' => (int)$row['id'],
    'type' => $row['type'],
    'points' => json_decode($row['points'], true) ?: [],
    'text_label' => $row['text_label'],
    'color' => $row['color'],
], $rows);

$respond(['ok' => true, 'annotations' => $annotations, 'can_draw' => isRideController($mission, $user)]);
