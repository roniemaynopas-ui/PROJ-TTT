<?php
/**
 * MatiSafe - Resident: My Reports (list + detail view with status history).
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_resident();

$userId = (int) $_SESSION['user_id'];
$reports = db()->prepare(
    "SELECT r.*, b.name AS barangay_name
     FROM incident_reports r
     LEFT JOIN barangays b ON b.id = r.barangay_id
     WHERE r.user_id = ? ORDER BY r.created_at DESC"
);
$reports->execute([$userId]);
$reports = $reports->fetchAll();

// Optional detail view
$detail = null; $history = null;
$detailId = (int) ($_GET['id'] ?? 0);
if ($detailId) {
    $ds = db()->prepare(
        "SELECT r.*, b.name AS barangay_name
         FROM incident_reports r LEFT JOIN barangays b ON b.id = r.barangay_id
         WHERE r.id = ? AND r.user_id = ?"
    );
    $ds->execute([$detailId, $userId]);
    $detail = $ds->fetch();
    if ($detail) {
        $hs = db()->prepare(
            "SELECT h.*, u.full_name AS changed_by_name
             FROM incident_status_history h LEFT JOIN users u ON u.id = h.changed_by
             WHERE h.incident_id = ? ORDER BY h.created_at"
        );
        $hs->execute([$detailId]);
        $history = $hs->fetchAll();
    }
}

$pageTitle = 'My Reports';
$activeNav = 'myreports';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head-row">
    <div>
        <h2 class="page-title">My Incident Reports</h2>
        <p class="muted">Track the status and history of reports you have submitted.</p>
    </div>
    <a class="btn btn-primary" href="<?php echo e(base_url('resident/report-incident.php')); ?>"><?php echo ms_icon('plus'); ?> New Report</a>
</div>

<div id="pendingNotice" style="display:none"></div>

<?php if ($detail && $history): $si = incident_status_info($detail['status']); ?>
<section class="card detail-card">
    <div class="card-head">
        <h3><?php echo e($detail['title']); ?></h3>
        <span class="badge <?php echo e($si[1]); ?>"><?php echo e($si[0]); ?></span>
    </div>
    <p><strong>Type:</strong> <?php echo e(incident_type_label($detail['incident_type'])); ?> · <strong>Barangay:</strong> <?php echo e($detail['barangay_name'] ?? '—'); ?></p>
    <p><strong>Specific location:</strong> <?php echo e($detail['specific_location'] ?: '—'); ?></p>
    <p><strong>When:</strong> <?php echo e(fmt_date($detail['incident_datetime'])); ?></p>
    <p><?php echo e($detail['description']); ?></p>
    <?php if ($detail['photo_path']): ?>
        <p><img class="incident-photo" src="<?php echo e(base_url($detail['photo_path'])); ?>" alt="Incident photo"></p>
    <?php endif; ?>
    <?php if ($detail['admin_remarks']): ?>
        <div class="action-box"><strong>Admin remarks:</strong> <?php echo e($detail['admin_remarks']); ?></div>
    <?php endif; ?>

    <h4>Status History</h4>
    <ol class="timeline">
        <?php foreach ($history as $h):
            $hi = incident_status_info($h['new_status']); ?>
        <li>
            <span class="badge <?php echo e($hi[1]); ?>"><?php echo e($hi[0]); ?></span>
            <span class="muted small"><?php echo e(fmt_date($h['created_at'])); ?> · <?php echo e($h['changed_by_name'] ?? 'System'); ?></span>
            <?php if ($h['remarks']): ?><p class="muted small"><?php echo e($h['remarks']); ?></p><?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ol>
    <a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('resident/my-reports.php')); ?>">← Back to list</a>
</section>
<?php endif; ?>

<section class="card">
    <div class="card-head"><h3>All My Reports</h3></div>
    <?php if (!$reports): ?>
        <p class="muted">You have not submitted any incident reports yet.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table class="table">
        <thead><tr><th>Reference</th><th>Title</th><th>Type</th><th>Submitted</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($reports as $r): $si = incident_status_info($r['status']); ?>
            <tr>
                <td><code><?php echo e($r['client_ref'] ?: ('#' . $r['id'])); ?></code></td>
                <td><?php echo e($r['title']); ?></td>
                <td><?php echo e(incident_type_label($r['incident_type'])); ?></td>
                <td><?php echo e(time_ago($r['created_at'])); ?></td>
                <td><span class="badge <?php echo e($si[1]); ?>"><?php echo e($si[0]); ?></span></td>
                <td><a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('resident/my-reports.php?id=' . (int)$r['id'])); ?>">View</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
