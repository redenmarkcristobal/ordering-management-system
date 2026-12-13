<?php
/**
 * Ordering-Management-System — Transactional Checkout & Order Processor
 * File: actions/checkout-actions.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/cart-actions.php';

initAppSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectTo('/checkout.php');
}

if (!verifyActiveSessionUser()) {
    $_SESSION['_oms_customer_intended_url'] = '/checkout.php';
    setFlashMessage('error', 'Please sign in to place your order.');
    redirectTo('/login.php');
}

$csrfToken = (string) ($_POST['csrf_token'] ?? '');
$submittedCheckoutToken = (string) ($_POST['checkout_token'] ?? '');

$customerName         = trim((string) ($_POST['customer_name'] ?? ''));
$email                = strtolower(trim((string) ($_POST['email'] ?? '')));
$phone                = trim((string) ($_POST['phone'] ?? ''));
$deliveryAddress      = trim((string) ($_POST['delivery_address'] ?? ''));
$cityMunicipality     = trim((string) ($_POST['city_municipality'] ?? ''));
$province             = trim((string) ($_POST['province'] ?? ''));
$postalCode           = trim((string) ($_POST['postal_code'] ?? ''));
$deliveryInstructions = trim((string) ($_POST['delivery_instructions'] ?? ''));
$paymentMethod        = strtolower(trim((string) ($_POST['payment_method'] ?? 'cod')));

$_SESSION['_oms_checkout_input'] = [
    'customer_name'         => $customerName,
    'email'                 => $email,
    'phone'                 => $phone,
    'delivery_address'      => $deliveryAddress,
    'city_municipality'     => $cityMunicipality,
    'province'              => $province,
    'postal_code'           => $postalCode,
    'delivery_instructions' => $deliveryInstructions,
    'payment_method'        => 'cod',
];

$errors = [];

if (!verifyCsrfToken($csrfToken)) {
    $errors['form'] = 'Invalid security token. Please refresh checkout and try again.';
}

// 13. Prevent duplicate submissions via one-time session checkout token
$sessionCheckoutToken = (string) ($_SESSION['_oms_checkout_token'] ?? '');
if (
    $sessionCheckoutToken === '' ||
    $submittedCheckoutToken === '' ||
    !hash_equals($sessionCheckoutToken, $submittedCheckoutToken)
) {
    $errors['form'] = 'This checkout request was already submitted or expired. Please review your orders or refresh checkout.';
}

// 1. Validate customer information
if ($customerName === '') {
    $errors['customer_name'] = 'Customer name is required.';
} elseif (mb_strlen($customerName) < 2 || mb_strlen($customerName) > 120) {
    $errors['customer_name'] = 'Customer name must be between 2 and 120 characters.';
}

if ($email === '') {
    $errors['email'] = 'Email address is required.';
} elseif (!isValidEmail($email)) {
    $errors['email'] = 'Please enter a valid email address.';
} elseif (mb_strlen($email) > 150) {
    $errors['email'] = 'Email address cannot exceed 150 characters.';
}

if ($phone === '') {
    $errors['phone'] = 'Phone number is required.';
} elseif (!preg_match('/^[0-9+\-\s()]{7,30}$/', $phone)) {
    $errors['phone'] = 'Please enter a valid phone number (7–30 characters).';
}

if ($deliveryAddress === '') {
    $errors['delivery_address'] = 'Delivery address is required.';
} elseif (mb_strlen($deliveryAddress) < 5 || mb_strlen($deliveryAddress) > 255) {
    $errors['delivery_address'] = 'Delivery address must be between 5 and 255 characters.';
}

if ($cityMunicipality === '') {
    $errors['city_municipality'] = 'City or municipality is required.';
} elseif (mb_strlen($cityMunicipality) > 100) {
    $errors['city_municipality'] = 'City or municipality cannot exceed 100 characters.';
}

if ($province === '') {
    $errors['province'] = 'Province is required.';
} elseif (mb_strlen($province) > 100) {
    $errors['province'] = 'Province cannot exceed 100 characters.';
}

if ($postalCode === '') {
    $errors['postal_code'] = 'Postal code is required.';
} elseif (!preg_match('/^[A-Za-z0-9\-\s]{3,16}$/', $postalCode)) {
    $errors['postal_code'] = 'Please enter a valid postal code.';
}

if (mb_strlen($deliveryInstructions) > 500) {
    $errors['delivery_instructions'] = 'Delivery instructions cannot exceed 500 characters.';
}

if ($paymentMethod !== 'cod') {
    $paymentMethod = 'cod';
}

// 2. Retrieve actual cart
$rawCart = is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : [];
if ($rawCart === []) {
    $errors['form'] = 'Your cart is empty. Add sneakers before placing an order.';
}

if ($errors !== []) {
    $_SESSION['_oms_checkout_errors'] = $errors;
    redirectTo('/checkout.php');
}

function generateUniqueOrderReference(PDO $pdo): string
{
    $checkStmt = $pdo->prepare('SELECT order_id FROM orders WHERE order_number = :order_number LIMIT 1');

    for ($attempt = 0; $attempt < 10; $attempt++) {
        $randomSuffix = strtoupper(bin2hex(random_bytes(3)));
        $ref = 'ORD-' . date('Ymd') . '-' . $randomSuffix;
        $checkStmt->execute([':order_number' => $ref]);
        if ($checkStmt->fetch() === false) {
            return $ref;
        }
    }

    return 'ORD-' . date('YmdHis') . '-' . random_int(100, 999);
}

$pdo = getDBConnection();

try {
    $pdo->beginTransaction();

    $verifiedLineItems = [];
    $subtotal = 0.0;

    foreach ($rawCart as $cartKey => $entry) {
        if (!is_array($entry)) {
            continue;
        }

        $productId = parsePositiveInt($entry['product_id'] ?? null);
        $variantId = parsePositiveInt($entry['variant_id'] ?? null);
        $qty = parsePositiveInt($entry['quantity'] ?? null);

        if ($productId === null || $qty === null || $qty < 1) {
            throw new RuntimeException('Invalid cart entry detected.');
        }

        // Lock product row and ensure active status
        $pStmt = $pdo->prepare(
            'SELECT product_id, name, sku_prefix, base_price, status
             FROM products
             WHERE product_id = :product_id AND status = :status
             FOR UPDATE'
        );
        $pStmt->execute([
            ':product_id' => $productId,
            ':status'     => 'active',
        ]);
        $productRow = $pStmt->fetch();

        if (!is_array($productRow)) {
            throw new RuntimeException('One of the sneakers in your cart is no longer available.');
        }

        $unitPrice = round((float) $productRow['base_price'], 2);
        $sizeLabel = trim((string) ($entry['size'] ?? 'Standard'));
        $colorLabel = trim((string) ($entry['color'] ?? 'Default'));
        $sku = (string) ($productRow['sku_prefix'] ?? '');

        // 3 & 4. Validate product variations and recheck inventory inside transaction
        if ($variantId !== null) {
            $vStmt = $pdo->prepare(
                'SELECT variant_id, size_label, color_name, stock_qty, price_override, variant_sku AS sku, is_active
                 FROM product_variants
                 WHERE variant_id = :variant_id AND product_id = :product_id
                 FOR UPDATE'
            );
            $vStmt->execute([
                ':variant_id' => $variantId,
                ':product_id' => $productId,
            ]);
            $variantRow = $vStmt->fetch();

            if (!is_array($variantRow) || (int) ($variantRow['is_active'] ?? 0) !== 1) {
                throw new RuntimeException('Selected size/color for ' . (string) $productRow['name'] . ' is unavailable.');
            }

            $stockQty = (int) ($variantRow['stock_qty'] ?? 0);
            if ($stockQty < $qty) {
                throw new RuntimeException(
                    'Insufficient stock for ' . (string) $productRow['name'] .
                    ' (' . (string) $variantRow['size_label'] . ' / ' . (string) $variantRow['color_name'] . '). Available: ' . $stockQty . '.'
                );
            }

            if ($variantRow['price_override'] !== null && (float) $variantRow['price_override'] > 0) {
                $unitPrice = round((float) $variantRow['price_override'], 2);
            }

            $sizeLabel = (string) ($variantRow['size_label'] ?: $sizeLabel);
            $colorLabel = (string) ($variantRow['color_name'] ?: $colorLabel);
            $sku = (string) ($variantRow['sku'] ?: $sku);
        }

        // 5. Recalculate prices from authoritative DB data
        $lineTotal = round($unitPrice * $qty, 2);
        $subtotal = round($subtotal + $lineTotal, 2);

        $verifiedLineItems[] = [
            'cart_key'   => (string) $cartKey,
            'product_id' => $productId,
            'variant_id' => $variantId,
            'name'       => (string) $productRow['name'],
            'sku'        => $sku,
            'size'       => $sizeLabel,
            'color'      => $colorLabel,
            'qty'        => $qty,
            'unit_price' => $unitPrice,
            'line_total' => $lineTotal,
        ];
    }

    if ($verifiedLineItems === []) {
        throw new RuntimeException('No valid sneaker items remained in your cart.');
    }

    // 6. Calculate shipping and grand total
    $shippingFee = $subtotal >= CART_FREE_SHIPPING_THRESHOLD ? 0.00 : CART_FLAT_SHIPPING_FEE;
    $grandTotal = round($subtotal + $shippingFee, 2);

    // 11. Generate unique order reference
    $orderReference = generateUniqueOrderReference($pdo);
    $currentUser = currentUser();
    $userId = isset($currentUser['user_id']) ? parsePositiveInt($currentUser['user_id']) : null;

    // 7. Create the order
    $insertOrderStmt = $pdo->prepare(
        'INSERT INTO orders (
            order_number,
            user_id,
            customer_name,
            customer_email,
            customer_phone,
            shipping_address,
            city_municipality,
            province,
            postal_code,
            delivery_instructions,
            payment_method,
            payment_status,
            order_status,
            subtotal,
            shipping_fee,
            total_amount
         ) VALUES (
            :order_number,
            :user_id,
            :customer_name,
            :customer_email,
            :customer_phone,
            :shipping_address,
            :city_municipality,
            :province,
            :postal_code,
            :delivery_instructions,
            :payment_method,
            :payment_status,
            :order_status,
            :subtotal,
            :shipping_fee,
            :total_amount
         )'
    );

    $insertOrderStmt->execute([
        ':order_number'          => $orderReference,
        ':user_id'               => $userId,
        ':customer_name'         => $customerName,
        ':customer_email'        => $email,
        ':customer_phone'        => $phone,
        ':shipping_address'      => $deliveryAddress,
        ':city_municipality'     => $cityMunicipality,
        ':province'              => $province,
        ':postal_code'           => $postalCode,
        ':delivery_instructions' => $deliveryInstructions !== '' ? $deliveryInstructions : null,
        ':payment_method'        => 'cod',
        ':payment_status'        => 'pending',
        ':order_status'          => 'pending',
        ':subtotal'              => number_format($subtotal, 2, '.', ''),
        ':shipping_fee'          => number_format($shippingFee, 2, '.', ''),
        ':total_amount'          => number_format($grandTotal, 2, '.', ''),
    ]);

    $orderId = (int) $pdo->lastInsertId();

    // 8, 9 & 10. Create order items (recording size & color) and update inventory
    $insertItemStmt = $pdo->prepare(
        'INSERT INTO order_items (
            order_id,
            product_id,
            variant_id,
            product_name,
            sku,
            size_label,
            color_name,
            quantity,
            unit_price,
            line_total
         ) VALUES (
            :order_id,
            :product_id,
            :variant_id,
            :product_name,
            :sku,
            :size_label,
            :color_name,
            :quantity,
            :unit_price,
            :line_total
         )'
    );

    $decrementVariantStmt = $pdo->prepare(
        'UPDATE product_variants
         SET stock_qty = stock_qty - :qty
         WHERE variant_id = :variant_id AND stock_qty >= :qty_check'
    );

    $invLogStmt = $pdo->prepare(
        'INSERT INTO inventory_logs (variant_id, changed_by_user_id, movement_type, quantity_delta, stock_after, reference_note)
         SELECT variant_id, :uid, :mtype, :delta, stock_qty, :note
         FROM product_variants WHERE variant_id = :vid'
    );

    foreach ($verifiedLineItems as $line) {
        $insertItemStmt->execute([
            ':order_id'     => $orderId,
            ':product_id'   => $line['product_id'],
            ':variant_id'   => $line['variant_id'],
            ':product_name' => $line['name'],
            ':sku'          => $line['sku'],
            ':size_label'   => $line['size'],
            ':color_name'   => $line['color'],
            ':quantity'     => $line['qty'],
            ':unit_price'   => number_format($line['unit_price'], 2, '.', ''),
            ':line_total'   => number_format($line['line_total'], 2, '.', ''),
        ]);

        if ($line['variant_id'] !== null) {
            $decrementVariantStmt->execute([
                ':qty'        => $line['qty'],
                ':variant_id' => $line['variant_id'],
                ':qty_check'  => $line['qty'],
            ]);
            if ($decrementVariantStmt->rowCount() !== 1) {
                throw new RuntimeException('Inventory conflict occurred while reserving ' . $line['name'] . '.');
            }
            $invLogStmt->execute([
                ':uid'   => $userId,
                ':mtype' => 'order_deduction',
                ':delta' => -((int) $line['qty']),
                ':note'  => 'Order ' . $orderReference,
                ':vid'   => $line['variant_id'],
            ]);
        }
    }

    $pdo->prepare(
        'INSERT INTO order_status_history (order_id, changed_by_user_id, old_status, new_status, remark)
         VALUES (:oid, :uid, NULL, :new_status, :remark)'
    )->execute([
        ':oid'        => $orderId,
        ':uid'        => $userId,
        ':new_status' => 'pending',
        ':remark'     => 'Order placed via Cash on Delivery.',
    ]);

    $pdo->commit();

    // 12 & 13. Clear purchased cart items and consume single-use checkout token
    foreach ($verifiedLineItems as $line) {
        unset($_SESSION['cart'][$line['cart_key']]);
    }
    syncSessionCartToDb($pdo, []);
    unset($_SESSION['_oms_checkout_token'], $_SESSION['_oms_checkout_input'], $_SESSION['_oms_checkout_errors']);

    $_SESSION['_oms_last_order_ref'] = $orderReference;
    setFlashMessage('success', 'Order ' . $orderReference . ' placed with Cash on Delivery.');
    redirectTo('/receipt.php?ref=' . urlencode($orderReference));
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('[Checkout Error] ' . $e->getMessage());

    $message = $e instanceof RuntimeException
        ? $e->getMessage()
        : 'Unable to complete your order right now. No stock or charges were modified.';

    $_SESSION['_oms_checkout_errors'] = ['form' => $message];
    redirectTo('/checkout.php');
}
