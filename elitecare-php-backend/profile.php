<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/models.php';

$user = require_login();

$errors = [];
$values = ['fullName' => $user['fullName'], 'email' => $user['email']];
$passwordErrors = [];

if (is_post()) {
    require_csrf();
    $action = post_string('action');

    if ($action === 'profile') {
        $values = ['fullName' => post_string('fullName'), 'email' => strtolower(post_string('email'))];
        $errors = collect_errors([
            'fullName' => validate_person_name($values['fullName'], 'full name'),
            'email' => validate_email($values['email']),
        ]);

        if ($errors === []) {
            $error = user_update_profile($user['id'], $values['fullName'], $values['email']);
            if ($error !== '') {
                $errors['email'] = $error;
            } else {
                flash('success', 'Your profile has been updated.');
                redirect('profile.php');
            }
        }
    }

    if ($action === 'password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['new_password_confirm'] ?? '');

        $statement = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $statement->execute([$user['id']]);
        $hash = (string) $statement->fetchColumn();

        $passwordErrors = collect_errors([
            'current_password' => password_verify($current, $hash) ? null : 'Your current password is incorrect.',
            'new_password' => validate_password($new),
            'new_password_confirm' => $new !== $confirm ? 'The two passwords do not match.' : null,
        ]);

        if ($passwordErrors === []) {
            update_password($user['id'], $new);
            forget_remember_token($user['id']);
            flash('success', 'Your password was changed. Please sign in again.');
            sign_out();
            redirect('login.php');
        }
    }
}

$myAppointments = appointments_search(['limit' => 10], $user['role'] === 'admin' ? null : $user['id']);

page_start('My account', ['active' => '']);
?>
<div class="page-head">
    <div>
        <h1>My account</h1>
        <p>Update your details or change your password.</p>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <h2>Profile</h2>
        <?= error_summary($errors, ['fullName' => 'Full name', 'email' => 'Email']) ?>
        <form method="post" action="profile.php" data-validate novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="profile">
            <div class="form-group<?= isset($errors['fullName']) ? ' field-has-error' : '' ?>">
                <label for="fullName">Full name</label>
                <input type="text" id="fullName" name="fullName" value="<?= e($values['fullName']) ?>"
                       maxlength="120" required data-rule="person-name">
                <?= field_error($errors, 'fullName') ?>
            </div>
            <div class="form-group<?= isset($errors['email']) ? ' field-has-error' : '' ?>">
                <label for="email">Email address</label>
                <input type="email" id="email" name="email" value="<?= e($values['email']) ?>"
                       maxlength="254" required data-rule="email">
                <?= field_error($errors, 'email') ?>
            </div>
            <div class="form-actions">
                <button class="btn" type="submit">Save changes</button>
            </div>
        </form>
    </section>

    <section class="card">
        <h2>Change password</h2>
        <?= error_summary($passwordErrors, [
            'current_password' => 'Current password',
            'new_password' => 'New password',
            'new_password_confirm' => 'Confirmation',
        ]) ?>
        <form method="post" action="profile.php" data-validate novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <div class="form-group<?= isset($passwordErrors['current_password']) ? ' field-has-error' : '' ?>">
                <label for="current_password">Current password</label>
                <input type="password" id="current_password" name="current_password"
                       autocomplete="current-password" required>
                <?= field_error($passwordErrors, 'current_password') ?>
            </div>
            <div class="form-group<?= isset($passwordErrors['new_password']) ? ' field-has-error' : '' ?>">
                <label for="new_password">New password</label>
                <input type="password" id="new_password" name="new_password"
                       autocomplete="new-password" required data-rule="password">
                <span class="form-hint">At least 12 characters.</span>
                <?= field_error($passwordErrors, 'new_password') ?>
            </div>
            <div class="form-group<?= isset($passwordErrors['new_password_confirm']) ? ' field-has-error' : '' ?>">
                <label for="new_password_confirm">Confirm new password</label>
                <input type="password" id="new_password_confirm" name="new_password_confirm"
                       autocomplete="new-password" required data-rule="password" data-confirm-with="new_password">
                <?= field_error($passwordErrors, 'new_password_confirm') ?>
            </div>
            <div class="form-actions">
                <button class="btn btn-secondary" type="submit">Change password</button>
            </div>
        </form>
    </section>
</div>

<section class="card" style="margin-top:1.5rem">
    <div class="card-head">
        <h2>Account summary</h2>
        <a class="btn btn-ghost btn-small" href="appointments.php">Manage appointments</a>
    </div>
    <dl class="kv">
        <dt>Role</dt>
        <dd><span class="role-chip role-<?= e($user['role']) ?>"><?= e(ucfirst($user['role'])) ?></span></dd>
        <dt>Email</dt>
        <dd><?= e($user['email']) ?></dd>
        <dt>Recent appointments</dt>
        <dd><?= count($myAppointments) ?> on record<?= $user['role'] === 'admin' ? ' (hospital-wide)' : '' ?></dd>
    </dl>
</section>
<?php page_end(); ?>
