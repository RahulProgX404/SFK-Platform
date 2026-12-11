<?php

use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Middleware\EnsurePasswordIsChanged;
use Modules\Core\Http\Middleware\SignedOutElsewhere;
use Modules\PartnerPortal\Http\Controllers\PortalAccountController;
use Modules\PartnerPortal\Http\Controllers\PortalAssetController;
use Modules\PartnerPortal\Http\Controllers\PortalAuthController;
use Modules\PartnerPortal\Http\Controllers\PortalDocumentController;
use Modules\PartnerPortal\Http\Controllers\PortalMessageController;
use Modules\PartnerPortal\Http\Controllers\PortalPageController;
use Modules\PartnerPortal\Http\Controllers\PortalPulseController;
use Modules\PartnerPortal\Http\Controllers\PortalRegistrationController;
use Modules\PartnerPortal\Http\Controllers\StaffFileController;
use Modules\PartnerPortal\Http\Controllers\StaffSignupLetterController;
use Modules\PartnerPortal\Http\Middleware\AuthenticatePartner;

/*
| 取引先ポータル (docs/partner-portal.md): the customers' and suppliers' own site at /partner — its own sign-in (guard
| `partner`), never the staff's /login. Everything behind AuthenticatePartner reads only the signed-in 取引先's data.
*/

// stylesheet and script (versioned, kept by the browser) and the pulse — no session, no database
Route::withoutMiddleware('web')->group(function (): void {
    Route::get('partner/assets/portal.css', [PortalAssetController::class, 'css'])->name('partner.assets.css');
    Route::get('partner/assets/portal.js', [PortalAssetController::class, 'js'])->name('partner.assets.js');
    Route::get('partner/pulse/{partner}/{account}/{key}', PortalPulseController::class)
        ->where(['partner' => '[0-9]+', 'account' => '[0-9]+', 'key' => '[0-9a-f]{40}'])
        ->name('partner.pulse');
});

