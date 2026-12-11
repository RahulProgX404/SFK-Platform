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

            <form method="POST" action="{{ route('partner.login.store') }}" novalidate>
                @csrf
                <div class="pp-field">
                    <label for="email">メールアドレス</label>
                    <input class="pp-input" id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus
                           @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    @error('email')
                        <p class="pp-error" id="email-error" role="alert">{{ $message }}</p>
                    @enderror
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

            {{-- はじめてご利用の方 (PP-14) --}}
            <div class="pp-auth-first">
                <a href="{{ route('partner.signup') }}" class="pp-button is-secondary">はじめてご利用の方</a>
            </div>
        </section>
    </div>
@endsection
