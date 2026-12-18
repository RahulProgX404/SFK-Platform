<?php

/*
 * The 10 states of every screen (user 2026-12-16, docs/ux-states.md): empty, loading, error, offline, slow network,
 * no results, permission denied, session expired, form validation and success — the server side of each, and that
 * every page carries the shared browser side (Core states.js / states.css).
 */

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Core\Application\Access\AccessRequests;
use Modules\Core\Application\Failures\Failures;
use Modules\Core\Domain\Failures\FailureKind;
use Modules\Core\Filament\Support\Done;
use Modules\Core\Http\StateAssets;

function statesScript(): string
{
    return (string) file_get_contents(StateAssets::path('states.js'));
}

// ---- 3. error ---------------------------------------------------------------------------------------------------

it('says what failed, whose fault it is and how to fix it for every kind of failure', function (FailureKind $kind) {
    $failure = $kind->toArray();

    expect($failure['title'])->not->toBe('')
        ->and($failure['whose'])->toBeIn(['入力内容', 'アクセス権', 'ログイン', 'リンク先', '利用制限', 'システム側', '外部サービス', '通信環境'])
        ->and($failure['cause'])->not->toBe('')
        ->and($failure['fix'])->not->toBe('')
        ->and(implode(' ', $failure))->not->toContain('Invalid')->not->toContain('Exception');
})->with(FailureKind::cases());

it('maps statuses and exceptions to the kind of failure', function () {
    expect(FailureKind::fromStatus(403))->toBe(FailureKind::Permission)
        ->and(FailureKind::fromStatus(419))->toBe(FailureKind::Session)
        ->and(FailureKind::fromStatus(401))->toBe(FailureKind::Session)
        ->and(FailureKind::fromStatus(422))->toBe(FailureKind::Input)
        ->and(FailureKind::fromStatus(429))->toBe(FailureKind::TooMany)
        ->and(FailureKind::fromStatus(503))->toBe(FailureKind::Maintenance)
        ->and(FailureKind::fromStatus(500))->toBe(FailureKind::Ours)
        ->and(Failures::kindOf(new ConnectionException('timeout')))->toBe(FailureKind::ThirdParty)
        ->and(Failures::status(new TokenMismatchException))->toBe(419)
        ->and(Failures::status(new AuthorizationException))->toBe(403)
        ->and(FailureKind::Ours->retryable())->toBeTrue()
        ->and(FailureKind::Permission->retryable())->toBeFalse();
});

it('gives every response a support reference and shows it on the Japanese error page', function () {
    $response = $this->get('/this-page-does-not-exist-'.Str::random(6));

    $reference = (string) $response->headers->get(Failures::HEADER);
    expect($reference)->toMatch('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/');
    $response->assertNotFound()
        ->assertSee('ページが見つかりません')
        ->assertSee('参照番号')
        ->assertSee($reference)
        ->assertSee('ホームへ');
});

it('hides the stack trace and the message of a server error, says it is not the user\'s fault and offers 再試行', function () {
    config(['app.debug' => false]);
    Route::get('/__states-boom', fn () => throw new RuntimeException('SQLSTATE secret detail'))->middleware('web');

    $page = $this->get('/__states-boom');
    $page->assertStatus(500)
        ->assertSee('システムで問題が発生しました')
        ->assertSee('あなたの操作に誤りはありません')
        ->assertSee('再試行')
        ->assertSee((string) $page->headers->get(Failures::HEADER))
        ->assertDontSee('SQLSTATE')
        ->assertDontSee('RuntimeException');

    $livewire = $this->withHeaders(['X-Livewire' => '1'])->get('/__states-boom');
    $livewire->assertStatus(500)
        ->assertJsonPath('sfkError.kind', 'ours')
        ->assertJsonPath('sfkError.whose', 'システム側')
        ->assertJsonPath('sfkError.retry', true)
        ->assertJsonPath('sfkError.ref', $livewire->headers->get(Failures::HEADER));
    expect($livewire->getContent())->not->toContain('SQLSTATE')->not->toContain('trace');
});

