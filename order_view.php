<?php
require 'config.php';
require_staff();
$pdo = db();
$o = find_order($pdo, (int) ($_GET['id'] ?? 0));
if (!$o) { http_response_code(404); exit('Order not found.'); }
$items = order_items($pdo, (int) $o['id']);
$logs = order_logs($pdo, (int) $o['id']);
$next = array_values(array_filter(next_statuses($o), fn($s) => role() !== 'kitchen' || in_array($s, ['Preparing', 'Ready'], true)));
page_header('Order ' . $o['order_no'], 'staff', 'orders.php');
?>
<h1>Order <?= e($o['order_no']) ?> <?= status_badge($o['status']) ?></h1>
<div class="grid3">
<div>
  <div class="panel">
    <table class="details">
      <tr><th>Customer</th><td><?= e($o['customer_name']) ?> &middot; <?= e($o['phone']) ?></td></tr>
      <tr><th>Order type</th><td><?= e($o['order_type']) ?><?= $o['table_no'] ? ' &middot; Table ' . (int) $o['table_no'] : '' ?></td></tr>
      <?php if ($o['address']): ?><tr><th>Address</th><td><?= e($o['address']) ?></td></tr><?php endif; ?>
      <?php if ($o['notes']): ?><tr><th>Notes</th><td class="note"><?= e($o['notes']) ?></td></tr><?php endif; ?>
      <tr><th>Placed</th><td><?= date('M j, Y g:i A', strtotime($o['created_at'])) ?> (<?= elapsed($o['created_at'], $o['completed_at'] ?? ($o['status'] === 'Cancelled' ? $o['updated_at'] : null)) ?><?= in_array($o['status'], ['Completed', 'Cancelled'], true) ? ' total' : ' ago' ?>)</td></tr>
      <tr><th>Payment</th><td><?= e($o['payment_method']) ?><?= $o['payment_ref'] ? ' &middot; Ref ' . e($o['payment_ref']) : '' ?> &middot; <?= $o['is_paid'] ? '<span class="badge green">Paid</span>' : '<span class="badge gray">Unpaid</span>' ?></td></tr>
      <?php if ($o['status'] === 'Cancelled'): ?><tr><th>Cancel reason</th><td><?= e($o['cancel_reason']) ?></td></tr><?php endif; ?>
    </table>
  </div>
  <div class="panel">
    <h2>Items</h2>
    <table>
      <tr><th>Item</th><th class="num">Price</th><th class="num">Qty</th><th class="num">Amount</th></tr>
      <?php foreach ($items as $it): ?>
      <tr><td><?= e($it['item_name']) ?></td><td class="num"><?= money($it['price']) ?></td><td class="num"><?= (int) $it['qty'] ?></td><td class="num"><?= money($it['line_total']) ?></td></tr>
      <?php endforeach; ?>
      <tr><td colspan="3">Subtotal</td><td class="num"><?= money($o['subtotal']) ?></td></tr>
      <?php if ($o['delivery_fee'] > 0): ?><tr><td colspan="3">Delivery fee</td><td class="num"><?= money($o['delivery_fee']) ?></td></tr><?php endif; ?>
      <tr class="total"><td colspan="3">Total</td><td class="num"><?= money($o['total']) ?></td></tr>
    </table>
  </div>
</div>
<div>
  <div class="panel">
    <h2>Actions</h2>
    <?php foreach ($next as $s): if ($s === 'Cancelled') continue; ?>
      <form method="post" action="action.php" class="stack">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $o['id'] ?>"><input type="hidden" name="status" value="<?= e($s) ?>">
        <button class="primary">Mark as <?= e($s) ?></button>
      </form>
    <?php endforeach; ?>
    <?php if (!$o['is_paid'] && $o['status'] !== 'Cancelled' && role() !== 'kitchen'): ?>
      <form method="post" action="action.php" class="stack">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $o['id'] ?>"><input type="hidden" name="action" value="paid">
        <button class="green">Payment Received (<?= money($o['total']) ?>)</button>
      </form>
    <?php endif; ?>
    <?php if (in_array('Cancelled', $next, true) && role() !== 'kitchen'): ?>
      <form method="post" action="action.php" class="stack">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $o['id'] ?>"><input type="hidden" name="status" value="Cancelled">
        <input name="reason" placeholder="Reason for cancelling" required>
        <button class="danger">Cancel Order</button>
      </form>
    <?php endif; ?>
    <?php if (!$next && ($o['is_paid'] || $o['status'] === 'Cancelled')): ?><p class="muted">This order is closed.</p><?php endif; ?>
    <p><a class="btn" href="receipt.php?id=<?= $o['id'] ?>" target="_blank">Print Receipt</a></p>
  </div>
  <div class="panel">
    <h2>History</h2>
    <ul class="timeline">
      <?php foreach ($logs as $l): ?>
      <li><strong><?= e($l['status']) ?></strong> <?= $l['remarks'] ? '&middot; ' . e($l['remarks']) : '' ?><br>
        <small class="muted"><?= date('M j, g:i A', strtotime($l['created_at'])) ?> &middot; <?= e($l['full_name'] ?? 'Customer') ?></small></li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>
</div>
<?php page_footer();
