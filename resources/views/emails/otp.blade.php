<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your verification code</title>
</head>
<body style="margin:0;padding:0;background:#f4f4f5;font-family:Arial, Helvetica, sans-serif;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:32px 0;">
        <tr>
            <td align="center">
                <table role="presentation" width="480" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:8px;overflow:hidden;">
                    <tr>
                        <td style="background:#FF5C1A;padding:24px 32px;">
                            <span style="color:#ffffff;font-size:20px;font-weight:bold;">GymXpass</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:32px;">
                            <p style="font-size:14px;color:#444444;line-height:1.6;margin:0 0 24px;">
                                Use this code to verify your email address:
                            </p>

                            <p style="font-size:34px;letter-spacing:10px;font-weight:bold;color:#111111;margin:0 0 24px;">
                                {{ $code }}
                            </p>

                            <p style="font-size:14px;color:#444444;line-height:1.6;margin:0 0 16px;">
                                The code expires in {{ $expiryMinutes }} minutes.
                            </p>

                            <p style="font-size:14px;color:#444444;line-height:1.6;margin:0;">
                                If you did not ask for this code, you can ignore this email. Nobody can
                                use it without access to your inbox.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 32px;background:#f9f9f9;">
                            <span style="font-size:12px;color:#999999;">Sent by GymXpass. Please do not reply to this email.</span>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
