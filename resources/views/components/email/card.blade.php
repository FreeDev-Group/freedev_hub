{{-- Information card: label/value rows on a subtle surface. --}}
@props(['rows' => [], 'title' => null])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#fafafa" style="width:100%;margin:4px 0 24px;background-color:#fafafa;border:1px solid #e4e4e7;border-radius:10px;">
    @if ($title)
        <tr>
            <td colspan="2" style="padding:14px 18px 4px;font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:12px;line-height:16px;font-weight:600;letter-spacing:0.04em;text-transform:uppercase;color:#71717a;">{{ $title }}</td>
        </tr>
    @endif
    @foreach ($rows as $label => $value)
        <tr>
            <td class="fd-card-label" width="38%" valign="top" style="padding:{{ $loop->first && ! $title ? '14px' : '7px' }} 12px {{ $loop->last ? '14px' : '7px' }} 18px;font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:13px;line-height:20px;color:#71717a;">{{ $label }}</td>
            <td class="fd-card-value" valign="top" style="padding:{{ $loop->first && ! $title ? '14px' : '7px' }} 18px {{ $loop->last ? '14px' : '7px' }} 0;font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:14px;line-height:20px;font-weight:500;color:#18181b;word-break:break-word;">{!! nl2br(e($value)) !!}</td>
        </tr>
    @endforeach
</table>
