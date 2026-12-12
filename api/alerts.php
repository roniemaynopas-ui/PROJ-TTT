<?php
/**
 * MatiSafe API - Active alerts (JSON, for resident dashboard auto-refresh).
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_login();

$rows = db()->query(
    "SELECT a.id, a.title, a.alert_type, a.severity, a.description, a.recommended_action,
            a.source, a.issuing_authority, a.published_at, a.expires_at,
            GROUP_CONCAT(b.name SEPARATOR ', ') AS barangays
     FROM alerts a
     LEFT JOIN alert_barangays ab ON ab.alert_id = a.id
     LEFT JOIN barangays b ON b.id = ab.barangay_id
     WHERE a.status = 'published' AND (a.expires_at IS NULL OR a.expires_at > NOW())
     GROUP BY a.id
     ORDER BY FIELD(a.severity,'emergency','warning','advisory','information'), a.published_at DESC"
)->fetchAll();

$out = [];
foreach ($rows as $r) {
    $out[] = [
        'id' => (int)$r['id'],
        'title' => $r['title'],
        'type' => $r['alert_type'],
        'typeLabel' => alert_type_label($r['alert_type']),
        'severity' => $r['severity'],
        'severityLabel' => severity_info($r['severity'])[0],
        'severityClass' => severity_info($r['severity'])[1],
        'description' => $r['description'],
        'action' => $r['recommended_action'],
        'source' => $r['source'],
        'authority' => $r['issuing_authority'],
        'barangays' => $r['barangays'] ? array_map('trim', explode(',', $r['barangays'])) : [],
        'publishedAt' => $r['published_at'],
        'expiresAt' => $r['expires_at'],
    ];
}
json_response(['ok' => true, 'data' => $out, 'serverTime' => date('c')]);
