<?php
declare(strict_types=1);

/**
 * Sessions, login / logout, remember-me cookies and rate limiting.
 */

function current_user(): ?array
{
    static $user = false;

    if ($user !== false) {
        return $user;
    }

    $user = null;

    if (isset($_SESSION['user_id'])) {
        $statement = db()->prepare(
            'SELECT id, full_name, email, role, is_active FROM users WHERE id = :id LIMIT 1'
        );
        $statement->execute([':id' => (int) $_SESSION['user_id']]);
        $row = $statement->fetch();
        if ($row && (int) $row['is_active'] === 1) {
            $user = [
                'id' => (int) $row['id'],
                'fullName' => (string) $row['full_name'],
                'email' => (string) $row['email'],
                'role' => (string) $row['role'],
            ];
        } else {
            unset($_SESSION['user_id'], $_SESSION['role']);
        }
    }

    if ($user === null) {
        $user = login_from_remember_cookie();
    }

    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    $user = current_user();

    return $user !== null && $user['role'] === 'admin';
}

/** Send anonymous visitors to the sign-in page. */
function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        $next = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
        redirect('login.php?next=' . urlencode($next));
    }

    return $user;
}

/** Administrator-only pages (billing, reports, staff, patients, export). */
function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        render_error_page(
            'Administrators only',
            'That page is restricted to hospital administrators. Sign in with an administrator account to continue.'
        );
        exit;
    }

    return $user;
}

function establish_session(array $row): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $row['id'];
    $_SESSION['role'] = (string) $row['role'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['last_activity'] = time();
}

function sign_out(): void
{
    if (!empty($_SESSION['user_id'])) {
        forget_remember_token((int) $_SESSION['user_id']);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => 'Lax',
        ]);
    }
    session_destroy();
}

// ---------------------------------------------------------------------------
// Remember-me cookies (a signed selector/validator pair, never the password)
// ---------------------------------------------------------------------------

function remember_cookie_name(): string
{
    return 'elitecare_remember';
}

function issue_remember_token(int $userId): void
{
    $selector = bin2hex(random_bytes(9));
    $validator = bin2hex(random_bytes(32));
    $expires = time() + ((int) config('security.remember_days') * 86400);

    $statement = db()->prepare(
        'INSERT INTO remember_tokens (user_id, selector, validator_hash, expires_at) VALUES (?, ?, ?, ?)'
    );
    $statement->execute([
        $userId,
        $selector,
        hash('sha256', $validator),
        date('Y-m-d H:i:s', $expires),
    ]);

    setcookie(remember_cookie_name(), $selector . ':' . $validator, [
        'expires' => $expires,
        'path' => '/',
        'httponly' => true,
        'secure' => is_https(),
        'samesite' => 'Lax',
    ]);
}

function login_from_remember_cookie(): ?array
{
    $cookie = $_COOKIE[remember_cookie_name()] ?? '';
    if (!is_string($cookie) || !str_contains($cookie, ':')) {
        return null;
    }

    [$selector, $validator] = explode(':', $cookie, 2);
    if (preg_match('/^[a-f0-9]{18}$/', $selector) !== 1 || preg_match('/^[a-f0-9]{64}$/', $validator) !== 1) {
        return null;
    }

    $statement = db()->prepare(
        'SELECT u.id, u.full_name, u.email, u.role, u.is_active
         FROM remember_tokens t JOIN users u ON u.id = t.user_id
         WHERE t.selector = ? AND t.validator_hash = ? AND t.expires_at > ? LIMIT 1'
    );
    $statement->execute([$selector, hash('sha256', $validator), date('Y-m-d H:i:s')]);
    $row = $statement->fetch();

    if (!$row || (int) $row['is_active'] !== 1) {
        setcookie(remember_cookie_name(), '', ['expires' => time() - 3600, 'path' => '/']);
        return null;
    }

    // Rotate the token on every use so a stolen cookie is single-use.
    $statement = db()->prepare('DELETE FROM remember_tokens WHERE selector = ?');
    $statement->execute([$selector]);
    establish_session($row);
    issue_remember_token((int) $row['id']);

    return [
        'id' => (int) $row['id'],
        'fullName' => (string) $row['full_name'],
        'email' => (string) $row['email'],
        'role' => (string) $row['role'],
    ];
}

