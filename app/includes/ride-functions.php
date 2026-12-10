<?php
/**
 * EasyRide - Ride Mode helpers
 */

if (!defined('VOLUNTEEROPS')) {
    die('Direct access not permitted');
}

/**
 * Return Ride Mode schema capabilities without repeatedly querying
 * INFORMATION_SCHEMA during live polling. APCu shares the result across PHP
 * requests when available; the static fallback keeps one request consistent.
 */
function rideSchemaCapabilities(): array {
    static $capabilities = null;
    if ($capabilities !== null) {
        return $capabilities;
    }

    $tenantKey = defined('EASYRIDE_TENANT_SLUG') ? EASYRIDE_TENANT_SLUG : 'default';
    $cacheKey = 'easyride:ride-schema:' . $tenantKey . ':' . (defined('DB_SCHEMA_VERSION') ? DB_SCHEMA_VERSION : 'current');
    if (function_exists('apcu_fetch')) {
        $cached = apcu_fetch($cacheKey, $hit);
        if ($hit && is_array($cached)) {
            return $capabilities = $cached;
        }
    }

    $capabilities = [
        'member_pings' => ['exists' => false, 'columns' => []],
        'ride_events' => ['exists' => false, 'columns' => []],
        'ride_checklist_items' => ['exists' => false, 'columns' => []],
        'ride_rider_checklist' => ['exists' => false, 'columns' => []],
        'participation_requests' => ['exists' => false, 'columns' => []],
        'missions' => ['exists' => false, 'columns' => []],
    ];

    try {
        $rows = dbFetchAll(
            "SELECT TABLE_NAME, COLUMN_NAME
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME IN ('member_pings', 'ride_events', 'ride_checklist_items', 'ride_rider_checklist', 'participation_requests', 'missions')"
        );
        $activePrefix = function_exists('appTenantTablePrefix') ? appTenantTablePrefix() : (defined('DEMO_TABLE_PREFIX') ? (string)DEMO_TABLE_PREFIX : '');
        foreach ($rows as $row) {
            $table = (string)$row['TABLE_NAME'];
            if ($activePrefix !== '' && str_starts_with($table, $activePrefix)) {
                $table = substr($table, strlen($activePrefix));
            }
            if (!isset($capabilities[$table])) {
                continue;
            }
            $capabilities[$table]['exists'] = true;
            $capabilities[$table]['columns'][(string)$row['COLUMN_NAME']] = true;
        }
    } catch (Exception $e) {
        // Callers gracefully disable optional Ride Mode features when absent.
    }

    if (function_exists('apcu_store')) {
        apcu_store($cacheKey, $capabilities, 300);
    }

    return $capabilities;
}

function rideSchemaHasColumn(string $table, string $column): bool {
    $capabilities = rideSchemaCapabilities();
    return !empty($capabilities[$table]['columns'][$column]);
}

function rideHasGpsEnabledColumn(): bool {
    return rideSchemaHasColumn('participation_requests', 'gps_enabled');
}

function rideHasStartedAtColumn(): bool {
    return rideSchemaHasColumn('missions', 'ride_started_at');
}

function rideDataCacheKey(int $missionId): string {
    $tenantKey = defined('EASYRIDE_TENANT_SLUG')
        ? EASYRIDE_TENANT_SLUG
        : (defined('DB_NAME') ? DB_NAME : 'default');
    $safeTenant = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string)$tenantKey);
    return "easyride_ridedata_{$safeTenant}_{$missionId}";
}

function rideDataCacheFilePath(int $missionId): string {
    $dir = dirname(__DIR__) . '/logs/ride-cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    return $dir . '/' . rideDataCacheKey($missionId) . '.json';
}

/**
 * Returns cached api-ride-data payload (TTL 3s) from APCu or JSON file, or null on miss.
 */
function rideDataCacheGet(int $missionId): ?array {
    $key = rideDataCacheKey($missionId);
    if (function_exists('apcu_enabled') && apcu_enabled() && function_exists('apcu_fetch')) {
        $hit = false;
        $val = apcu_fetch($key, $hit);
        if ($hit && is_array($val)) {
            return $val;
        }
    }

    $file = rideDataCacheFilePath($missionId);
    if (is_file($file)) {
        $raw = @file_get_contents($file);
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && isset($decoded['_expires_at'], $decoded['payload']) && (float)$decoded['_expires_at'] >= microtime(true)) {
                return $decoded['payload'];
            }
        }
    }
    return null;
}

/**
 * Stores api-ride-data payload in APCu and JSON file cache for 2-3 seconds.
 */
function rideDataCacheSet(int $missionId, array $payload, int $ttlSeconds = 3): void {
    $key = rideDataCacheKey($missionId);
    if (function_exists('apcu_enabled') && apcu_enabled() && function_exists('apcu_store')) {
        @apcu_store($key, $payload, $ttlSeconds);
    }

    $file = rideDataCacheFilePath($missionId);
    $envelope = json_encode([
        '_expires_at' => microtime(true) + $ttlSeconds,
        'payload'     => $payload,
    ], JSON_UNESCAPED_UNICODE);
    if ($envelope !== false) {
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $envelope, LOCK_EX) !== false) {
            @rename($tmp, $file);
        } else {
            @unlink($tmp);
        }
    }
}

/**
 * Invalidates cached api-ride-data payload immediately on telemetry/command changes.
 */
function rideDataCacheInvalidate(int $missionId): void {
    $key = rideDataCacheKey($missionId);
    if (function_exists('apcu_enabled') && apcu_enabled() && function_exists('apcu_delete')) {
        @apcu_delete($key);
    }
    $file = rideDataCacheFilePath($missionId);
    if (is_file($file)) {
        @unlink($file);
    }
}

function getClubGpsQuotaLimit(): int {
    if (function_exists('easyride_max_radar_riders')) {
        return easyride_max_radar_riders();
    }
    return 0;
}

/**
 * Calculates shared Live GPS slot usage across all active rides on the same calendar day / overlapping window.
 */
function getSharedGpsQuotaUsage(int $missionId, ?int $shiftId = null): array {
    $limit = getClubGpsQuotaLimit();
    $result = [
        'limit'               => $limit,
        'used_total'          => 0,
        'used_this_mission'   => 0,
        'used_other_missions' => 0,
        'remaining'           => $limit > 0 ? $limit : null,
        'enabled_member_ids'  => [],
    ];

    if (!rideHasGpsEnabledColumn()) {
        return $result;
    }

    $targetStart = null;
    $targetEnd   = null;
    if ($shiftId !== null && $shiftId > 0) {
        $sRow = dbFetchOne("SELECT DATE(start_time) AS d_start, DATE(end_time) AS d_end FROM shifts WHERE id = ?", [$shiftId]);
        if ($sRow) {
            $targetStart = $sRow['d_start'];
            $targetEnd   = $sRow['d_end'];
        }
    }
    if ($targetStart === null) {
        $mRow = dbFetchOne("SELECT DATE(start_datetime) AS d_start, DATE(end_datetime) AS d_end FROM missions WHERE id = ?", [$missionId]);
        if ($mRow) {
            $targetStart = $mRow['d_start'];
            $targetEnd   = $mRow['d_end'];
        }
    }
    if ($targetStart === null || $targetEnd === null) {
        $targetStart = date('Y-m-d');
        $targetEnd   = date('Y-m-d');
    }

    $rows = dbFetchAll(
        "SELECT DISTINCT pr.member_id, s.mission_id
         FROM participation_requests pr
         JOIN shifts s ON s.id = pr.shift_id
         JOIN missions m ON m.id = s.mission_id
         WHERE pr.status = ?
           AND pr.gps_enabled = 1
           AND m.deleted_at IS NULL
           AND m.status IN (?, ?)
           AND DATE(s.start_time) <= ?
           AND DATE(s.end_time) >= ?",
        [PARTICIPATION_APPROVED, STATUS_OPEN, STATUS_CLOSED, $targetEnd, $targetStart]
    );

    $allMemberIds = [];
    $thisMemberIds = [];
    $otherMemberIds = [];
    foreach ($rows as $r) {
        $uid = (int)$r['member_id'];
        $mid = (int)$r['mission_id'];
        $allMemberIds[$uid] = true;
        if ($mid === $missionId) {
            $thisMemberIds[$uid] = true;
        } else {
            $otherMemberIds[$uid] = true;
        }
    }

    $usedTotal = count($allMemberIds);
    $usedThis  = count($thisMemberIds);
    $usedOther = count(array_diff_key($otherMemberIds, $thisMemberIds));

    $result['used_total']          = $usedTotal;
    $result['used_this_mission']   = $usedThis;
    $result['used_other_missions'] = $usedOther;
    $result['remaining']           = $limit > 0 ? max(0, $limit - $usedTotal) : null;
    $result['enabled_member_ids']  = array_keys($allMemberIds);

    return $result;
}

/**
 * Enables or disables a participant's Live GPS switch while enforcing the shared club-wide GPS quota.
 */
function toggleParticipantGps(int $participationId, bool $enable, int $actorUserId = 0): array {
    if (!rideHasGpsEnabledColumn()) {
        return ['ok' => false, 'error' => _t('Database migration pending for GPS switches.', 'Απαιτείται migration βάσης για τα GPS switches.')];
    }

    $pr = dbFetchOne(
        "SELECT pr.id, pr.shift_id, pr.member_id, pr.status, pr.gps_enabled,
                s.mission_id, u.name AS member_name, u.is_active, u.deleted_at
         FROM participation_requests pr
         JOIN shifts s ON s.id = pr.shift_id
         JOIN users u ON u.id = pr.member_id
         WHERE pr.id = ?
         LIMIT 1",
        [$participationId]
    );

    if (!$pr) {
        return ['ok' => false, 'error' => _t('Participation not found.', 'Η συμμετοχή δεν βρέθηκε.')];
    }
    if ($pr['status'] !== PARTICIPATION_APPROVED) {
        return ['ok' => false, 'error' => _t('Only approved participants can use Live GPS.', 'Μόνο εγκεκριμένοι συμμετέχοντες μπορούν να έχουν Live GPS.')];
    }

    $missionId = (int)$pr['mission_id'];
    $shiftId   = (int)$pr['shift_id'];
    $memberId  = (int)$pr['member_id'];

    if ($enable) {
        if (empty($pr['is_active']) || !empty($pr['deleted_at'])) {
            return ['ok' => false, 'error' => _t('Inactive or deleted members cannot be assigned Live GPS.', 'Ανενεργά ή διαγραμμένα μέλη δεν μπορούν να πάρουν Live GPS.')];
        }
        $quota = getSharedGpsQuotaUsage($missionId, $shiftId);
        $alreadyCountedToday = in_array($memberId, $quota['enabled_member_ids'], true);
        if ($quota['limit'] > 0 && !$alreadyCountedToday && $quota['used_total'] >= $quota['limit']) {
            return [
                'ok'    => false,
                'error' => _t(
                    "Live GPS slot limit reached ({$quota['used_total']}/{$quota['limit']} active across today's rides).",
                    "Συμπληρώθηκε το όριο θέσεων Live GPS ({$quota['used_total']}/{$quota['limit']} ενεργές στις σημερινές δράσεις)."
                ),
                'quota' => $quota,
            ];
        }
    }

    // Keep all approved shifts of this member in the same mission synchronized
    dbExecute(
        "UPDATE participation_requests pr
         JOIN shifts s ON s.id = pr.shift_id
         SET pr.gps_enabled = ?, pr.updated_at = NOW()
         WHERE s.mission_id = ? AND pr.member_id = ? AND pr.status = ?",
        [$enable ? 1 : 0, $missionId, $memberId, PARTICIPATION_APPROVED]
    );

    rideDataCacheInvalidate($missionId);
    if (function_exists('logAudit')) {
        logAudit($enable ? 'enable_participant_gps' : 'disable_participant_gps', 'participation_requests', $participationId, "mission_id={$missionId}, member_id={$memberId}");
    }

    return [
        'ok'          => true,
        'gps_enabled' => $enable,
        'member_id'   => $memberId,
        'member_name' => $pr['member_name'],
        'quota'       => getSharedGpsQuotaUsage($missionId, $shiftId),
    ];
}

function rideStatusOptions(): array {
    return [
        'on_way'      => ['label' => function_exists('__') ? __('ride_status_on_way') : 'Rolling', 'icon' => 'bi-signpost-2-fill', 'color' => '#fd7e14'],
        'on_site'     => ['label' => function_exists('__') ? __('ride_status_on_site') : 'Pit Stop', 'icon' => 'bi-cup-hot-fill', 'color' => '#198754'],
        'needs_help'  => ['label' => function_exists('__') ? __('ride_status_sos') : 'SOS', 'icon' => 'bi-exclamation-octagon-fill', 'color' => '#dc3545'],
        'breakdown'   => ['label' => function_exists('__') ? __('ride_status_breakdown') : 'Breakdown', 'icon' => 'bi-tools', 'color' => '#6f42c1'],
        'left_behind' => ['label' => function_exists('__') ? __('ride_status_left_behind') : 'Behind', 'icon' => 'bi-person-dash-fill', 'color' => '#0dcaf0'],
        'ok'          => ['label' => function_exists('__') ? __('ride_status_ok') : 'OK', 'icon' => 'bi-check-circle-fill', 'color' => '#20c997'],
    ];
}

function normalizeRideRoutePoints($raw): array {
    $points = is_array($raw) ? $raw : json_decode($raw ?? '[]', true);
    if (!is_array($points)) {
        return [];
    }

    $points = array_filter($points, function ($point) {
        return is_array($point)
            && isset($point['lat'], $point['lng'])
            && is_numeric($point['lat'])
            && is_numeric($point['lng']);
    });

    return array_values(array_map(function ($point) {
        return [
            'lat' => (float)$point['lat'],
            'lng' => (float)$point['lng'],
            'title' => trim((string)($point['title'] ?? '')),
            'scheduled_time' => trim((string)($point['scheduled_time'] ?? '')),
            'stop_minutes' => max(0, (int)($point['stop_minutes'] ?? 0)),
            'notes' => trim((string)($point['notes'] ?? '')),
            // Via-points only shape the routed path (Google Directions
            // waypoint) — they're never a numbered "stop". Callers that
            // render an itinerary/stop list must filter these out; callers
            // building a routable path (buildRideDirectionsUrl, the map
            // line itself) correctly keep them.
            'is_via' => !empty($point['is_via']),
        ];
    }, $points));
}

/**
 * The subset of normalizeRideRoutePoints() output that represents a real,
 * numbered stop — i.e. everywhere that renders an itinerary/stop list to a
 * human should filter through this, not iterate route points directly.
 */
function rideItineraryStops(array $routePoints): array {
    return array_values(array_filter($routePoints, fn($point) => empty($point['is_via'])));
}

