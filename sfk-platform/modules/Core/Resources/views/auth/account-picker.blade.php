{{--
    The employee login in two steps (login.md 2026-12-03; simplified the same day: "a very normal user can login in just a
    sec"), on the login page and in アカウントの切り替え:

    1. アカウントを選択 — big name buttons: first the accounts this browser used (its own history,
       core::auth.account-history-script, best first: remembered, then recent / frequent), then 他のアカウント (search by
       氏名, ふりがな / フリガナ, romaji, 社員番号 / 作業員コード or ログインID — GET /login/accounts, Core LoginDirectory:
       debounced, the older request cancelled, 30 at a time). Without a history the search box opens at once, but no
       name is shown — nor asked from the server — until something is typed (user 2026-12-10: a browser that never
       signed in does not see the list of users).
    2. パスワード — the chosen person, the password field (focused) and one big ログイン button; 別のアカウント goes back.
       A browser that remembered exactly one account opens here directly.

    The form is a plain one the browser's password manager knows: ログインID (autocomplete="username", filled by the
    choice and read-only — user 2026-12-18: not changed on the login screen) and パスワード (current-password). It sends nothing
    else of the selector; 「この端末に記憶する」 is kept by the browser only. Without script the form alone is shown and the
    ログインID is typed. Data from the server is put into the page as text (textContent), never as HTML. Statements end
    with ";" (Blade).
--}}
@php
    // included with: action (form URL), current (ログインID of the signed-in user, left out of the list), currentName
    // (shown under the heading), heading, submit (label), embedded (inside the アカウントの切り替え dialog), cancel,
    // kept (ログインIDs this device keeps signed in: アカウントの切り替え switches to them with one tap, DeviceAccounts)
    $current ??= '';
    $currentName ??= '';
    $heading ??= 'アカウントを選択';
    $submit ??= 'ログイン';
    $embedded ??= false;
    $cancel ??= false;
    $kept ??= [];
    $oldLogin = (string) old('login', '');
    $loginError = $errors->first('login');
    $passwordError = $errors->first('password');
@endphp

