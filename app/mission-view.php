<?php
/**
 * EasyRide - View Action
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/ride-functions.php';
require_once __DIR__ . '/includes/features/missions/MissionRepository.php';
require_once __DIR__ . '/includes/features/missions/MissionViewService.php';
require_once __DIR__ . '/includes/features/missions/MissionViewController.php';
requireLogin();

$id = (int) get('id');
if (!$id) {
    redirect('missions.php');
}

$missionController = new MissionViewController(
    new MissionViewService(new MissionRepository())
);
$mission = $missionController->loadMission($id);

if (!$mission) {
    setFlash('error', _t('Ride not found.', 'Η δράση δεν βρέθηκε.'));
    redirect('missions.php');
}

$routePoints = normalizeRideRoutePoints($mission['route_points'] ?? '[]');
$routeMetrics = rideMissionRouteMetrics($mission, $routePoints);
$routeGeometry = rideRouteGeometry($mission);

$missionDays = $missionController->loadMissionDays($id);
$isMultiDayMission = !empty($missionDays);
foreach ($missionDays as &$day) {
    $day['route_points_decoded'] = normalizeRideRoutePoints($day['route_points'] ?? '[]');
    $day['metrics'] = rideMissionRouteMetrics($day, $day['route_points_decoded']);
    $day['geometry'] = rideRouteGeometry($day);
    $day['date_label'] = formatDayShort($day['day_date']) . ' ' . date('d/m', strtotime($day['day_date']));
}
unset($day);

$actualRideReplayData = $mission['status'] === STATUS_COMPLETED
    ? buildActualRideReplayData($mission, null, false)
    : ['hasActualData' => false];

foreach ($missionDays as &$day) {
    $dayMission = array_merge($mission, [
        'route_points' => $day['route_points'],
        'route_geometry' => $day['route_geometry'],
        'route_distance_meters' => $day['route_distance_meters'],
        'route_duration_seconds' => $day['route_duration_seconds'],
        'route_provider' => $day['route_provider'],
    ]);
    $day['actual_replay'] = $mission['status'] === STATUS_COMPLETED
        ? buildActualRideReplayData($dayMission, $day['day_date'], false)
        : ['hasActualData' => false];
}
unset($day);

$hasReplayData = (!$isMultiDayMission && !empty($actualRideReplayData['hasActualData']))
    || ($isMultiDayMission && count(array_filter($missionDays, fn($d) => !empty($d['actual_replay']['hasActualData']))) > 0);
$hasSingleMissionMap = !$isMultiDayMission && ((!empty($mission['latitude']) && !empty($mission['longitude'])) || !empty($routePoints));

function buildGoogleMapsDirectionsUrl(array $routePoints, array $mission): string {
    if (count($routePoints) >= 2) {
        $origin = $routePoints[0]['lat'] . ',' . $routePoints[0]['lng'];
        $destinationPoint = $routePoints[count($routePoints) - 1];
        $destination = $destinationPoint['lat'] . ',' . $destinationPoint['lng'];
        $waypoints = array_slice($routePoints, 1, -1);
        $waypoints = array_slice($waypoints, 0, 20);

        $params = [
            'api' => '1',
            'origin' => $origin,
            'destination' => $destination,
            'travelmode' => 'driving',
        ];
        if (!empty($waypoints)) {
            $params['waypoints'] = implode('|', array_map(fn($point) => $point['lat'] . ',' . $point['lng'], $waypoints));
        }

        return 'https://www.google.com/maps/dir/?' . http_build_query($params);
    }

    if (!empty($routePoints)) {
        return 'https://www.google.com/maps/search/?api=1&query=' . urlencode($routePoints[0]['lat'] . ',' . $routePoints[0]['lng']);
    }

    if (!empty($mission['maps_link'])) {
        return $mission['maps_link'];
    }

    if (!empty($mission['latitude']) && !empty($mission['longitude'])) {
        return 'https://www.google.com/maps?q=' . urlencode($mission['latitude'] . ',' . $mission['longitude']);
    }

    return '';
}

$googleDirectionsUrl = buildGoogleMapsDirectionsUrl($routePoints, $mission);

foreach ($missionDays as &$day) {
    $day['directions_url'] = buildGoogleMapsDirectionsUrl($day['route_points_decoded'], $mission);
}
unset($day);

$pageTitle = $mission['title'];
$user = getCurrentUser();

// Load series siblings if this mission belongs to a recurrence series
$seriesMissions = [];
$recurrenceInfo = null;
if (!empty($mission['recurrence_id'])) {
    $seriesMissions = dbFetchAll(
        "SELECT id, title, start_datetime, end_datetime, recurrence_instance_date, status
         FROM missions
         WHERE recurrence_id = ? AND deleted_at IS NULL
         ORDER BY start_datetime ASC",
        [$mission['recurrence_id']]
    );
    $recurrenceInfo = dbFetchOne(
        "SELECT type, weekdays, random_dates, interval_days, end_date FROM mission_recurrences WHERE id = ?",
        [$mission['recurrence_id']]
    );
}

// Ειδικοί τύποι δράσης: αποκλεισμός για μη-εξουσιοδοτημένα μέλη
if (isTepMission((int)($mission['mission_type_id'] ?? 0)) && !canSeeTep($mission['responsible_user_id'])) {
    setFlash('error', _t('You do not have access to this ride type.', 'Δεν έχετε πρόσβαση σε αυτόν τον τύπο δράσης.'));
    redirect('missions.php');
}

// Permission flags for this page
$canViewAllMissions = hasPagePermission('missions_view');   // see draft/closed/completed
$canManageMissions  = hasPagePermission('missions_manage'); // edit/status/delete
$canManageShifts    = hasPagePermission('shifts_manage');   // approve/reject participants

// Non-admins can only view OPEN missions; users with missions_view see all statuses
$allowedStatuses = [STATUS_OPEN, STATUS_CLOSED];
$isResponsible = !empty($mission['responsible_user_id']) && $mission['responsible_user_id'] == $user['id'];
$canResolveRideEvents = isRideController($mission, $user);
$canViewRideEvents = $canManageMissions || $isResponsible || $canResolveRideEvents;
$rideEvents = $canViewRideEvents ? getRideEvents($id, 40, false) : [];

$rideReadiness = $canViewRideEvents ? getRideReadinessSummary($id) : null;
$gpsFeatureEnabled = rideHasGpsEnabledColumn() && (!function_exists('easyride_has_module') || easyride_has_module('live_radar'));
$gpsQuota = ($canManageMissions || $isResponsible) && $gpsFeatureEnabled
    ? getSharedGpsQuotaUsage($id)
    : ['limit' => 0, 'used_total' => 0, 'used_this_mission' => 0, 'used_other_missions' => 0, 'remaining' => null];
$gpsParticipantsList = [];
if (($canManageMissions || $isResponsible) && $gpsFeatureEnabled) {
    $gpsParticipantsList = dbFetchAll(
        "SELECT MIN(pr.id) AS participation_id, pr.member_id, MAX(pr.gps_enabled) AS gps_enabled,
                u.name, u.phone, u.is_active
         FROM participation_requests pr
         JOIN shifts s ON s.id = pr.shift_id
         JOIN users u ON u.id = pr.member_id
         WHERE s.mission_id = ?
           AND pr.status = ?
           AND u.deleted_at IS NULL
         GROUP BY pr.member_id, u.name, u.phone, u.is_active
         ORDER BY MAX(pr.gps_enabled) DESC, u.name ASC",
        [$id, PARTICIPATION_APPROVED]
    );
}
$activeRideEventCount = 0;
foreach ($rideEvents as $rideEvent) {
    if (empty($rideEvent['resolved_at'])) {
        $activeRideEventCount++;
    }
}
if (!$canViewAllMissions && !$isResponsible && !in_array($mission['status'], $allowedStatuses)) {
    setFlash('error', _t('You do not have access to this ride.', 'Δεν έχετε πρόσβαση σε αυτή τη δράση.'));
    redirect('missions.php');
}

// Get shifts
$shifts = dbFetchAll(
    "SELECT s.*,
            (SELECT COUNT(*) FROM participation_requests WHERE shift_id = s.id AND status = ?) as approved_count,
            (SELECT COUNT(*) FROM participation_requests WHERE shift_id = s.id AND status = ?) as pending_count
     FROM shifts s
     WHERE s.mission_id = ?
     ORDER BY s.start_time ASC",
    [PARTICIPATION_APPROVED, PARTICIPATION_PENDING, $id]
);

// Check if current user has applied to any shift
$userParticipations = [];
if (!$canViewAllMissions) {
    $rawParts = dbFetchAll(
        "SELECT id, shift_id, status FROM participation_requests WHERE member_id = ? AND shift_id IN (SELECT id FROM shifts WHERE mission_id = ?)",
        [$user['id'], $id]
    );
    $userParticipations = [];
    foreach ($rawParts as $rp) {
        $userParticipations[$rp['shift_id']] = ['status' => $rp['status'], 'id' => $rp['id']];
    }
}

// Check if user has approved participation (for chat access)
$isApprovedParticipant = false;
if (!$canViewAllMissions) {
    $isApprovedParticipant = dbFetchValue(
        "SELECT COUNT(*) FROM participation_requests pr
         INNER JOIN shifts s ON pr.shift_id = s.id
         WHERE s.mission_id = ? AND pr.member_id = ? AND pr.status = ?",
        [$id, $user['id'], PARTICIPATION_APPROVED]
    ) > 0;
}
$canAccessChat = $canViewAllMissions || $isApprovedParticipant;

// Get chat messages if user has access
$chatMessages = [];
if ($canAccessChat) {
    $chatMessages = dbFetchAll(
        "SELECT m.*, u.name as user_name 
         FROM mission_chat_messages m
         INNER JOIN users u ON m.user_id = u.id
         WHERE m.mission_id = ?
         ORDER BY m.created_at ASC",
        [$id]
    );
}

// Get available members for admin manual add
$availableMembers = [];
if ($canManageMissions) {
    $availableMembers = dbFetchAll(
        "SELECT id, name, email, role FROM users
         WHERE is_active = 1 AND is_guest = 0
         ORDER BY name"
    );
}

// Guests currently joined to this mission (self-joined via guest-join.php)
$missionGuests = ($canManageMissions || $isResponsible) ? dbFetchAll(
    "SELECT id, name, phone, guest_waiver_accepted_at, created_at
     FROM users WHERE guest_mission_id = ? AND is_guest = 1 AND is_active = 1
     ORDER BY created_at DESC",
    [$id]
) : [];

// Positions for publish targeting panel
$publishPositions = dbFetchAll(
    "SELECT id, name FROM member_positions WHERE is_active = 1 ORDER BY name"
);

// Get debrief if it exists (even if status is not completed yet, e.g. reopened)
$debrief = dbFetchOne(
    "SELECT md.*, u.name as submitter_name 
     FROM mission_debriefs md
     LEFT JOIN users u ON md.submitted_by = u.id
     WHERE md.mission_id = ?",
    [$id]
);
$rideClosureSummary = ($canManageMissions || $isResponsible) ? buildRideClosureSummary($id) : null;

// Weather forecast (null if not applicable or no API key configured)
require_once __DIR__ . '/includes/weather.php';
$weather = getWeatherForMission($mission);

// Handle actions
if (isPost()) {
    verifyCsrf();
    $action = post('action');
    
    switch ($action) {
        case 'delete_chat_message':
            if ($canManageMissions && $canAccessChat) {
                $messageId = post('message_id');
                if ($messageId) {
                    dbExecute("DELETE FROM mission_chat_messages WHERE id = ? AND mission_id = ?", [$messageId, $id]);
                    setFlash('success', _t('Message deleted.', 'Το μήνυμα διαγράφηκε.'));
                }
                redirect('mission-view.php?id=' . $id . '#chat');
            }
            break;
            
        case 'send_chat_message':
            if ($canAccessChat) {
                $message = trim(post('message'));
                if (!empty($message)) {
                    dbInsert(
                        "INSERT INTO mission_chat_messages (mission_id, user_id, message) VALUES (?, ?, ?)",
                        [$id, $user['id'], $message]
                    );
                    setFlash('success', _t('Message sent.', 'Το μήνυμα στάλθηκε.'));
                }
                redirect('mission-view.php?id=' . $id . '#chat');
            }
            break;
            
        case 'resend_email':
            if ($canManageMissions && $mission['status'] === STATUS_OPEN) {
                $allUsers = dbFetchAll(
                    "SELECT id, name, email FROM users WHERE is_active = 1 AND deleted_at IS NULL"
                );
                $missionUrl = rtrim(BASE_URL, '/') . '/mission-view.php?id=' . $id;
                $appName = getSetting('app_name', 'EasyRide');
                $sent = 0;
                
                $userIds = array_column($allUsers, 'id');
                if (!empty($userIds)) {
                    sendBulkNotifications(
                        $userIds,
                        _t('Ride Reminder: ', 'Υπενθύμιση Δράσης: ') . $mission['title'],
                        _t('The ride is still open and looking for participants. Check the available participation rounds.', 'Η δράση είναι ακόμα ανοιχτή και αναζητά μέλη. Δείτε τους διαθέσιμους κύκλους συμμετοχών.'),
                        'info', '', 'mission-view.php?id=' . $id
                    );
                }
                
                foreach ($allUsers as $v) {
                    if (!empty($v['email'])) {
                        sendNotificationEmail('mission_reminder', $v['email'], [
                            'user_name'           => $v['name'],
                            'mission_title'       => $mission['title'],
                            'mission_description' => $mission['description'] ?? '',
                            'mission_url'         => $missionUrl,
                            'app_name'            => $appName,
                        ]);
                        $sent++;
                    }
                }
                logAudit('resend_mission_email', 'missions', $id);
                setFlash('success', _t('Reminder sent to ' . $sent . ' users.', 'Στάλθηκε υπενθύμιση σε ' . $sent . ' χρήστες.'));
            }
            break;

        case 'toggle_participant_gps':
            if ($canManageMissions || $isResponsible) {
                $prId = (int)post('participation_id');
                $enableGps = (int)post('gps_enabled', 0) === 1;
                $res = toggleParticipantGps($prId, $enableGps, (int)$user['id']);
                if (post('ajax') === '1' || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode($res, JSON_UNESCAPED_UNICODE);
                    exit;
                }
                if ($res['ok']) {
                    setFlash('success', $enableGps
                        ? _t('Live GPS enabled for ' . ($res['member_name'] ?? 'member') . '.', 'Ενεργοποιήθηκε το Live GPS για τον/την ' . ($res['member_name'] ?? 'μέλος') . '.')
                        : _t('Live GPS disabled for ' . ($res['member_name'] ?? 'member') . '.', 'Απενεργοποιήθηκε το Live GPS για τον/την ' . ($res['member_name'] ?? 'μέλος') . '.'));
                } else {
                    setFlash('error', $res['error'] ?? _t('Could not update GPS setting.', 'Αδυναμία ενημέρωσης GPS.'));
                }
                redirect('mission-view.php?id=' . $id . '#gps-participants-panel');
            }
            break;

        case 'start_ride_live':
            if ($canManageMissions || $isResponsible) {
                if (rideHasStartedAtColumn()) {
                    dbExecute("UPDATE missions SET ride_started_at = COALESCE(ride_started_at, NOW()), updated_at = NOW() WHERE id = ?", [$id]);
                }
                rideDataCacheInvalidate($id);
                logAudit('start_ride_live', 'missions', $id);
                setFlash('success', _t('Live Map is now open for GPS-enabled participants!', 'Το Live Map άνοιξε για τους συμμετέχοντες με ενεργό GPS!'));
                redirect('mission-view.php?id=' . $id);
            }
            break;

        case 'send_ride_link':
            if ($canManageMissions || $isResponsible) {
                $gpsOnlyClause = $gpsFeatureEnabled ? ' AND pr.gps_enabled = 1' : '';
                $participants = dbFetchAll(
                    "SELECT DISTINCT u.id, u.name, u.email
                     FROM participation_requests pr
                     JOIN shifts s ON s.id = pr.shift_id
                     JOIN users u ON u.id = pr.member_id
                     WHERE s.mission_id = ?
                       AND pr.status = ?
                       AND u.is_active = 1
                       AND u.deleted_at IS NULL{$gpsOnlyClause}",
                    [$id, PARTICIPATION_APPROVED]
                );

                if (empty($participants)) {
                    setFlash('warning', $gpsFeatureEnabled
                        ? _t('No GPS-enabled participants found. Turn on Live GPS switches first.', 'Δεν υπάρχουν συμμετέχοντες με ενεργοποιημένο Live GPS. Ενεργοποιήστε πρώτα τα GPS switches.')
                        : _t('No approved participants found to send Ride Link.', 'Δεν υπάρχουν εγκεκριμένοι συμμετέχοντες για αποστολή Ride Link.'));
                    redirect('mission-view.php?id=' . $id);
                }

                if (rideHasStartedAtColumn()) {
                    dbExecute("UPDATE missions SET ride_started_at = COALESCE(ride_started_at, NOW()), updated_at = NOW() WHERE id = ?", [$id]);
                }
                rideDataCacheInvalidate($id);

                $rideUrl = rtrim(BASE_URL, '/') . '/ride-mode.php?mission_id=' . $id;
                $appName = getSetting('app_name', APP_NAME);
                $userIds = array_column($participants, 'id');
                sendBulkNotifications(
                    $userIds,
                    'Ride Mode: ' . $mission['title'],
                    _t('Open Ride Mode and tap Start when the ride begins.', 'Άνοιξε το Ride Mode και πάτησε Έναρξη όταν ξεκινήσει η διαδρομή.'),
                    'info', '', 'ride-mode.php?mission_id=' . $id
                );

                $sent = 0;
                foreach ($participants as $participant) {
                    if (empty($participant['email'])) {
                        continue;
                    }

                    $subject = '[' . $appName . '] Ride Mode: ' . $mission['title'];
                    $body = '
<div style="font-family:Arial,sans-serif;max-width:620px;margin:0 auto;color:#172033">
  <h2 style="color:#0d6efd">Ride Mode</h2>
  <p>' . _t('Hello', 'Γεια σου') . ' <strong>' . h($participant['name']) . '</strong>,</p>
  <p>' . _t('For the ride <strong>' . h($mission['title']) . '</strong>, open Ride Mode on your phone and tap <strong>Start</strong> when the ride begins.', 'Για τη δράση <strong>' . h($mission['title']) . '</strong>, άνοιξε το Ride Mode από το κινητό σου και πάτησε <strong>Έναρξη</strong> όταν ξεκινήσει η διαδρομή.') . '</p>
  <p style="background:#fff7ed;border-left:4px solid #f59e0b;padding:10px 12px">' . _t('Ride Mode runs while the screen remains open.', 'Το Ride Mode λειτουργεί όσο η οθόνη παραμένει ανοιχτή.') . '</p>
  <p style="margin-top:20px">
    <a href="' . h($rideUrl) . '" style="background:#0d6efd;color:#fff;padding:12px 18px;text-decoration:none;border-radius:6px;display:inline-block">' . _t('Open Ride Mode', 'Άνοιγμα Ride Mode') . '</a>
  </p>
  <p style="color:#64748b;font-size:13px;margin-top:24px">&mdash; ' . h($appName) . '</p>
</div>';
                    if (sendEmail($participant['email'], $subject, $body)) {
                        $sent++;
                    }
                }

                logAudit('send_ride_link', 'missions', $id, ['participants' => count($participants), 'emails' => $sent]);
                setFlash('success', _t('Ride Link sent to ' . count($participants) . ' participants. Emails: ' . $sent . '.', 'Στάλθηκε Ride Link σε ' . count($participants) . ' συμμετέχοντες. Emails: ' . $sent . '.'));
                redirect('mission-view.php?id=' . $id);
            }
            break;

        case 'publish':
            if ($canManageMissions && $mission['status'] === STATUS_DRAFT) {
                dbExecute("UPDATE missions SET status = ?, updated_at = NOW() WHERE id = ?", [STATUS_OPEN, $id]);
                logAudit('publish', 'missions', $id);

                // Auto-create a shift if none exist
                $shiftCount = (int) dbFetchValue("SELECT COUNT(*) FROM shifts WHERE mission_id = ?", [$id]);
                if ($shiftCount === 0) {
                    dbInsert(
                        "INSERT INTO shifts (mission_id, start_time, end_time, max_members, min_members, created_at, updated_at)
                         VALUES (?, ?, ?, 5, 1, NOW(), NOW())",
                        [$id, $mission['start_datetime'], $mission['end_datetime']]
                    );
                    logAudit('auto_create_shift', 'shifts', $id, _t('Auto-created participation round on publish', 'Αυτόματη δημιουργία Κύκλου Συμμετοχών κατά τη δημοσίευση'));
                }

                // Notify members based on targeting selection
                if (isset($_POST['notify_members'])) {
                    $notifyTarget = post('notify_target', 'all');
                    $whereFilter  = "is_active = 1 AND deleted_at IS NULL";
                    $filterParams = [];

                    if ($notifyTarget === 'roles' && !empty($_POST['notify_roles'])) {
                        $allowedRoles = [ROLE_SYSTEM_ADMIN, ROLE_DEPARTMENT_ADMIN, ROLE_SHIFT_LEADER, ROLE_MEMBER];
                        $roles = array_values(array_filter((array)$_POST['notify_roles'], fn($r) => in_array($r, $allowedRoles)));
                        if (!empty($roles)) {
                            $placeholders  = implode(',', array_fill(0, count($roles), '?'));
                            $whereFilter  .= " AND role IN ($placeholders)";
                            $filterParams  = $roles;
                        }
                    } elseif ($notifyTarget === 'vtypes' && !empty($_POST['notify_vtypes'])) {
                        $allowedVtypes = [VTYPE_TRAINEE, VTYPE_RESCUER];
                        $vtypes = array_values(array_filter((array)$_POST['notify_vtypes'], fn($v) => in_array($v, $allowedVtypes)));
                        if (!empty($vtypes)) {
                            $placeholders  = implode(',', array_fill(0, count($vtypes), '?'));
                            $whereFilter  .= " AND member_type IN ($placeholders)";
                            $filterParams  = $vtypes;
                        }
                    } elseif ($notifyTarget === 'positions' && !empty($_POST['notify_positions'])) {
                        $positions = array_values(array_filter(array_map('intval', (array)$_POST['notify_positions']), fn($p) => $p > 0));
                        if (!empty($positions)) {
                            $placeholders  = implode(',', array_fill(0, count($positions), '?'));
                            $whereFilter  .= " AND position_id IN ($placeholders)";
                            $filterParams  = $positions;
                        }
                    }

                    $members = dbFetchAll(
                        "SELECT id, name, email FROM users WHERE $whereFilter",
                        $filterParams
                    );
                    $missionUrl = rtrim(BASE_URL, '/') . '/mission-view.php?id=' . $id;
                $appName = getSetting('app_name', 'EasyRide');

                    // Human-readable label for flash message
                    $targetLabel = _t('all users', 'όλους τους χρήστες');
                    if ($notifyTarget === 'roles' && !empty($roles ?? [])) {
                        $locRoleLabels = getLocalizedRoleLabels();
                        $roleLabels = array_map(fn($r) => $locRoleLabels[$r] ?? $r, $roles);
                        $targetLabel = implode(', ', $roleLabels);
                    } elseif ($notifyTarget === 'vtypes' && !empty($vtypes ?? [])) {
                        $locVtypeLabels = getLocalizedMemberTypeLabels();
                        $vtypeLabels = array_map(fn($v) => $locVtypeLabels[$v] ?? $v, $vtypes);
                        $targetLabel = implode(', ', $vtypeLabels);
                    } elseif ($notifyTarget === 'positions' && !empty($positions ?? [])) {
                        $posPh = implode(',', array_fill(0, count($positions), '?'));
                        $posRows = dbFetchAll(
                            "SELECT name FROM member_positions WHERE id IN ($posPh)",
                            $positions
                        );
                        $targetLabel = implode(', ', array_map('localizeSeed', array_column($posRows, 'name')));
                    }
                    
                    $userIds = array_column($members, 'id');
                    if (!empty($userIds)) {
                        sendBulkNotifications(
                            $userIds,
                            _t('New Ride: ', 'Νέα Δράση: ') . $mission['title'],
                            _t('A new ride has been published and is looking for participants. Check the available participation rounds.', 'Μια νέα δράση δημοσιεύτηκε και αναζητά μέλη. Δείτε τους διαθέσιμους κύκλους συμμετοχών.'),
                            'info', '', 'mission-view.php?id=' . $id
                        );
                    }
                    
                    $sent = 0; $failed = 0; $lastError = '';
                    foreach ($members as $v) {
                        if (!empty($v['email'])) {
                            $result = sendNotificationEmail('new_mission', $v['email'], [
                                'user_name'           => $v['name'],
                                'mission_title'       => $mission['title'],
                                'mission_description' => $mission['description'] ?? '',
                                'location'            => $mission['location'] ?? _t('TBA', 'Θα ανακοινωθεί'),
                                'start_date'          => formatDate($mission['start_datetime']),
                                'end_date'            => formatDate($mission['end_datetime']),
                                'mission_url'         => $missionUrl,
                                'app_name'            => $appName,
                            ]);
                            if ($result['success']) {
                                $sent++;
                            } else {
                                $failed++;
                                $lastError = $result['message'];
                            }
                        }
                    }
                    if ($failed > 0) {
                        logAudit('email_send_error', 'missions', $id, 'Sent:' . $sent . ' Failed:' . $failed . ' Error:' . $lastError);
                        setFlash('warning', _t('Ride published. Emails: ' . $sent . ' sent to (' . $targetLabel . '), ' . $failed . ' failed (see Audit Log).', 'Η δράση δημοσιεύτηκε. Emails: ' . $sent . ' εστάλησαν σε (' . $targetLabel . '), ' . $failed . ' απέτυχαν (δείτε Audit Log).'));
                    } else {
                        setFlash('success', _t('Ride published and email sent to ' . $sent . ' users (' . $targetLabel . ').', 'Η δράση δημοσιεύτηκε και στάλθηκε email σε ' . $sent . ' χρήστες (' . $targetLabel . ').'));
                    }
                } else {
                    setFlash('success', _t('Ride published.', 'Η δράση δημοσιεύτηκε.'));
                }

                redirect('mission-view.php?id=' . $id);
            }
            break;
            
        case 'close':
            if (($canManageMissions || $isResponsible) && $mission['status'] === STATUS_OPEN) {
                dbExecute("UPDATE missions SET status = ?, updated_at = NOW() WHERE id = ?", [STATUS_CLOSED, $id]);
                logAudit('close', 'missions', $id);
                setFlash('success', _t('Ride closed.', 'Η δράση έκλεισε.'));
                redirect('mission-view.php?id=' . $id);
            }
            break;
            
        case 'complete':
            if ($canManageMissions && $mission['status'] === STATUS_CLOSED) {
                // Redirect to debrief form instead of completing immediately
                redirect('mission-debrief.php?id=' . $id);
            }
            break;
            
        case 'complete_only':
            if ($canManageMissions && $mission['status'] === STATUS_CLOSED) {
                dbExecute("UPDATE missions SET status = ?, updated_at = NOW() WHERE id = ?", [STATUS_COMPLETED, $id]);
                logAudit('complete_only', 'missions', $id);
                setFlash('success', _t('Ride completed (without changing debrief report).', 'Η δράση ολοκληρώθηκε (χωρίς αλλαγή στην αναφορά).'));
                redirect('mission-view.php?id=' . $id);
            }
            break;

        case 'close_ride':
            if (($canManageMissions || $isResponsible) && in_array($mission['status'], [STATUS_OPEN, STATUS_CLOSED], true)) {
                $closureSummary = buildRideClosureSummary($id);
                $adminNotes = trim(post('closure_notes'));
                $incidents = trim(post('closure_incidents', $closureSummary['incidents'] ?? ''));
                $equipmentIssues = trim(post('closure_equipment_issues'));
                $objectivesMet = post('closure_objectives_met', 'YES');
                $rating = (int) post('closure_rating', 5);
                $notifyParticipants = post('notify_participants') === '1';

                if (!in_array($objectivesMet, ['YES', 'PARTIAL', 'NO'], true)) {
                    $objectivesMet = 'YES';
                }
                if ($rating < 1 || $rating > 5) {
                    $rating = 5;
                }

                $summary = trim($closureSummary['summary']);
                if ($adminNotes !== '') {
                    $summary .= "\n\n" . _t('Closing notes:', 'Σημειώσεις κλεισίματος:') . "\n" . $adminNotes;
                }

                db()->beginTransaction();
                try {
                    $existingDebrief = dbFetchOne("SELECT id FROM mission_debriefs WHERE mission_id = ?", [$id]);
                    if ($existingDebrief) {
                        dbExecute(
                            "UPDATE mission_debriefs
                             SET summary = ?, objectives_met = ?, incidents = ?, equipment_issues = ?, rating = ?, updated_at = NOW()
                             WHERE mission_id = ?",
                            [$summary, $objectivesMet, $incidents ?: null, $equipmentIssues ?: null, $rating, $id]
                        );
                    } else {
                        dbInsert(
                            "INSERT INTO mission_debriefs (mission_id, submitted_by, summary, objectives_met, incidents, equipment_issues, rating)
                             VALUES (?, ?, ?, ?, ?, ?, ?)",
                            [$id, $user['id'], $summary, $objectivesMet, $incidents ?: null, $equipmentIssues ?: null, $rating]
                        );
                    }

                    dbExecute("UPDATE missions SET status = ?, updated_at = NOW() WHERE id = ?", [STATUS_COMPLETED, $id]);
                    logAudit('close_ride', 'missions', $id, [
                        'checklist' => ($closureSummary['checklist']['completed'] ?? 0) . '/' . ($closureSummary['checklist']['total'] ?? 0),
                        'events' => $closureSummary['event_count'] ?? 0,
                        'active_events' => $closureSummary['active_event_count'] ?? 0,
                    ]);

                    db()->commit();

                    if ($notifyParticipants) {
                        $rideReportUrl = rtrim(BASE_URL, '/') . '/ride-report.php?mission_id=' . $id;
                        $appName = getSetting('app_name', APP_NAME);
                        $participants = dbFetchAll(
                            "SELECT DISTINCT pr.member_id, u.name, u.email
                             FROM participation_requests pr
                             JOIN shifts s ON s.id = pr.shift_id
                             JOIN users u ON u.id = pr.member_id
                             WHERE s.mission_id = ?
                               AND pr.status = ?
                               AND u.is_active = 1
                               AND u.deleted_at IS NULL",
                            [$id, PARTICIPATION_APPROVED]
                        );
                        $participantIds = array_column($participants, 'member_id');
                        if (!empty($participantIds)) {
                            sendBulkNotifications(
                                $participantIds,
                                _t('Ride Completed: ', 'Ολοκλήρωση Διαδρομής: ') . $mission['title'],
                                _t('The ride is complete and the Ride Report is now available.', 'Η διαδρομή ολοκληρώθηκε και είναι διαθέσιμο το Ride Report.'),
                                'info', '', 'ride-report.php?mission_id=' . $id
                            );
                        }
                        foreach ($participants as $participant) {
                            if (empty($participant['email'])) {
                                continue;
                            }
                            $subject = '[' . $appName . '] ' . _t('Ride Completed: ', 'Ολοκλήρωση Διαδρομής: ') . $mission['title'];
                            $body = '
<div style="font-family:Arial,sans-serif;max-width:620px;margin:0 auto;color:#172033">
  <h2 style="color:#198754">' . _t('Ride Completed', 'Η διαδρομή ολοκληρώθηκε') . '</h2>
  <p>' . _t('Hello', 'Γεια σου') . ' <strong>' . h($participant['name']) . '</strong>,</p>
  <p>' . _t('The ride <strong>' . h($mission['title']) . '</strong> is complete and the Ride Report is now available.', 'Η δράση <strong>' . h($mission['title']) . '</strong> ολοκληρώθηκε και το Ride Report είναι διαθέσιμο.') . '</p>
  <p style="margin-top:20px">
    <a href="' . h($rideReportUrl) . '" style="background:#198754;color:#fff;padding:12px 18px;text-decoration:none;border-radius:6px;display:inline-block">' . _t('Open Ride Report', 'Άνοιγμα Ride Report') . '</a>
  </p>
  <p style="color:#64748b;font-size:13px;margin-top:24px">&mdash; ' . h($appName) . '</p>
</div>';
                            sendEmail($participant['email'], $subject, $body);
                        }
                    }

                    setFlash('success', _t('The ride was closed and the event marked as completed.', 'Η διαδρομή έκλεισε και η δράση σημειώθηκε ως ολοκληρωμένη.'));
                } catch (Exception $e) {
                    db()->rollBack();
                    setFlash('error', _t('Error closing ride: ', 'Σφάλμα στο κλείσιμο διαδρομής: ') . $e->getMessage());
                }

                redirect('mission-view.php?id=' . $id);
            }
            break;
            
        case 'reopen_to_closed':
            if ($canManageMissions && $mission['status'] === STATUS_COMPLETED) {
                dbExecute("UPDATE missions SET status = ?, updated_at = NOW() WHERE id = ?", [STATUS_CLOSED, $id]);
                logAudit('reopen_to_closed', 'missions', $id);
                setFlash('success', _t('Ride reverted to "Closed". You can now modify attendance and members.', 'Η δράση επέστρεψε σε «Κλειστή». Μπορείτε να αλλάξετε παρουσίες και μέλη.'));
                redirect('mission-view.php?id=' . $id);
            }
            break;
            
        case 'cancel':
            if ($canManageMissions && in_array($mission['status'], [STATUS_DRAFT, STATUS_OPEN])) {
                $reason = post('cancellation_reason');
                
                db()->beginTransaction();
                try {
                    dbExecute(
                        "UPDATE missions SET status = ?, cancellation_reason = ?, canceled_by = ?, canceled_at = NOW(), updated_at = NOW() WHERE id = ?",
                        [STATUS_CANCELED, $reason, $user['id'], $id]
                    );
                    logAudit('cancel', 'missions', $id, null, ['reason' => $reason]);

                    // Notify all members with PENDING or APPROVED participation in any shift
                    $cancelShifts = dbFetchAll("SELECT id FROM shifts WHERE mission_id = ?", [$id]);
                    $cancelShiftIds = array_column($cancelShifts, 'id');
                    $notifiedCancel = [];
                    if (!empty($cancelShiftIds)) {
                        $ph = implode(',', array_fill(0, count($cancelShiftIds), '?'));
                        $cancelParticipants = dbFetchAll(
                            "SELECT DISTINCT pr.member_id, u.name, u.email
                             FROM participation_requests pr
                             JOIN users u ON pr.member_id = u.id
                             WHERE pr.shift_id IN ($ph) AND pr.status IN (?,?)",
                            array_merge($cancelShiftIds, [PARTICIPATION_PENDING, PARTICIPATION_APPROVED])
                        );
                        
                        $userIds = array_column($cancelParticipants, 'member_id');
                        if (!empty($userIds)) {
                            sendBulkNotifications(
                                $userIds,
                                _t('Ride Canceled: ', 'Ακύρωση Δράσης: ') . $mission['title'],
                                _t('The ride has been canceled' . ($reason ? '. Reason: ' . $reason : '') . '. Your requests were automatically canceled.', 'Η δράση ακυρώθηκε' . ($reason ? '. Λόγος: ' . $reason : '') . '. Οι αιτήσεις σας ακυρώθηκαν αυτόματα.'),
                                'info', '', 'mission-view.php?id=' . $id
                            );
                        }
                        
                        foreach ($cancelParticipants as $cp) {
                            if (in_array($cp['member_id'], $notifiedCancel)) continue;
                            $notifiedCancel[] = $cp['member_id'];
                            // Email
                            if (!empty($cp['email'])) {
                                sendNotificationEmail('mission_canceled', $cp['email'], [
                                    'user_name'     => $cp['name'],
                                    'mission_title' => $mission['title'],
                                    'reason'        => $reason ?: _t('No reason provided.', 'Δεν δόθηκε αιτιολογία.'),
                                ]);
                            }
                        }
                    }
                    
                    db()->commit();
                    
                    $msg = _t('Ride canceled.', 'Η δράση ακυρώθηκε.');
                    if (!empty($notifiedCancel)) {
                        $msg .= ' ' . _t(count($notifiedCancel) . ' members notified.', 'Ειδοποιήθηκαν ' . count($notifiedCancel) . ' μέλη.');
                    }
                    setFlash('success', $msg);
                } catch (Exception $e) {
                    db()->rollBack();
                    setFlash('error', _t('Error canceling ride.', 'Σφάλμα κατά την ακύρωση της δράσης.'));
                }
                redirect('missions.php');
            }
            break;
            
        case 'delete':
            if ($canManageMissions) {
                // Get all shifts for this mission
                $missionShifts = dbFetchAll("SELECT id FROM shifts WHERE mission_id = ?", [$id]);
                $shiftIds = array_column($missionShifts, 'id');
                $notifiedUsers = [];

                db()->beginTransaction();
                try {
                    if (!empty($shiftIds)) {
                        // Get all affected participants (PENDING or APPROVED)
                        $placeholders = implode(',', array_fill(0, count($shiftIds), '?'));
                        $affectedParticipants = dbFetchAll(
                            "SELECT DISTINCT pr.member_id, u.name, u.email
                             FROM participation_requests pr 
                             JOIN users u ON pr.member_id = u.id 
                             WHERE pr.shift_id IN ($placeholders) AND pr.status IN (?,?)",
                            array_merge($shiftIds, [PARTICIPATION_PENDING, PARTICIPATION_APPROVED])
                        );
                        
                        // Bulk in-app notification
                        $notifiedUsers = array_column($affectedParticipants, 'member_id');
                        if (!empty($notifiedUsers)) {
                            sendBulkNotifications(
                                $notifiedUsers,
                                _t('Ride Deleted: ', 'Διαγραφή Δράσης: ') . $mission['title'],
                                _t('The ride "' . $mission['title'] . '" was deleted. All your requests were automatically canceled.', 'Η δράση "' . $mission['title'] . '" διαγράφηκε. Όλες οι αιτήσεις σας ακυρώθηκαν αυτόματα.')
                            );
                        }
                        
                        // Email each affected member
                        foreach ($affectedParticipants as $participant) {
                            if (!empty($participant['email'])) {
                                sendNotificationEmail('mission_canceled', $participant['email'], [
                                    'user_name'     => $participant['name'],
                                    'mission_title' => $mission['title'],
                                    'reason'        => _t('The ride was deleted by an administrator.', 'Η δράση διαγράφηκε από διαχειριστή.'),
                                ]);
                            }
                        }
                        
                        // Delete participation requests
                        dbExecute("DELETE FROM participation_requests WHERE shift_id IN ($placeholders)", $shiftIds);
                        
                        // Delete shifts
                        dbExecute("DELETE FROM shifts WHERE mission_id = ?", [$id]);
                    }
                    
                    // Soft delete mission
                    dbExecute("UPDATE missions SET deleted_at = NOW(), updated_at = NOW() WHERE id = ?", [$id]);
                    logAudit('delete', 'missions', $id, 'Notified ' . count($notifiedUsers) . ' members');
                    
                    db()->commit();
                    
                    $msg = _t('Ride deleted.', 'Η δράση διαγράφηκε.');
                    if (!empty($notifiedUsers)) {
                        $msg .= ' ' . _t(count($notifiedUsers) . ' members notified.', 'Ειδοποιήθηκαν ' . count($notifiedUsers) . ' μέλη.');
                    }
                    setFlash('success', $msg);
                } catch (Exception $e) {
                    db()->rollBack();
                    setFlash('error', _t('Error deleting ride.', 'Σφάλμα κατά τη διαγραφή της δράσης.'));
                }
                redirect('missions.php');
            }
            break;
            
        case 'apply':
            $shiftId = post('shift_id');
            $memberNotes = post('member_notes');
            // Block member apply if mission has expired
            $missionExpired = in_array($mission['status'], [STATUS_OPEN, STATUS_CLOSED]) && strtotime($mission['end_datetime']) < time();
            if ($missionExpired && !$canManageMissions) {
                setFlash('error', _t('The ride is still open, but the scheduled time has passed. You cannot submit a request.', 'Η δράση είναι ακόμα ανοιχτή αλλά ο χρόνος διεξαγωγής έχει παρέλθει. Δεν μπορείτε να υποβάλετε αίτηση.'));
                redirect('mission-view.php?id=' . $id);
            }
            if ($shiftId && !$canManageMissions) {
                // Check if already applied
                $existing = dbFetchValue(
                    "SELECT COUNT(*) FROM participation_requests WHERE member_id = ? AND shift_id = ?",
                    [$user['id'], $shiftId]
                );
                
                if (!$existing) {
                    dbInsert(
                        "INSERT INTO participation_requests (member_id, shift_id, status, notes, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())",
                        [$user['id'], $shiftId, PARTICIPATION_PENDING, $memberNotes ?: null]
                    );
                    logAudit('apply', 'participation_requests', null, null, ['shift_id' => $shiftId]);
                    setFlash('success', _t('Your request has been submitted.', 'Η αίτησή σας υποβλήθηκε.'));
                } else {
                    setFlash('error', _t('You have already submitted a request for this participation round.', 'Έχετε ήδη υποβάλει αίτηση για αυτόν τον Κύκλο Συμμετοχών.'));
                }
                redirect('mission-view.php?id=' . $id);
            }
            break;
            
        case 'manual_add_member':
            if ($canManageMissions && $mission['status'] !== STATUS_COMPLETED) {
                $shiftIds = post('shift_ids', []); // Array of shift IDs
                $memberId = post('member_id');
                $adminNotes = post('admin_notes');
                
                if (!empty($shiftIds) && $memberId) {
                    $addedCount = 0;
                    $skippedCount = 0;
                    
                    // Get member info once
                    $member = dbFetchOne("SELECT name, email FROM users WHERE id = ?", [$memberId]);
                    
                    foreach ($shiftIds as $shiftId) {
                        // Check if already has an active (PENDING/APPROVED) participation
                        $existingPr = dbFetchOne(
                            "SELECT id, status FROM participation_requests WHERE member_id = ? AND shift_id = ?",
                            [$memberId, $shiftId]
                        );
                        
                        if ($existingPr && in_array($existingPr['status'], [PARTICIPATION_PENDING, PARTICIPATION_APPROVED])) {
                            // Already active — skip
                            $skippedCount++;
                        } else {
                            if ($existingPr) {
                                // Reactivate existing rejected/canceled record
                                dbExecute(
                                    "UPDATE participation_requests 
                                     SET status = ?, rejection_reason = NULL, admin_notes = ?, 
                                         decided_by = ?, decided_at = NOW(), updated_at = NOW() 
                                     WHERE id = ?",
                                    [PARTICIPATION_APPROVED, $adminNotes, $user['id'], $existingPr['id']]
                                );
                                $prId = $existingPr['id'];
                            } else {
                                // Insert new record
                                $prId = dbInsert(
                                    "INSERT INTO participation_requests 
                                     (member_id, shift_id, status, admin_notes, decided_by, decided_at, created_at, updated_at) 
                                     VALUES (?, ?, ?, ?, ?, NOW(), NOW(), NOW())",
                                    [$memberId, $shiftId, PARTICIPATION_APPROVED, $adminNotes, $user['id']]
                                );
                            }
                            
                            // Get shift info with mission details
                            $shift = dbFetchOne(
                                "SELECT s.*, m.title as mission_title, m.location 
                                 FROM shifts s 
                                 JOIN missions m ON s.mission_id = m.id 
                                 WHERE s.id = ?",
                                [$shiftId]
                            );
                            
                            // Send notification email
                            if ($member && !empty($member['email']) && isNotificationEnabled('admin_added_member')) {
                                $gcalLink = buildGcalLink($shift['mission_title'], $shift['start_time'], $shift['end_time'], $shift['location'] ?: '');
                                sendNotificationEmail(
                                    'admin_added_member',
                                    $member['email'],
                                    [
                                        'user_name'     => $member['name'],
                                        'mission_title' => $shift['mission_title'],
                                        'shift_date'    => formatDateTime($shift['start_time'], 'd/m/Y'),
                                        'shift_time'    => formatDateTime($shift['start_time'], 'H:i') . ' - ' . formatDateTime($shift['end_time'], 'H:i'),
                                        'location'      => $shift['location'] ?: _t('TBA', 'Θα ανακοινωθεί'),
                                        'admin_notes'   => $adminNotes ?: _t('You were added by an administrator.', 'Προστεθήκατε από τον διαχειριστή.'),
                                        'gcal_link'     => $gcalLink,
                                    ]
                                );
                            }
                            
                            // Send in-app notification
                            sendNotification(
                                $memberId,
                                _t('Added to Participation Round', 'Τοποθετήθηκατε σε Κύκλο Συμμετοχών'),
                                _t('An administrator added you to participation round: ', 'Ο διαχειριστής σας τοποθέτησε στον Κύκλο Συμμετοχών: ') . $shift['mission_title'] . ' - ' . formatDateTime($shift['start_time']),
                                'info', '', 'my-participations.php'
                            );

                            logAudit('manual_add_member', 'participation_requests', $prId);
                            $addedCount++;
                        }
                    }

                    $message = '';
                    if ($addedCount > 0) {
                        $message = _t("Member added to {$addedCount} participation round(s).", "Το μέλος προστέθηκε σε {$addedCount} Κύκλο/ους Συμμετοχών.");
                    }
                    if ($skippedCount > 0) {
                        $message .= ' ' . _t("{$skippedCount} participation round(s) skipped (already participating).", "{$skippedCount} Κύκλος/οι Συμμετοχών παραλείφθηκαν (ήδη συμμετέχει).");
                    }
                    
                    setFlash($addedCount > 0 ? 'success' : 'warning', $message);
                }
                redirect('mission-view.php?id=' . $id);
            }
            break;

        case 'generate_replay_share':
            if ($canManageMissions && $mission['status'] === STATUS_COMPLETED) {
                $shareToken = bin2hex(random_bytes(32));
                dbExecute("UPDATE missions SET replay_share_token = ? WHERE id = ?", [$shareToken, $id]);
                logAudit('generate_replay_share_link', 'missions', $id);
                setFlash('success', _t('Public share link created.', 'Δημιουργήθηκε δημόσιο link κοινοποίησης.'));
            }
            redirect('mission-view.php?id=' . $id);
            break;

        case 'revoke_replay_share':
            if ($canManageMissions) {
                dbExecute("UPDATE missions SET replay_share_token = NULL WHERE id = ?", [$id]);
                logAudit('revoke_replay_share_link', 'missions', $id);
                setFlash('success', _t('Public link revoked.', 'Το δημόσιο link ανακλήθηκε.'));
            }
            redirect('mission-view.php?id=' . $id);
            break;

        case 'enable_guest_join':
            if (($canManageMissions || $isResponsible) && empty($mission['guest_join_token'])) {
                dbExecute("UPDATE missions SET guest_join_token = ?, updated_at = NOW() WHERE id = ?", [bin2hex(random_bytes(32)), $id]);
                logAudit('enable_guest_join', 'missions', $id);
                setFlash('success', _t('Guest join link enabled.', 'Ο σύνδεσμος συμμετοχής φίλου ενεργοποιήθηκε.'));
            }
            redirect('mission-view.php?id=' . $id . '#guests');
            break;

        case 'regenerate_guest_join':
            if ($canManageMissions || $isResponsible) {
                dbExecute("UPDATE missions SET guest_join_token = ?, updated_at = NOW() WHERE id = ?", [bin2hex(random_bytes(32)), $id]);
                logAudit('regenerate_guest_join', 'missions', $id);
                setFlash('success', _t('New link generated — the old one no longer works.', 'Δημιουργήθηκε νέος σύνδεσμος — ο παλιός δεν λειτουργεί πια.'));
            }
            redirect('mission-view.php?id=' . $id . '#guests');
            break;

        case 'disable_guest_join':
            if ($canManageMissions || $isResponsible) {
                dbExecute("UPDATE missions SET guest_join_token = NULL, updated_at = NOW() WHERE id = ?", [$id]);
                logAudit('disable_guest_join', 'missions', $id);
                setFlash('success', _t('Guest join link disabled.', 'Ο σύνδεσμος συμμετοχής φίλου απενεργοποιήθηκε.'));
            }
            redirect('mission-view.php?id=' . $id . '#guests');
            break;

        case 'remove_guest':
            if ($canManageMissions || $isResponsible) {
                $guestId = (int) post('guest_id');
                $affected = dbExecute(
                    "UPDATE users SET is_active = 0, updated_at = NOW() WHERE id = ? AND guest_mission_id = ? AND is_guest = 1",
                    [$guestId, $id]
                );
                if ($affected) {
                    logAudit('remove_guest', 'users', $guestId);
                    setFlash('success', _t('Guest removed from the ride.', 'Ο φίλος αφαιρέθηκε από τη δράση.'));
                }
            }
            redirect('mission-view.php?id=' . $id . '#guests');
            break;
    }
}

// Detect overdue mission (past end date but not closed/completed/canceled)
$isOverdue = in_array($mission['status'], [STATUS_OPEN, STATUS_CLOSED]) 
    && strtotime($mission['end_datetime']) < time();

include __DIR__ . '/includes/header.php';
?>

<?php include __DIR__ . '/includes/features/missions/templates/mission-header.php'; ?>

<?php if ($isOverdue && !$canManageMissions): ?>
<div class="alert alert-warning d-flex align-items-center gap-2 mb-4">
    <i class="bi bi-clock-history fs-4 text-warning"></i>
    <div>
        <?= _t('The ride is still open, but <strong>the scheduled time has passed</strong>. You cannot submit a participation request.', 'Η αποστολή είναι ακόμα ανοιχτή αλλά <strong>ο χρόνος διεξαγωγής έχει παρέλθει</strong>. Δεν μπορείτε να υποβάλετε αίτηση συμμετοχής.') ?>
    </div>
</div>
<?php endif; ?>

<?php if ($isOverdue && $canManageMissions):
    $elapsed = time() - strtotime($mission['end_datetime']);
    $days = floor($elapsed / 86400);
    $hours = floor(($elapsed % 86400) / 3600);
    $elapsedText = '';
    if ($days > 0) $elapsedText .= _t($days . ' day' . ($days == 1 ? '' : 's'), $days . ' μέρ' . ($days == 1 ? 'α' : 'ες'));
    if ($hours > 0) $elapsedText .= ($days > 0 ? _t(' and ', ' και ') : '') . _t($hours . ' hour' . ($hours == 1 ? '' : 's'), $hours . ' ώρ' . ($hours == 1 ? 'α' : 'ες'));
    if (!$elapsedText) $elapsedText = _t('Just now', 'Μόλις τώρα');
?>
<div class="alert alert-danger d-flex align-items-center gap-2 mb-4 shadow-sm border-danger" style="border-left: 5px solid #dc3545 !important;">
    <i class="bi bi-exclamation-triangle-fill fs-4 text-danger"></i>
    <div>
        <strong><?= _t('The ride has expired!', 'Η αποστολή έχει λήξει!') ?></strong>
        <?= _t('The end date (' . formatDateTime($mission['end_datetime']) . ') has passed — <strong class="text-danger">' . h($elapsedText) . ' ago</strong>.', 'Η ημερομηνία λήξης (' . formatDateTime($mission['end_datetime']) . ') έχει παρέλθει — <strong class="text-danger">πριν ' . h($elapsedText) . '</strong>.') ?>
        <?php if ($mission['status'] === STATUS_OPEN): ?>
            <?= _t('Please <strong>close</strong> the ride and then <strong>complete</strong> it.', 'Παρακαλώ <strong>κλείστε</strong> την αποστολή και στη συνέχεια <strong>ολοκληρώστε</strong> την.') ?>
        <?php else: ?>
            <?= _t('Please <strong>complete</strong> the ride.', 'Παρακαλώ <strong>ολοκληρώστε</strong> την αποστολή.') ?>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($mission['status'] === STATUS_COMPLETED && $canManageMissions): ?>
<div class="alert alert-info d-flex align-items-center gap-2 mb-4">
    <i class="bi bi-lock-fill fs-5"></i>
    <div>
        <strong><?= _t('The ride is completed.', 'Η αποστολή είναι ολοκληρωμένη.') ?></strong>
        <?= _t('You cannot add members or change attendance. Change the status to "Closed" to make changes.', 'Δεν μπορείτε να προσθέσετε μέλη ή να αλλάξετε παρουσίες. Αλλάξτε την κατάσταση σε «Κλειστή» για αλλαγές.') ?>
    </div>
</div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-8">
        <!-- Mission Details -->
        <?php
        $startDt = new DateTime($mission['start_datetime']);
        $endDt   = new DateTime($mission['end_datetime']);
        $diff    = $startDt->diff($endDt);
        $totalHours = round(($diff->days * 24) + $diff->h + ($diff->i / 60), 1);
        ?>
        <div class="card mb-4" style="border:2px solid #0d6efd;border-radius:10px;overflow:hidden">
            <div class="card-header d-flex justify-content-between align-items-center py-2" style="background:linear-gradient(135deg,#dbeafe 0%,#eff6ff 100%);border-bottom:2px solid #0d6efd">
                <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-info-circle-fill me-2 text-primary"></i><?= _t('Details', 'Λεπτομέρειες') ?></h6>
                <?= statusBadge($mission['status']) ?>
            </div>
            <div class="card-body py-3 px-3">

                <?php if ($mission['status'] === STATUS_CANCELED && $mission['cancellation_reason']): ?>
                    <div class="alert alert-danger py-2 mb-3">
                        <i class="bi bi-x-circle-fill me-1"></i>
                        <strong><?= _t('Cancellation Reason:', 'Λόγος Ακύρωσης:') ?></strong> <?= h($mission['cancellation_reason']) ?>
                    </div>
                <?php endif; ?>

                <?php if ($mission['description']): ?>
                    <div class="mb-3 p-2 rounded-2 text-dark" style="background:#f0f6ff;border:1px solid #bfdbfe;font-size:.93rem">
                        <?= nl2br(h($mission['description'])) ?>
                    </div>
                <?php endif; ?>

                <!-- Info grid -->
                <div class="row g-2 mb-3">
                    <!-- Location -->
                    <div class="col-sm-6">
                        <div class="d-flex align-items-start gap-2 p-2 rounded-2 h-100" style="background:#f8faff;border:1px solid #dbeafe">
                            <div class="text-primary mt-1" style="font-size:1.1rem"><i class="bi bi-geo-alt-fill"></i></div>
                            <div>
                                <div class="text-muted small fw-semibold text-uppercase" style="letter-spacing:.05em;font-size:.72rem"><?= _t('Location', 'Τοποθεσία') ?></div>
                                <div class="fw-semibold text-dark" style="font-size:.9rem"><?= h($mission['location']) ?></div>
                                <?php if ($mission['location_details']): ?>
                                    <div class="text-muted" style="font-size:.8rem"><?= h($mission['location_details']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($mission['maps_link']) || (!empty($mission['latitude']) && !empty($mission['longitude']))): ?>
                                    <?php $mapsUrl = !empty($mission['maps_link']) ? $mission['maps_link'] : 'https://www.google.com/maps?q=' . urlencode($mission['latitude'] . ',' . $mission['longitude']); ?>
                                    <a href="<?= h($mapsUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary btn-sm mt-1 py-0 px-2" style="font-size:.75rem">
                                        <i class="bi bi-map me-1"></i><?= _t('Map', 'Χάρτης') ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <!-- Type -->
                    <div class="col-sm-6">
                        <div class="d-flex align-items-start gap-2 p-2 rounded-2 h-100" style="background:#f8faff;border:1px solid #dbeafe">
                            <div class="text-primary mt-1" style="font-size:1.1rem"><i class="bi bi-tag-fill"></i></div>
                            <div>
                                <div class="text-muted small fw-semibold text-uppercase" style="letter-spacing:.05em;font-size:.72rem"><?= _t('Type', 'Τύπος') ?></div>
                                <div class="fw-semibold text-dark" style="font-size:.9rem"><?= h(!empty($mission['type_name']) ? localizeSeed($mission['type_name']) : (!empty($mission['type']) ? localizeSeed($mission['type']) : _t('Unknown', 'Άγνωστος'))) ?></div>
                            </div>
                        </div>
                    </div>
                    <!-- Creator -->
                    <div class="col-sm-6">
                        <div class="d-flex align-items-start gap-2 p-2 rounded-2 h-100" style="background:#f8faff;border:1px solid #dbeafe">
                            <div class="text-primary mt-1" style="font-size:1.1rem"><i class="bi bi-person-fill"></i></div>
                            <div>
                                <div class="text-muted small fw-semibold text-uppercase" style="letter-spacing:.05em;font-size:.72rem"><?= _t('Creator', 'Δημιουργός') ?></div>
                                <div class="fw-semibold text-dark" style="font-size:.9rem"><?= h($mission['creator_name'] ?? '-') ?></div>
                            </div>
                        </div>
                    </div>
                    <!-- Start datetime -->
                    <div class="col-sm-6">
                        <div class="d-flex align-items-start gap-2 p-2 rounded-2 h-100" style="background:#f0fdf4;border:1px solid #bbf7d0">
                            <div class="text-success mt-1" style="font-size:1.1rem"><i class="bi bi-calendar-event-fill"></i></div>
                            <div>
                                <div class="text-muted small fw-semibold text-uppercase" style="letter-spacing:.05em;font-size:.72rem"><?= _t('Start', 'Έναρξη') ?></div>
                                <div class="fw-semibold text-dark" style="font-size:.9rem"><?= formatDateGreek($mission['start_datetime']) ?></div>
                                <div class="text-success fw-bold" style="font-size:.9rem"><?= formatDateTime($mission['start_datetime'], 'H:i') ?></div>
                            </div>
                        </div>
                    </div>
                    <!-- End datetime -->
                    <div class="col-sm-6">
                        <div class="d-flex align-items-start gap-2 p-2 rounded-2 h-100" style="background:#fff7ed;border:1px solid #fed7aa">
                            <div class="text-warning mt-1" style="font-size:1.1rem"><i class="bi bi-calendar-check-fill"></i></div>
                            <div>
                                <div class="text-muted small fw-semibold text-uppercase" style="letter-spacing:.05em;font-size:.72rem"><?= _t('End', 'Λήξη') ?></div>
                                <div class="fw-semibold text-dark" style="font-size:.9rem"><?= formatDateGreek($mission['end_datetime']) ?></div>
                                <div class="fw-bold" style="font-size:.9rem;color:#d97706"><?= formatDateTime($mission['end_datetime'], 'H:i') ?></div>
                            </div>
                        </div>
                    </div>
                    <?php if ($mission['responsible_user_id']): ?>
                    <!-- Responsible -->
                    <div class="col-sm-6">
                        <div class="d-flex align-items-start gap-2 p-2 rounded-2 h-100" style="background:#fefce8;border:1px solid #fde68a">
                            <div class="mt-1" style="font-size:1.1rem;color:#d97706"><i class="bi bi-star-fill"></i></div>
                            <div>
                                <div class="text-muted small fw-semibold text-uppercase" style="letter-spacing:.05em;font-size:.72rem"><?= _t('Leader', 'Υπεύθυνος') ?></div>
                                <span class="badge bg-warning text-dark mt-1"><?= h($mission['responsible_name']) ?></span>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Hours banner -->
                <div class="d-flex align-items-center justify-content-center gap-2 rounded-2 py-2 px-3" style="background:linear-gradient(90deg,#0d6efd18 0%,#0d6efd0a 100%);border:1.5px solid #bfdbfe">
                    <i class="bi bi-clock-fill text-primary" style="font-size:1.1rem"></i>
                    <span class="fw-bold text-primary" style="font-size:1rem"><?= _t('Ride Duration:', 'Διάρκεια Δράσης:') ?></span>
                    <span class="badge bg-primary px-3 py-2" style="font-size:.95rem"><?= $totalHours ?> <?= _t('hours', 'ώρες') ?></span>
                </div>

                <?php if ($mission['requirements']): ?>
                    <div class="mt-3">
                        <div class="text-muted small fw-semibold mb-1 text-uppercase" style="letter-spacing:.05em"><i class="bi bi-list-check me-1"></i><?= _t('Requirements', 'Απαιτήσεις') ?></div>
                        <div class="p-2 rounded-2 text-dark" style="background:#f8faff;border:1px solid #dbeafe;font-size:.93rem">
                            <?= nl2br(h($mission['requirements'])) ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($mission['notes']): ?>
                    <div class="mt-3">
                        <div class="text-muted small fw-semibold mb-1 text-uppercase" style="letter-spacing:.05em"><i class="bi bi-sticky-fill me-1"></i><?= _t('Notes', 'Σημειώσεις') ?></div>
                        <div class="p-2 rounded-2 text-dark" style="background:#fffdf0;border-left:3px solid #fbbf24;font-size:.93rem">
                            <?= nl2br(h($mission['notes'])) ?>
                        </div>
                    </div>
                <?php endif; ?>

            </div>
        </div>

        <?php if ($hasSingleMissionMap): ?>
        <!-- Mission Location Map -->
        <div class="card mb-4">
            <div class="card-header py-2 bg-light d-flex justify-content-between align-items-center">
                <h6 class="mb-0"><i class="bi bi-map me-1 text-primary"></i><?= !empty($routePoints) ? _t('Route Map', 'Χάρτης Διαδρομής') : _t('Location Map', 'Χάρτης Τοποθεσίας') ?></h6>
                <?php $mapsUrl = !empty($mission['maps_link']) ? $mission['maps_link'] : (!empty($mission['latitude']) && !empty($mission['longitude']) ? 'https://www.google.com/maps?q=' . urlencode($mission['latitude'] . ',' . $mission['longitude']) : ''); ?>
                <div class="d-flex gap-1">
                <?php if ($googleDirectionsUrl && count($routePoints) >= 2): ?>
                <a href="<?= h($googleDirectionsUrl) ?>"
                   target="_blank" rel="noopener noreferrer"
                   class="btn btn-primary btn-sm py-0 px-2" style="font-size:.75rem">
                    <i class="bi bi-sign-turn-right me-1"></i><?= _t('Navigation', 'Πλοήγηση') ?>
                </a>
                <?php endif; ?>
                <?php if ($mapsUrl): ?>
                <a href="<?= h($mapsUrl) ?>"
                   target="_blank" rel="noopener noreferrer"
                   class="btn btn-outline-primary btn-sm py-0 px-2" style="font-size:.75rem">
                    <i class="bi bi-box-arrow-up-right me-1"></i>Google Maps
                </a>
                <?php endif; ?>
                </div>
            </div>
            <div class="card-body p-0">
                <div id="missionMap" style="height:360px;border-radius:0 0 .375rem .375rem;"></div>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!$isMultiDayMission && !empty($routePoints)): ?>
        <div class="card mb-4">
            <div class="card-header py-2 bg-light d-flex justify-content-between align-items-center">
                <h6 class="mb-0"><i class="bi bi-clock-history me-1 text-primary"></i><?= _t('Route Schedule', 'Χρονοδιάγραμμα Διαδρομής') ?></h6>
                <?php if ($googleDirectionsUrl && count($routePoints) >= 2): ?>
                <a href="<?= h($googleDirectionsUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size:.75rem">
                    <i class="bi bi-phone me-1"></i><?= _t('Open on mobile', 'Άνοιγμα στο κινητό') ?>
                </a>
                <?php endif; ?>
            </div>
            <div class="card-body py-2 border-bottom">
                <div class="d-flex flex-wrap gap-2 small">
                    <span class="badge bg-light text-dark border"><i class="bi bi-signpost-2 me-1"></i><?= h($routeMetrics['distance_label']) ?></span>
                    <span class="badge bg-light text-dark border"><i class="bi bi-stopwatch me-1"></i><?= _t('Riding', 'Οδήγηση') ?> <?= h($routeMetrics['moving_label']) ?></span>
                    <span class="badge bg-warning text-dark"><i class="bi bi-cup-hot me-1"></i><?= _t('Stops', 'Στάσεις') ?> <?= h($routeMetrics['stop_label']) ?></span>
                    <span class="badge bg-primary"><i class="bi bi-clock-history me-1"></i><?= _t('Total', 'Σύνολο') ?> <?= h($routeMetrics['total_label']) ?></span>
                    <?php if (($routeMetrics['provider'] ?? '') === 'google'): ?>
                    <span class="text-success align-self-center"><i class="bi bi-google me-1"></i><?= _t('Route via Google.', 'Διαδρομή μέσω Google.') ?></span>
                    <?php else: ?>
                    <span class="text-muted align-self-center"><?= _t('Straight-line estimate.', 'Εκτίμηση σε ευθεία γραμμή.') ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="list-group list-group-flush">
                <?php foreach (rideItineraryStops($routePoints) as $idx => $point): ?>
                <div class="list-group-item">
                    <div class="d-flex gap-2">
                        <span class="badge bg-primary rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width:28px;height:28px;"><?= $idx + 1 ?></span>
                        <div class="flex-grow-1">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <strong><?= h($point['title'] ?: _t('Stop ', 'Σημείο ') . ($idx + 1)) ?></strong>
                                <?php if ($point['scheduled_time']): ?>
                                    <span class="badge bg-light text-dark border"><i class="bi bi-clock me-1"></i><?= h($point['scheduled_time']) ?></span>
                                <?php endif; ?>
                                <?php if ($point['stop_minutes'] > 0): ?>
                                    <span class="badge bg-warning text-dark"><i class="bi bi-cup-hot me-1"></i><?= _t('Stop', 'Στάση') ?> <?= (int)$point['stop_minutes'] ?>'</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($point['notes']): ?>
                                <div class="text-muted small mt-1"><?= nl2br(h($point['notes'])) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($isMultiDayMission): ?>
        <div class="card mb-4">
            <div class="card-header py-2 bg-light">
                <h6 class="mb-0"><i class="bi bi-calendar-range me-1 text-primary"></i><?= _t('Daily Schedule', 'Ημερήσιο Πρόγραμμα') ?></h6>
            </div>
            <ul class="nav nav-pills p-2 border-bottom" id="missionDayViewTabs">
                <?php foreach ($missionDays as $i => $day): ?>
                <li class="nav-item">
                    <a href="#" class="nav-link py-1 px-2<?= $i === 0 ? ' active' : '' ?>" data-day-number="<?= (int)$day['day_number'] ?>">
                        <?= h($day['title'] ?: _t('Day ', 'Μέρα ') . (int)$day['day_number']) ?> · <?= h(date('d/m', strtotime($day['day_date']))) ?>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
            <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center small">
                <span id="dayViewDate" class="text-muted"></span>
                <div class="d-flex gap-2">
                    <button type="button" id="dayViewReplayBtn" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size:.75rem;display:none;"
                            data-bs-toggle="modal" data-bs-target="#dayReplayModal">
                        <i class="bi bi-film me-1"></i>Actual Replay
                    </button>
                    <a href="#" id="dayViewNavBtn" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size:.75rem;display:none;">
                        <i class="bi bi-sign-turn-right me-1"></i><?= _t('Navigation', 'Πλοήγηση') ?>
                    </a>
                </div>
            </div>
            <div id="dayViewOvernight" class="px-3 py-2 border-bottom small bg-light" style="display:none;">
                <i class="bi bi-moon-stars me-1"></i><span id="dayViewOvernightText"></span>
            </div>
            <div id="dayViewMap" style="height:320px;"></div>
            <div class="p-2 border-bottom d-flex flex-wrap gap-2 small" id="dayViewMetrics"></div>
            <div class="list-group list-group-flush" id="dayViewTimeline"></div>
        </div>
        <?php endif; ?>

        <?php if (($canManageMissions || $isResponsible) && $gpsFeatureEnabled): ?>
        <div class="card mb-4" id="gps-participants-panel">
            <div class="card-header py-2 bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h6 class="mb-0"><i class="bi bi-broadcast-pin me-1 text-primary"></i><?= _t('Live GPS Participants (Admin Switch)', 'Διαχείριση Live GPS Συμμετεχόντων') ?></h6>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="badge bg-info text-dark" id="missionGpsQuotaBadge">
                        <?= _t('Active GPS Slots:', 'Θέσεις Live GPS:') ?>
                        <strong><span id="gpsUsedCount"><?= (int)$gpsQuota['used_total'] ?></span><?= $gpsQuota['limit'] > 0 ? '/' . (int)$gpsQuota['limit'] : '' ?></strong>
                    </span>
                    <?php if ($gpsQuota['used_other_missions'] > 0): ?>
                        <span class="badge bg-warning text-dark">
                            +<?= (int)$gpsQuota['used_other_missions'] ?> <?= _t('in other same-day rides', 'σε άλλες σημερινές δράσεις') ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-body py-2 px-3">
                <?php if (empty($gpsParticipantsList)): ?>
                    <p class="text-muted small mb-0"><?= _t('No approved participants yet. Approve participants in the rounds below to assign Live GPS.', 'Δεν υπάρχουν εγκεκριμένοι συμμετέχοντες ακόμη. Εγκρίνετε συμμετοχές παρακάτω για να ενεργοποιήσετε Live GPS.') ?></p>
                <?php else: ?>
                    <div class="text-muted small mb-2">
                        <?= _t('Only the Captain and participants with GPS enabled below can access the Live Map once the ride starts. Readiness checks measure only GPS-enabled riders.', 'Μόνο ο Αρχηγός/Captain και οι συμμετέχοντες με ενεργό switch παρακάτω μπαίνουν στο Live Map όταν ξεκινήσει η διαδρομή. Όλοι οι έλεγχοι ετοιμότητας μετρούν μόνο τους ενεργοποιημένους.') ?>
                    </div>
                    <div class="list-group list-group-flush">
                        <?php foreach ($gpsParticipantsList as $gp):
                            $isGpsOn = !empty($gp['gps_enabled']);
                            $isGpsBlocked = !$isGpsOn && $gpsQuota['limit'] > 0 && $gpsQuota['remaining'] === 0;
                        ?>
                        <div class="list-group-item px-0 py-2 d-flex justify-content-between align-items-center gap-2">
                            <div>
                                <span class="fw-semibold"><?= h($gp['name']) ?></span>
                                <?php if (!empty($gp['phone'])): ?>
                                    <small class="text-muted ms-2"><?= h($gp['phone']) ?></small>
                                <?php endif; ?>
                                <?php if (empty($gp['is_active'])): ?>
                                    <span class="badge bg-secondary ms-1"><?= _t('Inactive', 'Ανενεργός') ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input mission-gps-switch"
                                       type="checkbox"
                                       role="switch"
                                       id="missionGpsSwitch-<?= (int)$gp['participation_id'] ?>"
                                       data-participation-id="<?= (int)$gp['participation_id'] ?>"
                                       data-inactive="<?= empty($gp['is_active']) ? '1' : '0' ?>"
                                       <?= $isGpsOn ? 'checked' : '' ?>
                                       <?= ($isGpsBlocked || empty($gp['is_active'])) ? 'disabled' : '' ?>>
                                <label class="form-check-label small fw-semibold <?= $isGpsOn ? 'text-primary' : 'text-muted' ?>" for="missionGpsSwitch-<?= (int)$gp['participation_id'] ?>">
                                    <?= $isGpsOn ? 'GPS ON' : 'GPS OFF' ?>
                                </label>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($canViewRideEvents): ?>
        <div class="card mb-4" id="ride-events-panel">
            <div class="card-header py-2 bg-light d-flex justify-content-between align-items-center">
                <h6 class="mb-0"><i class="bi bi-activity me-1 text-primary"></i><?= _t('Ride Events', 'Συμβάντα Διαδρομής') ?></h6>
                <div class="d-flex align-items-center gap-2">
                    <?php if ($activeRideEventCount > 0): ?>
                        <span class="badge bg-danger"><?= $activeRideEventCount ?> <?= _t('active', 'ενεργά') ?></span>
                    <?php endif; ?>
                    <a href="ride-mode.php?mission_id=<?= (int)$mission['id'] ?>" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size:.75rem">
                        <i class="bi bi-broadcast-pin me-1"></i>Ride Control
                    </a>
                </div>
            </div>
            <?php if (empty($rideEvents)): ?>
                <div class="card-body text-muted small">
                    <?= _t('No ride events have been recorded.', 'Δεν έχουν καταγραφεί συμβάντα διαδρομής.') ?>
                </div>
            <?php else: ?>
                <?php if ($canResolveRideEvents && $activeRideEventCount > 0): ?>
                <div class="d-flex align-items-center gap-2 px-3 py-2 border-bottom bg-light" id="ride-events-bulk-bar">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" id="ride-event-select-all">
                        <label class="form-check-label small" for="ride-event-select-all"><?= _t('Select all', 'Επιλογή όλων') ?></label>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-success py-0 px-2 d-none" style="font-size:.75rem" id="ride-event-bulk-resolve-btn">
                        <i class="bi bi-check2-all me-1"></i><?= _t('Resolve selected', 'Επίλυση επιλεγμένων') ?>
                    </button>
                </div>
                <?php endif; ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($rideEvents as $event): ?>
                    <?php
                        $severity = $event['severity'] ?? 'info';
                        $dotColor = [
                            'danger' => '#dc3545',
                            'warning' => '#f59e0b',
                            'secondary' => '#64748b',
                            'info' => '#0d6efd',
                        ][$severity] ?? '#0d6efd';
                        $isResolvedEvent = !empty($event['resolved_at']);
                        $mapsEventUrl = (!empty($event['lat']) && !empty($event['lng']))
                            ? 'https://www.google.com/maps?q=' . urlencode($event['lat'] . ',' . $event['lng'])
                            : '';
                    ?>
                    <div class="list-group-item ride-event-row <?= $isResolvedEvent ? 'bg-light' : '' ?>" id="ride-event-<?= (int)$event['id'] ?>">
                        <div class="d-flex align-items-start gap-2">
                            <?php if ($canResolveRideEvents && !$isResolvedEvent): ?>
                                <input type="checkbox" class="form-check-input flex-shrink-0 mt-1 ride-event-checkbox" value="<?= (int)$event['id'] ?>">
                            <?php endif; ?>
                            <span class="d-inline-block rounded-circle flex-shrink-0 mt-1" style="width:12px;height:12px;background:<?= h($dotColor) ?>"></span>
                            <div class="flex-grow-1">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <strong><?= h($event['title']) ?></strong>
                                    <?php if ($isResolvedEvent): ?>
                                        <span class="badge bg-success"><?= _t('Resolved', 'Επιλύθηκε') ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-danger"><?= _t('Active', 'Ενεργό') ?></span>
                                    <?php endif; ?>
                                    <span class="text-muted small"><?= formatDateTime($event['created_at']) ?></span>
                                </div>
                                <?php if (!empty($event['message'])): ?>
                                    <div class="small mt-1"><?= h($event['message']) ?></div>
                                <?php endif; ?>
                                <div class="text-muted small mt-1">
                                    <?php if (!empty($event['user_name'])): ?>
                                        <span class="me-2"><i class="bi bi-person me-1"></i><?= h($event['user_name']) ?></span>
                                    <?php endif; ?>
                                    <?php if ($isResolvedEvent): ?>
                                        <span><i class="bi bi-check2-circle me-1"></i><?= _t('By', 'Από') ?> <?= h($event['resolved_by_name'] ?: '-') ?> <?= _t('at', 'στις') ?> <?= formatDateTime($event['resolved_at']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="d-flex gap-1 flex-shrink-0">
                                <?php if ($mapsEventUrl): ?>
                                    <a href="<?= h($mapsEventUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary" title="<?= _t('Location', 'Θέση') ?>">
                                        <i class="bi bi-geo-alt-fill"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if ($canResolveRideEvents && !$isResolvedEvent): ?>
                                    <button type="button" class="btn btn-sm btn-outline-success ride-resolve-btn" data-event-id="<?= (int)$event['id'] ?>" title="<?= _t('Mark handled', 'Το χειρίστηκα') ?>">
                                        <i class="bi bi-check2-circle"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($debrief): ?>
        <!-- Mission Debrief -->
        <div class="card mb-4" style="border:2px solid #198754;border-radius:10px;overflow:hidden">
            <div class="card-header d-flex justify-content-between align-items-center py-2" style="background:linear-gradient(135deg,#d1f0e0 0%,#eafaf1 100%);border-bottom:2px solid #198754">
                <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-clipboard-check-fill me-2 text-success"></i><?= _t('After-Action Debrief Report', 'Αναφορά Μετά τη Δράση (Debrief)') ?></h6>
                <span class="badge text-dark fw-normal" style="background:#b7e4c7;font-size:0.78rem"><i class="bi bi-person-fill me-1"></i><?= h($debrief['submitter_name'] ?: _t('Unknown', 'Άγνωστος')) ?></span>
            </div>
            <div class="card-body py-3 px-3">
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <div class="p-2 rounded-2 text-center" style="background:#f0fdf4;border:1px solid #bbf7d0">
                            <div class="text-muted small mb-1"><?= _t('Objectives Met', 'Επίτευξη Στόχων') ?></div>
                            <?php if ($debrief['objectives_met'] === 'YES'): ?>
                                <span class="badge bg-success px-2 py-1"><i class="bi bi-check-circle-fill me-1"></i><?= _t('Fully', 'Πλήρως') ?></span>
                            <?php elseif ($debrief['objectives_met'] === 'PARTIAL'): ?>
                                <span class="badge bg-warning text-dark px-2 py-1"><i class="bi bi-exclamation-circle-fill me-1"></i><?= _t('Partially', 'Μερικώς') ?></span>
                            <?php else: ?>
                                <span class="badge bg-danger px-2 py-1"><i class="bi bi-x-circle-fill me-1"></i><?= _t('No', 'Όχι') ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 rounded-2 text-center" style="background:#f0fdf4;border:1px solid #bbf7d0">
                            <div class="text-muted small mb-1"><?= _t('Rating', 'Αξιολόγηση') ?></div>
                            <span class="text-warning fw-bold" style="font-size:1rem;letter-spacing:1px"><?= str_repeat('★', $debrief['rating']) ?><span style="opacity:.3"><?= str_repeat('★', 5 - $debrief['rating']) ?></span></span>
                            <span class="text-muted small ms-1"><?= $debrief['rating'] ?>/5</span>
                        </div>
                    </div>
                </div>

                <div class="mb-2">
                    <div class="text-muted small fw-semibold mb-1 text-uppercase" style="letter-spacing:.05em"><i class="bi bi-text-paragraph me-1"></i><?= _t('Summary', 'Σύνοψη') ?></div>
                    <div class="p-2 rounded-2 text-dark" style="background:#f8fffe;border:1px solid #d1f0e0;font-size:.93rem">
                        <?= nl2br(h($debrief['summary'])) ?>
                    </div>
                </div>

                <?php if ($debrief['incidents']): ?>
                <div class="mb-2">
                    <div class="text-danger small fw-semibold mb-1 text-uppercase" style="letter-spacing:.05em"><i class="bi bi-exclamation-triangle-fill me-1"></i><?= _t('Incidents / Accidents', 'Συμβάντα / Ατυχήματα') ?></div>
                    <div class="p-2 rounded-2 text-dark" style="background:#fff5f5;border-left:3px solid #dc3545;font-size:.93rem">
                        <?= nl2br(h($debrief['incidents'])) ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($debrief['equipment_issues']): ?>
                <div class="mb-2">
                    <div class="small fw-semibold mb-1 text-uppercase" style="letter-spacing:.05em;color:#856404"><i class="bi bi-tools me-1"></i><?= _t('Equipment Issues', 'Προβλήματα Εξοπλισμού') ?></div>
                    <div class="p-2 rounded-2 text-dark" style="background:#fffdf0;border-left:3px solid #ffc107;font-size:.93rem">
                        <?= nl2br(h($debrief['equipment_issues'])) ?>
                    </div>
                </div>
                <?php endif; ?>

                <div class="text-muted mt-2" style="font-size:.78rem;text-align:right">
                    <i class="bi bi-clock me-1"></i><?= _t('Submitted:', 'Υποβλήθηκε:') ?> <?= formatDateTime($debrief['created_at']) ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Shifts -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-calendar3 me-1"></i><?= _t('Participation Rounds', 'Κύκλοι Συμμετοχών') ?></h5>
                <?php if ($canManageMissions && $mission['status'] !== STATUS_COMPLETED): ?>
                    <a href="shift-form.php?mission_id=<?= $mission['id'] ?>" class="btn btn-sm btn-primary">
                        <i class="bi bi-plus-lg"></i> <?= _t('New Round', 'Νέος Κύκλος Συμμετοχών') ?>
                    </a>
                <?php endif; ?>
            </div>
            <div class="card-body p-0">
                <?php if (empty($shifts)): ?>
                    <p class="text-muted text-center py-4"><?= _t('No participation rounds found.', 'Δεν υπάρχουν Κύκλοι Συμμετοχών.') ?></p>
                <?php else: ?>
                    <!-- Desktop/Tablet table view (hidden on portrait phones) -->
                    <div class="table-responsive d-none d-sm-block">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th><?= _t('Hours', 'Ώρες') ?></th>
                                    <th><?= _t('Slots', 'Θέσεις') ?></th>
                                    <th><?= _t('Status', 'Κατάσταση') ?></th>
                                    <th class="text-end"><?= _t('Actions', 'Ενέργειες') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($shifts as $shift): ?>
                                    <tr>
                                        <td>
                                            <strong><?= formatDateTime($shift['start_time'], 'd/m/Y') ?></strong><br>
                                            <small><?= formatDateTime($shift['start_time'], 'H:i') ?> - <?= formatDateTime($shift['end_time'], 'H:i') ?></small>
                                        </td>
                                        <td>
                                            <span class="badge bg-success"><?= $shift['approved_count'] ?></span>
                                            <span class="text-muted">/</span>
                                            <span class="badge bg-secondary"><?= $shift['max_members'] ?></span>
                                            <?php if ($shift['pending_count'] > 0): ?>
                                                <span class="badge bg-warning ms-1"><?= $shift['pending_count'] ?> <?= _t('pending', 'εκκρεμείς') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php
                                            $isFull = $shift['approved_count'] >= $shift['max_members'];
                                            $isPast = strtotime($shift['end_time']) < time();
                                            
                                            if ($isPast) {
                                                echo '<span class="badge bg-secondary">' . _t('Completed', 'Ολοκληρώθηκε') . '</span>';
                                            } elseif ($isFull) {
                                                echo '<span class="badge bg-danger">' . _t('Full', 'Πλήρης') . '</span>';
                                            } else {
                                                echo '<span class="badge bg-success">' . _t('Available', 'Διαθέσιμη') . '</span>';
                                            }
                                            ?>
                                        </td>
                                        <td class="text-end">
                                            <?php if (!$canManageMissions): ?>
                                                <div class="d-flex gap-1 justify-content-end flex-wrap align-items-center">
                                                    <a href="shift-view.php?id=<?= $shift['id'] ?>" class="btn btn-sm btn-outline-primary" title="<?= _t('View Round', 'Προβολή Κύκλου Συμμετοχών') ?>">
                                                        <i class="bi bi-eye"></i>
                                                    </a>
                                                    <?php if (isset($userParticipations[$shift['id']])): ?>
                                                        <?= statusBadge($userParticipations[$shift['id']]['status'], 'participation') ?>
                                                        <?php if ($userParticipations[$shift['id']]['status'] === PARTICIPATION_APPROVED && !$isPast): ?>
                                                            <a href="shift-swap.php?participation_id=<?= $userParticipations[$shift['id']]['id'] ?>"
                                                               class="btn btn-sm btn-outline-secondary" title="<?= _t('Request Replacement', 'Αίτημα Αντικατάστασης') ?>">
                                                                <i class="bi bi-arrow-left-right"></i>
                                                            </a>
                                                        <?php endif; ?>
                                                    <?php elseif (!$isPast && !$isFull && $mission['status'] === STATUS_OPEN && !$isOverdue): ?>
                                                        <button type="button" class="btn btn-sm btn-primary apply-btn" 
                                                                data-shift-id="<?= $shift['id'] ?>"
                                                                data-shift-date="<?= formatDateTime($shift['start_time'], 'd/m/Y H:i') ?>">
                                                            <i class="bi bi-hand-index"></i> <?= _t('Apply', 'Αίτηση') ?>
                                                        </button>
                                                    <?php elseif ($isOverdue && $mission['status'] === STATUS_OPEN): ?>
                                                        <span class="badge bg-secondary" title="<?= _t('Scheduled time has passed', 'Ο χρόνος διεξαγωγής έχει παρέλθει') ?>" data-bs-toggle="tooltip">
                                                            <i class="bi bi-clock-history me-1"></i><?= _t('Expired', 'Έληξε') ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php else: ?>
                                                <a href="shift-view.php?id=<?= $shift['id'] ?>" class="btn btn-sm btn-outline-primary">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                                <a href="shift-form.php?id=<?= $shift['id'] ?>" class="btn btn-sm btn-outline-secondary">
                                                    <i class="bi bi-pencil"></i>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Mobile card view (visible only on portrait phones <576px) -->
                    <div class="d-sm-none mobile-cards-container p-2">
                        <?php foreach ($shifts as $shift): ?>
                            <?php
                            $isFull = $shift['approved_count'] >= $shift['max_members'];
                            $isPast = strtotime($shift['end_time']) < time();
                            ?>
                            <div class="card mobile-card <?= $isPast ? 'border-secondary' : '' ?>">
                                <div class="card-body <?= $isPast ? 'text-muted' : '' ?>">
                                    <div class="mobile-card-header">
                                        <div>
                                            <strong><?= formatDateTime($shift['start_time'], 'd/m/Y') ?></strong>
                                            <br><small><?= formatDateTime($shift['start_time'], 'H:i') ?> - <?= formatDateTime($shift['end_time'], 'H:i') ?></small>
                                        </div>
                                        <div>
                                            <?php if ($isPast): ?>
                                                <span class="badge bg-secondary"><?= _t('Completed', 'Ολοκληρώθηκε') ?></span>
                                            <?php elseif ($isFull): ?>
                                                <span class="badge bg-danger"><?= _t('Full', 'Πλήρης') ?></span>
                                            <?php else: ?>
                                                <span class="badge bg-success"><?= _t('Available', 'Διαθέσιμη') ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    
                                    <div class="mobile-card-row">
                                        <div class="mobile-card-label"><?= _t('Slots', 'Θέσεις') ?></div>
                                        <span class="badge bg-success"><?= $shift['approved_count'] ?></span>
                                        <span class="text-muted">/</span>
                                        <span class="badge bg-secondary"><?= $shift['max_members'] ?></span>
                                        <?php if ($shift['pending_count'] > 0): ?>
                                            <span class="badge bg-warning ms-1"><?= $shift['pending_count'] ?> <?= _t('pending', 'εκκρεμείς') ?></span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="mobile-card-actions">
                                        <?php if (!$canManageMissions): ?>
                                            <a href="shift-view.php?id=<?= $shift['id'] ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-eye me-1"></i><?= _t('View', 'Προβολή') ?>
                                            </a>
                                            <?php if (isset($userParticipations[$shift['id']])): ?>
                                                <?= statusBadge($userParticipations[$shift['id']]['status'], 'participation') ?>
                                                <?php if ($userParticipations[$shift['id']]['status'] === PARTICIPATION_APPROVED && !$isPast): ?>
                                                    <a href="shift-swap.php?participation_id=<?= $userParticipations[$shift['id']]['id'] ?>"
                                                       class="btn btn-sm btn-outline-secondary">
                                                        <i class="bi bi-arrow-left-right me-1"></i><?= _t('Swap', 'Αντικατάσταση') ?>
                                                    </a>
                                                <?php endif; ?>
                                            <?php elseif (!$isPast && !$isFull && $mission['status'] === STATUS_OPEN && !$isOverdue): ?>
                                                <button type="button" class="btn btn-sm btn-primary apply-btn" 
                                                        data-shift-id="<?= $shift['id'] ?>"
                                                        data-shift-date="<?= formatDateTime($shift['start_time'], 'd/m/Y H:i') ?>">
                                                    <i class="bi bi-hand-index me-1"></i><?= _t('Apply', 'Αίτηση') ?>
                                                </button>
                                            <?php elseif ($isOverdue && $mission['status'] === STATUS_OPEN): ?>
                                                <span class="badge bg-secondary" title="<?= _t('Scheduled time has passed', 'Ο χρόνος διεξαγωγής έχει παρέλθει') ?>">
                                                    <i class="bi bi-clock-history me-1"></i><?= _t('Expired', 'Έληξε') ?>
                                                </span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <a href="shift-view.php?id=<?= $shift['id'] ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-eye me-1"></i><?= _t('View', 'Προβολή') ?>
                                            </a>
                                            <a href="shift-form.php?id=<?= $shift['id'] ?>" class="btn btn-sm btn-outline-secondary">
                                                <i class="bi bi-pencil me-1"></i><?= _t('Edit', 'Επεξεργασία') ?>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <div class="col-lg-4">
        <!-- Actions -->
        <?php if ($canManageMissions || $isResponsible): ?>
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><?= _t('Actions', 'Ενέργειες') ?></h5>
                </div>
                <div class="card-body d-grid gap-2">
                    <?php if ($canManageMissions && $mission['status'] !== STATUS_COMPLETED): ?>
                    <button type="button" class="btn btn-success w-100" data-bs-toggle="modal" data-bs-target="#addMemberModal">
                        <i class="bi bi-person-plus me-1"></i><?= _t('Add Member', 'Προσθήκη Μέλους') ?>
                    </button>
                    <?php endif; ?>

                    <?php if ($mission['status'] !== STATUS_DRAFT): ?>
                    <?php if (in_array($mission['status'], [STATUS_OPEN, STATUS_CLOSED], true) && rideHasStartedAtColumn() && empty($mission['ride_started_at'])): ?>
                    <form method="post">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="start_ride_live">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-play-circle-fill me-1"></i><?= _t('Start Live Map Now', 'Έναρξη Live Map Τώρα') ?>
                        </button>
                    </form>
                    <?php elseif (!empty($mission['ride_started_at'])): ?>
                    <div class="alert alert-success py-2 px-3 mb-0 small text-center">
                        <i class="bi bi-broadcast me-1"></i><?= _t('Live Map is OPEN for GPS riders', 'Το Live Map είναι ΑΝΟΙΚΤΟ για GPS μέλη') ?>
                    </div>
                    <?php endif; ?>
                    <form method="post">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="send_ride_link">
                        <button type="submit" class="btn btn-outline-primary w-100">
                            <i class="bi bi-send-check me-1"></i><?= _t('Send Ride Link', 'Αποστολή Ride Link') ?>
                        </button>
                    </form>
                    <?php endif; ?>

                    <?php if (in_array($mission['status'], [STATUS_OPEN, STATUS_CLOSED], true)): ?>
                    <button type="button" class="btn btn-dark w-100" data-bs-toggle="modal" data-bs-target="#closeRideModal">
                        <i class="bi bi-flag-fill me-1"></i><?= _t('Close Ride', 'Κλείσιμο Διαδρομής') ?>
                    </button>
                    <?php endif; ?>

                    <?php if (in_array($mission['status'], [STATUS_OPEN, STATUS_CLOSED], true)): ?>
                    <button type="button" class="btn btn-outline-primary w-100" data-bs-toggle="modal" data-bs-target="#guestJoinModal">
                        <i class="bi bi-person-heart me-1"></i><?= _t('Invite Guest', 'Πρόσκληση Φίλου') ?><?= !empty($missionGuests) ? ' (' . count($missionGuests) . ')' : '' ?>
                    </button>
                    <?php endif; ?>

                    <?php if ($canManageMissions && $mission['status'] === STATUS_DRAFT): ?>
                        <form method="post" id="publishForm">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="publish">

                            <!-- Notify toggle -->
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="notify_members"
                                       id="notifyMembers" value="1" checked
                                       onchange="toggleNotifyPanel(this.checked)">
                                <label class="form-check-label small fw-semibold" for="notifyMembers">
                                    <i class="bi bi-envelope me-1"></i><?= _t('Send email notification', 'Αποστολή ειδοποίησης Email') ?>
                                </label>
                            </div>

                            <!-- Targeting panel (visible when checked) -->
                            <div id="notifyPanel" class="border rounded p-2 mb-3 bg-light small">
                                <div class="mb-2 text-muted fw-semibold"><?= _t('Recipients:', 'Παραλήπτες:') ?></div>

                                <!-- All -->
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="radio" name="notify_target"
                                           id="targetAll" value="all" checked
                                           onchange="toggleTargetGroups()">
                                    <label class="form-check-label" for="targetAll">
                                        <i class="bi bi-people me-1 text-primary"></i><?= _t('All active users', 'Όλοι οι ενεργοί χρήστες') ?>
                                    </label>
                                </div>

                                <!-- By Role -->
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="radio" name="notify_target"
                                           id="targetRoles" value="roles"
                                           onchange="toggleTargetGroups()">
                                    <label class="form-check-label" for="targetRoles">
                                        <i class="bi bi-shield-check me-1 text-success"></i><?= _t('By Role', 'Ανά Ρόλο') ?>
                                    </label>
                                </div>
                                <div id="rolesGroup" class="ps-3 mb-2 d-none">
                                    <div class="form-check form-check-sm">
                                        <input class="form-check-input" type="checkbox" name="notify_roles[]" value="SHIFT_LEADER" id="roleShiftLeader">
                                        <label class="form-check-label" for="roleShiftLeader">Road Captains</label>
                                    </div>
                                    <div class="form-check form-check-sm">
                                        <input class="form-check-input" type="checkbox" name="notify_roles[]" value="VOLUNTEER" id="roleMember">
                                        <label class="form-check-label" for="roleMember"><?= _t('Members', 'Μέλη') ?></label>
                                    </div>
                                    <div class="form-check form-check-sm">
                                        <input class="form-check-input" type="checkbox" name="notify_roles[]" value="SYSTEM_ADMIN" id="roleSysAdmin">
                                        <label class="form-check-label" for="roleSysAdmin"><?= _t('System Admins', 'Διαχ. Συστήματος') ?></label>
                                    </div>
                                </div>

                                <!-- By Member Type -->
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="radio" name="notify_target"
                                           id="targetVtypes" value="vtypes"
                                           onchange="toggleTargetGroups()">
                                    <label class="form-check-label" for="targetVtypes">
                                        <i class="bi bi-person-badge me-1 text-warning"></i><?= _t('By Member Type', 'Ανά Τύπο Μέλους') ?>
                                    </label>
                                </div>
                                <div id="vtypesGroup" class="ps-3 d-none">
                                    <div class="form-check form-check-sm">
                                        <input class="form-check-input" type="checkbox" name="notify_vtypes[]" value="TRAINEE_RESCUER" id="vtypeTrainee">
                                        <label class="form-check-label" for="vtypeTrainee"><?= _t('Trainee Riders', 'Δόκιμοι Διασώστες') ?></label>
                                    </div>
                                    <div class="form-check form-check-sm">
                                        <input class="form-check-input" type="checkbox" name="notify_vtypes[]" value="RESCUER" id="vtypeRescuer">
                                        <label class="form-check-label" for="vtypeRescuer"><?= _t('Club Members', 'Μέλη Λέσχης') ?></label>
                                    </div>
                                </div>

                                <?php if (!empty($publishPositions)): ?>
                                <!-- By Position -->
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="radio" name="notify_target"
                                           id="targetPositions" value="positions"
                                           onchange="toggleTargetGroups()">
                                    <label class="form-check-label" for="targetPositions">
                                        <i class="bi bi-briefcase me-1 text-danger"></i><?= _t('By Position', 'Ανά Θέση') ?>
                                    </label>
                                </div>
                                <div id="positionsGroup" class="ps-3 d-none">
                                    <?php foreach ($publishPositions as $pos): ?>
                                    <div class="form-check form-check-sm">
                                        <input class="form-check-input" type="checkbox"
                                               name="notify_positions[]" value="<?= (int)$pos['id'] ?>"
                                               id="pos<?= (int)$pos['id'] ?>">
                                        <label class="form-check-label" for="pos<?= (int)$pos['id'] ?>">
                                            <?= h(localizeSeed($pos['name'])) ?>
                                        </label>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>

                            </div>

                            <button type="submit" class="btn btn-success w-100">
                                <i class="bi bi-send me-1"></i><?= _t('Publish', 'Δημοσίευση') ?>
                            </button>
                        </form>
                        <script>
                        function toggleNotifyPanel(checked) {
                            document.getElementById('notifyPanel').style.display = checked ? '' : 'none';
                        }
                        function toggleTargetGroups() {
                            var target = document.querySelector('input[name="notify_target"]:checked').value;
                            document.getElementById('rolesGroup').classList.toggle('d-none', target !== 'roles');
                            document.getElementById('vtypesGroup').classList.toggle('d-none', target !== 'vtypes');
                            var pg = document.getElementById('positionsGroup');
                            if (pg) pg.classList.toggle('d-none', target !== 'positions');
                        }
                        </script>
                    <?php endif; ?>
                    
                    <?php if ($mission['status'] === STATUS_OPEN): ?>
                        <form method="post">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="close">
                            <button type="submit" class="btn btn-warning w-100">
                                <i class="bi bi-lock me-1"></i><?= _t('Close Applications', 'Κλείσιμο Αιτήσεων') ?>
                            </button>
                        </form>
                        <?php if ($canManageMissions): ?>
                        <form method="post">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="resend_email">
                            <button type="submit" class="btn btn-outline-primary w-100">
                                <i class="bi bi-envelope-arrow-up me-1"></i><?= _t('Resend Email', 'Επαναποστολή Email') ?>
                            </button>
                        </form>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if ($mission['status'] === STATUS_CLOSED): ?>
                        <a href="attendance.php?mission_id=<?= $mission['id'] ?>" class="btn btn-info w-100">
                            <i class="bi bi-clipboard-check me-1"></i><?= _t('Manage Attendance', 'Διαχείριση Παρουσιών') ?>
                        </a>
                        <?php if ($canManageMissions): ?>
                            <?php if ($debrief): ?>
                                <button type="button" class="btn btn-primary w-100" onclick="confirmDebriefEdit()">
                                    <i class="bi bi-check-circle me-1"></i><?= _t('Complete & Debrief', 'Ολοκλήρωση & Αναφορά') ?>
                                </button>
                                <script>
                                function confirmDebriefEdit() {
                                    if (confirm(<?= json_encode(_t("A debrief report already exists for this ride.\n\nDo you want to edit it?\n\nClick \"OK\" to edit, or \"Cancel\" to simply complete the ride without changing the report.", "Υπάρχει ήδη αναφορά (debrief) για αυτή την αποστολή.\n\nΘέλετε να την επεξεργαστείτε;\n\nΠατήστε \"OK\" για επεξεργασία, ή \"Ακύρωση\" για απλή ολοκλήρωση της αποστολής χωρίς αλλαγή στην αναφορά.")) ?>)) {
                                        window.location.href = 'mission-debrief.php?id=<?= $mission['id'] ?>';
                                    } else {
                                        document.getElementById('completeOnlyForm').submit();
                                    }
                                }
                                </script>
                                <form id="completeOnlyForm" method="post" style="display:none;">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="complete_only">
                                </form>
                            <?php else: ?>
                                <form method="post">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="complete">
                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="bi bi-check-circle me-1"></i><?= _t('Complete & Debrief', 'Ολοκλήρωση & Αναφορά') ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        <?php elseif ($isResponsible): ?>
                            <a href="mission-debrief.php?id=<?= $mission['id'] ?>" class="btn btn-primary w-100">
                                <i class="bi bi-journal-text me-1"></i><?= _t('Fill Debrief Report', 'Συμπλήρωση Αναφοράς') ?>
                            </a>
                        <?php endif; ?>
                        <?php if ($canManageMissions || $isResponsible): ?>
                            <a href="mission-certificates.php?mission_id=<?= $mission['id'] ?>" class="btn btn-outline-success w-100">
                                <i class="bi bi-patch-check me-1"></i><?= _t('Participation Certificates', 'Βεβαιώσεις Συμμετοχής') ?>
                            </a>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if ($mission['status'] === STATUS_COMPLETED): ?>
                        <?php if ($canManageMissions): ?>
                        <form method="post">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="reopen_to_closed">
                            <button type="submit" class="btn btn-warning w-100">
                                <i class="bi bi-unlock me-1"></i><?= _t('Revert to "Closed"', 'Επαναφορά σε «Κλειστή»') ?>
                            </button>
                        </form>
                        <?php endif; ?>
                        <?php if ($isResponsible && !$canManageMissions): ?>
                            <a href="mission-debrief.php?id=<?= $mission['id'] ?>" class="btn btn-outline-primary w-100">
                                <i class="bi bi-journal-text me-1"></i><?= _t('Edit Debrief Report', 'Επεξεργασία Αναφοράς') ?>
                            </a>
                        <?php endif; ?>
                        <?php if ($canManageMissions || $isResponsible): ?>
                            <a href="mission-certificates.php?mission_id=<?= $mission['id'] ?>" class="btn btn-outline-success w-100">
                                <i class="bi bi-patch-check me-1"></i><?= _t('Participation Certificates', 'Βεβαιώσεις Συμμετοχής') ?>
                            </a>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if ($canManageMissions): ?>
                    <?php if (in_array($mission['status'], [STATUS_DRAFT, STATUS_OPEN])): ?>
                        <hr>
                        <button type="button" class="btn btn-outline-danger w-100 mb-2" data-bs-toggle="modal" data-bs-target="#cancelModal">
                            <i class="bi bi-x-circle me-1"></i><?= _t('Cancel Ride', 'Ακύρωση Δράσης') ?>
                        </button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-danger w-100" data-bs-toggle="modal" data-bs-target="#deleteMissionModal">
                        <i class="bi bi-trash me-1"></i><?= _t('Delete Ride', 'Διαγραφή Δράσης') ?>
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        
        <?php if ($rideReadiness): ?>
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-speedometer2 me-1 text-success"></i>Ride Readiness</h5>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    <span><?= _t('GPS Enabled:', 'Ενεργοποιημένα GPS:') ?></span>
                    <strong><?= (int)$rideReadiness['approved'] ?> <small class="text-muted fw-normal">/ <?= (int)($rideReadiness['total_approved'] ?? $rideReadiness['approved']) ?> <?= _t('approved', 'εγκεκρ.') ?></small></strong>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span><?= _t('Sending GPS:', 'Στέλνουν GPS:') ?></span>
                    <strong class="text-success"><?= (int)$rideReadiness['tracking'] ?></strong>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span><?= _t('Not started:', 'Δεν ξεκίνησαν:') ?></span>
                    <strong class="text-muted"><?= (int)$rideReadiness['not_started'] ?></strong>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span><i class="bi bi-signpost-2 me-1"></i><?= _t('Navigating:', 'Στην πλοήγηση:') ?></span>
                    <strong class="text-info"><?= (int)$rideReadiness['navigating'] ?></strong>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span>Stale:</span>
                    <strong class="text-warning"><?= (int)$rideReadiness['stale'] ?></strong>
                </div>
                <div class="progress mt-3" style="height:8px;">
                    <div class="progress-bar bg-success" style="width:<?= min(100, max(0, (int)$rideReadiness['ready_percent'])) ?>%"></div>
                </div>
                <div class="text-muted small mt-1"><?= (int)$rideReadiness['ready_percent'] ?>% <?= _t('ready in Ride Mode', 'έτοιμοι σε Ride Mode') ?></div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Quick Stats -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><?= _t('Statistics', 'Στατιστικά') ?></h5>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    <span><?= _t('Total Participation Rounds:', 'Σύνολο Κύκλων Συμμετοχών:') ?></span>
                    <strong><?= count($shifts) ?></strong>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span><?= _t('Approved Members:', 'Εγκεκριμένα Μέλη:') ?></span>
                    <strong><?= array_sum(array_column($shifts, 'approved_count')) ?></strong>
                </div>
                <div class="d-flex justify-content-between">
                    <span><?= _t('Pending Requests:', 'Εκκρεμείς Αιτήσεις:') ?></span>
                    <strong><?= array_sum(array_column($shifts, 'pending_count')) ?></strong>
                </div>
            </div>
        </div>

        <!-- Weather Widget -->
        <?php if ($weather !== null): ?>
        <div class="card mt-4">
            <?php if ($weather['status'] === 'ok'): ?>
            <div class="card-header py-2 <?= $weather['severity'] === 'danger' ? 'bg-danger bg-opacity-10' : ($weather['severity'] === 'warning' ? 'bg-warning bg-opacity-10' : 'bg-light') ?>">
                <h6 class="mb-0"><i class="bi bi-cloud-sun me-1 text-primary"></i><?= _t('Ride Weather', 'Καιρός Δράσης') ?></h6>
            </div>
            <div class="card-body py-2 px-3">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <img src="https://openweathermap.org/img/wn/<?= h($weather['icon']) ?>@2x.png"
                         width="50" height="50" alt="<?= h($weather['description']) ?>"
                         style="margin:-6px 0 -6px -4px;">
                    <div>
                        <div class="fw-bold" style="font-size:1.3rem;"><?= $weather['temp'] ?>&deg;C</div>
                        <div class="text-muted small"><?= h($weather['description']) ?></div>
                    </div>
                </div>
                <div class="d-flex gap-3 small text-muted mb-2">
                    <span title="<?= _t('Feels like', 'Αίσθηση') ?>"><i class="bi bi-thermometer-half"></i> <?= $weather['feels_like'] ?>&deg;C</span>
                    <span><i class="bi bi-wind"></i> <?= $weather['wind_speed'] ?> m/s</span>
                    <span><i class="bi bi-droplet-half"></i> <?= $weather['humidity'] ?>%</span>
                </div>
                <?php if (!empty($weather['warnings'])): ?>
                <div class="alert alert-<?= $weather['severity'] === 'danger' ? 'danger' : 'warning' ?> py-2 px-3 mb-2 small">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>
                    <?php foreach ($weather['warnings'] as $warn): ?>
                        <div><?= h($warn) ?></div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <?php if (!empty($weather['fallback_location'])): ?>
                <div class="alert alert-info py-1 px-2 mb-2 small">
                    <i class="bi bi-geo-alt me-1"></i><?= _t('No map pin set. Showing forecast for <strong>Heraklion, Crete</strong>.', 'Δεν έχει οριστεί σημείο στο χάρτη. Εμφανίζεται πρόβλεψη για <strong>Ηράκλειο Κρήτης</strong>.') ?>
                </div>
                <?php endif; ?>
                <div class="text-muted" style="font-size:0.68rem;">
                    <?= _t('Forecast for', 'Πρόβλεψη για') ?> <?= date('d/m H:i', $weather['forecast_dt']) ?> &middot; <?= _t('Source:', 'Πηγή:') ?> OpenWeatherMap
                </div>
            </div>
            <?php elseif ($weather['status'] === 'too_far'): ?>
            <div class="card-header py-2 bg-light">
                <h6 class="mb-0"><i class="bi bi-cloud-sun me-1 text-muted"></i><?= _t('Ride Weather', 'Καιρός Δράσης') ?></h6>
            </div>
            <div class="card-body py-2 px-3">
                <p class="text-muted small mb-0">
                    <i class="bi bi-calendar3 me-1"></i><?= _t('Forecast available from', 'Πρόβλεψη διαθέσιμη από') ?> <strong><?= h($weather['available_from']) ?></strong>
                </p>
            </div>
            <?php elseif ($canManageMissions && $weather['status'] === 'api_error'): ?>
            <div class="card-header py-2 bg-light">
                <h6 class="mb-0"><i class="bi bi-cloud-slash me-1 text-muted"></i><?= _t('Ride Weather', 'Καιρός Δράσης') ?></h6>
            </div>
            <div class="card-body py-2 px-3">
                <p class="text-muted small mb-0"><i class="bi bi-exclamation-circle me-1"></i><?= h($weather['message'] ?? _t('Weather fetch error', 'Σφάλμα λήψης καιρού')) ?></p>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($seriesMissions)): ?>
        <!-- ── Series Panel ─────────────────────────────────────────────── -->
        <div class="card mt-4">
            <div class="card-header bg-info bg-opacity-10 d-flex justify-content-between align-items-center"
                 style="cursor:pointer;" data-bs-toggle="collapse" data-bs-target="#seriesCollapse">
                <h6 class="mb-0">
                    <i class="bi bi-arrow-repeat me-2 text-info"></i><?= _t('Ride Series', 'Σειρά Δράσεων') ?>
                    <span class="badge bg-info text-dark ms-1"><?= count($seriesMissions) ?></span>
                </h6>
                <i class="bi bi-chevron-down text-muted"></i>
            </div>
            <div class="collapse show" id="seriesCollapse">
                <div class="card-body p-0">
                    <?php if ($recurrenceInfo): ?>
                    <div class="px-3 py-2 border-bottom bg-light small text-muted">
                        <?php
                        $typeLabels = ['weekly' => _t('Weekly', 'Εβδομαδιαία'), 'random_days' => _t('Selected dates', 'Επιλεγμένες ημερομηνίες'), 'interval' => _t('Fixed interval', 'Σταθερό διάστημα')];
                        echo h($typeLabels[$recurrenceInfo['type']] ?? $recurrenceInfo['type']);
                        if ($recurrenceInfo['interval_days']) {
                            echo _t(' · every ' . (int)$recurrenceInfo['interval_days'] . ' days', ' · κάθε ' . (int)$recurrenceInfo['interval_days'] . ' ημέρες');
                        }
                        echo _t(' · until ', ' · έως ') . formatDateGreek($recurrenceInfo['end_date']);
                        ?>
                    </div>
                    <?php endif; ?>
                    <ul class="list-group list-group-flush" style="max-height:320px;overflow-y:auto;">
                        <?php foreach ($seriesMissions as $sm):
                            $isCurrent = $sm['id'] == $id;
                        ?>
                        <li class="list-group-item px-3 py-2<?= $isCurrent ? ' bg-info bg-opacity-10 fw-semibold' : '' ?>">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <?php if ($isCurrent): ?>
                                        <i class="bi bi-arrow-right-circle-fill text-info me-1"></i>
                                    <?php endif; ?>
                                    <a href="mission-view.php?id=<?= $sm['id'] ?>" class="text-decoration-none">
                                        <?= formatDate($sm['start_datetime']) ?>
                                    </a>
                                    <small class="text-muted ms-1"><?= formatDateTime($sm['start_datetime'], 'H:i') ?></small>
                                </div>
                                <?= statusBadge($sm['status']) ?>
                            </div>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
        <?php endif; ?>

    </div>
</div>

<?php if (($canManageMissions || $isResponsible) && in_array($mission['status'], [STATUS_OPEN, STATUS_CLOSED], true) && $rideClosureSummary): ?>
<!-- Close Ride Modal -->
<div class="modal fade" id="closeRideModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="close_ride">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title"><i class="bi bi-flag-fill me-1"></i><?= _t('Close Ride', 'Κλείσιμο Διαδρομής') ?></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" style="max-height: 60vh; overflow-y: auto;">
                    <?php if (($rideClosureSummary['active_event_count'] ?? 0) > 0): ?>
                    <div class="alert alert-warning">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        <?= _t('There are still <strong>' . (int)$rideClosureSummary['active_event_count'] . '</strong> active events. You can close the ride, though it is recommended to review them.', 'Υπάρχουν ακόμα <strong>' . (int)$rideClosureSummary['active_event_count'] . '</strong> ενεργά συμβάντα. Μπορείτε να κλείσετε τη διαδρομή, αλλά καλό είναι να τα ελέγξετε.') ?>
                    </div>
                    <?php endif; ?>

                    <div class="row g-2 mb-3">
                        <div class="col-md-3 col-6">
                            <div class="border rounded p-2 h-100 bg-light">
                                <div class="text-muted small"><?= _t('Members', 'Μέλη') ?></div>
                                <div class="fw-bold fs-5"><?= (int)$rideClosureSummary['readiness']['approved'] ?></div>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="border rounded p-2 h-100 bg-light">
                                <div class="text-muted small"><?= _t('GPS active', 'GPS ενεργοί') ?></div>
                                <div class="fw-bold fs-5 text-success"><?= (int)$rideClosureSummary['readiness']['tracking'] ?></div>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="border rounded p-2 h-100 bg-light">
                                <div class="text-muted small"><?= _t('Events', 'Συμβάντα') ?></div>
                                <div class="fw-bold fs-5 <?= ($rideClosureSummary['event_count'] ?? 0) > 0 ? 'text-warning' : 'text-success' ?>"><?= (int)$rideClosureSummary['event_count'] ?></div>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="border rounded p-2 h-100 bg-light">
                                <div class="text-muted small">Checklist</div>
                                <div class="fw-bold fs-5"><?= (int)$rideClosureSummary['checklist']['completed'] ?>/<?= (int)$rideClosureSummary['checklist']['total'] ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold"><?= _t('Automatic summary', 'Αυτόματη σύνοψη') ?></label>
                        <pre class="bg-light border rounded p-2 small mb-0" style="white-space:pre-wrap;font-family:inherit;max-height:190px;overflow:auto;"><?= h($rideClosureSummary['summary']) ?></pre>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-8">
                            <label for="closure_objectives_met" class="form-label fw-bold"><?= _t('Were objectives met?', 'Επιτεύχθηκαν οι στόχοι;') ?></label>
                            <select class="form-select" id="closure_objectives_met" name="closure_objectives_met">
                                <option value="YES"><?= _t('Yes, fully', 'Ναι, πλήρως') ?></option>
                                <option value="PARTIAL"><?= _t('Partially', 'Μερικώς') ?></option>
                                <option value="NO"><?= _t('No', 'Όχι') ?></option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="closure_rating" class="form-label fw-bold"><?= _t('Rating', 'Αξιολόγηση') ?></label>
                            <select class="form-select" id="closure_rating" name="closure_rating">
                                <option value="5">5/5</option>
                                <option value="4">4/5</option>
                                <option value="3">3/5</option>
                                <option value="2">2/5</option>
                                <option value="1">1/5</option>
                            </select>
                        </div>
                    </div>

                    <div class="mt-3">
                        <label for="closure_incidents" class="form-label fw-bold"><?= _t('Incidents / SOS / Breakdowns', 'Συμβάντα / SOS / Βλάβες') ?></label>
                        <textarea class="form-control" id="closure_incidents" name="closure_incidents" rows="3"><?= h($rideClosureSummary['incidents']) ?></textarea>
                    </div>

                    <div class="mt-3">
                        <label for="closure_equipment_issues" class="form-label fw-bold"><?= _t('Equipment / Motorcycle issues', 'Θέματα εξοπλισμού / μηχανών') ?></label>
                        <textarea class="form-control" id="closure_equipment_issues" name="closure_equipment_issues" rows="2" placeholder="<?= _t('E.g. flat tire, breakdown, service needed, missing gear...', 'Π.χ. λάστιχο, βλάβη, ανάγκη συνεργείου, εξοπλισμός που λείπει...') ?>"></textarea>
                    </div>

                    <div class="mt-3">
                        <label for="closure_notes" class="form-label fw-bold"><?= _t('Admin notes', 'Σημειώσεις admin') ?></label>
                        <textarea class="form-control" id="closure_notes" name="closure_notes" rows="3" placeholder="<?= _t('Final remarks about the ride...', 'Τελικές παρατηρήσεις για τη διαδρομή...') ?>"></textarea>
                    </div>

                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" id="notify_participants" name="notify_participants" value="1" checked>
                        <label class="form-check-label" for="notify_participants">
                            <?= _t('Send summary / Ride Report to participants', 'Αποστολή σύνοψης / Ride Report στους συμμετέχοντες') ?>
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal"><?= _t('Cancel', 'Άκυρο') ?></button>
                    <button type="submit" class="btn btn-dark">
                        <i class="bi bi-check2-circle me-1"></i><?= _t('Close & Complete', 'Κλείσιμο & Ολοκλήρωση') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Cancel Modal -->
<div class="modal fade" id="cancelModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="cancel">
                <div class="modal-header">
                    <h5 class="modal-title"><?= _t('Cancel Ride', 'Ακύρωση Δράσης') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        <?= _t('Canceling will notify all registered members.', 'Η ακύρωση θα ειδοποιήσει όλα τα εγγεγραμμένα μέλη.') ?>
                    </div>
                    <div class="mb-3">
                        <label for="cancellation_reason" class="form-label"><?= _t('Cancellation Reason', 'Λόγος Ακύρωσης') ?></label>
                        <textarea class="form-control" id="cancellation_reason" name="cancellation_reason" rows="3" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Close', 'Κλείσιμο') ?></button>
                    <button type="submit" class="btn btn-danger"><?= _t('Cancel Ride', 'Ακύρωση Δράσης') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Mission Modal -->
<?php
$allMissionParticipants = [];
$shiftIds = array_column($shifts, 'id');
if (!empty($shiftIds)) {
    $placeholders = implode(',', array_fill(0, count($shiftIds), '?'));
    $allMissionParticipants = dbFetchAll(
        "SELECT DISTINCT u.name, pr.status 
         FROM participation_requests pr 
         JOIN users u ON pr.member_id = u.id 
         WHERE pr.shift_id IN ($placeholders) AND pr.status IN (?,?)",
        array_merge($shiftIds, [PARTICIPATION_PENDING, PARTICIPATION_APPROVED])
    );
}
?>
<div class="modal fade" id="deleteMissionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="bi bi-exclamation-triangle me-1"></i><?= _t('Delete Ride', 'Διαγραφή Δράσης') ?></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger">
                        <i class="bi bi-exclamation-circle me-1"></i>
                        <strong><?= _t('Warning!', 'Προσοχή!') ?></strong> <?= _t('This action cannot be undone.', 'Αυτή η ενέργεια δεν μπορεί να αναιρεθεί.') ?>
                    </div>
                    
                    <?php if (count($allMissionParticipants) > 0): ?>
                        <div class="alert alert-warning">
                            <i class="bi bi-people me-1"></i>
                            <strong><?= _t('The following ' . count($allMissionParticipants) . ' requests will be canceled:', 'Οι παρακάτω ' . count($allMissionParticipants) . ' αιτήσεις θα ακυρωθούν:') ?></strong>
                        </div>
                        <ul class="list-group mb-3" style="max-height: 200px; overflow-y: auto;">
                            <?php foreach ($allMissionParticipants as $p): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center py-2">
                                    <span>
                                        <i class="bi bi-person me-1"></i><?= h($p['name']) ?>
                                    </span>
                                    <?php if ($p['status'] === 'APPROVED'): ?>
                                        <span class="badge bg-success"><?= _t('Approved', 'Εγκεκριμένη') ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-warning"><?= _t('Pending', 'Εκκρεμεί') ?></span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <p class="text-muted mb-0">
                            <i class="bi bi-bell me-1"></i>
                            <?= _t('Members will be automatically notified of the cancellation.', 'Τα μέλη θα ειδοποιηθούν αυτόματα για την ακύρωση.') ?>
                        </p>
                    <?php else: ?>
                        <p><?= _t('This ride has no active participation requests.', 'Η αποστολή δεν έχει ενεργές αιτήσεις συμμετοχής.') ?></p>
                    <?php endif; ?>
                    
                    <hr>
                    <p class="mb-0"><strong><?= _t('Are you sure you want to delete the ride "' . h($mission['title']) . '"?', 'Είστε σίγουροι ότι θέλετε να διαγράψετε την αποστολή "' . h($mission['title']) . '";') ?></strong></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-trash me-1"></i><?= _t('Delete', 'Διαγραφή') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="rideReplayModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-film me-1"></i>Actual Ride Replay</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div id="rideReplayMap" style="height:360px;"></div>
                <div class="p-3 border-top">
                    <div id="rideReplayLegend" class="d-flex flex-wrap gap-2 small mb-2"></div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div>
                            <span id="rideReplayKm" class="fw-bold">0 m</span>
                            <span class="text-muted mx-1">&middot;</span>
                            <span id="rideReplayTime" class="fw-bold">0 <?= _t('min', 'λεπτά') ?></span>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" id="rideReplayRestart" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-arrow-counterclockwise"></i>
                            </button>
                            <button type="button" id="rideReplayPlayPause" class="btn btn-sm btn-primary">
                                <i class="bi bi-play-fill"></i>
                            </button>
                        </div>
                    </div>
                    <input type="range" id="rideReplayScrubber" class="form-range" min="0" max="1" step="0.001" value="0">
                    <div id="rideReplayTimeline" class="small mt-2"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($isMultiDayMission): ?>
<div class="modal fade" id="dayReplayModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-film me-1"></i>Actual Ride Replay — <span id="dayReplayDayLabel"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div id="dayReplayMap" style="height:360px;"></div>
                <div class="p-3 border-top">
                    <div id="dayReplayLegend" class="d-flex flex-wrap gap-2 small mb-2"></div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div>
                            <span id="dayReplayKm" class="fw-bold">0 m</span>
                            <span class="text-muted mx-1">&middot;</span>
                            <span id="dayReplayTime" class="fw-bold">0 <?= _t('min', 'λεπτά') ?></span>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" id="dayReplayRestart" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-arrow-counterclockwise"></i>
                            </button>
                            <button type="button" id="dayReplayPlayPause" class="btn btn-sm btn-primary">
                                <i class="bi bi-play-fill"></i>
                            </button>
                        </div>
                    </div>
                    <input type="range" id="dayReplayScrubber" class="form-range" min="0" max="1" step="0.001" value="0">
                    <div id="dayReplayTimeline" class="small mt-2"></div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canManageMissions && $hasReplayData): ?>
<div class="modal fade" id="replayShareModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-share me-1"></i><?= _t('Actual Replay Public Link', 'Δημόσιο Link Actual Replay') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <?php if (empty($mission['replay_share_token'])): ?>
                    <p class="text-muted small mb-3"><?= _t('Create a public link to share the actual GPS replay of this ride outside EasyRide without requiring login. Member names are hidden on the public link.', 'Δημιουργήστε έναν δημόσιο σύνδεσμο για να μοιραστείτε το πραγματικό GPS replay αυτής της δράσης εκτός EasyRide, χωρίς να απαιτείται σύνδεση. Τα ονόματα μελών κρύβονται στο δημόσιο link.') ?></p>
                    <form method="post">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="generate_replay_share">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-link-45deg me-1"></i><?= _t('Create Link', 'Δημιουργία Link') ?>
                        </button>
                    </form>
                <?php else: ?>
                    <?php $shareUrl = rtrim(BASE_URL, '/') . '/replay-share.php?token=' . urlencode($mission['replay_share_token']); ?>
                    <label class="form-label small text-muted"><?= _t('Public link', 'Δημόσιος σύνδεσμος') ?></label>
                    <div class="input-group mb-3">
                        <input type="text" class="form-control" id="replayShareUrl" value="<?= h($shareUrl) ?>" readonly>
                        <button type="button" class="btn btn-outline-secondary" id="replayShareCopyBtn">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>
                    <p class="text-muted small"><?= _t('Anyone with this link can view the anonymized GPS replay without logging in, until you revoke it.', 'Όποιος έχει αυτόν τον σύνδεσμο μπορεί να δει το anonymized GPS replay χωρίς σύνδεση, μέχρι να τον ανακαλέσετε.') ?></p>
                    <form method="post" onsubmit="return confirm(<?= json_encode(_t('Revoke public link? The existing link will stop working.', 'Ανάκληση του δημόσιου συνδέσμου; Ο υπάρχων σύνδεσμος θα σταματήσει να λειτουργεί.')) ?>);">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="revoke_replay_share">
                        <button type="submit" class="btn btn-outline-danger w-100">
                            <i class="bi bi-x-circle me-1"></i><?= _t('Revoke Link', 'Ανάκληση Link') ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var copyBtn = document.getElementById('replayShareCopyBtn');
    if (copyBtn) {
        copyBtn.addEventListener('click', function () {
            var input = document.getElementById('replayShareUrl');
            navigator.clipboard.writeText(input.value).then(function () {
                var icon = copyBtn.querySelector('i');
                icon.className = 'bi bi-check-lg';
                setTimeout(function () { icon.className = 'bi bi-clipboard'; }, 1500);
            });
        });
    }
});
</script>
<?php endif; ?>

<!-- Apply Modal (for members) -->
<?php if (!$canManageMissions): ?>
<div class="modal fade" id="applyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="apply">
                <input type="hidden" name="shift_id" id="applyShiftId">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-hand-index me-1"></i><?= _t('Participation Request', 'Αίτηση Συμμετοχής') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p><?= _t('Applying for participation round:', 'Αίτηση για τον Κύκλο Συμμετοχών:') ?> <strong id="applyShiftDate"></strong></p>
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Notes (optional)', 'Σημειώσεις (προαιρετικά)') ?></label>
                        <textarea class="form-control" name="member_notes" rows="3" 
                                  placeholder="<?= _t('E.g. availability, experience, special skills...', 'Π.χ. διαθεσιμότητα, εμπειρία, ειδικές δεξιότητες...') ?>"></textarea>
                        <small class="text-muted"><?= _t('Notes will be visible to administrators.', 'Οι σημειώσεις θα είναι ορατές στους διαχειριστές.') ?></small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= _t('Cancel', 'Ακύρωση') ?></button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-send me-1"></i><?= _t('Submit Request', 'Υποβολή Αίτησης') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('.apply-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        document.getElementById('applyShiftId').value = this.getAttribute('data-shift-id');
        document.getElementById('applyShiftDate').textContent = this.getAttribute('data-shift-date');
        var modal = new bootstrap.Modal(document.getElementById('applyModal'));
        modal.show();
    });
});
</script>
<?php endif; ?>

<!-- Add Member Modal (for admins) -->
<?php if ($canManageMissions): ?>
<div class="modal fade" id="addMemberModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="manual_add_member">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-person-plus me-1"></i><?= _t('Add Member', 'Προσθήκη Μέλους') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Select User', 'Επιλογή Χρήστη') ?></label>
                        <select class="form-select" name="member_id" required>
                            <option value="">-- <?= _t('Select user', 'Επιλέξτε χρήστη') ?> --</option>
                            <?php $locRoleLabelsModal = getLocalizedRoleLabels(); foreach ($availableMembers as $vol): ?>
                                <option value="<?= $vol['id'] ?>">
                                    <?= h($vol['name']) ?> (<?= h($vol['email']) ?>) — <?= h($locRoleLabelsModal[$vol['role']] ?? $vol['role']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <hr>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong><?= _t('Select Participation Rounds', 'Επιλογή Κύκλων Συμμετοχών') ?></strong> (<?= _t('you can select multiple', 'μπορείτε να επιλέξετε πολλούς') ?>)</label>
                        <?php if (empty($shifts)): ?>
                            <p class="text-muted"><?= _t('No participation rounds available.', 'Δεν υπάρχουν διαθέσιμοι Κύκλοι Συμμετοχών.') ?></p>
                        <?php else: ?>
                            <div class="list-group" style="max-height: 300px; overflow-y: auto;">
                                <?php foreach ($shifts as $shift): ?>
                                    <label class="list-group-item d-flex align-items-start">
                                        <input class="form-check-input me-2 mt-1" type="checkbox" 
                                               name="shift_ids[]" value="<?= $shift['id'] ?>">
                                        <div class="flex-grow-1">
                                            <div><strong><?= formatDateTime($shift['start_time'], 'd/m/Y') ?></strong></div>
                                            <small class="text-muted">
                                                <?= formatDateTime($shift['start_time'], 'H:i') ?> - 
                                                <?= formatDateTime($shift['end_time'], 'H:i') ?>
                                                | <?= $shift['approved_count'] ?>/<?= $shift['max_members'] ?> <?= _t('members', 'μέλη') ?>
                                            </small>
                                        </div>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><?= _t('Administrator Notes (optional)', 'Σημειώσεις Διαχειριστή (προαιρετικά)') ?></label>
                        <textarea class="form-control" name="admin_notes" rows="2" 
                                  placeholder="<?= _t('Reason for manual assignment...', 'Λόγος χειροκίνητης ανάθεσης...') ?>"></textarea>
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle me-1"></i>
                        <?= _t('The member will be automatically added as <strong>approved</strong> to all selected participation rounds and will receive notifications.', 'Το μέλος θα προστεθεί αυτόματα ως <strong>εγκεκριμένο</strong> σε όλους τους επιλεγμένους Κύκλους Συμμετοχών και θα λάβει ειδοποιήσεις.') ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="bi bi-x me-1"></i><?= _t('Cancel', 'Ακύρωση') ?>
                    </button>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-person-plus me-1"></i><?= _t('Add to Selected Rounds', 'Προσθήκη σε Επιλεγμένους Κύκλους Συμμετοχών') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Guest Join Modal (self-service link/QR for a friend to join this one ride) -->
<?php if ($canManageMissions || $isResponsible): ?>
<script src="<?= rtrim(BASE_URL, '/') ?>/assets/js/lib/qrcode-generator.min.js"></script>
<div class="modal fade" id="guestJoinModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-person-heart me-1"></i><?= _t('Invite Guest to Ride', 'Πρόσκληση Φίλου στη Δράση') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <?php if (empty($mission['guest_join_token'])): ?>
                    <p class="text-muted small mb-3"><?= _t('Create a link/QR so a friend (non-member) can self-join this ride without registering as a member. They will only see Ride Control for this ride until the ride completes.', 'Δημιουργήστε έναν σύνδεσμο/QR ώστε ένας φίλος (όχι μέλος) να μπει μόνος του σε αυτή τη δράση, χωρίς εγγραφή μέλους. Θα βλέπει μόνο το Ride Control αυτής της δράσης, μέχρι να ολοκληρωθεί η δράση.') ?></p>
                    <form method="post">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="enable_guest_join">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-link-45deg me-1"></i><?= _t('Enable Link', 'Ενεργοποίηση Συνδέσμου') ?>
                        </button>
                    </form>
                <?php else: ?>
                    <?php $guestJoinUrl = rtrim(BASE_URL, '/') . '/guest-join.php?token=' . urlencode($mission['guest_join_token']); ?>
                    <div class="text-center mb-3">
                        <img id="guestJoinQr" alt="<?= _t('Guest join QR link', 'QR σύνδεσμος συμμετοχής φίλου') ?>" style="width:200px;height:200px">
                    </div>
                    <label class="form-label small text-muted"><?= _t('Join link', 'Σύνδεσμος συμμετοχής') ?></label>
                    <div class="input-group mb-3">
                        <input type="text" class="form-control" id="guestJoinUrl" value="<?= h($guestJoinUrl) ?>" readonly>
                        <button type="button" class="btn btn-outline-secondary" id="guestJoinCopyBtn">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>

                    <?php if (!empty($missionGuests)): ?>
                        <hr>
                        <label class="form-label small text-muted"><?= _t('Guests in ride', 'Φίλοι στη δράση') ?> (<?= count($missionGuests) ?>)</label>
                        <div class="list-group mb-3" style="max-height: 220px; overflow-y: auto;">
                            <?php foreach ($missionGuests as $guest): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center py-2">
                                    <div>
                                        <div class="fw-medium"><?= h($guest['name']) ?></div>
                                        <small class="text-muted"><?= h($guest['phone']) ?></small>
                                    </div>
                                    <form method="post" onsubmit="return confirm(<?= json_encode(_t('Remove ' . $guest['name'] . ' from the ride?', 'Αφαίρεση του/της ' . $guest['name'] . ' από τη δράση;')) ?>);">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="remove_guest">
                                        <input type="hidden" name="guest_id" value="<?= $guest['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="bi bi-x-lg"></i>
                                        </button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="d-flex gap-2">
                        <form method="post" class="flex-fill" onsubmit="return confirm(<?= json_encode(_t('Generate new link? The old one will stop working immediately.', 'Νέος σύνδεσμος; Ο παλιός θα σταματήσει να λειτουργεί αμέσως.')) ?>);">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="regenerate_guest_join">
                            <button type="submit" class="btn btn-outline-secondary w-100">
                                <i class="bi bi-arrow-clockwise me-1"></i><?= _t('New Link', 'Νέος Σύνδεσμος') ?>
                            </button>
                        </form>
                        <form method="post" class="flex-fill" onsubmit="return confirm(<?= json_encode(_t('Disable guest participation for this ride?', 'Απενεργοποίηση συμμετοχής φίλων για αυτή τη δράση;')) ?>);">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="disable_guest_join">
                            <button type="submit" class="btn btn-outline-danger w-100">
                                <i class="bi bi-x-circle me-1"></i><?= _t('Disable', 'Απενεργοποίηση') ?>
                            </button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    <?php if (!empty($mission['guest_join_token'])): ?>
    var qr = qrcode(0, 'M');
    qr.addData(<?= json_encode($guestJoinUrl) ?>);
    qr.make();
    var qrImg = document.getElementById('guestJoinQr');
    if (qrImg) qrImg.src = qr.createDataURL(6, 4);
    <?php endif; ?>

    var guestCopyBtn = document.getElementById('guestJoinCopyBtn');
    if (guestCopyBtn) {
        guestCopyBtn.addEventListener('click', function () {
            var input = document.getElementById('guestJoinUrl');
            navigator.clipboard.writeText(input.value).then(function () {
                var icon = guestCopyBtn.querySelector('i');
                icon.className = 'bi bi-check-lg';
                setTimeout(function () { icon.className = 'bi bi-clipboard'; }, 1500);
            });
        });
    }
});
</script>
<?php endif; ?>

<!-- Mission Chat Section -->
<?php if ($canAccessChat): ?>
<div class="card shadow-sm mb-4" id="chat">
    <div class="card-header bg-primary text-white">
        <h5 class="mb-0">
            <i class="bi bi-chat-dots me-2"></i><?= _t('Ride Chat', 'Συζήτηση Δράσης') ?>
            <?php if (!$canViewAllMissions): ?>
                <small class="ms-2">(<?= _t('Approved members only', 'Μόνο εγκεκριμένα μέλη') ?>)</small>
            <?php endif; ?>
        </h5>
    </div>
    <div class="card-body">
        <div class="chat-messages mb-3" style="max-height: 400px; overflow-y: auto; border: 1px solid #dee2e6; border-radius: 8px; padding: 15px; background: #f8f9fa;">
            <?php if (empty($chatMessages)): ?>
                <p class="text-muted text-center mb-0">
                    <i class="bi bi-chat-square-text me-2"></i><?= _t('No messages yet. Start the conversation!', 'Δεν υπάρχουν μηνύματα ακόμα. Ξεκινήστε τη συζήτηση!') ?>
                </p>
            <?php else: ?>
                <?php foreach ($chatMessages as $msg): ?>
                    <div class="chat-message mb-3 <?= $msg['user_id'] == $user['id'] ? 'text-end' : '' ?>">
                        <div class="d-inline-block position-relative <?= $msg['user_id'] == $user['id'] ? 'bg-primary text-white' : 'bg-white border' ?>" 
                             style="max-width: 70%; padding: 10px 15px; border-radius: 15px; box-shadow: 0 1px 2px rgba(0,0,0,0.1);">
                            <?php if ($canManageMissions): ?>
                                <form method="post" class="position-absolute" style="top: 5px; right: 5px;" onsubmit="return confirm(<?= json_encode(_t('Do you want to delete this message?', 'Θέλετε να διαγράψετε αυτό το μήνυμα;')) ?>);">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete_chat_message">
                                    <input type="hidden" name="message_id" value="<?= $msg['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-danger" style="padding: 2px 6px; font-size: 0.7rem;">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                            <div class="fw-bold mb-1" style="font-size: 0.85rem;">
                                <?= h($msg['user_name']) ?>
                                <?= $msg['user_id'] == $user['id'] ? _t('(You)', '(Εσείς)') : '' ?>
                            </div>
                            <div style="word-wrap: break-word;"><?= nl2br(h($msg['message'])) ?></div>
                            <div class="text-<?= $msg['user_id'] == $user['id'] ? 'white-50' : 'muted' ?> mt-1" style="font-size: 0.75rem;">
                                <?= formatDateTime($msg['created_at']) ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            <div id="chatEnd"></div>
        </div>
        
        <form method="post" id="chatForm">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="send_chat_message">
            <div class="mb-2">
                <textarea class="form-control" name="message" id="chatMessage" rows="3" placeholder="<?= _t('Write your message...', 'Γράψτε το μήνυμά σας...') ?>" required style="resize: vertical;"></textarea>
            </div>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-send"></i> <?= _t('Send', 'Αποστολή') ?>
            </button>
        </form>
    </div>
</div>

<script>
// Auto-scroll to bottom of chat on load
document.addEventListener('DOMContentLoaded', function() {
    const chatMessages = document.querySelector('.chat-messages');
    if (chatMessages) {
        chatMessages.scrollTop = chatMessages.scrollHeight;
    }
    
    // Scroll to chat if hash is #chat
    if (window.location.hash === '#chat') {
        document.getElementById('chat').scrollIntoView({ behavior: 'smooth' });
    }

});
</script>
<?php endif; ?>

<?php if ($canViewRideEvents): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var csrfToken = <?= json_encode(csrfToken()) ?>;

    function resolveEvent(eventId) {
        var body = new URLSearchParams({ csrf_token: csrfToken, event_id: eventId });
        return fetch('api-ride-event-resolve.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
            body: body
        }).then(function(response) { return response.json(); });
    }

    document.querySelectorAll('.ride-resolve-btn').forEach(function(button) {
        button.addEventListener('click', function() {
            var eventId = button.getAttribute('data-event-id');
            button.disabled = true;
            resolveEvent(eventId)
                .then(function(data) {
                    if (!data.ok) {
                        alert(data.error || <?= json_encode(_t('Failed to resolve event.', 'Δεν επιλύθηκε το συμβάν.')) ?>);
                        button.disabled = false;
                        return;
                    }
                    window.location.reload();
                })
                .catch(function() {
                    alert(<?= json_encode(_t('Failed to resolve event.', 'Δεν επιλύθηκε το συμβάν.')) ?>);
                    button.disabled = false;
                });
        });
    });

    var selectAll = document.getElementById('ride-event-select-all');
    var bulkResolveBtn = document.getElementById('ride-event-bulk-resolve-btn');
    var checkboxes = document.querySelectorAll('.ride-event-checkbox');

    function updateBulkResolveVisibility() {
        var anyChecked = Array.prototype.some.call(checkboxes, function(cb) { return cb.checked; });
        bulkResolveBtn.classList.toggle('d-none', !anyChecked);
    }

    if (selectAll) {
        selectAll.addEventListener('change', function() {
            checkboxes.forEach(function(cb) { cb.checked = selectAll.checked; });
            updateBulkResolveVisibility();
        });
    }

    checkboxes.forEach(function(cb) {
        cb.addEventListener('change', function() {
            if (!cb.checked && selectAll) {
                selectAll.checked = false;
            }
            updateBulkResolveVisibility();
        });
    });

    if (bulkResolveBtn) {
        bulkResolveBtn.addEventListener('click', function() {
            var eventIds = Array.prototype.filter.call(checkboxes, function(cb) { return cb.checked; })
                .map(function(cb) { return cb.value; });
            if (eventIds.length === 0) {
                return;
            }
            bulkResolveBtn.disabled = true;
            Promise.all(eventIds.map(resolveEvent))
                .then(function(results) {
                    var failed = results.filter(function(data) { return !data.ok; });
                    if (failed.length > 0) {
                        alert(<?= json_encode(_t('Failed to resolve ', 'Δεν επιλύθηκαν ')) ?> + failed.length + <?= json_encode(_t(' of ', ' από ')) ?> + eventIds.length + <?= json_encode(_t(' events.', ' συμβάντα.')) ?>);
                        bulkResolveBtn.disabled = false;
                        return;
                    }
                    window.location.reload();
                })
                .catch(function() {
                    alert(<?= json_encode(_t('Failed to resolve selected events.', 'Δεν επιλύθηκαν τα επιλεγμένα συμβάντα.')) ?>);
                    bulkResolveBtn.disabled = false;
                });
        });
    }
});
</script>
<?php endif; ?>

<?php if ($hasSingleMissionMap || $isMultiDayMission || $hasReplayData): ?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="<?= rtrim(BASE_URL, '/') ?>/assets/js/ride-replay.js?v=<?= APP_VERSION ?>"></script>
<?php if (!$isMultiDayMission): ?>
<script>
window.easyRideReplayData = <?= json_encode($actualRideReplayData, JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php endif; ?>
<?php if ($hasSingleMissionMap): ?>
<script>
(function () {
    var lat = <?= !empty($mission['latitude']) ? (float)$mission['latitude'] : 'null' ?>;
    var lng = <?= !empty($mission['longitude']) ? (float)$mission['longitude'] : 'null' ?>;
    var label = <?= json_encode($mission['location']) ?>;
    var routePoints = <?= json_encode($routePoints, JSON_UNESCAPED_UNICODE) ?>;
    var routeGeometry = <?= json_encode($routeGeometry) ?>;
    var center = routePoints.length ? [routePoints[0].lat, routePoints[0].lng] : [lat, lng];
    var map = L.map('missionMap', { zoomControl: true, scrollWheelZoom: false }).setView(center, 15);
    function esc(value) {
        return String(value || '').replace(/[&<>"']/g, function(ch) {
            return {'&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#039;'}[ch];
        });
    }
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        maxZoom: 19
    }).addTo(map);
    if (lat !== null && lng !== null) {
        L.marker([lat, lng]).addTo(map).bindPopup(label);
    }
    if (routePoints.length) {
        var routeLatLngs = routePoints.map(function(point) { return [point.lat, point.lng]; });
        // Via-points shape the line (kept in routeLatLngs/routeGeometry above)
        // but aren't real stops — no numbered marker/popup for them.
        var stops = routePoints.filter(function(point) { return !point.is_via; });
        stops.forEach(function(point, index) {
            var popup = '<strong>' + esc(point.title || (<?= json_encode(_t('Stop ', 'Σημείο ')) ?> + (index + 1))) + '</strong>';
            if (point.scheduled_time) popup += '<br>' + <?= json_encode(_t('Time: ', 'Ώρα: ')) ?> + esc(point.scheduled_time);
            if (point.stop_minutes > 0) popup += '<br>' + <?= json_encode(_t('Stop: ', 'Στάση: ')) ?> + parseInt(point.stop_minutes, 10) + <?= json_encode(_t(' min', ' λεπτά')) ?>;
            if (point.notes) popup += '<br><small>' + esc(point.notes) + '</small>';
            L.circleMarker([point.lat, point.lng], {
                radius: 5,
                color: '#0d6efd',
                fillColor: '#0d6efd',
                fillOpacity: 0.9,
                weight: 2
            }).addTo(map).bindTooltip(String(index + 1), {
                permanent: true,
                direction: 'center',
                className: 'route-point-label'
            }).bindPopup(popup);
        });
        if (routeLatLngs.length >= 2) {
            L.polyline(routeGeometry.length >= 2 ? routeGeometry : routeLatLngs, {
                color: '#0d6efd',
                weight: 5,
                opacity: 0.85
            }).addTo(map);
        }
        map.fitBounds(L.latLngBounds(routeGeometry.length >= 2 ? routeGeometry.concat(routeLatLngs) : routeLatLngs), { padding: [25, 25] });
    }
    setTimeout(function() { map.invalidateSize(); }, 150);
})();
</script>
<?php endif; ?>

<?php if ($isMultiDayMission): ?>
<script>
(function () {
    var days = <?= json_encode(array_map(function ($day) {
        return [
            'day_number' => (int)$day['day_number'],
            'date_label' => $day['date_label'],
            'overnight_notes' => (string)($day['overnight_notes'] ?? ''),
            'directions_url' => (string)($day['directions_url'] ?? ''),
            'points' => $day['route_points_decoded'],
            'geometry' => $day['geometry'],
            'metrics' => [
                'distance_label' => (string)($day['metrics']['distance_label'] ?? ''),
                'moving_label' => (string)($day['metrics']['moving_label'] ?? ''),
                'stop_label' => (string)($day['metrics']['stop_label'] ?? ''),
                'total_label' => (string)($day['metrics']['total_label'] ?? ''),
                'provider' => (string)($day['metrics']['provider'] ?? 'estimate'),
            ],
            'replay' => [
                'mode' => $day['actual_replay']['mode'] ?? 'actual',
                'tracks' => $day['actual_replay']['tracks'] ?? [],
                'events' => $day['actual_replay']['events'] ?? [],
                'referenceRoute' => $day['actual_replay']['referenceRoute'] ?? [],
                'startTime' => $day['actual_replay']['startTime'] ?? null,
                'endTime' => $day['actual_replay']['endTime'] ?? null,
                'durationSeconds' => (int)($day['actual_replay']['durationSeconds'] ?? 0),
                'distanceMeters' => (float)($day['actual_replay']['distanceMeters'] ?? 0),
                'totalMinutes' => (int)($day['actual_replay']['totalMinutes'] ?? 0),
                'hasActualData' => !empty($day['actual_replay']['hasActualData']),
            ],
        ];
    }, $missionDays), JSON_UNESCAPED_UNICODE) ?>;
    var fallbackLat = <?= !empty($mission['latitude']) ? (float)$mission['latitude'] : 'null' ?>;
    var fallbackLng = <?= !empty($mission['longitude']) ? (float)$mission['longitude'] : 'null' ?>;

    var map = null;
    var markers = [];
    var polyline = null;

    function esc(value) {
        return String(value || '').replace(/[&<>"']/g, function(ch) {
            return {'&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#039;'}[ch];
        });
    }

    function findDay(dayNumber) {
        for (var i = 0; i < days.length; i++) {
            if (days[i].day_number === dayNumber) return days[i];
        }
        return null;
    }

    function formatMetricsHtml(day) {
        if (!day.points.length) {
            return '<span class="text-muted small">' + <?= json_encode(_t('No route points have been set for this day.', 'Δεν έχουν οριστεί σημεία διαδρομής για αυτή τη μέρα.')) ?> + '</span>';
        }
        var html = '<span class="badge bg-light text-dark border"><i class="bi bi-signpost-2 me-1"></i>' + esc(day.metrics.distance_label) + '</span>';
        html += '<span class="badge bg-light text-dark border"><i class="bi bi-stopwatch me-1"></i>' + <?= json_encode(_t('Riding ', 'Οδήγηση ')) ?> + esc(day.metrics.moving_label) + '</span>';
        html += '<span class="badge bg-warning text-dark"><i class="bi bi-cup-hot me-1"></i>' + <?= json_encode(_t('Stops ', 'Στάσεις ')) ?> + esc(day.metrics.stop_label) + '</span>';
        html += '<span class="badge bg-primary"><i class="bi bi-clock-history me-1"></i>' + <?= json_encode(_t('Total ', 'Σύνολο ')) ?> + esc(day.metrics.total_label) + '</span>';
        html += day.metrics.provider === 'google'
            ? '<span class="text-success align-self-center"><i class="bi bi-google me-1"></i>' + <?= json_encode(_t('Route via Google.', 'Διαδρομή μέσω Google.')) ?> + '</span>'
            : '<span class="text-muted align-self-center">' + <?= json_encode(_t('Straight-line estimate.', 'Εκτίμηση σε ευθεία γραμμή.')) ?> + '</span>';
        return html;
    }

    function formatTimelineHtml(day) {
        if (!day.points.length) {
            return '<div class="list-group-item text-muted small">' + <?= json_encode(_t('No route points have been set.', 'Δεν έχουν οριστεί σημεία διαδρομής.')) ?> + '</div>';
        }
        return day.points.map(function(point, idx) {
            var extras = '';
            if (point.scheduled_time) extras += '<span class="badge bg-light text-dark border"><i class="bi bi-clock me-1"></i>' + esc(point.scheduled_time) + '</span>';
            if (point.stop_minutes > 0) extras += '<span class="badge bg-warning text-dark"><i class="bi bi-cup-hot me-1"></i>' + <?= json_encode(_t('Stop ', 'Στάση ')) ?> + parseInt(point.stop_minutes, 10) + '\'</span>';
            var notes = point.notes ? '<div class="text-muted small mt-1">' + esc(point.notes).replace(/\n/g, '<br>') + '</div>' : '';
            return '<div class="list-group-item"><div class="d-flex gap-2">' +
                '<span class="badge bg-primary rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width:28px;height:28px;">' + (idx + 1) + '</span>' +
                '<div class="flex-grow-1"><div class="d-flex flex-wrap align-items-center gap-2"><strong>' + esc(point.title || (<?= json_encode(_t('Stop ', 'Σημείο ')) ?> + (idx + 1))) + '</strong>' + extras + '</div>' + notes + '</div>' +
                '</div></div>';
        }).join('');
    }

    function renderDay(dayNumber) {
        var day = findDay(dayNumber);
        if (!day) return;

        document.querySelectorAll('#missionDayViewTabs .nav-link').forEach(function(tab) {
            tab.classList.toggle('active', parseInt(tab.dataset.dayNumber, 10) === dayNumber);
        });

        document.getElementById('dayViewDate').textContent = day.date_label;

        var overnightWrap = document.getElementById('dayViewOvernight');
        if (day.overnight_notes) {
            overnightWrap.style.display = '';
            document.getElementById('dayViewOvernightText').textContent = day.overnight_notes;
        } else {
            overnightWrap.style.display = 'none';
        }

        var navBtn = document.getElementById('dayViewNavBtn');
        if (day.directions_url) {
            navBtn.href = day.directions_url;
            navBtn.style.display = '';
        } else {
            navBtn.style.display = 'none';
        }

        var replayBtn = document.getElementById('dayViewReplayBtn');
        if (day.replay && day.replay.hasActualData) {
            window.easyDayReplayData = day.replay;
            document.getElementById('dayReplayDayLabel').textContent = day.date_label;
            replayBtn.style.display = '';
        } else {
            window.easyDayReplayData = null;
            replayBtn.style.display = 'none';
        }

        document.getElementById('dayViewMetrics').innerHTML = formatMetricsHtml(day);
        document.getElementById('dayViewTimeline').innerHTML = formatTimelineHtml(day);

        markers.forEach(function(m) { m.remove(); });
        markers = [];
        if (polyline) { polyline.remove(); polyline = null; }

        var latLngs = day.points.map(function(p) { return [p.lat, p.lng]; });
        latLngs.forEach(function(latLng, index) {
            var point = day.points[index];
            var popup = '<strong>' + esc(point.title || (<?= json_encode(_t('Stop ', 'Σημείο ')) ?> + (index + 1))) + '</strong>';
            if (point.notes) popup += '<br><small>' + esc(point.notes) + '</small>';
            var marker = L.circleMarker(latLng, {
                radius: 5, color: '#0d6efd', fillColor: '#0d6efd', fillOpacity: 0.9, weight: 2
            }).addTo(map).bindTooltip(String(index + 1), { permanent: true, direction: 'center', className: 'route-point-label' }).bindPopup(popup);
            markers.push(marker);
        });

        if (latLngs.length >= 2) {
            polyline = L.polyline(day.geometry.length >= 2 ? day.geometry : latLngs, { color: '#0d6efd', weight: 5, opacity: 0.85 }).addTo(map);
        }

        if (latLngs.length) {
            map.fitBounds(L.latLngBounds(day.geometry.length >= 2 ? day.geometry.concat(latLngs) : latLngs), { padding: [25, 25] });
        } else if (fallbackLat !== null) {
            map.setView([fallbackLat, fallbackLng], 13);
        } else {
            map.setView([35.3387, 25.1442], 9);
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        map = L.map('dayViewMap', { zoomControl: true, scrollWheelZoom: false }).setView([35.3387, 25.1442], 9);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
            maxZoom: 19
        }).addTo(map);

        document.querySelectorAll('#missionDayViewTabs .nav-link').forEach(function(tab) {
            tab.addEventListener('click', function(e) {
                e.preventDefault();
                renderDay(parseInt(tab.dataset.dayNumber, 10));
            });
        });

        var dayReplayModal = document.getElementById('dayReplayModal');
        if (dayReplayModal && window.initRideReplayController) {
            window.initRideReplayController({
                modalEl: dayReplayModal,
                elIds: {
                    map: 'dayReplayMap',
                    km: 'dayReplayKm',
                    time: 'dayReplayTime',
                    scrubber: 'dayReplayScrubber',
                    playPause: 'dayReplayPlayPause',
                    restart: 'dayReplayRestart',
                    legend: 'dayReplayLegend',
                    timeline: 'dayReplayTimeline'
                },
                getData: function () { return window.easyDayReplayData || null; }
            });
        }

        if (days.length) {
            renderDay(days[0].day_number);
        }
        setTimeout(function() { map.invalidateSize(); }, 150);
    });
})();
</script>
<?php endif; ?>

<?php endif; ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var switches = document.querySelectorAll('.mission-gps-switch');
    if (!switches.length) return;
    var csrfInput = document.querySelector('input[name="csrf_token"]');
    var csrfToken = csrfInput ? csrfInput.value : '';
    switches.forEach(function(sw) {
        sw.addEventListener('change', async function() {
            var prId = sw.getAttribute('data-participation-id');
            var enable = sw.checked ? '1' : '0';
            sw.disabled = true;
            try {
                var fd = new FormData();
                fd.append('csrf_token', csrfToken);
                fd.append('action', 'toggle_participant_gps');
                fd.append('participation_id', prId);
                fd.append('gps_enabled', enable);
                fd.append('ajax', '1');
                var resp = await fetch('mission-view.php?id=<?= (int)$id ?>', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: fd
                });
                var data = await resp.json();
                if (!data.ok) {
                    sw.checked = !sw.checked;
                    alert(data.error || 'Error updating GPS switch');
                } else {
                    var lbl = document.querySelector('label[for="' + sw.id + '"]');
                    if (lbl) {
                        lbl.textContent = sw.checked ? 'GPS ON' : 'GPS OFF';
                        lbl.classList.toggle('text-primary', sw.checked);
                        lbl.classList.toggle('text-muted', !sw.checked);
                    }
                    if (data.quota) {
                        var usedEl = document.getElementById('gpsUsedCount');
                        if (usedEl) usedEl.textContent = data.quota.used_total;
                        var limitFull = (data.quota.limit > 0 && data.quota.remaining === 0);
                        switches.forEach(function(other) {
                            if (!other.checked) {
                                other.disabled = limitFull || (other.dataset.inactive === '1');
                            }
                        });
                    }
                }
            } catch (err) {
                sw.checked = !sw.checked;
                alert(<?= json_encode(_t('Network error updating GPS switch', 'Σφάλμα δικτύου κατά την ενημέρωση διακόπτη GPS')) ?>);
            } finally {
                if (sw.checked) sw.disabled = false;
                else {
                    var usedEl2 = document.getElementById('gpsUsedCount');
                    var quotaLimit = <?= (int)($gpsQuota['limit'] ?? 0) ?>;
                    var usedNow = usedEl2 ? parseInt(usedEl2.textContent || '0', 10) : 0;
                    sw.disabled = (quotaLimit > 0 && usedNow >= quotaLimit);
                }
            }
        });
    });
});
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
