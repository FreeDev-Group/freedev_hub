{{-- Branded header: logo (absolute URL) and the application name as live text, so nothing is lost when
     images are blocked; the logo is therefore decorative (empty alt). --}}
@props(['brand'])
<tr>
    <td style="padding:0 4px 20px;">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0">
            <tr>
                <td style="vertical-align:middle;padding-right:10px;">
                    <a href="{{ $brand['url'] }}" target="_blank" rel="noopener" style="text-decoration:none;">
                        <img src="{{ $brand['logo'] }}" width="32" height="32" alt="" style="display:block;width:32px;height:32px;border:0;border-radius:6px;">
                    </a>
                </td>
                <td style="vertical-align:middle;font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:16px;line-height:20px;font-weight:600;color:#18181b;letter-spacing:-0.01em;">
                    <a href="{{ $brand['url'] }}" target="_blank" rel="noopener" style="color:#18181b;text-decoration:none;">{{ $brand['name'] }}</a>
                </td>
            </tr>
        </table>
    </td>
</tr>
