<?php
/**
 * MatiSafe - Admin: Hazard map management.
 * Manage hazard zones (GeoJSON polygons, risk levels, barangay, source, status).
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_admin();

$msg = ''; $err = '';

function is_valid_hazard_polygon(array $geometry): bool
{
    if (($geometry['type'] ?? '') !== 'Polygon' || empty($geometry['coordinates']) || !is_array($geometry['coordinates'])) {
        return false;
    }

    foreach ($geometry['coordinates'] as $ring) {
        if (!is_array($ring) || count($ring) < 4) {
            return false;
        }
        foreach ($ring as $point) {
            if (!is_array($point) || count($point) < 2
                || !is_numeric($point[0]) || !is_numeric($point[1])
                || !is_finite((float) $point[0]) || !is_finite((float) $point[1])
                || (float) $point[0] < -180 || (float) $point[0] > 180
                || (float) $point[1] < -90 || (float) $point[1] > 90) {
                return false;
            }
        }
        $first = $ring[0];
        $last = end($ring);
        if (!is_array($last) || count($first) !== count($last)) {
            return false;
        }
        foreach ($first as $index => $coordinate) {
            if (!isset($last[$index]) || (float) $coordinate !== (float) $last[$index]) {
                return false;
            }
        }
        if (count($ring[0]) < 2) {
            return false;
        }
    }
    return true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) { $err = 'Security token expired.'; }
    else {
        $action = $_POST['action'] ?? '';
        if ($action === 'save') {
            $id   = (int) ($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $htype= trim($_POST['hazard_type'] ?? '');
            $risk = trim($_POST['risk_level'] ?? '');
            $bgy  = (int) ($_POST['barangay_id'] ?? 0);
            $desc = trim($_POST['description'] ?? '');
            $src  = trim($_POST['source'] ?? '');
            $geom = trim($_POST['geometry'] ?? '');
            $stat = trim($_POST['status'] ?? 'active');

            if ($name==='' || $htype==='' || $risk==='' || $geom==='') { $err = 'Name, type, risk and geometry are required.'; }
            else {
                // Validate JSON
                $j = json_decode($geom, true);
                if (!is_array($j) || !is_valid_hazard_polygon($j)) { $err = 'Geometry must be a valid, closed GeoJSON Polygon with coordinates in range.'; }
                else {
                    if ($id>0) {
                        db()->prepare("UPDATE hazard_zones SET name=?,hazard_type=?,risk_level=?,barangay_id=?,description=?,source=?,geometry=?,status=? WHERE id=?")
                            ->execute([$name,$htype,$risk,$bgy>0?$bgy:null,$desc,$src,$geom,$stat,$id]);
                        log_audit('HAZARD_UPDATE','hazards','Updated hazard zone #'.$id.': '.$name);
                    } else {
                        db()->prepare("INSERT INTO hazard_zones (name,hazard_type,risk_level,barangay_id,description,source,geometry,status) VALUES (?,?,?,?,?,?,?,?)")
                            ->execute([$name,$htype,$risk,$bgy>0?$bgy:null,$desc,$src,$geom,$stat]);
                        $id = (int) db()->lastInsertId();
                        log_audit('HAZARD_CREATE','hazards','Created hazard zone #'.$id.': '.$name);
                    }
                    $msg = 'Hazard zone saved.';
                }
            }
        } elseif ($action === 'toggle') {
            $id = (int) ($_POST['id'] ?? 0);
            db()->prepare("UPDATE hazard_zones SET status=IF(status='active','inactive','active') WHERE id=?")->execute([$id]);
            log_audit('HAZARD_TOGGLE','hazards','Toggled hazard zone #'.$id);
            $msg = 'Hazard zone status updated.';
        } elseif ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            db()->prepare('DELETE FROM hazard_zones WHERE id=?')->execute([$id]);
            log_audit('HAZARD_DELETE','hazards','Deleted hazard zone #'.$id);
            $msg = 'Hazard zone deleted.';
        }
    }
}

$zones = db()->query(
    "SELECT h.*, b.name AS barangay_name FROM hazard_zones h LEFT JOIN barangays b ON b.id=h.barangay_id ORDER BY h.created_at DESC"
)->fetchAll();
$barangays = barangays_list();

$editId = (int) ($_GET['edit'] ?? 0);
$editZone = null;
if ($editId) {
    $es = db()->prepare('SELECT * FROM hazard_zones WHERE id=?'); $es->execute([$editId]); $editZone = $es->fetch();
}

$pageTitle = 'Hazard Map';
$activeNav = 'hazards';
$extraHead = '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin>';
$extraScripts = '<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin></script>'
    . '<script>window.MAPCFG=' . json_encode([
          'tile' => setting('map_tile_url','https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
          'attr' => setting('map_attribution','&copy; OpenStreetMap contributors'),
          'lat'  => (float) setting('map_center_lat','6.9549'),
          'lng'  => (float) setting('map_center_lng','126.2160'),
          'zoom' => (int) setting('map_default_zoom','14'),
          'osrm' => setting('routing_service_url','https://router.project-osrm.org/route/v1/driving/'),
          'adminDraw' => true,
      ]) . ';</script>'
    . '<script src="' . e(base_url('assets/js/map.js')) . '"></script>';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head-row">
    <div><h2 class="page-title">Hazard Map Management</h2><p class="muted">Manage verified hazard zone polygons. <strong>Do not invent official hazard boundaries.</strong></p></div>
    <button class="btn btn-primary" onclick="openModal('hazardModal')"><?php echo ms_icon('plus'); ?> New Hazard Zone</button>
</div>

<?php if ($msg): ?><div class="alert alert-success"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><?php echo e($err); ?></div><?php endif; ?>

<section class="card">
    <div class="card-head"><h3>Hazard Zones (<?php echo count($zones); ?>)</h3></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Name</th><th>Type</th><th>Risk</th><th>Barangay</th><th>Source</th><th>Status</th><th>Updated</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($zones as $z): $ri = risk_info($z['risk_level']); ?>
            <tr>
                <td><strong><?php echo e($z['name']); ?></strong></td>
                <td><?php echo e(hazard_type_label($z['hazard_type'])); ?></td>
                <td><span class="badge <?php echo e($ri[1]); ?>"><?php echo e($ri[0]); ?></span></td>
                <td><?php echo e($z['barangay_name'] ?? '—'); ?></td>
                <td class="muted small"><?php echo e($z['source'] ?: '—'); ?></td>
                <td><?php echo e(ucfirst($z['status'])); ?></td>
                <td><?php echo e(fmt_date($z['last_updated'])); ?></td>
                <td class="row-actions">
                    <a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('admin/hazard-map.php?edit='.(int)$z['id'])); ?>"><?php echo ms_icon('edit'); ?> Edit</a>
                    <form method="post" onsubmit="return confirm('Toggle this hazard zone?')">
                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?php echo (int)$z['id']; ?>">
                        <button class="btn btn-sm btn-ghost"><?php echo $z['status']==='active'?'Deactivate':'Activate'; ?></button>
                    </form>
                    <form method="post" onsubmit="return confirm('Delete this hazard zone?')">
                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int)$z['id']; ?>">
                        <button class="btn btn-sm btn-danger"><?php echo ms_icon('trash'); ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>

<div class="modal" id="hazardModal" <?php if ($editZone) echo 'data-open'; ?>>
  <div class="modal-card wide">
    <div class="modal-head"><h3><?php echo $editZone ? 'Edit Hazard Zone' : 'New Hazard Zone'; ?></h3>
        <button class="icon-btn" onclick="closeModal('hazardModal')"><?php echo ms_icon('x'); ?></button></div>
    <form method="post" action="<?php echo e(base_url('admin/hazard-map.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?php echo $editZone ? (int)$editZone['id'] : 0; ?>">
        <div class="grid-2">
            <div class="field"><label>Name *</label><input type="text" name="name" required value="<?php echo e($editZone['name'] ?? ''); ?>"></div>
            <div class="field"><label>Hazard type *</label>
                <select name="hazard_type" required>
                    <?php foreach (['flood','landslide','tsunami','storm_surge'] as $s): ?>
                    <option value="<?php echo e($s); ?>" <?php echo ($editZone['hazard_type'] ?? '')===$s?'selected':''; ?>><?php echo e(hazard_type_label($s)); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Risk level *</label>
                <select name="risk_level" required>
                    <?php foreach (['high','moderate','low','safe'] as $s): ?>
                    <option value="<?php echo e($s); ?>" <?php echo ($editZone['risk_level'] ?? '')===$s?'selected':''; ?>><?php echo risk_info($s)[0]; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Barangay</label>
                <select name="barangay_id">
                    <option value="">— Select —</option>
                    <?php foreach ($barangays as $b): ?>
                    <option value="<?php echo (int)$b['id']; ?>" <?php echo ($editZone['barangay_id'] ?? 0)===(int)$b['id']?'selected':''; ?>><?php echo e($b['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Status</label>
                <select name="status">
                    <option value="active" <?php echo ($editZone['status'] ?? 'active')==='active'?'selected':''; ?>>Active</option>
                    <option value="inactive" <?php echo ($editZone['status'] ?? '')==='inactive'?'selected':''; ?>>Inactive</option>
                </select>
            </div>
            <div class="field"><label>Source</label><input type="text" name="source" value="<?php echo e($editZone['source'] ?? ''); ?>" placeholder="e.g. MGB / DRRMO"></div>
        </div>
        <div class="field"><label>Description</label><textarea name="description" rows="2"><?php echo e($editZone['description'] ?? ''); ?></textarea></div>
        <div class="field">
            <label>Geometry (GeoJSON Polygon) *</label>
            <div class="draw-row">
                <textarea name="geometry" id="geomInput" rows="3" required style="font-family:monospace;font-size:12px"><?php echo e($editZone['geometry'] ?? ''); ?></textarea>
            </div>
            <p class="muted small">Draw a detailed area by clicking around its boundary. Finish the polygon, then drag its points to refine it. You can also paste GeoJSON and preview it.</p>
        </div>
        <div id="adminMap" class="map-preview" data-mode="admin"></div>
        <div class="btn-row">
            <button type="button" class="btn btn-sm btn-primary" id="btnDrawPolygon" onclick="MatiSafeMap.startDrawPolygon()"><?php echo ms_icon('plus'); ?> Draw Hazard Area</button>
            <button type="button" class="btn btn-sm btn-ghost" id="btnFinishPolygon" onclick="MatiSafeMap.finishDrawPolygon()">Finish Polygon</button>
            <button type="button" class="btn btn-sm btn-ghost" id="btnUndoPoint" onclick="MatiSafeMap.undoDrawPoint()">Undo Point</button>
            <button type="button" class="btn btn-sm btn-ghost" id="btnDrawRect" onclick="MatiSafeMap.startDrawRect()">Draw Rectangle</button>
            <button type="button" class="btn btn-sm btn-ghost" onclick="MatiSafeMap.previewGeometry()">Preview GeoJSON</button>
            <button type="button" class="btn btn-sm btn-ghost" id="btnClearDraw" onclick="MatiSafeMap.clearDraw()"><?php echo ms_icon('x'); ?> Clear</button>
            <button type="button" class="btn btn-sm btn-ghost" onclick="MatiSafeMap.fitAll()"><?php echo ms_icon('layers'); ?> Fit All</button>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-ghost" onclick="closeModal('hazardModal')">Cancel</button>
            <button type="submit" class="btn btn-primary"><?php echo ms_icon('check'); ?> Save Zone</button>
        </div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
