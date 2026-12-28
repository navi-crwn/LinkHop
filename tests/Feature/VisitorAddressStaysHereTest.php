<?php

use App\Jobs\LogLinkClick;
use App\Models\Link;
use App\Models\LinkClick;
use App\Services\GeoIpService;
use App\Services\ProxyDetectionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/*
| A visitor's IP address goes to an outside service only when the operator switched that service on by name, and it is
| never written to the log or used as a cache key.
*/
const VA_IP = '8.8.4.4';
const VA_CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';
const VA_SWITCHES = ['freeipapi', 'ipapi', 'ipapico', 'ipinfo', 'abstractapi', 'proxycheck', 'iphub', 'ipqualityscore', 'vpnapi'];

function vaLink(array $attrs = []): Link
{
    return Link::create($attrs + ['slug' => 'va'.uniqid(), 'target_url' => 'https://example.com/va', 'status' => 'active']);
}

function vaLogged(): ArrayObject
{
    $lines = new ArrayObject;
    Log::listen(fn ($event) => $lines->append($event->message.' '.json_encode($event->context)));

    return $lines;
}

beforeEach(fn () => config([
    'services.geolite.city_db' => null, 'services.geolite.asn_db' => null,
    'services.ipinfo.api_key' => 'k', 'services.abstractapi.api_key' => 'k', 'services.proxycheck.api_key' => 'k',
    'services.iphub.api_key' => 'k', 'services.ipqualityscore.api_key' => 'k',
]));

test('a click asks no outside service, also when keys are filled in', function () {
    Http::fake();
    $link = vaLink();
    $this->withServerVariables(['REMOTE_ADDR' => VA_IP])->withHeaders(['User-Agent' => VA_CHROME])->get('/l/'.$link->slug)->assertRedirect();

    Http::assertNothingSent();
    expect($link->fresh()->clicks)->toBe(1)->and(LinkClick::sole()->is_proxy)->toBeFalse();
});

test('each service has its own switch and is asked only when that one is on', function (string $service, string $host) {
    Http::fake(['*' => Http::response(['countryCode' => 'DE', 'status' => 'success', 'success' => true, VA_IP => ['proxy' => 'no']])]);
    config(['services.visitor_lookups.'.$service => true]);
    (new LogLinkClick(vaLink()->id, VA_IP, null, VA_CHROME))->handle(app(GeoIpService::class));

    expect(collect(Http::recorded())->map(fn ($pair) => parse_url($pair[0]->url(), PHP_URL_HOST))->unique()->values()->all())->toBe([$host]);
})->with([
    ['freeipapi', 'freeipapi.com'], ['ipapi', 'ip-api.com'], ['ipapico', 'ipapi.co'], ['ipinfo', 'ipinfo.io'],
    ['abstractapi', 'ipgeolocation.abstractapi.com'], ['proxycheck', 'proxycheck.io'], ['iphub', 'v2.api.iphub.info'],
    ['ipqualityscore', 'ipqualityscore.com'], ['vpnapi', 'vpnapi.io'],
]);

test('every switch is off in a fresh install and named in .env.example', function () {
    expect(array_keys(config('services.visitor_lookups')))->toBe(VA_SWITCHES)
        ->and(array_filter(config('services.visitor_lookups')))->toBe([])
        ->and(preg_match_all('/^SEND_VISITOR_IP_TO_\w+=false$/m', file_get_contents(base_path('.env.example'))))->toBe(count(VA_SWITCHES));
});

test('the address is in no log line and no cache key, with every service on and failing', function () {
    config(['services.visitor_lookups' => array_fill_keys(VA_SWITCHES, true), 'cache.default' => 'database']);
    Http::fake(fn ($request) => throw new RuntimeException('cURL error 28 for '.$request->url()));
    $lines = vaLogged();
    (new LogLinkClick(vaLink()->id, VA_IP, null, VA_CHROME))->handle(app(GeoIpService::class));
    Http::fake(['*' => Http::response(['ip' => VA_IP, 'proxy' => true, 'success' => true, 'security' => []])]);
    app(ProxyDetectionService::class)->detect(VA_IP);

    expect($lines->count())->toBeGreaterThan(0)
        ->and(implode("\n", $lines->getArrayCopy()))->not->toContain(VA_IP)
        ->and(DB::table('cache')->count())->toBeGreaterThan(0)
        ->and(DB::table('cache')->get()->map(fn ($r) => $r->key.' '.$r->value)->implode("\n"))->not->toContain(VA_IP);
});

