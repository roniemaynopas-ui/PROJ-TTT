<?php
/**
 * MatiSafe API - Dashboard data (JSON, for resident dashboard auto-refresh).
 * Returns summary stats + active alerts + nearest open center suggestion.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_resident();

$uid = (int) $_SESSION['user_id'];

$activeAlerts = (int) db()->query("SELECT COUNT(*) FROM alerts WHERE status='published' AND (expires_at IS NULL OR expires_at > NOW())")->fetchColumn();
$warnings = (int) db()->query("SELECT COUNT(*) FROM alerts WHERE status='published' AND severity IN ('warning','emergency') AND (expires_at IS NULL OR expires_at > NOW())")->fetchColumn();
$openCenters = (int) db()->query("SELECT COUNT(*) FROM evacuation_centers WHERE availability='open'")->fetchColumn();
$myReports = (int) db()->prepare("SELECT COUNT(*) FROM incident_reports WHERE user_id=?");
$myReports->execute([$uid]);
$myReports = (int) $myReports->fetchColumn();

// Nearest open center from resident barangay centroid.
$nearest = null;
$bgyId = (int) ($_SESSION['barangay_id'] ?? 0);
if ($bgyId) {
    $bg = db()->prepare('SELECT latitude, longitude FROM barangays WHERE id=?'); $bg->execute([$bgyId]);
    if ($r = $bg->fetch()) {
        $cs = db()->query("SELECT id,name,address,latitude,longitude,max_capacity,current_occupancy FROM evacuation_centers WHERE availability='open'");
        foreach ($cs as $c) {
            $d = haversine_km((float)$r['latitude'], (float)$r['longitude'], (float)$c['latitude'], (float)$c['longitude']);
            if ($nearest === null || $d < $nearest['distance']) {
                $nearest = [
                    'id' => (int)$c['id'], 'name' => $c['name'], 'address' => $c['address'],
                    'distance' => round($d, 2), 'travelMin' => estimate_travel_min($d),
                    'lat' => (float)$c['latitude'], 'lng' => (float)$c['longitude'],
                    'capacity' => (int)$c['max_capacity'], 'occupancy' => (int)$c['current_occupancy'],
                    'free' => (int)$c['max_capacity'] - (int)$c['current_occupancy'],
                ];
            }
        }
    }
}

json_response([
    'ok' => true,
    'serverTime' => date('c'),
    'online' => true,
    'stats' => [
        'activeAlerts' => $activeAlerts,
        'warnings' => $warnings,
        'openCenters' => $openCenters,
        'myReports' => $myReports,
    ],
    'nearest' => $nearest,
]);
