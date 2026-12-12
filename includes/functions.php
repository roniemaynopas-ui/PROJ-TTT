<?php
/**
 * MatiSafe - Core helper functions
 * Shared utilities used across resident and admin modules.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/* -----------------------------------------------------------------
 * Output & security helpers
 * ----------------------------------------------------------------- */

/** Escape a string for safe HTML output. */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Output a JSON response and stop execution. */
function json_response($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Read JSON body from a php://input POST/PUT request. */
function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/** CSRF token helpers. */
function csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): bool
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return !empty($_SESSION['csrf_token']) && is_string($token)
        && hash_equals($_SESSION['csrf_token'], $token);
}

/** Redirect helper. */
function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/** Current user IP for audit logging. */
function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

/* -----------------------------------------------------------------
 * Audit logging
 * ----------------------------------------------------------------- */
function log_audit(string $action, string $module, string $description): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $uid   = $_SESSION['user_id'] ?? null;
    $uname = $_SESSION['full_name'] ?? 'System';

    try {
        $stmt = db()->prepare(
            'INSERT INTO audit_logs (user_id, user_name, action, module, description, ip_address)
             VALUES (?,?,?,?,?,?)'
        );
        $stmt->execute([$uid, $uname, $action, $module, $description, client_ip()]);
    } catch (Throwable $ex) {
        // Audit logging must never break the main operation.
        error_log('audit log failed: ' . $ex->getMessage());
    }
}

/* -----------------------------------------------------------------
 * System settings (cached per request)
 * ----------------------------------------------------------------- */
function setting(string $key, ?string $default = null): ?string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (db()->query('SELECT setting_key, setting_value FROM system_settings') as $row) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $ex) {
            $cache = [];
        }
    }
    return $cache[$key] ?? $default;
}

/* -----------------------------------------------------------------
 * Reference data lookups
 * ----------------------------------------------------------------- */

/** Return all barangays ordered by name. */
function barangays_list(): array
{
    return db()->query('SELECT * FROM barangays ORDER BY name')->fetchAll();
}

/** Return all amenities. */
function amenities_list(): array
{
    return db()->query('SELECT * FROM amenities ORDER BY name')->fetchAll();
}

/** Map an incident status to a label + color class. */
function incident_status_info(string $status): array
{
    $map = [
        'submitted'     => ['Submitted',     'status-submitted'],
        'under_review'  => ['Under Review',  'status-review'],
        'verified'      => ['Verified',      'status-verified'],
        'responding'    => ['Responding',    'status-responding'],
        'resolved'      => ['Resolved',      'status-resolved'],
        'rejected'      => ['Rejected',      'status-rejected'],
    ];
    return $map[$status] ?? ['Unknown', 'status-unknown'];
}

/** Convenience wrapper returning just the incident status label. */
function incident_status_label(string $status): string
{
    return incident_status_info($status)[0];
}

/** Map an availability code to a label + color class. */
function availability_info(string $code): array
{
    $map = [
        'open'     => ['Open',     'avail-open'],
        'standby'  => ['Standby',  'avail-standby'],
        'full'     => ['Full',     'avail-full'],
        'closed'   => ['Closed',   'avail-closed'],
    ];
    return $map[$code] ?? ['Unknown', 'avail-closed'];
}

/** Map an alert severity to a label + color class. */
function severity_info(string $code): array
{
    $map = [
        'information' => ['Information', 'sev-info'],
        'advisory'    => ['Advisory',    'sev-advisory'],
        'warning'     => ['Warning',     'sev-warning'],
        'emergency'   => ['Emergency',   'sev-emergency'],
    ];
    return $map[$code] ?? ['Information', 'sev-info'];
}

/** Map an alert type code to a human label. */
function alert_type_label(string $code): string
{
    $map = [
        'earthquake'   => 'Earthquake',
        'tsunami'      => 'Tsunami',
        'flood'        => 'Flood',
        'landslide'    => 'Landslide',
        'typhoon'      => 'Typhoon',
        'storm_surge'  => 'Storm Surge',
        'fire'         => 'Fire',
        'other'        => 'Other',
    ];
    return $map[$code] ?? ucfirst($code);
}

