-- QuickKart Nepal - database
-- Import in phpMyAdmin: Import > choose this file > Go

-- The file is UTF-8, so the Nepali names are saved correctly
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS quickkart_nepal;
USE quickkart_nepal;

-- Which panel uses which table:
--   Everyone (log in, sign up, profile) : users
--   Customer (customer/)  : shops, products, orders, order_shops, order_items, reviews, coupons,
--                           notifications, addresses, favourite_shops, messages (chat with the rider)
--   Vendor   (vendor/)    : shops, products, product_batches, order_shops, order_items, payouts
--   Rider    (rider/)     : riders, job_offers, orders, rider_payouts, messages
--   Admin    (admin/)     : every table above, plus settings and audit_logs
--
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
    latitude   DECIMAL(9,6),
    longitude  DECIMAL(9,6),
    photo      VARCHAR(255),
    google_id  VARCHAR(50) UNIQUE,
    password   VARCHAR(255),
    reset_code_hash CHAR(64) UNIQUE,
    reset_expires   DATETIME,
    role       ENUM('customer', 'vendor', 'rider', 'admin') NOT NULL DEFAULT 'customer',
    blocked_at DATETIME,
    email_verified_at DATETIME,
    verify_code_hash  CHAR(64) UNIQUE,
    verify_sent_at    DATETIME,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
-- email_verified_at: when the person clicked the link in the "Verify your email" email (empty = not yet).
--   An account made with a password can log in only after that. Google accounts are verified by Google.
-- verify_code_hash, verify_sent_at: the hash of the code in that link, and when it was sent (it works for 24 hours).
-- blocked_at: the admin blocked this account (empty = not blocked). A blocked account can't log in.
-- latitude, longitude: the customer's delivery spot, picked on the map (customer/location.php or checkout).
-- Empty (NULL) until the customer picks it; pages then use Tokha-8 (DEFAULT_LAT / DEFAULT_LNG in helpers.php).

-- If your database was made with an older copy of this file,
-- these lines add the new columns. Safe to run more than once.
ALTER TABLE users
    CHANGE COLUMN IF EXISTS id user_id INT NOT NULL AUTO_INCREMENT,
    ADD COLUMN IF NOT EXISTS phone     VARCHAR(20)  AFTER email,
    ADD COLUMN IF NOT EXISTS address   VARCHAR(255) AFTER phone,
    ADD COLUMN IF NOT EXISTS latitude  DECIMAL(9,6) AFTER address,
    ADD COLUMN IF NOT EXISTS longitude DECIMAL(9,6) AFTER latitude,
    ADD COLUMN IF NOT EXISTS photo     VARCHAR(255) AFTER longitude,
    ADD COLUMN IF NOT EXISTS google_id VARCHAR(50)  UNIQUE AFTER photo,
    MODIFY password VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS reset_code_hash CHAR(64) UNIQUE AFTER password,
    ADD COLUMN IF NOT EXISTS reset_expires   DATETIME AFTER reset_code_hash,
    ADD COLUMN IF NOT EXISTS blocked_at      DATETIME AFTER role;

-- Accounts made before email verification was added count as verified: the column is added with
-- "now" for them, then new accounts start empty (not verified). Running this again changes nothing.
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS email_verified_at DATETIME DEFAULT CURRENT_TIMESTAMP AFTER blocked_at,
    ADD COLUMN IF NOT EXISTS verify_code_hash  CHAR(64) UNIQUE AFTER email_verified_at,
    ADD COLUMN IF NOT EXISTS verify_sent_at    DATETIME AFTER verify_code_hash;
ALTER TABLE users MODIFY email_verified_at DATETIME NULL DEFAULT NULL AFTER blocked_at;

-- Default admin account (its password is not written here)
INSERT IGNORE INTO users (name, email, password, role, email_verified_at)
VALUES ('Admin', 'admin@quickkart.test', '$2y$10$hESE5PeV8E59D6.yLnUMPOjOgjhpNGaHl2e0hT7aNwE7Abgzzw6rS', 'admin', NOW());

