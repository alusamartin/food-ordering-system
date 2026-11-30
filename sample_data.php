<?php
// Optional: fills the database with 4 weeks of realistic orders for testing the dashboard and reports.
// Run from the command line AFTER importing database.sql:  php sample_data.php
require __DIR__ . '/config.php';
$pdo = db();
if ($pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn() > 0) exit("The orders table is not empty. Import a fresh database.sql first.\n");

mt_srand(2026);   // same data every time
$items = $pdo->query('SELECT * FROM menu_items WHERE is_active = 1')->fetchAll();
$fee = (float) setting('delivery_fee');
$names = ['Maria Santos', 'Jose Reyes', 'Ana Cruz', 'Mark Bautista', 'Liza Garcia', 'Paolo Ramos', 'Grace Tan', 'Kevin Lim', 'Joy Flores',
          'Carlo Mendoza', 'Rhea Castillo', 'Ben Aquino', 'Trisha Navarro', 'Miguel Torres', 'Ella Dizon', 'Ramon Villanueva'];
$users = $pdo->query('SELECT role, id FROM users')->fetchAll(PDO::FETCH_KEY_PAIR);
$count = 0;
for ($day = 27; $day >= 0; $day--) {
    $date = date('Y-m-d', strtotime("-$day days"));
    $n = $day === 0 ? 6 : mt_rand(6, 14);
    for ($k = 0; $k < $n; $k++) {
        $hour = [10, 11, 11, 12, 12, 12, 13, 13, 17, 18, 18, 19, 19, 20][mt_rand(0, 13)];
        $created = sprintf('%s %02d:%02d:%02d', $date, $hour, mt_rand(0, 59), mt_rand(0, 59));
        if ($day === 0 && strtotime($created) > time()) $created = date('Y-m-d H:i:s', time() - mt_rand(5, 90) * 60);
        $type = ['Dine-in', 'Dine-in', 'Pickup', 'Delivery', 'Delivery'][mt_rand(0, 4)];
        $lines = [];
        foreach ((array) array_rand($items, mt_rand(1, 4)) as $i) {
            $it = $items[$i];
            $q = mt_rand(1, 3);
            $lines[] = ['item_id' => (int) $it['id'], 'name' => $it['name'], 'price' => (float) $it['price'], 'qty' => $q, 'line_total' => round($it['price'] * $q, 2)];
        }
        if ($type === 'Delivery' && order_totals($lines, 'Pickup', 0)['subtotal'] < (float) setting('min_delivery_order')) $type = 'Pickup';
        $pay = mt_rand(1, 10) <= 4 ? 'GCash' : 'Cash';
        $d = ['customer_name' => $names[mt_rand(0, count($names) - 1)], 'phone' => '09' . mt_rand(100000000, 999999999), 'order_type' => $type,
              'table_no' => $type === 'Dine-in' ? mt_rand(1, (int) setting('tables')) : null,
              'address' => $type === 'Delivery' ? mt_rand(10, 250) . ' ' . ['Mabini St., Brgy. San Roque', 'Luna St., Brgy. Poblacion', 'Bonifacio Ave., Brgy. Malinis', 'Purok 4, Brgy. Bagong Silang'][mt_rand(0, 3)] : '',
              'notes' => mt_rand(1, 6) === 1 ? ['No onions please', 'Extra rice', 'Less spicy', 'Add utensils'][mt_rand(0, 3)] : '',
              'payment_method' => $pay, 'payment_ref' => $pay === 'GCash' ? (string) mt_rand(1000000000, 9999999999) . mt_rand(100, 999) : ''];
        [$id] = place_order($pdo, $d, $lines, $fee, $created);
        // walk the order through the workflow with realistic times
        $t = strtotime($created);
        $final = $day === 0 ? ['Pending', 'Preparing', 'Ready', 'Completed', 'Completed', 'Completed'][$k % 6] : (mt_rand(1, 25) === 1 ? 'Cancelled' : 'Completed');
        $path = $final === 'Cancelled' ? ['Cancelled'] : array_slice(['Preparing', 'Ready', $type === 'Delivery' ? 'Out for Delivery' : null, 'Completed'], 0, ['Pending' => 0, 'Preparing' => 1, 'Ready' => 2, 'Completed' => 4][$final]);
        $status = 'Pending'; $paid = 0; $completed = null;
        foreach (array_filter($path) as $s) {
            $t += mt_rand(3, 15) * 60;
            if ($day === 0) $t = min($t, time() - 60);
            $ts = date('Y-m-d H:i:s', $t);
            if ($s === 'Completed' && !$paid) { $paid = 1; add_log($pdo, $id, $status, $users['cashier'], 'Payment received (' . $pay . ')', $ts); }
            add_log($pdo, $id, $s, $s === 'Preparing' || $s === 'Ready' ? $users['kitchen'] : $users['cashier'], $s === 'Cancelled' ? 'Reason: Customer changed their mind' : '', $ts);
            $status = $s;
            if ($s === 'Completed') $completed = $ts;
        }
        $pdo->prepare('UPDATE orders SET status = ?, is_paid = ?, cancel_reason = ?, updated_at = ?, completed_at = ? WHERE id = ?')
            ->execute([$status, $paid, $status === 'Cancelled' ? 'Customer changed their mind' : '', date('Y-m-d H:i:s', $t), $completed, $id]);
        $count++;
    }
}
echo "Created $count sample orders.\n";
