<?php
declare(strict_types=1);

// Guard against a second include (the test harness re-uses this file).
if (defined('ELITECARE_MODELS_LOADED')) {
    return;
}
define('ELITECARE_MODELS_LOADED', true);

/**
 * Data access layer.
 *
 * All SQL lives here so that the pages stay readable. Every query uses
 * prepared statements; no value is ever concatenated into SQL.
 */

// ---------------------------------------------------------------------------
// Specialists
// ---------------------------------------------------------------------------

/** @return list<array{id:int,name:string,specialty:string}> */
function doctors_all(bool $activeOnly = true): array
{
    $sql = 'SELECT id, full_name, specialty, is_active FROM doctors';
    if ($activeOnly) {
        $sql .= ' WHERE is_active = 1';
    }
    $sql .= ' ORDER BY full_name';

    $rows = db()->query($sql)->fetchAll();

    return array_map(static fn (array $row): array => [
        'id' => (int) $row['id'],
        'name' => (string) $row['full_name'],
        'specialty' => (string) $row['specialty'],
        'active' => (int) $row['is_active'] === 1,
    ], $rows);
}

function doctor_find(int $id): ?array
{
    $statement = db()->prepare('SELECT id, full_name, specialty, is_active FROM doctors WHERE id = ?');
    $statement->execute([$id]);
    $row = $statement->fetch();

    if (!$row) {
        return null;
    }

    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['full_name'],
        'specialty' => (string) $row['specialty'],
        'active' => (int) $row['is_active'] === 1,
    ];
}

/** Is a doctor free at the given slot? Optionally ignore one appointment id. */
function slot_is_free(int $doctorId, string $date, string $time, ?int $ignoreId = null): bool
{
    $sql = 'SELECT COUNT(*) FROM appointments
            WHERE doctor_id = ? AND appointment_date = ? AND appointment_time = ?
              AND status <> \'Cancelled\'';
    $params = [$doctorId, $date, $time];

    if ($ignoreId !== null) {
        $sql .= ' AND id <> ?';
        $params[] = $ignoreId;
    }

    $statement = db()->prepare($sql);
    $statement->execute($params);

    return (int) $statement->fetchColumn() === 0;
}

function doctor_create(string $name, string $specialty): string
{
    try {
        db()->prepare('INSERT INTO doctors (full_name, specialty, is_active) VALUES (?, ?, 1)')
            ->execute([$name, $specialty]);
    } catch (PDOException $exception) {
        if ($exception->getCode() === '23000') {
            return 'That specialist is already on the register.';
        }
        throw $exception;
    }

    return '';
}

function doctor_set_active(int $id, bool $active): void
{
    db()->prepare('UPDATE doctors SET is_active = ? WHERE id = ?')->execute([$active ? 1 : 0, $id]);
}

// ---------------------------------------------------------------------------
// Appointments
// ---------------------------------------------------------------------------

/**
 * @param array{search?:string,doctor?:int,status?:string,from?:string,to?:string,upcoming_only?:bool,limit?:int,offset?:int} $filters
 * @return list<array<string,mixed>>
 */
function appointments_search(array $filters, ?int $ownerId = null): array
{
    $where = [];
    $params = [];

    if ($ownerId !== null) {
        $where[] = 'a.created_by_user_id = ?';
        $params[] = $ownerId;
    }
    if (!empty($filters['search'])) {
        $where[] = '(a.patient_name LIKE ? OR a.patient_email LIKE ? OR a.patient_phone LIKE ? OR d.full_name LIKE ?)';
        $term = '%' . $filters['search'] . '%';
        array_push($params, $term, $term, $term, $term);
    }
    if (!empty($filters['doctor'])) {
        $where[] = 'a.doctor_id = ?';
        $params[] = (int) $filters['doctor'];
    }
    if (!empty($filters['status'])) {
        $where[] = 'a.status = ?';
        $params[] = $filters['status'];
    }
    if (!empty($filters['from'])) {
        $where[] = 'a.appointment_date >= ?';
        $params[] = $filters['from'];
    }
    if (!empty($filters['to'])) {
        $where[] = 'a.appointment_date <= ?';
        $params[] = $filters['to'];
    }
    if (!empty($filters['upcoming_only'])) {
        $where[] = 'a.appointment_date >= ?';
        $params[] = today();
    }

    $sql = 'SELECT a.id, a.patient_name, a.patient_email, a.patient_phone, a.appointment_date,
                   a.appointment_time, a.reason, a.status, a.created_at, a.created_by_user_id,
                   a.doctor_id, d.full_name AS doctor_name, d.specialty
            FROM appointments a
            JOIN doctors d ON d.id = a.doctor_id';

    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' ORDER BY a.appointment_date DESC, a.appointment_time DESC, a.id DESC';

    $limit = isset($filters['limit']) ? max(1, min(500, (int) $filters['limit'])) : 200;
    $offset = isset($filters['offset']) ? max(0, (int) $filters['offset']) : 0;
    $sql .= ' LIMIT ' . $limit . ' OFFSET ' . $offset;

    $statement = db()->prepare($sql);
    $statement->execute($params);

    return array_map('appointment_normalise', $statement->fetchAll());
}

