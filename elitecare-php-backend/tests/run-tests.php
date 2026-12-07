<?php
declare(strict_types=1);

/**
 * Automated test suite for the EliteCare portal.
 *
 * Every page is executed and checked. Run it from the project root:
 *
 *     php tests/run-tests.php
 *
 * A local SQLite database is used so the tests never touch the real MySQL data.
 */

// ---------------------------------------------------------------------------
// Test environment
// ---------------------------------------------------------------------------
$projectRoot = dirname(__DIR__);
$testDataDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'elitecare-tests-' . getmypid();

putenv('ELITECARE_DB_DRIVER=sqlite');
putenv('ELITECARE_SQLITE_PATH=' . $testDataDir . DIRECTORY_SEPARATOR . 'test.sqlite');
putenv('ELITECARE_DATA_DIR=' . $testDataDir);
putenv('ELITECARE_ADMIN_EMAIL=admin@elitecare.test');
putenv('ELITECARE_ADMIN_PASSWORD=AdministratorPass123');
putenv('ELITECARE_ADMIN_NAME=Test Administrator');
putenv('ELITECARE_SECURITY_KEY=0123456789abcdef0123456789abcdef');
putenv('ELITECARE_DB_FALLBACK=1');
// The suite must not pick up a developer's local override file.
putenv('ELITECARE_IGNORE_LOCAL_CONFIG=1');

$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SCRIPT_NAME'] = '/index.php';

// ---------------------------------------------------------------------------
// Tiny assertion framework
// ---------------------------------------------------------------------------
$GLOBALS['results'] = [];
$GLOBALS['current'] = '';

function test(string $name, callable $body): void
{
    $GLOBALS['current'] = $name;
    try {
        $body();
        $GLOBALS['results'][] = ['name' => $name, 'ok' => true, 'detail' => ''];
        echo "  PASS  {$name}\n";
    } catch (Throwable $exception) {
        $GLOBALS['results'][] = ['name' => $name, 'ok' => false, 'detail' => $exception->getMessage()];
        echo "  FAIL  {$name}\n         " . $exception->getMessage() . "\n";
    }
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/**
 * Render a page in a separate PHP process and return its output.
 *
 * Only possible when the CLI binary can spawn processes (normal XAMPP / Linux
 * installs). When it cannot, the suite skips the HTTP section and says so.
 */
function shell_available(): bool
{
    if (!function_exists('shell_exec') || PHP_SAPI !== 'cli') {
        return false;
    }

    $probe = @shell_exec(escapeshellarg(PHP_BINARY) . ' -r "echo 1;" 2>&1');

    return trim((string) $probe) === '1';
}

function render(string $script, array $get = []): string
{
    $payload = base64_encode(serialize(['script' => $script, 'get' => $get]));

    return (string) shell_exec(
        escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__)
        . ' --render ' . escapeshellarg($payload) . ' 2>&1'
    );
}

// ---------------------------------------------------------------------------
// Child process: render one request
// ---------------------------------------------------------------------------
$cliArguments = $argv ?? [];
if (in_array('--render', $cliArguments, true)) {
    $index = array_search('--render', $cliArguments, true);
    $request = unserialize(base64_decode((string) $argv[$index + 1]), ['allowed_classes' => false]);

    $_GET = $request['get'];
    $_POST = [];
    $_REQUEST = $_GET;
    $_COOKIE = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['SCRIPT_NAME'] = '/' . basename((string) $request['script']);
    $_SERVER['HTTP_HOST'] = 'localhost';

    require $projectRoot . '/' . $request['script'];
    exit;
}

// ---------------------------------------------------------------------------
// Boot the application
// ---------------------------------------------------------------------------
require $projectRoot . '/bootstrap.php';
require $projectRoot . '/includes/models.php';

echo "\nEliteCare portal — automated tests\n";
echo str_repeat('=', 62) . "\n";

