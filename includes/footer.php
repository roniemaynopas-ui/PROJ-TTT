<?php
/**
 * MatiSafe - Shared layout footer.
 * Closes the dashboard shell and loads shared JavaScript.
 */
declare(strict_types=1);
$extraScripts = $extraScripts ?? '';
?>
        </main><!-- /content -->

        <footer class="app-footer">
            <span><?php echo e(setting('system_name', 'MatiSafe')); ?> &middot; <?php echo e(setting('system_location', 'Mati City, Davao Oriental, Philippines')); ?></span>
            <span class="footer-note">Map data &copy; OpenStreetMap contributors · Demonstration system for academic use.</span>
        </footer>
    </div><!-- /main-col -->
    <nav class="mobile-bottom-nav" aria-label="Mobile navigation">
        <?php if ($isAdminCtx): ?>
            <a class="<?php echo $activeNav === 'dashboard' ? 'active' : ''; ?>" href="<?php echo e(base_url('admin/dashboard.php')); ?>"><?php echo ms_icon('dashboard'); ?><span>Home</span></a>
            <a class="<?php echo $activeNav === 'alerts' ? 'active' : ''; ?>" href="<?php echo e(base_url('admin/alerts.php')); ?>"><?php echo ms_icon('alert'); ?><span>Alerts</span></a>
            <a class="<?php echo $activeNav === 'centers' ? 'active' : ''; ?>" href="<?php echo e(base_url('admin/centers.php')); ?>"><?php echo ms_icon('center'); ?><span>Centers</span></a>
            <a class="<?php echo $activeNav === 'hazards' ? 'active' : ''; ?>" href="<?php echo e(base_url('admin/hazard-map.php')); ?>"><?php echo ms_icon('hazard'); ?><span>Hazards</span></a>
            <a class="<?php echo $activeNav === 'incidents' ? 'active' : ''; ?>" href="<?php echo e(base_url('admin/incidents.php')); ?>"><?php echo ms_icon('report'); ?><span>Reports</span></a>
        <?php else: ?>
            <a class="<?php echo $activeNav === 'dashboard' ? 'active' : ''; ?>" href="<?php echo e(base_url('resident/dashboard.php')); ?>"><?php echo ms_icon('dashboard'); ?><span>Home</span></a>
            <a class="<?php echo $activeNav === 'map' ? 'active' : ''; ?>" href="<?php echo e(base_url('resident/disaster-map.php')); ?>"><?php echo ms_icon('map'); ?><span>Map</span></a>
            <a class="<?php echo $activeNav === 'alerts' ? 'active' : ''; ?>" href="<?php echo e(base_url('resident/alerts.php')); ?>"><?php echo ms_icon('alert'); ?><span>Alerts</span></a>
            <a class="<?php echo $activeNav === 'centers' ? 'active' : ''; ?>" href="<?php echo e(base_url('resident/evacuation-centers.php')); ?>"><?php echo ms_icon('center'); ?><span>Centers</span></a>
            <a class="mobile-emergency-link" href="tel:911"><?php echo ms_icon('phone'); ?><span>Call 911</span></a>
        <?php endif; ?>
    </nav>
</div><!-- /app -->

<script>
    window.MATISAFE = {
        baseUrl: <?php echo json_encode(base_url()); ?>,
        csrf:    <?php echo json_encode(csrf_token()); ?>,
        role:    <?php echo json_encode($_SESSION['role'] ?? ''); ?>,
        userId:  <?php echo json_encode($_SESSION['user_id'] ?? 0); ?>,
        lang:    localStorage.getItem('matisafe_lang') || 'en'
    };
</script>
<script src="<?php echo e(base_url('assets/js/main.js')); ?>"></script>
<script src="<?php echo e(base_url('assets/js/offline.js')); ?>"></script>
<script src="<?php echo e(base_url('assets/js/pwa.js')); ?>"></script>
<script src="<?php echo e(base_url('assets/js/push.js')); ?>"></script>
<?php echo $extraScripts; ?>
</body>
</html>