-- Kirana shops
-- user_id is the vendor who owns the shop (one shop for each vendor).
-- A shop has no owner (NULL) when its vendor account is deleted; the admin can then give it to another vendor.
-- latitude, longitude: where the shop is, picked by the vendor on the map.
--   A shop with no spot yet (NULL) is not shown to customers, because we can't tell who it can deliver to.
-- delivery_km: the shop delivers to customers up to this many km away (straight line on the map).
-- open_time, close_time: opening hours. Customers can order only between these times,
--   and only when is_open = 1 (the vendor's "Close the shop" button, for a day off).
-- lead_days: how many days the shop's supplier takes to bring new stock (used by the demand forecast).
CREATE TABLE IF NOT EXISTS shops (
    shop_id     INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNIQUE,
    name        VARCHAR(100) NOT NULL UNIQUE,
    name_np     VARCHAR(100),
    address     VARCHAR(150),
    phone       VARCHAR(20),
    latitude    DECIMAL(9,6),
    longitude   DECIMAL(9,6),
    delivery_km DECIMAL(3,1) NOT NULL DEFAULT 3.0,
    open_time   TIME NOT NULL DEFAULT '07:00:00',
    close_time  TIME NOT NULL DEFAULT '21:00:00',
    lead_days   TINYINT NOT NULL DEFAULT 2,
    photo       VARCHAR(255),
    is_open     TINYINT(1) NOT NULL DEFAULT 1,
    status      ENUM('waiting', 'approved', 'rejected') NOT NULL DEFAULT 'waiting',
    admin_note  VARCHAR(255),
    approved_at DATETIME,
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_shops_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE SET NULL
);

-- status: waiting  = new shop, the admin has not checked it yet (customers don't see it)
--         approved = customers can see it and order (it also needs a spot on the map)
--         rejected = the admin said no or stopped it (admin_note says why); saving the shop again sends it back to waiting
-- For databases made with an older copy of this file. Safe to run more than once.
-- (distance_km was a distance the vendor typed in. The map spot replaces it.)
ALTER TABLE shops
    CHANGE COLUMN IF EXISTS id shop_id INT NOT NULL AUTO_INCREMENT,
    ADD COLUMN IF NOT EXISTS user_id     INT UNIQUE AFTER shop_id,
    ADD COLUMN IF NOT EXISTS phone       VARCHAR(20) AFTER address,
    ADD COLUMN IF NOT EXISTS latitude    DECIMAL(9,6) AFTER phone,
    ADD COLUMN IF NOT EXISTS longitude   DECIMAL(9,6) AFTER latitude,
    ADD COLUMN IF NOT EXISTS delivery_km DECIMAL(3,1) NOT NULL DEFAULT 3.0 AFTER longitude,
    ADD COLUMN IF NOT EXISTS open_time   TIME NOT NULL DEFAULT '07:00:00' AFTER delivery_km,
    ADD COLUMN IF NOT EXISTS close_time  TIME NOT NULL DEFAULT '21:00:00' AFTER open_time,
    ADD COLUMN IF NOT EXISTS lead_days   TINYINT NOT NULL DEFAULT 2 AFTER close_time,
    ADD COLUMN IF NOT EXISTS is_open     TINYINT(1) NOT NULL DEFAULT 1 AFTER photo,
    DROP COLUMN IF EXISTS distance_km,
    ADD CONSTRAINT fk_shops_user FOREIGN KEY IF NOT EXISTS (user_id) REFERENCES users (user_id) ON DELETE SET NULL;

-- Shops that exist before approval was added are approved: the column is added with 'approved' for them,
-- then new shops start as 'waiting'. Running this again changes nothing.
ALTER TABLE shops
    ADD COLUMN IF NOT EXISTS status      ENUM('waiting', 'approved', 'rejected') NOT NULL DEFAULT 'approved' AFTER is_open,
    ADD COLUMN IF NOT EXISTS admin_note  VARCHAR(255) AFTER status,
    ADD COLUMN IF NOT EXISTS approved_at DATETIME AFTER admin_note;
ALTER TABLE shops ALTER COLUMN status SET DEFAULT 'waiting';

-- Products that a shop sells. Prices are whole rupees (NPR).
-- photo is a picture of the product (optional).
-- by_weight = 1: sold by weight, like vegetables and fruits. The customer chooses 250 g, 500 g or 1 kg.
--   Then price is the price of 1 kg, and stock is in grams (12.5 kg = 12500).
-- by_weight = 0: sold by piece or packet. stock is how many there are.
-- barcode: the number under the bars on the packet (optional). The vendor can scan or type it to find the product.
-- reorder_point: when stock is this much or less, the product shows as "Reorder" (grams for products sold by weight).
--   Empty (NULL) means the normal rule: 5 pieces, or 2 kg for products sold by weight.
-- expiry_date: the earliest expiry date of the stock that is left (see product_batches below).
--   It shows as "Near expiry" 7 days before. Empty means the stock has no expiry date.
CREATE TABLE IF NOT EXISTS products (
    product_id    INT AUTO_INCREMENT PRIMARY KEY,
    shop_id       INT NOT NULL,
    name          VARCHAR(100) NOT NULL,
    name_np       VARCHAR(100),
    barcode       VARCHAR(30),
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
    UNIQUE KEY shop_barcode (shop_id, barcode),
    FOREIGN KEY (shop_id) REFERENCES shops (shop_id) ON DELETE CASCADE
);

-- For databases made with an older copy of this file. Safe to run more than once.
ALTER TABLE products
    ADD COLUMN IF NOT EXISTS barcode       VARCHAR(30) AFTER name_np,
    ADD COLUMN IF NOT EXISTS by_weight     TINYINT(1) NOT NULL DEFAULT 0 AFTER unit,
    ADD COLUMN IF NOT EXISTS reorder_point INT AFTER stock,
    ADD COLUMN IF NOT EXISTS expiry_date   DATE AFTER reorder_point,
    ADD UNIQUE KEY IF NOT EXISTS shop_barcode (shop_id, barcode);

-- Stock comes in batches, and each batch can have its own expiry date.
-- Example: 10 packets of milk that expire on 12 Dec, then 20 more that expire on 15 Dec.
-- quantity is how much of the batch is still left (grams for products sold by weight).
-- The batch that expires first is sold first (FEFO: "first expiry, first out").
-- products.stock stays the total, and products.expiry_date is the earliest date of the batches that are left.
-- A batch with no expiry date (NULL) is sold last.
CREATE TABLE IF NOT EXISTS product_batches (
    product_batch_id INT AUTO_INCREMENT PRIMARY KEY,
    product_id       INT NOT NULL,
    quantity         INT NOT NULL,
    expiry_date      DATE,
    added_at         DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products (product_id) ON DELETE CASCADE
);

-- Older copies of this file called the key batch_id. Safe to run more than once.
ALTER TABLE product_batches CHANGE COLUMN IF EXISTS batch_id product_batch_id INT NOT NULL AUTO_INCREMENT;

-- Products added before batches existed: their stock becomes one batch. Safe to run more than once.
INSERT INTO product_batches (product_id, quantity, expiry_date)
SELECT product_id, stock, expiry_date FROM products p
WHERE stock > 0 AND NOT EXISTS (SELECT 1 FROM product_batches b WHERE b.product_id = p.product_id);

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
    latitude        DECIMAL(9,6),
    longitude       DECIMAL(9,6),
    rider_latitude  DECIMAL(9,6),
    rider_longitude DECIMAL(9,6),
    rider_seen_at   DATETIME,
    rider_earning INT,
    trip_km       DECIMAL(5,2),
    rider_at      DATETIME,
    picked_up_at  DATETIME,
    code_tries    TINYINT NOT NULL DEFAULT 0,
    code_tried_at DATETIME,
    coupon_id     INT,
    discount      INT NOT NULL DEFAULT 0,
    created_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
    delivered_at  DATETIME,
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
    FOREIGN KEY (rider_id) REFERENCES users (user_id) ON DELETE SET NULL
);
-- user_id is the customer. rider_id is the rider, who is also a row in users;
-- it can't be called user_id too, so it is named after the rider's role.
-- delivery_code: 4 digits the customer tells the rider when the order arrives.
-- payment: only 'cash' (cash on delivery) for now.
-- latitude, longitude: the delivery spot the customer put on the map at checkout.
-- rider_latitude, rider_longitude, rider_seen_at: where the rider's phone was last (sent every 15 seconds
--   while the rider has this order, only if the rider allows it). Wiped when the order is delivered.
-- rider_earning: NPR the rider gets for this delivery, saved when they take the job (more for more shops).
-- trip_km: how long the trip is in straight lines (shops, then the customer), saved when the rider takes the job.
-- rider_at: when a rider took the job. picked_up_at: when the rider had collected from every shop.
-- coupon_id, discount: the coupon the customer used and the NPR it took off (QuickKart pays it, not the shops).
--   total = subtotal + delivery_fee - discount.
-- code_tries, code_tried_at: wrong delivery codes the rider typed, and when the last one was.
--   After 5 wrong codes the rider has to wait 10 minutes (so nobody can guess the code).
ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS latitude        DECIMAL(9,6) AFTER delivery_code,
    ADD COLUMN IF NOT EXISTS longitude       DECIMAL(9,6) AFTER latitude,
    ADD COLUMN IF NOT EXISTS rider_latitude  DECIMAL(9,6) AFTER longitude,
    ADD COLUMN IF NOT EXISTS rider_longitude DECIMAL(9,6) AFTER rider_latitude,
    ADD COLUMN IF NOT EXISTS rider_seen_at   DATETIME AFTER rider_longitude,
    ADD COLUMN IF NOT EXISTS rider_earning   INT AFTER rider_seen_at,
    ADD COLUMN IF NOT EXISTS trip_km         DECIMAL(5,2) AFTER rider_earning,
    ADD COLUMN IF NOT EXISTS rider_at        DATETIME AFTER trip_km,
    ADD COLUMN IF NOT EXISTS picked_up_at    DATETIME AFTER rider_at,
    ADD COLUMN IF NOT EXISTS code_tries      TINYINT NOT NULL DEFAULT 0 AFTER picked_up_at,
    ADD COLUMN IF NOT EXISTS code_tried_at   DATETIME AFTER code_tries,
    ADD COLUMN IF NOT EXISTS coupon_id       INT AFTER code_tried_at,
    ADD COLUMN IF NOT EXISTS discount        INT NOT NULL DEFAULT 0 AFTER coupon_id;

