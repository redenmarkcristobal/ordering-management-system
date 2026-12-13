<?php
/**
 * Ordering-Management-System — Digital Order Receipt
 * File: receipt.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

initAppSession();

$pageTitle = 'Order Receipt';
$pageDescription = 'View and print your verified sneaker order receipt.';
$activePage = 'shop';
$bodyClass = 'receipt-page';

$pdo = getDBConnection();

$requestedRef = strtoupper(trim((string) ($_GET['ref'] ?? ($_GET['order'] ?? ''))));
$orderIdParam = parsePositiveInt($_GET['id'] ?? null);

$order = null;
$orderItems = [];
$accessDenied = false;

if ($requestedRef !== '' || $orderIdParam !== null) {
    if ($requestedRef !== '') {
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
             WHERE order_number = :order_number
             LIMIT 1'
        );
        $stmt->execute([':order_number' => $requestedRef]);
    } else {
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
             WHERE order_id = :order_id
             LIMIT 1'
        );
        $stmt->execute([':order_id' => $orderIdParam]);
    }

    $foundOrder = $stmt->fetch();
    if (is_array($foundOrder)) {
        $currentUser = currentUser();
        $isAdmin = isAdmin();
        $loggedInUserId = isset($currentUser['user_id']) ? parsePositiveInt($currentUser['user_id']) : null;
        $loggedInEmail = strtolower(trim((string) ($currentUser['email'] ?? '')));
        $orderUserId = parsePositiveInt($foundOrder['user_id'] ?? null);
        $orderEmail = strtolower(trim((string) ($foundOrder['customer_email'] ?? '')));
        $lastPlacedRef = strtoupper(trim((string) ($_SESSION['_oms_last_order_ref'] ?? '')));
        $foundOrderRef = strtoupper(trim((string) ($foundOrder['order_number'] ?? '')));

        $ownsById = ($loggedInUserId !== null && $orderUserId !== null && $loggedInUserId === $orderUserId);
        $ownsByEmail = ($loggedInEmail !== '' && $orderEmail !== '' && hash_equals($loggedInEmail, $orderEmail));
        $justPlacedInSession = ($lastPlacedRef !== '' && $foundOrderRef !== '' && hash_equals($lastPlacedRef, $foundOrderRef));

        if ($isAdmin || $ownsById || $ownsByEmail || $justPlacedInSession) {
            $order = $foundOrder;

            $itemsStmt = $pdo->prepare(
                'SELECT
                    order_item_id,
                    product_id,
                    variant_id,
                    product_name,
                    sku,
                    size_label,
                    color_name,
                    quantity,
                    unit_price,
                    line_total
                 FROM order_items
                 WHERE order_id = :order_id
                 ORDER BY order_item_id ASC'
            );
            $itemsStmt->execute([':order_id' => (int) $foundOrder['order_id']]);
            $orderItems = $itemsStmt->fetchAll();
        } else {
            $accessDenied = true;
        }
    }
}

function formatPaymentLabel(?string $method, ?string $status): string
{
    $methodClean = strtolower(trim((string) $method));
    $statusClean = ucfirst(strtolower(trim((string) ($status ?: 'pending'))));
    $methodText = $methodClean === 'cod' || $methodClean === ''
        ? 'Cash on Delivery (COD)'
        : strtoupper($methodClean);

    return $methodText . ' (' . $statusClean . ')';
}

function formatOrderStatusLabel(?string $status): string
{
    $clean = strtolower(trim((string) ($status ?: 'pending')));
    return match ($clean) {
        'pending'          => 'Pending',
        'confirmed'        => 'Confirmed',
        'processing'       => 'Processing',
        'packed'           => 'Packed',
        'shipped'          => 'Shipped',
        'out_for_delivery',
        'out for delivery' => 'Out for Delivery',
        'delivered'        => 'Delivered',
        'cancelled'        => 'Cancelled',
        'rejected'         => 'Rejected',
        default            => ucfirst($clean),
    };
}

require_once __DIR__ . '/includes/header.php';
?>

<style>
  .receipt-section {
    padding-block: var(--space-8, 2rem) var(--space-12, 3rem);
  }

  .receipt-actions-bar {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-3, 0.75rem);
    margin-bottom: var(--space-6, 1.5rem);
  }

  .receipt-sheet {
    background-color: var(--color-surface, #ffffff);
    border: 1px solid var(--color-border, #d8d0c0);
    border-radius: var(--radius-lg, 12px);
    padding: var(--space-8, 2rem);
    box-shadow: var(--shadow-sm, 0 6px 20px rgba(31, 61, 43, 0.06));
  }

  .receipt-top {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: flex-start;
    gap: var(--space-6, 1.5rem);
    padding-bottom: var(--space-6, 1.5rem);
    border-bottom: 1px solid var(--color-border, #d8d0c0);
  }

  .receipt-brand__name {
    font-family: var(--font-display, 'Ledger', Georgia, serif);
    font-size: clamp(1.75rem, 3vw, 2.35rem);
    color: var(--color-forest, #1f3d2b);
    margin: var(--space-1, 0.25rem) 0;
  }

  .receipt-meta-box {
    text-align: right;
    font-size: 0.92rem;
  }

  .receipt-meta-box p {
    margin: 0.25rem 0;
  }

  .receipt-parties {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: var(--space-6, 1.5rem);
    padding-block: var(--space-6, 1.5rem);
    border-bottom: 1px solid var(--color-border, #d8d0c0);
  }

  .receipt-party-card {
    background-color: var(--color-cream-light, #fbf8f2);
    border: 1px solid var(--color-border, #e5dec9);
    border-radius: var(--radius-md, 8px);
    padding: var(--space-4, 1rem);
  }

  .receipt-party-card h2 {
    font-family: var(--font-display, 'Ledger', Georgia, serif);
    font-size: 1.1rem;
    color: var(--color-forest, #1f3d2b);
    margin: 0 0 var(--space-2, 0.5rem);
  }

  .receipt-party-card p {
    margin: 0.2rem 0;
    font-size: 0.92rem;
    color: var(--color-ink, #1c241f);
  }

  .receipt-table-wrap {
    width: 100%;
    overflow-x: auto;
    margin-top: var(--space-6, 1.5rem);
  }

  .receipt-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.92rem;
  }

  .receipt-table th,
  .receipt-table td {
    padding: 0.85rem 0.75rem;
    border-bottom: 1px solid var(--color-border, #e5dec9);
    text-align: left;
  }

  .receipt-table th {
    font-size: 0.78rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--color-ink-muted, #46524b);
    background-color: var(--color-cream-light, #fbf8f2);
  }

  .receipt-table th:nth-child(n+4),
  .receipt-table td:nth-child(n+4) {
    text-align: right;
  }

  .receipt-totals {
    margin-top: var(--space-6, 1.5rem);
    margin-left: auto;
    max-width: 360px;
  }

  .receipt-totals__row {
    display: flex;
    justify-content: space-between;
    padding-block: 0.4rem;
    font-size: 0.95rem;
  }

  .receipt-totals__grand {
    display: flex;
    justify-content: space-between;
    padding-top: var(--space-3, 0.75rem);
    margin-top: var(--space-3, 0.75rem);
    border-top: 2px solid var(--color-forest, #1f3d2b);
    font-size: 1.2rem;
    font-weight: 700;
    color: var(--color-forest, #1f3d2b);
  }

  @media (max-width: 720px) {
    .receipt-sheet {
      padding: var(--space-5, 1.25rem);
    }

    .receipt-meta-box {
      text-align: left;
    }

    .receipt-parties {
      grid-template-columns: 1fr;
    }
  }

  @media print {
    header,
    footer,
    nav,
    .receipt-actions-bar,
    .alert {
      display: none !important;
    }

    body {
      background: #ffffff !important;
      color: #000000 !important;
    }

    .receipt-section {
      padding: 0 !important;
    }

    .receipt-sheet {
      border: none !important;
      box-shadow: none !important;
      padding: 0 !important;
    }
  }
</style>

<main id="main-content" class="receipt-section">
  <div class="container container--narrow">
    <?php if (!is_array($order)): ?>
      <div class="alert alert--warning" role="alert">
        <h1 class="editorial-title-section">
          <?php echo $accessDenied ? 'Receipt Access Restricted' : 'Order Receipt Not Found'; ?>
        </h1>
        <p>
          <?php
            echo $accessDenied
                ? 'This receipt belongs to another account. Sign in to the ordering account or use Track Order with your order reference and email.'
                : 'No completed order matched that receipt reference. Receipts are only available for orders created in our system.';
          ?>
        </p>
        <div style="display: flex; flex-wrap: wrap; gap: var(--space-3, 0.75rem); margin-top: var(--space-4, 1rem);">
          <a href="<?php echo e(APP_BASE_URL); ?>/track-order.php" class="btn btn--primary">Track Order</a>
          <a href="<?php echo e(APP_BASE_URL); ?>/shop.php" class="btn btn--outline">Continue Shopping</a>
        </div>
      </div>
    <?php else: ?>
      <?php
        $orderRef = (string) $order['order_number'];
        $statusText = formatOrderStatusLabel((string) ($order['order_status'] ?? 'pending'));
        $paymentText = formatPaymentLabel(
            (string) ($order['payment_method'] ?? 'cod'),
            (string) ($order['payment_status'] ?? 'pending')
        );
        $formattedDate = !empty($order['created_at'])
            ? date('M d, Y h:i A', strtotime((string) $order['created_at']))
            : date('M d, Y h:i A');
        $fullAddress = trim(
            (string) ($order['shipping_address'] ?? '') . ', ' .
            (string) ($order['city_municipality'] ?? '') . ', ' .
            (string) ($order['province'] ?? '') . ' ' .
            (string) ($order['postal_code'] ?? ''),
            ', '
        );
      ?>

      <div class="receipt-actions-bar">
        <button type="button" class="btn btn--primary" onclick="window.print();">
          Print Receipt
        </button>
        <button type="button" class="btn btn--outline" onclick="window.print();" title="Choose Save as PDF in the print dialog">
          Download PDF
        </button>
        <a
          href="<?php echo e(APP_BASE_URL); ?>/track-order.php?ref=<?php echo urlencode($orderRef); ?>"
          class="btn btn--outline"
        >
          Track Order
        </a>
        <a href="<?php echo e(APP_BASE_URL); ?>/shop.php" class="btn btn--ghost">
          Continue Shopping
        </a>
      </div>

      <article class="receipt-sheet" aria-label="Official Order Receipt">
        <div class="receipt-top">
          <div>
            <p class="text-eyebrow">Official Digital Receipt</p>
            <h1 class="receipt-brand__name"><?php echo e(defined('APP_NAME') ? APP_NAME : 'ANY STEP ANY STYLE'); ?></h1>
            <p class="form-hint" style="margin: 0;">Curated Footwear &amp; Order Confirmation</p>
          </div>

          <div class="receipt-meta-box">
            <p><strong>Order Reference:</strong> <?php echo e($orderRef); ?></p>
            <p><strong>Transaction Date:</strong> <?php echo e($formattedDate); ?></p>
            <p><strong>Order Status:</strong> <?php echo e($statusText); ?></p>
            <p><strong>Payment Method:</strong> <?php echo e($paymentText); ?></p>
          </div>
        </div>

        <div class="receipt-parties">
          <div class="receipt-party-card">
            <h2>Customer Information</h2>
            <p><strong>Name:</strong> <?php echo e((string) $order['customer_name']); ?></p>
            <p><strong>Email:</strong> <?php echo e((string) $order['customer_email']); ?></p>
            <p><strong>Phone:</strong> <?php echo e((string) $order['customer_phone']); ?></p>
          </div>

          <div class="receipt-party-card">
            <h2>Delivery Address</h2>
            <p><?php echo e($fullAddress); ?></p>
            <?php if (!empty($order['delivery_instructions'])): ?>
              <p style="margin-top: 0.5rem;">
                <strong>Instructions:</strong> <?php echo e((string) $order['delivery_instructions']); ?>
              </p>
            <?php endif; ?>
          </div>
        </div>

        <div class="receipt-table-wrap">
          <table class="receipt-table">
            <thead>
              <tr>
                <th>Sneaker</th>
                <th>Size</th>
                <th>Color</th>
                <th>Qty</th>
                <th>Unit Price</th>
                <th>Line Total</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($orderItems as $item): ?>
                <tr>
                  <td>
                    <strong><?php echo e((string) $item['product_name']); ?></strong>
                    <?php if (!empty($item['sku'])): ?>
                      <br><span class="form-hint">SKU: <?php echo e((string) $item['sku']); ?></span>
                    <?php endif; ?>
                  </td>
                  <td><?php echo e((string) ($item['size_label'] ?? 'Standard')); ?></td>
                  <td><?php echo e((string) ($item['color_name'] ?? 'Default')); ?></td>
                  <td><?php echo (int) ($item['quantity'] ?? 1); ?></td>
                  <td><?php echo e(formatMoney($item['unit_price'] ?? 0)); ?></td>
                  <td><strong><?php echo e(formatMoney($item['line_total'] ?? 0)); ?></strong></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="receipt-totals">
          <div class="receipt-totals__row">
            <span>Subtotal</span>
            <span><?php echo e(formatMoney($order['subtotal'] ?? 0)); ?></span>
          </div>
          <div class="receipt-totals__row">
            <span>Shipping</span>
            <span>
              <?php
                $shipVal = (float) ($order['shipping_fee'] ?? 0);
                echo $shipVal <= 0 ? 'FREE' : e(formatMoney($shipVal));
              ?>
            </span>
          </div>
          <div class="receipt-totals__grand">
            <span>Grand Total</span>
            <span><?php echo e(formatMoney($order['total_amount'] ?? 0)); ?></span>
          </div>
        </div>
      </article>
    <?php endif; ?>
  </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>