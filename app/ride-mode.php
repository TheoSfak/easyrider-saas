<?php
/**
 * EasyRide - PWA Ride Mode / Ride Control
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/ride-functions.php';
requireLogin();

$currentUser = getCurrentUser();
$missionId = (int)get('mission_id', get('id', 0));
$mission = $missionId > 0 ? getRideMission($missionId) : null;

if (!$mission) {
    setFlash('error', __('ride_not_found'));
    redirect('missions.php');
}

if (!canAccessRideMission($mission, $currentUser)) {
    $denialReason = getRideAccessDenialReason($mission, $currentUser);
    if (function_exists('isGuest') && isGuest()) {
        http_response_code(403);
        echo '<!doctype html><html lang="el"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Ride Mode</title><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"></head><body class="bg-light d-flex align-items-center justify-content-center min-vh-100 p-3"><div class="card shadow-sm" style="max-width:460px"><div class="card-body text-center p-4"><h5 class="mb-2">Live Map / Ride Mode</h5><p class="text-muted mb-3">' . h($denialReason) . '</p><a href="logout.php" class="btn btn-outline-secondary btn-sm">' . _t('Logout', 'Αποσύνδεση') . '</a></div></div></body></html>';
        exit;
    }
    setFlash('error', $denialReason);
    redirect('mission-view.php?id=' . $missionId);
}

$isController = isRideController($mission, $currentUser);
$participation = getRideParticipation($missionId, (int)$currentUser['id']);
$mission = resolveActiveMissionDayRoute($mission);
$routePoints = normalizeRideRoutePoints($mission['route_points'] ?? '[]');
$routeMetrics = rideMissionRouteMetrics($mission, $routePoints);
$routeGeometry = rideRouteGeometry($mission);
$routeLineColor = rideRouteLineColor();
$commandBannerEnabled = getSetting('ride_command_banner_enabled', '1') === '1';
$directionsUrl = buildRideDirectionsUrl($routePoints);
$statusOptions = rideStatusOptions();
// Rendered into the page rather than waited for from the first poll: a rider
// standing at the meeting point on a bad connection still has to be able to
// tick their pre-ride checks and start broadcasting, and a Start gate that
// defaulted to "blocked until a poll succeeds" would lock out exactly the
// rider the group most needs to see on the map.
$riderChecklistSummary = $participation
    ? getRiderChecklistSummary($missionId, (int)$currentUser['id'])
    : ['items' => [], 'completed' => 0, 'total' => 0, 'available' => false, 'complete' => true];
$csrf = csrfToken();
$pageTitle = $isController ? 'Ride Control' : 'Ride Mode';

$sunsetLat = null;
$sunsetLng = null;
if (!empty($mission['latitude']) && !empty($mission['longitude'])) {
    $sunsetLat = (float)$mission['latitude'];
    $sunsetLng = (float)$mission['longitude'];
} elseif (!empty($routePoints)) {
    $sunsetLat = (float)$routePoints[0]['lat'];
    $sunsetLng = (float)$routePoints[0]['lng'];
}
$sunsetTs = null;
if ($sunsetLat !== null && $sunsetLng !== null) {
    $sunInfo = @date_sun_info(time(), $sunsetLat, $sunsetLng);
    $sunsetTs = (is_array($sunInfo) && is_int($sunInfo['sunset'] ?? null)) ? $sunInfo['sunset'] : null;
}
?>
<!doctype html>
<html lang="<?= htmlspecialchars(app_lang()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f172a">
    <meta name="csrf-token" content="<?= h($csrf) ?>">
    <title><?= h($pageTitle) ?> - <?= h(APP_NAME) ?></title>
    <link rel="manifest" href="manifest.json">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <style>
        :root {
            --ride-bg: #0f172a;
            --ride-panel: #ffffff;
            --ride-muted: #64748b;
        }
        body {
            margin: 0;
            background: #e5ebf2;
            color: #111827;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }
        .ride-shell {
            min-height: 100dvh;
            display: grid;
            grid-template-rows: auto minmax(320px, 48dvh) auto;
        }
        .ride-topbar {
            /* Same navy-to-red "tactical HQ" gradient as VolunteerOps' Action
               Room hero header — this page is EasyRide's own live-ops screen. */
            background: linear-gradient(135deg, #172554, #b91c1c);
            color: #fff;
            padding: calc(env(safe-area-inset-top, 0px) + 12px) 14px 12px;
        }
        .ride-topbar-tools {
            margin-top: 10px;
        }
        .ride-topbar-tools .btn.active {
            background: #198754;
            border-color: #198754;
            color: #fff;
        }
        #rideMapFullscreenExit {
            display: none;
            align-items: center;
            justify-content: center;
            position: fixed;
            top: calc(env(safe-area-inset-top, 0px) + 12px);
            right: 12px;
            z-index: 2001;
            width: 40px;
            height: 40px;
            padding: 0;
            border-radius: 50%;
            background: rgba(15, 23, 42, .72);
            color: #fff;
            border: 1px solid rgba(255, 255, 255, .35);
            font-size: 1.25rem;
            line-height: 1;
        }
        .ride-shell.map-fullscreen-active .ride-topbar,
        .ride-shell.map-fullscreen-active .ride-bottom {
            display: none;
        }
        /* !important is needed here: Leaflet sets position/width/height as
           an inline style directly on the map container at init time, which
           otherwise beats any stylesheet rule regardless of specificity. */
        .ride-shell.map-fullscreen-active #rideMap {
            position: fixed !important;
            inset: 0;
            width: 100vw !important;
            height: 100vh !important;
            z-index: 2000;
        }
        .ride-shell.map-fullscreen-active #rideMapFullscreenExit {
            display: flex;
        }
        @keyframes sos-pulse {
            0%, 100% { box-shadow: inset 0 0 0 0 rgba(220, 53, 69, 0); }
            50% { box-shadow: inset 0 0 60px 12px rgba(220, 53, 69, .6); }
        }
        #sosPulseOverlay {
            position: fixed;
            inset: 0;
            z-index: 3000;
            pointer-events: none;
            animation: sos-pulse 1.1s ease-in-out infinite;
        }
        @keyframes rtb-pulse {
            0%, 100% { box-shadow: inset 0 0 0 0 rgba(20, 83, 45, 0); }
            50% { box-shadow: inset 0 0 60px 12px rgba(20, 83, 45, .6); }
        }
        #rtbPulseOverlay {
            position: fixed;
            inset: 0;
            z-index: 2999;
            pointer-events: none;
            animation: rtb-pulse 1.4s ease-in-out infinite;
        }
        #rtbBanner {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 2998;
            background: #14532d;
            color: #fff;
            padding: calc(env(safe-area-inset-top, 0px) + 8px) 12px 8px;
            text-align: center;
            font-weight: 700;
        }
        /* Highest z-index of any banner — once the session's dead, nothing
           else on the page is actually updating anymore, so this is the one
           thing that must always win. No dismiss but "Ανανέωση" — there is
           nothing to acknowledge, only to fix. */
        #sessionExpiredBanner {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 3100;
            background: #1f2937;
            color: #fff;
            padding: calc(env(safe-area-inset-top, 0px) + 8px) 12px 8px;
            text-align: center;
            font-weight: 700;
        }
        /* Deliberately BELOW the SOS/Halt banners (3001): if an emergency
           bar is up it must keep this slot. Above everything ordinary,
           though — a frozen live map that still looks live is its own kind
           of hazard on this screen. */
        #staleDataBanner {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 2940;
            background: #b45309;
            color: #fff;
            padding: calc(env(safe-area-inset-top, 0px) + 8px) 12px 8px;
            text-align: center;
            font-weight: 700;
            font-size: .95rem;
        }
        #chatPanel, #commandsPanel, #activityPanel, #assistantPanel, #safetyPanel {
            position: fixed;
            right: 12px;
            bottom: calc(env(safe-area-inset-bottom, 0px) + 12px);
            width: min(360px, calc(100vw - 24px));
            height: min(480px, calc(100vh - 100px));
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, .35);
            z-index: 2500;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        .chat-panel-header {
            background: #172554;
            color: #fff;
            padding: 10px 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-weight: 700;
            font-size: .9rem;
        }
        .chat-panel-messages {
            flex: 1;
            overflow-y: auto;
            padding: 10px 12px;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .chat-msg {
            max-width: 85%;
            padding: 6px 10px;
            border-radius: 10px;
            background: #f1f5f9;
            font-size: .85rem;
        }
        .chat-msg.chat-msg-self {
            align-self: flex-end;
            background: #dbeafe;
        }
        .chat-msg .chat-msg-meta {
            font-size: .68rem;
            color: #64748b;
            margin-bottom: 2px;
        }
        .chat-panel-form {
            display: flex;
            gap: 6px;
            padding: 8px;
            border-top: 1px solid #e2e8f0;
        }
        #annotateToolbar {
            position: fixed;
            top: calc(env(safe-area-inset-top, 0px) + 8px);
            left: 50%;
            transform: translateX(-50%);
            z-index: 2200;
            background: rgba(15, 23, 42, .9);
            padding: 6px;
            border-radius: 10px;
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
            justify-content: center;
            max-width: calc(100vw - 20px);
        }
        .annotation-text-label {
            background: transparent;
            border: none;
            font-weight: 800;
            font-size: .82rem;
            white-space: nowrap;
            text-shadow: 0 1px 3px rgba(255, 255, 255, .9), 0 0 6px rgba(255, 255, 255, .9);
        }
        #sosBanner {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 3001;
            background: #dc3545;
            color: #fff;
            padding: calc(env(safe-area-inset-top, 0px) + 8px) 12px 8px;
            text-align: center;
            font-weight: 700;
        }
        #haltPulseOverlay {
            position: fixed;
            inset: 0;
            z-index: 3000;
            pointer-events: none;
            animation: sos-pulse 0.9s ease-in-out infinite;
        }
        #haltBanner {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 3001;
            background: #dc3545;
            color: #fff;
            padding: calc(env(safe-area-inset-top, 0px) + 10px) 12px 10px;
            text-align: center;
            font-weight: 800;
            font-size: 1.05rem;
        }
        #haltResumeAckBanner {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 2950;
            background: #14532d;
            color: #fff;
            padding: calc(env(safe-area-inset-top, 0px) + 8px) 12px 8px;
            text-align: center;
            font-weight: 700;
        }
        #haltTriggerBtn {
            font-weight: 800;
            font-size: .95rem;
            padding: .5rem 1rem;
        }
        #decelPulseOverlay {
            position: fixed;
            inset: 0;
            z-index: 3000;
            pointer-events: none;
            animation: sos-pulse 0.9s ease-in-out infinite;
        }
        #decelBanner {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 3001;
            background: #dc3545;
            color: #fff;
            padding: calc(env(safe-area-inset-top, 0px) + 10px) 12px 10px;
            text-align: center;
            font-weight: 800;
            font-size: 1.05rem;
        }
        #commandBanner {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 2900;
            display: flex;
            align-items: center;
            gap: 8px;
            background: #4338ca;
            color: #fff;
            padding: calc(env(safe-area-inset-top, 0px) + 8px) 12px 8px;
            font-weight: 600;
        }
        #commandBanner.command-banner-quiet {
            background: #475569;
            font-weight: 500;
            opacity: .95;
        }
        #statusAlertStack {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 2850;
            display: flex;
            flex-direction: column;
        }
        .status-alert-row {
            display: flex;
            align-items: center;
            gap: 8px;
            background: #b45309;
            color: #fff;
            padding: 8px 12px;
            font-weight: 600;
            border-top: 1px solid rgba(255, 255, 255, .18);
        }
        .status-alert-row:first-child {
            border-top: 0;
            padding-top: calc(env(safe-area-inset-top, 0px) + 8px);
        }
        .status-alert-row.status-alert-quiet {
            background: #475569;
            font-weight: 500;
            opacity: .95;
        }
        .command-banner-track {
            flex: 1;
            overflow: hidden;
            white-space: nowrap;
            min-width: 0;
        }
        .command-banner-track span {
            display: inline-block;
            padding-left: 100%;
            animation: command-marquee 14s linear infinite;
        }
        @keyframes command-marquee {
            from { transform: translateX(0); }
            to { transform: translateX(-100%); }
        }
        /* Hold-to-fire SOS (both the status-grid button and the tab-bar
           button share these classes) — a tap alone must never send SOS,
           same reasoning as VolunteerOps' Action Room: avoid a pocket/glove
           mis-tap firing a real emergency alert. */
        [data-sos-hold] {
            touch-action: none;
            -webkit-user-select: none;
            user-select: none;
            transition: transform .15s ease, box-shadow .3s ease;
        }
        [data-sos-hold].sos-arming {
            transform: scale(1.08);
            box-shadow: 0 0 0 8px rgba(220, 53, 69, .3);
            transition: transform 1s linear, box-shadow 1s linear;
        }
        [data-sos-hold].sos-fired {
            animation: sos-fired-pulse 1.4s ease;
        }
        @keyframes sos-fired-pulse {
            0%, 100% { box-shadow: none; }
            20%, 60% { box-shadow: 0 0 0 12px rgba(220, 53, 69, .4); }
        }
        /* Mobile bottom tab bar (riders only, <992px) — reorganizes the
           .ride-bottom cards into 4 tabs instead of one long scroll, same
           idea as VolunteerOps' "compact tabbed Action Room for volunteers
           on mobile". Desktop keeps today's layout untouched. */
        .ride-tabbar {
            display: none;
        }
        @media (max-width: 991.98px) {
            /* Ride Control (admin/captain), mobile: the map fills a full
               screen instead of the ~48% cap riders get — controllers watch
               the map most of the time; cards/tabs live below it, reached
               by scrolling. Step 1 of reorganizing that lower section into
               tabs like the rider view already has. */
            .ride-shell.ride-shell-control {
                grid-template-rows: auto 100dvh auto;
            }
            /* The fixed-bottom tab bar sits above chat/commands/activity's
               default 12px-from-bottom position and was covering their
               input field — lift them clear of the tab bar's height. */
            #chatPanel, #commandsPanel, #activityPanel, #assistantPanel, #safetyPanel {
                bottom: calc(env(safe-area-inset-bottom, 0px) + 72px);
            }
            .ride-tabbar {
                display: flex;
                align-items: stretch;
                justify-content: space-around;
                position: fixed;
                left: 0;
                right: 0;
                bottom: 0;
                z-index: 2600;
                background: #172554;
                padding-bottom: env(safe-area-inset-bottom, 0px);
                box-shadow: 0 -2px 12px rgba(0, 0, 0, .25);
            }
            .ride-tab-btn {
                flex: 1;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                gap: 2px;
                background: none;
                border: none;
                color: rgba(255, 255, 255, .65);
                font-size: .68rem;
                font-weight: 600;
                padding: 8px 4px 6px;
            }
            .ride-tab-btn i { font-size: 1.15rem; }
            .ride-tab-btn.active { color: #fff; }
            .ride-tabbar-sos {
                flex: 0 0 auto;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 0 6px;
            }
            .ride-tabbar-sos-btn {
                width: 54px;
                height: 54px;
                margin-top: -18px;
                border-radius: 50%;
                background: #dc3545;
                color: #fff;
                border: 3px solid #172554;
                font-size: .72rem;
                font-weight: 800;
                display: flex;
                align-items: center;
                justify-content: center;
                box-shadow: 0 2px 10px rgba(220, 53, 69, .5);
            }
            .ride-bottom.ride-bottom-tabbed {
                padding-bottom: 76px;
            }
            .ride-shell[data-active-tab] {
                grid-template-rows: auto 1fr;
            }
            .ride-shell[data-active-tab] #rideMap,
            .ride-shell[data-active-tab] .ride-bottom {
                grid-row: 2;
            }
            .ride-shell[data-active-tab] .ride-bottom {
                overflow-y: auto;
            }
            .ride-shell[data-active-tab="status"] #rideMap,
            .ride-shell[data-active-tab="team"] #rideMap {
                display: none;
            }
            .ride-shell[data-active-tab="map"] .ride-bottom {
                display: none;
            }
            .ride-shell[data-active-tab] .ride-bottom .ride-card[data-ride-tab] {
                display: none;
            }
            .ride-shell[data-active-tab="status"] .ride-bottom .ride-card[data-ride-tab="status"],
            .ride-shell[data-active-tab="team"] .ride-bottom .ride-card[data-ride-tab="team"] {
                display: block;
            }
        }
        .ride-title {
            font-size: 1rem;
            font-weight: 800;
            line-height: 1.2;
        }
        .ride-subtitle {
            color: #cbd5e1;
            font-size: .8rem;
        }
        .ride-status-pill {
            border: 1px solid #334155;
            border-radius: 999px;
            padding: 4px 9px;
            font-size: .72rem;
            white-space: nowrap;
        }
        #rideMap {
            width: 100%;
            height: 100%;
            background: #dbeafe;
            z-index: 1;
        }
        .map-follow-btn a {
            width: 34px;
            height: 34px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            background: #fff;
            color: #172033;
            text-decoration: none;
        }
        .map-follow-btn a:hover {
            background: #f1f5f9;
        }
        .ride-bottom {
            background: #f8fafc;
            padding: 12px;
            padding-bottom: calc(env(safe-area-inset-bottom, 0px) + 12px);
        }
        .ride-card {
            background: var(--ride-panel);
            border: 1px solid #dbe3ef;
            border-radius: 8px;
            box-shadow: 0 10px 24px rgba(15, 23, 42, .08);
        }
        .ride-primary-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
        }
        .ride-status-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px;
        }
        .ride-status-btn {
            min-height: 62px;
            border-radius: 8px;
            font-weight: 700;
            font-size: .82rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 3px;
        }
        .ride-status-btn i {
            font-size: 1.15rem;
        }
        .metric-lite {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 8px;
            background: #f8fafc;
            text-align: center;
            min-height: 58px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        .metric-lite strong {
            font-size: 1.15rem;
            line-height: 1.1;
        }
        .metric-lite span {
            font-size: .68rem;
            color: #64748b;
        }
        .ride-meta {
            color: var(--ride-muted);
            font-size: .78rem;
        }
        .ride-alert {
            border-left: 4px solid #dc3545;
            background: #fff7f7;
        }
        .participant-row {
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 8px;
            align-items: center;
            border-top: 1px solid #edf2f7;
            padding: 8px 0;
        }
        .participant-row:first-child {
            border-top: 0;
            padding-top: 0;
        }
        .participant-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 6px;
        }
        /* Route events: scrolls internally past ~5 rows instead of pushing
           the rest of the screen down. */
        #eventsList {
            max-height: 320px;
            overflow-y: auto;
        }
        /* Collapsible cards (checklist, participants) — collapsed by
           default to save vertical space on mobile; the header's badge
           (progress/count) stays visible either way. */
        .ride-card-toggle {
            cursor: pointer;
        }
        .ride-card-chevron {
            transition: transform .2s ease;
            color: #94a3b8;
        }
        .ride-card-collapsed .ride-card-chevron {
            transform: rotate(-90deg);
        }
        .rc-card-hidden {
            display: none;
        }
        .ride-card-collapsed .ride-card-collapsible-body {
            display: none;
        }
        /* Rider pre-ride checklist: 13 rows tapped on a phone, often with
           gloves on, so the whole row is the tap target and the hint wraps
           under the label instead of squeezing it. */
        .rider-check-group {
            font-size: .7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .04em;
            color: #64748b;
            margin: 12px 0 2px;
        }
        .rider-check-group:first-child {
            margin-top: 0;
        }
        .rider-check-row {
            display: grid;
            grid-template-columns: auto 1fr;
            gap: 10px;
            align-items: start;
            border-top: 1px solid #edf2f7;
            padding: 9px 0;
            margin: 0;
            cursor: pointer;
        }
        .rider-check-row .form-check-input {
            width: 22px;
            height: 22px;
            margin-top: 1px;
        }
        .rider-check-row.is-checked .rider-check-label {
            color: #198754;
        }
        .rider-check-hint {
            color: var(--ride-muted);
            font-size: .74rem;
            line-height: 1.25;
        }
        .rider-check-time {
            color: #198754;
            font-size: .72rem;
            font-weight: 600;
        }
        .rider-check-time:empty {
            display: none;
        }
        .route-step {
            display: grid;
            grid-template-columns: 28px 1fr;
            gap: 8px;
            padding: 8px 0;
            border-top: 1px solid #edf2f7;
        }
        .route-step:first-child {
            border-top: 0;
        }
        .route-index {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #0d6efd;
            color: #fff;
            font-weight: 800;
            font-size: .8rem;
        }
        @media (min-width: 992px) {
            .ride-shell {
                grid-template-columns: 1fr 2fr;
                grid-template-rows: auto 1fr;
            }
            .ride-topbar {
                grid-column: 1 / -1;
            }
            #rideMap {
                grid-column: 2;
                grid-row: 2;
            }
            .ride-bottom {
                grid-column: 1;
                grid-row: 2;
                overflow-y: auto;
            }
        }
    </style>
