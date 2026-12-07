<?php
declare(strict_types=1);

/**
 * Database connection and schema installation.
 *
 * MySQL is the primary database (XAMPP / 000webhost / InfinityFree / Render).
 * SQLite is kept only as an automatic development fallback so the project can
 * be demonstrated on a machine without a MySQL server running.
 */

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $driver = config('db.driver');
    $connection = null;
    $fallbackReason = '';

    if ($driver === 'mysql') {
        try {
            $connection = connect_mysql();
        } catch (PDOException $exception) {
            $fallbackReason = $exception->getMessage();
            error_log('EliteCare MySQL connection failed: ' . $exception->getMessage());
            if (!config('db.allow_fallback')) {
                throw new RuntimeException(
                    'Cannot connect to MySQL. Start MySQL in the XAMPP control panel and check '
                    . 'ELITECARE_DB_HOST / ELITECARE_DB_USER / ELITECARE_DB_PASSWORD.',
                    0,
                    $exception
                );
            }
        }
    }

    if ($connection === null) {
        $connection = connect_sqlite();
        if ($fallbackReason !== '') {
            // Surface the degraded state in the UI instead of failing silently.
            $GLOBALS['ELITECARE_DB_WARNING'] = 'MySQL is unreachable, so this copy is running on the local SQLite demo file. '
                . 'Start MySQL in XAMPP to use the real database. (' . $fallbackReason . ')';
        }
    }

    $connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $connection->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $connection->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

    install_schema($connection);
    seed_doctors($connection);
    provision_administrator($connection);

    $pdo = $connection;

    return $pdo;
}

function connect_mysql(): PDO
{
    $host = (string) config('db.host');
    $port = (int) config('db.port');
    $name = (string) config('db.name');
    $charset = (string) config('db.charset');
    $user = (string) config('db.user');
    $password = (string) config('db.password');

    try {
        return new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset),
            $user,
            $password,
            [PDO::ATTR_TIMEOUT => 5]
        );
    } catch (PDOException $exception) {
        // First run in XAMPP: the database does not exist yet. Create it so the
        // student never has to touch phpMyAdmin before opening the site.
        if (($exception->errorInfo[1] ?? 0) !== 1049) {
            throw $exception;
        }

        $server = new PDO(
            sprintf('mysql:host=%s;port=%d;charset=%s', $host, $port, $charset),
            $user,
            $password,
            [PDO::ATTR_TIMEOUT => 5]
        );
        $server->exec(sprintf(
            'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
            str_replace('`', '', $name)
        ));

        return new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset),
            $user,
            $password,
            [PDO::ATTR_TIMEOUT => 5]
        );
    }
}

function connect_sqlite(): PDO
{
    $path = (string) config('db.sqlite_path');
    $directory = dirname($path);

    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Unable to create the database directory: ' . $directory);
    }

    $pdo = new PDO('sqlite:' . $path);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');

    return $pdo;
}

/**
 * Create the tables if they do not exist yet. The DDL is written per driver so
 * that ids, dates and engines are native on both MySQL and SQLite.
 */