function buildRideDirectionsUrl(array $routePoints): string {
    if (count($routePoints) < 2) {
        return '';
    }

    $origin = $routePoints[0]['lat'] . ',' . $routePoints[0]['lng'];
    $destinationPoint = $routePoints[count($routePoints) - 1];
    $destination = $destinationPoint['lat'] . ',' . $destinationPoint['lng'];
    $waypoints = array_slice($routePoints, 1, -1);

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

function getRideMission(int $missionId): ?array {
    return dbFetchOne(
        "SELECT m.*, u.name as responsible_name, sw.name as sweeper_name,
                mt.off_route_threshold_meters as type_off_route_threshold_meters,
                mt.stationary_window_minutes as type_stationary_window_minutes,
                mt.stationary_threshold_meters as type_stationary_threshold_meters
         FROM missions m
         LEFT JOIN users u ON u.id = m.responsible_user_id
         LEFT JOIN users sw ON sw.id = m.sweeper_user_id
         LEFT JOIN mission_types mt ON mt.id = m.mission_type_id
         WHERE m.id = ? AND m.deleted_at IS NULL",
        [$missionId]
    );
}

/**
 * Ride safety thresholds for a mission: each falls back to the app-wide
 * default unless the mission's own type overrides it (e.g. a slow
 * photo-stop ride vs. a rally need different stationary sensitivity).
 */
function rideSafetyThresholds(array $mission): array {
    return [
        'off_route_threshold_meters' => is_numeric($mission['type_off_route_threshold_meters'] ?? null)
            ? (int)$mission['type_off_route_threshold_meters'] : (int)getSetting('ride_off_route_threshold_meters', 350),
        'stationary_window_minutes' => is_numeric($mission['type_stationary_window_minutes'] ?? null)
            ? (int)$mission['type_stationary_window_minutes'] : (int)getSetting('ride_stationary_window_minutes', 5),
        'stationary_threshold_meters' => is_numeric($mission['type_stationary_threshold_meters'] ?? null)
            ? (int)$mission['type_stationary_threshold_meters'] : (int)getSetting('ride_stationary_threshold_meters', 35),
    ];
}

/**
 * Answers for the passed-in $user, NOT for whoever happens to own the
 * current session. That distinction used to be silently broken: three of
 * the branches below went through isSystemAdmin() / isAdmin() /
 * hasPagePermission(), every one of which reads $_SESSION and ignores its
 * caller's $user entirely — so handing this function somebody else's row
 * returned the caller's own privileges under that other person's name.
 * Nothing passes a non-session user today, which is exactly why it was
 * worth closing before something did. getRideControllerUserIds() remains
 * the batch equivalent for "who else counts as a controller".
 *
 * Controller rights come from exactly three places, and only these:
 *   1. Being an admin (SYSTEM_ADMIN / DEPARTMENT_ADMIN).
 *   2. Holding a custom role granted the explicit ops_dashboard permission.
 *   3. Being THIS mission's Υπεύθυνος Δράσης (missions.responsible_user_id),
 *      set per mission in mission-form.php. That person gets the full
 *      admin-equivalent Ride Control for their own ride and nothing beyond
 *      it. An admin who is also named responsible gains nothing extra and
 *      loses nothing — they already qualify under (1), and
 *      getRideControllerUserIds() returns one row per user, so they are
 *      not notified twice either.
 *
 * The Ουραγός (missions.sweeper_user_id) is deliberately NOT in that list.
 * It is a label: it changes the wording and severity of the group-cohesion
 * alert about that rider (api-ride-data.php) and nothing else, so a sweeper
 * has exactly a normal participant's rights.
 *
 * ROLE_SHIFT_LEADER ("Road Captain") used to be a fourth, mission-agnostic
 * branch here — a blanket grant over every ride in the system. It was
 * removed on 2026-09-11: that role is legacy, hidden from every role
 * selector in the app ("Legacy roles hidden — replaced by custom roles",
 * member-form.php) and superseded by per-mission responsibility plus custom
 * roles. Anyone who still needs cross-ride access gets a custom role with
 * ops_dashboard, which is the explicit, auditable way to grant it.
 */
function isRideController(array $mission, array $user): bool {
    $userId = (int)($user['id'] ?? 0);
    $isSessionUser = $userId > 0 && $userId === (int)getCurrentUserId();
    $role = (string)($user['role'] ?? '');

    // For the session user keep going through the helpers, so role-preview
    // mode still makes an admin see the app as the previewed role. For
    // anyone else read the role off their own row.
    $isAdminRole = $isSessionUser
        ? (isSystemAdmin() || isAdmin())
        : in_array($role, [ROLE_SYSTEM_ADMIN, ROLE_DEPARTMENT_ADMIN], true);

    // The operations permission is an explicit grant for custom roles; merely
    // having any custom role must never give access to live ride data.
    $hasOperationsPermission = $isSessionUser && hasPagePermission('ops_dashboard');

    return $isAdminRole
        || $hasOperationsPermission
        || ((int)($mission['responsible_user_id'] ?? 0) === $userId);
}

/**
 * Batch equivalent of isRideController() for every user at once, instead of
 * one session-bound user — hasPagePermission() only reads the current
 * session, so it can't tell us whether some OTHER user holds the
 * ops_dashboard permission. Used to decide who to push-notify.
 */
function getRideControllerUserIds(array $mission): array {
    $responsibleUserId = (int)($mission['responsible_user_id'] ?? 0);

    // Mirrors isRideController()'s three sources exactly — admin role, the
    // explicit ops_dashboard grant, or being this mission's Υπεύθυνος
    // Δράσης. One row per user, so an admin who is also the responsible
    // matches both branches and is still notified exactly once.
    $ids = dbFetchAll(
        "SELECT id FROM users
         WHERE is_active = 1
           AND (
               role IN (?, ?)
               OR id = ?
               OR custom_role_id IN (
                   SELECT DISTINCT role_id FROM custom_role_permissions WHERE page_slug = 'ops_dashboard'
               )
           )",
        [ROLE_SYSTEM_ADMIN, ROLE_DEPARTMENT_ADMIN, $responsibleUserId]
    );

    return array_map('intval', array_column($ids, 'id'));
}

/**
 * A danger-severity ride event (SOS) that stays unresolved past this many
 * minutes gets a one-time second push to every controller, not just
 * whoever was notified when it first happened — in case that person missed
 * it. escalated_at guards against re-sending on every poll.
 */
const RIDE_EVENT_ESCALATION_MINUTES = 5;

function escalateStaleRideEvents(int $missionId, array $mission): void {
    $staleEvents = dbFetchAll(
        "SELECT id, message FROM ride_events
         WHERE mission_id = ? AND severity = 'danger' AND resolved_at IS NULL AND escalated_at IS NULL
           AND created_at <= DATE_SUB(NOW(), INTERVAL ? MINUTE)",
        [$missionId, RIDE_EVENT_ESCALATION_MINUTES]
    );
    if (empty($staleEvents)) {
        return;
    }

    $controllerIds = getRideControllerUserIds($mission);
    foreach ($staleEvents as $event) {
        // Claim the escalation BEFORE sending, not after. This runs from
        // api-ride-data.php, which every open screen polls every 5s, so
        // several requests routinely read the same escalated_at IS NULL
        // row at the same instant; pushing first meant each of them sent
        // the whole controller list its own copy. The conditional UPDATE
        // is the atomic claim — only the request that actually flips the
        // column gets to notify anyone.
        $claimed = dbExecute(
            "UPDATE ride_events SET escalated_at = NOW() WHERE id = ? AND escalated_at IS NULL",
            [$event['id']]
        );
        if ($claimed === 0) {
            continue;
        }
        sendPushToUsers(
            $controllerIds,
            _t('Unresolved SOS: ', 'Ανεπίλυτο SOS: ') . $mission['title'],
            ($event['message'] ?: 'SOS') . _t(' — remains open for more than ' . RIDE_EVENT_ESCALATION_MINUTES . ' minutes', ' — παραμένει ανοιχτό πάνω από ' . RIDE_EVENT_ESCALATION_MINUTES . ' λεπτά'),
            ['tag' => 'ride-escalation-' . $event['id'], 'url' => './ride-mode.php?mission_id=' . $missionId]
        );
    }
}

/**
 * A sudden-deceleration event asks the rider "Are you OK?" (see
 * api-ride-safety-response.php). If they don't answer within the configured
 * window, escalate it to danger severity so it surfaces in the controller's
 * existing SOS alarm (that alarm already keys off severity, not event_type,
 * so this needs no separate controller-side handling). The severity change
 * itself is the one-time guard — once escalated it no longer matches
 * severity = 'warning' here, so this never re-fires for the same event.
 */
function escalateUnconfirmedDecelerationEvents(int $missionId, array $mission): void {
    $timeoutSeconds = (int)getSetting('ride_decel_confirm_timeout_seconds', 90);
    $staleEvents = dbFetchAll(
        "SELECT id, message, metadata FROM ride_events
         WHERE mission_id = ? AND event_type = 'sudden_deceleration' AND severity = 'warning'
           AND resolved_at IS NULL
           AND created_at <= DATE_SUB(NOW(), INTERVAL ? SECOND)",
        [$missionId, $timeoutSeconds]
    );
    if (empty($staleEvents)) {
        return;
    }

    $controllerIds = getRideControllerUserIds($mission);
    foreach ($staleEvents as $event) {
        $metadata = json_decode((string)$event['metadata'], true);
        if (!is_array($metadata)) {
            $metadata = [];
        }
        $metadata['response'] = 'timeout';
        $metadata['responded_at'] = date('c');

        // The severity flip is the one-time guard, so make it the atomic
        // claim too: re-assert 'warning' in the WHERE clause. Without it,
        // two of the many concurrent api-ride-data.php polls could both
        // read this row as still-warning and each push the whole
        // controller list.
        $claimed = dbExecute(
            "UPDATE ride_events SET severity = 'danger', metadata = ?
             WHERE id = ? AND severity = 'warning' AND resolved_at IS NULL",
            [json_encode($metadata, JSON_UNESCAPED_UNICODE), $event['id']]
        );
        if ($claimed === 0) {
            continue;
        }
        sendPushToUsers(
            $controllerIds,
            _t('No response: ', 'Χωρίς απάντηση: ') . $mission['title'],
            ($event['message'] ?: _t('Sudden deceleration', 'Απότομη επιβράδυνση')) . _t(' — did not answer "Are you OK?"', ' — δεν απάντησε στο "Είσαι καλά;"'),
            ['tag' => 'ride-event-' . $missionId, 'url' => './ride-mode.php?mission_id=' . $missionId]
        );
    }
}

/**
 * Signal combination (spec: "several simultaneous warning signals should
 * increase severity", not a single condition alone): a rider who is
 * confirmed stationary — the same live signal already used for the
 * "Ακίνητος" alert — while still having an UNANSWERED Sudden Deceleration
 * prompt is a stronger case than either signal alone. Escalate immediately
 * rather than waiting for the full confirmation timeout in
 * escalateUnconfirmedDecelerationEvents(). Cheap: only queries when the
 * caller has already determined this specific rider is stationary right now.
 */
function escalateDecelerationIfStationary(int $userId, int $missionId, array $mission): void {
    $event = dbFetchOne(
        "SELECT id, message, metadata FROM ride_events
         WHERE mission_id = ? AND user_id = ? AND event_type = 'sudden_deceleration'
           AND severity = 'warning' AND resolved_at IS NULL
         ORDER BY id DESC LIMIT 1",
        [$missionId, $userId]
    );
    if (!$event) {
        return;
    }

    $metadata = json_decode((string)$event['metadata'], true);
    if (!is_array($metadata)) {
        $metadata = [];
    }
    $metadata['response'] = 'stationary_after_deceleration';
    $metadata['responded_at'] = date('c');

    // Same atomic claim as escalateUnconfirmedDecelerationEvents(): this is
    // called once per stationary participant per poll, from an endpoint
    // every screen polls, so the read above is inherently racy. Only the
    // request that actually performs the severity flip notifies anyone.
    $claimed = dbExecute(
        "UPDATE ride_events SET severity = 'danger', metadata = ?
         WHERE id = ? AND severity = 'warning' AND resolved_at IS NULL",
        [json_encode($metadata, JSON_UNESCAPED_UNICODE), $event['id']]
    );
    if ($claimed === 0) {
        return;
    }
    sendPushToUsers(
        getRideControllerUserIds($mission),
        _t('Possible incident: ', 'Πιθανό συμβάν: ') . $mission['title'],
        ($event['message'] ?: _t('Sudden deceleration', 'Απότομη επιβράδυνση')) . _t(' — and remains stationary', ' — και παραμένει ακίνητος/η'),
        ['tag' => 'ride-event-' . $missionId, 'url' => './ride-mode.php?mission_id=' . $missionId]
    );
}

/**
 * Group Split / Regroup Detection. Clusters every currently-positioned
 * participant by mutual proximity (simple connected components: two riders
 * share a cluster if they're within $normalMeters of each other, same
 * concept as distance-from-group's "normal" threshold — no new setting),
 * then logs a ride_event only on the TRANSITION between "one group" and
 * "split into several" in either direction, not on every poll — matching
 * the product principle of combining signals before escalating rather than
 * flooding the timeline. State is tracked via the most recent unresolved
 * 'group_split' event for the mission, not a separate column.
 */
function detectGroupSplit(int $missionId, array $mission, array $participants, int $normalMeters): void {
    $positioned = array_values(array_filter($participants, fn($p) => $p['lat'] !== null && $p['lng'] !== null));
    if (count($positioned) < 3) {
        return;
    }

    $adjacency = [];
    foreach ($positioned as $p) {
        $adjacency[$p['user_id']] = [];
    }
    for ($i = 0; $i < count($positioned); $i++) {
        for ($j = $i + 1; $j < count($positioned); $j++) {
            $distance = rideDistanceMeters(
                $positioned[$i]['lat'], $positioned[$i]['lng'],
                $positioned[$j]['lat'], $positioned[$j]['lng']
            );
            if ($distance <= $normalMeters) {
                $adjacency[$positioned[$i]['user_id']][] = $positioned[$j]['user_id'];
                $adjacency[$positioned[$j]['user_id']][] = $positioned[$i]['user_id'];
            }
        }
    }

    $visited = [];
    $clusters = [];
    foreach ($adjacency as $startId => $ignored) {
        if (isset($visited[$startId])) {
            continue;
        }
        $cluster = [];
        $queue = [$startId];
        $visited[$startId] = true;
        while ($queue) {
            $current = array_shift($queue);
            $cluster[] = $current;
            foreach ($adjacency[$current] as $neighborId) {
                if (!isset($visited[$neighborId])) {
                    $visited[$neighborId] = true;
                    $queue[] = $neighborId;
                }
            }
        }
        $clusters[] = $cluster;
    }
    usort($clusters, fn($a, $b) => count($b) <=> count($a));

    $isSplit = count($clusters) > 1;

    $lastSplitEvent = dbFetchOne(
        "SELECT id FROM ride_events
         WHERE mission_id = ? AND event_type = 'group_split' AND resolved_at IS NULL
         ORDER BY id DESC LIMIT 1",
        [$missionId]
    );
    $wasSplit = $lastSplitEvent !== null;

    if ($isSplit && !$wasSplit) {
        $sizes = implode(', ', array_map('count', $clusters));
        recordRideEvent([
            'mission_id' => $missionId,
            'event_type' => 'group_split',
            'severity' => 'warning',
            'title' => _t('Group split', 'Διάσπαση ομάδας'),
            'message' => _t('The group split into ' . count($clusters) . ' parts (' . $sizes . ' riders)', 'Η ομάδα χωρίστηκε σε ' . count($clusters) . ' τμήματα (' . $sizes . ' άτομα)'),
            // Without a fingerprint recordRideEvent()'s ON DUPLICATE KEY
            // UPDATE has nothing to dedupe on — a NULL never collides in a
            // unique index. This runs from the endpoint every screen polls
            // every 5s, so simultaneous polls all read $wasSplit = false
            // and each inserted its own row, doubling both the timeline
            // entry and the warning count feeding the health score. The
            // per-minute bucket absorbs that without suppressing a genuine
            // later re-split: a re-split inside the same minute simply
            // reopens this row (resolved_at back to NULL), which is exactly
            // the state "the group is split again" should have.
            'fingerprint' => 'split:' . $missionId . ':' . date('YmdHi'),
        ]);
    } elseif (!$isSplit && $wasSplit) {
        // Claim the resolve atomically — whichever poll actually flips
        // resolved_at is the one that announces the regroup, so a
        // simultaneous second poll can't log a duplicate rejoin.
        $claimed = dbExecute(
            "UPDATE ride_events SET resolved_at = NOW() WHERE id = ? AND resolved_at IS NULL",
            [(int)$lastSplitEvent['id']]
        );
        if ($claimed === 0) {
            return;
        }
        recordRideEvent([
            'mission_id' => $missionId,
            'event_type' => 'group_rejoined',
            'severity' => 'info',
            'title' => _t('Group rejoined', 'Επανένωση ομάδας'),
            'message' => _t('The group rejoined into a single unit.', 'Η ομάδα επανενώθηκε σε μία ενιαία ομάδα.'),
            'fingerprint' => 'rejoin:' . $missionId . ':' . date('YmdHi'),
        ]);
    }
}

function getRideParticipation(int $missionId, int $userId, ?int $shiftId = null): ?array {
    $params = [$missionId, $userId, PARTICIPATION_APPROVED];
    $shiftFilter = '';
    if ($shiftId !== null && $shiftId > 0) {
        $shiftFilter = ' AND s.id = ?';
        $params[] = $shiftId;
    }

    $gpsSelect = rideHasGpsEnabledColumn() ? 'pr.gps_enabled' : '0 AS gps_enabled';

    return dbFetchOne(
        "SELECT pr.id as participation_id, pr.shift_id, pr.field_status, pr.field_status_updated_at,
                {$gpsSelect}, s.start_time, s.end_time
         FROM participation_requests pr
         JOIN shifts s ON s.id = pr.shift_id
         WHERE s.mission_id = ?
           AND pr.member_id = ?
           AND pr.status = ?
           {$shiftFilter}
         ORDER BY
           CASE WHEN s.start_time <= NOW() AND s.end_time >= NOW() THEN 0 ELSE 1 END,
           ABS(TIMESTAMPDIFF(MINUTE, s.start_time, NOW())) ASC,
           s.start_time ASC
         LIMIT 1",
        $params
    );
}

/**
 * Returns true once the ride has started (explicitly via ride_started_at or within 30 min of departure)
 * and is still open/closed.
 */
function isRideLiveStarted(array $mission, ?array $participation = null): bool {
    if (!in_array($mission['status'] ?? '', [STATUS_OPEN, STATUS_CLOSED], true)) {
        return false;
    }
    if (!empty($mission['ride_started_at'])) {
        return true;
    }
    $startStr = $participation['start_time'] ?? ($mission['start_datetime'] ?? null);
    if (!$startStr) {
        return false;
    }
    $startTs = strtotime((string)$startStr);
    if ($startTs === false) {
        return false;
    }
    return time() >= ($startTs - 1800);
}

function canAccessRideMission(array $mission, array $user): bool {
    if (function_exists('easyride_has_module') && !easyride_has_module('live_radar')) {
        return false;
    }

    if (isRideController($mission, $user)) {
        return true;
    }

    $participation = getRideParticipation((int)$mission['id'], (int)$user['id']);
    if (!$participation) {
        return false;
    }

    if (rideHasGpsEnabledColumn() && empty($participation['gps_enabled'])) {
        return false;
    }

    return isRideLiveStarted($mission, $participation);
}

function getRideAccessDenialReason(array $mission, array $user): string {
    if (function_exists('easyride_has_module') && !easyride_has_module('live_radar')) {
        return _t('Live GPS Radar module is not active for this club.', 'Το υποσύστημα Live GPS Radar δεν είναι ενεργό για τη λέσχη.');
    }
    $participation = getRideParticipation((int)$mission['id'], (int)$user['id']);
    if (!$participation) {
        return __('ridemode_access_restricted');
    }
    if (rideHasGpsEnabledColumn() && empty($participation['gps_enabled'])) {
        return _t(
            'Live GPS has not been enabled for your participation by the administrator.',
            'Ο διαχειριστής δεν έχει ενεργοποιήσει το Live GPS για τη συμμετοχή σας σε αυτή τη διαδρομή.'
        );
    }
    if (!isRideLiveStarted($mission, $participation)) {
        return _t(
            'The Live Map opens when the ride begins (30 minutes before departure).',
            'Ο ζωντανός χάρτης (Live Map) ανοίγει όταν ξεκινήσει η διαδρομή (έως 30 λεπτά πριν την αναχώρηση).'
        );
    }
    return __('ridemode_access_restricted');
}

function getRideShiftIds(int $missionId): array {
    $rows = dbFetchAll("SELECT id FROM shifts WHERE mission_id = ? ORDER BY start_time ASC", [$missionId]);
    return array_map(fn($row) => (int)$row['id'], $rows);
}

function rideDistanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float {
    $earthRadius = 6371000;
    $lat1Rad = deg2rad($lat1);
    $lat2Rad = deg2rad($lat2);
    $deltaLat = deg2rad($lat2 - $lat1);
    $deltaLng = deg2rad($lng2 - $lng1);

    $a = sin($deltaLat / 2) ** 2
        + cos($lat1Rad) * cos($lat2Rad) * sin($deltaLng / 2) ** 2;

    return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

function ridePointToSegmentDistanceMeters(array $point, array $start, array $end): float {
    $latScale = 111320;
    $lngScale = 111320 * cos(deg2rad($point['lat']));

    $px = $point['lng'] * $lngScale;
    $py = $point['lat'] * $latScale;
    $sx = $start['lng'] * $lngScale;
    $sy = $start['lat'] * $latScale;
    $ex = $end['lng'] * $lngScale;
    $ey = $end['lat'] * $latScale;

    $dx = $ex - $sx;
    $dy = $ey - $sy;
    $lenSquared = $dx * $dx + $dy * $dy;
    if ($lenSquared <= 0) {
        return rideDistanceMeters($point['lat'], $point['lng'], $start['lat'], $start['lng']);
    }

    $t = (($px - $sx) * $dx + ($py - $sy) * $dy) / $lenSquared;
    $t = max(0, min(1, $t));

    $closestX = $sx + $t * $dx;
    $closestY = $sy + $t * $dy;

    return sqrt(($px - $closestX) ** 2 + ($py - $closestY) ** 2);
}

function rideDistanceFromRouteMeters(array $point, array $routePoints): ?float {
    $count = count($routePoints);
    if ($count === 0) {
        return null;
    }
    if ($count === 1) {
        return rideDistanceMeters($point['lat'], $point['lng'], $routePoints[0]['lat'], $routePoints[0]['lng']);
    }

    $minDistance = null;
    for ($i = 0; $i < $count - 1; $i++) {
        $distance = ridePointToSegmentDistanceMeters($point, $routePoints[$i], $routePoints[$i + 1]);
        $minDistance = $minDistance === null ? $distance : min($minDistance, $distance);
    }

    return $minDistance;
}

function rideBearingDegrees(array $from, array $to): float {
    $lat1 = deg2rad((float)$from['lat']);
    $lat2 = deg2rad((float)$to['lat']);
    $deltaLng = deg2rad((float)$to['lng'] - (float)$from['lng']);
    $y = sin($deltaLng) * cos($lat2);
    $x = cos($lat1) * sin($lat2) - sin($lat1) * cos($lat2) * cos($deltaLng);
    $bearing = rad2deg(atan2($y, $x));
    return fmod($bearing + 360, 360);
}

/**
 * Smallest angle (0-180) between two compass headings/bearings, wrapping
 * correctly around the 0/360 seam (e.g. 350 vs 10 is a 20-degree diff, not
 * 340). Same math already duplicated inline for the wrong-direction check;
 * pulled out here because the nervous-riding checks need it 2+ times.
 */
function rideAngleDiffDegrees(float $a, float $b): float {
    $diff = abs($a - $b);
    return $diff > 180 ? 360 - $diff : $diff;
}

/**
 * The compass bearing (0-359) a rider AT $point should be heading if
 * travelling the planned route forward — the bearing of whichever route
 * segment $point is nearest to. Reuses the same lightweight route_points
 * waypoints as the live off-route check (not the heavier road-snapped
 * geometry), so it's cheap enough to run every poll for every rider.
 */
function rideNearestSegmentBearing(array $point, array $routePoints): ?float {
    $count = count($routePoints);
    if ($count < 2) {
        return null;
    }
    $bestDistance = null;
    $bestBearing = null;
    for ($i = 0; $i < $count - 1; $i++) {
        $distance = ridePointToSegmentDistanceMeters($point, $routePoints[$i], $routePoints[$i + 1]);
        if ($bestDistance === null || $distance < $bestDistance) {
            $bestDistance = $distance;
            $bestBearing = rideBearingDegrees($routePoints[$i], $routePoints[$i + 1]);
        }
    }
    return $bestBearing;
}

/**
 * Distance from $point (one rider's position+heading+timestamp) to the
 * nearest OTHER rider that looks like they're riding ahead of $point right
 * now — "ahead" being a cheap heading+bearing proxy (within $coneDegrees of
 * $point's heading), not true route-order ranking. $seriesByUser holds each
 * rider's recent ping history; since riders don't ping at exactly the same
 * moment, we use whichever of the other rider's samples lands closest in
 * time to $point (within 20s — about 2 ping intervals — else skipped as
 * too stale to compare). $maxDistanceMeters bounds what "ahead" can even
 * mean — without it, if nobody is genuinely nearby at a given sample, this
 * would happily match whichever other tracked rider is least-far, even if
 * that's someone kilometers away in a completely different part of the
 * ride (or, in a multi-day/multi-mission edge case, effectively unrelated).
 * Returns null if $point has no heading, or nobody qualifies as "ahead".
 */
function rideNervousAheadDistanceMeters(int $selfUserId, array $point, array $seriesByUser, float $coneDegrees, float $maxDistanceMeters): ?float {
    if ($point['heading'] === null) {
        return null;
    }
    $best = null;
    foreach ($seriesByUser as $otherUserId => $otherSeries) {
        if ($otherUserId === $selfUserId || empty($otherSeries)) {
            continue;
        }
        $closest = null;
        $closestGapSeconds = null;
        foreach ($otherSeries as $sample) {
            $gap = abs($sample['ts'] - $point['ts']);
            if ($closestGapSeconds === null || $gap < $closestGapSeconds) {
                $closestGapSeconds = $gap;
                $closest = $sample;
            }
        }
        if ($closest === null || $closestGapSeconds > 20) {
            continue;
        }
        $bearingToOther = rideBearingDegrees(
            ['lat' => $point['lat'], 'lng' => $point['lng']],
            ['lat' => $closest['lat'], 'lng' => $closest['lng']]
        );
        if (rideAngleDiffDegrees($point['heading'], $bearingToOther) > $coneDegrees) {
            continue;
        }
        $distance = rideDistanceMeters($point['lat'], $point['lng'], $closest['lat'], $closest['lng']);
        if ($distance > $maxDistanceMeters) {
            continue;
        }
        if ($best === null || $distance < $best) {
            $best = $distance;
        }
    }
    return $best;
}

/**
 * Counts direction reversals (rising->falling or falling->rising) of at
 * least $minSwingKmh in a rider's own speed history — a repeated
 * gas-then-brake pattern, not one single deceleration (that's already
 * sudden_deceleration's job). Also returns the heading spread across the
 * same samples so the caller can require a straight stretch (turning is a
 * legitimate reason to vary speed, not "nervous"). Needs at least 4 speed
 * samples to say anything meaningful; returns 0 cycles otherwise.
 */
function rideNervousThrottleCycles(array $series, float $minSwingKmh): array {
    $speedsKmh = [];
    $headings = [];
    foreach ($series as $sample) {
        if ($sample['speed'] !== null) {
            $speedsKmh[] = $sample['speed'] * 3.6;
        }
        if ($sample['heading'] !== null) {
            $headings[] = $sample['heading'];
        }
    }
    if (count($speedsKmh) < 4) {
        return ['cycles' => 0, 'heading_spread' => null];
    }

    $cycles = 0;
    $lastExtreme = $speedsKmh[0];
    $direction = 0;
    for ($i = 1; $i < count($speedsKmh); $i++) {
        $delta = $speedsKmh[$i] - $lastExtreme;
        if (abs($delta) < $minSwingKmh) {
            continue;
        }
        $newDirection = $delta > 0 ? 1 : -1;
        if ($direction !== 0 && $newDirection !== $direction) {
            $cycles++;
        }
        $direction = $newDirection;
        $lastExtreme = $speedsKmh[$i];
    }

    $headingSpread = null;
    if (count($headings) >= 2) {
        $maxDiff = 0.0;
        for ($i = 0; $i < count($headings); $i++) {
            for ($j = $i + 1; $j < count($headings); $j++) {
                $maxDiff = max($maxDiff, rideAngleDiffDegrees($headings[$i], $headings[$j]));
            }
        }
        $headingSpread = $maxDiff;
    }

    return ['cycles' => $cycles, 'heading_spread' => $headingSpread];
}

function rideFormatDistance(float $meters): string {
    if ($meters >= 1000) {
        return number_format($meters / 1000, 1, ',', '.') . ' km';
    }
    return (string)round($meters) . ' m';
}

function rideRouteDistanceMeters(array $routePoints): float {
    $distance = 0.0;
    $count = count($routePoints);
    for ($i = 0; $i < $count - 1; $i++) {
        $distance += rideDistanceMeters(
            (float)$routePoints[$i]['lat'],
            (float)$routePoints[$i]['lng'],
            (float)$routePoints[$i + 1]['lat'],
            (float)$routePoints[$i + 1]['lng']
        );
    }

    return $distance;
}

function rideRouteStopMinutes(array $routePoints): int {
    $minutes = 0;
    foreach ($routePoints as $point) {
        $minutes += max(0, (int)($point['stop_minutes'] ?? 0));
    }

    return $minutes;
}

function rideEstimateRouteMovingMinutes(float $distanceMeters, ?float $averageKmh = null): int {
    if ($distanceMeters <= 0) {
        return 0;
    }

    $averageKmh = $averageKmh ?: (float)getSetting('ride_route_avg_speed_kmh', '55');
    if ($averageKmh < 10 || $averageKmh > 140) {
        $averageKmh = 55.0;
    }

    return max(1, (int)ceil(($distanceMeters / 1000) / $averageKmh * 60));
}

function rideFormatDurationMinutes(int $minutes): string {
    $minutes = max(0, $minutes);
    if ($minutes < 60) {
        return $minutes . "'";
    }

    $hours = intdiv($minutes, 60);
    $remaining = $minutes % 60;
    return $remaining > 0 ? $hours . _t('h ', 'ω ') . $remaining . "'" : $hours . _t('h', 'ω');
}

function rideRouteMetrics(array $routePoints): array {
    $distanceMeters = rideRouteDistanceMeters($routePoints);
    $movingMinutes = rideEstimateRouteMovingMinutes($distanceMeters);
    $stopMinutes = rideRouteStopMinutes($routePoints);
    $totalMinutes = $movingMinutes + $stopMinutes;

    return [
        'distance_meters' => $distanceMeters,
        'distance_label' => rideFormatDistance($distanceMeters),
        'moving_minutes' => $movingMinutes,
        'moving_label' => rideFormatDurationMinutes($movingMinutes),
        'stop_minutes' => $stopMinutes,
        'stop_label' => rideFormatDurationMinutes($stopMinutes),
        'total_minutes' => $totalMinutes,
        'total_label' => rideFormatDurationMinutes($totalMinutes),
        'point_count' => count($routePoints),
        'estimated' => true,
    ];
}

function rideRouteGeometry(array $mission): array {
    if (empty($mission['route_geometry'])) {
        return [];
    }

    $geometry = json_decode((string)$mission['route_geometry'], true);
    if (!is_array($geometry)) {
        return [];
    }

    $points = [];
    foreach ($geometry as $pair) {
        if (!is_array($pair) || !isset($pair[0], $pair[1]) || !is_numeric($pair[0]) || !is_numeric($pair[1])) {
            continue;
        }
        $points[] = [(float)$pair[0], (float)$pair[1]];
    }

    return count($points) >= 2 ? $points : [];
}

function rideReplayPoints(array $geometry, array $points): array {
    if (count($geometry) >= 2) {
        return $geometry;
    }
    $pairs = array_map(fn($p) => [(float)$p['lat'], (float)$p['lng']], $points);
    return count($pairs) >= 2 ? $pairs : [];
}

function rideEventRoutePositions(array $routeGeometry, array $events): array {
    $vertexCount = count($routeGeometry);

    if ($vertexCount < 2) {
        foreach ($events as &$event) {
            $event['route_fraction'] = null;
        }
        unset($event);
        return $events;
    }

    $cumulative = [0.0];
    for ($i = 1; $i < $vertexCount; $i++) {
        $cumulative[] = $cumulative[$i - 1] + rideDistanceMeters(
            (float)$routeGeometry[$i - 1][0],
            (float)$routeGeometry[$i - 1][1],
            (float)$routeGeometry[$i][0],
            (float)$routeGeometry[$i][1]
        );
    }
    $totalDistance = $cumulative[$vertexCount - 1];

    foreach ($events as &$event) {
        $lat = $event['lat'] ?? null;
        $lng = $event['lng'] ?? null;

        if ($lat === null || $lng === null || $totalDistance <= 0) {
            $event['route_fraction'] = null;
            continue;
        }

        $nearestIndex = 0;
        $nearestDistance = null;
        for ($i = 0; $i < $vertexCount; $i++) {
            $distance = rideDistanceMeters(
                (float)$lat,
                (float)$lng,
                (float)$routeGeometry[$i][0],
                (float)$routeGeometry[$i][1]
            );
            if ($nearestDistance === null || $distance < $nearestDistance) {
                $nearestDistance = $distance;
                $nearestIndex = $i;
            }
        }

        $event['route_fraction'] = $cumulative[$nearestIndex] / $totalDistance;
    }
    unset($event);

    return $events;
}

function buildReplayEvents(array $routePoints, array $events): array {
    $replayEvents = [];
    $eventsWithFractions = rideEventRoutePositions($routePoints, $events);
    foreach ($eventsWithFractions as $event) {
        if ($event['route_fraction'] === null) {
            continue;
        }
        $replayEvents[] = [
            'lat' => (float)$event['lat'],
            'lng' => (float)$event['lng'],
            'title' => (string)$event['title'],
            'severity' => (string)($event['severity'] ?? 'info'),
            'routeFraction' => (float)$event['route_fraction'],
        ];
    }
    return $replayEvents;
}

function ridePingTableExists(): bool {
    return !empty(rideSchemaCapabilities()['member_pings']['exists']);
}

function rideReplayColor(int $index): string {
    $colors = [
        '#2563eb', '#dc2626', '#16a34a', '#f59e0b', '#7c3aed',
        '#0891b2', '#db2777', '#65a30d', '#ea580c', '#475569',
    ];
    return $colors[$index % count($colors)];
}

/**
 * Admin-configurable color for the planned/traced route line, used everywhere
 * that line is drawn (Ride Mode, mission map, ops dashboard, Ride Replay
 * reference line) so it stays one consistent, editable color across the app.
 */
function rideRouteLineColor(): string {
    $color = getSetting('ride_route_line_color', '#94a3b8');
    return preg_match('/^#[0-9a-fA-F]{6}$/', (string)$color) ? $color : '#94a3b8';
}

/**
 * Drops consecutive GPS pings that didn't move far enough to be real travel
 * (typical stationary jitter is a few meters), so distance/replay motion
 * reflect actual movement rather than noise. Always keeps the first and last
 * point of the track so start/end position and total elapsed time are exact.
 */
function rideFilterJitterPoints(array $points, float $minMoveMeters = 12.0): array {
    if (count($points) <= 2) {
        return $points;
    }

    $kept = [$points[0]];
    $lastKept = $points[0];
    for ($i = 1; $i < count($points) - 1; $i++) {
        $distance = rideDistanceMeters(
            (float)$lastKept['lat'],
            (float)$lastKept['lng'],
            (float)$points[$i]['lat'],
            (float)$points[$i]['lng']
        );
        if ($distance >= $minMoveMeters) {
            $kept[] = $points[$i];
            $lastKept = $points[$i];
        }
    }
    $kept[] = $points[count($points) - 1];

    return $kept;
}

function buildActualRideReplayData(array $mission, ?string $dayDate = null, bool $public = false): array {
    $missionId = (int)($mission['id'] ?? 0);
    $shiftIds = getRideShiftIds($missionId);
    $empty = [
        'mode' => 'actual',
        'tracks' => [],
        'events' => [],
        'referenceRoute' => [],
        'referenceColor' => rideRouteLineColor(),
        'startTime' => null,
        'endTime' => null,
        'durationSeconds' => 0,
        'distanceMeters' => 0.0,
        'totalMinutes' => 0,
        'hasActualData' => false,
    ];

    if ($missionId <= 0 || empty($shiftIds) || !ridePingTableExists()) {
        return $empty;
    }

    $placeholders = implode(',', array_fill(0, count($shiftIds), '?'));
    $params = $shiftIds;
    $dayFilter = '';
    if ($dayDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dayDate)) {
        $dayFilter = ' AND DATE(mp.created_at) = ?';
        $params[] = $dayDate;
    }

    try {
        $rows = dbFetchAll(
            "SELECT mp.user_id, mp.shift_id, mp.lat, mp.lng, mp.accuracy, mp.speed, mp.heading,
                    mp.battery_level, mp.status, mp.created_at, u.name AS user_name
             FROM member_pings mp
             LEFT JOIN users u ON u.id = mp.user_id
             WHERE mp.shift_id IN ($placeholders)
               {$dayFilter}
             ORDER BY mp.created_at ASC, mp.id ASC",
            $params
        );
    } catch (Exception $e) {
        return $empty;
    }

    if (empty($rows)) {
        return $empty;
    }

    $statusOptions = rideStatusOptions();
    $tracksByUser = [];
    $firstTs = null;
    $lastTs = null;

    foreach ($rows as $row) {
        $lat = (float)$row['lat'];
        $lng = (float)$row['lng'];
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0.0 && $lng == 0.0)) {
            continue;
        }

        $ts = strtotime((string)$row['created_at']);
        if (!$ts) {
            continue;
        }

        $userId = (int)$row['user_id'];
        if (!isset($tracksByUser[$userId])) {
            $tracksByUser[$userId] = [
                'user_id' => $userId,
                'name' => trim((string)($row['user_name'] ?? '')) ?: _t('Member', 'Μέλος'),
                'points' => [],
                'distanceMeters' => 0.0,
            ];
        }

        $status = (string)($row['status'] ?? '');
        $tracksByUser[$userId]['points'][] = [
            'lat' => $lat,
            'lng' => $lng,
            'ts' => $ts,
            'time' => date('H:i:s', $ts),
            'status' => $status !== '' ? $status : null,
            'statusLabel' => $status !== '' ? ($statusOptions[$status]['label'] ?? $status) : null,
            'accuracy' => $row['accuracy'] !== null ? (float)$row['accuracy'] : null,
            'speed' => $row['speed'] !== null ? (float)$row['speed'] : null,
            'heading' => $row['heading'] !== null ? (float)$row['heading'] : null,
            'battery' => $row['battery_level'] !== null ? (int)$row['battery_level'] : null,
        ];

        $firstTs = $firstTs === null ? $ts : min($firstTs, $ts);
        $lastTs = $lastTs === null ? $ts : max($lastTs, $ts);
    }

    if ($firstTs === null || $lastTs === null) {
        return $empty;
    }

    $tracks = [];
    $publicLabels = [];
    $trackIndex = 0;
    foreach ($tracksByUser as $userId => $track) {
        if (count($track['points']) < 1) {
            continue;
        }

        $filteredPoints = rideFilterJitterPoints($track['points']);

        $distance = 0.0;
        for ($i = 1; $i < count($filteredPoints); $i++) {
            $distance += rideDistanceMeters(
                (float)$filteredPoints[$i - 1]['lat'],
                (float)$filteredPoints[$i - 1]['lng'],
                (float)$filteredPoints[$i]['lat'],
                (float)$filteredPoints[$i]['lng']
            );
        }

        $label = $public ? (_t('Rider ', 'Αναβάτης ') . ($trackIndex + 1)) : $track['name'];
        if (!$public && (int)($mission['responsible_user_id'] ?? 0) === (int)$userId) {
            $label .= _t(' · Lead', ' · Υπεύθυνος');
        }
        $publicLabels[$userId] = _t('Rider ', 'Αναβάτης ') . ($trackIndex + 1);

        $tracks[] = [
            'id' => $public ? ('rider_' . ($trackIndex + 1)) : $userId,
            'label' => $label,
            'color' => rideReplayColor($trackIndex),
            'isLead' => (int)($mission['responsible_user_id'] ?? 0) === (int)$userId,
            'distanceMeters' => $distance,
            'points' => $filteredPoints,
        ];
        $trackIndex++;
    }

    if (empty($tracks)) {
        return $empty;
    }

    $events = [];
    $rideEvents = getRideEvents($missionId, 100, false);
    foreach (array_reverse($rideEvents) as $event) {
        if ($dayDate !== null && substr((string)$event['created_at'], 0, 10) !== $dayDate) {
            continue;
        }
        if ($event['lat'] === null || $event['lng'] === null) {
            continue;
        }
        $ts = strtotime((string)$event['created_at']);
        if (!$ts) {
            continue;
        }

        $type = (string)$event['event_type'];
        if (str_starts_with($type, 'status_')) {
            $type = substr($type, 7);
        }
        $title = $statusOptions[$type]['label'] ?? (string)$event['title'];
        $userId = (int)($event['user_id'] ?? 0);
        $userLabel = $public
            ? ($publicLabels[$userId] ?? _t('Rider', 'Αναβάτης'))
            : (trim((string)($event['user_name'] ?? '')) ?: _t('Member', 'Μέλος'));

        $events[] = [
            'lat' => (float)$event['lat'],
            'lng' => (float)$event['lng'],
            'title' => $title,
            'label' => $userLabel . ' · ' . $title,
            'severity' => (string)($event['severity'] ?? 'info'),
            'type' => $type,
            'ts' => $ts,
            'time' => date('H:i:s', $ts),
        ];
    }

    $referenceRoute = rideReplayPoints(
        rideRouteGeometry($mission),
        normalizeRideRoutePoints($mission['route_points'] ?? '[]')
    );
    $distanceMeters = array_sum(array_map(fn($track) => (float)$track['distanceMeters'], $tracks));
    $durationSeconds = max(0, $lastTs - $firstTs);

    return [
        'mode' => 'actual',
        'tracks' => $tracks,
        'events' => $events,
        'referenceRoute' => $referenceRoute,
        'referenceColor' => rideRouteLineColor(),
        'startTime' => date('H:i:s', $firstTs),
        'endTime' => date('H:i:s', $lastTs),
        'durationSeconds' => $durationSeconds,
        'distanceMeters' => $distanceMeters,
        'totalMinutes' => (int)ceil($durationSeconds / 60),
        'hasActualData' => true,
    ];
}