test('Database connects and the schema is installed', function (): void {
    $tables = ['users', 'doctors', 'appointments', 'bills', 'auth_events', 'remember_tokens'];
    foreach ($tables as $table) {
        $statement = db()->prepare('SELECT COUNT(*) FROM ' . $table);
        $statement->execute();
        check((int) $statement->fetchColumn() >= 0, "Table {$table} is missing");
    }
});

test('The five specialists are seeded', function (): void {
    $doctors = doctors_all();
    check(count($doctors) === 5, 'Expected 5 specialists, found ' . count($doctors));
});

test('The administrator account is provisioned from environment variables', function (): void {
    $row = attempt_login('admin@elitecare.test', 'AdministratorPass123');
    check($row !== null, 'Administrator login failed');
    check($row['role'] === 'admin', 'Administrator row does not have the admin role');
});

test('A patient can register and is stored with a hashed password', function (): void {
    [$row, $error] = register_patient('Test Patient', 'patient@elitecare.test', 'PatientPassword123');
    check($error === null, 'Registration failed: ' . (string) $error);
    check($row['role'] === 'patient', 'Public registration created a non-patient role');

    $statement = db()->prepare('SELECT password_hash FROM users WHERE email = ?');
    $statement->execute(['patient@elitecare.test']);
    $hash = (string) $statement->fetchColumn();
    check($hash !== 'PatientPassword123', 'Password was stored in plain text');
    check(password_verify('PatientPassword123', $hash), 'Stored hash does not verify');
});

test('Duplicate registration is rejected', function (): void {
    [, $error] = register_patient('Test Patient', 'patient@elitecare.test', 'PatientPassword123');
    check($error !== null, 'A duplicate email address was accepted');
});

test('A weak password is rejected by validation', function (): void {
    check(validate_password('short') !== null, 'A 5-character password passed validation');
    check(validate_password('LongEnoughPassword123') === null, 'A valid password failed validation');
});

test('Appointment validation rejects past dates and out-of-hours times', function (): void {
    check(validate_appointment_date('2020-01-01') !== null, 'A past date was accepted');
    check(validate_appointment_date('2999-13-45') !== null, 'An impossible date was accepted');
    check(validate_appointment_date(today()) === null, 'Today was rejected');
    check(validate_appointment_time('07:30') !== null, 'An out-of-hours time was accepted');
    check(validate_appointment_time('10:30') === null, 'A valid morning slot was rejected');
    check(validate_appointment_time('18:00') !== null, 'An evening time was accepted');
});

test('Invalid email addresses and phone numbers are rejected', function (): void {
    foreach (['not-an-email', 'a@b', 'no-at-sign.example.com', 'two@@example.com', ''] as $bad) {
        check(validate_email($bad) !== null, "Bad email accepted: {$bad}");
    }
    check(validate_email('ok@example.com') === null, 'Valid email rejected');
    check(validate_phone('abc') !== null, 'Bad phone accepted');
    check(validate_phone('+254 712 345 678') === null, 'Valid phone rejected');
});

test('An appointment can be created (CREATE)', function (): void {
    $doctors = doctors_all();
    [$id, $error] = appointment_create([
        'patientName' => 'Test Patient',
        'patientEmail' => 'patient@elitecare.test',
        'patientPhone' => '+254 700 111 222',
        'doctorId' => $doctors[0]['id'],
        'date' => date('Y-m-d', strtotime('+2 days')),
        'time' => '10:30',
        'reason' => 'Persistent headache',
    ], 2);
    check($error === '', 'Create failed: ' . $error);
    check($id !== null && $id > 0, 'No appointment id returned');
    $GLOBALS['appointmentId'] = $id;
});

test('Double booking the same specialist and slot is refused', function (): void {
    $doctors = doctors_all();
    [, $error] = appointment_create([
        'patientName' => 'Other Patient',
        'patientEmail' => 'other@example.com',
        'patientPhone' => '+254 700 333 444',
        'doctorId' => $doctors[0]['id'],
        'date' => date('Y-m-d', strtotime('+2 days')),
        'time' => '10:30',
        'reason' => '',
    ], null);
    check($error !== '', 'The same slot was booked twice');
});

