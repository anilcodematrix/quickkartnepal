<?php
// The "Reset your password" email, HTML version. Used by forgot-password.php.
// Email apps only understand simple HTML, so the layout is a table and the styles are written inline.
function resetEmailHtml($name, $link)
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
                            <h1 style="margin:0 0 12px; font-size:22px; color:#0F172A;">Reset your password</h1>
                            <p style="margin:0 0 22px; font-size:15px; line-height:1.6;">
                                Namaste {$name},<br>
                                Someone asked to reset the password for your QuickKart Nepal account.
                                Click the button to choose a new password.
                            </p>
                            <a href="{$link}" style="display:inline-block; padding:13px 26px; border-radius:10px; background:#12803F; color:#ffffff; font-size:15px; font-weight:700; text-decoration:none;">Choose a new password</a>
                            <p style="margin:22px 0 0; font-size:13px; line-height:1.6; color:#6B7280;">
                                The link works for 30 minutes and only once.
                                If you did not ask for this, you can ignore this email. Your password will not change.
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
