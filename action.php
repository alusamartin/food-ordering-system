<?php
require 'config.php';
require_staff();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('orders.php');
verify_csrf();
$pdo = db();
$id = (int) ($_POST['id'] ?? 0);
if (($_POST['action'] ?? '') === 'paid') {
    $err = role() === 'kitchen' ? 'Kitchen staff cannot record payments.' : mark_paid($pdo, $id, current_user_id());
    flash($err ?? 'Payment recorded.', $err ? 'error' : 'success');
} else {
    $to = (string) ($_POST['status'] ?? '');
    $err = change_status($pdo, $id, $to, role(), current_user_id(), (string) ($_POST['reason'] ?? ''));
    flash($err ?? "Order marked as $to.", $err ? 'error' : 'success');
}
$back = $_POST['back'] ?? '';
redirect($back === 'kitchen' ? 'kitchen.php' : 'order_view.php?id=' . $id);
