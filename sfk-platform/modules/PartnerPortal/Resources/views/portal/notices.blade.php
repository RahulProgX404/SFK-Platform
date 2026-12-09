@extends('partner-portal::layout')

@php
    /** @var \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, \Modules\PartnerPortal\Models\PartnerNotice> $notices */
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
                        <a href="{{ route('partner.notices.show', $notice) }}" @class(['pp-row', 'is-important' => $notice->is_important])>
                            <span class="pp-row-main">
                                <strong>@if ($notice->is_important)【重要】@endif{{ $notice->title }}</strong>
                            </span>
                            <span class="pp-row-side">{{ $notice->published_at->format('Y/m/d') }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @include('partner-portal::portal.partials.pager', ['items' => $notices])
        @endif
    </section>
@endsection
