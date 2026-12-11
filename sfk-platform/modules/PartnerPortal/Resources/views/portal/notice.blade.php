@extends('partner-portal::layout')

{{-- A お知らせ, opened from ホーム or the お知らせ list (PP-13: large type, the way back as buttons). --}}

@php
    /** @var \Modules\PartnerPortal\Models\PartnerNotice|\Modules\Core\Models\PortalNotice $notice */
@endphp

@section('title', $notice->title)

@section('content')
    <div class="pp-notice">
        <div class="pp-page-head">
            <div class="pp-page-title">
                @include('partner-portal::portal.partials.crumbs', ['crumbs' => [['お知らせ', route('partner.notices')], [$notice->title, null]]])
                <p class="pp-notice-date pp-num">{{ $notice->published_at->format('Y年n月j日') }}</p>
                <h1>
                    @if ($notice->is_important)<span class="pp-badge is-danger">重要</span>@endif
                    {{ $notice->title }}
                </h1>
            </div>
        </div>

        <section class="pp-card">
            <div class="pp-card-body">
                @if ($html !== null)
                    <div class="pp-rich">{!! $html !!}</div>
                @endif
            </div>
        </section>

        <div class="pp-notice-back">
            <a href="{{ route('partner.home') }}" class="pp-button is-large">ホームに戻る</a>
            <a href="{{ route('partner.notices') }}" class="pp-button is-secondary is-large">お知らせの一覧を見る</a>
        </div>
    </div>
@endsection
