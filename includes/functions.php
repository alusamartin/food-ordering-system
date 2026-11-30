<?php
if (PHP_SAPI !== 'cli') {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

/* ---------------- Basics ---------------- */

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function money($amount): string
{
    return CURRENCY . number_format((float) $amount, 2);
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash(?string $message = null, string $type = 'success')
{
    if ($message !== null) {
        $_SESSION['flash'] = ['msg' => $message, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function csrf_field(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}

function verify_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Invalid form token. Please go back and try again.');
    }
}

function role(): string { return $_SESSION['role'] ?? ''; }
function current_user_id(): ?int { return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null; }

/** Staff pages: require a login and, optionally, one of the given roles. */
function require_staff(array $roles = []): void
{
    if (empty($_SESSION['user_id'])) {
        redirect('login.php');
    }
    if ($roles && !in_array(role(), $roles, true)) {
        http_response_code(403);
        exit('You are not allowed to open this page.');
    }
}

function setting(string $name, $default = '')
{
    static $all = null;
    if ($all === null) {
        $all = db()->query('SELECT name, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return $all[$name] ?? $default;
}

function csv_safe($value): string
{
    $value = (string) $value;
    return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
}

/* ---------------- Cart (stored in the session as item_id => qty) ---------------- */

const MAX_QTY = 50;

function cart(): array { return $_SESSION['cart'] ?? []; }

function cart_set(int $itemId, int $qty): void
{
    if ($qty <= 0) {
        unset($_SESSION['cart'][$itemId]);
    } else {
        $_SESSION['cart'][$itemId] = min($qty, MAX_QTY);
    }
}

function cart_count(): int { return array_sum(cart()); }

/**
 * Turns the session cart into priced lines using the CURRENT menu prices.
 * Items that were removed or marked unavailable are dropped and reported in $removed.
 */
function cart_lines(PDO $pdo, array $cart, ?array &$removed = null): array
{
    $removed = [];
    if (!$cart) return [];
    $ids = array_map('intval', array_keys($cart));
    $st = $pdo->prepare('SELECT * FROM menu_items WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $st->execute($ids);
    $items = [];
    foreach ($st->fetchAll() as $row) $items[$row['id']] = $row;
    $lines = [];
    foreach ($cart as $id => $qty) {
        $it = $items[$id] ?? null;
        if (!$it || !$it['is_active'] || !$it['is_available']) {
            $removed[] = $it['name'] ?? ('Item #' . $id);
            continue;
        }
        $qty = max(1, min((int) $qty, MAX_QTY));
        $lines[] = ['item_id' => (int) $id, 'name' => $it['name'], 'price' => (float) $it['price'], 'qty' => $qty,
                    'line_total' => round($it['price'] * $qty, 2)];
    }
    return $lines;
}

/** Subtotal, delivery fee and total for a list of cart lines. */
function order_totals(array $lines, string $orderType, float $deliveryFee): array
{
    $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);
    $fee = $orderType === 'Delivery' ? $deliveryFee : 0.0;
    return ['subtotal' => $subtotal, 'delivery_fee' => $fee, 'total' => round($subtotal + $fee, 2)];
}

/* ---------------- Checkout validation ---------------- */

/** Accepts 09171234567, 0917 123 4567, +639171234567 and returns 09171234567, or null. */
function normalize_ph_mobile(string $phone): ?string
{
    $digits = preg_replace('/[\s\-()]/', '', $phone);
    if (preg_match('/^(?:\+63|63)(9\d{9})$/', $digits, $m)) return '0' . $m[1];
    if (preg_match('/^09\d{9}$/', $digits)) return $digits;
    return null;
}

/** Validates checkout input. Returns [clean data, errors]. */
function validate_checkout(array $in, float $subtotal, array $cfg): array
{
    $err = [];
    $d = [
        'customer_name' => trim($in['customer_name'] ?? ''),
        'phone' => trim($in['phone'] ?? ''),
        'order_type' => $in['order_type'] ?? '',
        'table_no' => null,
        'address' => trim($in['address'] ?? ''),
        'notes' => trim($in['notes'] ?? ''),
        'payment_method' => $in['payment_method'] ?? 'Cash',
        'payment_ref' => strtoupper(trim($in['payment_ref'] ?? '')),
    ];
    if ($subtotal <= 0) $err['cart'] = 'Your cart is empty.';
    if (mb_strlen($d['customer_name']) < 2 || mb_strlen($d['customer_name']) > 100) $err['customer_name'] = 'Please enter your name.';
    $phone = normalize_ph_mobile($d['phone']);
    if ($phone === null) $err['phone'] = 'Enter a valid mobile number, e.g. 0917 123 4567.';
    else $d['phone'] = $phone;
    if (!in_array($d['order_type'], ['Dine-in', 'Pickup', 'Delivery'], true)) $err['order_type'] = 'Choose Dine-in, Pickup or Delivery.';
    if ($d['order_type'] === 'Dine-in') {
        $t = filter_var($in['table_no'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => (int) $cfg['tables']]]);
        if ($t === false) $err['table_no'] = 'Choose a table number from 1 to ' . (int) $cfg['tables'] . '.';
        else $d['table_no'] = $t;
    }
    if ($d['order_type'] === 'Delivery') {
        if (mb_strlen($d['address']) < 10) $err['address'] = 'Please enter your complete delivery address.';
        if ($subtotal < (float) $cfg['min_delivery_order']) $err['cart'] = 'The minimum order for delivery is ' . money($cfg['min_delivery_order']) . '.';
    } else {
        $d['address'] = '';
    }
    if (mb_strlen($d['notes']) > 255) $err['notes'] = 'Notes are limited to 255 characters.';
    if (!in_array($d['payment_method'], ['Cash', 'GCash'], true)) $err['payment_method'] = 'Choose a payment method.';
    if ($d['payment_method'] === 'GCash') {
        if (!preg_match('/^[A-Z0-9]{6,20}$/', $d['payment_ref'])) $err['payment_ref'] = 'Enter the GCash reference number (6 to 20 letters or digits).';
    } else {
        $d['payment_ref'] = '';
    }
    return [$d, $err];
}

/* ---------------- Orders ---------------- */

/** Next order number for the day of $datetime, e.g. ORD-261129-007. Call inside a transaction. */
function next_order_no(PDO $pdo, string $datetime): string
{
    $prefix = ORDER_PREFIX . '-' . date('ymd', strtotime($datetime)) . '-';
    $st = $pdo->prepare('SELECT MAX(order_no) FROM orders WHERE order_no LIKE ? FOR UPDATE');
    $st->execute([$prefix . '%']);
    $last = $st->fetchColumn();
    $n = $last ? (int) substr($last, strlen($prefix)) + 1 : 1;
    return $prefix . str_pad((string) $n, 3, '0', STR_PAD_LEFT);
}

/** Saves an order with its items and first log entry. Returns [order id, order no]. */
function place_order(PDO $pdo, array $d, array $lines, float $deliveryFee, ?string $now = null): array
{
    $now = $now ?? date('Y-m-d H:i:s');
    $t = order_totals($lines, $d['order_type'], $deliveryFee);
    $pdo->beginTransaction();
    try {
        $no = next_order_no($pdo, $now);
        $pdo->prepare('INSERT INTO orders (order_no, customer_name, phone, order_type, table_no, address, notes, payment_method, payment_ref,
                       subtotal, delivery_fee, total, status, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$no, $d['customer_name'], $d['phone'], $d['order_type'], $d['table_no'], $d['address'], $d['notes'],
                       $d['payment_method'], $d['payment_ref'], $t['subtotal'], $t['delivery_fee'], $t['total'], 'Pending', $now, $now]);
        $id = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO order_items (order_id, item_id, item_name, price, qty, line_total) VALUES (?,?,?,?,?,?)');
        foreach ($lines as $l) $ins->execute([$id, $l['item_id'], $l['name'], $l['price'], $l['qty'], $l['line_total']]);
        add_log($pdo, $id, 'Pending', null, 'Order placed (' . $d['order_type'] . ')', $now);
        $pdo->commit();
        return [$id, $no];
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

function add_log(PDO $pdo, int $orderId, string $status, ?int $userId, string $remarks, ?string $now = null): void
{
    $pdo->prepare('INSERT INTO order_logs (order_id, status, user_id, remarks, created_at) VALUES (?,?,?,?,?)')
        ->execute([$orderId, $status, $userId, $remarks, $now ?? date('Y-m-d H:i:s')]);
}

/** Status workflow: which statuses can follow the current one for this order. */
function next_statuses(array $order): array
{
    switch ($order['status']) {
        case 'Pending':   return ['Preparing', 'Cancelled'];
        case 'Preparing': return ['Ready', 'Cancelled'];
        case 'Ready':     return [$order['order_type'] === 'Delivery' ? 'Out for Delivery' : 'Completed'];
        case 'Out for Delivery': return ['Completed'];
        default:          return [];   // Completed and Cancelled are final
    }
}

/** Why a status change is not allowed, or null if it is. */
function status_block_reason(array $order, string $to, string $role, string $reason = ''): ?string
{
    if (!in_array($to, next_statuses($order), true)) {
        return "An order that is {$order['status']} cannot be changed to $to.";
    }
    if ($role === 'kitchen' && !in_array($to, ['Preparing', 'Ready'], true)) {
        return 'Kitchen staff can only start orders and mark them ready.';
    }
    if ($to === 'Cancelled' && mb_strlen(trim($reason)) < 3) {
        return 'Please give a reason for cancelling.';
    }
    if ($to === 'Completed' && !$order['is_paid']) {
        return 'Mark the order as paid before completing it.';
    }
    return null;
}

/** Changes the status inside a transaction with a row lock. Returns null on success or an error message. */
function change_status(PDO $pdo, int $orderId, string $to, string $role, ?int $userId, string $reason = ''): ?string
{
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $st->execute([$orderId]);
        $o = $st->fetch();
        if (!$o) { $pdo->rollBack(); return 'Order not found.'; }
        if ($why = status_block_reason($o, $to, $role, $reason)) { $pdo->rollBack(); return $why; }
        $now = date('Y-m-d H:i:s');
        $pdo->prepare('UPDATE orders SET status = ?, cancel_reason = ?, updated_at = ?, completed_at = ? WHERE id = ?')
            ->execute([$to, $to === 'Cancelled' ? trim($reason) : $o['cancel_reason'], $now, $to === 'Completed' ? $now : $o['completed_at'], $orderId]);
        add_log($pdo, $orderId, $to, $userId, $to === 'Cancelled' ? 'Reason: ' . trim($reason) : '', $now);
        $pdo->commit();
        return null;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

function mark_paid(PDO $pdo, int $orderId, ?int $userId): ?string
{
    $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
    $st->execute([$orderId]);
    $o = $st->fetch();
    if (!$o) { $pdo->rollBack(); return 'Order not found.'; }
    if ($o['is_paid']) { $pdo->rollBack(); return 'This order is already paid.'; }
    if ($o['status'] === 'Cancelled') { $pdo->rollBack(); return 'A cancelled order cannot be marked as paid.'; }
    $now = date('Y-m-d H:i:s');
    $pdo->prepare('UPDATE orders SET is_paid = 1, updated_at = ? WHERE id = ?')->execute([$now, $orderId]);
    add_log($pdo, $orderId, $o['status'], $userId, 'Payment received (' . $o['payment_method'] . ($o['payment_ref'] ? ' ' . $o['payment_ref'] : '') . ')', $now);
    $pdo->commit();
    return null;
}

function find_order(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function order_items(PDO $pdo, int $orderId): array
{
    $st = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id');
    $st->execute([$orderId]);
    return $st->fetchAll();
}

function order_logs(PDO $pdo, int $orderId): array
{
    $st = $pdo->prepare('SELECT l.*, u.full_name FROM order_logs l LEFT JOIN users u ON u.id = l.user_id WHERE l.order_id = ? ORDER BY l.id');
    $st->execute([$orderId]);
    return $st->fetchAll();
}

function status_badge(string $status): string
{
    $c = ['Pending' => 'yellow', 'Preparing' => 'blue', 'Ready' => 'purple', 'Out for Delivery' => 'purple',
          'Completed' => 'green', 'Cancelled' => 'red'][$status] ?? 'gray';
    return '<span class="badge ' . $c . '">' . e($status) . '</span>';
}

/** Minutes between two datetimes, as "12 min" or "1 h 05 min". */
function elapsed(string $from, ?string $to = null): string
{
    $m = max(0, intdiv(strtotime($to ?? date('Y-m-d H:i:s')) - strtotime($from), 60));
    return $m < 60 ? "$m min" : intdiv($m, 60) . ' h ' . str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT) . ' min';
}

/* ---------------- Layout ---------------- */

function page_header(string $title, string $area = 'public', string $active = ''): void
{
    $f = flash();
    $rest = setting('restaurant_name', SITE_NAME);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . ' - ' . e($rest) . '</title><link rel="stylesheet" href="assets/style.css"></head><body class="' . $area . '">';
    echo '<header class="topbar"><a class="brand" href="' . ($area === 'staff' ? 'dashboard.php' : 'index.php') . '">' . e($rest) . '</a><nav>';
    if ($area === 'staff') {
        $links = ['dashboard.php' => 'Dashboard', 'orders.php' => 'Orders', 'kitchen.php' => 'Kitchen'];
        if (in_array(role(), ['admin', 'cashier'], true)) $links += ['menu_items.php' => 'Menu', 'reports.php' => 'Reports'];
        if (role() === 'admin') $links += ['categories.php' => 'Categories', 'users.php' => 'Users', 'settings.php' => 'Settings'];
        if (role() === 'kitchen') $links = ['kitchen.php' => 'Kitchen', 'orders.php' => 'Orders'];
        foreach ($links as $href => $label) {
            echo '<a href="' . $href . '"' . ($active === $href ? ' class="active"' : '') . '>' . $label . '</a>';
        }
        echo '</nav><span class="user">' . e($_SESSION['full_name'] ?? '') . ' (' . e(role()) . ') &middot; <a href="logout.php">Logout</a></span>';
    } else {
        foreach (['index.php' => 'Menu', 'track.php' => 'Track Order'] as $href => $label) {
            echo '<a href="' . $href . '"' . ($active === $href ? ' class="active"' : '') . '>' . $label . '</a>';
        }
        echo '</nav><a class="cartlink" href="cart.php">Cart <span class="count">' . cart_count() . '</span></a>';
    }
    echo '</header><main>';
    if ($f) echo '<div class="alert ' . e($f['type']) . '">' . e($f['msg']) . '</div>';
}

function page_footer(): void
{
    echo '</main><footer>' . e(setting('restaurant_name', SITE_NAME)) . ' &middot; ' . e(setting('address')) . ' &middot; ' . e(setting('phone')) . '</footer></body></html>';
}

function field_error(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<div class="err">' . e($errors[$key]) . '</div>' : '';
}
