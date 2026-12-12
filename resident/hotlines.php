<?php
/**
 * MatiSafe - Resident: Emergency Hotlines.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_resident();

$hotlines = db()->query("SELECT * FROM hotlines WHERE status = 'active' ORDER BY id")->fetchAll();

$pageTitle = 'Emergency Hotlines';
$activeNav = 'hotlines';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head-row">
    <div>
        <h2 class="page-title">Emergency Hotlines</h2>
        <p class="muted">Call the appropriate agency in an emergency. Numbers are maintained by the Mati City DRRMO.</p>
    </div>
</div>

<div class="hotline-grid">
<?php foreach ($hotlines as $h): ?>
    <article class="card hotline-card">
        <div class="hotline-icon"><?php echo ms_icon('phone'); ?></div>
        <h3><?php echo e($h['department_name']); ?></h3>
        <p class="hotline-number"><?php echo e($h['phone']); ?></p>
        <p class="muted small"><?php echo e($h['description']); ?></p>
        <?php if ($h['category']): ?><span class="chip"><?php echo e($h['category']); ?></span><?php endif; ?>
        <a class="btn btn-primary btn-block" href="tel:<?php echo e(preg_replace('/\s+/', '', $h['phone'])); ?>">
            <?php echo ms_icon('phone'); ?> Call Now
        </a>
    </article>
<?php endforeach; ?>
</div>

<div class="card note-card">
    <h4>When calling, be ready to provide:</h4>
    <ul class="bullet">
        <li>Your name and current exact location (street, landmark, barangay).</li>
        <li>The nature of the emergency and number of people affected.</li>
        <li>Whether anyone is injured or trapped.</li>
        <li>A callback number in case the call drops.</li>
    </ul>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
