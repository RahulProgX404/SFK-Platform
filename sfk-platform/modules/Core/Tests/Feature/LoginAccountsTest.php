<?php

/*
 * The accounts of the employee login (login.md, 2026-12-03; Core LoginDirectory, GET /login/accounts): found by 氏名
 * (漢字), ふりがな / フリガナ, romaji, 社員番号 / 作業員コード and ログインID (the e-mail address's local part); only
 * accounts that may sign in there; nothing beyond what picks an account; the browser's history only as hints.
 */

use App\Models\User;
use Modules\Core\Application\Auth\LoginDirectory;
use Modules\Core\Domain\Auth\LoginId;
use Modules\Core\Domain\People\EmploymentStatus;

function loginAccounts(array $query = []): array
{
    return test()->getJson('/login/accounts?'.http_build_query($query))->assertOk()->json();
}

/** @return list<string> ログインIDs of the results */
function loginAccountIds(array $query = []): array
{
    $data = loginAccounts($query);

    return array_column([...$data['known'], ...$data['results']], 'id');
}

beforeEach(function () {
    $this->yamada = User::factory()->create([
        'name' => '山田　太郎', 'last_name_kana' => 'ヤマダ', 'first_name_kana' => 'タロウ',
        'email' => 'yamada.taro@s-f-k.co.jp', 'employee_code' => 'E-1001', 'worker_code' => '00011',
    ]);
    $this->sato = User::factory()->create([
        'name' => '佐藤　花子', 'last_name_kana' => 'さとう', 'first_name_kana' => 'はなこ',
        'email' => 'hanako@s-f-k.co.jp', 'worker_code' => '00012',
    ]);
    $this->admin = User::factory()->admin()->create(['name' => '管理　一郎', 'email' => 'kanri@s-f-k.co.jp']);
});

it('finds an account by kanji, hiragana, katakana, romaji, ID and ログインID', function (string $search) {
    expect(loginAccountIds(['q' => $search]))->toContain('yamada.taro')->not->toContain('hanako');
})->with([
    'kanji' => '山田',
    'kanji with space' => '山田 太郎',
    'kanji without space' => '山田太郎',
    'hiragana reading' => 'やまだ',
    'hiragana full reading' => 'やまだたろう',
    'katakana' => 'ヤマダ',
    'half-width katakana' => 'ﾔﾏﾀﾞ',
    'romaji' => 'yamada',
    'employee code exact' => 'E-1001',
    'employee code part' => '1001',
    'employee code lower case' => 'e-1001',
    'worker code' => '00011',
    'full-width worker code' => '０００１１',
    'login id' => 'yamada.taro',
    'login id part' => 'taro',
]);

it('finds hiragana readings by katakana', function () {
    expect(loginAccountIds(['q' => 'サトウ']))->toBe(['hanako'])
        ->and(loginAccountIds(['q' => 'hanako']))->toBe(['hanako']);
});

it('puts the closest match first', function () {
    User::factory()->create(['name' => '田中　次郎', 'email' => 'tana@s-f-k.co.jp', 'worker_code' => '000110']);

    // 00011 is the whole 作業員コード of 山田, the start of 田中's
    expect(loginAccountIds(['q' => '00011']))->toBe(['yamada.taro', 'tana']);
});

it('lists every account by reading when nothing is searched', function () {
    // さとう, やまだ, then the accounts without フリガナ by name
    expect(loginAccountIds())->toBe(['hanako', 'yamada.taro', 'kanri']);
});

it('shows only what picks an account', function () {
    $data = loginAccounts(['q' => '山田']);

    expect($data['results'][0])->toBe(['id' => 'yamada.taro', 'name' => '山田　太郎', 'kana' => 'ヤマダ タロウ', 'code' => 'E-1001']);

    $json = $this->getJson('/login/accounts')->getContent();
    expect($json)->not->toContain('@s-f-k.co.jp')
        ->not->toContain('password')
        ->not->toContain('"user_type"')
        ->not->toContain('"email"');
});

it('lists no スーパー管理者 and nobody who may not sign in', function () {
    User::factory()->superAdmin()->create(['name' => 'システム管理者', 'email' => 'root@sfk.co.jp']);
    User::factory()->create(['name' => '退職　者', 'email' => 'left@s-f-k.co.jp', 'employment_status' => EmploymentStatus::Resigned]);
    User::factory()->create(['name' => '休職　者', 'email' => 'leave@s-f-k.co.jp', 'employment_status' => EmploymentStatus::OnLeave]);

    $ids = loginAccountIds();

    expect($ids)->toContain('leave')->not->toContain('root')->not->toContain('left')
        ->and(loginAccountIds(['q' => 'システム']))->toBe([])
        ->and(loginAccountIds(['q' => 'root', 'known' => 'root,left']))->toBe([]);
});

it('drops an account from the list once it may no longer sign in', function () {
    expect(loginAccountIds())->toContain('hanako');

    $this->sato->update(['employment_status' => EmploymentStatus::Retired]);

    expect(loginAccountIds())->not->toContain('hanako')
        ->and(loginAccounts(['known' => 'hanako'])['known'])->toBe([]);
});

