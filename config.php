<?php
// ---- Database settings (edit for your XAMPP / hosting account) ----
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'food_ordering_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

define('SITE_NAME', 'Food Ordering System');
define('ORDER_PREFIX', 'ORD');      // order numbers look like ORD-261129-001
define('CURRENCY', '₱');

date_default_timezone_set('Asia/Manila');

require __DIR__ . '/includes/functions.php';
