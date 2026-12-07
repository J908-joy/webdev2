<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

if (is_logged_in()) {
    redirect('index.php');
}

$errors = [];
$values = ['fullName' => '', 'email' => ''];

if (is_post()) {
    require_csrf();
    $values['fullName'] = post_string('fullName');
    $values['email'] = strtolower(post_string('email'));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');

    $errors = collect_errors([
        'fullName' => validate_person_name($values['fullName'], 'full name'),
        'email' => validate_email($values['email']),
        'password' => validate_password($password),
        'password_confirm' => $password !== $confirm ? 'The two passwords do not match.' : null,
    ]);

    // 5 new accounts per hour per IP address.
    if ($errors === []) {
        rate_limit('register', (int) config('security.register_window'), (int) config('security.register_max'));

        [$row, $error] = register_patient($values['fullName'], $values['email'], $password);
        if ($error !== null) {
            $errors['email'] = $error;
        } else {
            establish_session($row);
            flash('success', 'Your patient account is ready. Book your first appointment below.');
            redirect('appointments.php#new');
        }
    }
}

page_start('Create an account', ['bodyClass' => 'auth-page']);
?>
<div class="auth-shell">
    <section class="auth-aside">
        <h2>Join the patient portal</h2>
        <p>Registration is open to patients. Staff accounts are created by an administrator.</p>
        <ul class="auth-list">
            <li>Your own appointment history in one place</li>
            <li>Contact details filled in automatically when you book</li>
            <li>Cancel or rebook without phoning the hospital</li>
            <li>Passwords are hashed — never stored as plain text</li>
        </ul>
    </section>

    <section class="auth-card">
        <h1>Create a patient account</h1>
        <p class="muted">It takes less than a minute.</p>

        <?= error_summary($errors, [
            'fullName' => 'Full name',
            'email' => 'Email',
            'password' => 'Password',
            'password_confirm' => 'Confirmation',
        ]) ?>

        <form method="post" action="register.php" data-validate novalidate>
            <?= csrf_field() ?>

            <div class="form-group<?= isset($errors['fullName']) ? ' field-has-error' : '' ?>">
                <label for="fullName">Full name</label>
                <input type="text" id="fullName" name="fullName" value="<?= e($values['fullName']) ?>"
                       autocomplete="name" maxlength="120" required data-rule="person-name">
                <?= field_error($errors, 'fullName') ?>
            </div>

            <div class="form-group<?= isset($errors['email']) ? ' field-has-error' : '' ?>">
                <label for="email">Email address</label>
                <input type="email" id="email" name="email" value="<?= e($values['email']) ?>"
                       autocomplete="email" maxlength="254" required data-rule="email">
                <?= field_error($errors, 'email') ?>
            </div>

            <div class="form-row">
                <div class="form-group<?= isset($errors['password']) ? ' field-has-error' : '' ?>">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password"
                           autocomplete="new-password" required data-rule="password">
                    <span class="form-hint">At least 12 characters.</span>
                    <?= field_error($errors, 'password') ?>
                </div>

                <div class="form-group<?= isset($errors['password_confirm']) ? ' field-has-error' : '' ?>">
                    <label for="password_confirm">Confirm password</label>
                    <input type="password" id="password_confirm" name="password_confirm"
                           autocomplete="new-password" required data-rule="password"
                           data-confirm-with="password">
                    <?= field_error($errors, 'password_confirm') ?>
                </div>
            </div>

            <button type="submit" class="btn btn-full">Create patient account</button>
        </form>

        <p class="auth-footer">
            Already registered? <a href="login.php">Sign in instead</a>.
        </p>
    </section>
</div>
<?php page_end(); ?>
