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

$localConfigFile = __DIR__ . '/database.local.php';
$localConfig = [];
if (is_file($localConfigFile)) {
    $loadedConfig = require $localConfigFile;
    if (!is_array($loadedConfig)) {
        throw new RuntimeException('config/database.local.php must return a database configuration array.');
    }
    $localConfig = $loadedConfig;
}

$environmentConfig = [
    'host' => getenv('MATISAFE_DB_HOST'),
    'port' => getenv('MATISAFE_DB_PORT'),
    'name' => getenv('MATISAFE_DB_NAME'),
    'user' => getenv('MATISAFE_DB_USER'),
    'pass' => getenv('MATISAFE_DB_PASS'),
    'charset' => getenv('MATISAFE_DB_CHARSET'),
];
$defaults = [
    'host' => '127.0.0.1',
    'port' => 3308,
    'name' => 'matisafe_db',
    'user' => 'root',
    'pass' => '',
    'charset' => 'utf8mb4',
];
$databaseConfig = [];
foreach ($defaults as $key => $default) {
    $environmentValue = $environmentConfig[$key];
    $localValue = $localConfig[$key] ?? null;
    $databaseConfig[$key] = $environmentValue !== false && $environmentValue !== ''
        ? $environmentValue
        : ($localValue !== null ? $localValue : $default);
}

$databasePort = filter_var($databaseConfig['port'], FILTER_VALIDATE_INT);
if ($databasePort === false || $databasePort < 1 || $databasePort > 65535) {
    throw new RuntimeException('The MatiSafe database port must be an integer between 1 and 65535.');
}

define('DB_HOST', (string) $databaseConfig['host']);
define('DB_PORT', $databasePort);
define('DB_NAME', (string) $databaseConfig['name']);
define('DB_USER', (string) $databaseConfig['user']);
define('DB_PASS', (string) $databaseConfig['pass']);
define('DB_CHARSET', (string) $databaseConfig['charset']);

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
