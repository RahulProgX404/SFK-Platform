@extends('partner-portal::layout')

{{-- はじめてご利用の方, step 1 (PP-14): what the 取引先 has in hand decides how it proves who it is. --}}

@section('title', 'はじめてご利用の方')

@section('content')
    <div class="pp-auth">
        <section class="pp-auth-card is-wide">
            @include('partner-portal::auth.brand')
            <h1>はじめてご利用の方</h1>
            @include('partner-portal::auth.steps', ['step' => 1])

            @error('signup')
                <div class="pp-alert is-warning" role="alert">{{ $message }}</div>
            @enderror

            <h2 class="pp-auth-question">お手元にあるものを選んでください</h2>
            <nav class="pp-choices" aria-label="確認の方法">
                <a href="{{ route('partner.signup.proof', 'invoice') }}" class="pp-choice">
                    <span class="pp-choice-icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" /></svg></span>
                    <span class="pp-choice-label">当社からの請求書</span>
                    <span class="pp-choice-go" aria-hidden="true">›</span>
                </a>
                <a href="{{ route('partner.signup.proof', 'code') }}" class="pp-choice">
                    <span class="pp-choice-icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 0 1 3 3m3 0a6 6 0 0 1-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1 1 21.75 8.25Z" /></svg></span>
                    <span class="pp-choice-label">初回ログインコードのご案内</span>
                    <span class="pp-choice-go" aria-hidden="true">›</span>
                </a>
                <a href="{{ route('partner.signup.proof', 'payment') }}" class="pp-choice">
                    <span class="pp-choice-icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z" /></svg></span>
                    <span class="pp-choice-label">当社からのお支払い（仕入先様）</span>
                    <span class="pp-choice-go" aria-hidden="true">›</span>
                </a>
            </nav>

            <p class="pp-auth-links"><a href="{{ route('partner.login') }}">ログイン画面に戻る</a></p>
        </section>
    </div>
@endsection
