<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/models.php';

require_admin();

$errors = [];
$values = [
    'patientName' => '',
    'consultationFee' => '',
    'medicalFee' => '',
    'paymentMethod' => '',
    'paymentStatus' => '',
];

$action = post_string('action');

if (is_post()) {
    require_csrf();

    if ($action === 'create') {
        $values = [
            'patientName' => post_string('patientName'),
            'consultationFee' => post_string('consultationFee'),
            'medicalFee' => post_string('medicalFee'),
            'paymentMethod' => post_string('paymentMethod'),
            'paymentStatus' => post_string('paymentStatus'),
        ];

        $errors = collect_errors([
            'patientName' => validate_person_name($values['patientName'], 'patient name'),
            'consultationFee' => validate_money($values['consultationFee'], 'consultation fee'),
            'medicalFee' => validate_money($values['medicalFee'], 'medical fee'),
            'paymentMethod' => validate_choice($values['paymentMethod'], CONSULTATION_METHODS, 'payment method'),
            'paymentStatus' => validate_choice($values['paymentStatus'], PAYMENT_STATUSES, 'payment status'),
        ]);

        if ($errors === []) {
            $id = bill_create(
                $values['patientName'],
                (float) $values['consultationFee'],
                (float) $values['medicalFee'],
                $values['paymentMethod'],
                $values['paymentStatus']
            );
            $total = (float) $values['consultationFee'] + (float) $values['medicalFee'];
            flash('success', 'Invoice #' . $id . ' raised for ' . money($total) . '.');
            redirect('billing.php');
        }
    }

    if ($action === 'mark-paid' || $action === 'mark-unpaid' || $action === 'delete') {
        $id = post_int('id');
        if ($action === 'delete') {
            bill_delete($id);
            flash('info', 'Invoice #' . $id . ' was deleted.');
        } else {
            bill_set_status($id, $action === 'mark-paid' ? 'Paid' : 'Unpaid');
            flash('success', 'Invoice #' . $id . ' marked as ' . ($action === 'mark-paid' ? 'paid' : 'unpaid') . '.');
        }
        redirect('billing.php');
    }
}

$filters = [
    'search' => query_string('q'),
    'status' => query_string('status'),
    'method' => query_string('method'),
];
$bills = bills_search($filters);
$totals = ['all' => 0.0, 'paid' => 0.0, 'unpaid' => 0.0];
foreach ($bills as $bill) {
    $totals['all'] += $bill['total'];
    $totals[$bill['status'] === 'Paid' ? 'paid' : 'unpaid'] += $bill['total'];
}

page_start('Billing', ['active' => 'billing']);
?>
<div class="page-head">
    <div>
        <h1>Billing ledger</h1>
        <p>Raise itemised invoices, record payments and track what is still outstanding.</p>
    </div>
</div>

<section class="grid-4" aria-label="Billing totals">
    <div class="stat">
        <span class="stat-label">Invoices shown</span>
        <span class="stat-value"><?= count($bills) ?></span>
        <span class="stat-note">Most recent 300 records</span>
    </div>
    <div class="stat teal">
        <span class="stat-label">Total billed</span>
        <span class="stat-value" style="font-size:1.4rem"><?= e(money($totals['all'])) ?></span>
    </div>
    <div class="stat">
        <span class="stat-label">Paid</span>
        <span class="stat-value" style="font-size:1.4rem"><?= e(money($totals['paid'])) ?></span>
    </div>
    <div class="stat amber">
        <span class="stat-label">Outstanding</span>
        <span class="stat-value" style="font-size:1.4rem"><?= e(money($totals['unpaid'])) ?></span>
    </div>
</section>