function rideMissionRouteMetrics(array $mission, ?array $routePoints = null): array {
    if ($routePoints === null) {
        $routePoints = normalizeRideRoutePoints($mission['route_points'] ?? '[]');
    }

    $metrics = rideRouteMetrics($routePoints);
    $metrics['provider'] = 'estimate';

    $provider = (string)($mission['route_provider'] ?? '');
    $distanceMeters = (int)($mission['route_distance_meters'] ?? 0);
    $durationSeconds = (int)($mission['route_duration_seconds'] ?? 0);

    if ($provider === 'google' && $distanceMeters > 0 && $durationSeconds > 0 && count($routePoints) >= 2) {
        $movingMinutes = max(1, (int)ceil($durationSeconds / 60));
        $stopMinutes = rideRouteStopMinutes($routePoints);

        $metrics['distance_meters'] = (float)$distanceMeters;
        $metrics['distance_label'] = rideFormatDistance((float)$distanceMeters);
        $metrics['moving_minutes'] = $movingMinutes;
        $metrics['moving_label'] = rideFormatDurationMinutes($movingMinutes);
        $metrics['stop_minutes'] = $stopMinutes;
        $metrics['stop_label'] = rideFormatDurationMinutes($stopMinutes);
        $metrics['total_minutes'] = $movingMinutes + $stopMinutes;
        $metrics['total_label'] = rideFormatDurationMinutes($movingMinutes + $stopMinutes);
        $metrics['estimated'] = false;
        $metrics['provider'] = 'google';
    }

    return $metrics;
}

