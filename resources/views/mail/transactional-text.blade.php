{{-- Plain-text alternative of mail.transactional (no HTML escaping: text/plain part). --}}
{!! $brand['name'] !!}

@if ($email->eyebrow)
{!! mb_strtoupper($email->eyebrow) !!}
@endif
@if ($email->heading)
{!! $email->heading !!}
{!! str_repeat('=', min(60, mb_strlen($email->heading))) !!}

@endif
@foreach ($email->blocks as $block)
@switch($block['type'])
@case('text')
{!! $block['text'] !!}

@break
@case('button')
{!! $block['label'] !!}:
{!! $block['url'] !!}

@break
@case('card')
@if ($block['title'])
{!! $block['title'] !!}
@endif
@foreach ($block['rows'] as $label => $value)
- {!! $label !!}: {!! $value !!}
@endforeach

@break
@case('status')
[{!! $block['label'] !!}]

@break
@case('fallback')
{!! __('If the button does not work, copy this link into your browser:') !!}
{!! $block['url'] !!}

@break
@case('notice')
{!! match ($block['kind']) { 'security' => __('Security'), 'expiry' => __('Expiration'), default => __('Note') } !!}: {!! $block['text'] !!}

@break
@endswitch
@endforeach
--
@if ($email->footerNote)
{!! $email->footerNote !!}
@endif
@if ($email->preferencesUrl)
{!! __('Manage email notifications') !!}: {!! $email->preferencesUrl !!}
@endif
{!! __('This is an automated message from :app. Please do not reply.', ['app' => $brand['name']]) !!}
{!! $brand['url'] !!} · {!! $brand['website'] !!}
