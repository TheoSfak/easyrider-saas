<?php
/**
 * EasyRide - "Emergency Halt" (Έκτακτη Ακινητοποίηση) for Ride Control
 * Controller-only trigger: unlike SOS (field -> command) this is
 * command -> field, like the RTB recall, but styled as urgent/red (an
 * accident or hazard somewhere on the route — stop now) rather than
 * RTB's calmer dark-green "ride's over, head back." Alarms every
 * participant, not just the controller. Resolving it (same generic
 * api-ride-event-resolve.php path as any other ride event) is the
 * explicit "clear to ride again" signal.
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
    $respond(['ok' => false, 'error' => _t('Only the controller can activate an emergency halt.', 'Μόνο ο ελεγκτής μπορεί να ενεργοποιήσει έκτακτη ακινητοποίηση.')], 403);
}

$note = mb_substr(trim((string)post('note', '')), 0, 300);

$eventId = recordRideEvent([
    'mission_id' => $missionId,
    'event_type' => 'emergency_stop',
    'severity' => 'danger',
    'title' => _t('Emergency Halt', 'Έκτακτη Ακινητοποίηση'),
    'message' => _t(($user['name'] ?? 'Controller') . ' requested an IMMEDIATE halt for everyone.' . ($note !== '' ? ' ' . $note : ''), ($user['name'] ?? 'Ελεγκτής') . ' ζήτησε ΑΜΕΣΗ ακινητοποίηση όλων.' . ($note !== '' ? ' ' . $note : '')),
    'fingerprint' => 'halt:' . $missionId,
]);
rideDataCacheInvalidate($missionId);

$respond(['ok' => true, 'id' => $eventId]);
