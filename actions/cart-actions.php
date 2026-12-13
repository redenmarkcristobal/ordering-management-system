<?php
/**
 * Ordering-Management-System — Server-Authoritative Shopping Cart Handler
 * File: actions/cart-actions.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

initAppSession();

const CART_FLAT_SHIPPING_FEE = 150.00;
const CART_FREE_SHIPPING_THRESHOLD = 5000.00;

function isAjaxCartRequest(): bool
{
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    $requestedWith = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    return str_contains($accept, 'application/json') || $requestedWith === 'xmlhttprequest';
}

function resolveCartImage(?string $imagePath): string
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

/**
 * Re-validates every cart item against MySQL and computes authoritative prices/totals.
 *
 * @return array<string, mixed>
 */
function buildAuthoritativeCartSummary(PDO $pdo, array &$warnings = []): array
{
    $_SESSION['cart'] = is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : [];
    $items = [];
    $subtotal = 0.0;
    $totalItems = 0;

    foreach ($_SESSION['cart'] as $key => $entry) {
        if (!is_array($entry)) {
            unset($_SESSION['cart'][$key]);
            continue;
        }

        $productId = parsePositiveInt($entry['product_id'] ?? null);
        $variantId = parsePositiveInt($entry['variant_id'] ?? null);
        $qty = parsePositiveInt($entry['quantity'] ?? null) ?? 1;

        if ($productId === null) {
            unset($_SESSION['cart'][$key]);
            continue;
        }

        $pStmt = $pdo->prepare(
            'SELECT product_id, name, slug, sku_prefix, base_price, primary_image, status
             FROM products
             WHERE product_id = :product_id AND status = :status
             LIMIT 1'
        );
        $pStmt->execute([
            ':product_id' => $productId,
            ':status'     => 'active',
        ]);
        $productRow = $pStmt->fetch();

        if (!is_array($productRow)) {
            unset($_SESSION['cart'][$key]);
            $warnings[] = 'An unavailable sneaker was removed from your cart.';
            continue;
        }

        $unitPrice = round((float) $productRow['base_price'], 2);
        $sizeLabel = trim((string) ($entry['size'] ?? 'Standard'));
        $colorLabel = trim((string) ($entry['color'] ?? 'Default'));
        $sku = (string) ($productRow['sku_prefix'] ?? '');
        $maxStock = 99;

        if ($variantId !== null) {
            $vStmt = $pdo->prepare(
                'SELECT variant_id, size_label, color_name, stock_qty, price_override, variant_sku AS sku, is_active
                 FROM product_variants
                 WHERE variant_id = :variant_id AND product_id = :product_id
                 LIMIT 1'
            );
            $vStmt->execute([
                ':variant_id' => $variantId,
                ':product_id' => $productId,
            ]);
            $variantRow = $vStmt->fetch();

            if (!is_array($variantRow) || (int) ($variantRow['is_active'] ?? 0) !== 1) {
                unset($_SESSION['cart'][$key]);
                $warnings[] = 'A selected variant for ' . (string) $productRow['name'] . ' is no longer active.';
                continue;
            }

            $maxStock = max(0, (int) ($variantRow['stock_qty'] ?? 0));
            if ($maxStock <= 0) {
                unset($_SESSION['cart'][$key]);
                $warnings[] = (string) $productRow['name'] . ' (' . (string) $variantRow['size_label'] . ') went out of stock and was removed.';
                continue;
            }

            if ($qty > $maxStock) {
                $qty = $maxStock;
                $warnings[] = 'Quantity for ' . (string) $productRow['name'] . ' adjusted to available stock (' . $maxStock . ').';
            }

            if ($variantRow['price_override'] !== null && (float) $variantRow['price_override'] > 0) {
                $unitPrice = round((float) $variantRow['price_override'], 2);
            }

            $sizeLabel = (string) ($variantRow['size_label'] ?? $sizeLabel);
            $colorLabel = (string) ($variantRow['color_name'] ?? $colorLabel);
            $sku = (string) ($variantRow['sku'] ?: $sku);
        }

        $lineTotal = round($unitPrice * $qty, 2);
        $subtotal = round($subtotal + $lineTotal, 2);
        $totalItems += $qty;

        $canonicalKey = $variantId !== null ? ('v_' . $variantId) : ('p_' . $productId);
        $resolvedImg = resolveCartImage($productRow['primary_image'] ?? null);

        $normalizedItem = [
            'key'          => $canonicalKey,
            'product_id'   => $productId,
            'variant_id'   => $variantId,
            'name'         => (string) $productRow['name'],
            'slug'         => (string) $productRow['slug'],
            'size'         => $sizeLabel,
            'color'        => $colorLabel,
            'sku'          => $sku,
            'unit_price'   => $unitPrice,
            'unit_price_fmt' => formatMoney($unitPrice),
            'quantity'     => $qty,
            'max_stock'    => $maxStock,
            'line_total'   => $lineTotal,
            'line_total_fmt' => formatMoney($lineTotal),
            'image'        => $resolvedImg,
            'url'          => APP_BASE_URL . '/product.php?id=' . $productId . '&slug=' . urlencode((string) $productRow['slug']),
        ];

        $_SESSION['cart'][$canonicalKey] = [
            'product_id' => $productId,
            'variant_id' => $variantId,
            'name'       => $normalizedItem['name'],
            'slug'       => $normalizedItem['slug'],
            'size'       => $sizeLabel,
            'color'      => $colorLabel,
            'sku'        => $sku,
            'price'      => $unitPrice,
            'image'      => $resolvedImg,
            'quantity'   => $qty,
        ];

        if ((string) $key !== $canonicalKey) {
            unset($_SESSION['cart'][$key]);
        }

        $items[] = $normalizedItem;
    }

    $shipping = 0.0;
    if ($subtotal > 0) {
        $shipping = $subtotal >= CART_FREE_SHIPPING_THRESHOLD ? 0.0 : CART_FLAT_SHIPPING_FEE;
    }

    $grandTotal = round($subtotal + $shipping, 2);

    syncSessionCartToDb($pdo, $items);

    return [
        'items'            => $items,
        'item_count'       => $totalItems,
        'subtotal'         => $subtotal,
        'subtotal_fmt'     => formatMoney($subtotal),
        'shipping'         => $shipping,
        'shipping_fmt'     => $shipping === 0.0 && $subtotal > 0 ? 'FREE' : formatMoney($shipping),
        'grand_total'      => $grandTotal,
        'grand_total_fmt'  => formatMoney($grandTotal),
    ];
}

