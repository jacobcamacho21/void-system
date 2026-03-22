-- Run this SQL in your MySQL client or phpMyAdmin to create a new orders and order_items table for your void_inventory database.

-- ORDERS TABLE
CREATE TABLE IF NOT EXISTS orders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NULL,
    customer_name VARCHAR(255) NOT NULL,
    order_ref VARCHAR(32) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;


