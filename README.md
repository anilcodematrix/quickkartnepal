# QuickKart Nepal

A grocery delivery website for local kirana shops in Nepal. Customers order from shops near them, vendors (shop owners) sell their products, riders deliver the orders, and an admin manages everything.

Right now the project has a home page, sign up / log in (also with Google), forgot password, the first part of the customer dashboard and a profile page. More features will be added step by step.

## Built with

- PHP
- MySQL
- HTML and CSS

## How to run it

1. Install [XAMPP](https://www.apachefriends.org/) and start **Apache** and **MySQL**.
2. Put this folder in `C:\xampp\htdocs\QuickKartNepal`.
3. Open phpMyAdmin (http://localhost/phpmyadmin), click **Import**, choose `database.sql` and click **Go**.
4. Open http://localhost/QuickKartNepal/ in your browser.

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
     `http://localhost/QuickKartNepal/google-callback.php`
   - Click **Create**.
6. Copy the **Client ID** and **Client secret**.
7. In the project folder, open `google-config.php` (if it is missing, copy `google-config.example.php` and name the copy `google-config.php`) and paste them:
   ```php
   define('GOOGLE_CLIENT_ID', 'paste the client ID here');
   define('GOOGLE_CLIENT_SECRET', 'paste the client secret here');
   ```
8. Open http://localhost/QuickKartNepal/login.php and click **Continue with Google**.

`google-config.php` is in `.gitignore`, so your secret is never uploaded to GitHub.

The first time someone uses Google, they go to a "Finish signing up" page. There they choose customer, shop owner or rider, check their name and add their mobile number. The account is made only after that.

A shop owner, rider or admin account that was made with a password cannot be connected to Google. Log in to it with the email and password.

## Forgot password emails (setup)

"Forgot password?" sends an email with a link to choose a new password. The link works for 30 minutes and only once.
The emails are sent from your Gmail, so Gmail needs an **app password** (a special 16 letter password just for this website).

1. Go to https://myaccount.google.com/security and turn on **2-Step Verification** (Gmail only allows app passwords when this is on).
2. Go to https://myaccount.google.com/apppasswords
3. Type a name like `QuickKart Nepal` and click **Create**.
4. Copy the 16 letter password Google shows you.
5. In the project folder, open `mail-config.php` (if it is missing, copy `mail-config.example.php` and name the copy `mail-config.php`) and fill in:
   ```php
   define('MAIL_USERNAME', 'your gmail address');
   define('MAIL_PASSWORD', 'the 16 letter app password');
   ```
6. Open http://localhost/QuickKartNepal/forgot-password.php, type the email of an account and check that inbox (and the Spam folder).
7. If the first email lands in Spam, open it and click **Report not spam**, and add the sending Gmail address to your contacts. Gmail then puts the next ones in the inbox. (A local test site can never fully avoid this: the link goes to `localhost` and the sender is a personal Gmail. A live site should send from its own domain.)

`mail-config.php` is in `.gitignore`, so your app password is never uploaded to GitHub.
If no email arrives, the reason is written at the end of `C:\xampp\apache\logs\error.log` (look for "QuickKart: email").

## Default admin login

- Email: `admin@quickkart.test`
- Password: `Admin@123`

Change this password if you put the site online.

## Files

| File | What it does |
|---|---|
| `index.php` | Home page: login box, 3D basket, how it works, nearby shops, vendor and rider sign up |
| `register.php` | Sign up as a customer, vendor or rider |
| `login.php` | Log in |
| `dashboard.php` | Page after login (the admin can see all users, customers are sent to `customer.php`) |
| `customer.php` | Customer dashboard: shop search and nearby shops |
| `shop-card.php` | Draws one shop card with distance and a rough delivery time (used by the home page and the customer dashboard) |
| `profile.php` | My account, my orders, change your details and photo, change or set your password |
| `user-menu.php` | Photo and name at the top right, with a menu for "My profile" and "Log out" |
| `avatar.php` | Shows a user's photo, or the first letters of their name in a circle |
| `uploads/profile/` | Profile photos people upload (not uploaded to GitHub) |
| `google-login.php` | Sends you to Google to sign in |
| `google-callback.php` | Google sends you back here; logs you in, or sends new people to `google-signup.php` |
| `google-signup.php` | New Google users choose their account type and fill in their name and mobile number |
| `role-cards.php` | The Customer / Shop owner / Rider cards (used on both sign up pages) |
| `google-config.example.php` | Example of the Google keys file (copy it to `google-config.php`) |
| `forgot-password.php` | Forgot password: type your email to get a reset link |
| `reset-password.php` | The link in the email opens this page to choose a new password |
| `mail.php` | Sends emails through Gmail |
| `reset-email.php` | The design of the "Reset your password" email (HTML version) |
| `mail-config.example.php` | Example of the email settings file (copy it to `mail-config.php`) |
| `logout.php` | Log out |
| `db.php` | Database connection |
| `database.sql` | Creates the database, the default admin and the sample shops |
| `auth-side.php` | Green left side of the login and sign up pages |
| `basket-scene.php` | The 3D basket of groceries (used on the home, login and sign up pages) |
| `style.css` | Styles for the dashboard page |
| `auth.css` | Styles for the login and sign up pages |
| `home.css` | Styles for the home page (the customer pages also use its top bar, buttons and shop cards) |
| `scene.css` | Styles for the 3D basket |
| `customer.css` | Extra styles for the customer dashboard |
| `password.js` | Adds an eye button to password boxes to show or hide the password |
| `scene.js` | Tilts the 3D basket when the mouse moves |
| `images/` | Logo, icons and shop photos |
| `images/auth/` | Basket and real grocery photos (credits in `images/auth/CREDITS.md`) |