function forget_remember_token(int $userId): void
{
    $cookie = $_COOKIE[remember_cookie_name()] ?? '';
    if (is_string($cookie) && str_contains($cookie, ':')) {
        [$selector] = explode(':', $cookie, 2);
        $statement = db()->prepare('DELETE FROM remember_tokens WHERE selector = ?');
        $statement->execute([$selector]);
    }
    $statement = db()->prepare('DELETE FROM remember_tokens WHERE user_id = ?');
    $statement->execute([$userId]);
    setcookie(remember_cookie_name(), '', ['expires' => time() - 3600, 'path' => '/']);
}

// ---------------------------------------------------------------------------
// Rate limiting (per hashed client IP, stored in the database)
// ---------------------------------------------------------------------------

function ip_hash(): string
{
    $secret = (string) config('security.key');
    if (strlen($secret) < 32) {
        // A stable per-install secret so local development still works.
        $secret = hash('sha256', 'elitecare-local-development-key');
    }

    return hash_hmac('sha256', client_ip(), $secret);
}

/**
 * Count one attempt and refuse if the limit for the window is reached.
 */
function rate_limit(string $eventType, int $window, int $maximum): void
{
    $pdo = db();
    $hash = ip_hash();
    $now = time();

    $pdo->prepare('DELETE FROM auth_events WHERE occurred_at < ?')->execute([$now - 86400]);

    $statement = $pdo->prepare(
        'SELECT COUNT(*) FROM auth_events WHERE ip_hash = ? AND event_type = ? AND occurred_at >= ?'
    );
    $statement->execute([$hash, $eventType, $now - $window]);
    $attempts = (int) $statement->fetchColumn();

    if ($attempts >= $maximum) {
        $statement = $pdo->prepare(
            'SELECT MIN(occurred_at) FROM auth_events WHERE ip_hash = ? AND event_type = ? AND occurred_at >= ?'
        );
        $statement->execute([$hash, $eventType, $now - $window]);
        $oldest = (int) $statement->fetchColumn();
        header('Retry-After: ' . max(1, $oldest + $window - $now));
        http_response_code(429);
        render_error_page(
            'Too many attempts',
            'Too many attempts from this device. Please wait a few minutes and try again.'
        );
        exit;
    }

    $pdo->prepare('INSERT INTO auth_events (ip_hash, event_type, occurred_at) VALUES (?, ?, ?)')
        ->execute([$hash, $eventType, $now]);
}

function clear_rate_limit(string $eventType): void
{
    db()->prepare('DELETE FROM auth_events WHERE ip_hash = ? AND event_type = ?')
        ->execute([ip_hash(), $eventType]);
}

/**
 * Verify credentials. Returns the user row or NULL.
 */
function attempt_login(string $email, string $password): ?array
{
    $statement = db()->prepare(
        'SELECT id, full_name, email, password_hash, role, is_active FROM users WHERE email = ? LIMIT 1'
    );
    $statement->execute([strtolower($email)]);
    $row = $statement->fetch();

    if (!$row || !password_verify($password, (string) $row['password_hash'])) {
        return null;
    }
    if ((int) $row['is_active'] !== 1) {
        return null;
    }

    return $row;
}

/**
 * Register a patient. Returns [user row|null, error message|null].
 *
 * @return array{0: array|null, 1: string|null}
 */
function register_patient(string $fullName, string $email, string $password): array
{
    $email = strtolower($email);

    $statement = db()->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $statement->execute([$email]);
    if ($statement->fetch()) {
        return [null, 'An account with that email address already exists.'];
    }

    try {
        $statement = db()->prepare(
            'INSERT INTO users (full_name, email, password_hash, role, is_active) VALUES (?, ?, ?, \'patient\', 1)'
        );
        $statement->execute([$fullName, $email, password_hash($password, PASSWORD_DEFAULT)]);
    } catch (PDOException $exception) {
        if ($exception->getCode() === '23000') {
            return [null, 'An account with that email address already exists.'];
        }
        throw $exception;
    }

    $id = (int) db()->lastInsertId();

    return [['id' => $id, 'full_name' => $fullName, 'email' => $email, 'role' => 'patient'], null];
}

function update_password(int $userId, string $newPassword): void
{
    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId]);
}
