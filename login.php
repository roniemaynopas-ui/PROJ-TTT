<?php
/**
 * MatiSafe - Login.
 * Handles authentication for both residents and administrators and
 * redirects each role to the correct dashboard.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

// Already logged in? Go to the right dashboard.
if (is_logged_in()) {
    require_login();
    if (current_role() === 'admin') {
        redirect(base_url('admin/dashboard.php'));
    }
    redirect(base_url('resident/dashboard.php'));
}

$error    = '';
$email    = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Security token expired. Please reload and try again.';
    } else {
        $email    = trim(auth_input_string($_POST, 'email'));
        $password = auth_input_string($_POST, 'password');
        $result   = attempt_login($email, $password);
        if ($result['ok']) {
            $target = current_role() === 'admin'
                ? base_url('admin/dashboard.php')
                : base_url('resident/dashboard.php');
            log_audit('LOGIN_REDIRECT', 'auth', 'Redirected to dashboard');
            redirect($target);
        }
        $error = $result['error'];
    }
}

$sysName    = setting('system_name', 'MatiSafe');
$sysTagline = setting('system_tagline', 'Be Prepared. Stay Safe. MatiSafe.');
$loggedOut  = !empty($_GET['loggedout']);
$inactiveAccount = !empty($_GET['account']) && $_GET['account'] === 'inactive';
$registrationSuccess = $_SESSION['registration_success'] ?? '';
unset($_SESSION['registration_success']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require __DIR__ . '/includes/pwa-head.php'; ?>
    <title>Login · <?php echo e($sysName); ?></title>
    <link rel="stylesheet" href="<?php echo e(base_url('assets/css/style.css')); ?>?v=20261211-controls">
</head>
<body class="auth-body">
    <?php require __DIR__ . '/includes/pwa-controls.php'; ?>
    <div class="auth-shell">
        <div class="auth-brand">
            <img class="brand-logo" src="<?php echo e(base_url('assets/images/matisafe-emblem-circle.png')); ?>" alt="MatiSafe Emergency Response System">
            <h1><?php echo e($sysName); ?></h1>
            <p><?php echo e($sysTagline); ?></p>
            <p class="auth-loc"><?php echo e(setting('system_location', 'Mati City, Davao Oriental, Philippines')); ?></p>
        </div>

        <div class="auth-card">
            <h2>Sign in to your account</h2>

            <?php if ($registrationSuccess): ?>
                <div class="alert alert-success"><?php echo e($registrationSuccess); ?></div>
            <?php endif; ?>
            <?php if ($inactiveAccount): ?>
                <div class="alert alert-error">Your account is no longer active. Please contact the administrator.</div>
            <?php endif; ?>
            <?php if ($loggedOut): ?>
                <div class="alert alert-info">You have been logged out successfully.</div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo e($error); ?></div>
            <?php endif; ?>

            <form method="post" action="<?php echo e(base_url('login.php')); ?>" autocomplete="on">
                <?php echo csrf_field(); ?>
                <div class="field">
                    <label for="email">Email address</label>
                    <input type="email" id="email" name="email" value="<?php echo e($email); ?>" placeholder="you@example.com" required autofocus>
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="••••••••" required>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Sign In</button>
            </form>

            <div class="auth-links">
                <a href="<?php echo e(base_url('register.php')); ?>">Create a resident account</a>
                <a href="<?php echo e(base_url('forgot-password.php')); ?>">Forgot password?</a>
            </div>

        </div>
    </div>
    <script src="<?php echo e(base_url('assets/js/pwa.js')); ?>"></script>
</body>
</html>
