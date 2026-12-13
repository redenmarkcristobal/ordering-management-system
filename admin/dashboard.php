<?php
/**
 * Ordering-Management-System — Administrator Retail Operations Overview
 * File: admin/dashboard.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

requireAdmin('/admin/login.php');

$pdo = getDBConnection();
$adminUser = currentUser();
$brandName = defined('APP_NAME') ? APP_NAME : 'ANY STEP ANY STYLE';
$csrfToken = getCsrfToken();

const ADMIN_LOW_STOCK_THRESHOLD = 5;

/* --------------------------------------------------------------------------
   1. Aggregate Order & Revenue Metrics from MySQL
   -------------------------------------------------------------------------- */
$orderMetricsStmt = $pdo->query(
    "SELECT
        COALESCE(SUM(CASE WHEN LOWER(order_status) NOT IN ('cancelled', 'rejected') THEN total_amount ELSE 0 END), 0) AS total_sales,
        COUNT(*) AS total_orders,
        COALESCE(SUM(CASE WHEN LOWER(order_status) = 'pending' THEN 1 ELSE 0 END), 0) AS pending_orders,
        COALESCE(SUM(CASE WHEN LOWER(order_status) IN ('confirmed', 'processing', 'packed', 'shipped', 'out_for_delivery', 'out for delivery') THEN 1 ELSE 0 END), 0) AS processing_orders,
        COALESCE(SUM(CASE WHEN LOWER(order_status) = 'delivered' THEN 1 ELSE 0 END), 0) AS delivered_orders,
        COALESCE(SUM(CASE WHEN LOWER(order_status) IN ('cancelled', 'rejected') THEN 1 ELSE 0 END), 0) AS closed_orders
     FROM orders"
);
$orderMetrics = $orderMetricsStmt->fetch() ?: [];

$totalSales       = (float) ($orderMetrics['total_sales'] ?? 0);
$totalOrders      = (int) ($orderMetrics['total_orders'] ?? 0);
$pendingOrders    = (int) ($orderMetrics['pending_orders'] ?? 0);
$processingOrders = (int) ($orderMetrics['processing_orders'] ?? 0);
$deliveredOrders  = (int) ($orderMetrics['delivered_orders'] ?? 0);
$closedOrders     = (int) ($orderMetrics['closed_orders'] ?? 0);

/* --------------------------------------------------------------------------
   2. Aggregate Catalog, Customer & Low-Stock Metrics from MySQL
   -------------------------------------------------------------------------- */
$totalProducts = (int) ($pdo->query(
    "SELECT COUNT(*) FROM products WHERE status <> 'archived'"
)->fetchColumn() ?: 0);

$totalCustomers = (int) ($pdo->query(
    "SELECT COUNT(*) FROM users WHERE LOWER(role) = 'customer'"
)->fetchColumn() ?: 0);

$lowStockCountStmt = $pdo->prepare(
    'SELECT COUNT(*)
     FROM product_variants pv
     INNER JOIN products p ON p.product_id = pv.product_id
     WHERE pv.is_active = 1
       AND p.status = :status
       AND pv.stock_qty <= :threshold'
);
$lowStockCountStmt->execute([
    ':status'    => 'active',
    ':threshold' => ADMIN_LOW_STOCK_THRESHOLD,
]);
$lowStockProductsCount = (int) ($lowStockCountStmt->fetchColumn() ?: 0);

/* --------------------------------------------------------------------------
   3. 7-Day Daily Sales Series for Charting
   -------------------------------------------------------------------------- */
$dailyMap = [];
for ($i = 6; $i >= 0; $i--) {
    $dateKey = date('Y-m-d', strtotime("-{$i} days"));
    $dailyMap[$dateKey] = [
        'date'        => $dateKey,
        'label'       => date('M d', strtotime($dateKey)),
        'revenue'     => 0.0,
        'order_count' => 0,
    ];
}

$salesSeriesStmt = $pdo->query(
    "SELECT
        DATE(created_at) AS order_date,
        COALESCE(SUM(CASE WHEN LOWER(order_status) NOT IN ('cancelled', 'rejected') THEN total_amount ELSE 0 END), 0) AS daily_revenue,
        COUNT(*) AS daily_orders
     FROM orders
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
     GROUP BY DATE(created_at)
     ORDER BY order_date ASC"
);
foreach ($salesSeriesStmt->fetchAll() as $dayRow) {
    $dKey = (string) ($dayRow['order_date'] ?? '');
    if (isset($dailyMap[$dKey])) {
        $dailyMap[$dKey]['revenue'] = (float) ($dayRow['daily_revenue'] ?? 0);
        $dailyMap[$dKey]['order_count'] = (int) ($dayRow['daily_orders'] ?? 0);
    }
}

