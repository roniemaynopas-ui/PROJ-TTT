<?php
/**
 * MatiSafe public home page.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$activeAlerts = db()->query(
    "SELECT a.*, GROUP_CONCAT(b.name ORDER BY b.name SEPARATOR ', ') AS barangays
     FROM alerts a
     LEFT JOIN alert_barangays ab ON ab.alert_id = a.id
     LEFT JOIN barangays b ON b.id = ab.barangay_id
     WHERE a.status = 'published'
       AND (a.expires_at IS NULL OR a.expires_at > NOW())
     GROUP BY a.id
     ORDER BY FIELD(a.severity,'emergency','warning','advisory','information'), a.published_at DESC
     LIMIT 3"
)->fetchAll();

$centers = db()->query(
    "SELECT c.id, c.name, c.address, c.latitude, c.longitude, c.max_capacity,
            c.current_occupancy, c.availability, b.name AS barangay_name
     FROM evacuation_centers c
     LEFT JOIN barangays b ON b.id = c.barangay_id
     WHERE c.availability IN ('open','standby')
     ORDER BY FIELD(c.availability,'open','standby'), c.name
     LIMIT 4"
)->fetchAll();

$hotlines = db()->query(
    "SELECT department_name, phone, description, category
     FROM hotlines
     WHERE status = 'active'
     ORDER BY department_name
     LIMIT 4"
)->fetchAll();

$mapCenters = array_map(static function (array $center): array {
    return [
        'name' => $center['name'],
        'address' => $center['address'] ?? '',
        'lat' => (float) $center['latitude'],
        'lng' => (float) $center['longitude'],
        'availability' => $center['availability'],
        'occupancy' => (int) $center['current_occupancy'],
        'capacity' => (int) $center['max_capacity'],
    ];
}, $centers);

$sysName = setting('system_name', 'MatiSafe');
$sysLocation = setting('system_location', 'Mati City, Davao Oriental, Philippines');
$logoUrl = base_url('assets/images/matisafe-emergency-response-logo.png');
$logoSetting = setting('logo_url', '');
if ($logoSetting !== '' && is_file(__DIR__ . '/' . ltrim($logoSetting, '/'))) {
    $logoUrl = base_url($logoSetting);
}
$isLoggedIn = is_logged_in();
$dashboardUrl = current_role() === 'admin'
    ? base_url('admin/dashboard.php')
    : base_url('resident/dashboard.php');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require __DIR__ . '/includes/pwa-head.php'; ?>
    <meta name="description" content="MatiSafe public disaster alerts, evacuation center information, preparedness guidance, and emergency hotlines for Mati City.">
    <title><?php echo e($sysName); ?> · Be Prepared. Stay Safe.</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Libre+Baskerville:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <style>
        :root {
            --navy:#0b2d50; --navy-dark:#071f38; --blue:#0879e8; --red:#d92732;
            --orange:#ed9b13; --green:#238746; --ink:#17263a; --muted:#66768b;
            --line:#e1e8f0; --soft:#f4f7fb; --white:#fff;
            --heading-font:"Libre Baskerville",Georgia,"Times New Roman",serif;
            font-family:"DM Sans","Segoe UI",Roboto,Arial,sans-serif;
        }
        *{box-sizing:border-box}
        html{scroll-behavior:smooth;scroll-padding-top:82px}
        body{margin:0;color:var(--ink);background:var(--soft);font-size:15px;line-height:1.55}
        a{color:inherit;text-decoration:none}
        button,a{ -webkit-tap-highlight-color:transparent }
        a:focus-visible,button:focus-visible{outline:3px solid #78b9ff;outline-offset:3px}
        .container{width:min(1160px,calc(100% - 40px));margin:0 auto}
        .site-header{position:sticky;top:0;z-index:1000;background:#fff;border-bottom:1px solid var(--line);box-shadow:0 3px 14px #0b2d500b}
        .nav-wrap{min-height:74px;display:flex;align-items:center;gap:26px}
        .brand{display:flex;align-items:center;gap:10px;flex:none;color:var(--navy)}
        .brand-logo{display:block;width:156px;height:66px;object-fit:contain;border-radius:8px;background:#fff;padding:3px}
        .brand-name{display:block;font-size:18px;font-weight:850;line-height:1.1;letter-spacing:-.02em}
        .brand-sub{display:block;margin-top:3px;color:var(--muted);font-size:10px}
        .nav-links{display:flex;align-items:center;gap:20px;margin-left:auto}
        .nav-links a{color:#4d5e73;font-size:12px;font-weight:650;transition:color .15s}
        .nav-links a:hover{color:var(--blue)}
        .nav-cta{display:flex;align-items:center;gap:8px}
        .nav-cta .pwa-controls{display:flex;align-items:center}
        .nav-cta .pwa-install-button{min-height:40px;padding:9px 13px;border-color:#cdd8e5;background:#fff;color:var(--navy);font-size:12px}
        .btn{display:inline-flex;min-height:40px;align-items:center;justify-content:center;gap:8px;padding:9px 15px;border:1px solid transparent;border-radius:8px;font-size:12px;font-weight:750;cursor:pointer;transition:transform .15s,background .15s,box-shadow .15s}
        .btn:hover{transform:translateY(-1px)}
        .btn-primary{background:var(--blue);color:#fff;box-shadow:0 5px 14px #0879e82b}
        .btn-primary:hover{background:#0668c9}
        .btn-outline{border-color:#cdd8e5;background:#fff;color:var(--navy)}
        .btn-outline:hover{background:#f5f8fc}
        .btn-red{background:var(--red);color:white}
        .mobile-menu{display:none;width:40px;height:40px;border:1px solid var(--line);border-radius:8px;background:#fff;color:var(--navy);font-size:20px}

        .hero{position:relative;overflow:hidden;padding:70px 0 64px;color:#fff;background:radial-gradient(ellipse at 82% 18%,#18598b 0,transparent 34%),linear-gradient(116deg,#071f38 0%,#0b2d50 52%,#124977 100%)}
        .hero:before,.hero:after{position:absolute;border:1px solid #ffffff12;border-radius:50%;content:"";pointer-events:none}
        .hero:before{width:540px;height:540px;right:-130px;top:-260px}
        .hero:after{width:680px;height:680px;right:-198px;top:-325px}
        .hero-layout{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(300px,.9fr);gap:38px;align-items:center}
        .hero-content{position:relative;z-index:1;max-width:680px}
        .hero-visual{position:relative;z-index:1;padding:12px;border:1px solid #ffffff50;border-radius:18px;background:#ffffff12;box-shadow:0 22px 55px #04182d55;backdrop-filter:blur(8px)}
        .hero-visual img{display:block;width:100%;height:auto;border-radius:10px;background:#fff}
        .hero-visual-note{display:flex;align-items:center;gap:11px;padding:13px 5px 2px;color:#fff}
        .hero-visual-check{display:grid;width:34px;height:34px;flex:none;place-items:center;border:1px solid #ffffff38;border-radius:10px;background:#ffffff12;color:#ff9b27;font-size:18px;font-weight:800}
        .hero-visual-note strong,.hero-visual-note small{display:block}
        .hero-visual-note strong{font-size:12px}
        .hero-visual-note small{margin-top:2px;color:#c5d8e9;font-size:10px}
        .eyebrow{display:inline-flex;align-items:center;gap:8px;margin-bottom:17px;color:#bcd8f0;font-size:11px;font-weight:800;letter-spacing:.13em;text-transform:uppercase}
        .eyebrow-mark{width:7px;height:7px;border-radius:50%;background:#ff747a;box-shadow:0 0 0 5px #ff747a20}
        h1{max-width:650px;margin:0 0 16px;font-family:var(--heading-font);font-size:clamp(34px,5vw,58px);line-height:1.06;letter-spacing:-.035em}
        .hero p{max-width:600px;margin:0;color:#d5e2ef;font-size:16px;line-height:1.7}
        .hero-actions{display:flex;flex-wrap:wrap;gap:11px;margin-top:26px}
        .hero .btn{min-height:46px;padding:11px 18px;font-size:13px}
        .hero .btn-outline{border-color:#ffffff75;background:#ffffff0b;color:#fff}
        .hero .btn-outline:hover{background:#ffffff17}
        .hero-footnote{display:flex;align-items:center;gap:9px;margin-top:24px;color:#b8cce0;font-size:11px}
        .status-dot{width:8px;height:8px;border-radius:50%;background:#51c47d}
        .offline-banner{display:flex;align-items:center;gap:8px;margin:12px auto;padding:12px 16px;border:1px solid #f0d99c;border-radius:10px;background:#fff6e5;color:#714f00;font-size:12px}
        .offline-banner[hidden]{display:none}
        .pwa-offline-fab{position:fixed;z-index:2000;top:10px;left:10px;right:10px;max-width:850px;margin:0 auto;box-shadow:0 6px 20px #0b2d5025}

        .alert-strip{position:relative;z-index:2;margin-top:-22px}
        .alert-box{display:flex;align-items:center;gap:14px;padding:15px 18px;border:1px solid #f1b6bb;border-left:5px solid var(--red);border-radius:11px;background:#fff;box-shadow:0 10px 24px #0b2d5012}
        .alert-icon{display:grid;width:38px;height:38px;flex:0 0 38px;place-items:center;border-radius:11px;background:#fbe7e9;color:var(--red);font-size:20px;font-weight:900}
        .alert-copy{flex:1;min-width:0}
        .alert-kicker{display:block;margin-bottom:2px;color:var(--red);font-size:9px;font-weight:850;letter-spacing:.1em;text-transform:uppercase}
        .alert-title{display:block;color:var(--navy);font-size:13px;font-weight:800}
        .alert-desc{margin:3px 0 0;color:var(--muted);font-size:11px}
        .severity{padding:5px 9px;border-radius:999px;background:#fbe3e5;color:#991f28;font-size:9px;font-weight:850;text-transform:uppercase}
        .no-alert{border-color:#cde8d5;border-left-color:var(--green)}
        .no-alert .alert-icon{background:#e5f5e9;color:var(--green)}
        .no-alert .alert-kicker{color:var(--green)}

        .section{padding:64px 0}
        .section-white{background:#fff}
        .section-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;margin-bottom:23px}
        .section-kicker{margin:0 0 5px;color:var(--blue);font-size:10px;font-weight:850;letter-spacing:.13em;text-transform:uppercase}
        h2{margin:0;color:var(--navy);font-family:var(--heading-font);font-size:clamp(24px,3vw,34px);line-height:1.18;letter-spacing:-.025em}
        .section-intro{max-width:600px;margin:9px 0 0;color:var(--muted);font-size:13px}
        .text-link{color:var(--blue);font-size:11px;font-weight:750}
        .text-link:hover{text-decoration:underline}
        .map-layout{display:grid;grid-template-columns:minmax(0,1.55fr) minmax(270px,.75fr);gap:17px;align-items:stretch}
        .map-card,.side-card,.info-card{border:1px solid var(--line);border-radius:13px;background:#fff;box-shadow:0 5px 18px #0b2d500b}
        .map-card{overflow:hidden}
        .map-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 16px;border-bottom:1px solid var(--line)}
        .map-head strong{color:var(--navy);font-size:13px}
        .map-meta{color:var(--muted);font-size:10px}
        #publicMap{height:410px;background:#e7edf3}
        .map-attribution{padding:8px 13px;color:var(--muted);font-size:9px}
        .side-column{display:grid;gap:12px}
        .side-card{padding:16px}
        .side-card h3{margin:0 0 12px;color:var(--navy);font-size:13px}
        .center-item{padding:11px 0;border-top:1px solid #edf1f5}
        .center-item:first-of-type{padding-top:0;border-top:0}
        .center-title{display:flex;align-items:flex-start;justify-content:space-between;gap:8px;color:var(--navy);font-size:11px;font-weight:800}
        .center-address{margin-top:3px;color:var(--muted);font-size:10px}
        .center-capacity{margin-top:7px;color:#526278;font-size:10px}
        .badge{display:inline-flex;align-items:center;padding:4px 7px;border-radius:999px;font-size:9px;font-weight:800;white-space:nowrap}
        .badge-open{background:#e4f4e9;color:#176637}.badge-standby{background:#fff3d8;color:#886000}
        .badge-full{background:#fbe3e5;color:#971b24}.badge-closed{background:#edf1f7;color:#526278}
        .legend{display:flex;flex-wrap:wrap;gap:10px;padding-top:10px;border-top:1px solid #edf1f5;color:var(--muted);font-size:9px}
        .legend span{display:inline-flex;align-items:center;gap:5px}
        .legend i{width:8px;height:8px;border-radius:50%}

        .alert-list{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:13px}
        .alert-card{position:relative;padding:17px;border:1px solid var(--line);border-radius:12px;background:#fff;box-shadow:0 4px 14px #0b2d5009}
        .alert-card:before{position:absolute;top:0;bottom:0;left:0;width:4px;border-radius:12px 0 0 12px;background:var(--blue);content:""}
        .alert-card.sev-emergency:before,.alert-card.sev-warning:before{background:var(--red)}
        .alert-card.sev-advisory:before{background:var(--orange)}
        .alert-card-head{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-left:4px}
        .alert-type{color:var(--muted);font-size:9px;font-weight:800;text-transform:uppercase}
        .alert-card h3{margin:12px 0 7px;color:var(--navy);font-size:14px}
        .alert-card p{margin:0 0 11px;color:#5d6c80;font-size:11px}
        .alert-area{padding-top:9px;border-top:1px solid #edf1f5;color:var(--muted);font-size:9px}
        .preparedness-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:13px}
        .info-card{padding:18px}
        .info-icon{display:grid;width:39px;height:39px;place-items:center;margin-bottom:13px;border-radius:11px;background:#eaf3ff;color:var(--blue);font-size:18px}
        .info-card h3{margin:0 0 7px;color:var(--navy);font-size:13px}
        .info-card p{margin:0;color:var(--muted);font-size:11px}
        .hotline-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
        .hotline-card{padding:15px;border:1px solid var(--line);border-radius:11px;background:#fff}
        .hotline-card h3{margin:0 0 4px;color:var(--navy);font-size:11px}
        .hotline-card p{min-height:34px;margin:0;color:var(--muted);font-size:9px}
        .hotline-number{display:inline-block;margin-top:8px;color:var(--blue);font-size:14px;font-weight:850}
        .about{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(260px,.9fr);gap:32px;align-items:center}
        .about-copy p{color:#596a80;font-size:13px}
        .about-panel{padding:22px;border-radius:14px;background:linear-gradient(145deg,#0b2d50,#124977);color:#fff;box-shadow:0 12px 28px #0b2d5022}
        .about-panel h3{margin:0 0 12px;font-size:15px}
        .about-panel ul{margin:0;padding-left:18px;color:#d7e4f1;font-size:11px;line-height:1.9}
        .site-footer{padding:25px 0;background:var(--navy-dark);color:#c3d0de}
        .footer-wrap{display:flex;align-items:center;justify-content:space-between;gap:18px}
        .footer-brand{color:#fff;font-size:13px;font-weight:800}
        .footer-copy{margin-top:3px;color:#9eb0c4;font-size:10px}
        .footer-links{display:flex;flex-wrap:wrap;gap:14px;font-size:10px}
        .footer-links a:hover{color:#fff}
        .empty-state{padding:18px;border:1px dashed #cbd6e2;border-radius:10px;color:var(--muted);font-size:11px;text-align:center}

        @media(max-width:980px){
            .nav-wrap{gap:15px}.nav-links{gap:11px}.nav-links a{font-size:11px}
            .preparedness-grid,.hotline-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
            .map-layout{grid-template-columns:minmax(0,1.3fr) minmax(250px,.8fr)}
        }
        @media(max-width:760px){
            .container{width:min(100% - 28px,620px)}
            .nav-wrap{min-height:64px;flex-wrap:wrap;gap:10px}
            .brand-logo{width:128px;height:54px}
            .mobile-menu{display:block;margin-left:auto}
            .nav-links{display:none;order:4;width:100%;flex-direction:column;align-items:stretch;gap:0;padding:5px 0 12px}
            .nav-links.open{display:flex}
            .nav-links a{padding:9px 3px;border-top:1px solid #edf1f5;font-size:12px}
            .nav-cta{gap:6px;margin-left:0}
            .nav-cta .btn{min-height:36px;padding:7px 10px;font-size:10px}
            .hero{padding:52px 0 54px}.hero p{font-size:14px}
            .hero-layout{grid-template-columns:1fr;gap:30px}
            .hero-visual{width:min(100%,520px);margin:0 auto}
            .section{padding:47px 0}.section-head{align-items:flex-start}
            .map-layout,.about{grid-template-columns:1fr}
            #publicMap{height:330px}
            .alert-list{grid-template-columns:1fr}
            .footer-wrap{align-items:flex-start;flex-direction:column}
        }
        @media(max-width:460px){
            .nav-cta .btn-outline{display:none}
            .hero-actions{display:grid;grid-template-columns:1fr 1fr}
            .hero .btn{padding:10px 11px;font-size:11px}
            .alert-box{align-items:flex-start;padding:12px}
            .alert-box .severity{display:none}
            .preparedness-grid,.hotline-grid{grid-template-columns:1fr}
            .section-head{display:block}
            .section-head>.text-link{display:inline-block;margin-top:10px}
        }
    </style>
</head>
<body>
<header class="site-header">
    <div class="container nav-wrap">
        <a class="brand" href="#home" aria-label="MatiSafe home">
            <img class="brand-logo" src="<?php echo e($logoUrl); ?>" alt="<?php echo e($sysName); ?> emergency response logo">
        </a>
        <button class="mobile-menu" type="button" aria-label="Toggle navigation" aria-expanded="false">☰</button>
        <nav class="nav-links" aria-label="Public navigation">
            <a href="#home">Home</a>
            <a href="#about">About MatiSafe</a>
            <a href="#disaster-information">Disaster Information</a>
            <a href="#hotlines">Emergency Hotlines</a>
        </nav>
        <div class="nav-cta">
            <?php require __DIR__ . '/includes/pwa-controls.php'; ?>
            <?php if ($isLoggedIn): ?>
                <a class="btn btn-outline" href="<?php echo e($dashboardUrl); ?>">Dashboard</a>
                <a class="btn btn-primary" href="<?php echo e(base_url('logout.php')); ?>">Logout</a>
            <?php else: ?>
                <a class="btn btn-outline" href="<?php echo e(base_url('login.php')); ?>">Login</a>
                <a class="btn btn-primary" href="<?php echo e(base_url('register.php')); ?>">Register</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<div class="container offline-banner" id="publicOfflineNotice" role="status" aria-live="polite" hidden>
    <strong>OFFLINE MODE</strong>
    This page may show saved information. Live disaster alerts, evacuation updates, and maps require an internet connection.
</div>

<main>
    <section class="hero" id="home">
        <div class="container hero-layout">
            <div class="hero-content">
                <div class="eyebrow"><span class="eyebrow-mark"></span> Mati City · Davao Oriental</div>
                <h1>Be Prepared.<br>Stay Safe. MatiSafe.</h1>
                <p>Your trusted disaster evacuation and emergency response information system for Mati City, Davao Oriental.</p>
                <div class="hero-actions">
                    <a class="btn btn-primary" href="<?php echo e(base_url('register.php')); ?>">Register Now <span aria-hidden="true">→</span></a>
                    <a class="btn btn-outline" href="<?php echo e(base_url('login.php')); ?>">Login to your account</a>
                </div>
                <div class="hero-footnote"><span class="status-dot"></span> Public alerts, evacuation centers, and hotline information</div>
            </div>
            <aside class="hero-visual" aria-label="MatiSafe emergency response branding">
                <img src="<?php echo e($logoUrl); ?>" alt="MatiSafe Disaster Evacuation and Emergency Response System">
                <div class="hero-visual-note">
                    <span class="hero-visual-check" aria-hidden="true">✓</span>
                    <span><strong>One trusted hub for local safety</strong><small>Be informed. Be prepared. Stay safe.</small></span>
                </div>
            </aside>
        </div>
    </section>

    <section class="alert-strip container" aria-label="Emergency alert preview">
        <?php if ($activeAlerts): $topAlert = $activeAlerts[0]; $topSeverity = severity_info($topAlert['severity']); ?>
            <div class="alert-box" role="status">
                <span class="alert-icon" aria-hidden="true">!</span>
                <div class="alert-copy">
                    <span class="alert-kicker">Latest public alert · <?php echo e($topSeverity[0]); ?></span>
                    <strong class="alert-title"><?php echo e($topAlert['title']); ?></strong>
                    <p class="alert-desc"><?php echo e($topAlert['recommended_action'] ?: $topAlert['description']); ?></p>
                </div>
                <span class="severity"><?php echo e($topSeverity[0]); ?></span>
            </div>
        <?php else: ?>
            <div class="alert-box no-alert" role="status">
                <span class="alert-icon" aria-hidden="true">✓</span>
                <div class="alert-copy">
                    <span class="alert-kicker">Public alert status</span>
                    <strong class="alert-title">No active published alerts</strong>
                    <p class="alert-desc">Continue to monitor official local channels for updates.</p>
                </div>
            </div>
        <?php endif; ?>
    </section>

    <section class="section section-white" id="disaster-information">
        <div class="container">
            <div class="section-head">
                <div>
                    <p class="section-kicker">Know your area</p>
                    <h2>Disaster information &amp; evacuation</h2>
                    <p class="section-intro">View the Mati City area map and check evacuation center information before you travel.</p>
                </div>
                <a class="text-link" href="<?php echo e(base_url('login.php')); ?>">Access resident services →</a>
            </div>
            <div class="map-layout">
                <div class="map-card">
                    <div class="map-head">
                        <strong>Mati City · OpenStreetMap</strong>
                        <span class="map-meta"><?php echo count($centers); ?> listed centers</span>
                    </div>
                    <div id="publicMap" role="application" aria-label="OpenStreetMap centered on Mati City"></div>
                    <div class="map-attribution">Map data © OpenStreetMap contributors. Center status and capacity may change; confirm with local authorities.</div>
                </div>
                <aside class="side-column" aria-label="Evacuation center preview">
                    <div class="side-card">
                        <h3>Evacuation center information</h3>
                        <?php if ($centers): ?>
                            <?php foreach (array_slice($centers, 0, 3) as $center): ?>
                                <?php [$availabilityLabel, $availabilityClass] = availability_info($center['availability']); ?>
                                <article class="center-item">
                                    <div class="center-title">
                                        <span><?php echo e($center['name']); ?></span>
                                        <span class="badge badge-<?php echo e($center['availability']); ?>"><?php echo e($availabilityLabel); ?></span>
                                    </div>
                                    <div class="center-address"><?php echo e($center['address']); ?><?php echo $center['barangay_name'] ? ' · ' . e($center['barangay_name']) : ''; ?></div>
                                    <div class="center-capacity"><?php echo number_format((int)$center['current_occupancy']); ?> / <?php echo number_format((int)$center['max_capacity']); ?> spaces occupied</div>
                                </article>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">No evacuation centers are currently listed.</div>
                        <?php endif; ?>
                        <div class="button-row" style="margin-top:12px">
                            <a class="btn btn-outline" href="<?php echo e(base_url('login.php')); ?>">Resident center directory</a>
                        </div>
                    </div>
                    <div class="side-card">
                        <h3>Map key</h3>
                        <div class="legend">
                            <span><i style="background:#238746"></i>Open</span>
                            <span><i style="background:#ed9b13"></i>Standby</span>
                            <span><i style="background:#d92732"></i>Full</span>
                            <span><i style="background:#9aa6b5"></i>Closed</span>
                        </div>
                    </div>
                </aside>
            </div>
        </div>
    </section>

    <section class="section" aria-labelledby="alerts-heading">
        <div class="container">
            <div class="section-head">
                <div><p class="section-kicker">Stay informed</p><h2 id="alerts-heading">Current disaster alerts</h2><p class="section-intro">Public advisories published by the MatiSafe system.</p></div>
                <a class="text-link" href="<?php echo e(base_url('login.php')); ?>">Resident alert center →</a>
            </div>
            <?php if ($activeAlerts): ?>
                <div class="alert-list">
                    <?php foreach ($activeAlerts as $alert): [$sevLabel, $sevClass] = severity_info($alert['severity']); ?>
                        <article class="alert-card sev-<?php echo e($alert['severity']); ?>">
                            <div class="alert-card-head"><span class="alert-type"><?php echo e(alert_type_label($alert['alert_type'])); ?></span><span class="severity"><?php echo e($sevLabel); ?></span></div>
                            <h3><?php echo e($alert['title']); ?></h3>
                            <p><?php echo e($alert['description']); ?></p>
                            <div class="alert-area">
                                <?php echo $alert['barangays'] ? 'Affected barangays: ' . e($alert['barangays']) : 'Affected area: Mati City'; ?>
                                · Updated <?php echo e(fmt_date($alert['published_at'], 'M j, Y · g:i A')); ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state">There are no active public alerts at this time. Keep monitoring official channels.</div>
            <?php endif; ?>
        </div>
    </section>

    <section class="section section-white" aria-labelledby="preparedness-heading">
        <div class="container">
            <div class="section-head">
                <div><p class="section-kicker">Prepare before an emergency</p><h2 id="preparedness-heading">Simple steps that help keep you safe</h2></div>
                <a class="text-link" href="<?php echo e(base_url('register.php')); ?>">Join MatiSafe →</a>
            </div>
            <div class="preparedness-grid">
                <article class="info-card"><div class="info-icon" aria-hidden="true">⚠</div><h3>Know your hazards</h3><p>Learn about local flood, storm surge, landslide, and other risks. Follow official warnings.</p></article>
                <article class="info-card"><div class="info-icon" aria-hidden="true">⌂</div><h3>Plan where to go</h3><p>Identify safe evacuation options and agree on a family meeting point.</p></article>
                <article class="info-card"><div class="info-icon" aria-hidden="true">▣</div><h3>Prepare a go-bag</h3><p>Pack water, food, medication, first aid, a flashlight, and important documents.</p></article>
                <article class="info-card"><div class="info-icon" aria-hidden="true">☎</div><h3>Keep contacts ready</h3><p>Save emergency numbers and keep your phone charged when severe weather is expected.</p></article>
            </div>
        </div>
    </section>

    <section class="section" id="hotlines">
        <div class="container">
            <div class="section-head">
                <div><p class="section-kicker">Need urgent help?</p><h2>Emergency hotlines</h2><p class="section-intro">Contact the appropriate emergency service. Verify local contact details before relying on them.</p></div>
                <a class="text-link" href="tel:911">Philippines emergency number · 911</a>
            </div>
            <div class="hotline-grid">
                <?php if ($hotlines): ?>
                    <?php foreach ($hotlines as $hotline): ?>
                        <article class="hotline-card">
                            <h3><?php echo e($hotline['department_name']); ?></h3>
                            <p><?php echo e($hotline['description'] ?: $hotline['category']); ?></p>
                            <a class="hotline-number" href="tel:<?php echo e(preg_replace('/[^0-9+]/', '', $hotline['phone'])); ?>"><?php echo e($hotline['phone']); ?></a>
                        </article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">Emergency hotline records have not been added yet.</div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="section section-white" id="about">
        <div class="container about">
            <div class="about-copy">
                <p class="section-kicker">About MatiSafe</p>
                <h2>Prepared communities are safer communities.</h2>
                <p>MatiSafe is the disaster education and emergency response information system for <?php echo e($sysLocation); ?>. It brings public alerts, evacuation center information, emergency contacts, and preparedness guidance together in one place.</p>
                <p>Residents can register to access their dashboard, submit incident reports, and manage their profile. Public emergency information remains available on this page without an account.</p>
                <a class="btn btn-primary" href="<?php echo e(base_url('register.php')); ?>">Create a resident account</a>
            </div>
            <aside class="about-panel">
                <h3>Stay ready. Stay connected.</h3>
                <ul>
                    <li>Read current published alerts and follow their instructions.</li>
                    <li>Confirm evacuation center availability before travelling.</li>
                    <li>Use OpenStreetMap for general location reference, not as official hazard boundaries.</li>
                    <li>Contact emergency services directly for immediate assistance.</li>
                </ul>
            </aside>
        </div>
    </section>
</main>

<footer class="site-footer">
    <div class="container footer-wrap">
        <div><div class="footer-brand"><?php echo e($sysName); ?> · <?php echo e($sysLocation); ?></div><div class="footer-copy">Be Prepared. Stay Safe. MatiSafe.</div></div>
        <nav class="footer-links" aria-label="Footer navigation">
            <a href="#home">Home</a><a href="#about">About</a><a href="#disaster-information">Disaster information</a>
            <a href="#hotlines">Emergency hotlines</a><a href="<?php echo e(base_url('login.php')); ?>">Login</a><a href="<?php echo e(base_url('register.php')); ?>">Register</a>
        </nav>
        <div class="footer-copy">Public information is provided for awareness. Follow official emergency instructions.</div>
    </div>
</footer>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="<?php echo e(base_url('assets/js/pwa.js')); ?>"></script>
<script>
    (function () {
        var menuButton = document.querySelector('.mobile-menu');
        var nav = document.querySelector('.nav-links');
        menuButton.addEventListener('click', function () {
            var open = nav.classList.toggle('open');
            menuButton.setAttribute('aria-expanded', open ? 'true' : 'false');
        });

        var centers = <?php echo json_encode($mapCenters, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        var mapNode = document.getElementById('publicMap');
        if (!window.L) {
            mapNode.innerHTML = '<div class="empty-state">The map could not load. Check your internet connection.</div>';
            return;
        }
        var map = L.map(mapNode, { scrollWheelZoom: false }).setView([6.9549, 126.2160], 13);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap contributors</a>'
        }).addTo(map);
        var colors = { open: '#238746', standby: '#ed9b13', full: '#d92732', closed: '#9aa6b5' };
        centers.forEach(function (center) {
            var marker = L.circleMarker([center.lat, center.lng], {
                radius: 8, color: '#fff', weight: 2,
                fillColor: colors[center.availability] || '#0879e8',
                fillOpacity: 0.96
            }).addTo(map);
            var popup = document.createElement('div');
            var title = document.createElement('strong');
            title.textContent = center.name;
            var detail = document.createElement('div');
            detail.textContent = center.address + ' · ' + center.availability +
                ' · ' + center.occupancy + ' / ' + center.capacity + ' occupied';
            popup.appendChild(title);
            popup.appendChild(detail);
            marker.bindPopup(popup);
        });
        window.setTimeout(function () { map.invalidateSize(); }, 0);
    })();
</script>
</body>
</html>