function syncSessionCartToDb(PDO $pdo, array $items): void
{
    try {
        $userId = isset($_SESSION['user']['user_id']) ? parsePositiveInt($_SESSION['user']['user_id']) : null;
        $sessionToken = session_id() ?: null;
        if ($userId === null && $sessionToken === null) {
            return;
        }

        $cartId = null;
        if ($userId !== null) {
            $stmt = $pdo->prepare('SELECT cart_id FROM carts WHERE user_id = :uid LIMIT 1');
            $stmt->execute([':uid' => $userId]);
            $cartId = $stmt->fetchColumn() ?: null;
        }
        if ($cartId === null && $sessionToken !== null) {
            $stmt = $pdo->prepare('SELECT cart_id FROM carts WHERE session_token = :tok LIMIT 1');
            $stmt->execute([':tok' => $sessionToken]);
            $cartId = $stmt->fetchColumn() ?: null;
        }

        if ($cartId === null) {
            if ($items === []) {
                return;
            }
            $ins = $pdo->prepare('INSERT INTO carts (user_id, session_token) VALUES (:uid, :tok)');
            $ins->execute([
                ':uid' => $userId,
                ':tok' => $userId !== null ? null : $sessionToken,
            ]);
            $cartId = (int) $pdo->lastInsertId();
        } else {
            $cartId = (int) $cartId;
        }

        $pdo->prepare('DELETE FROM cart_items WHERE cart_id = :cid')->execute([':cid' => $cartId]);

        if ($items !== []) {
            $insItem = $pdo->prepare(
                'INSERT INTO cart_items (cart_id, variant_id, quantity)
                 VALUES (:cid, :vid, :qty)
                 ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)'
            );
            foreach ($items as $item) {
                if (!empty($item['variant_id'])) {
                    $insItem->execute([
                        ':cid' => $cartId,
                        ':vid' => (int) $item['variant_id'],
                        ':qty' => (int) $item['quantity'],
                    ]);
                }
            }
        }
    } catch (Throwable $e) {
        error_log('[Cart DB Sync Error] ' . $e->getMessage());
    }
}

