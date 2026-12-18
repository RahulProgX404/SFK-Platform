<?php

use App\Models\User;
use Filament\Facades\Filament;
use Modules\Core\Filament\AppPages\AppSidebarState;
use Modules\Core\Filament\Portal\PortalPage;

it('registers the settings panel', function () {
    expect(Filament::getPanel('settings', isStrict: false)?->getId())->toBe('settings');
});

// security review 2026-12-17 (S-07): the scaffold's status endpoint told anyone the module and its version
it('has no public status endpoint', function () {
    $this->getJson('/api/settings/status')->assertNotFound();
});

it('shows the settings dashboard with its menu to super admins', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->get('/settings')
        ->assertOk()
        ->assertSee('共通管理')
        ->assertSee('ユーザー管理')
        ->assertSee('従業員カテゴリ')
        ->assertSee('役職');
});

it('keeps users without the settings permission out', function () {
    $user = User::factory()->create();
    grantDashboards($user, 'erp');

    $this->actingAs($user)->get('/settings')->assertForbidden();
});

it('draws 共通管理 like the 白石封筒 dashboard: the dashboard frame on its home, the app frame on its screens', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);

    // the home: header ダッシュボード, the cards in the dashboard grid, full width
    $this->get('/settings')->assertOk()
        ->assertSee('sfk-dashboard-page', false)
        ->assertSee('class="sfk-dash-heading"', false)
        ->assertSee('class="sfk-dash"', false)
        ->assertSee('sfk-common-stats', false)
        ->assertSee('設定メニュー');

    // lists: the breadcrumb home › group › screen, the app list frame
    $this->get('/settings/users')->assertOk()
        ->assertSee('sfk-app-page-list', false)
        ->assertSee('sfk-common-page', false)
        ->assertSee('class="sfk-app-home"', false)
        ->assertSeeInOrder(['sfk-app-home', 'ユーザー管理', '</h1>'], false);
    // the group ユーザー管理 is named like the screen: shown once
    expect(substr_count((string) $this->get('/settings/users')->getContent(), '<span class="sfk-app-subtitle">ユーザー管理</span>'))->toBe(0);
    $this->get('/settings/portal-notices')->assertOk()
        ->assertSeeInOrder(['sfk-app-home', '会社設定', 'お知らせ'], false);

    // a record: home › ユーザー管理 › the person
    $this->get('/settings/users/'.$admin->id)->assertOk()
        ->assertSee('sfk-app-page-view', false)
        ->assertSeeInOrder(['sfk-app-home', 'ユーザー管理', $admin->name.' さん'], false);

    // screens of their own
    $this->get('/settings/apps')->assertOk()
        ->assertSee('sfk-app-page-page', false)
        ->assertSeeInOrder(['sfk-app-home', 'アプリ管理', 'アプリ設定'], false);
});

it('puts a button to the 白石封筒 dashboard at the right of ダッシュボード on the 共通管理 home', function () {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->get('/settings')->assertOk()
        ->assertSeeInOrder(['class="sfk-dash-heading"', 'ダッシュボード', 'sfk-dash-header-tools', 'href="'.url('/erp').'"', '白石封筒', '</header>'], false);
});

it('opens the 共通管理 home with the sidebar collapsed like the 白石封筒 home, its screens with the user\'s own state', function () {
    $this->actingAs(User::factory()->superAdmin()->create());
    $collapse = withoutNonces(AppSidebarState::script([PortalPage::class]));

    expect(withoutNonces($this->get('/settings')->assertOk()->getContent()))->toContain($collapse);
    expect(withoutNonces($this->get('/settings/employee-categories')->assertOk()->getContent()))->not->toContain($collapse);
});
