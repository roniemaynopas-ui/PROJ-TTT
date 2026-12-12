<?php
/**
 * MatiSafe - Forgot password.
 *
 * Local development flow (no mail server): the resident enters their email;
 * if the account exists, a one-time reset token is generated and a reset
 * link is shown on screen for testing. In production, email the link instead.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$stage    = 'request';      // request | reset | done
$email    = '';
$token    = $_GET['token'] ?? '';
$error    = '';
$resetUrl = '';

if ($token !== '') {
    // Verify token + load user.
    $stmt = db()->prepare('SELECT id, email, reset_expires FROM users WHERE reset_token = ? LIMIT 1');
    $stmt->execute([$token]);
    $user = $stmt->fetch();
    if (!$user || ($user['reset_expires'] && strtotime($user['reset_expires']) < time())) {
        $error = 'This password reset link is invalid or has expired.';
    } else {
        $email  = $user['email'];
        $stage  = 'reset';
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify()) {
            $new = $_POST['new_password'] ?? '';
            $cnf = $_POST['confirm_password'] ?? '';
            if (strlen($new) < 8) {
                $error = 'New password must be at least 8 characters.';
            } elseif ($new !== $cnf) {
                $error = 'Passwords do not match.';
            } else {
                $hash = password_hash($new, PASSWORD_BCRYPT);
                db()->prepare('UPDATE users SET password_hash = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?')
                    ->execute([$hash, $user['id']]);
                log_audit('PASSWORD_RESET', 'auth', 'User reset password via token.');
                $stage = 'done';
            }
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify()) {
    $email = trim(strtolower($_POST['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $stmt = db()->prepare('SELECT id FROM users WHERE email = ? AND status = \'active\' LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        // Always show a generic success message to avoid account enumeration.
        if ($user) {
            $tok = bin2hex(random_bytes(24));
            $exp = date('Y-m-d H:i:s', time() + 3600);
            db()->prepare('UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ?')
                ->execute([$tok, $exp, $user['id']]);
            $resetUrl = base_url('forgot-password.php?token=' . $tok);
            log_audit('PASSWORD_RESET_REQUEST', 'auth', 'Reset requested for ' . $email);
        }
        $stage = 'done';
    }
}

$sysName = setting('system_name', 'MatiSafe');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require __DIR__ . '/includes/pwa-head.php'; ?>
    <title>Forgot Password · <?php echo e($sysName); ?></title>
    <link rel="stylesheet" href="<?php echo e(base_url('assets/css/style.css')); ?>?v=20261211-controls">
</head>
<body class="auth-body">
    <?php require __DIR__ . '/includes/pwa-controls.php'; ?>
    <div class="auth-shell">
        <div class="auth-brand">
            <img class="brand-logo" src="<?php echo e(base_url('assets/images/matisafe-emblem-circle.png')); ?>" alt="MatiSafe Emergency Response System">
            <h1><?php echo e($sysName); ?></h1>
        </div>
        <div class="auth-card">
            <?php if ($stage === 'done'): ?>
                <?php if ($resetUrl): ?>
                    <div class="alert alert-success">If an account exists for that email, a reset link has been generated.</div>
                    <p class="muted">For local development (no mail server), use the link below to reset your password:</p>
                    <p><a class="btn btn-primary btn-block" href="<?php echo e($resetUrl); ?>">Continue to password reset</a></p>
                <?php else: ?>
                    <div class="alert alert-success">If an account exists for that email, a reset link has been generated.</div>
                <?php endif; ?>
                <div class="auth-links"><a href="<?php echo e(base_url('login.php')); ?>">Back to sign in</a></div>
            <?php elseif ($stage === 'reset'): ?>
                <h2>Reset password</h2>
                <p class="muted">Resetting password for <strong><?php echo e($email); ?></strong></p>
                <?php if ($error): ?><div class="alert alert-error"><?php echo e($error); ?></div><?php endif; ?>
                <form method="post" action="<?php echo e(base_url('forgot-password.php?token=' . urlencode($token))); ?>">
                    <?php echo csrf_field(); ?>
                    <div class="field">
                        <label for="new_password">New password (min. 8 characters)</label>
                        <input type="password" id="new_password" name="new_password" required minlength="8">
                    </div>
                    <div class="field">
                        <label for="confirm_password">Confirm password</label>
                        <input type="password" id="confirm_password" name="confirm_password" required minlength="8">
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Update Password</button>
                </form>
            <?php else: ?>
                <h2>Forgot password</h2>
                <?php if ($error): ?><div class="alert alert-error"><?php echo e($error); ?></div><?php endif; ?>
                <form method="post" action="<?php echo e(base_url('forgot-password.php')); ?>">
                    <?php echo csrf_field(); ?>
                    <div class="field">
                        <label for="email">Email address</label>
                        <input type="email" id="email" name="email" value="<?php echo e($email); ?>" required autofocus>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Request Reset Link</button>
                </form>
                <div class="auth-links"><a href="<?php echo e(base_url('login.php')); ?>">Back to sign in</a></div>
            <?php endif; ?>
        </div>
    </div>
    <script src="<?php echo e(base_url('assets/js/pwa.js')); ?>"></script>
</body>
</html>
