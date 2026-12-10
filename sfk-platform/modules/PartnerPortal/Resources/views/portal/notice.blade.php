@extends('partner-portal::layout')

@php
    /** @var \Modules\PartnerPortal\Models\PartnerNotice|\Modules\Core\Models\PortalNotice $notice */
@endphp

@section('title', $notice->title)

@section('content')
    <div class="pp-page-head">
        <div class="pp-page-title">
            @include('partner-portal::portal.partials.crumbs', ['crumbs' => [['お知らせ', route('partner.notices')], [$notice->title, null]]])
            <h1>
                @if ($notice->is_important)<span class="pp-badge is-danger">重要</span>@endif
                {{ $notice->title }}
            </h1>
            <p class="pp-muted pp-num">{{ $notice->published_at->format('Y年n月j日') }}</p>
        </div>
    </div>

    <section class="pp-card">
        <div class="pp-card-body">
            @if ($html !== null)
                <div class="pp-rich">{!! $html !!}</div>
            @endif
        </div>
    </section>
@endsection
