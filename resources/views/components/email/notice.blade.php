{{-- Security, expiration or informational notice: labelled, with a colored rule. --}}
@props(['text', 'kind' => 'info'])
@php
    [$label, $rule] = match ($kind) {
    'security' => [__('Security'), '#18181b'],
    'expiry' => [__('Expiration'), '#d97706'],
    default => [__('Note'), '#2563eb'],
};
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin:0 0 16px;">
    <tr>
        <td width="3" bgcolor="{{ $rule }}" style="width:3px;background-color:{{ $rule }};border-radius:2px;font-size:0;line-height:0;">&nbsp;</td>
        <td style="padding:2px 0 2px 14px;font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:13px;line-height:20px;color:#52525b;">
            <strong style="color:#18181b;">{{ $label }}</strong>&nbsp;·&nbsp;{{ $text }}
        </td>
    </tr>
</table>
