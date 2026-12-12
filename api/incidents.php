<?php
/**
 * MatiSafe API - Incident reports (JSON).
 * GET  -> recent incidents with coordinates (for map markers).
 * POST -> offline-sync submission. Deduplicates by client_ref so a report
 *         synced twice is never stored twice. Never reports success until
 *         the row is actually written.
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

if ($method === 'POST') {
    // CSRF check for online-origin posts; offline-sync posts carry the token too.
    if (!csrf_verify()) {
        json_response(['ok' => false, 'error' => 'Invalid security token.'], 403);
    }
    $b = read_json_body();
    $clientRef = trim($b['client_ref'] ?? '');
    if ($clientRef === '') {
        json_response(['ok' => false, 'error' => 'Missing client reference.'], 422);
    }
    // Deduplicate: if a report with this client_ref already exists, return its id.
    $chk = db()->prepare('SELECT id FROM incident_reports WHERE client_ref = ? LIMIT 1');
    $chk->execute([$clientRef]);
    if ($existing = $chk->fetch()) {
        json_response(['ok' => true, 'synced' => true, 'duplicate' => true, 'id' => (int)$existing['id'], 'client_ref' => $clientRef]);
    }

    $uid   = (int) $_SESSION['user_id'];
    $type  = trim($b['incident_type'] ?? '');
    $title = trim($b['title'] ?? '');
    $desc  = trim($b['description'] ?? '');
    $bgy   = (int) ($b['barangay_id'] ?? 0);
    $loc   = trim($b['specific_location'] ?? '');
    $dt    = trim($b['incident_datetime'] ?? '');
    $lat   = isset($b['latitude']) && $b['latitude'] !== '' ? $b['latitude'] : null;
    $lng   = isset($b['longitude']) && $b['longitude'] !== '' ? $b['longitude'] : null;

    $allowed = ['flooding','fallen_tree','blocked_road','landslide','fire','building_damage','other'];
    if (!in_array($type, $allowed, true) || $title === '' || $desc === '' || $bgy <= 0) {
        json_response(['ok' => false, 'error' => 'Required fields missing or invalid.'], 422);
    }

    $stmt = db()->prepare(
        "INSERT INTO incident_reports
         (user_id, incident_type, title, description, barangay_id, specific_location,
          incident_datetime, latitude, longitude, status, client_ref, is_offline_sync)
         VALUES (?,?,?,?,?,?,?,?,?,'submitted',?,1)"
    );
    $stmt->execute([
        $uid, $type, $title, $desc, $bgy, $loc,
        $dt !== '' ? date('Y-m-d H:i:s', strtotime($dt)) : date('Y-m-d H:i:s'),
        $lat, $lng, $clientRef,
    ]);
    $newId = (int) db()->lastInsertId();
    db()->prepare("INSERT INTO incident_status_history (incident_id, old_status, new_status, remarks, changed_by) VALUES (?,?,?,? ,?)")
        ->execute([$newId, null, 'submitted', 'Synced from offline submission.', $uid]);
    log_audit('INCIDENT_SYNC', 'incidents', 'Synced offline report ref=' . $clientRef);

    json_response(['ok' => true, 'synced' => true, 'id' => $newId, 'client_ref' => $clientRef]);
}

json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
