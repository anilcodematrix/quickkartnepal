# QuickKart Nepal

A grocery delivery website for local kirana shops in Nepal. Customers order from shops near them, vendors (shop owners) sell their products, riders deliver the orders, and an admin manages everything.

Right now the project has:

- a home page, sign up / log in (also with Google) and forgot password
- **customers**: put their home on a map, see only the shops that deliver there (with the real distance), search products and shops, browse by category, a cart with items from many shops, checkout with cash on delivery, order tracking on a map with a 4 digit delivery code, cancel an order, "Buy again"
- **vegetables and fruits by weight**: the customer picks 250 g, 500 g or 1 kg and the price changes with the weight
- **vendors**: set up a shop and put it on the map, choose how far they deliver and their opening hours, add products with photos, barcodes and stock (by piece or by weight), an **Add stock** box for new deliveries (scan or type the barcode), stock batches with their own expiry dates, accept / reject / pack orders with a map of where each order goes, open or close the shop, a sales chart for this week, low stock and near expiry alerts, sales & payouts, and a demand forecast
- **riders**: take a job, a map of the trip, directions in Google Maps, share their live location (only if they press Allow), collect from each shop, deliver with the customer's code, today's earnings
- **admin**: sales and commission, all orders, all users, a map of all shops, giving a shop with no owner to a vendor, and weekly payouts to shops

Khalti and eSewa are shown as "coming soon". More features will be added step by step.

## How an order works

1. The customer adds items from one or more shops and places the order (cash on delivery). Every shop must be open and close enough to the customer's delivery spot.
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

## Maps

The maps use **OpenStreetMap** with the **Leaflet** library. Both are free and need no key or sign up, but the computer needs internet to load them.

- **The shop**: on **My shop** the vendor drags a green **S** pin onto their shop, and chooses how far they deliver (1 to 10 km, 3 km at the start).
  A shop that is not on the map yet is hidden from customers.
- **The customer**: puts a red **H** pin on their home (on the **Change** link at the top of the dashboard, or at checkout).
  They only see shops whose delivery distance reaches that spot. A shop that is too far cannot be added to the cart or ordered from.
