<?php
/**
 * MatiSafe Web Push helpers.
 */
declare(strict_types=1);

$pushAutoload = __DIR__ . '/../vendor/autoload.php';
if (is_file($pushAutoload)) {
    require_once $pushAutoload;
}

function push_library_available(): bool
{
    return PHP_VERSION_ID >= 80200 && class_exists(\Minishlink\WebPush\WebPush::class)
        && class_exists(\Minishlink\WebPush\VAPID::class);
}

function push_crypto_ready(): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    if (!extension_loaded('openssl')) return $ready = false;

    $key = openssl_pkey_new([
        'curve_name' => 'prime256v1',
        'private_key_type' => OPENSSL_KEYTYPE_EC,
    ]);
    $ready = $key !== false;
    if (!$ready) {
        $errors = [];
        while ($error = openssl_error_string()) $errors[] = $error;
        error_log('MatiSafe Web Push requires working OpenSSL P-256 support: ' . implode(' | ', $errors));
    }
    return $ready;
}

function push_is_configured(): bool
{
    return push_library_available() && push_crypto_ready()
        && (string) setting('push_vapid_public', '') !== ''
        && (string) setting('push_vapid_private', '') !== ''
        && (string) setting('push_subject', '') !== '';
}

function push_subscription_table_ready(): bool
{
    $statement = db()->query("SHOW TABLES LIKE 'push_subscriptions'");
    return (bool) $statement->fetchColumn();
}

function push_save_setting(string $key, string $value): void
{
    db()->prepare(
        'INSERT INTO system_settings (setting_key, setting_value) VALUES (?,?)
         ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)'
    )->execute([$key, $value]);
}

function push_generate_vapid_keys(): array
{
    if (!push_library_available() || !push_crypto_ready()) {
        throw new RuntimeException('Web Push requires Composer dependencies and working PHP OpenSSL P-256 support. See the PWA setup instructions.');
    }
    return \Minishlink\WebPush\VAPID::createVapidKeys();
}

/**
 * Send a published alert to resident devices; expired endpoint records are removed.
 */
function push_send_alert(array $alert): array
{
    if (!push_is_configured()) {
        return ['sent' => 0, 'failed' => 0, 'removed' => 0, 'message' => 'Push is not configured.'];
    }
    if (!push_subscription_table_ready()) {
        return ['sent' => 0, 'failed' => 0, 'removed' => 0, 'message' => 'Apply database/migrations/20261212_pwa_push.sql first.'];
    }

    $subscriptions = db()->query(
        'SELECT endpoint, endpoint_hash, p256dh, auth_token FROM push_subscriptions'
    )->fetchAll();
    if (!$subscriptions) {
        return ['sent' => 0, 'failed' => 0, 'removed' => 0, 'message' => 'No residents have subscribed on a device yet.'];
    }

    $source = trim((string) ($alert['issuing_authority'] ?? ''));
    if ($source === '') $source = trim((string) ($alert['source'] ?? ''));
    if ($source === '') $source = 'MatiSafe authorized administrator';
    $publishedAt = (string) ($alert['published_at'] ?? date('Y-m-d H:i:s'));
    $description = trim(strip_tags((string) ($alert['recommended_action'] ?: $alert['description'])));
    $description = function_exists('mb_substr') ? mb_substr($description, 0, 140) : substr($description, 0, 140);
    $payload = json_encode([
        'title' => (string) $alert['title'],
        'body' => $description . ' · Source: ' . $source . ' · ' . $publishedAt,
        'tag' => 'matisafe-alert-' . (int) $alert['id'],
        'url' => 'resident/alerts.php#alert-' . (int) $alert['id'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($payload)) {
        throw new RuntimeException('Could not encode the emergency notification.');
    }

    $auth = ['VAPID' => [
        'subject' => (string) setting('push_subject', ''),
        'publicKey' => (string) setting('push_vapid_public', ''),
        'privateKey' => (string) setting('push_vapid_private', ''),
    ]];
    $sender = new \Minishlink\WebPush\WebPush($auth, ['TTL' => 300, 'urgency' => 'high']);
    $endpointHashes = [];
    $failed = 0;
    foreach ($subscriptions as $subscription) {
        try {
            $webSubscription = \Minishlink\WebPush\Subscription::create([
                'endpoint' => $subscription['endpoint'],
                'publicKey' => $subscription['p256dh'],
                'authToken' => $subscription['auth_token'],
                'contentEncoding' => 'aes128gcm',
            ]);
            $sender->queueNotification($webSubscription, $payload);
            $endpointHashes[$subscription['endpoint']] = $subscription['endpoint_hash'];
        } catch (Throwable $error) {
            $failed++;
            error_log('MatiSafe push queue failed: ' . $error->getMessage());
        }
    }

    $sent = 0;
    $removed = 0;
    foreach ($sender->flush() as $report) {
        if ($report->isSuccess()) {
            $sent++;
            continue;
        }
        $failed++;
        $endpoint = $report->getEndpoint();
        $response = $report->getResponse();
        $status = $response ? $response->getStatusCode() : 0;
        if ($report->isSubscriptionExpired() && isset($endpointHashes[$endpoint])) {
            db()->prepare('DELETE FROM push_subscriptions WHERE endpoint_hash=?')->execute([$endpointHashes[$endpoint]]);
            $removed++;
        }
        error_log('MatiSafe push delivery failed (HTTP ' . $status . '): ' . $report->getReason());
    }

    return ['sent' => $sent, 'failed' => $failed, 'removed' => $removed, 'message' => ''];
}