$dailySeries = array_values($dailyMap);
$maxDailyRevenue = 0.0;
foreach ($dailySeries as $point) {
    if ($point['revenue'] > $maxDailyRevenue) {
        $maxDailyRevenue = $point['revenue'];
    }
}
$chartScaleMax = $maxDailyRevenue > 0 ? $maxDailyRevenue : 1.0;

/* --------------------------------------------------------------------------
   4. Recent Transactions (Latest 8 Orders)
   -------------------------------------------------------------------------- */
$recentOrdersStmt = $pdo->query(
    'SELECT
        o.order_id,
        o.order_number,
        o.customer_name,
        o.customer_email,
        o.payment_method,
        o.order_status,
        o.total_amount,
        o.created_at,
        COALESCE(SUM(oi.quantity), 0) AS total_pairs
     FROM orders o
     LEFT JOIN order_items oi ON oi.order_id = o.order_id
     GROUP BY
        o.order_id, o.order_number, o.customer_name, o.customer_email,
        o.payment_method, o.order_status, o.total_amount, o.created_at
     ORDER BY o.created_at DESC, o.order_id DESC
     LIMIT 8'
);
$recentOrders = $recentOrdersStmt->fetchAll();

/* --------------------------------------------------------------------------
   5. Low-Stock & Out-of-Stock Inventory Alerts
   -------------------------------------------------------------------------- */
$alertsStmt = $pdo->prepare(
    'SELECT
        pv.variant_id,
        pv.product_id,
        pv.size_label,
        pv.color_name,
        pv.stock_qty,
        pv.variant_sku AS sku,
        p.name AS product_name
     FROM product_variants pv
     INNER JOIN products p ON p.product_id = pv.product_id
     WHERE pv.is_active = 1
       AND p.status = :status
       AND pv.stock_qty <= :threshold
     ORDER BY pv.stock_qty ASC, p.name ASC
     LIMIT 8'
);
$alertsStmt->execute([
    ':status'    => 'active',
    ':threshold' => ADMIN_LOW_STOCK_THRESHOLD,
]);
$inventoryAlerts = $alertsStmt->fetchAll();

function adminStatusBadge(?string $status): array
{
    $clean = strtolower(trim((string) ($status ?: 'pending')));
    return match ($clean) {
        'pending'          => ['label' => 'Pending', 'cls' => 'ops-badge--warning'],
        'confirmed'        => ['label' => 'Confirmed', 'cls' => 'ops-badge--forest'],
        'processing'       => ['label' => 'Processing', 'cls' => 'ops-badge--forest'],
        'packed'           => ['label' => 'Packed', 'cls' => 'ops-badge--forest'],
        'shipped'          => ['label' => 'Shipped', 'cls' => 'ops-badge--forest'],
        'out_for_delivery',
        'out for delivery' => ['label' => 'Out for Delivery', 'cls' => 'ops-badge--forest'],
        'delivered'        => ['label' => 'Delivered', 'cls' => 'ops-badge--success'],
        'cancelled'        => ['label' => 'Cancelled', 'cls' => 'ops-badge--danger'],
        'rejected'         => ['label' => 'Rejected', 'cls' => 'ops-badge--danger'],
        default            => ['label' => ucfirst($clean), 'cls' => 'ops-badge--forest'],
    };
}

