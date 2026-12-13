<?php
/**
 * Ordering-Management-System — Shared Editorial Footer & Document Close
 * File: includes/footer.php
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

$currentYear = date('Y');
?>
  <footer class="site-footer" role="contentinfo">
    <div class="container">
      <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: var(--space-8);">
        <div>
          <p class="brand-wordmark" style="margin-bottom: var(--space-3);">
            <?php echo renderBrandWordmark('light'); ?>
          </p>
          <p class="text-caption" style="color: var(--color-cream-muted);">
            <?php echo e(APP_TAGLINE); ?>
          </p>
        </div>

        <div>
          <h6 class="h6" style="color: var(--color-cream);">Storefront</h6>
          <ul class="nav-list" style="flex-direction: column; align-items: flex-start; gap: var(--space-2);">
            <li><a class="nav-link" style="color: var(--color-cream);" href="<?php echo e(APP_BASE_URL); ?>/index.php">Home</a></li>
            <li><a class="nav-link" style="color: var(--color-cream);" href="<?php echo e(APP_BASE_URL); ?>/shop.php">Shop Sneakers</a></li>
            <li><a class="nav-link" style="color: var(--color-cream);" href="<?php echo e(APP_BASE_URL); ?>/cart.php">Cart</a></li>
            <li><a class="nav-link" style="color: var(--color-cream);" href="<?php echo e(APP_BASE_URL); ?>/track-order.php">Track Order</a></li>
          </ul>
        </div>

        <div>
          <h6 class="h6" style="color: var(--color-cream);">Account &amp; Orders</h6>
          <ul class="nav-list" style="flex-direction: column; align-items: flex-start; gap: var(--space-2);">
            <?php if (isLoggedIn()): ?>
              <li><a class="nav-link" style="color: var(--color-cream);" href="<?php echo e(APP_BASE_URL); ?>/my-orders.php">My Orders</a></li>
              <?php if (isAdmin()): ?>
                <li><a class="nav-link" style="color: var(--color-cream);" href="<?php echo e(APP_BASE_URL); ?>/admin/dashboard.php">Admin Panel</a></li>
              <?php endif; ?>
              <li><a class="nav-link" style="color: var(--color-cream);" href="<?php echo e(APP_BASE_URL); ?>/logout.php">Logout</a></li>
            <?php else: ?>
              <li><a class="nav-link" style="color: var(--color-cream);" href="<?php echo e(APP_BASE_URL); ?>/login.php">Login</a></li>
              <li><a class="nav-link" style="color: var(--color-cream);" href="<?php echo e(APP_BASE_URL); ?>/register.php">Register</a></li>
            <?php endif; ?>
          </ul>
        </div>
      </div>

      <div class="site-footer__bottom">
        <span>&copy; <?php echo e($currentYear); ?> <?php echo e(APP_NAME); ?>. All rights reserved.</span>
        <span>Forest Green &bull; Cream &bull; Terracotta Editorial System</span>
      </div>
    </div>
  </footer>
  <script>
    (function () {
      var toggle = document.querySelector('.nav-toggle');
      var navList = document.getElementById('primary-nav-list');
      if (!toggle || !navList) return;
      toggle.addEventListener('click', function () {
        var isOpen = navList.classList.toggle('is-open');
        toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
      });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && navList.classList.contains('is-open')) {
          navList.classList.remove('is-open');
          toggle.setAttribute('aria-expanded', 'false');
        }
      });
    })();
  </script>
  <script src="<?php echo e(APP_BASE_URL); ?>/js/motion.js" defer></script>
</body>
</html>
