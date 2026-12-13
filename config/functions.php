<?php
/**
 * Ordering-Management-System — Shared PHP Helpers & Security Utilities
 * File: includes/functions.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

/* --------------------------------------------------------------------------
   1. Output Escaping & Formatting Helpers
   -------------------------------------------------------------------------- */

/**
 * Escapes output for safe HTML rendering (XSS prevention).
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Formats a numeric amount using the configured currency symbol.
 */
function formatMoney(float|int|string $amount): string
{
    return APP_CURRENCY_SYMBOL . number_format((float) $amount, 2);
}

/**
 * Generates a clean URL-safe slug from text.
 */
function createSlug(string $text): string
{
    $slug = strtolower(trim($text));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    return trim($slug, '-');
}

/* --------------------------------------------------------------------------
   2. Request, Redirect & Flash Message Helpers
   -------------------------------------------------------------------------- */

/**
 * Redirects to an internal or given location and terminates script execution.
 */
function redirectTo(string $path): never
{
    if (!str_starts_with($path, 'http://') && !str_starts_with($path, 'https://')) {
        if (!str_starts_with($path, '/')) {
            $path = '/' . $path;
        }
        if (APP_BASE_URL !== '' && !str_starts_with($path, APP_BASE_URL . '/')) {
            $path = APP_BASE_URL . $path;
        }
    }

    header('Location: ' . $path);
    exit;
}

/**
 * Stores a one-time flash message in the session.
 * Supported types: 'success', 'error', 'warning'.
 */
function setFlashMessage(string $type, string $message): void
{
    initAppSession();
    $_SESSION['_oms_flash'][] = [
        'type'    => in_array($type, ['success', 'error', 'warning'], true) ? $type : 'warning',
        'message' => $message,
    ];
}

/**
 * Retrieves and clears all queued flash messages.
 *
 * @return array<int, array{type: string, message: string}>
 */
function consumeFlashMessages(): array
{
    initAppSession();
    $messages = $_SESSION['_oms_flash'] ?? [];
    unset($_SESSION['_oms_flash']);
    return is_array($messages) ? $messages : [];
}

/* --------------------------------------------------------------------------
   3. CSRF Protection Helpers
   -------------------------------------------------------------------------- */

/**
 * Returns the active session CSRF token, creating one if needed.
 */
function getCsrfToken(): string
{
    initAppSession();
    if (empty($_SESSION['_oms_csrf_token']) || !is_string($_SESSION['_oms_csrf_token'])) {
        $_SESSION['_oms_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_oms_csrf_token'];
}

/**
 * Validates a submitted CSRF token using timing-safe comparison.
 */
function verifyCsrfToken(?string $token): bool
{
    initAppSession();
    if (!is_string($token) || $token === '' || empty($_SESSION['_oms_csrf_token'])) {
        return false;
    }
    return hash_equals((string) $_SESSION['_oms_csrf_token'], $token);
}

/* --------------------------------------------------------------------------
   4. Session Authentication & Role Guards
   -------------------------------------------------------------------------- */

function isLoggedIn(): bool
{
    initAppSession();
    return !empty($_SESSION['user']['user_id']);
}

function currentUser(): ?array
{
    initAppSession();
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

function isAdmin(): bool
{
    $user = currentUser();
    return $user !== null && (($user['role'] ?? '') === 'admin');
}

function requireLogin(): void
{
    if (!isLoggedIn()) {
        setFlashMessage('warning', 'Please sign in to continue.');
        redirectTo('/login.php');
    }
}

function requireAdmin(): void
{
    if (!isLoggedIn()) {
        setFlashMessage('warning', 'Please sign in with an administrator account.');
        redirectTo('/login.php');
    }

    if (!isAdmin()) {
        http_response_code(403);
        setFlashMessage('error', 'Administrator access is required for that area.');
        redirectTo('/index.php');
    }
}

/* --------------------------------------------------------------------------
   5. Input Validation Helpers
   -------------------------------------------------------------------------- */

function isValidEmail(string $email): bool
{
    return filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false;
}

function parsePositiveInt(mixed $value): ?int
{
    $filtered = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $filtered === false ? null : (int) $filtered;
}

function parseNonNegativeDecimal(mixed $value): ?float
{
    if (!is_numeric($value)) {
        return null;
    }
    $num = (float) $value;
    return ($num >= 0 && is_finite($num)) ? round($num, 2) : null;
}