<?php
/**
 * EasyRide - Commands with acknowledgment for Ride Control (Action Room
 * style). Controller asks one rider or everyone for a location/photo/free
 * instruction; each recipient must explicitly acknowledge it themselves,
 * Received -> Completed, from their own Ride Mode view. A "photo" command
 * recipient can attach an actual picture (uploads/command-photos/, same
 * validate-then-save convention as profile.php's avatar upload) — sending
 * a photo auto-marks the command completed.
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

    $action = post('action', 'create');

    if ($action === 'ack') {
        $commandId = (int)post('command_id');
        $status = post('status', '');
        if (!in_array($status, ['received', 'completed'], true)) {
            $respond(['ok' => false, 'error' => _t('Invalid status.', 'Μη έγκυρη κατάσταση.')], 422);
        }

        // Confirmed before touching the filesystem, not after — otherwise a
        // bad/stale command_id leaves an orphaned upload nobody ever cleans up.
        $recipientExists = dbFetchValue(
            "SELECT COUNT(*) FROM mission_command_recipients WHERE command_id = ? AND user_id = ?",
            [$commandId, $userId]
        );
        if (!$recipientExists) {
            $respond(['ok' => false, 'error' => _t('Command not found for you.', 'Δεν βρέθηκε η εντολή για εσάς.')], 404);
        }

        $photoPath = null;
        if (!empty($_FILES['photo']['name']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['photo'];
            $allowedMime = ['image/jpeg', 'image/png', 'image/webp'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);

            if (!in_array($mime, $allowedMime, true)) {
                $respond(['ok' => false, 'error' => _t('Only image files are allowed (JPG, PNG, WebP).', 'Επιτρέπονται μόνο αρχεία εικόνας (JPG, PNG, WebP).')], 422);
            }
            if ($file['size'] > 8 * 1024 * 1024) {
                $respond(['ok' => false, 'error' => _t('File size cannot exceed 8MB.', 'Το αρχείο δεν μπορεί να είναι μεγαλύτερο από 8MB.')], 422);
            }

            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
            $filename = 'cmd' . $commandId . '_user' . $userId . '_' . time() . '.' . $ext;
            $dir = __DIR__ . '/uploads/command-photos/';
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            if (!move_uploaded_file($file['tmp_name'], $dir . $filename)) {
                $respond(['ok' => false, 'error' => _t('Upload failed.', 'Η μεταφόρτωση απέτυχε.')], 500);
            }
            $photoPath = $filename;
            $status = 'completed';
        }

        $setClause = 'status = ?, responded_at = NOW()';
        $params = [$status];
        if ($photoPath !== null) {
            $setClause .= ', photo_path = ?';
            $params[] = $photoPath;
        }
        $params[] = $commandId;
        $params[] = $userId;

        $updated = dbExecute(
            "UPDATE mission_command_recipients SET {$setClause} WHERE command_id = ? AND user_id = ?",
            $params
        );
        if (!$updated) {
            $respond(['ok' => false, 'error' => _t('Command not found for you.', 'Δεν βρέθηκε η εντολή για εσάς.')], 404);
        }
        $respond(['ok' => true]);
    }

    if (!$isController) {
        $respond(['ok' => false, 'error' => _t('Only the controller can send a command.', 'Μόνο ο ελεγκτής μπορεί να στείλει εντολή.')], 403);
    }

    $commandType = post('command_type', '');
    if (!in_array($commandType, ['location', 'photo', 'free'], true)) {
        $respond(['ok' => false, 'error' => _t('Invalid command type.', 'Μη έγκυρος τύπος εντολής.')], 422);
    }
    $instruction = mb_substr(trim((string)post('instruction', '')), 0, 500);
    if ($commandType === 'free' && $instruction === '') {
        $respond(['ok' => false, 'error' => _t('Please enter the instruction.', 'Γράψτε την οδηγία.')], 422);
    }
    $targetUserId = (int)post('target_user_id', 0);

    $commandId = dbInsert(
        "INSERT INTO mission_commands (mission_id, created_by, command_type, instruction, target_user_id) VALUES (?, ?, ?, ?, ?)",
        [$missionId, $userId, $commandType, $instruction !== '' ? $instruction : null, $targetUserId > 0 ? $targetUserId : null]
    );

    if ($targetUserId > 0) {
        $recipientIds = [$targetUserId];
    } else {
        $shiftIds = getRideShiftIds($missionId);
        $recipientIds = [];
        if (!empty($shiftIds)) {
            $placeholders = implode(',', array_fill(0, count($shiftIds), '?'));
            $rows = dbFetchAll(
                "SELECT DISTINCT member_id FROM participation_requests WHERE shift_id IN ($placeholders) AND status = ?",
                array_merge($shiftIds, [PARTICIPATION_APPROVED])
            );
            $recipientIds = array_map(fn($r) => (int)$r['member_id'], $rows);
        }
    }
    foreach ($recipientIds as $recipientId) {
        dbExecute(
            "INSERT IGNORE INTO mission_command_recipients (command_id, user_id) VALUES (?, ?)",
            [$commandId, $recipientId]
        );
    }

    $respond(['ok' => true, 'id' => $commandId]);
}

$typeLabels = [
    'location' => _t('Location', 'Θέση'),
    'photo' => _t('Photo', 'Φωτογραφία'),
    'free' => _t('Instruction', 'Οδηγία'),
];

if ($isController) {
    $rows = dbFetchAll(
        "SELECT c.id, c.command_type, c.instruction, c.created_at, c.target_user_id, tu.name AS target_name
         FROM mission_commands c
         LEFT JOIN users tu ON tu.id = c.target_user_id
         WHERE c.mission_id = ?
         ORDER BY c.id DESC LIMIT 30",
        [$missionId]
    );
    $commands = [];
    foreach ($rows as $row) {
        $recipients = dbFetchAll(
            "SELECT r.status, r.photo_path, u.name FROM mission_command_recipients r JOIN users u ON u.id = r.user_id WHERE r.command_id = ? ORDER BY u.name",
            [$row['id']]
        );
        $completed = count(array_filter($recipients, fn($r) => $r['status'] === 'completed'));
        $commands[] = [
            'id' => (int)$row['id'],
            'type' => $row['command_type'],
            'type_label' => $typeLabels[$row['command_type']] ?? $row['command_type'],
            'instruction' => $row['instruction'],
            'target_name' => $row['target_name'],
            'created_at' => date('H:i', strtotime($row['created_at'])),
            'recipients' => array_map(fn($r) => [
                'name' => $r['name'],
                'status' => $r['status'],
                'photo_url' => $r['photo_path'] ? rtrim(BASE_URL, '/') . '/uploads/command-photos/' . $r['photo_path'] : null,
            ], $recipients),
            'completed_count' => $completed,
            'total_count' => count($recipients),
        ];
    }
    $respond(['ok' => true, 'commands' => $commands, 'is_controller' => true]);
}

$rows = dbFetchAll(
    "SELECT c.id, c.command_type, c.instruction, c.created_at, r.status, r.photo_path
     FROM mission_command_recipients r
     JOIN mission_commands c ON c.id = r.command_id
     WHERE c.mission_id = ? AND r.user_id = ?
     ORDER BY c.id DESC LIMIT 30",
    [$missionId, $userId]
);
$commands = array_map(fn($row) => [
    'id' => (int)$row['id'],
    'type' => $row['command_type'],
    'type_label' => $typeLabels[$row['command_type']] ?? $row['command_type'],
    'instruction' => $row['instruction'],
    'created_at' => date('H:i', strtotime($row['created_at'])),
    'status' => $row['status'],
    'photo_url' => $row['photo_path'] ? rtrim(BASE_URL, '/') . '/uploads/command-photos/' . $row['photo_path'] : null,
], $rows);

$respond(['ok' => true, 'commands' => $commands, 'is_controller' => false]);
