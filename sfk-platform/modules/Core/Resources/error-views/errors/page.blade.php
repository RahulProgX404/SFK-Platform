@php
    /*
     * The error page of every status (user 2026-12-16, the 10 states): what failed, whose fault, what to do now, a way
     * back and the reference (参照番号) that finds the logged error — never a stack trace. One page for the dashboards,
     * the login and the 取引先ポータル; the texts are Modules\Core\Domain\Failures\FailureKind's.
     * Found by Laravel as errors::<status> through config('view.paths') (modules/Core/Resources/error-views).
     */
    use Modules\Core\Application\Failures\Failures;

    $status = (int) ($status ?? (isset($exception) && method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 500));
    $cause = isset($exception) ? ($exception->getPrevious() ?? $exception) : null;
    $kind = $cause !== null ? Failures::kindOf($cause, $status) : \Modules\Core\Domain\Failures\FailureKind::fromStatus($status);
    $reference = Failures::reference();
    $partnerSide = request()->is('partner', 'partner/*');
    $home = $partnerSide ? url('/partner') : url('/portal');
    $signedIn = false;
    try {
        $signedIn = ! $partnerSide && auth()->guard('web')->check();
    } catch (\Throwable) {
        // no session on this request (e.g. a 404 outside the routes)
    }
    $token = null;
    try {
        $token = csrf_token();
    } catch (\Throwable) {
        // no session on this request: the page offers no access request
    }
    $canAsk = $status === 403 && $signedIn && $token !== null && \Illuminate\Support\Facades\Route::has('core.access-request');
@endphp
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light">
    <title>{{ $kind->title() }} | {{ config('core.system_name', config('app.name')) }}</title>
    <style>
        :root { --ink: #101828; --text: #1d2939; --muted: #5d6879; --line: #e2e5e9; --page: #f5f7fa; --primary: #05467E; --danger: #c0322a; --danger-soft: #fdeceb; --warning: #b25e09; --warning-soft: #fdf3e3; --info-soft: #eaf1f8; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px 16px; background: var(--page); color: var(--text); font: 14px/1.7 "Noto Sans JP", "Hiragino Sans", "Yu Gothic UI", Meiryo, system-ui, sans-serif; }
        main { width: 100%; max-width: 560px; background: #fff; border: 1px solid var(--line); border-radius: 10px; padding: 32px 28px; box-shadow: 0 10px 28px rgba(16, 24, 40, .08); }
        .tag { display: inline-flex; gap: 6px; align-items: center; padding: 2px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; background: var(--info-soft); color: var(--primary); }
        .tag.is-ours, .tag.is-third-party, .tag.is-maintenance { background: var(--warning-soft); color: var(--warning); }
        .tag.is-input, .tag.is-permission { background: var(--danger-soft); color: var(--danger); }
        h1 { margin: 12px 0 8px; font-size: 18px; line-height: 1.4; color: var(--ink); }
        p { margin: 0 0 8px; }
        .fix { margin-top: 12px; padding: 12px 14px; border-radius: 6px; background: var(--page); }
        .fix strong { display: block; font-size: 13px; color: var(--muted); font-weight: 600; }
        .actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 20px; }
        .btn { display: inline-flex; align-items: center; justify-content: center; min-height: 40px; padding: 0 16px; border-radius: 6px; border: 1px solid var(--line); background: #fff; color: var(--text); font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        .btn.is-primary { background: var(--primary); border-color: var(--primary); color: #fff; }
        .btn:focus-visible { outline: 3px solid rgba(5, 70, 126, .35); outline-offset: 2px; }
        .ref { margin-top: 20px; padding-top: 14px; border-top: 1px solid var(--line); font-size: 13px; color: var(--muted); display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .ref code { font: 600 14px/1 ui-monospace, SFMono-Regular, Menlo, monospace; color: var(--ink); letter-spacing: .06em; }
        .ref button { border: 0; background: none; color: var(--primary); font: inherit; text-decoration: underline; cursor: pointer; padding: 0; }
        form.ask { margin-top: 16px; display: none; }
        form.ask.is-open { display: block; }
        form.ask label { display: block; font-weight: 600; margin-bottom: 4px; color: var(--ink); }
        form.ask textarea { width: 100%; min-height: 72px; border: 1px solid #d0d5dd; border-radius: 6px; padding: 8px 10px; font: inherit; }
        .status { margin-top: 12px; font-weight: 600; }
        .status.is-done { color: #12805c; }
    </style>
</head>
<body>
<main role="main" aria-labelledby="sfk-error-title">
    <span class="tag is-{{ $kind->value }}">原因: {{ $kind->whose() }}</span>
    <h1 id="sfk-error-title">{{ $kind->title() }}</h1>
    <p>{{ $kind->cause() }}</p>
    <div class="fix"><strong>対処方法</strong>{{ $kind->fix() }}</div>

    <div class="actions">
        @if ($kind === \Modules\Core\Domain\Failures\FailureKind::Session)
            <a class="btn is-primary" href="{{ url()->current() }}">ログインし直す</a>
        @elseif ($kind->retryable())
            <button type="button" class="btn is-primary" data-sfk-error="reload">再試行</button>
        @endif
        @if ($canAsk)
            <button type="button" class="btn is-primary" data-sfk-error="ask">権限を依頼する</button>
        @endif
        <button type="button" class="btn" data-sfk-error="back" data-home="{{ $home }}">前の画面に戻る</button>
        <a class="btn" href="{{ $home }}">ホームへ</a>
    </div>

    @if ($canAsk)
        <form id="sfk-ask" class="ask" method="post" action="{{ route('core.access-request') }}">
            <input type="hidden" name="_token" value="{{ $token }}">
            <input type="hidden" name="url" value="{{ url()->full() }}">
            <label for="sfk-ask-reason">管理者への依頼（理由・任意）</label>
            <textarea id="sfk-ask-reason" name="reason" maxlength="500" placeholder="例: 月末の請求処理で、この画面を使う必要があります"></textarea>
            <div class="actions"><button type="submit" class="btn is-primary">依頼を送る</button></div>
        </form>
    @endif
    @if (session('sfk_access_requested'))
        <p class="status is-done" role="status">管理者に依頼を送りました。設定されるまで、ほかの画面で作業を続けられます。</p>
    @endif

    <div class="ref">
        参照番号 <code id="sfk-ref">{{ $reference }}</code>
        <button type="button" data-sfk-error="copy">コピー</button>
        <span>（エラー {{ $status }}・管理者への連絡時にお伝えください）</span>
    </div>
</main>
{{-- the buttons' behaviour (no inline onclick: the CSP runs only scripts with the page's nonce, CspNonce) --}}
<script>
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-sfk-error]');
        if (! button) {
            return;
        }
        switch (button.dataset.sfkError) {
            case 'reload':
                location.reload();
                break;
            case 'ask':
                document.getElementById('sfk-ask').classList.add('is-open');
                document.getElementById('sfk-ask-reason').focus();
                break;
            case 'back':
                if (history.length > 1) {
                    history.back();
                } else {
                    location.href = button.dataset.home;
                }
                break;
            case 'copy':
                navigator.clipboard && navigator.clipboard.writeText(document.getElementById('sfk-ref').textContent)
                    .then(() => { button.textContent = 'コピーしました'; });
                break;
        }
    });
</script>
</body>
</html>
