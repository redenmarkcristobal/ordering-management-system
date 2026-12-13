<?php
/**
 * Ordering-Management-System — Administrator Customer Accounts & Order History
 * File: admin/customers.php
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

requireAdmin('/admin/login.php');

$pdo = getDBConnection();
$adminUser = currentUser();
$currentAdminId = isset($adminUser['user_id']) ? parsePositiveInt($adminUser['user_id']) : null;
$brandName = defined('APP_NAME') ? APP_NAME : 'ANY STEP ANY STYLE';
$csrfToken = getCsrfToken();

/* --------------------------------------------------------------------------
   1. Handle Customer Account Activation / Suspension (Never exposes passwords)
   -------------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = (string) ($_POST['csrf_token'] ?? '');
    $targetUserId = parsePositiveInt($_POST['user_id'] ?? null);
    $actionType = strtolower(trim((string) ($_POST['account_action'] ?? '')));

    if (!verifyCsrfToken($submittedCsrf)) {
        setFlashMessage('error', 'Invalid security token. Please refresh and try again.');
        redirectTo('/admin/customers.php');
    }

    if ($targetUserId === null || !in_array($actionType, ['activate', 'suspend'], true)) {
        setFlashMessage('error', 'Invalid customer account action.');
        redirectTo('/admin/customers.php');
    }

    if ($currentAdminId !== null && $targetUserId === $currentAdminId) {
        setFlashMessage('error', 'You cannot change the active status of your own currently signed-in account.');
        redirectTo('/admin/customers.php');
    }

    $nextActiveInt = $actionType === 'activate' ? 1 : 0;

    try {
        $pdo->beginTransaction();

        $checkStmt = $pdo->prepare(
            'SELECT user_id, full_name, email, role, is_active
             FROM users
             WHERE user_id = :user_id
             FOR UPDATE'
        );
        $checkStmt->execute([':user_id' => $targetUserId]);
        $targetRow = $checkStmt->fetch();

        if (!is_array($targetRow)) {
            $pdo->rollBack();
            setFlashMessage('error', 'Account record not found.');
            redirectTo('/admin/customers.php');
        }

        $updStmt = $pdo->prepare(
            'UPDATE users
             SET is_active = :is_active
             WHERE user_id = :user_id'
        );
        $updStmt->execute([
            ':is_active' => $nextActiveInt,
            ':user_id'   => $targetUserId,
        ]);

        $pdo->commit();

        $stateLabel = $nextActiveInt === 1 ? 'activated' : 'suspended';
        setFlashMessage(
            'success',
            'Account for ' . (string) ($targetRow['full_name'] ?? 'Customer') . ' (' . (string) ($targetRow['email'] ?? '') . ') has been ' . $stateLabel . '.'
        );
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[Admin Customer Status Error] ' . $e->getMessage());
        setFlashMessage('error', 'Unable to update customer account status right now.');
    }

    redirectTo('/admin/customers.php');
}

/* --------------------------------------------------------------------------
   2. Search & Load Customers (Explicitly excluding password_hash)
   -------------------------------------------------------------------------- */
$searchQuery = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($searchQuery) > 100) {
    $searchQuery = mb_substr($searchQuery, 0, 100);
}

$selectedCustomerId = parsePositiveInt($_GET['view_id'] ?? null);

$whereSql = "LOWER(COALESCE(u.role, 'customer')) = 'customer'";
$params = [];

if ($searchQuery !== '') {
    $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchQuery);
    $like = '%' . $escaped . '%';
    $whereSql .= ' AND (u.full_name LIKE :q_name OR u.email LIKE :q_email OR u.phone LIKE :q_phone)';
    $params[':q_name'] = $like;
    $params[':q_email'] = $like;
    $params[':q_phone'] = $like;
}

$custSql = "SELECT
                u.user_id,
                u.full_name,
                u.email,
                u.phone,
                u.role,
                u.is_active,
                u.created_at,
                COUNT(o.order_id) AS order_count,
                COALESCE(SUM(CASE WHEN LOWER(o.order_status) NOT IN ('cancelled', 'rejected') THEN o.total_amount ELSE 0 END), 0) AS total_spent
            FROM users u
            LEFT JOIN orders o
                ON o.user_id = u.user_id
                OR (o.user_id IS NULL AND LOWER(o.customer_email) = LOWER(u.email))
            WHERE {$whereSql}
            GROUP BY u.user_id, u.full_name, u.email, u.phone, u.role, u.is_active, u.created_at
            ORDER BY u.created_at DESC, u.user_id DESC";

$custStmt = $pdo->prepare($custSql);
$custStmt->execute($params);
$customers = $custStmt->fetchAll();

/* --------------------------------------------------------------------------
   3. Load Selected Customer's Order History if Requested
   -------------------------------------------------------------------------- */
$selectedCustomer = null;
$customerOrders = [];

