<?php
/**
 * Ordering-Management-System — Customer Shopping Cart Page
 * File: cart.php
 */

declare(strict_types=1);

require_once __DIR__ . '/actions/cart-actions.php';

$pageTitle = 'Your Shopping Cart';
$pageDescription = 'Review selected sneakers, adjust quantities or variations, and proceed to checkout.';
$activePage = 'cart';
$bodyClass = 'cart-page';

$pdo = getDBConnection();
$cartWarnings = [];
$cartSummary = buildAuthoritativeCartSummary($pdo, $cartWarnings);
$cartItems = $cartSummary['items'];

// Load active variants per product in cart so customers can switch size/color cleanly
$variantsByProduct = [];
if ($cartItems !== []) {
    $productIds = [];
    foreach ($cartItems as $item) {
        $pid = (int) $item['product_id'];
        if (!in_array($pid, $productIds, true)) {
            $productIds[] = $pid;
        }
    }

    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
    $vStmt = $pdo->prepare(
        "SELECT variant_id, product_id, size_label, color_name, stock_qty, price_override
         FROM product_variants
         WHERE product_id IN ({$placeholders}) AND is_active = 1
         ORDER BY variant_id ASC"
    );
    $vStmt->execute($productIds);
    foreach ($vStmt->fetchAll() as $vRow) {
        $pid = (int) $vRow['product_id'];
        $variantsByProduct[$pid][] = $vRow;
    }
}

$csrfToken = getCsrfToken();

require_once __DIR__ . '/includes/header.php';
?>

