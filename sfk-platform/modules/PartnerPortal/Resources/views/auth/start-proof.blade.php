@extends('partner-portal::layout')

{{-- はじめてご利用の方, step 1 (PP-14): 取引先コード and the document's figures (or the 初回ログインコード). --}}

@php
    /** @var \Modules\PartnerPortal\Domain\RegistrationMethod $method */
    $title = match ($method) {
        \Modules\PartnerPortal\Domain\RegistrationMethod::Invoice => '請求書で確認',
        \Modules\PartnerPortal\Domain\RegistrationMethod::Payment => 'お支払いで確認',
        \Modules\PartnerPortal\Domain\RegistrationMethod::Code => '初回ログインコードで確認',
    };
@endphp

@section('title', $title)

@section('content')
    <div class="pp-auth">
        <section class="pp-auth-card is-wide">
            @include('partner-portal::auth.brand')
            <h1>{{ $title }}</h1>
            @include('partner-portal::auth.steps', ['step' => 1])

            @error('partner_code')
                <div class="pp-alert is-danger" role="alert">{{ $message }}</div>
            @enderror

            <form method="POST" action="{{ route('partner.signup.proof.store', $method->value) }}" novalidate class="pp-auth-form">
                @csrf
                <div class="pp-field">
                    <label for="partner_code">取引先コード</label>
                    <input class="pp-input" id="partner_code" name="partner_code" value="{{ old('partner_code') }}" maxlength="64" required autofocus autocomplete="off" placeholder="例：C001">
                </div>

                @if ($method === \Modules\PartnerPortal\Domain\RegistrationMethod::Invoice)
                    <div class="pp-field">
                        <label for="number">請求書番号</label>
                        <input class="pp-input" id="number" name="number" value="{{ old('number') }}" maxlength="64" required autocomplete="off">
                        @error('number')<p class="pp-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <div class="pp-field">
                        <label for="amount">今回御請求額（円）</label>
                        <input class="pp-input" id="amount" name="amount" value="{{ old('amount') }}" maxlength="32" required inputmode="numeric" autocomplete="off" placeholder="例：137654">
                        @error('amount')<p class="pp-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                @elseif ($method === \Modules\PartnerPortal\Domain\RegistrationMethod::Payment)
                    <div class="pp-field">
                        <label for="paid_on">お支払日</label>
                        <input class="pp-input" id="paid_on" name="paid_on" type="date" value="{{ old('paid_on') }}" required>
                        @error('paid_on')<p class="pp-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <div class="pp-field">
                        <label for="amount">お支払額（円）</label>
                        <input class="pp-input" id="amount" name="amount" value="{{ old('amount') }}" maxlength="32" required inputmode="numeric" autocomplete="off" placeholder="例：137654">
                        @error('amount')<p class="pp-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                @else
                    <div class="pp-field">
                        <label for="signup_code">初回ログインコード</label>
                        <input class="pp-input pp-code-input" id="signup_code" name="signup_code" maxlength="32" required autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="例：K7QM-3XTP-9WRA">
                        @error('signup_code')<p class="pp-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endif

                <button type="submit" class="pp-button">次へ</button>
            </form>

            <p class="pp-auth-links"><a href="{{ route('partner.signup') }}">戻る</a></p>
        </section>
    </div>
@endsection
