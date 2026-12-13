<?php
/**
 * Ordering-Management-System — Authentication & Authorization Verification
 * File: includes/auth.php
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Fetches a user record by email using a PDO prepared statement.
 *
 * @return array<string, mixed>|null
 */
function findUserByEmail(string $email): ?array
{
    $normalizedEmail = strtolower(trim($email));
    if ($normalizedEmail === '') {
        return null;
    }

    $pdo = getDBConnection();
    $stmt = $pdo->prepare(
        'SELECT user_id, full_name, email, password_hash, phone, role, is_active, created_at
         FROM users
         WHERE email = :email
         LIMIT 1'
    );
    $stmt->execute([':email' => $normalizedEmail]);
    $user = $stmt->fetch();

    return is_array($user) ? $user : null;
}

/**
 * Fetches a fresh user record by ID to verify active status and current role.
 *
 * @return array<string, mixed>|null
 */
function findUserById(int $userId): ?array
{
    if ($userId <= 0) {
        return null;
    }

    $pdo = getDBConnection();
    $stmt = $pdo->prepare(
        'SELECT user_id, full_name, email, phone, role, is_active, created_at
         FROM users
         WHERE user_id = :user_id
         LIMIT 1'
    );
    $stmt->execute([':user_id' => $userId]);
    $user = $stmt->fetch();

    return is_array($user) ? $user : null;
}

/**
 * Verifies credentials against the database and starts an authenticated session.
 */
function attemptLogin(string $email, string $password): array
{
    $user = findUserByEmail($email);

    if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
        return [
            'ok'    => false,
            'error' => 'Invalid email or password.',
            'user'  => null,
        ];
    }

    if ((int) ($user['is_active'] ?? 0) !== 1) {
        return [
            'ok'    => false,
            'error' => 'This account is inactive. Please contact support.',
            'user'  => null,
        ];
    }

    initAppSession();
    session_regenerate_id(true);

    $sessionUser = [
        'user_id'   => (int) $user['user_id'],
        'full_name' => (string) $user['full_name'],
        'email'     => (string) $user['email'],
        'phone'     => (string) ($user['phone'] ?? ''),
        'role'      => (string) $user['role'],
    ];

    $_SESSION['user'] = $sessionUser;

    return [
        'ok'    => true,
        'error' => null,
        'user'  => $sessionUser,
    ];
}

/**
 * Clears session authentication data cleanly.
 */
function logoutCurrentUser(): void
{
    initAppSession();
    unset($_SESSION['user']);
    session_regenerate_id(true);
}

/**
 * Verifies that the current session user still exists and is active in MySQL.
 */
function verifyActiveSessionUser(): bool
{
    if (!isLoggedIn()) {
        return false;
    }

    $sessionUser = currentUser();
    $userId = (int) ($sessionUser['user_id'] ?? 0);
    $dbUser = findUserById($userId);

    if ($dbUser === null || (int) ($dbUser['is_active'] ?? 0) !== 1) {
        logoutCurrentUser();
        return false;
    }

    $_SESSION['user']['full_name'] = (string) $dbUser['full_name'];
    $_SESSION['user']['email'] = (string) $dbUser['email'];
    $_SESSION['user']['phone'] = (string) ($dbUser['phone'] ?? '');
    $_SESSION['user']['role'] = (string) $dbUser['role'];

    return true;
}

/**
 * Redirects already-authenticated users away from login/register pages.
 */
function redirectIfAuthenticated(): void
{
    if (verifyActiveSessionUser()) {
        $target = isAdmin() ? '/admin/dashboard.php' : '/my-orders.php';
        redirectTo($target);
    }
}

/**
 * Enforces an active authenticated account for customer pages like my-orders.php.
 */
function enforceCustomerAccess(): void
{
    if (!verifyActiveSessionUser()) {
        setFlashMessage('warning', 'Please sign in to view your account and orders.');
        redirectTo('/login.php');
    }
}

/**
 * Enforces an active administrator account for admin/* pages and actions.
 */
function enforceAdminAccess(): void
{
    if (!verifyActiveSessionUser()) {
        setFlashMessage('warning', 'Please sign in with an administrator account.');
        redirectTo('/login.php');
    }

    if (!isAdmin()) {
        http_response_code(403);
        setFlashMessage('error', 'You do not have permission to access the administrator area.');
        redirectTo('/index.php');
    }
}