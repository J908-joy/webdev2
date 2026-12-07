<?php
declare(strict_types=1);

/**
 * CSV export (administration only).
 *
 *   export.php?type=appointments[&from=YYYY-MM-DD&to=YYYY-MM-DD]
 *   export.php?type=bills
 *   export.php?type=patients
 */

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/models.php';

require_admin();

$type = query_string('type', 'appointments');

switch ($type) {
    case 'bills':
        $rows = bills_search([]);
        $headers = ['Invoice', 'Patient', 'Consultation (KSh)', 'Medical (KSh)', 'Total (KSh)',
            'Method', 'Status', 'Created'];
        $data = [];
        foreach ($rows as $row) {
            $data[] = [$row['id'], $row['patientName'], number_format($row['consultationFee'], 2),
                number_format($row['medicalFee'], 2), number_format($row['total'], 2),
                $row['method'], $row['status'], $row['createdAt']];
        }
        csv_download('elitecare-bills-' . date('Ymd') . '.csv', $headers, $data);
        // no break — csv_download exits

    case 'patients':
        $rows = patients_summary(query_string('q'));
        $headers = ['Patient', 'Email', 'Phone', 'Visits', 'First visit', 'Latest visit', 'Cancelled'];
        $data = [];
        foreach ($rows as $row) {
            $data[] = [$row['name'], $row['email'], $row['phone'], $row['visits'],
                $row['firstVisit'], $row['lastVisit'], $row['cancelled']];
        }
        csv_download('elitecare-patients-' . date('Ymd') . '.csv', $headers, $data);
        // no break

    case 'appointments':
    default:
        $from = query_string('from', '1970-01-01');
        $to = query_string('to', date('Y-m-d', strtotime('+5 years')));
        $rows = appointments_search(['from' => $from, 'to' => $to, 'limit' => 500]);
        $headers = ['ID', 'Patient', 'Email', 'Phone', 'Specialist', 'Department',
            'Date', 'Time', 'Reason', 'Status', 'Booked'];
        $data = [];
        foreach ($rows as $row) {
            $data[] = [$row['id'], $row['patientName'], $row['patientEmail'], $row['patientPhone'],
                $row['doctorName'], $row['specialty'], $row['date'], $row['time'],
                $row['reason'], $row['status'], $row['createdAt']];
        }
        csv_download('elitecare-appointments-' . date('Ymd') . '.csv', $headers, $data);
}
