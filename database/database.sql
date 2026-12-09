-- QuickKart Nepal - database
-- Import in phpMyAdmin: Import > choose this file > Go

-- The file is UTF-8, so the Nepali names are saved correctly
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS quickkart_nepal;
USE quickkart_nepal;

-- password is empty (NULL) for people who only sign in with Google
-- reset_code_hash and reset_expires are for "Forgot password" (forgot-password.php):
-- the hash of the code in the emailed link, and when that link stops working
-- Naming rule: tables are plural, the primary key is the singular name + _id
-- (users.user_id, shops.shop_id, products.product_id, orders.order_id).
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

-- Default admin account (its password is not written here)
INSERT IGNORE INTO users (name, email, password, role)
VALUES ('Admin', 'admin@quickkart.test', '$2y$10$hESE5PeV8E59D6.yLnUMPOjOgjhpNGaHl2e0hT7aNwE7Abgzzw6rS', 'admin');

-- Kirana shops
-- user_id is the vendor who owns the shop (one shop for each vendor).
-- A shop has no owner (NULL) when its vendor account is deleted; the admin can then give it to another vendor.
-- distance_km is typed in by the vendor for now (distance from Tokha-8)
CREATE TABLE IF NOT EXISTS shops (
    shop_id     INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNIQUE,
    name        VARCHAR(100) NOT NULL UNIQUE,
    name_np     VARCHAR(100),
    address     VARCHAR(150),
    phone       VARCHAR(20),
    distance_km DECIMAL(4,1),
    photo       VARCHAR(255),
    is_open     TINYINT(1) NOT NULL DEFAULT 1,
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_shops_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE SET NULL
);

-- For databases made with an older copy of this file. Safe to run more than once.
ALTER TABLE shops
    CHANGE COLUMN IF EXISTS id shop_id INT NOT NULL AUTO_INCREMENT,
    ADD COLUMN IF NOT EXISTS user_id INT UNIQUE AFTER shop_id,
    ADD COLUMN IF NOT EXISTS phone   VARCHAR(20) AFTER address,
    ADD COLUMN IF NOT EXISTS is_open TINYINT(1) NOT NULL DEFAULT 1 AFTER photo,
    ADD CONSTRAINT fk_shops_user FOREIGN KEY IF NOT EXISTS (user_id) REFERENCES users (user_id) ON DELETE SET NULL;

-- Products that a shop sells. Prices are whole rupees (NPR).
-- photo is a picture of the product (optional).
-- by_weight = 1: sold by weight, like vegetables and fruits. The customer chooses 250 g, 500 g or 1 kg.
--   Then price is the price of 1 kg, and stock is in grams (12.5 kg = 12500).
-- by_weight = 0: sold by piece or packet. stock is how many there are.
-- reorder_point: when stock is this much or less, the product shows as "Reorder" (grams for products sold by weight).
--   Empty (NULL) means the normal rule: 5 pieces, or 2 kg for products sold by weight.
-- expiry_date: when the current stock goes bad (optional). It shows as "Near expiry" 7 days before.
CREATE TABLE IF NOT EXISTS products (
    product_id    INT AUTO_INCREMENT PRIMARY KEY,
    shop_id       INT NOT NULL,
    name          VARCHAR(100) NOT NULL,
    name_np       VARCHAR(100),
    category      VARCHAR(30) NOT NULL,
    price         INT NOT NULL,
    unit          VARCHAR(20) NOT NULL,
    by_weight     TINYINT(1) NOT NULL DEFAULT 0,
    stock         INT NOT NULL DEFAULT 0,
    reorder_point INT,
    expiry_date   DATE,
    photo         VARCHAR(255),
    created_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (shop_id, name),
    FOREIGN KEY (shop_id) REFERENCES shops (shop_id) ON DELETE CASCADE
);

-- For databases made with an older copy of this file. Safe to run more than once.
ALTER TABLE products
    ADD COLUMN IF NOT EXISTS by_weight     TINYINT(1) NOT NULL DEFAULT 0 AFTER unit,
    ADD COLUMN IF NOT EXISTS reorder_point INT AFTER stock,
    ADD COLUMN IF NOT EXISTS expiry_date   DATE AFTER reorder_point;