<style>
  .cart-section {
    padding-block: var(--space-8, 2rem) var(--space-12, 3rem);
  }

  .cart-header {
    margin-bottom: var(--space-6, 1.5rem);
    border-bottom: 1px solid var(--color-border, #d8d0c0);
    padding-bottom: var(--space-4, 1rem);
  }

  .cart-title {
    font-family: var(--font-display, 'Ledger', Georgia, serif);
    font-size: clamp(1.85rem, 3.5vw, 2.75rem);
    color: var(--color-forest, #1f3d2b);
    margin: var(--space-2, 0.5rem) 0 0;
  }

  .cart-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.65fr) minmax(280px, 1fr);
    gap: var(--space-8, 2rem);
    align-items: start;
  }

  .cart-items {
    display: flex;
    flex-direction: column;
    gap: var(--space-4, 1rem);
  }

  .cart-item-card {
    display: grid;
    grid-template-columns: 120px minmax(0, 1fr) auto;
    gap: var(--space-4, 1rem);
    align-items: center;
    padding: var(--space-4, 1rem);
    background-color: var(--color-surface, #ffffff);
    border: 1px solid var(--color-border, #d8d0c0);
    border-radius: var(--radius-md, 8px);
  }

  .cart-item-card__img {
    width: 120px;
    aspect-ratio: 4 / 3;
    border-radius: var(--radius-sm, 6px);
    overflow: hidden;
    padding: 0.35rem;
    background-color: #ffffff;
    border: 1px solid var(--color-border, #e5dec9);
  }

  .cart-item-card__img img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    object-position: center;
    display: block;
  }

  .cart-item-card__title {
    font-family: var(--font-display, 'Ledger', Georgia, serif);
    font-size: 1.15rem;
    margin: 0 0 var(--space-1, 0.25rem);
  }

  .cart-item-card__title a {
    color: var(--color-forest, #1f3d2b);
    text-decoration: none;
  }

  .cart-item-card__meta {
    font-size: 0.88rem;
    color: var(--color-ink-muted, #46524b);
    margin-bottom: var(--space-2, 0.5rem);
  }

  .cart-variant-form {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2, 0.5rem);
    align-items: center;
    margin-bottom: var(--space-3, 0.75rem);
  }

  .cart-variant-select {
    padding: 0.35rem 0.6rem;
    border: 1px solid var(--color-border, #cfc5b0);
    border-radius: var(--radius-sm, 6px);
    background-color: var(--color-cream-light, #fbf8f2);
    font-size: 0.85rem;
  }

  .cart-qty-controls {
    display: inline-flex;
    align-items: center;
    gap: var(--space-2, 0.5rem);
  }

  .cart-qty-input {
    width: 64px;
    text-align: center;
    padding: 0.35rem 0.45rem;
    border: 1px solid var(--color-border, #cfc5b0);
    border-radius: var(--radius-sm, 6px);
  }

  .cart-item-card__right {
    text-align: right;
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: var(--space-2, 0.5rem);
  }

  .cart-item-card__line-total {
    font-weight: 700;
    font-size: 1.05rem;
    color: var(--color-forest, #1f3d2b);
  }

  .cart-summary {
    background-color: var(--color-surface, #ffffff);
    border: 1px solid var(--color-border, #d8d0c0);
    border-radius: var(--radius-md, 8px);
    padding: var(--space-6, 1.5rem);
    position: sticky;
    top: 5rem;
  }

  .cart-summary__title {
    font-family: var(--font-display, 'Ledger', Georgia, serif);
    font-size: 1.35rem;
    color: var(--color-forest, #1f3d2b);
    margin: 0 0 var(--space-4, 1rem);
  }

  .cart-summary__row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-block: var(--space-2, 0.5rem);
    font-size: 0.95rem;
  }

  .cart-summary__total {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-top: var(--space-4, 1rem);
    margin-top: var(--space-3, 0.75rem);
    border-top: 1px solid var(--color-border, #d8d0c0);
    font-size: 1.15rem;
    font-weight: 700;
    color: var(--color-forest, #1f3d2b);
  }

  @media (max-width: 900px) {
    .cart-layout {
      grid-template-columns: 1fr;
    }

    .cart-summary {
      position: static;
    }
  }

  @media (max-width: 600px) {
    .cart-item-card {
      grid-template-columns: 88px minmax(0, 1fr);
    }

    .cart-item-card__img {
      width: 88px;
    }

    .cart-item-card__right {
      grid-column: 1 / -1;
      flex-direction: row;
      justify-content: space-between;
      align-items: center;
      border-top: 1px solid var(--color-border, #e5dec9);
      padding-top: var(--space-3, 0.75rem);
    }
  }
</style>

<main id="main-content" class="cart-section">
  <div class="container">
    <div class="cart-header">
      <p class="text-eyebrow">Bag &amp; Selection</p>
      <h1 class="cart-title">Shopping Cart</h1>
    </div>

    <div data-cart-feedback>
      <?php foreach ($cartWarnings as $warn): ?>
        <div class="alert alert--warning" role="status"><?php echo e($warn); ?></div>
      <?php endforeach; ?>
    </div>

    <?php if ($cartItems === []): ?>
      <div class="alert alert--warning" role="status" data-cart-empty-state>
        <p style="margin-top: 0;">Your shopping cart is currently empty.</p>
        <a href="<?php echo e(APP_BASE_URL); ?>/shop.php" class="btn btn--primary">Browse Sneakers</a>
      </div>
    <?php else: ?>
      <div class="cart-layout" data-cart-container>
        <div class="cart-items" data-cart-items-list>
          <?php foreach ($cartItems as $item): ?>
            <?php
              $itemKey = (string) $item['key'];
              $pid = (int) $item['product_id'];
              $currentVariantId = $item['variant_id'] !== null ? (int) $item['variant_id'] : null;
              $productVariants = $variantsByProduct[$pid] ?? [];
            ?>
            <article class="cart-item-card" data-cart-item-key="<?php echo e($itemKey); ?>">
              <a href="<?php echo e((string) $item['url']); ?>" class="cart-item-card__img">
                <img src="<?php echo e((string) $item['image']); ?>" alt="<?php echo e((string) $item['name']); ?>">
              </a>

              <div>
                <h2 class="cart-item-card__title">
                  <a href="<?php echo e((string) $item['url']); ?>"><?php echo e((string) $item['name']); ?></a>
                </h2>
                <p class="cart-item-card__meta">
                  Size: <strong><?php echo e((string) $item['size']); ?></strong> &middot;
                  Color: <strong><?php echo e((string) $item['color']); ?></strong> &middot;
                  Unit Price: <strong data-item-unit-price><?php echo e((string) $item['unit_price_fmt']); ?></strong>
                </p>

                <?php if (count($productVariants) > 1 && $currentVariantId !== null): ?>
                  <form action="<?php echo e(APP_BASE_URL); ?>/actions/cart-actions.php" method="post" class="cart-variant-form" data-cart-form>
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                    <input type="hidden" name="action" value="update_variant">
                    <input type="hidden" name="item_key" value="<?php echo e($itemKey); ?>">
                    <label for="variant-<?php echo e($itemKey); ?>" class="form-label" style="margin: 0; font-size: 0.85rem;">Change Variant:</label>
                    <select id="variant-<?php echo e($itemKey); ?>" name="variant_id" class="cart-variant-select">
                      <?php foreach ($productVariants as $pv): ?>
                        <?php $pvId = (int) $pv['variant_id']; ?>
                        <option
                          value="<?php echo $pvId; ?>"
                          <?php echo $pvId === $currentVariantId ? 'selected' : ''; ?>
                          <?php echo (int) $pv['stock_qty'] <= 0 ? 'disabled' : ''; ?>
                        >
                          <?php echo e((string) $pv['size_label']); ?> / <?php echo e((string) $pv['color_name']); ?>
                          (<?php echo (int) $pv['stock_qty'] > 0 ? (int) $pv['stock_qty'] . ' in stock' : 'Out of stock'; ?>)
                        </option>
                      <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn--ghost btn--sm">Apply</button>
                  </form>
                <?php endif; ?>

                <div class="cart-qty-controls">
                  <form action="<?php echo e(APP_BASE_URL); ?>/actions/cart-actions.php" method="post" style="display: inline;" data-cart-form>
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                    <input type="hidden" name="action" value="decrease">
                    <input type="hidden" name="item_key" value="<?php echo e($itemKey); ?>">
                    <button type="submit" class="btn btn--outline btn--sm" aria-label="Decrease quantity">&minus;</button>
                  </form>

                  <form action="<?php echo e(APP_BASE_URL); ?>/actions/cart-actions.php" method="post" style="display: inline-flex; gap: 0.35rem; align-items: center;" data-cart-form>
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                    <input type="hidden" name="action" value="update_qty">
                    <input type="hidden" name="item_key" value="<?php echo e($itemKey); ?>">
                    <label for="qty-<?php echo e($itemKey); ?>" class="sr-only" style="position:absolute;left:-9999px;">Quantity</label>
                    <input
                      type="number"
                      id="qty-<?php echo e($itemKey); ?>"
                      name="quantity"
                      class="cart-qty-input"
                      min="1"
                      max="<?php echo (int) $item['max_stock']; ?>"
                      value="<?php echo (int) $item['quantity']; ?>"
                    >
                    <button type="submit" class="btn btn--ghost btn--sm">Update</button>
                  </form>

                  <form action="<?php echo e(APP_BASE_URL); ?>/actions/cart-actions.php" method="post" style="display: inline;" data-cart-form>
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                    <input type="hidden" name="action" value="increase">
                    <input type="hidden" name="item_key" value="<?php echo e($itemKey); ?>">
                    <button
                      type="submit"
                      class="btn btn--outline btn--sm"
                      aria-label="Increase quantity"
                      <?php echo (int) $item['quantity'] >= (int) $item['max_stock'] ? 'disabled' : ''; ?>
                    >+</button>
                  </form>
                </div>
              </div>

              <div class="cart-item-card__right">
                <span class="cart-item-card__line-total" data-item-line-total>
                  <?php echo e((string) $item['line_total_fmt']); ?>
                </span>

                <form action="<?php echo e(APP_BASE_URL); ?>/actions/cart-actions.php" method="post" data-cart-form>
                  <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                  <input type="hidden" name="action" value="remove">
                  <input type="hidden" name="item_key" value="<?php echo e($itemKey); ?>">
                  <button type="submit" class="btn btn--ghost btn--sm">Remove</button>
                </form>
              </div>
            </article>
          <?php endforeach; ?>

          <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: var(--space-3, 0.75rem); margin-top: var(--space-2, 0.5rem);">
            <a href="<?php echo e(APP_BASE_URL); ?>/shop.php" class="editorial-link">&larr; Continue Shopping</a>
            <form action="<?php echo e(APP_BASE_URL); ?>/actions/cart-actions.php" method="post" data-cart-form>
              <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
              <input type="hidden" name="action" value="clear">
              <button type="submit" class="btn btn--ghost btn--sm">Clear Cart</button>
            </form>
          </div>
        </div>

        <aside class="cart-summary" aria-label="Order summary">
          <h2 class="cart-summary__title">Order Summary</h2>

          <div class="cart-summary__row">
            <span>Items (<span data-cart-item-count><?php echo (int) $cartSummary['item_count']; ?></span>)</span>
            <span data-cart-subtotal><?php echo e((string) $cartSummary['subtotal_fmt']); ?></span>
          </div>

          <div class="cart-summary__row">
            <span>Estimated Shipping</span>
            <span data-cart-shipping><?php echo e((string) $cartSummary['shipping_fmt']); ?></span>
          </div>

          <p class="form-hint" style="margin-top: 0;">
            Flat rate <?php echo e(formatMoney(CART_FLAT_SHIPPING_FEE)); ?>; complimentary shipping on orders <?php echo e(formatMoney(CART_FREE_SHIPPING_THRESHOLD)); ?> and above.
          </p>

          <div class="cart-summary__total">
            <span>Grand Total</span>
            <span data-cart-grand-total><?php echo e((string) $cartSummary['grand_total_fmt']); ?></span>
          </div>

          <div style="margin-top: var(--space-6, 1.5rem);">
            <a href="<?php echo e(APP_BASE_URL); ?>/checkout.php" class="btn btn--primary" style="width: 100%; text-align: center;">
              Proceed to Checkout
            </a>
          </div>
        </aside>
      </div>
    <?php endif; ?>
  </div>
</main>

<script src="<?php echo e(APP_BASE_URL); ?>/js/cart.js" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>