</head>
<body>
<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1080;">
    <div id="rideModeToast" class="toast align-items-center text-white bg-dark border-0" role="status">
        <div class="d-flex">
            <div class="toast-body" id="rideModeToastBody"></div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" onclick="document.getElementById('rideModeToast').classList.remove('show')"></button>
        </div>
    </div>
</div>
<div id="sosPulseOverlay" class="d-none"></div>
<?php if ($isController): ?>
<div id="sosBanner" class="d-none">
    🚨 <span id="sosBannerText"></span>
    <button type="button" id="sosMuteBtn" class="btn btn-sm btn-light ms-2"><?= _t("Mute 5'", 'Σίγαση 5′') ?></button>
</div>
<?php endif; ?>
<div id="sessionExpiredBanner" class="d-none">
    <i class="bi bi-exclamation-triangle-fill me-1"></i>
    <span><?= __('session_expired_notice') ?></span>
    <button type="button" class="btn btn-sm btn-light ms-2" onclick="location.reload()"><i class="bi bi-arrow-clockwise me-1"></i><?= __('reload') ?></button>
</div>
<div id="staleDataBanner" class="d-none">
    <i class="bi bi-cloud-slash-fill me-1"></i>
    <span id="staleDataBannerText"></span>
</div>
<div id="rtbPulseOverlay" class="d-none"></div>
<div id="rtbBanner" class="d-none">
    🏁 <span id="rtbBannerText"><?= __('ridemode_rtb') ?></span>
    <button type="button" id="rtbDismissBtn" class="btn btn-sm btn-light ms-2"><?= __('ack') ?></button>
