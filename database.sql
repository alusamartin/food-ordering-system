-- Food Ordering System (PHP + MySQL) - sourcecodester.com
CREATE DATABASE IF NOT EXISTS food_ordering_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE food_ordering_db;

DROP TABLE IF EXISTS order_logs, order_items, orders, menu_items, categories, users, settings;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(100) NOT NULL,
  role ENUM('admin','cashier','kitchen') NOT NULL DEFAULT 'cashier',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL UNIQUE,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE menu_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  category_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  description VARCHAR(255) NOT NULL DEFAULT '',
  price DECIMAL(10,2) NOT NULL,
  is_available TINYINT(1) NOT NULL DEFAULT 1,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (category_id) REFERENCES categories(id)
) ENGINE=InnoDB;

CREATE TABLE orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_no VARCHAR(20) NOT NULL UNIQUE,
  customer_name VARCHAR(100) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  order_type ENUM('Dine-in','Pickup','Delivery') NOT NULL,
  table_no INT NULL,
  address VARCHAR(255) NOT NULL DEFAULT '',
  notes VARCHAR(255) NOT NULL DEFAULT '',
  payment_method ENUM('Cash','GCash') NOT NULL DEFAULT 'Cash',
  payment_ref VARCHAR(30) NOT NULL DEFAULT '',
  is_paid TINYINT(1) NOT NULL DEFAULT 0,
  subtotal DECIMAL(10,2) NOT NULL,
  delivery_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
  total DECIMAL(10,2) NOT NULL,
  status ENUM('Pending','Preparing','Ready','Out for Delivery','Completed','Cancelled') NOT NULL DEFAULT 'Pending',
  cancel_reason VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  completed_at DATETIME NULL,
  INDEX (status), INDEX (created_at)
) ENGINE=InnoDB;

CREATE TABLE order_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  item_id INT NOT NULL,
  item_name VARCHAR(100) NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  qty INT NOT NULL,
  line_total DECIMAL(10,2) NOT NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY (item_id) REFERENCES menu_items(id)
) ENGINE=InnoDB;

CREATE TABLE order_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  status VARCHAR(30) NOT NULL,
  user_id INT NULL,
  remarks VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE settings (
  name VARCHAR(50) PRIMARY KEY,
  value VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

INSERT INTO settings (name, value) VALUES
('restaurant_name', 'Kusina ni Aling Nena'),
('address', '123 Rizal Street, Poblacion'),
('phone', '0917 555 0123'),
('delivery_fee', '49.00'),
('min_delivery_order', '300.00'),
('tables', '12');

-- passwords: admin123, cashier123, kitchen123
INSERT INTO users (username, password_hash, full_name, role) VALUES
('admin',   '$2y$10$83QaqLoSZYHFDf.W14wTT.4Z0MbBwrJkGs8owRb4dTC5xFwlfMioi', 'Nena Villanueva', 'admin'),
('cashier', '$2y$10$ZCbA2Lw62/6wEWeNFb5P.OsH/9gnBwZUpgKypUvZm3a8ZoytnJTZK', 'Paolo Mendoza', 'cashier'),
('kitchen', '$2y$10$af5l6hsbexY3DOiUw0TDhuoCT2FUpZfHdZNCjy5lXWIrsG9NUtM.i', 'Chef Ramon Dizon', 'kitchen');

INSERT INTO categories (name, sort_order) VALUES
('Rice Meals', 1), ('Noodles', 2), ('Snacks', 3), ('Desserts', 4), ('Drinks', 5);

INSERT INTO menu_items (category_id, name, description, price) VALUES
(1, 'Chicken Adobo with Rice', 'Braised in soy sauce, vinegar and garlic, served with steamed rice', 135.00),
(1, 'Pork Sinigang', 'Sour tamarind soup with vegetables, good for 1, with rice', 165.00),
(1, 'Beef Tapa (Tapsilog)', 'Cured beef, garlic fried rice and fried egg', 150.00),
(1, 'Lechon Kawali with Rice', 'Crispy fried pork belly with liver sauce', 170.00),
(1, 'Bangus Sisig', 'Sizzling milkfish sisig with calamansi, with rice', 145.00),
(2, 'Pancit Canton', 'Stir-fried egg noodles with vegetables and pork', 120.00),
(2, 'Pancit Palabok', 'Rice noodles with shrimp sauce, egg and chicharon', 125.00),
(2, 'Lomi', 'Thick egg noodle soup with pork and kikiam', 110.00),
(3, 'Lumpiang Shanghai (6 pcs)', 'Crispy pork spring rolls with sweet chili sauce', 85.00),
(3, 'Pork BBQ Stick', 'Grilled marinated pork skewer', 45.00),
(3, 'Kwek-Kwek (5 pcs)', 'Battered quail eggs with vinegar dip', 50.00),
(4, 'Halo-Halo', 'Shaved ice with sweet beans, leche flan and ube', 95.00),
(4, 'Leche Flan', 'Classic caramel custard slice', 60.00),
(4, 'Turon (2 pcs)', 'Banana and jackfruit spring rolls with caramel', 40.00),
(5, 'Iced Tea (Large)', 'House-brewed sweet iced tea', 45.00),
(5, 'Buko Juice', 'Fresh young coconut juice', 55.00),
(5, 'Calamansi Juice', 'Freshly squeezed calamansi with honey', 50.00),
(5, 'Bottled Water', '500 ml', 20.00);
