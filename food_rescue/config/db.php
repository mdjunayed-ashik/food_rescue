<?php
// config/db.php - database connection (PDO).
// Settings come from environment variables or from a ".env" file in the project folder.
// The ".env" file is NEVER uploaded to GitHub (see .gitignore): copy ".env.example" to ".env" and edit it.
// Without any .env the XAMPP defaults are used (localhost, root, empty password).
// DBMS concept: one shared PDO connection; prepared statements (used everywhere) prevent SQL injection.

date_default_timezone_set('Asia/Dhaka');

$envFile = __DIR__ . '/../.env';
if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) { continue; }
        list($k, $v) = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v);
        if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && substr($v, -1) === $v[0]) { $v = substr($v, 1, -1); }
        if ($k !== '' && getenv($k) === false) { putenv($k . '=' . $v); }
    }
}
function env_value(string $key, string $default = ''): string {
    $v = getenv($key);
    return ($v === false || $v === '') ? $default : $v;
}

define('APP_ENV', env_value('APP_ENV', 'local'));                 // local | production
define('DB_HOST', env_value('DB_HOST', 'localhost'));
define('DB_PORT', env_value('DB_PORT', '3306'));
define('DB_NAME', env_value('DB_NAME', 'smart_food_rescue_db'));
define('DB_USER', env_value('DB_USER', 'root'));                  // XAMPP default
define('DB_PASS', env_value('DB_PASS', ''));                      // XAMPP default is empty
$baseUrl = getenv('BASE_URL');                                    // folder inside htdocs ('' when the site is in the web root)
define('BASE_URL', $baseUrl === false ? '/food_rescue' : rtrim($baseUrl, '/'));

if (APP_ENV === 'production') {                                   // never show PHP errors to visitors
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,       // errors throw exceptions (needed for ROLLBACK)
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,                        // real prepared statements
];
if (env_value('DB_SSL_CA') !== '') {                              // optional: cloud MySQL that requires SSL
    $options[PDO::MYSQL_ATTR_SSL_CA] = env_value('DB_SSL_CA');
}

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        $options
    );
    // Make MySQL NOW() / CURDATE() match Dhaka time (UTC+6), so safe_until and expiry checks use the same clock as PHP.
    $pdo->exec("SET time_zone = '+06:00'");
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    die(APP_ENV === 'production'
        ? 'The service is temporarily unavailable. Please try again later.'
        : 'Database connection failed: ' . htmlspecialchars($e->getMessage()));
}
