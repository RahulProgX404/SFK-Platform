<?php

declare(strict_types=1);

namespace Modules\Sales\Filament\Resources\Sales\Schemas;

use App\Models\User;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Access\AppAccess;
use Modules\Core\Domain\Billing\ClosingDay;
use Modules\Core\Domain\Money\RoundingMode;
use Modules\Core\Domain\Money\UnitPrice;
use Modules\Core\Domain\Tax\TaxRate;
use Modules\Core\Filament\Records\RecordTable;
use Modules\Core\Filament\Support\AppFormat;
use Modules\Core\Filament\Support\FieldTip;
use Modules\MasterData\Filament\Resources\Partners\PartnerResource;
use Modules\MasterData\Models\Partner;
use Modules\Orders\Filament\Resources\Orders\OrderResource;
use Modules\Orders\Models\Order;
use Modules\Sales\Application\Sales\SaleOrderTotals;
use Modules\Sales\Domain\Sales\SaleCheck;
use Modules\Sales\Domain\Sales\SaleChecks;
use Modules\Sales\Domain\Sales\SaleChoices;
use Modules\Sales\Filament\Resources\Sales\SaleLayout;
use Modules\Sales\Filament\Resources\Sales\SaleResource;
use Modules\Sales\Models\Sale;
use Modules\Sales\Models\SaleAllocation;

/**
 * Create / edit form of 06. 売上入力, laid out like the legacy form (SaleLayout), with the legacy Customine behaviour:
 *
 * - 売上先: 得意先 only, newest first (lookup filter, BR-MD-02); its 請求締日, 納品書送付先 / 請求書送付先 and addresses are
 *   shown from the master (copied on save).
 * - 請求日付 is shown and required only for 随時請求 — the customer's closing day or 請求締日変更 (page 20, BR-SA-06).
 * - 郵便番号(手動) / 納品先住所(手動) can be typed only with 「その他の送付先を入力 する」 (page 23, BR-SA-07).
 * - 売上金額 = 売上単価 × 売上数量 when either changes, in whole yen by the customer's 端数区分, still editable (page 24,
 *   BR-SA-05); 消費税 / 売上金額(税込) follow (BR-TX-05).
 * - 注番: chosen once 売上先 is (page 21), jobs with 売上残数量 ≥ 1, newest first (lookup filter, BR-SA-01); choosing
 *   one copies 品名, 見積原価合計, 見積経費 (= 見積利益) and 担当者, and shows the job's figures. 品名 can be changed by
 *   administrators only (page 23).
 * - A fully sold job, 売上数量 over 売上残数量 or 売上金額 over the job's warn while the form is filled in (page 2).
 * - The legacy 吹き出し of 注番 / 品名 / 税率 (page 21) and 請求締日変更 (page 20) (FieldTip).
 * - 編集 (可 / 不可, BR-SA-16) is set by administrators only.
 */