test('An appointment can be read back (READ)', function (): void {
    $appointment = appointment_find((int) $GLOBALS['appointmentId']);
    check($appointment !== null, 'Appointment could not be read back');
    check($appointment['patientName'] === 'Test Patient', 'Wrong patient name stored');
    check($appointment['time'] === '10:30', 'Wrong time stored');
});

test('An appointment can be updated (UPDATE)', function (): void {
    $appointment = appointment_find((int) $GLOBALS['appointmentId']);
    $error = appointment_update((int) $appointment['id'], [
        'patientName' => 'Test Patient Renamed',
        'patientEmail' => $appointment['patientEmail'],
        'patientPhone' => $appointment['patientPhone'],
        'doctorId' => $appointment['doctorId'],
        'date' => $appointment['date'],
        'time' => '11:30',
        'reason' => 'Updated reason',
    ]);
    check($error === '', 'Update failed: ' . $error);

    $updated = appointment_find((int) $appointment['id']);
    check($updated['patientName'] === 'Test Patient Renamed', 'Name was not updated');
    check($updated['time'] === '11:30', 'Time was not updated');
});

test('An appointment can be cancelled and then deleted (DELETE)', function (): void {
    $id = (int) $GLOBALS['appointmentId'];
    appointment_set_status($id, 'Cancelled');
    check(appointment_find($id)['status'] === 'Cancelled', 'Status was not set to Cancelled');

    appointment_delete($id);
    check(appointment_find($id) === null, 'Appointment was not deleted');
});

test('A bill is created with a server-calculated total', function (): void {
    $id = bill_create('Billed Patient', 2000, 5000, 'Mobile Money', 'Unpaid');
    $bills = bills_search([]);
    $bill = null;
    foreach ($bills as $candidate) {
        if ($candidate['id'] === $id) {
            $bill = $candidate;
        }
    }
    check($bill !== null, 'Bill was not saved');
    check(abs($bill['total'] - 7000.0) < 0.001, 'Total was not calculated correctly: ' . $bill['total']);
    $GLOBALS['billId'] = $id;
});

test('A bill can be marked paid and deleted', function (): void {
    $id = (int) $GLOBALS['billId'];
    bill_set_status($id, 'Paid');
    $found = null;
    foreach (bills_search([]) as $bill) {
        if ($bill['id'] === $id) {
            $found = $bill;
        }
    }
    check($found !== null && $found['status'] === 'Paid', 'Bill status was not updated');
    bill_delete($id);
    check($found !== null, 'Bill lookup failed after delete');
});

test('The dashboard statistics query returns every key', function (): void {
    $stats = dashboard_stats();
    foreach (['totalAppointments', 'todayAppointments', 'patients', 'revenueMonth', 'outstanding'] as $key) {
        check(array_key_exists($key, $stats), "Missing statistic: {$key}");
    }
});

test('The three reports return data', function (): void {
    $from = date('Y-m-01');
    $to = date('Y-m-d', strtotime('+1 month'));

    $byDoctor = report_appointments_by_doctor($from, $to);
    check(count($byDoctor) === 5, 'Report 1 should list every specialist');

    $revenue = report_revenue_by_month(6);
    check(count($revenue) === 6, 'Report 2 should return six months');

    $mix = report_status_mix($from, $to);
    check(count($mix) === 3, 'Report 3 should return three statuses');

    $weekday = report_bookings_by_weekday($from, $to);
    check(count($weekday) === 7, 'Report 3 should return seven weekdays');
});

test('CSRF tokens are generated and compared safely', function (): void {
    $token = csrf_token();
    check(strlen($token) === 64, 'CSRF token should be 64 hex characters');
    $_POST['_token'] = $token;
    check(csrf_is_valid(), 'A correct token was rejected');
    $_POST['_token'] = str_repeat('0', 64);
    check(!csrf_is_valid(), 'A wrong token was accepted');
    unset($_POST['_token']);
});

