@extends('partner-portal::layout')

@php
    /** @var \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, \Modules\PartnerPortal\Application\NoticeEntry> $notices */
    /** @var int $unread */
@endphp

@section('title', 'お知らせ')

@section('content')
    <div class="pp-page-head">
        <div class="pp-page-title">
            @include('partner-portal::portal.partials.crumbs', ['crumbs' => [['お知らせ', null]]])
            <h1>お知らせ</h1>
        </div>
        @if ($unread > 0)
            <form method="POST" action="{{ route('partner.notices.read') }}" class="pp-actions">
                @csrf
                <button type="submit" class="pp-button is-secondary">すべて既読にする</button>
            </form>
        @endif
    </div>

    <section class="pp-card">
        @if ($notices->isEmpty())
            <p class="pp-empty">お知らせはありません。</p>
        @else
            <ul class="pp-list">
                @foreach ($notices as $notice)
                    <li>
                        <a href="{{ $notice->url() }}" @class(['pp-row', 'is-important' => $notice->isImportant, 'is-unread' => $notice->isUnread])>
                            <span class="pp-row-main">
                                <strong>@if ($notice->isImportant)【重要】@endif{{ $notice->title }}</strong>
                                @if ($notice->isUnread)<span class="pp-badge is-info">未読</span>@endif
                            </span>
                            <span class="pp-row-side">{{ $notice->publishedAt->format('Y/m/d') }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @include('partner-portal::portal.partials.pager', ['items' => $notices])
        @endif
    </section>
@endsection