$flashMessages = getFlashMessages();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Operations Overview &mdash; <?php echo e($brandName); ?></title>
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
      transition: background-color 0.2s ease, color 0.2s ease;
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

    .ops-rail__user {
      margin: 0 0 0.75rem;
      color: rgba(232, 220, 196, 0.8);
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
      margin-bottom: 1.75rem;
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

    .ops-kpi-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 1rem;
      margin-bottom: 1.75rem;
    }

    .ops-kpi {
      background-color: #ffffff;
      border: 1px solid #d7ceb9;
      border-radius: 8px;
      padding: 1.15rem 1.25rem;
      box-shadow: 0 3px 12px rgba(22, 45, 32, 0.04);
    }

    .ops-kpi--featured {
      background: linear-gradient(145deg, #162d20 0%, #1f3d2b 100%);
      color: #f6efe2;
      border-color: #162d20;
    }

    .ops-kpi__label {
      font-size: 0.78rem;
      text-transform: uppercase;
      letter-spacing: 0.07em;
      color: #56635b;
      margin: 0 0 0.45rem;
      font-weight: 600;
    }

    .ops-kpi--featured .ops-kpi__label {
      color: rgba(232, 220, 196, 0.78);
    }

    .ops-kpi__value {
      font-family: 'Ledger', Georgia, serif;
      font-size: 1.75rem;
      line-height: 1.15;
      color: #162d20;
      margin: 0 0 0.3rem;
    }

    .ops-kpi--featured .ops-kpi__value {
      color: #ffffff;
    }

    .ops-kpi__note {
      font-size: 0.82rem;
      color: #5c6860;
      margin: 0;
    }

    .ops-kpi--featured .ops-kpi__note {
      color: rgba(232, 220, 196, 0.82);
    }

    .ops-split-grid {
      display: grid;
      grid-template-columns: minmax(0, 1.45fr) minmax(0, 1fr);
      gap: 1.5rem;
      margin-bottom: 1.75rem;
    }

    .ops-panel {
      background-color: #ffffff;
      border: 1px solid #d7ceb9;
      border-radius: 8px;
      padding: 1.35rem 1.5rem;
      box-shadow: 0 3px 12px rgba(22, 45, 32, 0.04);
    }

    .ops-panel__head {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 0.75rem;
      margin-bottom: 1.15rem;
      padding-bottom: 0.75rem;
      border-bottom: 1px solid #e7decb;
    }

    .ops-panel__title {
      font-family: 'Ledger', Georgia, serif;
      font-size: 1.2rem;
      color: #162d20;
      margin: 0;
    }

    .ops-chart-bars {
      display: grid;
      grid-template-columns: repeat(7, minmax(0, 1fr));
      gap: 0.65rem;
      align-items: end;
      height: 190px;
      padding-top: 1rem;
    }

    .ops-bar-col {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 0.4rem;
      height: 100%;
      justify-content: flex-end;
    }

    .ops-bar-col__val {
      font-size: 0.72rem;
      color: #4f5c54;
      font-weight: 600;
    }

    .ops-bar-col__fill {
      width: 100%;
      max-width: 42px;
      min-height: 6px;
      border-radius: 5px 5px 0 0;
      background: linear-gradient(180deg, #1f3d2b 0%, #335c43 100%);
      transition: height 0.35s ease;
    }

    .ops-bar-col__label {
      font-size: 0.76rem;
      color: #4f5c54;
    }

    .ops-mix-list {
      display: flex;
      flex-direction: column;
      gap: 0.85rem;
    }

    .ops-mix-row__top {
      display: flex;
      justify-content: space-between;
      font-size: 0.88rem;
      margin-bottom: 0.3rem;
    }

    .ops-mix-track {
      height: 8px;
      border-radius: 999px;
      background-color: #ece4d2;
      overflow: hidden;
    }

    .ops-mix-fill {
      height: 100%;
      border-radius: 999px;
      background-color: #1f3d2b;
    }

    .ops-mix-fill--terracotta {
      background-color: #b84a27;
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

    .ops-alert-list {
      list-style: none;
      margin: 0;
      padding: 0;
      display: flex;
      flex-direction: column;
      gap: 0.65rem;
    }

    .ops-alert-item {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 0.75rem;
      padding: 0.7rem 0.85rem;
      border-radius: 6px;
      border: 1px solid #e5d8c3;
      background-color: #fbf8f1;
      font-size: 0.86rem;
    }

    @media (max-width: 1080px) {
      .ops-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }

      .ops-split-grid {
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

    @media (max-width: 520px) {
      .ops-kpi-grid {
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
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/dashboard.php" class="is-active">Overview</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/products.php">Products</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/inventory.php">Inventory</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/orders.php">Orders</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/customers.php">Customers</a>
      </nav>
    </div>

    <div class="ops-rail__footer">
      <p class="ops-rail__user">
        Signed in as <strong><?php echo e((string) ($adminUser['full_name'] ?? 'Administrator')); ?></strong>
      </p>
      <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
        <a href="<?php echo e(APP_BASE_URL); ?>/index.php" class="btn btn--outline btn--sm" style="color: #e8dcc4; border-color: rgba(232,220,196,0.35);">
          Storefront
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
        <p class="ops-topbar__kicker">Executive Retail Ledger</p>
        <h2 class="ops-topbar__title">Operations Overview</h2>
      </div>
      <div style="display: flex; gap: 0.6rem; flex-wrap: wrap;">
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/product-add.php" class="btn btn--primary btn--sm">+ Add Sneaker</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/orders.php" class="btn btn--outline btn--sm">Manage Orders</a>
      </div>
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

    <!-- 8 Live Database KPIs -->
    <section class="ops-kpi-grid" aria-label="Key store metrics">
      <article class="ops-kpi ops-kpi--featured">
        <p class="ops-kpi__label">Total Sales</p>
        <p class="ops-kpi__value"><?php echo e(formatMoney($totalSales)); ?></p>
        <p class="ops-kpi__note">Active &amp; fulfilled order revenue</p>
      </article>

      <article class="ops-kpi">
        <p class="ops-kpi__label">Total Orders</p>
        <p class="ops-kpi__value"><?php echo number_format($totalOrders); ?></p>
        <p class="ops-kpi__note"><?php echo number_format($closedOrders); ?> cancelled / rejected</p>
      </article>

      <article class="ops-kpi">
        <p class="ops-kpi__label">Pending Orders</p>
        <p class="ops-kpi__value"><?php echo number_format($pendingOrders); ?></p>
        <p class="ops-kpi__note">Awaiting confirmation</p>
      </article>

      <article class="ops-kpi">
        <p class="ops-kpi__label">Processing Orders</p>
        <p class="ops-kpi__value"><?php echo number_format($processingOrders); ?></p>
        <p class="ops-kpi__note">Confirmed through Out for Delivery</p>
      </article>

      <article class="ops-kpi">
        <p class="ops-kpi__label">Delivered Orders</p>
        <p class="ops-kpi__value"><?php echo number_format($deliveredOrders); ?></p>
        <p class="ops-kpi__note">Completed deliveries</p>
      </article>

      <article class="ops-kpi">
        <p class="ops-kpi__label">Total Products</p>
        <p class="ops-kpi__value"><?php echo number_format($totalProducts); ?></p>
        <p class="ops-kpi__note">Non-archived catalog sneakers</p>
      </article>

      <article class="ops-kpi">
        <p class="ops-kpi__label">Total Customers</p>
        <p class="ops-kpi__value"><?php echo number_format($totalCustomers); ?></p>
        <p class="ops-kpi__note">Registered customer accounts</p>
      </article>

      <article class="ops-kpi">
        <p class="ops-kpi__label">Low-Stock Products</p>
        <p class="ops-kpi__value" style="color: <?php echo $lowStockProductsCount > 0 ? '#b84a27' : '#162d20'; ?>;">
          <?php echo number_format($lowStockProductsCount); ?>
        </p>
        <p class="ops-kpi__note">Variants at or below <?php echo ADMIN_LOW_STOCK_THRESHOLD; ?> pairs</p>
      </article>
    </section>

    <!-- Sales Chart + Order Pipeline Breakdown -->
    <section class="ops-split-grid" aria-label="Sales performance and order pipeline">
      <article class="ops-panel">
        <div class="ops-panel__head">
          <h3 class="ops-panel__title">7-Day Sales Trajectory</h3>
          <span class="form-hint">Daily revenue from MySQL orders</span>
        </div>

        <div class="ops-chart-bars" role="img" aria-label="7-day daily revenue bar chart">
          <?php foreach ($dailySeries as $point): ?>
            <?php
              $pct = $point['revenue'] > 0
                  ? max(10, (int) round(($point['revenue'] / $chartScaleMax) * 100))
                  : 4;
            ?>
            <div class="ops-bar-col" title="<?php echo e($point['label'] . ': ' . formatMoney($point['revenue']) . ' (' . $point['order_count'] . ' orders)'); ?>">
              <span class="ops-bar-col__val">
                <?php echo $point['revenue'] > 0 ? e(formatMoney($point['revenue'])) : '&mdash;'; ?>
              </span>
              <div class="ops-bar-col__fill" style="height: <?php echo $pct; ?>%;"></div>
              <span class="ops-bar-col__label"><?php echo e($point['label']); ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </article>

      <article class="ops-panel">
        <div class="ops-panel__head">
          <h3 class="ops-panel__title">Order Fulfillment Mix</h3>
          <span class="form-hint"><?php echo number_format($totalOrders); ?> total</span>
        </div>

        <?php
          $safeTotal = max(1, $totalOrders);
          $mixRows = [
              ['label' => 'Pending Review', 'count' => $pendingOrders, 'terracotta' => true],
              ['label' => 'Active Processing & Transit', 'count' => $processingOrders, 'terracotta' => false],
              ['label' => 'Delivered', 'count' => $deliveredOrders, 'terracotta' => false],
              ['label' => 'Cancelled / Rejected', 'count' => $closedOrders, 'terracotta' => true],
          ];
        ?>
        <div class="ops-mix-list">
          <?php foreach ($mixRows as $mix): ?>
            <?php $widthPct = (int) round(($mix['count'] / $safeTotal) * 100); ?>
            <div>
              <div class="ops-mix-row__top">
                <span><?php echo e($mix['label']); ?></span>
                <strong><?php echo number_format($mix['count']); ?> (<?php echo $widthPct; ?>%)</strong>
              </div>
              <div class="ops-mix-track">
                <div
                  class="ops-mix-fill <?php echo $mix['terracotta'] ? 'ops-mix-fill--terracotta' : ''; ?>"
                  style="width: <?php echo $widthPct; ?>%;"
                ></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </article>
    </section>

    <!-- Recent Transactions + Inventory Alerts -->
    <section class="ops-split-grid" aria-label="Recent transactions and inventory alerts">
      <article class="ops-panel">
        <div class="ops-panel__head">
          <h3 class="ops-panel__title">Recent Transactions</h3>
          <a href="<?php echo e(APP_BASE_URL); ?>/admin/orders.php" class="editorial-link">All Orders &rarr;</a>
        </div>

        <?php if ($recentOrders === []): ?>
          <p class="form-hint">No customer orders recorded in the database yet.</p>
        <?php else: ?>
          <div class="ops-table-wrap">
            <table class="ops-table">
              <thead>
                <tr>
                  <th>Reference</th>
                  <th>Customer</th>
                  <th>Pairs</th>
                  <th>Total</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($recentOrders as $ord): ?>
                  <?php
                    $badge = adminStatusBadge((string) ($ord['order_status'] ?? 'pending'));
                    $oid = (int) $ord['order_id'];
                  ?>
                  <tr>
                    <td>
                      <a href="<?php echo e(APP_BASE_URL); ?>/admin/order-details.php?id=<?php echo $oid; ?>" style="font-weight: 600; color: #162d20;">
                        <?php echo e((string) $ord['order_number']); ?>
                      </a>
                      <br><span class="form-hint"><?php echo !empty($ord['created_at']) ? e(date('M d, Y', strtotime((string) $ord['created_at']))) : ''; ?></span>
                    </td>
                    <td>
                      <?php echo e((string) $ord['customer_name']); ?><br>
                      <span class="form-hint"><?php echo e((string) $ord['customer_email']); ?></span>
                    </td>
                    <td><?php echo (int) ($ord['total_pairs'] ?? 0); ?></td>
                    <td><strong><?php echo e(formatMoney($ord['total_amount'] ?? 0)); ?></strong></td>
                    <td><span class="ops-badge <?php echo e($badge['cls']); ?>"><?php echo e($badge['label']); ?></span></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </article>

      <article class="ops-panel">
        <div class="ops-panel__head">
          <h3 class="ops-panel__title">Inventory Alerts</h3>
          <a href="<?php echo e(APP_BASE_URL); ?>/admin/inventory.php" class="editorial-link">Stock Ledger &rarr;</a>
        </div>

        <?php if ($inventoryAlerts === []): ?>
          <p class="form-hint">All active sneaker variants are stocked above <?php echo ADMIN_LOW_STOCK_THRESHOLD; ?> pairs.</p>
        <?php else: ?>
          <ul class="ops-alert-list">
            <?php foreach ($inventoryAlerts as $alertItem): ?>
              <?php
                $qty = (int) ($alertItem['stock_qty'] ?? 0);
                $pid = (int) ($alertItem['product_id'] ?? 0);
              ?>
              <li class="ops-alert-item">
                <div>
                  <strong><?php echo e((string) $alertItem['product_name']); ?></strong><br>
                  <span class="form-hint">
                    Size: <?php echo e((string) ($alertItem['size_label'] ?? 'Standard')); ?> &middot;
                    Color: <?php echo e((string) ($alertItem['color_name'] ?? 'Default')); ?>
                  </span>
                </div>
                <div style="text-align: right;">
                  <span class="ops-badge <?php echo $qty <= 0 ? 'ops-badge--danger' : 'ops-badge--warning'; ?>">
                    <?php echo $qty <= 0 ? 'Out of Stock' : $qty . ' left'; ?>
                  </span>
                  <br>
                  <a href="<?php echo e(APP_BASE_URL); ?>/admin/product-edit.php?id=<?php echo $pid; ?>" class="form-hint" style="text-decoration: underline;">
                    Restock
                  </a>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </article>
    </section>
  </main>
</body>
</html>
