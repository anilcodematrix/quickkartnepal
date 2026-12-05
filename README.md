# QuickKart Nepal

A grocery delivery website for local kirana shops in Nepal. Customers order from shops near them, vendors (shop owners) sell their products, riders deliver the orders, and an admin manages everything.

Right now the project has a home page and a simple sign up / log in system. More features will be added step by step.

## Built with

- PHP
- MySQL
- HTML and CSS

## How to run it

1. Install [XAMPP](https://www.apachefriends.org/) and start **Apache** and **MySQL**.
2. Put this folder in `C:\xampp\htdocs\QuickKartNepal`.
3. Open phpMyAdmin (http://localhost/phpmyadmin), click **Import**, choose `database.sql` and click **Go**.
4. Open http://localhost/QuickKartNepal/ in your browser.

## Default admin login

- Email: `admin@quickkart.test`
- Password: `Admin@123`

Change this password if you put the site online.

## Files

| File | What it does |
|---|---|
| `index.php` | Home page |
| `register.php` | Sign up as a customer, vendor or rider |
| `login.php` | Log in |
| `dashboard.php` | Page after login (the admin can see all users) |
| `logout.php` | Log out |
| `db.php` | Database connection |
| `database.sql` | Creates the database and the default admin |
| `style.css` | Styles for the login, sign up and dashboard pages |
| `home.css` | Styles for the home page |
| `images/` | Logo, icons and shop photos |
