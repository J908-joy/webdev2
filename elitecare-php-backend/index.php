<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/models.php';

$user = current_user();
$isAdmin = $user !== null && $user['role'] === 'admin';
$stats = $isAdmin ? dashboard_stats() : [];
$upcoming = $user !== null ? appointments_upcoming(6, $isAdmin ? null : $user['id']) : [];
$todaySchedule = $isAdmin ? appointments_today() : [];
$activity = $isAdmin ? recent_activity(8) : [];

page_start('Dashboard', ['active' => 'dashboard']);
?>

<?php if ($user === null): ?>
    <section class="hero">
        <h1>Calm, coordinated care starts here.</h1>
        <p>
            EliteCare brings patient appointments, clinical records and hospital billing into one
            secure portal — no double bookings, no lost paperwork, and a clear view of every
            patient visit.
        </p>
        <div class="btn-group">
            <a class="btn" href="register.php">Create a patient account</a>
            <a class="btn btn-secondary" href="login.php">Sign in</a>
        </div>
        <div class="hero-meta">
            <span>5 specialists across 5 departments</span>
            <span>Appointments 09:00 – 17:00</span>
            <span>Billing and reports for administrators</span>
        </div>
    </section>

    <section class="grid-3">
        <article class="card">
            <h3>Patient scheduling</h3>
            <p class="muted">
                Book a specialist by department. The system blocks any slot that is already
                taken, so two patients are never given the same doctor at the same time.
            </p>
        </article>
        <article class="card">
            <h3>Clinical records</h3>
            <p class="muted">
                Every visit keeps the patient's details, the specialist, the reason for the visit
                and its status, so a full history is one click away.
            </p>
        </article>
        <article class="card">
            <h3>Billing and reports</h3>
            <p class="muted">
                Administrators generate itemised invoices, track paid and unpaid balances, and
                print three reports plus a CSV export.
            </p>
        </article>
    </section>

    <section class="card card-muted" style="margin-top:1.5rem">
        <h3>How to sign in</h3>
        <p class="muted">
            Patient accounts are created from the <a href="register.php">registration page</a>.
            The administrator account is provisioned from the environment variables described in
            the README, so it can never be created by a public visitor.
        </p>
    </section>
<?php else: ?>
    <div class="page-head">
        <div>
            <h1>Welcome back, <?= e(explode(' ', $user['fullName'])[0]) ?></h1>
            <p>
                <?= $isAdmin
                    ? 'Hospital overview for today, ' . e(date('l, j F Y')) . '.'
                    : 'Your appointments and account at a glance.' ?>
            </p>
        </div>
        <div class="btn-group" style="margin-top:0">
            <a class="btn" href="appointments.php#new">Book appointment</a>
            <?php if ($isAdmin): ?>
                <a class="btn btn-secondary" href="billing.php">New invoice</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($isAdmin): ?>
        <section class="grid-4" aria-label="Hospital statistics">
            <div class="stat">
                <span class="stat-label">Today's appointments</span>
                <span class="stat-value"><?= (int) $stats['todayAppointments'] ?></span>
                <span class="stat-note"><?= (int) $stats['upcomingWeek'] ?> confirmed in the next 7 days</span>
            </div>
            <div class="stat teal">
                <span class="stat-label">Registered patients</span>
                <span class="stat-value"><?= (int) $stats['patients'] ?></span>
                <span class="stat-note"><?= (int) $stats['accounts'] ?> portal accounts</span>
            </div>
            <div class="stat amber">
                <span class="stat-label">Paid this month</span>
                <span class="stat-value" style="font-size:1.4rem"><?= e(money($stats['revenueMonth'])) ?></span>
                <span class="stat-note"><?= (int) $stats['billsCount'] ?> invoices on record</span>
            </div>
            <div class="stat red">
                <span class="stat-label">Outstanding</span>
                <span class="stat-value" style="font-size:1.4rem"><?= e(money($stats['outstanding'])) ?></span>
                <span class="stat-note">Unpaid invoices</span>
            </div>
        </section>

        <div class="grid-2" style="margin-top:1.5rem">
            <section class="card">
                <div class="card-head">
                    <h2>Today's schedule</h2>
                    <a class="btn btn-ghost btn-small" href="appointments.php">All appointments</a>
                </div>
                <?php if ($todaySchedule === []): ?>
                    <p class="empty-state">No appointments booked for today.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table>
                            <caption class="visually-hidden">Appointments scheduled for today</caption>
                            <thead>
                            <tr>
                                <th scope="col">Time</th>
                                <th scope="col">Patient</th>
                                <th scope="col">Specialist</th>
                                <th scope="col">Status</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($todaySchedule as $appointment): ?>
                                <?php $badge = status_badge($appointment['status']); ?>
                                <tr>
                                    <td class="cell-strong"><?= e(format_time($appointment['time'])) ?></td>
                                    <td><?= e($appointment['patientName']) ?></td>
                                    <td>
                                        <?= e($appointment['doctorName']) ?><br>
                                        <span class="muted small"><?= e($appointment['specialty']) ?></span>
                                    </td>
                                    <td><span class="<?= e($badge['class']) ?>"><?= e($badge['label']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <section class="card">
                <div class="card-head">
                    <h2>Recent activity</h2>
                </div>
                <?php if ($activity === []): ?>
                    <p class="empty-state">Nothing has happened yet. Book an appointment to get started.</p>
                <?php else: ?>
                    <ul class="timeline">
                        <?php foreach ($activity as $item): ?>
                            <li>
                                <time datetime="<?= e(str_replace(' ', 'T', $item['when'])) ?>">
                                    <?= e(format_date(substr($item['when'], 0, 10))) ?>
                                    <?= e(format_time(substr($item['when'], 11, 8))) ?>
                                </time>
                                <span><?= e($item['text']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </div>
    <?php endif; ?>

    <section class="card" style="margin-top:1.5rem">
        <div class="card-head">
            <h2>Your upcoming appointments</h2>
            <a class="btn btn-ghost btn-small" href="appointments.php">Manage appointments</a>
        </div>
        <?php if ($upcoming === []): ?>
            <p class="empty-state">
                You have no upcoming appointments.
                <a href="appointments.php#new">Book one now</a>.
            </p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <caption class="visually-hidden">Your upcoming appointments</caption>
                    <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Time</th>
                        <th scope="col">Specialist</th>
                        <th scope="col">Reason</th>
                        <th scope="col">Status</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($upcoming as $appointment): ?>
                        <?php $badge = status_badge($appointment['status']); ?>
                        <tr>
                            <td class="cell-strong"><?= e(format_date($appointment['date'])) ?></td>
                            <td><?= e(format_time($appointment['time'])) ?></td>
                            <td>
                                <?= e($appointment['doctorName']) ?><br>
                                <span class="muted small"><?= e($appointment['specialty']) ?></span>
                            </td>
                            <td><?= $appointment['reason'] !== '' ? e($appointment['reason']) : '<span class="muted">—</span>' ?></td>
                            <td><span class="<?= e($badge['class']) ?>"><?= e($badge['label']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php page_end(); ?>
