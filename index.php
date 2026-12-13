<?php
/**
 * Ordering-Management-System — Customer Homepage
 * File: index.php (Section 1: Bootstrap & Hero Section)
 */

declare(strict_types=1);

$pageTitle = 'Premium Footwear';
$pageDescription = 'Curated sneakers, daily silhouettes, and limited editions crafted for everyday wear.';
$activePage = 'home';
$bodyClass = 'home-page';
$pageStylesheets = ['/css/carousel.css'];

require_once __DIR__ . '/includes/header.php';

$pdo = getDBConnection();

$heroSlideStmt = $pdo->prepare(
    'SELECT product_id, name, slug, short_description, base_price, primary_image
     FROM products
     WHERE status = :status AND is_featured = 1
     ORDER BY is_bestseller DESC, created_at DESC
     LIMIT 1'
);
$heroSlideStmt->execute([':status' => 'active']);
$heroProduct = $heroSlideStmt->fetch() ?: null;

$heroImagePath = APP_BASE_URL . '/asset/img/hero/hero-editorial-02.png';
if (is_array($heroProduct) && !empty($heroProduct['primary_image'])) {
    $candidate = ltrim((string) $heroProduct['primary_image'], '/');
    if (is_file(APP_ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $candidate))) {
        $heroImagePath = APP_BASE_URL . '/' . $candidate;
    }
}

$homeCategories = $pdo->query(
    'SELECT category_id, name, slug, description
     FROM categories
     WHERE is_active = 1
     ORDER BY sort_order ASC, name ASC'
)->fetchAll();

$carouselProducts = $pdo->query(
    'SELECT p.product_id, p.name, p.slug, p.short_description, p.base_price, p.primary_image, p.is_featured,
            c.name AS category_name,
            COALESCE(SUM(CASE WHEN pv.is_active = 1 THEN pv.stock_qty ELSE 0 END), 0) AS total_stock
     FROM products p
     LEFT JOIN categories c ON c.category_id = p.category_id
     LEFT JOIN product_variants pv ON pv.product_id = p.product_id
     WHERE p.status = "active"
     GROUP BY p.product_id, p.name, p.slug, p.short_description, p.base_price, p.primary_image, p.is_featured, c.name
     ORDER BY p.is_featured DESC, p.is_bestseller DESC, p.product_id ASC
     LIMIT 10'
)->fetchAll();

function resolveHomeImage(?string $path): string
{
    if (is_string($path) && trim($path) !== '') {
        $clean = ltrim(trim($path), '/');
        if (is_file(APP_ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean))) {
            return APP_BASE_URL . '/' . $clean;
        }
    }
    return APP_BASE_URL . '/asset/img/products/sneaker-studio-01.png';
}
?>