-- Orders a rider took before riders got more for more shops: they earned NPR 49 (RIDER_EARNING in helpers.php)
UPDATE orders SET rider_earning = 49 WHERE rider_id IS NOT NULL AND rider_earning IS NULL;

-- Each shop's part of an order. Every shop accepts (or rejects) and packs its own part.
-- status: new, accepted, ready, rejected
-- commission is the 10% that QuickKart keeps from this shop's part.
-- accepted_at and ready_at: when the shop accepted and packed its part (for "average accept time").
-- picked_up_at: when the rider collected this shop's part.
CREATE TABLE IF NOT EXISTS order_shops (
    order_shop_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id      INT NOT NULL,
    shop_id       INT NOT NULL,
    status        ENUM('new', 'accepted', 'ready', 'rejected') NOT NULL DEFAULT 'new',
    subtotal      INT NOT NULL,
    commission    INT NOT NULL,
    accepted_at   DATETIME,
    ready_at      DATETIME,
    picked_up_at  DATETIME,
    UNIQUE (order_id, shop_id),
    FOREIGN KEY (order_id) REFERENCES orders (order_id) ON DELETE CASCADE,
    FOREIGN KEY (shop_id) REFERENCES shops (shop_id) ON DELETE CASCADE
);

-- For databases made with an older copy of this file. Safe to run more than once.
ALTER TABLE order_shops
    ADD COLUMN IF NOT EXISTS accepted_at  DATETIME AFTER commission,
    ADD COLUMN IF NOT EXISTS ready_at     DATETIME AFTER accepted_at,
    ADD COLUMN IF NOT EXISTS picked_up_at DATETIME AFTER ready_at;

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

