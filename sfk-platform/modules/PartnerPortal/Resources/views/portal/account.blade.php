@extends('partner-portal::layout')

@php
    /** @var \Modules\PartnerPortal\Models\PartnerAccount $account */
@endphp

@section('title', 'アカウント設定')

@section('content')
    <div class="pp-page-head">
        <div class="pp-page-title">
            @include('partner-portal::portal.partials.crumbs', ['crumbs' => [['アカウント設定', null]]])
            <h1>アカウント設定</h1>
        </div>
    </div>

    <div class="pp-grid is-2">
        <section class="pp-card">
            <header class="pp-card-head"><h2>基本情報</h2></header>
            <form class="pp-card-body" method="POST" action="{{ route('partner.account.update') }}">
                @csrf
                @method('PUT')
                <div class="pp-field">
                    <span class="pp-label">会社名</span>
                    <span>{{ $portalPartner->name }}</span>
                </div>
                <div class="pp-field">
                    <span class="pp-label">メールアドレス</span>
                    <span>{{ $account->email }}</span>
                </div>
                <div class="pp-field">
                    <label for="name">氏名</label>
                    <input class="pp-input" id="name" name="name" value="{{ old('name', $account->name) }}" maxlength="64" required autocomplete="name">
                    @error('name')
                        <p class="pp-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div class="pp-field">
                    <label class="pp-check"><input type="checkbox" name="email_notifications" value="1" @checked(old('email_notifications', $account->email_notifications))> 通知をメールでも受け取る</label>
                </div>
                <button type="submit" class="pp-button">保存</button>
            </form>
        </section>

        <section class="pp-card">
            <header class="pp-card-head"><h2>パスワードの変更</h2></header>
            <form class="pp-card-body" method="POST" action="{{ route('partner.account.password') }}">
                @csrf
                @method('PUT')
                <input type="email" name="email" value="{{ $account->email }}" autocomplete="username" hidden>
                <div class="pp-field">
                    <label for="current_password">現在のパスワード</label>
                    <input class="pp-input" id="current_password" name="current_password" type="password" autocomplete="current-password" required>
                    @error('current_password', 'password')
                        <p class="pp-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div class="pp-field">
                    <label for="password">新しいパスワード</label>
                    <input class="pp-input" id="password" name="password" type="password" autocomplete="new-password" required>
                    @error('password', 'password')
                        <p class="pp-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div class="pp-field">
                    <label for="password_confirmation">新しいパスワード（確認）</label>
                    <input class="pp-input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                </div>
                <button type="submit" class="pp-button">変更する</button>
            </form>
        </section>
    </div>
@endsection
