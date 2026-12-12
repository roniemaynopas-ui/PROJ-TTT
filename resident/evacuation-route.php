<?php
/**
 * MatiSafe - Resident: Evacuation Route.
 * Lets a resident pick a destination center and see an estimated route.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_resident();

$selCenter = (int) ($_GET['center'] ?? 0);
$centers = db()->query(
    "SELECT c.*, b.name AS barangay_name FROM evacuation_centers c
     LEFT JOIN barangays b ON b.id = c.barangay_id
     WHERE c.availability IN ('open','standby') ORDER BY c.name"
)->fetchAll();

$routes = db()->query(
    "SELECT r.*, c.name AS center_name, b.name AS barangay_name
     FROM evacuation_routes r
     LEFT JOIN evacuation_centers c ON c.id = r.center_id
     LEFT JOIN barangays b ON b.id = c.barangay_id
     ORDER BY r.id"
)->fetchAll();

$pageTitle = 'Evacuation Routes';
$activeNav = 'routes';
$fullWidth = true;
$extraHead = '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin>';
$extraScripts = '<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin></script>'
    . '<script>window.MAPCFG=' . json_encode([
          'tile' => setting('map_tile_url', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
          'attr' => setting('map_attribution', '&copy; OpenStreetMap contributors'),
          'lat'  => (float) setting('map_center_lat', '6.9549'),
          'lng'  => (float) setting('map_center_lng', '126.2160'),
          'zoom' => (int) setting('map_default_zoom', '14'),
          'osrm' => setting('routing_service_url', 'https://router.project-osrm.org/route/v1/driving/'),
          'presetCenter' => $selCenter,
      ]) . ';</script>'
    . '<script src="' . e(base_url('assets/js/map.js')) . '"></script>';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head-row">
    <div>
        <h2 class="page-title">Evacuation Route</h2>
        <p class="muted">Choose a destination center, click <strong>Locate Me</strong>, then compute a route.</p>
    </div>
</div>

<div class="route-layout">
    <div class="route-controls card">
        <div class="field">
            <label for="destCenter">Destination evacuation center</label>
            <select id="destCenter">
                <option value="">— Select a center —</option>
                <?php foreach ($centers as $c): ?>
                <option value="<?php echo (int)$c['id']; ?>" data-lat="<?php echo e($c['latitude']); ?>" data-lng="<?php echo e($c['longitude']); ?>" <?php echo $selCenter === (int)$c['id'] ? 'selected' : ''; ?>>
                    <?php echo e($c['name']); ?> (<?php echo e($c['barangay_name'] ?? '—'); ?>)
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="btn-row">
            <button class="btn btn-primary btn-sm" id="btnLocate"><?php echo ms_icon('locate'); ?> Locate Me</button>
            <button class="btn btn-primary btn-sm" id="btnCompute" disabled><?php echo ms_icon('navigate'); ?> Compute Route</button>
            <button class="btn btn-ghost btn-sm" id="btnReset"><?php echo ms_icon('reset'); ?> Reset</button>
        </div>
        <div id="routeResult" class="info-panel muted">Route details will appear here.</div>
        <p class="muted small">Routing uses the public OSRM demo service over OpenStreetMap data. If the service is unreachable, a straight-line estimate is shown and clearly labelled as such. Never treat estimates as verified safe road directions.</p>
    </div>

    <div class="map-wrap">
        <div id="map" class="map-full" data-mode="route"></div>
        <div class="map-offline-note" id="mapOfflineNote" hidden>⚠ Map tiles unavailable (offline).</div>
    </div>
</div>

<section class="card">
    <div class="card-head"><h3>Known Evacuation Routes &amp; Road Status</h3></div>
    <div class="table-wrap">
    <table class="table">
        <thead><tr><th>Route</th><th>Origin</th><th>Destination</th><th>Est. Distance</th><th>Est. Time</th><th>Accessibility</th></tr></thead>
        <tbody>
        <?php foreach ($routes as $r): $acc = ['open'=>'avail-open','restricted'=>'avail-standby','closed'=>'avail-closed']; ?>
            <tr>
                <td><?php echo e($r['name']); ?></td>
                <td><?php echo e($r['origin_name']); ?></td>
                <td><?php echo e($r['center_name'] ?: '—'); ?></td>
                <td><?php echo $r['estimated_distance_km'] !== null ? number_format((float)$r['estimated_distance_km'],2).' km' : '—'; ?></td>
                <td><?php echo $r['estimated_travel_min'] !== null ? (int)$r['estimated_travel_min'].' min' : '—'; ?></td>
                <td><span class="badge <?php echo e($acc[$r['accessibility']] ?? 'avail-closed'); ?>"><?php echo e(ucfirst($r['accessibility'])); ?></span></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <p class="muted small">⚠ All distances and times above are <strong>estimates</strong> for demonstration, not verified road-routing data. Administrators can update accessibility status when roads are closed.</p>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
