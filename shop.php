<?php
/**
 * Ordering-Management-System — Dynamic Customer Product Catalog
 * File: shop.php
 */

declare(strict_types=1);

$pageTitle = 'Shop Sneakers';
$pageDescription = 'Explore active sneaker releases, filter by collection, search silhouettes, and check stock.';
$activePage = 'shop';
$bodyClass = 'shop-page';

require_once __DIR__ . '/includes/header.php';

$pdo = getDBConnection();

/* --------------------------------------------------------------------------
   1. Load Active Categories from MySQL
   -------------------------------------------------------------------------- */
$categoriesStmt = $pdo->prepare(
    'SELECT category_id, name, slug
     FROM categories
     WHERE is_active = 1
     ORDER BY sort_order ASC, name ASC'
);
$categoriesStmt->execute();
$categories = $categoriesStmt->fetchAll();

$validCategorySlugs = [];
foreach ($categories as $cat) {
    $validCategorySlugs[(string) $cat['slug']] = (string) $cat['slug'];
}

/* --------------------------------------------------------------------------
   2. Read & Sanitize Query Parameters (Filter, Search, Sort, Page)
   -------------------------------------------------------------------------- */
$selectedCategory = strtolower(trim((string) ($_GET['category'] ?? '')));
if ($selectedCategory !== '' && !isset($validCategorySlugs[$selectedCategory])) {
    $selectedCategory = '';
}

$searchQuery = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($searchQuery) > 100) {
    $searchQuery = mb_substr($searchQuery, 0, 100);
}

$sortKey = strtolower(trim((string) ($_GET['sort'] ?? 'featured')));
$sortOrderSql = match ($sortKey) {
    'price_asc'  => 'p.base_price ASC, p.product_id DESC',
    'price_desc' => 'p.base_price DESC, p.product_id DESC',
    'newest'     => 'p.created_at DESC, p.product_id DESC',
    'name_asc'   => 'p.name ASC, p.product_id ASC',
    default      => 'p.is_featured DESC, p.is_bestseller DESC, p.product_id DESC',
};
if (!in_array($sortKey, ['featured', 'price_asc', 'price_desc', 'newest', 'name_asc'], true)) {
    $sortKey = 'featured';
}

$currentPage = parsePositiveInt($_GET['page'] ?? 1) ?? 1;
$perPage = 6;

/* --------------------------------------------------------------------------
   3. Build Parameterized WHERE Clause
   -------------------------------------------------------------------------- */
$whereParts = ["p.status = 'active'"];
$params = [];

if ($selectedCategory !== '') {
    $whereParts[] = 'c.slug = :category_slug';
    $params[':category_slug'] = $selectedCategory;
}

if ($searchQuery !== '') {
    $escapedLike = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchQuery);
    $likePattern = '%' . $escapedLike . '%';
    $whereParts[] = '(p.name LIKE :q_name OR p.short_description LIKE :q_desc OR c.name LIKE :q_cat)';
    $params[':q_name'] = $likePattern;
    $params[':q_desc'] = $likePattern;
    $params[':q_cat'] = $likePattern;
}

$whereSql = implode(' AND ', $whereParts);

/* --------------------------------------------------------------------------
   4. Count Matching Products & Calculate Pagination
   -------------------------------------------------------------------------- */
$countSql = "SELECT COUNT(DISTINCT p.product_id) AS total
             FROM products p
             LEFT JOIN categories c ON c.category_id = p.category_id
             WHERE {$whereSql}";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalProducts = (int) ($countStmt->fetch()['total'] ?? 0);

$totalPages = max(1, (int) ceil($totalProducts / $perPage));
if ($currentPage > $totalPages) {
    $currentPage = $totalPages;
}
$offset = ($currentPage - 1) * $perPage;

/* --------------------------------------------------------------------------
   5. Fetch Paginated Products + Variant Stock & Price Info
   -------------------------------------------------------------------------- */
