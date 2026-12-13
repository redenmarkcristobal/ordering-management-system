<?php
/**
 * Ordering-Management-System — Administrator Product Catalog Index
 * File: admin/products.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

requireAdmin('/admin/login.php');

$pdo = getDBConnection();
$adminUser = currentUser();
$brandName = defined('APP_NAME') ? APP_NAME : 'ANY STEP ANY STYLE';
$csrfToken = getCsrfToken();

/* --------------------------------------------------------------------------
   1. Load Categories & Filter Parameters
   -------------------------------------------------------------------------- */
$categoriesStmt = $pdo->query(
    'SELECT category_id, name, slug
     FROM categories
     ORDER BY sort_order ASC, name ASC'
);
$categories = $categoriesStmt->fetchAll();

$categoryFilter = parsePositiveInt($_GET['category_id'] ?? null);
$statusFilter = strtolower(trim((string) ($_GET['status'] ?? 'all')));
if (!in_array($statusFilter, ['all', 'active', 'draft', 'archived'], true)) {
    $statusFilter = 'all';
}

$searchQuery = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($searchQuery) > 100) {
    $searchQuery = mb_substr($searchQuery, 0, 100);
}

/* --------------------------------------------------------------------------
   2. Build Parameterized Query for Products + Variant Aggregates
   -------------------------------------------------------------------------- */
$whereParts = ['1=1'];
$params = [];

if ($categoryFilter !== null) {
    $whereParts[] = 'p.category_id = :category_id';
    $params[':category_id'] = $categoryFilter;
}

if ($statusFilter !== 'all') {
    $whereParts[] = 'p.status = :status';
    $params[':status'] = $statusFilter;
}

if ($searchQuery !== '') {
    $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchQuery);
    $likeVal = '%' . $escaped . '%';
    $whereParts[] = '(p.name LIKE :q_name OR p.slug LIKE :q_slug OR p.sku_prefix LIKE :q_sku)';
    $params[':q_name'] = $likeVal;
    $params[':q_slug'] = $likeVal;
    $params[':q_sku'] = $likeVal;
}

$whereSql = implode(' AND ', $whereParts);

$sql = "SELECT
            p.product_id,
            p.category_id,
            p.name,
            p.slug,
            p.sku_prefix,
            p.base_price,
            p.primary_image,
            p.status,
            p.is_featured,
            p.is_bestseller,
            p.created_at,
            c.name AS category_name,
            COUNT(pv.variant_id) AS variant_count,
            COALESCE(SUM(CASE WHEN pv.is_active = 1 THEN pv.stock_qty ELSE 0 END), 0) AS total_stock
        FROM products p
        LEFT JOIN categories c ON c.category_id = p.category_id
        LEFT JOIN product_variants pv ON pv.product_id = p.product_id
        WHERE {$whereSql}
        GROUP BY
            p.product_id, p.category_id, p.name, p.slug, p.sku_prefix,
            p.base_price, p.primary_image, p.status, p.is_featured,
            p.is_bestseller, p.created_at, c.name
        ORDER BY p.product_id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

function resolveAdminProductThumb(?string $imagePath): string
{
    if (is_string($imagePath) && trim($imagePath) !== '') {
        $clean = ltrim(trim($imagePath), '/');
        $diskPath = APP_ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        if (is_file($diskPath)) {
            return APP_BASE_URL . '/' . $clean;
        }
    }
    return APP_BASE_URL . '/asset/img/products/sneaker-studio-01.png';
}

