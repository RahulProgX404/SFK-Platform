@extends('partner-portal::layout')

{{-- 新規登録, step 3 (PP-14): the 確認番号 from the e-mail and the password; then the portal opens. --}}

@section('title', 'パスワードの設定')

@section('content')
    <div class="pp-auth">
        <section class="pp-auth-card is-wide">
            @include('partner-portal::auth.brand')
            <h1>パスワードの設定</h1>
            @include('partner-portal::auth.steps', ['step' => 3])

            @if (session('status'))
                <div class="pp-alert is-success" role="status">{{ session('status') }}</div>
            @endif
            <p class="pp-auth-partner">{{ $partner }} 様</p>
            <p class="pp-auth-sent"><strong>{{ $email }}</strong> に確認番号を送りました。</p>
            <form method="POST" action="{{ route('partner.signup.resend') }}" class="pp-auth-resend">
                @csrf
                <button type="submit" class="pp-link-button">確認番号をもう一度送る</button>
            </form>

            <form method="POST" action="{{ route('partner.signup.confirm.store') }}" novalidate class="pp-auth-form">
                @csrf
                <div class="pp-field">
                    <label for="code">確認番号（6桁）</label>
                    <input class="pp-input pp-code-input" id="code" name="code" maxlength="16" required autofocus inputmode="numeric" autocomplete="one-time-code"
                           @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                    @error('code')<p class="pp-error" id="code-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="pp-field">
                    <label for="password">パスワード</label>
                    <input class="pp-input" id="password" name="password" type="password" required autocomplete="new-password">
                    @error('password')<p class="pp-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="pp-field">
                    <label for="password_confirmation">パスワード（確認）</label>
                    <input class="pp-input" id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">
                </div>
                <button type="submit" class="pp-button">登録して利用をはじめる</button>
            </form>

            <div class="pp-auth-links pp-auth-row">
                <a href="{{ route('partner.signup') }}">会社を変更する</a>
                <a href="{{ route('partner.signup.email') }}">メールアドレスを変更する</a>
            </div>
        </section>
    </div>
@endsection
