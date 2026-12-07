<?php
declare(strict_types=1);

function isHttpsRequest(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }

    $trustedProxyIp = getenv('ELITECARE_TRUSTED_PROXY_IP');
    $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
    return is_string($trustedProxyIp) && $trustedProxyIp !== ''
        && is_string($remoteAddress) && hash_equals($trustedProxyIp, $remoteAddress)
        && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

$httpsRequired = getenv('ELITECARE_REQUIRE_HTTPS') === '1';
$hstsEnabled = getenv('ELITECARE_ENABLE_HSTS') === '1';
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.gc_maxlifetime', '1800');
session_name('elitecare_session');
session_set_cookie_params([
    'httponly' => true,
    'secure' => $httpsRequired || isHttpsRequest(),
    'samesite' => 'Lax',
    'path' => '/',
]);
session_start();
$now = time();
if (isset($_SESSION['last_activity']) && $now - (int) $_SESSION['last_activity'] > 1800) {
    $_SESSION = [];
    session_regenerate_id(true);
}
$_SESSION['last_activity'] = $now;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if ($hstsEnabled && isHttpsRequest()) {
    header('Strict-Transport-Security: max-age=31536000');
}

function respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
    exit;
}

if ($httpsRequired && !isHttpsRequest()) {
    respond(426, ['error' => 'HTTPS is required.']);
}

function requiredString(array $data, string $key, int $maxLength): string
{
    $value = $data[$key] ?? null;
    if (!is_string($value)) {
        respond(422, ['error' => "Please provide a valid {$key}."]);
    }

    $value = trim($value);
    $characterCount = preg_match_all('/./us', $value);
    if ($characterCount === false || $characterCount === 0 || $characterCount > $maxLength) {
        respond(422, ['error' => "Please provide a valid {$key}."]);
    }

    return $value;
}

function requestData(): array
{
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 16384) {
        respond(413, ['error' => 'Request body is too large.']);
    }

    $contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($contentType !== 'application/json') {
        respond(415, ['error' => 'Content-Type must be application/json.']);
    }

    $raw = file_get_contents('php://input');
    $data = json_decode($raw === false ? '' : $raw, true);
    if (!is_array($data)) {
        respond(400, ['error' => 'Request body must be valid JSON.']);
    }
    return $data;
}

function database(): PDO
{
    $configuredPath = getenv('ELITECARE_DB_PATH');
    $databasePath = $configuredPath !== false && $configuredPath !== ''
        ? $configuredPath
        : dirname(__DIR__) . DIRECTORY_SEPARATOR . 'elitecare-data' . DIRECTORY_SEPARATOR . 'hospital.sqlite';
    $directory = dirname($databasePath);

    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Unable to create the database directory.');
    }

    $pdo = new PDO('sqlite:' . $databasePath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            full_name TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE COLLATE NOCASE,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL CHECK (role IN (\'admin\', \'patient\')),
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS appointments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            patient_name TEXT NOT NULL,
            patient_email TEXT NOT NULL,
            patient_phone TEXT NOT NULL,
            doctor TEXT NOT NULL,
            appointment_date TEXT NOT NULL,
            appointment_time TEXT NOT NULL,
            reason TEXT NOT NULL DEFAULT \'\',
            status TEXT NOT NULL DEFAULT \'Confirmed\',
            created_by_user_id INTEGER REFERENCES users(id),
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (doctor, appointment_date, appointment_time)
        )'
    );
    $appointmentColumns = $pdo->query('PRAGMA table_info(appointments)')->fetchAll();
    $hasOwnerColumn = false;
    foreach ($appointmentColumns as $column) {
        if ($column['name'] === 'created_by_user_id') {
            $hasOwnerColumn = true;
            break;
        }
    }
    if (!$hasOwnerColumn) {
        $pdo->exec('ALTER TABLE appointments ADD COLUMN created_by_user_id INTEGER REFERENCES users(id)');
    }
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS bills (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            patient_name TEXT NOT NULL,
            consultation_fee REAL NOT NULL,
            medical_fee REAL NOT NULL,
            total_amount REAL NOT NULL,
            payment_method TEXT NOT NULL,
            payment_status TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS auth_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ip_hash TEXT NOT NULL,
            event_type TEXT NOT NULL,
            occurred_at INTEGER NOT NULL
        )'
    );
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_auth_events_window ON auth_events (ip_hash, event_type, occurred_at)');

    $adminEmail = getenv('ELITECARE_ADMIN_EMAIL');
    $adminPasswordHash = getenv('ELITECARE_ADMIN_PASSWORD_HASH');
    $passwordInfo = is_string($adminPasswordHash) ? password_get_info($adminPasswordHash) : [];
    if ($adminEmail !== false && filter_var($adminEmail, FILTER_VALIDATE_EMAIL)
        && $adminPasswordHash !== false && !empty($passwordInfo['algo'])) {
        $adminName = getenv('ELITECARE_ADMIN_NAME');
        $statement = $pdo->prepare(
            'INSERT INTO users (full_name, email, password_hash, role)
             VALUES (:full_name, :email, :password_hash, \'admin\')
             ON CONFLICT(email) DO UPDATE SET
                full_name = excluded.full_name,
                password_hash = excluded.password_hash,
                role = \'admin\''
        );
        $statement->execute([
            ':full_name' => is_string($adminName) && trim($adminName) !== '' ? trim($adminName) : 'Administrator',
            ':email' => strtolower(trim($adminEmail)),
            ':password_hash' => $adminPasswordHash,
        ]);
    }

    return $pdo;
}

