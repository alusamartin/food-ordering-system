Food Ordering System (PHP + MySQL)
Free source code from sourcecodester.com

An online food ordering system for a small restaurant, carinderia or cafe:
customers order from the online menu (dine-in, pickup or delivery) and track
their order; staff run orders through the kitchen and the cashier.

REQUIREMENTS
- PHP 8.1 or newer (tested with PHP 8.3)
- MySQL 5.7/8 or MariaDB 10.4+ (tested with MariaDB 11.8)
- XAMPP, Laragon or WAMP

INSTALLATION
1. Copy the "food-ordering-system" folder to C:\xampp\htdocs\
2. Start Apache and MySQL in the XAMPP Control Panel.
3. Open http://localhost/phpmyadmin, click Import and choose database.sql.
   It creates the database food_ordering_db with 5 categories, 18 menu items
   and three staff accounts.
4. Optional: 4 weeks of sample orders for the dashboard and reports:
   C:\xampp\php\php.exe C:\xampp\htdocs\food-ordering-system\sample_data.php
5. If your MySQL user has a password, edit DB_USER / DB_PASS in config.php.
6. Customer menu:  http://localhost/food-ordering-system/
   Staff login:    http://localhost/food-ordering-system/login.php

DEMO STAFF ACCOUNTS (change the passwords!)
- admin / admin123        Admin: everything, plus users, categories and settings
- cashier / cashier123    Cashier: orders, payments, menu items, reports
- kitchen / kitchen123    Kitchen: kitchen display, start cooking, mark ready

ORDER WORKFLOW
Pending -> Preparing -> Ready -> Completed
Delivery orders: Ready -> Out for Delivery -> Completed
- Kitchen staff can only start orders and mark them ready.
- An order must be marked as paid before it can be completed.
- Pending or Preparing orders can be cancelled by a cashier/admin with a reason.
- Every change is saved in order_logs with the user and time.
- Order items keep the price they were ordered at, even if the menu price changes.

SETTINGS (admin > Settings)
Restaurant name, address, phone/GCash number, delivery fee, minimum delivery
order and the number of dine-in tables.

TESTS
- php tests/test_functions.php                     (21 unit checks, no database)
- Import a fresh database.sql (no sample data), run "php -S localhost:8000"
  in the project folder, then: python tests/test_app.py http://localhost:8000
  (needs: pip install requests)
