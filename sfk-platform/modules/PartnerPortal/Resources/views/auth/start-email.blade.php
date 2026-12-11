@extends('partner-portal::layout')

{{-- はじめてご利用の方, step 2 (PP-14): the company it registers as, and the e-mail address the 確認番号 goes to. --}}

@section('title', 'メールアドレスの登録')

@section('content')
    <div class="pp-auth">
        <section class="pp-auth-card is-wide">
            @include('partner-portal::auth.brand')
            <h1>メールアドレスの登録</h1>
            @include('partner-portal::auth.steps', ['step' => 2])

            <p class="pp-auth-partner">{{ $partner }} 様</p>

            <form method="POST" action="{{ route('partner.signup.email.send') }}" novalidate class="pp-auth-form">
                @csrf
                <div class="pp-field">
                    <label for="email">メールアドレス</label>
                    <input class="pp-input" id="email" name="email" type="email" value="{{ old('email', $email) }}" maxlength="191" required autofocus autocomplete="email"
                           @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    @error('email')<p class="pp-error" id="email-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="pp-button">確認番号を送る</button>
            </form>

            <p class="pp-auth-links"><a href="{{ route('partner.signup') }}">最初からやり直す</a></p>
        </section>
    </div>
@endsection
