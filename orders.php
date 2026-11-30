<?php
require 'config.php';
require_staff();
$pdo = db();
$status = $_GET['status'] ?? '';
$type = $_GET['type'] ?? '';
$q = trim($_GET['q'] ?? '');
$date = $_GET['date'] ?? '';
$where = ['1=1']; $args = [];
$statuses = ['Pending', 'Preparing', 'Ready', 'Out for Delivery', 'Completed', 'Cancelled'];
if (in_array($status, $statuses, true)) { $where[] = 'status = ?'; $args[] = $status; }
elseif ($status === 'open') { $where[] = "status IN ('Pending','Preparing','Ready','Out for Delivery')"; }
if (in_array($type, ['Dine-in', 'Pickup', 'Delivery'], true)) { $where[] = 'order_type = ?'; $args[] = $type; }
if ($q !== '') { $where[] = '(order_no LIKE ? OR customer_name LIKE ? OR phone LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%"); }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $where[] = 'DATE(created_at) = ?'; $args[] = $date; }
$st = $pdo->prepare('SELECT o.*, (SELECT SUM(qty) FROM order_items WHERE order_id = o.id) AS item_count FROM orders o WHERE ' . implode(' AND ', $where) . ' ORDER BY created_at DESC, id DESC LIMIT 200');
$st->execute($args);
$orders = $st->fetchAll();
page_header('Orders', 'staff', 'orders.php');
?>
<h1>Orders</h1>
<form class="panel inline" method="get">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Order no., name or phone">
  <select name="status"><option value="">All statuses</option><option value="open"<?= $status === 'open' ? ' selected' : '' ?>>Open orders</option>
    <?php foreach ($statuses as $s): ?><option<?= $status === $s ? ' selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
  <select name="type"><option value="">All types</option><?php foreach (['Dine-in', 'Pickup', 'Delivery'] as $t): ?><option<?= $type === $t ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select>
  <input type="date" name="date" value="<?= e($date) ?>">
  <button>Filter</button> <a href="orders.php">Reset</a>
</form>
<div class="panel">
<p class="muted"><?= count($orders) ?> order(s)</p>
<table>
  <tr><th>Order</th><th>Date</th><th>Customer</th><th>Type</th><th>Items</th><th class="num">Total</th><th>Payment</th><th>Status</th></tr>
  <?php foreach ($orders as $o): ?>
  <tr>
    <td><a href="order_view.php?id=<?= $o['id'] ?>"><?= e($o['order_no']) ?></a></td>
    <td><?= date('M j, g:i A', strtotime($o['created_at'])) ?></td>
    <td><?= e($o['customer_name']) ?><br><small class="muted"><?= e($o['phone']) ?></small></td>
    <td><?= e($o['order_type']) ?><?= $o['table_no'] ? ' #' . (int) $o['table_no'] : '' ?></td>
    <td class="num"><?= (int) $o['item_count'] ?></td>
    <td class="num"><?= money($o['total']) ?></td>
    <td><?= e($o['payment_method']) ?> <?= $o['is_paid'] ? '<span class="badge green">Paid</span>' : '<span class="badge gray">Unpaid</span>' ?></td>
    <td><?= status_badge($o['status']) ?></td>
  </tr>
  <?php endforeach; ?>
</table>
</div>
<?php page_footer();
