<?php
/**
 * Ordering-Management-System — Administrator Variant Inventory & Stock Logs
 * File: admin/inventory.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

requireAdmin('/admin/login.php');

$pdo = getDBConnection();
$adminUser = currentUser();
$brandName = defined('APP_NAME') ? APP_NAME : 'ANY STEP ANY STYLE';
$csrfToken = getCsrfToken();

const INVENTORY_LOW_STOCK_LIMIT = 5;

/* --------------------------------------------------------------------------
   2. Handle Inline Variant Stock Adjustment (PDO Transaction + Row Lock)
   -------------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = (string) ($_POST['csrf_token'] ?? '');
    $variantId = parsePositiveInt($_POST['variant_id'] ?? null);
    $rawNewQty = trim((string) ($_POST['new_stock_qty'] ?? ''));
    $note = trim((string) ($_POST['adjustment_note'] ?? ''));

    if (!verifyCsrfToken($submittedCsrf)) {
        setFlashMessage('error', 'Invalid security token. Please refresh and try again.');
        redirectTo('/admin/inventory.php');
    }

    $parsedQty = filter_var($rawNewQty, FILTER_VALIDATE_INT);
    if ($variantId === null || $parsedQty === false || (int) $parsedQty < 0) {
        setFlashMessage('error', 'Please enter a valid non-negative stock quantity.');
        redirectTo('/admin/inventory.php');
    }

    $targetQty = (int) $parsedQty;
    $adminId = isset($adminUser['user_id']) ? parsePositiveInt($adminUser['user_id']) : null;

    try {
        $pdo->beginTransaction();

        $lockStmt = $pdo->prepare(
            'SELECT pv.variant_id, pv.product_id, pv.size_label, pv.color_name, pv.stock_qty, p.name AS product_name
             FROM product_variants pv
             INNER JOIN products p ON p.product_id = pv.product_id
             WHERE pv.variant_id = :variant_id
             FOR UPDATE'
        );
        $lockStmt->execute([':variant_id' => $variantId]);
        $variantRow = $lockStmt->fetch();

        if (!is_array($variantRow)) {
            $pdo->rollBack();
            setFlashMessage('error', 'Variant record not found.');
            redirectTo('/admin/inventory.php');
        }

        $prevQty = (int) ($variantRow['stock_qty'] ?? 0);
        $prodId = (int) ($variantRow['product_id'] ?? 0);
        $delta = $targetQty - $prevQty;

        $updateStmt = $pdo->prepare(
            'UPDATE product_variants
             SET stock_qty = :new_qty
             WHERE variant_id = :variant_id'
        );
        $updateStmt->execute([
            ':new_qty'     => $targetQty,
            ':variant_id'  => $variantId,
        ]);

        $movementType = $delta > 0 ? 'restock' : 'manual_adjustment';
        $logStmt = $pdo->prepare(
            'INSERT INTO inventory_logs (
                variant_id,
                changed_by_user_id,
                movement_type,
                quantity_delta,
                stock_after,
                reference_note
             ) VALUES (
                :variant_id,
                :changed_by_user_id,
                :movement_type,
                :quantity_delta,
                :stock_after,
                :reference_note
             )'
        );
        $logStmt->execute([
            ':variant_id'         => $variantId,
            ':changed_by_user_id' => $adminId,
            ':movement_type'      => $movementType,
            ':quantity_delta'     => $delta,
            ':stock_after'        => $targetQty,
            ':reference_note'     => $note !== '' ? mb_substr($note, 0, 255) : 'Admin inventory adjustment',
        ]);

        $pdo->commit();

        setFlashMessage(
            'success',
            'Updated stock for ' . (string) $variantRow['product_name'] .
            ' (' . (string) $variantRow['size_label'] . ' / ' . (string) $variantRow['color_name'] . ') from ' .
            $prevQty . ' to ' . $targetQty . ' pair(s).'
        );
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[Admin Inventory Update Error] ' . $e->getMessage());
        setFlashMessage('error', 'Failed to update variant stock.');
    }

    redirectTo('/admin/inventory.php');
}

/* --------------------------------------------------------------------------
   3. Load Variation-Level Inventory with Filters
   -------------------------------------------------------------------------- */
