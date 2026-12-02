{{--
    FreeDev Hub email layout: 600px centered container, table-based with inline styles (Gmail, Outlook,
    Apple Mail). The <style> block only adds mobile refinements; everything renders without it.
--}}
@props(['brand', 'title' => '', 'preheader' => null, 'lang' => 'en', 'footerNote' => null, 'preferencesUrl' => null])
<!DOCTYPE html>
<html lang="{{ $lang }}" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="format-detection" content="telephone=no, date=no, address=no, email=no, url=no">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $title }}</title>
    <!--[if mso]><xml><o:OfficeDocumentSettings><o:AllowPNG/><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml><![endif]-->
    <style>
        body { margin: 0; padding: 0; width: 100% !important; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table, td { border-collapse: collapse; mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
        img { border: 0; outline: none; text-decoration: none; -ms-interpolation-mode: bicubic; }
        a[x-apple-data-detectors] { color: inherit !important; text-decoration: none !important; }
        @media only screen and (max-width: 620px) {
            .fd-outer { padding: 16px 8px !important; }
            .fd-body { padding: 28px 22px !important; }
            .fd-heading { font-size: 21px !important; line-height: 28px !important; }
            .fd-btn, .fd-btn a { display: block !important; width: 100% !important; text-align: center !important; box-sizing: border-box; }
            .fd-card-label, .fd-card-value { display: block !important; width: auto !important; }
            .fd-card-label { padding-bottom: 0 !important; }
            .fd-card-value { padding-left: 18px !important; padding-top: 2px !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#f4f4f5;">
    @if ($preheader)
        <div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">{{ $preheader }}&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;</div>
    @endif
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f4f4f5" style="background-color:#f4f4f5;">
        <tr>
            <td align="center" class="fd-outer" style="padding:32px 12px;">
                <!--[if mso]><table role="presentation" width="600" align="center" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;margin:0 auto;">
                    <x-email.header :brand="$brand" />
                    <tr>
                        <td class="fd-body" bgcolor="#ffffff" style="background-color:#ffffff;border:1px solid #e4e4e7;border-radius:12px;padding:40px 44px;font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#3f3f46;">
                            {{ $slot }}
                        </td>
                    </tr>
                    <x-email.footer :brand="$brand" :note="$footerNote" :preferences-url="$preferencesUrl" />
                </table>
                <!--[if mso]></td></tr></table><![endif]-->
            </td>
        </tr>
    </table>
</body>
</html>
