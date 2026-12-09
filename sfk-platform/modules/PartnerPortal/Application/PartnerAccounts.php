<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Modules\Core\Application\Auth\LoginLock;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Models\PartnerAccount;

/**
 * アカウント of the 取引先ポータル, managed by administrators on the 取引先's page (01. 取引先マスタ → 取引先ポータル, user
 * 2026-12-09; rule PP-01) the way ユーザー管理 manages the staff: アカウントを追加 with a first password (typed, or
 * generated and shown once), パスワード再設定, ロック解除, 利用停止 / 再開, 編集 and 削除. A password set here must be
 * replaced by the person at the next sign-in (`must_change_password`). Only 得意先 and 仕入先 get accounts.
 */
final class PartnerAccounts
{
    /**
     * @param  array<string, mixed>  $data  partner_id, name, email, can_view_billing, password (blank = generated)
     * @return array{account: PartnerAccount, password: string|null} password: the generated one, to pass on
     */
    public function create(User $actor, array $data): array
    {
        $this->authorize($actor);
        $valid = $this->validate($data);
        $password = self::passwordOrGenerated($data['password'] ?? null);

        $account = new PartnerAccount($valid);
        $account->created_by = $actor->id;
        $account->password = $password['password'];
        $account->must_change_password = true;
        $account->save();

        return ['account' => $account, 'password' => $password['generated']];
    }

    /** @param  array<string, mixed>  $data  name, email, can_view_billing */
    public function update(User $actor, PartnerAccount $account, array $data): PartnerAccount
    {
        $this->authorize($actor);
        $valid = $this->validate([...$data, 'partner_id' => $account->partner_id], $account);
        unset($valid['partner_id']);
        $account->fill($valid)->save();

        return $account;
    }

    /**
     * パスワード再設定: a new first password (typed, or generated); the person replaces it at the next sign-in, and
     * devices kept signed in are signed out. A lock stays until ロック解除.
     *
     * @return string|null the generated password, to pass on
     */
    public function resetPassword(User $actor, PartnerAccount $account, ?string $password = null): ?string
    {
        $this->authorize($actor);
        $new = self::passwordOrGenerated($password);
        $account->password = $new['password'];
        $account->must_change_password = true;
        $account->setRememberToken(Str::random(60));
        $account->save();

        return $new['generated'];
    }

    /** ロック解除 (3 wrong passwords in a row, Core LoginLock). */
    public function unlock(User $actor, PartnerAccount $account): void
    {
        $this->authorize($actor);
        LoginLock::unlock($account);
    }

    public function setActive(User $actor, PartnerAccount $account, bool $active): void
    {
        $this->authorize($actor);
        $account->is_active = $active;
        if (! $active) {
            // signed out everywhere: the remember-me cookies no longer match
            $account->setRememberToken(Str::random(60));
        }
        $account->save();
    }

    public function delete(User $actor, PartnerAccount $account): void
    {
        $this->authorize($actor);
        $account->delete();
    }

    /** The person's own password (first sign-in or アカウント設定): no longer an administrator's. */
    public function changeOwnPassword(PartnerAccount $account, string $password): void
    {
        $account->password = $password;
        $account->must_change_password = false;
        $account->password_set_at = now();
        $account->save();
    }

    /** The rule of every password of the portal (as the staff's). */
    public static function passwordRule(): Password
    {
        return Password::min(8)->letters()->numbers();
    }

    /**
     * @return array{password: string, generated: string|null}
     */
    private static function passwordOrGenerated(mixed $password): array
    {
        $password = is_string($password) ? $password : '';
        if ($password === '') {
            $generated = Str::password(12, symbols: false);

            return ['password' => $generated, 'generated' => $generated];
        }

        Validator::make(['password' => $password], ['password' => [self::passwordRule()]], [], ['password' => 'パスワード'])->validate();

        return ['password' => $password, 'generated' => null];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{partner_id: int, name: string, email: string, can_view_billing: bool}
     */
    private function validate(array $data, ?PartnerAccount $account = null): array
    {
        $data['email'] = mb_strtolower(trim((string) ($data['email'] ?? '')));
        $valid = Validator::make($data, [
            'partner_id' => ['required', 'integer', Rule::exists('partners', 'id')->where(fn ($query) => $query->where(fn ($roles) => $roles->where('is_customer', true)->orWhere('is_supplier', true)))],
            'name' => ['required', 'string', 'max:64'],
            'email' => ['required', 'email', 'max:191', Rule::unique('partner_accounts', 'email')->ignore($account?->id)],
            'can_view_billing' => ['boolean'],
        ], [
            'partner_id.exists' => '取引先ポータルのアカウントは得意先・仕入先にのみ作成できます。',
        ], [
            'partner_id' => '取引先',
            'name' => '氏名',
            'email' => 'メールアドレス',
            'can_view_billing' => '請求・支払情報を表示',
        ])->validate();

        return [
            'partner_id' => (int) $valid['partner_id'],
            'name' => trim((string) $valid['name']),
            'email' => (string) $valid['email'],
            'can_view_billing' => (bool) ($valid['can_view_billing'] ?? true),
        ];
    }

    private function authorize(User $actor): void
    {
        if (! self::mayManage($actor)) {
            throw ValidationException::withMessages(['account' => '管理者のみが操作できます。']);
        }
    }

    /**
     * 取引先 that may get accounts (and notices of their own): 得意先 and 仕入先, by name.
     *
     * @return array<int, string>
     */
    public static function partnerOptions(?string $search = null): array
    {
        return Partner::query()
            ->where(fn ($query) => $query->where('is_customer', true)->orWhere('is_supplier', true))
            ->when(filled($search), fn ($query) => $query->where(fn ($q) => $q
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('short_name', 'like', '%'.$search.'%')
                ->orWhere('code', 'like', '%'.$search.'%')))
            ->orderBy('name')
            ->limit(50)
            ->pluck('name', 'id')
            ->all();
    }

    /** Administrators (ユーザー種別 管理者 / システム管理者) manage the accounts (user 2026-12-09: "the user who has admin role"). */
    public static function mayManage(?User $user): bool
    {
        return $user instanceof User && $user->user_type->isAdministrator();
    }
}
