<?php
/**
 * Ordering-Management-System — Administrator Edit Sneaker & Variants
 * File: admin/product-edit.php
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
        product_id,
        category_id,
        name,
        slug,
        sku_prefix,
        short_description,
        description,
        specifications,
        base_price,
        primary_image,
        status,
        is_featured,
        is_bestseller
     FROM products
     WHERE product_id = :product_id
     LIMIT 1'
);
$prodStmt->execute([':product_id' => $productId]);
$product = $prodStmt->fetch();

if (!is_array($product)) {
    setFlashMessage('error', 'Sneaker record not found.');
    redirectTo('/admin/products.php');
}

$categoriesStmt = $pdo->query(
    'SELECT category_id, name, slug
     FROM categories
     WHERE is_active = 1
     ORDER BY sort_order ASC, name ASC'
);
$categories = $categoriesStmt->fetchAll();

$varStmt = $pdo->prepare(
    'SELECT variant_id, size_label, color_name, color_hex, stock_qty, price_override, variant_sku AS sku, is_active
     FROM product_variants
     WHERE product_id = :product_id
     ORDER BY variant_id ASC'
);
$varStmt->execute([':product_id' => $productId]);
$existingVariants = $varStmt->fetchAll();

function slugifyEditName(string $raw): string
{
    $lower = strtolower(trim($raw));
    $clean = preg_replace('/[^a-z0-9]+/', '-', $lower) ?? '';
    return trim($clean, '-');
}

function resolveEditShoePreview(?string $imagePath): string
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

function handleEditImageUpload(array $fileInfo, array &$errors): ?string
{
    $errorCode = (int) ($fileInfo['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($errorCode !== UPLOAD_ERR_OK) {
        $errors['primary_image'] = 'Image upload failed (error code ' . $errorCode . ').';
        return null;
    }

    $tmpName = (string) ($fileInfo['tmp_name'] ?? '');
    $sizeBytes = (int) ($fileInfo['size'] ?? 0);

    if ($sizeBytes <= 0 || $sizeBytes > 5 * 1024 * 1024) {
        $errors['primary_image'] = 'Sneaker image must be between 1 byte and 5 MB.';
        return null;
    }

    if (!is_uploaded_file($tmpName)) {
        $errors['primary_image'] = 'Invalid uploaded file source.';
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmpName);

    $allowedMimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($allowedMimeToExt[$mime])) {
        $errors['primary_image'] = 'Only JPG, PNG, and WEBP images are allowed.';
        return null;
    }

    $uploadDir = APP_ROOT_PATH . DIRECTORY_SEPARATOR . 'asset' . DIRECTORY_SEPARATOR . 'shoes';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
        $errors['primary_image'] = 'Unable to create shoe upload directory.';
        return null;
    }

    $ext = $allowedMimeToExt[$mime];
    $fileName = 'shoe-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    $targetDiskPath = $uploadDir . DIRECTORY_SEPARATOR . $fileName;

    if (!move_uploaded_file($tmpName, $targetDiskPath)) {
        $errors['primary_image'] = 'Failed to save uploaded sneaker image.';
        return null;
    }

    return 'asset/shoes/' . $fileName;
}

$errors = [];
$input = [
    'name'              => (string) ($product['name'] ?? ''),
    'slug'              => (string) ($product['slug'] ?? ''),
    'category_id'       => (string) ($product['category_id'] ?? ''),
    'sku_prefix'        => (string) ($product['sku_prefix'] ?? ''),
    'base_price'        => (string) ($product['base_price'] ?? ''),
    'short_description' => (string) ($product['short_description'] ?? ''),
    'description'       => (string) ($product['description'] ?? ''),
    'specifications'    => (string) ($product['specifications'] ?? ''),
    'status'            => (string) ($product['status'] ?? 'active'),
    'is_featured'       => (int) ($product['is_featured'] ?? 0),
    'is_bestseller'     => (int) ($product['is_bestseller'] ?? 0),
];

$variantRowsForm = [];
foreach ($existingVariants as $ev) {
    $variantRowsForm[] = [
        'variant_id'     => (string) ($ev['variant_id'] ?? ''),
        'size_label'     => (string) ($ev['size_label'] ?? ''),
        'color_name'     => (string) ($ev['color_name'] ?? ''),
        'color_hex'      => (string) ($ev['color_hex'] ?: '#1f3d2b'),
        'stock_qty'      => (string) ($ev['stock_qty'] ?? '0'),
        'price_override' => $ev['price_override'] !== null ? (string) $ev['price_override'] : '',
        'is_active'      => (int) ($ev['is_active'] ?? 1),
    ];
}
if ($variantRowsForm === []) {
    $variantRowsForm[] = [
        'variant_id'     => '',
        'size_label'     => 'US 9',
        'color_name'     => 'Forest Green',
        'color_hex'      => '#1f3d2b',
        'stock_qty'      => '5',
        'price_override' => '',
        'is_active'      => 1,
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = (string) ($_POST['csrf_token'] ?? '');

    $input['name']              = trim((string) ($_POST['name'] ?? ''));
    $input['slug']              = trim((string) ($_POST['slug'] ?? ''));
    $input['category_id']       = trim((string) ($_POST['category_id'] ?? ''));
    $input['sku_prefix']        = strtoupper(trim((string) ($_POST['sku_prefix'] ?? '')));
    $input['base_price']        = trim((string) ($_POST['base_price'] ?? ''));
    $input['short_description'] = trim((string) ($_POST['short_description'] ?? ''));
    $input['description']       = trim((string) ($_POST['description'] ?? ''));
    $input['specifications']    = trim((string) ($_POST['specifications'] ?? ''));
    $input['status']            = strtolower(trim((string) ($_POST['status'] ?? 'active')));
    $input['is_featured']       = isset($_POST['is_featured']) ? 1 : 0;
    $input['is_bestseller']     = isset($_POST['is_bestseller']) ? 1 : 0;

    $rawVarIds = $_POST['variant_id'] ?? [];
    $rawSizes = $_POST['variant_size'] ?? [];
    $rawColors = $_POST['variant_color'] ?? [];
    $rawHexes = $_POST['variant_color_hex'] ?? [];
    $rawStocks = $_POST['variant_stock'] ?? [];
    $rawOverrides = $_POST['variant_price_override'] ?? [];
    $rawActives = $_POST['variant_active'] ?? [];

    $parsedVariants = [];
    if (is_array($rawSizes)) {
        $count = count($rawSizes);
        for ($i = 0; $i < $count; $i++) {
            $vid = trim((string) ($rawVarIds[$i] ?? ''));
            $sz = trim((string) ($rawSizes[$i] ?? ''));
            $cl = trim((string) ($rawColors[$i] ?? ''));
            $hx = trim((string) ($rawHexes[$i] ?? '#1f3d2b'));
            $stRaw = trim((string) ($rawStocks[$i] ?? '0'));
            $ovRaw = trim((string) ($rawOverrides[$i] ?? ''));
            $actVal = isset($rawActives[$i]) && (string) $rawActives[$i] === '1' ? 1 : 0;

            if ($vid === '' && $sz === '' && $cl === '' && $stRaw === '' && $ovRaw === '') {
                continue;
            }

            $parsedVariants[] = [
                'variant_id'     => $vid,
                'size_label'     => $sz,
                'color_name'     => $cl,
                'color_hex'      => $hx !== '' ? $hx : '#1f3d2b',
                'stock_qty'      => $stRaw,
                'price_override' => $ovRaw,
                'is_active'      => $actVal,
            ];
        }
    }

    if ($parsedVariants !== []) {
        $variantRowsForm = $parsedVariants;
    }

    if (!verifyCsrfToken($submittedCsrf)) {
        $errors['form'] = 'Invalid security token. Please refresh and try again.';
    }

    if ($input['name'] === '' || mb_strlen($input['name']) < 2 || mb_strlen($input['name']) > 150) {
        $errors['name'] = 'Sneaker name is required (2–150 characters).';
    }

    $finalSlug = $input['slug'] !== ''
        ? slugifyEditName($input['slug'])
        : slugifyEditName($input['name']);
    if ($finalSlug === '') {
        $errors['slug'] = 'Could not generate a valid slug.';
    }

    $categoryId = parsePositiveInt($input['category_id']);
    if ($categoryId === null) {
        $errors['category_id'] = 'Please select a valid category.';
    } else {
        $catCheck = $pdo->prepare('SELECT category_id FROM categories WHERE category_id = :id LIMIT 1');
        $catCheck->execute([':id' => $categoryId]);
        if ($catCheck->fetch() === false) {
            $errors['category_id'] = 'Selected category does not exist.';
        }
    }

    if (!in_array($input['status'], ['active', 'draft', 'archived'], true)) {
        $errors['status'] = 'Invalid status selected.';
    }

    $basePriceVal = filter_var($input['base_price'], FILTER_VALIDATE_FLOAT);
    if ($basePriceVal === false || (float) $basePriceVal <= 0) {
        $errors['base_price'] = 'Base price must be greater than 0.';
    }

    $validVariants = [];
    if ($parsedVariants === []) {
        $errors['variants'] = 'At least one size and color variant is required.';
    } else {
        foreach ($parsedVariants as $idx => $vRow) {
            $rowNum = $idx + 1;
            if ($vRow['size_label'] === '' || $vRow['color_name'] === '') {
                $errors['variants'] = "Variant #{$rowNum} requires both size and color.";
                break;
            }

            $qtyInt = filter_var($vRow['stock_qty'], FILTER_VALIDATE_INT);
            if ($qtyInt === false || (int) $qtyInt < 0) {
                $errors['variants'] = "Variant #{$rowNum} stock must be a non-negative integer.";
                break;
            }

            $overrideFloat = null;
            if ($vRow['price_override'] !== '') {
                $ovParsed = filter_var($vRow['price_override'], FILTER_VALIDATE_FLOAT);
                if ($ovParsed === false || (float) $ovParsed < 0) {
                    $errors['variants'] = "Variant #{$rowNum} price override must be valid.";
                    break;
                }
                $overrideFloat = round((float) $ovParsed, 2);
            }

            $validVariants[] = [
                'variant_id'     => parsePositiveInt($vRow['variant_id']),
                'size_label'     => $vRow['size_label'],
                'color_name'     => $vRow['color_name'],
                'color_hex'      => $vRow['color_hex'],
                'stock_qty'      => (int) $qtyInt,
                'price_override' => $overrideFloat,
                'is_active'      => (int) $vRow['is_active'],
            ];
        }
    }

    $uploadedImagePath = null;
    if (isset($_FILES['primary_image']) && is_array($_FILES['primary_image'])) {
        $uploadedImagePath = handleEditImageUpload($_FILES['primary_image'], $errors);
    }

    if ($errors === []) {
        try {
            $pdo->beginTransaction();

            $slugStmt = $pdo->prepare('SELECT product_id FROM products WHERE slug = :slug AND product_id <> :id LIMIT 1');
            $slugStmt->execute([
                ':slug' => $finalSlug,
                ':id'   => $productId,
            ]);
            if ($slugStmt->fetch() !== false) {
                $finalSlug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
            }

            $nextImagePath = $uploadedImagePath ?? (string) ($product['primary_image'] ?? 'asset/shoes/shoe-01.jpg');

            $updateProduct = $pdo->prepare(
                'UPDATE products
                 SET category_id = :category_id,
                     name = :name,
                     slug = :slug,
                     sku_prefix = :sku_prefix,
                     short_description = :short_description,
                     description = :description,
                     specifications = :specifications,
                     base_price = :base_price,
                     primary_image = :primary_image,
                     status = :status,
                     is_featured = :is_featured,
                     is_bestseller = :is_bestseller
                 WHERE product_id = :product_id'
            );

            $updateProduct->execute([
                ':category_id'       => $categoryId,
                ':name'              => $input['name'],
                ':slug'              => $finalSlug,
                ':sku_prefix'        => $input['sku_prefix'] !== '' ? $input['sku_prefix'] : null,
                ':short_description' => $input['short_description'] !== '' ? $input['short_description'] : null,
                ':description'       => $input['description'] !== '' ? $input['description'] : null,
                ':specifications'    => $input['specifications'] !== '' ? $input['specifications'] : null,
                ':base_price'        => number_format((float) $basePriceVal, 2, '.', ''),
                ':primary_image'     => $nextImagePath,
                ':status'            => $input['status'],
                ':is_featured'       => $input['is_featured'],
                ':is_bestseller'     => $input['is_bestseller'],
                ':product_id'        => $productId,
            ]);

            $updateVarStmt = $pdo->prepare(
                'UPDATE product_variants
                 SET size_label = :size_label,
                     color_name = :color_name,
                     color_hex = :color_hex,
                     stock_qty = :stock_qty,
                     price_override = :price_override,
                     is_active = :is_active
                 WHERE variant_id = :variant_id AND product_id = :product_id'
            );

            $insertVarStmt = $pdo->prepare(
                'INSERT INTO product_variants (
                    product_id,
                    variant_sku,
                    size_label,
                    color_name,
                    color_hex,
                    stock_qty,
                    price_override,
                    is_active
                 ) VALUES (
                    :product_id,
                    :variant_sku,
                    :size_label,
                    :color_name,
                    :color_hex,
                    :stock_qty,
                    :price_override,
                    :is_active
                 )'
            );

            foreach ($validVariants as $idx => $vRow) {
                $overrideSql = $vRow['price_override'] !== null
                    ? number_format($vRow['price_override'], 2, '.', '')
                    : null;

                if ($vRow['variant_id'] !== null) {
                    $updateVarStmt->execute([
                        ':size_label'     => $vRow['size_label'],
                        ':color_name'     => $vRow['color_name'],
                        ':color_hex'      => $vRow['color_hex'],
                        ':stock_qty'      => $vRow['stock_qty'],
                        ':price_override' => $overrideSql,
                        ':is_active'      => $vRow['is_active'],
                        ':variant_id'     => $vRow['variant_id'],
                        ':product_id'     => $productId,
                    ]);
                } else {
                    $skuGenerated = ($input['sku_prefix'] !== '' ? $input['sku_prefix'] : strtoupper($finalSlug)) . '-' . ($idx + 1) . '-' . strtoupper(bin2hex(random_bytes(1)));
                    $insertVarStmt->execute([
                        ':product_id'     => $productId,
                        ':variant_sku'    => $skuGenerated,
                        ':size_label'     => $vRow['size_label'],
                        ':color_name'     => $vRow['color_name'],
                        ':color_hex'      => $vRow['color_hex'],
                        ':stock_qty'      => $vRow['stock_qty'],
                        ':price_override' => $overrideSql,
                        ':is_active'      => $vRow['is_active'],
                    ]);
                }
            }

            $pdo->commit();

            setFlashMessage('success', 'Updated sneaker "' . $input['name'] . '" and its variants.');
            redirectTo('/admin/products.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($uploadedImagePath !== null) {
                $diskFile = APP_ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $uploadedImagePath);
                if (is_file($diskFile)) {
                    @unlink($diskFile);
                }
            }
            error_log('[Admin Product Edit Error] ' . $e->getMessage());
            $errors['form'] = 'Unable to update sneaker record right now.';
        }
    }
}

$flashMessages = getFlashMessages();
$currentPreviewSrc = resolveEditShoePreview($uploadedImagePath ?? ($product['primary_image'] ?? null));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Edit Sneaker &mdash; <?php echo e($brandName); ?></title>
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
      max-width: 1180px;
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
      padding: 1.5rem;
      box-shadow: 0 3px 12px rgba(22, 45, 32, 0.04);
      margin-bottom: 1.5rem;
    }

    .ops-panel__heading {
      font-family: 'Ledger', Georgia, serif;
      font-size: 1.2rem;
      color: #162d20;
      margin: 0 0 1rem;
      padding-bottom: 0.6rem;
      border-bottom: 1px solid #e7decb;
    }

    .ops-grid-2 {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 1rem;
    }

    .ops-grid-3 {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 1rem;
    }

    .variant-row-card {
      display: grid;
      grid-template-columns: repeat(6, minmax(0, 1fr));
      gap: 0.65rem;
      align-items: end;
      padding: 0.9rem;
      border: 1px solid #e2d8c5;
      border-radius: 6px;
      background-color: #faf6ed;
      margin-bottom: 0.75rem;
    }

    .edit-preview-img {
      width: 120px;
      aspect-ratio: 4 / 3;
      object-fit: cover;
      border-radius: 6px;
      border: 1px solid #d7ceb9;
      display: block;
    }

    @media (max-width: 960px) {
      .variant-row-card {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }

      .ops-grid-2,
      .ops-grid-3 {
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
    <header class="ops-topbar">
      <div>
        <p class="ops-topbar__kicker">Catalog Maintenance &bull; ID #<?php echo $productId; ?></p>
        <h2 class="ops-topbar__title">Edit Sneaker</h2>
      </div>
      <a href="<?php echo e(APP_BASE_URL); ?>/admin/products.php" class="btn btn--outline btn--sm">&larr; All Products</a>
    </header>

    <?php foreach ($flashMessages as $flash): ?>
      <div class="alert alert--info" role="status" style="margin-bottom: 1rem;">
        <?php echo e((string) ($flash['message'] ?? '')); ?>
      </div>
    <?php endforeach; ?>

    <?php if (!empty($errors['form'])): ?>
      <div class="alert alert--error" role="alert" style="margin-bottom: 1.25rem;">
        <?php echo e($errors['form']); ?>
      </div>
    <?php endif; ?>

    <form action="<?php echo e(APP_BASE_URL); ?>/admin/product-edit.php?id=<?php echo $productId; ?>" method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
      <input type="hidden" name="product_id" value="<?php echo $productId; ?>">

      <section class="ops-panel">
        <h3 class="ops-panel__heading">Core Sneaker Details</h3>

        <div class="ops-grid-2">
          <div class="form-group">
            <label for="edit-name" class="form-label">Sneaker Name</label>
            <input
              type="text"
              id="edit-name"
              name="name"
              class="form-control <?php echo !empty($errors['name']) ? 'is-invalid' : ''; ?>"
              value="<?php echo e($input['name']); ?>"
              required
            >
            <?php if (!empty($errors['name'])): ?>
              <p class="form-error"><?php echo e($errors['name']); ?></p>
            <?php endif; ?>
          </div>

          <div class="form-group">
            <label for="edit-slug" class="form-label">URL Slug</label>
            <input
              type="text"
              id="edit-slug"
              name="slug"
              class="form-control <?php echo !empty($errors['slug']) ? 'is-invalid' : ''; ?>"
              value="<?php echo e($input['slug']); ?>"
            >
            <?php if (!empty($errors['slug'])): ?>
              <p class="form-error"><?php echo e($errors['slug']); ?></p>
            <?php endif; ?>
          </div>
        </div>

        <div class="ops-grid-3">
          <div class="form-group">
            <label for="edit-category" class="form-label">Category</label>
            <select
              id="edit-category"
              name="category_id"
              class="form-control <?php echo !empty($errors['category_id']) ? 'is-invalid' : ''; ?>"
              required
            >
              <?php foreach ($categories as $cat): ?>
                <?php $cid = (string) $cat['category_id']; ?>
                <option value="<?php echo e($cid); ?>" <?php echo $input['category_id'] === $cid ? 'selected' : ''; ?>>
                  <?php echo e((string) $cat['name']); ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php if (!empty($errors['category_id'])): ?>
              <p class="form-error"><?php echo e($errors['category_id']); ?></p>
            <?php endif; ?>
          </div>

          <div class="form-group">
            <label for="edit-price" class="form-label">Base Price</label>
            <input
              type="number"
              step="0.01"
              min="0.01"
              id="edit-price"
              name="base_price"
              class="form-control <?php echo !empty($errors['base_price']) ? 'is-invalid' : ''; ?>"
              value="<?php echo e($input['base_price']); ?>"
              required
            >
            <?php if (!empty($errors['base_price'])): ?>
              <p class="form-error"><?php echo e($errors['base_price']); ?></p>
            <?php endif; ?>
          </div>

          <div class="form-group">
            <label for="edit-status" class="form-label">Status</label>
            <select id="edit-status" name="status" class="form-control">
              <option value="active" <?php echo $input['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
              <option value="draft" <?php echo $input['status'] === 'draft' ? 'selected' : ''; ?>>Draft</option>
              <option value="archived" <?php echo $input['status'] === 'archived' ? 'selected' : ''; ?>>Archived</option>
            </select>
          </div>
        </div>

        <div class="ops-grid-2" style="align-items: center;">
          <div class="form-group">
            <label for="edit-sku" class="form-label">SKU Prefix</label>
            <input
              type="text"
              id="edit-sku"
              name="sku_prefix"
              class="form-control"
              value="<?php echo e($input['sku_prefix']); ?>"
            >
          </div>

          <div class="form-group" style="display: flex; gap: 1rem; align-items: center;">
            <img src="<?php echo e($currentPreviewSrc); ?>" alt="<?php echo e($input['name']); ?>" class="edit-preview-img">
            <div style="flex: 1;">
              <label for="edit-image" class="form-label">Replace Primary Image (JPG, PNG, WEBP — max 5 MB)</label>
              <input
                type="file"
                id="edit-image"
                name="primary_image"
                class="form-control"
                accept="image/jpeg,image/png,image/webp"
              >
              <?php if (!empty($errors['primary_image'])): ?>
                <p class="form-error"><?php echo e($errors['primary_image']); ?></p>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div class="form-group">
          <label for="edit-short-desc" class="form-label">Short Editorial Summary</label>
          <input
            type="text"
            id="edit-short-desc"
            name="short_description"
            class="form-control"
            value="<?php echo e($input['short_description']); ?>"
          >
        </div>

        <div class="form-group">
          <label for="edit-desc" class="form-label">Full Description</label>
          <textarea id="edit-desc" name="description" rows="3" class="form-control"><?php echo e($input['description']); ?></textarea>
        </div>

        <div class="form-group">
          <label for="edit-specs" class="form-label">Specifications</label>
          <textarea id="edit-specs" name="specifications" rows="3" class="form-control"><?php echo e($input['specifications']); ?></textarea>
        </div>

        <div style="display: flex; gap: 1.5rem; flex-wrap: wrap;">
          <label style="display: inline-flex; align-items: center; gap: 0.45rem; cursor: pointer;">
            <input type="checkbox" name="is_featured" value="1" <?php echo $input['is_featured'] === 1 ? 'checked' : ''; ?>>
            <span>Mark as Featured</span>
          </label>
          <label style="display: inline-flex; align-items: center; gap: 0.45rem; cursor: pointer;">
            <input type="checkbox" name="is_bestseller" value="1" <?php echo $input['is_bestseller'] === 1 ? 'checked' : ''; ?>>
            <span>Mark as Bestseller</span>
          </label>
        </div>
      </section>

      <section class="ops-panel">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
          <h3 class="ops-panel__heading" style="margin: 0; border: none; padding: 0;">Sizes, Colors &amp; Stock Variants</h3>
          <button type="button" class="btn btn--outline btn--sm" data-add-edit-variant>+ Add New Variant</button>
        </div>

        <?php if (!empty($errors['variants'])): ?>
          <div class="alert alert--error" role="alert" style="margin-bottom: 1rem;">
            <?php echo e($errors['variants']); ?>
          </div>
        <?php endif; ?>

        <div data-edit-variant-rows>
          <?php foreach ($variantRowsForm as $vRow): ?>
            <div class="variant-row-card" data-variant-row>
              <input type="hidden" name="variant_id[]" value="<?php echo e((string) ($vRow['variant_id'] ?? '')); ?>">
              <div>
                <label class="form-label">Size</label>
                <input type="text" name="variant_size[]" class="form-control" value="<?php echo e((string) ($vRow['size_label'] ?? '')); ?>" required>
              </div>
              <div>
                <label class="form-label">Color Name</label>
                <input type="text" name="variant_color[]" class="form-control" value="<?php echo e((string) ($vRow['color_name'] ?? '')); ?>" required>
              </div>
              <div>
                <label class="form-label">Swatch Hex</label>
                <input type="color" name="variant_color_hex[]" class="form-control" style="height: 40px; padding: 0.2rem;" value="<?php echo e((string) ($vRow['color_hex'] ?? '#1f3d2b')); ?>">
              </div>
              <div>
                <label class="form-label">Stock Qty</label>
                <input type="number" min="0" name="variant_stock[]" class="form-control" value="<?php echo e((string) ($vRow['stock_qty'] ?? '0')); ?>" required>
              </div>
              <div>
                <label class="form-label">Price Override</label>
                <input type="number" step="0.01" min="0" name="variant_price_override[]" class="form-control" placeholder="Optional" value="<?php echo e((string) ($vRow['price_override'] ?? '')); ?>">
              </div>
              <div>
                <label class="form-label">Variant State</label>
                <select name="variant_active[]" class="form-control">
                  <option value="1" <?php echo ((int) ($vRow['is_active'] ?? 1)) === 1 ? 'selected' : ''; ?>>Active</option>
                  <option value="0" <?php echo ((int) ($vRow['is_active'] ?? 1)) === 0 ? 'selected' : ''; ?>>Inactive</option>
                </select>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>

      <div style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
        <button type="submit" class="btn btn--primary">Save Changes</button>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/products.php" class="btn btn--outline">Cancel</a>
      </div>
    </form>
  </main>

  <script>
    (function () {
      const container = document.querySelector('[data-edit-variant-rows]');
      const addBtn = document.querySelector('[data-add-edit-variant]');
      if (!container || !addBtn) return;

      addBtn.addEventListener('click', function () {
        const row = document.createElement('div');
        row.className = 'variant-row-card';
        row.setAttribute('data-variant-row', '');
        row.innerHTML = `
          <input type="hidden" name="variant_id[]" value="">
          <div>
            <label class="form-label">Size</label>
            <input type="text" name="variant_size[]" class="form-control" placeholder="US 11" required>
          </div>
          <div>
            <label class="form-label">Color Name</label>
            <input type="text" name="variant_color[]" class="form-control" placeholder="Cream" required>
          </div>
          <div>
            <label class="form-label">Swatch Hex</label>
            <input type="color" name="variant_color_hex[]" class="form-control" style="height: 40px; padding: 0.2rem;" value="#1f3d2b">
          </div>
          <div>
            <label class="form-label">Stock Qty</label>
            <input type="number" min="0" name="variant_stock[]" class="form-control" value="8" required>
          </div>
          <div>
            <label class="form-label">Price Override</label>
            <input type="number" step="0.01" min="0" name="variant_price_override[]" class="form-control" placeholder="Optional">
          </div>
          <div>
            <label class="form-label">Variant State</label>
            <select name="variant_active[]" class="form-control">
              <option value="1" selected>Active</option>
              <option value="0">Inactive</option>
            </select>
          </div>
        `;
        container.appendChild(row);
      });
    })();
  </script>
</body>
</html>
