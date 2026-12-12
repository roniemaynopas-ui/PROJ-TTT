<?php
/**
 * MatiSafe - Database Configuration (PDO)
 * ---------------------------------------------------------------
 * Edit the connection constants below to match your local MySQL setup.
 *
 * Local setup shown in the MatiSafe instructions:
 *   Host:     127.0.0.1
 *   Port:     3308
 *   Database: matisafe_db
 *   Username: root
 *   Password: (empty)
 */
declare(strict_types=1);

define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3308);
define('DB_NAME', 'matisafe_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Returns a shared PDO connection. Reuses a static instance per request.
 *
 * @return PDO
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        // Never expose raw SQL errors to end users in production.
        http_response_code(500);
        if (defined('DEBUG_DB') && DEBUG_DB) {
            die('Database connection failed: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
        }
        die('MatiSafe cannot connect to the database. Please verify that MySQL is running and that the credentials in config/database.php are correct.');
    }

    return $pdo;
}
