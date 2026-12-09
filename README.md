# QuickKart Nepal

A grocery delivery website for local kirana shops in Nepal. Customers order from shops near them, vendors (shop owners) sell their products, riders deliver the orders, and an admin manages everything.

Right now the project has:

- a home page, sign up / log in (also with Google) and forgot password
- **customers**: search products and shops, browse by category, a cart with items from many shops, checkout with cash on delivery, order tracking with a 4 digit delivery code, cancel an order, "Buy again"
- **vegetables and fruits by weight**: the customer picks 250 g, 500 g or 1 kg and the price changes with the weight
- **vendors**: set up a shop, add products with photos and stock (by piece or by weight), accept / reject / pack orders, open or close the shop, today's sales and low stock alerts
- **riders**: take a job, collect from each shop, deliver with the customer's code, today's earnings
- **admin**: sales and commission, all orders, all users, and giving a shop with no owner to a vendor

Khalti and eSewa are shown as "coming soon". More features will be added step by step.

## How an order works

1. The customer adds items from one or more shops and places the order (cash on delivery).
2. Each shop accepts its part and packs it. If a shop rejects, its items go back in stock and the customer is not charged for them.
3. When every shop has packed, a rider collects everything and brings it to the customer.
4. The customer tells the rider the 4 digit code shown on their order page, and the rider marks it delivered.

Settings (in `includes/helpers.php`): 10% commission for QuickKart, NPR 49 delivery, free delivery from NPR 1,000, the rider earns NPR 49 a delivery.

## Vegetables and fruits by weight

- When a vendor adds a product, they choose **How is it sold?**: by piece (packet, bottle...) or by weight.
- For a product sold by weight the vendor types the price for **1 kg** and the stock in **kg** (for example 12.5).
- The customer chooses **250 g**, **500 g** or **1 kg**. The price is worked out from the 1 kg price: 1 kg of tomato at NPR 80 is NPR 80, 500 g is NPR 40, 250 g is NPR 20.
- The same product can be in the cart twice with different weights (for example 1 × 500 g and 2 × 250 g).
- The stock of these products is saved in grams. A weight the shop does not have enough of is greyed out.
- Low stock warning: 5 or fewer pieces, or 2 kg or less for products sold by weight.

## Built with

- PHP
- MySQL
- HTML and CSS

## How to run it

