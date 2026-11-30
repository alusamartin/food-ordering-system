<?php
require 'config.php';
require_staff(['admin', 'cashier']);
$pdo = db();
$id = (int) ($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM menu_items WHERE id = ? AND is_active = 1');
$st->execute([$id]);
$item = $id ? $st->fetch() : ['name' => '', 'description' => '', 'price' => '', 'category_id' => '', 'is_available' => 1];
if (!$item) { http_response_code(404); exit('Menu item not found.'); }
$cats = $pdo->query('SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order, name')->fetchAll();
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $item = ['name' => trim($_POST['name'] ?? ''), 'description' => trim($_POST['description'] ?? ''), 'price' => trim($_POST['price'] ?? ''),
             'category_id' => (int) ($_POST['category_id'] ?? 0), 'is_available' => isset($_POST['is_available']) ? 1 : 0];
    if (mb_strlen($item['name']) < 2 || mb_strlen($item['name']) > 100) $errors['name'] = 'Name must be 2 to 100 characters.';
    if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $item['price']) || (float) $item['price'] <= 0) $errors['price'] = 'Enter a price greater than 0, e.g. 125 or 125.50.';
    if (!in_array($item['category_id'], array_map('intval', array_column($cats, 'id')), true)) $errors['category_id'] = 'Choose a category.';
    if (mb_strlen($item['description']) > 255) $errors['description'] = 'Description is limited to 255 characters.';
    $dup = $pdo->prepare('SELECT COUNT(*) FROM menu_items WHERE name = ? AND id <> ? AND is_active = 1');
    $dup->execute([$item['name'], $id]);
    if ($dup->fetchColumn()) $errors['name'] = 'Another menu item already has this name.';
    if (!$errors) {
        if ($id) {
            $pdo->prepare('UPDATE menu_items SET name=?, description=?, price=?, category_id=?, is_available=? WHERE id=?')
                ->execute([$item['name'], $item['description'], $item['price'], $item['category_id'], $item['is_available'], $id]);
        } else {
            $pdo->prepare('INSERT INTO menu_items (name, description, price, category_id, is_available) VALUES (?,?,?,?,?)')
                ->execute([$item['name'], $item['description'], $item['price'], $item['category_id'], $item['is_available']]);
        }
        flash('Menu item saved. Existing orders keep the price they were placed with.');
        redirect('menu_items.php');
    }
}
page_header($id ? 'Edit Menu Item' : 'Add Menu Item', 'staff', 'menu_items.php');
?>
<h1><?= $id ? 'Edit Menu Item' : 'Add Menu Item' ?></h1>
<form method="post" class="panel narrow" novalidate>
  <?= csrf_field() ?>
  <label>Name <input name="name" value="<?= e($item['name']) ?>" required></label><?= field_error($errors, 'name') ?>
  <label>Category <select name="category_id"><option value="">-- choose --</option>
    <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>"<?= (int) $item['category_id'] === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
  </select></label><?= field_error($errors, 'category_id') ?>
  <label>Price (<?= CURRENCY ?>) <input name="price" value="<?= e($item['price']) ?>" inputmode="decimal" required></label><?= field_error($errors, 'price') ?>
  <label>Description <input name="description" value="<?= e($item['description']) ?>" maxlength="255"></label><?= field_error($errors, 'description') ?>
  <label class="check"><input type="checkbox" name="is_available"<?= $item['is_available'] ? ' checked' : '' ?>> Available for ordering</label>
  <button class="primary">Save</button> <a href="menu_items.php">Cancel</a>
</form>
<?php page_footer();
