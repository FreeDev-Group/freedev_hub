{{-- Status indicator: colored pill with a text label (color is never the only signal). --}}
@props(['label', 'tone' => 'info'])
@php
    [$fg, $bg, $border] = match ($tone) {
    'success' => ['#047857', '#ecfdf5', '#a7f3d0'],
    'warning' => ['#b45309', '#fffbeb', '#fde68a'],
    'danger' => ['#b91c1c', '#fef2f2', '#fecaca'],
    'neutral' => ['#3f3f46', '#f4f4f5', '#e4e4e7'],
    default => ['#1d4ed8', '#eff6ff', '#bfdbfe'],
};
@endphp
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;">
    <tr>
        <td bgcolor="{{ $bg }}" style="background-color:{{ $bg }};border:1px solid {{ $border }};border-radius:999px;padding:4px 12px;font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:13px;line-height:18px;font-weight:600;color:{{ $fg }};">
            <span style="color:{{ $fg }};">&#9679;</span>&nbsp;{{ $label }}
        </td>
    </tr>
</table>
