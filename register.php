<?php
/**
 * Ordering-Management-System — Customer Registration Page & Handler
 * File: register.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

redirectIfAuthenticated();

$pageStylesheets = ['/css/auth.css'];
$pageTitle = 'Create Account';
$pageDescription = 'Register a customer account to place and track sneaker orders.';
$activePage = 'register';
$bodyClass = 'auth-page';

$errors = [];
$formValues = [
    'full_name' => '',
    'email'     => '',
    'phone'     => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken       = (string) ($_POST['csrf_token'] ?? '');
    $fullName        = trim((string) ($_POST['full_name'] ?? ''));
    $email           = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phone           = trim((string) ($_POST['phone'] ?? ''));
    $password        = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    $formValues = [
        'full_name' => $fullName,
        'email'     => $email,
        'phone'     => $phone,
    ];

    if (!verifyCsrfToken($csrfToken)) {
        $errors['form'] = 'Invalid security token. Please refresh the page and try again.';
    }

    if ($fullName === '') {
        $errors['full_name'] = 'Full name is required.';
    } elseif (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 120) {
        $errors['full_name'] = 'Full name must be between 2 and 120 characters.';
    }

    if ($email === '') {
        $errors['email'] = 'Email address is required.';
    } elseif (!isValidEmail($email)) {
        $errors['email'] = 'Please enter a valid email address.';
    } elseif (mb_strlen($email) > 150) {
        $errors['email'] = 'Email address cannot exceed 150 characters.';
    }

    if ($phone === '') {
        $errors['phone'] = 'Phone number is required.';
    } elseif (!preg_match('/^[0-9+\-\s()]{7,30}$/', $phone)) {
        $errors['phone'] = 'Please enter a valid phone number (7–30 characters).';
    }

    if ($password === '') {
        $errors['password'] = 'Password is required.';
    } elseif (strlen($password) < 8) {
        $errors['password'] = 'Password must be at least 8 characters long.';
    }

    if ($confirmPassword === '') {
        $errors['confirm_password'] = 'Please confirm your password.';
    } elseif ($password !== $confirmPassword) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    if ($errors === []) {
        try {
            if (findUserByEmail($email) !== null) {
                $errors['email'] = 'An account with this email address already exists.';
            } else {
                $pdo = getDBConnection();
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $pdo->prepare(
                    'INSERT INTO users (full_name, email, password_hash, phone, role, is_active)
                     VALUES (:full_name, :email, :password_hash, :phone, :role, 1)'
                );
                $stmt->execute([
                    ':full_name'     => $fullName,
                    ':email'         => $email,
                    ':password_hash' => $passwordHash,
                    ':phone'         => $phone,
                    ':role'          => 'customer',
                ]);

                $newUserId = (int) $pdo->lastInsertId();

                initAppSession();
                session_regenerate_id(true);
                $_SESSION['user'] = [
                    'user_id'   => $newUserId,
                    'full_name' => $fullName,
                    'email'     => $email,
                    'phone'     => $phone,
                    'role'      => 'customer',
                ];

                setFlashMessage('success', 'Account created. Welcome, ' . $fullName . '!');

                $intended = (string) ($_SESSION['_oms_customer_intended_url'] ?? '');
                unset($_SESSION['_oms_customer_intended_url']);
                if ($intended !== '' && str_starts_with($intended, '/') && !str_starts_with($intended, '//')) {
                    redirectTo($intended);
                }

                redirectTo('/my-orders.php');
            }
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                $errors['email'] = 'An account with this email address already exists.';
            } else {
                error_log('[Registration Error] ' . $e->getMessage());
                $errors['form'] = 'Unable to create your account right now. Please try again.';
            }
        }
    }
}

$csrfToken = getCsrfToken();

require_once __DIR__ . '/includes/header.php';
?>

<main class="section auth-section" id="main-content">
  <div class="container container--narrow">
    <div class="auth-card">
      <p class="text-eyebrow">New Customer</p>
      <h1 class="editorial-title-section">Create Account</h1>
      <p class="text-lead">Register to place orders, save checkout details, and track deliveries.</p>

      <?php if (!empty($errors['form'])): ?>
        <div class="alert alert--error" role="alert">
          <?php echo e($errors['form']); ?>
        </div>
      <?php endif; ?>

      <form action="<?php echo e(APP_BASE_URL); ?>/register.php" method="post" class="auth-form" data-auth-form="register" novalidate>
        <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">

        <div class="form-group">
          <label for="register-full-name" class="form-label">Full Name</label>
          <input
            type="text"
            id="register-full-name"
            name="full_name"
            class="form-control <?php echo !empty($errors['full_name']) ? 'is-invalid' : ''; ?>"
            value="<?php echo e($formValues['full_name']); ?>"
            autocomplete="name"
            required
          >
          <?php if (!empty($errors['full_name'])): ?>
            <p class="form-error"><?php echo e($errors['full_name']); ?></p>
          <?php endif; ?>
        </div>

        <div class="form-group">
          <label for="register-email" class="form-label">Email Address</label>
          <input
            type="email"
            id="register-email"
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
          <label for="register-phone" class="form-label">Phone Number</label>
          <input
            type="tel"
            id="register-phone"
            name="phone"
            class="form-control <?php echo !empty($errors['phone']) ? 'is-invalid' : ''; ?>"
            value="<?php echo e($formValues['phone']); ?>"
            autocomplete="tel"
            required
          >
          <?php if (!empty($errors['phone'])): ?>
            <p class="form-error"><?php echo e($errors['phone']); ?></p>
          <?php endif; ?>
        </div>

        <div class="form-group">
          <label for="register-password" class="form-label">Password</label>
          <div class="password-field">
            <input
              type="password"
              id="register-password"
              name="password"
              class="form-control <?php echo !empty($errors['password']) ? 'is-invalid' : ''; ?>"
              autocomplete="new-password"
              minlength="8"
              required
            >
            <button
              type="button"
              class="btn btn--ghost btn--sm password-toggle"
              data-toggle-password="register-password"
              aria-pressed="false"
            >
              Show
            </button>
          </div>
          <p class="form-hint">Minimum 8 characters.</p>
          <?php if (!empty($errors['password'])): ?>
            <p class="form-error"><?php echo e($errors['password']); ?></p>
          <?php endif; ?>
        </div>

        <div class="form-group">
          <label for="register-confirm-password" class="form-label">Confirm Password</label>
          <div class="password-field">
            <input
              type="password"
              id="register-confirm-password"
              name="confirm_password"
              class="form-control <?php echo !empty($errors['confirm_password']) ? 'is-invalid' : ''; ?>"
              autocomplete="new-password"
              minlength="8"
              required
            >
            <button
              type="button"
              class="btn btn--ghost btn--sm password-toggle"
              data-toggle-password="register-confirm-password"
              aria-pressed="false"
            >
              Show
            </button>
          </div>
          <?php if (!empty($errors['confirm_password'])): ?>
            <p class="form-error"><?php echo e($errors['confirm_password']); ?></p>
          <?php endif; ?>
        </div>

        <div class="auth-actions">
          <button type="submit" class="btn btn--primary">Create Account</button>
          <a href="<?php echo e(APP_BASE_URL); ?>/login.php" class="editorial-link">Already have an account? Sign in</a>
        </div>
      </form>
    </div>
  </div>
</main>
<script src="<?php echo e(APP_BASE_URL); ?>/js/auth.js" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>