test('an answer that repeats the address is kept without it', function () {
    config(['services.visitor_lookups.ipapi' => true, 'cache.default' => 'database']);
    Http::fake(['*' => Http::response(['status' => 'success', 'query' => VA_IP, 'country' => 'Germany', 'countryCode' => 'DE', 'city' => 'Berlin', 'regionName' => 'Berlin', 'isp' => 'Example'])]);

    expect(app(GeoIpService::class)->details(VA_IP))->toBe(['country' => 'DE', 'country_name' => 'Germany', 'city' => 'Berlin', 'region' => 'Berlin', 'provider' => 'Example'])
        ->and(DB::table('cache')->pluck('value')->implode("\n"))->not->toContain(VA_IP);
});

test('the queue does not hold the address in the clear, and a job queued by the version before still runs', function () {
    config(['queue.default' => 'database']);
    Http::fake();
    $link = vaLink();
    LogLinkClick::dispatch($link->id, VA_IP, null, VA_CHROME);
    expect(DB::table('jobs')->value('payload'))->not->toContain(VA_IP);
    $this->artisan('queue:work', ['--once' => true, '--stop-when-empty' => true])->assertSuccessful();
    expect($link->fresh()->clicks)->toBe(1);

    // a property at its default is not written, so this is exactly what the old class wrote
    $old = serialize(new LogLinkClick($link->id, VA_IP, null, VA_CHROME));
    expect($old)->not->toContain('countryHeader');
    unserialize($old)->handle(app(GeoIpService::class));
    expect($link->fresh()->clicks)->toBe(2);
});

test('the country comes from Cloudflare when it is in front, and is not believed from anybody else', function () {
    Http::fake();
    $visit = fn (Link $link, string $peer, string $country) => $this->withServerVariables(['REMOTE_ADDR' => $peer])
        ->withHeaders(['User-Agent' => VA_CHROME, 'X-Forwarded-For' => VA_IP, 'CF-IPCountry' => $country])->get('/l/'.$link->slug);
    Request::setTrustedProxies(['173.245.48.5'], Request::HEADER_X_FORWARDED_FOR);
    $link = vaLink(['routing_rules' => [['country' => ['DE'], 'language' => [], 'device' => 'any', 'os' => 'any', 'browser' => 'any', 'url' => 'https://example.com/de']]]);

    $visit($link, '173.245.48.5', 'DE')->assertRedirect('https://example.com/de');
    expect(LinkClick::latest('id')->first())->country->toBe('DE')->country_name->toBe('Germany');
    $visit($link, '173.245.48.5', 'XX')->assertRedirect('https://example.com/va');
    expect(LinkClick::latest('id')->first()->country)->toBeNull();
    $visit($link, '203.0.113.50', 'DE')->assertRedirect('https://example.com/va');
    expect(LinkClick::latest('id')->first()->country)->toBeNull();
    $visit($link, '173.245.48.5', 'T1')->assertRedirect('https://example.com/va');
    expect(LinkClick::latest('id')->first())->country->toBeNull()->is_proxy->toBeTrue()->proxy_type->toBe('tor');
})->after(fn () => Request::setTrustedProxies([], 0));

test('the local database still gives the city, and gives way when Cloudflare names another country', function () {
    Http::fake();
    config(['services.geolite.city_db' => base_path('tests/fixtures/city-test.mmdb'), 'services.geolite.asn_db' => base_path('tests/fixtures/asn-test.mmdb')]);
    $log = fn (?string $header) => (new LogLinkClick(vaLink()->id, '203.0.113.7', null, VA_CHROME, countryHeader: $header))->handle(app(GeoIpService::class));

    $log('ID');
    expect(LinkClick::latest('id')->first())->country->toBe('ID')->city->toBe('Jakarta')->isp->toBe('Telkom Indonesia');
    $log('SG');
    expect(LinkClick::latest('id')->first())->country->toBe('SG')->city->toBeNull()->isp->toBe('Telkom Indonesia');
});

test('a long or broken referrer and browser name do not cost the click', function () {
    Http::fake();
    $link = vaLink();
    (new LogLinkClick($link->id, VA_IP, 'https://example.org/'.str_repeat('é', 400), VA_CHROME.str_repeat('ü', 200)."\xC3"))->handle(app(GeoIpService::class));

    $click = LinkClick::sole();
    expect(mb_strlen($click->referer))->toBe(255)->and(mb_strlen($click->user_agent))->toBe(255)
        ->and(mb_check_encoding($click->user_agent, 'UTF-8'))->toBeTrue()->and($link->fresh()->clicks)->toBe(1);
});

test('cache rows that ran out are deleted every night', function () {
    config(['cache.default' => 'database']);
    DB::table('cache')->insert([
        ['key' => 'x-proxy:detection:'.VA_IP, 'value' => 's:1:"a";', 'expiration' => now()->subMinute()->timestamp],
        ['key' => 'x-still-good', 'value' => 's:1:"a";', 'expiration' => now()->addHour()->timestamp],
    ]);
    $this->artisan('privacy:prune')->assertSuccessful();
    expect(DB::table('cache')->pluck('key')->all())->toBe(['x-still-good']);
});
