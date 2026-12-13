<?php
/**
 * Ordering-Management-System — Product Detail & Variant Selection Page
 * File: product.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

initAppSession();

$pdo = getDBConnection();

/* --------------------------------------------------------------------------
   1. Resolve Product Record by ID / Slug from MySQL
   -------------------------------------------------------------------------- */
$productId = parsePositiveInt($_GET['id'] ?? ($_POST['product_id'] ?? null));
$productSlug = strtolower(trim((string) ($_GET['slug'] ?? '')));

$product = null;
if ($productId !== null) {
    $stmt = $pdo->prepare(
        'SELECT
            p.product_id,
            p.category_id,
            p.name,
            p.slug,
            p.sku_prefix,
            p.short_description,
            p.description,
            p.specifications,
            p.base_price,
            p.primary_image,
            p.gallery_images,
            p.status,
            c.name AS category_name,
            c.slug AS category_slug
         FROM products p
         LEFT JOIN categories c ON c.category_id = p.category_id
         WHERE p.product_id = :product_id AND p.status = :status
         LIMIT 1'
    );
    $stmt->execute([
        ':product_id' => $productId,
        ':status'     => 'active',
    ]);
    $row = $stmt->fetch();
    if (is_array($row)) {
        $product = $row;
    }
} elseif ($productSlug !== '') {
    $stmt = $pdo->prepare(
        'SELECT
            p.product_id,
            p.category_id,
            p.name,
            p.slug,
            p.sku_prefix,
            p.short_description,
            p.description,
            p.specifications,
            p.base_price,
            p.primary_image,
            p.gallery_images,
            p.status,
            c.name AS category_name,
            c.slug AS category_slug
         FROM products p
         LEFT JOIN categories c ON c.category_id = p.category_id
         WHERE p.slug = :slug AND p.status = :status
         LIMIT 1'
    );
    $stmt->execute([
        ':slug'   => $productSlug,
        ':status' => 'active',
    ]);
    $row = $stmt->fetch();
    if (is_array($row)) {
        $product = $row;
    }
}

/* --------------------------------------------------------------------------
   2. Image & Specification Helpers
   -------------------------------------------------------------------------- */
function resolveMediaAsset(?string $path, string $fallback = '/asset/img/products/sneaker-studio-01.png'): string
{
    if (is_string($path) && trim($path) !== '') {
        $clean = ltrim(trim($path), '/');
        $diskPath = APP_ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        if (is_file($diskPath)) {
            return APP_BASE_URL . '/' . $clean;
        }
    }
    return APP_BASE_URL . $fallback;
}

function parseGalleryList(mixed $rawGallery, string $primarySrc): array
{
    $images = [$primarySrc];

    if (is_string($rawGallery) && trim($rawGallery) !== '') {
        $decoded = json_decode($rawGallery, true);
        if (is_array($decoded)) {
            foreach ($decoded as $item) {
                if (is_string($item) && trim($item) !== '') {
                    $resolved = resolveMediaAsset($item);
                    if (!in_array($resolved, $images, true)) {
                        $images[] = $resolved;
                    }
                }
            }
        } else {
            foreach (explode(',', $rawGallery) as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $resolved = resolveMediaAsset($part);
                    if (!in_array($resolved, $images, true)) {
                        $images[] = $resolved;
                    }
                }
            }
        }
    }

    return $images;
}

function parseSpecificationsList(mixed $rawSpecs, array $product): array
{
    $specs = [];

    if (is_string($rawSpecs) && trim($rawSpecs) !== '') {
        $decoded = json_decode($rawSpecs, true);
        if (is_array($decoded)) {
            foreach ($decoded as $k => $v) {
                if (is_string($v) && trim($v) !== '') {
                    $label = is_string($k) && trim($k) !== '' ? trim($k) : 'Detail';
                    $specs[$label] = trim($v);
                }
            }
        } else {
            foreach (preg_split('/\r\n|\r|\n|;/', $rawSpecs) ?: [] as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                if (str_contains($line, ':')) {
                    [$label, $val] = explode(':', $line, 2);
                    $specs[trim($label)] = trim($val);
                } else {
                    $specs['Specification'] = $line;
                }
            }
        }
    }

    if (!empty($product['category_name'])) {
        $specs['Collection'] = (string) $product['category_name'];
    }
    if (!empty($product['sku_prefix'])) {
        $specs['Reference Code'] = (string) $product['sku_prefix'];
    }

    return $specs;
}

