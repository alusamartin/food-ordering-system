<?php
require 'config.php';
require_staff(['admin', 'cashier']);
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    if (isset($_POST['toggle'])) {
        $pdo->prepare('UPDATE menu_items SET is_available = 1 - is_available WHERE id = ?')->execute([$id]);
        flash('Availability updated.');
    } elseif (isset($_POST['delete']) && role() === 'admin') {
        // soft delete: old orders still point to the item
        $pdo->prepare('UPDATE menu_items SET is_active = 0 WHERE id = ?')->execute([$id]);
        flash('Menu item removed.');
    }
    redirect('menu_items.php');
}
$items = $pdo->query("SELECT m.*, c.name AS category,
    (SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.item_id = m.id AND o.status = 'Completed') AS sold
    FROM menu_items m JOIN categories c ON c.id = m.category_id WHERE m.is_active = 1 ORDER BY c.sort_order, m.name")->fetchAll();
page_header('Menu Items', 'staff', 'menu_items.php');
?>
<h1>Menu Items <a class="btn primary right" href="item_form.php">+ Add Item</a></h1>
<div class="panel">
<table>
  <tr><th>Item</th><th>Category</th><th class="num">Price</th><th class="num">Sold</th><th>Status</th><th></th></tr>
  <?php foreach ($items as $it): ?>
  <tr>
    <td><b><?= e($it['name']) ?></b><br><small class="muted"><?= e($it['description']) ?></small></td>
    <td><?= e($it['category']) ?></td>
    <td class="num"><?= money($it['price']) ?></td>
    <td class="num"><?= (int) $it['sold'] ?></td>
    <td><?= $it['is_available'] ? '<span class="badge green">Available</span>' : '<span class="badge red">Sold out</span>' ?></td>
    <td class="nowrap">
      <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $it['id'] ?>">
        <button class="small" name="toggle" value="1"><?= $it['is_available'] ? 'Mark sold out' : 'Mark available' ?></button>
        <?php if (role() === 'admin'): ?><button class="small danger" name="delete" value="1" onclick="return confirm('Remove this item from the menu?')">Remove</button><?php endif; ?>
      </form>
      <a class="small" href="item_form.php?id=<?= $it['id'] ?>">Edit</a>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
</div>
<?php page_footer();
