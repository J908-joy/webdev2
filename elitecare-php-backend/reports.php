<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/models.php';

require_admin();

$from = query_string('from', date('Y-m-01'));
$to = query_string('to', today());

// Guard the date range so a crafted URL cannot break the report.
foreach (['from' => $from, 'to' => $to] as $key => $value) {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if ($date === false || $date->format('Y-m-d') !== $value) {
        [$from, $to] = [date('Y-m-01'), today()];
        break;
    }
}
if ($from > $to) {
    [$from, $to] = [$to, $from];
}

$byDoctor = report_appointments_by_doctor($from, $to);
$revenue = report_revenue_by_month(6);
$statusMix = report_status_mix($from, $to);
$weekday = report_bookings_by_weekday($from, $to);
$totals = report_totals($from, $to);

// Data for the three charts.
$doctorChart = [];
foreach ($byDoctor as $row) {
    $doctorChart[] = ['label' => $row['label'], 'value' => $row['value']];
}
$revenueChart = [];
foreach ($revenue as $row) {
    $revenueChart[] = ['label' => $row['label'], 'value' => $row['value']];
}

$statusClasses = ['Confirmed' => '', 'Completed' => 'teal', 'Cancelled' => 'amber'];

page_start('Reports', ['active' => 'reports']);
?>
<div class="page-head">
    <div>
        <h1>Hospital reports</h1>
        <p>Three reports computed directly from the MySQL tables — printable and exportable.</p>
    </div>
    <div class="btn-group" style="margin-top:0">
        <button class="btn btn-ghost" type="button" data-print>Print / save as PDF</button>
        <a class="btn btn-ghost" href="export.php?type=appointments&from=<?= e($from) ?>&to=<?= e($to) ?>">Export appointments</a>
        <a class="btn btn-ghost" href="export.php?type=bills">Export bills</a>
    </div>
</div>

<section class="card">
    <form method="get" action="reports.php" class="toolbar">
        <div class="form-group">
            <label for="from">Report from</label>
            <input type="date" id="from" name="from" value="<?= e($from) ?>">
        </div>
        <div class="form-group">
            <label for="to">Report to</label>
            <input type="date" id="to" name="to" value="<?= e($to) ?>">
        </div>
        <div class="form-group">
            <button class="btn" type="submit">Apply range</button>
        </div>
        <div class="form-group">
            <a class="btn btn-ghost" href="reports.php">This month</a>
        </div>
    </form>
</section>

<section class="grid-4" style="margin-top:1.5rem" aria-label="Report summary">
    <div class="stat">
        <span class="stat-label">Appointments</span>
        <span class="stat-value"><?= (int) $totals['appointments'] ?></span>
        <span class="stat-note"><?= e(format_date($from)) ?> – <?= e(format_date($to)) ?></span>
    </div>
    <div class="stat teal">
        <span class="stat-label">Invoices raised</span>
        <span class="stat-value"><?= (int) $totals['bills'] ?></span>
        <span class="stat-note">Total billed <?= e(money($totals['billed'])) ?></span>
    </div>
    <div class="stat">
        <span class="stat-label">Collected</span>
        <span class="stat-value" style="font-size:1.4rem"><?= e(money($totals['paid'])) ?></span>
        <span class="stat-note">Outstanding <?= e(money($totals['unpaid'])) ?></span>
    </div>
    <div class="stat amber">
        <span class="stat-label">New accounts</span>
        <span class="stat-value"><?= (int) $totals['newAccounts'] ?></span>
        <span class="stat-note">Registered in this period</span>
    </div>
</section>

<!-- REPORT 1 ------------------------------------------------------------- -->
<section class="card" style="margin-top:1.5rem">
    <div class="card-head">
        <div>
            <h2>Report 1 — Appointments per specialist</h2>
            <p class="card-sub">Bookings handled by each specialist within the selected range.</p>
        </div>
    </div>
    <div class="chart-block">
        <?= bar_chart($doctorChart, '', 200) ?>
    </div>
    <div class="table-wrap">
        <table>
            <caption>Appointment workload by specialist (<?= e(format_date($from)) ?> – <?= e(format_date($to)) ?>)</caption>
            <thead>
            <tr>
                <th scope="col">Specialist</th>
                <th scope="col">Department</th>
                <th scope="col" class="numeric">Appointments</th>
                <th scope="col" class="numeric">Cancelled</th>
                <th scope="col" class="numeric">Completed</th>
            </tr>
            </thead>
            <tbody>
            <?php
            $totalAppointments = 0;
            $totalCancelled = 0;
            foreach ($byDoctor as $row):
                $totalAppointments += $row['value'];
                $totalCancelled += $row['cancelled'];
            ?>
                <tr>
                    <td class="cell-strong"><?= e($row['label']) ?></td>
                    <td><?= e($row['specialty']) ?></td>
                    <td class="numeric"><?= (int) $row['value'] ?></td>
                    <td class="numeric"><?= (int) $row['cancelled'] ?></td>
                    <td class="numeric"><?= (int) $row['value'] - (int) $row['cancelled'] ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
            <tr>
                <th scope="row" colspan="2">Hospital total</th>
                <th class="numeric"><?= $totalAppointments ?></th>
                <th class="numeric"><?= $totalCancelled ?></th>
                <th class="numeric"><?= $totalAppointments - $totalCancelled ?></th>
            </tr>
            </tfoot>
        </table>
    </div>
