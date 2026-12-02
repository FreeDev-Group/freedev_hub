{{-- Every transactional email: content blocks from App\Mail\Design\EmailContent in the shared layout. --}}
<x-email.layout :brand="$brand" :lang="$locale" :title="$email->subject" :preheader="$email->preheader" :footer-note="$email->footerNote" :preferences-url="$email->preferencesUrl">
    @if ($email->eyebrow)
        <p style="margin:0 0 8px;font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:12px;line-height:16px;font-weight:600;letter-spacing:0.06em;text-transform:uppercase;color:#2563eb;">{{ $email->eyebrow }}</p>
    @endif
    @if ($email->heading)
        <h1 class="fd-heading" style="margin:0 0 20px;font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:24px;line-height:32px;font-weight:700;letter-spacing:-0.02em;color:#18181b;">{{ $email->heading }}</h1>
    @endif

    @foreach ($email->blocks as $block)
        @switch($block['type'])
            @case('text')
                <x-email.text :text="$block['text']" />
                @break
            @case('button')
                <x-email.button :url="$block['url']" :label="$block['label']" />
                @break
            @case('card')
                <x-email.card :rows="$block['rows']" :title="$block['title']" />
                @break
            @case('status')
                <x-email.status :label="$block['label']" :tone="$block['tone']" />
                @break
            @case('notice')
                <x-email.notice :text="$block['text']" :kind="$block['kind']" />
                @break
            @case('fallback')
                <p style="margin:20px 0 0;padding-top:16px;border-top:1px solid #f4f4f5;font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:12px;line-height:18px;color:#71717a;">
                    {{ __('If the button does not work, copy this link into your browser:') }}<br>
                    <a href="{{ $block['url'] }}" target="_blank" rel="noopener" style="color:#2563eb;word-break:break-all;">{{ $block['url'] }}</a>
                </p>
                @break
        @endswitch
    @endforeach
</x-email.layout>