// Below this speed a ping is treated as "stopped" for report purposes, not
// a moving sample — requested threshold for the post-ride report. Pings
// store raw GPS speed in m/s, so the conversion happens once at point of use.
const RIDE_REPORT_STATIONARY_KMH = 5.0;

/**
 * Post-ride per-participant GPS statistics for the Ride Report — max/min
 * moving speed, moving time (elapsed time while actually moving, stopped
 * stretches excluded), and % of pings within the same off-route threshold
 * used live during the ride, for every rider with at least one ping.
 * Recomputed on every view rather than stored, so the formula can evolve
 * without a backfill across past missions.
 */
function buildRideGpsReportStats(array $mission): array {
    $missionId = (int)($mission['id'] ?? 0);
    $shiftIds = getRideShiftIds($missionId);
    $empty = [
        'riders' => [],
        'mission_max_speed_kmh' => null,
        'mission_max_speed_rider' => null,
        'mission_min_speed_kmh' => null,
        'mission_min_speed_rider' => null,
        'fastest_rider' => null,
        'most_on_route_rider' => null,
        'mission_max_left_lean_degrees' => null,
        'mission_max_left_lean_rider' => null,
        'mission_max_right_lean_degrees' => null,
        'mission_max_right_lean_rider' => null,
        'mission_cornering_events_total' => 0,
        'mission_wrong_direction_events_total' => 0,
        'has_data' => false,
    ];

    if ($missionId <= 0 || empty($shiftIds) || !ridePingTableExists()) {
        return $empty;
    }

    $routePoints = normalizeRideRoutePoints($mission['route_points'] ?? '[]');
    $offRouteThresholdMeters = rideSafetyThresholds($mission)['off_route_threshold_meters'];
    $stationaryThresholdMps = RIDE_REPORT_STATIONARY_KMH / 3.6;
    $corneringThresholdDegrees = (float)getSetting('ride_cornering_lean_threshold_degrees', 25);
    $wrongDirectionThresholdDegrees = (float)getSetting('ride_wrong_direction_angle_degrees', 130);
    // Same speed floor the live wrong-direction check uses (2.78 m/s = 10
    // km/h) — GPS heading is noisy near a stop, deliberately stricter than
    // the 5 km/h "moving" floor used for speed/lean stats above.
    $wrongDirectionSpeedFloorMps = 2.78;

    $placeholders = implode(',', array_fill(0, count($shiftIds), '?'));
    try {
        $rows = dbFetchAll(
            "SELECT mp.user_id, mp.lat, mp.lng, mp.speed, mp.heading, mp.lean_angle, mp.created_at, u.name AS user_name, u.profile_photo
             FROM member_pings mp
             LEFT JOIN users u ON u.id = mp.user_id
             WHERE mp.shift_id IN ($placeholders)
             ORDER BY mp.user_id ASC, mp.created_at ASC, mp.id ASC",
            $shiftIds
        );
    } catch (Exception $e) {
        return $empty;
    }

    if (empty($rows)) {
        return $empty;
    }

    $byUser = [];
    foreach ($rows as $row) {
        $lat = (float)$row['lat'];
        $lng = (float)$row['lng'];
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0.0 && $lng == 0.0)) {
            continue;
        }
        $ts = strtotime((string)$row['created_at']);
        if (!$ts) {
            continue;
        }

        $userId = (int)$row['user_id'];
        if (!isset($byUser[$userId])) {
            $byUser[$userId] = [
                'name' => trim((string)($row['user_name'] ?? '')) ?: _t('Member', 'Μέλος'),
                'photo' => $row['profile_photo'] ?: null,
                'points' => [],
            ];
        }
        $byUser[$userId]['points'][] = [
            'lat' => $lat,
            'lng' => $lng,
            'ts' => $ts,
            'speedMps' => $row['speed'] !== null ? (float)$row['speed'] : null,
            'heading' => $row['heading'] !== null ? (float)$row['heading'] : null,
            'leanAngle' => $row['lean_angle'] !== null ? (float)$row['lean_angle'] : null,
        ];
    }

    $riders = [];
    $missionMaxSpeedMps = null;
    $missionMinSpeedMps = null;
    $missionMinSpeedRider = null;
    $fastestRider = null;
    $mostOnRoute = null; // best by [percent DESC, worst_deviation ASC]
    $missionMaxLeftLean = null;
    $missionMaxLeftLeanRider = null;
    $missionMaxRightLean = null;
    $missionMaxRightLeanRider = null;
    $missionCorneringEventsTotal = 0;
    $missionWrongDirectionEventsTotal = 0;

    foreach ($byUser as $userId => $data) {
        $points = $data['points'];
        if (empty($points)) {
            continue;
        }

        $movingSpeeds = [];
        $movingSeconds = 0;
        $onRouteCount = 0;
        $ratedPointCount = 0;
        $worstDeviationMeters = null;
        $worstDeviationTs = null;
        // Lean angle: sensor-estimated, only meaningful while actually
        // riding — same moving gate as speed, not a separate threshold.
        // "Significant cornering events" counts threshold CROSSINGS (rising
        // edge), not raw samples, so one sustained turn isn't inflated into
        // many events just because it spans several pings.
        $leanSamples = [];
        $corneringEvents = 0;
        $inCorneringEvent = false;
        // Wrong-direction was never persisted as a ride_event (it's a live-
        // only transient signal, same architecture as off_route/stationary)
        // — reconstructed here retrospectively from ping history using the
        // exact same check the live poller runs. Same edge-triggered
        // counting as cornering events, so one sustained wrong-way stretch
        // is one incident, not one per ping.
        $wrongDirectionEvents = 0;
        $inWrongDirection = false;

        for ($i = 0; $i < count($points); $i++) {
            $point = $points[$i];

            if ($point['speedMps'] !== null && $point['speedMps'] >= $stationaryThresholdMps) {
                $movingSpeeds[] = $point['speedMps'];
                if ($i > 0) {
                    $prev = $points[$i - 1];
                    // Only count the segment as moving time when BOTH ends
                    // were moving — a stopped→moving jump shouldn't credit
                    // the whole gap between them as motion.
                    if ($prev['speedMps'] !== null && $prev['speedMps'] >= $stationaryThresholdMps) {
                        $movingSeconds += max(0, $point['ts'] - $prev['ts']);
                    }
                }

                if ($point['leanAngle'] !== null) {
                    $leanSamples[] = $point['leanAngle'];
                    $isCornering = abs($point['leanAngle']) >= $corneringThresholdDegrees;
                    if ($isCornering && !$inCorneringEvent) {
                        $corneringEvents++;
                    }
                    $inCorneringEvent = $isCornering;
                }
            }

            if (!empty($routePoints)) {
                $distance = rideDistanceFromRouteMeters(['lat' => $point['lat'], 'lng' => $point['lng']], $routePoints);
                if ($distance !== null) {
                    $ratedPointCount++;
                    $isOffRoute = $distance > $offRouteThresholdMeters;
                    if (!$isOffRoute) {
                        $onRouteCount++;
                    }
                    if ($worstDeviationMeters === null || $distance > $worstDeviationMeters) {
                        $worstDeviationMeters = $distance;
                        $worstDeviationTs = $point['ts'];
                    }

                    $isWrongDirection = false;
                    if (!$isOffRoute && $point['heading'] !== null && $point['speedMps'] !== null && $point['speedMps'] >= $wrongDirectionSpeedFloorMps) {
                        $expectedBearing = rideNearestSegmentBearing(['lat' => $point['lat'], 'lng' => $point['lng']], $routePoints);
                        if ($expectedBearing !== null) {
                            $angleDiff = abs($point['heading'] - $expectedBearing);
                            if ($angleDiff > 180) {
                                $angleDiff = 360 - $angleDiff;
                            }
                            $isWrongDirection = $angleDiff >= $wrongDirectionThresholdDegrees;
                        }
                    }
                    if ($isWrongDirection && !$inWrongDirection) {
                        $wrongDirectionEvents++;
                    }
                    $inWrongDirection = $isWrongDirection;
                }
            }
        }

        $maxSpeedMps = empty($movingSpeeds) ? null : max($movingSpeeds);
        $minSpeedMps = empty($movingSpeeds) ? null : min($movingSpeeds);
        $avgSpeedMps = empty($movingSpeeds) ? null : array_sum($movingSpeeds) / count($movingSpeeds);
        $onRoutePercent = $ratedPointCount > 0 ? (int)round(($onRouteCount / $ratedPointCount) * 100) : null;

        $hasLeanData = !empty($leanSamples);
        $leftSamples = array_filter($leanSamples, fn($v) => $v < 0);
        $rightSamples = array_filter($leanSamples, fn($v) => $v > 0);
        $maxLeftLeanDegrees = empty($leftSamples) ? null : (int)round(abs(min($leftSamples)));
        $maxRightLeanDegrees = empty($rightSamples) ? null : (int)round(max($rightSamples));
        $absLeanSamples = array_map('abs', $leanSamples);
        $maxAbsoluteLeanDegrees = empty($absLeanSamples) ? null : (int)round(max($absLeanSamples));
        $avgLeanDegrees = empty($absLeanSamples) ? null : (int)round(array_sum($absLeanSamples) / count($absLeanSamples));
        $minAbsoluteLeanDegrees = empty($absLeanSamples) ? null : (int)round(min($absLeanSamples));
        $photoUrl = ($data['photo'] && file_exists(appUploadPath('avatars/' . $data['photo'])))
            ? BASE_URL . '/uploads/avatars/' . $data['photo']
            : null;

        if ($maxSpeedMps !== null && ($missionMaxSpeedMps === null || $maxSpeedMps > $missionMaxSpeedMps)) {
            $missionMaxSpeedMps = $maxSpeedMps;
            $fastestRider = [
                'user_id' => $userId,
                'name' => $data['name'],
                'photo_url' => $photoUrl,
                'speed_kmh' => (int)round($maxSpeedMps * 3.6),
            ];
        }
        if ($minSpeedMps !== null && ($missionMinSpeedMps === null || $minSpeedMps < $missionMinSpeedMps)) {
            $missionMinSpeedMps = $minSpeedMps;
            $missionMinSpeedRider = $data['name'];
        }
        if ($onRoutePercent !== null && (
            $mostOnRoute === null
            || $onRoutePercent > $mostOnRoute['percent']
            || ($onRoutePercent === $mostOnRoute['percent'] && ($worstDeviationMeters ?? PHP_INT_MAX) < $mostOnRoute['worst_deviation_meters'])
        )) {
            $mostOnRoute = [
                'user_id' => $userId,
                'name' => $data['name'],
                'photo_url' => $photoUrl,
                'percent' => $onRoutePercent,
                'worst_deviation_meters' => $worstDeviationMeters !== null ? (int)round($worstDeviationMeters) : PHP_INT_MAX,
            ];
        }
        if ($maxLeftLeanDegrees !== null && ($missionMaxLeftLean === null || $maxLeftLeanDegrees > $missionMaxLeftLean)) {
            $missionMaxLeftLean = $maxLeftLeanDegrees;
            $missionMaxLeftLeanRider = $data['name'];
        }
        if ($maxRightLeanDegrees !== null && ($missionMaxRightLean === null || $maxRightLeanDegrees > $missionMaxRightLean)) {
            $missionMaxRightLean = $maxRightLeanDegrees;
            $missionMaxRightLeanRider = $data['name'];
        }
        $missionCorneringEventsTotal += $corneringEvents;
        $missionWrongDirectionEventsTotal += $wrongDirectionEvents;

        $riders[] = [
            'user_id' => $userId,
            'name' => $data['name'],
            'photo_url' => $photoUrl,
            'ping_count' => count($points),
            'max_speed_kmh' => $maxSpeedMps !== null ? (int)round($maxSpeedMps * 3.6) : null,
            'min_speed_kmh' => $minSpeedMps !== null ? (int)round($minSpeedMps * 3.6) : null,
            'avg_speed_kmh' => $avgSpeedMps !== null ? (int)round($avgSpeedMps * 3.6) : null,
            'moving_seconds' => $movingSeconds,
            'moving_label' => rideFormatDurationMinutes((int)ceil($movingSeconds / 60)),
            'on_route_percent' => $onRoutePercent,
            'worst_deviation_meters' => $worstDeviationMeters !== null ? (int)round($worstDeviationMeters) : null,
            'worst_deviation_time' => $worstDeviationTs !== null ? date('H:i', $worstDeviationTs) : null,
            'has_lean_data' => $hasLeanData,
            'max_left_lean_degrees' => $maxLeftLeanDegrees,
            'max_right_lean_degrees' => $maxRightLeanDegrees,
            'max_absolute_lean_degrees' => $maxAbsoluteLeanDegrees,
            'avg_lean_degrees' => $avgLeanDegrees,
            'min_absolute_lean_degrees' => $minAbsoluteLeanDegrees,
            'cornering_events_count' => $corneringEvents,
            'wrong_direction_events_count' => $wrongDirectionEvents,
        ];
    }

    usort($riders, fn($a, $b) => strcmp($a['name'], $b['name']));

    return [
        'riders' => $riders,
        'mission_max_speed_kmh' => $missionMaxSpeedMps !== null ? (int)round($missionMaxSpeedMps * 3.6) : null,
        'mission_max_speed_rider' => $fastestRider['name'] ?? null,
        'mission_min_speed_kmh' => $missionMinSpeedMps !== null ? (int)round($missionMinSpeedMps * 3.6) : null,
        'mission_min_speed_rider' => $missionMinSpeedRider,
        'fastest_rider' => $fastestRider,
        'most_on_route_rider' => $mostOnRoute,
        'mission_max_left_lean_degrees' => $missionMaxLeftLean,
        'mission_max_left_lean_rider' => $missionMaxLeftLeanRider,
        'mission_max_right_lean_degrees' => $missionMaxRightLean,
        'mission_max_right_lean_rider' => $missionMaxRightLeanRider,
        'mission_cornering_events_total' => $missionCorneringEventsTotal,
        'mission_wrong_direction_events_total' => $missionWrongDirectionEventsTotal,
        'has_data' => !empty($riders),
    ];
}