it('sees changed names at once through the reference cache', function () {
    config(['core.reference_cache' => true]);
    expect(loginAccountIds(['q' => '鈴木']))->toBe([]);

    $this->sato->update(['name' => '鈴木　花子']);

    expect(loginAccountIds(['q' => '鈴木']))->toBe(['hanako']);
});

it('answers the browser history first, in its order, and only accounts that exist', function () {
    $data = loginAccounts(['known' => 'yamada.taro,ghost,kanri,'.str_repeat('x', 80)]);

    expect(array_column($data['known'], 'id'))->toBe(['yamada.taro', 'kanri'])
        ->and(array_column($data['results'], 'id'))->toBe(['hanako']);

    // a search filters the history too
    $search = loginAccounts(['q' => '山田', 'known' => 'kanri,yamada.taro']);
    expect(array_column($search['known'], 'id'))->toBe(['yamada.taro'])->and($search['results'])->toBe([]);
});

it('pages long lists', function () {
    // distinct ログインIDs (random addresses may share a local part, and such accounts are not listed)
    User::factory()->count(LoginDirectory::PAGE_SIZE)
        ->sequence(fn ($sequence) => ['email' => 'page'.$sequence->index.'@example.test'])
        ->create();

    $first = loginAccounts();
    $second = loginAccounts(['offset' => $first['next']]);

    expect($first['results'])->toHaveCount(LoginDirectory::PAGE_SIZE)
        ->and($first['next'])->toBe(LoginDirectory::PAGE_SIZE)
        ->and($second['results'])->toHaveCount(3)
        ->and($second['next'])->toBeNull()
        ->and(array_intersect(array_column($first['results'], 'id'), array_column($second['results'], 'id')))->toBe([]);
});

it('lists neither of two accounts sharing a ログインID, and signs in neither', function () {
    User::factory()->create(['email' => 'same@one.example', 'password' => 'Login-1234']);
    User::factory()->create(['email' => 'same@two.example', 'password' => 'Login-1234']);

    expect(loginAccountIds(['q' => 'same']))->toBe([])
        ->and(LoginDirectory::resolve('same'))->toBeNull();

    $this->post('/login', ['login' => 'same', 'password' => 'Login-1234'])->assertSessionHasErrors('login');
    $this->assertGuest();
});

it('limits how often the list is asked', function () {
    foreach (range(1, 120) as $request) {
        $this->getJson('/login/accounts');
    }

    $this->getJson('/login/accounts')->assertStatus(429);
});

it('reads the ログインID of an e-mail address', function () {
    expect(LoginId::fromEmail('Yamada.Taro@S-F-K.co.jp'))->toBe('yamada.taro')
        ->and(LoginId::fromEmail('no-at-sign'))->toBe('')
        ->and(LoginId::normalize(' ＴＯＭＹ '))->toBe('tomy')
        ->and(LoginId::isValid('tomy'))->toBeTrue()
        ->and(LoginId::isValid('tomy@s-f-k.co.jp'))->toBeFalse()
        ->and(LoginId::isValid('to my'))->toBeFalse()
        ->and(LoginId::isValid(str_repeat('a', 65)))->toBeFalse();
});

it('keeps the browser history to hints: no password, session or token is stored', function () {
    $history = file_get_contents(base_path('modules/Core/Resources/views/auth/account-history-script.blade.php'));
    // the selector: its markup and its script (in the account pages' cached script, AccountAssets)
    $picker = file_get_contents(base_path('modules/Core/Resources/views/auth/account-picker.blade.php'))
        .file_get_contents(base_path('modules/Core/Resources/views/auth/account-picker-script.blade.php'));

    // what the history stores: ログインID, last, count, pinned
    expect($history)->toContain('JSON.stringify({ v: VERSION, accounts: accounts.slice(0, MAX) })')
        ->toContain('JSON.stringify({ id: String(id).toLowerCase(), remember: remember === true })')
        ->and(preg_match_all('/(localStorage|sessionStorage|setItem)/', $picker))->toBe(0)
        // the only thing the form gives the history: the ログインID and the remember choice
        ->and($picker)->toContain('history?.pending(id, remember.checked);')
        // the password field is only cleared or checked for emptiness, never read into anything
        ->and(preg_replace("/password\\.value (= ''|=== '')/", '', $picker))->not->toContain('password.value')
        ->and($picker)->not->toMatch('/pending\([^)]*password/');
});

it('shows a browser that never signed in no names until something is typed (user 2026-12-10)', function () {
    // the selector: its markup and its script (in the account pages' cached script, AccountAssets)
    $picker = file_get_contents(base_path('modules/Core/Resources/views/auth/account-picker.blade.php'))
        .file_get_contents(base_path('modules/Core/Resources/views/auth/account-picker-script.blade.php'));

    // no history and nothing typed: the list is not even asked for, and nothing is drawn in it
    expect($picker)->toContain("if (state.query === '' && known.length === 0) {")
        ->toContain("if (!hasHistory && state.query === '') {");
});
