<?php
/**
 * EasyRide - CSV export of a mission's Ride Control activity log
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/ride-functions.php';
requireLogin();

$user = getCurrentUser();
$missionId = (int)get('mission_id');

if ($missionId <= 0) {
    setFlash('error', 'Δεν βρέθηκε δράση.');
    redirect('missions.php');
}

$mission = getRideMission($missionId);
if (!$mission || !canAccessRideMission($mission, $user)) {
    setFlash('error', 'Δεν έχετε πρόσβαση σε αυτή τη δράση.');
    redirect('missions.php');
}

$entries = buildRideActivityLog($missionId, 1000);

// Greek titles have no ASCII fallback worth keeping, so the plain
// filename param stays generic; the UTF-8 filename* variant (which every
// current browser honors) carries the real, readable name.
$plainFilename = 'ride-activity-' . $missionId . '-' . date('Y-m-d') . '.csv';
$utf8Filename = 'Δραστηριότητα - ' . $mission['title'] . ' - ' . date('Y-m-d') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $plainFilename . '"; filename*=UTF-8\'\'' . rawurlencode($utf8Filename));

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens Greek text correctly
fputcsv($out, ['Ώρα', 'Τύπος', 'Χρήστης', 'Περίληψη', 'Λεπτομέρειες', 'Κατάσταση']);

$kindLabels = ['event' => 'Συμβάν', 'chat' => 'Συζήτηση', 'command' => 'Εντολή'];
foreach ($entries as $entry) {
    fputcsv($out, [
        date('d/m/Y H:i', $entry['ts']),
        $kindLabels[$entry['kind']] ?? $entry['kind'],
        $entry['actor'],
        $entry['summary'],
        $entry['detail'],
        $entry['status'],
    ]);
}
fclose($out);
