<?php
// "Continue with Google", step 1: send the visitor to Google's sign in page.
// Google then sends them back to google-callback.php.
require __DIR__ . '/../includes/db.php';

if (file_exists(dirname(__DIR__) . '/config/google-config.php')) {
    require __DIR__ . '/../config/google-config.php';
}

if (!defined('GOOGLE_CLIENT_ID') || GOOGLE_CLIENT_ID === '' || GOOGLE_CLIENT_SECRET === '') {
    $_SESSION['login_error'] = 'Google sign in is not set up yet. Add your Google keys to config/google-config.php (see README).';
    header('Location: login.php');
    exit;
}

// Already logged in
if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

// A random value that Google sends back to us.
// We check it in google-callback.php so nobody can fake the reply.
$_SESSION['google_state'] = bin2hex(random_bytes(16));

$params = [
    'client_id'     => GOOGLE_CLIENT_ID,
    'redirect_uri'  => GOOGLE_REDIRECT_URI,
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'state'         => $_SESSION['google_state'],
    'prompt'        => 'select_account',
];

header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params));
exit;
