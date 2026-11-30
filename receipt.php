<?php
require 'config.php';
require_staff();
$pdo = db();
$o = find_order($pdo, (int) ($_GET['id'] ?? 0));
if (!$o) { http_response_code(404); exit('Order not found.'); }
?><!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Receipt <?= e($o['order_no']) ?></title><link rel="stylesheet" href="assets/style.css"></head>
<body class="receipt-page">
<div class="receipt">
  <h2><?= e(setting('restaurant_name')) ?></h2>
  <p class="center small"><?= e(setting('address')) ?><br><?= e(setting('phone')) ?></p>
  <hr>
  <p class="small"><b><?= e($o['order_no']) ?></b><br><?= date('M j, Y g:i A', strtotime($o['created_at'])) ?><br>
    <?= e($o['order_type']) ?><?= $o['table_no'] ? ' - Table ' . (int) $o['table_no'] : '' ?><br>Customer: <?= e($o['customer_name']) ?></p>
  <hr>
  <table>
    <?php foreach (order_items($pdo, (int) $o['id']) as $it): ?>
      <tr><td><?= (int) $it['qty'] ?> x <?= e($it['item_name']) ?><br><small>@ <?= money($it['price']) ?></small></td><td class="num"><?= money($it['line_total']) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <hr>
  <table>
    <tr><td>Subtotal</td><td class="num"><?= money($o['subtotal']) ?></td></tr>
    <?php if ($o['delivery_fee'] > 0): ?><tr><td>Delivery fee</td><td class="num"><?= money($o['delivery_fee']) ?></td></tr><?php endif; ?>
    <tr class="total"><td>TOTAL</td><td class="num"><?= money($o['total']) ?></td></tr>
    <tr><td>Payment</td><td class="num"><?= e($o['payment_method']) ?> <?= $o['is_paid'] ? '(PAID)' : '(UNPAID)' ?></td></tr>
    <?php if ($o['payment_ref']): ?><tr><td>Ref no.</td><td class="num"><?= e($o['payment_ref']) ?></td></tr><?php endif; ?>
  </table>
  <hr>
  <p class="center small">Thank you and come again!<br>This is not an official receipt.</p>
  <p class="center noprint"><button onclick="window.print()">Print</button></p>
</div>
</body></html>
