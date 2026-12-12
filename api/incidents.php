<?php
/**
 * MatiSafe API - Incident reports (JSON).
 * GET  -> recent incidents with coordinates (for map markers).
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_login();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $rows = db()->query(
        "SELECT r.id, r.incident_type, r.title, r.status, r.latitude, r.longitude,
                r.specific_location, r.incident_datetime, b.name AS barangay
         FROM incident_reports r
         LEFT JOIN barangays b ON b.id = r.barangay_id
         WHERE r.latitude IS NOT NULL AND r.longitude IS NOT NULL
         ORDER BY r.created_at DESC LIMIT 100"
    )->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'id' => (int)$r['id'],
            'type' => $r['incident_type'],
            'typeLabel' => incident_type_label($r['incident_type']),
            'title' => $r['title'],
            'status' => $r['status'],
            'lat' => (float)$r['latitude'],
            'lng' => (float)$r['longitude'],
            'location' => $r['specific_location'],
            'barangay' => $r['barangay'],
            'when' => $r['incident_datetime'],
        ];
    }
    json_response(['ok' => true, 'data' => $out]);
}

json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
