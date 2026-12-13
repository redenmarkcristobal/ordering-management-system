<?php
/**
 * Ordering-Management-System — Administrator Reports & Analytics
 * File: admin/reports.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

requireAdmin('/admin/login.php');

$pdo = getDBConnection();
$adminUser = currentUser();
$brandName = defined('APP_NAME') ? APP_NAME : 'ANY STEP ANY STYLE';
$csrfToken = getCsrfToken();

const REPORT_LOW_STOCK_THRESHOLD = 5;

const REPORT_STATUS_ORDER = [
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

function normalizeReportStatusKey(?string $raw): string
{
    $clean = strtolower(trim((string) ($raw ?: 'pending')));
    if ($clean === 'out for delivery') {
        return 'out_for_delivery';
    }
    return array_key_exists($clean, REPORT_STATUS_ORDER) ? $clean : 'pending';
}

/* --------------------------------------------------------------------------
   1. Parse & Validate Date Range Filter (YYYY-MM-DD)
   -------------------------------------------------------------------------- */
$defaultStart = date('Y-m-d', strtotime('-29 days'));
$defaultEnd   = date('Y-m-d');

$rawStart = trim((string) ($_GET['start_date'] ?? $defaultStart));
$rawEnd   = trim((string) ($_GET['end_date'] ?? $defaultEnd));

$startDt = DateTimeImmutable::createFromFormat('Y-m-d', $rawStart);
$endDt   = DateTimeImmutable::createFromFormat('Y-m-d', $rawEnd);

$startDate = ($startDt && $startDt->format('Y-m-d') === $rawStart) ? $rawStart : $defaultStart;
$endDate   = ($endDt && $endDt->format('Y-m-d') === $rawEnd) ? $rawEnd : $defaultEnd;

if ($startDate > $endDate) {
    $tmp = $startDate;
    $startDate = $endDate;
    $endDate = $tmp;
}

$rangeStartDt = $startDate . ' 00:00:00';
$rangeEndDt   = $endDate . ' 23:59:59';

/* --------------------------------------------------------------------------
   2. Total Sales & Valid Order Count in Date Range
   -------------------------------------------------------------------------- */
$totalSalesStmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN LOWER(TRIM(order_status)) NOT IN ('cancelled', 'rejected') THEN total_amount ELSE 0 END), 0) AS net_sales,
        COUNT(*) AS total_orders_in_range,
        COALESCE(SUM(CASE WHEN LOWER(TRIM(order_status)) NOT IN ('cancelled', 'rejected') THEN 1 ELSE 0 END), 0) AS valid_orders_count
     FROM orders
     WHERE created_at BETWEEN :start_dt AND :end_dt"
);
$totalSalesStmt->execute([
    ':start_dt' => $rangeStartDt,
    ':end_dt'   => $rangeEndDt,
]);
$summaryRow = $totalSalesStmt->fetch() ?: [];

$netSales         = (float) ($summaryRow['net_sales'] ?? 0);
$ordersInRange    = (int) ($summaryRow['total_orders_in_range'] ?? 0);
$validOrdersCount = (int) ($summaryRow['valid_orders_count'] ?? 0);
$avgOrderValue    = $validOrdersCount > 0 ? round($netSales / $validOrdersCount, 2) : 0.0;

/* --------------------------------------------------------------------------
   3. Daily Sales Query (Excludes Cancelled & Rejected)
   -------------------------------------------------------------------------- */
$dailyStmt = $pdo->prepare(
    "SELECT
        DATE(created_at) AS sale_day,
        COUNT(*) AS order_count,
        COALESCE(SUM(total_amount), 0) AS daily_revenue
     FROM orders
     WHERE created_at BETWEEN :start_dt AND :end_dt
       AND LOWER(TRIM(order_status)) NOT IN ('cancelled', 'rejected')
     GROUP BY DATE(created_at)
     ORDER BY sale_day ASC"
);
$dailyStmt->execute([
    ':start_dt' => $rangeStartDt,
    ':end_dt'   => $rangeEndDt,
]);
$dailySalesRows = $dailyStmt->fetchAll();

$maxDailyRev = 0.0;
foreach ($dailySalesRows as $dRow) {
    $rev = (float) ($dRow['daily_revenue'] ?? 0);
    if ($rev > $maxDailyRev) {
        $maxDailyRev = $rev;
    }
}
$dailyScaleMax = $maxDailyRev > 0 ? $maxDailyRev : 1.0;

