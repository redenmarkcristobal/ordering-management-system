<?php
/**
 * Ordering-Management-System — Administrator Orders Ledger
 * File: admin/orders.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

requireAdmin('/admin/login.php');

$pdo = getDBConnection();
$adminUser = currentUser();
$brandName = defined('APP_NAME') ? APP_NAME : 'ANY STEP ANY STYLE';
$csrfToken = getCsrfToken();

const ADMIN_ORDER_STATUSES = [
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

function normalizeAdminOrderKey(?string $raw): string
{
    $clean = strtolower(trim((string) ($raw ?: 'pending')));
    if ($clean === 'out for delivery') {
        return 'out_for_delivery';
    }
    return array_key_exists($clean, ADMIN_ORDER_STATUSES) ? $clean : 'pending';
}

function adminOrderBadgeClass(string $statusKey): string
{
    return match ($statusKey) {
        'pending'          => 'ops-badge--warning',
        'confirmed',
        'processing',
        'packed',
        'shipped',
        'out_for_delivery' => 'ops-badge--forest',
        'delivered'        => 'ops-badge--success',
        'cancelled',
        'rejected'         => 'ops-badge--danger',
        default            => 'ops-badge--forest',
    };
}

$statusFilter = strtolower(trim((string) ($_GET['status'] ?? 'all')));
if ($statusFilter === 'out for delivery') {
    $statusFilter = 'out_for_delivery';
}
if ($statusFilter !== 'all' && !array_key_exists($statusFilter, ADMIN_ORDER_STATUSES)) {
    $statusFilter = 'all';
}

$searchQuery = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($searchQuery) > 100) {
    $searchQuery = mb_substr($searchQuery, 0, 100);
}

$whereParts = ['1=1'];
$params = [];

if ($statusFilter !== 'all') {
    if ($statusFilter === 'out_for_delivery') {
        $whereParts[] = "LOWER(TRIM(o.order_status)) IN ('out_for_delivery', 'out for delivery')";
    } else {
        $whereParts[] = 'LOWER(TRIM(o.order_status)) = :status_filter';
        $params[':status_filter'] = $statusFilter;
    }
}

if ($searchQuery !== '') {
    $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchQuery);
    $like = '%' . $escaped . '%';
    $whereParts[] = '(o.order_number LIKE :q_ref OR o.customer_name LIKE :q_name OR o.customer_email LIKE :q_email OR o.customer_phone LIKE :q_phone)';
    $params[':q_ref'] = $like;
    $params[':q_name'] = $like;
    $params[':q_email'] = $like;
    $params[':q_phone'] = $like;
}

$sql = 'SELECT
            o.order_id,
            o.order_number,
            o.customer_name,
            o.customer_email,
            o.customer_phone,
            o.city_municipality,
            o.province,
            o.payment_method,
            o.payment_status,
            o.order_status,
            o.total_amount,
            o.created_at,
            COUNT(oi.order_item_id) AS line_count,
            COALESCE(SUM(oi.quantity), 0) AS pair_count
         FROM orders o
         LEFT JOIN order_items oi ON oi.order_id = o.order_id
         WHERE ' . implode(' AND ', $whereParts) . '
         GROUP BY
            o.order_id, o.order_number, o.customer_name, o.customer_email,
            o.customer_phone, o.city_municipality, o.province, o.payment_method,
            o.payment_status, o.order_status, o.total_amount, o.created_at
         ORDER BY o.created_at DESC, o.order_id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$flashMessages = getFlashMessages();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Orders Management &mdash; <?php echo e($brandName); ?></title>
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
      max-width: 1360px;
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

    .ops-panel {
      background-color: #ffffff;
      border: 1px solid #d7ceb9;
      border-radius: 8px;
      padding: 1.35rem 1.5rem;
      box-shadow: 0 3px 12px rgba(22, 45, 32, 0.04);
      margin-bottom: 1.5rem;
    }

    .ops-filter-grid {
      display: grid;
      grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr) auto;
      gap: 0.85rem;
      align-items: end;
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
      padding: 0.75rem 0.65rem;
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

    .ops-badge {
      display: inline-flex;
      align-items: center;
      padding: 0.22rem 0.65rem;
      border-radius: 999px;
      font-size: 0.76rem;
      font-weight: 600;
    }

    .ops-badge--warning {
      background-color: rgba(184, 74, 39, 0.14);
      color: #b84a27;
    }

    .ops-badge--forest {
      background-color: rgba(31, 61, 43, 0.12);
      color: #1f3d2b;
    }

    .ops-badge--success {
      background-color: rgba(24, 106, 59, 0.14);
      color: #185a35;
    }

    .ops-badge--danger {
      background-color: rgba(168, 44, 44, 0.14);
      color: #9e2626;
    }

    @media (max-width: 820px) {
      body.ops-shell {
        grid-template-columns: 1fr;
      }

      .ops-rail {
        position: static;
        height: auto;
      }

      .ops-filter-grid {
        grid-template-columns: 1fr;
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
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/dashboard.php" class="btn btn--outline btn--sm" style="color: #e8dcc4; border-color: rgba(232,220,196,0.35);">
          Overview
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
        <p class="ops-topbar__kicker">Fulfillment &amp; Dispatch</p>
        <h2 class="ops-topbar__title">Customer Orders</h2>
      </div>
      <a href="<?php echo e(APP_BASE_URL); ?>/admin/dashboard.php" class="btn btn--outline btn--sm">&larr; Operations Overview</a>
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

    <section class="ops-panel" aria-label="Search and filter orders">
      <form action="<?php echo e(APP_BASE_URL); ?>/admin/orders.php" method="get" class="ops-filter-grid">
        <div>
          <label for="ord-q" class="form-label">Search Reference, Customer, Email, or Phone</label>
          <input
            type="search"
            id="ord-q"
            name="q"
            class="form-control"
            value="<?php echo e($searchQuery); ?>"
            placeholder="e.g. ORD-2026..., customer name, email..."
          >
        </div>

        <div>
          <label for="ord-status" class="form-label">Order Status</label>
          <select id="ord-status" name="status" class="form-control">
            <option value="all" <?php echo $statusFilter === 'all' ? 'selected' : ''; ?>>All Statuses</option>
            <?php foreach (ADMIN_ORDER_STATUSES as $stKey => $stLabel): ?>
              <option value="<?php echo e($stKey); ?>" <?php echo $statusFilter === $stKey ? 'selected' : ''; ?>>
                <?php echo e($stLabel); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div style="display: flex; gap: 0.45rem;">
          <button type="submit" class="btn btn--primary btn--sm">Search</button>
          <a href="<?php echo e(APP_BASE_URL); ?>/admin/orders.php" class="btn btn--outline btn--sm">Reset</a>
        </div>
      </form>
    </section>

    <section class="ops-panel" aria-label="Orders table">
      <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
        <strong><?php echo count($orders); ?> order record(s)</strong>
        <span class="form-hint">Click Details to inspect line items, status history, and update fulfillment</span>
      </div>

      <?php if ($orders === []): ?>
        <p class="form-hint">No orders matched your current filter.</p>
      <?php else: ?>
        <div class="ops-table-wrap">
          <table class="ops-table">
            <thead>
              <tr>
                <th>Order Ref</th>
                <th>Customer</th>
                <th>Destination</th>
                <th>Pairs</th>
                <th>Total</th>
                <th>Payment</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($orders as $ord): ?>
                <?php
                  $oid = (int) $ord['order_id'];
                  $stKey = normalizeAdminOrderKey((string) ($ord['order_status'] ?? 'pending'));
                  $stLabel = ADMIN_ORDER_STATUSES[$stKey] ?? ucfirst($stKey);
                  $badgeCls = adminOrderBadgeClass($stKey);
                  $paymentLabel = strtolower((string) ($ord['payment_method'] ?? 'cod')) === 'cod'
                      ? 'COD (' . ucfirst((string) ($ord['payment_status'] ?? 'pending')) . ')'
                      : strtoupper((string) ($ord['payment_method'] ?? 'cod'));
                  $destText = trim((string) ($ord['city_municipality'] ?? '') . ', ' . (string) ($ord['province'] ?? ''), ', ');
                ?>
                <tr>
                  <td>
                    <strong><?php echo e((string) $ord['order_number']); ?></strong><br>
                    <span class="form-hint"><?php echo !empty($ord['created_at']) ? e(date('M d, Y h:i A', strtotime((string) $ord['created_at']))) : ''; ?></span>
                  </td>
                  <td>
                    <strong><?php echo e((string) $ord['customer_name']); ?></strong><br>
                    <span class="form-hint"><?php echo e((string) $ord['customer_email']); ?></span>
                  </td>
                  <td><?php echo e($destText !== '' ? $destText : '—'); ?></td>
                  <td><?php echo (int) ($ord['pair_count'] ?? 0); ?></td>
                  <td><strong><?php echo e(formatMoney($ord['total_amount'] ?? 0)); ?></strong></td>
                  <td><span class="form-hint"><?php echo e($paymentLabel); ?></span></td>
                  <td><span class="ops-badge <?php echo e($badgeCls); ?>"><?php echo e($stLabel); ?></span></td>
                  <td>
                    <a href="<?php echo e(APP_BASE_URL); ?>/admin/order-details.php?id=<?php echo $oid; ?>" class="btn btn--outline btn--sm">
                      Details &amp; Status
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  </main>
</body>
</html>