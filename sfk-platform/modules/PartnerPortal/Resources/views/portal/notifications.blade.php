@extends('partner-portal::layout')

@php
    /** @var \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, \Modules\PartnerPortal\Models\PartnerNotification> $notifications */
@endphp

@section('title', '通知')

@section('content')
    <div class="pp-page-head">
        <div class="pp-page-title">
            @include('partner-portal::portal.partials.crumbs', ['crumbs' => [['通知', null]]])
            <h1>通知</h1>
        </div>
        @if ($notifications->contains(fn ($n) => $n->read_at === null))
            <form method="POST" action="{{ route('partner.notifications.read') }}" class="pp-actions">
                @csrf
                <button type="submit" class="pp-button is-secondary">すべて既読にする</button>
            </form>
        @endif
    </div>

    <section class="pp-card">
        @if ($notifications->isEmpty())
            <p class="pp-empty">通知はありません。</p>
        @else
            <ul class="pp-list">
                @foreach ($notifications as $notification)
                    <li>
                        <a href="{{ route('partner.notifications.open', $notification->id) }}" @class(['pp-row', 'is-unread' => $notification->read_at === null])>
                            <span class="pp-row-main">
                                <strong>{{ $notification->title }}</strong>
                                @if (filled($notification->body))
                                    <span>{{ $notification->body }}</span>
                                @endif
                            </span>
                            <span class="pp-row-side">
                                <span class="pp-badge">{{ $notification->kind->label() }}</span><br>
                                {{ $notification->created_at->format('Y/m/d H:i') }}
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @include('partner-portal::portal.partials.pager', ['items' => $notifications])
        @endif
    </section>
@endsection
