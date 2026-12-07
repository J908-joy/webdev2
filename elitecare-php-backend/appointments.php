<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/models.php';

$user = require_login();
$isAdmin = $user['role'] === 'admin';
$ownerId = $isAdmin ? null : $user['id'];

$errors = [];
$values = [
    'patientName' => $isAdmin ? '' : $user['fullName'],
    'patientEmail' => $isAdmin ? '' : $user['email'],
    'patientPhone' => '',
    'doctorId' => '',
    'date' => today(),
    'time' => '',
    'reason' => '',
];

// ---------------------------------------------------------------------------
// Actions (create / update / cancel / delete) — all POST + CSRF protected
// ---------------------------------------------------------------------------
if (is_post()) {
    require_csrf();
    $action = post_string('action');

    if ($action === 'create' || $action === 'update') {
        $editId = post_int('id');
        $values = [
            'patientName' => $isAdmin ? post_string('patientName') : $user['fullName'],
            'patientEmail' => $isAdmin ? strtolower(post_string('patientEmail')) : $user['email'],
            'patientPhone' => post_string('patientPhone'),
            'doctorId' => post_string('doctorId'),
            'date' => post_string('appointmentDate'),
            'time' => post_string('appointmentTime'),
            'reason' => post_string('reason'),
        ];

        $errors = collect_errors([
            'patientName' => validate_person_name($values['patientName'], 'patient full name'),
            'patientEmail' => validate_email($values['patientEmail']),
            'patientPhone' => validate_phone($values['patientPhone']),
            'doctorId' => doctor_find((int) $values['doctorId']) === null
                ? 'Please choose a specialist.' : null,
            'appointmentDate' => validate_appointment_date($values['date']),
            'appointmentTime' => validate_appointment_time($values['time'], $values['date']),
            'reason' => validate_reason($values['reason']),
        ]);

        if ($errors === []) {
            $payload = [
                'patientName' => $values['patientName'],
                'patientEmail' => $values['patientEmail'],
                'patientPhone' => $values['patientPhone'],
                'doctorId' => (int) $values['doctorId'],
                'date' => $values['date'],
                'time' => $values['time'],
                'reason' => $values['reason'],
            ];

            if ($action === 'create') {
                [$id, $error] = appointment_create($payload, $user['id']);
                if ($error !== '') {
                    $errors['form'] = $error;
                } else {
                    flash('success', 'Appointment #' . $id . ' booked for '
                        . format_date($values['date']) . ' at ' . format_time($values['time']) . '.');
                    redirect('appointments.php');
                }
            } else {
                $existing = appointment_find($editId, $ownerId);
                if ($existing === null) {
                    flash('error', 'That appointment could not be found.');
                    redirect('appointments.php');
                }
                $error = appointment_update($editId, $payload);
                if ($error !== '') {
                    $errors['form'] = $error;
                } else {
                    flash('success', 'Appointment #' . $editId . ' updated.');
                    redirect('appointments.php');
                }
            }
        }
    }

    if ($action === 'cancel' || $action === 'complete' || $action === 'delete') {
        $id = post_int('id');
        $appointment = appointment_find($id, $ownerId);

        if ($appointment === null) {
            flash('error', 'That appointment could not be found.');
            redirect('appointments.php');
        }

        if ($action === 'cancel') {
            appointment_set_status($id, 'Cancelled');
            flash('warning', 'Appointment #' . $id . ' has been cancelled.');
        } elseif ($action === 'complete') {
            appointment_set_status($id, 'Completed');
            flash('success', 'Appointment #' . $id . ' marked as completed.');
        } else {
            appointment_delete($id);
            flash('info', 'Appointment #' . $id . ' was deleted.');
        }
        redirect('appointments.php');
    }
}

