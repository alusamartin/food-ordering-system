<?php
require 'config.php';
require_staff();
$pdo = db();
$orders = $pdo->query("SELECT * FROM orders WHERE status IN ('Pending','Preparing') ORDER BY FIELD(status,'Preparing','Pending'), created_at")->fetchAll();
page_header('Kitchen', 'staff', 'kitchen.php');
?>
<meta http-equiv="refresh" content="30">
<h1>Kitchen Display <small class="muted"><?= count($orders) ?> order(s) to cook &middot; refreshes every 30 seconds</small></h1>
<?php if (!$orders): ?><div class="panel"><p class="muted">No orders waiting. The kitchen is all caught up.</p></div><?php endif; ?>
<div class="tickets">
<?php foreach ($orders as $o): $mins = intdiv(time() - strtotime($o['created_at']), 60); ?>
  <div class="ticket <?= strtolower($o['status']) ?><?= $mins >= 20 ? ' late' : '' ?>">
    <div class="ticket-head">
      <strong><?= e($o['order_no']) ?></strong>
      <span><?= e($o['order_type']) ?><?= $o['table_no'] ? ' &middot; Table ' . (int) $o['table_no'] : '' ?></span>
    </div>
    <div class="ticket-time"><?= status_badge($o['status']) ?> <?= elapsed($o['created_at']) ?> ago</div>
    <ul>
      <?php foreach (order_items($pdo, (int) $o['id']) as $it): ?><li><b><?= (int) $it['qty'] ?>x</b> <?= e($it['item_name']) ?></li><?php endforeach; ?>
    </ul>
    <?php if ($o['notes']): ?><div class="note">Note: <?= e($o['notes']) ?></div><?php endif; ?>
    <form method="post" action="action.php">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $o['id'] ?>"><input type="hidden" name="back" value="kitchen">
      <?php if ($o['status'] === 'Pending'): ?>
        <input type="hidden" name="status" value="Preparing"><button class="primary">Start Cooking</button>
      <?php else: ?>
        <input type="hidden" name="status" value="Ready"><button class="green">Mark as Ready</button>
      <?php endif; ?>
    </form>
  </div>
<?php endforeach; ?>
</div>
<?php page_footer();