it('leaves validation errors of Livewire to the fields (no failure dialog)', function () {
    $request = Request::create('/x', 'POST', server: ['HTTP_X_LIVEWIRE' => '1']);
    $exception = ValidationException::withMessages(['name' => 'x']);

    expect(Failures::json($exception, $request))->toBeNull()
        ->and(Failures::json(new RuntimeException('x'), Request::create('/x')))->toBeNull();
});

// ---- 7. permission denied ----------------------------------------------------------------------------------------

it('lets a signed-in user ask the administrators for access from the 403 page, with a way back', function () {
    Filament::setCurrentPanel('erp');
    Route::get('/__states-forbidden', fn () => abort(403))->middleware('web');
    $user = User::factory()->create();

    $this->actingAs($user)->get('/__states-forbidden')
        ->assertForbidden()
        ->assertSee('権限を依頼する')
        ->assertSee('前の画面に戻る')
        ->assertSee('参照番号');
});

it('sends the access request to the administrators as a 通知 and answers what happens next', function () {
    $admin = User::factory()->superAdmin()->create();
    $user = User::factory()->create(['name' => '依頼 太郎']);

    $this->actingAs($user)
        ->postJson(route('core.access-request'), ['url' => '/erp/orders', 'reason' => '受注を確認したい'])
        ->assertOk()
        ->assertJsonPath('message', AccessRequests::SENT);

    $notice = DatabaseNotification::query()->where('notifiable_id', $admin->id)->sole();
    expect($notice->data['title'] ?? '')->toBe('依頼 太郎さんから権限の依頼')
        ->and($notice->data['body'] ?? '')->toContain('/erp/orders')->toContain('受注を確認したい');
});

it('never puts a link to another site into the access request', function (string $url) {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs(User::factory()->create())
        ->postJson(route('core.access-request'), ['url' => $url])
        ->assertOk();

    expect(DatabaseNotification::query()->where('notifiable_id', $admin->id)->sole()->data['body'] ?? '')
        ->not->toContain('evil.example');
})->with(['https://evil.example/x', '//evil.example/x', '/\\evil.example']);

it('lets only signed-in users ask for access', function () {
    $this->postJson(route('core.access-request'), ['url' => '/erp'])->assertUnauthorized();
});

// ---- 8. session expired ------------------------------------------------------------------------------------------

it('extends the session on request (ログインを延長する) and tells the page its lifetime, never who the user is', function () {
    $user = User::factory()->create(['name' => '個人 情報', 'email' => 'private.person@example.test']);
    $this->actingAs($user)->post(route('core.session.keep-alive'))->assertNoContent();

    $this->actingAs($user);
    $settings = StateAssets::settings();
    expect($settings['lifetime'])->toBe((int) config('session.lifetime'))
        ->and($settings['user'])->toMatch('/^[0-9a-f]{20}$/')
        ->and(json_encode($settings))->not->toContain('private.person')->not->toContain('個人')
        ->and(statesScript())
        ->toContain('まもなくログインが切れます')
        ->toContain('ログインを延長する')
        ->toContain('ログインの有効期限が切れました');
});

it('treats an expired page (419) as an expired session, keeping the input, not as an English confirm', function () {
    expect(FailureKind::Session->fix())->toContain('入力')
        ->and(statesScript())->toContain('preventDefault')->toContain('419');
});

// ---- 4. offline / 5. slow network / 2. loading --------------------------------------------------------------------

it('serves the offline page and the service worker that falls back to it', function () {
    // static files (served by the web server, not Laravel)
    expect((string) file_get_contents(public_path('sfk-sw.js')))->toContain('/offline.html')->toContain("mode !== 'navigate'")
        ->and((string) file_get_contents(public_path('offline.html')))->toContain('インターネットに接続されていません')->toContain('通信環境')->toContain('再読み込み')
        ->and(StateAssets::settings()['serviceWorker'])->toEndWith('/sfk-sw.js');
});