function validDate(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $date !== false
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $date->format('Y-m-d') === $value
        && $value >= (new DateTimeImmutable('today'))->format('Y-m-d');
}

function recordAuthEvent(PDO $pdo, string $eventType): string
{
    $address = $_SERVER['REMOTE_ADDR'] ?? '';
    $secret = getenv('ELITECARE_SECURITY_KEY');
    if (!is_string($address) || filter_var($address, FILTER_VALIDATE_IP) === false
        || !is_string($secret) || strlen($secret) < 32) {
        throw new RuntimeException('A valid client IP and 32-character ELITECARE_SECURITY_KEY are required.');
    }

    $ipHash = hash_hmac('sha256', $address, $secret);
    $now = time();
    $pdo->prepare('DELETE FROM auth_events WHERE occurred_at < :expiry')
        ->execute([':expiry' => $now - 86400]);

    $window = $eventType === 'login' ? 900 : 3600;
    $maximum = $eventType === 'login' ? 8 : 5;
    $statement = $pdo->prepare(
        'INSERT INTO auth_events (ip_hash, event_type, occurred_at)
         SELECT :ip_hash, :event_type, :occurred_at
         WHERE (
            SELECT COUNT(*) FROM auth_events
            WHERE ip_hash = :rate_ip AND event_type = :rate_type AND occurred_at >= :cutoff
         ) < :maximum'
    );
    $statement->execute([
        ':ip_hash' => $ipHash,
        ':event_type' => $eventType,
        ':occurred_at' => $now,
        ':rate_ip' => $ipHash,
        ':rate_type' => $eventType,
        ':cutoff' => $now - $window,
        ':maximum' => $maximum,
    ]);

    if ($statement->rowCount() === 0) {
        $statement = $pdo->prepare(
            'SELECT MIN(occurred_at) FROM auth_events
             WHERE ip_hash = :ip_hash AND event_type = :event_type AND occurred_at >= :cutoff'
        );
        $statement->execute([
            ':ip_hash' => $ipHash,
            ':event_type' => $eventType,
            ':cutoff' => $now - $window,
        ]);
        $oldestAttempt = (int) $statement->fetchColumn();
        $retryAfter = max(1, $oldestAttempt + $window - $now);
        header('Retry-After: ' . $retryAfter);
        respond(429, ['error' => 'Too many attempts. Please wait before trying again.']);
    }

    return $ipHash;
}

