@extends('partner-portal::layout')

@php
    /** @var \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, \Modules\PartnerPortal\Application\NoticeEntry> $notices */
@endphp

@section('title', 'お知らせ')

@section('content')
    <div class="pp-page-head">
        <div class="pp-page-title">
            @include('partner-portal::portal.partials.crumbs', ['crumbs' => [['お知らせ', null]]])
            <h1>お知らせ</h1>
        </div>
    </div>

    <section class="pp-card">
        @if ($notices->isEmpty())
            <p class="pp-empty">お知らせはありません。</p>
        @else
            <ul class="pp-list">
                @foreach ($notices as $notice)
                    <li>
                        <a href="{{ $notice->url() }}" @class(['pp-row', 'is-important' => $notice->isImportant])>
                            <span class="pp-row-main">
                                <strong>@if ($notice->isImportant)【重要】@endif{{ $notice->title }}</strong>
                                @if ($notice->isNew)<span class="pp-badge is-info">新着</span>@endif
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
