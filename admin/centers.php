<?php
/**
 * MatiSafe - Admin: Evacuation center management.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_admin();

$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $err = 'Security token expired.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'save') {
            $id   = (int) ($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $addr = trim($_POST['address'] ?? '');
            $bgy  = (int) ($_POST['barangay_id'] ?? 0);
            $lat  = trim($_POST['latitude'] ?? '');
            $lng  = trim($_POST['longitude'] ?? '');
            $con  = trim($_POST['contact_number'] ?? '');
            $cap  = (int) ($_POST['max_capacity'] ?? 0);
            $occ  = (int) ($_POST['current_occupancy'] ?? 0);
            $av   = trim($_POST['availability'] ?? 'open');
            $amen = $_POST['amenities'] ?? [];

            if ($name === '' || $lat === '' || $lng === '') { $err = 'Name and coordinates are required.'; }
            elseif ($occ > $cap) { $err = 'Current occupancy cannot exceed maximum capacity.'; }
            else {
                if ($occ >= $cap && $cap > 0) $av = 'full';
                if ($id > 0) {
                    db()->prepare("UPDATE evacuation_centers SET name=?,address=?,barangay_id=?,latitude=?,longitude=?,contact_number=?,max_capacity=?,current_occupancy=?,availability=? WHERE id=?")
                        ->execute([$name,$addr,$bgy>0?$bgy:null,$lat,$lng,$con,$cap,$occ,$av,$id]);
                    log_audit('CENTER_UPDATE','centers','Updated center #'.$id.': '.$name);
                } else {
                    db()->prepare("INSERT INTO evacuation_centers (name,address,barangay_id,latitude,longitude,contact_number,max_capacity,current_occupancy,availability) VALUES (?,?,?,?,?,?,?,?,?)")
                        ->execute([$name,$addr,$bgy>0?$bgy:null,$lat,$lng,$con,$cap,$occ,$av]);
                    $id = (int) db()->lastInsertId();
                    log_audit('CENTER_CREATE','centers','Created center #'.$id.': '.$name);
                }
                db()->prepare('DELETE FROM center_amenities WHERE center_id=?')->execute([$id]);
                $ia = db()->prepare('INSERT IGNORE INTO center_amenities (center_id, amenity_id) VALUES (?,?)');
                foreach ($amen as $aid) $ia->execute([$id,(int)$aid]);
                $msg = 'Evacuation center saved.';
            }
        } elseif ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            db()->prepare('DELETE FROM evacuation_centers WHERE id=?')->execute([$id]);
            log_audit('CENTER_DELETE','centers','Deleted center #'.$id);
            $msg = 'Center removed.';
        } elseif ($action === 'occupancy') {
            $id = (int) ($_POST['id'] ?? 0);
            $occ = (int) ($_POST['current_occupancy'] ?? 0);
            $cap = (int) db()->query("SELECT max_capacity FROM evacuation_centers WHERE id=$id")->fetchColumn();
            if ($occ > $cap) { $err = 'Occupancy ('.$occ.') exceeds capacity ('.$cap.').'; }
            else {
                $av = ($occ >= $cap && $cap>0) ? 'full' : 'open';
                db()->prepare("UPDATE evacuation_centers SET current_occupancy=?, availability=? WHERE id=?")->execute([$occ,$av,$id]);
                log_audit('CENTER_OCCUPANCY','centers','Updated occupancy of center #'.$id.' to '.$occ);
                $msg = 'Occupancy updated.';
            }
        }
    }
}

$centers = db()->query(
    "SELECT c.*, b.name AS barangay_name,
            (SELECT GROUP_CONCAT(am.name SEPARATOR ', ') FROM center_amenities ca JOIN amenities am ON am.id=ca.amenity_id WHERE ca.center_id=c.id) AS amenities
     FROM evacuation_centers c LEFT JOIN barangays b ON b.id=c.barangay_id ORDER BY c.name"
)->fetchAll();
$barangays = barangays_list();
$amenities = amenities_list();

$editId = (int) ($_GET['edit'] ?? 0);
$editCenter = null;
if ($editId) {
    $es = db()->prepare('SELECT * FROM evacuation_centers WHERE id=?'); $es->execute([$editId]);
    $editCenter = $es->fetch();
    if ($editCenter) {
        $ea = db()->prepare('SELECT amenity_id FROM center_amenities WHERE center_id=?'); $ea->execute([$editId]);
        $editCenter['amenity_ids'] = array_column($ea->fetchAll(),'amenity_id');
    }
}

$pageTitle = 'Evacuation Centers';
$activeNav = 'centers';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head-row">
    <div><h2 class="page-title">Evacuation Center Management</h2><p class="muted">Add, edit, and update occupancy for all evacuation centers.</p></div>
    <button class="btn btn-primary" onclick="openModal('centerModal')"><?php echo ms_icon('plus'); ?> New Center</button>
</div>

<?php if ($msg): ?><div class="alert alert-success"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><?php echo e($err); ?></div><?php endif; ?>

<section class="card">
    <div class="card-head"><h3>Evacuation Centers (<?php echo count($centers); ?>)</h3></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Name</th><th>Barangay</th><th>Capacity</th><th>Occupancy</th><th>Status</th><th>Quick Update</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($centers as $c): $av = availability_info($c['availability']);
            $cap=(int)$c['max_capacity']; $occ=(int)$c['current_occupancy'];
            $pct = $cap>0 ? min(100,round($occ/$cap*100)) : 0; ?>
            <tr>
                <td><strong><?php echo e($c['name']); ?></strong><br><span class="muted small"><?php echo e($c['address']); ?></span></td>
                <td><?php echo e($c['barangay_name'] ?? '—'); ?></td>
                <td><?php echo $cap; ?></td>
                <td>
                    <div class="occupancy-bar sm"><span style="width:<?php echo $pct; ?>%"></span></div>
                    <span class="muted small"><?php echo $occ; ?> (<?php echo $pct; ?>%)</span>
                </td>
                <td><span class="badge <?php echo e($av[1]); ?>"><?php echo e($av[0]); ?></span></td>
                <td>
                    <form method="post" style="display:flex;gap:4px;align-items:center" onsubmit="return confirm('Update occupancy?')">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="occupancy">
                        <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                        <input type="number" name="current_occupancy" value="<?php echo $occ; ?>" min="0" max="<?php echo $cap; ?>" style="width:80px">
                        <button class="btn btn-sm btn-ghost">Set</button>
                    </form>
                </td>
                <td class="row-actions">
                    <a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('admin/centers.php?edit=' . (int)$c['id'])); ?>"><?php echo ms_icon('edit'); ?> Edit</a>
                    <form method="post" onsubmit="return confirm('Delete this center?')">
                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                        <button class="btn btn-sm btn-danger"><?php echo ms_icon('trash'); ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>

<div class="modal" id="centerModal" <?php if ($editCenter) echo 'data-open'; ?>>
  <div class="modal-card wide">
    <div class="modal-head"><h3><?php echo $editCenter ? 'Edit Center' : 'New Evacuation Center'; ?></h3>
        <button class="icon-btn" onclick="closeModal('centerModal')"><?php echo ms_icon('x'); ?></button></div>
    <form method="post" action="<?php echo e(base_url('admin/centers.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?php echo $editCenter ? (int)$editCenter['id'] : 0; ?>">
        <div class="grid-2">
            <div class="field"><label>Name *</label><input type="text" name="name" required value="<?php echo e($editCenter['name'] ?? ''); ?>"></div>
            <div class="field"><label>Barangay</label>
                <select name="barangay_id">
                    <option value="">— Select —</option>
                    <?php foreach ($barangays as $b): ?>
                    <option value="<?php echo (int)$b['id']; ?>" <?php echo ($editCenter['barangay_id'] ?? 0)===(int)$b['id']?'selected':''; ?>><?php echo e($b['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Latitude *</label><input type="text" name="latitude" required step="0.000001" value="<?php echo e($editCenter['latitude'] ?? '6.954900'); ?>"></div>
            <div class="field"><label>Longitude *</label><input type="text" name="longitude" required step="0.000001" value="<?php echo e($editCenter['longitude'] ?? '126.216000'); ?>"></div>
            <div class="field"><label>Contact number</label><input type="text" name="contact_number" value="<?php echo e($editCenter['contact_number'] ?? ''); ?>"></div>
            <div class="field"><label>Availability</label>
                <select name="availability">
                    <?php foreach (['open','standby','full','closed'] as $s): ?>
                    <option value="<?php echo e($s); ?>" <?php echo ($editCenter['availability'] ?? 'open')===$s?'selected':''; ?>><?php echo e(ucfirst($s)); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Maximum capacity</label><input type="number" name="max_capacity" min="0" value="<?php echo e($editCenter['max_capacity'] ?? 0); ?>"></div>
            <div class="field"><label>Current occupancy</label><input type="number" name="current_occupancy" min="0" value="<?php echo e($editCenter['current_occupancy'] ?? 0); ?>"></div>
        </div>
        <div class="field"><label>Address</label><textarea name="address" rows="2"><?php echo e($editCenter['address'] ?? ''); ?></textarea></div>
        <div class="field">
            <label>Amenities</label>
            <div class="checkbox-grid">
                <?php foreach ($amenities as $a): $checked = $editCenter && in_array((int)$a['id'], $editCenter['amenity_ids'] ?? [], true); ?>
                <label class="chk"><input type="checkbox" name="amenities[]" value="<?php echo (int)$a['id']; ?>" <?php echo $checked?'checked':''; ?>> <?php echo e($a['name']); ?></label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-ghost" onclick="closeModal('centerModal')">Cancel</button>
            <button type="submit" class="btn btn-primary"><?php echo ms_icon('check'); ?> Save Center</button>
        </div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
