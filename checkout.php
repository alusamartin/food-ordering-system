<?php
require 'config.php';
$pdo = db();
$cfg = ['tables' => setting('tables', 10), 'min_delivery_order' => setting('min_delivery_order', 0)];
$fee = (float) setting('delivery_fee', 0);

$lines = cart_lines($pdo, cart(), $removed);
if (!$lines && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    flash('Your cart is empty.', 'error');
    redirect('index.php');
}
$errors = [];
$d = ['customer_name' => '', 'phone' => '', 'order_type' => 'Pickup', 'table_no' => '', 'address' => '', 'notes' => '', 'payment_method' => 'Cash', 'payment_ref' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $sub = order_totals($lines, 'Pickup', 0)['subtotal'];
    [$d, $errors] = validate_checkout($_POST, $sub, $cfg);
    if ($removed) $errors['cart'] = 'Some items are no longer available: ' . implode(', ', $removed) . '. Please review your cart.';
    if (!$errors) {
        [$id, $no] = place_order($pdo, $d, $lines, $fee);
        $_SESSION['cart'] = [];
        $_SESSION['my_orders'][] = $no;
        flash("Thank you! Your order $no has been placed.");
        redirect('track.php?no=' . urlencode($no) . '&phone=' . urlencode($d['phone']));
    }
    $d['table_no'] = $d['table_no'] ?? ($_POST['table_no'] ?? '');
}
$t = order_totals($lines, $d['order_type'] ?: 'Pickup', $fee);

page_header('Checkout', 'public', 'cart.php');
?>
<h1>Checkout</h1>
<?= field_error($errors, 'cart') ? '<div class="alert error">' . e($errors['cart']) . '</div>' : '' ?>
<div class="grid2">
<form method="post" class="panel" id="checkout" novalidate>
  <?= csrf_field() ?>
  <h2>Your details</h2>
  <label>Full name <input name="customer_name" value="<?= e($d['customer_name']) ?>" required maxlength="100"></label><?= field_error($errors, 'customer_name') ?>
  <label>Mobile number <input name="phone" value="<?= e($d['phone']) ?>" placeholder="0917 123 4567" required></label><?= field_error($errors, 'phone') ?>
  <h2>Order type</h2>
  <div class="radios">
    <?php foreach (['Dine-in', 'Pickup', 'Delivery'] as $type): ?>
      <label class="radio"><input type="radio" name="order_type" value="<?= $type ?>"<?= $d['order_type'] === $type ? ' checked' : '' ?>> <?= $type ?></label>
    <?php endforeach; ?>
  </div><?= field_error($errors, 'order_type') ?>
  <label data-show="Dine-in">Table number
    <select name="table_no"><option value="">-- choose --</option>
    <?php for ($i = 1; $i <= (int) $cfg['tables']; $i++): ?><option<?= (string) $d['table_no'] === (string) $i ? ' selected' : '' ?>><?= $i ?></option><?php endfor; ?>
    </select></label><?= field_error($errors, 'table_no') ?>
  <label data-show="Delivery">Delivery address <textarea name="address" rows="2" placeholder="House no., street, barangay, landmark"><?= e($d['address']) ?></textarea></label><?= field_error($errors, 'address') ?>
  <label>Notes for the kitchen (optional) <input name="notes" value="<?= e($d['notes']) ?>" maxlength="255" placeholder="e.g. no onions, extra rice"></label><?= field_error($errors, 'notes') ?>
  <h2>Payment</h2>
  <div class="radios">
    <label class="radio"><input type="radio" name="payment_method" value="Cash"<?= $d['payment_method'] !== 'GCash' ? ' checked' : '' ?>> Cash</label>
    <label class="radio"><input type="radio" name="payment_method" value="GCash"<?= $d['payment_method'] === 'GCash' ? ' checked' : '' ?>> GCash</label>
  </div>
  <label data-pay="GCash">GCash reference number <input name="payment_ref" value="<?= e($d['payment_ref']) ?>" placeholder="Send to <?= e(setting('phone')) ?>, then enter the reference no."></label><?= field_error($errors, 'payment_ref') ?>
  <button class="primary big">Place Order (<?= money($t['total']) ?>)</button>
</form>
<div class="panel">
  <h2>Order summary</h2>
  <table>
    <?php foreach ($lines as $l): ?>
      <tr><td><?= $l['qty'] ?> x <?= e($l['name']) ?></td><td class="num"><?= money($l['line_total']) ?></td></tr>
    <?php endforeach; ?>
    <tr><td>Subtotal</td><td class="num"><?= money($t['subtotal']) ?></td></tr>
    <tr><td>Delivery fee <small class="muted">(delivery only)</small></td><td class="num" id="fee"><?= money($t['delivery_fee']) ?></td></tr>
    <tr class="total"><td>Total</td><td class="num" id="total"><?= money($t['total']) ?></td></tr>
  </table>
  <p><a href="cart.php">Edit cart</a></p>
</div>
</div>
<script>
// Show only the fields that apply to the chosen order type and payment method.
const form = document.querySelector('#checkout');
const sub = <?= json_encode($t['subtotal']) ?>, fee = <?= json_encode($fee) ?>;
const peso = n => '<?= CURRENCY ?>' + n.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
function sync() {
  const type = form.order_type.value, pay = form.payment_method.value;
  form.querySelectorAll('[data-show]').forEach(el => el.hidden = el.dataset.show !== type);
  form.querySelectorAll('[data-pay]').forEach(el => el.hidden = el.dataset.pay !== pay);
  const f = type === 'Delivery' ? fee : 0;
  document.querySelector('#fee').textContent = peso(f);
  document.querySelector('#total').textContent = peso(sub + f);
  form.querySelector('button.primary').textContent = 'Place Order (' + peso(sub + f) + ')';
}
form.addEventListener('change', sync);
// Hide a field's error message as soon as the customer starts fixing it.
form.addEventListener('input', e => {
  const err = e.target.closest('label')?.nextElementSibling;
  if (err && err.classList.contains('err')) err.remove();
});
sync();
</script>
<?php page_footer();
