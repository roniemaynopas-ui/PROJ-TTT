<?php
$pwaBaseUrl = base_url();
?>
<meta name="application-name" content="MatiSafe">
<meta name="theme-color" content="#0b2d50">
<meta name="application-base" content="<?php echo e($pwaBaseUrl); ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="MatiSafe">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<link rel="manifest" href="<?php echo e(base_url('manifest.webmanifest')); ?>">
<link rel="icon" type="image/png" sizes="192x192" href="<?php echo e(base_url('assets/images/pwa-192.png')); ?>">
<link rel="apple-touch-icon" sizes="180x180" href="<?php echo e(base_url('assets/images/pwa-180.png')); ?>">