it('keeps the screen while offline, holds saves until the user sends them again and shows real progress when slow', function () {
    expect(statesScript())
        ->toContain('時点のものです')        // cached content with its last-synced time
        ->toContain('もう一度送信')          // held writes, resent by the user (user decision)
        ->toContain('送信しない')
        ->toContain('移動を中止する')        // slow navigation: cancel
        ->toContain('表示件数を20件にして軽くする') // slow list: lighter path
        ->toContain('バックグラウンドで続ける');
});

it('draws the frame of a screen at once and only its data later (user 2026-12-16)', function () {
    $script = statesScript();
    $styles = (string) file_get_contents(StateAssets::path('states.css'));
    $filter = (string) file_get_contents(base_path('modules/Core/Resources/views/filament/app-filter.blade.php'))
        .file_get_contents(base_path('modules/Core/Resources/views/filament/app-filter-script.blade.php'));

    // page change: the frame at the click (no timer before it), kept per user and screen, data as bars
    expect($script)->toContain('showPageFrame(url);')->not->toContain('SKELETON_MS')->not->toContain('LEAVING_MS')
        ->toContain('const frameKey')->toContain('FRAME_STORE + key')->toContain("bar.className = 'sfk-fr-d'")
        // inside a screen: data as bars for what the user started; a dialog of the server: its window at once
        ->toContain('blankData(root)')->toContain('showModalFrame(')->toContain('QUIET_CALLS')
        // only data turns into bars: headings, labels, buttons, tabs and table headers stay
        ->toContain("'thead, th, label")
        ->and($styles)->toContain('.sfk-fr-page')->toContain('.sfk-fr-on.is-block')->toContain('.sfk-fr-modal')
        ->not->toContain('.sfk-leaving')->not->toContain('sfk-table-refreshing')
        // 絞り込む: fetched on hover / focus, the window opens at once with placeholder rows
        ->and($filter)->toContain('sfk-app-filter-prefetch')->toContain('sfk-filter-loading')->toContain('this.isOpen = true');
    expect((string) file_get_contents(base_path('modules/Core/Resources/views/filament/app-list-tools.blade.php')))
        ->toContain("x-on:pointerenter.once=\"\$dispatch('sfk-app-filter-prefetch')\"");
});

it('shows skeletons and busy buttons instead of the full-screen dots', function () {
    $filterScript = (string) file_get_contents(base_path('modules/Core/Resources/views/filament/app-filter-script.blade.php'));
    $design = (string) file_get_contents(base_path('modules/Core/Resources/views/filament/design.blade.php'));

    expect($filterScript)->not->toContain('sfk-loading')
        ->and($design)->not->toContain('.sfk-loading')
        ->and(statesScript())->toContain('保存中…')->toContain('sfk-sk-')
        ->and(config('livewire.navigate.show_progress_bar'))->toBeFalse();
});

it('puts the shared state handling on the login page and every panel page', function () {
    $this->get('/login')->assertOk()->assertSee('name="sfk-states"', false)->assertSee('core/states.js', false);

    $this->get(StateAssets::url('states.js'))->assertOk();
    $this->get(StateAssets::url('states.css'))->assertOk();
});

