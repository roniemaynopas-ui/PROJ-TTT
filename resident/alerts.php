<?php
/**
 * MatiSafe - Resident: Disaster Alerts (auto-refreshing via JS).
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_resident();

$alerts = db()->query(
    "SELECT a.*, GROUP_CONCAT(b.name SEPARATOR ', ') AS barangays
     FROM alerts a
     LEFT JOIN alert_barangays ab ON ab.alert_id = a.id
     LEFT JOIN barangays b ON b.id = ab.barangay_id
     WHERE a.status = 'published'
       AND (a.expires_at IS NULL OR a.expires_at > NOW())
     GROUP BY a.id ORDER BY FIELD(a.severity,'emergency','warning','advisory','information'), a.published_at DESC"
)->fetchAll();

$pageTitle = 'Disaster Alerts';
$activeNav = 'alerts';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head-row">
    <div>
        <h2 class="page-title">Disaster Alerts</h2>
        <p class="muted">Active alerts published by the Mati City DRRMO. This page refreshes automatically.</p>
    </div>
    <div class="refresh-indicator" id="refreshInd">
        <span class="conn-dot"></span> <span id="refreshLabel">Live</span>
        <span class="muted small" id="lastRefresh"></span>
    </div>
</div>

<div class="alerts-list" id="alertsList">
    <?php if (!$alerts): ?>
        <div class="card empty-state"><p>No active emergency alerts at this time. Stay prepared.</p></div>
    <?php else: foreach ($alerts as $a): $si = severity_info($a['severity']); ?>
        <article class="alert-card sev-<?php echo e($a['severity']); ?>" id="alert-<?php echo (int) $a['id']; ?>">
            <div class="alert-card-head">
                <span class="badge <?php echo e($si[1]); ?>"><?php echo e($si[0]); ?></span>
                <span class="badge-sub"><?php echo e(alert_type_label($a['alert_type'])); ?></span>
                <span class="muted small"><?php echo e(fmt_date($a['published_at'])); ?></span>
            </div>
            <h3><?php echo e($a['title']); ?></h3>
            <p><?php echo e($a['description']); ?></p>
            <?php if ($a['affected_barangays_raw'] ?? $a['barangays']): ?>
            <p class="muted small"><strong>Affected barangays:</strong> <?php echo e($a['barangays'] ?: '—'); ?></p>
            <?php endif; ?>
            <?php if ($a['recommended_action']): ?>
            <p class="action-box"><strong>Recommended action:</strong> <?php echo e($a['recommended_action']); ?></p>
            <?php endif; ?>
            <p class="muted small">Source: <?php echo e($a['source'] ?: '—'); ?> · Issuing authority: <?php echo e($a['issuing_authority'] ?: '—'); ?> · Expires: <?php echo e(fmt_date($a['expires_at'])); ?></p>
        </article>
    <?php endforeach; endif; ?>
</div>

<script src="<?php echo e(base_url('assets/js/dashboard.js')); ?>"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
