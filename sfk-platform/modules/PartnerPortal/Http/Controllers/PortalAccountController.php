<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Modules\PartnerPortal\Application\NoticeFeed;
use Modules\PartnerPortal\Application\PartnerMessaging;
use Modules\PartnerPortal\Application\PartnerNotifier;
use Modules\PartnerPortal\Http\Controllers\Concerns\ReadsPortalRequest;
use Modules\PartnerPortal\Models\PartnerNotification;
use Modules\PartnerPortal\Models\PartnerThread;

/**
 * 通知 (the bell) and アカウント設定 of the 取引先ポータル: own 氏名, メール通知 on / off, パスワードの変更 (the current one
 * is asked). The e-mail address is changed by the company's administrators only (it is the sign-in).
 */
final class PortalAccountController
{
    use ReadsPortalRequest;

    public function notifications(Request $request): View
    {
        $account = $this->account($request);

        return view('partner-portal::portal.notifications', [
            'notifications' => PartnerNotification::query()->where('partner_account_id', $account->id)->latest('id')->paginate(30),
        ]);
    }

    /** Opens what a 通知 links to and marks it read. */
    public function openNotification(Request $request, int $notification): RedirectResponse
    {
        $account = $this->account($request);
        $record = PartnerNotification::query()->where('partner_account_id', $account->id)->findOrFail($notification);
        if ($record->read_at === null) {
            $record->forceFill(['read_at' => now()])->save();
        }

        $url = (string) $record->url;
        // only addresses of this site
        $local = $url !== '' && (str_starts_with($url, url('/partner')) || str_starts_with($url, '/partner'));

        return redirect()->to($local ? $url : route('partner.notifications'));
    }

    public function readAll(Request $request): RedirectResponse
    {
        $account = $this->account($request);
        PartnerNotification::query()->where('partner_account_id', $account->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('status', 'すべての通知を既読にしました。');
    }

    /** The header's badges (asked again when the pulse moved): unread 通知, messages of the company and お知らせ. */
    public function badges(Request $request, NoticeFeed $notices): JsonResponse
    {
        $account = $this->account($request);
        $thread = PartnerThread::query()->firstWhere('partner_id', $account->partner_id);

        return response()->json([
            'notifications' => PartnerNotifier::unreadCount($account),
            'messages' => PartnerMessaging::unreadByPartner($thread),
            'notices' => $notices->unreadCount($account, $this->partner($request)),
        ]);
    }

    public function show(Request $request): View
    {
        return view('partner-portal::portal.account', ['account' => $this->account($request)]);
    }

    public function update(Request $request): RedirectResponse
    {
        $account = $this->account($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:64'],
        ], [], ['name' => '氏名']);

        $account->name = trim($data['name']);
        $account->email_notifications = $request->boolean('email_notifications');
        $account->save();

        return back()->with('status', '保存しました。');
    }

    public function password(Request $request): RedirectResponse
    {
        $account = $this->account($request);
        $data = $request->validateWithBag('password', [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [], ['current_password' => '現在のパスワード', 'password' => '新しいパスワード']);

        if (! Hash::check($data['current_password'], (string) $account->password)) {
            return back()->withErrors(['current_password' => '現在のパスワードが正しくありません。'], 'password');
        }

        $account->password = $data['password'];
        $account->password_set_at = now();
        // ログインしたままにする of other devices no longer matches
        $account->setRememberToken(Str::random(60));
        $account->save();
        $request->session()->regenerate();

        return back()->with('status', 'パスワードを変更しました。');
    }
}