function install_schema(PDO $pdo): void
{
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    if ($driver === 'mysql') {
        $statements = [
            "CREATE TABLE IF NOT EXISTS users (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                full_name VARCHAR(120) NOT NULL,
                email VARCHAR(254) NOT NULL,
                password_hash VARCHAR(255) NOT NULL,
                role ENUM('admin','patient') NOT NULL DEFAULT 'patient',
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uniq_users_email (email)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS doctors (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                full_name VARCHAR(120) NOT NULL,
                specialty VARCHAR(80) NOT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uniq_doctors_name (full_name, specialty)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS appointments (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                doctor_id INT UNSIGNED NOT NULL,
                patient_name VARCHAR(120) NOT NULL,
                patient_email VARCHAR(254) NOT NULL,
                patient_phone VARCHAR(32) NOT NULL,
                appointment_date DATE NOT NULL,
                appointment_time TIME NOT NULL,
                reason VARCHAR(1000) NOT NULL DEFAULT '',
                status ENUM('Confirmed','Completed','Cancelled') NOT NULL DEFAULT 'Confirmed',
                created_by_user_id INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_appointments_slot (doctor_id, appointment_date, appointment_time),
                KEY idx_appointments_owner (created_by_user_id),
                KEY idx_appointments_date (appointment_date),
                CONSTRAINT fk_appointments_doctor FOREIGN KEY (doctor_id) REFERENCES doctors (id),
                CONSTRAINT fk_appointments_user FOREIGN KEY (created_by_user_id) REFERENCES users (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS bills (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                patient_name VARCHAR(120) NOT NULL,
                consultation_fee DECIMAL(12,2) NOT NULL,
                medical_fee DECIMAL(12,2) NOT NULL,
                total_amount DECIMAL(12,2) NOT NULL,
                payment_method ENUM('Mobile Money','Cash','Card','Insurance') NOT NULL,
                payment_status ENUM('Paid','Unpaid') NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_bills_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS auth_events (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                ip_hash CHAR(64) NOT NULL,
                event_type VARCHAR(20) NOT NULL,
                occurred_at INT NOT NULL,
                PRIMARY KEY (id),
                KEY idx_auth_events_window (ip_hash, event_type, occurred_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS remember_tokens (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                selector CHAR(18) NOT NULL,
                validator_hash CHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uniq_remember_selector (selector),
                KEY idx_remember_user (user_id),
                CONSTRAINT fk_remember_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];
    } else {
        $statements = [
            'CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                full_name TEXT NOT NULL,
                email TEXT NOT NULL COLLATE NOCASE UNIQUE,
                password_hash TEXT NOT NULL,
                role TEXT NOT NULL CHECK (role IN (\'admin\',\'patient\')) DEFAULT \'patient\',
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )',
            'CREATE TABLE IF NOT EXISTS doctors (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                full_name TEXT NOT NULL,
                specialty TEXT NOT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (full_name, specialty)
            )',
            'CREATE TABLE IF NOT EXISTS appointments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                doctor_id INTEGER NOT NULL REFERENCES doctors(id),
                patient_name TEXT NOT NULL,
                patient_email TEXT NOT NULL,
                patient_phone TEXT NOT NULL,
                appointment_date TEXT NOT NULL,
                appointment_time TEXT NOT NULL,
                reason TEXT NOT NULL DEFAULT \'\',
                status TEXT NOT NULL CHECK (status IN (\'Confirmed\',\'Completed\',\'Cancelled\')) DEFAULT \'Confirmed\',
                created_by_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )',
            'CREATE TABLE IF NOT EXISTS bills (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                patient_name TEXT NOT NULL,
                consultation_fee REAL NOT NULL,
                medical_fee REAL NOT NULL,
                total_amount REAL NOT NULL,
                payment_method TEXT NOT NULL CHECK (payment_method IN (\'Mobile Money\',\'Cash\',\'Card\',\'Insurance\')),
                payment_status TEXT NOT NULL CHECK (payment_status IN (\'Paid\',\'Unpaid\')),
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )',
            'CREATE TABLE IF NOT EXISTS auth_events (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ip_hash TEXT NOT NULL,
                event_type TEXT NOT NULL,
                occurred_at INTEGER NOT NULL
            )',
            'CREATE INDEX IF NOT EXISTS idx_appointments_slot ON appointments (doctor_id, appointment_date, appointment_time)',
            'CREATE INDEX IF NOT EXISTS idx_appointments_owner ON appointments (created_by_user_id)',
            'CREATE INDEX IF NOT EXISTS idx_appointments_date ON appointments (appointment_date)',
            'CREATE INDEX IF NOT EXISTS idx_bills_created ON bills (created_at)',
            'CREATE TABLE IF NOT EXISTS remember_tokens (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                selector TEXT NOT NULL UNIQUE,
                validator_hash TEXT NOT NULL,
                expires_at TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )',
            'CREATE INDEX IF NOT EXISTS idx_remember_user ON remember_tokens (user_id)',
            'CREATE INDEX IF NOT EXISTS idx_auth_events_window ON auth_events (ip_hash, event_type, occurred_at)',
        ];
    }

    foreach ($statements as $statement) {
        $pdo->exec($statement);
    }
}

/**
 * The five specialists that the hospital offers. Seeded once, then editable by
 * an administrator from doctors.php.
 */
function seed_doctors(PDO $pdo): void
{
    $count = (int) $pdo->query('SELECT COUNT(*) FROM doctors')->fetchColumn();
    if ($count > 0) {
        return;
    }

    $specialists = [
        ['Dr. David Raya', 'Cardiology'],
        ['Dr. Jane Wanjiku', 'Pediatrics'],
        ['Dr. Michael Otieno', 'General Medicine'],
        ['Dr. Alice Njeri', 'Dermatology'],
        ['Dr. John Mwangi', 'Orthopedics'],
    ];

    $statement = $pdo->prepare('INSERT INTO doctors (full_name, specialty) VALUES (?, ?)');
    foreach ($specialists as [$name, $specialty]) {
        $statement->execute([$name, $specialty]);
    }
}

/**
 * Create or refresh the administrator account from the environment variables.
 * Public registration can never create an admin.
 */
function provision_administrator(PDO $pdo): void
{
    $email = strtolower(trim((string) config('admin.email')));
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return;
    }

    $hash = (string) config('admin.password_hash');
    if ($hash === '') {
        $plain = (string) config('admin.password');
        if ($plain === '') {
            return;
        }
        $hash = password_hash($plain, PASSWORD_DEFAULT);
    }

    $info = password_get_info($hash);
    if (empty($info['algo'])) {
        return;
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $sql = $driver === 'mysql'
        ? 'INSERT INTO users (full_name, email, password_hash, role, is_active)
           VALUES (:full_name, :email, :password_hash, \'admin\', 1)
           ON DUPLICATE KEY UPDATE
             full_name = VALUES(full_name), password_hash = VALUES(password_hash),
             role = \'admin\', is_active = 1'
        : 'INSERT INTO users (full_name, email, password_hash, role, is_active)
           VALUES (:full_name, :email, :password_hash, \'admin\', 1)
           ON CONFLICT(email) DO UPDATE SET
             full_name = excluded.full_name, password_hash = excluded.password_hash,
             role = \'admin\', is_active = 1';

    $pdo->prepare($sql)->execute([
        ':full_name' => (string) config('admin.name', 'Hospital Administrator'),
        ':email' => $email,
        ':password_hash' => $hash,
    ]);
}

function db_driver(): string
{
    return (string) db()->getAttribute(PDO::ATTR_DRIVER_NAME);
}

function db_warning(): ?string
{
    $warning = $GLOBALS['ELITECARE_DB_WARNING'] ?? null;

    return is_string($warning) ? $warning : null;
}
