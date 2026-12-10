<?php

declare(strict_types=1);

namespace Modules\Settings\Filament\Resources\PortalNotices\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use Modules\Settings\Filament\Concerns\HasCommonChrome;
use Modules\Settings\Filament\Resources\PortalNotices\PortalNoticeResource;

/** 共通管理 → お知らせ: the list, お知らせを追加 / 編集 in a dialog (/portal opens it with ?action=create). */
final class ManagePortalNotices extends ManageRecords
{
    use HasCommonChrome;

    protected static string $resource = PortalNoticeResource::class;

    protected static ?string $title = 'お知らせ';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('お知らせを追加')
                ->icon(Heroicon::OutlinedPlus)
                ->modalWidth('5xl'),
        ];
    }

    public function commonPageKind(): string
    {
        return 'list';
    }
}