/**
 * Checkpoint Arrival Tracking. For every numbered itinerary stop (village
 * entrance, fuel stop, regroup point, etc. — rideItineraryStops() already
 * filters out via-points, which aren't real checkpoints), scans every
 * approved rider's full ping history for the first ping within the
 * configured threshold, i.e. the moment they arrived. On-demand only (not
 * part of the 5s live poll) — scanning full ping history per rider per
 * checkpoint is too expensive to repeat every few seconds; Ride Report
 * itself is viewable mid-ride, not just after completion, so this is still
 * usable live, just not auto-refreshing.
 */
function buildCheckpointArrivalStatus(array $mission): array {
    $missionId = (int)($mission['id'] ?? 0);
    $routePoints = normalizeRideRoutePoints($mission['route_points'] ?? '[]');
    $checkpoints = rideItineraryStops($routePoints);
    $empty = ['checkpoints' => [], 'has_data' => false];

    if ($missionId <= 0 || empty($checkpoints) || !ridePingTableExists()) {
        return $empty;
    }

    $shiftIds = getRideShiftIds($missionId);
    if (empty($shiftIds)) {
        return $empty;
    }

    $placeholders = implode(',', array_fill(0, count($shiftIds), '?'));
    $riders = dbFetchAll(
        "SELECT DISTINCT pr.member_id, u.name
         FROM participation_requests pr
         JOIN users u ON u.id = pr.member_id
         WHERE pr.shift_id IN ($placeholders) AND pr.status = ?
         ORDER BY u.name ASC",
        array_merge($shiftIds, [PARTICIPATION_APPROVED])
    );
    if (empty($riders)) {
        return $empty;
    }

    $thresholdMeters = (int)getSetting('ride_checkpoint_arrival_threshold_meters', 150);

    // arrivals[checkpoint index][user_id] = unix timestamp of first arrival
    $arrivals = array_fill(0, count($checkpoints), []);

    foreach ($riders as $rider) {
        $userId = (int)$rider['member_id'];
        try {
            $pings = dbFetchAll(
                "SELECT lat, lng, created_at FROM member_pings
                 WHERE user_id = ? AND shift_id IN ($placeholders)
                 ORDER BY created_at ASC",
                array_merge([$userId], $shiftIds)
            );
        } catch (Exception $e) {
            continue;
        }

        foreach ($checkpoints as $idx => $checkpoint) {
            foreach ($pings as $ping) {
                $distance = rideDistanceMeters(
                    (float)$ping['lat'], (float)$ping['lng'],
                    (float)$checkpoint['lat'], (float)$checkpoint['lng']
                );
                if ($distance <= $thresholdMeters) {
                    $arrivals[$idx][$userId] = strtotime((string)$ping['created_at']);
                    break; // earliest arrival only
                }
            }
        }
    }

    $result = [];
    foreach ($checkpoints as $idx => $checkpoint) {
        $arrived = [];
        $missing = [];
        foreach ($riders as $rider) {
            $userId = (int)$rider['member_id'];
            if (isset($arrivals[$idx][$userId])) {
                $arrived[] = ['name' => $rider['name'], 'time' => date('H:i', $arrivals[$idx][$userId]), 'ts' => $arrivals[$idx][$userId]];
            } else {
                $missing[] = $rider['name'];
            }
        }
        usort($arrived, fn($a, $b) => $a['ts'] <=> $b['ts']);
        $arrivedCount = count($arrived);
        $totalCount = count($riders);

        $result[] = [
            'title' => $checkpoint['title'] ?: _t('Stop ', 'Σημείο ') . ($idx + 1),
            'arrived_count' => $arrivedCount,
            'total_count' => $totalCount,
            'arrived' => $arrived,
            'missing' => $missing,
            'status' => $arrivedCount === 0 ? 'pending' : ($arrivedCount === $totalCount ? 'complete' : 'attention'),
        ];
    }

    return ['checkpoints' => $result, 'has_data' => true];
}

/**
 * Post-ride summary of the group_split/group_rejoined events already
 * persisted by detectGroupSplit() during the ride — pairs each split with
 * the next rejoin to compute how long the group was actually fragmented,
 * rather than just listing the raw events (already shown separately in the
 * incidents table). A split with no following rejoin means the group was
 * still split when the ride ended (or tracking stopped) — duration then
 * runs to the mission's end_datetime if that's in the past, else unknown.
 */
function buildRideGroupCohesionSummary(int $missionId, array $mission): array {
    $empty = ['incidents' => [], 'total_incidents' => 0, 'total_fragmented_minutes' => 0, 'has_data' => false];
    if ($missionId <= 0 || !rideEventTableExists()) {
        return $empty;
    }

    $rows = dbFetchAll(
        "SELECT event_type, message, created_at FROM ride_events
         WHERE mission_id = ? AND event_type IN ('group_split', 'group_rejoined')
         ORDER BY created_at ASC, id ASC",
        [$missionId]
    );
    if (empty($rows)) {
        return $empty;
    }

    $missionEndTs = !empty($mission['end_datetime']) ? strtotime($mission['end_datetime']) : null;
    $nowTs = time();

    $incidents = [];
    $totalFragmentedSeconds = 0;
    $pendingSplit = null;

    foreach ($rows as $row) {
        $ts = strtotime($row['created_at']);
        if ($row['event_type'] === 'group_split') {
            // A new split while a previous one was still open (shouldn't
            // normally happen given detectGroupSplit()'s own dedup) just
            // starts fresh rather than losing the earlier one.
            if ($pendingSplit !== null) {
                $incidents[] = $pendingSplit;
            }
            $pendingSplit = ['split_ts' => $ts, 'split_message' => $row['message'], 'rejoined_ts' => null];
        } elseif ($row['event_type'] === 'group_rejoined' && $pendingSplit !== null) {
            $pendingSplit['rejoined_ts'] = $ts;
            $totalFragmentedSeconds += max(0, $ts - $pendingSplit['split_ts']);
            $incidents[] = $pendingSplit;
            $pendingSplit = null;
        }
    }
    if ($pendingSplit !== null) {
        // Still split when the recorded events run out — count toward the
        // total only if the mission has actually ended (a still-active
        // ride's "fragmented time so far" isn't a settled figure yet).
        if ($missionEndTs !== null && $missionEndTs > $pendingSplit['split_ts']) {
            $totalFragmentedSeconds += max(0, min($missionEndTs, $nowTs) - $pendingSplit['split_ts']);
        }
        $incidents[] = $pendingSplit;
    }

    $formatted = array_map(function ($incident) {
        $durationSeconds = $incident['rejoined_ts'] !== null
            ? max(0, $incident['rejoined_ts'] - $incident['split_ts'])
            : null;
        return [
            'split_at' => date('H:i', $incident['split_ts']),
            'split_message' => $incident['split_message'],
            'rejoined_at' => $incident['rejoined_ts'] !== null ? date('H:i', $incident['rejoined_ts']) : null,
            'duration_minutes' => $durationSeconds !== null ? (int)ceil($durationSeconds / 60) : null,
            'still_split' => $incident['rejoined_ts'] === null,
        ];
    }, $incidents);

    return [
        'incidents' => $formatted,
        'total_incidents' => count($formatted),
        'total_fragmented_minutes' => (int)ceil($totalFragmentedSeconds / 60),
        'has_data' => true,
    ];
}