</div>
<div id="haltPulseOverlay" class="d-none"></div>
<div id="haltBanner" class="d-none">
    🛑 <?= __('ridemode_halt_convoy') ?>
    <button type="button" id="haltMuteBtn" class="btn btn-sm btn-light ms-2"><?= __('mute_5m') ?></button>
    <?php if ($isController): ?>
    <button type="button" id="haltResumeBtn" class="btn btn-sm btn-light ms-2"><i class="bi bi-play-fill me-1"></i><?= __('resume_riding') ?></button>
    <?php else: ?>
    <button type="button" id="haltDismissBtn" class="btn btn-sm btn-light ms-2"><?= __('ack') ?></button>
    <?php endif; ?>
</div>
<div id="haltResumeAckBanner" class="d-none">
    ✅ <?= __('confirm_safe_resume') ?>
    <button type="button" id="haltResumeAckBtn" class="btn btn-sm btn-light ms-2"><?= __('resuming_road') ?> ✅</button>
</div>
<div id="decelPulseOverlay" class="d-none"></div>
<div id="decelBanner" class="d-none">
    <?= __('ridemode_decel_alert') ?>
    <button type="button" id="decelOkBtn" class="btn btn-sm btn-light ms-2">✅ <?= __('ridemode_im_fine') ?></button>
    <button type="button" id="decelHelpBtn" class="btn btn-sm btn-danger ms-2">🆘 <?= __('ridemode_need_help') ?></button>
