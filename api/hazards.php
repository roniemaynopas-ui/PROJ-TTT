<?php
/**
 * MatiSafe API - Hazard zones (GeoJSON FeatureCollection).
 * GET -> active hazard zones with parsed geometry for Leaflet L.geoJSON.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_login();

$rows = db()->query(
    "SELECT h.*, b.name AS barangay FROM hazard_zones h
     LEFT JOIN barangays b ON b.id = h.barangay_id
     WHERE h.status = 'active'"
)->fetchAll();

$features = [];
foreach ($rows as $r) {
    $geom = json_decode($r['geometry'], true);
    if (!is_array($geom) || ($geom['type'] ?? '') !== 'Polygon') {
        continue; // skip invalid geometry silently
    }
    $features[] = [
        'type' => 'Feature',
        'geometry' => $geom,
        'properties' => [
            'id' => (int)$r['id'],
            'name' => $r['name'],
            'hazard_type' => $r['hazard_type'],
            'hazard_label' => hazard_type_label($r['hazard_type']),
            'risk_level' => $r['risk_level'],
            'risk_label' => risk_info($r['risk_level'])[0],
            'barangay' => $r['barangay'],
            'description' => $r['description'],
            'source' => $r['source'],
            'last_updated' => $r['last_updated'],
        ],
    ];
}
json_response([
    'type' => 'FeatureCollection',
    'features' => $features,
]);
