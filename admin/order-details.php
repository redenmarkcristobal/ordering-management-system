<?php
/**
 * Ordering-Management-System — Administrator Order Detail & Status Form
 * File: admin/order-details.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

requireAdmin('/admin/login.php');

$pdo = getDBConnection();
$adminUser = currentUser();
$brandName = defined('APP_NAME') ? APP_NAME : 'ANY STEP ANY STYLE';
$csrfToken = getCsrfToken();

const ORDER_DETAIL_STATUSES = [
    'pending'          => 'Pending',
    'confirmed'        => 'Confirmed',
    'processing'       => 'Processing',
    'packed'           => 'Packed',
    'shipped'          => 'Shipped',
    'out_for_delivery' => 'Out for Delivery',
    'delivered'        => 'Delivered',
    'cancelled'        => 'Cancelled',
    'rejected'         => 'Rejected',
];

function normalizeDetailStatus(?string $raw): string
{
    $clean = strtolower(trim((string) ($raw ?: 'pending')));
    if ($clean === 'out for delivery') {
        return 'out_for_delivery';
    }
    return array_key_exists($clean, ORDER_DETAIL_STATUSES) ? $clean : 'pending';
}

$orderId = parsePositiveInt($_GET['id'] ?? null);
if ($orderId === null) {
    setFlashMessage('error', 'Invalid order ID requested.');
    redirectTo('/admin/orders.php');
}

$orderStmt = $pdo->prepare(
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
        delivery_instructions AS delivery_notes,
        payment_method,
        payment_status,
        order_status,
        subtotal,
        shipping_fee,
        total_amount,
        created_at,
        updated_at
     FROM orders
     WHERE order_id = :order_id
     LIMIT 1'
);
$orderStmt->execute([':order_id' => $orderId]);
$order = $orderStmt->fetch();

if (!is_array($order)) {
    setFlashMessage('error', 'Order record not found.');
    redirectTo('/admin/orders.php');
}

$itemsStmt = $pdo->prepare(
    'SELECT
        order_item_id,
        product_id,
        variant_id,
        product_name,
        size_label,
        color_name,
        unit_price,
        quantity,
        line_total
     FROM order_items
     WHERE order_id = :order_id
     ORDER BY order_item_id ASC'
);
$itemsStmt->execute([':order_id' => $orderId]);
$orderItems = $itemsStmt->fetchAll();

$historyRows = [];
try {
    $histStmt = $pdo->prepare(
        'SELECT
            h.history_id,
            h.old_status,
            h.new_status,
            h.remark AS note,
            h.changed_at AS created_at,
            u.full_name AS actor_name
         FROM order_status_history h
         LEFT JOIN users u ON u.user_id = h.changed_by_user_id
         WHERE h.order_id = :order_id
         ORDER BY h.changed_at DESC, h.history_id DESC'
    );
    $histStmt->execute([':order_id' => $orderId]);
    $historyRows = $histStmt->fetchAll();
} catch (Throwable $e) {
    $historyRows = [];
}

$currentStatusKey = normalizeDetailStatus((string) ($order['order_status'] ?? 'pending'));
$flashMessages = getFlashMessages();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Order <?php echo e((string) $order['order_number']); ?> &mdash; <?php echo e($brandName); ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Ledger&display=swap" rel="stylesheet">
  <link href="https://api.fontshare.com/v2/css?f[]=satoshi@400,500,700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?php echo e(APP_BASE_URL); ?>/css/variables.css">
  <link rel="stylesheet" href="<?php echo e(APP_BASE_URL); ?>/css/base.css">
  <link rel="stylesheet" href="<?php echo e(APP_BASE_URL); ?>/css/components.css">
  <style>
    body.ops-shell {
      margin: 0;
      min-height: 100vh;
      background-color: #f4efe4;
      color: #1c241f;
      font-family: 'Satoshi', -apple-system, BlinkMacSystemFont, sans-serif;
      display: grid;
      grid-template-columns: 260px minmax(0, 1fr);
    }

    .ops-rail {
      background: linear-gradient(180deg, #162d20 0%, #102218 100%);
      color: #e8dcc4;
      padding: 1.75rem 1.25rem;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      border-right: 1px solid rgba(232, 220, 196, 0.14);
      position: sticky;
      top: 0;
      height: 100vh;
    }

    .ops-rail__eyebrow {
      font-size: 0.7rem;
      letter-spacing: 0.14em;
      text-transform: uppercase;
      color: #d98266;
      margin: 0 0 0.3rem;
      font-weight: 700;
    }

    .ops-rail__brand {
      font-family: 'Ledger', Georgia, serif;
      font-size: 1.35rem;
      color: #f7f2e7;
      margin: 0 0 1.75rem;
      line-height: 1.2;
    }

    .ops-nav {
      display: flex;
      flex-direction: column;
      gap: 0.35rem;
    }

    .ops-nav a {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 0.68rem 0.9rem;
      border-radius: 6px;
      color: rgba(232, 220, 196, 0.85);
      text-decoration: none;
      font-size: 0.92rem;
      font-weight: 500;
    }

    .ops-nav a:hover,
    .ops-nav a.is-active {
      background-color: rgba(232, 220, 196, 0.14);
      color: #ffffff;
    }

    .ops-nav a.is-active {
      border-left: 3px solid #b84a27;
      padding-left: calc(0.9rem - 3px);
      font-weight: 700;
    }

    .ops-rail__footer {
      padding-top: 1.25rem;
      border-top: 1px solid rgba(232, 220, 196, 0.14);
      font-size: 0.82rem;
    }

    .ops-main {
      padding: clamp(1.5rem, 3vw, 2.5rem);
      max-width: 1280px;
      width: 100%;
    }

    .ops-topbar {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: flex-end;
      gap: 1rem;
      padding-bottom: 1.25rem;
      margin-bottom: 1.5rem;
      border-bottom: 1px solid #d7ceb9;
    }

    .ops-topbar__kicker {
      font-size: 0.75rem;
      text-transform: uppercase;
      letter-spacing: 0.12em;
      color: #b84a27;
      font-weight: 700;
      margin: 0 0 0.3rem;
    }

    .ops-topbar__title {
      font-family: 'Ledger', Georgia, serif;
      font-size: clamp(1.75rem, 3vw, 2.4rem);
      color: #162d20;
      margin: 0;
    }

    .ops-detail-layout {
      display: grid;
      grid-template-columns: minmax(0, 1.55fr) minmax(0, 1fr);
      gap: 1.5rem;
      align-items: start;
    }

    .ops-panel {
      background-color: #ffffff;
      border: 1px solid #d7ceb9;
      border-radius: 8px;
      padding: 1.4rem 1.5rem;
      box-shadow: 0 3px 12px rgba(22, 45, 32, 0.04);
      margin-bottom: 1.5rem;
    }

    .ops-panel__heading {
      font-family: 'Ledger', Georgia, serif;
      font-size: 1.18rem;
      color: #162d20;
      margin: 0 0 1rem;
      padding-bottom: 0.55rem;
      border-bottom: 1px solid #e7decb;
    }

    .ops-table-wrap {
      overflow-x: auto;
    }

    .ops-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 0.88rem;
    }

    .ops-table th,
    .ops-table td {
      padding: 0.7rem 0.6rem;
      border-bottom: 1px solid #e7decb;
      text-align: left;
      vertical-align: middle;
    }

    .ops-table th {
      font-size: 0.74rem;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: #55625a;
      background-color: #faf6ed;
    }

    .summary-kv {
      display: flex;
      justify-content: space-between;
      gap: 1rem;
      padding: 0.45rem 0;
      border-bottom: 1px dashed #e5dcc9;
      font-size: 0.9rem;
    }

    .summary-kv:last-child {
      border-bottom: none;
    }

    @media (max-width: 980px) {
      .ops-detail-layout {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 820px) {
      body.ops-shell {
        grid-template-columns: 1fr;
      }

      .ops-rail {
        position: static;
        height: auto;
      }
    }
  </style>
</head>
<body class="ops-shell">
  <aside class="ops-rail" aria-label="Administrator navigation">
    <div>
      <p class="ops-rail__eyebrow">Retail Operations</p>
      <h1 class="ops-rail__brand"><?php echo e($brandName); ?></h1>

      <nav class="ops-nav">
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/dashboard.php">Overview</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/products.php">Products</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/inventory.php">Inventory</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/orders.php" class="is-active">Orders</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/customers.php">Customers</a>
      </nav>
    </div>

    <div class="ops-rail__footer">
      <p style="margin: 0 0 0.75rem; color: rgba(232, 220, 196, 0.8);">
        Signed in as <strong><?php echo e((string) ($adminUser['full_name'] ?? 'Administrator')); ?></strong>
      </p>
      <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/orders.php" class="btn btn--outline btn--sm" style="color: #e8dcc4; border-color: rgba(232,220,196,0.35);">
          All Orders
        </a>
        <form action="<?php echo e(APP_BASE_URL); ?>/admin/logout.php" method="post" style="margin: 0;">
          <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
          <button type="submit" class="btn btn--ghost btn--sm" style="color: #f3b5a2;">Sign Out</button>
        </form>
      </div>
    </div>
  </aside>

  <main class="ops-main">
    <header class="ops-topbar">
      <div>
        <p class="ops-topbar__kicker">Order Record &bull; <?php echo e((string) $order['order_number']); ?></p>
        <h2 class="ops-topbar__title">Order Details</h2>
      </div>
      <a href="<?php echo e(APP_BASE_URL); ?>/admin/orders.php" class="btn btn--outline btn--sm">&larr; Back to Orders</a>
    </header>

    <?php foreach ($flashMessages as $flash): ?>
      <?php
        $fType = (string) ($flash['type'] ?? 'info');
        $fClass = $fType === 'error' ? 'alert--error' : ($fType === 'warning' ? 'alert--warning' : 'alert--success');
      ?>
      <div class="alert <?php echo e($fClass); ?>" role="status" style="margin-bottom: 1.25rem;">
        <?php echo e((string) ($flash['message'] ?? '')); ?>
      </div>
    <?php endforeach; ?>

    <div class="ops-detail-layout">
      <div>
        <!-- Line Items -->
        <section class="ops-panel" aria-label="Purchased items">
          <h3 class="ops-panel__heading">Sneaker Line Items</h3>
          <?php if ($orderItems === []): ?>
            <p class="form-hint">No line items found for this order.</p>
          <?php else: ?>
            <div class="ops-table-wrap">
              <table class="ops-table">
                <thead>
                  <tr>
                    <th>Sneaker</th>
                    <th>Variant</th>
                    <th>Unit Price</th>
                    <th>Qty</th>
                    <th>Line Total</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($orderItems as $item): ?>
                    <tr>
                      <td><strong><?php echo e((string) $item['product_name']); ?></strong></td>
                      <td>
                        <span class="form-hint">
                          Size: <?php echo e((string) ($item['size_label'] ?? 'Standard')); ?> &middot;
                          Color: <?php echo e((string) ($item['color_name'] ?? 'Default')); ?>
                        </span>
                      </td>
                      <td><?php echo e(formatMoney($item['unit_price'] ?? 0)); ?></td>
                      <td><?php echo (int) ($item['quantity'] ?? 1); ?></td>
                      <td><strong><?php echo e(formatMoney($item['line_total'] ?? 0)); ?></strong></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>

          <div style="margin-top: 1rem; padding-top: 0.75rem; border-top: 1px solid #e7decb;">
            <div class="summary-kv">
              <span>Subtotal</span>
              <strong><?php echo e(formatMoney($order['subtotal'] ?? $order['total_amount'] ?? 0)); ?></strong>
            </div>
            <div class="summary-kv">
              <span>Shipping Fee</span>
              <strong><?php echo e(formatMoney($order['shipping_fee'] ?? 0)); ?></strong>
            </div>
            <div class="summary-kv">
              <span>Order Total</span>
              <strong style="font-size: 1.05rem; color: #162d20;"><?php echo e(formatMoney($order['total_amount'] ?? 0)); ?></strong>
            </div>
          </div>
        </section>

        <!-- Status Audit Trail -->
        <section class="ops-panel" aria-label="Order status history">
          <h3 class="ops-panel__heading">Status History Trail</h3>
          <?php if ($historyRows === []): ?>
            <p class="form-hint">No status transition entries recorded yet.</p>
          <?php else: ?>
            <div class="ops-table-wrap">
              <table class="ops-table">
                <thead>
                  <tr>
                    <th>Transition</th>
                    <th>Note</th>
                    <th>By</th>
                    <th>Timestamp</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($historyRows as $hRow): ?>
                    <?php
                      $oldKey = normalizeDetailStatus((string) ($hRow['old_status'] ?? 'pending'));
                      $newKey = normalizeDetailStatus((string) ($hRow['new_status'] ?? 'pending'));
                    ?>
                    <tr>
                      <td>
                        <span class="form-hint"><?php echo e(ORDER_DETAIL_STATUSES[$oldKey] ?? ucfirst($oldKey)); ?></span>
                        &rarr;
                        <strong><?php echo e(ORDER_DETAIL_STATUSES[$newKey] ?? ucfirst($newKey)); ?></strong>
                      </td>
                      <td><?php echo e((string) ($hRow['note'] ?: '—')); ?></td>
                      <td><span class="form-hint"><?php echo e((string) ($hRow['actor_name'] ?: 'System')); ?></span></td>
                      <td><span class="form-hint"><?php echo !empty($hRow['created_at']) ? e(date('M d, Y h:i A', strtotime((string) $hRow['created_at']))) : ''; ?></span></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>
      </div>

      <div>
        <!-- Update Order Status Form -->
        <section class="ops-panel" aria-label="Update order status">
          <h3 class="ops-panel__heading">Update Fulfillment Status</h3>

          <form action="<?php echo e(APP_BASE_URL); ?>/admin/order-update.php" method="post">
            <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
            <input type="hidden" name="order_id" value="<?php echo $orderId; ?>">

            <div class="form-group">
              <label for="order-status-select" class="form-label">New Order Status</label>
              <select id="order-status-select" name="order_status" class="form-control" required>
                <?php foreach (ORDER_DETAIL_STATUSES as $stKey => $stLabel): ?>
                  <option value="<?php echo e($stKey); ?>" <?php echo $currentStatusKey === $stKey ? 'selected' : ''; ?>>
                    <?php echo e($stLabel); ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="form-group">
              <label for="status-note" class="form-label">Status Note / Courier Reference (Optional)</label>
              <textarea
                id="status-note"
                name="status_note"
                rows="3"
                class="form-control"
                placeholder="e.g. Packed at Cavite hub, dispatched via J&T / LBC..."
              ></textarea>
            </div>

            <button type="submit" class="btn btn--primary" style="width: 100%;">Save Status Update</button>
          </form>
        </section>

        <!-- Customer & Shipping Summary -->
        <section class="ops-panel" aria-label="Customer and shipping details">
          <h3 class="ops-panel__heading">Customer &amp; Delivery</h3>

          <div class="summary-kv">
            <span>Customer</span>
            <strong><?php echo e((string) $order['customer_name']); ?></strong>
          </div>
          <div class="summary-kv">
            <span>Email</span>
            <span><?php echo e((string) $order['customer_email']); ?></span>
          </div>
          <div class="summary-kv">
            <span>Phone</span>
            <span><?php echo e((string) ($order['customer_phone'] ?: '—')); ?></span>
          </div>
          <div class="summary-kv">
            <span>Payment</span>
            <span>
              <?php echo e(strtoupper((string) ($order['payment_method'] ?? 'cod'))); ?>
              (<?php echo e(ucfirst((string) ($order['payment_status'] ?? 'pending'))); ?>)
            </span>
          </div>
          <div class="summary-kv">
            <span>Address</span>
            <span style="text-align: right; max-width: 65%;">
              <?php
                $addrLine = trim(implode(', ', array_filter([
                    (string) ($order['shipping_address'] ?? ''),
                    (string) ($order['city_municipality'] ?? ''),
                    (string) ($order['province'] ?? ''),
                    (string) ($order['postal_code'] ?? ''),
                ])));
                echo e($addrLine !== '' ? $addrLine : '—');
              ?>
            </span>
          </div>
          <?php if (!empty($order['delivery_notes'])): ?>
            <div class="summary-kv">
              <span>Delivery Notes</span>
              <span style="text-align: right; max-width: 65%;"><?php echo e((string) $order['delivery_notes']); ?></span>
            </div>
          <?php endif; ?>
        </section>
      </div>
    </div>
  </main>
</body>
</html>