<style>
  @keyframes homeFadeUp {
    from {
      opacity: 0;
      transform: translateY(16px);
    }
    to {
      opacity: 1;
      transform: translateY(0);
    }
  }

  .hero-editorial {
    padding-block: var(--space-12, 3rem) var(--space-16, 4rem);
    animation: homeFadeUp 0.75s cubic-bezier(0.22, 1, 0.36, 1) both;
  }

  .hero-editorial__grid {
    display: grid;
    grid-template-columns: minmax(0, 1.15fr) minmax(0, 0.85fr);
    gap: var(--space-12, 3rem);
    align-items: center;
  }

  .hero-editorial__title {
    font-family: var(--font-display, 'Ledger', Georgia, serif);
    font-size: clamp(2.5rem, 5vw, 4.1rem);
    line-height: 1.06;
    letter-spacing: -0.025em;
    color: var(--color-forest, #1f3d2b);
    margin: var(--space-3, 0.75rem) 0 var(--space-4, 1rem);
  }

  .hero-editorial__title em {
    font-style: italic;
    color: var(--color-terracotta, #c96f4f);
  }

  .hero-editorial__copy {
    font-family: var(--font-sans, 'Satoshi', sans-serif);
    font-size: 1.06rem;
    line-height: 1.7;
    color: var(--color-ink-muted, #5e5a52);
    max-width: 50ch;
    margin-bottom: var(--space-8, 2rem);
  }

  .hero-editorial__cta {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-3, 0.75rem);
    align-items: center;
  }

  .hero-editorial__frame {
    position: relative;
    transition: transform 0.55s cubic-bezier(0.22, 1, 0.36, 1);
    will-change: transform;
  }

  .hero-editorial__frame:hover {
    transform: translateY(-8px);
  }

  .hero-editorial__media {
    border-radius: var(--radius-lg, 12px);
    overflow: hidden;
    border: 1px solid var(--color-border, #d8cfc0);
    background: linear-gradient(155deg, #ffffff 0%, #fbf8f2 100%);
    aspect-ratio: 4 / 3;
    max-height: 430px;
    padding: clamp(1rem, 2.5vw, 2rem);
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 2px 4px rgba(21, 43, 30, 0.06),
                0 16px 34px rgba(31, 61, 43, 0.12),
                0 40px 70px rgba(31, 61, 43, 0.10);
    transition: box-shadow 0.55s cubic-bezier(0.22, 1, 0.36, 1),
                transform 0.55s cubic-bezier(0.22, 1, 0.36, 1);
  }

  .hero-editorial__frame:hover .hero-editorial__media {
    box-shadow: 0 4px 8px rgba(21, 43, 30, 0.08),
                0 24px 48px rgba(31, 61, 43, 0.16),
                0 56px 96px rgba(31, 61, 43, 0.14);
  }

  .hero-editorial__media img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    object-position: center;
    display: block;
    transition: transform 0.8s cubic-bezier(0.22, 1, 0.36, 1);
  }

  .hero-editorial__frame:hover .hero-editorial__media img {
    transform: scale(1.05);
  }

  /* Terracotta accent plate behind the hero frame */
  .hero-editorial__frame::before {
    content: "";
    position: absolute;
    inset: 22px -18px -20px 26px;
    border-radius: var(--radius-lg, 12px);
    background: linear-gradient(150deg, rgba(201, 111, 79, 0.24), rgba(201, 111, 79, 0.06));
    z-index: -1;
  }

  .hero-editorial__caption {
    position: relative;
    margin-top: -1.75rem;
    margin-inline: var(--space-4, 1rem);
    padding: 0.9rem 1.2rem;
    background-color: var(--color-forest-green, #1f3d2b);
    color: var(--color-cream, #e8dcc4);
    border-radius: var(--radius-sm, 2px);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: var(--space-3, 0.75rem);
    font-size: 0.82rem;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    box-shadow: 0 10px 24px rgba(21, 43, 30, 0.22);
  }

  .collection-card {
    position: relative;
    display: flex;
    flex-direction: column;
    padding: var(--space-6, 1.5rem);
    text-decoration: none;
    color: inherit;
    background: var(--color-surface, #ffffff);
    border: 1px solid var(--color-border, #d8cfc0);
    border-top: 3px solid var(--color-forest-green, #1f3d2b);
    border-radius: var(--radius-lg, 12px);
    overflow: hidden;
  }

  .collection-card:hover,
  .collection-card:focus-visible {
    border-top-color: var(--color-terracotta, #c96f4f);
  }

  .collection-card__index {
    font-family: var(--font-display, 'Ledger', Georgia, serif);
    font-size: 0.85rem;
    color: var(--color-terracotta, #c96f4f);
    margin-bottom: var(--space-3, 0.75rem);
  }

  .collection-card__arrow {
    display: inline-block;
    margin-top: var(--space-4, 1rem);
    font-size: 0.8rem;
    letter-spacing: 0.1em;
    text-transform: uppercase;
    color: var(--color-forest-green, #1f3d2b);
    transition: transform 0.25s cubic-bezier(0.22, 1, 0.36, 1), color 0.2s ease;
  }

  .collection-card:hover .collection-card__arrow {
    transform: translateX(5px);
    color: var(--color-terracotta, #c96f4f);
  }

  .manifesto-band {
    background-color: var(--color-forest-green, #1f3d2b);
    color: var(--color-cream, #e8dcc4);
    padding-block: var(--space-16, 4rem);
  }

  .manifesto-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: var(--space-8, 2rem);
    margin-top: var(--space-8, 2rem);
    padding-top: var(--space-8, 2rem);
    border-top: 1px solid rgba(232, 220, 196, 0.2);
  }

  @media (max-width: 900px) {
    .hero-editorial__grid {
      grid-template-columns: 1fr;
    }
  }

  @media (prefers-reduced-motion: reduce) {
    .hero-editorial,
    .hero-editorial__frame,
    .hero-editorial__frame:hover,
    .hero-editorial__media,
    .hero-editorial__media img,
    .hero-editorial__frame:hover .hero-editorial__media img,
    .collection-card,
    .collection-card__arrow,
    .collection-card:hover .collection-card__arrow {
      animation: none;
      transition: none;
      transform: none;
    }
  }
</style>

<main id="main-content">
  <section class="hero-editorial" aria-labelledby="hero-heading">
    <div class="container hero-editorial__grid">
      <div>
        <p class="text-eyebrow">Autumn / Winter Edit</p>
        <h1 id="hero-heading" class="hero-editorial__title">
          <?php echo e(is_array($heroProduct) ? (string) $heroProduct['name'] : 'Footwear Built for Every Step and Every Style'); ?>
        </h1>
        <p class="hero-editorial__copy">
          <?php
            echo e(
                is_array($heroProduct) && !empty($heroProduct['short_description'])
                    ? (string) $heroProduct['short_description']
                    : 'Balanced proportions, tactile uppers, and grounded soles pulled live from our catalog.'
            );
          ?>
        </p>
        <div class="hero-editorial__cta">
          <a href="<?php echo e(APP_BASE_URL); ?>/shop.php" class="btn btn--primary">Explore Catalog</a>
          <?php if (is_array($heroProduct)): ?>
            <a
              href="<?php echo e(APP_BASE_URL); ?>/product.php?slug=<?php echo e((string) $heroProduct['slug']); ?>"
              class="btn btn--outline"
            >
              View Pair &mdash; <?php echo e(formatMoney($heroProduct['base_price'])); ?>
            </a>
          <?php endif; ?>
        </div>
      </div>

      <div class="hero-editorial__frame">
        <div class="hero-editorial__media">
          <img
            src="<?php echo e($heroImagePath); ?>"
            alt="<?php echo e(is_array($heroProduct) ? (string) $heroProduct['name'] : 'Featured editorial sneaker'); ?>"
          >
        </div>
        <div class="hero-editorial__caption">
          <span>Studio Edition &bull; <?php echo e(is_array($heroProduct) ? (string) $heroProduct['name'] : 'ANY STEP ANY STYLE'); ?></span>
          <span style="color: var(--color-terracotta, #c96f4f); font-weight: 700;">
            <?php echo is_array($heroProduct) ? e(formatMoney($heroProduct['base_price'])) : 'New Drop'; ?>
          </span>
        </div>
      </div>
    </div>
  </section>

  <?php if ($homeCategories !== []): ?>
    <section class="section" style="padding-block: var(--space-12, 3rem); border-top: 1px solid var(--color-border, #d8cfc0);" aria-labelledby="categories-heading">
      <div class="container">
        <p class="text-eyebrow reveal-up">Collections</p>
        <h2 id="categories-heading" class="editorial-title-section reveal-up">Shop by Silhouette</h2>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: var(--space-6, 1.5rem); margin-top: var(--space-6, 1.5rem);">
          <?php foreach ($homeCategories as $catIdx => $cat): ?>
            <a
              href="<?php echo e(APP_BASE_URL); ?>/shop.php?category=<?php echo e(urlencode((string) $cat['slug'])); ?>"
              class="card collection-card reveal-up"
              style="--reveal-delay: <?php echo (int) ($catIdx * 70); ?>ms;"
            >
              <span class="collection-card__index">0<?php echo (int) ($catIdx + 1); ?> / Collection</span>
              <h3 class="h4" style="margin: 0 0 var(--space-2, 0.5rem); color: var(--color-forest-green, #1f3d2b);">
                <?php echo e((string) $cat['name']); ?>
              </h3>
              <p class="text-caption" style="margin: 0; color: var(--color-neutral-600, #5e5a52); line-height: 1.6;">
                <?php echo e((string) ($cat['description'] ?? 'Explore the collection')); ?>
              </p>
              <span class="collection-card__arrow">Explore Line &rarr;</span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    </section>
  <?php endif; ?>

  <section class="section" style="padding-block: var(--space-8, 2rem) var(--space-12, 3rem); border-top: 1px solid var(--color-border, #d8d0c0);" aria-labelledby="carousel-heading">
    <div class="container">
      <div class="shoe-carousel" data-shoe-carousel>
        <div class="shoe-carousel__header">
          <div>
            <p class="text-eyebrow">Studio Showcase</p>
            <h2 id="carousel-heading" class="editorial-title-section" style="margin-bottom: 0;">Featured &amp; Latest Releases</h2>
          </div>
          <div class="shoe-carousel__controls">
            <button type="button" class="shoe-carousel__btn" data-carousel-prev aria-label="Previous sneakers">&larr;</button>
            <button type="button" class="shoe-carousel__btn" data-carousel-next aria-label="Next sneakers">&rarr;</button>
          </div>
        </div>

        <?php if ($carouselProducts !== []): ?>
          <div class="shoe-carousel__track" data-carousel-track>
            <?php foreach ($carouselProducts as $item): ?>
              <?php
                $imgUrl = resolveHomeImage($item['primary_image'] ?? null);
                $inStock = (int) ($item['total_stock'] ?? 0) > 0;
              ?>
              <article class="shoe-carousel__item" data-carousel-item>
                <a
                  class="shoe-carousel__media"
                  href="<?php echo e(APP_BASE_URL); ?>/product.php?id=<?php echo (int) $item['product_id']; ?>&amp;slug=<?php echo e(urlencode((string) $item['slug'])); ?>"
                  tabindex="-1"
                  aria-hidden="true"
                >
                  <img src="<?php echo e($imgUrl); ?>" alt="<?php echo e((string) $item['name']); ?>">
                </a>
                <div class="shoe-carousel__body">
                  <span class="text-caption" style="color: var(--color-neutral-600, #5e5a52);"><?php echo e((string) ($item['category_name'] ?? 'Sneakers')); ?></span>
                  <h3 class="h5" style="margin: 0;">
                    <a href="<?php echo e(APP_BASE_URL); ?>/product.php?id=<?php echo (int) $item['product_id']; ?>&amp;slug=<?php echo e(urlencode((string) $item['slug'])); ?>" style="color: var(--color-forest-green, #1f3d2b); text-decoration: none;">
                      <?php echo e((string) $item['name']); ?>
                    </a>
                  </h3>
                  <div class="shoe-carousel__footer">
                    <strong style="color: var(--color-charcoal, #1e1e1c); font-size: 1.02rem;"><?php echo e(formatMoney($item['base_price'])); ?></strong>
                    <span class="badge <?php echo $inStock ? 'badge--success' : 'badge--error'; ?>">
                      <?php echo $inStock ? 'In Stock' : 'Out of Stock'; ?>
                    </span>
                  </div>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <p class="text-lead">No active sneakers are available right now.</p>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <section class="manifesto-band" aria-labelledby="manifesto-heading">
    <div class="container">
      <p class="text-eyebrow reveal-up" style="color: var(--color-terracotta, #c96f4f);">The House Standard</p>
      <h2 id="manifesto-heading" class="editorial-title-section reveal-up" style="color: var(--color-cream, #e8dcc4); max-width: 24ch;">
        Built with studio restraint, verified stock, and transparent delivery.
      </h2>
      <div class="manifesto-grid">
        <div class="reveal-up">
          <h3 class="h5" style="color: var(--color-cream, #e8dcc4); margin: 0 0 var(--space-2, 0.5rem);">Live Variant Inventory</h3>
          <p class="text-caption" style="color: var(--color-cream-muted, #ddd0b5); margin: 0; line-height: 1.65;">
            Every size and colorway is verified in real time against studio stock before your order is confirmed.
          </p>
        </div>
        <div class="reveal-up" style="--reveal-delay: 80ms;">
          <h3 class="h5" style="color: var(--color-cream, #e8dcc4); margin: 0 0 var(--space-2, 0.5rem);">Cash on Delivery</h3>
          <p class="text-caption" style="color: var(--color-cream-muted, #ddd0b5); margin: 0; line-height: 1.65;">
            Checkout with verified delivery details, instant digital receipts, and zero hidden fees.
          </p>
        </div>
        <div class="reveal-up" style="--reveal-delay: 160ms;">
          <h3 class="h5" style="color: var(--color-cream, #e8dcc4); margin: 0 0 var(--space-2, 0.5rem);">Live Order Timeline</h3>
          <p class="text-caption" style="color: var(--color-cream-muted, #ddd0b5); margin: 0; line-height: 1.65;">
            Follow every stage from confirmation and packing to dispatch and doorstep delivery.
          </p>
        </div>
      </div>
    </div>
  </section>
</main>
<script src="<?php echo e(APP_BASE_URL); ?>/js/carousel.js" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>