/**
 * Post-ride summary of controller-assigned Buddy Pairs (Safety Roadmap
 * Item 11): who was paired with whom, and the furthest apart each pair
 * actually got during the ride. Storage is one-directional
 * (participation_requests.buddy_user_id) but, like the live check,
 * resolved symmetrically here — only today's final assignment is known,
 * not a history of re-pairings mid-ride.
 */
function buildRideBuddyPairsSummary(int $missionId): array {
    $empty = ['pairs' => [], 'has_data' => false];
    $shiftIds = getRideShiftIds($missionId);
    if (empty($shiftIds) || !ridePingTableExists()) {
        return $empty;
    }

    $placeholders = implode(',', array_fill(0, count($shiftIds), '?'));
    $rows = dbFetchAll(
        "SELECT pr.member_id AS user_id, pr.buddy_user_id, u.name
         FROM participation_requests pr
         JOIN users u ON u.id = pr.member_id
         WHERE pr.shift_id IN ($placeholders) AND pr.status = ? AND pr.buddy_user_id IS NOT NULL",
        array_merge($shiftIds, [PARTICIPATION_APPROVED])
    );
    if (empty($rows)) {
        return $empty;
    }

    $namesById = [];
    foreach (dbFetchAll(
        "SELECT pr.member_id AS user_id, u.name FROM participation_requests pr
         JOIN users u ON u.id = pr.member_id
         WHERE pr.shift_id IN ($placeholders) AND pr.status = ?",
        array_merge($shiftIds, [PARTICIPATION_APPROVED])
    ) as $r) {
        $namesById[(int)$r['user_id']] = $r['name'];
    }

    $seenPairs = [];
    $pairs = [];
    $separationThresholdMeters = (int)getSetting('ride_buddy_separation_meters', 500);

    foreach ($rows as $row) {
        $idA = (int)$row['user_id'];
        $idB = (int)$row['buddy_user_id'];
        if ($idB <= 0 || !isset($namesById[$idB])) {
            continue;
        }
        $key = min($idA, $idB) . ':' . max($idA, $idB);
        if (isset($seenPairs[$key])) {
            continue;
        }
        $seenPairs[$key] = true;

        $pingsA = dbFetchAll(
            "SELECT lat, lng, created_at FROM member_pings WHERE user_id = ? AND shift_id IN ($placeholders) ORDER BY created_at ASC",
            array_merge([$idA], $shiftIds)
        );
        $pingsB = dbFetchAll(
            "SELECT lat, lng, created_at FROM member_pings WHERE user_id = ? AND shift_id IN ($placeholders) ORDER BY created_at ASC",
            array_merge([$idB], $shiftIds)
        );

        $maxDistance = null;
        $maxDistanceTs = null;
        $separatedSamples = 0;
        $ratedSamples = 0;
        if (!empty($pingsA) && !empty($pingsB)) {
            // For each of A's pings, pair it with B's closest-in-time ping
            // (nearest-timestamp match, not a strict merge) — cheap enough
            // for an on-demand report and avoids assuming both riders ping
            // at the same cadence or in lockstep.
            $bIndex = 0;
            foreach ($pingsA as $pingA) {
                $aTs = strtotime($pingA['created_at']);
                while ($bIndex < count($pingsB) - 1
                    && abs(strtotime($pingsB[$bIndex + 1]['created_at']) - $aTs) <= abs(strtotime($pingsB[$bIndex]['created_at']) - $aTs)) {
                    $bIndex++;
                }
                $pingB = $pingsB[$bIndex];
                if (abs(strtotime($pingB['created_at']) - $aTs) > 300) {
                    continue; // no reasonably-contemporaneous ping from the buddy
                }
                $distance = rideDistanceMeters((float)$pingA['lat'], (float)$pingA['lng'], (float)$pingB['lat'], (float)$pingB['lng']);
                $ratedSamples++;
                if ($distance > $separationThresholdMeters) {
                    $separatedSamples++;
                }
                if ($maxDistance === null || $distance > $maxDistance) {
                    $maxDistance = $distance;
                    $maxDistanceTs = $aTs;
                }
            }
        }

        $pairs[] = [
            'name_a' => $namesById[$idA],
            'name_b' => $namesById[$idB],
            'max_distance_meters' => $maxDistance !== null ? (int)round($maxDistance) : null,
            'max_distance_time' => $maxDistanceTs !== null ? date('H:i', $maxDistanceTs) : null,
            'separated_percent' => $ratedSamples > 0 ? (int)round(($separatedSamples / $ratedSamples) * 100) : null,
        ];
    }

    return ['pairs' => $pairs, 'has_data' => !empty($pairs)];
}

function resolveActiveMissionDayRoute(array $mission): array {
    $missionDays = dbFetchAll(
        "SELECT * FROM mission_days WHERE mission_id = ? ORDER BY day_number",
        [$mission['id']]
    );

    if (empty($missionDays)) {
        return $mission + ['is_multiday' => false, 'active_day_label' => null];
    }

    $today = date('Y-m-d');
    $activeDay = null;
    foreach ($missionDays as $day) {
        if ($day['day_date'] === $today) {
            $activeDay = $day;
            break;
        }
    }
    if ($activeDay === null) {
        $activeDay = $today < $missionDays[0]['day_date']
            ? $missionDays[0]
            : $missionDays[count($missionDays) - 1];
    }

    $label = ($activeDay['title'] ?: _t('Day ', 'Μέρα ') . (int)$activeDay['day_number'])
        . ' · ' . date('d/m', strtotime($activeDay['day_date']));

    return array_merge($mission, [
        'route_points'           => $activeDay['route_points'],
        'route_geometry'         => $activeDay['route_geometry'],
        'route_distance_meters'  => $activeDay['route_distance_meters'],
        'route_duration_seconds' => $activeDay['route_duration_seconds'],
        'route_provider'         => $activeDay['route_provider'],
        'is_multiday'            => true,
        'active_day_label'       => $label,
    ]);
}

function rideEventTableExists(): bool {
    return !empty(rideSchemaCapabilities()['ride_events']['exists']);
}

// Auto-creates a broadcast-to-everyone command (mirrors api-ride-commands.php's
// own create-flow recipient population exactly) so system-triggered check-ins
// (Halt stop/resume acknowledgment) get the same live who's-confirmed
// checklist as a manually-sent Ready Check, without a human having to send
// one. Only ever called from server-side code, never from a raw client POST,
// so command_type here doesn't need to pass api-ride-commands.php's own
// user-facing whitelist.
function broadcastRideCommand(int $missionId, int $createdBy, string $commandType): int {
    $commandId = (int)dbInsert(
        "INSERT INTO mission_commands (mission_id, created_by, command_type, instruction, target_user_id) VALUES (?, ?, ?, NULL, NULL)",
        [$missionId, $createdBy, $commandType]
    );

    $shiftIds = getRideShiftIds($missionId);
    if (!empty($shiftIds)) {
        $placeholders = implode(',', array_fill(0, count($shiftIds), '?'));
        $rows = dbFetchAll(
            "SELECT DISTINCT member_id FROM participation_requests WHERE shift_id IN ($placeholders) AND status = ?",
            array_merge($shiftIds, [PARTICIPATION_APPROVED])
        );
        foreach ($rows as $row) {
            dbExecute(
                "INSERT IGNORE INTO mission_command_recipients (command_id, user_id) VALUES (?, ?)",
                [$commandId, (int)$row['member_id']]
            );
        }
    }

    return $commandId;
}

function recordRideEvent(array $event): ?int {
    if (!rideEventTableExists()) {
        return null;
    }

    $metadata = $event['metadata'] ?? null;
    if (is_array($metadata)) {
        $metadata = json_encode($metadata, JSON_UNESCAPED_UNICODE);
    }

    $fingerprint = $event['fingerprint'] ?? null;
    try {
        // The `id = LAST_INSERT_ID(id)` in the update clause is what makes
        // this function's return value honest on the dedupe path. MySQL only
        // gives LAST_INSERT_ID() a meaningful value after an ON DUPLICATE KEY
        // UPDATE if the SET list assigns it, so an updated row otherwise left
        // lastInsertId() reporting whatever the connection last inserted —
        // zero in api-ride-halt.php and api-ride-recall.php, which are this
        // function's first insert and hand the id straight back to the
        // client. Assigning id to itself through LAST_INSERT_ID() is the
        // standard no-op that publishes the existing row's id instead.
        dbInsert(
            "INSERT INTO ride_events (
                mission_id, shift_id, user_id, participation_id, event_type, severity,
                title, message, lat, lng, metadata, fingerprint, created_at
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE
                id = LAST_INSERT_ID(id),
                message = VALUES(message),
                lat = VALUES(lat),
                lng = VALUES(lng),
                metadata = VALUES(metadata),
                resolved_at = NULL,
                resolved_by = NULL",
            [
                (int)$event['mission_id'],
                isset($event['shift_id']) ? (int)$event['shift_id'] : null,
                isset($event['user_id']) ? (int)$event['user_id'] : null,
                isset($event['participation_id']) ? (int)$event['participation_id'] : null,
                (string)$event['event_type'],
                (string)($event['severity'] ?? 'info'),
                mb_substr((string)$event['title'], 0, 160),
                $event['message'] ?? null,
                $event['lat'] ?? null,
                $event['lng'] ?? null,
                $metadata,
                $fingerprint,
            ]
        );
        return (int)db()->lastInsertId();
    } catch (Exception $e) {
        error_log('[ride event] Failed: ' . $e->getMessage());
        return null;
    }
}

function getRideEvents(int $missionId, int $limit = 30, bool $activeOnly = false): array {
    if (!rideEventTableExists()) {
        return [];
    }

    $limit = max(1, min(100, $limit));
    $where = 'mission_id = ?';
    $order = 're.created_at DESC, re.id DESC';
    if ($activeOnly) {
        $where .= ' AND resolved_at IS NULL';
        // The active list is what every client alarm state machine reads to
        // decide "is this emergency still live?" (SOS, RTB, Emergency Halt,
        // "Είσαι καλά;"), so the LIMIT must never be able to drop an
        // emergency. Ordered purely by recency it could: 'info' rows are
        // unresolvable by convention and several of them are generated on a
        // timer (group_split/group_rejoined carry a per-minute fingerprint,
        // checkpoint_arrival one per rider per stop), so on a long ride they
        // accumulate without bound and, being newer, push the oldest rows
        // out first — which is exactly where a halt raised an hour ago and
        // still unresolved lives. The client then hid the banner, stopped
        // the alarm and announced the all-clear on a ride that was still
        // halted. Ranking by severity first means the rows that can silence
        // an alarm are the last to be dropped, never the first; recency
        // still orders within a rank, and api-ride-data.php re-sorts the
        // merged payload by time anyway, so display order is unaffected.
        $order = "CASE re.severity
                      WHEN 'danger' THEN 0
                      WHEN 'recall' THEN 1
                      WHEN 'warning' THEN 2
                      ELSE 3
                  END ASC, " . $order;
    }

    return dbFetchAll(
        "SELECT re.*, u.name as user_name, rb.name as resolved_by_name
         FROM ride_events re
         LEFT JOIN users u ON u.id = re.user_id
         LEFT JOIN users rb ON rb.id = re.resolved_by
         WHERE {$where}
         ORDER BY {$order}
         LIMIT {$limit}",
        [$missionId]
    );
}

function getRideEvent(int $eventId): ?array {
    if (!rideEventTableExists()) {
        return null;
    }

    return dbFetchOne(
        "SELECT * FROM ride_events WHERE id = ?",
        [$eventId]
    );
}

/**
 * Returns whether THIS call is the one that resolved the event, not merely
 * whether the event is now resolved. Callers that do something beyond the
 * row update -- api-ride-event-resolve.php broadcasts the "everyone confirm
 * you're back on the road" checklist -- must only act when they actually
 * won the transition, or a retried request and a second controller tapping
 * at the same moment each fire their own copy of it.
 *
 * The COALESCE kept the first resolver's name and timestamp, which is still
 * the behaviour we want, but it made the UPDATE match an already-resolved
 * row, so the old `> 0` return value could not distinguish the two cases.
 * Claiming on `resolved_at IS NULL` gives an unambiguous answer and is the
 * same atomic-claim shape used by the escalation paths above.
 */
function resolveRideEvent(int $eventId, int $userId): bool {
    if (!rideEventTableExists()) {
        return false;
    }

    return dbExecute(
        "UPDATE ride_events
         SET resolved_at = NOW(),
             resolved_by = ?
         WHERE id = ? AND resolved_at IS NULL",
        [$userId, $eventId]
    ) > 0;
}

function getResolvedRideEventFingerprints(int $missionId): array {
    if (!rideEventTableExists()) {
        return [];
    }

    $rows = dbFetchAll(
        "SELECT fingerprint
         FROM ride_events
         WHERE mission_id = ?
           AND resolved_at IS NOT NULL
           AND fingerprint IS NOT NULL
           AND created_at >= DATE_SUB(NOW(), INTERVAL 12 HOUR)",
        [$missionId]
    );

    return array_fill_keys(array_column($rows, 'fingerprint'), true);
}

function ridePartnerTypeMeta(): array {
    return [
        'workshop' => ['label' => _t('Workshop', 'Συνεργείο'), 'icon' => 'bi-tools', 'color' => '#0d6efd'],
        'parts' => ['label' => _t('Spare Parts', 'Ανταλλακτικά'), 'icon' => 'bi-gear', 'color' => '#198754'],
        'tires' => ['label' => _t('Tires', 'Ελαστικά'), 'icon' => 'bi-circle', 'color' => '#ffc107'],
        'roadside' => ['label' => _t('Roadside Assistance', 'Οδική Βοήθεια'), 'icon' => 'bi-truck', 'color' => '#dc3545'],
    ];
}

function getRideNearbyPartners(float $lat, float $lng, int $limit = 5): array {
    try {
        $rows = dbFetchAll(
            "SELECT id, type, name, description, address, area, phone, website, maps_link,
                    latitude, longitude, subscription_status
             FROM partner_locations
             WHERE is_active = 1
               AND latitude IS NOT NULL
               AND longitude IS NOT NULL"
        );
    } catch (Exception $e) {
        return [];
    }

    $typeMeta = ridePartnerTypeMeta();
    $partners = [];
    foreach ($rows as $row) {
        $distance = rideDistanceMeters($lat, $lng, (float)$row['latitude'], (float)$row['longitude']);
        $mapsUrl = $row['maps_link'] ?: 'https://www.google.com/maps?q=' . urlencode($row['latitude'] . ',' . $row['longitude']);
        $navUrl = 'https://www.google.com/maps/dir/?api=1&destination=' . urlencode($row['latitude'] . ',' . $row['longitude']) . '&travelmode=driving';
        $meta = $typeMeta[$row['type']] ?? ['label' => $row['type'], 'icon' => 'bi-geo-alt', 'color' => '#6c757d'];

        $partners[] = [
            'id' => (int)$row['id'],
            'type' => $row['type'],
            'type_label' => $meta['label'],
            'type_icon' => $meta['icon'],
            'type_color' => $meta['color'],
            'name' => $row['name'],
            'description' => $row['description'],
            'area' => $row['area'],
            'address' => $row['address'],
            'phone' => $row['phone'],
            'website' => $row['website'],
            'maps_url' => $mapsUrl,
            'nav_url' => $navUrl,
            'lat' => (float)$row['latitude'],
            'lng' => (float)$row['longitude'],
            'subscription_status' => $row['subscription_status'],
            'is_subscriber' => $row['subscription_status'] === 'active',
            'distance_meters' => round($distance),
            'distance_label' => rideFormatDistance($distance),
        ];
    }

    usort($partners, function ($a, $b) {
        if ($a['is_subscriber'] !== $b['is_subscriber']) {
            return $a['is_subscriber'] ? -1 : 1;
        }
        return $a['distance_meters'] <=> $b['distance_meters'];
    });

    return array_slice($partners, 0, max(1, min(20, $limit)));
}

