<?php
require 'config.php';
if (!empty($_SESSION['user_id'])) redirect(role() === 'kitchen' ? 'kitchen.php' : 'dashboard.php');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $st = db()->prepare('SELECT * FROM users WHERE username = ? AND is_active = 1');
    $st->execute([trim($_POST['username'] ?? '')]);
    $u = $st->fetch();
    if ($u && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $u['id'];
        $_SESSION['role'] = $u['role'];
        $_SESSION['full_name'] = $u['full_name'];
        redirect($u['role'] === 'kitchen' ? 'kitchen.php' : 'dashboard.php');
    }
    $error = 'Invalid username or password.';
}
?><!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Staff Login - <?= e(setting('restaurant_name', SITE_NAME)) ?></title><link rel="stylesheet" href="assets/style.css"></head>
<body class="login-page">
<form method="post" class="login-box">
  <h1><?= e(setting('restaurant_name', SITE_NAME)) ?></h1>
  <p class="muted">Staff login &middot; Food Ordering System</p>
  <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
  <?= csrf_field() ?>
  <label>Username <input name="username" required autofocus></label>
  <label>Password <input type="password" name="password" required></label>
  <button class="primary big">Login</button>
  <p class="muted small">Demo: admin / admin123 &middot; cashier / cashier123 &middot; kitchen / kitchen123</p>
  <p><a href="index.php">&larr; Back to the online menu</a></p>
</form>
</body></html>