/* --------------------------------------------------------------------------
   3. Load Active Variants (Sizes & Colors) for Resolved Product
   -------------------------------------------------------------------------- */
$variants = [];
$sizes = [];
$colors = [];
$galleryImages = [];
$specs = [];
$selectedSize = '';
$selectedColor = '';
$selectedQty = 1;
$errors = [];

if ($product !== null) {
    $resolvedProductId = (int) $product['product_id'];

    $varStmt = $pdo->prepare(
        'SELECT variant_id, size_label, color_name, color_hex, stock_qty, price_override, variant_sku AS sku
         FROM product_variants
         WHERE product_id = :product_id AND is_active = 1
         ORDER BY variant_id ASC'
    );
    $varStmt->execute([':product_id' => $resolvedProductId]);
    $variants = $varStmt->fetchAll();

    foreach ($variants as $v) {
        $sz = trim((string) ($v['size_label'] ?? ''));
        $cl = trim((string) ($v['color_name'] ?? ''));
        if ($sz !== '' && !in_array($sz, $sizes, true)) {
            $sizes[] = $sz;
        }
        if ($cl !== '' && !isset($colors[$cl])) {
            $colors[$cl] = [
                'name' => $cl,
                'hex'  => (string) ($v['color_hex'] ?? ''),
            ];
        }
    }

    $primarySrc = resolveMediaAsset($product['primary_image'] ?? null);
    $galleryImages = parseGalleryList($product['gallery_images'] ?? null, $primarySrc);
    $specs = parseSpecificationsList($product['specifications'] ?? null, $product);

    $selectedSize = $sizes[0] ?? 'Standard';
    $selectedColor = $colors !== [] ? (string) array_key_first($colors) : 'Default';

    /* ----------------------------------------------------------------------
       4. Handle Add to Cart / Buy Now POST with Server-Side Stock Validation
       ---------------------------------------------------------------------- */
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $csrfToken = (string) ($_POST['csrf_token'] ?? '');
        $action = strtolower(trim((string) ($_POST['intent'] ?? 'cart')));
        $selectedSize = trim((string) ($_POST['size'] ?? $selectedSize));
        $selectedColor = trim((string) ($_POST['color'] ?? $selectedColor));
        $rawQty = $_POST['quantity'] ?? 1;

        if (!verifyCsrfToken($csrfToken)) {
            $errors['form'] = 'Invalid security token. Please refresh and try again.';
        }

        $parsedQty = filter_var($rawQty, FILTER_VALIDATE_INT);
        if ($parsedQty === false || (int) $parsedQty < 1) {
            $errors['quantity'] = 'Please enter a valid quantity of at least 1.';
            $selectedQty = 1;
        } else {
            $selectedQty = (int) $parsedQty;
        }

        // Match exact variant row in DB when variants exist
        $matchedVariant = null;
        if ($variants !== []) {
            foreach ($variants as $v) {
                $vSize = trim((string) ($v['size_label'] ?? ''));
                $vColor = trim((string) ($v['color_name'] ?? ''));

                $sizeMatches = ($sizes === []) || ($selectedSize !== '' && strcasecmp($vSize, $selectedSize) === 0);
                $colorMatches = ($colors === []) || ($selectedColor !== '' && strcasecmp($vColor, $selectedColor) === 0);

                if ($sizeMatches && $colorMatches) {
                    $matchedVariant = $v;
                    break;
                }
            }

            if ($matchedVariant === null) {
                $errors['variant'] = 'Selected size and color combination is unavailable.';
            }
        }

        // Re-check fresh stock directly inside a transaction so stock cannot race
        if ($errors === []) {
            try {
                $pdo->beginTransaction();

                if ($matchedVariant !== null) {
                    $freshStmt = $pdo->prepare(
                        'SELECT variant_id, size_label, color_name, stock_qty, price_override, variant_sku AS sku
                         FROM product_variants
                         WHERE variant_id = :variant_id AND product_id = :product_id AND is_active = 1
                         FOR UPDATE'
                    );
                    $freshStmt->execute([
                        ':variant_id' => (int) $matchedVariant['variant_id'],
                        ':product_id' => $resolvedProductId,
                    ]);
                    $freshVariant = $freshStmt->fetch();

                    if (!is_array($freshVariant)) {
                        $pdo->rollBack();
                        $errors['variant'] = 'This sneaker variant is no longer active.';
                    } else {
                        $availableStock = (int) $freshVariant['stock_qty'];
                        $variantId = (int) $freshVariant['variant_id'];
                        $cartKey = 'v_' . $variantId;

                        $_SESSION['cart'] = is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : [];
                        $existingQtyInCart = (int) ($_SESSION['cart'][$cartKey]['quantity'] ?? 0);
                        $requestedTotal = $existingQtyInCart + $selectedQty;

                        if ($availableStock <= 0) {
                            $pdo->rollBack();
                            $errors['stock'] = 'Sorry, this selected variant is currently out of stock.';
                        } elseif ($requestedTotal > $availableStock) {
                            $pdo->rollBack();
                            $errors['quantity'] = 'Only ' . $availableStock . ' pair(s) available in stock (' . $existingQtyInCart . ' already in cart).';
                        } else {
                            $unitPrice = ($freshVariant['price_override'] !== null && (float) $freshVariant['price_override'] > 0)
                                ? (float) $freshVariant['price_override']
                                : (float) $product['base_price'];

                            $_SESSION['cart'][$cartKey] = [
                                'product_id' => $resolvedProductId,
                                'variant_id' => $variantId,
                                'name'       => (string) $product['name'],
                                'slug'       => (string) $product['slug'],
                                'size'       => (string) $freshVariant['size_label'],
                                'color'      => (string) $freshVariant['color_name'],
                                'sku'        => (string) ($freshVariant['sku'] ?? ''),
                                'price'      => $unitPrice,
                                'image'      => $primarySrc,
                                'quantity'   => $requestedTotal,
                            ];

                            $pdo->commit();

                            if ($action === 'buy_now') {
                                redirectTo('/checkout.php');
                            }

                            setFlashMessage('success', 'Added ' . $selectedQty . ' pair(s) of ' . (string) $product['name'] . ' to your cart.');
                            redirectTo('/product.php?id=' . $resolvedProductId . '&slug=' . urlencode((string) $product['slug']));
                        }
                    }
                } else {
                    // Product with no variant rows: verify product exists and is active
                    $prodCheck = $pdo->prepare(
                        'SELECT product_id, base_price FROM products WHERE product_id = :id AND status = :status FOR UPDATE'
                    );
                    $prodCheck->execute([
                        ':id'     => $resolvedProductId,
                        ':status' => 'active',
                    ]);
                    $prodRow = $prodCheck->fetch();

                    if (!is_array($prodRow)) {
                        $pdo->rollBack();
                        $errors['form'] = 'Product is no longer available.';
                    } else {
                        $cartKey = 'p_' . $resolvedProductId;
                        $_SESSION['cart'] = is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : [];
                        $existingQtyInCart = (int) ($_SESSION['cart'][$cartKey]['quantity'] ?? 0);

                        $_SESSION['cart'][$cartKey] = [
                            'product_id' => $resolvedProductId,
                            'variant_id' => null,
                            'name'       => (string) $product['name'],
                            'slug'       => (string) $product['slug'],
                            'size'       => $selectedSize,
                            'color'      => $selectedColor,
                            'sku'        => (string) ($product['sku_prefix'] ?? ''),
                            'price'      => (float) $prodRow['base_price'],
                            'image'      => $primarySrc,
                            'quantity'   => $existingQtyInCart + $selectedQty,
                        ];

                        $pdo->commit();

                        if ($action === 'buy_now') {
                            redirectTo('/checkout.php');
                        }

                        setFlashMessage('success', 'Added ' . $selectedQty . ' pair(s) of ' . (string) $product['name'] . ' to your cart.');
                        redirectTo('/product.php?id=' . $resolvedProductId . '&slug=' . urlencode((string) $product['slug']));
                    }
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[Product Cart Error] ' . $e->getMessage());
                $errors['form'] = 'Unable to process your selection right now. Please try again.';
            }
        }
    }
}