function respondCart(bool $ok, string $message, string $redirectTarget, int $httpStatus = 200, array $extra = []): never
{
    $pdo = getDBConnection();
    $warnings = [];
    $summary = buildAuthoritativeCartSummary($pdo, $warnings);

    if ($warnings !== [] && $ok) {
        $message = $message . ' (' . implode(' ', $warnings) . ')';
    }

    if (isAjaxCartRequest()) {
        http_response_code($httpStatus);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(array_merge([
            'ok'      => $ok,
            'message' => $message,
            'cart'    => $summary,
        ], $extra), JSON_UNESCAPED_SLASHES);
        exit;
    }

    setFlashMessage($ok ? 'success' : 'error', $message);
    redirectTo($redirectTarget);
}

$isDirectCartEndpoint = realpath(__FILE__) === realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));

if ($isDirectCartEndpoint) {
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    if (isAjaxCartRequest()) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => false, 'message' => 'Method not allowed.']);
        exit;
    }
    redirectTo('/cart.php');
}

$csrfToken = (string) ($_POST['csrf_token'] ?? '');
$action = strtolower(trim((string) ($_POST['action'] ?? '')));
$fallbackRedirect = '/cart.php';

if (!verifyCsrfToken($csrfToken)) {
    respondCart(false, 'Invalid security token. Please refresh and try again.', $fallbackRedirect, 403);
}

$pdo = getDBConnection();
$_SESSION['cart'] = is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : [];

