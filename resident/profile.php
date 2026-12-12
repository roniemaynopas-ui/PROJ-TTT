<?php
/**
 * MatiSafe - Resident: Profile / Settings (profile + change password).
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_resident();

$userId = (int) $_SESSION['user_id'];
$user = db()->prepare('SELECT u.*, b.name AS barangay_name FROM users u LEFT JOIN barangays b ON b.id = u.barangay_id WHERE u.id = ?');
$user->execute([$userId]);
$user = $user->fetch();

$pMsg = ''; $pErr = ''; $cMsg = ''; $cErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $pErr = 'Security token expired. Please reload.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'profile') {
            $res = update_profile(
                trim(auth_input_string($_POST, 'full_name')),
                trim(auth_input_string($_POST, 'phone')),
                (int) (filter_var($_POST['barangay_id'] ?? null, FILTER_VALIDATE_INT) ?: 0),
                trim(auth_input_string($_POST, 'address'))
            );
            $res['ok'] ? ($pMsg = 'Profile updated.') : ($pErr = $res['error']);
            // Refresh
            $user = db()->prepare('SELECT u.*, b.name AS barangay_name FROM users u LEFT JOIN barangays b ON b.id = u.barangay_id WHERE u.id = ?');
            $user->execute([$userId]); $user = $user->fetch();
        } elseif ($action === 'password') {
            $res = change_password(
                auth_input_string($_POST, 'current_password'),
                auth_input_string($_POST, 'new_password'),
                auth_input_string($_POST, 'confirm_password')
            );
            $res['ok'] ? ($cMsg = 'Password changed successfully.') : ($cErr = $res['error']);
        }
    }
}

$barangays = barangays_list();
$pageTitle = 'Settings';
$activeNav = 'profile';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head-row">
    <div><h2 class="page-title">Profile &amp; Settings</h2><p class="muted">Manage your account details and password.</p></div>
</div>

<div class="grid-2">
    <section class="card" id="profile">
        <div class="card-head"><h3>Profile Information</h3></div>
        <?php if ($pMsg): ?><div class="alert alert-success"><?php echo e($pMsg); ?></div><?php endif; ?>
        <?php if ($pErr): ?><div class="alert alert-error"><?php echo e($pErr); ?></div><?php endif; ?>
        <form method="post" action="<?php echo e(base_url('resident/profile.php#profile')); ?>">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="profile">
            <div class="field">
                <label for="profile_full_name">Full name</label>
                <input type="text" id="profile_full_name" name="full_name" value="<?php echo e($user['full_name']); ?>" required minlength="3" maxlength="150">
            </div>
            <div class="field">
                <label for="profile_email">Email (cannot change here)</label>
                <input type="email" id="profile_email" value="<?php echo e($user['email']); ?>" disabled>
            </div>
            <div class="field">
                <label for="profile_phone">Mobile number</label>
                <input type="tel" id="profile_phone" name="phone" value="<?php echo e($user['phone']); ?>" required maxlength="30" inputmode="tel" autocomplete="tel">
            </div>
            <div class="field">
                <label for="profile_barangay">Barangay</label>
                <select id="profile_barangay" name="barangay_id" required>
                    <option value="">— Select your barangay —</option>
                    <?php foreach ($barangays as $b): ?>
                    <option value="<?php echo (int)$b['id']; ?>" <?php echo (int)$user['barangay_id']===(int)$b['id']?'selected':''; ?>><?php echo e($b['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="profile_address">Complete address</label>
                <textarea id="profile_address" name="address" rows="2" maxlength="255" required><?php echo e($user['address']); ?></textarea>
            </div>
            <div class="field">
                <label>Account status</label>
                <input type="text" value="<?php echo e(ucfirst($user['status'])); ?>" disabled>
            </div>
            <button type="submit" class="btn btn-primary"><?php echo ms_icon('check'); ?> Save Changes</button>
        </form>
    </section>

    <section class="card" id="password">
        <div class="card-head"><h3>Change Password</h3></div>
        <?php if ($cMsg): ?><div class="alert alert-success"><?php echo e($cMsg); ?></div><?php endif; ?>
        <?php if ($cErr): ?><div class="alert alert-error"><?php echo e($cErr); ?></div><?php endif; ?>
        <form method="post" action="<?php echo e(base_url('resident/profile.php#password')); ?>">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="password">
            <div class="field"><label>Current password</label><input type="password" name="current_password" required></div>
            <div class="field"><label>New password (min. 8 characters)</label><input type="password" name="new_password" required minlength="8"></div>
            <div class="field"><label>Confirm new password</label><input type="password" name="confirm_password" required minlength="8"></div>
            <button type="submit" class="btn btn-primary"><?php echo ms_icon('lock'); ?> Update Password</button>
        </form>
    </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
