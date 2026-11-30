<?php
require 'config.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = (int) ($_POST['item_id'] ?? 0);
    $qty = max(1, min((int) ($_POST['qty'] ?? 1), MAX_QTY));
    $st = $pdo->prepare('SELECT name FROM menu_items WHERE id = ? AND is_active = 1 AND is_available = 1');
    $st->execute([$id]);
    if ($name = $st->fetchColumn()) {
        cart_set($id, (cart()[$id] ?? 0) + $qty);
        flash("Added $qty x $name to your cart.");
    } else {
        flash('Sorry, that item is not available right now.', 'error');
    }
    redirect('index.php' . (isset($_POST['cat']) && $_POST['cat'] !== '' ? '?cat=' . (int) $_POST['cat'] : ''));
}

$cat = (int) ($_GET['cat'] ?? 0);
$q = trim($_GET['q'] ?? '');
$cats = $pdo->query('SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order, name')->fetchAll();
$sql = 'SELECT m.*, c.name AS category FROM menu_items m JOIN categories c ON c.id = m.category_id
        WHERE m.is_active = 1 AND c.is_active = 1';
$args = [];
if ($cat) { $sql .= ' AND m.category_id = ?'; $args[] = $cat; }
if ($q !== '') { $sql .= ' AND (m.name LIKE ? OR m.description LIKE ?)'; $args[] = "%$q%"; $args[] = "%$q%"; }
$st = $pdo->prepare($sql . ' ORDER BY c.sort_order, m.name');
$st->execute($args);
$items = $st->fetchAll();

page_header('Menu', 'public', 'index.php');
?>
<div class="hero">
  <h1>Order your favorites online</h1>
  <p>Dine-in, pickup or delivery. Pay with cash or GCash. Delivery fee <?= money(setting('delivery_fee')) ?>, minimum delivery order <?= money(setting('min_delivery_order')) ?>.</p>
</div>
<form class="filters" method="get">
  <a class="chip<?= $cat ? '' : ' on' ?>" href="index.php">All</a>
  <?php foreach ($cats as $c): ?>
    <a class="chip<?= $cat === (int) $c['id'] ? ' on' : '' ?>" href="index.php?cat=<?= $c['id'] ?>"><?= e($c['name']) ?></a>
  <?php endforeach; ?>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search the menu...">
  <?php if ($cat): ?><input type="hidden" name="cat" value="<?= $cat ?>"><?php endif; ?>
  <button>Search</button>
</form>
<?php if (!$items): ?><p class="muted">No menu items found.</p><?php endif; ?>
<div class="menu-grid">
<?php foreach ($items as $it): ?>
  <div class="dish<?= $it['is_available'] ? '' : ' soldout' ?>">
    <div class="dish-top"><span class="tag"><?= e($it['category']) ?></span><span class="price"><?= money($it['price']) ?></span></div>
    <h3><?= e($it['name']) ?></h3>
    <p><?= e($it['description']) ?></p>
    <?php if ($it['is_available']): ?>
    <form method="post" class="add">
      <?= csrf_field() ?>
      <input type="hidden" name="item_id" value="<?= $it['id'] ?>">
      <input type="hidden" name="cat" value="<?= $cat ?: '' ?>">
      <input type="number" name="qty" value="1" min="1" max="<?= MAX_QTY ?>" aria-label="Quantity">
      <button>Add to cart</button>
    </form>
    <?php else: ?>
    <div class="soldout-label">Sold out today</div>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
<?php page_footer();
