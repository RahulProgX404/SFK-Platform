@extends('partner-portal::layout')

@section('title', 'パスワードの変更')

@section('content')
    <div class="pp-auth">
        <section class="pp-auth-card">
            @include('partner-portal::auth.brand')
            <h1>パスワードの変更</h1>
            <p class="pp-muted">{{ $account->partner?->name }} 様（{{ $account->email }}）</p>

            <form method="POST" action="{{ route('partner.password.change.update') }}" novalidate>
                @csrf
                @method('PUT')
                <div class="pp-field">
                    <label for="password">新しいパスワード</label>
                    <input class="pp-input" id="password" name="password" type="password" autocomplete="new-password" required autofocus>
                    @error('password')
                        <p class="pp-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div class="pp-field">
                    <label for="password_confirmation">新しいパスワード（確認）</label>
                    <input class="pp-input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                </div>
                <button type="submit" class="pp-button">変更して利用を開始</button>
            </form>

            <form method="POST" action="{{ route('partner.logout') }}" class="pp-auth-links">
                @csrf
                <button type="submit" class="pp-link-button">ログアウト</button>
            </form>
        </section>
    </div>
@endsection
