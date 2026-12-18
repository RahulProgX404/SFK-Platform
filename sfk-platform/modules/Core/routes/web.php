<?php

use Illuminate\Broadcasting\BroadcastController;
use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Controllers\AccountSwitchController;
use Modules\Core\Http\Controllers\DocumentController;
use Modules\Core\Http\Controllers\LoginController;
use Modules\Core\Http\Controllers\MessageSourceController;
use Modules\Core\Http\Controllers\NotificationPulseController;
use Modules\Core\Http\Controllers\PasswordController;
use Modules\Core\Http\Controllers\PortalController;
use Modules\Core\Http\Controllers\SessionStateController;
use Modules\Core\Http\Controllers\ThemeAssetController;
use Modules\Core\Http\Middleware\EnsurePasswordIsChanged;
use Modules\Core\Http\Middleware\SignedOutElsewhere;

// The panels' stylesheet and script and Filament's stylesheet (versioned, kept by the browser) — the same for everyone,
// so without the web middleware: no session, no signed-in user, no database.
Route::withoutMiddleware('web')->group(function (): void {
    Route::get('core/theme.css', [ThemeAssetController::class, 'css'])->name('core.theme.css');
    Route::get('core/theme.js', [ThemeAssetController::class, 'js'])->name('core.theme.js');
    Route::get('core/filament.css', [ThemeAssetController::class, 'filament'])->name('core.filament.css');
    // the states of every screen (StateAssets): error box, offline, slow network, skeletons, session, drafts — and its motion
    Route::get('core/{file}', [ThemeAssetController::class, 'states'])
        ->where('file', '(states|motion)\.(js|css)')
        ->name('core.states.asset');
    // the account pages' stylesheet and script (AccountAssets): login, portal, password change, アカウントの切り替え
    Route::get('core/account.{type}', [ThemeAssetController::class, 'account'])
        ->where('type', 'css|js')
        ->name('core.account.asset');
});

// 通知 in real time: a user's pulse (NotificationPulse), asked by their pages every few seconds — without the web
// middleware (session, signed-in user), so it reads only the cache and never the database. Signed per user.
Route::get('core/pulse/{user}/{key}', NotificationPulseController::class)
    ->withoutMiddleware('web')
    ->where(['user' => '[0-9]+', 'key' => '[0-9a-f]{40}'])
    ->name('core.pulse');

// WebSockets (Realtime): a page asks here before it subscribes to a private channel; the channel's rule (Broadcast::channel
// in the providers) decides. Signed-in users only.
Route::match(['get', 'post'], 'broadcasting/auth', [BroadcastController::class, 'authenticate'])
    ->middleware(['auth', 'throttle:120,1'])
    ->name('core.broadcasting.auth');

// Platform entry: the site root opens the dashboard selection portal (guests go to the login page).
Route::redirect('/', '/portal')->name('home');

// The single login page of the whole system; dashboards have none of their own. 従業員ログイン (account + password),
// スーパー管理者 (e-mail address + password) and the accounts of the employee selector (cache only, no database).
// Closed while the browser is signed in to the 取引先ポータル (SignInSides, user 2026-12-10).
Route::middleware(SignedOutElsewhere::class.':web')->group(function (): void {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:20,1')->name('login.store');
    Route::post('login/admin', [LoginController::class, 'storeAdmin'])->middleware('throttle:20,1')->name('login.admin');
});
Route::get('login/accounts', [LoginController::class, 'accounts'])->middleware('throttle:120,1')->name('login.accounts');
Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

// the counts of the メッセージ menu's other sources (取引先 …), asked when their pulse moved (MessageSources)
Route::get('core/message-sources', MessageSourceController::class)
    ->middleware(['auth', 'throttle:60,1'])
    ->name('core.message-sources');

// the session and access (Core states.js, user 2026-12-16): 延長する before the session ends (both sides; renews the
// session, nothing else) and 権限を依頼する of a 403 (a 通知 to the administrators)
Route::post('core/session/keep-alive', [SessionStateController::class, 'keepAlive'])
    ->middleware('throttle:30,1')
    ->name('core.session.keep-alive');
Route::post('core/access-request', [SessionStateController::class, 'accessRequest'])
    ->middleware(['auth', 'throttle:5,1'])
    ->name('core.access-request');

// アカウントの切り替え (user menu): another account, proved with its own password
Route::middleware('auth')->group(function (): void {
    Route::get('account/switch', [AccountSwitchController::class, 'show'])->name('core.account.switch');
    Route::post('account/switch', [AccountSwitchController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('core.account.switch.store');
});

Route::get('portal', PortalController::class)
    ->middleware(EnsurePasswordIsChanged::class)
    ->name('core.portal');
// the portal's unread counts (今日 card), asked again when the user's pulse changes
Route::get('portal/unread', [PortalController::class, 'unread'])
    ->middleware(['auth', EnsurePasswordIsChanged::class, 'throttle:60,1'])
    ->name('core.portal.unread');

// Forced password change after the first sign-in / an administrator's reset. Voluntary changes are made on
// the profile page of any dashboard.
Route::middleware('auth')->group(function (): void {
    Route::get('account/password', [PasswordController::class, 'edit'])->name('core.password.edit');
    Route::put('account/password', [PasswordController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('core.password.update');
});

// 帳票出力 of the apps (PDF files; the app screens put the buttons and settings around them).
// Making PDFs is heavy: at most 30 files a minute per user.
Route::middleware(['auth', EnsurePasswordIsChanged::class, 'throttle:30,1'])->prefix('documents')->name('core.documents.')->group(function (): void {
    Route::get('templates/{template}/background', [DocumentController::class, 'background'])->name('background');
    Route::match(['get', 'post'], 'templates/{template}/preview', [DocumentController::class, 'preview'])->name('preview');
    Route::get('outputs/{output}/records/{record}', [DocumentController::class, 'record'])->name('record');
    Route::get('print/{token}', [DocumentController::class, 'batch'])->name('print');
});
