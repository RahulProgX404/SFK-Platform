<x-core::layouts.account title="ログイン">
    {{--
        The login page (login.md, 2026-12-03; simplified the same day): one card. Employees and 管理者 choose their name
        and type the password (core::auth.account-picker). スーパー管理者 sign in with e-mail address + password on their
        own form and route (the server accepts only スーパー管理者 there), reached by the quiet link at the bottom
        (?admin=1 without script). Statements end with ";" (Blade).
    --}}
    <style>
        .kt-login { max-width: 420px; margin: 24px auto 0; }
        /* the page's name for screen readers; the card's heading says what to do */
        .kt-login-title { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
        .kt-login .kt-box-body { padding: 24px 22px; }
        .kt-login [hidden] { display: none !important; }
        .kt-login-admin { display: grid; gap: 14px; }
        .kt-login-admin .kt-field { display: grid; gap: 6px; }
        .kt-login-admin .kt-input { height: 46px; font-size: 16px; }
        .kt-login-admin .kt-button { width: 100%; height: 48px; font-size: 16px; }
        .kt-login-switch { display: block; margin: 16px auto 0; text-align: center; font-size: 13px; color: var(--kt-muted); }
        .kt-login-switch:hover { color: var(--kt-blue); }
        .kt-login-admin .sfk-acct-check { justify-self: center; }
    </style>

    <div class="kt-login">
        <h1 class="kt-login-title">ログイン</h1>

        <section class="kt-box">
            <div class="kt-box-body">
                <div id="kt-panel-employee" @if ($adminMode) hidden @endif>
                    @include('core::auth.account-picker', ['action' => route('login.store')])
                </div>

                <div id="kt-panel-admin" @unless ($adminMode) hidden @endunless>
                    <form method="POST" action="{{ route('login.admin') }}" class="kt-login-admin" novalidate>
                        @csrf
                        <h2 class="sfk-acct-title">スーパー管理者ログイン</h2>

                        <div class="kt-field">
                            <label for="email">メールアドレス</label>
                            <input class="kt-input" id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required
                                   @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                            @error('email')
                                <p class="kt-error" id="email-error" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="kt-field">
                            <label for="admin-password">パスワード</label>
                            <input class="kt-input" id="admin-password" name="password" type="password" autocomplete="current-password" required>
                        </div>

                        <button type="submit" class="kt-button">ログイン</button>

                        <label class="sfk-acct-check">
                            <input type="checkbox" class="sfk-ui-check" name="remember" value="1" @checked($adminMode && old('remember'))>
                            ログインしたままにする
                        </label>
                    </form>
                </div>
            </div>
        </section>

        <a class="kt-login-switch" href="{{ route('login', $adminMode ? [] : ['admin' => 1]) }}" data-login-switch
           data-to-admin="スーパー管理者ログイン" data-to-employee="従業員ログインに戻る">{{ $adminMode ? '従業員ログインに戻る' : 'スーパー管理者ログイン' }}</a>
    </div>

    <script>
        (() => {
            const link = document.querySelector('[data-login-switch]');
            const employee = document.getElementById('kt-panel-employee');
            const admin = document.getElementById('kt-panel-admin');
            const show = (toAdmin) => {
                employee.hidden = toAdmin;
                admin.hidden = !toAdmin;
                link.textContent = toAdmin ? link.dataset.toEmployee : link.dataset.toAdmin;
                link.href = toAdmin ? location.pathname : location.pathname + '?admin=1';
                history.replaceState(null, '', toAdmin ? '?admin=1' : location.pathname);
            };
            link.addEventListener('click', (event) => {
                event.preventDefault();
                const toAdmin = admin.hidden;
                show(toAdmin);
                if (toAdmin) {
                    document.getElementById('email').focus();
                } else {
                    employee.querySelector('.sfk-acct-item, input[type="search"], #sfk-login-password')?.focus();
                }
            });
            if (!admin.hidden) {
                document.getElementById('email').focus();
            }
        })();
    </script>
</x-core::layouts.account>