</section>

<!-- REPORT 2 ------------------------------------------------------------- -->
<section class="card" style="margin-top:1.5rem">
    <div class="card-head">
        <div>
            <h2>Report 2 — Revenue by month</h2>
            <p class="card-sub">Payments collected over the last six months, with billing totals.</p>
        </div>
    </div>
    <div class="chart-block">
        <?= bar_chart($revenueChart, 'KSh ', 200) ?>
    </div>
    <div class="table-wrap">
        <table>
            <caption>Revenue summary — last six months</caption>
            <thead>
            <tr>
                <th scope="col">Month</th>
                <th scope="col" class="numeric">Invoices</th>
                <th scope="col" class="numeric">Billed (KSh)</th>
                <th scope="col" class="numeric">Collected (KSh)</th>
                <th scope="col" class="numeric">Outstanding (KSh)</th>
            </tr>
            </thead>
            <tbody>
            <?php
            $sumBilled = 0.0;
            $sumPaid = 0.0;
            foreach ($revenue as $row):
                $sumBilled += $row['billed'];
                $sumPaid += $row['paid'];
            ?>
                <tr>
                    <td class="cell-strong"><?= e($row['label']) ?></td>
                    <td class="numeric"><?= (int) $row['count'] ?></td>
                    <td class="numeric"><?= e(number_format($row['billed'], 2)) ?></td>
                    <td class="numeric"><?= e(number_format($row['paid'], 2)) ?></td>
                    <td class="numeric"><?= e(number_format($row['billed'] - $row['paid'], 2)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
            <tr>
                <th scope="row">Total</th>
                <th class="numeric"><?= (int) array_sum(array_column($revenue, 'count')) ?></th>
                <th class="numeric"><?= e(number_format($sumBilled, 2)) ?></th>
                <th class="numeric"><?= e(number_format($sumPaid, 2)) ?></th>
                <th class="numeric"><?= e(number_format($sumBilled - $sumPaid, 2)) ?></th>
            </tr>
            </tfoot>
        </table>
    </div>
</section>

<!-- REPORT 3 ------------------------------------------------------------- -->
<section class="card" style="margin-top:1.5rem">
    <div class="card-head">
        <div>
            <h2>Report 3 — Appointment status and busiest days</h2>
            <p class="card-sub">How bookings were resolved and which weekdays carry the load.</p>
        </div>
    </div>

    <div class="grid-2 equal">
        <div>
            <h3>Status mix</h3>
            <div class="meter" role="table" aria-label="Appointment status mix">
                <?php foreach ($statusMix as $row): ?>
                    <div class="meter-row" role="row">
                        <span role="cell"><?= e($row['label']) ?></span>
                        <span class="meter-track" role="cell">
                            <span class="meter-fill <?= e($statusClasses[$row['label']] ?? '') ?>"
                                  style="width:<?= (float) $row['share'] ?>%"></span>
                        </span>
                        <span class="meter-value" role="cell"><?= (int) $row['value'] ?> (<?= (float) $row['share'] ?>%)</span>
                    </div>
                <?php endforeach; ?>
            </div>

            <h3 style="margin-top:1.5rem">Status breakdown</h3>
            <div class="table-wrap">
                <table>
                    <caption class="visually-hidden">Appointment status breakdown</caption>
                    <thead>
                    <tr>
                        <th scope="col">Status</th>
                        <th scope="col" class="numeric">Count</th>
                        <th scope="col" class="numeric">Share</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($statusMix as $row): ?>
                        <tr>
                            <td><?= e($row['label']) ?></td>
                            <td class="numeric"><?= (int) $row['value'] ?></td>
                            <td class="numeric"><?= (float) $row['share'] ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div>
            <h3>Bookings by weekday</h3>
            <div class="chart-block">
                <?= bar_chart($weekday, '', 200) ?>
            </div>
            <p class="muted small">Saturday and Sunday activity shows any weekend cover the hospital provides.</p>
        </div>
    </div>
</section>
<?php page_end(); ?>
