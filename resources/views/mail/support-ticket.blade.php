<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;padding:0;background:#eef2f6;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">

<table role="presentation" width="100%" cellspacing="0" cellpadding="0">
<tr>
<td align="center" style="padding:24px 12px;">

<table role="presentation" width="100%" cellspacing="0" cellpadding="0"
       style="max-width:600px;background:#ffffff;border:1px solid #e2e8f0;">

<tr>
<td align="center" style="background:#0b1220;padding:30px 20px;border-bottom:4px solid #2563eb;">
    <div style="font-size:32px;font-weight:bold;color:#ffffff;">
        Chipaxia
    </div>
    <div style="font-size:12px;color:#cbd5e1;margin-top:8px;">
        Network-Driven Semiconductor Sourcing
    </div>
</td>
</tr>

<tr>
<td style="padding:32px 28px;">

    <div style="font-size:11px;font-weight:bold;color:#2563eb;letter-spacing:1px;">
        SUPPORT CENTRE
    </div>

    <h1 style="font-size:24px;line-height:1.4;color:#0f172a;margin:12px 0 24px;">
        {{ $heading }}
    </h1>

    <p style="font-size:15px;line-height:1.7;">
        Dear {{ $recipientName }},
    </p>

    <p style="font-size:15px;line-height:1.7;">
        {{ $notificationText }}
    </p>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
           style="background:#f8fafc;border:1px solid #e2e8f0;margin:24px 0;">

        <tr>
            <td style="padding:14px;color:#475569;font-size:13px;">
                Ticket reference
            </td>
            <td style="padding:14px;font-size:14px;font-weight:bold;">
                {{ $reference }}
            </td>
        </tr>

        <tr>
            <td style="padding:14px;border-top:1px solid #e2e8f0;color:#475569;font-size:13px;">
                Subject
            </td>
            <td style="padding:14px;border-top:1px solid #e2e8f0;font-size:14px;">
                {{ $ticketSubject }}
            </td>
        </tr>

        <tr>
            <td style="padding:14px;border-top:1px solid #e2e8f0;color:#475569;font-size:13px;">
                Status
            </td>
            <td style="padding:14px;border-top:1px solid #e2e8f0;font-size:14px;font-weight:bold;">
                {{ $ticketStatus }}
            </td>
        </tr>

    </table>

    <table role="presentation" cellspacing="0" cellpadding="0" align="center">
        <tr>
            <td style="background:#2563eb;border-radius:6px;">
                <a href="{{ $ticketUrl }}"
                   style="display:inline-block;padding:14px 26px;color:#ffffff;text-decoration:none;font-size:14px;font-weight:bold;">
                    View Support Ticket
                </a>
            </td>
        </tr>
    </table>

    <p style="font-size:13px;line-height:1.7;color:#475569;margin-top:24px;">
        For your security, sign in to your Chipaxia account to view
        ticket messages and attachments.
    </p>

    <p style="font-size:15px;line-height:1.7;margin-top:24px;">
        Thank you for using Chipaxia.<br><br>
        <strong>Chipaxia Support Team</strong>
    </p>

</td>
</tr>

<tr>
<td align="center" style="background:#f8fafc;border-top:1px solid #e2e8f0;padding:22px;">
    <p style="font-size:12px;line-height:1.7;color:#475569;margin:0;">
        This is an automated notification.<br>
        Please respond through your support ticket.
    </p>
    <p style="font-size:12px;margin:12px 0 0;">
        <a href="{{ config('app.url') }}" style="color:#2563eb;text-decoration:none;">
            Chipaxia
        </a>
        &nbsp;|&nbsp; &copy; {{ now()->year }} Chipaxia
    </p>
</td>
</tr>

</table>
</td>
</tr>
</table>

</body>
</html>