<div class="grid-2" style="margin-top:1.5rem">
    <section class="card">
        <h2>Generate a patient bill</h2>
        <p class="card-sub">The total is calculated on the server from both fee fields.</p>

        <?= error_summary($errors, [
            'patientName' => 'Patient name',
            'consultationFee' => 'Consultation fee',
            'medicalFee' => 'Medical fee',
            'paymentMethod' => 'Payment method',
            'paymentStatus' => 'Payment status',
        ]) ?>

        <form method="post" action="billing.php" data-validate novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">

            <div class="form-group<?= isset($errors['patientName']) ? ' field-has-error' : '' ?>">
                <label for="patientName">Patient full name</label>
                <input type="text" id="patientName" name="patientName"
                       value="<?= e($values['patientName']) ?>" maxlength="120" required
                       data-rule="person-name" placeholder="e.g. Joy Wangechi">
                <?= field_error($errors, 'patientName') ?>
            </div>

            <div class="form-row">
                <div class="form-group<?= isset($errors['consultationFee']) ? ' field-has-error' : '' ?>">
                    <label for="consultationFee">Consultation fee (KSh)</label>
                    <input type="number" id="consultationFee" name="consultationFee" step="0.01" min="0"
                           value="<?= e($values['consultationFee']) ?>" required data-rule="money"
                           placeholder="e.g. 2000">
                    <?= field_error($errors, 'consultationFee') ?>
                </div>

                <div class="form-group<?= isset($errors['medicalFee']) ? ' field-has-error' : '' ?>">
                    <label for="medicalFee">Medication &amp; lab fee (KSh)</label>
                    <input type="number" id="medicalFee" name="medicalFee" step="0.01" min="0"
                           value="<?= e($values['medicalFee']) ?>" required data-rule="money"
                           placeholder="e.g. 5000">
                    <?= field_error($errors, 'medicalFee') ?>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group<?= isset($errors['paymentMethod']) ? ' field-has-error' : '' ?>">
                    <label for="paymentMethod">Payment method</label>
                    <select id="paymentMethod" name="paymentMethod" required>
                        <option value="">Select a payment method</option>
                        <?php foreach (CONSULTATION_METHODS as $method): ?>
                            <option value="<?= e($method) ?>" <?= $values['paymentMethod'] === $method ? 'selected' : '' ?>>
                                <?= e($method) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'paymentMethod') ?>
                </div>

                <div class="form-group<?= isset($errors['paymentStatus']) ? ' field-has-error' : '' ?>">
                    <label for="paymentStatus">Payment status</label>
                    <select id="paymentStatus" name="paymentStatus" required>
                        <option value="">Select payment status</option>
                        <?php foreach (PAYMENT_STATUSES as $status): ?>
                            <option value="<?= e($status) ?>" <?= $values['paymentStatus'] === $status ? 'selected' : '' ?>>
                                <?= e($status) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'paymentStatus') ?>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn">Generate invoice</button>
                <a class="btn btn-ghost" href="reports.php">View reports</a>
            </div>
        </form>
    </section>

    <section class="card">
        <div class="card-head">
            <h2>Ledger</h2>
            <a class="btn btn-ghost btn-small" href="export.php?type=bills">Export CSV</a>
        </div>

        <form method="get" action="billing.php" class="toolbar" role="search">
            <div class="form-group">
                <label for="q">Patient</label>
                <input type="search" id="q" name="q" value="<?= e($filters['search']) ?>" placeholder="Search by name">
            </div>
            <div class="form-group">
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="">Any</option>
                    <?php foreach (PAYMENT_STATUSES as $status): ?>
                        <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>>
                            <?= e($status) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="method">Method</label>
                <select id="method" name="method">
                    <option value="">Any</option>
                    <?php foreach (CONSULTATION_METHODS as $method): ?>
                        <option value="<?= e($method) ?>" <?= $filters['method'] === $method ? 'selected' : '' ?>>
                            <?= e($method) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <button class="btn" type="submit">Filter</button>
            </div>
            <div class="form-group">
                <a class="btn btn-ghost" href="billing.php">Reset</a>
            </div>
        </form>

        <?php if ($bills === []): ?>
            <p class="empty-state">No invoices yet. Raise the first one with the form.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <caption class="visually-hidden">Billing ledger</caption>
                    <thead>
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">Patient</th>
                        <th scope="col" class="numeric">Consultation</th>
                        <th scope="col" class="numeric">Medical</th>
                        <th scope="col" class="numeric">Total</th>
                        <th scope="col">Method</th>
                        <th scope="col">Status</th>
                        <th scope="col">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($bills as $bill): ?>
                        <?php $badge = status_badge($bill['status']); ?>
                        <tr class="<?= $bill['status'] === 'Paid' ? 'is-positive' : '' ?>">
                            <td class="muted"><?= (int) $bill['id'] ?></td>
                            <td>
                                <span class="cell-strong"><?= e($bill['patientName']) ?></span><br>
                                <span class="muted small"><?= e(format_date(substr($bill['createdAt'], 0, 10))) ?></span>
                            </td>
                            <td class="numeric"><?= e(number_format($bill['consultationFee'], 2)) ?></td>
                            <td class="numeric"><?= e(number_format($bill['medicalFee'], 2)) ?></td>
                            <td class="numeric cell-strong"><?= e(number_format($bill['total'], 2)) ?></td>
                            <td><?= e($bill['method']) ?></td>
                            <td><span class="<?= e($badge['class']) ?>"><?= e($badge['label']) ?></span></td>
                            <td>
                                <div class="row-actions">
                                    <form method="post" action="billing.php" class="inline-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $bill['id'] ?>">
                                        <input type="hidden" name="action"
                                               value="<?= $bill['status'] === 'Paid' ? 'mark-unpaid' : 'mark-paid' ?>">
                                        <button type="submit" class="btn btn-ghost btn-small">
                                            <?= $bill['status'] === 'Paid' ? 'Mark unpaid' : 'Mark paid' ?>
                                        </button>
                                    </form>
                                    <form method="post" action="billing.php" class="inline-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $bill['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-small"
                                                data-confirm="Delete invoice #<?= (int) $bill['id'] ?> permanently?">
                                            Delete
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                    <tr>
                        <th scope="row" colspan="4">Totals shown</th>
                        <th class="numeric"><?= e(number_format($totals['all'], 2)) ?></th>
                        <th colspan="3">
                            Paid <?= e(money($totals['paid'])) ?> &middot; Outstanding <?= e(money($totals['unpaid'])) ?>
                        </th>
                    </tr>
                    </tfoot>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php page_end(); ?>
