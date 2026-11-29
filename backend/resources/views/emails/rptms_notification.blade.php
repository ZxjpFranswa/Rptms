<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{{ $headline }}</title>
</head>
<body style="margin:0;padding:24px;background-color:#f3f4f6;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#111827;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;">
    <tr>
      <td style="background:#0f2b5b;padding:20px 24px;color:#ffffff;">
        <div style="font-size:11px;text-transform:uppercase;letter-spacing:0.08em;opacity:0.85;">
          Republic of the Philippines · Province of Camarines Sur
        </div>
        <div style="font-size:16px;font-weight:700;margin-top:4px;">
          {{ $officeName }}
        </div>
      </td>
    </tr>
    <tr>
      <td style="padding:24px;">
        <h1 style="margin:0 0 12px 0;font-size:18px;line-height:1.35;color:#111827;">
          {{ $headline }}
        </h1>
        <p style="margin:0 0 20px 0;font-size:14px;line-height:1.65;color:#374151;white-space:pre-line;">
          {{ $bodyMessage }}
        </p>
        @if(!empty($fullActionUrl))
        <p style="margin:0 0 20px 0;">
          <a href="{{ $fullActionUrl }}" style="display:inline-block;padding:10px 18px;background:#1d4ed8;color:#ffffff;text-decoration:none;font-size:13px;font-weight:600;border-radius:8px;">
            Open RPTMS Portal
          </a>
        </p>
        @endif
        <hr style="border:none;border-top:1px solid #e5e7eb;margin:20px 0;">
        <p style="margin:0;font-size:12px;line-height:1.5;color:#6b7280;">
          This is an automated system notification from the Real Property Tax Management System (RPTMS). Please do not reply directly to this message.
        </p>
      </td>
    </tr>
  </table>
</body>
</html>