<div class="sfk-acct" data-sfk-account-picker data-step="{{ $oldLogin !== '' ? 'password' : 'pick' }}"
     data-endpoint="{{ route('login.accounts') }}" data-current="{{ $current }}" data-old="{{ $oldLogin }}" data-kept="{{ implode(',', $kept) }}">
    {{-- 1. アカウントを選択 --}}
    <section class="sfk-acct-pick" data-role="pick" aria-labelledby="sfk-acct-pick-title">
        <h2 class="sfk-acct-title" id="sfk-acct-pick-title">{{ $heading }}</h2>
        @if ($currentName !== '')
            <p class="sfk-acct-current">現在のアカウント：{{ $currentName }}</p>
        @endif

        <div class="sfk-acct-tiles" data-role="tiles" aria-live="polite"></div>
        <button type="button" class="sfk-acct-other" data-role="other" hidden>他のアカウント</button>

        <div class="sfk-acct-browse" data-role="browse">
            <div class="sfk-acct-search">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.452 4.391l3.328 3.329a.75.75 0 1 1-1.06 1.06l-3.329-3.328A7 7 0 0 1 2 9Z" clip-rule="evenodd" /></svg>
                <input class="kt-input" type="search" data-role="search" placeholder="名前・ふりがな・IDで検索" aria-label="アカウントを検索"
                       autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="search" maxlength="64">
            </div>
            <div class="sfk-acct-list" data-role="list" aria-live="polite" aria-busy="true" style="margin-top: 10px">
                <div class="sfk-acct-status">読み込み中…</div>
            </div>
            <div class="sfk-acct-links" style="margin-top: 6px">
                <button type="button" class="sfk-acct-link" data-role="more" hidden>さらに表示</button>
            </div>
        </div>

        <div class="sfk-acct-links">
            <button type="button" class="sfk-acct-link is-quiet" data-role="clear" hidden>この端末の履歴を消去</button>
            @if ($cancel)
                <button type="button" class="sfk-acct-link is-quiet" data-role="cancel">キャンセル</button>
            @endif
        </div>
    </section>

    {{-- 2. パスワード --}}
    <form method="POST" action="{{ $action }}" class="sfk-acct-form" data-role="form" novalidate>
        @csrf
        @if ($embedded)
            <input type="hidden" name="embed" value="1">
        @endif

        <button type="button" class="sfk-acct-back" data-role="back" hidden>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M11.78 5.22a.75.75 0 0 1 0 1.06L8.06 10l3.72 3.72a.75.75 0 1 1-1.06 1.06l-4.25-4.25a.75.75 0 0 1 0-1.06l4.25-4.25a.75.75 0 0 1 1.06 0Z" clip-rule="evenodd" /></svg>
            別のアカウント
        </button>

        <div class="sfk-acct-who" data-role="who">
            <span class="sfk-acct-avatar" data-role="card-avatar" aria-hidden="true">?</span>
            <span class="sfk-acct-name" data-role="card-name"></span>
            {{-- the user name of the password manager: the chosen account's ログインID --}}
            <label class="sfk-acct-id">
                ログインID
                <input id="sfk-login-id" name="login" type="text" data-role="login" value="{{ $oldLogin }}"
                       autocomplete="username" autocapitalize="off" spellcheck="false" maxlength="64" required
                       @if ($loginError) aria-invalid="true" aria-describedby="sfk-login-error" @endif>
            </label>
        </div>

        <p class="kt-error" id="sfk-login-error" data-role="login-error" role="alert" @if (! $loginError) hidden @endif>{{ $loginError }}</p>

        <div class="sfk-acct-nojs">
            <label for="sfk-login-password" class="sfk-acct-password-label">パスワード</label>
        </div>
        <div class="sfk-acct-password">
            <input class="kt-input" id="sfk-login-password" name="password" type="password" data-role="password"
                   placeholder="パスワード" aria-label="パスワード" autocomplete="current-password" required
                   @if ($passwordError) aria-invalid="true" aria-describedby="sfk-password-error" @endif>
            <button type="button" class="sfk-acct-eye" data-role="eye" aria-label="パスワードを表示" aria-pressed="false" aria-controls="sfk-login-password">
                <svg class="is-hidden" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z" /><path fill-rule="evenodd" d="M.664 10.59a1.651 1.651 0 0 1 0-1.186A10.004 10.004 0 0 1 10 3c4.257 0 7.893 2.66 9.336 6.41.147.381.146.804 0 1.186A10.004 10.004 0 0 1 10 17c-4.257 0-7.893-2.66-9.336-6.41ZM14 10a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z" clip-rule="evenodd" /></svg>
                <svg class="is-shown" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M3.28 2.22a.75.75 0 0 0-1.06 1.06l14.5 14.5a.75.75 0 1 0 1.06-1.06l-1.745-1.745a10.029 10.029 0 0 0 3.3-4.38 1.651 1.651 0 0 0 0-1.185A10.004 10.004 0 0 0 9.999 3a9.956 9.956 0 0 0-4.744 1.194L3.28 2.22ZM7.752 6.69l1.092 1.092a2.5 2.5 0 0 1 3.374 3.373l1.091 1.092a4 4 0 0 0-5.557-5.557Z" clip-rule="evenodd" /><path d="m10.748 13.93 2.523 2.523a9.987 9.987 0 0 1-3.27.547c-4.258 0-7.894-2.66-9.337-6.41a1.651 1.651 0 0 1 0-1.186A10.007 10.007 0 0 1 2.839 6.02L6.07 9.252a4 4 0 0 0 4.678 4.678Z" /></svg>
            </button>
        </div>
        @if ($passwordError)
            <p class="kt-error" id="sfk-password-error" role="alert">{{ $passwordError }}</p>
        @endif

        <button type="submit" class="kt-button">{{ $submit }}</button>

        <div class="sfk-acct-checks">
            <label class="sfk-acct-check" data-role="remember-label">
                <input type="checkbox" class="sfk-ui-check" data-role="remember" checked>
                この端末に記憶する
            </label>
            <label class="sfk-acct-check">
                <input type="checkbox" class="sfk-ui-check" name="remember" value="1" @checked(old('remember'))>
                ログインしたままにする
            </label>
        </div>

        @if ($cancel)
            <div class="sfk-acct-links">
                <button type="button" class="sfk-acct-link is-quiet" data-role="cancel">キャンセル</button>
            </div>
        @endif
    </form>
</div>
