{{-- Consistent footer: why the email was sent, preferences link when relevant, platform links. --}}
@props(['brand', 'note' => null, 'preferencesUrl' => null])
<tr>
    <td align="center" style="padding:24px 24px 0;font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:12px;line-height:18px;color:#71717a;text-align:center;">
        @if ($note)
            <p style="margin:0 0 8px;">{{ $note }}</p>
        @endif
        @if ($preferencesUrl)
            <p style="margin:0 0 8px;"><a href="{{ $preferencesUrl }}" target="_blank" rel="noopener" style="color:#52525b;text-decoration:underline;">{{ __('Manage email notifications') }}</a></p>
        @endif
        <p style="margin:0 0 4px;">{{ __('This is an automated message from :app. Please do not reply.', ['app' => $brand['name']]) }}</p>
        <p style="margin:0;">
            <a href="{{ $brand['url'] }}" target="_blank" rel="noopener" style="color:#52525b;text-decoration:none;font-weight:600;">{{ $brand['name'] }}</a>
            <span style="color:#d4d4d8;">&nbsp;·&nbsp;</span>
            <a href="{{ $brand['website'] }}" target="_blank" rel="noopener" style="color:#52525b;text-decoration:none;">freedev.dev</a>
        </p>
    </td>
</tr>
