<?php
/**
 * Ordering-Management-System — Administrator Add Sneaker & Variants
 * File: admin/product-add.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

requireAdmin('/admin/login.php');

$pdo = getDBConnection();
$adminUser = currentUser();
$brandName = defined('APP_NAME') ? APP_NAME : 'ANY STEP ANY STYLE';
$csrfToken = getCsrfToken();

$categoriesStmt = $pdo->query(
    'SELECT category_id, name, slug
     FROM categories
     WHERE is_active = 1
     ORDER BY sort_order ASC, name ASC'
);
$categories = $categoriesStmt->fetchAll();

$errors = [];
$input = [
    'name'              => '',
    'slug'              => '',
    'category_id'       => isset($categories[0]['category_id']) ? (string) $categories[0]['category_id'] : '',
    'sku_prefix'        => '',
    'base_price'        => '',
    'short_description' => '',
    'description'       => '',
    'specifications'    => '',
    'status'            => 'active',
    'is_featured'       => 0,
    'is_bestseller'     => 0,
];

$variantsInput = [
    ['size_label' => 'US 9',  'color_name' => 'Forest / Cream', 'color_hex' => '#1f3d2b', 'stock_qty' => '10', 'price_override' => '', 'sku' => ''],
    ['size_label' => 'US 10', 'color_name' => 'Forest / Cream', 'color_hex' => '#1f3d2b', 'stock_qty' => '10', 'price_override' => '', 'sku' => ''],
];

function slugifySneakerName(string $raw): string
{
    $lower = strtolower(trim($raw));
    $clean = preg_replace('/[^a-z0-9]+/', '-', $lower) ?? '';
    return trim($clean, '-');
}

function handleSneakerImageUpload(array $fileInfo, array &$errors): ?string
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

    $rawSizes = $_POST['variant_size'] ?? [];
    $rawColors = $_POST['variant_color'] ?? [];
    $rawHexes = $_POST['variant_color_hex'] ?? [];
    $rawStocks = $_POST['variant_stock'] ?? [];
    $rawOverrides = $_POST['variant_price_override'] ?? [];
    $rawSkus = $_POST['variant_sku'] ?? [];

    $parsedVariants = [];
    if (is_array($rawSizes)) {
        $count = count($rawSizes);
        for ($i = 0; $i < $count; $i++) {
            $sz = trim((string) ($rawSizes[$i] ?? ''));
            $cl = trim((string) ($rawColors[$i] ?? ''));
            $hx = trim((string) ($rawHexes[$i] ?? '#1f3d2b'));
            $stRaw = trim((string) ($rawStocks[$i] ?? '0'));
            $ovRaw = trim((string) ($rawOverrides[$i] ?? ''));
            $vkSku = strtoupper(trim((string) ($rawSkus[$i] ?? '')));

            if ($sz === '' && $cl === '' && $stRaw === '' && $ovRaw === '' && $vkSku === '') {
                continue;
            }

            $parsedVariants[] = [
                'size_label'     => $sz,
                'color_name'     => $cl,
                'color_hex'      => $hx !== '' ? $hx : '#1f3d2b',
                'stock_qty'      => $stRaw,
                'price_override' => $ovRaw,
                'sku'            => $vkSku,
            ];
        }
    }

    if ($parsedVariants !== []) {
        $variantsInput = $parsedVariants;
    }

    if (!verifyCsrfToken($submittedCsrf)) {
        $errors['form'] = 'Invalid security token. Please refresh and try again.';
    }

    if ($input['name'] === '' || mb_strlen($input['name']) < 2 || mb_strlen($input['name']) > 150) {
        $errors['name'] = 'Sneaker name is required (2–150 characters).';
    }

    $finalSlug = $input['slug'] !== ''
        ? slugifySneakerName($input['slug'])
        : slugifySneakerName($input['name']);

    if ($finalSlug === '') {
        $errors['slug'] = 'Could not generate a valid slug from the sneaker name.';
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
        $errors['status'] = 'Invalid product status selected.';
    }

    $basePriceVal = filter_var($input['base_price'], FILTER_VALIDATE_FLOAT);
    if ($basePriceVal === false || (float) $basePriceVal <= 0) {
        $errors['base_price'] = 'Base price must be greater than 0.';
    }

    $validVariantRows = [];
    if ($parsedVariants === []) {
        $errors['variants'] = 'Please add at least one size and color variant.';
    } else {
        foreach ($parsedVariants as $idx => $vRow) {
            $rowNum = $idx + 1;
            if ($vRow['size_label'] === '' || $vRow['color_name'] === '') {
                $errors['variants'] = "Variant #{$rowNum} requires both a size and a color.";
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
                    $errors['variants'] = "Variant #{$rowNum} price override must be a valid non-negative number.";
                    break;
                }
                $overrideFloat = round((float) $ovParsed, 2);
            }

            $validVariantRows[] = [
                'size_label'     => $vRow['size_label'],
                'color_name'     => $vRow['color_name'],
                'color_hex'      => $vRow['color_hex'],
                'stock_qty'      => (int) $qtyInt,
                'price_override' => $overrideFloat,
                'sku'            => $vRow['sku'] !== ''
                    ? $vRow['sku']
                    : ($input['sku_prefix'] !== '' ? $input['sku_prefix'] . '-' . ($idx + 1) : strtoupper($finalSlug) . '-' . ($idx + 1)),
            ];
        }
    }

    $uploadedImagePath = null;
    if (isset($_FILES['primary_image']) && is_array($_FILES['primary_image'])) {
        $uploadedImagePath = handleSneakerImageUpload($_FILES['primary_image'], $errors);
    }

    if ($errors === []) {
        try {
            $pdo->beginTransaction();

            // Ensure unique slug
            $slugCheck = $pdo->prepare('SELECT product_id FROM products WHERE slug = :slug LIMIT 1');
            $slugCheck->execute([':slug' => $finalSlug]);
            if ($slugCheck->fetch() !== false) {
                $finalSlug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
            }

            $resolvedPrimaryImage = $uploadedImagePath ?? 'asset/shoes/shoe-01.jpg';

            $resolvedSku = $input['sku_prefix'] !== '' ? $input['sku_prefix'] : ('SNK-' . strtoupper(bin2hex(random_bytes(3))));
            $insertProduct = $pdo->prepare(
                'INSERT INTO products (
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
                 ) VALUES (
                    :category_id,
                    :name,
                    :slug,
                    :sku_prefix,
                    :short_description,
                    :description,
                    :specifications,
                    :base_price,
                    :primary_image,
                    :status,
                    :is_featured,
                    :is_bestseller
                 )'
            );

            $insertProduct->execute([
                ':category_id'       => $categoryId,
                ':name'              => $input['name'],
                ':slug'              => $finalSlug,
                ':sku_prefix'        => $input['sku_prefix'] !== '' ? $input['sku_prefix'] : $resolvedSku,
                ':short_description' => $input['short_description'] !== '' ? $input['short_description'] : null,
                ':description'       => $input['description'] !== '' ? $input['description'] : null,
                ':specifications'    => $input['specifications'] !== '' ? $input['specifications'] : null,
                ':base_price'        => number_format((float) $basePriceVal, 2, '.', ''),
                ':primary_image'     => $resolvedPrimaryImage,
                ':status'            => $input['status'],
                ':is_featured'       => $input['is_featured'],
                ':is_bestseller'     => $input['is_bestseller'],
            ]);

            $newProductId = (int) $pdo->lastInsertId();

            $insertVariant = $pdo->prepare(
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
                    1
                 )'
            );

            foreach ($validVariantRows as $vIdx => $vRow) {
                $varSku = $vRow['sku'] !== '' ? $vRow['sku'] : ($resolvedSku . '-V' . ($vIdx + 1) . '-' . strtoupper(bin2hex(random_bytes(2))));
                $insertVariant->execute([
                    ':product_id'     => $newProductId,
                    ':variant_sku'    => $varSku,
                    ':size_label'     => $vRow['size_label'],
                    ':color_name'     => $vRow['color_name'],
                    ':color_hex'      => $vRow['color_hex'],
                    ':stock_qty'      => $vRow['stock_qty'],
                    ':price_override' => $vRow['price_override'] !== null
                        ? number_format($vRow['price_override'], 2, '.', '')
                        : null,
                ]);
            }

            $pdo->commit();

            setFlashMessage('success', 'Sneaker "' . $input['name'] . '" created with ' . count($validVariantRows) . ' variant(s).');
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
            error_log('[Admin Product Add Error] ' . $e->getMessage());
            $errors['form'] = 'Unable to save sneaker to database. Please verify your inputs and try again.';
        }
    }
}

$flashMessages = getFlashMessages();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Add Sneaker &mdash; <?php echo e($brandName); ?></title>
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
      grid-template-columns: repeat(5, minmax(0, 1fr)) auto;
      gap: 0.65rem;
      align-items: end;
      padding: 0.9rem;
      border: 1px solid #e2d8c5;
      border-radius: 6px;
      background-color: #faf6ed;
      margin-bottom: 0.75rem;
    }

    @media (max-width: 900px) {
      .variant-row-card {
        grid-template-columns: 1fr 1fr;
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
        <p class="ops-topbar__kicker">Catalog Creation</p>
        <h2 class="ops-topbar__title">Add New Sneaker</h2>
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

    <form action="<?php echo e(APP_BASE_URL); ?>/admin/product-add.php" method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">

      <section class="ops-panel">
        <h3 class="ops-panel__heading">Core Sneaker Details</h3>

        <div class="ops-grid-2">
          <div class="form-group">
            <label for="prod-name" class="form-label">Sneaker Name</label>
            <input
              type="text"
              id="prod-name"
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
            <label for="prod-slug" class="form-label">URL Slug (Optional — auto-generated if blank)</label>
            <input
              type="text"
              id="prod-slug"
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
            <label for="prod-category" class="form-label">Category</label>
            <select
              id="prod-category"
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
            <label for="prod-price" class="form-label">Base Price</label>
            <input
              type="number"
              step="0.01"
              min="0.01"
              id="prod-price"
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
            <label for="prod-status" class="form-label">Status</label>
            <select id="prod-status" name="status" class="form-control">
              <option value="active" <?php echo $input['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
              <option value="draft" <?php echo $input['status'] === 'draft' ? 'selected' : ''; ?>>Draft</option>
              <option value="archived" <?php echo $input['status'] === 'archived' ? 'selected' : ''; ?>>Archived</option>
            </select>
          </div>
        </div>

        <div class="ops-grid-2">
          <div class="form-group">
            <label for="prod-sku" class="form-label">SKU Prefix (Optional)</label>
            <input
              type="text"
              id="prod-sku"
              name="sku_prefix"
              class="form-control"
              placeholder="e.g. SNK-TER"
              value="<?php echo e($input['sku_prefix']); ?>"
            >
          </div>

          <div class="form-group">
            <label for="prod-image" class="form-label">Primary Sneaker Image (JPG, PNG, WEBP — max 5 MB)</label>
            <input
              type="file"
              id="prod-image"
              name="primary_image"
              class="form-control"
              accept="image/jpeg,image/png,image/webp"
            >
            <?php if (!empty($errors['primary_image'])): ?>
              <p class="form-error"><?php echo e($errors['primary_image']); ?></p>
            <?php endif; ?>
          </div>
        </div>

        <div class="form-group">
          <label for="prod-short-desc" class="form-label">Short Editorial Summary</label>
          <input
            type="text"
            id="prod-short-desc"
            name="short_description"
            class="form-control"
            value="<?php echo e($input['short_description']); ?>"
          >
        </div>

        <div class="form-group">
          <label for="prod-desc" class="form-label">Full Description</label>
          <textarea id="prod-desc" name="description" rows="3" class="form-control"><?php echo e($input['description']); ?></textarea>
        </div>

        <div class="form-group">
          <label for="prod-specs" class="form-label">Specifications (One per line, e.g. Upper: Full-grain leather)</label>
          <textarea id="prod-specs" name="specifications" rows="3" class="form-control"><?php echo e($input['specifications']); ?></textarea>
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
          <button type="button" class="btn btn--outline btn--sm" data-add-variant-row>+ Add Variant Row</button>
        </div>

        <?php if (!empty($errors['variants'])): ?>
          <div class="alert alert--error" role="alert" style="margin-bottom: 1rem;">
            <?php echo e($errors['variants']); ?>
          </div>
        <?php endif; ?>

        <div data-variant-rows>
          <?php foreach ($variantsInput as $vRow): ?>
            <div class="variant-row-card" data-variant-row>
              <div>
                <label class="form-label">Size</label>
                <input type="text" name="variant_size[]" class="form-control" placeholder="US 9" value="<?php echo e((string) ($vRow['size_label'] ?? '')); ?>" required>
              </div>
              <div>
                <label class="form-label">Color Name</label>
                <input type="text" name="variant_color[]" class="form-control" placeholder="Forest Green" value="<?php echo e((string) ($vRow['color_name'] ?? '')); ?>" required>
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
                <button type="button" class="btn btn--ghost btn--sm" data-remove-variant-row style="color: #9e2626;">Remove</button>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>

      <div style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
        <button type="submit" class="btn btn--primary">Create Sneaker</button>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/products.php" class="btn btn--outline">Cancel</a>
      </div>
    </form>
  </main>

  <script>
    (function () {
      const container = document.querySelector('[data-variant-rows]');
      const addBtn = document.querySelector('[data-add-variant-row]');
      if (!container || !addBtn) return;

      function bindRemoveButtons() {
        const rows = container.querySelectorAll('[data-variant-row]');
        rows.forEach((row) => {
          const btn = row.querySelector('[data-remove-variant-row]');
          if (!btn) return;
          btn.onclick = function () {
            if (container.querySelectorAll('[data-variant-row]').length > 1) {
              row.remove();
            }
          };
        });
      }

      addBtn.addEventListener('click', function () {
        const template = document.createElement('div');
        template.className = 'variant-row-card';
        template.setAttribute('data-variant-row', '');
        template.innerHTML = `
          <div>
            <label class="form-label">Size</label>
            <input type="text" name="variant_size[]" class="form-control" placeholder="US 10.5" required>
          </div>
          <div>
            <label class="form-label">Color Name</label>
            <input type="text" name="variant_color[]" class="form-control" placeholder="Terracotta" required>
          </div>
          <div>
            <label class="form-label">Swatch Hex</label>
            <input type="color" name="variant_color_hex[]" class="form-control" style="height: 40px; padding: 0.2rem;" value="#b84a27">
          </div>
          <div>
            <label class="form-label">Stock Qty</label>
            <input type="number" min="0" name="variant_stock[]" class="form-control" value="5" required>
          </div>
          <div>
            <label class="form-label">Price Override</label>
            <input type="number" step="0.01" min="0" name="variant_price_override[]" class="form-control" placeholder="Optional">
          </div>
          <div>
            <button type="button" class="btn btn--ghost btn--sm" data-remove-variant-row style="color: #9e2626;">Remove</button>
          </div>
        `;
        container.appendChild(template);
        bindRemoveButtons();
      });

      bindRemoveButtons();
    })();
  </script>
</body>
</html>
