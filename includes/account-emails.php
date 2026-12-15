<?php
// The emails about an account: "Verify your email" (after sign up) and "Reset your password".
// Email apps only understand simple HTML, so the layout is a table and the styles are written inline.
require_once __DIR__ . '/mail.php';

// One email with the QuickKart look: a title, a short message, a green button and a small note
function accountEmailHtml($name, $title, $message, $button, $link, $note)
{
    $name = htmlspecialchars($name);
    $link = htmlspecialchars($link);

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<body style="margin:0; padding:24px 12px; background:#F7F8F5; font-family:'Segoe UI', Arial, sans-serif; color:#1F2937;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px; background:#ffffff; border:1px solid #ECEFE9; border-radius:16px;">
                    <tr>
                        <td style="padding:28px 32px 0; font-size:20px; font-weight:700; color:#073B1F;">
                            QuickKart <span style="color:#DC143C;">Nepal</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:20px 32px 0;">
                            <h1 style="margin:0 0 12px; font-size:22px; color:#0F172A;">{$title}</h1>
                            <p style="margin:0 0 22px; font-size:15px; line-height:1.6;">
                                Namaste {$name},<br>
                                {$message}
                            </p>
                            <a href="{$link}" style="display:inline-block; padding:13px 26px; border-radius:10px; background:#12803F; color:#ffffff; font-size:15px; font-weight:700; text-decoration:none;">{$button}</a>
                            <p style="margin:22px 0 0; font-size:13px; line-height:1.6; color:#6B7280;">
                                {$note}
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:20px 32px 28px; font-size:12px; line-height:1.5; color:#9CA3AF; word-break:break-all;">
                            If the button does not work, copy this link into your browser:<br>
                            {$link}
                        </td>
                    </tr>
                </table>
                <p style="margin:16px 0 0; font-size:12px; color:#9CA3AF;">QuickKart Nepal · Your local kirana shop, now online</p>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
}

// "Reset your password" (forgot-password.php)
function resetEmailHtml($name, $link)
{
    return accountEmailHtml($name, 'Reset your password',
        'Someone asked to reset the password for your QuickKart Nepal account. Click the button to choose a new password.',
        'Choose a new password', $link,
        'The link works for 30 minutes and only once. If you did not ask for this, you can ignore this email. Your password will not change.');
}

// "Verify your email" (after sign up)
function verifyEmailHtml($name, $link)
{
    return accountEmailHtml($name, 'Verify your email',
        'Thank you for joining QuickKart Nepal. Click the button to show this is your email, then you can log in.',
        'Verify my email', $link,
        'The link works for 24 hours. If you did not make a QuickKart account, you can ignore this email.');
}

// Makes a new "Verify your email" link for this account and emails it.
// Like a password, only the hash of the code in the link is saved. A new link replaces the old one.
// $user needs user_id, name and email. Returns true if the email was sent.
function sendVerifyEmail($conn, $user)
{
    $code = bin2hex(random_bytes(32));
    $hash = hash('sha256', $code);

    $stmt = mysqli_prepare($conn, 'UPDATE users SET verify_code_hash = ?, verify_sent_at = NOW() WHERE user_id = ? AND email_verified_at IS NULL');
    mysqli_stmt_bind_param($stmt, 'si', $hash, $user['user_id']);
    mysqli_stmt_execute($stmt);

    if (!mailIsSetUp()) {
        return false;
    }

    $link = SITE_URL . '/account/verify-email.php?code=' . $code;

    // Plain version of the email (for email apps that can't show HTML)
    $text = "Namaste " . $user['name'] . ",\n\n"
        . "Thank you for joining QuickKart Nepal.\n\n"
        . "Open this link to verify your email, then you can log in:\n"
        . $link . "\n\n"
        . "The link works for 24 hours.\n"
        . "If you did not make a QuickKart account, you can ignore this email.\n\n"
        . "QuickKart Nepal";

    return sendMail($user['email'], 'Verify your email for QuickKart Nepal', $text, verifyEmailHtml($user['name'], $link));
}