final class SaleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components(SaleLayout::components(self::input(...), withFooter: false, withDeveloperFields: self::actor()?->isSuperAdmin() ?? false));
    }

    /** The app's administrators: administrators and アプリ管理 of 06. 売上入力 (AppAccess::manages()). */
    public static function isAdministrator(): bool
    {
        return AppAccess::manages(self::actor(), SaleResource::appCode());
    }

    private static function input(string $name): ?Component
    {
        $label = SaleLayout::label($name);
        $customer = fn (Get $get): ?Partner => self::partner($get('customer_id'));
        $order = fn (Get $get): ?Order => self::order($get('order_id'));
        $entry = fn (callable $state): TextEntry => TextEntry::make($name)->label($label)->placeholder('')->state($state);

        return match ($name) {
            'kind' => Radio::make($name)->label($label)->options(SaleChoices::options(SaleChoices::KINDS))->default(SaleChoices::KIND_NORMAL)
                ->required()->inline(),
            'sold_on' => DatePicker::make($name)->label($label)->required()->default(fn (): string => now()->toDateString()),
            'sales_number' => TextInput::make($name)->label($label)->disabled()->dehydrated(false),
            'customer_id' => Select::make($name)
                ->label($label)
                ->relationship('customer', 'name', fn (Builder $query): Builder => PartnerResource::visibleOr($query->where('is_customer', true), SaleResource::getEloquentQuery()->select('sales.customer_id'))->orderByDesc('id'))
                ->searchable(['name', 'short_name', 'name_kana'])
                ->preload()
                ->placeholder('-----')
                ->required()
                ->live(),
            'closing_day' => $entry(fn (Get $get, ?Sale $record): ?string => self::closingDay($get, $record)),
            'closing_day_override' => FieldTip::add(Select::make($name)->label($label)->placeholder('-----')
                ->options(SaleChoices::options(SaleChoices::CLOSING_DAY_OVERRIDES))->native(false)->live(),
                '随時請求の場合は選択してください。随時請求の場合は請求日付の指定が必要になります。'),
            'billing_date' => DatePicker::make($name)->label($label)
                ->visible(fn (Get $get, ?Sale $record): bool => self::isAdHoc($get, $record))
                ->required(fn (Get $get, ?Sale $record): bool => self::isAdHoc($get, $record)),
            'delivery_due_on' => DatePicker::make($name)->label($label)->required(),
            'delivery_note_recipient' => $entry(fn (Get $get): ?string => $customer($get)?->delivery_note_recipient->value),
            'invoice_recipient' => $entry(fn (Get $get): ?string => $customer($get)?->invoice_recipient->value),
            'other_address' => CheckboxList::make($name)->label($label)->options(['する' => 'する'])
                ->formatStateUsing(fn (mixed $state): array => $state === true || $state === 1 || $state === '1' ? ['する'] : (is_array($state) ? $state : []))
                ->dehydrateStateUsing(fn (mixed $state): bool => in_array('する', (array) $state, true))
                ->live(),
            'manual_postal_code' => TextInput::make($name)->label($label)->maxLength(8)->regex('/^\d{3}-?\d{4}$/')
                ->disabled(fn (Get $get): bool => ! self::manualAddress($get)),
            'manual_address' => TextInput::make($name)->label($label)->maxLength(255)->disabled(fn (Get $get): bool => ! self::manualAddress($get)),
            'parent_postal_code' => $entry(fn (Get $get): ?string => $customer($get)?->getAttribute('parent_postal_code')),
            'parent_address' => $entry(fn (Get $get): ?string => $customer($get)?->getAttribute('parent_address')),
            'customer_postal_code' => $entry(fn (Get $get): ?string => $customer($get)?->getAttribute('postal_code')),
            'customer_address' => $entry(fn (Get $get): ?string => $customer($get)?->getAttribute('address')),
            'quantity' => TextInput::make($name)->label($label)->numeric()->step('any')->rule('decimal:0,4')->minValue(-999999999999)->maxValue(999999999999)
                ->live(onBlur: true)->afterStateUpdated(function (Get $get, Set $set, ?Sale $record): void {
                    self::fillAmount($get, $set);
                    self::warn($get, $record, [SaleCheck::QuantityOverRemaining, SaleCheck::AmountOverPlanned]);
                }),
            'unit' => Select::make($name)->label($label)->placeholder('-----')->options(SaleChoices::options(SaleChoices::UNITS))
                ->default(SaleChoices::DEFAULT_UNIT)->native(false),
            'unit_price' => TextInput::make($name)->label($label)->numeric()->step('any')->rule('decimal:0,4')->minValue(-9999999999)->maxValue(9999999999)
                ->prefix('¥')->live(onBlur: true)->afterStateUpdated(function (Get $get, Set $set, ?Sale $record): void {
                    self::fillAmount($get, $set);
                    self::warn($get, $record, [SaleCheck::AmountOverPlanned]);
                }),
            'amount' => TextInput::make($name)->label($label)->numeric()->integer()->required()->minValue(-99999999999)->maxValue(99999999999)
                ->prefix('¥')->live(onBlur: true)->afterStateUpdated(fn (Get $get, ?Sale $record) => self::warn($get, $record, [SaleCheck::AmountOverPlanned])),
            'tax_rate' => FieldTip::add(Select::make($name)->label($label)->options(array_combine(
                array_map(fn (TaxRate $rate): string => $rate->value, TaxRate::cases()),
                array_map(fn (TaxRate $rate): string => $rate->value, TaxRate::cases()),
            ))->default(TaxRate::Standard->value)->required()->native(false)->live(),
                '初期値は10%です。切手やはがき等の非課税対象品は「非課税」を選択してください。'),
            'tax' => $entry(fn (Get $get, ?Sale $record): string => AppFormat::yen(self::tax($get, $record))),
            'amount_with_tax' => $entry(fn (Get $get, ?Sale $record): string => AppFormat::yen((int) $get('amount') + self::tax($get, $record))),
            'estimated_cost', 'estimated_expense' => TextInput::make($name)->label($label)->numeric()->integer()
                ->minValue(-99999999999)->maxValue(99999999999)->prefix('¥'),
            'summary' => TextInput::make($name)->label($label)->maxLength(255),
            'order_id' => FieldTip::add(Select::make($name)
                ->label($label)
                ->relationship('order', 'order_number', fn (Builder $query, ?Sale $record): Builder => OrderResource::visibleOr($query, SaleResource::getEloquentQuery()->select('sales.order_id'))
                    ->where(fn (Builder $q): Builder => $q->where('sales_remaining', '>=', 1)->when($record?->order_id !== null, fn (Builder $q): Builder => $q->orWhereKey($record?->order_id)))
                    ->orderByDesc('id'))
                ->searchable(['order_number', 'product_name'])
                ->preload()
                ->optionsLimit(100)
                ->placeholder('-----')
                ->disabled(fn (Get $get): bool => blank($get('customer_id')))
                ->live()
                ->afterStateUpdated(function (Get $get, Set $set, ?Sale $record): void {
                    self::copyOrder($get, $set);
                    self::warn($get, $record, [SaleCheck::FullySold, SaleCheck::AmountOverPlanned]);
                }), '売上先を入力しないと注番の選択はできません。'),
            'order_customer' => $entry(fn (Get $get): ?string => $order($get)?->customer?->name),
            'product_name' => FieldTip::add(TextInput::make($name)->label($label)->maxLength(255)
                ->disabled(fn (Get $get): bool => ! self::isAdministrator() && filled($get('order_id')))
                ->dehydrated(), '管理者のみ編集可能となっています。'),
            'assignees' => Select::make($name)->label($label)->placeholder('-----')->relationship('assignees', 'name')->multiple()->searchable()->preload(),
            'order_quantity' => $entry(fn (Get $get): string => AppFormat::number($order($get)?->quantity)),
            'order_sold_quantity' => $entry(fn (Get $get): string => AppFormat::number($order($get)?->getAttribute('sold_quantity'))),
            'order_remaining' => $entry(fn (Get $get): string => AppFormat::number($order($get)?->getAttribute('sales_remaining'))),
            'order_sales_amount' => $entry(fn (Get $get): string => AppFormat::yen($order($get)?->sales_amount)),
            'is_fsc' => $entry(fn (Get $get): string => $order($get)?->is_fsc === true ? SaleChoices::FSC_CODE : ''),
            'order_sold_amount' => $entry(fn (Get $get): string => AppFormat::yen($order($get)?->getAttribute('sold_amount'))),
            'allocations' => self::allocations(),
            'needs' => CheckboxList::make($name)->label($label)->options(SaleChoices::options(SaleChoices::NEEDS))->columns(4),
            'handover' => CheckboxList::make($name)->label($label)->options(SaleChoices::options(SaleChoices::HANDOVERS))->columns(3),
            'delivered' => $entry(fn (?Sale $record): string => $record?->delivery_note_id !== null ? '済' : ''),
            'delivery_note_id' => $entry(fn (?Sale $record): ?string => $record?->deliveryNote?->number),
            'invoiced' => $entry(fn (?Sale $record): string => $record?->invoice_id !== null ? '済' : ''),
            'invoice_id' => $entry(fn (?Sale $record): ?string => $record?->invoice?->number),
            'locked' => Radio::make($name)->label($label)->options(['可' => '可', '不可' => '不可'])->inline()
                ->formatStateUsing(fn (mixed $state): string => $state === true || $state === 1 || $state === '1' ? '不可' : '可')
                ->dehydrateStateUsing(fn (mixed $state): bool => $state === '不可')
                ->default('可')
                ->disabled(fn (): bool => ! self::isAdministrator()),
            'postal_code_p' => $entry(fn (?Sale $record): ?string => $record?->deliveryAddress()['postal_code']),
            'address_p' => $entry(fn (?Sale $record): ?string => $record?->deliveryAddress()['address']),
            'customer_code' => $entry(fn (Get $get): ?string => $customer($get)?->code),
            'customer_rounding' => $entry(fn (Get $get, ?Sale $record): string => self::rounding($get, $record)->value),
            'effective_closing_day' => $entry(fn (Get $get, ?Sale $record): ?string => self::effectiveClosingDay($get, $record)?->value),
            'billing_month' => $entry(fn (?Sale $record): string => AppFormat::month($record?->billing_month)),
            'sales_month' => $entry(fn (Get $get): string => filled($get('sold_on')) ? substr((string) $get('sold_on'), 0, 4).'年'.substr((string) $get('sold_on'), 5, 2).'月' : ''),
            'legacy_id' => TextInput::make($name)->label($label)->numeric()->integer()->minValue(1)->unique(ignoreRecord: true),
            default => null,
        };
    }

    /** 按分: 担当者(按分), 割合 (%), 売上金額(按分) = 売上金額 × 割合 / 100. */
    private static function allocations(): Component
    {
        return RecordTable::form(
            Repeater::make('allocations')->label(SaleLayout::label('allocations'))->relationship('allocations')->orderColumn('sort'),
            [[SaleLayout::label('allocation_user'), 344], [SaleLayout::label('allocation_ratio'), 89], [SaleLayout::label('allocation_amount'), 193]],
        )->schema([
            Select::make('user_id')->hiddenLabel()->native()->placeholder('-----')->relationship('user', 'name')->preload(),
            TextInput::make('ratio')->hiddenLabel()->numeric()->step('any')->rule('decimal:0,4')->minValue(0)->maxValue(100)->suffix('%')->live(onBlur: true),
            TextEntry::make('allocation_amount')->hiddenLabel()->alignEnd()->placeholder('')
                ->state(fn (Get $get): string => AppFormat::yen(SaleAllocation::share((int) $get('../../amount'), is_scalar($get('ratio')) ? (string) $get('ratio') : null))),
        ]);
    }

    /** 売上金額 = 売上単価 × 売上数量 (whole yen by the customer's 端数区分) once both are there. */
    private static function fillAmount(Get $get, Set $set): void
    {
        $quantity = $get('quantity');
        $price = $get('unit_price');
        if (! is_numeric($quantity) || ! is_numeric($price)) {
            return;
        }

        $set('amount', UnitPrice::amount((string) $quantity, (string) $price, self::rounding($get, null)));
    }

    /** Choosing a job copies 品名, 見積原価合計, 見積経費 and 担当者 (and the customer while none is chosen). */
    private static function copyOrder(Get $get, Set $set): void
    {
        $order = self::order($get('order_id'));
        if ($order === null) {
            return;
        }

        $set('product_name', $order->product_name);
        $set('estimated_cost', $order->estimated_cost_total);
        $set('estimated_expense', $order->estimated_profit);
        $set('assignees', $order->assignees()->pluck('users.id')->map(fn (mixed $id): string => (string) $id)->all());
        if (blank($get('customer_id')) && $order->customer_id !== null) {
            $set('customer_id', (string) $order->customer_id);
        }
    }

    /**
     * The legacy warnings while the form is filled in (Customine 06 page 2: actions 13, 14, 225) for the checks of
     * SaleChecks; saving is then refused for employees (ChecksSale). マイナス処理 is not checked.
     *
     * @param  list<SaleCheck>  $checks
     */
    private static function warn(Get $get, ?Sale $record, array $checks): void
    {
        $order = self::order($get('order_id'));
        if ($order === null) {
            return;
        }

        $figures = app(SaleOrderTotals::class)->withoutSale($order, $record?->id);
        $quantity = $get('quantity');
        $broken = SaleChecks::broken(is_scalar($get('kind')) ? (string) $get('kind') : '', is_numeric($quantity) ? (string) $quantity : null, (int) $get('amount'),
            $figures['remaining'], $figures['sold_amount'], $figures['planned_amount']);
        foreach ($checks as $check) {
            if (in_array($check, $broken, true)) {
                Notification::make()->warning()->title(match ($check) {
                    SaleCheck::FullySold => 'この注番は既に売上済となっています。管理者以外はレコードの保存はできません。',
                    SaleCheck::QuantityOverRemaining => '受注数よりも多い数量で売上を作成できません。',
                    SaleCheck::AmountOverPlanned => '売上合計金額（過去の売上履歴含）が注番に入力された売上金額より大きいです。この状態ではレコード保存できません。',
                })->send();
            }
        }
    }

    private static function tax(Get $get, ?Sale $record): int
    {
        return Sale::taxOf(is_scalar($get('tax_rate')) ? (string) $get('tax_rate') : null, (int) $get('amount'), self::rounding($get, $record));
    }

    /** The record's copy while its customer is unchanged, else the chosen customer's master value. */
    private static function closingDay(Get $get, ?Sale $record): ?string
    {
        if ($record !== null && (int) $record->customer_id === (int) $get('customer_id')) {
            return $record->closing_day;
        }

        return self::partner($get('customer_id'))?->closing_day?->value;
    }

    private static function rounding(Get $get, ?Sale $record): RoundingMode
    {
        if ($record !== null && (int) $record->customer_id === (int) $get('customer_id')) {
            return $record->roundingMode();
        }

        return RoundingMode::fromLabel(self::partner($get('customer_id'))?->rounding?->value);
    }

    private static function effectiveClosingDay(Get $get, ?Sale $record): ?ClosingDay
    {
        return ClosingDay::tryFrom((string) $get('closing_day_override')) ?? ClosingDay::tryFrom((string) self::closingDay($get, $record));
    }

    private static function isAdHoc(Get $get, ?Sale $record): bool
    {
        return self::effectiveClosingDay($get, $record) === ClosingDay::AdHoc;
    }

    private static function manualAddress(Get $get): bool
    {
        $state = $get('other_address');

        return $state === true || in_array('する', (array) $state, true);
    }

    private static function partner(mixed $id): ?Partner
    {
        if (! is_numeric($id)) {
            return null;
        }

        // what the lookups copy: a customer the user may see, or one of the sales they can see (security review 2026-11-14)
        return PartnerResource::visibleOr(Partner::query(), SaleResource::getEloquentQuery()->select('sales.customer_id'))->find((int) $id);
    }

    private static function order(mixed $id): ?Order
    {
        if (! is_numeric($id)) {
            return null;
        }

        return OrderResource::visibleOr(Order::query(), SaleResource::getEloquentQuery()->select('sales.order_id'))->with('customer')->find((int) $id);
    }

    private static function actor(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
