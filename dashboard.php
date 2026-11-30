<?php
require 'config.php';
require_staff(['admin', 'cashier']);
$pdo = db();
$today = date('Y-m-d');
$st = $pdo->prepare("SELECT COUNT(*) AS orders,
        COALESCE(SUM(CASE WHEN status = 'Completed' THEN total END), 0) AS sales,
        SUM(status IN ('Pending','Preparing','Ready','Out for Delivery')) AS open_orders,
        SUM(status = 'Cancelled') AS cancelled
      FROM orders WHERE DATE(created_at) = ?");
$st->execute([$today]);
$k = $st->fetch();
$open = $pdo->query("SELECT * FROM orders WHERE status IN ('Pending','Preparing','Ready','Out for Delivery') ORDER BY created_at")->fetchAll();
$st = $pdo->prepare("SELECT oi.item_name, SUM(oi.qty) AS qty, SUM(oi.line_total) AS amount FROM order_items oi
                     JOIN orders o ON o.id = oi.order_id WHERE o.status = 'Completed' AND DATE(o.created_at) = ?
                     GROUP BY oi.item_name ORDER BY qty DESC, amount DESC LIMIT 5");
$st->execute([$today]);
$top = $st->fetchAll();
page_header('Dashboard', 'staff', 'dashboard.php');
?>
<h1>Dashboard <small class="muted"><?= date('l, F j, Y') ?></small></h1>
<div class="cards">
  <div class="card"><div class="num"><?= (int) $k['orders'] ?></div><div class="lbl">Orders today</div></div>
  <div class="card green"><div class="num"><?= money($k['sales']) ?></div><div class="lbl">Completed sales today</div></div>
  <div class="card yellow"><div class="num"><?= (int) $k['open_orders'] ?></div><div class="lbl">Open orders</div></div>
  <div class="card red"><div class="num"><?= (int) $k['cancelled'] ?></div><div class="lbl">Cancelled today</div></div>
</div>
<div class="grid3">
  <div class="panel">
    <h2>Open orders (oldest first)</h2>
    <?php if (!$open): ?><p class="muted">No open orders. Time for a break!</p><?php else: ?>
    <table>
      <tr><th>Order</th><th>Customer</th><th>Type</th><th>Status</th><th>Waiting</th><th class="num">Total</th><th>Paid</th></tr>
      <?php foreach ($open as $o): ?>
      <tr>
        <td><a href="order_view.php?id=<?= $o['id'] ?>"><?= e($o['order_no']) ?></a></td>
        <td><?= e($o['customer_name']) ?></td>
        <td><?= e($o['order_type']) ?><?= $o['table_no'] ? ' #' . (int) $o['table_no'] : '' ?></td>
        <td><?= status_badge($o['status']) ?></td>
        <td><?= elapsed($o['created_at']) ?></td>
        <td class="num"><?= money($o['total']) ?></td>
        <td><?= $o['is_paid'] ? '<span class="badge green">Paid</span>' : '<span class="badge gray">Unpaid</span>' ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
    <?php endif; ?>
  </div>
  <div class="panel">
    <h2>Top items today</h2>
    <?php if (!$top): ?><p class="muted">No completed orders yet today.</p><?php else: ?>
    <table><?php foreach ($top as $t): ?><tr><td><?= e($t['item_name']) ?></td><td class="num"><?= (int) $t['qty'] ?></td><td class="num"><?= money($t['amount']) ?></td></tr><?php endforeach; ?></table>
    <?php endif; ?>
    <p><a href="index.php" target="_blank">Open the customer menu &rarr;</a></p>
  </div>
</div>
<?php page_footer();
