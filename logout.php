<?php
/**
 * Ordering-Management-System — Session Logout Handler
 * File: logout.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$wasLoggedIn = isLoggedIn();
logoutCurrentUser();

if ($wasLoggedIn) {
    setFlashMessage('success', 'You have been signed out.');
}

redirectTo('/login.php');