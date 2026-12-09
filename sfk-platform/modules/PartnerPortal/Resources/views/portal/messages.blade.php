@extends('partner-portal::layout')

@php
    /** @var \Modules\PartnerPortal\Models\PartnerThread $thread */
    /** @var list<array<string, mixed>> $messages */
    $company = (string) config('partner-portal.company.name');
    $about = trim((string) request()->query('about', ''));
    $lastId = $messages === [] ? 0 : (int) end($messages)['id'];
@endphp

@section('title', 'メッセージ')

@section('content')
    <div class="pp-page-head">
        <div class="pp-page-title">
            @include('partner-portal::portal.partials.crumbs', ['crumbs' => [['メッセージ', null]]])
            <h1>メッセージ</h1>
        </div>
    </div>

    <section class="pp-card pp-chat" data-chat data-feed="{{ route('partner.messages.feed') }}" data-last-id="{{ $lastId }}" data-max-kb="{{ $maxKb }}">
        <header class="pp-chat-head">
            <span class="pp-brand-mark" aria-hidden="true">{{ mb_substr($company, 0, 2) }}</span>
            <span>
                <strong>{{ $company }}</strong>
                @if (filled(config('partner-portal.company.phone')))
                    <span class="pp-num">TEL {{ config('partner-portal.company.phone') }}</span>
                @endif
            </span>
        </header>

        <div class="pp-chat-log" data-chat-log aria-live="polite">
            @forelse ($messages as $message)
                <div @class(['pp-msg', 'is-mine' => $message['mine']]) data-message-id="{{ $message['id'] }}">
                    <p class="pp-msg-author">{{ $message['author'] }}</p>
                    @if (filled($message['body']))
                        <div class="pp-msg-bubble">{{ $message['body'] }}</div>
                    @endif
                    @if ($message['file'] !== null)
                        @if ($message['file']['image'])
                            <a href="{{ $message['file']['url'] }}" target="_blank" rel="noopener"><img class="pp-msg-image" src="{{ $message['file']['url'] }}" alt="{{ $message['file']['name'] }}" loading="lazy"></a>
                        @else
                            <a class="pp-msg-file" href="{{ $message['file']['url'] }}" target="_blank" rel="noopener">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m18.375 12.739-7.693 7.693a4.5 4.5 0 0 1-6.364-6.364l10.94-10.94A3 3 0 1 1 19.5 7.372L8.552 18.32m.009-.01-.01.01m5.699-9.941-7.81 7.81a1.5 1.5 0 0 0 2.112 2.13" /></svg>
                                <span>{{ $message['file']['name'] }} <small>{{ $message['file']['size'] }}</small></span>
                            </a>
                        @endif
                    @endif
                    <p class="pp-msg-meta">{{ $message['time'] }}</p>
                </div>
            @empty
                <p class="pp-empty" data-chat-empty>メッセージはまだありません。</p>
            @endforelse
        </div>

        <form class="pp-chat-form" method="POST" action="{{ route('partner.messages.store') }}" enctype="multipart/form-data" data-chat-form>
            @csrf
            <p class="pp-error" data-chat-error role="alert" @if (! $errors->any()) hidden @endif>{{ $errors->first() }}</p>
            <div class="pp-chat-file" data-chat-file hidden>
                <span></span>
                <button type="button">取り消す</button>
            </div>
            <div class="pp-chat-row">
                <label class="pp-attach" title="ファイルを添付">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m18.375 12.739-7.693 7.693a4.5 4.5 0 0 1-6.364-6.364l10.94-10.94A3 3 0 1 1 19.5 7.372L8.552 18.32m.009-.01-.01.01m5.699-9.941-7.81 7.81a1.5 1.5 0 0 0 2.112 2.13" /></svg>
                    <span class="pp-sr">ファイルを添付</span>
                    <input type="file" name="file" accept="{{ collect($extensions)->map(fn (string $e): string => '.'.$e)->implode(',') }}">
                </label>
                <textarea class="pp-textarea" name="body" rows="2" maxlength="5000" placeholder="メッセージを入力" aria-label="メッセージ">{{ old('body', $about !== '' ? '【'.mb_substr($about, 0, 60).'】について'."\n" : '') }}</textarea>
                <button type="submit" class="pp-button">送信</button>
            </div>
        </form>
    </section>
@endsection
