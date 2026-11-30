<?php
require 'config.php';
require_staff(['admin']);
$pdo = db();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim($_POST['name'] ?? '');
    $sort = (int) ($_POST['sort_order'] ?? 0);
    $id = (int) ($_POST['id'] ?? 0);
    if (isset($_POST['toggle'])) {
        $pdo->prepare('UPDATE categories SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
        flash('Category updated.');
        redirect('categories.php');
    }
    if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
        $error = 'Category name must be 2 to 60 characters.';
    } else {
        $dup = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE name = ? AND id <> ?');
        $dup->execute([$name, $id]);
        if ($dup->fetchColumn()) {
            $error = 'That category already exists.';
        } else {
            $id ? $pdo->prepare('UPDATE categories SET name = ?, sort_order = ? WHERE id = ?')->execute([$name, $sort, $id])
                : $pdo->prepare('INSERT INTO categories (name, sort_order) VALUES (?, ?)')->execute([$name, $sort]);
            flash('Category saved.');
            redirect('categories.php');
        }
    }
}
$cats = $pdo->query('SELECT c.*, (SELECT COUNT(*) FROM menu_items m WHERE m.category_id = c.id AND m.is_active = 1) AS items FROM categories c ORDER BY sort_order, name')->fetchAll();
page_header('Categories', 'staff', 'categories.php');
?>
<h1>Categories</h1>
<?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
<div class="grid2">
<div class="panel">
<table>
  <tr><th>Order</th><th>Name</th><th class="num">Items</th><th>Status</th><th></th></tr>
  <?php foreach ($cats as $c): ?>
  <tr>
    <td><?= (int) $c['sort_order'] ?></td><td><?= e($c['name']) ?></td><td class="num"><?= (int) $c['items'] ?></td>
    <td><?= $c['is_active'] ? '<span class="badge green">Shown</span>' : '<span class="badge gray">Hidden</span>' ?></td>
    <td><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="small" name="toggle" value="1"><?= $c['is_active'] ? 'Hide' : 'Show' ?></button></form></td>
  </tr>
  <?php endforeach; ?>
</table>
</div>
<form method="post" class="panel">
  <h2>Add category</h2>
  <?= csrf_field() ?>
  <label>Name <input name="name" required maxlength="60"></label>
  <label>Sort order <input type="number" name="sort_order" value="<?= count($cats) + 1 ?>"></label>
  <button class="primary">Add Category</button>
</form>
</div>
<?php page_footer();
