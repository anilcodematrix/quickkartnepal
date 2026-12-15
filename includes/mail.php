<?php
// Sends emails through Gmail using PHP's curl (no extra library needed).
// The settings are in config/mail-config.php (copy config/mail-config.example.php, see README).

if (file_exists(dirname(__DIR__) . '/config/mail-config.php')) {
    require_once dirname(__DIR__) . '/config/mail-config.php';
}

// Are the email settings filled in?
function mailIsSetUp()
{
    return defined('MAIL_USERNAME') && MAIL_USERNAME !== '' && MAIL_PASSWORD !== '' && defined('SITE_URL');
}

// Turns text into the form emails need: \r\n at the end of every line,
// and long lines split (quoted-printable), so any language and any length is safe.
function emailPart($type, $content)
{
    $content = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $content));

    return "Content-Type: $type; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: quoted-printable\r\n"
        . "\r\n"
        . quoted_printable_encode($content) . "\r\n";
}

// Sends an email. Returns true if the email server accepted it.
// $text is the plain version. $html is an optional nicer version with colours and a button;
// email apps show the HTML one and use the plain one if they cannot show HTML.
function sendMail($to, $subject, $text, $html = '')
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    // Test addresses (example.com, anything ending in .test ...) can never get email.
    // Nothing is sent to them; the log just notes it, so testing does not send mail from your Gmail.
    $toDomain = strtolower(substr(strrchr($to, '@'), 1));
    if (in_array($toDomain, ['example.com', 'example.org', 'example.net']) || preg_match('/\.(test|example|invalid|localhost)$/', $toDomain)) {
        error_log('QuickKart: email to test address ' . $to . ' not sent: ' . $subject);
        return true;
    }

    if (!mailIsSetUp()) {
        return false;
    }

    // Every email should have its own ID. Spam filters trust emails that have one.
    $domain = substr(strrchr(MAIL_USERNAME, '@'), 1);
    $messageId = bin2hex(random_bytes(16)) . '@' . $domain;

    $message = 'Date: ' . date('r') . "\r\n"
        . 'Message-ID: <' . $messageId . ">\r\n"
        . 'From: ' . MAIL_FROM_NAME . ' <' . MAIL_USERNAME . ">\r\n"
        . 'To: <' . $to . ">\r\n"
        . 'Subject: ' . $subject . "\r\n"
        . "MIME-Version: 1.0\r\n";

    if ($html === '') {
        $message .= emailPart('text/plain', $text);
    } else {
        // Both versions in one email, separated by a random "boundary" line
        $boundary = 'qk-' . bin2hex(random_bytes(8));

        $message .= 'Content-Type: multipart/alternative; boundary="' . $boundary . "\"\r\n"
            . "\r\n"
            . '--' . $boundary . "\r\n"
            . emailPart('text/plain', $text)
            . '--' . $boundary . "\r\n"
            . emailPart('text/html', $html)
            . '--' . $boundary . "--\r\n";
    }

    // curl reads the email from a file, so put it in a temporary one
    $file = fopen('php://temp', 'r+');
    fwrite($file, $message);
    rewind($file);

    $ch = curl_init('smtp://' . MAIL_HOST . ':' . MAIL_PORT);
    curl_setopt($ch, CURLOPT_USE_SSL, CURLUSESSL_ALL); // always encrypt the connection
    curl_setopt($ch, CURLOPT_USERNAME, MAIL_USERNAME);
    curl_setopt($ch, CURLOPT_PASSWORD, MAIL_PASSWORD);
    curl_setopt($ch, CURLOPT_MAIL_FROM, '<' . MAIL_USERNAME . '>');
    curl_setopt($ch, CURLOPT_MAIL_RCPT, ['<' . $to . '>']);
    curl_setopt($ch, CURLOPT_UPLOAD, true);
    curl_setopt($ch, CURLOPT_INFILE, $file);
    curl_setopt($ch, CURLOPT_INFILESIZE, strlen($message));
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);

    $ok = curl_exec($ch) !== false;

    if (!$ok) {
        // The reason is written to C:\xampp\apache\logs\error.log
        error_log('QuickKart: email to ' . $to . ' failed: ' . curl_error($ch));
    }

    fclose($file);
    return $ok;
}