$pageTitle = is_array($product) ? (string) $product['name'] : 'Sneaker Not Found';
$pageDescription = is_array($product)
    ? (string) ($product['short_description'] ?: 'Detailed sneaker specifications, sizing, colorways, and live stock.')
    : 'Requested sneaker could not be found.';
$activePage = 'shop';
$bodyClass = 'product-detail-page';

$csrfToken = getCsrfToken();

$pageStylesheets = ['/css/product-modal.css'];
require_once __DIR__ . '/includes/header.php';

// Compute total available stock across variants
$totalAvailableStock = 0;
foreach ($variants as $v) {
    $totalAvailableStock += max(0, (int) ($v['stock_qty'] ?? 0));
}
?>

<style>
  .product-detail-section {
    padding-block: var(--space-8, 2rem) var(--space-12, 3rem);
  }

  .product-breadcrumb {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2, 0.5rem);
    font-size: 0.9rem;
    color: var(--color-ink-muted, #46524b);
    margin-bottom: var(--space-6, 1.5rem);
  }

  .product-breadcrumb a {
    color: var(--color-forest, #1f3d2b);
    text-decoration: none;
  }

  .product-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);
    gap: var(--space-8, 2rem);
    align-items: start;
  }

  .product-gallery__main {
    position: relative;
    border-radius: var(--radius-lg, 12px);
    overflow: hidden;
    border: 1px solid var(--color-border, #d8d0c0);
    background-color: var(--color-surface, #ffffff);
    aspect-ratio: 4 / 3;
    padding: clamp(0.85rem, 2vw, 1.5rem);
    box-shadow: var(--float-rest, 0 4px 16px rgba(31, 61, 43, 0.06));
    transition: transform var(--duration-float, 480ms) var(--ease-editorial, cubic-bezier(0.22, 1, 0.36, 1)),
                box-shadow var(--duration-float, 480ms) var(--ease-editorial, cubic-bezier(0.22, 1, 0.36, 1));
  }

  .product-gallery__main:hover {
    transform: translateY(-5px);
    box-shadow: var(--float-hover, 0 28px 56px rgba(21, 43, 30, 0.12));
  }

  .product-gallery__main img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    object-position: center;
    display: block;
    transition: transform 0.7s cubic-bezier(0.22, 1, 0.36, 1);
  }

  .product-gallery__main:hover img {
    transform: scale(1.04);
  }

  .product-gallery__expand-btn {
    position: absolute;
    right: var(--space-3, 0.75rem);
    bottom: var(--space-3, 0.75rem);
    background-color: rgba(251, 248, 242, 0.92);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
  }

  .product-gallery__thumbs {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(84px, 1fr));
    gap: var(--space-3, 0.75rem);
    margin-top: var(--space-3, 0.75rem);
  }

  .product-info__title {
    font-family: var(--font-display, 'Ledger', Georgia, serif);
    font-size: clamp(1.85rem, 3.5vw, 2.75rem);
    line-height: 1.15;
    color: var(--color-forest, #1f3d2b);
    margin: var(--space-2, 0.5rem) 0 var(--space-3, 0.75rem);
  }

  .product-info__price-row {
    display: flex;
    align-items: center;
    gap: var(--space-4, 1rem);
    margin-bottom: var(--space-4, 1rem);
  }

  .product-info__price {
    font-family: var(--font-display, 'Ledger', Georgia, serif);
    font-size: 1.7rem;
    color: var(--color-forest, #1f3d2b);
  }

  .variant-chips {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2, 0.5rem);
  }

  .variant-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.5rem 0.9rem;
    border: 1px solid var(--color-border, #cfc5b0);
    border-radius: var(--radius-pill, 999px);
    background-color: var(--color-surface, #ffffff);
    color: var(--color-ink, #1c241f);
    cursor: pointer;
    font-family: var(--font-sans, 'Satoshi', sans-serif);
    font-size: 0.9rem;
    font-weight: 500;
    box-shadow: 0 1px 2px rgba(21, 43, 30, 0.05);
  }

  .variant-chip.is-selected {
    border-color: var(--color-forest, #1f3d2b);
    background-color: var(--color-forest, #1f3d2b);
    color: var(--color-cream, #e8dcc4);
    box-shadow: 0 8px 18px rgba(31, 61, 43, 0.2);
    transform: translateY(-2px);
  }

  .color-swatch-dot {
    width: 0.85rem;
    height: 0.85rem;
    border-radius: 50%;
    border: 1px solid rgba(0, 0, 0, 0.25);
    display: inline-block;
  }

  .product-actions-row {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-3, 0.75rem);
    margin-top: var(--space-6, 1.5rem);
  }

  .product-actions-row .btn {
    flex: 1;
    min-width: 150px;
  }

  .product-specs {
    margin-top: var(--space-8, 2rem);
    padding-top: var(--space-6, 1.5rem);
    border-top: 1px solid var(--color-border, #d8d0c0);
  }

  .product-specs__list {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: var(--space-3, 0.75rem);
    margin-top: var(--space-3, 0.75rem);
  }

  .product-spec-item {
    padding: var(--space-3, 0.75rem);
    border: 1px solid var(--color-border, #e5dec9);
    border-radius: var(--radius-md, 8px);
    background-color: var(--color-cream-light, #fbf8f2);
    transition: transform var(--duration-base, 240ms) var(--ease-editorial, cubic-bezier(0.22, 1, 0.36, 1)),
                box-shadow var(--duration-base, 240ms) var(--ease-editorial, cubic-bezier(0.22, 1, 0.36, 1));
  }

  .product-spec-item:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 22px rgba(31, 61, 43, 0.08);
  }

  .product-spec-item__label {
    display: block;
    font-size: 0.78rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--color-ink-muted, #46524b);
  }

  .product-spec-item__value {
    font-weight: 600;
    color: var(--color-ink, #1c241f);
  }

  @media (max-width: 900px) {
    .product-layout {
      grid-template-columns: 1fr;
    }

    .product-specs__list {
      grid-template-columns: 1fr;
    }

    .product-actions-row .btn {
      min-width: 0;
    }
  }

  @media (prefers-reduced-motion: reduce) {
    .product-gallery__main,
    .product-gallery__main:hover,
    .product-gallery__main img,
    .product-gallery__main:hover img,
    .variant-chip,
    .variant-chip.is-selected,
    .product-spec-item,
    .product-spec-item:hover {
      animation: none;
      transition: none;
      transform: none;
    }
  }
</style>

<main id="main-content" class="product-detail-section">
  <div class="container">
    <nav class="product-breadcrumb" aria-label="Breadcrumb">
      <a href="<?php echo e(APP_BASE_URL); ?>/index.php">Home</a>
      <span>/</span>
      <a href="<?php echo e(APP_BASE_URL); ?>/shop.php">Shop</a>
      <?php if (is_array($product)): ?>
        <span>/</span>
        <span><?php echo e((string) $product['name']); ?></span>
      <?php endif; ?>
    </nav>

    <?php if (!is_array($product)): ?>
      <div class="alert alert--warning" role="alert">
        <h1 class="editorial-title-section">Sneaker Not Found</h1>
        <p>The sneaker you requested does not exist or is currently unavailable.</p>
        <a href="<?php echo e(APP_BASE_URL); ?>/shop.php" class="btn btn--primary">Return to Shop</a>
      </div>
    <?php else: ?>
      <?php
        $resolvedProductId = (int) $product['product_id'];
        $primaryImg = $galleryImages[0] ?? resolveMediaAsset($product['primary_image'] ?? null);
      ?>

      <?php if (!empty($errors)): ?>
        <div class="alert alert--error" role="alert">
          <?php foreach ($errors as $errMsg): ?>
            <p style="margin: 0;"><?php echo e($errMsg); ?></p>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div
        class="product-layout"
        data-product-detail
        data-product-id="<?php echo $resolvedProductId; ?>"
        data-product-name="<?php echo e((string) $product['name']); ?>"
        data-product-price="<?php echo e(formatMoney($product['base_price'])); ?>"
        data-product-image="<?php echo e($primaryImg); ?>"
      >
        <!-- Gallery Column -->
        <div>
          <div class="product-gallery__main">
            <img
              id="product-main-image"
              src="<?php echo e($primaryImg); ?>"
              alt="<?php echo e((string) $product['name']); ?>"
            >
            <button
              type="button"
              class="btn btn--outline btn--sm product-gallery__expand-btn"
              data-open-product-modal
              aria-haspopup="dialog"
            >
              Expand View
            </button>
          </div>

          <?php if (count($galleryImages) > 1): ?>
            <div class="product-gallery__thumbs" role="group" aria-label="Additional sneaker angles">
              <?php foreach ($galleryImages as $idx => $imgUrl): ?>
                <button
                  type="button"
                  class="product-thumb-btn <?php echo $idx === 0 ? 'is-active' : ''; ?>"
                  data-gallery-thumb="<?php echo e($imgUrl); ?>"
                  aria-label="View image <?php echo $idx + 1; ?>"
                >
                  <img src="<?php echo e($imgUrl); ?>" alt="<?php echo e((string) $product['name']); ?> view <?php echo $idx + 1; ?>">
                </button>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <!-- Details & Order Form Column -->
        <div>
          <p class="text-eyebrow"><?php echo e((string) ($product['category_name'] ?? 'Sneaker Release')); ?></p>
          <h1 class="product-info__title"><?php echo e((string) $product['name']); ?></h1>

          <div class="product-info__price-row">
            <span class="product-info__price" data-dynamic-price>
              <?php echo e(formatMoney($product['base_price'])); ?>
            </span>
            <span class="stock-badge <?php echo $totalAvailableStock > 0 ? 'stock-badge--in' : 'stock-badge--out'; ?>" data-stock-summary>
              <?php echo $totalAvailableStock > 0 ? 'In Stock (' . $totalAvailableStock . ' total pairs)' : 'Out of Stock'; ?>
            </span>
          </div>

          <?php if (!empty($product['short_description'])): ?>
            <p class="text-lead"><?php echo e((string) $product['short_description']); ?></p>
          <?php endif; ?>

          <?php if (!empty($product['description'])): ?>
            <p><?php echo nl2br(e((string) $product['description'])); ?></p>
          <?php endif; ?>

          <form
            action="<?php echo e(APP_BASE_URL); ?>/product.php?id=<?php echo $resolvedProductId; ?>&amp;slug=<?php echo urlencode((string) $product['slug']); ?>"
            method="post"
            data-product-order-form
          >
            <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
            <input type="hidden" name="product_id" value="<?php echo $resolvedProductId; ?>">
            <input type="hidden" name="intent" value="cart" data-form-intent>

            <?php if ($sizes !== []): ?>
              <div class="form-group" style="margin-top: var(--space-5, 1.25rem);">
                <label class="form-label">Size</label>
                <input type="hidden" name="size" value="<?php echo e($selectedSize); ?>" data-selected-size>
                <div class="variant-chips" role="radiogroup" aria-label="Select shoe size">
                  <?php foreach ($sizes as $sz): ?>
                    <button
                      type="button"
                      class="variant-chip <?php echo strcasecmp($sz, $selectedSize) === 0 ? 'is-selected' : ''; ?>"
                      data-select-size="<?php echo e($sz); ?>"
                    >
                      <?php echo e($sz); ?>
                    </button>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endif; ?>

            <?php if ($colors !== []): ?>
              <div class="form-group" style="margin-top: var(--space-4, 1rem);">
                <label class="form-label">Colorway</label>
                <input type="hidden" name="color" value="<?php echo e($selectedColor); ?>" data-selected-color>
                <div class="variant-chips" role="radiogroup" aria-label="Select color">
                  <?php foreach ($colors as $clr): ?>
                    <?php
                      $clrName = (string) $clr['name'];
                      $clrHex = (string) $clr['hex'];
                    ?>
                    <button
                      type="button"
                      class="variant-chip <?php echo strcasecmp($clrName, $selectedColor) === 0 ? 'is-selected' : ''; ?>"
                      data-select-color="<?php echo e($clrName); ?>"
                    >
                      <?php if ($clrHex !== ''): ?>
                        <span class="color-swatch-dot" style="background-color: <?php echo e($clrHex); ?>;"></span>
                      <?php endif; ?>
                      <?php echo e($clrName); ?>
                    </button>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endif; ?>

            <div class="form-group" style="margin-top: var(--space-4, 1rem); max-width: 150px;">
              <label for="product-quantity" class="form-label">Quantity</label>
              <input
                type="number"
                id="product-quantity"
                name="quantity"
                class="form-control"
                min="1"
                max="<?php echo max(1, $totalAvailableStock); ?>"
                value="<?php echo $selectedQty; ?>"
                required
              >
            </div>

            <div class="product-actions-row">
              <button
                type="submit"
                class="btn btn--primary"
                data-submit-intent="cart"
                <?php echo ($variants !== [] && $totalAvailableStock <= 0) ? 'disabled' : ''; ?>
              >
                Add to Cart
              </button>
              <button
                type="submit"
                class="btn btn--outline"
                data-submit-intent="buy_now"
                <?php echo ($variants !== [] && $totalAvailableStock <= 0) ? 'disabled' : ''; ?>
              >
                Buy Now
              </button>
            </div>
          </form>

          <?php if ($specs !== []): ?>
            <section class="product-specs" aria-label="Specifications">
              <h2 class="text-eyebrow" style="margin: 0;">Specifications</h2>
              <div class="product-specs__list">
                <?php foreach ($specs as $label => $value): ?>
                  <div class="product-spec-item">
                    <span class="product-spec-item__label"><?php echo e((string) $label); ?></span>
                    <span class="product-spec-item__value"><?php echo e((string) $value); ?></span>
                  </div>
                <?php endforeach; ?>
              </div>
            </section>
          <?php endif; ?>
        </div>
      </div>

      <!-- Large Animated Product Reveal (blurred backdrop, sharp content) -->
      <div
        class="product-modal-backdrop"
        data-product-modal
        role="dialog"
        aria-modal="true"
        aria-hidden="true"
        aria-labelledby="product-modal-title"
      >
        <div class="product-modal__panel" tabindex="-1">
          <div class="product-modal__header">
            <div>
              <p class="text-eyebrow" style="margin: 0 0 0.2rem;"><?php echo e((string) ($product['category_name'] ?? 'Sneaker Release')); ?></p>
              <h2 id="product-modal-title" class="product-modal__title"><?php echo e((string) $product['name']); ?></h2>
            </div>
            <button
              type="button"
              class="btn btn--outline btn--sm"
              data-close-product-modal
              aria-label="Close expanded product view"
            >
              Close &times;
            </button>
          </div>

          <div class="product-modal__body" data-product-modal-body>
            <div class="product-modal__grid">
              <!-- Reveal gallery -->
              <div class="product-modal__media-col">
                <div class="product-modal__stage">
                  <img src="<?php echo e($primaryImg); ?>" alt="<?php echo e((string) $product['name']); ?>">
                </div>

                <?php if (count($galleryImages) > 1): ?>
                  <div class="product-modal__thumbs" role="group" aria-label="Additional sneaker angles">
                    <?php foreach ($galleryImages as $idx => $imgUrl): ?>
                      <button
                        type="button"
                        class="product-thumb-btn <?php echo $idx === 0 ? 'is-active' : ''; ?>"
                        data-gallery-thumb="<?php echo e($imgUrl); ?>"
                        aria-label="View image <?php echo $idx + 1; ?>"
                      >
                        <img src="<?php echo e($imgUrl); ?>" alt="<?php echo e((string) $product['name']); ?> view <?php echo $idx + 1; ?>">
                      </button>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>

              <!-- Reveal details + purchase actions -->
              <div class="product-modal__info-col">
                <p class="product-modal__price"><?php echo e(formatMoney($product['base_price'])); ?></p>
                <p class="product-modal__stock" data-stock-summary>
                  <?php echo $totalAvailableStock > 0 ? 'In Stock — ' . $totalAvailableStock . ' total pairs available' : 'Out of Stock'; ?>
                </p>

                <?php if (!empty($product['short_description'])): ?>
                  <div class="product-modal__desc">
                    <p><?php echo e((string) $product['short_description']); ?></p>
                  </div>
                <?php endif; ?>

                <?php if (!empty($product['description'])): ?>
                  <div class="product-modal__desc">
                    <p><?php echo nl2br(e((string) $product['description'])); ?></p>
                  </div>
                <?php endif; ?>

                <form
                  action="<?php echo e(APP_BASE_URL); ?>/product.php?id=<?php echo $resolvedProductId; ?>&amp;slug=<?php echo urlencode((string) $product['slug']); ?>"
                  method="post"
                  data-product-order-form
                  class="product-modal__purchase"
                >
                  <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                  <input type="hidden" name="product_id" value="<?php echo $resolvedProductId; ?>">
                  <input type="hidden" name="intent" value="cart" data-form-intent>

                  <?php if ($sizes !== []): ?>
                    <div class="form-group">
                      <label class="form-label">Size</label>
                      <input type="hidden" name="size" value="<?php echo e($selectedSize); ?>" data-selected-size>
                      <div class="variant-chips" role="radiogroup" aria-label="Select shoe size">
                        <?php foreach ($sizes as $sz): ?>
                          <button
                            type="button"
                            class="variant-chip <?php echo strcasecmp($sz, $selectedSize) === 0 ? 'is-selected' : ''; ?>"
                            data-select-size="<?php echo e($sz); ?>"
                          >
                            <?php echo e($sz); ?>
                          </button>
                        <?php endforeach; ?>
                      </div>
                    </div>
                  <?php endif; ?>

                  <?php if ($colors !== []): ?>
                    <div class="form-group">
                      <label class="form-label">Colorway</label>
                      <input type="hidden" name="color" value="<?php echo e($selectedColor); ?>" data-selected-color>
                      <div class="variant-chips" role="radiogroup" aria-label="Select color">
                        <?php foreach ($colors as $clr): ?>
                          <?php
                            $clrName = (string) $clr['name'];
                            $clrHex = (string) $clr['hex'];
                          ?>
                          <button
                            type="button"
                            class="variant-chip <?php echo strcasecmp($clrName, $selectedColor) === 0 ? 'is-selected' : ''; ?>"
                            data-select-color="<?php echo e($clrName); ?>"
                          >
                            <?php if ($clrHex !== ''): ?>
                              <span class="color-swatch-dot" style="background-color: <?php echo e($clrHex); ?>;"></span>
                            <?php endif; ?>
                            <?php echo e($clrName); ?>
                          </button>
                        <?php endforeach; ?>
                      </div>
                    </div>
                  <?php endif; ?>

                  <p class="product-modal__selection" data-selection-note></p>

                  <div class="form-group" style="max-width: 150px;">
                    <label for="modal-product-quantity" class="form-label">Quantity</label>
                    <input
                      type="number"
                      id="modal-product-quantity"
                      name="quantity"
                      class="form-control"
                      min="1"
                      max="<?php echo max(1, $totalAvailableStock); ?>"
                      value="<?php echo $selectedQty; ?>"
                      required
                    >
                  </div>

                  <div class="product-actions-row">
                    <button
                      type="submit"
                      class="btn btn--primary"
                      data-submit-intent="cart"
                      <?php echo ($variants !== [] && $totalAvailableStock <= 0) ? 'disabled' : ''; ?>
                    >
                      Add to Cart
                    </button>
                    <button
                      type="submit"
                      class="btn btn--forest"
                      data-submit-intent="buy_now"
                      <?php echo ($variants !== [] && $totalAvailableStock <= 0) ? 'disabled' : ''; ?>
                    >
                      Buy Now
                    </button>
                  </div>
                </form>

                <?php if ($specs !== []): ?>
                  <section class="product-modal__specs" aria-label="Specifications">
                    <h3 class="text-eyebrow" style="margin: 0;">Specifications</h3>
                    <div class="product-specs__list">
                      <?php foreach ($specs as $label => $value): ?>
                        <div class="product-spec-item">
                          <span class="product-spec-item__label"><?php echo e((string) $label); ?></span>
                          <span class="product-spec-item__value"><?php echo e((string) $value); ?></span>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </section>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</main>

<script src="<?php echo e(APP_BASE_URL); ?>/js/product-modal.js" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
