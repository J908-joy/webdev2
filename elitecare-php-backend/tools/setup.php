<?php
declare(strict_types=1);

/**
 * Command-line setup helper.
 *
 * Run this once after cloning, from the project folder:
 *
 *     php tools/setup.php             create the database, tables and admin
 *     php tools/setup.php --demo      ... and add six months of demo data
 *     php tools/setup.php --status    show what is currently configured
 *
 * It is CLI-only on purpose: nothing here should ever be reachable from a
 * browser. It uses the same configuration as the site, so if the site connects
 * to MySQL, so does this script.
 */

// Guard: never allow this to be triggered from a web request. A browser always
// sends REQUEST_METHOD; a shell never does.
if (isset($_SERVER['REQUEST_METHOD']) || PHP_SAPI === 'apache2handler' || PHP_SAPI === 'fpm-fcgi') {
    if (!headers_sent()) {
        http_response_code(403);
    }
    exit("This script must be run from the command line.\n");
}

$root = dirname(__DIR__);
$options = array_slice($argv ?? $_SERVER['argv'] ?? [], 1);
$wantDemo = in_array('--demo', $options, true);
$wantStatus = in_array('--status', $options, true);

echo "\n";
echo "  EliteCare Medical Hospital — setup\n";
echo "  " . str_repeat('-', 46) . "\n";

require_once $root . '/bootstrap.php';
require_once $root . '/includes/models.php';

/**
 * Print one aligned status line.
 */
function report(string $label, string $value, bool $ok = true): void
{
    $mark = $ok ? 'OK  ' : 'NOTE';
    printf("  [%s] %-18s %s\n", $mark, $label . ':', $value);
}

// ---------------------------------------------------------------------------
// 1. Configuration
// ---------------------------------------------------------------------------
$localConfig = $root . '/config.local.php';
report('config file', is_file($localConfig)
    ? 'config.local.php found'
    : 'config.local.php NOT found (using defaults / env vars)', is_file($localConfig));

// ---------------------------------------------------------------------------
// 2. Database connection
// ---------------------------------------------------------------------------
try {
    $pdo = db();
} catch (Throwable $exception) {
    echo "\n  [FAIL] Could not connect to the database.\n";
    echo "         " . $exception->getMessage() . "\n\n";
    echo "  Check the 'db' section of config.local.php, and make sure MySQL is\n";
    echo "  running (XAMPP Control Panel → MySQL → Start).\n\n";
    exit(1);
}

$driver = db_driver();
$dbName = (string) config('db.name');

if ($driver === 'mysql') {
    $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    report('database', "MySQL {$version} · database `{$dbName}`");
} else {
    report('database', 'SQLite fallback file: ' . config('db.sqlite_path'), false);
    $warning = db_warning();
    if ($warning !== null) {
        echo "         " . wordwrap($warning, 74, "\n         ") . "\n";
        echo "         Start MySQL in XAMPP and re-run this script to use MySQL.\n";
    }
}

if ($wantStatus) {
    foreach (['users', 'doctors', 'appointments', 'bills', 'auth_events', 'remember_tokens'] as $table) {
        $count = (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
        report($table, (string) $count . ' row' . ($count === 1 ? '' : 's'));
    }
    echo "\n";
    exit(0);
}

// ---------------------------------------------------------------------------
// 3. Administrator account
// ---------------------------------------------------------------------------
$adminEmail = strtolower(trim((string) config('admin.email')));
if ($adminEmail === '' || filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false) {
    report('administrator', 'not configured — set admin.email in config.local.php', false);
} else {
    $statement = $pdo->prepare('SELECT id, role FROM users WHERE email = ?');
    $statement->execute([$adminEmail]);
    $admin = $statement->fetch();

    if ($admin && $admin['role'] === 'admin') {
        report('administrator', $adminEmail . ' ready');
    } else {
        // provision_administrator() already ran inside db(); check again.
        $statement = $pdo->prepare('SELECT id, role FROM users WHERE email = ?');
        $statement->execute([$adminEmail]);
        $admin = $statement->fetch();
        report('administrator', $admin
            ? $adminEmail . ' (' . $admin['role'] . ')'
            : 'could not be created — check admin.password / admin.password_hash', (bool) $admin);
    }
}

// ---------------------------------------------------------------------------
// 4. Specialists
// ---------------------------------------------------------------------------
$doctors = doctors_all();
report('specialists', count($doctors) . ' active');

// ---------------------------------------------------------------------------
// 5. Optional demo data
// ---------------------------------------------------------------------------
if ($wantDemo) {
    $existing = (int) $pdo->query('SELECT COUNT(*) FROM appointments')->fetchColumn();
    if ($existing > 0) {
        report('demo data', "skipped — {$existing} appointments already exist", false);
    } else {
        putenv('ELITECARE_ALLOW_SEED=1');
        $seedScript = $root . '/tools/seed-demo-data.php';
        if (is_file($seedScript)) {
            ob_start();
            require $seedScript;
            $output = trim((string) ob_get_clean());
            report('demo data', $output !== '' ? $output : 'seeded');
        } else {
            report('demo data', 'tools/seed-demo-data.php is missing', false);
        }
    }
}

// ---------------------------------------------------------------------------
// 6. Demo patient account (only with --demo)
// ---------------------------------------------------------------------------
if ($wantDemo) {
    $demoEmail = 'patient@elitecare.test';
    $statement = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $statement->execute([$demoEmail]);

    if ($statement->fetch()) {
        report('demo patient', $demoEmail . ' ready');
    } else {
        [$patient, $patientError] = register_patient('Joy Wangechi', $demoEmail, 'PatientPassword123');
        report('demo patient', $patientError === null
            ? $demoEmail . ' created'
            : 'could not be created — ' . $patientError, $patientError === null);
    }
}

// ---------------------------------------------------------------------------
// 7. Summary
// ---------------------------------------------------------------------------
echo "  " . str_repeat('-', 46) . "\n";
echo "\n  Next step: open the portal in your browser\n";
echo "    http://localhost/elitecare-php-backend/      (if the folder is in htdocs)\n";
echo "    http://localhost:8000/                       (if you used php -S)\n";
echo "\n";
if ($adminEmail !== '') {
    echo "  Sign in as the administrator with: {$adminEmail}\n";
}
if ($wantDemo) {
    echo "  ... or as the demo patient:      patient@elitecare.test\n";
    echo "  (the demo patient's password is PatientPassword123 — change it in\n";
    echo "  the portal after signing in if you use this data in a real demo.)\n\n";
} else {
    echo "  Patients create their own accounts from the registration page.\n\n";
}
echo "  Run the automated tests at any time with:\n";
echo "    php tests/run-tests.php\n\n";
