<?php
/**
 * Ordering-Management-System — Administrator Order Status Update & History Logger
 * File: admin/order-update.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

requireAdmin('/admin/login.php');

const ALLOWED_ADMIN_ORDER_STATUSES = [
    'pending'          => 'Pending',
    'confirmed'        => 'Confirmed',
    'processing'       => 'Processing',
    'packed'           => 'Packed',
    'shipped'          => 'Shipped',
    'out_for_delivery' => 'Out for Delivery',
    'delivered'        => 'Delivered',
    'cancelled'        => 'Cancelled',
    'rejected'         => 'Rejected',
];

function normalizeOrderUpdateStatus(?string $raw): ?string
{
    $clean = strtolower(trim((string) ($raw ?? '')));
    if ($clean === 'out for delivery') {
        $clean = 'out_for_delivery';
    }
    return array_key_exists($clean, ALLOWED_ADMIN_ORDER_STATUSES) ? $clean : null;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectTo('/admin/orders.php');
}

$orderId = parsePositiveInt($_POST['order_id'] ?? null);
$redirectTarget = $orderId !== null
    ? '/admin/order-details.php?id=' . $orderId
    : '/admin/orders.php';

$submittedCsrf = (string) ($_POST['csrf_token'] ?? '');
if (!verifyCsrfToken($submittedCsrf)) {
    setFlashMessage('error', 'Invalid security token. Please refresh and try again.');
    redirectTo($redirectTarget);
}

$newStatus = normalizeOrderUpdateStatus((string) ($_POST['order_status'] ?? ''));
$statusNote = trim((string) ($_POST['status_note'] ?? ''));
if (mb_strlen($statusNote) > 500) {
    $statusNote = mb_substr($statusNote, 0, 500);
}

if ($orderId === null || $newStatus === null) {
    setFlashMessage('error', 'Please select a valid order and status.');
    redirectTo($redirectTarget);
}

$adminUser = currentUser();
$adminId = isset($adminUser['user_id']) ? parsePositiveInt($adminUser['user_id']) : null;
$pdo = getDBConnection();

try {
    $pdo->beginTransaction();

    $lockStmt = $pdo->prepare(
        'SELECT order_id, order_number, order_status, payment_method, payment_status
         FROM orders
         WHERE order_id = :order_id
         FOR UPDATE'
    );
    $lockStmt->execute([':order_id' => $orderId]);
    $orderRow = $lockStmt->fetch();

    if (!is_array($orderRow)) {
        $pdo->rollBack();
        setFlashMessage('error', 'Order record not found.');
        redirectTo('/admin/orders.php');
    }

    $oldStatus = normalizeOrderUpdateStatus((string) ($orderRow['order_status'] ?? 'pending')) ?? 'pending';
    $orderNumber = (string) ($orderRow['order_number'] ?? ('#' . $orderId));

    if ($oldStatus === $newStatus && $statusNote === '') {
        $pdo->rollBack();
        setFlashMessage('warning', 'Order ' . $orderNumber . ' is already set to ' . ALLOWED_ADMIN_ORDER_STATUSES[$newStatus] . '.');
        redirectTo('/admin/order-details.php?id=' . $orderId);
    }

    $nextPaymentStatus = (string) ($orderRow['payment_status'] ?? 'pending');
    if ($newStatus === 'delivered' && strtolower(trim((string) ($orderRow['payment_method'] ?? 'cod'))) === 'cod') {
        $nextPaymentStatus = 'paid';
    } elseif (in_array($newStatus, ['cancelled', 'rejected'], true) && $nextPaymentStatus === 'pending') {
        $nextPaymentStatus = 'failed';
    }

    $updateOrderStmt = $pdo->prepare(
        'UPDATE orders
         SET order_status = :order_status,
             payment_status = :payment_status,
             updated_at = NOW()
         WHERE order_id = :order_id'
    );
    $updateOrderStmt->execute([
        ':order_status'   => $newStatus,
        ':payment_status' => $nextPaymentStatus,
        ':order_id'       => $orderId,
    ]);

    $historyStmt = $pdo->prepare(
        'INSERT INTO order_status_history (
            order_id,
            old_status,
            new_status,
            remark,
            changed_by_user_id
         ) VALUES (
            :order_id,
            :old_status,
            :new_status,
            :remark,
            :changed_by_user_id
         )'
    );
    $historyStmt->execute([
        ':order_id'           => $orderId,
        ':old_status'         => $oldStatus,
        ':new_status'         => $newStatus,
        ':remark'             => $statusNote !== '' ? mb_substr($statusNote, 0, 255) : 'Updated to ' . ALLOWED_ADMIN_ORDER_STATUSES[$newStatus],
        ':changed_by_user_id' => $adminId,
    ]);

    $pdo->commit();

    setFlashMessage(
        'success',
        'Order ' . $orderNumber . ' updated from ' .
        ALLOWED_ADMIN_ORDER_STATUSES[$oldStatus] . ' to ' .
        ALLOWED_ADMIN_ORDER_STATUSES[$newStatus] . '.'
    );
    redirectTo('/admin/order-details.php?id=' . $orderId);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[Admin Order Update Error] ' . $e->getMessage());
    setFlashMessage('error', 'Unable to update order status right now.');
    redirectTo($redirectTarget);
}
