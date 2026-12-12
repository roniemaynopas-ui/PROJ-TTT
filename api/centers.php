<?php
/**
 * MatiSafe API - Evacuation centers (JSON).
 * GET  -> list of centers with coordinates, occupancy, amenities (for map markers).
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_login();

$rows = db()->query(
    "SELECT c.id, c.name, c.address, c.latitude, c.longitude, c.contact_number,
            c.max_capacity, c.current_occupancy, c.availability, b.name AS barangay,
            (SELECT GROUP_CONCAT(am.name SEPARATOR ', ') FROM center_amenities ca
             JOIN amenities am ON am.id = ca.amenity_id WHERE ca.center_id = c.id) AS amenities
     FROM evacuation_centers c
     LEFT JOIN barangays b ON b.id = c.barangay_id
     ORDER BY c.name"
)->fetchAll();

$out = [];
foreach ($rows as $r) {
    $cap = (int)$r['max_capacity']; $occ = (int)$r['current_occupancy'];
    $out[] = [
        'id' => (int)$r['id'],
        'name' => $r['name'],
        'address' => $r['address'],
        'barangay' => $r['barangay'],
        'lat' => (float)$r['latitude'],
        'lng' => (float)$r['longitude'],
        'phone' => $r['contact_number'],
        'capacity' => $cap,
        'occupancy' => $occ,
        'free' => max(0, $cap - $occ),
        'occupancyPct' => $cap > 0 ? min(100, (int)round($occ / $cap * 100)) : 0,
        'availability' => $r['availability'],
        'amenities' => $r['amenities'] ? array_map('trim', explode(',', $r['amenities'])) : [],
    ];
}
json_response(['ok' => true, 'data' => $out]);
