<?php

/*
 * Content-Security-Policy without 'unsafe-inline' for scripts (security review 2026-12-17, R-2): the browser runs only
 * the inline scripts that carry the nonce of their response (Core CspNonce) — every script of the system's own pages
 * does, a script that reaches a page through data does not, and no page relies on an inline event handler.
 */

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Modules\Core\Http\CspNonce;
use Modules\MasterData\Models\Partner;
use Modules\Orders\Filament\Resources\Orders\OrderResource;
use Modules\Orders\Models\Order;

/** The nonce of the response's policy, after checking that inline scripts need it. */
function cspNonceOf(TestResponse $response): string
{
    $policy = (string) $response->headers->get('Content-Security-Policy');
    preg_match('/script-src ([^;]+);/', $policy, $scriptSrc);
    preg_match("/'nonce-([A-Za-z0-9]+)'/", $scriptSrc[1] ?? '', $nonce);

    expect($scriptSrc[1] ?? '')->not->toContain('unsafe-inline')
        ->and($nonce[1] ?? '')->not->toBe('');

    return $nonce[1];
}

/** Every inline script of the page carries the nonce (files load from 'self'), and no element has an inline event handler. */
function expectOnlyNoncedScripts(TestResponse $response): void
{
    $nonce = cspNonceOf($response);
    $html = (string) $response->getContent();

    preg_match_all('/<script\b[^>]*>/i', $html, $tags);
    expect($tags[0])->not->toBeEmpty();
    $inline = array_filter($tags[0], fn (string $tag): bool => ! preg_match('/\ssrc=/i', $tag));
    expect($inline)->not->toBeEmpty();
    foreach ($inline as $tag) {
        expect($tag)->toContain('nonce="'.$nonce.'"');
    }
    // scripts from files only from this system
    foreach (array_diff($tags[0], $inline) as $tag) {
        expect($tag)->toMatch('#\ssrc="(/|http://localhost)#');
    }

    // onclick="…" and the like (not Alpine's x-on: / @click, which Alpine evaluates)
    expect($html)->not->toMatch('/<[a-z][^>]*\son[a-z]+\s*=\s*["\']/i')
        ->and($html)->not->toContain('href="javascript:');
}

it('runs only the inline scripts of the response: a nonce in the policy, never \'unsafe-inline\' for scripts', function () {
    $first = cspNonceOf($this->get('/login')->assertOk());
    $second = cspNonceOf($this->get('/login')->assertOk());

    // a new one for every response, long enough not to be guessed
    expect($first)->not->toBe($second)->and(strlen($first))->toBeGreaterThanOrEqual(32);
    expect((string) $this->get('/login')->headers->get('Content-Security-Policy'))
        ->toContain("script-src 'self' 'nonce-")
        // Alpine evaluates the x-on / wire: expressions of Filament and our views
        ->toContain("'unsafe-eval'")
        // Filament draws with style attributes
        ->toContain("style-src 'self' 'unsafe-inline'");
});

it('gives the nonce to every script of the login, the portal, a dashboard, an app list and a record page', function () {
    expectOnlyNoncedScripts($this->get('/login')->assertOk());

    $user = User::factory()->superAdmin()->create();
    $this->actingAs($user);
    $customer = Partner::query()->create(['name' => '得意先株式会社', 'short_name' => '得意先', 'is_customer' => true]);
    $order = Order::query()->create(['customer_id' => $customer->id, 'quantity' => '1000']);

    expectOnlyNoncedScripts($this->get('/portal')->assertOk());
    expectOnlyNoncedScripts($this->get('/erp')->assertOk());
    expectOnlyNoncedScripts($this->get(OrderResource::getUrl('index'))->assertOk());
    expectOnlyNoncedScripts($this->get(OrderResource::getUrl('view', ['record' => $order]))->assertOk());
    expectOnlyNoncedScripts($this->get(OrderResource::getUrl('edit', ['record' => $order]))->assertOk());
    expectOnlyNoncedScripts($this->get('/account/switch')->assertOk());
});

it('keeps the buttons of the error pages working without inline handlers', function () {
    Filament::setCurrentPanel('erp');
    Route::get('/__csp-forbidden', fn () => abort(403))->middleware('web');
    $this->actingAs(User::factory()->create());

    $forbidden = $this->get('/__csp-forbidden')->assertForbidden()
        ->assertSee('data-sfk-error="ask"', false)
        ->assertSee('data-sfk-error="back"', false)
        ->assertSee('data-sfk-error="copy"', false);
    expectOnlyNoncedScripts($forbidden);

    expectOnlyNoncedScripts($this->get('/this-page-does-not-exist-'.Str::random(6))->assertNotFound());
});

it('puts the nonce on the scripts written in templates only, never on a script that comes in as data', function () {
    CspNonce::generate();
    $nonce = CspNonce::value();

    $html = Blade::render(
        '<script>a()</script><script type="speculationrules">{}</script><script nonce="kept">b()</script>{{ $text }}{!! $raw !!}',
        ['text' => '<script>evil()</script>', 'raw' => '<script>raw()</script>'],
    );

    expect($html)->toContain('<script nonce="'.$nonce.'">a()</script>')
        ->toContain('<script nonce="'.$nonce.'" type="speculationrules">')
        ->toContain('<script nonce="kept">b()</script>')
        // escaped data stays text; raw data is not given the nonce, so the browser refuses it
        ->toContain('&lt;script&gt;evil()')
        ->toContain('<script>raw()</script>')
        ->and(substr_count($html, $nonce))->toBe(2);
});
