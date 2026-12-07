<?php
declare(strict_types=1);

/**
 * Shared page chrome: <head>, navigation, flash messages and footer.
 */

function page_start(string $title, array $options = []): void
{
    $user = current_user();
    $active = (string) ($options['active'] ?? '');
    $bodyClass = (string) ($options['bodyClass'] ?? '');
    $appName = (string) config('app.name');
    $role = $user['role'] ?? null;

    $navigation = [
        'index.php' => ['Dashboard', 'dashboard'],
        'appointments.php' => ['Appointments', 'appointments'],
    ];
    if ($role === 'admin') {
        $navigation['billing.php'] = ['Billing', 'billing'];
        $navigation['reports.php'] = ['Reports', 'reports'];
        $navigation['patients.php'] = ['Patients', 'patients'];
        $navigation['doctors.php'] = ['Specialists', 'doctors'];
        $navigation['export.php'] = ['Export CSV', 'export'];
    }
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> | <?= e($appName) ?></title>
    <link rel="icon" href="assets/img/icon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body class="<?= e(trim($bodyClass . ($user === null ? ' is-anonymous' : ''))) ?>">
<a class="skip-link" href="#main">Skip to main content</a>
<header class="site-header">
    <div class="header-inner">
        <a class="brand" href="index.php">
            <img class="brand-icon" src="assets/img/icon.svg" alt="" width="40" height="40" aria-hidden="true">
            <span class="brand-copy">
                <span class="brand-name">EliteCare</span>
                <span class="brand-sub">Medical Hospital</span>
            </span>
        </a>

        <?php if ($user !== null): ?>
            <button class="nav-toggle" type="button" data-nav-toggle aria-expanded="false" aria-controls="primaryNav">
                <span class="nav-toggle-bars" aria-hidden="true"></span> Menu
            </button>
            <nav class="primary-nav" id="primaryNav" aria-label="Main navigation">
                <ul>
                    <?php foreach ($navigation as $href => [$label, $key]): ?>
                        <li>
                            <a href="<?= e($href) ?>"<?= $active === $key ? ' class="active" aria-current="page"' : '' ?>>
                                <?= e($label) ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </nav>
            <div class="account">
                <span class="account-name" title="<?= e($user['email']) ?>">
                    <?= e($user['fullName']) ?>
                    <span class="role-chip role-<?= e($user['role']) ?>"><?= e(ucfirst($user['role'])) ?></span>
                </span>
                <a class="btn btn-ghost btn-small" href="profile.php">My account</a>
                <form method="post" action="logout.php" class="inline-form">
                    <?= csrf_field() ?>
                    <button class="btn btn-ghost btn-small" type="submit">Sign out</button>
                </form>
            </div>
        <?php else: ?>
            <div class="account">
                <a class="btn btn-ghost btn-small" href="login.php">Sign in</a>
                <a class="btn btn-small" href="register.php">Create account</a>
            </div>
        <?php endif; ?>
    </div>
</header>
<?php

    $warning = db_warning();
    if ($warning !== null) {
        echo '<div class="container"><p class="alert alert-warning" role="status">'
            . e($warning) . '</p></div>';
    }

    $flashes = take_flashes();
    if ($flashes !== []) {
        echo '<div class="container flash-stack" role="status">';
        foreach ($flashes as $flash) {
            $type = in_array($flash['type'], ['success', 'error', 'warning', 'info'], true) ? $flash['type'] : 'info';
            echo '<p class="alert alert-' . e($type) . '">' . e($flash['message']) . '</p>';
        }
        echo '</div>';
    }

    echo '<main class="container" id="main">' . "\n";
}

function page_end(): void
{
    $appName = (string) config('app.name');
    ?>
</main>
<footer class="site-footer">
    <div class="footer-inner">
        <p>
            <strong><?= e($appName) ?></strong> &middot;
            Patient appointments, records, billing and reports.
        </p>
        <p class="muted small">
            SPI 2301 Web Application Development II &middot; Kirinyaga University &middot;
            Demonstration system — do not enter real patient data.
            <?php if (db_driver() === 'mysql'): ?>
                Connected to MySQL.
            <?php else: ?>
                Running on the SQLite demo database.
            <?php endif; ?>
        </p>
        <p class="small">
            <a href="https://github.com/J908-joy/webdev2/blob/main/docs/README.md"
               rel="noopener">Project documentation</a>
        </p>
    </div>
</footer>
<script src="assets/js/app.js" defer></script>
</body>
</html>
<?php
}

/**
 * Render an inline field error and mark the input as invalid.
 *
 * @param array<string, string> $errors
 */
function field_error(array $errors, string $field): string
{
    if (!isset($errors[$field])) {
        return '';
    }

    return '<span class="error-text" role="alert">' . e($errors[$field]) . '</span>';
}

/**
 * @param array<string, string> $errors
 */
function invalid_class(array $errors, string $field): string
{
    return isset($errors[$field]) ? ' input-error' : '';
}

/**
 * A summary box listing every validation failure, linked to the fields.
 *
 * @param array<string, string> $errors
 */
function error_summary(array $errors, array $labels = []): string
{
    if ($errors === []) {
        return '';
    }

    $html = '<div class="form-summary" role="alert"><p><strong>Please correct the following:</strong></p><ul>';
    foreach ($errors as $field => $message) {
        $label = $labels[$field] ?? $field;
        $html .= '<li><a href="#' . e($field) . '">' . e($label . ': ' . $message) . '</a></li>';
    }
    $html .= '</ul></div>';

    return $html;
}
