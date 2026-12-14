<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $emailSubject }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f1f5f9;padding:32px 16px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background-color:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e2e8f0;box-shadow:0 8px 24px rgba(15,23,42,0.06);">
                <!-- Header -->
                <tr>
                    <td style="background:linear-gradient(135deg,#0f172a 0%,#1e293b 100%);padding:24px 28px;text-align:center;">
                        @if(!empty($brandLogoUrl))
                            <img src="{{ $brandLogoUrl }}" alt="{{ $brandName }}" style="max-height:42px;max-width:180px;object-fit:contain;margin-bottom:8px;">
                        @endif
                        <div style="font-size:20px;font-weight:700;color:#ffffff;letter-spacing:-0.02em;">{{ $brandName }}</div>
                    </td>
                </tr>

                <!-- Body -->
                <tr>
                    <td style="padding:32px 28px;">
                        @if(!empty($badgeText))
                            <div style="margin-bottom:14px;">
                                <span style="display:inline-block;padding:4px 12px;border-radius:999px;background-color:#eff6ff;color:#1d4ed8;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;">
                                    {{ $badgeText }}
                                </span>
                            </div>
                        @endif

                        <h1 style="margin:0 0 12px 0;font-size:22px;line-height:1.3;font-weight:700;color:#0f172a;">
                            {{ $heading }}
                        </h1>

                        <p style="margin:0 0 22px 0;font-size:15px;line-height:1.6;color:#475569;">
                            {{ $introLine }}
                        </p>

                        @if(!empty($details))
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-bottom:24px;border:1px solid #e2e8f0;border-radius:12px;background-color:#f8fafc;">
                                @foreach($details as $label => $value)
                                    <tr>
                                        <td style="padding:11px 16px;font-size:13px;font-weight:600;color:#64748b;border-bottom:{{ $loop->last ? 'none' : '1px solid #e2e8f0' }};width:42%;vertical-align:top;">
                                            {{ $label }}
                                        </td>
                                        <td style="padding:11px 16px;font-size:13px;font-weight:600;color:#0f172a;border-bottom:{{ $loop->last ? 'none' : '1px solid #e2e8f0' }};text-align:right;word-break:break-word;">
                                            {{ $value }}
                                        </td>
                                    </tr>
                                @endforeach
                            </table>
                        @endif

                        @if(!empty($actionText) && !empty($actionUrl))
                            <div style="text-align:center;margin:26px 0 22px 0;">
                                <a href="{{ $actionUrl }}" target="_blank" rel="noopener noreferrer"
                                   style="display:inline-block;padding:12px 28px;border-radius:10px;background-color:#2563eb;color:#ffffff;font-size:14px;font-weight:700;text-decoration:none;">
                                    {{ $actionText }}
                                </a>
                            </div>
                        @endif

                        @if(!empty($outroLine))
                            <p style="margin:18px 0 0 0;font-size:13px;line-height:1.6;color:#64748b;">
                                {{ $outroLine }}
                            </p>
                        @endif
                    </td>
                </tr>

                <!-- Footer -->
                <tr>
                    <td style="background-color:#f8fafc;border-top:1px solid #e2e8f0;padding:18px 28px;text-align:center;font-size:12px;color:#64748b;">
                        Sent automatically by <strong>{{ $brandName }}</strong>.
                        @if(!empty($supportEmail))
                            Need help? Contact <a href="mailto:{{ $supportEmail }}" style="color:#2563eb;text-decoration:none;">{{ $supportEmail }}</a>.
                        @endif
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
