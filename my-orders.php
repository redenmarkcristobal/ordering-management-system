<?php
/**
 * Ordering-Management-System — Customer Order History Page
 * File: my-orders.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

requireLogin('/login.php');

$pageTitle = 'My Orders';
$pageDescription = 'View your sneaker order history, delivery details, receipts, and live order statuses.';
$activePage = 'my-orders';
$bodyClass = 'my-orders-page';

$user = currentUser();
$userId = isset($user['user_id']) ? parsePositiveInt($user['user_id']) : null;
$userEmail = strtolower(trim((string) ($user['email'] ?? '')));

$pdo = getDBConnection();

$orders = [];
$itemsByOrder = [];

if ($userId !== null && $userEmail !== '') {
    $stmt = $pdo->prepare(
        'SELECT
            order_id,
            order_number,
            user_id,
            customer_name,
            customer_email,
            customer_phone,
            shipping_address,
            city_municipality,
            province,
            postal_code,
            delivery_instructions,
            payment_method,
            payment_status,
            order_status,
            subtotal,
            shipping_fee,
            total_amount,
            created_at
         FROM orders
         WHERE user_id = :user_id OR LOWER(customer_email) = :email
         ORDER BY created_at DESC, order_id DESC'
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':email'   => $userEmail,
    ]);
    $orders = $stmt->fetchAll();
} elseif ($userId !== null) {
    $stmt = $pdo->prepare(
        'SELECT
            order_id,
            order_number,
            user_id,
            customer_name,
            customer_email,
            customer_phone,
            shipping_address,
            city_municipality,
            province,
            postal_code,
            delivery_instructions,
            payment_method,
            payment_status,
            order_status,
            subtotal,
            shipping_fee,
            total_amount,
            created_at
         FROM orders
         WHERE user_id = :user_id
         ORDER BY created_at DESC, order_id DESC'
    );
    $stmt->execute([':user_id' => $userId]);
    $orders = $stmt->fetchAll();
}

if ($orders !== []) {
    $orderIds = array_map(static fn (array $o): int => (int) $o['order_id'], $orders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));

    $itemsStmt = $pdo->prepare(
        "SELECT
            order_item_id,
            order_id,
            product_id,
            variant_id,
            product_name,
            size_label,
            color_name,
            quantity,
            unit_price,
            line_total
         FROM order_items
         WHERE order_id IN ({$placeholders})
         ORDER BY order_item_id ASC"
    );
    $itemsStmt->execute($orderIds);

    foreach ($itemsStmt->fetchAll() as $itemRow) {
        $oid = (int) $itemRow['order_id'];
        $itemsByOrder[$oid][] = $itemRow;
    }
}

function normalizeCustomerOrderStatus(?string $status): array
{
    $clean = strtolower(trim((string) ($status ?: 'pending')));
    return match ($clean) {
        'pending'          => ['label' => 'Pending', 'tone' => 'warning'],
        'confirmed'        => ['label' => 'Confirmed', 'tone' => 'info'],
        'processing'       => ['label' => 'Processing', 'tone' => 'info'],
        'packed'           => ['label' => 'Packed', 'tone' => 'info'],
        'shipped'          => ['label' => 'Shipped', 'tone' => 'info'],
        'out_for_delivery',
        'out for delivery' => ['label' => 'Out for Delivery', 'tone' => 'info'],
        'delivered'        => ['label' => 'Delivered', 'tone' => 'success'],
        'cancelled'        => ['label' => 'Cancelled', 'tone' => 'danger'],
        'rejected'         => ['label' => 'Rejected', 'tone' => 'danger'],
        default            => ['label' => ucfirst($clean), 'tone' => 'info'],
    };
}

require_once __DIR__ . '/includes/header.php';
?>

<style>
  .orders-section {
    padding-block: var(--space-8, 2rem) var(--space-12, 3rem);
  }

  .orders-header {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: flex-end;
    gap: var(--space-4, 1rem);
    margin-bottom: var(--space-6, 1.5rem);
    padding-bottom: var(--space-4, 1rem);
    border-bottom: 1px solid var(--color-border, #d8d0c0);
  }

  .orders-title {
    font-family: var(--font-display, 'Ledger', Georgia, serif);
    font-size: clamp(1.85rem, 3.5vw, 2.75rem);
    color: var(--color-forest, #1f3d2b);
    margin: var(--space-2, 0.5rem) 0 0;
  }

  .orders-list {
    display: flex;
    flex-direction: column;
    gap: var(--space-5, 1.25rem);
  }

  .order-card {
    background-color: var(--color-surface, #ffffff);
    border: 1px solid var(--color-border, #d8d0c0);
    border-radius: var(--radius-md, 8px);
    padding: var(--space-6, 1.5rem);
    box-shadow: var(--shadow-sm, 0 4px 16px rgba(31, 61, 43, 0.05));
  }

  .order-card__top {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: var(--space-3, 0.75rem);
    padding-bottom: var(--space-4, 1rem);
    border-bottom: 1px solid var(--color-border, #e5dec9);
  }

  .order-card__ref {
    font-family: var(--font-display, 'Ledger', Georgia, serif);
    font-size: 1.2rem;
    color: var(--color-forest, #1f3d2b);
    margin: 0;
  }

  .order-card__date {
    font-size: 0.88rem;
    color: var(--color-ink-muted, #46524b);
    margin: 0.2rem 0 0;
  }

  .order-status-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.3rem 0.75rem;
    border-radius: 999px;
    font-size: 0.8rem;
    font-weight: 600;
  }

  .order-status-pill--warning {
    background-color: rgba(184, 74, 39, 0.14);
    color: var(--color-terracotta, #b84a27);
  }

  .order-status-pill--info {
    background-color: rgba(31, 61, 43, 0.12);
    color: var(--color-forest, #1f3d2b);
  }

  .order-status-pill--success {
    background-color: rgba(28, 107, 63, 0.15);
    color: #185a35;
  }

  .order-status-pill--danger {
    background-color: rgba(168, 44, 44, 0.14);
    color: #9e2626;
  }

  .order-card__body {
    display: grid;
    grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
    gap: var(--space-6, 1.5rem);
    padding-block: var(--space-4, 1rem);
  }

  .order-items-mini {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: var(--space-2, 0.5rem);
  }

  .order-items-mini li {
    font-size: 0.92rem;
    padding-bottom: var(--space-2, 0.5rem);
    border-bottom: 1px dashed var(--color-border, #e5dec9);
  }

  .order-items-mini li:last-child {
    border-bottom: none;
    padding-bottom: 0;
  }

  .order-delivery-box {
    background-color: var(--color-cream-light, #fbf8f2);
    border: 1px solid var(--color-border, #e5dec9);
    border-radius: var(--radius-sm, 6px);
    padding: var(--space-3, 0.75rem) var(--space-4, 1rem);
    font-size: 0.88rem;
  }

  .order-delivery-box p {
    margin: 0.25rem 0;
  }

  .order-card__footer {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: var(--space-3, 0.75rem);
    padding-top: var(--space-4, 1rem);
    border-top: 1px solid var(--color-border, #e5dec9);
  }

  .order-card__total {
    font-size: 1.05rem;
    font-weight: 700;
    color: var(--color-forest, #1f3d2b);
  }

  .order-card__actions {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2, 0.5rem);
  }

  @media (max-width: 768px) {
    .order-card__body {
      grid-template-columns: 1fr;
    }
  }
</style>

<main id="main-content" class="orders-section">
  <div class="container">
    <div class="orders-header">
      <div>
        <p class="text-eyebrow">Customer Account</p>
        <h1 class="orders-title">My Orders</h1>
      </div>
      <div style="display: flex; gap: var(--space-2, 0.5rem); flex-wrap: wrap;">
        <a href="<?php echo e(APP_BASE_URL); ?>/track-order.php" class="btn btn--outline btn--sm">Track by Reference</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/shop.php" class="btn btn--primary btn--sm">Shop Sneakers</a>
      </div>
    </div>

    <?php if ($orders === []): ?>
      <div class="alert alert--warning" role="status">
        <p style="margin-top: 0;">You have not placed any sneaker orders on this account yet.</p>
        <a href="<?php echo e(APP_BASE_URL); ?>/shop.php" class="btn btn--primary">Explore Catalog</a>
      </div>
    <?php else: ?>
      <div class="orders-list">
        <?php foreach ($orders as $order): ?>
          <?php
            $oid = (int) $order['order_id'];
            $orderRef = (string) $order['order_number'];
            $orderItems = $itemsByOrder[$oid] ?? [];
            $statusInfo = normalizeCustomerOrderStatus((string) ($order['order_status'] ?? 'pending'));
            $createdText = !empty($order['created_at'])
                ? date('M d, Y h:i A', strtotime((string) $order['created_at']))
                : '';
            $paymentMethod = strtolower(trim((string) ($order['payment_method'] ?? 'cod'))) === 'cod'
                ? 'Cash on Delivery (COD)'
                : strtoupper((string) $order['payment_method']);
            $deliverySummary = trim(
                (string) ($order['shipping_address'] ?? '') . ', ' .
                (string) ($order['city_municipality'] ?? '') . ', ' .
                (string) ($order['province'] ?? '') . ' ' .
                (string) ($order['postal_code'] ?? ''),
                ', '
            );
          ?>
          <article class="order-card">
            <div class="order-card__top">
              <div>
                <h2 class="order-card__ref"><?php echo e($orderRef); ?></h2>
                <?php if ($createdText !== ''): ?>
                  <p class="order-card__date">Placed on <?php echo e($createdText); ?></p>
                <?php endif; ?>
              </div>

              <span class="order-status-pill order-status-pill--<?php echo e($statusInfo['tone']); ?>">
                <?php echo e($statusInfo['label']); ?>
              </span>
            </div>

            <div class="order-card__body">
              <div>
                <p class="text-eyebrow" style="margin: 0 0 var(--space-2, 0.5rem);">Purchased Sneakers</p>
                <?php if ($orderItems === []): ?>
                  <p class="form-hint">No line items recorded.</p>
                <?php else: ?>
                  <ul class="order-items-mini">
                    <?php foreach ($orderItems as $item): ?>
                      <li>
                        <strong><?php echo e((string) $item['product_name']); ?></strong>
                        &times; <?php echo (int) ($item['quantity'] ?? 1); ?>
                        <span class="form-hint">
                          (Size: <?php echo e((string) ($item['size_label'] ?? 'Standard')); ?>,
                          Color: <?php echo e((string) ($item['color_name'] ?? 'Default')); ?>)
                        </span>
                        &mdash; <strong><?php echo e(formatMoney($item['line_total'] ?? 0)); ?></strong>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </div>

              <div class="order-delivery-box">
                <p><strong>Payment:</strong> <?php echo e($paymentMethod); ?> (<?php echo e(ucfirst((string) ($order['payment_status'] ?? 'pending'))); ?>)</p>
                <p><strong>Recipient:</strong> <?php echo e((string) $order['customer_name']); ?> (<?php echo e((string) $order['customer_phone']); ?>)</p>
                <p><strong>Delivery Address:</strong> <?php echo e($deliverySummary); ?></p>
              </div>
            </div>

            <div class="order-card__footer">
              <span class="order-card__total">
                Total: <?php echo e(formatMoney($order['total_amount'] ?? 0)); ?>
              </span>

              <div class="order-card__actions">
                <a
                  href="<?php echo e(APP_BASE_URL); ?>/track-order.php?ref=<?php echo urlencode($orderRef); ?>"
                  class="btn btn--primary btn--sm"
                >
                  Track Order
                </a>
                <a
                  href="<?php echo e(APP_BASE_URL); ?>/receipt.php?ref=<?php echo urlencode($orderRef); ?>"
                  class="btn btn--outline btn--sm"
                >
                  View Receipt
                </a>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>