<?php
declare(strict_types=1);

/**
 * Central configuration.
 *
 * Every value can be overridden with an environment variable, so the same code
 * runs on XAMPP, on free shared hosting (000webhost / InfinityFree) and on
 * Render.com without edits.
 */

function env_value(string $key, ?string $fallback = null): ?string
{
    $value = getenv($key);
    if ($value === false || trim($value) === '') {
        return $fallback;
    }

    return trim($value);
}

/**
 * Read a configuration value using "dot" notation, e.g. config('db.name').
 */
function config(?string $path = null, mixed $fallback = null): mixed
{
    static $config = null;

    if ($config === null) {
        $driver = strtolower((string) env_value('ELITECARE_DB_DRIVER', 'mysql'));
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            $driver = 'mysql';
        }

        // The SQLite fallback lives in the system temp directory, which is
        // outside the web root on XAMPP and on shared hosting — so a stray
        // database file can never be downloaded over HTTP.
        $dataDir = (string) env_value('ELITECARE_DATA_DIR', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'elitecare-data');

        $config = [
            'app' => [
                'name' => (string) env_value('ELITECARE_APP_NAME', 'EliteCare Medical Hospital'),
                'timezone' => (string) env_value('ELITECARE_TIMEZONE', 'Africa/Nairobi'),
                // 30 minutes of inactivity ends the session.
                'session_lifetime' => (int) env_value('ELITECARE_SESSION_LIFETIME', '1800'),
                'data_dir' => $dataDir,
                // Set to 1 when the portal is served over HTTPS only.
                'require_https' => env_value('ELITECARE_REQUIRE_HTTPS', '0') === '1',
                'enable_hsts' => env_value('ELITECARE_ENABLE_HSTS', '0') === '1',
            ],
            'db' => [
                'driver' => $driver,
                'host' => (string) env_value('ELITECARE_DB_HOST', '127.0.0.1'),
                'port' => (int) env_value('ELITECARE_DB_PORT', '3306'),
                'name' => (string) env_value('ELITECARE_DB_NAME', 'elitecare'),
                'user' => (string) env_value('ELITECARE_DB_USER', 'root'),
                'password' => (string) env_value('ELITECARE_DB_PASSWORD', ''),
                'charset' => 'utf8mb4',
                // The MySQL database must already exist (XAMPP creates "elitecare"
                // for you with database/install.sql, or phpMyAdmin).
                'sqlite_path' => (string) env_value(
                    'ELITECARE_SQLITE_PATH',
                    $dataDir . DIRECTORY_SEPARATOR . 'hospital.sqlite'
                ),
                // Development convenience: if MySQL is unreachable, fall back to
                // a local SQLite file instead of showing an error page.
                'allow_fallback' => env_value('ELITECARE_DB_FALLBACK', '1') === '1',
            ],
            'security' => [
                // 32+ character secret used to hash client IP addresses.
                'key' => (string) env_value('ELITECARE_SECURITY_KEY', ''),
                'remember_days' => 30,
                'login_window' => 900,
                'login_max' => 8,
                'register_window' => 3600,
                'register_max' => 5,
            ],
            'admin' => [
                'email' => (string) env_value('ELITECARE_ADMIN_EMAIL', ''),
                'name' => (string) env_value('ELITECARE_ADMIN_NAME', 'Hospital Administrator'),
                // Either a password_hash() string ...
                'password_hash' => (string) env_value('ELITECARE_ADMIN_PASSWORD_HASH', ''),
                // ... or a plain password that is hashed on first use (XAMPP convenience).
                'password' => (string) env_value('ELITECARE_ADMIN_PASSWORD', ''),
            ],
        ];
    }

    // Optional local overrides (never committed — see .gitignore). This is the
    // supported way to configure the portal on shared hosting where setting
    // environment variables is not possible.
    $localFile = dirname(__DIR__) . '/config.local.php';
    if (is_file($localFile) && getenv('ELITECARE_IGNORE_LOCAL_CONFIG') !== '1') {
        $local = require $localFile;
        if (is_array($local)) {
            $config = array_replace_recursive($config, $local);
        }
    }

    if ($path === null) {
        return $config;
    }

    $value = $config;
    foreach (explode('.', $path) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $fallback;
        }
        $value = $value[$segment];
    }

    return $value;
}
