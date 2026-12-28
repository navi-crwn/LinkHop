<?php

use App\Models\Link;
use App\Models\User;
use App\Support\OutsideLookups;
use Hop\Auth\Models\ApiToken;
use Hop\Ui\Locales;

/*
| What the public pages promise has to be what the code does: the numbers come from the settings, and the privacy page
| names an outside lookup service as soon as the operator switches one on.
*/

test('the privacy page says that no outside service gets the address of a visitor, and what that costs', function () {
    $this->get('/privacy')->assertOk()
        ->assertSee('We do not send the IP address of visitors to outside lookup services.')
        ->assertSee('the VPN and proxy numbers in Analytics are lower than with such a service.')
        ->assertDontSee('This server sends the IP address of visitors');
    $this->get('/faq')->assertSee('Why are there fewer VPN and proxy visits in Analytics than before?');
});

test('the privacy page names every service an operator switched on', function () {
    config(['services.visitor_lookups.ipinfo' => true, 'services.visitor_lookups.vpnapi' => true]);
    $this->get('/privacy')->assertOk()
        ->assertSee('to find where they are or whether they use a VPN or proxy: ipinfo.io, vpnapi.io.')
        ->assertDontSee('We do not send the IP address of visitors');
    $this->get('/faq')->assertDontSee('Why are there fewer VPN and proxy visits in Analytics than before?');
    expect(array_keys(OutsideLookups::NAMES))->toBe(array_keys(config('services.visitor_lookups')));
});

test('the periods and limits on the pages follow the settings', function () {
    config(['shortener.analytics_days' => 21, 'shortener.retired_slug_days' => 77, 'limits.user.max_active_links' => 1234]);
    $this->get('/privacy')->assertSee('These details are deleted after 21 days.')->assertSee('the old name is held for 77 days')
        ->assertSee('The IP address is deleted after 30 days, the report 180 days after it is closed.');
    $this->get('/faq')->assertSee('It is held for you for 77 days')->assertSee('have 1234 links switched on')->assertSee('deleted after 21 days');
    $this->get('/')->assertSee('These details are deleted after 21 days; the total stays.');
});

test('the Turnstile line is there only when the forms use Turnstile', function () {
    $this->get('/privacy')->assertDontSee('Cloudflare Turnstile');
    config(['services.turnstile.secret' => 'test', 'services.turnstile.site_key' => 'test']);
    $this->get('/privacy')->assertSee('Cloudflare Turnstile');
});

test('no public page leaves a placeholder open, in any language', function (string $page) {
    foreach (Locales::codes() as $code) {
        $html = $this->withUnencryptedCookie('hop_lang', $code)->get($page)->assertOk()->getContent();
        $body = preg_replace(['/<(script|style|pre|svg)\b.*?<\/\1>/s', '/<[^>]*>/s'], ' ', $html);
        preg_match_all('/(?<![\w:"]):(?:days|idle|max|guest|closed|ip|services|day|active|folders|tags|notes|rows|fields|page|claim|url|count)\b/', $body, $left);
        expect($left[0])->toBe([], $code.' '.$page);
    }
})->with(['/', '/privacy', '/faq', '/features', '/help', '/docs']);

test('the API completes an address without https://, as the docs say, and still refuses other schemes', function () {
    $user = User::factory()->create();
    $this->withToken(ApiToken::generate($user->id, 'cli', 100, null, null, null)['plain_token']);
    $this->postJson('/api/shorten', ['url' => 'example.com/page'])->assertCreated()->assertJsonPath('data.target_url', 'https://example.com/page');
    foreach (['nope', 'javascript:alert(1)', 'ftp://example.com/x', '', ['example.com']] as $bad) {
        $this->postJson('/api/shorten', ['url' => $bad])->assertStatus(422)->assertJsonStructure(['message', 'messages' => ['url']]);
    }
    expect(Link::count())->toBe(1);
});

test('the example answer on the API page has the address and the fields a real one has', function () {
    $user = User::factory()->create();
    $page = $this->actingAs($user)->get('/api-docs')->assertOk()->getContent();
    expect($page)->toContain('"url": "https://hel.ink/l/abc123"')->toContain('<code>GET /api/me/links</code>')->not->toContain('Flameshot');
    foreach (['content_warning', 'warning_reason', 'app_links', 'routing_rules', 'ab_variants', 'fallback_url'] as $field) {
        expect($page)->toContain('text-ink">'.$field.'</td>');
        $this->get('/docs')->assertSee('<code>'.$field.'</code>', false);
    }
});

test('the button on the feature page keeps its white text over the colour of links in a text', function () {
    $this->get('/features')->assertSee('text-white! no-underline!', false);
});
