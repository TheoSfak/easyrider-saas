<?php
/**
 * EasyRide - "End Mission / Return to Base" recall (Action Room style)
 * Controller-only: a mission-wide recall visible/audible to every
 * participant, deliberately styled distinct from SOS (dark green, not
 * red) — this is a command, not an emergency.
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

if (!isPost()) {
    $respond(['ok' => false, 'error' => 'Method not allowed'], 405);
}
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
    $respond(['ok' => false, 'error' => _t('Invalid request. Please refresh the page.', 'Μη έγκυρο αίτημα. Ανανεώστε τη σελίδα.')], 403);
}

$user = getCurrentUser();
$missionId = (int)post('mission_id');
if ($missionId <= 0) {
    $respond(['ok' => false, 'error' => _t('Ride not found.', 'Δεν βρέθηκε δράση.')], 422);
}

$mission = getRideMission($missionId);
if (!$mission || !isRideController($mission, $user)) {
    $respond(['ok' => false, 'error' => _t('Only the controller can recall the ride.', 'Μόνο ο ελεγκτής μπορεί να ανακαλέσει τη δράση.')], 403);
}

$note = mb_substr(trim((string)post('note', '')), 0, 300);

$eventId = recordRideEvent([
    'mission_id' => $missionId,
    'event_type' => 'return_to_base',
    'severity' => 'recall',
    'title' => _t('Recall: Return to Base', 'Ανάκληση: Επιστροφή στη Βάση'),
    'message' => _t(($user['name'] ?? 'Controller') . ' requested everyone to return to base immediately.' . ($note !== '' ? ' ' . $note : ''), ($user['name'] ?? 'Ελεγκτής') . ' ζήτησε άμεση επιστροφή όλων στη βάση.' . ($note !== '' ? ' ' . $note : '')),
    'fingerprint' => 'rtb:' . $missionId,
]);
rideDataCacheInvalidate($missionId);

$respond(['ok' => true, 'id' => $eventId]);
