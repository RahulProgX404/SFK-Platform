{{-- 取引先ポータル for the company (Modules\PartnerPortal\Filament\Pages\PartnerPortalPage): メッセージ · アカウント · お知らせ · アクセス履歴 --}}
@php
    use Modules\PartnerPortal\Application\PartnerMessaging;
    $awaiting = $this->awaiting();
    $tabLabels = ['messages' => 'メッセージ', 'accounts' => 'アカウント', 'notices' => 'お知らせ', 'activity' => 'アクセス履歴'];
    $company = (string) config('partner-portal.company.name');
    $clip = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m18.375 12.739-7.693 7.693a4.5 4.5 0 0 1-6.364-6.364l10.94-10.94A3 3 0 1 1 19.5 7.372L8.552 18.32m.009-.01-.01.01m5.699-9.941-7.81 7.81a1.5 1.5 0 0 0 2.112 2.13" /></svg>';
@endphp
<x-filament-panels::page>
    <div class="sfk-pp" @if ($tab === 'messages') wire:poll.8s.visible="checkPulse" @endif>
        <div class="sfk-pp-bar">
            <nav class="sfk-pp-tabs" aria-label="取引先ポータル">
                @foreach (array_intersect_key($tabLabels, array_flip($this->tabs())) as $key => $label)
                    <button type="button" wire:click="setTab('{{ $key }}')" @class(['is-active' => $tab === $key])>
                        {{ $label }}
                        @if ($key === 'messages' && $awaiting > 0)<b>{{ $awaiting }}</b>@endif
                    </button>
                @endforeach
            </nav>
            <div class="sfk-pp-tools">
                @if ($tab === 'accounts')
                    <input type="search" class="sfk-pp-search" wire:model.live.debounce.300ms="accountSearch" placeholder="取引先・氏名・メールで検索" aria-label="検索">
                @elseif ($tab === 'notices' && ($create = $this->createNoticeAction)->isVisible())
                    {{ $create }}
                @endif
            </div>
        </div>

        @if ($tab === 'messages')
            <div class="sfk-pp-card sfk-pp-inbox">
                <aside class="sfk-pp-threads">
                    <div class="sfk-pp-threads-head">
                        <input type="search" class="sfk-pp-search" wire:model.live.debounce.300ms="threadSearch" placeholder="取引先で検索" aria-label="取引先で検索">
                    </div>
                    @if ($threads->isEmpty())
                        @if ($threadSearch !== '')
                            <x-core::empty-state class="sfk-pp-none" compact title="「{{ $threadSearch }}」に一致する取引先はありません" why="取引先名の一部（例: 会社名の最初の数文字）で検索してください。" action="検索を消す" click="$set('threadSearch', '')" />
                        @else
                            <x-core::empty-state class="sfk-pp-none" compact title="取引先からのメッセージはまだありません" why="取引先がポータルからメッセージを送ると、ここに届きます。" action="アカウントを確認する" click="setTab('accounts')" />
                        @endif
                    @else
                        <ul>
                            @foreach ($threads as $item)
                                @php($last = $lastMessages->get($item->id))
                                <li>
                                    <button type="button" wire:click="openThread({{ $item->id }})" @class(['sfk-pp-thread', 'is-open' => $open?->id === $item->id, 'is-waiting' => $item->awaitsReply()])>
                                        <span class="sfk-pp-thread-top">
                                            <strong>{{ $item->partner->name }}</strong>
                                            @if ($item->awaitsReply())
                                                <span class="sfk-pp-tag is-danger">返信待ち</span>
                                            @endif
                                            <time>{{ $item->last_message_at?->isToday() ? $item->last_message_at->format('H:i') : $item->last_message_at?->format('n/j') }}</time>
                                        </span>
                                        @if ($last !== null)
                                            <span class="sfk-pp-thread-text">{{ filled($last->body) ? \Illuminate\Support\Str::limit((string) preg_replace('/\s+/u', ' ', (string) $last->body), 60) : '📎 '.$last->attachment_name }}</span>
                                        @endif
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </aside>

                <section class="sfk-pp-chat">
                    @if ($open === null)
                        <p class="sfk-pp-none">取引先を選んでください。</p>
                    @else
                        <header class="sfk-pp-chat-head">
                            <h2>{{ $openPartner?->name }}</h2>
                            <span>
                                {{ collect([$openPartner?->is_customer ? '得意先' : null, $openPartner?->is_supplier ? '仕入先' : null])->filter()->implode('・') }}
                                ・アカウント {{ $accountCount }}件
                                @if ($openStaff->isNotEmpty())
                                    ・担当 {{ $openStaff->pluck('name')->implode('、') }}
                                @endif
                            </span>
                            @if ($open->awaitsReply())
                                <x-filament::button color="gray" size="sm" icon="heroicon-o-check" wire:click="markHandled">対応済にする</x-filament::button>
                            @endif
                        </header>

                        {{-- 未読 (user 2026-12-15, as in a messenger): the 取引先's messages from unreadFrom on; 既読 up to partner_read_at
                             (one-line @php only: this view mixes no @php blocks with them) --}}
                        @php($unreadFrom = $this->unreadFrom)
                        @php($isUnread = fn ($message): bool => $unreadFrom !== null && ! $message->isFromStaff() && $message->id >= $unreadFrom)
                        @php($unreadCount = $messages->filter($isUnread)->count())
                        @php($lineDrawn = false)
                        @php($partnerReadAt = $open->partner_read_at)
                        {{-- opens at 「ここから未読」 when there is one, else at the end --}}
                        <div class="sfk-pp-log" x-data x-init="const line = $el.querySelector('[data-unread-line]'); $el.scrollTop = line ? line.getBoundingClientRect().top - $el.getBoundingClientRect().top - 12 : $el.scrollHeight" x-on:partner-chat-sent.window="$nextTick(() => $el.scrollTop = $el.scrollHeight)" wire:key="log-{{ $open->id }}-{{ $messages->last()?->id }}">
                            @forelse ($messages as $message)
                                @if (! $lineDrawn && $isUnread($message))
                                    @php($lineDrawn = true)
                                    <div class="sfk-pp-unread-line" data-unread-line><span>ここから未読メッセージ（{{ $unreadCount }}件）</span></div>
                                @endif
                                <div @class(['sfk-pp-msg', 'is-staff' => $message->isFromStaff(), 'is-unread' => $isUnread($message)])>
                                    <p class="sfk-pp-msg-author">
                                        @if ($message->isFromStaff())
                                            {{ $company }}　{{ $message->user?->name }}
                                        @else
                                            {{ $message->account?->name ?? '（削除されたアカウント）' }}
                                            {{-- 宛先 (user 2026-12-15): the 担当者 the 取引先 chose; none = all of them --}}
                                            @if ($message->recipient !== null)
                                                <span class="sfk-pp-msg-to">→ {{ $message->recipient->name }} 宛</span>
                                            @endif
                                        @endif
                                    </p>
                                    @if (filled($message->body))
                                        <div class="sfk-pp-msg-bubble">{{ $message->body }}</div>
                                    @endif
                                    @if ($message->hasAttachment())
                                        @if ($message->isImage())
                                            <a href="{{ route('partner-portal.staff.file', $message->id) }}" target="_blank" rel="noopener"><img class="sfk-pp-msg-image" src="{{ route('partner-portal.staff.file', $message->id) }}" alt="{{ $message->attachment_name }}" loading="lazy"></a>
                                        @else
                                            <a class="sfk-pp-msg-file" href="{{ route('partner-portal.staff.file', $message->id) }}" target="_blank" rel="noopener">📎 {{ $message->attachment_name }} <small>{{ $this->fileSize($message->attachment_size) }}</small></a>
                                        @endif
                                    @endif
                                    <p class="sfk-pp-msg-meta">
                                        {{-- 既読: the 取引先 has read the company's message --}}
                                        @if ($message->isFromStaff() && $partnerReadAt !== null && $message->created_at <= $partnerReadAt)
                                            <span class="sfk-pp-msg-read">既読</span>
                                        @endif
                                        {{ $message->created_at->format('Y/m/d H:i') }}
                                    </p>
                                </div>
                            @empty
                                <x-core::empty-state class="sfk-pp-none" compact title="この取引先とのメッセージはまだありません" why="下の入力欄から送ると、取引先のポータルに届き、通知されます。" action="メッセージを書く" js="document.querySelector('.sfk-pp-reply textarea')?.focus()" />
                            @endforelse
                        </div>

                        <form class="sfk-pp-reply" wire:submit="sendReply">
                            @error('reply') <p class="sfk-pp-error">{{ $message }}</p> @enderror
                            @error('replyFile') <p class="sfk-pp-error">{{ $message }}</p> @enderror
                            @if ($replyFile)
                                <div class="sfk-pp-reply-file">
                                    <span>📎 {{ $replyFile->getClientOriginalName() }}</span>
                                    <button type="button" wire:click="removeReplyFile">取り消す</button>
                                </div>
                            @endif
                            <div class="sfk-pp-reply-row">
                                <label class="sfk-pp-attach" title="ファイルを添付">
                                    {!! $clip !!}
                                    <span class="sr-only">ファイルを添付</span>
                                    <input type="file" wire:model="replyFile" accept="{{ collect($extensions)->map(fn (string $e): string => '.'.$e)->implode(',') }}">
                                </label>
                                <textarea wire:model="reply" rows="2" maxlength="{{ PartnerMessaging::BODY_MAX }}" placeholder="返信を入力" aria-label="返信"
                                          x-on:keydown.ctrl.enter.prevent="$wire.sendReply()" x-on:keydown.meta.enter.prevent="$wire.sendReply()"></textarea>
                                <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="sendReply,replyFile">送信</x-filament::button>
                            </div>
                        </form>
                    @endif
                </section>
            </div>
        @elseif ($tab === 'accounts')
            <div class="sfk-pp-card">
                @if ($accounts->isEmpty())
                    <x-core::empty-state class="sfk-pp-none" compact title="ポータルのアカウントはまだありません" why="取引先のページ（取引先ポータル タブ）で発行するか、取引先がポータルの新規登録から作成すると、ここに並びます。" action="取引先の一覧を開く" :href="\Modules\MasterData\Filament\Resources\Partners\PartnerResource::getUrl('index')" />
                @else
                    <div class="sfk-pp-table-wrap">
                        <table class="sfk-pp-table">
                            <thead>
                                <tr>
                                    <th>取引先</th>
                                    <th>氏名</th>
                                    <th>メールアドレス</th>
                                    <th>状態</th>
                                    <th>請求・支払情報</th>
                                    <th>最終ログイン</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($accounts as $account)
                                    @php($state = $account->statusLabel())
                                    <tr wire:key="account-{{ $account->id }}">
                                        <td class="is-wrap">{{ $account->partner->name }}</td>
                                        <td>{{ $account->name }}</td>
                                        <td>{{ $account->email }}</td>
                                        <td><span class="sfk-pp-tag is-{{ $account->statusTone() }}">{{ $state }}</span></td>
                                        <td>{{ $account->can_view_billing ? '表示' : '-' }}</td>
                                        <td class="is-muted">{{ $account->last_login_at?->format('Y/m/d H:i') ?? '-' }}</td>
                                        <td>
                                            <div class="sfk-pp-row-actions">
                                                <button type="button" wire:click="startThread({{ $account->partner_id }})">メッセージ</button>
                                                <a href="{{ $this->partnerPageUrl($account->partner_id) }}" wire:navigate>管理</a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @elseif ($tab === 'notices')
            <div class="sfk-pp-card">
                @if ($notices->isEmpty())
                    @if (($noticeAction = $this->createNoticeAction)->isVisible())
                        <x-core::empty-state class="sfk-pp-none" compact title="取引先向けのお知らせはありません" why="公開先を「取引先」または「全員」にしたお知らせが、取引先のポータルに表示されます。" action="お知らせを作成する" click="mountAction('createNotice')" />
                    @else
                        <x-core::empty-state class="sfk-pp-none" compact title="取引先向けのお知らせはありません" why="管理者が公開先を「取引先」または「全員」にしてお知らせを掲載すると、ここに並びます。" action="メッセージを見る" click="setTab('messages')" />
                    @endif
                @else
                    <div class="sfk-pp-table-wrap">
                        <table class="sfk-pp-table">
                            <thead>
                                <tr><th>状態</th><th>掲載開始</th><th>タイトル</th><th>対象</th><th>重要</th><th>掲載終了</th><th>通知</th><th></th></tr>
                            </thead>
                            <tbody>
                                @foreach ($notices as $notice)
                                    @php($state = $notice->statusLabel())
                                    <tr wire:key="notice-{{ $notice->id }}">
                                        <td><span @class(['sfk-pp-tag', 'is-success' => $state === '掲載中', 'is-info' => $state === '掲載予定'])>{{ $state }}</span></td>
                                        <td>{{ $notice->published_at->format('Y/m/d H:i') }}</td>
                                        <td class="is-wrap">{{ $notice->title }}</td>
                                        <td>{{ $notice->audienceLabel() }}</td>
                                        <td>@if ($notice->is_important)<span class="sfk-pp-tag is-danger">重要</span>@endif</td>
                                        <td class="is-muted">{{ $notice->expires_at?->format('Y/m/d H:i') ?? '-' }}</td>
                                        <td class="is-muted">{{ $notice->notified_at?->format('Y/m/d H:i') ?? '-' }}</td>
                                        <td>
                                            <div class="sfk-pp-row-actions">
                                                <button type="button" wire:click="mountAction('editNotice', { notice: {{ $notice->id }} })">編集</button>
                                                <button type="button" class="is-danger" wire:click="mountAction('deleteNotice', { notice: {{ $notice->id }} })">削除</button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @else
            <div class="sfk-pp-card">
                @if ($logs->isEmpty())
                    <x-core::empty-state class="sfk-pp-none" compact title="アクセス履歴はまだありません" why="取引先がポータルにログインすると、日時と内容がここに残ります。" action="アカウントを確認する" click="setTab('accounts')" />
                @else
                    <div class="sfk-pp-table-wrap">
                        <table class="sfk-pp-table">
                            <thead>
                                <tr><th>日時</th><th>取引先</th><th>氏名</th><th>操作</th><th>内容</th><th>IPアドレス</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($logs as $log)
                                    <tr>
                                        <td>{{ $log->created_at?->format('Y/m/d H:i') }}</td>
                                        <td class="is-wrap">{{ $log->partner?->name }}</td>
                                        <td>{{ $log->account?->name ?? '-' }}</td>
                                        <td>{{ $log->actionLabel() }}</td>
                                        <td class="is-wrap">{{ $log->subject }}</td>
                                        <td class="is-muted">{{ $log->ip }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif
    </div>
</x-filament-panels::page>