$listSql = "SELECT
                p.product_id,
                p.name,
                p.slug,
                p.short_description,
                p.base_price,
                p.primary_image,
                p.is_featured,
                p.is_bestseller,
                c.name AS category_name,
                c.slug AS category_slug,
                COALESCE(SUM(CASE WHEN pv.is_active = 1 THEN pv.stock_qty ELSE 0 END), 0) AS total_stock,
                COALESCE(MIN(CASE WHEN pv.is_active = 1 AND pv.stock_qty > 0 THEN pv.price_override ELSE p.base_price END), p.base_price) AS display_price
            FROM products p
            LEFT JOIN categories c ON c.category_id = p.category_id
            LEFT JOIN product_variants pv ON pv.product_id = p.product_id
            WHERE {$whereSql}
            GROUP BY
                p.product_id, p.name, p.slug, p.short_description,
                p.base_price, p.primary_image, p.is_featured, p.is_bestseller,
                c.name, c.slug
            ORDER BY {$sortOrderSql}
            LIMIT :limit OFFSET :offset";

$listStmt = $pdo->prepare($listSql);
foreach ($params as $key => $val) {
    $listStmt->bindValue($key, $val, PDO::PARAM_STR);
}
$listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$listStmt->execute();
$products = $listStmt->fetchAll();

/**
 * Helper to build URLs preserving active catalog query parameters.
 */
function buildShopUrl(array $overrides = []): string
{
    global $selectedCategory, $searchQuery, $sortKey, $currentPage;

    $query = [
        'category' => $overrides['category'] ?? $selectedCategory,
        'q'        => $overrides['q'] ?? $searchQuery,
        'sort'     => $overrides['sort'] ?? $sortKey,
        'page'     => $overrides['page'] ?? $currentPage,
    ];

    if (($query['category'] ?? '') === '') {
        unset($query['category']);
    }
    if (($query['q'] ?? '') === '') {
        unset($query['q']);
    }
    if (($query['sort'] ?? 'featured') === 'featured') {
        unset($query['sort']);
    }
    if ((int) ($query['page'] ?? 1) <= 1) {
        unset($query['page']);
    }

    $qs = http_build_query($query);
    return APP_BASE_URL . '/shop.php' . ($qs !== '' ? '?' . $qs : '');
}

function resolveShoeImage(?string $imagePath): string
{
    if (is_string($imagePath) && trim($imagePath) !== '') {
        $clean = ltrim(trim($imagePath), '/');
        $fullDiskPath = APP_ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        if (is_file($fullDiskPath)) {
            return APP_BASE_URL . '/' . $clean;
        }
    }
    return APP_BASE_URL . '/asset/img/products/sneaker-studio-01.png';
}
?>

