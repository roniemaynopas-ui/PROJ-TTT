<?php
/**
 * MatiSafe - Resident: Evacuation Centers.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_resident();

$centers = db()->query(
    "SELECT c.*, b.name AS barangay_name,
            (SELECT GROUP_CONCAT(am.name SEPARATOR ', ') FROM center_amenities ca
             JOIN amenities am ON am.id = ca.amenity_id WHERE ca.center_id = c.id) AS amenities
     FROM evacuation_centers c
     LEFT JOIN barangays b ON b.id = c.barangay_id
     ORDER BY FIELD(c.availability,'open','standby','full','closed'), c.name"
)->fetchAll();

$pageTitle = 'Evacuation Centers';
$activeNav = 'centers';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head-row">
    <div>
        <h2 class="page-title">Evacuation Centers</h2>
        <p class="muted">Available evacuation centers in Mati City. Occupancy is updated by administrators.</p>
    </div>
    <input type="search" class="search-input" id="centerSearch" placeholder="Search centers…" oninput="filterCenters()">
</div>

<div class="center-grid" id="centerGrid">
<?php foreach ($centers as $c):
    $av = availability_info($c['availability']);
    $cap = (int)$c['max_capacity']; $occ = (int)$c['current_occupancy'];
    $pct = $cap > 0 ? min(100, (int)round($occ / $cap * 100)) : 0;
    $amenArr = $c['amenities'] ? array_map('trim', explode(',', $c['amenities'])) : [];
?>
    <article class="card center-card" data-name="<?php echo e(strtolower($c['name'] . ' ' . ($c['barangay_name'] ?? '') . ' ' . ($c['address'] ?? ''))); ?>">
        <div class="card-head">
            <h3><?php echo e($c['name']); ?></h3>
            <span class="badge <?php echo e($av[1]); ?>"><?php echo e($av[0]); ?></span>
        </div>
        <p class="muted"><?php echo e($c['address']); ?></p>
        <p class="muted small">📍 <?php echo e($c['barangay_name'] ?? '—'); ?> · 📞 <?php echo e($c['contact_number'] ?: '—'); ?></p>

        <div class="occupancy">
            <div class="occupancy-bar"><span style="width:<?php echo $pct; ?>%"></span></div>
            <div class="occupancy-meta">
                <span>Occupancy <?php echo $occ; ?> / <?php echo $cap; ?></span>
                <span><?php echo $pct; ?>%</span>
            </div>
        </div>

        <?php if ($amenArr): ?>
        <div class="amen-chips">
            <?php foreach ($amenArr as $am): ?><span class="chip"><?php echo e($am); ?></span><?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="card-actions">
            <a class="btn btn-sm btn-primary" href="<?php echo e(base_url('resident/evacuation-route.php?center=' . (int)$c['id'])); ?>"><?php echo ms_icon('route'); ?> Get Route</a>
            <a class="btn btn-sm btn-ghost" href="<?php echo e(base_url('resident/disaster-map.php')); ?>">View on Map</a>
        </div>
    </article>
<?php endforeach; ?>
</div>

<script>
function filterCenters() {
    var q = document.getElementById('centerSearch').value.toLowerCase();
    document.querySelectorAll('#centerGrid .center-card').forEach(function(el){
        el.style.display = el.dataset.name.indexOf(q) > -1 ? '' : 'none';
    });
}
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