it('gives every screen the same motion, with every timing in one file (user 2026-12-18)', function () {
    // the login pages, the 取引先ポータル and every panel load it with the states
    foreach (['/login', '/partner/login'] as $url) {
        $this->get($url)->assertOk()->assertSee('core/motion.js', false)->assertSee('core/motion.css', false);
    }
    $this->actingAs(User::factory()->superAdmin()->create())->get('/erp')->assertOk()->assertSee('core/motion.js', false);
    $this->get(StateAssets::url('motion.js'))->assertOk()->assertHeader('Cache-Control');
    $this->get(StateAssets::url('motion.css'))->assertOk();

    $motion = (string) file_get_contents(StateAssets::path('motion.js'));
    expect($motion)
        // 1. press: 95 %, back with a spring
        ->toContain('press: { scale: 0.95,')
        // 3. roll: 100 ms between digits
        ->toContain('roll: { stagger: 100,')
        // 4. reorder: lift 105 %, the gap opens in 200 ms, every x-sortable list
        ->toContain('lift: 1.05,', 'gap: 200,', 'Sortable.create = function', 'forceFallback: true')
        // 6. success: circle 300 ms, then tick 170 ms
        ->toContain('success: { circle: 300, tick: 170,', 'fi-status-success:not(.fi-inline)')
        // reduced motion: a quick fade
        ->toContain("matchMedia('(prefers-reduced-motion: reduce)')", 'fade: 150,');

    // no press or reorder timing of its own anywhere else
    $own = collect(glob(base_path('modules/*/Resources/{assets/*.css,views/*.blade.php,views/*/*.blade.php,views/*/*/*.blade.php}'), GLOB_BRACE) ?: [])
        ->filter(fn (string $file): bool => (bool) preg_match('/:active\s*\{[^}]*transform\s*:\s*scale|data-sortable-animation-duration/', (string) file_get_contents($file)))
        ->map(fn (string $file): string => str_replace(base_path().'/', '', $file))->values()->all();
    expect($own)->toBe([]);
});

// ---- 9. form validation ------------------------------------------------------------------------------------------

it('says how to fix a field, never just that it is invalid', function (array $rules, array $data, string $expected) {
    $message = Validator::make($data, ['name' => $rules], [], ['name' => '取引先名'])->errors()->first('name');

    expect($message)->toBe($expected)->not->toContain('Invalid')->not->toContain('無効');
})->with([
    'required' => [['required'], [], '取引先名を入力してください（必須）。'],
    'max' => [['max:3'], ['name' => 'abcd'], '取引先名は3文字以内で入力してください。'],
]);

it('ties errors to their fields and focuses the first one for screen readers', function () {
    expect(statesScript())->toContain('aria-invalid')->toContain('aria-describedby')->toContain('入力内容を確認してください');
});

// ---- 10. success / 1. empty --------------------------------------------------------------------------------------

it('confirms, reassures and shows what is next in a success toast', function () {
    $toast = Done::make('受注「A-1」を登録しました', '保存が完了しました。', '売上入力ボタンから売上を登録できます。')->toArray();

    expect($toast['title'])->toBe('受注「A-1」を登録しました')
        ->and($toast['status'])->toBe('success')
        ->and($toast['body'])->toBe('保存が完了しました。<br>次へ: 売上入力ボタンから売上を登録できます。');
});

it('escapes what the user typed in a success toast', function () {
    expect(Done::make('x', '<script>alert(1)</script>')->toArray()['body'])->toBe('&lt;script&gt;alert(1)&lt;/script&gt;');
});

it('draws an empty state of a title alone where the screen wants no long message (dashboard cards, 行先掲示板)', function () {
    $html = Blade::render('<x-core::empty-state title="この期間の売上はありません" />');

    expect($html)->toContain('role="status"')
        ->toContain('この期間の売上はありません')
        ->not->toContain('sfk-empty-state-why')
        ->not->toContain('sfk-empty-state-action');
});

it('draws an empty state with its reason and one next step, read out by screen readers', function () {
    $html = Blade::render('<x-core::empty-state title="受注はまだありません" why="最初の受注を登録すると、ここに並びます。" action="受注を登録する" href="/erp/orders/create" />');

    expect($html)->toContain('role="status"')
        ->toContain('受注はまだありません')
        ->toContain('最初の受注を登録すると')
        ->toContain('href="/erp/orders/create"')
        ->toContain('受注を登録する');
});