/* --------------------------------------------------------------------------
   4. Monthly Sales Query (Excludes Cancelled & Rejected)
   -------------------------------------------------------------------------- */
$monthlyStmt = $pdo->prepare(
    "SELECT
        DATE_FORMAT(created_at, '%Y-%m') AS month_key,
        DATE_FORMAT(created_at, '%b %Y') AS month_label,
        COUNT(*) AS order_count,
        COALESCE(SUM(total_amount), 0) AS monthly_revenue
     FROM orders
     WHERE created_at BETWEEN :start_dt AND :end_dt
       AND LOWER(TRIM(order_status)) NOT IN ('cancelled', 'rejected')
     GROUP BY DATE_FORMAT(created_at, '%Y-%m'), DATE_FORMAT(created_at, '%b %Y')
     ORDER BY month_key ASC"
);
$monthlyStmt->execute([
    ':start_dt' => $rangeStartDt,
    ':end_dt'   => $rangeEndDt,
]);
$monthlySalesRows = $monthlyStmt->fetchAll();

$maxMonthlyRev = 0.0;
foreach ($monthlySalesRows as $mRow) {
    $mRev = (float) ($mRow['monthly_revenue'] ?? 0);
    if ($mRev > $maxMonthlyRev) {
        $maxMonthlyRev = $mRev;
    }
}
$monthlyScaleMax = $maxMonthlyRev > 0 ? $maxMonthlyRev : 1.0;

/* --------------------------------------------------------------------------
   5. Best-Selling Shoes Query (Filtered by Order Date & Non-Closed Orders)
   -------------------------------------------------------------------------- */
$bestShoesStmt = $pdo->prepare(
    "SELECT
        oi.product_id,
        oi.product_name,
        COALESCE(SUM(oi.quantity), 0) AS pairs_sold,
        COALESCE(SUM(oi.line_total), 0) AS shoe_revenue
     FROM order_items oi
     INNER JOIN orders o ON o.order_id = oi.order_id
     WHERE o.created_at BETWEEN :start_dt AND :end_dt
       AND LOWER(TRIM(o.order_status)) NOT IN ('cancelled', 'rejected')
     GROUP BY oi.product_id, oi.product_name
     ORDER BY pairs_sold DESC, shoe_revenue DESC
     LIMIT 10"
);
$bestShoesStmt->execute([
    ':start_dt' => $rangeStartDt,
    ':end_dt'   => $rangeEndDt,
]);
$bestSellingShoes = $bestShoesStmt->fetchAll();

$maxShoePairs = 0;
foreach ($bestSellingShoes as $sRow) {
    $pSold = (int) ($sRow['pairs_sold'] ?? 0);
    if ($pSold > $maxShoePairs) {
        $maxShoePairs = $pSold;
    }
}
$shoeScaleMax = max(1, $maxShoePairs);

/* --------------------------------------------------------------------------
   6. Most Ordered Sizes Query (Filtered by Order Date & Non-Closed Orders)
   -------------------------------------------------------------------------- */
$sizesStmt = $pdo->prepare(
    "SELECT
        COALESCE(NULLIF(TRIM(oi.size_label), ''), 'Standard') AS size_label,
        COALESCE(SUM(oi.quantity), 0) AS pairs_ordered,
        COUNT(DISTINCT oi.order_id) AS orders_count,
        COALESCE(SUM(oi.line_total), 0) AS size_revenue
     FROM order_items oi
     INNER JOIN orders o ON o.order_id = oi.order_id
     WHERE o.created_at BETWEEN :start_dt AND :end_dt
       AND LOWER(TRIM(o.order_status)) NOT IN ('cancelled', 'rejected')
     GROUP BY COALESCE(NULLIF(TRIM(oi.size_label), ''), 'Standard')
     ORDER BY pairs_ordered DESC, size_label ASC"
);
$sizesStmt->execute([
    ':start_dt' => $rangeStartDt,
    ':end_dt'   => $rangeEndDt,
]);
$mostOrderedSizes = $sizesStmt->fetchAll();

$maxSizePairs = 0;
foreach ($mostOrderedSizes as $szRow) {
    $szPairs = (int) ($szRow['pairs_ordered'] ?? 0);
    if ($szPairs > $maxSizePairs) {
        $maxSizePairs = $szPairs;
    }
}
$sizeScaleMax = max(1, $maxSizePairs);