<style>
  .shop-hero {
    padding-block: var(--space-8, 2rem) var(--space-6, 1.5rem);
    border-bottom: 1px solid var(--color-border, #d8d0c0);
  }

  .shop-hero__title {
    font-family: var(--font-display, 'Ledger', Georgia, serif);
    font-size: clamp(2rem, 4vw, 3rem);
    line-height: 1.12;
    color: var(--color-forest, #1f3d2b);
    margin: var(--space-2, 0.5rem) 0 var(--space-3, 0.75rem);
  }

  .shop-toolbar {
    padding-block: var(--space-6, 1.5rem);
    display: grid;
    gap: var(--space-4, 1rem);
  }

  .shop-filter-row {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2, 0.5rem);
    align-items: center;
  }

  .filter-chip {
    display: inline-flex;
    align-items: center;
    padding: 0.45rem 0.9rem;
    border-radius: 999px;
    border: 1px solid var(--color-border, #cfc5b0);
    background-color: var(--color-surface, #ffffff);
    color: var(--color-ink, #1c241f);
    font-size: 0.9rem;
    text-decoration: none;
    box-shadow: 0 1px 2px rgba(21, 43, 30, 0.05);
    transition: background-color 0.2s ease, color 0.2s ease, border-color 0.2s ease,
                transform 0.32s cubic-bezier(0.22, 1, 0.36, 1),
                box-shadow 0.32s cubic-bezier(0.22, 1, 0.36, 1);
  }

  .filter-chip:hover,
  .filter-chip:focus-visible {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(31, 61, 43, 0.14);
  }

  .filter-chip:active {
    transform: translateY(0) scale(0.97);
  }

  .filter-chip:hover,
  .filter-chip--active {
    background-color: var(--color-forest, #1f3d2b);
    border-color: var(--color-forest, #1f3d2b);
    color: var(--color-cream, #e8dcc4);
  }

  .shop-controls-form {
    display: grid;
    grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr) auto;
    gap: var(--space-3, 0.75rem);
    align-items: end;
  }

  .shop-meta-bar {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: var(--space-3, 0.75rem);
    margin-bottom: var(--space-6, 1.5rem);
    font-size: 0.95rem;
    color: var(--color-ink-muted, #46524b);
  }

  .catalog-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: var(--space-6, 1.5rem);
  }

  .product-card {
    display: flex;
    flex-direction: column;
    background-color: var(--color-surface, #ffffff);
    border: 1px solid var(--color-border, #d8d0c0);
    border-radius: var(--radius-lg, 12px);
    overflow: hidden;
    box-shadow: var(--float-rest, 0 4px 12px rgba(21, 43, 30, 0.05));
    transition: transform 0.48s cubic-bezier(0.22, 1, 0.36, 1),
                box-shadow 0.48s cubic-bezier(0.22, 1, 0.36, 1),
                border-color 0.24s ease;
    will-change: transform;
  }

  .product-card:hover,
  .product-card:focus-within {
    transform: translateY(-7px) scale(1.015);
    box-shadow: var(--float-hover, 0 28px 56px rgba(21, 43, 30, 0.12));
    border-color: rgba(31, 61, 43, 0.32);
  }

  .product-card__media {
    display: block;
    aspect-ratio: 4 / 3;
    overflow: hidden;
    padding: 0.85rem;
    background-color: #ffffff;
  }

  .product-card__media img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    object-position: center;
    display: block;
    transition: transform 0.55s cubic-bezier(0.22, 1, 0.36, 1);
  }

  .product-card:hover .product-card__media img,
  .product-card:focus-within .product-card__media img {
    transform: scale(1.06);
  }

  .product-card__body {
    padding: var(--space-5, 1.25rem);
    display: flex;
    flex-direction: column;
    flex: 1;
    gap: var(--space-2, 0.5rem);
  }

  .product-card__top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: var(--space-2, 0.5rem);
    font-size: 0.8rem;
  }

  .product-card__category {
    color: var(--color-ink-muted, #46524b);
    text-transform: uppercase;
    letter-spacing: 0.06em;
  }

  .stock-badge {
    padding: 0.2rem 0.55rem;
    border-radius: 999px;
    font-weight: 500;
    font-size: 0.75rem;
  }

  .stock-badge--in {
    background-color: rgba(31, 61, 43, 0.12);
    color: var(--color-forest, #1f3d2b);
  }

  .stock-badge--low {
    background-color: rgba(184, 74, 39, 0.14);
    color: var(--color-terracotta, #b84a27);
  }

  .stock-badge--out {
    background-color: rgba(92, 102, 95, 0.16);
    color: #46524b;
  }

  .product-card__title {
    font-family: var(--font-display, 'Ledger', Georgia, serif);
    font-size: 1.25rem;
    line-height: 1.25;
    margin: 0;
  }

  .product-card__title a {
    color: var(--color-ink, #1c241f);
    text-decoration: none;
  }

  .product-card__title a:hover {
    color: var(--color-forest, #1f3d2b);
  }

  .product-card__desc {
    color: var(--color-ink-muted, #46524b);
    font-size: 0.92rem;
    line-height: 1.5;
    margin: 0;
    flex: 1;
  }

  .product-card__footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: var(--space-3, 0.75rem);
    padding-top: var(--space-3, 0.75rem);
    margin-top: var(--space-2, 0.5rem);
    border-top: 1px solid var(--color-border, #e5dec9);
  }

  .product-card__price {
    font-weight: 600;
    font-size: 1.05rem;
    color: var(--color-forest, #1f3d2b);
  }

  .pagination {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    align-items: center;
    gap: var(--space-2, 0.5rem);
    margin-top: var(--space-10, 2.5rem);
  }

  .pagination__link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.4rem;
    height: 2.4rem;
    padding: 0 0.7rem;
    border-radius: var(--radius-sm, 6px);
    border: 1px solid var(--color-border, #cfc5b0);
    background-color: var(--color-surface, #ffffff);
    color: var(--color-ink, #1c241f);
    text-decoration: none;
    font-size: 0.9rem;
  }

  .pagination__link--active {
    background-color: var(--color-forest, #1f3d2b);
    border-color: var(--color-forest, #1f3d2b);
    color: var(--color-cream, #e8dcc4);
    font-weight: 600;
  }

  @media (max-width: 960px) {
    .catalog-grid {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .shop-controls-form {
      grid-template-columns: 1fr 1fr;
    }
  }

  @media (prefers-reduced-motion: reduce) {
    .filter-chip,
    .filter-chip:hover,
    .filter-chip:active,
    .product-card,
    .product-card:hover,
    .product-card:focus-within,
    .product-card__media img,
    .product-card:hover .product-card__media img,
    .product-card:focus-within .product-card__media img {
      transition: none;
      transform: none;
    }
  }

  @media (max-width: 600px) {
    .catalog-grid {
      grid-template-columns: 1fr;
    }

    .shop-controls-form {
      grid-template-columns: 1fr;
    }
  }
</style>

<main id="main-content">
  <section class="shop-hero" aria-labelledby="shop-heading">
    <div class="container">
      <p class="text-eyebrow">The Full Collection</p>
      <h1 id="shop-heading" class="shop-hero__title">Shop Sneakers</h1>
      <p class="text-lead">Live inventory from our database—filter by collection, search by silhouette, or sort to suit your rotation.</p>

      <div class="shop-toolbar">
        <div class="shop-filter-row" role="navigation" aria-label="Filter by category">
          <a
            href="<?php echo e(buildShopUrl(['category' => '', 'page' => 1])); ?>"
            class="filter-chip <?php echo $selectedCategory === '' ? 'filter-chip--active' : ''; ?>"
          >
            All Collections
          </a>
          <?php foreach ($categories as $category): ?>
            <?php $catSlug = (string) $category['slug']; ?>
            <a
              href="<?php echo e(buildShopUrl(['category' => $catSlug, 'page' => 1])); ?>"
              class="filter-chip <?php echo $selectedCategory === $catSlug ? 'filter-chip--active' : ''; ?>"
            >
              <?php echo e((string) $category['name']); ?>
            </a>
          <?php endforeach; ?>
        </div>

        <form action="<?php echo e(APP_BASE_URL); ?>/shop.php" method="get" class="shop-controls-form">
          <?php if ($selectedCategory !== ''): ?>
            <input type="hidden" name="category" value="<?php echo e($selectedCategory); ?>">
          <?php endif; ?>

          <div>
            <label for="shop-search" class="form-label">Search Sneakers</label>
            <input
              type="search"
              id="shop-search"
              name="q"
              class="form-control"
              placeholder="Search name, silhouette, or collection..."
              value="<?php echo e($searchQuery); ?>"
            >
          </div>

          <div>
            <label for="shop-sort" class="form-label">Sort By</label>
            <select id="shop-sort" name="sort" class="form-control">
              <option value="featured" <?php echo $sortKey === 'featured' ? 'selected' : ''; ?>>Featured &amp; Bestsellers</option>
              <option value="newest" <?php echo $sortKey === 'newest' ? 'selected' : ''; ?>>Newest Arrivals</option>
              <option value="price_asc" <?php echo $sortKey === 'price_asc' ? 'selected' : ''; ?>>Price: Low to High</option>
              <option value="price_desc" <?php echo $sortKey === 'price_desc' ? 'selected' : ''; ?>>Price: High to Low</option>
              <option value="name_asc" <?php echo $sortKey === 'name_asc' ? 'selected' : ''; ?>>Name: A to Z</option>
            </select>
          </div>

          <div style="display: flex; gap: var(--space-2, 0.5rem);">
            <button type="submit" class="btn btn--primary">Apply</button>
            <?php if ($selectedCategory !== '' || $searchQuery !== '' || $sortKey !== 'featured'): ?>
              <a href="<?php echo e(APP_BASE_URL); ?>/shop.php" class="btn btn--outline">Reset</a>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </div>
  </section>

  <section class="section" aria-label="Product results">
    <div class="container">
      <div class="shop-meta-bar">
        <span>
          Showing <strong><?php echo count($products); ?></strong> of <strong><?php echo $totalProducts; ?></strong> sneaker(s)
          <?php if ($searchQuery !== ''): ?>
            for &ldquo;<strong><?php echo e($searchQuery); ?></strong>&rdquo;
          <?php endif; ?>
        </span>
        <?php if ($totalPages > 1): ?>
          <span>Page <?php echo $currentPage; ?> of <?php echo $totalPages; ?></span>
        <?php endif; ?>
      </div>

      <?php if ($products === []): ?>
        <div class="alert alert--warning" role="status">
          No sneakers matched your current filter or search criteria. Try clearing filters or searching another term.
        </div>
      <?php else: ?>
        <div class="catalog-grid">
          <?php foreach ($products as $product): ?>
            <?php
              $productId = (int) $product['product_id'];
              $productSlug = (string) $product['slug'];
              $stockQty = (int) $product['total_stock'];
              $detailUrl = APP_BASE_URL . '/product.php?id=' . $productId . '&slug=' . urlencode($productSlug);
              $imgSrc = resolveShoeImage($product['primary_image'] ?? null);

              if ($stockQty <= 0) {
                  $stockLabel = 'Sold Out';
                  $stockClass = 'stock-badge--out';
              } elseif ($stockQty <= 5) {
                  $stockLabel = 'Low Stock (' . $stockQty . ')';
                  $stockClass = 'stock-badge--low';
              } else {
                  $stockLabel = 'In Stock (' . $stockQty . ')';
                  $stockClass = 'stock-badge--in';
              }
            ?>
            <article class="product-card">
              <a href="<?php echo e($detailUrl); ?>" class="product-card__media">
                <img
                  src="<?php echo e($imgSrc); ?>"
                  alt="<?php echo e((string) $product['name']); ?>"
                  loading="lazy"
                >
              </a>

              <div class="product-card__body">
                <div class="product-card__top">
                  <span class="product-card__category">
                    <?php echo e((string) ($product['category_name'] ?? 'Sneakers')); ?>
                  </span>
                  <span class="stock-badge <?php echo e($stockClass); ?>">
                    <?php echo e($stockLabel); ?>
                  </span>
                </div>

                <h2 class="product-card__title">
                  <a href="<?php echo e($detailUrl); ?>">
                    <?php echo e((string) $product['name']); ?>
                  </a>
                </h2>

                <?php if (!empty($product['short_description'])): ?>
                  <p class="product-card__desc">
                    <?php echo e((string) $product['short_description']); ?>
                  </p>
                <?php endif; ?>

                <div class="product-card__footer">
                  <span class="product-card__price">
                    <?php echo e(formatMoney($product['display_price'] ?? $product['base_price'])); ?>
                  </span>
                  <a href="<?php echo e($detailUrl); ?>" class="btn btn--outline btn--sm">
                    View Details
                  </a>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
          <nav class="pagination" aria-label="Catalog pagination">
            <?php if ($currentPage > 1): ?>
              <a href="<?php echo e(buildShopUrl(['page' => $currentPage - 1])); ?>" class="pagination__link">&laquo; Prev</a>
            <?php endif; ?>

            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
              <a
                href="<?php echo e(buildShopUrl(['page' => $p])); ?>"
                class="pagination__link <?php echo $p === $currentPage ? 'pagination__link--active' : ''; ?>"
                <?php echo $p === $currentPage ? 'aria-current="page"' : ''; ?>
              >
                <?php echo $p; ?>
              </a>
            <?php endfor; ?>

            <?php if ($currentPage < $totalPages): ?>
              <a href="<?php echo e(buildShopUrl(['page' => $currentPage + 1])); ?>" class="pagination__link">Next &raquo;</a>
            <?php endif; ?>
          </nav>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </section>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>