-- QuickKart Nepal - database
-- Import in phpMyAdmin: Import > choose this file > Go

CREATE DATABASE IF NOT EXISTS quickkart_nepal;
USE quickkart_nepal;

CREATE TABLE IF NOT EXISTS users (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(100) NOT NULL,
    email      VARCHAR(150) NOT NULL UNIQUE,
    password   VARCHAR(255) NOT NULL,
    role       ENUM('customer', 'vendor', 'rider', 'admin') NOT NULL DEFAULT 'customer',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- Default admin login
--   Email:    admin@quickkart.test
--   Password: Admin@123
INSERT IGNORE INTO users (name, email, password, role)
VALUES ('Admin', 'admin@quickkart.test', '$2y$10$hESE5PeV8E59D6.yLnUMPOjOgjhpNGaHl2e0hT7aNwE7Abgzzw6rS', 'admin');
