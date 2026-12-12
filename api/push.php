<?php
/**
 * MatiSafe API - resident Web Push configuration and subscriptions.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/push_notifications.php';
require_resident();
header('Cache-Control: no-store, private');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $enabled = push_is_configured() && push_subscription_table_ready();
    json_response([
        'ok' => true,
        'enabled' => $enabled,
        'publicKey' => $enabled ? setting('push_vapid_public', '') : null,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}
if (!csrf_verify()) {
    json_response(['ok' => false, 'error' => 'Security token expired. Reload MatiSafe and try again.'], 403);
}
if (!push_is_configured()) {
    json_response(['ok' => false, 'error' => 'Emergency notifications are not configured.'], 503);
}
if (!push_subscription_table_ready()) {
    json_response(['ok' => false, 'error' => 'Push subscription storage is not installed. Contact the MatiSafe administrator.'], 503);
}

$body = read_json_body();
$action = $body['action'] ?? '';
$subscription = $body['subscription'] ?? null;
$userId = (int) ($_SESSION['user_id'] ?? 0);

if ($action === 'unsubscribe') {
    $endpoint = is_array($subscription) ? ($subscription['endpoint'] ?? '') : '';
    $hash = hash('sha256', is_string($endpoint) ? $endpoint : '');
    db()->prepare('DELETE FROM push_subscriptions WHERE user_id=? AND endpoint_hash=?')->execute([$userId, $hash]);
    json_response(['ok' => true]);
}

if ($action !== 'subscribe' || !is_array($subscription)) {
    json_response(['ok' => false, 'error' => 'Invalid subscription request.'], 400);
}

$endpoint = $subscription['endpoint'] ?? '';
$keys = $subscription['keys'] ?? [];
$p256dh = is_array($keys) ? ($keys['p256dh'] ?? '') : '';
$authToken = is_array($keys) ? ($keys['auth'] ?? '') : '';
$parts = is_string($endpoint) ? parse_url($endpoint) : false;
$host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
$allowedHosts = [
    'fcm.googleapis.com',
    'updates.push.services.mozilla.com',
    'push.services.mozilla.com',
    'web.push.apple.com',
];
$trustedHost = in_array($host, $allowedHosts, true)
    || preg_match('/(^|\.)notify\.windows\.com$/', $host) === 1;
$validEndpoint = is_array($parts) && ($parts['scheme'] ?? '') === 'https'
    && $trustedHost && !isset($parts['user']) && !isset($parts['pass'])
    && (!isset($parts['port']) || (int) $parts['port'] === 443)
    && strlen($endpoint) <= 2048;
$validKey = static function ($value): bool {
    return is_string($value) && strlen($value) >= 16 && strlen($value) <= 255
        && preg_match('/^[A-Za-z0-9_-]+$/', $value) === 1;
};
if (!$validEndpoint || !$validKey($p256dh) || !$validKey($authToken)) {
    json_response(['ok' => false, 'error' => 'Invalid push subscription. Re-enable notifications from this device.'], 400);
}

$endpointHash = hash('sha256', $endpoint);
$count = db()->prepare('SELECT COUNT(*) FROM push_subscriptions WHERE user_id=? AND endpoint_hash<>?');
$count->execute([$userId, $endpointHash]);
if ((int) $count->fetchColumn() >= 5) {
    json_response(['ok' => false, 'error' => 'A maximum of five devices can be registered per account.'], 429);
}

db()->prepare(
    'INSERT INTO push_subscriptions (user_id, endpoint, endpoint_hash, p256dh, auth_token)
     VALUES (?,?,?,?,?)
     ON DUPLICATE KEY UPDATE user_id=VALUES(user_id), endpoint=VALUES(endpoint),
       p256dh=VALUES(p256dh), auth_token=VALUES(auth_token)'
)->execute([$userId, $endpoint, $endpointHash, $p256dh, $authToken]);

json_response(['ok' => true]);
