<?php
/**
 * Ordering-Management-System — User Login Page & Handler
 * File: login.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

redirectIfAuthenticated();

$pageStylesheets = ['/css/auth.css'];
$pageTitle = 'Sign In';
$pageDescription = 'Sign in to your sneaker ordering account.';
$activePage = 'login';
$bodyClass = 'auth-page';

$errors = [];
$formValues = [
    'email' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $formValues['email'] = $email;

    if (!verifyCsrfToken($csrfToken)) {
        $errors['form'] = 'Invalid security token. Please refresh the page and try again.';
    }

    if ($email === '') {
        $errors['email'] = 'Email address is required.';
    } elseif (!isValidEmail($email)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    if ($password === '') {
        $errors['password'] = 'Password is required.';
    }

    if ($errors === []) {
        $result = attemptLogin($email, $password);

        if ($result['ok'] && is_array($result['user'])) {
            $role = (string) ($result['user']['role'] ?? 'customer');
            setFlashMessage('success', 'Welcome back, ' . (string) $result['user']['full_name'] . '.');

            if ($role === 'admin') {
                redirectTo('/admin/dashboard.php');
            }

            $intended = (string) ($_SESSION['_oms_customer_intended_url'] ?? '');
            unset($_SESSION['_oms_customer_intended_url']);
            if ($intended !== '' && str_starts_with($intended, '/') && !str_starts_with($intended, '//')) {
                redirectTo($intended);
            }

            redirectTo('/my-orders.php');
        }

        $errors['form'] = (string) ($result['error'] ?? 'Invalid email or password.');
    }
}

$csrfToken = getCsrfToken();

require_once __DIR__ . '/includes/header.php';
?>

<main class="section auth-section" id="main-content">
  <div class="container container--narrow">
    <div class="auth-card">
      <p class="text-eyebrow">Account Access</p>
      <h1 class="editorial-title-section">Sign In</h1>
      <p class="text-lead">Access your orders, track deliveries, and manage your account.</p>

      <?php if (!empty($errors['form'])): ?>
        <div class="alert alert--error" role="alert">
          <?php echo e($errors['form']); ?>
        </div>
      <?php endif; ?>

      <form action="<?php echo e(APP_BASE_URL); ?>/login.php" method="post" class="auth-form" data-auth-form="login" novalidate>
        <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">

        <div class="form-group">
          <label for="login-email" class="form-label">Email Address</label>
          <input
            type="email"
            id="login-email"
            name="email"
            class="form-control <?php echo !empty($errors['email']) ? 'is-invalid' : ''; ?>"
            value="<?php echo e($formValues['email']); ?>"
            autocomplete="email"
            required
          >
          <?php if (!empty($errors['email'])): ?>
            <p class="form-error"><?php echo e($errors['email']); ?></p>
          <?php endif; ?>
        </div>

        <div class="form-group">
          <label for="login-password" class="form-label">Password</label>
          <div class="password-field">
            <input
              type="password"
              id="login-password"
              name="password"
              class="form-control <?php echo !empty($errors['password']) ? 'is-invalid' : ''; ?>"
              autocomplete="current-password"
              required
            >
            <button
              type="button"
              class="btn btn--ghost btn--sm password-toggle"
              data-toggle-password="login-password"
              aria-pressed="false"
            >
              Show
            </button>
          </div>
          <?php if (!empty($errors['password'])): ?>
            <p class="form-error"><?php echo e($errors['password']); ?></p>
          <?php endif; ?>
        </div>

        <div class="auth-actions">
          <button type="submit" class="btn btn--primary">Sign In</button>
          <a href="<?php echo e(APP_BASE_URL); ?>/register.php" class="editorial-link">Create an account</a>
        </div>
      </form>
    </div>
  </div>
</main>
<script src="<?php echo e(APP_BASE_URL); ?>/js/auth.js" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>