<?php
// Settings for "Continue with Google".
// Copy this file, name the copy google-config.php (keep it in this config folder) and put your own keys in it.
// Get the keys from Google Cloud Console > APIs & Services > Credentials.
// config/google-config.php is in .gitignore so the secret is never uploaded to GitHub.

define('GOOGLE_CLIENT_ID', '');
define('GOOGLE_CLIENT_SECRET', '');
define('GOOGLE_REDIRECT_URI', 'http://localhost/QuickKartNepal/account/google-callback.php');