try {
    switch ($action) {
        case 'add': {
            $productId = parsePositiveInt($_POST['product_id'] ?? null);
            $requestedQty = parsePositiveInt($_POST['quantity'] ?? 1) ?? 1;
            $sizeInput = trim((string) ($_POST['size'] ?? ''));
            $colorInput = trim((string) ($_POST['color'] ?? ''));
            $intent = strtolower(trim((string) ($_POST['intent'] ?? 'cart')));
            $targetAfterAdd = $intent === 'buy_now' ? '/checkout.php' : '/cart.php';

            if ($productId === null) {
                respondCart(false, 'Invalid sneaker selected.', '/shop.php', 400);
            }

            $pdo->beginTransaction();

            $pStmt = $pdo->prepare(
                'SELECT product_id, name, slug, sku_prefix, base_price, primary_image, status
                 FROM products
                 WHERE product_id = :product_id AND status = :status
                 LIMIT 1'
            );
            $pStmt->execute([
                ':product_id' => $productId,
                ':status'     => 'active',
            ]);
            $product = $pStmt->fetch();

            if (!is_array($product)) {
                $pdo->rollBack();
                respondCart(false, 'This sneaker is unavailable.', '/shop.php', 404);
            }

            $vStmt = $pdo->prepare(
                'SELECT variant_id, size_label, color_name, stock_qty, price_override, variant_sku AS sku
                 FROM product_variants
                 WHERE product_id = :product_id AND is_active = 1
                 ORDER BY variant_id ASC
                 FOR UPDATE'
            );
            $vStmt->execute([':product_id' => $productId]);
            $variants = $vStmt->fetchAll();

            $matchedVariant = null;
            if ($variants !== []) {
                foreach ($variants as $v) {
                    $vSize = trim((string) ($v['size_label'] ?? ''));
                    $vColor = trim((string) ($v['color_name'] ?? ''));

                    $okSize = ($sizeInput === '') || strcasecmp($vSize, $sizeInput) === 0;
                    $okColor = ($colorInput === '') || strcasecmp($vColor, $colorInput) === 0;

                    if ($okSize && $okColor && (int) ($v['stock_qty'] ?? 0) > 0) {
                        $matchedVariant = $v;
                        break;
                    }
                }

                if ($matchedVariant === null) {
                    foreach ($variants as $v) {
                        $vSize = trim((string) ($v['size_label'] ?? ''));
                        $vColor = trim((string) ($v['color_name'] ?? ''));
                        $okSize = ($sizeInput === '') || strcasecmp($vSize, $sizeInput) === 0;
                        $okColor = ($colorInput === '') || strcasecmp($vColor, $colorInput) === 0;
                        if ($okSize && $okColor) {
                            $matchedVariant = $v;
                            break;
                        }
                    }
                }

                if ($matchedVariant === null) {
                    $pdo->rollBack();
                    respondCart(false, 'The chosen size or color is not available.', '/product.php?id=' . $productId, 422);
                }

                $variantId = (int) $matchedVariant['variant_id'];
                $stockQty = max(0, (int) ($matchedVariant['stock_qty'] ?? 0));
                $cartKey = 'v_' . $variantId;
                $existingQty = (int) ($_SESSION['cart'][$cartKey]['quantity'] ?? 0);
                $nextQty = $existingQty + $requestedQty;

                if ($stockQty <= 0) {
                    $pdo->rollBack();
                    respondCart(false, 'Sorry, that sneaker variant is out of stock.', '/product.php?id=' . $productId, 422);
                }

                if ($nextQty > $stockQty) {
                    $pdo->rollBack();
                    respondCart(false, 'Only ' . $stockQty . ' pair(s) available in stock (' . $existingQty . ' already in your cart).', '/cart.php', 422);
                }

                $unitPrice = ($matchedVariant['price_override'] !== null && (float) $matchedVariant['price_override'] > 0)
                    ? round((float) $matchedVariant['price_override'], 2)
                    : round((float) $product['base_price'], 2);

                $_SESSION['cart'][$cartKey] = [
                    'product_id' => $productId,
                    'variant_id' => $variantId,
                    'name'       => (string) $product['name'],
                    'slug'       => (string) $product['slug'],
                    'size'       => (string) $matchedVariant['size_label'],
                    'color'      => (string) $matchedVariant['color_name'],
                    'sku'        => (string) ($matchedVariant['sku'] ?: $product['sku_prefix'] ?? ''),
                    'price'      => $unitPrice,
                    'image'      => resolveCartImage($product['primary_image'] ?? null),
                    'quantity'   => $nextQty,
                ];
            } else {
                $cartKey = 'p_' . $productId;
                $existingQty = (int) ($_SESSION['cart'][$cartKey]['quantity'] ?? 0);
                $nextQty = min(99, $existingQty + $requestedQty);

                $_SESSION['cart'][$cartKey] = [
                    'product_id' => $productId,
                    'variant_id' => null,
                    'name'       => (string) $product['name'],
                    'slug'       => (string) $product['slug'],
                    'size'       => $sizeInput !== '' ? $sizeInput : 'Standard',
                    'color'      => $colorInput !== '' ? $colorInput : 'Default',
                    'sku'        => (string) ($product['sku_prefix'] ?? ''),
                    'price'      => round((float) $product['base_price'], 2),
                    'image'      => resolveCartImage($product['primary_image'] ?? null),
                    'quantity'   => $nextQty,
                ];
            }

            $pdo->commit();
            respondCart(true, 'Added ' . (string) $product['name'] . ' to your cart.', $targetAfterAdd, 200, [
                'redirect' => APP_BASE_URL . $targetAfterAdd,
            ]);
        }

        case 'update_qty':
        case 'increase':
        case 'decrease': {
            $itemKey = trim((string) ($_POST['item_key'] ?? ''));
            if ($itemKey === '' || !isset($_SESSION['cart'][$itemKey]) || !is_array($_SESSION['cart'][$itemKey])) {
                respondCart(false, 'Cart item was not found.', '/cart.php', 404);
            }

            $currentEntry = $_SESSION['cart'][$itemKey];
            $currentQty = max(1, (int) ($currentEntry['quantity'] ?? 1));
            $productId = parsePositiveInt($currentEntry['product_id'] ?? null);
            $variantId = parsePositiveInt($currentEntry['variant_id'] ?? null);

            if ($productId === null) {
                unset($_SESSION['cart'][$itemKey]);
                respondCart(false, 'Invalid cart entry removed.', '/cart.php', 400);
            }

            if ($action === 'increase') {
                $desiredQty = $currentQty + 1;
            } elseif ($action === 'decrease') {
                $desiredQty = $currentQty - 1;
            } else {
                $rawQty = $_POST['quantity'] ?? null;
                $parsed = filter_var($rawQty, FILTER_VALIDATE_INT);
                if ($parsed === false || (int) $parsed < 0) {
                    respondCart(false, 'Please enter a valid quantity.', '/cart.php', 422);
                }
                $desiredQty = (int) $parsed;
            }

            if ($desiredQty <= 0) {
                unset($_SESSION['cart'][$itemKey]);
                respondCart(true, 'Item removed from your cart.', '/cart.php');
            }

            $pdo->beginTransaction();
            if ($variantId !== null) {
                $vStmt = $pdo->prepare(
                    'SELECT stock_qty, is_active
                     FROM product_variants
                     WHERE variant_id = :variant_id AND product_id = :product_id
                     FOR UPDATE'
                );
                $vStmt->execute([
                    ':variant_id' => $variantId,
                    ':product_id' => $productId,
                ]);
                $vRow = $vStmt->fetch();

                if (!is_array($vRow) || (int) ($vRow['is_active'] ?? 0) !== 1) {
                    $pdo->rollBack();
                    unset($_SESSION['cart'][$itemKey]);
                    respondCart(false, 'This variant is no longer available.', '/cart.php', 422);
                }

                $maxStock = max(0, (int) ($vRow['stock_qty'] ?? 0));
                if ($maxStock <= 0) {
                    $pdo->rollBack();
                    unset($_SESSION['cart'][$itemKey]);
                    respondCart(false, 'This item is now out of stock.', '/cart.php', 422);
                }

                if ($desiredQty > $maxStock) {
                    $pdo->rollBack();
                    respondCart(false, 'Only ' . $maxStock . ' pair(s) available in stock.', '/cart.php', 422);
                }
            } elseif ($desiredQty > 99) {
                $pdo->rollBack();
                respondCart(false, 'Maximum quantity per item is 99.', '/cart.php', 422);
            }
            $pdo->commit();

            $_SESSION['cart'][$itemKey]['quantity'] = $desiredQty;
            respondCart(true, 'Cart quantity updated.', '/cart.php');
        }

        case 'update_variant': {
            $itemKey = trim((string) ($_POST['item_key'] ?? ''));
            $newVariantId = parsePositiveInt($_POST['variant_id'] ?? null);

            if ($itemKey === '' || !isset($_SESSION['cart'][$itemKey]) || $newVariantId === null) {
                respondCart(false, 'Invalid variant selection.', '/cart.php', 400);
            }

            $entry = $_SESSION['cart'][$itemKey];
            $productId = parsePositiveInt($entry['product_id'] ?? null);
            $qty = max(1, (int) ($entry['quantity'] ?? 1));

            if ($productId === null) {
                respondCart(false, 'Invalid product in cart.', '/cart.php', 400);
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'SELECT pv.variant_id, pv.size_label, pv.color_name, pv.stock_qty, pv.price_override, pv.variant_sku AS sku,
                        p.name, p.slug, p.base_price, p.primary_image
                 FROM product_variants pv
                 INNER JOIN products p ON p.product_id = pv.product_id
                 WHERE pv.variant_id = :variant_id
                   AND pv.product_id = :product_id
                   AND pv.is_active = 1
                   AND p.status = :status
                 FOR UPDATE'
            );
            $stmt->execute([
                ':variant_id' => $newVariantId,
                ':product_id' => $productId,
                ':status'     => 'active',
            ]);
            $row = $stmt->fetch();

            if (!is_array($row)) {
                $pdo->rollBack();
                respondCart(false, 'Selected size/color is unavailable.', '/cart.php', 404);
            }

            $stockQty = max(0, (int) ($row['stock_qty'] ?? 0));
            if ($stockQty <= 0) {
                $pdo->rollBack();
                respondCart(false, 'Selected variant is out of stock.', '/cart.php', 422);
            }

            $finalQty = min($qty, $stockQty);
            $unitPrice = ($row['price_override'] !== null && (float) $row['price_override'] > 0)
                ? round((float) $row['price_override'], 2)
                : round((float) $row['base_price'], 2);

            unset($_SESSION['cart'][$itemKey]);
            $newKey = 'v_' . $newVariantId;
            $mergedQty = min($stockQty, (int) ($_SESSION['cart'][$newKey]['quantity'] ?? 0) + $finalQty);

            $_SESSION['cart'][$newKey] = [
                'product_id' => $productId,
                'variant_id' => $newVariantId,
                'name'       => (string) $row['name'],
                'slug'       => (string) $row['slug'],
                'size'       => (string) $row['size_label'],
                'color'      => (string) $row['color_name'],
                'sku'        => (string) ($row['sku'] ?? ''),
                'price'      => $unitPrice,
                'image'      => resolveCartImage($row['primary_image'] ?? null),
                'quantity'   => $mergedQty,
            ];
            $pdo->commit();

            respondCart(true, 'Updated size and color selection.', '/cart.php');
        }

        case 'remove': {
            $itemKey = trim((string) ($_POST['item_key'] ?? ''));
            if ($itemKey === '' || !isset($_SESSION['cart'][$itemKey])) {
                respondCart(false, 'Cart item was not found.', '/cart.php', 404);
            }

            unset($_SESSION['cart'][$itemKey]);
            respondCart(true, 'Removed sneaker from your cart.', '/cart.php');
        }

        case 'clear': {
            $_SESSION['cart'] = [];
            respondCart(true, 'Shopping cart cleared.', '/cart.php');
        }

        default: {
            respondCart(false, 'Unsupported cart action.', '/cart.php', 400);
        }
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[Cart Action Error] ' . $e->getMessage());
    respondCart(false, 'Unable to update your cart right now. Please try again.', '/cart.php', 500);
}
}
