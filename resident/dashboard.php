<?php
/**
 * MatiSafe - Resident dashboard.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_resident();

// ---- Data fetch ----
$userId = (int) $_SESSION['user_id'];

// Active alerts (published + not expired)
$alerts = db()->prepare(
    "SELECT a.*, GROUP_CONCAT(b.name SEPARATOR ', ') AS barangays
     FROM alerts a
     LEFT JOIN alert_barangays ab ON ab.alert_id = a.id
     LEFT JOIN barangays b ON b.id = ab.barangay_id
     WHERE a.status = 'published'
       AND (a.expires_at IS NULL OR a.expires_at > NOW())
     GROUP BY a.id ORDER BY FIELD(a.severity,'emergency','warning','advisory','information'), a.published_at DESC"
);
$alerts->execute();
$activeAlerts = $alerts->fetchAll();
$warningCount = count(array_filter($activeAlerts, fn($a) => in_array($a['severity'], ['warning', 'emergency'], true)));

// Hotlines (active)
$hotlines = db()->query("SELECT * FROM hotlines WHERE status = 'active' ORDER BY id")->fetchAll();

// Evacuation centers with barangay + amenities
$centers = db()->query(
    "SELECT c.*, b.name AS barangay_name,
            (SELECT GROUP_CONCAT(am.name SEPARATOR ', ') FROM center_amenities ca
             JOIN amenities am ON am.id = ca.amenity_id WHERE ca.center_id = c.id) AS amenities
     FROM evacuation_centers c
     LEFT JOIN barangays b ON b.id = c.barangay_id
     ORDER BY c.availability, c.name"
)->fetchAll();

// Nearest OPEN center recommendation.
$resBgyId = (int) ($_SESSION['barangay_id'] ?? 0);
$resLat = null; $resLng = null;
if ($resBgyId) {
    $bgy = db()->prepare('SELECT latitude, longitude FROM barangays WHERE id = ?');
    $bgy->execute([$resBgyId]);
    if ($r = $bgy->fetch()) { $resLat = $r['latitude']; $resLng = $r['longitude']; }
}
$nearest = null;
if ($resLat !== null && $resLng !== null) {
    foreach ($centers as $c) {
        if ($c['availability'] !== 'open') continue;
        $d = haversine_km((float)$resLat, (float)$resLng, (float)$c['latitude'], (float)$c['longitude']);
        if ($nearest === null || $d < $nearest['distance']) {
            $nearest = [
                'id' => $c['id'], 'name' => $c['name'], 'barangay' => $c['barangay_name'],
                'address' => $c['address'], 'distance' => $d,
                'avail' => $c['availability'], 'capacity' => (int)$c['max_capacity'],
                'occupancy' => (int)$c['current_occupancy'], 'lat' => $c['latitude'], 'lng' => $c['longitude'],
            ];
        }
    }
}
if ($nearest) {
    $nearest['travel_min'] = estimate_travel_min($nearest['distance']);
    $nearest['free'] = $nearest['capacity'] - $nearest['occupancy'];
}

// Resident's recent reports
$myReports = db()->prepare(
    "SELECT r.*, b.name AS barangay_name FROM incident_reports r
     LEFT JOIN barangays b ON b.id = r.barangay_id
     WHERE r.user_id = ? ORDER BY r.created_at DESC LIMIT 5"
);
$myReports->execute([$userId]);
$myReports = $myReports->fetchAll();

// Evacuation route info for the nearest center (if any)
$route = null;
if ($nearest) {
    $rs = db()->prepare('SELECT * FROM evacuation_routes WHERE center_id = ? ORDER BY accessibility LIMIT 1');
    $rs->execute([$nearest['id']]);
    $route = $rs->fetch() ?: null;
}

$topAlert = $activeAlerts[0] ?? null;

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
$extraHead = '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin>';
$extraScripts = '<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin></script>'
              . '<script>window.MAPCFG=' . json_encode([
                    'tile' => setting('map_tile_url', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
                    'attr' => setting('map_attribution', '&copy; OpenStreetMap contributors'),
                    'lat'  => (float) setting('map_center_lat', '6.9549'),
                    'lng'  => (float) setting('map_center_lng', '126.2160'),
                    'zoom' => (int) setting('map_default_zoom', '14'),
                    'osrm' => setting('routing_service_url', 'https://router.project-osrm.org/route/v1/driving/'),
                ]) . ';</script>'
              . '<script src="' . e(base_url('assets/js/map.js')) . '"></script>'
              . '<script src="' . e(base_url('assets/js/dashboard.js')) . '"></script>';
require __DIR__ . '/../includes/header.php';
?>

<div id="welcomeBanner" class="welcome-banner">
    <div class="welcome-text">
        <h2>Welcome, <?php echo e(explode(' ', $_SESSION['full_name'])[0]); ?> 👋</h2>
        <p><?php echo e(setting('system_tagline')); ?> — Stay informed about hazards and evacuation in <?php echo e(setting('system_location')); ?>.</p>
    </div>
    <div class="welcome-status" id="dashStatus">
        <span class="conn-dot"></span> <span id="dashStatusLabel">Checking connectivity…</span>
    </div>
</div>

<?php if ($topAlert): ?>
    <div class="alert-banner sev-<?php echo e($topAlert['severity']); ?>" id="topAlertBanner" role="alert">
        <span class="alert-banner-icon"><?php echo ms_icon('alert'); ?></span>
        <div class="alert-banner-body">
            <strong><?php echo e(severity_info($topAlert['severity'])[0]); ?>: <?php echo e($topAlert['title']); ?></strong>
            <p><?php echo e($topAlert['recommended_action'] ?: $topAlert['description']); ?></p>
        </div>
        <a class="btn btn-sm btn-light" href="<?php echo e(base_url('resident/alerts.php')); ?>">View all alerts</a>
    </div>
<?php else: ?>
    <div class="alert-banner sev-none" id="topAlertBanner" role="status">
        <span class="alert-banner-icon"><?php echo ms_icon('check'); ?></span>
        <div class="alert-banner-body">
            <strong>No active emergency alerts</strong>
            <p>There are currently no published emergency alerts for Mati City.</p>
        </div>
    </div>
<?php endif; ?>

<!-- Stat cards -->
<div class="stat-grid">
    <div class="stat-card stat-red">
        <div class="stat-icon"><?php echo ms_icon('alert'); ?></div>
        <div class="stat-meta">
            <span class="stat-num" id="statAlerts"><?php echo count($activeAlerts); ?></span>
            <span class="stat-label">Active Alerts</span>
        </div>
    </div>
    <div class="stat-card stat-orange">
        <div class="stat-icon"><?php echo ms_icon('bell'); ?></div>
        <div class="stat-meta">
            <span class="stat-num"><?php echo $warningCount; ?></span>
            <span class="stat-label">Active Warnings</span>
        </div>
    </div>
    <div class="stat-card stat-green">
        <div class="stat-icon"><?php echo ms_icon('center'); ?></div>
        <div class="stat-meta">
            <span class="stat-num"><?php echo count(array_filter($centers, fn($c) => $c['availability'] === 'open')); ?></span>
            <span class="stat-label">Open Centers</span>
        </div>
    </div>
    <div class="stat-card stat-blue">
        <div class="stat-icon"><?php echo ms_icon('report'); ?></div>
        <div class="stat-meta">
            <span class="stat-num"><?php echo count($myReports); ?></span>
            <span class="stat-label">My Recent Reports</span>
        </div>
    </div>
</div>

<div class="grid-2">
    <!-- Left: map + legend -->
    <section class="card">
        <div class="card-head">
            <h3>Disaster Map Preview</h3>
            <a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('resident/disaster-map.php')); ?>">Open full map</a>
        </div>
        <div id="dashMap" class="map-preview" data-mode="preview"></div>
        <div class="legend">
            <div class="legend-group" aria-label="Hazard risk levels">
                <span><i class="dot risk-high"></i> High Risk</span>
                <span><i class="dot risk-moderate"></i> Moderate</span>
                <span><i class="dot risk-low"></i> Low Risk</span>
                <span><i class="dot risk-safe"></i> Safe Area</span>
            </div>
            <div class="legend-group" aria-label="Evacuation center availability">
                <span><i class="dot avail-open"></i> Open</span>
                <span><i class="dot avail-standby"></i> Standby</span>
                <span><i class="dot avail-full"></i> Full</span>
                <span><i class="dot avail-closed"></i> Closed</span>
            </div>
        </div>
    </section>

    <!-- Right: nearest center + route + hotlines -->
    <section class="stack">
        <?php if ($nearest): ?>
        <div class="card recommend-card">
            <div class="card-head">
                <h3>Nearest Available Evacuation Center</h3>
                <?php $av = availability_info($nearest['avail']); ?>
                <span class="badge <?php echo e($av[1]); ?>"><?php echo e($av[0]); ?></span>
            </div>
            <h4><?php echo e($nearest['name']); ?></h4>
            <p class="muted"><?php echo e($nearest['address']); ?> · <?php echo e($nearest['barangay']); ?></p>
            <div class="recommend-stats">
                <div><span>Distance</span><strong>~<?php echo number_format($nearest['distance'], 2); ?> km</strong></div>
                <div><span>Est. travel</span><strong>~<?php echo (int)$nearest['travel_min']; ?> min</strong></div>
                <div><span>Free capacity</span><strong><?php echo (int)$nearest['free']; ?> / <?php echo (int)$nearest['capacity']; ?></strong></div>
            </div>
            <p class="muted small">Distance is a straight-line (haversine) estimate from your barangay centroid, not verified road distance. Open the full map for live routing.</p>
            <div class="card-actions">
                <a class="btn btn-primary btn-sm" href="<?php echo e(base_url('resident/evacuation-route.php?center=' . (int)$nearest['id'])); ?>"><?php echo ms_icon('route'); ?> Get Route</a>
                <a class="btn btn-ghost btn-sm" href="<?php echo e(base_url('resident/evacuation-centers.php')); ?>">All centers</a>
            </div>
        </div>
        <?php else: ?>
        <div class="card"><div class="card-head"><h3>Nearest Evacuation Center</h3></div>
            <p class="muted">Update your barangay in Settings to receive a nearest-center recommendation, or <a href="<?php echo e(base_url('resident/evacuation-centers.php')); ?>">browse all centers</a>.</p>
        </div>
        <?php endif; ?>

        <?php if ($route): ?>
        <div class="card">
            <div class="card-head"><h3>Evacuation Route</h3>
                <?php $acc = ['open'=>'avail-open','restricted'=>'avail-standby','closed'=>'avail-closed']; ?>
                <span class="badge <?php echo e($acc[$route['accessibility']] ?? 'avail-closed'); ?>"><?php echo e(ucfirst($route['accessibility'])); ?></span>
            </div>
            <h4><?php echo e($route['name']); ?></h4>
            <p class="muted"><?php echo e($route['description']); ?></p>
            <div class="recommend-stats">
                <div><span>Est. distance</span><strong><?php echo $route['estimated_distance_km'] !== null ? number_format((float)$route['estimated_distance_km'],2).' km' : '—'; ?></strong></div>
                <div><span>Est. travel</span><strong><?php echo $route['estimated_travel_min'] !== null ? (int)$route['estimated_travel_min'].' min' : '—'; ?></strong></div>
            </div>
            <?php if ($route['is_estimate']): ?><p class="muted small">⚠ These are estimates, not verified road-routing data.</p><?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-head"><h3>Emergency Hotlines</h3>
                <a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('resident/hotlines.php')); ?>">View all</a>
            </div>
            <ul class="hotline-mini">
                <?php foreach (array_slice($hotlines, 0, 4) as $h): ?>
                <li>
                    <div><strong><?php echo e($h['department_name']); ?></strong><br><span class="muted"><?php echo e($h['phone']); ?></span></div>
                    <a class="btn btn-sm btn-primary" href="tel:<?php echo e(preg_replace('/\s+/', '', $h['phone'])); ?>">Call</a>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>
</div>

<!-- Recent incident reports -->
<section class="card">
    <div class="card-head">
        <h3>My Recent Incident Reports</h3>
        <a class="btn btn-sm btn-primary" href="<?php echo e(base_url('resident/report-incident.php')); ?>"><?php echo ms_icon('plus'); ?> New Report</a>
    </div>
    <?php if (!$myReports): ?>
        <p class="muted">You have not submitted any incident reports yet.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Title</th><th>Type</th><th>Barangay</th><th>Status</th><th>Submitted</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($myReports as $r): $si = incident_status_info($r['status']); ?>
                <tr>
                    <td><?php echo e($r['title']); ?></td>
                    <td><?php echo e(incident_type_label($r['incident_type'])); ?></td>
                    <td><?php echo e($r['barangay_name'] ?? '—'); ?></td>
                    <td><span class="badge <?php echo e($si[1]); ?>"><?php echo e($si[0]); ?></span></td>
                    <td><?php echo e(time_ago($r['created_at'])); ?></td>
                    <td><a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('resident/my-reports.php?id=' . (int)$r['id'])); ?>">View</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
