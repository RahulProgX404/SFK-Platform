<?php

/*
 * The empty and no-results states of an app list (Core ListEmptyState, user 2026-12-16), on 04. 受注入力: why the list is
 * empty (first use, search, 絞り込む, access) with one next step, and a misspelled search shown for its corrected words.
 */

use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Core\Application\Apps\AppLifecycle;
use Modules\Core\Application\Export\ListCsvExport;
use Modules\Core\Application\Records\RecordDeletion;
use Modules\Core\Domain\Apps\AppAbility;
use Modules\Core\Domain\Apps\AppStatus;
use Modules\Core\Domain\Apps\PermissionSubject;
use Modules\Core\Models\AppListView;
use Modules\Core\Models\BusinessApp;
use Modules\Core\Models\Space;
use Modules\MasterData\Models\Partner;
use Modules\Orders\Filament\Resources\Orders\OrderResource;
use Modules\Orders\Filament\Resources\Orders\Pages\ListOrders;
use Modules\Orders\Models\Order;

function statesOrderApp(): BusinessApp
{
    app(AppLifecycle::class)->syncWithCode(['order-entry' => '04. 受注入力'], ['order-entry' => OrderResource::appSettingDefaults()]);
    $space = Space::query()->firstOrCreate(['panel_id' => 'erp', 'name' => '営業スペース']);
    $app = BusinessApp::query()->where('code', 'order-entry')->sole();
    $app->forceFill(['status' => AppStatus::Published])->save();
    $app->spaces()->syncWithoutDetaching([$space->id]);

    return $app;
}

function statesOrder(string $product): Order
{
    $customer = Partner::query()->create(['name' => '状態テスト商事'.Str::random(4), 'short_name' => '状態', 'is_customer' => true]);

    return Order::query()->create(['customer_id' => $customer->id, 'quantity' => '1000', 'product_name' => $product]);
}

function statesOrderView(string $name): string
{
    return (string) AppListView::query()->where('name', $name)->value('id');
}

beforeEach(function () {
    Filament::setCurrentPanel('erp');
    $this->admin = User::factory()->superAdmin()->create();
    statesOrderApp();
});

it('shows a misspelled search for its corrected words and offers the search as typed', function () {
    $headphones = statesOrder('Headphones');
    statesOrder('Speakers');
    $this->actingAs($this->admin);

    $list = Livewire::test(ListOrders::class);
    $list->set('listView', statesOrderView('受注一覧'))
        ->searchTable('hedphones')
        ->assertCanSeeTableRecords([$headphones])
        ->assertSet('searchTypedAs', 'hedphones')
        ->assertSeeHtml('「hedphones」に一致するレコードがなかったため、近い表記の<strong>「Headphones」</strong>で検索しました。')
        ->assertSee('「hedphones」のまま検索する')
        ->assertSee('検索を解除');

    $list->call('searchAsTyped')
        ->assertSet('tableSearch', 'hedphones')
        ->assertCanNotSeeTableRecords([$headphones])
        ->assertSee('条件に合うレコードはありません')
        ->assertSee('条件を解除するか、ほかの一覧に切り替えてください。');

    $list->call('clearListSearch')->assertSet('tableSearch', '')->assertCanSeeTableRecords([$headphones]);
});

it('says only that nothing matches the conditions when the 一覧\'s conditions hide every record, without 絞り込みを解除 (user 2026-12-16)', function () {
    statesOrder('Headphones'); // nobody's 担当: not in 自分が担当の受注一覧, the first 一覧
    $this->actingAs($this->admin);

    Livewire::test(ListOrders::class)
        ->assertSee('条件に合うレコードはありません')
        ->assertSee('条件を解除するか、ほかの一覧に切り替えてください。')
        ->assertDontSee('絞り込みを解除')
        ->assertDontSee('まだレコードがありません');
});

it('says only that nothing matches the conditions when a search found nothing (user 2026-12-16)', function () {
    statesOrder('Headphones');
    $this->actingAs($this->admin);

    $list = Livewire::test(ListOrders::class);
    $list->set('listView', statesOrderView('受注一覧'))
        ->searchTable('zzzzqqqq')
        ->assertSet('searchTypedAs', null)
        ->assertSee('条件に合うレコードはありません')
        ->assertSee('条件を解除するか、ほかの一覧に切り替えてください。')
        ->assertDontSee('絞り込みを解除')
        ->assertSee('検索を解除');
});

it('says the app has no records yet and offers to add the first one', function () {
    $this->actingAs($this->admin);

    Livewire::test(ListOrders::class)
        ->assertSee('まだレコードがありません')
        ->assertSee('「'.OrderResource::displayName().'」に最初のレコードを登録すると')
        ->assertSee('レコードを登録する')
        ->assertDontSee('条件に合うレコードはありません');
});

