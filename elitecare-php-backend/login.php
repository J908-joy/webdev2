<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

if (is_logged_in()) {
    redirect('index.php');
}

$errors = [];
$email = '';
$next = query_string('next');
$allowedNext = ['appointments.php', 'billing.php', 'reports.php', 'patients.php',
    'doctors.php', 'export.php', 'profile.php', 'index.php'];
if (!in_array($next, $allowedNext, true)) {
    $next = 'index.php';
}

if (is_post()) {
    require_csrf();
    $email = strtolower(post_string('email'));
    $password = (string) ($_POST['password'] ?? '');
    $remember = post_string('remember') !== '';

    $errors = collect_errors([
        'email' => validate_email($email),
        'password' => $password === '' ? 'Please enter your password.' : null,
    ]);

    if ($errors === []) {
        // 8 attempts per 15 minutes per IP address.
        rate_limit('login', (int) config('security.login_window'), (int) config('security.login_max'));

        $row = attempt_login($email, $password);
        if ($row === null) {
            $errors['form'] = 'Email or password is incorrect, or the account is disabled.';
        } else {
            clear_rate_limit('login');
            establish_session($row);
            if ($remember) {
                issue_remember_token((int) $row['id']);
            }
            flash('success', 'Welcome back, ' . $row['full_name'] . '.');
            redirect($next);
        }
    }
}

page_start('Sign in', ['bodyClass' => 'auth-page']);
?>
<div class="auth-shell">
    <section class="auth-aside">
        <h2>EliteCare Medical Hospital</h2>
        <p>
            One portal for appointments, clinical records, billing and reports — built for
            patients and hospital staff alike.
        </p>
        <ul class="auth-list">
            <li>Book or cancel an appointment in seconds</li>
            <li>No double bookings across the five specialists</li>
            <li>Administrators manage billing and print reports</li>
            <li>Session timers and CSRF protection on every form</li>
        </ul>
    </section>

    <section class="auth-card">
        <h1>Sign in</h1>
        <p class="muted">Use the email address you registered with.</p>

        <?php if (isset($errors['form'])): ?>
            <p class="alert alert-error" role="alert"><?= e($errors['form']) ?></p>
        <?php endif; ?>

        <?php if (isset($_SESSION['timed_out'])): ?>
            <?php unset($_SESSION['timed_out']); ?>
            <p class="alert alert-warning" role="status">
                You were signed out after 30 minutes of inactivity. Please sign in again.
            </p>
        <?php endif; ?>

        <form method="post" action="login.php?next=<?= e(urlencode($next)) ?>" data-validate novalidate>
            <?= csrf_field() ?>

            <div class="form-group<?= isset($errors['email']) ? ' field-has-error' : '' ?>">
                <label for="email">Email address</label>
                <input type="email" id="email" name="email" value="<?= e($email) ?>"
                       autocomplete="username" maxlength="254" required
                       data-rule="email" aria-describedby="emailError">
                <?= field_error($errors, 'email') ?>
            </div>

            <div class="form-group<?= isset($errors['password']) ? ' field-has-error' : '' ?>">
                <label for="password">Password</label>
                <input type="password" id="password" name="password"
                       autocomplete="current-password" required aria-describedby="passwordError">
                <?= field_error($errors, 'password') ?>
            </div>

            <div class="form-group">
                <label class="checkbox-row" for="remember">
                    <input type="checkbox" id="remember" name="remember" value="1">
                    <span>Keep me signed in on this device for 30 days</span>
                </label>
            </div>

            <button type="submit" class="btn btn-full">Sign in</button>
        </form>

        <p class="auth-footer">
            No account yet? <a href="register.php">Create a patient account</a>.
        </p>
    </section>
</div>
<?php page_end(); ?>
