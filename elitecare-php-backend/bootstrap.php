<?php
declare(strict_types=1);

/**
 * Bootstrap file included by every page.
 *
 * Loads configuration, starts a hardened session, opens the database and pulls
 * in the shared helpers. Safe to include more than once (the test harness
 * re-uses it), because the guard below returns early on the second include.
 */

if (defined('ELITECARE_BOOTSTRAPPED')) {
    return;
}
define('ELITECARE_BOOTSTRAPPED', true);

require_once __DIR__ . '/includes/config.php';

/**
 * Local HTTPS detection, needed before the helpers are loaded.
 *
 * Declared conditionally so that a second include of this file (the test
 * harness does that) cannot trigger a "cannot redeclare" fatal error.
 */
if (!function_exists('is_https_request_fallback')) {
    function is_https_request_fallback(): bool
    {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            return true;
        }

        $trustedProxy = getenv('ELITECARE_TRUSTED_PROXY_IP');

        return is_string($trustedProxy) && $trustedProxy !== ''
            && hash_equals($trustedProxy, (string) ($_SERVER['REMOTE_ADDR'] ?? ''))
            && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }
}

date_default_timezone_set((string) config('app.timezone'));

$secureCookie = (bool) config('app.require_https') || is_https_request_fallback();

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.gc_maxlifetime', (string) (int) config('app.session_lifetime'));

session_name('elitecare_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'secure' => $secureCookie,
    'samesite' => 'Lax',
]);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Idle timeout: 30 minutes by default.
$sessionLifetime = (int) config('app.session_lifetime');
if (isset($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > $sessionLifetime) {
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['timed_out'] = true;
}
$_SESSION['last_activity'] = time();

if (!headers_sent() && PHP_SAPI !== 'cli') {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

    if ((bool) config('app.enable_hsts') && $secureCookie) {
        header('Strict-Transport-Security: max-age=31536000');
    }

    if ((bool) config('app.require_https') && !$secureCookie) {
        http_response_code(426);
        exit('This site must be served over HTTPS.');
    }
}

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/validation.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
