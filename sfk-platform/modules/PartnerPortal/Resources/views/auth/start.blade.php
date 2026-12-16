@extends('partner-portal::layout')

{{-- 新規登録, step 1 (PP-14): 取引先コード, the 請求書番号 of one of its 請求書 since January 2026 and its 今回御買上額(税抜). --}}

@section('title', '請求書で確認')

@section('content')
    <div class="pp-auth">
        <section class="pp-auth-card is-wide">
            @include('partner-portal::auth.brand')
            <h1>請求書で確認</h1>
            @include('partner-portal::auth.steps', ['step' => 1])

            @error('signup')
                <div class="pp-alert is-warning" role="alert">{{ $message }}</div>
            @enderror
            @error('partner_code')
                <div class="pp-alert is-danger" role="alert">{{ $message }}</div>
            @enderror

            <form method="POST" action="{{ route('partner.signup.proof') }}" novalidate class="pp-auth-form">
                @csrf
                <div class="pp-field">
                    <label for="partner_code">取引先コード</label>
                    <input class="pp-input" id="partner_code" name="partner_code" value="{{ old('partner_code') }}" maxlength="64" required autofocus autocomplete="off" placeholder="例：C001">
                </div>
                <div class="pp-field">
                    <label for="number">請求書番号</label>
                    <input class="pp-input" id="number" name="number" value="{{ old('number') }}" maxlength="64" required autocomplete="off">
                    @error('number')<p class="pp-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="pp-field">
                    <label for="amount">今回御買上額（税抜）</label>
                    <input class="pp-input" id="amount" name="amount" value="{{ old('amount') }}" maxlength="32" required inputmode="numeric" autocomplete="off" placeholder="例：125140">
                    @error('amount')<p class="pp-error" role="alert">{{ $message }}</p>@enderror
                </div>

                <button type="submit" class="pp-button">次へ</button>
            </form>

            <p class="pp-auth-links"><a href="{{ route('partner.login') }}">ログイン画面に戻る</a></p>
        </section>
    </div>
@endsection
