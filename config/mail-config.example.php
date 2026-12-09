<?php
// Email settings, used to send "Forgot password" emails.
// Copy this file to mail-config.php in this config folder and fill in your Gmail details (see README).
// mail-config.php is not uploaded to GitHub, because it has your app password.

// Your Gmail address. Emails are sent from it.
define('MAIL_USERNAME', '');

// A Gmail "app password" (16 letters), NOT your normal Gmail password
define('MAIL_PASSWORD', '');

// The name people see as the sender
define('MAIL_FROM_NAME', 'QuickKart Nepal');

// Gmail's email server. Only change these if you use a different email service.
define('MAIL_HOST', 'smtp.gmail.com');
define('MAIL_PORT', 587);

// Address of this website, used for the links inside emails
define('SITE_URL', 'http://localhost/QuickKartNepal');
