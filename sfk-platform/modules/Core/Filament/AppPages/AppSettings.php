<?php

declare(strict_types=1);

namespace Modules\Core\Filament\AppPages;

use App\Models\User;
use Filament\Resources\Pages\Page;
use LogicException;
use Modules\Core\Access\AppAccess;
use Modules\Core\Application\Apps\AppLifecycle;
use Modules\Core\Filament\AppPages\Concerns\HasAppChrome;
use Modules\Core\Filament\AppPages\Concerns\ManagesDocuments;
use Modules\Core\Filament\AppResource;
use Modules\Core\Filament\Support\Done;
use Modules\Core\Models\BusinessApp;

/**
 * アプリの設定 → 設定 of an app (legacy App settings tab, administrators only; register it as the resource's
 * `settings` page): アプリ名 (user 2026-11-09: the name shown everywhere, AppLifecycle::rename()), アクセス権 (the app's
 * permissions) and 高度な設定 → その他の設定 with インライン編集, コメント,
 * 「レコードの再利用」, 「変更履歴」 and 一括削除 (all on by default). Changes apply when saved.
 * The same page holds the tab 帳票出力 (?tab=documents, ManagesDocuments): 帳票テンプレート, their designer and 出力設定.
 */
abstract class AppSettings extends Page
{
    use HasAppChrome;
    use ManagesDocuments;

    protected string $view = 'core::filament.app-settings';

    /** アプリ名 */
    public string $appTitle = '';

    /** その他の設定: インライン編集 (pencil and × on the list rows) */
    public bool $inlineEditEnabled = true;

    /** その他の設定: コメント */
    public bool $commentsEnabled = true;

    /** その他の設定: レコードを再利用する */
    public bool $duplicateEnabled = true;

    /** その他の設定: 変更履歴を記録する */
    public bool $historyEnabled = true;

    /** その他の設定: 一括削除 */
    public bool $bulkDeleteEnabled = true;

    public static function canAccess(array $parameters = []): bool
    {
        $user = auth()->user();

        $app = static::appModel();

        // the app's administrators: administrators and アプリ管理 of this app
        return $user instanceof User && $app !== null && AppAccess::manages($user, $app->code);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $app = $this->app();
        $this->appTitle = $app->name;
        $this->inlineEditEnabled = $app->inline_edit_enabled;
        $this->commentsEnabled = $app->record_comments_enabled;
        $this->duplicateEnabled = $app->record_duplicate_enabled;
        $this->historyEnabled = $app->record_history_enabled;
        $this->bulkDeleteEnabled = $app->bulk_delete_enabled;
    }

    public function appPageKind(): string
    {
        return 'settings';
    }

    public function settingsTab(): string
    {
        return $this->isDocumentsTab() ? 'documents' : 'settings';
    }

    public function getTitle(): string
    {
        return 'アプリの設定';
    }

    public function permissionsUrl(): ?string
    {
        return $this->appPermissionsUrl($this->app());
    }

    /**
     * How much each アクセス権 holds: rows of the アプリ permissions, レコード settings, fields with フィールド settings.
     *
     * @return array{app: int, records: int, fields: int}
     */
    public function accessCounts(): array
    {
        $app = $this->app();

        return [
            'app' => $app->permissions()->count(),
            'records' => $app->recordRules()->count(),
            'fields' => $app->fieldPermissions()->distinct()->count('field'),
        ];
    }

    /** アクセス権 → レコード / フィールド (null where the app is not in this dashboard's settings). */
    public function accessUrl(string $page): ?string
    {
        return $this->appAccessUrl($this->app(), $page);
    }

    /** The name the app is built with (AppResource::appName()): what 「元の名前に戻す」 gives back. */
    public function codeName(): string
    {
        $resource = static::getResource();

        return is_subclass_of($resource, AppResource::class) ? $resource::appName() : $this->app()->name;
    }

    public function hasCustomName(): bool
    {
        return $this->app()->name_customized;
    }

    /** アプリ名 → 保存: shown everywhere at once (the page is reloaded, so the sidebar and the title follow). */
    public function saveName(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate(['appTitle' => ['nullable', 'string', 'max:64']], [], ['appTitle' => 'アプリ名']);

        $this->rename($this->appTitle);
    }

    /** 元の名前に戻す */
    public function resetName(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->rename(null);
    }

    /** その他の設定 → 保存 */
    public function saveMisc(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->app()->forceFill([
            'inline_edit_enabled' => $this->inlineEditEnabled,
            'record_comments_enabled' => $this->commentsEnabled,
            'record_duplicate_enabled' => $this->duplicateEnabled,
            'record_history_enabled' => $this->historyEnabled,
            'bulk_delete_enabled' => $this->bulkDeleteEnabled,
        ])->save();

        Done::make('設定を保存しました', '保存が完了し、このアプリを使う全員に反映されます。')->send();
    }

    private function rename(?string $name): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $app = app(AppLifecycle::class)->rename($this->app(), $name, $this->codeName(), $user);
        $this->appTitle = $app->name;

        Done::make('アプリ名を保存しました', 'サイドバー・画面の見出し・通知の名前が新しくなります。', '元の名前にはいつでも戻せます。')->send();
        $this->redirect(static::getUrl());
    }

    protected function app(): BusinessApp
    {
        return static::appModel() ?? throw new LogicException('The app is not registered.');
    }

    protected static function appModel(): ?BusinessApp
    {
        $resource = static::getResource();

        return is_subclass_of($resource, AppResource::class) ? $resource::app() : null;
    }
}