$filterMode = strtolower(trim((string) ($_GET['filter'] ?? 'all')));
if (!in_array($filterMode, ['all', 'low', 'out'], true)) {
    $filterMode = 'all';
}

$searchQ = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($searchQ) > 100) {
    $searchQ = mb_substr($searchQ, 0, 100);
}

$where = ['p.status <> \'archived\''];
$params = [];

if ($filterMode === 'low') {
    $where[] = 'pv.stock_qty > 0 AND pv.stock_qty <= :low_limit';
    $params[':low_limit'] = INVENTORY_LOW_STOCK_LIMIT;
} elseif ($filterMode === 'out') {
    $where[] = 'pv.stock_qty <= 0';
}

if ($searchQ !== '') {
    $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchQ);
    $like = '%' . $escaped . '%';
    $where[] = '(p.name LIKE :q_prod OR pv.size_label LIKE :q_size OR pv.color_name LIKE :q_color OR pv.variant_sku LIKE :q_sku)';
    $params[':q_prod'] = $like;
    $params[':q_size'] = $like;
    $params[':q_color'] = $like;
    $params[':q_sku'] = $like;
}

$invSql = 'SELECT
            pv.variant_id,
            pv.product_id,
            pv.size_label,
            pv.color_name,
            pv.color_hex,
            pv.stock_qty,
            pv.price_override,
            pv.variant_sku AS sku,
            pv.is_active,
            p.name AS product_name,
            p.base_price,
            p.status AS product_status,
            c.name AS category_name
         FROM product_variants pv
         INNER JOIN products p ON p.product_id = pv.product_id
         LEFT JOIN categories c ON c.category_id = p.category_id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY pv.stock_qty ASC, p.name ASC, pv.variant_id ASC';

$invStmt = $pdo->prepare($invSql);
$invStmt->execute($params);
$variantRows = $invStmt->fetchAll();

/* --------------------------------------------------------------------------
   4. Load Inventory Audit Logs + Recent Order Stock Movements
   -------------------------------------------------------------------------- */
$logsStmt = $pdo->query(
    'SELECT
        il.log_id,
        il.variant_id,
        pv.product_id,
        il.movement_type AS change_type,
        GREATEST(0, CAST(il.stock_after AS SIGNED) - il.quantity_delta) AS previous_qty,
        il.stock_after AS new_qty,
        il.quantity_delta AS delta_qty,
        il.reference_note AS note,
        il.created_at,
        p.name AS product_name,
        pv.size_label,
        pv.color_name,
        u.full_name AS admin_name
     FROM inventory_logs il
     INNER JOIN product_variants pv ON pv.variant_id = il.variant_id
     INNER JOIN products p ON p.product_id = pv.product_id
     LEFT JOIN users u ON u.user_id = il.changed_by_user_id
     ORDER BY il.created_at DESC, il.log_id DESC
     LIMIT 20'
);
$inventoryLogs = $logsStmt->fetchAll();

$orderMovementsStmt = $pdo->query(
    "SELECT
        oi.order_item_id,
        oi.product_name,
        oi.size_label,
        oi.color_name,
        oi.quantity,
        o.order_number,
        o.order_status,
        o.created_at
     FROM order_items oi
     INNER JOIN orders o ON o.order_id = oi.order_id
     WHERE LOWER(o.order_status) NOT IN ('cancelled', 'rejected')
     ORDER BY o.created_at DESC, oi.order_item_id DESC
     LIMIT 12"
);
$orderMovements = $orderMovementsStmt->fetchAll();