if ($selectedCustomerId !== null) {
    foreach ($customers as $cRow) {
        if ((int) ($cRow['user_id'] ?? 0) === $selectedCustomerId) {
            $selectedCustomer = $cRow;
            break;
        }
    }

    if ($selectedCustomer === null) {
        $singleStmt = $pdo->prepare(
            'SELECT user_id, full_name, email, phone, role, is_active, created_at
             FROM users
             WHERE user_id = :user_id
             LIMIT 1'
        );
        $singleStmt->execute([':user_id' => $selectedCustomerId]);
        $foundSingle = $singleStmt->fetch();
        if (is_array($foundSingle)) {
            $selectedCustomer = $foundSingle;
        }
    }

    if (is_array($selectedCustomer)) {
        $selId = (int) $selectedCustomer['user_id'];
        $selEmail = strtolower(trim((string) ($selectedCustomer['email'] ?? '')));

        $ordStmt = $pdo->prepare(
            'SELECT
                order_id,
                order_number,
                order_status,
                payment_method,
                total_amount,
                created_at
             FROM orders
             WHERE user_id = :user_id OR LOWER(customer_email) = :email
             ORDER BY created_at DESC, order_id DESC'
        );
        $ordStmt->execute([
            ':user_id' => $selId,
            ':email'   => $selEmail,
        ]);
        $customerOrders = $ordStmt->fetchAll();
    }
}