/**
 * Total number of appointments matching a filter set (used for pagination).
 *
 * @param array<string,mixed> $filters
 */
function appointments_count(array $filters, ?int $ownerId = null): int
{
    $where = [];
    $params = [];

    if ($ownerId !== null) {
        $where[] = 'a.created_by_user_id = ?';
        $params[] = $ownerId;
    }
    if (!empty($filters['search'])) {
        $where[] = '(a.patient_name LIKE ? OR a.patient_email LIKE ? OR a.patient_phone LIKE ? OR d.full_name LIKE ?)';
        $term = '%' . $filters['search'] . '%';
        array_push($params, $term, $term, $term, $term);
    }
    if (!empty($filters['doctor'])) {
        $where[] = 'a.doctor_id = ?';
        $params[] = (int) $filters['doctor'];
    }
    if (!empty($filters['status'])) {
        $where[] = 'a.status = ?';
        $params[] = $filters['status'];
    }
    if (!empty($filters['from'])) {
        $where[] = 'a.appointment_date >= ?';
        $params[] = $filters['from'];
    }
    if (!empty($filters['to'])) {
        $where[] = 'a.appointment_date <= ?';
        $params[] = $filters['to'];
    }
    if (!empty($filters['upcoming_only'])) {
        $where[] = 'a.appointment_date >= ?';
        $params[] = today();
    }

    $sql = 'SELECT COUNT(*) FROM appointments a JOIN doctors d ON d.id = a.doctor_id';
    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $statement = db()->prepare($sql);
    $statement->execute($params);

    return (int) $statement->fetchColumn();
}

function appointment_find(int $id, ?int $ownerId = null): ?array
{
    $sql = 'SELECT a.*, d.full_name AS doctor_name, d.specialty
            FROM appointments a JOIN doctors d ON d.id = a.doctor_id WHERE a.id = ?';
    $params = [$id];

    if ($ownerId !== null) {
        $sql .= ' AND a.created_by_user_id = ?';
        $params[] = $ownerId;
    }

    $statement = db()->prepare($sql);
    $statement->execute($params);
    $row = $statement->fetch();

    return $row ? appointment_normalise($row) : null;
}

function appointment_normalise(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'patientName' => (string) $row['patient_name'],
        'patientEmail' => (string) $row['patient_email'],
        'patientPhone' => (string) $row['patient_phone'],
        'doctorId' => (int) $row['doctor_id'],
        'doctorName' => (string) $row['doctor_name'],
        'specialty' => (string) ($row['specialty'] ?? ''),
        'date' => (string) $row['appointment_date'],
        'time' => substr((string) $row['appointment_time'], 0, 5),
        'reason' => (string) $row['reason'],
        'status' => (string) $row['status'],
        'userId' => isset($row['created_by_user_id']) ? (int) $row['created_by_user_id'] : null,
        'createdAt' => (string) $row['created_at'],
    ];
}

