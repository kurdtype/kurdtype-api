<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $isRightToLeft ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $heading }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f4f5;font-family:Tahoma,'Segoe UI',Arial,sans-serif;color:#18181b;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5;padding:32px 16px;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border-radius:12px;padding:32px;text-align:{{ $isRightToLeft ? 'right' : 'left' }};">
<tr><td style="font-size:20px;font-weight:bold;padding-bottom:4px;">KurdType</td></tr>
<tr><td style="font-size:18px;padding-bottom:16px;">{{ $heading }}</td></tr>
<tr><td style="font-size:15px;line-height:1.7;padding-bottom:20px;">{{ $intro }}</td></tr>
<tr><td align="center" style="padding-bottom:20px;">
<div dir="ltr" style="display:inline-block;font-family:'Courier New',monospace;font-size:34px;letter-spacing:8px;font-weight:bold;background:#f4f4f5;border-radius:8px;padding:12px 20px;">{{ $code }}</div>
</td></tr>
<tr><td style="font-size:14px;line-height:1.7;color:#52525b;padding-bottom:8px;">{{ $expiry }}</td></tr>
<tr><td style="font-size:13px;line-height:1.7;color:#71717a;">{{ $ignore }}</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
