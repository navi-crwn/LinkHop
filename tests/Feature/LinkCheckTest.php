<?php

use App\Models\Link;
use Hop\Safety\Models\DomainBlacklist;

test('link checker shows the destination without counting a click', function () {
    Link::create(['slug' => 'abc123', 'target_url' => 'https://example.com/landing', 'status' => 'active']);

    $this->get('/check?url='.urlencode(config('app.url').'/abc123'))
        ->assertOk()
        ->assertSee('https://example.com/landing')
        ->assertSee('No known issues');
    expect(Link::where('slug', 'abc123')->value('clicks'))->toBe(0);
});

test('link checker hides password protected destinations', function () {
    Link::create(['slug' => 'secret1', 'target_url' => 'https://example.com/private', 'status' => 'active', 'password_hash' => bcrypt('x')]);

    $this->get('/check?url=secret1')->assertOk()->assertSee('password protected')->assertDontSee('example.com/private');
});

test('link checker warns about blocked destinations and rejects other hosts', function () {
    DomainBlacklist::create(['domain' => 'evil.test', 'match_type' => 'exact', 'category' => 'malware']);
    Link::create(['slug' => 'bad123', 'target_url' => 'https://evil.test/x', 'status' => 'active']);

    $this->get('/check?url=bad123')->assertOk()->assertSee('Unsafe destination')->assertDontSee('Open destination');
    $this->get('/check?url='.urlencode('https://bit.ly/xyz'))->assertOk()->assertSee("isn't a");
    $this->get('/check?url=nope999')->assertOk()->assertSee('No link found');
});

test('link checker keeps the destination of a link that does not open to itself', function (array $attrs, string $status) {
    Link::create($attrs + ['slug' => 'closed1', 'target_url' => 'https://secret.example.com/launch', 'status' => 'active', 'warning_reason' => 'Launch of the new thing']);

    // the short link itself does not tell either
    $this->get('/l/closed1')->assertDontSee('secret.example.com');
    $this->get('/check?url=closed1')->assertOk()->assertSee($status)
        ->assertDontSee('secret.example.com')->assertDontSee('Launch of the new thing')->assertDontSee('Open destination');
})->with([
    'not started' => [['starts_at' => '2999-01-01 00:00:00'], 'This link does not work yet.'],
    'used up' => [['max_clicks' => 2, 'clicks' => 2], 'Limit reached'],
    'expired' => [['expires_at' => '2020-01-01 00:00:00'], 'Expired'],
    'switched off' => [['status' => 'inactive'], 'Inactive'],
    'password' => [['password_hash' => 'x'], 'password protected'],
    'password and not started' => [['password_hash' => 'x', 'starts_at' => '2999-01-01 00:00:00'], 'This link does not work yet.'],
]);

test('link checker names the host an ended link sends its visitors to', function () {
    Link::create(['slug' => 'ended1', 'target_url' => 'https://secret.example.com/a', 'status' => 'active', 'max_clicks' => 1, 'clicks' => 1, 'fallback_url' => 'https://next.example.org/b']);

    $this->get('/check?url=ended1')->assertOk()->assertSee('next.example.org')->assertDontSee('secret.example.com');
});

test('link checker shows and checks the addresses of routing rules and the split test', function () {
    DomainBlacklist::create(['domain' => 'evil.test', 'match_type' => 'exact', 'category' => 'malware']);
    Link::create(['slug' => 'routed1', 'target_url' => 'https://example.com/a', 'status' => 'active',
        'routing_rules' => [['type' => 'country', 'values' => ['ID'], 'url' => 'https://example.org/indonesia']],
        'ab_variants' => [['url' => 'https://example.com/a', 'weight' => 1], ['url' => 'https://example.net/b', 'weight' => 1]]]);
    Link::create(['slug' => 'routed2', 'target_url' => 'https://example.com/a', 'status' => 'active',
        'routing_rules' => [['type' => 'country', 'values' => ['ID'], 'url' => 'https://evil.test/x']]]);

    $this->get('/check?url=routed1')->assertOk()->assertSee('https://example.org/indonesia')->assertSee('https://example.net/b')->assertSee('No known issues');
    $this->get('/check?url=routed2')->assertOk()->assertSee('Unsafe destination')->assertDontSee('Open destination');
});
