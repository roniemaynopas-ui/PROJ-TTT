<?php
/**
 * MatiSafe - Resident registration.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    require_login();
    redirect(current_role() === 'admin' ? base_url('admin/dashboard.php') : base_url('resident/dashboard.php'));
}

$error   = '';
$form    = [
    'full_name' => '', 'email' => '', 'phone' => '',
    'barangay_id' => '', 'address' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Security token expired. Please reload and try again.';
    } else {
        $form['full_name']   = trim(auth_input_string($_POST, 'full_name'));
        $form['email']       = trim(auth_input_string($_POST, 'email'));
        $form['phone']       = trim(auth_input_string($_POST, 'phone'));
        $barangayValue       = filter_var($_POST['barangay_id'] ?? null, FILTER_VALIDATE_INT);
        $form['barangay_id'] = $barangayValue === false || $barangayValue === null ? 0 : (int) $barangayValue;
        $form['address']     = trim(auth_input_string($_POST, 'address'));

        $result = register_resident($_POST);
        if ($result['ok']) {
            $_SESSION['registration_success'] = 'Registration successful. You can now sign in.';
            redirect(base_url('login.php'));
        }
        $error = $result['error'];
    }
}

$barangays = barangays_list();
$sysName   = setting('system_name', 'MatiSafe');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require __DIR__ . '/includes/pwa-head.php'; ?>
    <title>Register · <?php echo e($sysName); ?></title>
    <link rel="stylesheet" href="<?php echo e(base_url('assets/css/style.css')); ?>?v=20261211-controls">
</head>
<body class="auth-body registration-body">
    <?php require __DIR__ . '/includes/pwa-controls.php'; ?>
    <div class="auth-shell">
        <div class="auth-brand">
            <img class="brand-logo" src="<?php echo e(base_url('assets/images/matisafe-emblem-circle.png')); ?>" alt="MatiSafe Emergency Response System">
            <h1><?php echo e($sysName); ?></h1>
            <p><?php echo e(setting('system_tagline', 'Be Prepared. Stay Safe. MatiSafe.')); ?></p>
        </div>

        <div class="auth-card">
            <h2>Create a resident account</h2>
            <p class="muted">Only registered residents can submit incident reports and access the dashboard.</p>

            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo e($error); ?></div>
            <?php endif; ?>

            <form method="post" action="<?php echo e(base_url('register.php')); ?>" id="registerForm">
                <?php echo csrf_field(); ?>
                <div class="field">
                    <label for="full_name">Full name</label>
                    <input type="text" id="full_name" name="full_name" value="<?php echo e($form['full_name']); ?>" required minlength="3" maxlength="150" autocomplete="name">
                </div>
                <div class="field">
                    <label for="email">Email address</label>
                    <input type="email" id="email" name="email" value="<?php echo e($form['email']); ?>" required maxlength="150" autocomplete="email">
                </div>
                <div class="field">
                    <label for="phone">Mobile number</label>
                    <input type="tel" id="phone" name="phone" value="<?php echo e($form['phone']); ?>" placeholder="+63 917 123 4567" required maxlength="30" autocomplete="tel" inputmode="tel">
                </div>
                <div class="field">
                    <label for="barangay_id">Barangay</label>
                    <select id="barangay_id" name="barangay_id" required>
                        <option value="">— Select your barangay —</option>
                        <?php foreach ($barangays as $b): ?>
                            <option value="<?php echo (int)$b['id']; ?>" <?php echo ((int)$form['barangay_id'] === (int)$b['id']) ? 'selected' : ''; ?>>
                                <?php echo e($b['name']); ?><?php echo $b['district'] ? ' (' . e($b['district']) . ')' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!$barangays): ?><small class="muted">No barangays are configured. Please contact the administrator.</small><?php endif; ?>
                </div>
                <div class="field">
                    <label for="address">Complete address</label>
                    <textarea id="address" name="address" rows="2" maxlength="255" autocomplete="street-address" required><?php echo e($form['address']); ?></textarea>
                </div>
                <div class="field">
                    <label for="password">Password (8–72 bytes)</label>
                    <input type="password" id="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password">
                </div>
                <div class="field">
                    <label for="confirm_password">Confirm password</label>
                    <input type="password" id="confirm_password" name="confirm_password" required minlength="8" maxlength="72" autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-primary btn-block">Create Account</button>
            </form>

            <div class="auth-links">
                <a href="<?php echo e(base_url('login.php')); ?>">Already have an account? Sign in</a>
            </div>
        </div>
    </div>
    <script src="<?php echo e(base_url('assets/js/pwa.js')); ?>"></script>
</body>
</html>
