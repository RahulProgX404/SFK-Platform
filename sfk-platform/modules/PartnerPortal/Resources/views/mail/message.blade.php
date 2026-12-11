{{-- E-mail of the 取引先ポータル (copies of 通知). --}}
<x-mail::message>
{{ $partner }} 様

**{{ $title }}**

@if (filled($body))
{!! nl2br(e($body)) !!}
@endif

@if (filled($url))
<x-mail::button :url="$url">
{{ $openLabel }}
</x-mail::button>

<span class="break-all">[{{ $url }}]({{ $url }})</span>
@endif

@if (filled($settingsUrl ?? null))
<small>メール通知は[アカウント設定]({{ $settingsUrl }})で停止できます。</small>
@endif

{{ $company }}
</x-mail::message>
