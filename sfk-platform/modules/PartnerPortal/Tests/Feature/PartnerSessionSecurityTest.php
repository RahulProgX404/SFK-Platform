<?php

/*
 * Security review 2026-12-17 (S-04, docs/security-review-2026-12-17.md): a 取引先ポータル session must not outlive a
 * password change made elsewhere — on another device or by an administrator's パスワード再設定 — while the device that
 * changed it stays signed in.
 */

use Modules\Core\Application\Auth\LoginLock;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Models\PartnerAccount;

beforeEach(function () {
    $partner = Partner::query()->create(['name' => '株式会社セッション', 'short_name' => 'セッション', 'is_customer' => true, 'code' => 'C901']);
    $this->account = new PartnerAccount(['partner_id' => $partner->id, 'name' => '取引 太郎', 'email' => 'session-'.uniqid().'@example.test']);
    $this->account->forceFill(['password' => 'secret-123', 'must_change_password' => false])->save();
});

it('signs out a portal session whose password was changed elsewhere', function () {
    $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'secret-123'])->assertRedirect();
    $this->get('/partner')->assertOk();

    // another device (or an administrator) changes the password
    PartnerAccount::query()->whereKey($this->account->id)->firstOrFail()->forceFill(['password' => 'changed-456'])->save();
    auth('partner')->forgetUser();

    $this->get('/partner')->assertRedirect('/partner/login');
    $this->assertGuest('partner');
});

it('keeps the device that changed the password signed in', function () {
    $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'secret-123'])->assertRedirect();

    $this->put('/partner/account/password', [
        'current_password' => 'secret-123',
        'password' => 'changed-456',
        'password_confirmation' => 'changed-456',
    ])->assertSessionHasNoErrors();
    auth('partner')->forgetUser();

    $this->get('/partner')->assertOk();
    $this->assertAuthenticated('partner');
});

it('keeps the person signed in after the first password is replaced', function () {
    $this->account->forceFill(['must_change_password' => true])->save();
    $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'secret-123'])->assertRedirect('/partner/password/change');

    $this->put('/partner/password/change', ['password' => 'chosen-789', 'password_confirmation' => 'chosen-789'])->assertRedirect();
    auth('partner')->forgetUser();

    $this->get('/partner')->assertOk();
});

it('keeps a 取引先 account locked until an administrator unlocks it — only staff locks run out (user 2026-12-17)', function () {
    $this->account->forceFill(['failed_login_attempts' => 5, 'locked_at' => now()->subDays(2)])->save();

    expect(LoginLock::isLocked($this->account->fresh()))->toBeTrue()
        ->and(LoginLock::lockedUntil($this->account->fresh()))->toBeNull();
    $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'secret-123']);
    $this->assertGuest('partner');
});
