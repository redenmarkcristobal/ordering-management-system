<?php
/**
 * Ordering-Management-System — Reusable Responsive Navigation
 * File: includes/navigation.php
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

$activePage = $activePage ?? '';
$loggedIn = isLoggedIn();
$adminUser = isAdmin();
$userData = currentUser();
?>
<nav aria-label="Primary navigation">
  <button
    type="button"
    class="nav-toggle"
    aria-expanded="false"
    aria-controls="primary-nav-list"
    aria-label="Toggle navigation menu"
  >
    &#9776;
  </button>

  <ul id="primary-nav-list" class="nav-list">
    <li>
      <a
        class="nav-link"
        href="<?php echo e(APP_BASE_URL); ?>/index.php"
        <?php echo $activePage === 'home' ? 'aria-current="page"' : ''; ?>
      >
        Home
      </a>
    </li>
    <li>
      <a
        class="nav-link"
        href="<?php echo e(APP_BASE_URL); ?>/shop.php"
        <?php echo $activePage === 'shop' ? 'aria-current="page"' : ''; ?>
      >
        Shop
      </a>
    </li>
    <li>
      <a
        class="nav-link"
        href="<?php echo e(APP_BASE_URL); ?>/track-order.php"
        <?php echo $activePage === 'track-order' ? 'aria-current="page"' : ''; ?>
      >
        Track Order
      </a>
    </li>
    <li>
      <a
        class="nav-link"
        href="<?php echo e(APP_BASE_URL); ?>/cart.php"
        <?php echo $activePage === 'cart' ? 'aria-current="page"' : ''; ?>
      >
        Cart
      </a>
    </li>

    <?php if ($loggedIn): ?>
      <li>
        <a
          class="nav-link"
          href="<?php echo e(APP_BASE_URL); ?>/my-orders.php"
          <?php echo $activePage === 'my-orders' ? 'aria-current="page"' : ''; ?>
        >
          My Orders
        </a>
      </li>

      <?php if ($adminUser): ?>
        <li>
          <a
            class="nav-link"
            href="<?php echo e(APP_BASE_URL); ?>/admin/dashboard.php"
            <?php echo $activePage === 'admin' ? 'aria-current="page"' : ''; ?>
          >
            Admin
          </a>
        </li>
      <?php endif; ?>

      <li>
        <a class="nav-link btn btn--outline btn--sm" href="<?php echo e(APP_BASE_URL); ?>/logout.php"<?php echo !empty($userData['full_name']) ? ' title="Signed in as ' . e((string) $userData['full_name']) . '"' : ''; ?>>
          Logout
        </a>
      </li>
    <?php else: ?>
      <li>
        <a
          class="nav-link"
          href="<?php echo e(APP_BASE_URL); ?>/login.php"
          <?php echo $activePage === 'login' ? 'aria-current="page"' : ''; ?>
        >
          Login
        </a>
      </li>
      <li>
        <a
          class="nav-link btn btn--primary btn--sm"
          href="<?php echo e(APP_BASE_URL); ?>/register.php"
          <?php echo $activePage === 'register' ? 'aria-current="page"' : ''; ?>
        >
          Register
        </a>
      </li>
    <?php endif; ?>
  </ul>
</nav>