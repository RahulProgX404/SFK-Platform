<?php

declare(strict_types=1);

namespace Modules\Settings\Filament\Resources\PortalNotices;

use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Core\Domain\Portal\PortalNoticeAudience;
use Modules\Core\Filament\Support\RichEditorTools;
use Modules\Core\Models\PortalNotice;
use Modules\Settings\Filament\NavigationGroup;
use Modules\Settings\Filament\Resources\PortalNotices\Pages\ManagePortalNotices;
use UnitEnum;

/**
 * お知らせ of /portal (user, 2026-12-08): administrators add the company's important notices here — 重要 (red mark),
 * 固定 (always first), 掲載開始 / 掲載終了 and 公開先 (user, 2026-12-10): 社内 notices are read by every signed-in employee on
 * /portal (Core PortalNotices, which links here — 管理 / お知らせを追加 — for administrators), 取引先 ones by the
 * 取引先ポータル's accounts on /partner/notices, 全員 ones on both.
 */
final class PortalNoticeResource extends Resource
{
    protected static ?string $model = PortalNotice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Company->value;

    protected static ?string $navigationLabel = 'お知らせ';

    protected static ?string $modelLabel = 'お知らせ';

    protected static ?string $pluralModelLabel = 'お知らせ';

    protected static ?string $slug = 'portal-notices';

    protected static ?int $navigationSort = 1;

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->user_type->isAdministrator();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('title')
                    ->label('タイトル')
                    ->required()
                    ->maxLength(120),
                Radio::make('audience')
                    ->label('公開先')
                    ->options(PortalNoticeAudience::options())
                    ->default(PortalNoticeAudience::Company->value)
                    ->inline()
                    ->required(),
                RichEditor::make('body')
                    ->label('本文')
                    ->tools(RichEditorTools::tools())
                    ->toolbarButtons([
                        ['bold', 'italic', 'underline', 'strike', RichEditorTools::TEXT_COLOR, 'highlight', 'link'],
                        ['h2', 'h3'],
                        ['alignStart', 'alignCenter', 'alignEnd'],
                        ['bulletList', 'orderedList', 'blockquote', 'horizontalRule'],
                        RichEditorTools::TABLE_GROUP,
                        ['undo', 'redo'],
                    ])
                    ->floatingToolbars([])
                    ->fileAttachments(false),
                RichEditorTools::palette(),
                Grid::make(2)->schema([
                    DateTimePicker::make('published_at')
                        ->label('掲載開始')
                        ->seconds(false)
                        ->default(fn () => now()->startOfMinute())
                        ->required(),
                    DateTimePicker::make('expires_at')
                        ->label('掲載終了')
                        ->seconds(false)
                        ->after('published_at'),
                ]),
                Grid::make(2)->schema([
                    Toggle::make('is_important')->label('重要'),
                    Toggle::make('is_pinned')->label('固定'),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('status')
                    ->label('状態')
                    ->state(fn (PortalNotice $record): string => $record->statusLabel())
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        '掲載中' => 'success',
                        '掲載予定' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('published_at')
                    ->label('掲載開始')
                    ->dateTime('Y/m/d H:i')
                    ->sortable(),
                TextColumn::make('title')
                    ->label('タイトル')
                    ->searchable()
                    ->limit(60),
                TextColumn::make('audience')
                    ->label('公開先')
                    ->formatStateUsing(fn (PortalNoticeAudience $state): string => $state->label())
                    ->badge()
                    ->color(fn (PortalNoticeAudience $state): string => match ($state) {
                        PortalNoticeAudience::Company => 'gray',
                        PortalNoticeAudience::Partners => 'warning',
                        PortalNoticeAudience::Everyone => 'info',
                    }),
                IconColumn::make('is_important')
                    ->label('重要')
                    ->boolean()
                    ->alignCenter(),
                IconColumn::make('is_pinned')
                    ->label('固定')
                    ->boolean()
                    ->alignCenter(),
                TextColumn::make('expires_at')
                    ->label('掲載終了')
                    ->dateTime('Y/m/d H:i')
                    ->placeholder('なし')
                    ->sortable(),
                TextColumn::make('creator.name')
                    ->label('作成者')
                    ->placeholder('-'),
            ])
            ->defaultSort('published_at', 'desc')
            ->recordActions([
                EditAction::make()->modalWidth('5xl'),
                DeleteAction::make(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedMegaphone)
            ->emptyStateHeading('お知らせはありません');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePortalNotices::route('/'),
        ];
    }
}