it('tells a user who may only view an empty list why it is empty, and lets them ask for access', function () {
    $admin = $this->admin;
    $app = BusinessApp::query()->where('code', 'order-entry')->sole();
    $columns = [];
    foreach (AppAbility::cases() as $ability) {
        $columns[$ability->column()] = $ability === AppAbility::View;
    }
    $app->permissions()->create(['subject_type' => PermissionSubject::Everyone, ...$columns]);
    $viewer = grantDashboards(User::factory()->create(), 'erp');
    $app->spaces->first()?->users()->attach($viewer);
    BusinessApp::forgetCached();
    Space::forgetCached();

    $this->actingAs($viewer);
    Livewire::test(ListOrders::class)
        ->assertSee('このアプリにレコードを登録する権限がないため')
        ->assertSee('権限を依頼する')
        ->assertDontSee('レコードを登録する</span>', false)
        ->callTableAction('emptyRequestAccess')
        ->assertNotified('権限を依頼しました');

    expect(DatabaseNotification::query()->where('notifiable_id', $admin->id)->count())->toBe(1);
});

it('never gives a list page a property and a method of the same name (wire:click would read the property)', function () {
    // our own members (Core and the app); Filament's own pairs (isTableLoaded …) are never called from our markup
    $ours = fn (ReflectionProperty|ReflectionMethod $member): bool => str_starts_with($member->getDeclaringClass()->getName(), 'Modules\\');
    $class = new ReflectionClass(ListOrders::class);
    $properties = array_map(fn (ReflectionProperty $property): string => $property->getName(), array_filter($class->getProperties(ReflectionProperty::IS_PUBLIC), $ours));
    $methods = array_map(fn (ReflectionMethod $method): string => $method->getName(), array_filter($class->getMethods(ReflectionMethod::IS_PUBLIC), $ours));

    expect(array_values(array_intersect($properties, $methods)))->toBe([]);
});

/*
 * Speed of the dialogs (user 2026-12-16: opening / closing a dialog must not wait): closing one draws nothing again,
 * the 削除 dialog reads the foreign keys once and counts the references in one query, ファイルに書き出す streams one query.
 */

it('closes a dialog without drawing the list again (Core QuietModalClose)', function () {
    $this->actingAs($this->admin);
    $order = statesOrder('ダイアログ封筒');
    $lastEffects = function ($testable): array {
        $state = (new ReflectionProperty($testable, 'lastState'))->getValue($testable);

        return $state->getEffects();
    };

    $page = Livewire::test(ListOrders::class)
        ->set('listView', statesOrderView('受注一覧'))
        ->mountAction(TestAction::make('delete')->table($order))
        ->assertActionMounted(TestAction::make('delete')->table($order));

    $page->call('unmountAction');

    expect($page->get('mountedActions'))->toBe([])
        ->and($lastEffects($page))->not->toHaveKey('html');

    // an action that ran still draws the list again
    $page->mountAction(TestAction::make('delete')->table($order))->callMountedAction();
    expect($lastEffects($page))->toHaveKey('html')
        ->and(Order::query()->whereKey($order->id)->exists())->toBeFalse();
});

it('reads the foreign keys of the 削除 warning once and counts every reference in one query', function () {
    $this->actingAs($this->admin);
    $order = statesOrder('参照封筒');
    $deletion = app(RecordDeletion::class);
    $deletion->impact(Order::class, [$order->id]); // the foreign keys are cached by the first

    DB::enableQueryLog();
    $impact = app(RecordDeletion::class)->impact(Order::class, [$order->id]);
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    expect($impact)->toBe([])
        ->and(array_filter($queries, fn (string $sql): bool => str_contains(strtolower($sql), 'sqlite_master') || str_contains($sql, 'pg_constraint') || str_contains($sql, 'pragma')))->toBe([])
        ->and(count(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'count('))))->toBe(1);
});

it('writes 「ファイルに書き出す」 with one query, without the list\'s relations', function () {
    $this->actingAs($this->admin);
    foreach (range(1, 3) as $i) {
        statesOrder('書き出し封筒'.$i);
    }

    $columns = ['id' => 'レコード番号', 'product_name' => '品名'];
    $query = OrderResource::getEloquentQuery()->with(['customer', 'assignees']);
    DB::enableQueryLog();
    ob_start();
    app(ListCsvExport::class)->download($query, $columns, '04. 受注入力')->sendContent();
    $csv = (string) ob_get_clean();
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect(count($queries))->toBe(1)
        ->and($csv)->toContain('書き出し封筒1')->toContain('書き出し封筒3');
});