function csrfToken(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function requireCsrfToken(): void
{
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';
    if (!is_string($provided) || !is_string($expected) || $expected === '' || !hash_equals($expected, $provided)) {
        respond(403, ['error' => 'Your session has expired. Refresh the page and try again.']);
    }
}

function establishSession(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'fullName' => $user['full_name'],
        'email' => $user['email'],
        'role' => $user['role'],
    ];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function handleAuth(PDO $pdo, string $method): void
{
    $action = $_GET['action'] ?? '';

    if ($action === 'me' && $method === 'GET') {
        respond(200, [
            'data' => [
                'user' => $_SESSION['user'] ?? null,
                'csrfToken' => csrfToken(),
            ],
        ]);
    }

    if (!in_array($action, ['login', 'register', 'logout'], true) || $method !== 'POST') {
        header('Allow: GET, POST');
        respond(405, ['error' => 'Unsupported authentication action.']);
    }
    requireCsrfToken();

    if ($action === 'logout') {
        $_SESSION = [];
        session_destroy();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'httponly' => true,
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'samesite' => 'Lax',
            'path' => '/',
        ]);
        respond(200, ['data' => ['loggedOut' => true]]);
    }

    $ipHash = recordAuthEvent($pdo, $action);
    $data = requestData();
    $email = strtolower(requiredString($data, 'email', 254));
    $password = $data['password'] ?? null;
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !is_string($password)
        || strlen($password) > 72 || strpos($password, "\0") !== false) {
        respond(422, ['error' => 'Enter a valid email address and password.']);
    }

    if ($action === 'register') {
        $fullName = requiredString($data, 'fullName', 120);
        $passwordLength = preg_match_all('/./us', $password);
        if (preg_match('/^.{3,120}$/us', $fullName) !== 1
            || $passwordLength === false || $passwordLength < 12) {
            respond(422, ['error' => 'Use a name of at least 3 characters and a password of at least 12 characters (maximum 72 bytes).']);
        }

        try {
            $statement = $pdo->prepare(
                'INSERT INTO users (full_name, email, password_hash, role)
                 VALUES (:full_name, :email, :password_hash, \'patient\')'
            );
            $statement->execute([
                ':full_name' => $fullName,
                ':email' => $email,
                ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                respond(409, ['error' => 'An account with that email already exists.']);
            }
            throw $exception;
        }

        $statement = $pdo->prepare('SELECT id, full_name, email, role FROM users WHERE email = :email');
        $statement->execute([':email' => $email]);
        establishSession($statement->fetch());
        respond(201, ['data' => ['user' => $_SESSION['user'], 'csrfToken' => $_SESSION['csrf_token']]]);
    }

    $statement = $pdo->prepare('SELECT id, full_name, email, password_hash, role FROM users WHERE email = :email');
    $statement->execute([':email' => $email]);
    $user = $statement->fetch();
    if (!$user || !password_verify($password, $user['password_hash'])) {
        respond(401, ['error' => 'Email or password is incorrect.']);
    }

    $pdo->prepare('DELETE FROM auth_events WHERE ip_hash = :ip_hash AND event_type = \'login\'')
        ->execute([':ip_hash' => $ipHash]);
    establishSession($user);
    respond(200, ['data' => ['user' => $_SESSION['user'], 'csrfToken' => $_SESSION['csrf_token']]]);
}

$resource = $_GET['resource'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($resource, ['auth', 'appointments', 'billing'], true)) {
    respond(404, ['error' => 'Unknown API resource.']);
}
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    respond(405, ['error' => 'Method not allowed.']);
}