-- ---------- Riders ----------

-- One row for each rider (a user with the role 'rider'), made when they sign up.
-- vehicle, vehicle_number, licence_number and the 3 document photos come from the rider's Account page.
-- The photos are kept in uploads/riders/, which nobody can open from the browser; rider/document.php
-- shows them only to the admin and to that rider.
-- status: new      = has not sent their documents yet
--         waiting  = sent, waiting for the admin to check them
--         approved = can go online and take jobs
--         rejected = the admin said no (admin_note says why); they can fix it and send again
-- is_online: the rider pressed "Go online". Only online riders get job offers.
-- latitude, longitude: where the rider was when they went online (saved once, only if they allowed it),
--   then where they last delivered. Used to offer each job to the nearest rider. Wiped when they go offline.
-- active_at: the last time the rider's page was open. Riders who closed it for 10 minutes go offline by themselves.
-- payout_method, payout_account, payout_name: where QuickKart sends the rider money (eSewa, Khalti or a bank account)
--   in a week when the rider earned more than the cash they collected.
-- sent_at: when the rider last sent their details to be approved.
CREATE TABLE IF NOT EXISTS riders (
    user_id           INT PRIMARY KEY,
    vehicle           ENUM('bike', 'scooter', 'bicycle') NOT NULL DEFAULT 'bike',
    vehicle_number    VARCHAR(20),
    licence_number    VARCHAR(30),
    citizenship_photo VARCHAR(255),
    licence_photo     VARCHAR(255),
    bluebook_photo    VARCHAR(255),
    status            ENUM('new', 'waiting', 'approved', 'rejected') NOT NULL DEFAULT 'new',
    admin_note        VARCHAR(255),
    approved_at       DATETIME,
    is_online         TINYINT(1) NOT NULL DEFAULT 0,
    latitude          DECIMAL(9,6),
    longitude         DECIMAL(9,6),
    active_at         DATETIME,
    payout_method     ENUM('esewa', 'khalti', 'bank'),
    payout_account    VARCHAR(60),
    payout_name       VARCHAR(100),
    sent_at           DATETIME,
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
);