</div>
<div id="commandBanner" class="d-none<?= $isController ? ' command-banner-quiet' : '' ?>">
    <div class="command-banner-track"><span id="commandBannerText"></span></div>
    <?php if ($isController): ?>
    <button type="button" id="commandBannerDismissBtn" class="btn btn-sm btn-light"><?= __('ack') ?></button>
    <?php else: ?>
    <button type="button" id="commandBannerAckBtn" class="btn btn-sm btn-light"><?= __('ack') ?></button>
    <?php endif; ?>
</div>
<?php if ($isController): ?>
<div id="statusAlertStack"></div>
<?php endif; ?>
<div class="ride-shell<?= $isController ? ' ride-shell-control' : '' ?>">
    <header class="ride-topbar">
        <div class="d-flex align-items-start justify-content-between gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <a href="mission-view.php?id=<?= $missionId ?>" class="text-white text-decoration-none" title="<?= __('back') ?>">
                        <i class="bi bi-arrow-left fs-5"></i>
                    </a>
                    <div class="ride-title"><?= h($pageTitle) ?></div>
                </div>
                <div class="fw-semibold"><?= h($mission['title']) ?></div>
                <div class="ride-subtitle">
                    <i class="bi bi-geo-alt me-1"></i><?= h($mission['location'] ?: __('no_location')) ?>
                </div>
                <div class="ride-status-pill mt-1 d-inline-block" id="readinessBadge"></div>
                <div class="ride-status-pill mt-1 d-inline-block" id="daylightBadge"></div>
                <div class="ride-status-pill mt-1 d-inline-block" id="healthScoreBadge"></div>
                <div class="ride-status-pill mt-1 d-inline-block d-none" id="weatherBadge"></div>
            </div>
            <div class="text-end">
                <div class="ride-subtitle" id="liveClock"></div>
                <div class="ride-subtitle" id="rideDurationText"></div>
                <div class="ride-status-pill mt-1" id="connectionPill">
                    <i class="bi bi-circle-fill text-secondary me-1"></i><?= _t('Inactive', 'Ανενεργό') ?>
                </div>
                <div class="ride-subtitle mt-1" id="lastPingText"><?= _t('No signal', 'Χωρίς στίγμα') ?></div>
                <div class="ride-subtitle mt-1 d-flex gap-2 justify-content-end flex-wrap">
                    <span id="connectivityBadge"></span>
                    <span id="batteryBadge"></span>
                    <span id="gpsAccuracyBadge"></span>
                </div>
            </div>
        </div>
        <div class="ride-topbar-tools d-flex gap-1 align-items-center flex-wrap justify-content-end">
            <button type="button" id="wakeLockToggle" class="btn btn-sm btn-outline-light">
                <i class="bi bi-sun me-1"></i><?= __('ridemode_wake_lock') ?>
            </button>
            <?php if ($isController): ?>
            <div class="dropdown">
                <button type="button" id="trailModeToggle" class="btn btn-sm btn-outline-light dropdown-toggle" aria-expanded="false">
                    <i class="bi bi-clock-history me-1"></i><?= __('ridemode_member_trail') ?>
                </button>
                <ul class="dropdown-menu dropdown-menu-end" id="trailModeMenu">
                    <li><a class="dropdown-item" href="#" data-trail-user=""><?= __('ridemode_no_trail') ?></a></li>
                    <li><a class="dropdown-item" href="#" data-trail-user="all"><?= __('all') ?></a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><span class="dropdown-item-text text-muted small"><?= _t('Loading members...', 'Φόρτωση μελών...') ?></span></li>
                </ul>
            </div>
            <?php if (!empty($routePoints)): ?>
            <button type="button" id="routeVisibilityToggle" class="btn btn-sm btn-outline-light active" title="<?= __('ridemode_hide_route') ?>">
                <i class="bi bi-eye"></i>
            </button>
            <?php endif; ?>
            <?php endif; ?>
            <button type="button" id="rideMapFullscreenToggle" class="btn btn-sm btn-outline-light" title="<?= __('ridemode_fullscreen_map') ?>">
                <i class="bi bi-arrows-fullscreen"></i>
            </button>
            <?php if ($isController): ?>
            <div class="dropdown">
                <button type="button" id="cardVisibilityToggle" class="btn btn-sm btn-outline-light" title="<?= _t('Show/hide cards', 'Εμφάνιση/απόκρυψη καρτών') ?>" aria-expanded="false">
                    <i class="bi bi-gear-fill"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end p-2" id="cardVisibilityMenu" style="min-width:230px;">
                    <li class="dropdown-header px-1"><?= _t('Show cards', 'Εμφάνιση καρτών') ?></li>
                    <li><label class="dropdown-item px-1"><input type="checkbox" class="form-check-input me-2" data-card-toggle="rcCardStatus" checked><?= _t('Location broadcast', 'Μετάδοση στίγματος') ?></label></li>
                    <li><label class="dropdown-item px-1"><input type="checkbox" class="form-check-input me-2" data-card-toggle="dispatchCard" checked><?= _t('Meeting Point', 'Σημείο Συνάντησης') ?></label></li>
                    <li><label class="dropdown-item px-1"><input type="checkbox" class="form-check-input me-2" data-card-toggle="alertsCard" checked><?= _t('Ride Alerts', 'Ειδοποιήσεις Ride') ?></label></li>
                    <li><label class="dropdown-item px-1"><input type="checkbox" class="form-check-input me-2" data-card-toggle="partnerAssistCard" checked><?= _t('Nearby Partners', 'Κοντινοί Συνεργάτες') ?></label></li>
                    <li><label class="dropdown-item px-1"><input type="checkbox" class="form-check-input me-2" data-card-toggle="rcCardReadiness" checked><?= _t('Ride Mode Readiness', 'Readiness Ride Mode') ?></label></li>
                    <li><label class="dropdown-item px-1"><input type="checkbox" class="form-check-input me-2" data-card-toggle="rcCardChecklist" checked><?= _t('Start Checklist', 'Checklist Εκκίνησης') ?></label></li>
                    <li><label class="dropdown-item px-1"><input type="checkbox" class="form-check-input me-2" data-card-toggle="rcCardRiderChecklistStatus" checked><?= _t('Rider Check', 'Έλεγχος Αναβατών') ?></label></li>
                    <li><label class="dropdown-item px-1"><input type="checkbox" class="form-check-input me-2" data-card-toggle="rcCardEvents" checked><?= _t('Route Events', 'Συμβάντα Διαδρομής') ?></label></li>
                    <li><label class="dropdown-item px-1"><input type="checkbox" class="form-check-input me-2" data-card-toggle="rcCardParticipants" checked><?= _t('Riders on Ride', 'Μέλη στη δράση') ?></label></li>
                    <li><label class="dropdown-item px-1"><input type="checkbox" class="form-check-input me-2" data-card-toggle="rcCardTimeline" checked><?= _t('Timeline', 'Χρονοδιάγραμμα') ?></label></li>
                </ul>
            </div>
            <?php endif; ?>
            <button type="button" id="chatToggleBtn" class="btn btn-sm btn-outline-light">
                <i class="bi bi-chat-dots me-1"></i><?= __('ridemode_chat') ?>
            </button>
            <button type="button" id="commandsToggleBtn" class="btn btn-sm btn-outline-light">
                <i class="bi bi-megaphone me-1"></i><?= __('ridemode_commands') ?>
            </button>
            <button type="button" id="assistantToggleBtn" class="btn btn-sm btn-outline-light">
                <i class="bi bi-robot me-1"></i><?= __('ridemode_assistant') ?>
            </button>
            <button type="button" id="ttsTestBtn" class="btn btn-sm btn-outline-light" title="<?= _t('Test if your device has voice support for audio alerts', 'Δοκιμή αν το τηλέφωνο έχει ελληνική φωνή για τις ηχητικές ειδοποιήσεις') ?>">
                <i class="bi bi-volume-up me-1"></i><?= __('ridemode_voice_test') ?>
            </button>
            <?php if ($isController): ?>
            <button type="button" id="activityToggleBtn" class="btn btn-sm btn-outline-light">
                <i class="bi bi-list-columns-reverse me-1"></i><?= __('ridemode_activity') ?>
            </button>
            <?php endif; ?>
            <?php if ($isController): ?>
            <button type="button" id="safetyToggleBtn" class="btn btn-sm btn-outline-light">
                <i class="bi bi-shield-fill-exclamation me-1"></i><?= __('ridemode_safety') ?>
            </button>
            <?php endif; ?>
            <?php if ($isController): ?>
            <button type="button" id="annotateToggleBtn" class="btn btn-sm btn-outline-light">
                <i class="bi bi-pencil me-1"></i><?= __('ridemode_notes') ?>
            </button>
            <button type="button" id="dispatchToggleBtn" class="btn btn-sm btn-outline-light">
                <i class="bi bi-pin-map me-1"></i><?= __('ridemode_regroup_point') ?>
            </button>
            <button type="button" id="rtbTriggerBtn" class="btn btn-sm btn-outline-success">
                <i class="bi bi-flag me-1"></i><?= __('ridemode_rtb') ?>
            </button>
            <button type="button" id="haltTriggerBtn" class="btn btn-danger">
                <i class="bi bi-exclamation-octagon-fill me-1"></i><?= __('ridemode_halt_convoy') ?>
            </button>
            <?php endif; ?>
        </div>
    </header>

    <div id="rideMap"></div>

    <?php if ($isController): ?>
    <div id="annotateToolbar" class="d-none">
        <button type="button" class="btn btn-sm btn-light active" id="annotateLineModeBtn"><i class="bi bi-pencil me-1"></i><?= _t('Line', 'Γραμμή') ?></button>
        <button type="button" class="btn btn-sm btn-light" id="annotateTextModeBtn"><i class="bi bi-fonts me-1"></i><?= _t('Text', 'Κείμενο') ?></button>
        <button type="button" class="btn btn-sm btn-success" id="annotateFinishLineBtn"><i class="bi bi-check2 me-1"></i><?= _t('Finish line', 'Τέλος γραμμής') ?></button>
        <button type="button" class="btn btn-sm btn-outline-danger" id="annotateClearAllBtn"><i class="bi bi-trash me-1"></i><?= _t('Clear', 'Καθαρισμός') ?></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" id="annotateExitBtn"><i class="bi bi-x-lg"></i></button>
    </div>
    <?php endif; ?>

    <div id="chatPanel" class="d-none">
        <div class="chat-panel-header">
            <span><i class="bi bi-chat-dots me-1"></i><?= _t('Ride Chat', __('ridemode_chat') . ' Δράσης') ?></span>
            <button type="button" id="chatCloseBtn" class="btn-close btn-close-white" aria-label="<?= _t('Close', 'Κλείσιμο') ?>"></button>
        </div>
        <div class="chat-panel-messages" id="chatMessages"></div>
        <div id="voiceRecordingBar" class="d-none px-2 py-1 bg-danger text-white small d-flex align-items-center justify-content-between">
            <span>🔴 <?= _t('Recording...', 'Εγγραφή...') ?> <span id="voiceRecordingTimer">0:00</span></span>
            <button type="button" id="voiceCancelBtn" class="btn btn-sm btn-light py-0 px-2"><?= _t('Cancel', 'Άκυρο') ?></button>
        </div>
        <?php if ($isController): ?>
        <div class="px-2 pt-2">
            <select id="voiceTargetSelect" class="form-select form-select-sm"></select>
        </div>
        <?php endif; ?>
        <form id="chatForm" class="chat-panel-form">
            <input type="text" id="chatInput" class="form-control form-control-sm" placeholder="<?= _t('Write a message...', 'Γράψε μήνυμα...') ?>" maxlength="2000" autocomplete="off">
            <button type="button" id="voiceRecordBtn" class="btn btn-sm btn-outline-danger" title="<?= _t('Voice message', 'Ηχητικό μήνυμα') ?>"><i class="bi bi-mic-fill"></i></button>
            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-send"></i></button>
        </form>
    </div>
    <button type="button" id="rideMapFullscreenExit" class="btn" aria-label="<?= _t('Exit fullscreen', 'Κλείσιμο πλήρους οθόνης') ?>" title="<?= _t('Exit fullscreen', 'Κλείσιμο πλήρους οθόνης') ?>">
        <i class="bi bi-x-lg"></i>
    </button>

    <div id="commandsPanel" class="d-none">
        <div class="chat-panel-header">
            <span><i class="bi bi-megaphone me-1"></i><?= __('ridemode_commands') ?></span>
            <button type="button" id="commandsCloseBtn" class="btn-close btn-close-white" aria-label="<?= _t('Close', 'Κλείσιμο') ?>"></button>
        </div>
        <?php if ($isController): ?>
        <form id="commandCreateForm" class="p-2 border-bottom">
            <div class="d-flex gap-1 mb-2">
                <select id="commandTypeSelect" class="form-select form-select-sm">
                    <option value="location"><?= _t('📍 Location', '📍 Θέση') ?></option>
                    <option value="photo"><?= _t('📷 Photo', '📷 Φωτογραφία') ?></option>
                    <option value="free"><?= _t('✏️ Custom instruction', '✏️ Ελεύθερη οδηγία') ?></option>
                    <option value="ready_check"><?= _t('✅ Ready Check', '✅ Έλεγχος Ετοιμότητας') ?></option>
                </select>
                <select id="commandTargetSelect" class="form-select form-select-sm">
                    <option value="0"><?= _t('All', 'Όλοι') ?></option>
                </select>
            </div>
            <div class="d-flex gap-1">
                <input type="text" id="commandInstructionInput" class="form-control form-control-sm" placeholder="<?= _t('Instruction (optional)', 'Οδηγία (προαιρετικό)') ?>" maxlength="500">
                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-send"></i></button>
            </div>
        </form>
        <?php endif; ?>
        <div class="chat-panel-messages" id="commandsList"></div>
        <input type="file" id="commandPhotoInput" accept="image/*" capture="environment" class="d-none">
    </div>

    <div id="assistantPanel" class="d-none">
        <div class="chat-panel-header">
            <span><i class="bi bi-robot me-1"></i><?= __('ridemode_assistant') ?> Ride Mode</span>
            <button type="button" id="assistantCloseBtn" class="btn-close btn-close-white" aria-label="<?= _t('Close', 'Κλείσιμο') ?>"></button>
        </div>
        <div class="chat-panel-messages" id="assistantMessages">
            <div class="ride-meta p-2">
                <?= _t('Tap a question below, or type your own (e.g. for a specific rider, "what is [name] doing?"). Answers only predefined questions over live data — not a free-form chat.', 'Πάτα μια ερώτηση από κάτω, ή γράψε τη δική σου (π.χ. για συγκεκριμένο μέλος, "τι κάνει ο/η [όνομα];"). Απαντά μόνο σε συγκεκριμένες, προκαθορισμένες ερωτήσεις πάνω στα ζωντανά δεδομένα — δεν είναι συνομιλία ελεύθερου κειμένου.') ?>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-1 p-2 border-top" id="assistantQuickQuestions">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-question="<?= _t('Does anyone have a problem?', 'Έχει κάποιος πρόβλημα;') ?>"><?= _t('🆘 Problem?', '🆘 Πρόβλημα;') ?></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-question="<?= _t('Who is separated?', 'Ποιος είναι αποκομμένος;') ?>"><?= _t('📍 Separated?', '📍 Αποκομμένος;') ?></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-question="<?= _t('Who is closest to the incident?', 'Ποιος είναι πιο κοντά στο περιστατικό;') ?>"><?= _t('📍 Near incident', '📍 Κοντά σε περιστατικό') ?></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-question="<?= _t('Who is not sending GPS?', 'Ποιος δεν στέλνει στίγμα;') ?>"><?= _t('📶 No signal?', '📶 Χωρίς στίγμα;') ?></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-question="<?= _t('How are the buddy pairs?', 'Πώς είναι τα buddy pairs;') ?>">🤝 Buddy pairs</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-question="<?= _t('What is the safety score?', 'Ποιο είναι το σκορ ασφάλειας;') ?>"><?= _t('🛡️ Safety score', '🛡️ Σκορ ασφάλειας') ?></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-question="<?= _t('Who is furthest behind?', 'Ποιος είναι πιο πίσω;') ?>"><?= _t('🐢 Furthest behind?', '🐢 Πιο πίσω;') ?></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-question="<?= _t('How is the weather?', 'Πώς είναι ο καιρός;') ?>"><?= _t('🌦️ Weather', '🌦️ Καιρός') ?></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-question="<?= _t('Who is going fastest?', 'Ποιος πάει πιο γρήγορα;') ?>"><?= _t('⚡ Fastest?', '⚡ Πιο γρήγορος;') ?></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-question="<?= _t('Who is going slowest?', 'Ποιος πάει πιο αργά;') ?>"><?= _t('🐌 Slowest?', '🐌 Πιο αργός;') ?></button>
        </div>
        <form id="assistantForm" class="chat-panel-form">
            <input type="text" id="assistantInput" class="form-control form-control-sm" placeholder="<?= _t('e.g. who is furthest behind?', 'π.χ. ποιος είναι πιο πίσω;') ?>" maxlength="200" autocomplete="off">
            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-send"></i></button>
        </form>
    </div>

    <div id="activityPanel" class="d-none">
        <div class="chat-panel-header">
            <span><i class="bi bi-list-columns-reverse me-1"></i><?= __('ridemode_activity') ?></span>
            <div class="d-flex align-items-center gap-2">
                <a href="export-ride-activity.php?mission_id=<?= $missionId ?>" class="btn btn-sm btn-light" title="<?= _t('Export CSV', 'Εξαγωγή CSV') ?>"><i class="bi bi-download"></i></a>
                <button type="button" id="activityCloseBtn" class="btn-close btn-close-white" aria-label="<?= _t('Close', 'Κλείσιμο') ?>"></button>
            </div>
        </div>
        <div class="chat-panel-messages" id="activityList"></div>
    </div>

    <div id="safetyPanel" class="d-none">
        <div class="chat-panel-header">
            <span><i class="bi bi-shield-fill-exclamation me-1"></i><?= __('ridemode_safety') ?></span>
            <button type="button" id="safetyCloseBtn" class="btn-close btn-close-white" aria-label="<?= _t('Close', 'Κλείσιμο') ?>"></button>
        </div>
        <div class="chat-panel-messages" id="safetyPanelBody"></div>
    </div>

    <main class="ride-bottom<?= !$isController ? ' ride-bottom-tabbed' : '' ?>">
        <div class="ride-card p-3 mb-3" id="rcCardStatus" data-ride-tab="status">
            <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                <div>
                    <div class="fw-bold"><?= __('ridemode_beacon_broadcast') ?></div>
                    <div class="ride-meta"><?= __('ridemode_screen_notice') ?></div>
                </div>
                <span class="badge <?= $isController ? 'bg-primary' : 'bg-success' ?>">
                    <?= $isController ? 'Control' : 'Rider' ?>
                </span>
            </div>

            <?php if (!$participation): ?>
                <div class="alert alert-info py-2 mb-2">
                    <?= __('ridemode_watch_only') ?>
                </div>
            <?php endif; ?>

            <div class="alert alert-warning py-2 d-none" id="secureWarning">
                <i class="bi bi-lock-fill me-1"></i><?= __('ridemode_https_required') ?>
            </div>
            <div class="alert alert-danger py-2 d-none" id="gpsError"></div>
            <div class="alert alert-warning py-2 d-none" id="startGateNotice">
                <i class="bi bi-clipboard2-check me-1"></i><span id="startGateText"></span>
                <button type="button" class="btn btn-sm btn-warning ms-1" id="startGateOpenBtn"><?= _t('Open', 'Άνοιγμα') ?></button>
            </div>

            <div class="ride-primary-actions mb-2">
                <button class="btn btn-success btn-lg" id="startBtn" type="button" <?= $participation ? '' : 'disabled' ?>>
                    <i class="bi bi-play-fill me-1"></i><?= __('start') ?>
                </button>
                <button class="btn btn-outline-dark btn-lg" id="stopBtn" type="button" disabled>
                    <i class="bi bi-stop-fill me-1"></i><?= __('stop') ?>
                </button>
            </div>

            <div class="ride-status-grid">
                <button type="button" class="btn btn-danger ride-status-btn" data-status="needs_help" data-sos-hold <?= $participation ? '' : 'disabled' ?>>
                    <i class="bi bi-exclamation-octagon-fill"></i>SOS
                </button>
                <button type="button" class="btn btn-outline-purple ride-status-btn" data-status="breakdown" style="border-color:#6f42c1;color:#6f42c1" <?= $participation ? '' : 'disabled' ?>>
                    <i class="bi bi-tools"></i><?= __('ridemode_status_breakdown') ?>
                </button>
                <button type="button" class="btn btn-outline-info ride-status-btn" data-status="left_behind" <?= $participation ? '' : 'disabled' ?>>
                    <i class="bi bi-person-dash-fill"></i><?= __('ridemode_status_behind') ?>
                </button>
                <button type="button" class="btn btn-outline-success ride-status-btn" data-status="on_site" <?= $participation ? '' : 'disabled' ?>>
                    <i class="bi bi-cup-hot-fill"></i><?= __('ridemode_status_stop') ?>
                </button>
                <button type="button" class="btn btn-outline-warning ride-status-btn" data-status="on_way" <?= $participation ? '' : 'disabled' ?>>
                    <i class="bi bi-signpost-2-fill"></i><?= __('ridemode_status_riding') ?>
                </button>
                <button type="button" class="btn btn-outline-primary ride-status-btn" data-status="ok" <?= $participation ? '' : 'disabled' ?>>
                    <i class="bi bi-check-circle-fill"></i>OK
                </button>
            </div>
        </div>

        <?php if ($participation): ?>
        <div class="ride-card p-3 mb-3" id="rcCardRiderChecklist" data-ride-tab="status">
            <div class="d-flex justify-content-between align-items-center ride-card-toggle mb-2">
                <div class="fw-bold"><i class="bi bi-clipboard2-check-fill me-1 text-primary"></i><?= __('ridemode_pre_ride_check') ?></div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-light text-dark border" id="riderChecklistProgress">0/0</span>
                    <i class="bi bi-chevron-down ride-card-chevron"></i>
                </div>
            </div>
            <div class="ride-card-collapsible-body">
                <div class="ride-meta mb-2">
                    <?= __('ridemode_tclocs_notice') ?>
                    <?= _t('"Start" unlocks once all items are checked.', 'Η «Έναρξη» ξεκλειδώνει όταν τα τσεκάρεις όλα.') ?>
                </div>
                <div id="riderChecklistItems"></div>
            </div>
        </div>
        <?php endif; ?>

        <div class="ride-card p-3 mb-3 d-none" id="dispatchCard" data-ride-tab="status">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div class="fw-bold"><i class="bi bi-pin-map-fill me-1 text-danger"></i><?= _t('Meeting Point', 'Σημείο Συνάντησης') ?></div>
                <?php if ($isController): ?>
                <button type="button" id="dispatchResolveBtn" class="btn btn-sm btn-outline-secondary"><i class="bi bi-x-lg"></i></button>
                <?php endif; ?>
            </div>
            <div class="ride-meta" id="dispatchInfo"></div>
        </div>

        <div class="ride-card p-3 mb-3" id="alertsCard" data-ride-tab="status">
            <div class="fw-bold mb-2"><i class="bi bi-bell-fill me-1 text-danger"></i><?= __('ridemode_ride_alerts') ?></div>
            <div class="ride-meta" id="alertsList"><?= __('ridemode_no_active_alerts') ?></div>
        </div>

        <div class="ride-card p-3 mb-3" id="partnerAssistCard" data-ride-tab="status">
            <div class="fw-bold mb-2"><i class="bi bi-tools me-1 text-primary"></i><?= __('ridemode_nearby_partners') ?></div>
            <div class="ride-meta" id="partnerAssistList"><?= __('ridemode_no_partner_incident') ?></div>
        </div>

        <div class="ride-card p-3 mb-3" id="rcCardReadiness" data-ride-tab="team">
            <div class="fw-bold mb-2"><i class="bi bi-speedometer2 me-1 text-success"></i><?= __('ridemode_readiness') ?></div>
            <div class="ride-status-grid" id="readinessGrid">
                <div class="metric-lite"><strong>0</strong><span><?= __('approved') ?></span></div>
                <div class="metric-lite"><strong>0</strong><span><?= __('ridemode_broadcasting_gps') ?></span></div>
                <div class="metric-lite"><strong>0</strong><span><?= __('ridemode_not_started') ?></span></div>
                <div class="metric-lite"><strong>0</strong><span><?= __('ridemode_navigating') ?></span></div>
                <div class="metric-lite"><strong>0</strong><span>Stale</span></div>
                <div class="metric-lite"><strong>0</strong><span>Status</span></div>
                <div class="metric-lite"><strong>0%</strong><span><?= __('ready') ?></span></div>
            </div>
        </div>

        <?php if ($isController): ?>
        <div class="ride-card p-3 mb-3" id="rcCardRiderChecklistStatus" data-ride-tab="team">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div class="fw-bold"><i class="bi bi-clipboard2-check-fill me-1 text-success"></i><?= __('ridemode_rider_check') ?></div>
                <span class="badge bg-light text-dark border" id="riderChecklistStatusBadge">0/0</span>
            </div>
            <div class="ride-meta" id="riderChecklistStatusList"><?= __('ridemode_no_approved_participants') ?></div>
        </div>
        <?php endif; ?>

        <div class="ride-card p-3 mb-3 ride-card-collapsed" id="rcCardChecklist" data-ride-tab="status">
            <div class="d-flex justify-content-between align-items-center ride-card-toggle mb-2">
                <div class="fw-bold"><i class="bi bi-ui-checks-grid me-1 text-primary"></i><?= __('ridemode_start_checklist') ?></div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-light text-dark border" id="checklistProgress">0/0</span>
                    <i class="bi bi-chevron-down ride-card-chevron"></i>
                </div>
            </div>
            <div class="ride-card-collapsible-body">
                <div id="rideChecklist" class="ride-meta"><?= _t('Loading...', 'Φόρτωση...') ?></div>
            </div>
        </div>

        <div class="ride-card p-3 mb-3" id="rcCardEvents" data-ride-tab="team">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div class="fw-bold"><i class="bi bi-activity me-1"></i><?= __('ridemode_route_events') ?></div>
                <span class="badge bg-light text-dark border" id="eventCount">0</span>
            </div>
            <div id="eventsList" class="ride-meta"><?= _t('Loading...', 'Φόρτωση...') ?></div>
        </div>

        <div class="ride-card p-3 mb-3 ride-card-collapsed" id="rcCardParticipants" data-ride-tab="team">
            <div class="d-flex justify-content-between align-items-center ride-card-toggle mb-2">
                <div class="fw-bold"><i class="bi bi-people-fill me-1"></i><?= __('ridemode_members_on_ride') ?></div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-light text-dark border" id="participantCount">0</span>
                    <i class="bi bi-chevron-down ride-card-chevron"></i>
                </div>
            </div>
            <div class="ride-card-collapsible-body">
                <?php if ($isController): ?>
                <div class="d-flex align-items-center gap-2 mb-2">
                    <label for="sweeperSelect" class="ride-meta mb-0 flex-shrink-0"><?= __('ridemode_sweeper_label') ?></label>
                    <select class="form-select form-select-sm" id="sweeperSelect">
                        <option value=""><?= __('none') ?></option>
                    </select>
                </div>
                <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                    <label class="ride-meta mb-0 flex-shrink-0"><i class="bi bi-people me-1"></i>Buddy:</label>
                    <select class="form-select form-select-sm" id="buddyRiderSelect" style="max-width:130px;">
                        <option value=""><?= _t('Rider...', 'Μέλος...') ?></option>
                    </select>
                    <span class="ride-meta">↔</span>
                    <select class="form-select form-select-sm" id="buddySelect" style="max-width:130px;">
                        <option value=""><?= __('none') ?></option>
                    </select>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="buddyAssignBtn"><?= __('assign') ?></button>
                </div>
                <?php endif; ?>
                <div id="participantsList" class="ride-meta"><?= _t('Loading...', 'Φόρτωση...') ?></div>
            </div>
        </div>

        <div class="ride-card p-3" id="rcCardTimeline" data-ride-tab="status">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div class="fw-bold">
                    <i class="bi bi-clock-history me-1"></i><?= __('ridemode_timeline') ?>
                    <?php if ($mission['is_multiday']): ?>
                        <span class="badge bg-light text-dark border ms-1"><?= h($mission['active_day_label']) ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($directionsUrl): ?>
                    <a href="<?= h($directionsUrl) ?>" id="navigateBtn" class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener noreferrer">
                        <i class="bi bi-sign-turn-right me-1"></i><?= __('navigation') ?>
                    </a>
                <?php endif; ?>
            </div>
            <?php if (empty($routePoints)): ?>
                <div class="ride-meta"><?= __('ridemode_no_route_set') ?></div>
            <?php else: ?>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="badge bg-light text-dark border"><i class="bi bi-signpost-2 me-1"></i><?= h($routeMetrics['distance_label']) ?></span>
                    <span class="badge bg-light text-dark border"><i class="bi bi-stopwatch me-1"></i><?= h($routeMetrics['moving_label']) ?></span>
                    <span class="badge bg-warning text-dark"><i class="bi bi-cup-hot me-1"></i><?= h($routeMetrics['stop_label']) ?></span>
                    <span class="badge bg-primary"><i class="bi bi-clock-history me-1"></i><?= h($routeMetrics['total_label']) ?></span>
                </div>
                <?php foreach (rideItineraryStops($routePoints) as $idx => $point): ?>
                <div class="route-step">
                    <span class="route-index"><?= $idx + 1 ?></span>
                    <div>
                        <div class="fw-semibold"><?= h($point['title'] ?: _t('Stop ', 'Σημείο ') . ($idx + 1)) ?></div>
                        <div class="ride-meta">
                            <?php if ($point['scheduled_time']): ?>
                                <span class="me-2"><i class="bi bi-clock me-1"></i><?= h($point['scheduled_time']) ?></span>
                            <?php endif; ?>
                            <?php if ($point['stop_minutes'] > 0): ?>
                                <span><i class="bi bi-cup-hot me-1"></i><?= _t('Stop', 'Στάση') ?> <?= (int)$point['stop_minutes'] ?>'</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($point['notes']): ?>
                            <div class="ride-meta mt-1"><?= nl2br(h($point['notes'])) ?></div>
                        <?php endif; ?>
                        <div class="checkpoint-live-status ride-meta mt-1" data-checkpoint-index="<?= $idx ?>"></div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>
