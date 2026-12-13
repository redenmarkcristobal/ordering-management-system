<?php
/**
 * Ordering-Management-System — Administrator Delete / Archive Sneaker
 * File: admin/product-delete.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

requireAdmin('/admin/login.php');

$pdo = getDBConnection();
$adminUser = currentUser();
$brandName = defined('APP_NAME') ? APP_NAME : 'ANY STEP ANY STYLE';
$csrfToken = getCsrfToken();

$productId = parsePositiveInt($_GET['id'] ?? ($_POST['product_id'] ?? null));
if ($productId === null) {
    setFlashMessage('error', 'Invalid sneaker ID requested.');
    redirectTo('/admin/products.php');
}

$prodStmt = $pdo->prepare(
    'SELECT
        p.product_id,
        p.name,
        p.slug,
        p.sku_prefix,
        p.base_price,
        p.primary_image,
        p.status,
        c.name AS category_name,
        COUNT(pv.variant_id) AS variant_count,
        COALESCE(SUM(CASE WHEN pv.is_active = 1 THEN pv.stock_qty ELSE 0 END), 0) AS total_stock
     FROM products p
     LEFT JOIN categories c ON c.category_id = p.category_id
     LEFT JOIN product_variants pv ON pv.product_id = p.product_id
     WHERE p.product_id = :product_id
     GROUP BY
        p.product_id, p.name, p.slug, p.sku_prefix,
        p.base_price, p.primary_image, p.status, c.name
     LIMIT 1'
);
$prodStmt->execute([':product_id' => $productId]);
$product = $prodStmt->fetch();

if (!is_array($product)) {
    setFlashMessage('error', 'Sneaker record not found.');
    redirectTo('/admin/products.php');
}

$orderRefStmt = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE product_id = :product_id');
$orderRefStmt->execute([':product_id' => $productId]);
$referencedOrderCount = (int) ($orderRefStmt->fetchColumn() ?: 0);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = (string) ($_POST['csrf_token'] ?? '');
    $confirmed = (string) ($_POST['confirm_delete'] ?? '') === '1';

    if (!verifyCsrfToken($submittedCsrf)) {
        $errors['form'] = 'Invalid security token. Please refresh and try again.';
    } elseif (!$confirmed) {
        $errors['form'] = 'Please confirm that you want to remove this sneaker.';
    } else {
        try {
            $pdo->beginTransaction();

            // Re-check order history inside transaction
            $lockOrderItems = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE product_id = :product_id');
            $lockOrderItems->execute([':product_id' => $productId]);
            $orderItemRefs = (int) ($lockOrderItems->fetchColumn() ?: 0);

            if ($orderItemRefs > 0) {
                // Preserve historical customer orders & receipts by archiving rather than hard-deleting
                $archiveProd = $pdo->prepare(
                    "UPDATE products
                     SET status = 'archived', is_featured = 0, is_bestseller = 0
                     WHERE product_id = :product_id"
                );
                $archiveProd->execute([':product_id' => $productId]);

                $disableVars = $pdo->prepare(
                    'UPDATE product_variants
                     SET is_active = 0
                     WHERE product_id = :product_id'
                );
                $disableVars->execute([':product_id' => $productId]);

                $pdo->commit();
                setFlashMessage(
                    'success',
                    'Sneaker "' . (string) $product['name'] . '" is referenced by existing orders and has been archived safely.'
                );
                redirectTo('/admin/products.php');
            } else {
                $delVars = $pdo->prepare('DELETE FROM product_variants WHERE product_id = :product_id');
                $delVars->execute([':product_id' => $productId]);

                $delProd = $pdo->prepare('DELETE FROM products WHERE product_id = :product_id');
                $delProd->execute([':product_id' => $productId]);

                $pdo->commit();
                setFlashMessage(
                    'success',
                    'Sneaker "' . (string) $product['name'] . '" and its variants were permanently deleted.'
                );
                redirectTo('/admin/products.php');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[Admin Product Delete Error] ' . $e->getMessage());
            $errors['form'] = 'Unable to delete or archive this sneaker right now.';
        }
    }
}

function resolveDeleteThumb(?string $path): string
{
    if (is_string($path) && trim($path) !== '') {
        $clean = ltrim(trim($path), '/');
        $disk = APP_ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        if (is_file($disk)) {
            return APP_BASE_URL . '/' . $clean;
        }
    }
    return APP_BASE_URL . '/asset/shoes/shoe-01.jpg';
}

$flashMessages = getFlashMessages();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Delete Sneaker &mdash; <?php echo e($brandName); ?></title>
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
      max-width: 960px;
      width: 100%;
    }

    .ops-panel {
      background-color: #ffffff;
      border: 1px solid #d7ceb9;
      border-radius: 8px;
      padding: 1.5rem;
      box-shadow: 0 3px 12px rgba(22, 45, 32, 0.04);
    }

    .delete-summary {
      display: grid;
      grid-template-columns: 140px minmax(0, 1fr);
      gap: 1.25rem;
      align-items: center;
      padding: 1rem;
      border-radius: 6px;
      background-color: #faf6ed;
      border: 1px solid #e2d8c5;
      margin: 1rem 0 1.25rem;
    }

    .delete-summary img {
      width: 140px;
      aspect-ratio: 4 / 3;
      object-fit: cover;
      border-radius: 6px;
      display: block;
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
      .delete-summary {
        grid-template-columns: 1fr;
      }

      .delete-summary img {
        width: 100%;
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
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/products.php" class="btn btn--outline btn--sm" style="color: #e8dcc4; border-color: rgba(232,220,196,0.35);">
          Back to Catalog
        </a>
        <form action="<?php echo e(APP_BASE_URL); ?>/admin/logout.php" method="post" style="margin: 0;">
          <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
          <button type="submit" class="btn btn--ghost btn--sm" style="color: #f3b5a2;">Sign Out</button>
        </form>
      </div>
    </div>
  </aside>

  <main class="ops-main">
    <section class="ops-panel">
      <p class="ops-rail__eyebrow" style="color: #b84a27;">Catalog Removal</p>
      <h2 style="font-family: 'Ledger', Georgia, serif; color: #162d20; margin: 0 0 0.5rem;">
        <?php echo $referencedOrderCount > 0 ? 'Archive Sneaker Record' : 'Delete Sneaker Record'; ?>
      </h2>
      <p style="margin: 0; color: #4a554e;">
        <?php if ($referencedOrderCount > 0): ?>
          This sneaker appears in <strong><?php echo $referencedOrderCount; ?></strong> existing order line item(s). To protect customer order history and receipts, it will be moved to <strong>Archived</strong> status and its variants disabled.
        <?php else: ?>
          This sneaker has no order history references. Confirming will permanently remove the product and its <strong><?php echo (int) ($product['variant_count'] ?? 0); ?></strong> variant row(s).
        <?php endif; ?>
      </p>

      <?php foreach ($flashMessages as $flash): ?>
        <div class="alert alert--info" role="status" style="margin-top: 1rem;">
          <?php echo e((string) ($flash['message'] ?? '')); ?>
        </div>
      <?php endforeach; ?>

      <?php if (!empty($errors['form'])): ?>
        <div class="alert alert--error" role="alert" style="margin-top: 1rem;">
          <?php echo e($errors['form']); ?>
        </div>
      <?php endif; ?>

      <div class="delete-summary">
        <img src="<?php echo e(resolveDeleteThumb($product['primary_image'] ?? null)); ?>" alt="<?php echo e((string) $product['name']); ?>">
        <div>
          <h3 style="margin: 0 0 0.35rem; font-family: 'Ledger', Georgia, serif; color: #162d20;">
            <?php echo e((string) $product['name']); ?>
          </h3>
          <p style="margin: 0.2rem 0; font-size: 0.9rem;">
            <strong>Category:</strong> <?php echo e((string) ($product['category_name'] ?? 'Uncategorized')); ?> &middot;
            <strong>Base Price:</strong> <?php echo e(formatMoney($product['base_price'] ?? 0)); ?>
          </p>
          <p style="margin: 0.2rem 0; font-size: 0.9rem;">
            <strong>Variants:</strong> <?php echo (int) ($product['variant_count'] ?? 0); ?> &middot;
            <strong>Active Stock:</strong> <?php echo (int) ($product['total_stock'] ?? 0); ?> pairs &middot;
            <strong>Status:</strong> <?php echo e(ucfirst((string) ($product['status'] ?? 'active'))); ?>
          </p>
        </div>
      </div>

      <form action="<?php echo e(APP_BASE_URL); ?>/admin/product-delete.php?id=<?php echo $productId; ?>" method="post">
        <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
        <input type="hidden" name="product_id" value="<?php echo $productId; ?>">
        <input type="hidden" name="confirm_delete" value="1">

        <div style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
          <button type="submit" class="btn btn--primary" style="background-color: #9e2626; border-color: #9e2626;">
            <?php echo $referencedOrderCount > 0 ? 'Confirm Archive' : 'Confirm Permanent Delete'; ?>
          </button>
          <a href="<?php echo e(APP_BASE_URL); ?>/admin/products.php" class="btn btn--outline">Cancel</a>
        </div>
      </form>
    </section>
  </main>
</body>
</html>