$flashMessages = getFlashMessages();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Inventory &amp; Stock Logs &mdash; <?php echo e($brandName); ?></title>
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

    .ops-filter-row {
      display: grid;
      grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr) auto;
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

    .ops-adjust-form {
      display: flex;
      gap: 0.35rem;
      align-items: center;
      flex-wrap: wrap;
    }

    .ops-adjust-form input[type="number"] {
      width: 72px;
      padding: 0.35rem 0.45rem;
      border: 1px solid #c7bca6;
      border-radius: 5px;
    }

    .ops-adjust-form input[type="text"] {
      width: 135px;
      padding: 0.35rem 0.5rem;
      border: 1px solid #c7bca6;
      border-radius: 5px;
      font-size: 0.82rem;
    }

    .ops-logs-grid {
      display: grid;
      grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr);
      gap: 1.5rem;
    }

    @media (max-width: 1020px) {
      .ops-logs-grid {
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

      .ops-filter-row {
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
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/inventory.php" class="is-active">Inventory</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/orders.php">Orders</a>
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
        <p class="ops-topbar__kicker">Variant Stock Control</p>
        <h2 class="ops-topbar__title">Inventory &amp; Stock Logs</h2>
      </div>
      <div style="display: flex; gap: 0.45rem; flex-wrap: wrap;">
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/inventory.php?filter=all" class="btn btn--outline btn--sm">All Variants</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/inventory.php?filter=low" class="btn btn--outline btn--sm">Low Stock (&le; <?php echo INVENTORY_LOW_STOCK_LIMIT; ?>)</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/inventory.php?filter=out" class="btn btn--outline btn--sm">Out of Stock</a>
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

    <!-- Search & Alert Filter -->
    <section class="ops-panel" aria-label="Search variant inventory">
      <form action="<?php echo e(APP_BASE_URL); ?>/admin/inventory.php" method="get" class="ops-filter-row">
        <div>
          <label for="inv-q" class="form-label">Search Sneaker, Size, Color, or SKU</label>
          <input
            type="search"
            id="inv-q"
            name="q"
            class="form-control"
            value="<?php echo e($searchQ); ?>"
            placeholder="e.g. Runner, US 10, Forest, SKU..."
          >
        </div>

        <div>
          <label for="inv-filter" class="form-label">Stock Alert Level</label>
          <select id="inv-filter" name="filter" class="form-control">
            <option value="all" <?php echo $filterMode === 'all' ? 'selected' : ''; ?>>All Variants</option>
            <option value="low" <?php echo $filterMode === 'low' ? 'selected' : ''; ?>>Low Stock (1–<?php echo INVENTORY_LOW_STOCK_LIMIT; ?> pairs)</option>
            <option value="out" <?php echo $filterMode === 'out' ? 'selected' : ''; ?>>Out of Stock (0 pairs)</option>
          </select>
        </div>

        <div style="display: flex; gap: 0.45rem;">
          <button type="submit" class="btn btn--primary btn--sm">Apply</button>
          <a href="<?php echo e(APP_BASE_URL); ?>/admin/inventory.php" class="btn btn--outline btn--sm">Reset</a>
        </div>
      </form>
    </section>

    <!-- Variation-Level Stock Table -->
    <section class="ops-panel" aria-label="Variation-level stock levels">
      <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
        <strong><?php echo count($variantRows); ?> variant row(s)</strong>
        <span class="form-hint">Low-stock alert threshold: &le; <?php echo INVENTORY_LOW_STOCK_LIMIT; ?> pairs</span>
      </div>

      <?php if ($variantRows === []): ?>
        <p class="form-hint">No sneaker variants matched your filter.</p>
      <?php else: ?>
        <div class="ops-table-wrap">
          <table class="ops-table">
            <thead>
              <tr>
                <th>Sneaker</th>
                <th>Size &amp; Color</th>
                <th>SKU</th>
                <th>Stock</th>
                <th>Alert</th>
                <th>Adjust Stock</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($variantRows as $row): ?>
                <?php
                  $vid = (int) $row['variant_id'];
                  $stockQty = (int) ($row['stock_qty'] ?? 0);
                  $isOut = $stockQty <= 0;
                  $isLow = !$isOut && $stockQty <= INVENTORY_LOW_STOCK_LIMIT;
                ?>
                <tr>
                  <td>
                    <a href="<?php echo e(APP_BASE_URL); ?>/admin/product-edit.php?id=<?php echo (int) $row['product_id']; ?>" style="font-weight: 600; color: #162d20;">
                      <?php echo e((string) $row['product_name']); ?>
                    </a>
                    <br><span class="form-hint"><?php echo e((string) ($row['category_name'] ?? 'Catalog')); ?></span>
                  </td>
                  <td>
                    <strong><?php echo e((string) $row['size_label']); ?></strong> &middot;
                    <?php echo e((string) $row['color_name']); ?>
                  </td>
                  <td><span class="form-hint"><?php echo e((string) ($row['sku'] ?: '—')); ?></span></td>
                  <td><strong><?php echo $stockQty; ?></strong> pairs</td>
                  <td>
                    <?php if ($isOut): ?>
                      <span class="ops-badge ops-badge--danger">Out of Stock</span>
                    <?php elseif ($isLow): ?>
                      <span class="ops-badge ops-badge--warning">Low Stock</span>
                    <?php else: ?>
                      <span class="ops-badge ops-badge--forest">Healthy</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <form action="<?php echo e(APP_BASE_URL); ?>/admin/inventory.php" method="post" class="ops-adjust-form">
                      <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                      <input type="hidden" name="variant_id" value="<?php echo $vid; ?>">
                      <input
                        type="number"
                        name="new_stock_qty"
                        min="0"
                        value="<?php echo $stockQty; ?>"
                        aria-label="New stock quantity for <?php echo e((string) $row['product_name']); ?>"
                        required
                      >
                      <input
                        type="text"
                        name="adjustment_note"
                        placeholder="Reason / note"
                        aria-label="Adjustment note"
                      >
                      <button type="submit" class="btn btn--primary btn--sm">Save</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <!-- Inventory Audit Logs + Order Stock Deductions -->
    <section class="ops-logs-grid" aria-label="Inventory logs and order stock movements">
      <article class="ops-panel" style="margin-bottom: 0;">
        <h3 style="font-family: 'Ledger', Georgia, serif; color: #162d20; margin: 0 0 1rem;">
          Admin Stock Adjustment Logs
        </h3>

        <?php if ($inventoryLogs === []): ?>
          <p class="form-hint">No manual stock adjustments logged yet.</p>
        <?php else: ?>
          <div class="ops-table-wrap">
            <table class="ops-table">
              <thead>
                <tr>
                  <th>Sneaker / Variant</th>
                  <th>Change</th>
                  <th>Note</th>
                  <th>Date</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($inventoryLogs as $log): ?>
                  <?php $delta = (int) ($log['delta_qty'] ?? 0); ?>
                  <tr>
                    <td>
                      <strong><?php echo e((string) $log['product_name']); ?></strong><br>
                      <span class="form-hint">
                        <?php echo e((string) ($log['size_label'] ?? '—')); ?> / <?php echo e((string) ($log['color_name'] ?? '—')); ?>
                      </span>
                    </td>
                    <td>
                      <?php echo (int) $log['previous_qty']; ?> &rarr; <strong><?php echo (int) $log['new_qty']; ?></strong>
                      <span class="form-hint">(<?php echo $delta >= 0 ? '+' . $delta : (string) $delta; ?>)</span>
                    </td>
                    <td>
                      <?php echo e((string) ($log['note'] ?? '')); ?>
                      <?php if (!empty($log['admin_name'])): ?>
                        <br><span class="form-hint">by <?php echo e((string) $log['admin_name']); ?></span>
                      <?php endif; ?>
                    </td>
                    <td><span class="form-hint"><?php echo !empty($log['created_at']) ? e(date('M d, Y H:i', strtotime((string) $log['created_at']))) : ''; ?></span></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </article>

      <article class="ops-panel" style="margin-bottom: 0;">
        <h3 style="font-family: 'Ledger', Georgia, serif; color: #162d20; margin: 0 0 1rem;">
          Recent Order Allocations
        </h3>

        <?php if ($orderMovements === []): ?>
          <p class="form-hint">No active customer order deductions recorded yet.</p>
        <?php else: ?>
          <div class="ops-table-wrap">
            <table class="ops-table">
              <thead>
                <tr>
                  <th>Order</th>
                  <th>Sneaker Variant</th>
                  <th>Qty</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($orderMovements as $mv): ?>
                  <tr>
                    <td>
                      <strong><?php echo e((string) $mv['order_number']); ?></strong><br>
                      <span class="form-hint"><?php echo e(ucfirst((string) ($mv['order_status'] ?? 'pending'))); ?></span>
                    </td>
                    <td>
                      <?php echo e((string) $mv['product_name']); ?><br>
                      <span class="form-hint">
                        Size: <?php echo e((string) ($mv['size_label'] ?? 'Standard')); ?> &middot;
                        Color: <?php echo e((string) ($mv['color_name'] ?? 'Default')); ?>
                      </span>
                    </td>
                    <td><strong>-<?php echo (int) ($mv['quantity'] ?? 1); ?></strong></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </article>
    </section>
  </main>
</body>
</html>
