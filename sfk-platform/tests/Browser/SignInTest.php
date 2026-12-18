<?php

/*
 * Signing in, as a person does it in the browser (login.md): pick the account by typing a name, type the password.
 * The ログイン button is pressed through the page (its own click event): Playwright's click never reports back after
 * this full-page navigation to the dashboard, although the browser gets there.
 */

use App\Models\User;

it('signs an employee in: search the name, pick it, type the password, land on their dashboard', function () {
    grantDashboards(User::factory()->create(['name' => '試験 太郎', 'email' => 'shiken@example.test', 'password' => 'Browser-1234']), 'erp');

    $page = visit('/login')
        ->type('[data-role="search"]', '試験')
        ->click('試験 太郎')
        ->type('#sfk-login-password', 'Browser-1234')
        ->assertValue('#sfk-login-id', 'shiken')
        ->assertAttribute('#sfk-login-id', 'readonly', '');   // not changed on the login screen (user 2026-12-18)
    $page->script("document.querySelector('[data-role=\"form\"] button[type=\"submit\"]').click()");

    $page->assertSee('個人の概要')
        ->assertPathIs('/erp')   // one dashboard: /portal goes on to it
        ->assertNoJavaScriptErrors();
});

it('refuses a wrong password and stays on the sign-in page', function () {
    grantDashboards(User::factory()->create(['name' => '試験 太郎', 'email' => 'shiken@example.test', 'password' => 'Browser-1234']), 'erp');

    visit('/login')
        ->type('[data-role="search"]', '試験')
        ->click('試験 太郎')
        ->type('#sfk-login-password', 'wrong-password')
        ->click('[data-role="form"] button[type="submit"]')
        ->assertPathIs('/login')
        ->assertDontSee('個人の概要');
});
