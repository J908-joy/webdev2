<?php
/**
 * EliteCare configuration — EXAMPLE FILE
 *
 * Copy this file to `config.local.php` in the same folder and edit the values.
 * `config.local.php` is git-ignored, so your password never reaches GitHub.
 *
 *     copy config.example.php config.local.php        (Windows)
 *     cp config.example.php config.local.php          (macOS / Linux)
 *
 * Anything you leave out falls back to the defaults in includes/config.php,
 * or to the matching ELITECARE_* environment variable.
 */

return [
    'app' => [
        // Set both to true once the site is served over HTTPS.
        'require_https' => false,
        'enable_hsts' => false,
        // Sessions end after this many seconds of inactivity (1800 = 30 min).
        'session_lifetime' => 1800,
        'timezone' => 'Africa/Nairobi',
    ],

    'db' => [
        'driver' => 'mysql',
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'elitecare',
        // XAMPP's default account. Change both if you created a MySQL user.
        'user' => 'root',
        'password' => '',
        // true = fall back to a local SQLite file if MySQL is unreachable
        // (handy while learning, turn it off for the final submission).
        'allow_fallback' => true,
    ],

    'admin' => [
        // The administrator is created automatically the first time a page loads.
        'email' => 'admin@elitecare.test',
        'name' => 'Hospital Administrator',
        // Either a plain password (hashed on first use) ...
        'password' => 'AdminPassword123',
        // ... or a ready-made hash from:
        // php -r 'echo password_hash("YourStrongPassword", PASSWORD_DEFAULT);'
        'password_hash' => '',
    ],

    'security' => [
        // 32 or more random characters. Used to hash IP addresses for rate limiting.
        // Generate one with:  php -r 'echo bin2hex(random_bytes(32));'
        'key' => 'change-me-to-a-32-character-random-string',
    ],
];