Route::prefix('partner')->name('partner.')->group(function (): void {
    // closed while the browser is signed in as staff (/login): log out there first (SignInSides, user 2026-12-10)
    Route::middleware(SignedOutElsewhere::class.':partner')->group(function (): void {
        Route::get('login', [PortalAuthController::class, 'create'])->name('login');
        Route::post('login', [PortalAuthController::class, 'store'])->middleware('throttle:partner-login')->name('login.store');

        // はじめてご利用の方 (PP-14): 確認 → メールアドレス → パスワード
        Route::get('start', [PortalRegistrationController::class, 'start'])->name('signup');
        Route::get('start/email', [PortalRegistrationController::class, 'emailForm'])->name('signup.email');
        Route::post('start/email', [PortalRegistrationController::class, 'sendEmail'])->middleware('throttle:partner-login')->name('signup.email.send');
        Route::post('start/email/resend', [PortalRegistrationController::class, 'resend'])->middleware('throttle:partner-login')->name('signup.resend');
        Route::get('start/confirm', [PortalRegistrationController::class, 'confirmForm'])->name('signup.confirm');
        Route::post('start/confirm', [PortalRegistrationController::class, 'confirm'])->middleware('throttle:partner-login')->name('signup.confirm.store');
        Route::get('start/{method}', [PortalRegistrationController::class, 'proofForm'])->whereIn('method', ['invoice', 'payment', 'code'])->name('signup.proof');
        Route::post('start/{method}', [PortalRegistrationController::class, 'proof'])->whereIn('method', ['invoice', 'payment', 'code'])->middleware('throttle:partner-login')->name('signup.proof.store');
    });
    Route::post('logout', [PortalAuthController::class, 'destroy'])->name('logout');

    Route::middleware(AuthenticatePartner::class)->group(function (): void {
        // パスワードの変更 at the first sign-in: the only page until the administrator's password is replaced
        Route::get('password/change', [PortalAuthController::class, 'changeForm'])->name('password.change');
        Route::put('password/change', [PortalAuthController::class, 'change'])->middleware('throttle:partner-login')->name('password.change.update');

        Route::get('/', [PortalPageController::class, 'home'])->name('home');

        // 得意先
        Route::get('orders', [PortalPageController::class, 'orders'])->name('orders');
        Route::get('orders/{order}', [PortalPageController::class, 'order'])->whereNumber('order')->name('orders.show');
        Route::get('delivery-notes', [PortalPageController::class, 'deliveryNotes'])->name('delivery-notes');
        Route::get('delivery-notes/{note}', [PortalPageController::class, 'deliveryNote'])->whereNumber('note')->name('delivery-notes.show');
        Route::get('invoices', [PortalPageController::class, 'invoices'])->name('invoices');
        Route::get('invoices/{invoice}', [PortalPageController::class, 'invoice'])->whereNumber('invoice')->name('invoices.show');

        // 仕入先
        Route::get('purchases', [PortalPageController::class, 'purchases'])->name('purchases');
        Route::get('payments', [PortalPageController::class, 'payments'])->name('payments');

        // files: PDF of 納品書 / 請求書, CSV of the lists (at most 30 a minute)
        Route::middleware('throttle:30,1')->group(function (): void {
            Route::get('delivery-notes/{note}/pdf', [PortalDocumentController::class, 'deliveryNote'])->whereNumber('note')->name('delivery-notes.pdf');
            Route::get('invoices/{invoice}/pdf', [PortalDocumentController::class, 'invoice'])->whereNumber('invoice')->name('invoices.pdf');
            Route::get('export/{list}', [PortalDocumentController::class, 'export'])->whereIn('list', ['delivery-notes', 'invoices', 'purchases', 'payments'])->name('export');
        });

        // メッセージ: the one chat with the company
        Route::get('messages', [PortalMessageController::class, 'index'])->name('messages');
        Route::get('messages/feed', [PortalMessageController::class, 'feed'])->middleware('throttle:120,1')->name('messages.feed');
        Route::post('messages', [PortalMessageController::class, 'store'])->middleware('throttle:partner-write')->name('messages.store');
        Route::get('messages/files/{message}', [PortalMessageController::class, 'file'])->whereNumber('message')->name('messages.file');

        // お知らせ, 通知
        Route::get('notices', [PortalPageController::class, 'notices'])->name('notices');
        Route::get('notices/{notice}', [PortalPageController::class, 'notice'])->whereNumber('notice')->name('notices.show');
        Route::get('notices/company/{notice}', [PortalPageController::class, 'companyNotice'])->whereNumber('notice')->name('notices.company');
        Route::post('notices/read', [PortalPageController::class, 'readNotices'])->name('notices.read');
        Route::get('notifications', [PortalAccountController::class, 'notifications'])->name('notifications');
        Route::get('notifications/{notification}', [PortalAccountController::class, 'openNotification'])->whereNumber('notification')->name('notifications.open');
        Route::post('notifications/read', [PortalAccountController::class, 'readAll'])->name('notifications.read');
        Route::get('badges', [PortalAccountController::class, 'badges'])->middleware('throttle:120,1')->name('badges');

        // アカウント設定
        Route::get('account', [PortalAccountController::class, 'show'])->name('account');
        Route::put('account', [PortalAccountController::class, 'update'])->middleware('throttle:partner-write')->name('account.update');
        Route::put('account/password', [PortalAccountController::class, 'password'])->middleware('throttle:partner-login')->name('account.password');
    });
});

// The staff side: the printable ご案内 with a 初回ログインコード just issued (PP-14)
Route::get('partner-portal/signup-letter/{partner}', StaffSignupLetterController::class)
    ->middleware(['auth', EnsurePasswordIsChanged::class])
    ->whereNumber('partner')
    ->name('partner-portal.staff.signup-letter');

// The staff side: a file of a 取引先's chat (administrators; the page is /erp/partner-portal)
Route::get('partner-portal/files/{message}', StaffFileController::class)
    ->middleware(['auth', EnsurePasswordIsChanged::class])
    ->whereNumber('message')
    ->name('partner-portal.staff.file');
