<?php
require 'config.php';
require_staff(['admin']);
$pdo = db();
$id = (int) ($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM users WHERE id = ?');
$st->execute([$id]);
$u = $id ? $st->fetch() : ['username' => '', 'full_name' => '', 'role' => 'cashier', 'is_active' => 1];
if (!$u) { http_response_code(404); exit('User not found.'); }
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $u = ['username' => trim($_POST['username'] ?? ''), 'full_name' => trim($_POST['full_name'] ?? ''),
          'role' => $_POST['role'] ?? '', 'is_active' => isset($_POST['is_active']) ? 1 : 0];
    $pw = $_POST['password'] ?? '';
    if (!preg_match('/^[a-z0-9_.]{3,50}$/i', $u['username'])) $errors['username'] = 'Use 3 to 50 letters, digits, dots or underscores.';
    if (mb_strlen($u['full_name']) < 2) $errors['full_name'] = 'Enter the full name.';
    if (!in_array($u['role'], ['admin', 'cashier', 'kitchen'], true)) $errors['role'] = 'Choose a role.';
    if ((!$id || $pw !== '') && strlen($pw) < 8) $errors['password'] = 'Password must be at least 8 characters.';
    if ($id === current_user_id() && (!$u['is_active'] || $u['role'] !== 'admin')) $errors['role'] = 'You cannot deactivate or demote your own account.';
    $dup = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ? AND id <> ?');
    $dup->execute([$u['username'], $id]);
    if ($dup->fetchColumn()) $errors['username'] = 'That username is taken.';
    if (!$errors) {
        if ($id) {
            $pdo->prepare('UPDATE users SET username=?, full_name=?, role=?, is_active=? WHERE id=?')->execute([$u['username'], $u['full_name'], $u['role'], $u['is_active'], $id]);
            if ($pw !== '') $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
        } else {
            $pdo->prepare('INSERT INTO users (username, password_hash, full_name, role, is_active) VALUES (?,?,?,?,?)')
                ->execute([$u['username'], password_hash($pw, PASSWORD_DEFAULT), $u['full_name'], $u['role'], $u['is_active']]);
        }
        flash('User saved.');
        redirect('users.php');
    }
}
page_header($id ? 'Edit User' : 'Add User', 'staff', 'users.php');
?>
<h1><?= $id ? 'Edit User' : 'Add User' ?></h1>
<form method="post" class="panel narrow" novalidate>
  <?= csrf_field() ?>
  <label>Full name <input name="full_name" value="<?= e($u['full_name']) ?>"></label><?= field_error($errors, 'full_name') ?>
  <label>Username <input name="username" value="<?= e($u['username']) ?>"></label><?= field_error($errors, 'username') ?>
  <label>Role <select name="role"><?php foreach (['admin' => 'Admin', 'cashier' => 'Cashier', 'kitchen' => 'Kitchen'] as $k => $v): ?><option value="<?= $k ?>"<?= $u['role'] === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label><?= field_error($errors, 'role') ?>
  <label>Password <?= $id ? '<small class="muted">(leave blank to keep the current password)</small>' : '' ?> <input type="password" name="password"></label><?= field_error($errors, 'password') ?>
  <label class="check"><input type="checkbox" name="is_active"<?= $u['is_active'] ? ' checked' : '' ?>> Active</label>
  <button class="primary">Save</button> <a href="users.php">Cancel</a>
</form>
<?php page_footer();
