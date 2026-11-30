<?php
require 'config.php';
require_staff(['admin']);
$users = db()->query('SELECT * FROM users ORDER BY role, full_name')->fetchAll();
page_header('Users', 'staff', 'users.php');
?>
<h1>Users <a class="btn primary right" href="user_form.php">+ Add User</a></h1>
<div class="panel">
<table>
  <tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th></th></tr>
  <?php foreach ($users as $u): ?>
  <tr><td><?= e($u['full_name']) ?></td><td><?= e($u['username']) ?></td><td><?= e(ucfirst($u['role'])) ?></td>
    <td><?= $u['is_active'] ? '<span class="badge green">Active</span>' : '<span class="badge gray">Inactive</span>' ?></td>
    <td><a href="user_form.php?id=<?= $u['id'] ?>">Edit</a></td></tr>
  <?php endforeach; ?>
</table>
<p class="muted">Roles: <b>Admin</b> manages everything; <b>Cashier</b> handles orders, payments, the menu and reports; <b>Kitchen</b> sees the kitchen display and can start orders and mark them ready.</p>
</div>
<?php page_footer();
