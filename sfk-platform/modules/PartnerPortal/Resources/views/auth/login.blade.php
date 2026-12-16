@extends('partner-portal::layout')

@section('title', 'ログイン')

@section('content')
    <div class="pp-auth">
        <section class="pp-auth-card">
            @include('partner-portal::auth.brand')
            <h1>ログイン</h1>

            @if (session('status'))
                <div class="pp-alert is-success" role="status">{{ session('status') }}</div>
            @endif

            {{-- 5 wrong passwords in a row: no sign-in until the company unlocks the account (user 2026-12-15) --}}
            @php($locked = $errors->first('email') === \Modules\PartnerPortal\Http\Controllers\PortalAuthController::lockedMessage())
            @if ($locked)
                <div class="pp-alert is-danger pp-auth-locked" role="alert">
                    <p>{{ $errors->first('email') }}</p>
                    @if (filled(config('partner-portal.company.phone')))
                        <p class="pp-auth-locked-contact">{{ config('partner-portal.company.name') }}　TEL <a href="tel:{{ preg_replace('/[^0-9+]/', '', (string) config('partner-portal.company.phone')) }}" class="pp-num">{{ config('partner-portal.company.phone') }}</a></p>
                    @endif
                </div>
            @endif

            <form method="POST" action="{{ route('partner.login.store') }}" novalidate>
                @csrf
                <div class="pp-field">
                    <label for="email">メールアドレス</label>
                    <input class="pp-input" id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus
                           @if ($errors->has('email') && ! $locked) aria-invalid="true" aria-describedby="email-error" @endif>
                    @if ($errors->has('email') && ! $locked)
                        <p class="pp-error" id="email-error" role="alert">{{ $errors->first('email') }}</p>
                    @endif
                </div>
                <div class="pp-field">
                    <label for="password">パスワード</label>
                    <input class="pp-input" id="password" name="password" type="password" autocomplete="current-password" required>
                    @error('password')
                        <p class="pp-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div class="pp-field">
                    <label class="pp-check"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> ログインしたままにする</label>
                </div>
                <button type="submit" class="pp-button">ログイン</button>
            </form>

            <p class="pp-auth-links">パスワードを忘れた場合は、担当者にお問い合わせください。</p>

            {{-- 新規登録 (PP-14, button renamed from はじめてご利用の方 2026-12-12) --}}
            <div class="pp-auth-first">
                <a href="{{ route('partner.signup') }}" class="pp-button is-secondary">新規登録</a>
            </div>
        </section>
    </div>
@endsection