- **Finding a place**: the **Find** button searches places in Nepal (OpenStreetMap's free search, one search each click).
  **Use my location** asks the browser for the GPS position. Browsers only allow this on `localhost` or on an `https://` site.
- **Distances** are a straight line between two pins, worked out with the haversine formula (in `includes/helpers.php`, and in SQL for the shop lists).
  The rough delivery time is 15 minutes + 6 minutes for each km.
- **Order page**: the customer sees the shops, their home and the rider. The vendor sees their shop, the delivery spot and the rider.
- **Rider**: the map shows the shops in the order to visit them (the farthest one from the customer first) and the customer.
  **Directions in Google Maps** opens the whole trip in Google Maps for turn by turn directions.
- **Admin**: the Shops page has a map of all shops.

### Rider live location

- The rider is asked first. Their location is only sent after they press **Allow**, and they can press **Stop sharing** at any time.
- It is sent every 15 seconds, only while they have an order. Only the last spot is kept, on the order.
- The customer and the shop only see it if it is less than 2 minutes old.
- It is wiped when the order is delivered or cancelled.

## Opening hours

- On **My shop** the vendor sets when the shop opens and closes (7:00 am to 9:00 pm at the start). The closing time must be after the opening time.
- Customers can only add to the cart and order while the shop is open. Outside the hours they see "Opens at 7:00 am".
- **Close the shop** is still there for a day off. Then the shop is closed whatever the hours say.

## Barcodes and stock batches

- A product can have a **barcode** (the number under the bars on the packet). Two products in the same shop cannot have the same barcode.
- New stock goes in with **Add stock** on the Products page: scan the barcode with a USB barcode scanner (it types the number and presses Enter), type it, or choose the product.
  If the barcode is not known yet, the page offers to add it as a new product.
- Each delivery is saved as a **batch** with how many came and its own expiry date. The same milk can have 10 packets that expire in 3 days and 24 that expire in 10 days.
- When customers buy, the batch that expires first is sold first (FEFO: first expiry, first out).
  The product's expiry date shown everywhere is the earliest date of the batches left.
- If a shop rejects an order or the customer cancels, the stock goes back into the batch that expires first.
- The vendor can change a batch's date or remove a batch (for example when it is thrown away).

## Vendor dashboard

- **Dashboard**: today's sales and orders, the next payout, a chart of this week's sales next to last week's,
  new orders (with how long each one has been waiting), and **Needs attention**: products that are out of stock,
  low on stock, close to their expiry date or expired.
- **Products**: each product can have a **reorder point** (warn me when stock falls to this), a barcode and stock batches with expiry dates.
  Without a reorder point the normal low stock rule is used. Products that expire within 7 days are shown in yellow, expired ones in red.
  **Needs attention** links straight to the batches of a product that is close to expiry, and to the forecast and **Add stock** for a product that is low.
- **Sales & payouts**: this month's sales, orders, average basket and how fast the shop accepts orders,
  sales in the last 6 months, the busiest days and hours, the top 5 products, and the weekly payout statement
  (it can be downloaded as a CSV file for Excel).
- **Demand forecast**: choose a product, 7 / 14 / 30 days and how many days the supplier takes (it starts at the number set on **My shop**). The page shows:
  - a chart of the daily sales of the last 28 days and the forecast for the next days
  - how much to order now, and the **reorder point**, with the formula
  - **Use as reorder point** saves it on the product. **Print purchase order** prints only the order (or saves it as a PDF).

### How the forecast works

The forecast needs at least 21 days of sales history for the product. It tries 5 simple methods:

1. Same as yesterday
2. Average of the last 7 days
3. Same day last week (shops sell more on some days, like Saturday)
4. Exponential smoothing (each new day counts 30%)
5. Trend line (linear regression over the last 28 days)

Each method guesses every one of the last 14 days from the days before it. The page measures how far off each one was
(MAE, mean absolute error) and uses the most accurate one. The maths is in `includes/forecast.php`.

- Safety stock = 1.65 × standard deviation of daily sales (last 28 days) × √(days the supplier takes). 1.65 covers about 95 out of 100 waits.
- Reorder point = expected sales while waiting for the supplier + safety stock.
- To order = expected sales for the chosen days + safety stock − stock now.
- Amounts are rounded up to whole pieces, or to whole kg for products sold by weight.

## Weekly payouts

Orders are cash on delivery, so the rider collects the money and QuickKart pays each shop once a week.

- A week runs from Sunday to Saturday. A shop gets its delivered orders minus the 10% commission.
- The admin opens **Payouts**, pays the shop, and presses **Mark as paid**. Only finished weeks can be paid.
- The vendor sees each week as **This week**, **Waiting for payment** or **Paid** on the Sales & payouts page.

## Built with

- PHP
- MySQL
- HTML, CSS and a little JavaScript
- Leaflet and OpenStreetMap for the maps

## How to run it

1. Install [XAMPP](https://www.apachefriends.org/) and start **Apache** and **MySQL**.
2. Put this folder in `C:\xampp\htdocs\QuickKartNepal`.
3. Open phpMyAdmin (http://localhost/phpmyadmin), click **Import**, choose `database/database.sql` and click **Go**.
4. Open http://localhost/QuickKartNepal/ in your browser.

**Already have the database from an older copy?** Import `database/database.sql` again. It only adds the new tables and columns; your users, shops and products stay.

**There are no shops at the start.** Sign up as a vendor, log in and make your shop on the **My shop** page. Put the pin on the map there, or customers will not see the shop. Then add your products on the **Products** page.

**Maps need internet.** The maps come from OpenStreetMap, so a computer with no internet shows "The map could not load" instead of a map. Everything else still works, and spots that were saved before stay saved.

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
├── customer/      customer pages: dashboard, delivery spot, shop, cart, checkout, order
├── vendor/        vendor pages: dashboard, orders, products, demand forecast, sales & payouts, my shop
├── rider/         rider page and live location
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
| `index.php` | Customer dashboard: delivery spot, search, categories, current order, buy again, fresh vegetables and fruits, a map and list of the shops that deliver to you |
| `location.php` | Put your home on the map (your delivery spot) and its address |
| `shop.php` | One shop and all its products, with its hours, distance, a small map, weight buttons and Add buttons |
| `cart.php` | The cart, grouped by shop, with the bill and free delivery progress; stops checkout if a shop is closed or too far |
| `checkout.php` | Delivery spot on the map, address, phone, payment, then places the order |
| `order.php` | One order: timeline, map with the shops, home and rider, arriving time, delivery code, rider, items from each shop, cancel (the admin can open every order) |

### `vendor/`

| File | What it does |
|---|---|
| `index.php` | Vendor dashboard: today's numbers, next payout, sales chart for this week, new orders, needs attention |
| `orders.php` | Vendor orders in tabs, with accept, reject and packed, and a map of the delivery spot and the rider |
| `products.php` | Vendor products: table, add, edit, delete, barcode, sold by piece or by weight, reorder point, **Add stock** (scan a barcode) and stock batches with expiry dates |
| `forecast.php` | Demand forecast: sales chart and forecast, reorder point, how much to order, print a purchase order |
| `analytics.php` | Sales & payouts: month numbers, sales by month, busy hours, top products, weekly payouts (CSV download) |
| `shop.php` | Set up the shop, change its details, put it on the map, delivery distance, opening hours, supplier days, open or close it |

### `rider/` and `admin/`

| File | What it does |
|---|---|
| `rider/index.php` | Rider page (made for phones): earnings, current job with a trip map and Google Maps directions, share location, jobs near you, last deliveries |
| `rider/location.php` | Saves the rider's location on their order (the page calls it every 15 seconds while sharing) |
| `admin/index.php` | Admin console: overview, orders, users, shops (with a map), payouts |

### `includes/` (used by the pages)

| File | What it does |
|---|---|
| `db.php` | Database connection, `BASE_URL`, and Nepal time for PHP and MySQL |
| `helpers.php` | Settings (commission, delivery fee, weights, map start point...) and small functions used on many pages: cart, money, stock, batches, expiry, opening hours, distances, weeks, payouts, status labels, photo upload |
| `map-picker.php` | The map to choose a spot: search box, Find, Use my location, and the hidden latitude / longitude boxes |
| `map-scripts.php` | Loads the Leaflet map library and `js/map.js` (put at the end of a page that has a map) |
| `charts.php` | Line chart, bar chart and busy hours grid, drawn as SVG (no chart library), each with "Show as table" |
| `forecast.php` | The demand forecast maths: the 5 methods, testing them (MAE) and standard deviation |
| `top-bar.php` | Top bar of the customer pages, with the cart button |
| `sidebar.php` | Green menu on the left of the vendor and admin pages |
| `footer.php` | Footer of the pages after login |
| `user-menu.php` | Photo and name at the top right, with a menu for "My profile" and "Log out" |
| `avatar.php` | Shows a user's photo, or the first letters of their name in a circle |
| `product-card.php` | One product as a small card |
| `weight-picker.php` | The 250 g / 500 g / 1 kg buttons and the price for vegetables and fruits |
| `cart-buttons.php` | The Add button, or − 2 + when the product is already in the cart |
| `cart-bar.php` | Green bar at the bottom: items, shops, total, View cart |
| `shop-card.php` | One shop card with distance, a rough delivery time, open or closed, and "Too far" |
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
| `js/charts.js` | Shows the numbers in a small box when you hover over (or tap) a chart |
| `js/map.js` | Draws the maps: choose a spot (click, drag the pin, search, my location) and show shops, home and rider |
| `js/rider-location.js` | Allow / Stop sharing for the rider, and sends their location every 15 seconds |
| `images/` | Logo, icons and grocery photos |
| `images/groceries/` | Basket and real grocery photos (credits in `images/groceries/CREDITS.md`) |
| `uploads/profile/` | Profile photos people upload (not uploaded to GitHub) |
| `uploads/shops/`, `uploads/products/` | Shop and product photos vendors upload (not uploaded to GitHub) |
| `database/database.sql` | Creates the database, the tables (users, shops, products, product_batches, orders, order_shops, order_items, payouts) and the default admin account |
