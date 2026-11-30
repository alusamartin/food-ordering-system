<?php
// Unit checks for the business rules (no database needed): php tests/test_functions.php
define('DB_HOST', ''); define('DB_NAME', ''); define('DB_USER', ''); define('DB_PASS', '');
define('SITE_NAME', 'Food Ordering System'); define('ORDER_PREFIX', 'ORD'); define('CURRENCY', 'P');
require __DIR__ . '/../includes/functions.php';
$pass = $fail = 0;
function check(string $name, bool $ok): void { global $pass, $fail; $ok ? $pass++ : $fail++; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; }

check('phone 0917 123 4567 -> 09171234567', normalize_ph_mobile('0917 123 4567') === '09171234567');
check('phone +639171234567 -> 09171234567', normalize_ph_mobile('+639171234567') === '09171234567');
check('phone 12345 rejected', normalize_ph_mobile('12345') === null);
$lines = [['line_total' => 270.0], ['line_total' => 85.0]];
check('pickup totals have no delivery fee', order_totals($lines, 'Pickup', 49) === ['subtotal' => 355.0, 'delivery_fee' => 0.0, 'total' => 355.0]);
check('delivery totals add the fee', order_totals($lines, 'Delivery', 49)['total'] === 404.0);
check('0.1 + 0.2 style sums are rounded', order_totals([['line_total' => 0.1], ['line_total' => 0.2]], 'Pickup', 0)['subtotal'] === 0.3);
$cfg = ['tables' => 12, 'min_delivery_order' => 300];
$ok = ['customer_name' => 'Ana Cruz', 'phone' => '0917 555 0142', 'order_type' => 'Dine-in', 'table_no' => '5', 'payment_method' => 'Cash'];
[$d, $e] = validate_checkout($ok, 355, $cfg);
check('valid dine-in order passes', $e === [] && $d['table_no'] === 5 && $d['phone'] === '09175550142');
[, $e] = validate_checkout(array_merge($ok, ['table_no' => '13']), 355, $cfg);
check('table 13 of 12 rejected', isset($e['table_no']));
[, $e] = validate_checkout(array_merge($ok, ['order_type' => 'Delivery', 'address' => 'Purok 4, Brgy. Bagong Silang']), 250, $cfg);
check('delivery below minimum rejected', isset($e['cart']));
[, $e] = validate_checkout(array_merge($ok, ['order_type' => 'Delivery', 'address' => 'short']), 400, $cfg);
check('short delivery address rejected', isset($e['address']));
[, $e] = validate_checkout(array_merge($ok, ['payment_method' => 'GCash', 'payment_ref' => '12']), 355, $cfg);
check('GCash without a valid reference rejected', isset($e['payment_ref']));
[$d, $e] = validate_checkout(array_merge($ok, ['order_type' => 'Pickup', 'address' => 'ignored', 'payment_ref' => 'X']), 355, $cfg);
check('pickup clears address and cash clears reference', $e === [] && $d['address'] === '' && $d['payment_ref'] === '' && $d['table_no'] === null);
$o = ['status' => 'Ready', 'order_type' => 'Delivery', 'is_paid' => 1];
check('ready delivery goes out for delivery', next_statuses($o) === ['Out for Delivery']);
check('ready pickup goes to completed', next_statuses(array_merge($o, ['order_type' => 'Pickup'])) === ['Completed']);
check('completed is final', next_statuses(['status' => 'Completed', 'order_type' => 'Pickup']) === []);
check('kitchen cannot cancel', status_block_reason(['status' => 'Pending', 'order_type' => 'Pickup', 'is_paid' => 0], 'Cancelled', 'kitchen', 'out of stock') !== null);
check('cancel needs a reason', status_block_reason(['status' => 'Pending', 'order_type' => 'Pickup', 'is_paid' => 0], 'Cancelled', 'cashier', '') !== null);
check('unpaid order cannot be completed', status_block_reason(['status' => 'Ready', 'order_type' => 'Pickup', 'is_paid' => 0], 'Completed', 'cashier') !== null);
check('pending cannot jump to ready', status_block_reason(['status' => 'Pending', 'order_type' => 'Pickup', 'is_paid' => 1], 'Ready', 'admin') !== null);
check('elapsed formats hours', elapsed('2026-11-29 10:00:00', '2026-11-29 11:05:00') === '1 h 05 min');
check('csv_safe neutralizes formulas', csv_safe('=HYPERLINK("x")') === "'=HYPERLINK(\"x\")");
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