// ---------------------------------------------------------------------------
// Edit mode
// ---------------------------------------------------------------------------
$editId = query_int('edit');
$editing = null;
if ($editId > 0) {
    $editing = appointment_find($editId, $ownerId);
    if ($editing !== null && $errors === []) {
        $values = [
            'patientName' => $editing['patientName'],
            'patientEmail' => $editing['patientEmail'],
            'patientPhone' => $editing['patientPhone'],
            'doctorId' => (string) $editing['doctorId'],
            'date' => $editing['date'],
            'time' => $editing['time'],
            'reason' => $editing['reason'],
        ];
    }
}

// ---------------------------------------------------------------------------
// Filters + results
// ---------------------------------------------------------------------------
$filters = [
    'search' => query_string('q'),
    'doctor' => query_int('doctor'),
    'status' => query_string('status'),
    'from' => query_string('from'),
    'to' => query_string('to'),
];
if ($filters['status'] !== '' && !in_array($filters['status'], APPOINTMENT_STATUSES, true)) {
    $filters['status'] = '';
}

// Paginate the register so a long history stays fast and readable.
$perPage = 25;
$totalRows = appointments_count($filters, $ownerId);
$pageCount = max(1, (int) ceil($totalRows / $perPage));
$page = max(1, min($pageCount, query_int('page', 1)));
$appointments = appointments_search($filters + ['limit' => $perPage, 'offset' => ($page - 1) * $perPage], $ownerId);
$doctors = doctors_all();

page_start('Appointments', ['active' => 'appointments']);
?>
<div class="page-head">
    <div>
        <h1><?= $isAdmin ? 'Appointment register' : 'My appointments' ?></h1>
        <p>
            <?= $isAdmin
                ? 'Every booking across the hospital. Filter, edit, complete or delete a record.'
                : 'Book a specialist, then track or cancel your visits here.' ?>
        </p>
    </div>
    <a class="btn" href="appointments.php#new"><?= $editing !== null ? 'New appointment' : 'Book appointment' ?></a>
</div>

