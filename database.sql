-- QuickKart Nepal - database
-- Import in phpMyAdmin: Import > choose this file > Go

CREATE DATABASE IF NOT EXISTS quickkart_nepal;
USE quickkart_nepal;

-- password is empty (NULL) for people who only sign in with Google
-- reset_code_hash and reset_expires are for "Forgot password" (forgot-password.php):
-- the hash of the code in the emailed link, and when that link stops working
-- Naming rule: the primary key is tablename_id (user_id, shop_id).
-- A foreign key uses the same name as the key it points to,
-- e.g. a user_id column in another table points to users.user_id.

CREATE TABLE IF NOT EXISTS users (
    user_id    INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(100) NOT NULL,
    email      VARCHAR(150) NOT NULL UNIQUE,
    phone      VARCHAR(20),
    address    VARCHAR(255),
    photo      VARCHAR(255),
    google_id  VARCHAR(50) UNIQUE,
    password   VARCHAR(255),
    reset_code_hash CHAR(64) UNIQUE,
    reset_expires   DATETIME,
    role       ENUM('customer', 'vendor', 'rider', 'admin') NOT NULL DEFAULT 'customer',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- If your database was made with an older copy of this file,
-- these lines add the new columns. Safe to run more than once.
ALTER TABLE users
    CHANGE COLUMN IF EXISTS id user_id INT NOT NULL AUTO_INCREMENT,
    ADD COLUMN IF NOT EXISTS phone     VARCHAR(20)  AFTER email,
    ADD COLUMN IF NOT EXISTS address   VARCHAR(255) AFTER phone,
    ADD COLUMN IF NOT EXISTS photo     VARCHAR(255) AFTER address,
    ADD COLUMN IF NOT EXISTS google_id VARCHAR(50)  UNIQUE AFTER photo,
    MODIFY password VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS reset_code_hash CHAR(64) UNIQUE AFTER password,
    ADD COLUMN IF NOT EXISTS reset_expires   DATETIME AFTER reset_code_hash;

-- Default admin login
--   Email:    admin@quickkart.test
--   Password: Admin@123
INSERT IGNORE INTO users (name, email, password, role)
VALUES ('Admin', 'admin@quickkart.test', '$2y$10$hESE5PeV8E59D6.yLnUMPOjOgjhpNGaHl2e0hT7aNwE7Abgzzw6rS', 'admin');

-- Kirana shops
-- distance_km is a sample value for now (distance from Tokha-8)
CREATE TABLE IF NOT EXISTS shops (
    shop_id     INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL UNIQUE,
    name_np     VARCHAR(100),
    address     VARCHAR(150),
    distance_km DECIMAL(4,1),
    photo       VARCHAR(255),
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- Rename the old "id" column if the table was made with an older copy of this file
ALTER TABLE shops CHANGE COLUMN IF EXISTS id shop_id INT NOT NULL AUTO_INCREMENT;

-- Sample shops
-- Put a photo in images/shops/ with the same file name and it shows on the card
INSERT IGNORE INTO shops (name, name_np, address, distance_km, photo) VALUES
('Shrestha Kirana Pasal', 'श्रेष्ठ किराना पसल', 'Tokha-8, Kathmandu', 0.8, 'images/shops/shop1.jpg'),
('Maharjan Fresh Store',  'महर्जन फ्रेस स्टोर',  'Tokha-7, Kathmandu', 1.2, 'images/shops/shop2.jpg'),
('Sharma General Store',  'शर्मा जनरल स्टोर',   'Tokha-9, Kathmandu', 1.9, 'images/shops/shop3.jpg'),
('Newa Fresh Mart',       'नेवा फ्रेस मार्ट',     'Tokha-5, Kathmandu', 2.4, 'images/shops/shop4.jpg');
