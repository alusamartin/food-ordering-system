<?php
require 'config.php';
require_staff(['admin', 'cashier']);
$pdo = db();
$valid = fn($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);
$from = $valid($_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-01');
$to = $valid($_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d');
if ($from > $to) [$from, $to] = [$to, $from];
$range = [$from . ' 00:00:00', $to . ' 23:59:59'];

$sum = $pdo->prepare("SELECT COUNT(*) AS orders, SUM(status = 'Completed') AS completed, SUM(status = 'Cancelled') AS cancelled,
    COALESCE(SUM(CASE WHEN status = 'Completed' THEN total END), 0) AS sales,
    COALESCE(SUM(CASE WHEN status = 'Completed' THEN delivery_fee END), 0) AS fees
    FROM orders WHERE created_at BETWEEN ? AND ?");
$sum->execute($range);
$s = $sum->fetch();
$avg = $s['completed'] ? $s['sales'] / $s['completed'] : 0;

$q = fn($sql) => (function () use ($pdo, $sql, $range) { $st = $pdo->prepare($sql); $st->execute($range); return $st->fetchAll(); })();
$daily = $q("SELECT DATE(created_at) AS day, COUNT(*) AS orders, SUM(total) AS sales FROM orders
             WHERE status = 'Completed' AND created_at BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY day");
$byItem = $q("SELECT oi.item_name, SUM(oi.qty) AS qty, SUM(oi.line_total) AS amount FROM order_items oi JOIN orders o ON o.id = oi.order_id
              WHERE o.status = 'Completed' AND o.created_at BETWEEN ? AND ? GROUP BY oi.item_name ORDER BY amount DESC");
$byCat = $q("SELECT c.name, SUM(oi.qty) AS qty, SUM(oi.line_total) AS amount FROM order_items oi JOIN orders o ON o.id = oi.order_id
             JOIN menu_items m ON m.id = oi.item_id JOIN categories c ON c.id = m.category_id
             WHERE o.status = 'Completed' AND o.created_at BETWEEN ? AND ? GROUP BY c.name ORDER BY amount DESC");
$byType = $q("SELECT order_type, COUNT(*) AS orders, SUM(total) AS sales FROM orders
              WHERE status = 'Completed' AND created_at BETWEEN ? AND ? GROUP BY order_type ORDER BY sales DESC");
$byHour = $q("SELECT HOUR(created_at) AS hr, COUNT(*) AS orders FROM orders
              WHERE status = 'Completed' AND created_at BETWEEN ? AND ? GROUP BY HOUR(created_at) ORDER BY hr");

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sales_' . $from . '_to_' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Order No', 'Date', 'Customer', 'Type', 'Payment', 'Subtotal', 'Delivery Fee', 'Total', 'Status']);
    $st = $pdo->prepare('SELECT * FROM orders WHERE created_at BETWEEN ? AND ? ORDER BY created_at');
    $st->execute($range);
    foreach ($st as $o) {
        fputcsv($out, array_map('csv_safe', [$o['order_no'], $o['created_at'], $o['customer_name'], $o['order_type'], $o['payment_method'],
            $o['subtotal'], $o['delivery_fee'], $o['total'], $o['status']]));
    }
    exit;
}
$maxDay = max(array_column($daily, 'sales') ?: [1]);
page_header('Sales Reports', 'staff', 'reports.php');
?>
<h1>Sales Reports</h1>
<form class="panel inline" method="get">
  <label>From <input type="date" name="from" value="<?= e($from) ?>"></label>
  <label>To <input type="date" name="to" value="<?= e($to) ?>"></label>
  <button>Show</button>
  <a class="btn" href="reports.php?from=<?= e($from) ?>&amp;to=<?= e($to) ?>&amp;export=csv">Export CSV</a>
</form>
<div class="cards">
  <div class="card green"><div class="num"><?= money($s['sales']) ?></div><div class="lbl">Completed sales</div></div>
  <div class="card"><div class="num"><?= (int) $s['completed'] ?> / <?= (int) $s['orders'] ?></div><div class="lbl">Completed / all orders</div></div>
  <div class="card yellow"><div class="num"><?= money($avg) ?></div><div class="lbl">Average order value</div></div>
  <div class="card red"><div class="num"><?= (int) $s['cancelled'] ?></div><div class="lbl">Cancelled orders</div></div>
</div>
<div class="grid2">
  <div class="panel"><h2>Daily sales</h2>
    <?php if (!$daily): ?><p class="muted">No completed orders in this period.</p><?php endif; ?>
    <table><?php foreach ($daily as $d): ?><tr><td class="nowrap"><?= date('D, M j', strtotime($d['day'])) ?></td>
      <td class="barcell"><div class="bar" style="width:<?= round($d['sales'] / $maxDay * 100) ?>%"></div></td>
      <td class="num"><?= (int) $d['orders'] ?></td><td class="num"><?= money($d['sales']) ?></td></tr><?php endforeach; ?></table>
  </div>
  <div class="panel"><h2>Best-selling items</h2>
    <table><tr><th>Item</th><th class="num">Qty</th><th class="num">Sales</th></tr>
    <?php foreach (array_slice($byItem, 0, 10) as $r): ?><tr><td><?= e($r['item_name']) ?></td><td class="num"><?= (int) $r['qty'] ?></td><td class="num"><?= money($r['amount']) ?></td></tr><?php endforeach; ?></table>
  </div>
  <div class="panel"><h2>Sales by category</h2>
    <table><tr><th>Category</th><th class="num">Qty</th><th class="num">Sales</th></tr>
    <?php foreach ($byCat as $r): ?><tr><td><?= e($r['name']) ?></td><td class="num"><?= (int) $r['qty'] ?></td><td class="num"><?= money($r['amount']) ?></td></tr><?php endforeach; ?></table>
  </div>
  <div class="panel"><h2>Sales by order type</h2>
    <table><tr><th>Type</th><th class="num">Orders</th><th class="num">Sales</th></tr>
    <?php foreach ($byType as $r): ?><tr><td><?= e($r['order_type']) ?></td><td class="num"><?= (int) $r['orders'] ?></td><td class="num"><?= money($r['sales']) ?></td></tr><?php endforeach; ?></table>
    <h2 style="margin-top:16px">Busiest hours</h2>
    <table><tr><th>Hour</th><th class="num">Orders</th></tr>
    <?php foreach ($byHour as $r): ?><tr><td><?= date('g A', mktime((int) $r['hr'], 0)) ?> - <?= date('g A', mktime((int) $r['hr'] + 1, 0)) ?></td><td class="num"><?= (int) $r['orders'] ?></td></tr><?php endforeach; ?></table>
  </div>
</div>
<?php page_footer();
