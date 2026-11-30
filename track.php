<?php
require 'config.php';
$pdo = db();
$no = strtoupper(trim($_GET['no'] ?? ''));
$phone = normalize_ph_mobile($_GET['phone'] ?? '') ?? '';
$order = null;
$searched = $no !== '';
if ($searched) {
    // the phone number works like a simple PIN, so strangers cannot read other people's orders
    $st = $pdo->prepare('SELECT * FROM orders WHERE order_no = ? AND phone = ?');
    $st->execute([$no, $phone]);
    $order = $st->fetch() ?: null;
}
$steps = ['Pending' => 'Order received', 'Preparing' => 'Being prepared', 'Ready' => 'Ready', 'Completed' => 'Completed'];
if ($order && $order['order_type'] === 'Delivery') {
    $steps = ['Pending' => 'Order received', 'Preparing' => 'Being prepared', 'Ready' => 'Ready', 'Out for Delivery' => 'Out for delivery', 'Completed' => 'Delivered'];
}
page_header('Track Order', 'public', 'track.php');
?>
<h1>Track Your Order</h1>
<form method="get" class="panel inline">
  <label>Order number <input name="no" value="<?= e($no) ?>" placeholder="ORD-261129-001" required></label>
  <label>Mobile number <input name="phone" value="<?= e($_GET['phone'] ?? '') ?>" placeholder="0917 123 4567" required></label>
  <button class="primary">Track</button>
</form>
<?php if ($searched && !$order): ?>
  <div class="alert error">We could not find an order with that order number and mobile number.</div>
<?php elseif ($order): ?>
<div class="panel">
  <h2>Order <?= e($order['order_no']) ?> <?= status_badge($order['status']) ?></h2>
  <p><?= e($order['order_type']) ?><?= $order['table_no'] ? ' &middot; Table ' . (int) $order['table_no'] : '' ?> &middot; placed <?= date('M j, Y g:i A', strtotime($order['created_at'])) ?> &middot; <?= $order['is_paid'] ? 'Paid' : 'Not yet paid' ?> (<?= e($order['payment_method']) ?>)</p>
  <?php if ($order['status'] === 'Cancelled'): ?>
    <div class="alert error">This order was cancelled. <?= e($order['cancel_reason']) ?></div>
  <?php else:
    $keys = array_keys($steps); $pos = array_search($order['status'], $keys, true); ?>
    <ol class="progress">
      <?php foreach ($keys as $i => $k): ?><li class="<?= $i < $pos ? 'done' : ($i === $pos ? 'now' : '') ?>"><?= e($steps[$k]) ?></li><?php endforeach; ?>
    </ol>
  <?php endif; ?>
  <table>
    <?php foreach (order_items($pdo, (int) $order['id']) as $it): ?>
      <tr><td><?= (int) $it['qty'] ?> x <?= e($it['item_name']) ?></td><td class="num"><?= money($it['line_total']) ?></td></tr>
    <?php endforeach; ?>
    <?php if ($order['delivery_fee'] > 0): ?><tr><td>Delivery fee</td><td class="num"><?= money($order['delivery_fee']) ?></td></tr><?php endif; ?>
    <tr class="total"><td>Total</td><td class="num"><?= money($order['total']) ?></td></tr>
  </table>
  <p class="muted">This page refreshes every 30 seconds.</p>
  <meta http-equiv="refresh" content="30">
</div>
<?php endif; ?>
<?php page_footer();