<div class="grid-2">
    <!-- ------------------------------------------------------------------ -->
    <section class="card" id="new">
        <h2><?= $editing !== null ? 'Edit appointment #' . (int) $editing['id'] : 'Book an appointment' ?></h2>
        <p class="card-sub">
            Available 09:00 – 17:00, today or later. Slots already taken by a specialist are refused.
        </p>

        <?php if (isset($errors['form'])): ?>
            <p class="alert alert-error" role="alert"><?= e($errors['form']) ?></p>
        <?php endif; ?>

        <?= error_summary($errors, [
            'patientName' => 'Patient name',
            'patientEmail' => 'Patient email',
            'patientPhone' => 'Patient phone',
            'doctorId' => 'Specialist',
            'appointmentDate' => 'Date',
            'appointmentTime' => 'Time',
            'reason' => 'Reason',
        ]) ?>

        <form method="post" action="appointments.php<?= $editing !== null ? '?edit=' . (int) $editing['id'] : '' ?>"
              data-validate novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editing !== null ? 'update' : 'create' ?>">
            <?php if ($editing !== null): ?>
                <input type="hidden" name="id" value="<?= (int) $editing['id'] ?>">
            <?php endif; ?>

            <div class="form-row">
                <div class="form-group<?= isset($errors['patientName']) ? ' field-has-error' : '' ?>">
                    <label for="patientName">Patient full name</label>
                    <input type="text" id="patientName" name="patientName"
                           value="<?= e($values['patientName']) ?>" maxlength="120" required
                           data-rule="person-name" placeholder="e.g. Joy Wangechi"
                           <?= $isAdmin ? '' : 'readonly' ?>>
                    <?= field_error($errors, 'patientName') ?>
                </div>

                <div class="form-group<?= isset($errors['patientEmail']) ? ' field-has-error' : '' ?>">
                    <label for="patientEmail">Patient email</label>
                    <input type="email" id="patientEmail" name="patientEmail"
                           value="<?= e($values['patientEmail']) ?>" maxlength="254" required
                           data-rule="email" placeholder="e.g. joy@example.com"
                           <?= $isAdmin ? '' : 'readonly' ?>>
                    <?= field_error($errors, 'patientEmail') ?>
                </div>
            </div>

            <div class="form-group<?= isset($errors['patientPhone']) ? ' field-has-error' : '' ?>">
                <label for="patientPhone">Patient phone number</label>
                <input type="tel" id="patientPhone" name="patientPhone"
                       value="<?= e($values['patientPhone']) ?>" maxlength="32" required
                       data-rule="phone" placeholder="e.g. +254 712 345 678">
                <?= field_error($errors, 'patientPhone') ?>
            </div>

            <div class="form-group<?= isset($errors['doctorId']) ? ' field-has-error' : '' ?>">
                <label for="doctorId">Specialist</label>
                <select id="doctorId" name="doctorId" required>
                    <option value="">— Choose a specialist —</option>
                    <?php foreach ($doctors as $doctor): ?>
                        <option value="<?= (int) $doctor['id'] ?>"
                            <?= (string) $doctor['id'] === (string) $values['doctorId'] ? 'selected' : '' ?>>
                            <?= e($doctor['name']) ?> — <?= e($doctor['specialty']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'doctorId') ?>
            </div>

            <div class="form-row">
                <div class="form-group<?= isset($errors['appointmentDate']) ? ' field-has-error' : '' ?>">
                    <label for="appointmentDate">Preferred date</label>
                    <input type="date" id="appointmentDate" name="appointmentDate"
                           value="<?= e($values['date']) ?>" min="<?= e(today()) ?>" required data-rule="date">
                    <?= field_error($errors, 'appointmentDate') ?>
                </div>

                <div class="form-group<?= isset($errors['appointmentTime']) ? ' field-has-error' : '' ?>">
                    <label for="appointmentTime">Preferred time</label>
                    <input type="time" id="appointmentTime" name="appointmentTime"
                           value="<?= e($values['time']) ?>" min="09:00" max="17:00" required data-rule="time">
                    <span class="form-hint">Between 09:00 and 17:00.</span>
                    <?= field_error($errors, 'appointmentTime') ?>
                </div>
            </div>

            <div class="form-group<?= isset($errors['reason']) ? ' field-has-error' : '' ?>">
                <label for="reason">Reason for the visit</label>
                <textarea id="reason" name="reason" maxlength="1000"
                          placeholder="Briefly describe the symptoms or the purpose of the visit…"><?= e($values['reason']) ?></textarea>
                <?= field_error($errors, 'reason') ?>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn">
                    <?= $editing !== null ? 'Save changes' : 'Confirm appointment' ?>
                </button>
                <?php if ($editing !== null): ?>
                    <a class="btn btn-ghost" href="appointments.php">Cancel editing</a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <!-- ------------------------------------------------------------------ -->
    <section class="card">
        <div class="card-head">
            <h2>
                <?= $totalRows ?> appointment<?= $totalRows === 1 ? '' : 's' ?>
                <?php if ($pageCount > 1): ?>
                    <span class="muted small">page <?= $page ?> of <?= $pageCount ?></span>
                <?php endif; ?>
            </h2>
        </div>

        <form method="get" action="appointments.php" class="toolbar" role="search">
            <div class="form-group">
                <label for="q">Search</label>
                <input type="search" id="q" name="q" value="<?= e($filters['search']) ?>"
                       placeholder="Patient, email, phone or specialist">
            </div>
            <div class="form-group">
                <label for="doctorFilter">Specialist</label>
                <select id="doctorFilter" name="doctor">
                    <option value="">All specialists</option>
                    <?php foreach ($doctors as $doctor): ?>
                        <option value="<?= (int) $doctor['id'] ?>"
                            <?= (int) $filters['doctor'] === (int) $doctor['id'] ? 'selected' : '' ?>>
                            <?= e($doctor['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="statusFilter">Status</label>
                <select id="statusFilter" name="status">
                    <option value="">Any status</option>
                    <?php foreach (APPOINTMENT_STATUSES as $status): ?>
                        <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>>
                            <?= e($status) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="from">From</label>
                <input type="date" id="from" name="from" value="<?= e($filters['from']) ?>">
            </div>
            <div class="form-group">
                <label for="to">To</label>
                <input type="date" id="to" name="to" value="<?= e($filters['to']) ?>">
            </div>
            <div class="form-group">
                <button class="btn" type="submit">Filter</button>
            </div>
            <div class="form-group">
                <a class="btn btn-ghost" href="appointments.php">Reset</a>
            </div>
        </form>

        <?php if ($appointments === []): ?>
            <p class="empty-state">No appointments match those filters.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <caption class="visually-hidden">Appointment results</caption>
                    <thead>
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">Patient</th>
                        <th scope="col">Specialist</th>
                        <th scope="col">Date &amp; time</th>
                        <th scope="col">Reason</th>
                        <th scope="col">Status</th>
                        <th scope="col">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($appointments as $appointment): ?>
                        <?php $badge = status_badge($appointment['status']); ?>
                        <tr>
                            <td class="muted"><?= (int) $appointment['id'] ?></td>
                            <td>
                                <span class="cell-strong"><?= e($appointment['patientName']) ?></span><br>
                                <span class="muted small"><?= e($appointment['patientEmail']) ?></span><br>
                                <span class="muted small"><?= e($appointment['patientPhone']) ?></span>
                            </td>
                            <td>
                                <?= e($appointment['doctorName']) ?><br>
                                <span class="muted small"><?= e($appointment['specialty']) ?></span>
                            </td>
                            <td>
                                <?= e(format_date($appointment['date'])) ?><br>
                                <span class="muted small"><?= e(format_time($appointment['time'])) ?></span>
                            </td>
                            <td><?= $appointment['reason'] !== '' ? e($appointment['reason']) : '<span class="muted">—</span>' ?></td>
                            <td><span class="<?= e($badge['class']) ?>"><?= e($badge['label']) ?></span></td>
                            <td>
                                <div class="row-actions">
                                    <a class="btn btn-ghost btn-small"
                                       href="appointments.php?edit=<?= (int) $appointment['id'] ?>">Edit</a>

                                    <?php if ($appointment['status'] !== 'Cancelled'): ?>
                                        <form method="post" action="appointments.php" class="inline-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="cancel">
                                            <input type="hidden" name="id" value="<?= (int) $appointment['id'] ?>">
                                            <button type="submit" class="btn btn-ghost btn-small"
                                                    data-confirm="Cancel this appointment?">Cancel</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($isAdmin && $appointment['status'] === 'Confirmed'): ?>
                                        <form method="post" action="appointments.php" class="inline-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="complete">
                                            <input type="hidden" name="id" value="<?= (int) $appointment['id'] ?>">
                                            <button type="submit" class="btn btn-ghost btn-small">Complete</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($isAdmin): ?>
                                        <form method="post" action="appointments.php" class="inline-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $appointment['id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-small"
                                                    data-confirm="Delete appointment #<?= (int) $appointment['id'] ?> permanently?">
                                                Delete
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($pageCount > 1): ?>
                <nav class="pager" aria-label="Appointment list pages">
                    <?php if ($page > 1): ?>
                        <a class="pill" href="appointments.php?<?= e(query_with(['page' => $page - 1])) ?>">← Previous</a>
                    <?php endif; ?>
                    <span class="muted small">Showing
                        <?= ($page - 1) * $perPage + 1 ?>–<?= min($totalRows, $page * $perPage) ?>
                        of <?= $totalRows ?></span>
                    <?php if ($page < $pageCount): ?>
                        <a class="pill" href="appointments.php?<?= e(query_with(['page' => $page + 1])) ?>">Next →</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
<?php page_end(); ?>