$flashMessages = getFlashMessages();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Customer Management &mdash; <?php echo e($brandName); ?></title>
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
      max-width: 1360px;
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
      padding: 1.35rem 1.5rem;
      box-shadow: 0 3px 12px rgba(22, 45, 32, 0.04);
      margin-bottom: 1.5rem;
    }

    .ops-search-row {
      display: grid;
      grid-template-columns: minmax(0, 1fr) auto;
      gap: 0.85rem;
      align-items: end;
    }

    .ops-table-wrap {
      overflow-x: auto;
    }

    .ops-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 0.88rem;
    }

    .ops-table th,
    .ops-table td {
      padding: 0.75rem 0.65rem;
      border-bottom: 1px solid #e7decb;
      text-align: left;
      vertical-align: middle;
    }

    .ops-table th {
      font-size: 0.74rem;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: #55625a;
      background-color: #faf6ed;
    }

    .ops-badge {
      display: inline-flex;
      align-items: center;
      padding: 0.22rem 0.65rem;
      border-radius: 999px;
      font-size: 0.76rem;
      font-weight: 600;
    }

    .ops-badge--forest {
      background-color: rgba(31, 61, 43, 0.12);
      color: #1f3d2b;
    }

    .ops-badge--danger {
      background-color: rgba(168, 44, 44, 0.14);
      color: #9e2626;
    }

    .ops-row-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 0.4rem;
      align-items: center;
    }

    @media (max-width: 820px) {
      body.ops-shell {
        grid-template-columns: 1fr;
      }

      .ops-rail {
        position: static;
        height: auto;
      }

      .ops-search-row {
        grid-template-columns: 1fr;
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
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/products.php">Products</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/inventory.php">Inventory</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/orders.php">Orders</a>
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/customers.php" class="is-active">Customers</a>
      </nav>
    </div>

    <div class="ops-rail__footer">
      <p style="margin: 0 0 0.75rem; color: rgba(232, 220, 196, 0.8);">
        Signed in as <strong><?php echo e((string) ($adminUser['full_name'] ?? 'Administrator')); ?></strong>
      </p>
      <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
        <a href="<?php echo e(APP_BASE_URL); ?>/admin/dashboard.php" class="btn btn--outline btn--sm" style="color: #e8dcc4; border-color: rgba(232,220,196,0.35);">
          Overview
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
        <p class="ops-topbar__kicker">Accounts &amp; Order History</p>
        <h2 class="ops-topbar__title">Customer Directory</h2>
      </div>
      <a href="<?php echo e(APP_BASE_URL); ?>/admin/dashboard.php" class="btn btn--outline btn--sm">&larr; Operations Overview</a>
    </header>

    <?php foreach ($flashMessages as $flash): ?>
      <?php
        $fType = (string) ($flash['type'] ?? 'info');
        $fClass = $fType === 'error' ? 'alert--error' : ($fType === 'warning' ? 'alert--warning' : 'alert--success');
      ?>
      <div class="alert <?php echo e($fClass); ?>" role="status" style="margin-bottom: 1.25rem;">
        <?php echo e((string) ($flash['message'] ?? '')); ?>
      </div>
    <?php endforeach; ?>

    <!-- Customer Search -->
    <section class="ops-panel" aria-label="Search customers">
      <form action="<?php echo e(APP_BASE_URL); ?>/admin/customers.php" method="get" class="ops-search-row">
        <div>
          <label for="cust-q" class="form-label">Search Customer Name, Email, or Phone</label>
          <input
            type="search"
            id="cust-q"
            name="q"
            class="form-control"
            value="<?php echo e($searchQuery); ?>"
            placeholder="e.g. Reden, customer@example.com, 09..."
          >
        </div>

        <div style="display: flex; gap: 0.45rem;">
          <button type="submit" class="btn btn--primary btn--sm">Search</button>
          <a href="<?php echo e(APP_BASE_URL); ?>/admin/customers.php" class="btn btn--outline btn--sm">Reset</a>
        </div>
      </form>
    </section>

    <!-- Customer Directory Table -->
    <section class="ops-panel" aria-label="Customer accounts table">
      <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
        <strong><?php echo count($customers); ?> customer account(s)</strong>
        <span class="form-hint">Credential hashes are never queried or displayed</span>
      </div>

      <?php if ($customers === []): ?>
        <p class="form-hint">No customer accounts matched your search.</p>
      <?php else: ?>
        <div class="ops-table-wrap">
          <table class="ops-table">
            <thead>
              <tr>
                <th>Customer</th>
                <th>Contact</th>
                <th>Orders</th>
                <th>Total Spend</th>
                <th>Account Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($customers as $cust): ?>
                <?php
                  $cid = (int) $cust['user_id'];
                  $isActive = (int) ($cust['is_active'] ?? 1) === 1;
                ?>
                <tr>
                  <td>
                    <strong><?php echo e((string) $cust['full_name']); ?></strong><br>
                    <span class="form-hint">
                      Joined <?php echo !empty($cust['created_at']) ? e(date('M d, Y', strtotime((string) $cust['created_at']))) : '—'; ?>
                    </span>
                  </td>
                  <td>
                    <?php echo e((string) $cust['email']); ?><br>
                    <span class="form-hint"><?php echo e((string) ($cust['phone'] ?: 'No phone listed')); ?></span>
                  </td>
                  <td><strong><?php echo (int) ($cust['order_count'] ?? 0); ?></strong></td>
                  <td><strong><?php echo e(formatMoney($cust['total_spent'] ?? 0)); ?></strong></td>
                  <td>
                    <span class="ops-badge <?php echo $isActive ? 'ops-badge--forest' : 'ops-badge--danger'; ?>">
                      <?php echo $isActive ? 'Active' : 'Suspended'; ?>
                    </span>
                  </td>
                  <td>
                    <div class="ops-row-actions">
                      <a
                        href="<?php echo e(APP_BASE_URL); ?>/admin/customers.php?view_id=<?php echo $cid; ?><?php echo $searchQuery !== '' ? '&q=' . urlencode($searchQuery) : ''; ?>"
                        class="btn btn--outline btn--sm"
                      >
                        Order History
                      </a>

                      <form action="<?php echo e(APP_BASE_URL); ?>/admin/customers.php" method="post" style="margin: 0;">
                        <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">
                        <input type="hidden" name="user_id" value="<?php echo $cid; ?>">
                        <input type="hidden" name="account_action" value="<?php echo $isActive ? 'suspend' : 'activate'; ?>">
                        <button
                          type="submit"
                          class="btn btn--ghost btn--sm"
                          style="color: <?php echo $isActive ? '#9e2626' : '#1f3d2b'; ?>;"
                        >
                          <?php echo $isActive ? 'Suspend' : 'Activate'; ?>
                        </button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <!-- Selected Customer Order History Drawer / Panel -->
    <?php if (is_array($selectedCustomer)): ?>
      <section class="ops-panel" aria-label="Selected customer order history">
        <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 0.75rem; margin-bottom: 1rem; padding-bottom: 0.75rem; border-bottom: 1px solid #e7decb;">
          <div>
            <p class="ops-topbar__kicker" style="margin: 0 0 0.2rem;">Customer Order History</p>
            <h3 style="font-family: 'Ledger', Georgia, serif; color: #162d20; margin: 0;">
              <?php echo e((string) $selectedCustomer['full_name']); ?> &mdash; <?php echo e((string) $selectedCustomer['email']); ?>
            </h3>
          </div>
          <a href="<?php echo e(APP_BASE_URL); ?>/admin/customers.php" class="btn btn--outline btn--sm">Close History</a>
        </div>

        <?php if ($customerOrders === []): ?>
          <p class="form-hint">This customer has not placed any orders yet.</p>
        <?php else: ?>
          <div class="ops-table-wrap">
            <table class="ops-table">
              <thead>
                <tr>
                  <th>Order Reference</th>
                  <th>Date</th>
                  <th>Payment</th>
                  <th>Status</th>
                  <th>Total</th>
                  <th>Inspect</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($customerOrders as $cOrd): ?>
                  <?php $cOrdId = (int) $cOrd['order_id']; ?>
                  <tr>
                    <td><strong><?php echo e((string) $cOrd['order_number']); ?></strong></td>
                    <td><?php echo !empty($cOrd['created_at']) ? e(date('M d, Y h:i A', strtotime((string) $cOrd['created_at']))) : '—'; ?></td>
                    <td><?php echo e(strtoupper((string) ($cOrd['payment_method'] ?? 'cod'))); ?></td>
                    <td><?php echo e(ucfirst(str_replace('_', ' ', (string) ($cOrd['order_status'] ?? 'pending')))); ?></td>
                    <td><strong><?php echo e(formatMoney($cOrd['total_amount'] ?? 0)); ?></strong></td>
                    <td>
                      <a href="<?php echo e(APP_BASE_URL); ?>/admin/order-details.php?id=<?php echo $cOrdId; ?>" class="btn btn--outline btn--sm">
                        Open Order
                      </a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  </main>
</body>
</html>