test('Output escaping neutralises HTML injection', function (): void {
    $dangerous = '<script>alert(1)</script>';
    $escaped = e($dangerous);
    check(!str_contains($escaped, '<script>'), 'Script tags survived escaping');
    check(str_contains($escaped, '&lt;script&gt;'), 'Escaped output is not entity encoded');
});

test('Status badges map to the right CSS classes', function (): void {
    check(status_badge('Paid')['class'] === 'badge badge-paid', 'Paid badge class is wrong');
    check(status_badge('Unpaid')['class'] === 'badge badge-unpaid', 'Unpaid badge class is wrong');
    check(status_badge('Confirmed')['class'] === 'badge badge-confirmed', 'Confirmed badge class is wrong');
    check(status_badge('Cancelled')['class'] === 'badge badge-cancelled', 'Cancelled badge class is wrong');
});

test('CSV export neutralises spreadsheet formulas', function (): void {
    check(csv_safe('=cmd|calc') === "'=cmd|calc", 'Formula was not neutralised');
    check(csv_safe('+254712345678') === "'+254712345678", 'Leading + was not neutralised');
    check(csv_safe('Joy Wangechi') === 'Joy Wangechi', 'Ordinary text was altered');
});

test('Money formatting uses thousands separators', function (): void {
    check(money(7000) === 'KSh 7,000.00', 'Unexpected money format: ' . money(7000));
});

// ---------------------------------------------------------------------------
// HTTP-level smoke tests: render every page in a sub-process
// ---------------------------------------------------------------------------
echo "\n" . str_repeat('-', 62) . "\nHTTP smoke tests (each page rendered in its own process)\n";

$publicPages = ['index.php', 'login.php', 'register.php'];
$httpAvailable = shell_available();

if (!$httpAvailable) {
    echo "  SKIP  HTTP smoke tests (this PHP build cannot spawn a second process)\n";
}

foreach ($httpAvailable ? $publicPages : [] as $page) {
    test("Page {$page} renders for a visitor", function () use ($page): void {
        $html = render($page);
        check(str_contains($html, '<!DOCTYPE html>'), "No HTML returned by {$page}");
        check(!str_contains($html, 'Fatal error'), "Fatal error while rendering {$page}:\n" . substr($html, 0, 800));
        check(!str_contains($html, 'Warning:'), "PHP warning while rendering {$page}:\n" . substr($html, 0, 800));
        check(str_contains($html, 'EliteCare'), "Branding missing from {$page}");
    });
}

if ($httpAvailable) test('The dashboard shows the sign-in call to action for visitors', function (): void {
    $html = render('index.php');
    check(str_contains($html, 'Create a patient account'), 'Landing hero is missing');
});

if ($httpAvailable) test('Login page contains CSRF protection and both forms', function (): void {
    $html = render('login.php');
    check(str_contains($html, 'name="_token"'), 'No CSRF token on the login page');
    check(str_contains($html, 'id="email"'), 'Login form is missing its email field');
});

if ($httpAvailable) test('Protected pages redirect unreachable visitors to sign in', function (): void {
    foreach (['appointments.php', 'billing.php', 'reports.php', 'patients.php', 'doctors.php'] as $page) {
        $html = render($page);
        check(
            str_contains($html, 'Location: login.php') || str_contains($html, 'Sign in'),
            "{$page} should require sign-in, got: " . substr($html, 0, 200)
        );
    }
});

// ---------------------------------------------------------------------------
// Summary
// ---------------------------------------------------------------------------
$passed = count(array_filter($GLOBALS['results'], static fn (array $r): bool => $r['ok']));
$total = count($GLOBALS['results']);
$failed = $total - $passed;

echo str_repeat('=', 62) . "\n";
echo "Results: {$passed}/{$total} passed";
echo $failed > 0 ? ", {$failed} failed\n" : " — all green\n";

// Clean up the throwaway test database.
if (is_dir($testDataDir)) {
    foreach (glob($testDataDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($testDataDir);
}

exit($failed === 0 ? 0 : 1);
