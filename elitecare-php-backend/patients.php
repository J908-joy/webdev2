<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/models.php';

require_admin();

$search = query_string('q');
$patients = patients_summary($search);
$selected = query_string('email');
$history = $selected !== '' ? patient_history($selected) : [];
$selectedName = $history !== [] ? (string) $history[0]['patient_name'] : '';

page_start('Patients', ['active' => 'patients']);
?>
<div class="page-head">
    <div>
        <h1>Patient records</h1>
        <p>Every patient who has ever booked, with visit counts and a full clinical history.</p>
    </div>
    <a class="btn btn-ghost" href="export.php?type=patients">Export CSV</a>
</div>

<section class="card">
    <form method="get" action="patients.php" class="toolbar" role="search">
        <div class="form-group">
            <label for="q">Search patients</label>
            <input type="search" id="q" name="q" value="<?= e($search) ?>"
                   placeholder="Name, email address or phone number">
        </div>
        <div class="form-group"><button class="btn" type="submit">Search</button></div>
        <div class="form-group"><a class="btn btn-ghost" href="patients.php">Reset</a></div>
    </form>

    <?php if ($patients === []): ?>
        <p class="empty-state">No patients found. Patient records appear here after the first booking.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <caption><?= count($patients) ?> patient<?= count($patients) === 1 ? '' : 's' ?> found</caption>
                <thead>
                <tr>
                    <th scope="col">Patient</th>
                    <th scope="col">Contact</th>
                    <th scope="col" class="numeric">Visits</th>
                    <th scope="col">First visit</th>
                    <th scope="col">Latest visit</th>
                    <th scope="col">History</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($patients as $patient): ?>
                    <tr>
                        <td class="cell-strong"><?= e($patient['name']) ?></td>
                        <td>
                            <?= e($patient['email']) ?><br>
                            <span class="muted small"><?= e($patient['phone']) ?></span>
                        </td>
                        <td class="numeric"><?= (int) $patient['visits'] ?></td>
                        <td><?= e(format_date($patient['firstVisit'])) ?></td>
                        <td><?= e(format_date($patient['lastVisit'])) ?></td>
                        <td>
                            <a class="btn btn-ghost btn-small"
                               href="patients.php?email=<?= e(urlencode($patient['email'])) ?>">View</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($selected !== '' && $history !== []): ?>
    <section class="card" style="margin-top:1.5rem">
        <div class="card-head">
            <div>
                <h2>Clinical history — <?= e($selectedName) ?></h2>
                <p class="card-sub"><?= e($selected) ?> &middot; <?= count($history) ?> visit(s) on record</p>
            </div>
            <a class="btn btn-ghost btn-small" href="patients.php?q=<?= e(urlencode($selectedName)) ?>">Back to list</a>
        </div>
        <div class="table-wrap">
            <table>
                <caption class="visually-hidden">Appointment history for <?= e($selectedName) ?></caption>
                <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Date</th>
                    <th scope="col">Time</th>
                    <th scope="col">Specialist</th>
                    <th scope="col">Reason</th>
                    <th scope="col">Status</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($history as $visit): ?>
                    <?php $badge = status_badge((string) $visit['status']); ?>
                    <tr>
                        <td class="muted"><?= (int) $visit['id'] ?></td>
                        <td class="cell-strong"><?= e(format_date((string) $visit['appointment_date'])) ?></td>
                        <td><?= e(format_time((string) $visit['appointment_time'])) ?></td>
                        <td>
                            <?= e((string) $visit['doctor_name']) ?><br>
                            <span class="muted small"><?= e((string) $visit['specialty']) ?></span>
                        </td>
                        <td><?= $visit['reason'] !== '' ? e((string) $visit['reason']) : '<span class="muted">—</span>' ?></td>
                        <td><span class="<?= e($badge['class']) ?>"><?= e($badge['label']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
<?php page_end(); ?>
