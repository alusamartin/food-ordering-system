<?php
require 'config.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (isset($_POST['remove'])) {
        cart_set((int) $_POST['remove'], 0);
        flash('Item removed from your cart.');
    } elseif (isset($_POST['clear'])) {
        $_SESSION['cart'] = [];
        flash('Your cart is now empty.');
    } else {
        foreach ((array) ($_POST['qty'] ?? []) as $id => $qty) {
            cart_set((int) $id, (int) $qty);
        }
        flash('Cart updated.');
    }
    redirect('cart.php');
}

$lines = cart_lines($pdo, cart(), $removed);
if ($removed) {
    // keep the session in sync with what can actually be ordered
    $keep = array_column($lines, 'item_id');
    foreach (cart() as $id => $q) if (!in_array((int) $id, $keep, true)) cart_set((int) $id, 0);
}
$t = order_totals($lines, 'Pickup', 0);

page_header('Your Cart', 'public', 'cart.php');
?>
<h1>Your Cart</h1>
<?php if ($removed): ?><div class="alert error">Removed because they are no longer available: <?= e(implode(', ', $removed)) ?></div><?php endif; ?>
<?php if (!$lines): ?>
  <div class="panel"><p>Your cart is empty. <a href="index.php">Browse the menu</a> to add something delicious.</p></div>
<?php else: ?>
<form method="post" class="panel">
  <?= csrf_field() ?>
  <table>
    <tr><th>Item</th><th class="num">Price</th><th class="num">Qty</th><th class="num">Amount</th><th></th></tr>
    <?php foreach ($lines as $l): ?>
    <tr>
      <td><?= e($l['name']) ?></td>
      <td class="num"><?= money($l['price']) ?></td>
      <td class="num"><input class="qty" type="number" name="qty[<?= $l['item_id'] ?>]" value="<?= $l['qty'] ?>" min="0" max="<?= MAX_QTY ?>"></td>
      <td class="num"><?= money($l['line_total']) ?></td>
      <td><button class="link danger" name="remove" value="<?= $l['item_id'] ?>">Remove</button></td>
    </tr>
    <?php endforeach; ?>
    <tr class="total"><td colspan="3">Subtotal</td><td class="num"><?= money($t['subtotal']) ?></td><td></td></tr>
  </table>
  <p class="muted">Set a quantity to 0 to remove an item. A delivery fee of <?= money(setting('delivery_fee')) ?> is added for delivery orders.</p>
  <div class="actions">
    <button>Update Cart</button>
    <button class="secondary" name="clear" value="1">Clear Cart</button>
    <a class="btn primary" href="checkout.php">Proceed to Checkout</a>
  </div>
</form>
<?php endif; ?>
<?php page_footer();
