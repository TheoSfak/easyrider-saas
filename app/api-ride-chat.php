<?php
/**
 * EasyRide - Live chat for Ride Control (Action Room style)
 * Reuses the existing mission_chat_messages table (already used by
 * mission-view.php's full-page-reload chat) via an AJAX read/send path so
 * it can live inside the polled Ride Control screen instead.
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
    $respond(['ok' => false, 'error' => _t('You do not have access to this ride\'s chat.', 'Δεν έχετε πρόσβαση στη συζήτηση αυτής της δράσης.')], 403);
}

if (isPost()) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        $respond(['ok' => false, 'error' => _t('Invalid request. Please refresh the page.', 'Μη έγκυρο αίτημα. Ανανεώστε τη σελίδα.')], 403);
    }

    $message = trim((string)post('message', ''));
    if ($message === '') {
        $respond(['ok' => false, 'error' => _t('Message is empty.', 'Το μήνυμα είναι κενό.')], 422);
    }
    $message = mb_substr($message, 0, 2000);

    dbInsert(
        "INSERT INTO mission_chat_messages (mission_id, user_id, message) VALUES (?, ?, ?)",
        [$missionId, (int)$user['id'], $message]
    );

    $respond(['ok' => true]);
}

$afterId = (int)get('after_id', 0);
$rows = dbFetchAll(
    "SELECT m.id, m.user_id, m.message, m.created_at, u.name AS user_name
     FROM mission_chat_messages m
     INNER JOIN users u ON u.id = m.user_id
     WHERE m.mission_id = ? AND m.id > ?
     ORDER BY m.id ASC
     LIMIT 200",
    [$missionId, $afterId]
);

$messages = array_map(fn($row) => [
    'id' => (int)$row['id'],
    'user_id' => (int)$row['user_id'],
    'name' => $row['user_name'],
    'message' => $row['message'],
    'time' => date('H:i', strtotime($row['created_at'])),
    'is_self' => (int)$row['user_id'] === (int)$user['id'],
], $rows);

$respond(['ok' => true, 'messages' => $messages]);
