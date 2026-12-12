<?php
/**
 * MatiSafe - Admin: Hotline management.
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
            $id=(int)($_POST['id']??0);
            $name=trim($_POST['department_name']??'');
            $phone=trim($_POST['phone']??'');
            $desc=trim($_POST['description']??'');
            $cat=trim($_POST['category']??'');
            $stat=trim($_POST['status']??'active');
            if ($name===''||$phone==='') { $err='Department name and phone are required.'; }
            else {
                if ($id>0) {
                    db()->prepare("UPDATE hotlines SET department_name=?,phone=?,description=?,category=?,status=? WHERE id=?")->execute([$name,$phone,$desc,$cat,$stat,$id]);
                    log_audit('HOTLINE_UPDATE','hotlines','Updated hotline #'.$id);
                } else {
                    db()->prepare("INSERT INTO hotlines (department_name,phone,description,category,status) VALUES (?,?,?,?,?)")->execute([$name,$phone,$desc,$cat,$stat]);
                    log_audit('HOTLINE_CREATE','hotlines','Created hotline '.$name);
                }
                $msg='Hotline saved.';
            }
        } elseif ($action==='toggle') {
            $id=(int)($_POST['id']??0);
            db()->prepare("UPDATE hotlines SET status=IF(status='active','inactive','active') WHERE id=?")->execute([$id]);
            log_audit('HOTLINE_TOGGLE','hotlines','Toggled hotline #'.$id);
            $msg='Hotline status updated.';
        } elseif ($action==='delete') {
            $id=(int)($_POST['id']??0);
            db()->prepare("DELETE FROM hotlines WHERE id=?")->execute([$id]);
            log_audit('HOTLINE_DELETE','hotlines','Deleted hotline #'.$id);
            $msg='Hotline deleted.';
        }
    }
}
$hotlines = db()->query("SELECT * FROM hotlines ORDER BY id")->fetchAll();
$editId=(int)($_GET['edit']??0);
$edit=null;
if ($editId) { $s=db()->prepare("SELECT * FROM hotlines WHERE id=?"); $s->execute([$editId]); $edit=$s->fetch(); }

$pageTitle='Hotlines'; $activeNav='hotlines';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head-row">
    <div><h2 class="page-title">Hotline Management</h2><p class="muted">Maintain emergency contact numbers shown to residents.</p></div>
    <button class="btn btn-primary" onclick="openModal('hotlineModal')"><?php echo ms_icon('plus'); ?> New Hotline</button>
</div>
<?php if ($msg): ?><div class="alert alert-success"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><?php echo e($err); ?></div><?php endif; ?>

<section class="card">
    <div class="card-head"><h3>Hotlines (<?php echo count($hotlines); ?>)</h3></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Department</th><th>Phone</th><th>Category</th><th>Description</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($hotlines as $h): ?>
            <tr>
                <td><strong><?php echo e($h['department_name']); ?></strong></td>
                <td><?php echo e($h['phone']); ?></td>
                <td><?php echo e($h['category'] ?: '—'); ?></td>
                <td class="muted small"><?php echo e($h['description'] ?: '—'); ?></td>
                <td><span class="badge <?php echo $h['status']==='active'?'avail-open':'avail-closed'; ?>"><?php echo e(ucfirst($h['status'])); ?></span></td>
                <td class="row-actions">
                    <a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('admin/hotlines.php?edit='.(int)$h['id'])); ?>"><?php echo ms_icon('edit'); ?></a>
                    <form method="post" onsubmit="return confirm('Toggle this hotline?')"><?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?php echo (int)$h['id']; ?>">
                        <button class="btn btn-sm btn-ghost"><?php echo $h['status']==='active'?'Disable':'Enable'; ?></button>
                    </form>
                    <form method="post" onsubmit="return confirm('Delete this hotline?')"><?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int)$h['id']; ?>">
                        <button class="btn btn-sm btn-danger"><?php echo ms_icon('trash'); ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>

<div class="modal" id="hotlineModal" <?php if ($edit) echo 'data-open'; ?>>
  <div class="modal-card">
    <div class="modal-head"><h3><?php echo $edit?'Edit Hotline':'New Hotline'; ?></h3>
        <button class="icon-btn" onclick="closeModal('hotlineModal')"><?php echo ms_icon('x'); ?></button></div>
    <form method="post" action="<?php echo e(base_url('admin/hotlines.php')); ?>">
        <?php echo csrf_field(); ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?php echo $edit?(int)$edit['id']:0; ?>">
        <div class="field"><label>Department name *</label><input type="text" name="department_name" required value="<?php echo e($edit['department_name'] ?? ''); ?>"></div>
        <div class="field"><label>Telephone number *</label><input type="text" name="phone" required value="<?php echo e($edit['phone'] ?? ''); ?>" placeholder="+63 87 811 0000"></div>
        <div class="field"><label>Category</label><input type="text" name="category" value="<?php echo e($edit['category'] ?? ''); ?>" placeholder="e.g. DRRMO"></div>
        <div class="field"><label>Description</label><textarea name="description" rows="2"><?php echo e($edit['description'] ?? ''); ?></textarea></div>
        <div class="field"><label>Status</label><select name="status"><option value="active" <?php echo ($edit['status']??'active')==='active'?'selected':''; ?>>Active</option><option value="inactive" <?php echo ($edit['status']??'')===''?'selected':''; ?>>Inactive</option></select></div>
        <div class="modal-foot"><button type="button" class="btn btn-ghost" onclick="closeModal('hotlineModal')">Cancel</button><button class="btn btn-primary"><?php echo ms_icon('check'); ?> Save</button></div>
    </form>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
