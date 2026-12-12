<?php
/**
 * MatiSafe - Authentication helpers (residents + shared login)
 * Handles session bootstrap, login, registration, logout, role checks.
 */
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    // Harden the session cookie.
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'secure'   => $secure,
        'samesite' => 'Lax',
    ]);
    session_name('MATISAFE_SESS');
    session_start();
}

/** Is a user currently logged in (any role)? */
function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

/** Current logged-in user's role, or empty string. */
function current_role(): string
{
    return $_SESSION['role'] ?? '';
}

/** Count UTF-8 characters even when the optional mbstring extension is unavailable. */
function auth_text_length(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }
    $count = preg_match_all('/./us', $value, $matches);
    return $count === false ? strlen($value) : $count;
}

/** Read scalar form values without allowing array input to trigger a type error. */
function auth_input_string(array $input, string $key): string
{
    $value = $input[$key] ?? '';
    return is_string($value) ? $value : '';
}

/** Require a logged-in user; otherwise redirect to login. */
function require_login(): void
{
    if (!is_logged_in()) {
        redirect(base_url('login.php'));
    }

    $stmt = db()->prepare(
        'SELECT id, full_name, email, phone, barangay_id, address, role, status
         FROM users WHERE id = ? LIMIT 1'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || $user['status'] !== 'active') {
        do_logout();
        redirect(base_url('login.php?account=inactive'));
    }

    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['phone'] = $user['phone'];
    $_SESSION['barangay_id'] = $user['barangay_id'] === null ? null : (int) $user['barangay_id'];
    $_SESSION['address'] = $user['address'];
    $_SESSION['role'] = $user['role'];
}

/** Require the logged-in user to be a resident; admins go to admin dashboard. */
function require_resident(): void
{
    require_login();
    if (current_role() === 'admin') {
        redirect(base_url('admin/dashboard.php'));
    }
    if (current_role() !== 'resident') {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
}

/** Attempt a login. Returns ['ok'=>bool,'error'=>string]. */
function attempt_login(string $email, string $password): array
{
    $email = trim(strtolower($email));
    if ($email === '' || $password === '') {
        return ['ok' => false, 'error' => 'Please enter your email and password.'];
    }
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        return ['ok' => false, 'error' => 'Invalid email or password.'];
    }
    if ($user['status'] !== 'active') {
        return ['ok' => false, 'error' => 'Your account is ' . $user['status'] . '. Please contact the administrator.'];
    }

    // Persist minimal session data only.
    session_regenerate_id(true);
    $_SESSION['user_id']   = (int) $user['id'];
    $_SESSION['role']      = $user['role'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['email']     = $user['email'];
    $_SESSION['phone'] = $user['phone'];
    $_SESSION['barangay_id'] = $user['barangay_id'] === null ? null : (int) $user['barangay_id'];
    $_SESSION['address'] = $user['address'];

    db()->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);
    log_audit('LOGIN', 'auth', 'User logged in: ' . $user['email']);
    return ['ok' => true, 'error' => ''];
}

/** Check a phone number's format and international digit length. */
function phone_number_is_valid(string $phone): bool
{
    if (!preg_match('/^\+?[0-9][0-9\s().-]{5,28}$/', $phone)) {
        return false;
    }
    $digits = preg_replace('/\D/', '', $phone);
    $digitCount = strlen($digits);
    return $digitCount >= 7 && $digitCount <= 15;
}

