<?php
declare(strict_types=1);

/**
 * Development-only demo data.
 *
 * Inserts a realistic set of appointments and invoices spread over the last six
 * months so the dashboard and the three reports have something to show.
 *
 * Run it once from the command line:
 *
 *     php tools/seed-demo-data.php
 *
 * It refuses to run twice and never runs on a production host.
 */

// Resolve the application root whether this file sits in tools/ (normal use)
// or in the project root (the preview server copies it in temporarily).
$elitecareRoot = null;
foreach ([__DIR__ . '/..', __DIR__] as $candidate) {
    if (is_file($candidate . '/bootstrap.php')) {
        $elitecareRoot = realpath($candidate);
        break;
    }
}
if ($elitecareRoot === false || $elitecareRoot === null) {
    fwrite(STDERR, "Cannot locate bootstrap.php.\n");
    exit(1);
}

require $elitecareRoot . '/bootstrap.php';
require_once $elitecareRoot . '/includes/models.php';

// Refuse to run unless the operator explicitly confirms this is a demo machine.
if (getenv('ELITECARE_ALLOW_SEED') !== '1') {
    http_response_code(403);
    exit("Refusing to seed: set ELITECARE_ALLOW_SEED=1 to confirm this is a demo machine.\n");
}

$pdo = db();

$existing = (int) $pdo->query('SELECT COUNT(*) FROM appointments')->fetchColumn();
if ($existing > 0) {
    echo "The database already contains {$existing} appointments — nothing to seed.\n";
    exit(0);
}

$doctors = doctors_all();
if ($doctors === []) {
    fwrite(STDERR, "No specialists found. Start the application once so the schema seeds itself.\n");
    exit(1);
}

$patients = [
    ['Joy Wangechi', 'joy.wangechi@example.com', '+254 712 345 678'],
    ['Brian Kamau', 'brian.kamau@example.com', '+254 701 222 333'],
    ['Mary Njoki', 'mary.njoki@example.com', '+254 733 444 555'],
    ['Peter Omondi', 'peter.omondi@example.com', '+254 720 666 777'],
    ['Faith Chebet', 'faith.chebet@example.com', '+254 715 888 999'],
    ['Samuel Kariuki', 'samuel.kariuki@example.com', '+254 726 111 222'],
    ['Anne Muthoni', 'anne.muthoni@example.com', '+254 700 333 444'],
    ['Daniel Wekesa', 'daniel.wekesa@example.com', '+254 711 555 666'],
];

$reasons = [
    'Persistent headaches for two weeks',
    'Routine paediatric check-up',
    'Follow-up on blood pressure medication',
    'Skin rash on both arms',
    'Lower back pain after lifting',
    'Annual wellness review',
    'Chest tightness when exercising',
    'Repeat prescription request',
];

$statuses = ['Confirmed', 'Confirmed', 'Confirmed', 'Completed', 'Completed', 'Cancelled'];
$methods = ['Mobile Money', 'Cash', 'Card', 'Insurance'];
$slots = ['09:00', '09:30', '10:00', '10:30', '11:00', '11:30', '14:00', '14:30', '15:00', '15:30'];

$insertAppointment = $pdo->prepare(
    'INSERT INTO appointments
        (doctor_id, patient_name, patient_email, patient_phone, appointment_date, appointment_time,
         reason, status, created_by_user_id)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL)'
);
$insertBill = $pdo->prepare(
    'INSERT INTO bills
        (patient_name, consultation_fee, medical_fee, total_amount, payment_method, payment_status, created_at)
     VALUES (?, ?, ?, ?, ?, ?, ?)'
);

$random = static function (array $list) { return $list[array_rand($list)]; };

$appointments = 0;
$bills = 0;
mt_srand(20251207);

// Six months of history, including the current month.
for ($monthOffset = 5; $monthOffset >= 0; $monthOffset--) {
    $month = (new DateTimeImmutable('first day of this month'))->modify('-' . $monthOffset . ' months');
    $daysInMonth = (int) $month->format('t');
    $visits = $monthOffset === 0 ? 14 : 18;

    for ($i = 0; $i < $visits; $i++) {
        $day = mt_rand(1, max(1, $monthOffset === 0 ? (int) date('j') : $daysInMonth));
        $date = $month->setDate((int) $month->format('Y'), (int) $month->format('n'), $day)->format('Y-m-d');
        if ($date < $month->format('Y-m-01')) {
            continue;
        }

        $doctor = $random($doctors);
        $slot = $random($slots);
        $patient = $random($patients);
        $status = $random($statuses);

        // Skip a slot that is already taken so the seed data stays valid.
        if (!slot_is_free((int) $doctor['id'], $date, $slot)) {
            continue;
        }

        $insertAppointment->execute([
            (int) $doctor['id'],
            $patient[0],
            $patient[1],
            $patient[2],
            $date,
            $slot,
            $random($reasons),
            $status,
        ]);
        $appointments++;

        // Most visits produce an invoice.
        if ($status !== 'Cancelled' && mt_rand(1, 10) <= 8) {
            $consultation = (float) $random([1500, 2000, 2500, 3000]);
            $medical = (float) $random([0, 450, 1200, 2400, 3800, 5200]);
            $paid = $status === 'Completed' && mt_rand(1, 10) <= 8;
            $insertBill->execute([
                $patient[0],
                $consultation,
                $medical,
                round($consultation + $medical, 2),
                $random($methods),
                $paid ? 'Paid' : 'Unpaid',
                $date . ' ' . $slot . ':00',
            ]);
            $bills++;
        }
    }
}

// A few upcoming bookings so the dashboard has a schedule.
for ($i = 0; $i < 6; $i++) {
    $doctor = $doctors[$i % count($doctors)];
    $date = (new DateTimeImmutable('today'))->modify('+' . ($i % 4) . ' days')->format('Y-m-d');
    $slot = $slots[$i % count($slots)];
    if (!slot_is_free((int) $doctor['id'], $date, $slot)) {
        continue;
    }
    $patient = $patients[$i % count($patients)];
    $insertAppointment->execute([
        (int) $doctor['id'],
        $patient[0],
        $patient[1],
        $patient[2],
        $date,
        $slot,
        $random($reasons),
        'Confirmed',
    ]);
    $appointments++;
}

printf("Seeded %d appointments and %d invoices.\n", $appointments, $bills);