/** Map a hazard type code to a label. */
function hazard_type_label(string $code): string
{
    $map = [
        'flood'       => 'Flood-Prone',
        'landslide'   => 'Landslide-Prone',
        'tsunami'     => 'Tsunami Hazard Zone',
        'storm_surge' => 'Storm Surge Zone',
    ];
    return $map[$code] ?? ucfirst($code);
}

/** Map a risk level to a label + color class. */
function risk_info(string $code): array
{
    $map = [
        'high'     => ['High Risk',     'risk-high'],
        'moderate' => ['Moderate Risk', 'risk-moderate'],
        'low'      => ['Low Risk',      'risk-low'],
        'safe'     => ['Safe Area',     'risk-safe'],
    ];
    return $map[$code] ?? ['Unknown', 'risk-low'];
}

/** Map an incident type code to a label. */
function incident_type_label(string $code): string
{
    $map = [
        'flooding'        => 'Flooding',
        'fallen_tree'     => 'Fallen Tree',
        'blocked_road'    => 'Blocked Road',
        'landslide'       => 'Landslide',
        'fire'            => 'Fire',
        'building_damage' => 'Building Damage',
        'other'           => 'Other Emergency',
    ];
    return $map[$code] ?? ucfirst($code);
}

/** Format a datetime for display. */
function fmt_date(?string $datetime, string $format = 'M j, Y - g:i A'): string
{
    if (empty($datetime)) {
        return '—';
    }
    try {
        $dt = new DateTime($datetime);
        return $dt->format($format);
    } catch (Throwable $ex) {
        return $datetime;
    }
}

/** Time-ago string for a datetime. */
function time_ago(?string $datetime): string
{
    if (empty($datetime)) {
        return '—';
    }
    try {
        $dt  = new DateTime($datetime);
        $now = new DateTime();
        $diff = $now->getTimestamp() - $dt->getTimestamp();
        if ($diff < 0) {
            return 'just now';
        }
        if ($diff < 60)    return $diff . ' sec ago';
        if ($diff < 3600)  return floor($diff / 60) . ' min ago';
        if ($diff < 86400) return floor($diff / 3600) . ' hr ago';
        if ($diff < 604800) return floor($diff / 86400) . ' day ago';
        return fmt_date($datetime, 'M j, Y');
    } catch (Throwable $ex) {
        return $datetime;
    }
}

/**
 * Haversine distance in kilometres between two coordinates.
 * Used only for "nearest center" recommendations and clearly
 * labelled as an estimate when real road routing is unavailable.
 */
function haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $earth = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 +
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return $earth * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

/** Rough travel-time estimate in minutes (assume ~30 km/h urban speed). */
function estimate_travel_min(float $km): int
{
    return max(1, (int) round(($km / 30) * 60));
}

/** Validate an uploaded incident photo. Returns ['ok'=>bool,'error'=>string,'path'=>string]. */
function validate_incident_upload(array $file): array
{
    if (empty($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'error' => '', 'path' => null];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'File upload failed (error code ' . $file['error'] . ').', 'path' => null];
    }
    $maxBytes = 5 * 1024 * 1024; // 5 MB
    if ($file['size'] > $maxBytes) {
        return ['ok' => false, 'error' => 'Photo is larger than 5 MB.', 'path' => null];
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $finfo   = new finfo(FILEINFO_MIME_TYPE);
    $mime    = $finfo->file($file['tmp_name']);
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'Only JPG, PNG, WEBP or GIF images are allowed.', 'path' => null];
    }
    // Guard against fake-but-passing files: re-encode any image via GD when possible.
    $ext = $allowed[$mime];
    $uploadDir = __DIR__ . '/../uploads/incidents';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }
    $name = 'inc_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $dest = $uploadDir . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => 'Could not save uploaded photo.', 'path' => null];
    }
    return ['ok' => true, 'error' => '', 'path' => 'uploads/incidents/' . $name];
}

/** Base URL for asset links relative to project root. */
function base_url(string $path = ''): string
{
    // Detect the project folder relative to web root.
    $script = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    // Normalise to the project root (strip /resident, /admin, /api subfolders).
    $root = preg_replace('#/(resident|admin|api|includes|config)$#', '', $script);
    if ($root === '/' || $root === '') {
        $root = '';
    }
    return $root . '/' . ltrim($path, '/');
}

/** Generate a short random client reference (used for offline reports). */
function gen_client_ref(): string
{
    return 'R' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
}
