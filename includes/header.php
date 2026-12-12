<?php
/**
 * MatiSafe - Shared layout header.
 *
 * Before including this file, a page should set:
 *   $pageTitle  : string   - text for the <title> and topbar heading
 *   $activeNav  : string   - sidebar key to highlight
 *   $extraHead  : string   - (optional) extra <head> markup (e.g. Leaflet CSS)
 *   $fullWidth  : bool     - (optional) widen the content area (map pages)
 *
 * The header auto-detects the user role and renders the matching sidebar.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/admin_auth.php';

$pageTitle = $pageTitle ?? 'MatiSafe';
$activeNav = $activeNav ?? '';
$extraHead = $extraHead ?? '';
$fullWidth = !empty($fullWidth);

$sysName     = setting('system_name', 'MatiSafe');
$sysTagline  = setting('system_tagline', 'Be Prepared. Stay Safe. MatiSafe.');
$sysLocation = setting('system_location', 'Mati City, Davao Oriental, Philippines');
$isAdminCtx  = is_admin();
$ctxClass    = $isAdminCtx ? 'admin-app' : 'resident-app';
$homeUrl     = $isAdminCtx ? base_url('admin/dashboard.php') : base_url('resident/dashboard.php');
$logoUrl     = base_url('assets/images/matisafe-emblem-circle.png');
$_logoSetting = setting('logo_url', '');
if ($_logoSetting !== '') {
    $_logoFs = __DIR__ . '/../' . ltrim($_logoSetting, '/');
    if (is_file($_logoFs)) { $logoUrl = base_url($_logoSetting); }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require __DIR__ . '/pwa-head.php'; ?>
    <meta name="description" content="<?php echo e($sysName); ?> - Disaster Education and Emergency Response System for <?php echo e($sysLocation); ?>">
    <title><?php echo e($pageTitle); ?> · <?php echo e($sysName); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Libre+Baskerville:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo e(base_url('assets/css/style.css')); ?>?v=20261211-controls">
    <?php if ($isAdminCtx): ?>
    <link rel="stylesheet" href="<?php echo e(base_url('assets/css/admin.css')); ?>?v=20261211-controls">
    <?php else: ?>
    <link rel="stylesheet" href="<?php echo e(base_url('assets/css/resident.css')); ?>">
    <?php endif; ?>
    <?php echo $extraHead; ?>
</head>
<body class="<?php echo e($ctxClass); ?>">

<div class="app" id="app">
    <!-- Mobile sidebar backdrop -->
    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="MatiSafe.closeSidebar()"></div>

    <!-- ===== Sidebar ===== -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <a href="<?php echo e($homeUrl); ?>" class="brand-link">
                <?php if ($logoUrl !== ''): ?>
                <img class="brand-logo" src="<?php echo e($logoUrl); ?>" alt="<?php echo e($sysName); ?> logo">
                <?php else: ?>
                <span class="brand-mark">MS</span>
                <?php endif; ?>
                <span class="brand-text">
                    <strong><?php echo e($sysName); ?></strong>
                    <small><?php echo e($sysTagline); ?></small>
                </span>
            </a>
        </div>

        <nav class="sidebar-nav" aria-label="Primary">
            <?php render_sidebar($activeNav, $isAdminCtx); ?>
        </nav>

        <div class="sidebar-footer">
            <div class="conn-status" id="connStatus" data-online="1">
                <span class="conn-dot"></span>
                <span class="conn-label">Online</span>
            </div>
            <a class="logout-link" href="<?php echo e(base_url('logout.php')); ?>">
                <?php echo ms_icon('logout'); ?> Logout
            </a>
        </div>
    </aside>

    <!-- ===== Main column ===== -->
    <div class="main-col">
        <header class="topbar">
            <button class="icon-btn menu-toggle" id="menuToggle" aria-label="Toggle menu" onclick="MatiSafe.toggleSidebar()">
                <?php echo ms_icon('menu'); ?>
            </button>

            <div class="topbar-title">
                <h1><?php echo e($pageTitle); ?></h1>
                <p><?php echo e($sysLocation); ?></p>
            </div>

            <div class="topbar-actions">
                <!-- Language selector -->
                <div class="lang-select">
                    <button class="icon-btn" id="langBtn" aria-haspopup="true" aria-expanded="false" onclick="MatiSafe.toggleLang(this)">
                        <?php echo ms_icon('globe'); ?> <span id="langLabel">EN</span>
                    </button>
                    <ul class="lang-menu" id="langMenu" role="menu">
                        <li role="menuitem" onclick="MatiSafe.setLang('en')">English (EN)</li>
                        <li role="menuitem" onclick="MatiSafe.setLang('fil')">Filipino (FIL)</li>
                    </ul>
                </div>

                <!-- Profile -->
                <div class="profile-menu">
                    <button class="profile-btn" id="profileBtn" aria-haspopup="true" aria-expanded="false" onclick="MatiSafe.toggleProfile(this)">
                        <span class="avatar"><?php echo e(strtoupper(substr($_SESSION['full_name'] ?? 'U', 0, 1))); ?></span>
                        <span class="profile-meta">
                            <strong><?php echo e($_SESSION['full_name'] ?? 'Guest'); ?></strong>
                            <small><?php echo e(ucfirst($_SESSION['role'] ?? 'guest')); ?></small>
                        </span>
                    </button>
                    <ul class="profile-dropdown" id="profileDropdown" role="menu">
                        <li role="menuitem">
                            <a href="<?php echo e($isAdminCtx ? base_url('admin/settings.php') : base_url('resident/profile.php')); ?>">
                                <?php echo ms_icon('user'); ?> Profile
                            </a>
                        </li>
                        <li role="menuitem">
                            <a href="<?php echo e($isAdminCtx ? base_url('admin/settings.php') : base_url('resident/profile.php')); ?>#password">
                                <?php echo ms_icon('lock'); ?> Change Password
                            </a>
                        </li>
                        <li role="separator"></li>
                        <li role="menuitem">
                            <a href="<?php echo e(base_url('logout.php')); ?>"><?php echo ms_icon('logout'); ?> Logout</a>
                        </li>
                    </ul>
                </div>
                <?php require __DIR__ . '/pwa-controls.php'; ?>
            </div>
        </header>

        <main class="content<?php echo $fullWidth ? ' content-wide' : ''; ?>" id="content">
        <div class="offline-banner" id="offlineNotice" role="status" aria-live="polite" hidden>
            <strong>OFFLINE MODE</strong>
            Cached contacts and center details may be outdated. Live alerts, incident updates, routes, and maps require an internet connection.
            <span id="offlineDataTime"></span>
        </div>

        <?php
        /** Render an inline SVG icon by name. Native SVG (no external library). */
        function ms_icon(string $name): string
        {
            $p = [
                'menu'    => '<path d="M3 6h18M3 12h18M3 18h18"/>',
                'dashboard'=> '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
                'map'     => '<path d="M9 4 3 6v14l6-2 6 2 6-2V4l-6 2-6-2Z"/><path d="M9 4v14M15 6v14"/>',
                'center'  => '<path d="M12 21s-6-5.7-6-10a6 6 0 1 1 12 0c0 4.3-6 10-6 10Z"/><circle cx="12" cy="11" r="2.2"/>',
                'route'   => '<circle cx="6" cy="18" r="2.5"/><circle cx="18" cy="6" r="2.5"/><path d="M8.5 18H14a3 3 0 0 0 0-6H10a3 3 0 0 1 0-6h5.5"/>',
                'alert'   => '<path d="M12 3 2 20h20L12 3Z"/><path d="M12 10v4M12 17.5v.2"/>',
                'phone'   => '<path d="M5 4h3l2 5-2 1.5a12 12 0 0 0 5.5 5.5L15 14l5 2v3a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z"/>',
                'report'  => '<path d="M12 3v12M12 17.5v.5"/><circle cx="12" cy="12" r="9"/>',
                'list'    => '<path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01"/>',
                'guide'   => '<path d="M4 19V5a2 2 0 0 1 2-2h12v18H6a2 2 0 0 1-2-2Z"/><path d="M8 7h6M8 11h6"/>',
                'settings'=> '<circle cx="12" cy="12" r="3"/><path d="M19 12a7 7 0 0 0-.1-1l2-1.5-2-3.4-2.3 1a7 7 0 0 0-1.7-1l-.3-2.6H9.4L9.1 4a7 7 0 0 0-1.7 1l-2.3-1-2 3.4L5.1 11a7 7 0 0 0 0 2l-2 1.5 2 3.4 2.3-1a7 7 0 0 0 1.7 1l.3 2.6h5.2l.3-2.6a7 7 0 0 0 1.7-1l2.3 1 2-3.4-2-1.5a7 7 0 0 0 .1-1Z"/>',
                'user'    => '<circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 4-6 8-6s8 2 8 6"/>',
                'users'   => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.5 3-5.5 6.5-5.5s6.5 2 6.5 5.5"/><path d="M16 5a3 3 0 0 1 0 6M17 14.5c3 .3 5 2.2 5 5.5"/>',
                'hazard'  => '<path d="M3 18 9 6l4 8 3-4 5 8H3Z"/><circle cx="9" cy="6" r="1.2"/>',
                'barangay'=> '<path d="M4 21V8l8-5 8 5v13"/><path d="M9 21v-6h6v6"/><path d="M9 11h6"/>',
                'audit'   => '<path d="M6 3h9l4 4v14H6Z"/><path d="M15 3v4h4"/><path d="M9 12h6M9 16h4"/>',
                'logout'  => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="M10 12h10M16 9l4 3-4 3"/>',
                'globe'   => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>',
                'lock'    => '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
                'plus'    => '<path d="M12 5v14M5 12h14"/>',
                'edit'    => '<path d="M4 20h4L18 10l-4-4L4 16v4Z"/><path d="M14 6l4 4"/>',
                'trash'   => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
                'search'  => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4-4"/>',
                'check'   => '<path d="M5 12l5 5L20 7"/>',
                'x'       => '<path d="M6 6l12 12M18 6 6 18"/>',
                'bell'    => '<path d="M6 9a6 6 0 0 1 12 0c0 5 2 6 2 6H4s2-1 2-6Z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
                'navigate'=> '<path d="M12 2v16M12 2l5 3M12 2 7 5"/><path d="M5 22h14"/>',
                'locate'  => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/>',
                'zoomin'  => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4-4M11 8v6M8 11h6"/>',
                'zoomout' => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4-4M8 11h6"/>',
                'reset'   => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
                'layers'  => '<path d="M12 3 2 9l10 6 10-6-10-6Z"/><path d="M2 14l10 6 10-6"/>',
            ];
            $inner = $p[$name] ?? '';
            return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';
        }

        /**
         * Render the role-aware sidebar navigation.
         */
        function render_sidebar(string $active, bool $isAdmin): void
        {
            $resident = [
                'dashboard' => ['Dashboard',         base_url('resident/dashboard.php'),           'dashboard'],
                'map'       => ['Disaster Map',      base_url('resident/disaster-map.php'),         'map'],
                'centers'   => ['Evacuation Centers',base_url('resident/evacuation-centers.php'),   'center'],
                'routes'    => ['Evacuation Routes', base_url('resident/evacuation-route.php'),     'route'],
                'alerts'    => ['Disaster Alerts',   base_url('resident/alerts.php'),               'alert'],
                'hotlines'  => ['Emergency Hotlines',base_url('resident/hotlines.php'),             'phone'],
                'report'    => ['Report Incident',   base_url('resident/report-incident.php'),      'report'],
                'myreports' => ['My Reports',        base_url('resident/my-reports.php'),           'list'],
                'guide'     => ['Preparedness Guide',base_url('resident/preparedness-guide.php'),   'guide'],
                'profile'   => ['Settings',          base_url('resident/profile.php'),              'settings'],
            ];
            $admin = [
                'dashboard' => ['Dashboard',         base_url('admin/dashboard.php'),     'dashboard'],
                'alerts'    => ['Disaster Alerts',   base_url('admin/alerts.php'),        'alert'],
                'centers'   => ['Evacuation Centers',base_url('admin/centers.php'),       'center'],
                'incidents' => ['Incident Reports',  base_url('admin/incidents.php'),     'report'],
                'hazards'   => ['Hazard Map',        base_url('admin/hazard-map.php'),    'hazard'],
                'hotlines'  => ['Hotlines',          base_url('admin/hotlines.php'),      'phone'],
                'barangays' => ['Barangays',         base_url('admin/barangays.php'),     'barangay'],
                'users'     => ['Users',             base_url('admin/users.php'),         'users'],
                'settings'  => ['Settings',          base_url('admin/settings.php'),      'settings'],
                'audit'     => ['Audit Logs',        base_url('admin/audit-logs.php'),    'audit'],
            ];
            $items = $isAdmin ? $admin : $resident;
            foreach ($items as $key => [$label, $href, $icon]) {
                $cls = ($active === $key) ? 'nav-item active' : 'nav-item';
                echo '<a class="' . e($cls) . '" href="' . e($href) . '">';
                echo ms_icon($icon);
                echo '<span data-i18n="nav.' . e($key) . '">' . e($label) . '</span>';
                echo '</a>';
            }
        }
        ?>
