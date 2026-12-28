<?php

use App\Models\AbuseReport;
use App\Models\HopApp;
use App\Models\IpBan;
use App\Models\Link;
use App\Services\GuestLinkPolicy;
use App\Support\ClientNetwork;
use App\Support\HopSignature;
use App\Support\VisitorHash;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/*
| An IPv6 connection has 2^64 addresses, so limits and bans go by its /64. IPv4 is as it was. Counting visitors is not
| touched.
*/

beforeEach(fn () => config(['services.turnstile.secret' => null, 'services.turnstile.site_key' => null]));

test('an IPv6 connection is its /64, an IPv4 address is itself, also written the IPv6 way', function (string $ip, string $key) {
    expect(ClientNetwork::key($ip))->toBe($key);
})->with([
    ['203.0.113.9', '203.0.113.9'],
    ['::ffff:203.0.113.9', '203.0.113.9'],
    ['::FFFF:cb00:7109', '203.0.113.9'],
    ['2001:db8:1:2::1', '2001:db8:1:2::/64'],
    ['2001:0DB8:0001:0002:ffff:0:0:9', '2001:db8:1:2::/64'],
    ['2001:db8:1:2::/64', '2001:db8:1:2::/64'],
    ['20010db800010002/64', '2001:db8:1:2::/64'],
    ['2001:db8:1:3::1', '2001:db8:1:3::/64'],
    ['2001:db8::1', '2001:db8::/64'],
    ['', ''],
    ['not an address', 'not an address'],
]);

test('counters of IPv4 visitors keep their place, and visitor counting is not changed', function () {
    expect(ClientNetwork::hash('203.0.113.9'))->toBe(VisitorHash::make('203.0.113.9'))
        ->and(ClientNetwork::hash('2001:db8:1:2::1'))->toBe(ClientNetwork::hash('2001:db8:1:2:aaaa::7'))
        ->and(VisitorHash::make('2001:db8:1:2::1'))->not->toBe(VisitorHash::make('2001:db8:1:2:aaaa::7'));
});

test('a ban holds for the whole /64, however it is written, and for nobody else', function (string $stored) {
    Link::create(['slug' => 'net', 'target_url' => 'https://example.com', 'status' => 'active']);
    IpBan::create(['ip_address' => $stored]);
    $open = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->get('/check');
    $open('2001:db8:1:2:aaaa:bbbb:cccc:1')->assertForbidden();
    $open('2001:db8:1:2::ffff')->assertForbidden();
    $open('2001:db8:1:20::1')->assertOk();
    $open('2001:db8:1:3::1')->assertOk();
    $open('203.0.113.9')->assertOk();
})->with(['2001:db8:1:2:9:9:9:9', '2001:db8:1:2::/64', '2001:db8:1:2::', '20010db800010002/64', '2001:0db8:0001:0002:0009:0009:0009:0009']);

test('an IPv4 ban works as before, and a lapsed ban does not hide one that holds', function () {
    $open = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->get('/check');
    IpBan::create(['ip_address' => '203.0.113.9']);
    $open('203.0.113.9')->assertForbidden();
    $open('::ffff:203.0.113.9')->assertForbidden();
    $open('203.0.113.10')->assertOk();
    IpBan::create(['ip_address' => '2001:db8:1:2::5', 'expires_at' => now()->subDay()]);
    IpBan::create(['ip_address' => '2001:db8:1:2::6', 'expires_at' => now()->addDay()]);
    $open('2001:db8:1:2::7')->assertForbidden();
});

