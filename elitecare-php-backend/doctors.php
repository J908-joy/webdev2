<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/models.php';

$user = require_admin();

$errors = [];
$values = ['name' => '', 'specialty' => ''];

if (is_post()) {
    require_csrf();
    $action = post_string('action');

    if ($action === 'create') {
        $values = ['name' => post_string('name'), 'specialty' => post_string('specialty')];
        $errors = collect_errors([
            'name' => validate_person_name($values['name'], 'specialist name'),
            'specialty' => validate_person_name($values['specialty'], 'department'),
        ]);

        if ($errors === []) {
            $error = doctor_create($values['name'], $values['specialty']);
            if ($error !== '') {
                $errors['name'] = $error;
            } else {
                flash('success', $values['name'] . ' was added to the specialist register.');
                redirect('doctors.php');
            }
        }
    }

    if ($action === 'enable' || $action === 'disable') {
        $id = post_int('id');
        doctor_set_active($id, $action === 'enable');
        flash('info', 'Specialist availability updated.');
        redirect('doctors.php');
    }

    if ($action === 'user-enable' || $action === 'user-disable') {
        $id = post_int('id');
        if ($id === $user['id']) {
            flash('error', 'You cannot disable the account you are signed in with.');
        } else {
            user_set_active($id, $action === 'user-enable');
            flash('info', 'Account status updated.');
        }
        redirect('doctors.php');
    }
}

$doctors = doctors_all(false);
$accounts = users_list();

page_start('Specialists', ['active' => 'doctors']);
?>
<div class="page-head">
    <div>
        <h1>Specialists and accounts</h1>
        <p>Manage the departments patients can book and enable or disable portal accounts.</p>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <h2>Specialist register</h2>
        <p class="card-sub">Only active specialists appear in the booking form.</p>

        <?= error_summary($errors, ['name' => 'Name', 'specialty' => 'Department']) ?>

        <form method="post" action="doctors.php" data-validate novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="form-row">
                <div class="form-group<?= isset($errors['name']) ? ' field-has-error' : '' ?>">
                    <label for="name">Specialist name</label>
                    <input type="text" id="name" name="name" value="<?= e($values['name']) ?>"
                           maxlength="120" required data-rule="person-name" placeholder="e.g. Dr. Grace Kimani">
                    <?= field_error($errors, 'name') ?>
                </div>
                <div class="form-group<?= isset($errors['specialty']) ? ' field-has-error' : '' ?>">
                    <label for="specialty">Department</label>
                    <input type="text" id="specialty" name="specialty" value="<?= e($values['specialty']) ?>"
                           maxlength="80" required data-rule="person-name" placeholder="e.g. Neurology">
                    <?= field_error($errors, 'specialty') ?>
                </div>
            </div>
            <div class="form-actions">
                <button class="btn" type="submit">Add specialist</button>
            </div>
        </form>

        <hr class="divider">

        <div class="table-wrap">
            <table>
                <caption class="visually-hidden">Specialist register</caption>
                <thead>
                <tr>
                    <th scope="col">Specialist</th>
                    <th scope="col">Department</th>
                    <th scope="col">Availability</th>
                    <th scope="col">Action</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($doctors as $doctor): ?>
                    <tr>
                        <td class="cell-strong"><?= e($doctor['name']) ?></td>
                        <td><?= e($doctor['specialty']) ?></td>
                        <td>
                            <span class="badge <?= $doctor['active'] ? 'badge-completed' : 'badge-cancelled' ?>">
                                <?= $doctor['active'] ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                        <td>
                            <form method="post" action="doctors.php" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $doctor['id'] ?>">
                                <input type="hidden" name="action" value="<?= $doctor['active'] ? 'disable' : 'enable' ?>">
                                <button class="btn btn-ghost btn-small" type="submit">
                                    <?= $doctor['active'] ? 'Disable' : 'Enable' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <h2>Portal accounts</h2>
        <p class="card-sub">
            Patient accounts are created from the public registration page. Administrators are
            provisioned from environment variables, so no public visitor can create one.
        </p>

        <?php if ($accounts === []): ?>
            <p class="empty-state">No accounts yet.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <caption class="visually-hidden">Portal accounts</caption>
                    <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Role</th>
                        <th scope="col">Created</th>
                        <th scope="col">Active</th>
                        <th scope="col">Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($accounts as $account): ?>
                        <tr>
                            <td>
                                <span class="cell-strong"><?= e((string) $account['full_name']) ?></span><br>
                                <span class="muted small"><?= e((string) $account['email']) ?></span>
                            </td>
                            <td><span class="role-chip role-<?= e((string) $account['role']) ?>"><?= e((string) $account['role']) ?></span></td>
                            <td class="muted small"><?= e(format_date(substr((string) $account['created_at'], 0, 10))) ?></td>
                            <td>
                                <span class="badge <?= (int) $account['is_active'] === 1 ? 'badge-paid' : 'badge-cancelled' ?>">
                                    <?= (int) $account['is_active'] === 1 ? 'Yes' : 'No' ?>
                                </span>
                            </td>
                            <td>
                                <?php if ((int) $account['id'] === $user['id']): ?>
                                    <span class="muted small">You</span>
                                <?php else: ?>
                                    <form method="post" action="doctors.php" class="inline-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $account['id'] ?>">
                                        <input type="hidden" name="action"
                                               value="<?= (int) $account['is_active'] === 1 ? 'user-disable' : 'user-enable' ?>">
                                        <button class="btn btn-ghost btn-small" type="submit">
                                            <?= (int) $account['is_active'] === 1 ? 'Disable' : 'Enable' ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php page_end(); ?>
