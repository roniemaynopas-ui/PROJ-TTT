<?php
/**
 * MatiSafe - Admin: System settings + administrator password.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../includes/push_notifications.php';
require_admin();

$adminId = (int) $_SESSION['user_id'];
$sMsg=''; $sErr=''; $cMsg=''; $cErr=''; $lMsg=''; $lErr=''; $pMsg=''; $pErr='';

if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!csrf_verify()) { $sErr='Security token expired.'; }
    else {
        $action = $_POST['action'] ?? '';
        if ($action==='system') {
            $keys = ['system_name','system_tagline','system_location','map_tile_url','map_attribution',
                     'map_center_lat','map_center_lng','map_default_zoom','routing_service_url','default_language','offline_enabled'];
            $up = db()->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
            foreach ($keys as $k) {
                $v = $_POST[$k] ?? '';
                $up->execute([$k, is_array($v) ? implode(',',$v) : $v]);
            }
            log_audit('SETTINGS_UPDATE','settings','Updated system settings');
            $sMsg='System settings saved.';
        } elseif ($action==='password') {
            $res = change_password($_POST['current_password']??'', $_POST['new_password']??'', $_POST['confirm_password']??'');
            $res['ok'] ? ($cMsg='Password changed.') : ($cErr=$res['error']);
        } elseif ($action==='logo') {
            $f = $_FILES['logo'] ?? [];
            if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { $lErr='No file selected.'; }
            elseif ($f['error'] !== UPLOAD_ERR_OK) { $lErr='Upload failed.'; }
            elseif ($f['size'] > 1024*1024) { $lErr='Logo must be under 1 MB.'; }
            else {
                $finfo = new finfo(FILEINFO_MIME_TYPE); $mime = $finfo->file($f['tmp_name']);
                $allowed = ['image/png'=>'png','image/jpeg'=>'jpg','image/svg+xml'=>'svg'];
                if (!isset($allowed[$mime])) { $lErr='Only PNG, JPG or SVG logos are allowed.'; }
                else {
                    $dir = __DIR__ . '/../uploads';
                    if (!is_dir($dir)) mkdir($dir,0775,true);
                    $name = 'logo.'.$allowed[$mime];
                    move_uploaded_file($f['tmp_name'], $dir.'/'.$name);
                    $path = 'uploads/'.$name;
                    $up = db()->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES ('logo_url',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
                    $up->execute([$path]);
                    log_audit('LOGO_UPDATE','settings','Updated system logo');
                    $lMsg='Logo updated.';
                }
            }
        } elseif ($action==='push') {
            $contact = trim($_POST['push_contact'] ?? '');
            if (!filter_var($contact, FILTER_VALIDATE_EMAIL)) {
                $pErr = 'Enter a valid administrator or DRRMO contact email.';
            } elseif (!push_library_available()) {
                $pErr = 'Web Push dependencies are unavailable. Run Composer install with PHP 8.2 or newer.';
            } elseif (!push_crypto_ready()) {
                $pErr = 'PHP OpenSSL cannot create P-256 keys. Configure OPENSSL_CONF to a valid openssl.cnf before starting Apache, then restart it.';
            } else {
                $existing = db()->prepare("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('push_vapid_public','push_vapid_private')");
                $existing->execute();
                $existingKeys = array_column($existing->fetchAll(PDO::FETCH_ASSOC), 'setting_value', 'setting_key');
                $keysReady = !empty($existingKeys['push_vapid_public']) && !empty($existingKeys['push_vapid_private']);
                if (!$keysReady) {
                    $keys = push_generate_vapid_keys();
                    push_save_setting('push_vapid_public', $keys['publicKey']);
                    push_save_setting('push_vapid_private', $keys['privateKey']);
                }
                push_save_setting('push_subject', 'mailto:' . $contact);
                log_audit('PUSH_CONFIGURE', 'settings', 'Configured emergency push notification credentials');
                $pMsg = !$keysReady
                    ? 'Push notifications configured. Apply the PWA database migration before residents subscribe.'
                    : 'Push contact email updated. Existing keys and subscriptions were preserved.';
            }
        }
    }
}

$cur = ['system_name','system_tagline','system_location','map_tile_url','map_attribution',
        'map_center_lat','map_center_lng','map_default_zoom','routing_service_url','default_language','offline_enabled'];
$vals = [];
foreach ($cur as $k) $vals[$k] = setting($k,'');
$pushConfigured = push_is_configured();
$pushCryptoReady = push_crypto_ready();
$pushSubject = (string) setting('push_subject', '');
$pushContact = preg_replace('/^mailto:/', '', $pushSubject);
$pushTableReady = push_subscription_table_ready();
$pushSubscriberCount = $pushTableReady
    ? (int) db()->query('SELECT COUNT(*) FROM push_subscriptions')->fetchColumn()
    : 0;

$pageTitle='Settings'; $activeNav='settings';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head-row"><div><h2 class="page-title">System Settings</h2><p class="muted">Configure the system identity, map provider, and your administrator password.</p></div></div>

<div class="grid-2">
<section class="card" id="system">
    <div class="card-head"><h3>System Identity &amp; Map</h3></div>
    <?php if ($sMsg): ?><div class="alert alert-success"><?php echo e($sMsg); ?></div><?php endif; ?>
    <?php if ($sErr): ?><div class="alert alert-error"><?php echo e($sErr); ?></div><?php endif; ?>
    <form method="post" action="<?php echo e(base_url('admin/settings.php#system')); ?>">
        <?php echo csrf_field(); ?><input type="hidden" name="action" value="system">
        <div class="field"><label>System name</label><input type="text" name="system_name" value="<?php echo e($vals['system_name']); ?>"></div>
        <div class="field"><label>Tagline</label><input type="text" name="system_tagline" value="<?php echo e($vals['system_tagline']); ?>"></div>
        <div class="field"><label>Location</label><input type="text" name="system_location" value="<?php echo e($vals['system_location']); ?>"></div>
        <div class="field"><label>Map tile URL (use {z}/{x}/{y})</label><input type="text" name="map_tile_url" value="<?php echo e($vals['map_tile_url']); ?>"></div>
        <div class="field"><label>Map attribution</label><input type="text" name="map_attribution" value="<?php echo e($vals['map_attribution']); ?>"></div>
        <div class="grid-3">
            <div class="field"><label>Center latitude</label><input type="text" name="map_center_lat" value="<?php echo e($vals['map_center_lat']); ?>"></div>
            <div class="field"><label>Center longitude</label><input type="text" name="map_center_lng" value="<?php echo e($vals['map_center_lng']); ?>"></div>
            <div class="field"><label>Default zoom</label><input type="number" name="map_default_zoom" value="<?php echo e($vals['map_default_zoom']); ?>"></div>
        </div>
        <div class="field"><label>Routing service URL (OSRM)</label><input type="text" name="routing_service_url" value="<?php echo e($vals['routing_service_url']); ?>"></div>
        <div class="grid-2">
            <div class="field"><label>Default language</label><select name="default_language"><option value="en" <?php echo $vals['default_language']==='en'?'selected':''; ?>>English</option><option value="fil" <?php echo $vals['default_language']==='fil'?'selected':''; ?>>Filipino</option></select></div>
            <div class="field"><label>Offline mode</label><select name="offline_enabled"><option value="1" <?php echo $vals['offline_enabled']!=='0'?'selected':''; ?>>Enabled</option><option value="0" <?php echo $vals['offline_enabled']==='0'?'selected':''; ?>>Disabled</option></select></div>
        </div>
        <button class="btn btn-primary"><?php echo ms_icon('check'); ?> Save Settings</button>
    </form>
</section>

<section class="stack">
    <section class="card" id="logo">
        <div class="card-head"><h3>System Logo</h3></div>
        <?php if ($lMsg): ?><div class="alert alert-success"><?php echo e($lMsg); ?></div><?php endif; ?>
        <?php if ($lErr): ?><div class="alert alert-error"><?php echo e($lErr); ?></div><?php endif; ?>
        <div class="logo-preview"><?php $lp = setting('logo_url',''); if ($lp): ?><img src="<?php echo e(base_url($lp)); ?>" alt="logo"><?php else: ?><span class="brand-mark lg">MS</span><?php endif; ?></div>
        <form method="post" enctype="multipart/form-data" action="<?php echo e(base_url('admin/settings.php#logo')); ?>">
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="logo">
            <div class="field"><label>Upload logo (PNG/JPG/SVG, max 1 MB)</label><input type="file" name="logo" accept="image/png,image/jpeg,image/svg+xml"></div>
            <button class="btn btn-primary"><?php echo ms_icon('check'); ?> Upload</button>
        </form>
    </section>

    <section class="card" id="push">
        <div class="card-head"><h3>Emergency Push Notifications</h3></div>
        <?php if ($pMsg): ?><div class="alert alert-success"><?php echo e($pMsg); ?></div><?php endif; ?>
        <?php if ($pErr): ?><div class="alert alert-error"><?php echo e($pErr); ?></div><?php endif; ?>
        <?php if (!$pushTableReady): ?>
            <div class="alert alert-info">Run <code>database/migrations/20261212_pwa_push.sql</code> once to create secure device-subscription storage.</div>
        <?php endif; ?>
        <?php if (!$pushCryptoReady): ?>
            <div class="alert alert-error">OpenSSL P-256 is unavailable. Set the Windows <code>OPENSSL_CONF</code> environment variable to an existing <code>openssl.cnf</code> before starting Apache.</div>
        <?php endif; ?>
        <?php if ($pushConfigured): ?>
            <p class="muted">Push is configured. <strong><?php echo $pushSubscriberCount; ?></strong> resident device(s) are subscribed.</p>
        <?php else: ?>
            <p class="muted">Set the VAPID contact and generate the server keys once. Only administrators can configure or publish official alerts.</p>
        <?php endif; ?>
        <form method="post" action="<?php echo e(base_url('admin/settings.php#push')); ?>">
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="push">
            <div class="field">
                <label for="pushContact">Notification contact email (VAPID subject)</label>
                <input id="pushContact" type="email" name="push_contact" required value="<?php echo e($pushContact); ?>" placeholder="drrmo@example.gov.ph">
            </div>
            <button class="btn btn-primary" type="submit">
                <?php echo ms_icon('bell'); ?>
                <?php echo $pushConfigured ? 'Update Contact Email' : 'Generate Push Keys'; ?>
            </button>
        </form>
        <p class="muted small">Serve MatiSafe over HTTPS to enable browser push. Localhost is allowed for development. The private key is stored server-side and is never sent to residents.</p>
    </section>

    <section class="card" id="password">
        <div class="card-head"><h3>Change Admin Password</h3></div>
        <?php if ($cMsg): ?><div class="alert alert-success"><?php echo e($cMsg); ?></div><?php endif; ?>
        <?php if ($cErr): ?><div class="alert alert-error"><?php echo e($cErr); ?></div><?php endif; ?>
        <form method="post" action="<?php echo e(base_url('admin/settings.php#password')); ?>">
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="password">
            <div class="field"><label>Current password</label><input type="password" name="current_password" required></div>
            <div class="field"><label>New password (min 8 chars)</label><input type="password" name="new_password" required minlength="8"></div>
            <div class="field"><label>Confirm new password</label><input type="password" name="confirm_password" required minlength="8"></div>
            <button class="btn btn-primary"><?php echo ms_icon('lock'); ?> Update Password</button>
        </form>
    </section>
</section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
