<?php

/*
 * 「このレコードは更新されました」 (user 2026-12-18): a record open in user A's browser (record page or edit page) learns
 * through the page pulse — cache only, signed per user and record — that user B saved or deleted it (RecordPulse,
 * Concerns\Records\RecordWatch, core::filament.record-watch-script).
 */

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Core\Application\Notifications\NotificationPulse;
use Modules\Core\Application\Realtime\RecordPulse;
use Modules\Core\Filament\Support\ThemeAssets;
use Modules\MasterData\Models\Partner;
use Modules\Orders\Filament\Resources\Orders\Pages\EditOrder;
use Modules\Orders\Filament\Resources\Orders\Pages\ViewOrder;
use Modules\Orders\Models\Order;

beforeEach(function () {
    $this->a = User::factory()->superAdmin()->create(['name' => '青木']);
    $this->b = User::factory()->superAdmin()->create(['name' => '馬場']);
    $customer = Partner::query()->create(['name' => '得意先株式会社', 'short_name' => '得意先', 'is_customer' => true]);
    $this->order = Order::query()->create(['customer_id' => $customer->id, 'quantity' => '1000']);
    // the page pulse of a user, sending the records the page watches
    $this->pulse = fn (User $user, string $watched) => $this->getJson(NotificationPulse::url($user->id).'?r='.urlencode($watched))->assertOk()->json('x.r');
    $this->marker = function (string $html): array {
        preg_match('/data-sfk-record-watch="([^"]+)" data-version="([^"]*)" data-user="(\d+)"\s+data-kind="(\w+)"/', $html, $match);

        return array_slice($match, 1);
    };
});

it('marks the record and edit pages with the record, the version they opened with and the user', function () {
    $this->actingAs($this->a);
    $key = RecordPulse::watchKey($this->a->id, $this->order);

    [$watched, $version, $user, $kind] = ($this->marker)(Livewire::test(ViewOrder::class, ['record' => $this->order->getRouteKey()])->html());
    expect($watched)->toBe($key)->and($version)->toBe(RecordPulse::version($this->order))->and($version)->not->toBe('')->and($user)->toBe((string) $this->a->id)->and($kind)->toBe('view');

    // the edit page keeps the version it opened with, even drawn again after someone else's save: its form holds that copy
    $edit = Livewire::test(EditOrder::class, ['record' => $this->order->getRouteKey()]);
    expect(($this->marker)($edit->html())[3])->toBe('edit')
        ->and(($this->marker)($edit->html())[1])->toBe($version);
    $this->actingAs($this->b);
    $this->order->update(['quantity' => '2000']);
    $this->actingAs($this->a);
    $edit->call('$refresh');
    expect(($this->marker)($edit->html())[1])->toBe($version)
        ->and(RecordPulse::version($this->order))->not->toBe($version);
});

it('answers A\'s pulse with B\'s save, B\'s name and the time', function () {
    $key = RecordPulse::watchKey($this->a->id, $this->order);
    // created without a signed-in user (e.g. an import): a stamp without a name
    expect(($this->pulse)($this->a, $key)['orders:'.$this->order->id]['by'])->toBeNull();

    $this->actingAs($this->b);
    $this->travelTo(now()->setTime(14, 5));
    Order::query()->findOrFail($this->order->id)->update(['quantity' => '2000']);

    $stamp = ($this->pulse)($this->a, $key)['orders:'.$this->order->id];
    expect($stamp['by'])->toBe($this->b->id)
        ->and($stamp['n'])->toBe('馬場')
        ->and($stamp['t'])->toBe('14:05')
        ->and($stamp['d'])->toBeFalse()
        ->and($stamp['v'])->toBe(RecordPulse::version($this->order));

    // a new version on every save
    Order::query()->findOrFail($this->order->id)->update(['quantity' => '3000']);
    expect(($this->pulse)($this->a, $key)['orders:'.$this->order->id]['v'])->not->toBe($stamp['v']);
    $this->travelBack();
});

it('tells of a delete', function () {
    $key = RecordPulse::watchKey($this->a->id, $this->order);
    $this->actingAs($this->b);
    Order::query()->findOrFail($this->order->id)->delete();

    expect(($this->pulse)($this->a, $key)['orders:'.$this->order->id]['d'])->toBeTrue();
});

it('gives a record\'s stamp only to the user it was signed for, and stamps nothing rolled back', function () {
    $this->actingAs($this->b);
    $this->order->update(['quantity' => '2000']);

    // B's signature on A's pulse, a forged one, another record with A's signature of the first
    $forB = RecordPulse::watchKey($this->b->id, $this->order);
    expect(($this->pulse)($this->a, $forB))->toBeNull()
        ->and(($this->pulse)($this->a, 'orders:'.$this->order->id.':'.str_repeat('0', 32)))->toBeNull()
        ->and(($this->pulse)($this->a, str_replace('orders:'.$this->order->id.':', 'orders:999:', RecordPulse::watchKey($this->a->id, $this->order))))->toBeNull();

    $before = RecordPulse::version($this->order);
    try {
        DB::transaction(function (): void {
            $this->order->update(['quantity' => '9']);
            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }
    expect(RecordPulse::version($this->order))->toBe($before);
});

it('sends the open records with the pulse and shows the notice in every panel\'s script', function () {
    $js = ThemeAssets::bundle()['js'];

    expect($js)->toContain("query.push('r=' + encodeURIComponent(")
        ->and($js)->toContain('このレコードは更新されました')
        ->and($js)->toContain('このまま保存すると、その変更を上書きします。')
        ->and($js)->toContain('このレコードは削除されました');
});
