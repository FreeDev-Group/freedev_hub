{{-- Body paragraph (line breaks kept, content escaped). --}}
@props(['text'])
<p style="margin:0 0 16px;font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:24px;color:#3f3f46;">{!! nl2br(e($text)) !!}</p>
