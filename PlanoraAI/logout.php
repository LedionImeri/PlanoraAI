<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

// Logout only via POST with a valid CSRF token (prevents forced logout via links).
if (!is_post()) {
    redirect(Auth::check() ? 'dashboard.php' : 'login.php');
}
Csrf::verifyForm();
Auth::logout();
Session::start();
flash('success', 'You have been signed out.');
redirect('login.php');
