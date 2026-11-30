<?php
require 'config.php';
require_staff(['admin']);
$pdo = db();
$fields = ['restaurant_name' => 'Restaurant name', 'address' => 'Address', 'phone' => 'Phone / GCash number',
           'delivery_fee' => 'Delivery fee', 'min_delivery_order' => 'Minimum order for delivery', 'tables' => 'Number of dine-in tables'];
$values = $pdo->query('SELECT name, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($fields as $k => $label) $values[$k] = trim($_POST[$k] ?? '');
    foreach (['restaurant_name', 'address', 'phone'] as $k) if ($values[$k] === '' || mb_strlen($values[$k]) > 255) $errors[$k] = 'Required (max 255 characters).';
    foreach (['delivery_fee', 'min_delivery_order'] as $k) if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $values[$k])) $errors[$k] = 'Enter an amount such as 49 or 49.00.';
    if (filter_var($values['tables'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 200]]) === false) $errors['tables'] = 'Enter 0 to 200.';
    if (!$errors) {
        $st = $pdo->prepare('REPLACE INTO settings (name, value) VALUES (?, ?)');
        foreach ($fields as $k => $label) $st->execute([$k, $values[$k]]);
        flash('Settings saved.');
        redirect('settings.php');
    }
}
page_header('Settings', 'staff', 'settings.php');
?>
<h1>Settings</h1>
<form method="post" class="panel narrow" novalidate>
  <?= csrf_field() ?>
  <?php foreach ($fields as $k => $label): ?>
    <label><?= e($label) ?> <input name="<?= $k ?>" value="<?= e($values[$k] ?? '') ?>"></label><?= field_error($errors, $k) ?>
  <?php endforeach; ?>
  <button class="primary">Save Settings</button>
</form>
<?php page_footer();
