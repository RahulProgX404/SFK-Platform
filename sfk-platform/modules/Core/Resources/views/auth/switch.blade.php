<x-core::layouts.account title="アカウントの切り替え" :user="$embedded ? null : $user" :bare="$embedded">
    {{--
        アカウントの切り替え (login.md, 2026-12-03; AccountSwitchController): the same two steps as the login — choose the
        other account, type its password. Embedded (?embed=1) it fills the dialog the dashboards' user menu opens
        (core::filament.account-switch-script) and キャンセル closes that dialog.
    --}}
    <style>
        .kt-switch { max-width: 420px; margin: 8px auto 0; }
        .kt-switch .kt-box-body { padding: 24px 22px; }
        body.is-bare .kt-switch { max-width: none; margin: 0; padding: 28px 24px 20px; }
    </style>

    <div class="kt-switch">
        @unless ($embedded)
            <section class="kt-box"><div class="kt-box-body">
        @endunless
        @include('core::auth.account-picker', [
            'action' => route('core.account.switch.store'),
            'current' => $currentLogin,
            'currentName' => $user->name,
            'heading' => 'アカウントの切り替え',
            'submit' => '切り替える',
            'embedded' => $embedded,
            'cancel' => $embedded,
            'kept' => $kept,
        ])
        @unless ($embedded)
            </div></section>
        @endunless
    </div>
</x-core::layouts.account>
