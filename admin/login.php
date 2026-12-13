<?php
/**
 * Ordering-Management-System — Administrator Sign-In
 * File: admin/login.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

redirectIfAdminAuthenticated('/admin/dashboard.php');

$errors = [];
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');
    $emailValue = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!verifyCsrfToken($csrfToken)) {
        $errors['form'] = 'Invalid security token. Please refresh and try again.';
    } else {
        if ($emailValue === '') {
            $errors['email'] = 'Administrator email is required.';
        } elseif (!isValidEmail($emailValue)) {
            $errors['email'] = 'Please enter a valid email address.';
        }

        if ($password === '') {
            $errors['password'] = 'Password is required.';
        }

        if ($errors === []) {
            $result = loginAdminUser($emailValue, $password);
            if ($result['ok']) {
                $intended = (string) ($_SESSION['_admin_intended_url'] ?? '');
                unset($_SESSION['_admin_intended_url']);

                setFlashMessage('success', $result['message']);
                if ($intended !== '' && str_starts_with($intended, '/')) {
                    header('Location: ' . $intended, true, 302);
                    exit;
                }
                redirectTo('/admin/dashboard.php');
            } else {
                $errors['form'] = $result['message'];
            }
        }
    }
}

$csrfToken = getCsrfToken();
$flashMessages = getFlashMessages();
$brandName = defined('APP_NAME') ? APP_NAME : 'ANY STEP ANY STYLE';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Retail Operations Sign-In &mdash; <?php echo e($brandName); ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Ledger&display=swap" rel="stylesheet">
  <link href="https://api.fontshare.com/v2/css?f[]=satoshi@400,500,700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?php echo e(APP_BASE_URL); ?>/css/variables.css">
  <link rel="stylesheet" href="<?php echo e(APP_BASE_URL); ?>/css/base.css">
  <link rel="stylesheet" href="<?php echo e(APP_BASE_URL); ?>/css/components.css">
  <style>
    body.admin-auth-body {
      min-height: 100vh;
      margin: 0;
      background-color: #13261b;
      color: #f4ede0;
      font-family: 'Satoshi', -apple-system, BlinkMacSystemFont, sans-serif;
      display: grid;
      grid-template-columns: minmax(0, 1.05fr) minmax(0, 0.95fr);
    }

    .admin-auth-brand-pane {
      position: relative;
      padding: clamp(2rem, 5vw, 4.5rem);
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      background:
        radial-gradient(circle at 18% 20%, rgba(184, 74, 39, 0.22), transparent 48%),
        linear-gradient(155deg, #162d20 0%, #0f1f16 100%);
      border-right: 1px solid rgba(232, 220, 196, 0.16);
    }

    .admin-auth-badge {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      padding: 0.35rem 0.85rem;
      border: 1px solid rgba(232, 220, 196, 0.28);
      border-radius: 999px;
      font-size: 0.75rem;
      letter-spacing: 0.12em;
      text-transform: uppercase;
      color: #e8dcc4;
      width: fit-content;
    }

    .admin-auth-headline {
      font-family: 'Ledger', Georgia, serif;
      font-size: clamp(2rem, 3.8vw, 3.25rem);
      line-height: 1.12;
      color: #f6efe2;
      margin: 1.25rem 0 1rem;
      max-width: 16ch;
    }

    .admin-auth-sub {
      color: rgba(232, 220, 196, 0.78);
      font-size: 1rem;
      line-height: 1.65;
      max-width: 44ch;
      margin: 0;
    }

    .admin-auth-pillars {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 1rem;
      padding-top: 2rem;
      border-top: 1px solid rgba(232, 220, 196, 0.14);
      font-size: 0.85rem;
      color: rgba(232, 220, 196, 0.82);
    }

    .admin-auth-pillars strong {
      display: block;
      color: #ffffff;
      font-size: 0.92rem;
      margin-bottom: 0.2rem;
    }

    .admin-auth-form-pane {
      background-color: #f7f2e7;
      color: #1c241f;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: clamp(1.75rem, 4vw, 3.5rem);
    }

    .admin-auth-box {
      width: min(440px, 100%);
    }

    .admin-auth-box__eyebrow {
      font-size: 0.78rem;
      font-weight: 700;
      letter-spacing: 0.12em;
      text-transform: uppercase;
      color: #b84a27;
      margin: 0 0 0.4rem;
    }

    .admin-auth-box__title {
      font-family: 'Ledger', Georgia, serif;
      font-size: 2rem;
      color: #162d20;
      margin: 0 0 0.5rem;
    }

    .admin-auth-box__lead {
      font-size: 0.95rem;
      color: #4a554e;
      margin: 0 0 1.75rem;
    }

    .admin-auth-form .form-group {
      margin-bottom: 1.25rem;
    }

    .admin-auth-form .form-label {
      display: block;
      font-weight: 600;
      font-size: 0.9rem;
      color: #162d20;
      margin-bottom: 0.45rem;
    }

    .admin-auth-form .form-control {
      width: 100%;
      padding: 0.8rem 0.95rem;
      border: 1px solid #c7bca6;
      border-radius: 8px;
      background-color: #ffffff;
      color: #1c241f;
      font-family: inherit;
      font-size: 0.98rem;
      transition: border-color 0.2s ease, box-shadow 0.25s ease,
                  transform 0.25s cubic-bezier(0.22, 1, 0.36, 1),
                  background-color 0.2s ease;
    }

    .admin-auth-form .form-control:hover {
      border-color: rgba(22, 45, 32, 0.5);
    }

    .admin-auth-form .form-control:focus {
      outline: none;
      border-color: #162d20;
      box-shadow: 0 0 0 4px rgba(22, 45, 32, 0.14), 0 8px 20px rgba(22, 45, 32, 0.08);
      transform: translateY(-1px);
    }

    .admin-auth-form .btn {
      width: 100%;
      justify-content: center;
      padding-block: 0.85rem;
      box-shadow: 0 6px 14px rgba(31, 61, 43, 0.16);
    }

    .admin-auth-form .btn:hover,
    .admin-auth-form .btn:focus-visible {
      transform: translateY(-3px);
      box-shadow: 0 10px 24px rgba(31, 61, 43, 0.24), 0 20px 44px rgba(31, 61, 43, 0.16);
    }

    @media (prefers-reduced-motion: reduce) {
      .admin-auth-form .form-control,
      .admin-auth-form .form-control:focus,
      .admin-auth-form .btn,
      .admin-auth-form .btn:hover {
        transition: none;
        transform: none;
      }
    }

    .admin-auth-form .form-control.is-invalid {
      border-color: #b84a27;
    }

    .admin-password-wrap {
      display: flex;
      gap: 0.5rem;
      align-items: center;
    }

    .admin-auth-footer {
      margin-top: 1.75rem;
      padding-top: 1.25rem;
      border-top: 1px solid #dfd6c3;
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-size: 0.88rem;
    }

    .admin-auth-footer a {
      color: #162d20;
      text-decoration: none;
      font-weight: 500;
    }

    .admin-auth-footer a:hover {
      color: #b84a27;
    }

    @media (max-width: 900px) {
      body.admin-auth-body {
        grid-template-columns: 1fr;
      }

      .admin-auth-brand-pane {
        border-right: none;
        border-bottom: 1px solid rgba(232, 220, 196, 0.16);
        gap: 2rem;
      }
    }
  </style>
</head>
<body class="admin-auth-body">
  <aside class="admin-auth-brand-pane" aria-label="Retail Operations Overview">
    <div>
      <span class="admin-auth-badge"><?php echo e($brandName); ?> &bull; Back Office</span>
      <h1 class="admin-auth-headline">Retail Operations &amp; Inventory Studio</h1>
      <p class="admin-auth-sub">
        Restricted workspace for catalog curation, variant stock control, order fulfillment, and customer account administration.
      </p>
    </div>

    <div class="admin-auth-pillars">
      <div>
        <strong>Catalog &amp; Variants</strong>
        <span>Real-time sizes, colorways, pricing, and stock adjustments.</span>
      </div>
      <div>
        <strong>Order Fulfillment</strong>
        <span>End-to-end status transitions with auditable history.</span>
      </div>
    </div>
  </aside>

  <main class="admin-auth-form-pane">
    <div class="admin-auth-box">
      <p class="admin-auth-box__eyebrow">Authorized Personnel Only</p>
      <h2 class="admin-auth-box__title">Administrator Sign-In</h2>
      <p class="admin-auth-box__lead">Enter your administrator credentials to open the operations console.</p>

      <?php foreach ($flashMessages as $flash): ?>
        <?php
          $type = (string) ($flash['type'] ?? 'info');
          $alertClass = $type === 'error' ? 'alert--error' : ($type === 'warning' ? 'alert--warning' : 'alert--success');
        ?>
        <div class="alert <?php echo e($alertClass); ?>" role="status" style="margin-bottom: 1rem;">
          <?php echo e((string) ($flash['message'] ?? '')); ?>
        </div>
      <?php endforeach; ?>

      <?php if (!empty($errors['form'])): ?>
        <div class="alert alert--error" role="alert" style="margin-bottom: 1rem;">
          <?php echo e($errors['form']); ?>
        </div>
      <?php endif; ?>

      <form action="<?php echo e(APP_BASE_URL); ?>/admin/login.php" method="post" class="admin-auth-form" novalidate>
        <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">

        <div class="form-group">
          <label for="admin-email" class="form-label">Administrator Email</label>
          <input
            type="email"
            id="admin-email"
            name="email"
            class="form-control <?php echo !empty($errors['email']) ? 'is-invalid' : ''; ?>"
            value="<?php echo e($emailValue); ?>"
            autocomplete="username"
            required
          >
          <?php if (!empty($errors['email'])): ?>
            <p class="form-error"><?php echo e($errors['email']); ?></p>
          <?php endif; ?>
        </div>

        <div class="form-group">
          <label for="admin-password" class="form-label">Password</label>
          <div class="admin-password-wrap">
            <input
              type="password"
              id="admin-password"
              name="password"
              class="form-control <?php echo !empty($errors['password']) ? 'is-invalid' : ''; ?>"
              autocomplete="current-password"
              required
            >
            <button type="button" class="btn btn--outline btn--sm" data-toggle-admin-pw aria-pressed="false">
              Show
            </button>
          </div>
          <?php if (!empty($errors['password'])): ?>
            <p class="form-error"><?php echo e($errors['password']); ?></p>
          <?php endif; ?>
        </div>

        <button type="submit" class="btn btn--primary" style="width: 100%; justify-content: center;">
          Enter Operations Console
        </button>
      </form>

      <div class="admin-auth-footer">
        <a href="<?php echo e(APP_BASE_URL); ?>/index.php">&larr; Return to Storefront</a>
        <span>Role-Verified Session</span>
      </div>
    </div>
  </main>

  <script>
    (function () {
      const toggleBtn = document.querySelector('[data-toggle-admin-pw]');
      const pwInput = document.getElementById('admin-password');
      if (!toggleBtn || !pwInput) return;
      toggleBtn.addEventListener('click', function () {
        const show = pwInput.type === 'password';
        pwInput.type = show ? 'text' : 'password';
        toggleBtn.textContent = show ? 'Hide' : 'Show';
        toggleBtn.setAttribute('aria-pressed', show ? 'true' : 'false');
      });
    })();
  </script>
</body>
</html>