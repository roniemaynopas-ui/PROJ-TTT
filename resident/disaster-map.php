<?php
/**
 * MatiSafe - Resident disaster map (OpenStreetMap + Leaflet).
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_resident();

$pageTitle = 'Disaster Map';
$activeNav = 'map';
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
                ]) . ';</script>'
              . '<script src="' . e(base_url('assets/js/map.js')) . '"></script>';
require __DIR__ . '/../includes/header.php';
?>

<div class="map-toolbar">
    <button class="btn btn-sm btn-primary" id="btnLocate"><?php echo ms_icon('locate'); ?> Locate Me</button>
    <button class="btn btn-sm btn-ghost" id="btnReset"><?php echo ms_icon('reset'); ?> Reset</button>
    <button class="btn btn-sm btn-ghost" id="btnZoomIn"><?php echo ms_icon('zoomin'); ?> Zoom In</button>
    <button class="btn btn-sm btn-ghost" id="btnZoomOut"><?php echo ms_icon('zoomout'); ?> Zoom Out</button>
    <span class="spacer"></span>
    <label class="layer-toggle"><input type="checkbox" id="layerCenters" checked> Evacuation Centers</label>
    <label class="layer-toggle"><input type="checkbox" id="layerIncidents" checked> Recent Incidents</label>
</div>

<div class="map-layout">
    <div class="map-wrap">
        <div id="map" class="map-full" data-mode="full"></div>
        <div class="map-offline-note" id="mapOfflineNote" hidden>
            ⚠ Map tiles unavailable. You appear to be offline — only previously cached data is shown.
        </div>
    </div>

    <aside class="map-sidepanel card">
        <div class="card-head"><h3><?php echo ms_icon('layers'); ?> Hazard Layers</h3></div>
        <div class="layer-list">
            <label class="layer-toggle"><input type="checkbox" class="hazard-layer" data-hazard="flood" checked> <i class="dot risk-moderate"></i> Flood-Prone</label>
            <label class="layer-toggle"><input type="checkbox" class="hazard-layer" data-hazard="landslide" checked> <i class="dot risk-high"></i> Landslide-Prone</label>
            <label class="layer-toggle"><input type="checkbox" class="hazard-layer" data-hazard="tsunami" checked> <i class="dot risk-high"></i> Tsunami Zone</label>
            <label class="layer-toggle"><input type="checkbox" class="hazard-layer" data-hazard="storm_surge" checked> <i class="dot risk-high"></i> Storm Surge</label>
        </div>

        <div class="card-head"><h3>Selected Hazard Info</h3></div>
        <div id="hazardInfo" class="info-panel muted">Click a hazard zone on the map to see its details.</div>

        <div class="card-head"><h3>Selected Center</h3></div>
        <div id="centerInfo" class="info-panel muted">Click an evacuation center marker for details.</div>

        <div class="card-head"><h3>Routing</h3></div>
        <div id="routeInfo" class="info-panel muted">Click "Locate Me", then click a center marker and choose Get Route.</div>
    </aside>
</div>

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

<?php require __DIR__ . '/../includes/footer.php'; ?>