-- For databases made before the payout account was added. Safe to run more than once.
ALTER TABLE riders
    ADD COLUMN IF NOT EXISTS payout_method  ENUM('esewa', 'khalti', 'bank') AFTER active_at,
    ADD COLUMN IF NOT EXISTS payout_account VARCHAR(60) AFTER payout_method,
    ADD COLUMN IF NOT EXISTS payout_name    VARCHAR(100) AFTER payout_account,
    ADD COLUMN IF NOT EXISTS sent_at        DATETIME AFTER payout_name;

-- Riders who signed up before rider documents were added keep working: they are approved.
-- (New riders get their row when they sign up, so this does not approve them.)
INSERT IGNORE INTO riders (user_id, status, approved_at)
SELECT user_id, 'approved', NOW() FROM users WHERE role = 'rider';

-- A job offered to one rider. Each packed order is offered to one rider at a time, for 60 seconds
-- (OFFER_SECONDS in includes/riders.php), the nearest online rider first.
-- user_id is the rider. status: waiting, accepted, declined, missed (60 seconds went by),
-- or cancelled (the rider took the job, then gave it back before collecting anything; reason says why).
-- After 3 riders (MAX_OFFERS) said no, the admin gives the job to a rider by hand.
CREATE TABLE IF NOT EXISTS job_offers (
    job_offer_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id     INT NOT NULL,
    user_id      INT NOT NULL,
    status       ENUM('waiting', 'accepted', 'declined', 'missed', 'cancelled') NOT NULL DEFAULT 'waiting',
    reason       VARCHAR(100),
    offered_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
    answered_at  DATETIME,
    UNIQUE (order_id, user_id),
    FOREIGN KEY (order_id) REFERENCES orders (order_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
);

-- For databases made before riders could give a job back. Safe to run more than once.
ALTER TABLE job_offers
    MODIFY status ENUM('waiting', 'accepted', 'declined', 'missed', 'cancelled') NOT NULL DEFAULT 'waiting',
    ADD COLUMN IF NOT EXISTS reason VARCHAR(100) AFTER status;

-- Riders collect cash from customers. Once a week the rider hands in that cash minus what they earned
-- (they keep their earnings from it). A row here means the admin has settled that week with the rider.
-- user_id is the rider. week_start is the Sunday the week starts.
CREATE TABLE IF NOT EXISTS rider_payouts (
    rider_payout_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    week_start DATE NOT NULL,
    deliveries INT NOT NULL,
    earnings   INT NOT NULL,
    cash       INT NOT NULL,
    settled_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (user_id, week_start),
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
);

-- Chat between the customer and the rider of an order (account/chat.php).
-- user_id is who wrote it. read_at: when the other person saw it (empty = not seen yet).
-- They can write while the order is on its way; after that the chat can only be read.
CREATE TABLE IF NOT EXISTS messages (
    message_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id   INT NOT NULL,
    user_id    INT NOT NULL,
    body       VARCHAR(500) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    read_at    DATETIME,
    INDEX (order_id, message_id),
    FOREIGN KEY (order_id) REFERENCES orders (order_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
);

-- The customer's stars for a delivered order: one review per order.
-- rider_stars: 1 to 5 for the rider. shop_stars: 1 to 5 for the shop(s) the order came from.
-- tags: the chips the customer picked, like "On time,Well packed". comment is optional.
CREATE TABLE IF NOT EXISTS reviews (
    review_id   INT AUTO_INCREMENT PRIMARY KEY,
    order_id    INT NOT NULL UNIQUE,
    rider_stars TINYINT NOT NULL,
    shop_stars  TINYINT NOT NULL,
    tags        VARCHAR(255),
    comment     VARCHAR(300),
    checked_at  DATETIME,
    hidden_at   DATETIME,
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders (order_id) ON DELETE CASCADE
);
-- checked_at: the admin looked at this review (a flagged review stops being flagged).
-- hidden_at: the admin hid it (rude or fake). Hidden reviews don't count in ratings.
ALTER TABLE reviews
    ADD COLUMN IF NOT EXISTS checked_at DATETIME AFTER comment,
    ADD COLUMN IF NOT EXISTS hidden_at  DATETIME AFTER checked_at;

-- ---------- Admin ----------

-- Discount coupons customers type in the cart (admin/coupons.php).
-- kind: 'percent' (value = 10 means 10% off, up to max_discount NPR) or 'amount' (value = NPR off).
-- min_order: the items must cost at least this much. max_uses: how many orders can use it in all (empty = no limit).
-- Each customer can use a coupon once. QuickKart pays the discount, so shops still get their full share.
CREATE TABLE IF NOT EXISTS coupons (
    coupon_id    INT AUTO_INCREMENT PRIMARY KEY,
    code         VARCHAR(20) NOT NULL UNIQUE,
    kind         ENUM('percent', 'amount') NOT NULL,
    value        INT NOT NULL,
    min_order    INT NOT NULL DEFAULT 0,
    max_discount INT,
    starts_on    DATE NOT NULL,
    ends_on      DATE NOT NULL,
    max_uses     INT,
    is_active    TINYINT(1) NOT NULL DEFAULT 1,
    created_at   DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- orders.coupon_id points to the coupon an order used. The orders table is made before coupons,
-- so the link is added here. Coupons are never deleted on the site (the admin turns them off);
-- if one is deleted by hand, its orders keep their discount and coupon_id becomes empty. Safe to run more than once.
ALTER TABLE orders
    ADD CONSTRAINT fk_orders_coupon FOREIGN KEY IF NOT EXISTS (coupon_id) REFERENCES coupons (coupon_id) ON DELETE SET NULL;

-- Settings the admin can change on admin/settings.php (fees, commission, rider pay ...).
-- A setting that is not here uses the number written in includes/helpers.php or includes/riders.php.
CREATE TABLE IF NOT EXISTS settings (
    name  VARCHAR(40) PRIMARY KEY,
    value VARCHAR(100) NOT NULL
);

-- What the admin did, newest first on admin/audit.php: approvals, payouts, blocking, settings ...
-- user_id is the admin. It stays when the admin account is deleted (then it is empty).
CREATE TABLE IF NOT EXISTS audit_logs (
    audit_log_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id      INT,
    action       VARCHAR(50) NOT NULL,
    details      VARCHAR(255) NOT NULL,
    created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX (created_at),
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE SET NULL
);

-- ---------- Customers ----------

-- Messages for the bell at the top of the customer pages (customer/notifications.php):
-- "Shrestha Kirana accepted your order", "Your order is on the way" ...
-- link: the page to open (like customer/order.php?id=12). read_at: when the customer saw it (empty = new).
CREATE TABLE IF NOT EXISTS notifications (
    notification_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    order_id   INT,
    message    VARCHAR(255) NOT NULL,
    link       VARCHAR(255),
    read_at    DATETIME,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX (user_id, read_at),
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
    FOREIGN KEY (order_id) REFERENCES orders (order_id) ON DELETE CASCADE
);

-- A customer's saved places (Home, Work, Mum's house ...), each with its pin on the map.
-- The spot in use now is still users.address / latitude / longitude; picking a saved place copies it there.
CREATE TABLE IF NOT EXISTS addresses (
    address_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    label      VARCHAR(30) NOT NULL,
    address    VARCHAR(255) NOT NULL,
    latitude   DECIMAL(9,6) NOT NULL,
    longitude  DECIMAL(9,6) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
);

-- Shops a customer marked with the heart. user_id is the customer.
CREATE TABLE IF NOT EXISTS favourite_shops (
    user_id    INT NOT NULL,
    shop_id    INT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, shop_id),
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
    FOREIGN KEY (shop_id) REFERENCES shops (shop_id) ON DELETE CASCADE
);
