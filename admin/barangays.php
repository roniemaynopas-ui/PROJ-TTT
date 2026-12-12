<?php
/**
 * MatiSafe - Admin: Barangay management.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_admin();

$msg=''; $err='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!csrf_verify()) { $err='Security token expired.'; }
    else {
        $action = $_POST['action'] ?? '';
        if ($action==='save') {
            $id=(int)(filter_var($_POST['id']??null,FILTER_VALIDATE_INT) ?: 0);
            $name=trim(auth_input_string($_POST,'name'));
            $dist=trim(auth_input_string($_POST,'district'));
            $lat=trim(auth_input_string($_POST,'latitude'));
            $lng=trim(auth_input_string($_POST,'longitude'));
            $urban=filter_var($_POST['is_urban']??null,FILTER_VALIDATE_INT);
            if ($name==='' || auth_text_length($name)>120) { $err='Enter a barangay name up to 120 characters.'; }
            elseif (($lat==='' xor $lng==='') ||
                ($lat!=='' && (!is_numeric($lat) || (float)$lat < -90 || (float)$lat > 90)) ||
                ($lng!=='' && (!is_numeric($lng) || (float)$lng < -180 || (float)$lng > 180))) {
                $err='Enter both valid coordinates, or leave both blank.';
            } elseif ($urban === false || $urban === null || !in_array((int)$urban, [0,1], true)) {
                $err='Select a valid barangay type.';
            }
            else {
                $urban = (int)$urban;
                if ($id>0) {
                    db()->prepare("UPDATE barangays SET name=?,district=?,latitude=?,longitude=?,is_urban=? WHERE id=?")
                        ->execute([$name,$dist!==''?$dist:null,$lat!==''?$lat:null,$lng!==''?$lng:null,$urban,$id]);
                    log_audit('BARANGAY_UPDATE','barangays','Updated barangay #'.$id.': '.$name);
                } else {
                    db()->prepare("INSERT INTO barangays (name,district,latitude,longitude,is_urban) VALUES (?,?,?,?,?)")
                        ->execute([$name,$dist!==''?$dist:null,$lat!==''?$lat:null,$lng!==''?$lng:null,$urban]);
                    log_audit('BARANGAY_CREATE','barangays','Created barangay '.$name);
                }
                $msg='Barangay saved.';
            }
        } elseif ($action==='delete') {
            $id=(int)($_POST['id']??0);
            $pdo = db();
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT id FROM barangays WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            if (!$lock->fetch()) {
                $pdo->rollBack();
                $err = 'Barangay not found.';
            } else {
                $residents = $pdo->prepare('SELECT COUNT(*) FROM users WHERE barangay_id = ?');
                $residents->execute([$id]);
                if ((int) $residents->fetchColumn() > 0) {
                    $pdo->rollBack();
                    $err = 'This barangay is assigned to residents. Reassign them before deleting it.';
                } else {
                    $pdo->prepare('DELETE FROM barangays WHERE id = ?')->execute([$id]);
                    $pdo->commit();
                    log_audit('BARANGAY_DELETE','barangays','Deleted barangay #'.$id);
                    $msg = 'Barangay deleted.';
                }
            }
        }
    }
}
$barangays = db()->query("SELECT * FROM barangays ORDER BY name")->fetchAll();
$editId=(int)($_GET['edit']??0);
$edit=null;
if ($editId) { $s=db()->prepare("SELECT * FROM barangays WHERE id=?"); $s->execute([$editId]); $edit=$s->fetch(); }

$pageTitle='Barangays'; $activeNav='barangays';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head-row">
    <div><h2 class="page-title">Barangay Management</h2><p class="muted">Manage the list of barangays used across alerts, centers, hazards, and reports.</p></div>
    <button class="btn btn-primary" onclick="openModal('bgyModal')"><?php echo ms_icon('plus'); ?> New Barangay</button>
</div>
<?php if ($msg): ?><div class="alert alert-success"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><?php echo e($err); ?></div><?php endif; ?>

<section class="card">
    <div class="card-head"><h3>Barangays (<?php echo count($barangays); ?>)</h3></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Name</th><th>District</th><th>Coordinates</th><th>Type</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($barangays as $b): ?>
            <tr>
                <td><strong><?php echo e($b['name']); ?></strong></td>
                <td><?php echo e($b['district'] ?: '—'); ?></td>
                <td class="muted small"><?php echo $b['latitude'] ? e($b['latitude'].', '.$b['longitude']) : '—'; ?></td>
                <td><?php echo $b['is_urban']?'Urban':'Rural'; ?></td>
                <td class="row-actions">
                    <a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('admin/barangays.php?edit='.(int)$b['id'])); ?>"><?php echo ms_icon('edit'); ?></a>
                    <form method="post" onsubmit="return confirm('Delete this barangay? Residents must be reassigned first.')"><?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
                        <button class="btn btn-sm btn-danger"><?php echo ms_icon('trash'); ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>

<div class="modal" id="bgyModal" <?php if ($edit) echo 'data-open'; ?>>
  <div class="modal-card">
    <div class="modal-head"><h3><?php echo $edit?'Edit Barangay':'New Barangay'; ?></h3>
        <button class="icon-btn" onclick="closeModal('bgyModal')"><?php echo ms_icon('x'); ?></button></div>
    <form method="post" action="<?php echo e(base_url('admin/barangays.php')); ?>">
        <?php echo csrf_field(); ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?php echo $edit?(int)$edit['id']:0; ?>">
        <div class="field"><label>Name *</label><input type="text" name="name" required value="<?php echo e($edit['name'] ?? ''); ?>"></div>
        <div class="field"><label>District</label><input type="text" name="district" value="<?php echo e($edit['district'] ?? ''); ?>"></div>
        <div class="grid-2">
            <div class="field"><label>Latitude (optional)</label><input type="number" name="latitude" step="0.000001" min="-90" max="90" value="<?php echo e($edit['latitude'] ?? ''); ?>"></div>
            <div class="field"><label>Longitude (optional)</label><input type="number" name="longitude" step="0.000001" min="-180" max="180" value="<?php echo e($edit['longitude'] ?? ''); ?>"></div>
        </div>
        <div class="field"><label>Type</label><select name="is_urban"><option value="1" <?php echo ($edit['is_urban']??1)==1?'selected':''; ?>>Urban</option><option value="0" <?php echo ($edit['is_urban']??1)==0?'selected':''; ?>>Rural</option></select></div>
        <div class="modal-foot"><button type="button" class="btn btn-ghost" onclick="closeModal('bgyModal')">Cancel</button><button class="btn btn-primary"><?php echo ms_icon('check'); ?> Save</button></div>
    </form>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