1. Install [XAMPP](https://www.apachefriends.org/) and start **Apache** and **MySQL**.
2. Put this folder in `C:\xampp\htdocs\QuickKartNepal`.
3. Open phpMyAdmin (http://localhost/phpmyadmin), click **Import**, choose `database/database.sql` and click **Go**.
4. Open http://localhost/QuickKartNepal/ in your browser.

**Already have the database from an older copy?** Import `database/database.sql` again. It only adds the new tables and columns; your users, shops and products stay.

**There are no shops at the start.** Sign up as a vendor, log in and make your shop on the **My shop** page. Then add your products on the **Products** page.

## Sign in with Google (setup)

"Continue with Google" needs your own keys from Google. It is free.

1. Go to https://console.cloud.google.com/ and sign in with your Google account.
2. Click the project list at the top, then **New project**. Name it `QuickKart Nepal` and click **Create**.
3. Open the menu, go to **APIs & Services > OAuth consent screen** and click **Get started**.
   - App name: `QuickKart Nepal`, support email: your email.
   - Audience: **External**. Contact email: your email. Agree and click **Create**.
4. Go to **Audience > Test users > Add users** and add the Gmail addresses you will test with.
   While the app is in "Testing" mode, only these people can sign in with Google.
5. Go to **Clients > Create client**.
   - Application type: **Web application**.
   - Under **Authorized redirect URIs** click **Add URI** and paste:
     `http://localhost/QuickKartNepal/account/google-callback.php`
   - Click **Create**.
6. Copy the **Client ID** and **Client secret**.
7. In the `config` folder, open `google-config.php` (if it is missing, copy `config/google-config.example.php` and name the copy `google-config.php`) and paste them:
   ```php
   define('GOOGLE_CLIENT_ID', 'paste the client ID here');
   define('GOOGLE_CLIENT_SECRET', 'paste the client secret here');
   ```
8. Open http://localhost/QuickKartNepal/account/login.php and click **Continue with Google**.

`config/google-config.php` is in `.gitignore`, so your secret is never uploaded to GitHub.

The first time someone uses Google, they go to a "Finish signing up" page. There they choose customer, shop owner or rider, check their name and add their mobile number. The account is made only after that.

A shop owner, rider or admin account that was made with a password cannot be connected to Google. Log in to it with the email and password.

## Forgot password emails (setup)

"Forgot password?" sends an email with a link to choose a new password. The link works for 30 minutes and only once.
The emails are sent from your Gmail, so Gmail needs an **app password** (a special 16 letter password just for this website).

1. Go to https://myaccount.google.com/security and turn on **2-Step Verification** (Gmail only allows app passwords when this is on).
2. Go to https://myaccount.google.com/apppasswords
3. Type a name like `QuickKart Nepal` and click **Create**.
4. Copy the 16 letter password Google shows you.
5. In the `config` folder, open `mail-config.php` (if it is missing, copy `config/mail-config.example.php` and name the copy `mail-config.php`) and fill in:
   ```php
   define('MAIL_USERNAME', 'your gmail address');
   define('MAIL_PASSWORD', 'the 16 letter app password');
   ```
6. Open http://localhost/QuickKartNepal/account/forgot-password.php, type the email of an account and check that inbox (and the Spam folder).
7. If the first email lands in Spam, open it and click **Report not spam**, and add the sending Gmail address to your contacts. Gmail then puts the next ones in the inbox. (A local test site can never fully avoid this: the link goes to `localhost` and the sender is a personal Gmail. A live site should send from its own domain.)

`config/mail-config.php` is in `.gitignore`, so your app password is never uploaded to GitHub.
If no email arrives, the reason is written at the end of `C:\xampp\apache\logs\error.log` (look for "QuickKart: email").

## Folders and files

```
QuickKartNepal/
├── index.php      home page
├── account/       log in, sign up, log out, forgot password, Google sign in, my profile
├── customer/      customer pages: dashboard, shop, cart, checkout, order
├── vendor/        vendor pages: dashboard, orders, products, my shop
├── rider/         rider page
├── admin/         admin console
├── includes/      pieces of PHP that the pages use (database, helpers, top bar, cards ...)
├── config/        your secret Google and Gmail settings (not uploaded to GitHub)
├── css/           stylesheets
├── js/            small JavaScript files
├── images/        logo, icons and grocery photos
├── uploads/       photos people upload (not uploaded to GitHub)
└── database/      database.sql
```

- Each kind of user has its own folder, and the main page of a folder is `index.php`
  (for example http://localhost/QuickKartNepal/vendor/ opens the vendor dashboard).
- Links to a page in the **same folder** are written plainly, like `href="cart.php"`.
- Links to **another folder**, and to CSS, JS and photos, start with `BASE_URL`, like
  `href="<?= BASE_URL ?>account/profile.php"`. `BASE_URL` is set in `includes/db.php`
  (`/QuickKartNepal/`). If you rename the project folder, change it there.
- The `includes`, `config` and `database` folders have a `.htaccess` file, so nobody can open those files straight from the browser.

### Home page

| File | What it does |
|---|---|
| `index.php` | Home page: login box, 3D basket, how it works, nearby shops, vendor and rider sign up |

### `account/`

| File | What it does |
|---|---|
| `register.php` | Sign up as a customer, vendor or rider |
| `login.php` | Log in |
| `logout.php` | Log out |
| `dashboard.php` | Sends you to your own dashboard after login (customer, vendor, rider or admin) |
| `profile.php` | My account, my orders, change your details and photo, change or set your password |
| `forgot-password.php` | Forgot password: type your email to get a reset link |
| `reset-password.php` | The link in the email opens this page to choose a new password |
| `google-login.php` | Sends you to Google to sign in |
| `google-callback.php` | Google sends you back here; logs you in, or sends new people to `google-signup.php` |
| `google-signup.php` | New Google users choose their account type and fill in their name and mobile number |

### `customer/`

| File | What it does |
|---|---|
| `index.php` | Customer dashboard: search, categories, current order, buy again, fresh vegetables and fruits, nearby shops |
| `shop.php` | One shop and all its products, with weight buttons and Add buttons |
| `cart.php` | The cart, grouped by shop, with the bill and free delivery progress |
| `checkout.php` | Delivery address, phone, payment, then places the order |
| `order.php` | One order: timeline, delivery code, rider, items from each shop, cancel (the admin can open every order) |

### `vendor/`

| File | What it does |
|---|---|
| `index.php` | Vendor dashboard: today's numbers, new orders, low stock |
| `orders.php` | Vendor orders in tabs, with accept, reject and packed |
| `products.php` | Vendor products: table, add, edit, delete, stock, sold by piece or by weight |
| `shop.php` | Set up the shop, change its details, open or close it |

### `rider/` and `admin/`

| File | What it does |
|---|---|
| `rider/index.php` | Rider page (made for phones): earnings, current job, jobs near you, last deliveries |
| `admin/index.php` | Admin console: overview, orders, users, shops |

### `includes/` (used by the pages)

| File | What it does |
|---|---|
| `db.php` | Database connection |
| `helpers.php` | Settings (commission, delivery fee, weights...) and small functions used on many pages: cart, money, stock, status labels, photo upload |
| `top-bar.php` | Top bar of the customer pages, with the cart button |
| `sidebar.php` | Green menu on the left of the vendor and admin pages |
| `footer.php` | Footer of the pages after login |
| `user-menu.php` | Photo and name at the top right, with a menu for "My profile" and "Log out" |
| `avatar.php` | Shows a user's photo, or the first letters of their name in a circle |
| `product-card.php` | One product as a small card |
| `weight-picker.php` | The 250 g / 500 g / 1 kg buttons and the price for vegetables and fruits |
| `cart-buttons.php` | The Add button, or − 2 + when the product is already in the cart |
| `cart-bar.php` | Green bar at the bottom: items, shops, total, View cart |
| `shop-card.php` | One shop card with distance and a rough delivery time |
| `auth-side.php` | Green left side of the login and sign up pages |
| `basket-scene.php` | The 3D basket of groceries (home, login and sign up pages) |
| `role-cards.php` | The Customer / Shop owner / Rider cards (both sign up pages) |
| `mail.php` | Sends emails through Gmail |
| `reset-email.php` | The design of the "Reset your password" email (HTML version) |

### Other folders

| File | What it does |
|---|---|
| `config/google-config.example.php` | Example of the Google keys file (copy it to `config/google-config.php`) |
| `config/mail-config.example.php` | Example of the email settings file (copy it to `config/mail-config.php`) |
| `css/auth.css` | Styles for the login and sign up pages |
| `css/home.css` | Styles for the home page (the customer pages also use its top bar, buttons and shop cards) |
| `css/scene.css` | Styles for the 3D basket |
| `css/customer.css` | Styles for the customer pages, cart, checkout, orders and profile |
| `css/panel.css` | Styles for the vendor, rider and admin pages |
| `js/password.js` | Adds an eye button to password boxes to show or hide the password |
| `js/scene.js` | Tilts the 3D basket when the mouse moves |
| `js/weight.js` | Changes the price when the customer picks 250 g, 500 g or 1 kg |
| `images/` | Logo, icons and grocery photos |
| `images/auth/` | Basket and real grocery photos (credits in `images/auth/CREDITS.md`) |
| `uploads/profile/` | Profile photos people upload (not uploaded to GitHub) |
| `uploads/shops/`, `uploads/products/` | Shop and product photos vendors upload (not uploaded to GitHub) |
| `database/database.sql` | Creates the database, the tables and the default admin account |
