@props(['title', 'user' => null, 'bare' => false, 'page' => null])
{{-- Shell of the portal and the account pages (login, password, アカウントの切り替え). Keep colours in sync with
     core::filament.design. bare: without the header and the footer (the account switch inside a dashboard's dialog).
     page: a class of <body> for the page's own rules in the shared stylesheet (AccountAssets), e.g. is-portal. --}}
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light">
    <title>{{ $title }} | {{ config('core.system_name') }}</title>
    <link rel="stylesheet" href="{{ \App\Modules\Filament\BasePanelProvider::FONT_STYLESHEET }}">
    {{-- the states of every screen: offline, errors, slow network, session (Core StateAssets) --}}
    {!! \Modules\Core\Http\StateAssets::headTags() !!}
    {{-- the shell's look, SFK UI, the account selector, the portal and the browser's account history: one stylesheet and
         one script the browser keeps (Core AccountAssets) instead of ~70 KB inside every page --}}
    <script>document.documentElement.classList.add('sfk-js');</script>
    {!! \Modules\Core\Http\AccountAssets::headTags() !!}
</head>
<body @class(['is-bare' => $bare, $page => $page !== null])>
    @unless ($bare)
    <header class="kt-header">
        <a class="kt-brand" href="{{ $user ? route('core.portal') : route('login') }}">
            <span class="kt-brand-mark" aria-hidden="true">SFK</span>
            <span>{{ config('core.system_name') }}</span>
        </a>
        @if ($user)
            <div class="kt-header-user">
                <span class="kt-user-name">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM3.465 14.493a1.23 1.23 0 0 0 .41 1.412A9.957 9.957 0 0 0 10 18c2.31 0 4.438-.784 6.131-2.1.43-.333.604-.903.408-1.41a7.002 7.002 0 0 0-13.074.003Z" /></svg>
                    {{ $user->name }}
                </span>
                <span class="kt-header-sep" aria-hidden="true"></span>
                @unless (request()->routeIs('core.account.switch'))
                    <a class="kt-link-button" href="{{ route('core.account.switch') }}">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M13.2 2.24a.75.75 0 0 0 .04 1.06l2.1 1.95H6.75a.75.75 0 0 0 0 1.5h8.59l-2.1 1.95a.75.75 0 1 0 1.02 1.1l3.5-3.25a.75.75 0 0 0 0-1.1l-3.5-3.25a.75.75 0 0 0-1.06.04Zm-6.4 8a.75.75 0 0 0-1.06-.04l-3.5 3.25a.75.75 0 0 0 0 1.1l3.5 3.25a.75.75 0 1 0 1.02-1.1l-2.1-1.95h8.59a.75.75 0 0 0 0-1.5H4.66l2.1-1.95a.75.75 0 0 0 .04-1.06Z" clip-rule="evenodd" /></svg>
                        アカウントの切り替え
                    </a>
                    <span class="kt-header-sep" aria-hidden="true"></span>
                @endunless
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="kt-link-button">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M3 4.25A2.25 2.25 0 0 1 5.25 2h5.5A2.25 2.25 0 0 1 13 4.25v2a.75.75 0 0 1-1.5 0v-2a.75.75 0 0 0-.75-.75h-5.5a.75.75 0 0 0-.75.75v11.5c0 .414.336.75.75.75h5.5a.75.75 0 0 0 .75-.75v-2a.75.75 0 0 1 1.5 0v2A2.25 2.25 0 0 1 10.75 18h-5.5A2.25 2.25 0 0 1 3 15.75V4.25Z" clip-rule="evenodd" /><path fill-rule="evenodd" d="M19 10a.75.75 0 0 0-.75-.75H8.704l1.048-.943a.75.75 0 1 0-1.004-1.114l-2.5 2.25a.75.75 0 0 0 0 1.114l2.5 2.25a.75.75 0 1 0 1.004-1.114l-1.048-.943h9.546A.75.75 0 0 0 19 10Z" clip-rule="evenodd" /></svg>
                        ログアウト
                    </button>
                </form>
            </div>
        @endif
    </header>
    @endunless

    <main>
        {{ $slot }}
    </main>

    @unless ($bare)
    <footer class="kt-footer">© {{ config('core.system_name') }}</footer>
    @endunless
</body>
</html>
