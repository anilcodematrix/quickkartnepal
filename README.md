# QuickKart Nepal

A grocery delivery website for local kirana shops in Nepal. Customers order from shops near them, vendors (shop owners) sell their products, riders deliver the orders, and an admin manages everything.

Right now the project has:

- a home page, sign up (password typed twice, then a "Verify your email" email) / log in (also with Google) and forgot password
- **customers**: put their home on a map, see only the shops that deliver there (with the real distance), search products and shops (or a barcode), browse by category, a page for every product, a list of all shops with filters, favourite shops, saved places (Home, Work...), a cart with items from many shops, checkout with cash on delivery, order tracking on a map with a 4 digit delivery code, cancel an order, My orders with **Order again**, a notifications bell, and a menu at the bottom on phones (see **Customer pages** below)
- **vegetables and fruits by weight**: the customer picks 250 g, 500 g or 1 kg and the price changes with the weight
- **vendors**: set up a shop and put it on the map, choose how far they deliver and their opening hours, add products with photos, barcodes and stock (by piece or by weight), an **Add stock** box for new deliveries (scan or type the barcode), stock batches with their own expiry dates, accept / reject / pack orders with a map of where each order goes, open or close the shop, a sales chart for this week, low stock and near expiry alerts, sales & payouts, and a demand forecast
- **riders** (a phone page with Jobs, Earnings, History and Account at the bottom): become a rider in 4 steps (you, vehicle, documents, payouts) and get approved, go online or offline, get job offers with a 60 second timer, a map of the trip, directions in Google Maps, share their live location (only if they press Allow), call or chat with the customer, collect from each shop, confirm the delivery with the customer's code on a number pad, earnings by week or month with their rating, weekly cash statements and all past deliveries
- **chat and reviews**: the customer and the rider can chat while the order is on its way; after delivery the customer gives stars to the rider and the shop
- **admin** (see **Admin console** below): an overview with charts, a map and system health, live orders, approving new shops and riders, riders and their weekly cash, shops, users (block / unblock), review moderation, coupons, weekly payouts to shops, reports with a CSV download, an audit log, and settings for the fees and rider pay
- **coupons**: customers type a code in the cart for % or NPR off

Khalti and eSewa are shown as "coming soon". More features will be added step by step.

## How an order works

1. The customer adds items from one or more shops and places the order (cash on delivery), with a coupon if they have one. Every shop must be approved, open and close enough to the customer's delivery spot.
2. Each shop accepts its part and packs it. If a shop rejects, its items go back in stock and the customer is not charged for them.
3. When every shop has accepted, the job is offered to the nearest online rider (see **Rider dashboard** below).
4. The rider collects from each shop as soon as that shop has packed, then brings everything to the customer.
5. The customer tells the rider the 4 digit code shown on their order page, and the rider marks it delivered.

Settings (the admin changes them on **Settings**; the usual numbers are in `includes/helpers.php`): 10% commission for QuickKart, NPR 49 delivery,
free delivery from NPR 1,000, the rider earns NPR 49 a delivery and NPR 20 more for each extra shop, 60 seconds to answer a job offer, up to 3 riders are asked.

## Customer pages

- **Menu**: on a computer the top bar has Home, Shops, My orders and Account. On a phone or tablet (under 900 px wide) a menu at the bottom has **Home**, **Shops**, **Cart**, **Orders** and **Account**, with the number of items on the cart. The page you are on is shown in green in both menus.
- **Notifications (the bell)**: the customer gets a message when a shop accepts or can't give its items, when everything is packed, when a rider takes the order (or gives it back), when it is on the way, and when it is delivered (with a link to rate it). The red number shows the new ones; opening the list (or that order) marks them as seen.
- **All shops** (`customer/shops.php`): search by name or place, show **All shops**, **Open now**, **Delivers to me** or **Favourites**, and sort by **Nearest**, **Best rated** or **Name**.
- **Favourite shops**: the ♡ on a shop card or on a shop's page saves it; press it again to take it off.
- **A product's page** (`customer/product.php`): opens from the photo or name on any product card. A big photo, price, stock, the Add button and the shop that sells it, then:
  - **Also sold at**: the same product in other shops, cheapest first (shops that deliver to you come first).
  - **Often bought together**: products that were in the same orders. A product nobody has bought yet shows more from the same shop instead.