/** @return array{0:int|null,1:string} new id, or an error message */
function appointment_create(array $data, ?int $userId): array
{
    if (!slot_is_free((int) $data['doctorId'], $data['date'], $data['time'])) {
        return [null, 'That specialist already has an appointment at this date and time. Choose another slot.'];
    }

    try {
        db()->prepare(
            'INSERT INTO appointments
                (doctor_id, patient_name, patient_email, patient_phone, appointment_date,
                 appointment_time, reason, status, created_by_user_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, \'Confirmed\', ?)'
        )->execute([
            (int) $data['doctorId'],
            $data['patientName'],
            $data['patientEmail'],
            $data['patientPhone'],
            $data['date'],
            $data['time'],
            $data['reason'],
            $userId,
        ]);
    } catch (PDOException $exception) {
        if ($exception->getCode() === '23000') {
            return [null, 'That specialist already has an appointment at this date and time. Choose another slot.'];
        }
        throw $exception;
    }

    return [(int) db()->lastInsertId(), ''];
}

function appointment_update(int $id, array $data): string
{
    if (!slot_is_free((int) $data['doctorId'], $data['date'], $data['time'], $id)) {
        return 'That specialist already has an appointment at this date and time. Choose another slot.';
    }

    try {
        db()->prepare(
            'UPDATE appointments SET doctor_id = ?, patient_name = ?, patient_email = ?,
                    patient_phone = ?, appointment_date = ?, appointment_time = ?, reason = ?
             WHERE id = ?'
        )->execute([
            (int) $data['doctorId'],
            $data['patientName'],
            $data['patientEmail'],
            $data['patientPhone'],
            $data['date'],
            $data['time'],
            $data['reason'],
            $id,
        ]);
    } catch (PDOException $exception) {
        if ($exception->getCode() === '23000') {
            return 'That specialist already has an appointment at this date and time. Choose another slot.';
        }
        throw $exception;
    }

    return '';
}

function appointment_set_status(int $id, string $status): void
{
    db()->prepare('UPDATE appointments SET status = ? WHERE id = ?')->execute([$status, $id]);
}

function appointment_delete(int $id): void
{
    db()->prepare('DELETE FROM appointments WHERE id = ?')->execute([$id]);
}

// ---------------------------------------------------------------------------
// Bills
// ---------------------------------------------------------------------------

/**
 * @param array{search?:string,status?:string,method?:string,from?:string,to?:string} $filters
 * @return list<array<string,mixed>>
 */
function bills_search(array $filters = []): array
{
    $where = [];
    $params = [];

    if (!empty($filters['search'])) {
        $where[] = 'patient_name LIKE ?';
        $params[] = '%' . $filters['search'] . '%';
    }
    if (!empty($filters['status'])) {
        $where[] = 'payment_status = ?';
        $params[] = $filters['status'];
    }
    if (!empty($filters['method'])) {
        $where[] = 'payment_method = ?';
        $params[] = $filters['method'];
    }
    if (!empty($filters['from'])) {
        $where[] = 'created_at >= ?';
        $params[] = $filters['from'] . ' 00:00:00';
    }
    if (!empty($filters['to'])) {
        $where[] = 'created_at <= ?';
        $params[] = $filters['to'] . ' 23:59:59';
    }

    $sql = 'SELECT id, patient_name, consultation_fee, medical_fee, total_amount,
                   payment_method, payment_status, created_at
            FROM bills';
    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY id DESC LIMIT 300';

    $statement = db()->prepare($sql);
    $statement->execute($params);

    return array_map(static fn (array $row): array => [
        'id' => (int) $row['id'],
        'patientName' => (string) $row['patient_name'],
        'consultationFee' => (float) $row['consultation_fee'],
        'medicalFee' => (float) $row['medical_fee'],
        'total' => (float) $row['total_amount'],
        'method' => (string) $row['payment_method'],
        'status' => (string) $row['payment_status'],
        'createdAt' => (string) $row['created_at'],
    ], $statement->fetchAll());
}

function bill_create(string $patientName, float $consultation, float $medical, string $method, string $status): int
{
    $total = round($consultation + $medical, 2);
    db()->prepare(
        'INSERT INTO bills (patient_name, consultation_fee, medical_fee, total_amount, payment_method, payment_status)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([$patientName, round($consultation, 2), round($medical, 2), $total, $method, $status]);

    return (int) db()->lastInsertId();
}

function bill_set_status(int $id, string $status): void
{
    db()->prepare('UPDATE bills SET payment_status = ? WHERE id = ?')->execute([$status, $id]);
}

function bill_delete(int $id): void
{
    db()->prepare('DELETE FROM bills WHERE id = ?')->execute([$id]);
}

// ---------------------------------------------------------------------------
// Patients (derived from appointments — no separate patient table needed)
// ---------------------------------------------------------------------------

/** @return list<array<string,mixed>> */
function patients_summary(string $search = ''): array
{
    $sql = 'SELECT MIN(patient_name) AS patient_name, patient_email, patient_phone,
                   COUNT(*) AS visit_count,
                   MAX(appointment_date) AS last_visit,
                   MIN(appointment_date) AS first_visit,
                   SUM(CASE WHEN status = \'Cancelled\' THEN 1 ELSE 0 END) AS cancelled
            FROM appointments';
    $params = [];

    if ($search !== '') {
        $sql .= ' WHERE patient_name LIKE ? OR patient_email LIKE ? OR patient_phone LIKE ?';
        $term = '%' . $search . '%';
        $params = [$term, $term, $term];
    }

    $sql .= ' GROUP BY patient_email, patient_phone ORDER BY last_visit DESC, patient_name ASC LIMIT 300';

    $statement = db()->prepare($sql);
    $statement->execute($params);

    return array_map(static fn (array $row): array => [
        'name' => (string) $row['patient_name'],
        'email' => (string) $row['patient_email'],
        'phone' => (string) $row['patient_phone'],
        'visits' => (int) $row['visit_count'],
        'lastVisit' => (string) $row['last_visit'],
        'firstVisit' => (string) $row['first_visit'],
        'cancelled' => (int) $row['cancelled'],
    ], $statement->fetchAll());
}

function patient_history(string $email): array
{
    $statement = db()->prepare(
        'SELECT a.id, a.patient_name, a.appointment_date, a.appointment_time, a.reason, a.status,
                d.full_name AS doctor_name, d.specialty
         FROM appointments a JOIN doctors d ON d.id = a.doctor_id
         WHERE a.patient_email = ?
         ORDER BY a.appointment_date DESC, a.appointment_time DESC'
    );
    $statement->execute([$email]);

    return $statement->fetchAll();
}

// ---------------------------------------------------------------------------
// Registered accounts
// ---------------------------------------------------------------------------

/** @return list<array<string,mixed>> */
function users_list(string $search = ''): array
{
    $sql = 'SELECT id, full_name, email, role, is_active, created_at FROM users';
    $params = [];

    if ($search !== '') {
        $sql .= ' WHERE full_name LIKE ? OR email LIKE ?';
        $term = '%' . $search . '%';
        $params = [$term, $term];
    }
    $sql .= ' ORDER BY role, full_name';

    $statement = db()->prepare($sql);
    $statement->execute($params);

    return $statement->fetchAll();
}

function user_set_active(int $id, bool $active): void
{
    db()->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$active ? 1 : 0, $id]);
}

function user_find(int $id): ?array
{
    $statement = db()->prepare('SELECT id, full_name, email, role, is_active, created_at FROM users WHERE id = ?');
    $statement->execute([$id]);
    $row = $statement->fetch();

    return $row ?: null;
}

function user_update_profile(int $id, string $fullName, string $email): string
{
    $statement = db()->prepare('SELECT id FROM users WHERE email = ? AND id <> ?');
    $statement->execute([strtolower($email), $id]);
    if ($statement->fetch()) {
        return 'Another account already uses that email address.';
    }

    db()->prepare('UPDATE users SET full_name = ?, email = ? WHERE id = ?')
        ->execute([$fullName, strtolower($email), $id]);

    return '';
}

// ---------------------------------------------------------------------------
// Dashboard statistics
// ---------------------------------------------------------------------------

/**
 * @return array<string, int|float>
 */
function dashboard_stats(): array
{
    $pdo = db();
    $todayDate = today();
    $weekAhead = date('Y-m-d', strtotime('+7 days'));
    $monthStart = date('Y-m-01') . ' 00:00:00';

    $one = static function (string $sql, array $params = []) use ($pdo): float {
        $statement = $pdo->prepare($sql);
        $statement->execute($params);

        return (float) $statement->fetchColumn();
    };

    return [
        'totalAppointments' => (int) $one('SELECT COUNT(*) FROM appointments'),
        'todayAppointments' => (int) $one(
            'SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status <> \'Cancelled\'',
            [$todayDate]
        ),
        'upcomingWeek' => (int) $one(
            'SELECT COUNT(*) FROM appointments
             WHERE appointment_date BETWEEN ? AND ? AND status = \'Confirmed\'',
            [$todayDate, $weekAhead]
        ),
        'cancelled' => (int) $one('SELECT COUNT(*) FROM appointments WHERE status = \'Cancelled\''),
        'patients' => (int) $one('SELECT COUNT(DISTINCT patient_email) FROM appointments'),
        'accounts' => (int) $one('SELECT COUNT(*) FROM users'),
        'doctors' => (int) $one('SELECT COUNT(*) FROM doctors WHERE is_active = 1'),
        'revenueMonth' => round($one(
            'SELECT COALESCE(SUM(total_amount), 0) FROM bills WHERE created_at >= ? AND payment_status = \'Paid\'',
            [$monthStart]
        ), 2),
        'outstanding' => round($one(
            'SELECT COALESCE(SUM(total_amount), 0) FROM bills WHERE payment_status = \'Unpaid\''
        ), 2),
        'billsCount' => (int) $one('SELECT COUNT(*) FROM bills'),
    ];
}

/** Today's schedule for the dashboard. */
function appointments_today(): array
{
    return appointments_search(['from' => today(), 'to' => today(), 'limit' => 20]);
}

/** Next confirmed appointments. */
function appointments_upcoming(int $limit = 6, ?int $ownerId = null): array
{
    return appointments_search([
        'upcoming_only' => true,
        'status' => 'Confirmed',
        'limit' => $limit,
    ], $ownerId);
}

/**
 * Recent activity for the dashboard feed.
 *
 * @return list<array{when:string,text:string,kind:string}>
 */
function recent_activity(int $limit = 8): array
{
    $items = [];

    $statement = db()->query(
        'SELECT patient_name, appointment_date, appointment_time, created_at, status
         FROM appointments ORDER BY id DESC LIMIT ' . max(1, min(20, $limit))
    );
    foreach ($statement->fetchAll() as $row) {
        $items[] = [
            'when' => (string) $row['created_at'],
            'kind' => 'appointment',
            'text' => $row['patient_name'] . ' booked ' . format_date((string) $row['appointment_date'])
                . ' at ' . format_time((string) $row['appointment_time']) . ' (' . $row['status'] . ')',
        ];
    }

    $statement = db()->query(
        'SELECT patient_name, total_amount, payment_status, created_at
         FROM bills ORDER BY id DESC LIMIT ' . max(1, min(20, $limit))
    );
    foreach ($statement->fetchAll() as $row) {
        $items[] = [
            'when' => (string) $row['created_at'],
            'kind' => 'billing',
            'text' => 'Invoice of ' . money((float) $row['total_amount']) . ' raised for '
                . $row['patient_name'] . ' (' . $row['payment_status'] . ')',
        ];
    }

    usort($items, static fn (array $a, array $b): int => strcmp($b['when'], $a['when']));

    return array_slice($items, 0, $limit);
}

// ---------------------------------------------------------------------------
// REPORT 1 — appointments per specialist
// ---------------------------------------------------------------------------

/**
 * @return list<array{label:string,value:int,total:float}>
 */
function report_appointments_by_doctor(string $from, string $to): array
{
    $statement = db()->prepare(
        'SELECT d.full_name AS doctor, d.specialty,
                COUNT(a.id) AS total,
                SUM(CASE WHEN a.status = \'Cancelled\' THEN 1 ELSE 0 END) AS cancelled
         FROM doctors d
         LEFT JOIN appointments a ON a.doctor_id = d.id
              AND a.appointment_date BETWEEN ? AND ?
         GROUP BY d.id, d.full_name, d.specialty
         ORDER BY total DESC, d.full_name'
    );
    $statement->execute([$from, $to]);

    $rows = [];
    foreach ($statement->fetchAll() as $row) {
        $rows[] = [
            'label' => (string) $row['doctor'],
            'specialty' => (string) $row['specialty'],
            'value' => (int) $row['total'],
            'cancelled' => (int) $row['cancelled'],
        ];
    }

    return $rows;
}

// ---------------------------------------------------------------------------
// REPORT 2 — revenue by month
// ---------------------------------------------------------------------------

/**
 * @return list<array{label:string,value:float,billed:float,paid:float,count:int}>
 */
function report_revenue_by_month(int $months = 6): array
{
    $months = max(1, min(24, $months));
    $start = (new DateTimeImmutable('first day of this month'))->modify('-' . ($months - 1) . ' months');

    $statement = db()->prepare(
        'SELECT created_at, total_amount, payment_status FROM bills WHERE created_at >= ?'
    );
    $statement->execute([$start->format('Y-m-d') . ' 00:00:00']);

    $buckets = [];
    for ($i = 0; $i < $months; $i++) {
        $month = $start->modify('+' . $i . ' months');
        $key = $month->format('Y-m');
        $buckets[$key] = [
            'label' => $month->format('M Y'),
            'billed' => 0.0,
            'paid' => 0.0,
            'count' => 0,
        ];
    }

    foreach ($statement->fetchAll() as $row) {
        $key = substr((string) $row['created_at'], 0, 7);
        if (!isset($buckets[$key])) {
            continue;
        }
        $amount = (float) $row['total_amount'];
        $buckets[$key]['billed'] += $amount;
        $buckets[$key]['count']++;
        if ($row['payment_status'] === 'Paid') {
            $buckets[$key]['paid'] += $amount;
        }
    }

    $result = [];
    foreach ($buckets as $bucket) {
        $result[] = [
            'label' => $bucket['label'],
            'value' => round($bucket['paid'], 2),
            'billed' => round($bucket['billed'], 2),
            'paid' => round($bucket['paid'], 2),
            'count' => $bucket['count'],
        ];
    }

    return $result;
}

// ---------------------------------------------------------------------------
// REPORT 3 — appointment status mix and daily bookings
// ---------------------------------------------------------------------------

/**
 * @return list<array{label:string,value:int,share:float}>
 */
function report_status_mix(string $from, string $to): array
{
    $statement = db()->prepare(
        'SELECT status, COUNT(*) AS total FROM appointments
         WHERE appointment_date BETWEEN ? AND ? GROUP BY status'
    );
    $statement->execute([$from, $to]);

    $counts = ['Confirmed' => 0, 'Completed' => 0, 'Cancelled' => 0];
    foreach ($statement->fetchAll() as $row) {
        $counts[(string) $row['status']] = (int) $row['total'];
    }

    $sum = array_sum($counts);
    $rows = [];
    foreach ($counts as $status => $count) {
        $rows[] = [
            'label' => $status,
            'value' => $count,
            'share' => $sum > 0 ? round(($count / $sum) * 100, 1) : 0.0,
        ];
    }

    return $rows;
}

/**
 * Bookings per weekday — a small "when are we busiest" summary.
 *
 * @return list<array{label:string,value:int}>
 */
function report_bookings_by_weekday(string $from, string $to): array
{
    $statement = db()->prepare(
        'SELECT appointment_date FROM appointments WHERE appointment_date BETWEEN ? AND ?'
    );
    $statement->execute([$from, $to]);

    $days = ['Monday' => 0, 'Tuesday' => 0, 'Wednesday' => 0, 'Thursday' => 0,
        'Friday' => 0, 'Saturday' => 0, 'Sunday' => 0];

    foreach ($statement->fetchAll() as $row) {
        $timestamp = strtotime((string) $row['appointment_date']);
        if ($timestamp === false) {
            continue;
        }
        $days[date('l', $timestamp)]++;
    }

    $rows = [];
    foreach ($days as $label => $count) {
        $rows[] = ['label' => substr($label, 0, 3), 'value' => $count];
    }

    return $rows;
}

/**
 * Totals used by the report footer.
 *
 * @return array<string, float|int>
 */
function report_totals(string $from, string $to): array
{
    $pdo = db();

    $appointments = $pdo->prepare(
        'SELECT COUNT(*) FROM appointments WHERE appointment_date BETWEEN ? AND ?'
    );
    $appointments->execute([$from, $to]);

    $bills = $pdo->prepare(
        'SELECT COUNT(*), COALESCE(SUM(total_amount), 0),
                COALESCE(SUM(CASE WHEN payment_status = \'Paid\' THEN total_amount ELSE 0 END), 0),
                COALESCE(SUM(CASE WHEN payment_status = \'Unpaid\' THEN total_amount ELSE 0 END), 0)
         FROM bills WHERE created_at >= ? AND created_at <= ?'
    );
    $bills->execute([$from . ' 00:00:00', $to . ' 23:59:59']);
    $billRow = $bills->fetch(PDO::FETCH_NUM) ?: [0, 0, 0, 0];

    $newPatients = $pdo->prepare('SELECT COUNT(*) FROM users WHERE created_at >= ? AND created_at <= ?');
    $newPatients->execute([$from . ' 00:00:00', $to . ' 23:59:59']);

    return [
        'appointments' => (int) $appointments->fetchColumn(),
        'bills' => (int) $billRow[0],
        'billed' => round((float) $billRow[1], 2),
        'paid' => round((float) $billRow[2], 2),
        'unpaid' => round((float) $billRow[3], 2),
        'newAccounts' => (int) $newPatients->fetchColumn(),
    ];
}