/* --------------------------------------------------------------------------
   7. Inventory Report Query (Current Variant Stock & Valuation)
   -------------------------------------------------------------------------- */
$invReportStmt = $pdo->prepare(
    "SELECT
        pv.variant_id,
        pv.product_id,
        pv.size_label,
        pv.color_name,
        pv.stock_qty,
        COALESCE(NULLIF(pv.price_override, 0), p.base_price) AS effective_price,
        p.name AS product_name,
        p.status AS product_status
     FROM product_variants pv
     INNER JOIN products p ON p.product_id = pv.product_id
     WHERE p.status <> 'archived'
     ORDER BY pv.stock_qty ASC, p.name ASC, pv.variant_id ASC"
);
$invReportStmt->execute();
$inventoryReportRows = $invReportStmt->fetchAll();

$totalInventoryPairs = 0;
$totalInventoryValue = 0.0;
$lowOrOutCount = 0;
foreach ($inventoryReportRows as $ivRow) {
    $qty = max(0, (int) ($ivRow['stock_qty'] ?? 0));
    $effPrice = (float) ($ivRow['effective_price'] ?? 0);
    $totalInventoryPairs += $qty;
    $totalInventoryValue = round($totalInventoryValue + ($qty * $effPrice), 2);
    if ($qty <= REPORT_LOW_STOCK_THRESHOLD) {
        $lowOrOutCount++;
    }
}

/* --------------------------------------------------------------------------
   8. Order Status Report Query (Filtered by Order Date Range)
   -------------------------------------------------------------------------- */
$statusBuckets = [];
foreach (REPORT_STATUS_ORDER as $stKey => $stLabel) {
    $statusBuckets[$stKey] = [
        'key'          => $stKey,
        'label'        => $stLabel,
        'order_count'  => 0,
        'status_total' => 0.0,
    ];
}

$statusStmt = $pdo->prepare(
    'SELECT
        LOWER(TRIM(order_status)) AS raw_status,
        COUNT(*) AS order_count,
        COALESCE(SUM(total_amount), 0) AS status_total
     FROM orders
     WHERE created_at BETWEEN :start_dt AND :end_dt
     GROUP BY LOWER(TRIM(order_status))'
);
$statusStmt->execute([
    ':start_dt' => $rangeStartDt,
    ':end_dt'   => $rangeEndDt,
]);

foreach ($statusStmt->fetchAll() as $stRow) {
    $normKey = normalizeReportStatusKey((string) ($stRow['raw_status'] ?? 'pending'));
    if (isset($statusBuckets[$normKey])) {
        $statusBuckets[$normKey]['order_count'] += (int) ($stRow['order_count'] ?? 0);
        $statusBuckets[$normKey]['status_total'] = round(
            $statusBuckets[$normKey]['status_total'] + (float) ($stRow['status_total'] ?? 0),
            2
        );
    }
}

