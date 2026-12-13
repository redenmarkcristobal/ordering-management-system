<?php
/**
 * Ordering-Management-System — Customer Order Tracking Page
 * File: track-order.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

initAppSession();

$pageTitle = 'Track Order';
$pageDescription = 'Follow your sneaker order status timeline, delivery address, and purchased items.';
$activePage = 'my-orders';
$bodyClass = 'track-order-page';

$pdo = getDBConnection();

$currentUser = currentUser();
$isAdmin = isAdmin();
$loggedInUserId = isset($currentUser['user_id']) ? parsePositiveInt($currentUser['user_id']) : null;
$loggedInEmail = strtolower(trim((string) ($currentUser['email'] ?? '')));

$refInput = strtoupper(trim((string) ($_GET['ref'] ?? ($_POST['ref'] ?? ''))));
$emailInput = strtolower(trim((string) ($_GET['email'] ?? ($_POST['email'] ?? ($loggedInEmail ?: '')))));

$trackedOrder = null;
$trackedItems = [];
$trackedHistory = [];
$lookupMessage = '';
$lookupIsError = false;

function normalizeTrackingStatus(?string $status): string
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
        default            => 'Pending',
    };
}

if ($refInput !== '') {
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
         WHERE UPPER(order_number) = :order_number
         LIMIT 1'
    );
    $stmt->execute([':order_number' => $refInput]);
    $found = $stmt->fetch();

    if (!is_array($found)) {
        $lookupMessage = 'No order was found with reference "' . $refInput . '".';
        $lookupIsError = true;
    } else {
        $orderUserId = parsePositiveInt($found['user_id'] ?? null);
        $orderEmail = strtolower(trim((string) ($found['customer_email'] ?? '')));

        $matchesLoggedInOwner = ($loggedInUserId !== null && $orderUserId !== null && $loggedInUserId === $orderUserId)
            || ($loggedInEmail !== '' && $orderEmail !== '' && hash_equals($loggedInEmail, $orderEmail));

        $matchesGuestEmail = ($loggedInUserId === null && $emailInput !== '' && $orderEmail !== '' && hash_equals($orderEmail, $emailInput));

        if ($isAdmin || $matchesLoggedInOwner || $matchesGuestEmail) {
            $trackedOrder = $found;

            $itemsStmt = $pdo->prepare(
                'SELECT
                    order_item_id,
                    product_name,
                    size_label,
                    color_name,
                    quantity,
                    unit_price,
                    line_total
                 FROM order_items
                 WHERE order_id = :order_id
                 ORDER BY order_item_id ASC'
            );
            $itemsStmt->execute([':order_id' => (int) $found['order_id']]);
            $trackedItems = $itemsStmt->fetchAll();

            $histStmt = $pdo->prepare(
                'SELECT old_status, new_status, remark, changed_at
                 FROM order_status_history
                 WHERE order_id = :order_id
                 ORDER BY changed_at DESC, history_id DESC'
            );
            $histStmt->execute([':order_id' => (int) $found['order_id']]);
            $trackedHistory = $histStmt->fetchAll();
        } elseif ($loggedInUserId !== null) {
            $lookupMessage = 'This order does not belong to your signed-in account.';
            $lookupIsError = true;
        } else {
            $lookupMessage = 'Please enter the matching customer email address used when placing this order to view its tracking details.';
            $lookupIsError = true;
        }
    }
}

$progressionSteps = [
    'Pending',
    'Confirmed',
    'Processing',
    'Packed',
    'Shipped',
    'Out for Delivery',
    'Delivered',
];

$terminalStatuses = ['Cancelled', 'Rejected'];

require_once __DIR__ . '/includes/header.php';
?>

<style>
  .track-section {
    padding-block: var(--space-8, 2rem) var(--space-12, 3rem);
  }

  .track-header {
    margin-bottom: var(--space-6, 1.5rem);
    padding-bottom: var(--space-4, 1rem);
    border-bottom: 1px solid var(--color-border, #d8d0c0);
  }

  .track-title {
    font-family: var(--font-display, 'Ledger', Georgia, serif);
    font-size: clamp(1.85rem, 3.5vw, 2.75rem);
    color: var(--color-forest, #1f3d2b);
    margin: var(--space-2, 0.5rem) 0 0;
  }

  .track-lookup-card,
  .track-result-card {
    background-color: var(--color-surface, #ffffff);
    border: 1px solid var(--color-border, #d8d0c0);
    border-radius: var(--radius-md, 8px);
    padding: var(--space-6, 1.5rem);
    box-shadow: var(--shadow-sm, 0 4px 16px rgba(31, 61, 43, 0.05));
  }

  .track-lookup-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto;
    gap: var(--space-4, 1rem);
    align-items: end;
  }

  .track-result-card {
    margin-top: var(--space-6, 1.5rem);
  }

  .track-top {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: flex-start;
    gap: var(--space-4, 1rem);
    padding-bottom: var(--space-4, 1rem);
    border-bottom: 1px solid var(--color-border, #e5dec9);
  }

  .track-timeline {
    list-style: none;
    margin: var(--space-6, 1.5rem) 0;
    padding: 0;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(135px, 1fr));
    gap: var(--space-3, 0.75rem);
  }

  .track-step {
    padding: var(--space-3, 0.75rem);
    border-radius: var(--radius-sm, 6px);
    border: 1px solid var(--color-border, #d8d0c0);
    background-color: var(--color-cream-light, #fbf8f2);
    font-size: 0.85rem;
  }

  .track-step__label {
    font-weight: 600;
    display: block;
    color: var(--color-ink-muted, #46524b);
  }

  .track-step--done {
    border-color: var(--color-forest, #1f3d2b);
    background-color: rgba(31, 61, 43, 0.1);
  }

  .track-step--done .track-step__label {
    color: var(--color-forest, #1f3d2b);
  }

  .track-step--current {
    border-color: var(--color-terracotta, #b84a27);
    background-color: rgba(184, 74, 39, 0.12);
  }

  .track-step--current .track-step__label {
    color: var(--color-terracotta, #b84a27);
  }

  .track-details-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: var(--space-6, 1.5rem);
    margin-top: var(--space-5, 1.25rem);
    padding-top: var(--space-5, 1.25rem);
    border-top: 1px solid var(--color-border, #e5dec9);
  }

  .track-items-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: var(--space-3, 0.75rem);
    font-size: 0.9rem;
  }

  .track-items-table th,
  .track-items-table td {
    padding: 0.65rem 0.5rem;
    border-bottom: 1px solid var(--color-border, #e5dec9);
    text-align: left;
  }

  .track-items-table th:last-child,
  .track-items-table td:last-child {
    text-align: right;
  }

  @media (max-width: 780px) {
    .track-lookup-grid,
    .track-details-grid {
      grid-template-columns: 1fr;
    }
  }
</style>

<main id="main-content" class="track-section">
  <div class="container container--narrow">
    <div class="track-header">
      <p class="text-eyebrow">Shipment &amp; Fulfillment Status</p>
      <h1 class="track-title">Track Order</h1>
    </div>

    <form action="<?php echo e(APP_BASE_URL); ?>/track-order.php" method="get" class="track-lookup-card">
      <div class="track-lookup-grid">
        <div class="form-group" style="margin: 0;">
          <label for="track-ref" class="form-label">Order Reference</label>
          <input
            type="text"
            id="track-ref"
            name="ref"
            class="form-control"
            placeholder="e.g. ORD-20261213-A1B2C3"
            value="<?php echo e($refInput); ?>"
            required
          >
        </div>

        <div class="form-group" style="margin: 0;">
          <label for="track-email" class="form-label">
            Customer Email <?php echo $loggedInUserId === null ? '(Required for verification)' : '(Optional)'; ?>
          </label>
          <input
            type="email"
            id="track-email"
            name="email"
            class="form-control"
            placeholder="you@example.com"
            value="<?php echo e($emailInput); ?>"
          >
        </div>

        <div>
          <button type="submit" class="btn btn--primary">Track Status</button>
        </div>
      </div>
    </form>

    <?php if ($lookupMessage !== ''): ?>
      <div class="alert <?php echo $lookupIsError ? 'alert--error' : 'alert--warning'; ?>" role="alert" style="margin-top: var(--space-5, 1.25rem);">
        <?php echo e($lookupMessage); ?>
      </div>
    <?php endif; ?>

    <?php if (is_array($trackedOrder)): ?>
      <?php
        $currentStatus = normalizeTrackingStatus((string) ($trackedOrder['order_status'] ?? 'pending'));
        $isTerminal = in_array($currentStatus, $terminalStatuses, true);
        $currentStepIndex = array_search($currentStatus, $progressionSteps, true);
        $orderRef = (string) $trackedOrder['order_number'];
        $orderDate = !empty($trackedOrder['created_at'])
            ? date('M d, Y h:i A', strtotime((string) $trackedOrder['created_at']))
            : '';
        $paymentText = strtolower(trim((string) ($trackedOrder['payment_method'] ?? 'cod'))) === 'cod'
            ? 'Cash on Delivery (COD)'
            : strtoupper((string) $trackedOrder['payment_method']);
        $deliveryAddressText = trim(
            (string) ($trackedOrder['shipping_address'] ?? '') . ', ' .
            (string) ($trackedOrder['city_municipality'] ?? '') . ', ' .
            (string) ($trackedOrder['province'] ?? '') . ' ' .
            (string) ($trackedOrder['postal_code'] ?? ''),
            ', '
        );
      ?>

      <article class="track-result-card" aria-label="Order tracking summary">
        <div class="track-top">
          <div>
            <p class="text-eyebrow" style="margin: 0 0 0.25rem;">Order Reference</p>
            <h2 style="font-family: var(--font-display, 'Ledger', Georgia, serif); color: var(--color-forest, #1f3d2b); margin: 0;">
              <?php echo e($orderRef); ?>
            </h2>
            <?php if ($orderDate !== ''): ?>
              <p class="form-hint" style="margin: 0.2rem 0 0;">Placed on <?php echo e($orderDate); ?></p>
            <?php endif; ?>
          </div>

          <div style="text-align: right;">
            <p style="margin: 0 0 0.35rem;"><strong>Current Status:</strong> <?php echo e($currentStatus); ?></p>
            <a href="<?php echo e(APP_BASE_URL); ?>/receipt.php?ref=<?php echo urlencode($orderRef); ?>" class="btn btn--outline btn--sm">
              View Digital Receipt
            </a>
          </div>
        </div>

        <?php if ($isTerminal): ?>
          <div class="alert alert--error" role="status" style="margin-top: var(--space-4, 1rem);">
            This order is currently marked as <strong><?php echo e($currentStatus); ?></strong>. Contact support if you need assistance regarding this order.
          </div>
        <?php endif; ?>

        <ol class="track-timeline" aria-label="Order status timeline">
          <?php foreach ($progressionSteps as $idx => $stepName): ?>
            <?php
              $stepClass = 'track-step';
              $stepStateText = 'Upcoming';
              if (!$isTerminal && $currentStepIndex !== false) {
                  if ($idx < $currentStepIndex) {
                      $stepClass .= ' track-step--done';
                      $stepStateText = 'Completed';
                  } elseif ($idx === $currentStepIndex) {
                      $stepClass .= ' track-step--current';
                      $stepStateText = 'Active Stage';
                  }
              }
            ?>
            <li class="<?php echo e($stepClass); ?>">
              <span class="track-step__label"><?php echo e($stepName); ?></span>
              <span class="form-hint"><?php echo e($stepStateText); ?></span>
            </li>
          <?php endforeach; ?>
        </ol>

        <div class="track-details-grid">
          <div>
            <h3 class="text-eyebrow" style="margin: 0 0 var(--space-2, 0.5rem);">Delivery &amp; Payment Details</h3>
            <p style="margin: 0.25rem 0;"><strong>Recipient:</strong> <?php echo e((string) $trackedOrder['customer_name']); ?></p>
            <p style="margin: 0.25rem 0;"><strong>Phone:</strong> <?php echo e((string) $trackedOrder['customer_phone']); ?></p>
            <p style="margin: 0.25rem 0;"><strong>Address:</strong> <?php echo e($deliveryAddressText); ?></p>
            <?php if (!empty($trackedOrder['delivery_instructions'])): ?>
              <p style="margin: 0.25rem 0;"><strong>Instructions:</strong> <?php echo e((string) $trackedOrder['delivery_instructions']); ?></p>
            <?php endif; ?>
            <p style="margin: 0.25rem 0;"><strong>Payment Method:</strong> <?php echo e($paymentText); ?></p>
            <p style="margin: 0.25rem 0;"><strong>Order Total:</strong> <strong><?php echo e(formatMoney($trackedOrder['total_amount'] ?? 0)); ?></strong></p>
          </div>

          <div>
            <h3 class="text-eyebrow" style="margin: 0 0 var(--space-2, 0.5rem);">Purchased Sneakers</h3>
            <table class="track-items-table">
              <thead>
                <tr>
                  <th>Item &amp; Variant</th>
                  <th>Qty</th>
                  <th>Total</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($trackedItems as $item): ?>
                  <tr>
                    <td>
                      <strong><?php echo e((string) $item['product_name']); ?></strong><br>
                      <span class="form-hint">
                        Size: <?php echo e((string) ($item['size_label'] ?? 'Standard')); ?> &middot;
                        Color: <?php echo e((string) ($item['color_name'] ?? 'Default')); ?>
                      </span>
                    </td>
                    <td><?php echo (int) ($item['quantity'] ?? 1); ?></td>
                    <td><?php echo e(formatMoney($item['line_total'] ?? 0)); ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>

        <?php if ($trackedHistory !== []): ?>
          <div style="margin-top: var(--space-6, 1.5rem); padding-top: var(--space-5, 1.25rem); border-top: 1px solid var(--color-border, #d8d0c0);">
            <h3 class="text-eyebrow" style="margin: 0 0 var(--space-3, 0.75rem);">Status Update History</h3>
            <ul style="list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: var(--space-2, 0.5rem);">
              <?php foreach ($trackedHistory as $hRow): ?>
                <?php
                  $hStatus = normalizeTrackingStatus((string) ($hRow['new_status'] ?? 'pending'));
                  $hTime = !empty($hRow['changed_at']) ? date('M d, Y · g:i A', strtotime((string) $hRow['changed_at'])) : '';
                ?>
                <li style="padding: var(--space-3, 0.75rem); background: var(--color-cream-light, #fbf8f2); border: 1px solid var(--color-border, #e5dec9); border-radius: var(--radius-sm, 6px); display: flex; justify-content: space-between; flex-wrap: wrap; gap: var(--space-2, 0.5rem);">
                  <div>
                    <strong><?php echo e($hStatus); ?></strong>
                    <?php if (!empty($hRow['remark'])): ?>
                      <span class="form-hint"> &mdash; <?php echo e((string) $hRow['remark']); ?></span>
                    <?php endif; ?>
                  </div>
                  <?php if ($hTime !== ''): ?>
                    <span class="form-hint"><?php echo e($hTime); ?></span>
                  <?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>
      </article>
    <?php endif; ?>
  </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>