</div>

<?php if (!$isController): ?>
<nav id="rideTabBar" class="ride-tabbar">
    <button type="button" class="ride-tab-btn active" data-ride-tab-target="status">
        <i class="bi bi-person-check-fill"></i><span><?= _t('Status', 'Κατάσταση') ?></span>
    </button>
    <button type="button" class="ride-tab-btn" data-ride-tab-target="map">
        <i class="bi bi-map-fill"></i><span><?= __('tab_map') ?></span>
    </button>
    <div class="ride-tabbar-sos">
        <button type="button" id="tabSosBtn" class="ride-tabbar-sos-btn" data-sos-hold aria-label="<?= _t('Hold for SOS', 'Κράτα πατημένο για SOS') ?>" <?= $participation ? '' : 'disabled' ?>>SOS</button>
    </div>
    <button type="button" class="ride-tab-btn" data-ride-tab-target="team">
        <i class="bi bi-people-fill"></i><span><?= __('tab_team') ?></span>
    </button>
    <button type="button" class="ride-tab-btn" id="chatTabBtn">
        <i class="bi bi-chat-dots-fill"></i><span><?= _t('Chat', 'Συζήτηση') ?></span>
    </button>
</nav>
<?php endif; ?>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const missionId = <?= (int)$missionId ?>;
const shiftId = <?= $participation ? (int)$participation['shift_id'] : 0 ?>;
const missionStartMs = <?= (int)strtotime($mission['start_datetime']) ?> * 1000;
const pingIntervalMs = <?= (int)getSetting('ride_ping_interval_seconds', 10) ?> * 1000;
const rideLeanAngleInvert = <?= getSetting('ride_lean_angle_invert', '0') === '1' ? 'true' : 'false' ?>;
const sunsetMs = <?= $sunsetTs !== null ? (int)$sunsetTs * 1000 : 'null' ?>;
const csrfTokenValue = <?= json_encode($csrf) ?>;
const routePoints = <?= json_encode($routePoints, JSON_UNESCAPED_UNICODE) ?>;
const routeGeometry = <?= json_encode($routeGeometry) ?>;
const isController = <?= $isController ? 'true' : 'false' ?>;
const currentUserId = <?= (int)$currentUser['id'] ?>;
const hasParticipation = <?= $participation ? 'true' : 'false' ?>;
const riderChecklistInitial = <?= json_encode($riderChecklistSummary, JSON_UNESCAPED_UNICODE) ?>;
const commandBannerEnabled = <?= $commandBannerEnabled ? 'true' : 'false' ?>;
let currentSweeperId = <?= (int)($mission['sweeper_user_id'] ?? 0) ?>;
const statusColors = <?= json_encode(array_map(fn($item) => $item['color'], $statusOptions), JSON_UNESCAPED_UNICODE) ?>;
const statusLabels = <?= json_encode(array_map(fn($item) => $item['label'], $statusOptions), JSON_UNESCAPED_UNICODE) ?>;
const routeLineColor = <?= json_encode($routeLineColor) ?>;
</script>
<script src="assets/js/ride-mode.js?v=<?= APP_VERSION ?>"></script>
</body>
</html>
