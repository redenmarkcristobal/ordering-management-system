<?php
/**
 * Ordering-Management-System — Administrator Authentication & Role Guards
 * File: admin/includes/auth.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';

/**
 * Returns true only when the active session belongs to an active administrator.
 */
function isAdminSession(): bool
{
    initAppSession();

    $user = $_SESSION['user'] ?? null;
    if (!is_array($user)) {
        return false;
    }

    $role = strtolower(trim((string) ($user['role'] ?? '')));
    $userId = parsePositiveInt($user['user_id'] ?? null);

    return $userId !== null && $role === 'admin';
}

/**
 * Verifies against the database that the session administrator still exists and is active.
 */
function hasVerifiedActiveAdminAccount(): bool
{
    if (!isAdminSession()) {
        return false;
    }

    $userId = parsePositiveInt($_SESSION['user']['user_id'] ?? null);
    if ($userId === null) {
        return false;
    }

    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare(
            'SELECT user_id, full_name, email, phone, role, is_active
             FROM users
             WHERE user_id = :user_id
             LIMIT 1'
        );
        $stmt->execute([':user_id' => $userId]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            return false;
        }

        $role = strtolower(trim((string) ($row['role'] ?? '')));
        $isActive = (int) ($row['is_active'] ?? 0) === 1;

        if ($role !== 'admin' || !$isActive) {
            return false;
        }

        // Sync fresh non-sensitive profile fields
        $_SESSION['user']['full_name'] = (string) $row['full_name'];
        $_SESSION['user']['email'] = (string) $row['email'];
        $_SESSION['user']['phone'] = (string) ($row['phone'] ?? '');
        $_SESSION['user']['role'] = 'admin';

        return true;
    } catch (Throwable $e) {
        error_log('[Admin Auth Verify Error] ' . $e->getMessage());
        return false;
    }
}

/**
 * Blocks unauthenticated visitors and non-admin/customer accounts from admin pages.
 */
function requireAdmin(string $loginPath = '/admin/login.php'): void
{
    initAppSession();

    if (!hasVerifiedActiveAdminAccount()) {
        if (isset($_SESSION['user']) && strtolower(trim((string) ($_SESSION['user']['role'] ?? ''))) !== 'admin') {
            setFlashMessage('error', 'Administrator privileges are required to access that area.');
        } elseif (isset($_SESSION['user'])) {
            unset($_SESSION['user']);
            setFlashMessage('error', 'Your administrator session is no longer active.');
        }

        $currentUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        if ($currentUri !== '' && !str_contains($currentUri, 'admin/login.php')) {
            $_SESSION['_admin_intended_url'] = $currentUri;
        }

        redirectTo($loginPath);
    }
}

/**
 * Redirects already-authenticated administrators to the admin dashboard.
 */
function redirectIfAdminAuthenticated(string $dashboardPath = '/admin/dashboard.php'): void
{
    if (hasVerifiedActiveAdminAccount()) {
        redirectTo($dashboardPath);
    }
}

/**
 * Authenticates credentials specifically for an administrator account (`role = 'admin'`).
 *
 * @return array{ok: bool, message: string}
 */
function loginAdminUser(string $email, string $password): array
{
    initAppSession();

    $normalizedEmail = strtolower(trim($email));
    if ($normalizedEmail === '' || $password === '') {
        return [
            'ok'      => false,
            'message' => 'Please enter both your administrator email and password.',
        ];
    }

    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare(
            'SELECT user_id, full_name, email, phone, password_hash, role, is_active
             FROM users
             WHERE LOWER(email) = :email
             LIMIT 1'
        );
        $stmt->execute([':email' => $normalizedEmail]);
        $user = $stmt->fetch();

        $hash = is_array($user) ? (string) ($user['password_hash'] ?? '') : '';
        if (!is_array($user) || $hash === '' || !password_verify($password, $hash)) {
            return [
                'ok'      => false,
                'message' => 'Invalid administrator credentials.',
            ];
        }

        $role = strtolower(trim((string) ($user['role'] ?? '')));
        if ($role !== 'admin') {
            return [
                'ok'      => false,
                'message' => 'This account does not have administrator access.',
            ];
        }

        if ((int) ($user['is_active'] ?? 0) !== 1) {
            return [
                'ok'      => false,
                'message' => 'This administrator account is inactive.',
            ];
        }

        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $rehashStmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE user_id = :id');
            $rehashStmt->execute([
                ':hash' => $newHash,
                ':id'   => (int) $user['user_id'],
            ]);
        }

        session_regenerate_id(true);

        $_SESSION['user'] = [
            'user_id'   => (int) $user['user_id'],
            'full_name' => (string) $user['full_name'],
            'email'     => (string) $user['email'],
            'phone'     => (string) ($user['phone'] ?? ''),
            'role'      => 'admin',
        ];

        return [
            'ok'      => true,
            'message' => 'Welcome back, ' . (string) $user['full_name'] . '.',
        ];
    } catch (Throwable $e) {
        error_log('[Admin Login Error] ' . $e->getMessage());
        return [
            'ok'      => false,
            'message' => 'Unable to sign in right now. Please try again.',
        ];
    }
}

/**
 * Logs out the current session cleanly and redirects to the admin login page.
 */
function logoutAdminUser(string $redirectPath = '/admin/login.php'): never
{
    initAppSession();

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires'  => time() - 42000,
                'path'     => $params['path'] ?: '/',
                'domain'   => $params['domain'] ?: '',
                'secure'   => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] ?: 'Lax',
            ]
        );
    }

    session_destroy();

    session_start();
    session_regenerate_id(true);
    setFlashMessage('success', 'You have been signed out of the administrator workspace.');
    redirectTo($redirectPath);
}