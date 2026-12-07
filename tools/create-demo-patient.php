<?php
declare(strict_types=1);

/**
 * Development helper: create the patient demo account used by the preview.
 * Runs through the real application code so the password is properly hashed.
 */

// Resolve the application root whether this file sits in tools/ (normal use)
// or in the project root (the preview server copies it in temporarily).
$elitecareRoot = null;
foreach ([__DIR__ . '/..', __DIR__] as $candidate) {
    if (is_file($candidate . '/bootstrap.php')) {
        $elitecareRoot = realpath($candidate);
        break;
    }
}
if ($elitecareRoot === false || $elitecareRoot === null) {
    fwrite(STDERR, "Cannot locate bootstrap.php.\n");
    exit(1);
}

require $elitecareRoot . '/bootstrap.php';
require_once $elitecareRoot . '/includes/models.php';

header('Content-Type: text/plain; charset=utf-8');

$email = 'patient@elitecare.test';
$statement = db()->prepare('SELECT id FROM users WHERE email = ?');
$statement->execute([$email]);

if ($statement->fetch()) {
    echo "patient demo account already present\n";
    exit;
}

[$row, $error] = register_patient('Joy Wangechi (demo patient)', $email, 'PatientPassword123');
echo $error === null ? "patient demo account created\n" : "could not create the demo patient: {$error}\n";
