<?php

declare(strict_types=1);

namespace Modules\Core\Filament\AppPages\Concerns\Records;

use App\Models\User;
use Modules\Core\Application\Realtime\RecordPulse;

/**
 * 「このレコードは更新されました」 (user 2026-12-18, Core RecordPulse): the record page and the edit page watch their record
 * and tell the user when someone else saves or deletes it while it is open. The version is the one the page was opened
 * with (kept with the page): the edit page's form still holds that copy even when the page is drawn again.
 *
 * Part of Modules\Core\Filament\AppPages\AppViewRecord and AppEditRecord (marker core::filament.record-watch, drawn by
 * core::filament.app-header).
 */
trait RecordWatch
{
    /** RecordPulse's version of the record when the page opened */
    public ?string $recordWatchVersion = null;

    /** @return array{key: string, version: string, user: int, list: string}|null the marker's data; null = nothing watched */
    public function recordWatch(): ?array
    {
        $user = auth()->user();
        $record = $this->getRecord();
        if (! $user instanceof User || ! $record->exists || (property_exists($this, 'printMode') && $this->printMode === true)) {
            return null;
        }

        $this->recordWatchVersion ??= RecordPulse::version($record);

        return [
            'key' => RecordPulse::watchKey($user->id, $record),
            'version' => $this->recordWatchVersion,
            'user' => $user->id,
            'list' => static::getResource()::getUrl('index'),
        ];
    }
}