/** Register a new resident. Returns ['ok'=>bool,'error'=>string]. */
function register_resident(array $post): array
{
    $full   = trim(auth_input_string($post, 'full_name'));
    $email  = trim(strtolower(auth_input_string($post, 'email')));
    $phone  = trim(auth_input_string($post, 'phone'));
    $pass   = auth_input_string($post, 'password');
    $pass2  = auth_input_string($post, 'confirm_password');
    $bgyValue = filter_var($post['barangay_id'] ?? null, FILTER_VALIDATE_INT);
    $bgyId = $bgyValue === false || $bgyValue === null ? 0 : (int) $bgyValue;
    $addr   = trim(auth_input_string($post, 'address'));

    if ($full === '' || auth_text_length($full) < 3 || auth_text_length($full) > 150) {
        return ['ok' => false, 'error' => 'Please enter your full name.'];
    }
    if (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Please enter a valid email address.'];
    }
    if (!phone_number_is_valid($phone) || strlen($phone) > 30) {
        return ['ok' => false, 'error' => 'Please enter a valid phone number.'];
    }
    if (strlen($pass) < 8 || strlen($pass) > 72) {
        return ['ok' => false, 'error' => 'Password must be between 8 and 72 bytes.'];
    }
    if ($pass !== $pass2) {
        return ['ok' => false, 'error' => 'Passwords do not match.'];
    }
    if ($bgyId <= 0) {
        return ['ok' => false, 'error' => 'Please select your barangay.'];
    }
    if ($addr === '' || auth_text_length($addr) > 255) {
        return ['ok' => false, 'error' => 'Please enter your complete address.'];
    }

    // Ensure barangay exists.
    $chk = db()->prepare('SELECT id FROM barangays WHERE id = ?');
    $chk->execute([$bgyId]);
    if (!$chk->fetch()) {
        return ['ok' => false, 'error' => 'Selected barangay is invalid.'];
    }

    // Unique email check.
    $dup = db()->prepare('SELECT id FROM users WHERE email = ?');
    $dup->execute([$email]);
    if ($dup->fetch()) {
        return ['ok' => false, 'error' => 'An account with this email already exists.'];
    }

    $hash = password_hash($pass, PASSWORD_DEFAULT);
    $stmt = db()->prepare(
        'INSERT INTO users (full_name, email, phone, password_hash, role, barangay_id, address, status)
         VALUES (?,?,?, ?,\'resident\',?, ?,\'active\')'
    );
    try {
        $stmt->execute([$full, $email, $phone, $hash, $bgyId, $addr]);
    } catch (PDOException $exception) {
        if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
            return ['ok' => false, 'error' => 'An account with this email already exists.'];
        }
        throw $exception;
    }
    $uid = (int) db()->lastInsertId();
    log_audit('REGISTER', 'auth', 'New resident registered: ' . $email);
    return ['ok' => true, 'error' => '', 'user_id' => $uid];
}

/** Log the user out. */
function do_logout(): void
{
    if (!empty($_SESSION['user_id'])) {
        log_audit('LOGOUT', 'auth', 'User logged out.');
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', $p['secure'] ?? false, $p['httponly'] ?? false);
    }
    session_destroy();
}

/** Change the current user's password. Returns ['ok'=>bool,'error'=>string]. */
function change_password(string $current, string $new, string $confirm): array
{
    if (!is_logged_in()) {
        return ['ok' => false, 'error' => 'You must be logged in.'];
    }
    if (strlen($new) < 8 || strlen($new) > 72) {
        return ['ok' => false, 'error' => 'New password must be between 8 and 72 bytes.'];
    }
    if ($new !== $confirm) {
        return ['ok' => false, 'error' => 'New passwords do not match.'];
    }
    $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $row = $stmt->fetch();
    if (!$row || !password_verify($current, $row['password_hash'])) {
        return ['ok' => false, 'error' => 'Current password is incorrect.'];
    }
    $hash = password_hash($new, PASSWORD_DEFAULT);
    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $_SESSION['user_id']]);
    log_audit('PASSWORD_CHANGE', 'auth', 'User changed their password.');
    return ['ok' => true, 'error' => ''];
}

/** Update the current user's profile. */
function update_profile(string $fullName, string $phone, int $barangayId, string $address): array
{
    if (!is_logged_in()) {
        return ['ok' => false, 'error' => 'You must be logged in.'];
    }
    $fullName = trim($fullName);
    $phone = trim($phone);
    $address = trim($address);
    if (auth_text_length($fullName) < 3 || auth_text_length($fullName) > 150) {
        return ['ok' => false, 'error' => 'Please enter your full name.'];
    }
    if (!phone_number_is_valid($phone) || strlen($phone) > 30) {
        return ['ok' => false, 'error' => 'Please enter a valid phone number.'];
    }
    if ($barangayId <= 0) {
        return ['ok' => false, 'error' => 'Please select your barangay.'];
    }
    if ($address === '' || auth_text_length($address) > 255) {
        return ['ok' => false, 'error' => 'Please enter your complete address.'];
    }
    $barangay = db()->prepare('SELECT id FROM barangays WHERE id = ?');
    $barangay->execute([$barangayId]);
    if (!$barangay->fetch()) {
        return ['ok' => false, 'error' => 'Selected barangay is invalid.'];
    }
    db()->prepare('UPDATE users SET full_name = ?, phone = ?, barangay_id = ?, address = ? WHERE id = ?')
        ->execute([$fullName, $phone, $barangayId, $address, $_SESSION['user_id']]);
    $_SESSION['full_name'] = $fullName;
    $_SESSION['phone'] = $phone;
    $_SESSION['barangay_id'] = $barangayId;
    $_SESSION['address'] = $address;
    log_audit('PROFILE_UPDATE', 'auth', 'User updated their profile.');
    return ['ok' => true, 'error' => ''];
}
