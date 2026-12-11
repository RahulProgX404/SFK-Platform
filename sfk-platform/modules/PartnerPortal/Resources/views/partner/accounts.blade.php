{{--
    01. 取引先マスタ → 取引先ポータル (administrators, PartnerAccountsTab): the 取引先's accounts of /partner with their state;
    the buttons open the actions PartnerPortal adds to the page (Core RecordActions).
    $accounts, $loginUrl, $signupCode (the latest 初回ログインコード, PP-14)
--}}
<div class="sfk-pp-card">
    <div class="sfk-pp-bar">
        <div class="sfk-pp-login-url" x-data="{ copied: false }">
            <span>ログインURL</span>
            <a href="{{ $loginUrl }}" target="_blank" rel="noopener">{{ $loginUrl }}</a>
            <button type="button" x-on:click="navigator.clipboard.writeText(@js($loginUrl)); copied = true" x-text="copied ? 'コピーしました' : 'コピー'">コピー</button>
        </div>
        <div class="sfk-pp-tools">
            @if ($signupCode !== null)
                @php
                    [$codeState, $codeTone] = match (true) {
                        $signupCode->used_at !== null => ['使用済み（'.$signupCode->used_at->format('Y/m/d').'）', 'success'],
                        $signupCode->revoked_at !== null => ['取り消し', 'danger'],
                        $signupCode->expires_at->isPast() => ['期限切れ', 'danger'],
                        default => ['有効（'.$signupCode->expires_at->format('Y/m/d').'まで）', 'info'],
                    };
                @endphp
                <span class="sfk-pp-code-state">初回ログインコード <span class="sfk-pp-tag is-{{ $codeTone }}">{{ $codeState }}</span></span>
            @endif
            <x-filament::button color="gray" icon="heroicon-o-key" wire:click="mountAction('partnerPortalIssueCode')">初回ログインコードを発行</x-filament::button>
            <x-filament::button icon="heroicon-o-user-plus" wire:click="mountAction('partnerPortalCreate')">アカウントを追加</x-filament::button>
        </div>
    </div>

    @if ($accounts->isNotEmpty())
        <div class="sfk-pp-table-wrap">
            <table class="sfk-pp-table">
                <thead>
                    <tr>
                        <th>氏名</th>
                        <th>メールアドレス（ログインID）</th>
                        <th>状態</th>
                        <th>登録</th>
                        <th>請求・支払情報</th>
                        <th>最終ログイン</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($accounts as $account)
                        @php($state = $account->statusLabel())
                        <tr wire:key="portal-account-{{ $account->id }}">
                            <td>{{ $account->name }}</td>
                            <td>{{ $account->email }}</td>
                            <td><span class="sfk-pp-tag is-{{ $account->statusTone() }}">{{ $state }}</span></td>
                            <td title="{{ $account->registration_proof }}">{{ $account->registered_via?->label() ?? '管理者が追加' }}</td>
                            <td>{{ $account->can_view_billing ? '表示' : '-' }}</td>
                            <td class="is-muted">{{ $account->last_login_at?->format('Y/m/d H:i') ?? '-' }}</td>
                            <td>
                                <div class="sfk-pp-row-actions">
                                    @if ($account->locked_at !== null)
                                        <button type="button" class="is-danger" wire:click="mountAction('partnerPortalUnlock', { account: {{ $account->id }} })">ロック解除</button>
                                    @endif
                                    <button type="button" wire:click="mountAction('partnerPortalEdit', { account: {{ $account->id }} })">編集</button>
                                    <button type="button" wire:click="mountAction('partnerPortalResetPassword', { account: {{ $account->id }} })">パスワード再設定</button>
                                    <button type="button" wire:click="mountAction('partnerPortalToggle', { account: {{ $account->id }} })">{{ $account->is_active ? '利用停止' : '再開' }}</button>
                                    <button type="button" class="is-danger" wire:click="mountAction('partnerPortalDelete', { account: {{ $account->id }} })">削除</button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
