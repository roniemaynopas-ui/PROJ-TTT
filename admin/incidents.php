<?php
/**
 * MatiSafe - Admin: Incident report management.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_admin();

$adminId = (int) $_SESSION['user_id'];
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) { $err = 'Security token expired.'; }
    else {
        $action = $_POST['action'] ?? '';
        if ($action === 'update_status') {
            $id    = (int) ($_POST['id'] ?? 0);
            $nstat = trim($_POST['status'] ?? '');
            $rem   = trim($_POST['remarks'] ?? '');
            $allowed = ['submitted','under_review','verified','responding','resolved','rejected'];
            if (!in_array($nstat, $allowed, true)) { $err = 'Invalid status.'; }
            else {
                $cur = db()->prepare('SELECT status, title FROM incident_reports WHERE id=?'); $cur->execute([$id]);
                $row = $cur->fetch();
                if (!$row) { $err = 'Report not found.'; }
                else {
                    db()->prepare('UPDATE incident_reports SET status=?, admin_remarks=? WHERE id=?')
                        ->execute([$nstat, $rem ?: null, $id]);
                    db()->prepare('INSERT INTO incident_status_history (incident_id, old_status, new_status, remarks, changed_by) VALUES (?,?,?,?,?)')
                        ->execute([$id, $row['status'], $nstat, $rem ?: null, $adminId]);
                    log_audit('INCIDENT_STATUS','incidents','Updated incident #'.$id.' to '.$nstat);
                    $msg = 'Report #'.$id.' updated to '.incident_status_label($nstat).'.';
                }
            }
        }
    }
}

// Filters
$fType   = $_GET['type'] ?? '';
$fBgy    = $_GET['barangay'] ?? '';
$fStat   = $_GET['status'] ?? '';
$fDate   = $_GET['date'] ?? '';
$q       = trim($_GET['q'] ?? '');

$sql = "SELECT r.*, b.name AS barangay_name, u.full_name AS reporter, u.email AS reporter_email
        FROM incident_reports r
        LEFT JOIN barangays b ON b.id=r.barangay_id
        LEFT JOIN users u ON u.id=r.user_id";
$where=[]; $params=[];
if ($fType!==''){ $where[]='r.incident_type=?'; $params[]=$fType; }
if ($fBgy!==''){ $where[]='r.barangay_id=?'; $params[]=(int)$fBgy; }
if ($fStat!==''){ $where[]='r.status=?'; $params[]=$fStat; }
if ($fDate!==''){ $where[]='DATE(r.incident_datetime)=?'; $params[]=$fDate; }
if ($q!==''){ $where[]='(r.title LIKE ? OR r.description LIKE ? OR u.full_name LIKE ?)'; $params[]="%$q%"; $params[]="%$q%"; $params[]="%$q%"; }
if ($where) $sql .= ' WHERE '.implode(' AND ',$where);
$sql .= ' ORDER BY r.created_at DESC';
$st = db()->prepare($sql); $st->execute($params);
$reports = $st->fetchAll();

$barangays = barangays_list();

// Detail
$detail = null; $history = null;
$did = (int) ($_GET['id'] ?? 0);
if ($did) {
    $ds = db()->prepare("SELECT r.*, b.name AS barangay_name, u.full_name AS reporter, u.email AS reporter_email, u.phone AS reporter_phone
                         FROM incident_reports r LEFT JOIN barangays b ON b.id=r.barangay_id LEFT JOIN users u ON u.id=r.user_id WHERE r.id=?");
    $ds->execute([$did]); $detail = $ds->fetch();
    if ($detail) {
        $hs = db()->prepare("SELECT h.*, u.full_name AS changed_by_name FROM incident_status_history h LEFT JOIN users u ON u.id=h.changed_by WHERE h.incident_id=? ORDER BY h.created_at");
        $hs->execute([$did]); $history = $hs->fetchAll();
    }
}

$pageTitle = 'Incident Reports';
$activeNav = 'incidents';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head-row">
    <div><h2 class="page-title">Incident Reports</h2><p class="muted">Review, verify, and update the status of resident-submitted reports.</p></div>
</div>

<?php if ($msg): ?><div class="alert alert-success"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><?php echo e($err); ?></div><?php endif; ?>

<form class="card filter-bar" method="get">
    <input type="search" name="q" value="<?php echo e($q); ?>" placeholder="Search title/description/reporter…">
    <select name="type">
        <option value="">All types</option>
        <?php foreach (['flooding','fallen_tree','blocked_road','landslide','fire','building_damage','other'] as $s): ?>
        <option value="<?php echo e($s); ?>" <?php echo $fType===$s?'selected':''; ?>><?php echo e(incident_type_label($s)); ?></option>
        <?php endforeach; ?>
    </select>
    <select name="barangay">
        <option value="">All barangays</option>
        <?php foreach ($barangays as $b): ?>
        <option value="<?php echo (int)$b['id']; ?>" <?php echo (string)$fBgy===(string)$b['id']?'selected':''; ?>><?php echo e($b['name']); ?></option>
        <?php endforeach; ?>
    </select>
    <select name="status">
        <option value="">All statuses</option>
        <?php foreach (['submitted','under_review','verified','responding','resolved','rejected'] as $s): ?>
        <option value="<?php echo e($s); ?>" <?php echo $fStat===$s?'selected':''; ?>><?php echo incident_status_label($s); ?></option>
        <?php endforeach; ?>
    </select>
    <input type="date" name="date" value="<?php echo e($fDate); ?>">
    <button class="btn btn-sm btn-primary"><?php echo ms_icon('search'); ?> Filter</button>
    <a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('admin/incidents.php')); ?>">Reset</a>
</form>

<?php if ($detail && $history): $si = incident_status_info($detail['status']); ?>
<section class="card detail-card">
    <div class="card-head">
        <h3><?php echo e($detail['title']); ?></h3>
        <span class="badge <?php echo e($si[1]); ?>"><?php echo e($si[0]); ?></span>
    </div>
    <div class="grid-2">
        <div>
            <p><strong>Reference:</strong> <code><?php echo e($detail['client_ref'] ?: ('#'.$detail['id'])); ?></code></p>
            <p><strong>Type:</strong> <?php echo e(incident_type_label($detail['incident_type'])); ?></p>
            <p><strong>Reporter:</strong> <?php echo e($detail['reporter'] ?? 'Anonymous'); ?> (<?php echo e($detail['reporter_email'] ?? '—'); ?> · <?php echo e($detail['reporter_phone'] ?? '—'); ?>)</p>
            <p><strong>Barangay:</strong> <?php echo e($detail['barangay_name'] ?? '—'); ?></p>
            <p><strong>Specific location:</strong> <?php echo e($detail['specific_location'] ?: '—'); ?></p>
            <p><strong>When:</strong> <?php echo e(fmt_date($detail['incident_datetime'])); ?></p>
            <?php if ($detail['latitude']): ?><p><strong>GPS:</strong> <?php echo e($detail['latitude']); ?>, <?php echo e($detail['longitude']); ?>
                <a class="btn btn-sm btn-ghost" target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat=<?php echo e($detail['latitude']); ?>&mlon=<?php echo e($detail['longitude']); ?>&zoom=17">Open in OSM</a></p><?php endif; ?>
            <p><?php echo e($detail['description']); ?></p>
            <?php if ($detail['photo_path']): ?><p><a href="<?php echo e(base_url($detail['photo_path'])); ?>" target="_blank"><img class="incident-photo" src="<?php echo e(base_url($detail['photo_path'])); ?>" alt="Incident photo"></a></p><?php endif; ?>
        </div>
        <div>
            <form method="post" action="<?php echo e(base_url('admin/incidents.php?id='.(int)$detail['id'])); ?>">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="id" value="<?php echo (int)$detail['id']; ?>">
                <div class="field"><label>Update status</label>
                    <select name="status">
                        <?php foreach (['submitted','under_review','verified','responding','resolved','rejected'] as $s): ?>
                        <option value="<?php echo e($s); ?>" <?php echo $detail['status']===$s?'selected':''; ?>><?php echo incident_status_label($s); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field"><label>Remarks (visible to resident)</label>
                    <textarea name="remarks" rows="3" placeholder="e.g. Team dispatched to site…"><?php echo e($detail['admin_remarks'] ?? ''); ?></textarea>
                </div>
                <button class="btn btn-primary"><?php echo ms_icon('check'); ?> Save Update</button>
            </form>
            <h4>Status History</h4>
            <ol class="timeline">
                <?php foreach ($history as $h): $hi = incident_status_info($h['new_status']); ?>
                <li><span class="badge <?php echo e($hi[1]); ?>"><?php echo e($hi[0]); ?></span>
                    <span class="muted small"><?php echo e(fmt_date($h['created_at'])); ?> · <?php echo e($h['changed_by_name'] ?? 'System'); ?></span>
                    <?php if ($h['remarks']): ?><p class="muted small"><?php echo e($h['remarks']); ?></p><?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ol>
        </div>
    </div>
    <a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('admin/incidents.php')); ?>">← Back to list</a>
</section>
<?php endif; ?>

<section class="card">
    <div class="card-head"><h3>Reports (<?php echo count($reports); ?>)</h3></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Ref</th><th>Title</th><th>Type</th><th>Reporter</th><th>Barangay</th><th>Status</th><th>Received</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($reports as $r): $si = incident_status_info($r['status']); ?>
            <tr>
                <td><code><?php echo e($r['client_ref'] ?: ('#'.$r['id'])); ?></code></td>
                <td><?php echo e($r['title']); ?></td>
                <td><?php echo e(incident_type_label($r['incident_type'])); ?></td>
                <td><?php echo e($r['reporter'] ?? '—'); ?></td>
                <td><?php echo e($r['barangay_name'] ?? '—'); ?></td>
                <td><span class="badge <?php echo e($si[1]); ?>"><?php echo e($si[0]); ?></span></td>
                <td><?php echo e(time_ago($r['created_at'])); ?></td>
                <td><a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('admin/incidents.php?id='.(int)$r['id'])); ?>">Open</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
