<?php
/**
 * MatiSafe - Admin: Audit logs.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_admin();

$q = trim($_GET['q'] ?? '');
$module = $_GET['module'] ?? '';
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';

$sql = "SELECT * FROM audit_logs";
$where=[]; $params=[];
if ($q!==''){ $where[]='(action LIKE ? OR description LIKE ? OR user_name LIKE ?)'; $params[]="%$q%"; $params[]="%$q%"; $params[]="%$q%"; }
if ($module!==''){ $where[]='module=?'; $params[]=$module; }
if ($from!==''){ $where[]='DATE(created_at)>=?'; $params[]=$from; }
if ($to!==''){ $where[]='DATE(created_at)<=?'; $params[]=$to; }
if ($where) $sql .= ' WHERE '.implode(' AND ',$where);
$sql .= ' ORDER BY created_at DESC LIMIT 500';
$st=db()->prepare($sql); $st->execute($params);
$logs=$st->fetchAll();

$modules = db()->query("SELECT DISTINCT module FROM audit_logs ORDER BY module")->fetchAll(PDO::FETCH_COLUMN);

$pageTitle='Audit Logs'; $activeNav='audit';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head-row"><div><h2 class="page-title">Audit Logs</h2><p class="muted">Administrative activity log. Shows the user, action, module, and time of every change.</p></div></div>

<form class="card filter-bar" method="get">
    <input type="search" name="q" value="<?php echo e($q); ?>" placeholder="Search action/description/user…">
    <select name="module"><option value="">All modules</option>
        <?php foreach ($modules as $m): ?><option value="<?php echo e($m); ?>" <?php echo $module===$m?'selected':''; ?>><?php echo e($m); ?></option><?php endforeach; ?>
    </select>
    <input type="date" name="from" value="<?php echo e($from); ?>">
    <input type="date" name="to" value="<?php echo e($to); ?>">
    <button class="btn btn-sm btn-primary"><?php echo ms_icon('search'); ?> Filter</button>
    <a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('admin/audit-logs.php')); ?>">Reset</a>
</form>

<section class="card">
    <div class="card-head"><h3>Activity (<?php echo count($logs); ?> shown, max 500)</h3></div>
    <div class="table-wrap"><table class="table compact">
        <thead><tr><th>When</th><th>User</th><th>Action</th><th>Module</th><th>Description</th><th>IP</th></tr></thead>
        <tbody>
        <?php foreach ($logs as $l): ?>
            <tr>
                <td><?php echo e(fmt_date($l['created_at'])); ?></td>
                <td><?php echo e($l['user_name'] ?? '—'); ?></td>
                <td><code><?php echo e($l['action']); ?></code></td>
                <td><?php echo e($l['module'] ?? '—'); ?></td>
                <td><?php echo e($l['description']); ?></td>
                <td class="muted small"><?php echo e($l['ip_address'] ?? '—'); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
