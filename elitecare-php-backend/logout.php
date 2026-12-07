<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

// POST only, and only with a valid CSRF token.
if (!is_post() || !csrf_is_valid()) {
    redirect('index.php');
}

sign_out();
session_start();
flash('info', 'You have been signed out.');
redirect('login.php');
