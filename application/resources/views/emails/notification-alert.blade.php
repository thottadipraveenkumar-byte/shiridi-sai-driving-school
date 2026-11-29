<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $alertTitle }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f8fafc;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#0f172a;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f8fafc;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background-color:#ffffff;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;">
                    <tr>
                        <td style="background-color:#0f2942;padding:18px 24px;color:#ffffff;">
                            <div style="font-size:15px;font-weight:700;letter-spacing:0.01em;">{{ $appName }}</div>
                            <div style="font-size:12px;color:#cbd5e1;margin-top:2px;">Automated Operational Notification</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px;">
                            <p style="margin:0 0 12px;font-size:14px;color:#475569;">Hello {{ $recipientName }},</p>
                            <h1 style="margin:0 0 12px;font-size:18px;font-weight:600;color:#0f172a;">{{ $alertTitle }}</h1>
                            <p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#334155;">{{ $alertMessage }}</p>
                            <a href="{{ $actionUrl }}" style="display:inline-block;background-color:#0f2942;color:#ffffff;text-decoration:none;font-size:13px;font-weight:600;padding:10px 18px;border-radius:6px;">
                                Open in Portal
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color:#f8fafc;border-top:1px solid #e2e8f0;padding:14px 24px;font-size:11px;line-height:1.5;color:#64748b;">
                            This is an automated notification from {{ $appName }}. Please do not reply directly to this email. You can manage your notification preferences inside your portal account.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
