{{-- Primary call to action: VML rounded rectangle for Outlook (Windows), styled link elsewhere. --}}
@props(['url', 'label'])
@php($vmlWidth = max(200, min(520, mb_strlen($label) * 9 + 56)))
<table role="presentation" cellpadding="0" cellspacing="0" border="0" class="fd-btn" style="margin:8px 0 28px;">
    <tr>
        <td align="center" bgcolor="#2563eb" style="border-radius:8px;background-color:#2563eb;">
            <!--[if mso]>
            <v:roundrect href="{{ $url }}" style="height:46px;v-text-anchor:middle;width:{{ $vmlWidth }}px;" arcsize="18%" stroke="f" fillcolor="#2563eb">
                <w:anchorlock/>
                <center style="color:#ffffff;font-family:'Segoe UI',Arial,sans-serif;font-size:15px;font-weight:600;">{{ $label }}</center>
            </v:roundrect>
            <![endif]-->
            <!--[if !mso]><!-->
            <a href="{{ $url }}" target="_blank" rel="noopener" style="display:inline-block;padding:13px 26px;font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:20px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:8px;background-color:#2563eb;mso-hide:all;">{{ $label }}</a>
            <!--<![endif]-->
        </td>
    </tr>
</table>
