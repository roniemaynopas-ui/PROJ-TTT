<?php
/**
 * MatiSafe API - Active hotlines (JSON, cached offline by client).
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_login();

$rows = db()->query("SELECT id, department_name, phone, description, category FROM hotlines WHERE status='active' ORDER BY id")->fetchAll();
$out = [];
foreach ($rows as $r) {
    $out[] = [
        'id' => (int)$r['id'],
        'department' => $r['department_name'],
        'phone' => $r['phone'],
        'tel' => preg_replace('/\s+/', '', $r['phone']),
        'description' => $r['description'],
        'category' => $r['category'],
    ];
}
json_response(['ok' => true, 'data' => $out, 'serverTime' => date('c')]);
