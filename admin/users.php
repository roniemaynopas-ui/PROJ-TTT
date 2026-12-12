<?php
/**
 * MatiSafe - Admin: User management.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_admin();

$adminId = (int) $_SESSION['user_id'];
$msg=''; $err='';

if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!csrf_verify()) { $err='Security token expired.'; }
    else {
        $action = $_POST['action'] ?? '';
        $uid = (int)($_POST['id']??0);
        if ($action==='status') {
            $nstat = trim($_POST['status']??'');
            if (!in_array($nstat,['active','inactive','pending'],true)) { $err='Invalid status.'; }
            else {
                db()->prepare("UPDATE users SET status=? WHERE id=?")->execute([$nstat,$uid]);
                log_audit('USER_STATUS','users','Set user #'.$uid.' status to '.$nstat);
                $msg='User status updated.';
            }
        } elseif ($action==='role') {
            $nrole = trim($_POST['role']??'');
            if (!in_array($nrole,['admin','resident'],true)) { $err='Invalid role.'; }
            elseif ($uid===$adminId && $nrole!=='admin') {
                // Prevent self-demotion that would leave zero admins.
                if (would_remove_last_admin($uid)) { $err='Cannot change your role — you are the last administrator.'; }
                else { db()->prepare("UPDATE users SET role=? WHERE id=?")->execute([$nrole,$uid]); $msg='Role updated.'; }
            } else {
                if ($nrole==='admin' && would_remove_last_admin(0)===false) {
                    // ok
                }
                db()->prepare("UPDATE users SET role=? WHERE id=?")->execute([$nrole,$uid]);
                log_audit('USER_ROLE','users','Set user #'.$uid.' role to '.$nrole);
                $msg='Role updated.';
            }
        } elseif ($action==='reset_password') {
            $new = trim($_POST['new_password']??'');
            if (strlen($new)<8) { $err='Password must be at least 8 characters.'; }
            else {
                db()->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([password_hash($new,PASSWORD_BCRYPT),$uid]);
                log_audit('USER_RESET','users','Admin reset password for user #'.$uid);
                $msg='Password reset for user.';
            }
        }
    }
}

$q = trim($_GET['q']??'');
$role = $_GET['role']??'';
$status = $_GET['status']??'';
$sql = "SELECT u.*, b.name AS barangay_name FROM users u LEFT JOIN barangays b ON b.id=u.barangay_id";
$where=[]; $params=[];
if ($q!==''){ $where[]='(u.full_name LIKE ? OR u.email LIKE ?)'; $params[]="%$q%"; $params[]="%$q%"; }
if ($role!==''){ $where[]='u.role=?'; $params[]=$role; }
if ($status!==''){ $where[]='u.status=?'; $params[]=$status; }
if ($where) $sql .= ' WHERE '.implode(' AND ',$where);
$sql .= ' ORDER BY u.created_at DESC';
$st=db()->prepare($sql); $st->execute($params);
$users=$st->fetchAll();

$pageTitle='Users'; $activeNav='users';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head-row">
    <div><h2 class="page-title">User Management</h2><p class="muted">Manage residents and administrators. The system prevents removing your own last admin access.</p></div>
</div>
<?php if ($msg): ?><div class="alert alert-success"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><?php echo e($err); ?></div><?php endif; ?>

<form class="card filter-bar" method="get">
    <input type="search" name="q" value="<?php echo e($q); ?>" placeholder="Search name or email…">
    <select name="role"><option value="">All roles</option>
        <option value="admin" <?php echo $role==='admin'?'selected':''; ?>>Admin</option>
        <option value="resident" <?php echo $role==='resident'?'selected':''; ?>>Resident</option>
    </select>
    <select name="status"><option value="">All statuses</option>
        <?php foreach (['active','inactive','pending'] as $s): ?><option value="<?php echo e($s); ?>" <?php echo $status===$s?'selected':''; ?>><?php echo e(ucfirst($s)); ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-sm btn-primary"><?php echo ms_icon('search'); ?> Filter</button>
    <a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('admin/users.php')); ?>">Reset</a>
</form>

<section class="card">
    <div class="card-head"><h3>Users (<?php echo count($users); ?>)</h3></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Barangay</th><th>Status</th><th>Registered</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><strong><?php echo e($u['full_name']); ?></strong><?php if ((int)$u['id']===$adminId): ?> <span class="chip sm">You</span><?php endif; ?></td>
                <td><?php echo e($u['email']); ?></td>
                <td><?php echo e(ucfirst($u['role'])); ?></td>
                <td><?php echo e($u['barangay_name'] ?? '—'); ?></td>
                <td><span class="badge <?php echo $u['status']==='active'?'avail-open':'avail-closed'; ?>"><?php echo e(ucfirst($u['status'])); ?></span></td>
                <td><?php echo e(fmt_date($u['created_at'])); ?></td>
                <td class="row-actions">
                    <form method="post" onsubmit="return confirm('Update this user?')" style="display:flex;gap:6px;flex-wrap:wrap">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="status">
                        <input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>">
                        <select name="status" onchange="this.form.submit()">
                            <?php foreach (['active','inactive','pending'] as $s): ?><option value="<?php echo e($s); ?>" <?php echo $u['status']===$s?'selected':''; ?>><?php echo e(ucfirst($s)); ?></option><?php endforeach; ?>
                        </select>
                    </form>
                    <form method="post" onsubmit="return confirm('Change role for this user?')" style="display:flex;gap:6px">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="role">
                        <input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>">
                        <select name="role" onchange="this.form.submit()">
                            <option value="resident" <?php echo $u['role']==='resident'?'selected':''; ?>>Resident</option>
                            <option value="admin" <?php echo $u['role']==='admin'?'selected':''; ?>>Admin</option>
                        </select>
                    </form>
                    <button class="btn btn-sm btn-ghost" onclick="openReset(<?php echo (int)$u['id']; ?>, '<?php echo e($u['email']); ?>')">Reset Pwd</button>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>

<div class="modal" id="resetModal">
  <div class="modal-card">
    <div class="modal-head"><h3>Reset User Password</h3><button class="icon-btn" onclick="closeModal('resetModal')"><?php echo ms_icon('x'); ?></button></div>
    <form method="post" action="<?php echo e(base_url('admin/users.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="reset_password">
        <input type="hidden" name="id" id="resetId">
        <p>Resetting password for: <strong id="resetEmail"></strong></p>
        <div class="field"><label>New password (min 8 chars)</label><input type="text" name="new_password" required minlength="8"></div>
        <div class="modal-foot"><button type="button" class="btn btn-ghost" onclick="closeModal('resetModal')">Cancel</button><button class="btn btn-primary"><?php echo ms_icon('lock'); ?> Reset</button></div>
    </form>
  </div>
</div>
<script>
function openReset(id,email){ document.getElementById('resetId').value=id; document.getElementById('resetEmail').textContent=email; openModal('resetModal'); }
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