/**
 * Unified chronological activity feed for a mission — status changes/SOS/
 * breakdown/RTB (ride_events), chat messages, and commands-with-ack, each
 * tagged with its own 'kind' so a viewer/exporter can tell them apart.
 * Shared by the live Ride Control activity panel and the CSV export so
 * both always show exactly the same data.
 */
function buildRideActivityLog(int $missionId, int $limit = 500): array {
    $entries = [];

    foreach (getRideEvents($missionId, $limit, false) as $event) {
        $entries[] = [
            'kind' => 'event',
            'ts' => strtotime($event['created_at']),
            'actor' => $event['user_name'] ?: '—',
            'summary' => $event['title'],
            'detail' => $event['message'] ?: '',
            'status' => $event['resolved_at'] ? _t('Resolved', 'Επιλύθηκε') : _t('Active', 'Ενεργό'),
        ];
    }

    $chatRows = dbFetchAll(
        "SELECT m.created_at, u.name AS user_name, m.message
         FROM mission_chat_messages m
         JOIN users u ON u.id = m.user_id
         WHERE m.mission_id = ? ORDER BY m.id DESC LIMIT ?",
        [$missionId, $limit]
    );
    foreach ($chatRows as $row) {
        $entries[] = [
            'kind' => 'chat',
            'ts' => strtotime($row['created_at']),
            'actor' => $row['user_name'],
            'summary' => _t('Chat message', 'Μήνυμα συζήτησης'),
            'detail' => $row['message'],
            'status' => '',
        ];
    }

    $commandRows = dbFetchAll(
        "SELECT c.created_at, c.command_type, c.instruction, cu.name AS created_by_name, tu.name AS target_name
         FROM mission_commands c
         JOIN users cu ON cu.id = c.created_by
         LEFT JOIN users tu ON tu.id = c.target_user_id
         WHERE c.mission_id = ? ORDER BY c.id DESC LIMIT ?",
        [$missionId, $limit]
    );
    $typeLabels = ['location' => _t('Location', 'Θέση'), 'photo' => _t('Photo', 'Φωτογραφία'), 'free' => _t('Instruction', 'Οδηγία')];
    foreach ($commandRows as $row) {
        $entries[] = [
            'kind' => 'command',
            'ts' => strtotime($row['created_at']),
            'actor' => $row['created_by_name'],
            'summary' => _t('Command: ', 'Εντολή: ') . ($typeLabels[$row['command_type']] ?? $row['command_type']) . ' → ' . ($row['target_name'] ?: _t('All', 'Όλοι')),
            'detail' => $row['instruction'] ?: '',
            'status' => '',
        ];
    }

    usort($entries, fn($a, $b) => $b['ts'] <=> $a['ts']);

    return array_slice($entries, 0, $limit);
}

function buildRideDebriefSuggestion(int $missionId): array {
    $events = getRideEvents($missionId, 100, false);
    $eventCounts = [];
    $resolvedCount = 0;
    foreach ($events as $event) {
        $type = $event['event_type'];
        if (str_starts_with($type, 'status_')) {
            $type = substr($type, 7);
        }
        $eventCounts[$type] = ($eventCounts[$type] ?? 0) + 1;
        if (!empty($event['resolved_at'])) {
            $resolvedCount++;
        }
    }

    $shiftIds = getRideShiftIds($missionId);
    $pingStats = [
        'riders' => 0,
        'first_ping' => null,
        'last_ping' => null,
        'total_pings' => 0,
    ];
    if (!empty($shiftIds)) {
        try {
            $placeholders = implode(',', array_fill(0, count($shiftIds), '?'));
            $row = dbFetchOne(
                "SELECT COUNT(*) as total_pings,
                        COUNT(DISTINCT user_id) as riders,
                        MIN(created_at) as first_ping,
                        MAX(created_at) as last_ping
                 FROM member_pings
                 WHERE shift_id IN ($placeholders)",
                $shiftIds
            );
            if ($row) {
                $pingStats = [
                    'riders' => (int)$row['riders'],
                    'first_ping' => $row['first_ping'],
                    'last_ping' => $row['last_ping'],
                    'total_pings' => (int)$row['total_pings'],
                ];
            }
        } catch (Exception $e) {
            // Keep debrief usable even if GPS table is not available.
        }
    }

    $typeLabels = [
        'needs_help' => 'SOS',
        'breakdown' => _t('breakdown', 'βλάβη'),
        'left_behind' => _t('rider left behind', 'μέλος που έμεινε πίσω'),
        'off_route' => _t('off route', 'εκτός διαδρομής'),
        'stationary' => _t('stationary', 'ακινητοποίηση'),
        'stale' => _t('signal lost', 'απώλεια στίγματος'),
        'sudden_deceleration' => _t('sudden deceleration', 'απότομη επιβράδυνση'),
        'nervous_riding' => _t('nervous riding', 'νευρική οδήγηση'),
        'group_split' => _t('group split', 'διάσπαση ομάδας'),
        'group_rejoined' => _t('group rejoined', 'επανένωση ομάδας'),
        'on_way' => _t('start/rolling', 'έναρξη/κίνηση'),
        'on_site' => _t('stop', 'στάση'),
        'ok' => _t('OK status', 'δήλωση ΟΚ'),
    ];

    $countParts = [];
    foreach ($eventCounts as $type => $count) {
        $countParts[] = $count . ' ' . ($typeLabels[$type] ?? $type);
    }

    $summaryLines = [];
    if ($pingStats['riders'] > 0) {
        $summaryLines[] = _t('Ride Mode was used by ' . $pingStats['riders'] . ' riders with ' . $pingStats['total_pings'] . ' GPS pings', 'Το Ride Mode χρησιμοποιήθηκε από ' . $pingStats['riders'] . ' μέλη με ' . $pingStats['total_pings'] . ' στίγματα GPS')
            . ($pingStats['first_ping'] && $pingStats['last_ping']
                ? _t(' from ' . date('H:i', strtotime($pingStats['first_ping'])) . ' to ' . date('H:i', strtotime($pingStats['last_ping'])) . '.', ' από ' . date('H:i', strtotime($pingStats['first_ping'])) . ' έως ' . date('H:i', strtotime($pingStats['last_ping'])) . '.')
                : '.');
    } else {
        $summaryLines[] = _t('No GPS pings recorded from Ride Mode.', 'Δεν καταγράφηκαν στίγματα GPS από Ride Mode.');
    }

    if (!empty($countParts)) {
        $summaryLines[] = _t(count($events) . ' route events recorded: ' . implode(', ', $countParts) . '.', 'Καταγράφηκαν ' . count($events) . ' συμβάντα διαδρομής: ' . implode(', ', $countParts) . '.');
    } else {
        $summaryLines[] = _t('No route events recorded.', 'Δεν καταγράφηκαν συμβάντα διαδρομής.');
    }

    if (count($events) > 0) {
        $summaryLines[] = _t($resolvedCount . ' of ' . count($events) . ' events marked as resolved.', $resolvedCount . ' από τα ' . count($events) . ' συμβάντα έχουν σημειωθεί ως επιλυμένα.');
    }

    $incidentLines = [];
    foreach (array_reverse($events) as $event) {
        $type = $event['event_type'];
        if (str_starts_with($type, 'status_')) {
            $type = substr($type, 7);
        }
        if (!in_array($type, ['needs_help', 'breakdown', 'left_behind', 'off_route', 'stationary', 'stale', 'sudden_deceleration', 'nervous_riding', 'group_split', 'group_rejoined'], true)) {
            continue;
        }
        $line = date('H:i', strtotime($event['created_at'])) . ' - ' . ($event['message'] ?: $event['title']);
        if (!empty($event['resolved_at'])) {
            $line .= _t(' (resolved ', ' (επιλύθηκε ') . date('H:i', strtotime($event['resolved_at'])) . ')';
        }
        $incidentLines[] = $line;
    }

    return [
        'summary' => implode("\n", $summaryLines),
        'incidents' => empty($incidentLines) ? '' : implode("\n", $incidentLines),
        'event_count' => count($events),
        'resolved_count' => $resolvedCount,
        'ping_stats' => $pingStats,
    ];
}

function getRideReadinessSummary(int $missionId): array {
    $shiftIds = getRideShiftIds($missionId);
    $summary = [
        'total_approved' => 0,
        'approved' => 0,
        'tracking' => 0,
        'navigating' => 0,
        'stale' => 0,
        'not_started' => 0,
        'ready_percent' => 0,
    ];
    if (empty($shiftIds)) {
        return $summary;
    }

    $placeholders = implode(',', array_fill(0, count($shiftIds), '?'));
    $summary['total_approved'] = (int) dbFetchValue(
        "SELECT COUNT(DISTINCT pr.member_id)
         FROM participation_requests pr
         WHERE pr.shift_id IN ($placeholders)
           AND pr.status = ?",
        array_merge($shiftIds, [PARTICIPATION_APPROVED])
    );

    $gpsFilter = rideHasGpsEnabledColumn() ? ' AND pr.gps_enabled = 1' : '';
    $participants = dbFetchAll(
        "SELECT DISTINCT pr.member_id
         FROM participation_requests pr
         WHERE pr.shift_id IN ($placeholders)
           AND pr.status = ?{$gpsFilter}",
        array_merge($shiftIds, [PARTICIPATION_APPROVED])
    );
    $summary['approved'] = count($participants);
    if ($summary['approved'] === 0) {
        return $summary;
    }

    try {
        $pingRows = dbFetchAll(
            "SELECT vp.user_id, MAX(vp.created_at) as last_ping
             FROM member_pings vp
             WHERE vp.shift_id IN ($placeholders)
             GROUP BY vp.user_id",
            $shiftIds
        );
        $lastByUser = [];
        foreach ($pingRows as $row) {
            $lastByUser[(int)$row['user_id']] = $row['last_ping'];
        }

        $navRows = dbFetchAll(
            "SELECT member_id, MAX(navigating_since) as navigating_since
             FROM participation_requests
             WHERE shift_id IN ($placeholders)
               AND status = ?
             GROUP BY member_id",
            array_merge($shiftIds, [PARTICIPATION_APPROVED])
        );
        $navigatingByUser = [];
        foreach ($navRows as $row) {
            if (!empty($row['navigating_since'])) {
                $navigatingByUser[(int)$row['member_id']] = $row['navigating_since'];
            }
        }

        foreach ($participants as $participant) {
            $uid = (int)$participant['member_id'];
            if (empty($lastByUser[$uid])) {
                $summary['not_started']++;
                continue;
            }
            $lastPingTs = strtotime($lastByUser[$uid]);
            $age = time() - $lastPingTs;
            $navSince = $navigatingByUser[$uid] ?? null;
            $navSinceTs = $navSince ? strtotime($navSince) : null;
            $isNavigating = $navSinceTs !== null
                && $navSinceTs > $lastPingTs
                && (time() - $navSinceTs) <= 120;
            if ($isNavigating) {
                $summary['navigating']++;
            } elseif ($age > 120) {
                $summary['stale']++;
            } else {
                $summary['tracking']++;
            }
        }
    } catch (Exception $e) {
        $summary['not_started'] = $summary['approved'];
    }

    $summary['ready_percent'] = $summary['approved'] > 0
        ? (int)round(($summary['tracking'] / $summary['approved']) * 100)
        : 0;

    return $summary;
}

function rideChecklistDefinitions(): array {
    return [
        'ride_link_sent' => _t('Ride Link sent to participants', 'Στάλθηκε Ride Link στους συμμετέχοντες'),
        'gps_ready' => _t('Key participants are broadcasting GPS', 'Οι βασικοί συμμετέχοντες στέλνουν GPS'),
        'route_confirmed' => _t('Route and stop points confirmed', 'Επιβεβαιώθηκε η διαδρομή και τα σημεία στάσης'),
        'navigation_ready' => _t('Road captain has opened navigation', 'Ο road captain έχει ανοίξει πλοήγηση'),
        'screen_notice' => _t('Riders notified to keep screen awake', 'Έγινε ενημέρωση ότι η οθόνη πρέπει να μένει ανοιχτή'),
        'partners_checked' => _t('Nearby partners / roadside assistance checked', 'Ελέγχθηκαν κοντινοί συνεργάτες/οδική βοήθεια'),
        'sweep_rider' => _t('Sweep rider assigned', 'Ορίστηκε τελευταίος/sweep rider'),
    ];
}

function rideChecklistTableExists(): bool {
    return !empty(rideSchemaCapabilities()['ride_checklist_items']['exists']);
}

function getRideChecklist(int $missionId): array {
    $definitions = rideChecklistDefinitions();
    $items = [];
    foreach ($definitions as $key => $label) {
        $items[$key] = [
            'key' => $key,
            'label' => $label,
            'completed' => false,
            'completed_at' => null,
            'completed_by_name' => null,
        ];
    }
    if (!rideChecklistTableExists()) {
        return array_values($items);
    }

    $rows = dbFetchAll(
        "SELECT rci.*, u.name as completed_by_name
         FROM ride_checklist_items rci
         LEFT JOIN users u ON u.id = rci.completed_by
         WHERE rci.mission_id = ?",
        [$missionId]
    );
    foreach ($rows as $row) {
        $key = $row['item_key'];
        if (!isset($items[$key])) {
            continue;
        }
        $items[$key]['completed'] = !empty($row['completed_at']);
        $items[$key]['completed_at'] = $row['completed_at'];
        $items[$key]['completed_by_name'] = $row['completed_by_name'];
    }

    return array_values($items);
}

function setRideChecklistItem(int $missionId, string $itemKey, bool $completed, int $userId): bool {
    if (!rideChecklistTableExists() || !isset(rideChecklistDefinitions()[$itemKey])) {
        return false;
    }

    dbExecute(
        "INSERT INTO ride_checklist_items (mission_id, item_key, completed_at, completed_by)
         VALUES (?, ?, " . ($completed ? 'NOW()' : 'NULL') . ", ?)
         ON DUPLICATE KEY UPDATE
            completed_at = VALUES(completed_at),
            completed_by = VALUES(completed_by)",
        [$missionId, $itemKey, $completed ? $userId : null]
    );

    return true;
}

function getRideChecklistSummary(int $missionId): array {
    $items = getRideChecklist($missionId);
    $completed = count(array_filter($items, fn($item) => !empty($item['completed'])));
    return [
        'items' => $items,
        'completed' => $completed,
        'total' => count($items),
        'percent' => count($items) > 0 ? (int)round(($completed / count($items)) * 100) : 0,
    ];
}

/**
 * The per-rider pre-ride inspection, the counterpart to
 * rideChecklistDefinitions() above: that one is a single shared checklist the
 * controller ticks off for the whole mission, this one every rider answers for
 * their own bike before Ride Mode lets them start broadcasting.
 *
 * The bike half follows the Motorcycle Safety Foundation's T-CLOCS pre-ride
 * inspection (Tires/wheels, Controls, Lights & electrics, Oil & other fluids,
 * Chassis, Stands), taught in every MSF Basic RiderCourse, with fuel and load
 * added from IAM RoadSmart's POWDDERSS ride check. Wording is ours, condensed
 * to what a rider can honestly confirm on a phone at the meeting point --
 * T-CLOCS in full is a ~50-line workshop sheet, and a list nobody reads to the
 * end just gets tapped through.
 *
 * Items are deliberately phrased so every one of them applies to every bike
 * (hence "chain, belt or shaft" rather than "chain"). A rider who cannot
 * truthfully tick an item cannot start tracking at all, which would leave the
 * group with an untracked rider -- worse for safety than the item it enforces
 * -- so no item may be impossible to satisfy by bike type.
 */