- **Search by barcode**: typing (or scanning) the barcode number in the search box finds that product.
- **My orders** (`customer/orders.php`): tabs **All**, **On the way**, **Delivered** and **Cancelled**. Each order shows its shops, the first items and the total, with **Track order** or **See order**, and **★ Rate it** when a delivered order is not rated yet.
- **Order again** (on My orders and on the order's page): puts every item of a delivered or cancelled order back in the cart, as much as the shop still has. It says what was not added and why: the product is no longer sold, the shop is closed or too far, or it ran out.
- **Saved places**: on the delivery spot page, type a name like **Home** or **Work** to save the spot (up to 10; the same name changes that place). **Use this** switches to a saved place, and at checkout the saved places are buttons above the map.
- **My account** (`customer/account.php`): name, delivery spot, numbers (orders, delivered, money spent, favourite shops) and links to everything above, the profile page and Log out.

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
- **Shops near you** (customer dashboard): the 6 nearest shops in a list on the left and a map on the right (on a phone the map is on top).
  Each shop pin shows its first letters: green = open, grey = closed, light grey = too far. The red dot is you.
  Point at a shop in the list (or click its pin) to see how far it delivers (a circle) and a line to you with the distance and time.
  Clicking a pin opens a small card with **Open shop**. **Show all** zooms back out, and **Change** moves your delivery spot.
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
- When a rider goes online, their phone's location is saved once (if they allow it), so jobs go to the nearest rider.
  After a delivery the customer's spot is used instead. Going offline deletes it.

## Rider dashboard

The rider pages are made for a phone. The menu at the bottom has **Jobs**, **Earnings**, **History** and **Account**.

### Becoming a rider

1. Sign up as a rider and log in. The Jobs page says **Finish your rider profile**.
2. **Account** has 4 steps. Each one is saved when the rider presses **Save and next**:
   1. **You**: full name, mobile number and a photo of their face (customers see it).
   2. **Vehicle**: motorbike, scooter or bicycle, the bike number and the driving licence number.
   3. **Documents**: photos of the citizenship card, driving licence and bike blue book (a bicycle needs only the citizenship card).
   4. **Payouts**: eSewa, Khalti or a bank account, for weeks when QuickKart owes the rider money,
      and the promise to share their location only while they work. Then **Send to QuickKart**.
3. The admin opens **Riders**, looks at the photo, details and documents and presses **Approve rider**, or **Reject** with a reason.
   A rejected rider sees the reason, fixes it and sends again.
4. Only approved riders can go online. The admin can also **Stop** a rider later.

The document photos are kept in `uploads/riders/`, which the browser can't open. `rider/document.php` shows them
only to the admin and to the rider who sent them.

Riders who signed up before this page existed are approved automatically when `database.sql` is imported again.

### Getting jobs

- The rider presses **Offline** at the top of the Jobs page to go **Online**. Only online riders get offers.
  While waiting, a map shows the rider and the shops that are open near them.
- When every shop of an order has accepted it, the order is offered to the **nearest** online rider who is free.
  The offer shows what the rider earns, how long the trip is, the cash to collect, the shops and the drop, with a 60 second ring.
- **Decline**, or letting the 60 seconds run out, sends it to the next nearest rider.
- After 3 riders said no, the admin sees it under **Waiting for a rider** on the Overview and presses **Give job**.
  The admin can give any waiting order to a free, approved rider this way.
- The Jobs page checks every 10 seconds (`rider/check.php`) and loads again by itself when something changes.
- A rider whose page has been closed for 10 minutes goes offline by itself.

### Doing a job

- The map shows the shops in the order to visit them, then the customer. The page shows the next stop, the time and distance left,
  and a button for directions in Google Maps.
- The page asks **Share your location for this delivery?** with **Allow** or **Not now**. While sharing, a green bar says
  **Sharing live location** with a **Stop** button.
- The rider can **Call** or **Chat** with the customer from the drop stop (a red number shows new messages).
- At each shop, after it has packed, the rider presses **I have collected it**. Collected shops are crossed out.
  The vendor sees **Collected** on that order, and the customer sees **Collected by the rider**.
- When every shop is collected the order is **On the way**. At the door the rider presses **I've arrived · Enter the code**,
  takes the cash and types the customer's 4 digit code on the number pad (4 boxes, like a phone PIN).
- After 5 wrong codes the rider has to wait 10 minutes. This is saved on the order, so logging in again does not help someone who is guessing.

### Money

- A rider earns NPR 49 for a delivery, and NPR 20 more for each extra shop in the same order (one rider collects from all of them).
  The amount is saved on the order when the rider takes the job.
- Customers pay the rider in cash. Once a week (Sunday to Saturday) the rider keeps what they earned and hands in the rest.
- **Earnings** shows a chart of a week or a month, deliveries, batched jobs, trip km, average job time, offers accepted and cash collected,
  and the weekly cash statements (**This week**, **Waiting** or **Settled**).
- The admin settles each finished week on the **Riders** tab with **Settled**.
- **History** lists every delivery by month. Tap one to see its shops, items, cash and time.

### Chat

- When a rider has the order, the customer (on the order page) and the rider (on the Jobs page) get a **Chat** button.
- New messages show up by themselves every 4 seconds. There are ready-made messages, like "I am at the shop now", to send with one tap.
- Only the customer and the rider of that order can write, and only until it is delivered. The admin can read the chat.

### Reviews

- After delivery the order page asks the customer to **Rate your order**: stars for the rider and for the shop,
  chips like "On time" or "Well packed", and a comment. One review per order.
- The rider sees their rating on **Earnings** and **Account**; the customer sees it on the rider card; the admin sees it on **Riders**.
- The vendor sees the shop's rating on **Sales & payouts**, and customers see it on the shop page.

## Admin console

The admin logs in like everyone else and lands on **Overview**. The green menu on the left has a red number next to anything that needs them.

| Page | What the admin can do |
|---|---|
| **Overview** | Sales, what QuickKart keeps, active shops, riders online and average delivery time (last 30 days); a chart of the last 14 days; a map of where orders come from; orders waiting for a rider with **Give job**; a "Needs you" list; and **System health** (database, PHP, Google sign in, emails, upload folders, riders) |
| **Live orders** | Every order in tabs (Live, Waiting for a rider, Delivered, Cancelled, All), search by order number, name or phone. Live loads again every minute. Click an order to see it, its map and chat, and to cancel it before the rider collects |
| **Approvals** | New shops and new riders. Click one to see the details (a map pin for a shop, document photos for a rider), then **Approve**, or **Reject** with a reason |
| **Riders** | Who is online (on a map) or on a delivery, ratings, **Stop** a rider, and the weekly cash to settle |
| **Shops** | All shops on a map and in a table: approved or not, open, rating, products, orders; change the owner; **Stop** a shop |
| **Users** | Search everyone, **Block** or **Unblock** an account (not admins). A blocked account is logged out at once and can't log in. **Mark email verified** helps someone whose verify email never came |
| **Reviews** | Numbers and the good / okay / bad split; flagged reviews with the reason; **Keep visible**, **Hide** or email the customer |
| **Coupons** | Add a coupon and turn it on or off; see how often each one was used |
| **Payouts** | Pay each shop for each finished week, then **Mark as paid** |
| **Reports** | Any dates: sales, commission, delivery fees, coupons, rider pay, what QuickKart keeps, sales by day, top shops, products and riders, and **Download CSV** for Excel |
| **Audit log** | Every admin action (approvals, payouts, blocking, coupons, settings ...), newest first |
| **Settings** | Commission, delivery fee, free delivery, rider pay, job offer time, riders asked, stock warnings. Saving needs the admin's password |

### New shops need approval

- A vendor's new shop starts as **waiting**. The vendor sees the steps (Shop made → On the map → QuickKart checks → Customers see it)
  on their dashboard and can add products meanwhile. Customers can't see the shop yet.
- The admin approves it on **Approvals**. If the admin rejects it, the vendor sees the reason; saving the shop again sends it back to be checked.
- Shops you already had before this are approved automatically when `database.sql` is imported again.

### Coupons

- The admin makes a code like `DASHAIN10`: % off (with an optional top limit) or NPR off, for items worth at least some amount,
  between two dates, for a number of orders in all (or no limit).
- The customer types the code in the cart. The bill shows the discount, and it is checked again at checkout.
- Each customer can use a coupon once. QuickKart pays the discount, so the shops still get their full share.
- If a shop says no to its part, the discount is worked out again for what is left (nothing if it drops below the minimum).

### Blocking

- A blocked account is logged out on its next click and can't log in again, with a password or with Google.
- Blocking a vendor also closes their shop. A rider can't be blocked in the middle of a delivery.

### Settings

- Each order keeps the delivery fee, commission and rider pay it was placed with, so changing a setting only changes new orders.
- Every change, and every other admin action, is written in the **Audit log**.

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
Shops and riders you already have are approved, so they keep working straight away.
It also renames `product_batches.batch_id` to `product_batch_id` (tables are plural, keys are singular + `_id`) and links `orders.coupon_id` to `coupons`.
The top of `database.sql` lists which panel (customer, vendor, rider, admin) uses which table.

**Log in from any page.** If you open a page that needs a login (like a shop from the home page), you go back to that page after logging in.

## Sign up and email verification

1. On **Sign up**, the person types their password twice (**Type it again**). The page says straight away if the two are not the same.
2. After signing up they see **Check your email**. We send a "Verify your email" email with a button (the same Gmail setup as "Forgot password", see below).
3. They click the button in the email. The link works for 24 hours and only once. Then they can log in.
4. Until then, logging in says "Please verify your email first" with a **Send the link again** link (at most once a minute).
5. Accounts made with Google don't need this: Google has checked the email. Resetting the password from the emailed link also counts as verified.
6. If the email never comes (for example Gmail is not set up yet), the admin can press **Mark email verified** on **Users**.

Accounts that existed before email verification was added are counted as verified when `database.sql` is imported again.

Test addresses (`@example.com`, or anything ending in `.test`) never get a real email: the site only writes a line in the error log.
So the default admin (`admin@quickkart.test`) and test accounts never send mail from your Gmail.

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
├── customer/      customer pages: dashboard, all shops, shop, product, cart, checkout, my orders, order, notifications, account, delivery spot
├── vendor/        vendor pages: dashboard, orders, products, demand forecast, sales & payouts, my shop
├── rider/         rider pages: jobs, deliver, earnings, history, account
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
- Links to **another folder**, and to photos, start with `BASE_URL`, like
  `href="<?= BASE_URL ?>account/profile.php"`. `BASE_URL` is set in `includes/db.php`
  (`/QuickKartNepal/`). If you rename the project folder, change it there.
- CSS and JS files are linked with `asset()`, like `href="<?= asset('css/panel.css') ?>"`. It adds the time the
  file last changed (`panel.css?v=1797000361`), so after a change the browser downloads the new file
  instead of using an old saved copy (no Ctrl+F5 needed).
- The `includes`, `config` and `database` folders have a `.htaccess` file, so nobody can open those files straight from the browser.

### Home page

| File | What it does |
|---|---|
| `index.php` | Home page: login box, 3D basket, four promises (cash on delivery, free delivery, live tracking, delivery code), categories, how it works, an example order on a phone, nearby shops with their stars, vendor and rider sign up, questions and answers, a last sign up box and a big footer. Prices and fees come from the settings, so they are always right |

### `account/`

| File | What it does |
|---|---|
| `register.php` | Sign up as a customer, vendor or rider (password typed twice), then sends the "Verify your email" email |
| `verify-email.php` | "Check your email", the link from that email, and "Send the link again" |
| `login.php` | Log in |
| `logout.php` | Log out |
| `dashboard.php` | Sends you to your own dashboard after login (customer, vendor, rider or admin) |
| `profile.php` | Your details and photo, change or set your password, how you log in |
| `forgot-password.php` | Forgot password: type your email to get a reset link |
| `reset-password.php` | The link in the email opens this page to choose a new password |
| `google-login.php` | Sends you to Google to sign in |
| `google-callback.php` | Google sends you back here; logs you in, or sends new people to `google-signup.php` |
| `google-signup.php` | New Google users choose their account type and fill in their name and mobile number |
| `chat.php` | Chat between the customer and the rider of an order (the admin can read it) |

### `customer/`

| File | What it does |
|---|---|
| `index.php` | Customer dashboard: delivery spot, search (also by barcode), categories, current order, buy again, fresh vegetables and fruits, and **Shops near you** (a list next to a map) |
| `location.php` | Put your home on the map (your delivery spot) and its address; save it as Home, Work...; use or delete a saved place |
| `shops.php` | All shops: search, Open now / Delivers to me / Favourites, sort by distance, stars or name, the ♡ on each shop |
| `favourite.php` | The ♡ button sends here: saves the shop to the favourites or takes it off |
| `product.php` | One product: big photo, price, stock, Add, the shop that sells it, also sold at, often bought together |
| `shop.php` | One shop and all its products, with its hours, distance, a small map, weight buttons and Add buttons |
| `cart.php` | The cart, grouped by shop, with the bill and free delivery progress; stops checkout if a shop is closed or too far |
| `checkout.php` | Delivery spot on the map, address, phone, payment, then places the order |
| `order.php` | One order: timeline, map with the shops, home and rider, arriving time, delivery code, rider, items from each shop, cancel (the admin can open every order) |
| `orders.php` | My orders in tabs, with Track, Rate it and Order again |
| `notifications.php` | The list behind the bell: news about the customer's orders, newest first |
| `account.php` | My account: details, numbers and links to orders, saved places, favourite shops, notifications, profile and Log out |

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
| `rider/index.php` | Rider Jobs page (made for phones): online / offline, today's earnings, a job offer with a 60 second timer, the current job with a trip map, directions, share location and collecting from each shop |
| `rider/deliver.php` | Confirm the delivery: the customer, the cash to collect and the 4 digit code |
| `rider/earnings.php` | Earnings by week or month with a chart, and the weekly cash statements |
| `rider/history.php` | Every delivery, one month at a time |
| `rider/account.php` | Becoming a rider in 4 steps (you, vehicle, documents, payouts), sent to the admin to be approved; afterwards the rider's details |
| `rider/document.php` | Shows a rider's document photo, only to the admin and that rider |
| `rider/check.php` | The Jobs page asks it every 10 seconds if anything changed; it also hands out job offers |
| `rider/location.php` | Saves the rider's location on their order (the page calls it every 15 seconds while sharing) |
| `admin/index.php` | Admin overview: numbers, chart, orders map, Give job for waiting orders, Needs you, System health |
| `admin/orders.php` | Live orders: every order in tabs, with search |
| `admin/approvals.php` | Approve or reject new shops and riders |
| `admin/riders.php` | Riders: online map, ratings, stop a rider, weekly cash to settle |
| `admin/shops.php` | Shops: map, approval status, rating, owner, stop a shop |
| `admin/users.php` | Users: search, block and unblock |
| `admin/reviews.php` | Reviews: numbers, flagged reviews, keep or hide |
| `admin/coupons.php` | Coupons: add, turn on or off |
| `admin/payouts.php` | Weekly payments to shops |
| `admin/reports.php` | Reports for any dates, with a CSV download |
| `admin/audit.php` | Audit log of admin actions |
| `admin/settings.php` | Fees, commission, rider pay and warnings |

### `includes/` (used by the pages)

| File | What it does |
|---|---|
| `db.php` | Database connection, `BASE_URL`, and Nepal time for PHP and MySQL |
| `helpers.php` | Settings (commission, delivery fee, weights, map start point...) and small functions used on many pages: cart, money, stock, batches, expiry, opening hours, distances, weeks, payouts, status labels, photo upload, coupons, customer notifications |
| `map-picker.php` | The map to choose a spot: search box, Find, Use my location, and the hidden latitude / longitude boxes |
| `map-scripts.php` | Loads the Leaflet map library and `js/map.js` (put at the end of a page that has a map) |
| `admin.php` | Shared by the admin pages: the menu with red numbers, unpaid shop weeks, unsettled rider weeks, flagged reviews |
| `admin-top.php`, `admin-bottom.php` | The start and end of every admin page (head, green menu, title) |
| `shop-status.php` | The approval steps a vendor sees until their shop is approved |
| `riders.php` | Rider settings and functions: what a rider earns, the trip order, job offers to the nearest rider, giving a job, weekly cash, the bottom menu |
| `charts.php` | Line chart, bar chart and busy hours grid, drawn as SVG (no chart library), each with "Show as table" |
| `forecast.php` | The demand forecast maths: the 5 methods, testing them (MAE) and standard deviation |
| `top-bar.php` | Top bar of the customer pages: Home, Shops, My orders, Account, the bell with new notifications, and the cart |
| `sidebar.php` | Green menu on the left of the vendor and admin pages |
| `footer.php` | Footer of the pages after login, and for customers the menu at the bottom on phones |
| `user-menu.php` | Photo and name at the top right, with a menu for "My account" and "My orders" (customers), "My profile" and "Log out" |
| `avatar.php` | Shows a user's photo, or the first letters of their name in a circle |
| `product-card.php` | One product as a small card; the photo and name open the product's page |
| `weight-picker.php` | The 250 g / 500 g / 1 kg buttons and the price for vegetables and fruits |
| `cart-buttons.php` | The Add button, or − 2 + when the product is already in the cart |
| `cart-bar.php` | Green bar at the bottom: items, shops, total, View cart |
| `shop-card.php` | One shop card with distance, a rough delivery time, open or closed, "Too far", and stars on the All shops page |
| `auth-side.php` | Green left side of the login and sign up pages |
| `basket-scene.php` | The 3D basket of groceries (home, login and sign up pages) |
| `role-cards.php` | The Customer / Shop owner / Rider cards (both sign up pages) |
| `mail.php` | Sends emails through Gmail |
| `account-emails.php` | The "Verify your email" and "Reset your password" emails (HTML design), and sending the verify link |

### Other folders

| File | What it does |
|---|---|
| `config/google-config.example.php` | Example of the Google keys file (copy it to `config/google-config.php`) |
| `config/mail-config.example.php` | Example of the email settings file (copy it to `config/mail-config.php`) |
| `css/auth.css` | Styles for the login and sign up pages |
| `css/home.css` | Styles for the home page (the customer pages also use its top bar, buttons and shop cards) |
| `css/scene.css` | Styles for the 3D basket |
| `css/landing.css` | Styles for the new parts of the home page (promises, categories, phone drawing, questions, footer) |
| `css/customer.css` | Styles for the customer pages, cart, checkout, orders and profile |
| `css/panel.css` | Styles for the vendor, rider and admin pages |
| `js/password.js` | Adds an eye button to password boxes to show or hide the password |
| `js/scene.js` | Tilts the 3D basket when the mouse moves |
| `js/landing.js` | Home page: shadow under the top bar when you scroll, and boxes that slide in as you reach them |
| `js/weight.js` | Changes the price when the customer picks 250 g, 500 g or 1 kg |
| `js/charts.js` | Shows the numbers in a small box when you hover over (or tap) a chart |
| `js/map.js` | Draws the maps: choose a spot (click, drag the pin, search, my location), show shops, home and rider, and the **Shops near you** map linked to the shop list |
| `js/rider-location.js` | Allow / Not now / Stop sharing for the rider, and sends their location every 15 seconds |
| `js/chat.js` | Chat page: new messages every 4 seconds, sending without loading the page, quick replies |
| `js/code-pad.js` | The 4 boxes and number pad for the delivery code |
| `js/rider-jobs.js` | Rider Jobs page: checks for changes every 10 seconds, the 60 second ring on an offer, and the phone's location when going online |
| `images/` | Logo, icons and grocery photos |
| `images/groceries/` | Basket and real grocery photos (credits in `images/groceries/CREDITS.md`) |
| `uploads/profile/` | Profile photos people upload (not uploaded to GitHub) |
| `uploads/shops/`, `uploads/products/` | Shop and product photos vendors upload (not uploaded to GitHub) |
| `uploads/riders/` | Riders' document photos (not uploaded to GitHub). Its `.htaccess` stops the browser opening them |
| `database/database.sql` | Creates the database, the tables (users, shops, products, product_batches, orders, order_shops, order_items, payouts, riders, job_offers, rider_payouts, messages, reviews, coupons, settings, audit_logs, notifications, addresses, favourite_shops) and the default admin account |
