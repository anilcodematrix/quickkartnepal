<?php
// "Continue with Google", step 2: Google sends the visitor back here.
// We ask Google who they are, then log them in.
// New people go to google-signup.php to choose their account type and fill in their details.
require __DIR__ . '/../includes/db.php';

if (file_exists(dirname(__DIR__) . '/config/google-config.php')) {
    require __DIR__ . '/../config/google-config.php';
}

// Go back to the login page and show a message
function googleFailed($message)
{
    $_SESSION['login_error'] = $message;
    header('Location: login.php');
    exit;
}

if (!defined('GOOGLE_CLIENT_ID') || GOOGLE_CLIENT_ID === '') {
    googleFailed('Google sign in is not set up yet.');
}

// The visitor pressed Cancel on Google's page
if (isset($_GET['error'])) {
    googleFailed('Google sign in was cancelled.');
}

// The state must be the same one we saved in google-login.php
$state = $_GET['state'] ?? '';
$savedState = $_SESSION['google_state'] ?? '';
unset($_SESSION['google_state']);

if ($savedState === '' || !hash_equals($savedState, $state) || empty($_GET['code'])) {
    googleFailed('Google sign in failed. Please try again.');
}

// 1. Swap the code from Google for an access token
$ch = curl_init('https://oauth2.googleapis.com/token');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
    'code'          => $_GET['code'],
    'client_id'     => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri'  => GOOGLE_REDIRECT_URI,
    'grant_type'    => 'authorization_code',
]));
$token = json_decode((string) curl_exec($ch), true);

if (empty($token['access_token'])) {
    googleFailed('Could not connect to Google. Please try again.');
}

// 2. Ask Google for the person's name and email
$ch = curl_init('https://openidconnect.googleapis.com/v1/userinfo');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $token['access_token']]);
$google = json_decode((string) curl_exec($ch), true);

if (empty($google['sub']) || empty($google['email'])) {
    googleFailed('Could not read your Google account. Please try again.');
}

if (empty($google['email_verified'])) {
    googleFailed('Your Google email is not verified yet.');
}

$googleId = $google['sub'];
$email = $google['email'];
$name = mb_substr($google['name'] ?? $email, 0, 100);

// 3. Have they used Google here before?
$stmt = mysqli_prepare($conn, 'SELECT user_id, name, role, blocked_at FROM users WHERE google_id = ?');
mysqli_stmt_bind_param($stmt, 's', $googleId);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$user) {
    // 4. Is this email already registered?
    $stmt = mysqli_prepare($conn, 'SELECT user_id, name, role, google_id, blocked_at FROM users WHERE email = ?');
    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if ($user) {
        // Only customer accounts made with a password can be connected to Google.
        // Vendors, riders and the admin who signed up with a password keep using it.
        if ($user['role'] !== 'customer') {
            googleFailed('This email already has a shop owner, rider or admin account. Please log in with your email and password.');
        }

        if ($user['google_id'] !== null) {
            googleFailed('This email is already connected to a different Google account.');
        }

        // Connect Google to their account
        // Signing in with Google also shows the email is theirs, so it counts as verified
        $stmt = mysqli_prepare($conn, 'UPDATE users SET google_id = ?, email_verified_at = COALESCE(email_verified_at, NOW()), verify_code_hash = NULL WHERE user_id = ?');
        mysqli_stmt_bind_param($stmt, 'si', $googleId, $user['user_id']);
        mysqli_stmt_execute($stmt);
    } else {
        // 5. New person: no account yet. Keep what Google told us and let them
        // choose customer, shop owner or rider and fill in their details first.
        $_SESSION['google_signup'] = [
            'google_id' => $googleId,
            'email'     => $email,
            'name'      => $name,
        ];

        header('Location: google-signup.php');
        exit;
    }
}

// A blocked account can't log in
if ($user['blocked_at'] !== null) {
    googleFailed('This account is blocked. Please contact QuickKart if you think this is a mistake.');
}

// 6. Log them in
session_regenerate_id(true);
$_SESSION['user_id'] = $user['user_id'];
$_SESSION['name'] = $user['name'];
$_SESSION['role'] = $user['role'];

$next = loginNext();
header('Location: ' . ($next ?: 'dashboard.php'));
exit;
