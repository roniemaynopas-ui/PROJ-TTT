<?php
/**
 * MatiSafe - Admin dashboard.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_admin();

// ---- Statistics (all driven by the database) ----
$stats = [
    'active_alerts'  => (int) db()->query("SELECT COUNT(*) FROM alerts WHERE status='published' AND (expires_at IS NULL OR expires_at > NOW())")->fetchColumn(),
    'open_centers'   => (int) db()->query("SELECT COUNT(*) FROM evacuation_centers WHERE availability='open'")->fetchColumn(),
    'total_centers'  => (int) db()->query("SELECT COUNT(*) FROM evacuation_centers")->fetchColumn(),
    'total_incidents'=> (int) db()->query("SELECT COUNT(*) FROM incident_reports")->fetchColumn(),
    'pending_incidents' => (int) db()->query("SELECT COUNT(*) FROM incident_reports WHERE status IN ('submitted','under_review')")->fetchColumn(),
    'residents'      => (int) db()->query("SELECT COUNT(*) FROM users WHERE role='resident'")->fetchColumn(),
    'active_hotlines'=> (int) db()->query("SELECT COUNT(*) FROM hotlines WHERE status='active'")->fetchColumn(),
    'active_hazards' => (int) db()->query("SELECT COUNT(*) FROM hazard_zones WHERE status='active'")->fetchColumn(),
];

$recentIncidents = db()->query(
    "SELECT r.*, b.name AS barangay_name, u.full_name AS reporter
     FROM incident_reports r
     LEFT JOIN barangays b ON b.id = r.barangay_id
     LEFT JOIN users u ON u.id = r.user_id
     ORDER BY r.created_at DESC LIMIT 8"
)->fetchAll();

$recentAlerts = db()->query(
    "SELECT a.*, GROUP_CONCAT(b.name SEPARATOR ', ') AS barangays
     FROM alerts a LEFT JOIN alert_barangays ab ON ab.alert_id=a.id
     LEFT JOIN barangays b ON b.id=ab.barangay_id
     GROUP BY a.id ORDER BY a.created_at DESC LIMIT 6"
)->fetchAll();

$occupancy = db()->query(
    "SELECT c.*, b.name AS barangay_name,
            (c.max_capacity - c.current_occupancy) AS free_spaces
     FROM evacuation_centers c LEFT JOIN barangays b ON b.id=c.barangay_id
     ORDER BY c.availability, c.name"
)->fetchAll();

$recentActivity = db()->query(
    "SELECT * FROM audit_logs ORDER BY created_at DESC LIMIT 10"
)->fetchAll();

$pageTitle = 'Admin Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>

<div class="welcome-banner admin">
    <div class="welcome-text">
        <h2>Administrator Dashboard</h2>
        <p>Manage alerts, evacuation centers, incidents, hazards, and users for <?php echo e(setting('system_location')); ?>.</p>
    </div>
    <div class="welcome-status"><span class="conn-dot"></span> System Online</div>
</div>

<div class="stat-grid">
    <div class="stat-card stat-red"><div class="stat-icon"><?php echo ms_icon('alert'); ?></div>
        <div class="stat-meta"><span class="stat-num"><?php echo $stats['active_alerts']; ?></span><span class="stat-label">Active Alerts</span></div></div>
    <div class="stat-card stat-green"><div class="stat-icon"><?php echo ms_icon('center'); ?></div>
        <div class="stat-meta"><span class="stat-num"><?php echo $stats['open_centers']; ?> / <?php echo $stats['total_centers']; ?></span><span class="stat-label">Open / Total Centers</span></div></div>
    <div class="stat-card stat-orange"><div class="stat-icon"><?php echo ms_icon('report'); ?></div>
        <div class="stat-meta"><span class="stat-num"><?php echo $stats['pending_incidents']; ?></span><span class="stat-label">Pending Incidents</span></div></div>
    <div class="stat-card stat-blue"><div class="stat-icon"><?php echo ms_icon('report'); ?></div>
        <div class="stat-meta"><span class="stat-num"><?php echo $stats['total_incidents']; ?></span><span class="stat-label">Total Incidents</span></div></div>
    <div class="stat-card stat-purple"><div class="stat-icon"><?php echo ms_icon('users'); ?></div>
        <div class="stat-meta"><span class="stat-num"><?php echo $stats['residents']; ?></span><span class="stat-label">Registered Residents</span></div></div>
    <div class="stat-card stat-teal"><div class="stat-icon"><?php echo ms_icon('hazard'); ?></div>
        <div class="stat-meta"><span class="stat-num"><?php echo $stats['active_hazards']; ?></span><span class="stat-label">Active Hazard Zones</span></div></div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-head"><h3>Recent Incident Reports</h3>
            <a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('admin/incidents.php')); ?>">View all</a></div>
        <div class="table-wrap"><table class="table compact">
            <thead><tr><th>Title</th><th>Reporter</th><th>Status</th><th>Received</th></tr></thead>
            <tbody>
            <?php foreach ($recentIncidents as $r): $si = incident_status_info($r['status']); ?>
                <tr>
                    <td><a href="<?php echo e(base_url('admin/incidents.php?id=' . (int)$r['id'])); ?>"><?php echo e($r['title']); ?></a></td>
                    <td><?php echo e($r['reporter'] ?? 'Anonymous'); ?></td>
                    <td><span class="badge <?php echo e($si[1]); ?>"><?php echo e($si[0]); ?></span></td>
                    <td><?php echo e(time_ago($r['created_at'])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>

    <section class="card">
        <div class="card-head"><h3>Recent Alerts</h3>
            <a class="btn btn-sm btn-primary" href="<?php echo e(base_url('admin/alerts.php')); ?>">Manage</a></div>
        <div class="table-wrap"><table class="table compact">
            <thead><tr><th>Title</th><th>Severity</th><th>Status</th><th>Published</th></tr></thead>
            <tbody>
            <?php foreach ($recentAlerts as $a): $si = severity_info($a['severity']); ?>
                <tr>
                    <td><a href="<?php echo e(base_url('admin/alerts.php?id=' . (int)$a['id'])); ?>"><?php echo e($a['title']); ?></a></td>
                    <td><span class="badge <?php echo e($si[1]); ?>"><?php echo e($si[0]); ?></span></td>
                    <td><?php echo e(ucfirst($a['status'])); ?></td>
                    <td><?php echo e(time_ago($a['published_at'])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
</div>

<section class="card">
    <div class="card-head"><h3>Evacuation Center Occupancy</h3>
        <a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('admin/centers.php')); ?>">Manage</a></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Center</th><th>Barangay</th><th>Occupancy</th><th>Capacity</th><th>Free</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($occupancy as $c): $av = availability_info($c['availability']);
            $cap=(int)$c['max_capacity']; $occ=(int)$c['current_occupancy'];
            $pct = $cap>0 ? min(100, (int)round($occ/$cap*100)) : 0; ?>
            <tr>
                <td><?php echo e($c['name']); ?></td>
                <td><?php echo e($c['barangay_name'] ?? '—'); ?></td>
                <td>
                    <div class="occupancy-bar sm"><span style="width:<?php echo $pct; ?>%"></span></div>
                    <span class="muted small"><?php echo $occ; ?>/<?php echo $cap; ?> (<?php echo $pct; ?>%)</span>
                </td>
                <td><?php echo $cap; ?></td>
                <td><?php echo (int)$c['free_spaces']; ?></td>
                <td><span class="badge <?php echo e($av[1]); ?>"><?php echo e($av[0]); ?></span></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>

<section class="card">
    <div class="card-head"><h3>Recent Administrative Activity</h3>
        <a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('admin/audit-logs.php')); ?>">All logs</a></div>
    <div class="table-wrap"><table class="table compact">
        <thead><tr><th>Action</th><th>Module</th><th>Description</th><th>User</th><th>When</th></tr></thead>
        <tbody>
        <?php foreach ($recentActivity as $l): ?>
            <tr>
                <td><code><?php echo e($l['action']); ?></code></td>
                <td><?php echo e($l['module']); ?></td>
                <td><?php echo e($l['description']); ?></td>
                <td><?php echo e($l['user_name'] ?? '—'); ?></td>
                <td><?php echo e(time_ago($l['created_at'])); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
