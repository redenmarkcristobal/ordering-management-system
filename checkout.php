<?php
/**
 * Ordering-Management-System — Customer Checkout Page
 * File: checkout.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/actions/cart-actions.php';

initAppSession();

if (!verifyActiveSessionUser()) {
    $_SESSION['_oms_customer_intended_url'] = '/checkout.php';
    setFlashMessage('warning', 'Please sign in or create an account to proceed to checkout.');
    redirectTo('/login.php');
}

$pageTitle = 'Checkout';$pageDescription = 'Complete your sneaker order with Cash on Delivery and verified delivery details.';
$activePage = 'cart';$bodyClass = 'checkout-page';

$pdo = getDBConnection();
$cartWarnings = [];$cartSummary = buildAuthoritativeCartSummary($pdo,$cartWarnings);
$cartItems =$cartSummary['items'];

// Issue a single-use checkout token to help block duplicate/double submissions
if (empty($_SESSION['_oms_checkout_token']) || !is_string($_SESSION['_oms_checkout_token'])) {
    $_SESSION['_oms_checkout_token'] = bin2hex(random_bytes(24)); }$checkoutToken = $_SESSION['_oms_checkout_token'];$csrfToken = getCsrfToken();

$user = currentUser();
$savedCheckoutInput = is_array($_SESSION['_oms_checkout_input'] ?? null)
    ? $_SESSION['_oms_checkout_input']
    : [];
unset($_SESSION['_oms_checkout_input']);

$savedCheckoutErrors = is_array($_SESSION['_oms_checkout_errors'] ?? null)
    ? $_SESSION['_oms_checkout_errors']
    : [];
unset($_SESSION['_oms_checkout_errors']);

$formValues = [
    'customer_name'         => (string) ($savedCheckoutInput['customer_name'] ?? ($user['full_name'] ?? '')),
    'email'                 => (string) ($savedCheckoutInput['email'] ?? ($user['email'] ?? '')),
    'phone'                 => (string) ($savedCheckoutInput['phone'] ?? ($user['phone'] ?? '')),
    'delivery_address'      => (string) ($savedCheckoutInput['delivery_address'] ?? ''),
    'city_municipality'     => (string) ($savedCheckoutInput['city_municipality'] ?? ''),
    'province'              => (string) ($savedCheckoutInput['province'] ?? ''),
    'postal_code'           => (string) ($savedCheckoutInput['postal_code'] ?? ''),
    'delivery_instructions' => (string) ($savedCheckoutInput['delivery_instructions'] ?? ''),
    'payment_method'        => 'cod',
];

require_once __DIR__ . '/includes/header.php';
?>

<style>
  .checkout-section {
    padding-block: var(--space-8, 2rem) var(--space-12, 3rem);
  }

  .checkout-header {
    margin-bottom: var(--space-6, 1.5rem);
    padding-bottom: var(--space-4, 1rem);
    border-bottom: 1px solid var(--color-border, #d8d0c0);
  }

  .checkout-title {
    font-family: var(--font-display, 'Ledger', Georgia, serif);
    font-size: clamp(1.85rem, 3.5vw, 2.75rem);
    color: var(--color-forest, #1f3d2b);
    margin: var(--space-2, 0.5rem) 0 0;
  }

  .checkout-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.55fr) minmax(300px, 1fr);
    gap: var(--space-8, 2rem);
    align-items: start;
  }

  .checkout-card,
  .checkout-summary {
    background-color: var(--color-surface, #ffffff);
    border: 1px solid var(--color-border, #d8d0c0);
    border-radius: var(--radius-md, 8px);
    padding: var(--space-6, 1.5rem);
  }

  .checkout-summary {
    position: sticky;
    top: 5rem;
  }

  .checkout-card__heading {
    font-family: var(--font-display, 'Ledger', Georgia, serif);
    font-size: 1.35rem;
    color: var(--color-forest, #1f3d2b);
    margin: 0 0 var(--space-4, 1rem);
  }

  .checkout-grid-2 {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: var(--space-4, 1rem);
  }

  .checkout-grid-3 {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: var(--space-4, 1rem);
  }

  .payment-box {
    margin-top: var(--space-5, 1.25rem);
    padding: var(--space-4, 1rem);
    border: 1px solid var(--color-forest, #1f3d2b);
    border-radius: var(--radius-sm, 6px);
    background-color: var(--color-cream-light, #fbf8f2);
  }

  .payment-box__label {
    display: flex;
    align-items: center;
    gap: var(--space-2, 0.5rem);
    font-weight: 600;
    color: var(--color-forest, #1f3d2b);
    cursor: pointer;
  }

  .checkout-item-list {
    display: flex;
    flex-direction: column;
    gap: var(--space-3, 0.75rem);
    margin-bottom: var(--space-4, 1rem);
  }

  .checkout-item-row {
    display: grid;
    grid-template-columns: 64px minmax(0, 1fr) auto;
    gap: var(--space-3, 0.75rem);
    align-items: center;
    padding-bottom: var(--space-3, 0.75rem);
    border-bottom: 1px solid var(--color-border, #e5dec9);
  }

  .checkout-item-row img {
    width: 64px;
    aspect-ratio: 4 / 3;
    object-fit: contain;
    background-color: #ffffff;
    padding: 0.2rem;
    border: 1px solid var(--color-border, #e5dec9);
    border-radius: var(--radius-sm, 6px);
    display: block;
  }

  .checkout-item-row__name {
    font-weight: 600;
    font-size: 0.95rem;
    color: var(--color-ink, #1c241f);
    margin: 0 0 0.15rem;
  }

  .checkout-item-row__meta {
    font-size: 0.82rem;
    color: var(--color-ink-muted, #46524b);
    margin: 0;
  }

  .checkout-totals__row {
    display: flex;
    justify-content: space-between;
    padding-block: 0.4rem;
    font-size: 0.95rem;
  }

  .checkout-totals__grand {
    display: flex;
    justify-content: space-between;
    padding-top: var(--space-3, 0.75rem);
    margin-top: var(--space-3, 0.75rem);
    border-top: 1px solid var(--color-border, #d8d0c0);
    font-size: 1.15rem;
    font-weight: 700;
    color: var(--color-forest, #1f3d2b);
  }

  @media (max-width: 900px) {
    .checkout-layout {
      grid-template-columns: 1fr;
    }

    .checkout-summary {
      position: static;
    }
  }

  @media (max-width: 640px) {
    .checkout-grid-2,
    .checkout-grid-3 {
      grid-template-columns: 1fr;
    }
  }
</style>

<main id="main-content" class="checkout-section">
  <div class="container">
    <div class="checkout-header">
      <p class="text-eyebrow">Order Confirmation</p>
      <h1 class="checkout-title">Checkout</h1>
    </div>

    <?php foreach ($cartWarnings as$warn): ?>
      <div class="alert alert--warning" role="status"><?php echo e($warn); ?></div>
    <?php endforeach; ?>

    <?php if (!empty($savedCheckoutErrors['form'])): ?>
      <div class="alert alert--error" role="alert"><?php echo e((string) $savedCheckoutErrors['form']); ?></div>
    <?php endif; ?>

    <?php if ($cartItems === []): ?>
      <div class="alert alert--warning" role="status">
        <p style="margin-top: 0;">Your cart has no items to check out.</p>
        <a href="<?php echo e(APP_BASE_URL); ?>/shop.php" class="btn btn--primary">Explore Sneakers</a>
      </div>
    <?php else: ?>
      <div class="checkout-layout">
        <form
          action="<?php echo e(APP_BASE_URL); ?>/actions/checkout-actions.php"
          method="post"
          class="checkout-card"
          data-checkout-form
          novalidate
        >
          <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
          <input type="hidden" name="checkout_token" value="<?php echo e($checkoutToken); ?>">

          <h2 class="checkout-card__heading">Delivery &amp; Contact Details</h2>

          <div class="checkout-grid-2">
            <div class="form-group">
              <label for="checkout-name" class="form-label">Customer Name</label>
              <input
                type="text"
                id="checkout-name"
                name="customer_name"
                class="form-control <?php echo !empty($savedCheckoutErrors['customer_name']) ? 'is-invalid' : ''; ?>"
                value="<?php echo e($formValues['customer_name']); ?>"
                autocomplete="name"
                required
              >
              <?php if (!empty($savedCheckoutErrors['customer_name'])): ?>
                <p class="form-error"><?php echo e((string) $savedCheckoutErrors['customer_name']); ?></p>
              <?php endif; ?>
            </div>

            <div class="form-group">
              <label for="checkout-email" class="form-label">Email Address</label>
              <input
                type="email"
                id="checkout-email"
                name="email"
                class="form-control <?php echo !empty($savedCheckoutErrors['email']) ? 'is-invalid' : ''; ?>"
                value="<?php echo e($formValues['email']); ?>"
                autocomplete="email"
                required
              >
              <?php if (!empty($savedCheckoutErrors['email'])): ?>
                <p class="form-error"><?php echo e((string) $savedCheckoutErrors['email']); ?></p>
              <?php endif; ?>
            </div>
          </div>

          <div class="form-group">
            <label for="checkout-phone" class="form-label">Phone Number</label>
            <input
              type="tel"
              id="checkout-phone"
              name="phone"
              class="form-control <?php echo !empty($savedCheckoutErrors['phone']) ? 'is-invalid' : ''; ?>"
              value="<?php echo e($formValues['phone']); ?>"
              autocomplete="tel"
              required
            >
            <?php if (!empty($savedCheckoutErrors['phone'])): ?>
              <p class="form-error"><?php echo e((string) $savedCheckoutErrors['phone']); ?></p>
            <?php endif; ?>
          </div>

          <div class="form-group">
            <label for="checkout-address" class="form-label">Delivery Address</label>
            <input
              type="text"
              id="checkout-address"
              name="delivery_address"
              class="form-control <?php echo !empty($savedCheckoutErrors['delivery_address']) ? 'is-invalid' : ''; ?>"
              placeholder="House/unit number, street, or subdivision"
              value="<?php echo e($formValues['delivery_address']); ?>"
              autocomplete="street-address"
              required
            >
            <?php if (!empty($savedCheckoutErrors['delivery_address'])): ?>
              <p class="form-error"><?php echo e((string) $savedCheckoutErrors['delivery_address']); ?></p>
            <?php endif; ?>
          </div>

          <div class="checkout-grid-3">
            <div class="form-group">
              <label for="checkout-city" class="form-label">City / Municipality</label>
              <input
                type="text"
                id="checkout-city"
                name="city_municipality"
                class="form-control <?php echo !empty($savedCheckoutErrors['city_municipality']) ? 'is-invalid' : ''; ?>"
                value="<?php echo e($formValues['city_municipality']); ?>"
                autocomplete="address-level2"
                required
              >
              <?php if (!empty($savedCheckoutErrors['city_municipality'])): ?>
                <p class="form-error"><?php echo e((string) $savedCheckoutErrors['city_municipality']); ?></p>
              <?php endif; ?>
            </div>

            <div class="form-group">
              <label for="checkout-province" class="form-label">Province</label>
              <input
                type="text"
                id="checkout-province"
                name="province"
                class="form-control <?php echo !empty($savedCheckoutErrors['province']) ? 'is-invalid' : ''; ?>"
                value="<?php echo e($formValues['province']); ?>"
                autocomplete="address-level1"
                required
              >
              <?php if (!empty($savedCheckoutErrors['province'])): ?>
                <p class="form-error"><?php echo e((string) $savedCheckoutErrors['province']); ?></p>
              <?php endif; ?>
            </div>

            <div class="form-group">
              <label for="checkout-postal" class="form-label">Postal Code</label>
              <input
                type="text"
                id="checkout-postal"
                name="postal_code"
                class="form-control <?php echo !empty($savedCheckoutErrors['postal_code']) ? 'is-invalid' : ''; ?>"
                value="<?php echo e($formValues['postal_code']); ?>"
                autocomplete="postal-code"
                required
              >
              <?php if (!empty($savedCheckoutErrors['postal_code'])): ?>
                <p class="form-error"><?php echo e((string) $savedCheckoutErrors['postal_code']); ?></p>
              <?php endif; ?>
            </div>
          </div>

          <div class="form-group">
            <label for="checkout-instructions" class="form-label">Delivery Instructions (Optional)</label>
            <textarea
              id="checkout-instructions"
              name="delivery_instructions"
              rows="3"
              class="form-control <?php echo !empty($savedCheckoutErrors['delivery_instructions']) ? 'is-invalid' : ''; ?>"
              placeholder="Gate landmarks, preferred delivery window, or drop-off notes"
            ><?php echo e($formValues['delivery_instructions']); ?></textarea>
            <?php if (!empty($savedCheckoutErrors['delivery_instructions'])): ?>
              <p class="form-error"><?php echo e((string) $savedCheckoutErrors['delivery_instructions']); ?></p>
            <?php endif; ?>
          </div>

          <div class="payment-box">
            <label class="payment-box__label" for="payment-cod">
              <input type="radio" id="payment-cod" name="payment_method" value="cod" checked>
              <span>Cash on Delivery (COD)</span>
            </label>
            <p class="form-hint" style="margin: var(--space-2, 0.5rem) 0 0;">
              Pay in cash upon delivery. Our courier will contact you prior to arrival.
            </p>
          </div>

          <div style="margin-top: var(--space-6, 1.5rem); display: flex; flex-wrap: wrap; gap: var(--space-3, 0.75rem); align-items: center; justify-content: space-between;">
            <a href="<?php echo e(APP_BASE_URL); ?>/cart.php" class="editorial-link">&larr; Return to Cart</a>
            <button type="submit" class="btn btn--primary">Place Order (COD)</button>
          </div>
        </form>

        <aside class="checkout-summary" aria-label="Order summary">
          <h2 class="checkout-card__heading">Order Summary</h2>

          <div class="checkout-item-list">
            <?php foreach ($cartItems as $item): ?>
              <div class="checkout-item-row">
                <img src="<?php echo e((string) $item['image']); ?>" alt="<?php echo e((string) $item['name']); ?>">
                <div>
                  <div class="checkout-item-row__name"><?php echo e((string) $item['name']); ?></div>
                  <div class="text-caption" style="color: var(--color-neutral-600, #5e5a52);">
                    <?php echo e((string) $item['size']); ?> &bull; <?php echo e((string) $item['color']); ?> &times; <?php echo (int) $item['quantity']; ?>
                  </div>
                </div>
                <strong><?php echo e((string) $item['line_total_fmt']); ?></strong>
              </div>
            <?php endforeach; ?>
          </div>

          <div style="display: flex; justify-content: space-between; margin-bottom: var(--space-2, 0.5rem);">
            <span>Subtotal (<?php echo (int) $cartSummary['item_count']; ?> items)</span>
            <span><?php echo e((string) $cartSummary['subtotal_fmt']); ?></span>
          </div>
          <div style="display: flex; justify-content: space-between; margin-bottom: var(--space-3, 0.75rem);">
            <span>Shipping Fee</span>
            <span><?php echo e((string) $cartSummary['shipping_fmt']); ?></span>
          </div>
          <div style="display: flex; justify-content: space-between; padding-top: var(--space-3, 0.75rem); border-top: 1px solid var(--color-border, #d8d0c0); font-size: 1.15rem; font-weight: 700; color: var(--color-forest, #1f3d2b);">
            <span>Grand Total</span>
            <span><?php echo e((string) $cartSummary['grand_total_fmt']); ?></span>
          </div>
        </aside>
      </div>
    <?php endif; ?>
  </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>