function riderChecklistDefinitions(): array {
    return [
        'tires' => [
            'group' => _t('Motorcycle', 'Μηχανή'),
            'label' => _t('Tires', 'Ελαστικά'),
            'hint' => _t('Cold tire pressure, tread depth, no cuts or nails in sidewalls.', 'Πίεση με κρύα λάστιχα, πέλμα, σκισίματα ή καρφιά στα πλαϊνά.'),
        ],
        'brakes' => [
            'group' => _t('Motorcycle', 'Μηχανή'),
            'label' => _t('Brakes', 'Φρένα'),
            'hint' => _t('Lever and pedal travel, brake pad thickness, fluid level.', 'Διαδρομή μανέτας και ποδομοχλού, πάχος στα τακάκια, στάθμη υγρών.'),
        ],
        'lights' => [
            'group' => _t('Motorcycle', 'Μηχανή'),
            'label' => _t('Lights, turn signals & horn', 'Φώτα, φλας & κόρνα'),
            'hint' => _t('Low/high beam, brake light from both brakes, turn signals, horn.', 'Μεσαία, μεγάλα, στοπ και από τα δύο φρένα, φλας, κόρνα.'),
        ],
        'fluids' => [
            'group' => _t('Motorcycle', 'Μηχανή'),
            'label' => _t('Fluids & leaks', 'Υγρά & διαρροές'),
            'hint' => _t('Engine oil, coolant, no leaks underneath the bike.', 'Λάδι κινητήρα, ψυκτικό, καμία διαρροή κάτω από τη μηχανή.'),
        ],
        'drive' => [
            'group' => _t('Motorcycle', 'Μηχανή'),
            'label' => _t('Drivetrain', 'Μετάδοση'),
            'hint' => _t('Chain, belt, or shaft: tension and lubrication where needed.', 'Αλυσίδα, ιμάντας ή άξονας: τέντωμα και λίπανση όπου χρειάζεται.'),
        ],
        'controls' => [
            'group' => _t('Motorcycle', 'Μηχανή'),
            'label' => _t('Controls & mirrors', 'Χειριστήρια & καθρέπτες'),
            'hint' => _t('Throttle snaps back, cables free, smooth steering, mirrors adjusted.', 'Το γκάζι επαναφέρει μόνο του, ντίζες ελεύθερες, τιμόνι χωρίς μάγκωμα, καθρέπτες ρυθμισμένοι.'),
        ],
        'chassis' => [
            'group' => _t('Motorcycle', 'Μηχανή'),
            'label' => _t('Chassis & suspension', 'Πλαίσιο & αναρτήσεις'),
            'hint' => _t('Suspension, steering bearings, axle bolts tightened.', 'Αναρτήσεις, ρουλεμάν τιμονιού, βίδες αξόνων σφιγμένες.'),
        ],
        'stands' => [
            'group' => _t('Motorcycle', 'Μηχανή'),
            'label' => _t('Stands', 'Σταντ'),
            'hint' => _t('Side and center stands fold and lock properly, return spring in place.', 'Πλαϊνό και κεντρικό κλείνουν και ασφαλίζουν, ελατήριο στη θέση του.'),
        ],
        'fuel' => [
            'group' => _t('Motorcycle', 'Μηχανή'),
            'label' => _t('Fuel', 'Καύσιμο'),
            'hint' => _t('Enough fuel for the first leg, until the first scheduled fuel stop.', 'Αρκετό για το πρώτο σκέλος, μέχρι την πρώτη προγραμματισμένη στάση.'),
        ],
        'load' => [
            'group' => _t('Motorcycle', 'Μηχανή'),
            'label' => _t('Load & luggage', 'Φορτίο & αποσκευές'),
            'hint' => _t('Strapped securely, nothing near wheel, chain, or exhaust.', 'Δεμένα σφιχτά, τίποτα κοντά σε τροχό, αλυσίδα ή εξάτμιση.'),
        ],
        'gear' => [
            'group' => _t('Gear', 'Εξοπλισμός'),
            'label' => _t('Helmet & protective gear', 'Κράνος & προστατευτικός εξοπλισμός'),
            'hint' => _t('Helmet strapped with clean visor, gloves, boots, armored jacket.', 'Κράνος με κλειδωμένο λουράκι και καθαρή ζελατίνα, γάντια, μπότες, σακάκι με προστασίες.'),
        ],
        'phone' => [
            'group' => _t('Gear', 'Εξοπλισμός'),
            'label' => _t('Phone & documents', 'Κινητό & έγγραφα'),
            'hint' => _t('Charged phone with Ride Mode open, charger/powerbank, license and insurance.', 'Φορτισμένο κινητό με ανοιχτό Ride Mode, φορτιστής ή powerbank, δίπλωμα και ασφάλεια μαζί.'),
        ],
        'rider' => [
            'group' => _t('Rider & group', 'Αναβάτης & ομάδα'),
            'label' => _t('Readiness & briefing', 'Ετοιμότητα & ενημέρωση'),
            'hint' => _t('Well rested, free of alcohol or impairing medication. Familiar with route, stops, and hand signals.', 'Ξεκούραστος, χωρίς αλκοόλ ή φάρμακα που επηρεάζουν. Ξέρω τη διαδρομή, τις στάσεις και τα σήματα χεριού.'),
        ],
    ];
}

function riderChecklistTableExists(): bool {
    return !empty(rideSchemaCapabilities()['ride_rider_checklist']['exists']);
}

function getRiderChecklist(int $missionId, int $userId): array {
    $items = [];
    foreach (riderChecklistDefinitions() as $key => $definition) {
        $items[$key] = [
            'key' => $key,
            'group' => $definition['group'],
            'label' => $definition['label'],
            'hint' => $definition['hint'],
            'checked' => false,
            'checked_at' => null,
            'checked_time' => null,
        ];
    }
    if (!riderChecklistTableExists() || $missionId <= 0 || $userId <= 0) {
        return array_values($items);
    }

    $rows = dbFetchAll(
        "SELECT item_key, checked_at FROM ride_rider_checklist WHERE mission_id = ? AND user_id = ?",
        [$missionId, $userId]
    );
    foreach ($rows as $row) {
        $key = (string)$row['item_key'];
        if (!isset($items[$key])) {
            continue; // a key retired from the definitions above
        }
        $items[$key]['checked'] = !empty($row['checked_at']);
        $items[$key]['checked_at'] = $row['checked_at'];
        // Ticking an item is a statement about the bike at a moment in time --
        // "I checked the tyres" means nothing without "when" on a ride that
        // starts hours after someone opened the page. Preformatted here so
        // every screen shows the same clock (Europe/Athens, per config.php)
        // rather than the phone's own idea of the time.
        $items[$key]['checked_time'] = !empty($row['checked_at'])
            ? date('H:i', strtotime((string)$row['checked_at']))
            : null;
    }

    return array_values($items);
}

function setRiderChecklistItem(int $missionId, int $userId, string $itemKey, bool $checked): bool {
    if (!riderChecklistTableExists() || !isset(riderChecklistDefinitions()[$itemKey])) {
        return false;
    }

    dbExecute(
        "INSERT INTO ride_rider_checklist (mission_id, user_id, item_key, checked_at)
         VALUES (?, ?, ?, " . ($checked ? 'NOW()' : 'NULL') . ")
         ON DUPLICATE KEY UPDATE checked_at = VALUES(checked_at)",
        [$missionId, $userId, $itemKey]
    );

    return true;
}

function getRiderChecklistSummary(int $missionId, int $userId): array {
    $items = getRiderChecklist($missionId, $userId);
    $completed = count(array_filter($items, fn($item) => !empty($item['checked'])));
    $total = count($items);
    $lastAt = null;
    foreach ($items as $item) {
        if (!empty($item['checked_at']) && ($lastAt === null || $item['checked_at'] > $lastAt)) {
            $lastAt = $item['checked_at'];
        }
    }
    return [
        'items' => $items,
        'completed' => $completed,
        'total' => $total,
        // When the most recent tick happened. On a finished checklist this is
        // when the rider declared themselves ready.
        'last_checked_at' => $lastAt,
        'last_checked_time' => $lastAt !== null ? date('H:i', strtotime($lastAt)) : null,
        // available=false means the table has not been migrated in yet. The UI
        // must read that as "no gate at all", never as "nobody may start".
        'available' => riderChecklistTableExists(),
        'complete' => $total > 0 && $completed >= $total,
    ];
}

/**
 * How far every rider on this mission has got, as
 * [user_id => ['count' => n, 'last_checked_at' => ..., 'last_checked_time' => 'HH:MM']],
 * in one query -- this is polled for the controller list, so it must not grow
 * into a query per participant.
 */
function getRiderChecklistProgress(int $missionId): array {
    if (!riderChecklistTableExists() || $missionId <= 0) {
        return [];
    }

    $keys = array_keys(riderChecklistDefinitions());
    if (empty($keys)) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($keys), '?'));

    $rows = dbFetchAll(
        "SELECT user_id, COUNT(*) as checked_count, MAX(checked_at) as last_checked_at
         FROM ride_rider_checklist
         WHERE mission_id = ? AND checked_at IS NOT NULL AND item_key IN ($placeholders)
         GROUP BY user_id",
        array_merge([$missionId], $keys)
    );

    $progress = [];
    foreach ($rows as $row) {
        $progress[(int)$row['user_id']] = [
            'count' => (int)$row['checked_count'],
            'last_checked_at' => $row['last_checked_at'],
            'last_checked_time' => !empty($row['last_checked_at'])
                ? date('H:i', strtotime((string)$row['last_checked_at']))
                : null,
        ];
    }

    return $progress;
}

/**
 * Post-ride view of the per-rider pre-ride checklist, for ride-report.php.
 *
 * Deliberately not just a replay of the live controller card: the one thing a
 * report can say that a live list cannot is WHICH check the group keeps
 * skipping, across everyone, so item_stats is sorted by how often an item was
 * left unticked. Computed on view and never stored, like every other stat on
 * that page, so the definitions can change without a backfill.
 */
function buildRiderChecklistReport(int $missionId): array {
    $definitions = riderChecklistDefinitions();
    $totalItems = count($definitions);
    $empty = [
        'available' => riderChecklistTableExists(),
        'has_data' => false,
        'riders' => [],
        'item_stats' => [],
        'total_items' => $totalItems,
        'rider_count' => 0,
        'completed_count' => 0,
        'percent' => 0,
    ];

    $shiftIds = getRideShiftIds($missionId);
    if (!riderChecklistTableExists() || empty($shiftIds) || $totalItems === 0) {
        return $empty;
    }

    $placeholders = implode(',', array_fill(0, count($shiftIds), '?'));
    $riders = dbFetchAll(
        "SELECT DISTINCT pr.member_id AS user_id, u.name
         FROM participation_requests pr
         JOIN users u ON u.id = pr.member_id
         WHERE pr.shift_id IN ($placeholders) AND pr.status = ?
         ORDER BY u.name ASC",
        array_merge($shiftIds, [PARTICIPATION_APPROVED])
    );
    if (empty($riders)) {
        return $empty;
    }

    $ticksByUser = [];
    foreach (dbFetchAll(
        "SELECT user_id, item_key, checked_at FROM ride_rider_checklist
         WHERE mission_id = ? AND checked_at IS NOT NULL",
        [$missionId]
    ) as $row) {
        $key = (string)$row['item_key'];
        if (!isset($definitions[$key])) {
            continue; // an item retired from the definitions since the ride
        }
        $ticksByUser[(int)$row['user_id']][$key] = (string)$row['checked_at'];
    }

    $checkedPerItem = array_fill_keys(array_keys($definitions), 0);
    $reportRiders = [];
    $completedCount = 0;

    foreach ($riders as $rider) {
        $userId = (int)$rider['user_id'];
        $ticks = $ticksByUser[$userId] ?? [];
        $missing = [];
        foreach ($definitions as $key => $definition) {
            if (isset($ticks[$key])) {
                $checkedPerItem[$key]++;
            } else {
                $missing[] = $definition['label'];
            }
        }

        $times = array_values($ticks);
        sort($times);
        $complete = count($ticks) >= $totalItems;
        if ($complete) {
            $completedCount++;
        }

        $reportRiders[] = [
            'user_id' => $userId,
            'name' => $rider['name'],
            'done' => count($ticks),
            'complete' => $complete,
            'first_checked_at' => $times[0] ?? null,
            'last_checked_at' => !empty($times) ? $times[count($times) - 1] : null,
            'missing_labels' => $missing,
        ];
    }

    // Whoever did least comes first -- a report is read to find the problem,
    // not to admire the riders who did it right.
    usort($reportRiders, function (array $a, array $b): int {
        if ($a['complete'] !== $b['complete']) {
            return $a['complete'] ? 1 : -1;
        }
        if ($a['done'] !== $b['done']) {
            return $a['done'] <=> $b['done'];
        }
        return strcmp($a['name'], $b['name']);
    });

    $riderCount = count($riders);
    $itemStats = [];
    foreach ($definitions as $key => $definition) {
        $itemStats[] = [
            'key' => $key,
            'group' => $definition['group'],
            'label' => $definition['label'],
            'checked_count' => $checkedPerItem[$key],
            'missed_count' => $riderCount - $checkedPerItem[$key],
        ];
    }
    usort($itemStats, function (array $a, array $b): int {
        if ($a['missed_count'] !== $b['missed_count']) {
            return $b['missed_count'] <=> $a['missed_count'];
        }
        return strcmp($a['label'], $b['label']);
    });

    return [
        'available' => true,
        'has_data' => true,
        'riders' => $reportRiders,
        'item_stats' => $itemStats,
        'total_items' => $totalItems,
        'rider_count' => $riderCount,
        'completed_count' => $completedCount,
        'percent' => $riderCount > 0 ? (int)round(($completedCount / $riderCount) * 100) : 0,
    ];
}

function buildRideClosureSummary(int $missionId): array {
    $readiness = getRideReadinessSummary($missionId);
    $checklist = getRideChecklistSummary($missionId);
    $suggestion = buildRideDebriefSuggestion($missionId);
    $events = getRideEvents($missionId, 100, false);

    $activeEvents = 0;
    $dangerEvents = 0;
    $warningEvents = 0;
    foreach ($events as $event) {
        if (empty($event['resolved_at'])) {
            $activeEvents++;
        }
        if (($event['severity'] ?? '') === 'danger') {
            $dangerEvents++;
        } elseif (($event['severity'] ?? '') === 'warning') {
            $warningEvents++;
        }
    }

    $summaryLines = [
        _t('Approved participants: ' . (int)($readiness['total_approved'] ?? $readiness['approved']) . ' (GPS enabled: ' . (int)$readiness['approved'] . ').', 'Συμμετέχοντες εγκεκριμένοι: ' . (int)($readiness['total_approved'] ?? $readiness['approved']) . ' (με ενεργό GPS: ' . (int)$readiness['approved'] . ').'),
        _t('Ride Mode/GPS: ' . (int)$readiness['tracking'] . ' active, ' . (int)$readiness['stale'] . ' stale, ' . (int)$readiness['not_started'] . ' not started.', 'Ride Mode/GPS: ' . (int)$readiness['tracking'] . ' ενεργοί, ' . (int)$readiness['stale'] . ' stale, ' . (int)$readiness['not_started'] . ' χωρίς εκκίνηση.'),
        _t('Ride Mode events: ' . count($events) . ' total, ' . (int)$suggestion['resolved_count'] . ' resolved, ' . $activeEvents . ' active.', 'Συμβάντα Ride Mode: ' . count($events) . ' συνολικά, ' . (int)$suggestion['resolved_count'] . ' επιλυμένα, ' . $activeEvents . ' ενεργά.'),
        _t('Start checklist: ' . (int)$checklist['completed'] . '/' . (int)$checklist['total'] . ' (' . (int)$checklist['percent'] . '%).', 'Checklist εκκίνησης: ' . (int)$checklist['completed'] . '/' . (int)$checklist['total'] . ' (' . (int)$checklist['percent'] . '%).'),
    ];

    if (!empty($suggestion['summary'])) {
        $summaryLines[] = '';
        $summaryLines[] = $suggestion['summary'];
    }

    $incidents = trim((string)($suggestion['incidents'] ?? ''));
    if ($incidents === '' && $dangerEvents === 0 && $warningEvents === 0) {
        $incidents = _t('No critical Ride Mode incidents recorded.', 'Δεν καταγράφηκαν κρίσιμα συμβάντα από το Ride Mode.');
    }

    return [
        'readiness' => $readiness,
        'checklist' => $checklist,
        'event_count' => count($events),
        'resolved_count' => (int)$suggestion['resolved_count'],
        'active_event_count' => $activeEvents,
        'danger_event_count' => $dangerEvents,
        'warning_event_count' => $warningEvents,
        'summary' => trim(implode("\n", $summaryLines)),
        'incidents' => $incidents,
    ];
}