test('the control center bans one address, and lifting it by any address of the network lets the person in again', function () {
    $secret = 'imperium-secret-that-is-long-enough-1234';
    HopApp::factory()->imperium($secret)->create();
    $act = function (string $action, array $params) use ($secret) {
        $path = '/api/hop/x/ip/actions';
        $json = json_encode(['action' => $action, 'params' => $params]);
        [$ts, $nonce] = [(string) time(), HopSignature::b64(random_bytes(16))];

        return $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->call('POST', $path, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HOP_APP' => 'imperium', 'HTTP_X_HOP_TIMESTAMP' => $ts,
            'HTTP_X_HOP_NONCE' => $nonce, 'HTTP_X_HOP_ACTOR' => '7',
            'HTTP_X_HOP_SIGNATURE' => HopSignature::b64(hash_hmac('sha256', HopSignature::stringToSign('imperium', $ts, $nonce, 'POST', $path, $json), $secret, true)),
        ], $json)->assertOk();
    };
    $open = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->get('/check');

    $act('ban', ['ip' => '2001:0DB8:1:2::5'])->assertJsonPath('data.ip', '2001:db8:1:2::5');
    $act('ban', ['ip' => '2001:db8:1:2::6']);
    $open('2001:db8:1:2::9')->assertForbidden();
    $act('unban', ['ip' => '2001:db8:1:2::9'])->assertJsonPath('data.deleted', 2);
    $open('2001:db8:1:2::9')->assertOk();

    $id = $act('ban', ['ip' => '::ffff:203.0.113.9'])->assertJsonPath('data.ip', '203.0.113.9')->json('data.id');
    $open('203.0.113.9')->assertForbidden();
    $act('unban', ['id' => $id])->assertJsonPath('data.deleted', 1);
    $open('203.0.113.9')->assertOk();
    $act('unban', ['id' => 999999])->assertJsonPath('data.deleted', 0);
});

test('password tries on a link are counted for the /64', function () {
    $link = Link::create(['slug' => 'secret', 'target_url' => 'https://example.com', 'status' => 'active']);
    $link->forceFill(['password_hash' => bcrypt('right-one')])->save();
    foreach (range(1, 10) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "2001:db8:1:2::{$i}"])->post('/l/secret', ['password' => 'wrong'])->assertSessionHasErrors(['password' => 'Incorrect password.']);
    }
    $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::99'])->post('/l/secret', ['password' => 'right-one'])->assertSessionHasErrors('password');
    $this->flushSession();
    $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:3::1'])->post('/l/secret', ['password' => 'right-one'])->assertSessionHasNoErrors();
});

test('a plain throttle and the abuse report form count the /64 of a guest', function () {
    foreach (range(1, 30) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::'.dechex($i)])->get('/check')->assertOk();
    }
    $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::ffff'])->get('/check')->assertStatus(429);
    $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:3::1'])->get('/check')->assertOk();

    foreach (range(1, 4) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "2001:db8:1:2::{$i}"])->post('/report-abuse', ['url' => 'https://example.com/x', 'email' => 'r@example.com', 'reason' => 'This link is a scam page']);
    }
    // three count, and the admin still sees the full address
    expect(AbuseReport::orderBy('id')->pluck('ip_address')->all())->toBe(['2001:db8:1:2::1', '2001:db8:1:2::2', '2001:db8:1:2::3']);
});

test('the caps on guest links count the /64', function () {
    config(['shortener.guest_policy.per_ip_per_hour' => 2]);
    $policy = app(GuestLinkPolicy::class);
    foreach (['a', 'b'] as $i => $name) {
        $decision = $policy->decide("https://example.com/{$name}", '2001:db8:1:2::'.($i + 1));
        expect($decision['allowed'])->toBeTrue();
        $policy->remember("https://example.com/{$name}", $decision['creator_hash'], $name);
    }
    expect($policy->decide('https://example.com/c', '2001:db8:1:2:9::3')['allowed'])->toBeFalse()
        ->and($policy->decide('https://example.com/c', '2001:db8:1:3::3')['allowed'])->toBeTrue();
});

test('every throttle has a name, so no two share a counter', function () {
    $bare = collect(Route::getRoutes()->getRoutes())->flatMap(fn ($r) => collect($r->gatherMiddleware())
        ->filter(fn ($m) => is_string($m) && preg_match('/^throttle:\d+(,\d+)?$/', $m))->map(fn ($m) => $r->uri().' '.$m))->values()->all();
    expect($bare)->toBe([]);
});

test('the guest limits count links that were made, on every cache store', function (string $store) {
    config(['cache.default' => $store, 'limits.guest.max_links_per_day' => 3, 'shortener.guest_policy.enabled' => false]);
    Cache::flush();
    $make = fn (string $url, string $ip = '203.0.113.9') => $this->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('shorten.store'), ['target_url' => $url]);
    $make('not an address'); // a refused form is not a link
    foreach (range(1, 3) as $i) {
        $make("https://example.com/{$i}")->assertSessionHasNoErrors()->assertRedirect();
    }
    $make('https://example.com/4')->assertStatus(429);
    expect(Link::count())->toBe(3);
    $make('https://example.com/5', '203.0.113.10')->assertRedirect();
})->with(['array', 'database']);
