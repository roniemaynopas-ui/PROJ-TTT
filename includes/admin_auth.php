<?php
/**
 * MatiSafe - Administrator authentication guard.
 * Require an active administrator session for every /admin page.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

/** Require a logged-in administrator; others are bounced to login. */
function require_admin(): void
{
    require_login();
    if (current_role() !== 'admin') {
        if (current_role() === 'resident') {
            redirect(base_url('resident/dashboard.php'));
        }
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
}

/** Is the current logged-in user an administrator? */
function is_admin(): bool
{
    return is_logged_in() && ($_SESSION['role'] ?? '') === 'admin';
}

/** Fetch the full admin row from the DB. */
function current_admin_row(): array
{
    if (!is_admin()) {
        return [];
    }
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch() ?: [];
}

/**
 * Prevent an administrator from removing their own last admin access.
 * Returns true if downgrading $userId to non-admin would leave zero admins.
 */
function would_remove_last_admin(int $userId): bool
{
    $stmt = db()->prepare(
        "SELECT COUNT(*) AS cnt FROM users WHERE role = 'admin' AND status = 'active'"
    );
    $stmt->execute();
    $total = (int) $stmt->fetchColumn();
    $stmt = db()->prepare("SELECT role FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $role = $stmt->fetchColumn();
    return ($total <= 1) && ($role === 'admin');
}
