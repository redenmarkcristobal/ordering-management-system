<?php
/**
 * Ordering-Management-System — Shared Document Head & Top Header
 * File: includes/header.php
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

$pageTitle = $pageTitle ?? APP_NAME;
$pageDescription = $pageDescription ?? APP_TAGLINE;
$activePage = $activePage ?? '';
$bodyClass = $bodyClass ?? '';
$flashMessages = consumeFlashMessages();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="<?php echo e($pageDescription); ?>">
  <title><?php echo e($pageTitle); ?> | <?php echo e(APP_NAME); ?></title>

  <link rel="stylesheet" href="<?php echo e(APP_BASE_URL); ?>/asset/font/satoshi/satoshi.css">
  <link rel="stylesheet" href="<?php echo e(APP_BASE_URL); ?>/css/variables.css">
  <link rel="stylesheet" href="<?php echo e(APP_BASE_URL); ?>/css/typography.css">
  <link rel="stylesheet" href="<?php echo e(APP_BASE_URL); ?>/css/components.css">
  <link rel="stylesheet" href="<?php echo e(APP_BASE_URL); ?>/css/responsive.css">
  <?php if (!empty($pageStylesheets) && is_array($pageStylesheets)): ?>
    <?php foreach ($pageStylesheets as $stylesheet): ?>
      <?php if (is_string($stylesheet) && $stylesheet !== ''): ?>
        <link rel="stylesheet" href="<?php echo e(APP_BASE_URL . (str_starts_with($stylesheet, '/') ? $stylesheet : '/' . $stylesheet)); ?>">
      <?php endif; ?>
    <?php endforeach; ?>
  <?php endif; ?>
</head>
<body class="<?php echo e(trim($bodyClass)); ?>">
  <header class="site-header" role="banner">
    <div class="container site-header__inner">
      <a class="brand-wordmark" href="<?php echo e(APP_BASE_URL); ?>/index.php" aria-label="<?php echo e(APP_NAME); ?>">
        <?php echo renderBrandWordmark('dark'); ?>
      </a>

      <?php require __DIR__ . '/navigation.php'; ?>
    </div>
  </header>

  <?php
    $visibleFlashMessages = array_values(array_filter(
        $flashMessages,
        static fn (array $flash): bool => ($flash['type'] ?? 'warning') !== 'success'
    ));
  ?>
  <?php if ($visibleFlashMessages !== []): ?>
    <div class="container" style="padding-top: var(--space-4);">
      <?php foreach ($visibleFlashMessages as $flash): ?>
        <?php
          $alertClass = match ($flash['type'] ?? 'warning') {
              'error'   => 'alert--error',
              default   => 'alert--warning',
          };
        ?>
        <div class="alert <?php echo e($alertClass); ?>" role="status">
          <?php echo e((string) ($flash['message'] ?? '')); ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>