try {
    $pdo = database();

    if ($resource === 'auth') {
        handleAuth($pdo, $method);
    }

    $user = $_SESSION['user'] ?? null;
    if (!is_array($user)) {
        respond(401, ['error' => 'Please sign in to continue.']);
    }
    if ($method === 'POST') {
        requireCsrfToken();
    }
    if ($resource === 'billing' && $user['role'] !== 'admin') {
        respond(403, ['error' => 'Billing is available to administrators only.']);
    }

    if ($method === 'GET') {
        if ($resource === 'appointments') {
            if ($user['role'] === 'admin') {
                $rows = $pdo->query(
                    'SELECT id, patient_name AS patientName, doctor, appointment_date AS appointmentDate,
                            appointment_time AS appointmentTime, reason, status
                     FROM appointments ORDER BY appointment_date, appointment_time, id'
                )->fetchAll();
            } else {
                $statement = $pdo->prepare(
                    'SELECT id, patient_name AS patientName, doctor, appointment_date AS appointmentDate,
                            appointment_time AS appointmentTime, reason, status
                     FROM appointments WHERE created_by_user_id = :user_id
                     ORDER BY appointment_date, appointment_time, id'
                );
                $statement->execute([':user_id' => $user['id']]);
                $rows = $statement->fetchAll();
            }
        } else {
            $rows = $pdo->query(
                'SELECT id, patient_name AS patientName, total_amount AS totalAmount,
                        payment_method AS paymentMethod, payment_status AS paymentStatus
                 FROM bills ORDER BY id DESC'
            )->fetchAll();
        }
        respond(200, ['data' => $rows]);
    }

    $data = requestData();
    if ($resource === 'appointments') {
        if ($user['role'] === 'admin') {
            $name = requiredString($data, 'patientName', 120);
            $email = requiredString($data, 'patientEmail', 254);
        } else {
            $name = $user['fullName'];
            $email = $user['email'];
        }
        $phone = requiredString($data, 'patientPhone', 32);
        $doctor = requiredString($data, 'doctor', 120);
        $date = requiredString($data, 'appointmentDate', 10);
        $time = requiredString($data, 'appointmentTime', 5);
        $reason = $data['reason'] ?? '';

        $doctors = [
            'Dr.David Raya (cardiology)',
            'Dr.Jane Wanjiku (pediatrics)',
            'Dr.Michael Otieno (General Medicine)',
            'Dr.Alice Njeri (Dermatology)',
            'Dr.John Mwangi (Orthopedics)',
        ];
        if (preg_match('/^.{3,120}$/us', $name) !== 1 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || !preg_match('/^\+?[0-9\s()-]{7,32}$/', $phone)
            || !in_array($doctor, $doctors, true)
            || !validDate($date)
            || !preg_match('/^(?:(?:09|1[0-6]):[0-5][0-9]|17:00)$/', $time)
            || !is_string($reason) || preg_match('/^.{0,1000}$/us', $reason) !== 1) {
            respond(422, ['error' => 'Please check the appointment details and try again.']);
        }

        try {
            $statement = $pdo->prepare(
                'INSERT INTO appointments
                    (patient_name, patient_email, patient_phone, doctor, appointment_date, appointment_time, reason, created_by_user_id)
                 VALUES (:name, :email, :phone, :doctor, :date, :time, :reason, :user_id)'
            );
            $statement->execute([
                ':name' => $name,
                ':email' => $email,
                ':phone' => $phone,
                ':doctor' => $doctor,
                ':date' => $date,
                ':time' => $time,
                ':reason' => trim($reason),
                ':user_id' => $user['id'],
            ]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                respond(409, ['error' => 'That specialist already has an appointment at this date and time.']);
            }
            throw $exception;
        }

        respond(201, ['data' => ['id' => (int) $pdo->lastInsertId()]]);
    }

    $name = requiredString($data, 'patientName', 120);
    $consultationFee = $data['consultationFee'] ?? null;
    $medicalFee = $data['medicalFee'] ?? null;
    $paymentMethod = $data['paymentMethod'] ?? null;
    $paymentStatus = $data['paymentStatus'] ?? null;
    $methods = ['Mobile Money', 'Cash', 'Card', 'Insurance'];
    $statuses = ['Paid', 'Unpaid'];

    if (preg_match('/^.{3,120}$/us', $name) !== 1
        || !is_numeric($consultationFee) || !is_finite((float) $consultationFee)
        || (float) $consultationFee < 0 || (float) $consultationFee > 999999999
        || !is_numeric($medicalFee) || !is_finite((float) $medicalFee)
        || (float) $medicalFee < 0 || (float) $medicalFee > 999999999
        || !is_string($paymentMethod) || !in_array($paymentMethod, $methods, true)
        || !is_string($paymentStatus) || !in_array($paymentStatus, $statuses, true)) {
        respond(422, ['error' => 'Please check the billing details and try again.']);
    }

    $consultationFee = round((float) $consultationFee, 2);
    $medicalFee = round((float) $medicalFee, 2);
    $totalAmount = round($consultationFee + $medicalFee, 2);
    $statement = $pdo->prepare(
        'INSERT INTO bills
            (patient_name, consultation_fee, medical_fee, total_amount, payment_method, payment_status)
         VALUES (:name, :consultation_fee, :medical_fee, :total_amount, :payment_method, :payment_status)'
    );
    $statement->execute([
        ':name' => $name,
        ':consultation_fee' => $consultationFee,
        ':medical_fee' => $medicalFee,
        ':total_amount' => $totalAmount,
        ':payment_method' => $paymentMethod,
        ':payment_status' => $paymentStatus,
    ]);

    respond(201, ['data' => ['id' => (int) $pdo->lastInsertId(), 'totalAmount' => $totalAmount]]);
} catch (Throwable $exception) {
    error_log('EliteCare API error: ' . $exception->getMessage());
    respond(500, ['error' => 'The request could not be completed. Please try again later.']);
}
