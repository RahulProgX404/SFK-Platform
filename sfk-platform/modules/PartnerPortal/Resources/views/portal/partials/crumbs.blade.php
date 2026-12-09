{{-- Breadcrumb of a portal page: ホーム › … ($crumbs: list of [label, url|null]). --}}
<div class="pp-crumbs">
    <a href="{{ route('partner.home') }}">ホーム</a>
    @foreach ($crumbs as [$label, $url])
        <span>@if ($url !== null)<a href="{{ $url }}">{{ $label }}</a>@else{{ $label }}@endif</span>
    @endforeach
</div>
