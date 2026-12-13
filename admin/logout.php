<?php
/**
 * Ordering-Management-System — Administrator Sign-Out Handler
 * File: admin/logout.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

initAppSession();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');
    if (!verifyCsrfToken($csrfToken)) {
        setFlashMessage('error', 'Invalid security token. Please try signing out again.');
        redirectTo('/admin/dashboard.php');
    }
}

logoutAdminUser('/admin/login.php');