-- One order from a customer. It can have items from more than one shop:
-- one rider collects from every shop and brings everything together.
-- status: placed     = waiting for the shops to accept
--         preparing  = the shops are packing it
--         ready      = every shop has packed it, waiting for the rider
--         picked_up  = the rider has everything and is on the way
--         delivered  = the customer has it
--         cancelled  = cancelled by the customer, or no shop could do it
CREATE TABLE IF NOT EXISTS orders (
    order_id      INT AUTO_INCREMENT PRIMARY KEY,
    user_id       INT NOT NULL,
    rider_id      INT,
    status        ENUM('placed', 'preparing', 'ready', 'picked_up', 'delivered', 'cancelled') NOT NULL DEFAULT 'placed',
    address       VARCHAR(255) NOT NULL,
    phone         VARCHAR(20) NOT NULL,
    note          VARCHAR(255),
    payment       VARCHAR(20) NOT NULL DEFAULT 'cash',
    subtotal      INT NOT NULL,
    delivery_fee  INT NOT NULL,
    total         INT NOT NULL,
    delivery_code CHAR(4) NOT NULL,
    created_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
    delivered_at  DATETIME,
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
    FOREIGN KEY (rider_id) REFERENCES users (user_id) ON DELETE SET NULL
);
-- user_id is the customer. rider_id is the rider, who is also a row in users;
-- it can't be called user_id too, so it is named after the rider's role.
-- delivery_code: 4 digits the customer tells the rider when the order arrives.
-- payment: only 'cash' (cash on delivery) for now.

-- Each shop's part of an order. Every shop accepts (or rejects) and packs its own part.
-- status: new, accepted, ready, rejected
-- commission is the 10% that QuickKart keeps from this shop's part.
-- accepted_at and ready_at: when the shop accepted and packed its part (for "average accept time").
CREATE TABLE IF NOT EXISTS order_shops (
    order_shop_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id      INT NOT NULL,
    shop_id       INT NOT NULL,
    status        ENUM('new', 'accepted', 'ready', 'rejected') NOT NULL DEFAULT 'new',
    subtotal      INT NOT NULL,
    commission    INT NOT NULL,
    accepted_at   DATETIME,
    ready_at      DATETIME,
    UNIQUE (order_id, shop_id),
    FOREIGN KEY (order_id) REFERENCES orders (order_id) ON DELETE CASCADE,
    FOREIGN KEY (shop_id) REFERENCES shops (shop_id) ON DELETE CASCADE
);

-- For databases made with an older copy of this file. Safe to run more than once.
ALTER TABLE order_shops
    ADD COLUMN IF NOT EXISTS accepted_at DATETIME AFTER commission,
    ADD COLUMN IF NOT EXISTS ready_at    DATETIME AFTER accepted_at;

-- Money QuickKart pays each shop once a week: its delivered orders minus the 10% commission.
-- week_start is the Sunday the week starts. A row here means the admin has paid that week.
CREATE TABLE IF NOT EXISTS payouts (
    payout_id  INT AUTO_INCREMENT PRIMARY KEY,
    shop_id    INT NOT NULL,
    week_start DATE NOT NULL,
    amount     INT NOT NULL,
    paid_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (shop_id, week_start),
    FOREIGN KEY (shop_id) REFERENCES shops (shop_id) ON DELETE CASCADE
);

-- The products in an order. Name, unit and price are copied when the order is placed,
-- so old orders still show what was bought even if the shop changes or deletes the product.
CREATE TABLE IF NOT EXISTS order_items (
    order_item_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id      INT NOT NULL,
    shop_id       INT NOT NULL,
    product_id    INT,
    name          VARCHAR(100) NOT NULL,
    unit          VARCHAR(20) NOT NULL,
    grams         INT,
    price         INT NOT NULL,
    quantity      INT NOT NULL,
    FOREIGN KEY (order_id) REFERENCES orders (order_id) ON DELETE CASCADE,
    FOREIGN KEY (shop_id) REFERENCES shops (shop_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products (product_id) ON DELETE SET NULL
);
-- grams: for a product sold by weight, the weight of one of these (250, 500 or 1000).
-- Empty (NULL) for products sold by piece. Example: 2 x Tomato 500 g is quantity 2, grams 500, price 40.
ALTER TABLE order_items ADD COLUMN IF NOT EXISTS grams INT AFTER unit;

-- Orders placed before a product was sold by weight: a "1 kg" item is 1000 grams
UPDATE order_items i
JOIN products p ON p.product_id = i.product_id
SET i.grams = 1000
WHERE p.by_weight = 1 AND i.grams IS NULL AND i.unit = '1 kg';