$flashMessages = getFlashMessages();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Products Management &mdash; <?php echo e($brandName); ?></title>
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
      grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr) minmax(0, 1fr) auto;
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

    .ops-thumb {
      width: 64px;
      aspect-ratio: 4 / 3;
      object-fit: cover;
      border-radius: 5px;
      border: 1px solid #dfd6c3;
      display: block;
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

    .ops-badge--muted {
      background-color: rgba(92, 104, 96, 0.16);
      color: #46524b;
    }

    .ops-row-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 0.4rem;
    }

    @media (max-width: 960px) {
      .ops-filter-grid {
        grid-template-columns: 1fr 1fr;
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

    @media (max-width: 560px) {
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
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/products.php" class="is-active">Products</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/inventory.php">Inventory</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/orders.php">Orders</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/customers.php">Customers</a>
      </nav>
    </div>

    <div class="ops-rail__footer">
      <p style="margin: 0 0 0.75rem; color: rgba(232, 220, 196, 0.8);">
        Signed in as <strong><?php echo e((string) ($adminUser['full_name'] ?? 'Administrator')); ?></strong>
      </p>
      <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
        <a href="<?php echo e(APP_BASE_URL); ?>/shop.php" class="btn btn--outline btn--sm" style="color: #e8dcc4; border-color: rgba(232,220,196,0.35);">
          View Shop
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
        <p class="ops-topbar__kicker">Catalog &amp; Variants</p>
        <h2 class="ops-topbar__title">Sneaker Products</h2>
      </div>
      <a href="<?php echo e(APP_BASE_URL); ?>/admin/product-add.php" class="btn btn--primary btn--sm">+ Add Sneaker</a>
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

    <section class="ops-panel" aria-label="Filter sneakers">
      <form action="<?php echo e(APP_BASE_URL); ?>/admin/products.php" method="get" class="ops-filter-grid">
        <div>
          <label for="prod-q" class="form-label">Search</label>
          <input
            type="search"
            id="prod-q"
            name="q"
            class="form-control"
            placeholder="Name, slug, or SKU prefix..."
            value="<?php echo e($searchQuery); ?>"
          >
        </div>

        <div>
          <label for="prod-cat" class="form-label">Category</label>
          <select id="prod-cat" name="category_id" class="form-control">
            <option value="">All Categories</option>
            <?php foreach ($categories as $cat): ?>
              <?php $cid = (int) $cat['category_id']; ?>
              <option value="<?php echo $cid; ?>" <?php echo $categoryFilter === $cid ? 'selected' : ''; ?>>
                <?php echo e((string) $cat['name']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label for="prod-status" class="form-label">Status</label>
          <select id="prod-status" name="status" class="form-control">
            <option value="all" <?php echo $statusFilter === 'all' ? 'selected' : ''; ?>>All Statuses</option>
            <option value="active" <?php echo $statusFilter === 'active' ? 'selected' : ''; ?>>Active</option>
            <option value="draft" <?php echo $statusFilter === 'draft' ? 'selected' : ''; ?>>Draft</option>
            <option value="archived" <?php echo $statusFilter === 'archived' ? 'selected' : ''; ?>>Archived</option>
          </select>
        </div>

        <div style="display: flex; gap: 0.45rem;">
          <button type="submit" class="btn btn--primary btn--sm">Filter</button>
          <a href="<?php echo e(APP_BASE_URL); ?>/admin/products.php" class="btn btn--outline btn--sm">Reset</a>
        </div>
      </form>
    </section>

    <section class="ops-panel" aria-label="Product catalog table">
      <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
        <strong><?php echo count($products); ?> sneaker record(s)</strong>
        <span class="form-hint">Live data from products &amp; product_variants</span>
      </div>

      <?php if ($products === []): ?>
        <p class="form-hint">No sneakers matched your filter criteria.</p>
      <?php else: ?>
        <div class="ops-table-wrap">
          <table class="ops-table">
            <thead>
              <tr>
                <th>Image</th>
                <th>Sneaker</th>
                <th>Category</th>
                <th>Base Price</th>
                <th>Variants</th>
                <th>Total Stock</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($products as $prod): ?>
                <?php
                  $pid = (int) $prod['product_id'];
                  $stock = (int) ($prod['total_stock'] ?? 0);
                  $status = strtolower((string) ($prod['status'] ?? 'active'));
                  $statusClass = $status === 'active' ? 'ops-badge--forest' : ($status === 'draft' ? 'ops-badge--warning' : 'ops-badge--muted');
                ?>
                <tr>
                  <td>
                    <img
                      src="<?php echo e(resolveAdminProductThumb($prod['primary_image'] ?? null)); ?>"
                      alt="<?php echo e((string) $prod['name']); ?>"
                      class="ops-thumb"
                    >
                  </td>
                  <td>
                    <strong><?php echo e((string) $prod['name']); ?></strong>
                    <?php if (!empty($prod['sku_prefix'])): ?>
                      <br><span class="form-hint">SKU: <?php echo e((string) $prod['sku_prefix']); ?></span>
                    <?php endif; ?>
                    <?php if ((int) ($prod['is_featured'] ?? 0) === 1 || (int) ($prod['is_bestseller'] ?? 0) === 1): ?>
                      <br>
                      <?php if ((int) ($prod['is_featured'] ?? 0) === 1): ?>
                        <span class="ops-badge ops-badge--forest">Featured</span>
                      <?php endif; ?>
                      <?php if ((int) ($prod['is_bestseller'] ?? 0) === 1): ?>
                        <span class="ops-badge ops-badge--warning">Bestseller</span>
                      <?php endif; ?>
                    <?php endif; ?>
                  </td>
                  <td><?php echo e((string) ($prod['category_name'] ?? 'Uncategorized')); ?></td>
                  <td><strong><?php echo e(formatMoney($prod['base_price'] ?? 0)); ?></strong></td>
                  <td><?php echo (int) ($prod['variant_count'] ?? 0); ?></td>
                  <td>
                    <span class="ops-badge <?php echo $stock <= 0 ? 'ops-badge--warning' : 'ops-badge--forest'; ?>">
                      <?php echo $stock; ?> pairs
                    </span>
                  </td>
                  <td><span class="ops-badge <?php echo e($statusClass); ?>"><?php echo e(ucfirst($status)); ?></span></td>
                  <td>
                    <div class="ops-row-actions">
                      <a href="<?php echo e(APP_BASE_URL); ?>/admin/product-edit.php?id=<?php echo $pid; ?>" class="btn btn--outline btn--sm">
                        Edit
                      </a>
                      <a href="<?php echo e(APP_BASE_URL); ?>/admin/product-delete.php?id=<?php echo $pid; ?>" class="btn btn--ghost btn--sm" style="color: #9e2626;">
                        Delete
                      </a>
                    </div>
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