<?php
/**
 * Ordering-Management-System — Application Configuration & Session Bootstrap
 * File: config/app.php
 */

declare(strict_types=1);

/* --------------------------------------------------------------------------
   1. Application Identity & Base Paths
   -------------------------------------------------------------------------- */
define('APP_NAME', 'ANY STEP ANY STYLE');
define('APP_TAGLINE', 'Premium Footwear for Every Step and Every Style');
define('APP_BASE_URL', '/Ordering-Management-System');
define('APP_ROOT_PATH', dirname(__DIR__));
define('APP_UPLOAD_PATH', APP_ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('APP_CURRENCY_SYMBOL', '₱');
define('APP_DEFAULT_SHIPPING_FEE', 150.00);

/* --------------------------------------------------------------------------
   2. Timezone & Error Reporting
   -------------------------------------------------------------------------- */
date_default_timezone_set('Asia/Manila');

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

/* --------------------------------------------------------------------------
   3. Safe Session Initialization
   -------------------------------------------------------------------------- */
function initAppSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    if (headers_sent($file, $line)) {
        error_log(sprintf('[Session Warning] Headers already sent in %s on line %d', $file, $line));
        return;
    }

    $isHttps = (
        (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
    );

    session_name('OMS_SESSION');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => APP_BASE_URL !== '' ? APP_BASE_URL : '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();

    if (empty($_SESSION['_oms_initialized'])) {
        session_regenerate_id(true);
        $_SESSION['_oms_initialized'] = true;
        $_SESSION['_oms_created_at']  = time();
    }
}

initAppSession();