$flashMessages = getFlashMessages();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reports &amp; Analytics &mdash; <?php echo e($brandName); ?></title>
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
      max-width: 1380px;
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

    .ops-panel__heading {
      font-family: 'Ledger', Georgia, serif;
      font-size: 1.18rem;
      color: #162d20;
      margin: 0 0 1rem;
      padding-bottom: 0.55rem;
      border-bottom: 1px solid #e7decb;
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 0.5rem;
    }

    .date-filter-form {
      display: grid;
      grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto;
      gap: 0.85rem;
      align-items: end;
    }

    .report-kpis {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 1rem;
      margin-bottom: 1.5rem;
    }

    .report-kpi {
      background-color: #ffffff;
      border: 1px solid #d7ceb9;
      border-radius: 8px;
      padding: 1.1rem 1.25rem;
    }

    .report-kpi--primary {
      background: linear-gradient(145deg, #162d20 0%, #1f3d2b 100%);
      color: #f7f2e7;
      border-color: #162d20;
    }

    .report-kpi__label {
      font-size: 0.74rem;
      text-transform: uppercase;
      letter-spacing: 0.07em;
      color: #56635b;
      margin: 0 0 0.35rem;
      font-weight: 600;
    }

    .report-kpi--primary .report-kpi__label {
      color: rgba(232, 220, 196, 0.8);
    }

    .report-kpi__val {
      font-family: 'Ledger', Georgia, serif;
      font-size: 1.65rem;
      color: #162d20;
      margin: 0;
    }

    .report-kpi--primary .report-kpi__val {
      color: #ffffff;
    }

    .report-grid-2 {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 1.5rem;
      margin-bottom: 1.5rem;
    }

    .bar-chart-list {
      display: flex;
      flex-direction: column;
      gap: 0.7rem;
    }

    .bar-row__meta {
      display: flex;
      justify-content: space-between;
      font-size: 0.85rem;
      margin-bottom: 0.25rem;
    }

    .bar-row__track {
      height: 9px;
      border-radius: 999px;
      background-color: #ece4d2;
      overflow: hidden;
    }

    .bar-row__fill {
      height: 100%;
      border-radius: 999px;
      background-color: #1f3d2b;
    }

    .bar-row__fill--accent {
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

    .ops-badge {
      display: inline-flex;
      align-items: center;
      padding: 0.2rem 0.6rem;
      border-radius: 999px;
      font-size: 0.75rem;
      font-weight: 600;
    }

    .ops-badge--forest {
      background-color: rgba(31, 61, 43, 0.12);
      color: #1f3d2b;
    }

    .ops-badge--warning {
      background-color: rgba(184, 74, 39, 0.14);
      color: #b84a27;
    }

    .ops-badge--danger {
      background-color: rgba(168, 44, 44, 0.14);
      color: #9e2626;
    }

    @media (max-width: 1060px) {
      .report-kpis {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }

      .report-grid-2 {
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

      .date-filter-form {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 520px) {
      .report-kpis {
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
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/orders.php">Orders</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/customers.php">Customers</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/reports.php" class="is-active">Reports</a>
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
        <p class="ops-topbar__kicker">Business Intelligence &amp; SQL Reports</p>
        <h2 class="ops-topbar__title">Reports &amp; Analytics</h2>
      </div>
      <span class="form-hint">Window: <strong><?php echo e($startDate); ?></strong> to <strong><?php echo e($endDate); ?></strong></span>
    </header>

    <?php foreach ($flashMessages as $flash): ?>
      <div class="alert alert--info" role="status" style="margin-bottom: 1rem;">
        <?php echo e((string) ($flash['message'] ?? '')); ?>
      </div>
    <?php endforeach; ?>

    <!-- Date-Range Filter -->
    <section class="ops-panel" aria-label="Date range filter">
      <form action="<?php echo e(APP_BASE_URL); ?>/admin/reports.php" method="get" class="date-filter-form">
        <div>
          <label for="report-start" class="form-label">Start Date</label>
          <input type="date" id="report-start" name="start_date" class="form-control" value="<?php echo e($startDate); ?>" required>
        </div>

        <div>
          <label for="report-end" class="form-label">End Date</label>
          <input type="date" id="report-end" name="end_date" class="form-control" value="<?php echo e($endDate); ?>" required>
        </div>

        <div style="display: flex; gap: 0.45rem; flex-wrap: wrap;">
          <button type="submit" class="btn btn--primary btn--sm">Run Report</button>
          <a
            href="<?php echo e(APP_BASE_URL); ?>/admin/reports.php?start_date=<?php echo urlencode(date('Y-m-d', strtotime('-6 days'))); ?>&amp;end_date=<?php echo urlencode(date('Y-m-d')); ?>"
            class="btn btn--outline btn--sm"
          >7D</a>
          <a
            href="<?php echo e(APP_BASE_URL); ?>/admin/reports.php?start_date=<?php echo urlencode(date('Y-m-d', strtotime('-29 days'))); ?>&amp;end_date=<?php echo urlencode(date('Y-m-d')); ?>"
            class="btn btn--outline btn--sm"
          >30D</a>
        </div>
      </form>
    </section>

    <!-- Summary KPIs -->
    <section class="report-kpis" aria-label="Summary report metrics">
      <article class="report-kpi report-kpi--primary">
        <p class="report-kpi__label">Total Sales (Range)</p>
        <p class="report-kpi__val"><?php echo e(formatMoney($netSales)); ?></p>
      </article>

      <article class="report-kpi">
        <p class="report-kpi__label">Active Orders in Range</p>
        <p class="report-kpi__val"><?php echo number_format($validOrdersCount); ?> <span class="form-hint">/ <?php echo number_format($ordersInRange); ?> total</span></p>
      </article>

      <article class="report-kpi">
        <p class="report-kpi__label">Avg. Order Value</p>
        <p class="report-kpi__val"><?php echo e(formatMoney($avgOrderValue)); ?></p>
      </article>

      <article class="report-kpi">
        <p class="report-kpi__label">Inventory Valuation</p>
        <p class="report-kpi__val"><?php echo e(formatMoney($totalInventoryValue)); ?> <span class="form-hint">(<?php echo number_format($totalInventoryPairs); ?> pairs)</span></p>
      </article>
    </section>

    <!-- Daily Sales & Monthly Sales Charts + Tables -->
    <section class="report-grid-2" aria-label="Daily and monthly sales">
      <article class="ops-panel">
        <h3 class="ops-panel__heading">
          <span>Daily Sales</span>
          <span class="form-hint"><?php echo count($dailySalesRows); ?> active day(s)</span>
        </h3>

        <?php if ($dailySalesRows === []): ?>
          <p class="form-hint">No non-cancelled orders in this date range.</p>
        <?php else: ?>
          <div class="bar-chart-list" style="margin-bottom: 1rem;">
            <?php foreach ($dailySalesRows as $dRow): ?>
              <?php
                $dRev = (float) ($dRow['daily_revenue'] ?? 0);
                $dPct = (int) round(($dRev / $dailyScaleMax) * 100);
              ?>
              <div>
                <div class="bar-row__meta">
                  <span><strong><?php echo e((string) $dRow['sale_day']); ?></strong> (<?php echo (int) $dRow['order_count']; ?> orders)</span>
                  <strong><?php echo e(formatMoney($dRev)); ?></strong>
                </div>
                <div class="bar-row__track">
                  <div class="bar-row__fill" style="width: <?php echo $dPct; ?>%;"></div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </article>

      <article class="ops-panel">
        <h3 class="ops-panel__heading">
          <span>Monthly Sales</span>
          <span class="form-hint"><?php echo count($monthlySalesRows); ?> month(s)</span>
        </h3>

        <?php if ($monthlySalesRows === []): ?>
          <p class="form-hint">No monthly revenue recorded in this date range.</p>
        <?php else: ?>
          <div class="bar-chart-list" style="margin-bottom: 1rem;">
            <?php foreach ($monthlySalesRows as $mRow): ?>
              <?php
                $mRev = (float) ($mRow['monthly_revenue'] ?? 0);
                $mPct = (int) round(($mRev / $monthlyScaleMax) * 100);
              ?>
              <div>
                <div class="bar-row__meta">
                  <span><strong><?php echo e((string) $mRow['month_label']); ?></strong> (<?php echo (int) $mRow['order_count']; ?> orders)</span>
                  <strong><?php echo e(formatMoney($mRev)); ?></strong>
                </div>
                <div class="bar-row__track">
                  <div class="bar-row__fill bar-row__fill--accent" style="width: <?php echo $mPct; ?>%;"></div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </article>
    </section>

    <!-- Best-Selling Shoes & Most Ordered Sizes -->
    <section class="report-grid-2" aria-label="Best-selling shoes and most ordered sizes">
      <article class="ops-panel">
        <h3 class="ops-panel__heading">
          <span>Best-Selling Shoes</span>
          <span class="form-hint">Ranked by pairs sold</span>
        </h3>

        <?php if ($bestSellingShoes === []): ?>
          <p class="form-hint">No shoe sales in this date range.</p>
        <?php else: ?>
          <div class="bar-chart-list" style="margin-bottom: 1rem;">
            <?php foreach ($bestSellingShoes as $sRow): ?>
              <?php
                $sPairs = (int) ($sRow['pairs_sold'] ?? 0);
                $sPct = (int) round(($sPairs / $shoeScaleMax) * 100);
              ?>
              <div>
                <div class="bar-row__meta">
                  <span><strong><?php echo e((string) $sRow['product_name']); ?></strong></span>
                  <span><strong><?php echo $sPairs; ?></strong> pairs &middot; <?php echo e(formatMoney($sRow['shoe_revenue'] ?? 0)); ?></span>
                </div>
                <div class="bar-row__track">
                  <div class="bar-row__fill" style="width: <?php echo $sPct; ?>%;"></div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </article>

      <article class="ops-panel">
        <h3 class="ops-panel__heading">
          <span>Most Ordered Sizes</span>
          <span class="form-hint">Size demand distribution</span>
        </h3>

        <?php if ($mostOrderedSizes === []): ?>
          <p class="form-hint">No size demand recorded in this date range.</p>
        <?php else: ?>
          <div class="bar-chart-list" style="margin-bottom: 1rem;">
            <?php foreach ($mostOrderedSizes as $szRow): ?>
              <?php
                $szPairs = (int) ($szRow['pairs_ordered'] ?? 0);
                $szPct = (int) round(($szPairs / $sizeScaleMax) * 100);
              ?>
              <div>
                <div class="bar-row__meta">
                  <span><strong><?php echo e((string) $szRow['size_label']); ?></strong> (<?php echo (int) $szRow['orders_count']; ?> orders)</span>
                  <span><strong><?php echo $szPairs; ?></strong> pairs &middot; <?php echo e(formatMoney($szRow['size_revenue'] ?? 0)); ?></span>
                </div>
                <div class="bar-row__track">
                  <div class="bar-row__fill bar-row__fill--accent" style="width: <?php echo $szPct; ?>%;"></div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </article>
    </section>

    <!-- Order Status Report -->
    <section class="ops-panel" aria-label="Order status report">
      <h3 class="ops-panel__heading">
        <span>Order Status Report</span>
        <span class="form-hint">Within <?php echo e($startDate); ?> to <?php echo e($endDate); ?></span>
      </h3>

      <div class="ops-table-wrap">
        <table class="ops-table">
          <thead>
            <tr>
              <th>Status</th>
              <th>Orders</th>
              <th>Share of Range Orders</th>
              <th>Gross Amount</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($statusBuckets as $bucket): ?>
              <?php
                $bCount = (int) $bucket['order_count'];
                $sharePct = $ordersInRange > 0 ? round(($bCount / $ordersInRange) * 100, 1) : 0.0;
              ?>
              <tr>
                <td><strong><?php echo e($bucket['label']); ?></strong></td>
                <td><?php echo number_format($bCount); ?></td>
                <td><?php echo number_format($sharePct, 1); ?>%</td>
                <td><strong><?php echo e(formatMoney($bucket['status_total'])); ?></strong></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <!-- Inventory Report -->
    <section class="ops-panel" aria-label="Inventory report">
      <h3 class="ops-panel__heading">
        <span>Inventory Report</span>
        <span class="form-hint"><?php echo $lowOrOutCount; ?> variant(s) at or below <?php echo REPORT_LOW_STOCK_THRESHOLD; ?> pairs</span>
      </h3>

      <?php if ($inventoryReportRows === []): ?>
        <p class="form-hint">No non-archived product variants found.</p>
      <?php else: ?>
        <div class="ops-table-wrap">
          <table class="ops-table">
            <thead>
              <tr>
                <th>Sneaker</th>
                <th>Size &amp; Color</th>
                <th>Stock Qty</th>
                <th>Unit Value</th>
                <th>Stock Valuation</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($inventoryReportRows as $ivRow): ?>
                <?php
                  $qty = max(0, (int) ($ivRow['stock_qty'] ?? 0));
                  $effPrice = (float) ($ivRow['effective_price'] ?? 0);
                  $val = round($qty * $effPrice, 2);
                ?>
                <tr>
                  <td><strong><?php echo e((string) $ivRow['product_name']); ?></strong></td>
                  <td><?php echo e((string) $ivRow['size_label']); ?> &middot; <?php echo e((string) $ivRow['color_name']); ?></td>
                  <td><strong><?php echo $qty; ?></strong></td>
                  <td><?php echo e(formatMoney($effPrice)); ?></td>
                  <td><strong><?php echo e(formatMoney($val)); ?></strong></td>
                  <td>
                    <?php if ($qty <= 0): ?>
                      <span class="ops-badge ops-badge--danger">Out of Stock</span>
                    <?php elseif ($qty <= REPORT_LOW_STOCK_THRESHOLD): ?>
                      <span class="ops-badge ops-badge--warning">Low Stock</span>
                    <?php else: ?>
                      <span class="ops-badge ops-badge--forest">Healthy</span>
                    <?php endif; ?>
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