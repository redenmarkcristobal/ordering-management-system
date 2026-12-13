<?php
/**
 * Ordering-Management-System — Shared PHP Helpers & Security Utilities
 * File: includes/functions.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function renderBrandWordmark(string $theme = 'dark'): string
{
    $themeClass = $theme === 'light' ? 'brand-mark--light' : 'brand-mark--dark';
    return '<span class="brand-mark ' . $themeClass . '">'
        . '<span class="brand-mark__primary">ANY STEP</span>'
        . '<span class="brand-mark__line">'
        . '<span class="brand-mark__dot" aria-hidden="true"></span>'
        . '<em class="brand-mark__accent">ANY STYLE</em>'
        . '</span>'
        . '</span>';
}

function formatMoney(float|int|string $amount): string
{
    return APP_CURRENCY_SYMBOL . number_format((float) $amount, 2);
}

function createSlug(string $text): string
{
    $slug = strtolower(trim($text));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    return trim($slug, '-');
}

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

function setFlashMessage(string $type, string $message): void
{
    initAppSession();
    $_SESSION['_oms_flash'][] = [
        'type'    => in_array($type, ['success', 'error', 'warning'], true) ? $type : 'warning',
        'message' => $message,
    ];
}

function consumeFlashMessages(): array
{
    initAppSession();
    $messages = $_SESSION['_oms_flash'] ?? [];
    unset($_SESSION['_oms_flash']);
    return is_array($messages) ? $messages : [];
}

function getFlashMessages(): array
{
    return consumeFlashMessages();
}

function getCsrfToken(): string
{
    initAppSession();
    if (empty($_SESSION['_oms_csrf_token']) || !is_string($_SESSION['_oms_csrf_token'])) {
        $_SESSION['_oms_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_oms_csrf_token'];
}

function verifyCsrfToken(?string $token): bool
{
    initAppSession();
    if (!is_string($token) || $token === '' || empty($_SESSION['_oms_csrf_token'])) {
        return false;
    }
    return hash_equals((string) $_SESSION['_oms_csrf_token'], $token);
}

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

function requireLogin(string $loginPath = '/login.php'): void
{
    if (!isLoggedIn()) {
        setFlashMessage('warning', 'Please sign in to continue.');
        redirectTo($loginPath);
    }
}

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