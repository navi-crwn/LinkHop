<?php

use App\Jobs\LogLinkClick;
use App\Models\Link;
use App\Models\LinkClick;
use App\Models\User;
use App\Services\GeoIpService;
use App\Services\LinkService;
use App\Support\LinkImport;
use App\Support\PatternFiles;
use App\Support\VisitorHash;
use DeviceDetector\DeviceDetector;
use Hop\Auth\Models\ApiToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

const VISITOR_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';

function visited(array $extra = []): Link
{
    return Link::create($extra + ['user_id' => User::factory()->create()->id, 'slug' => 'visited', 'target_url' => 'https://example.com', 'status' => 'active']);
}

test('a name longer than any link has is not found, and makes no cache key', function (int $length) {
    Cache::spy();
    $this->get('/l/'.str_repeat('a', $length))->assertNotFound()->assertSee('</html>', false);
    Cache::shouldNotHaveReceived('put');
})->with([65, 240, 2000]);

test('a name nobody has is not written to the cache', function () {
    $this->get('/l/nobody')->assertNotFound();
    expect(Cache::has(app(LinkService::class)->cacheKey('nobody')))->toBeFalse();
    visited(['slug' => 'nobody']);
    $this->get('/l/nobody')->assertRedirect('https://example.com');
    expect(Cache::has(app(LinkService::class)->cacheKey('nobody')))->toBeTrue();
});

test('HEAD gets the same answer as GET but is no visit', function (array $extra) {
    Queue::fake();
    $link = visited($extra + ['max_clicks' => 1]);
    $head = $this->withHeaders(['User-Agent' => VISITOR_UA])->call('HEAD', '/l/visited');
    $head->assertRedirect();
    $this->call('HEAD', '/l/visited')->assertRedirect($head->headers->get('Location'));
    expect($link->fresh()->clicks)->toBe(0)->and((int) $link->fresh()->wa_cursor)->toBe(0);
    Queue::assertNothingPushed();

    $this->get('/l/visited')->assertRedirect($head->headers->get('Location'));
    expect($link->fresh()->clicks)->toBe(1);
    Queue::assertPushed(LogLinkClick::class, 1);
    $this->get('/l/visited')->assertStatus(410);
    $this->call('HEAD', '/l/visited')->assertStatus(410);
})->with([
    'plain' => [[]],
    'WhatsApp numbers in turn' => [['wa_mode' => 'round_robin', 'wa_numbers' => [['id' => 1, 'number' => '15555550101', 'weight' => 1, 'message' => ''], ['id' => 2, 'number' => '15555550102', 'weight' => 1, 'message' => '']]]],
]);

test('a click has the time of the visit, however late the worker is', function () {
    Http::fake();
    config(['queue.default' => 'database']);
    $link = visited();
    $this->travelTo('2027-02-10 23:58:00');
    $this->withHeaders(['User-Agent' => VISITOR_UA])->get('/l/visited');
    $this->travelTo('2027-02-11 05:00:00');
    $this->artisan('queue:work', ['--once' => true])->assertSuccessful();

    $click = LinkClick::sole();
    expect($click->clicked_at->toDateTimeString())->toBe('2027-02-10 23:58:00')
        ->and($click->visitor_hash)->toBe(VisitorHash::daily('127.0.0.1', VISITOR_UA, $click->clicked_at))
        ->and($link->fresh()->last_clicked_at->toDateTimeString())->toBe('2027-02-10 23:58:00');

    // a job of the version before knows no time: it is counted now; an older visit does not move the last one back
    $old = serialize(new LogLinkClick($link->id, '203.0.113.7', null, VISITOR_UA));
    expect($old)->not->toContain('visitedAt');
    unserialize($old)->handle(app(GeoIpService::class));
    (new LogLinkClick($link->id, '203.0.113.8', null, VISITOR_UA, visitedAt: now()->subHour()->timestamp))->handle(app(GeoIpService::class));
    expect($link->fresh()->clicks)->toBe(3)->and($link->fresh()->last_clicked_at->toDateTimeString())->toBe('2027-02-11 05:00:00');
});

test('a time with a zone is stored as the same moment in UTC', function () {
    $user = User::factory()->create();
    $key = ['Authorization' => 'Bearer '.ApiToken::generate($user->id, 'cli')['plain_token']];
    $this->withHeaders($key)->postJson('/api/shorten', ['url' => 'https://example.com', 'alias' => 'zoned', 'starts_at' => '2036-01-01T00:00:00+07:00', 'expires_at' => '2036-02-01T00:00:00-05:00'])->assertSuccessful();
    $this->withHeaders($key)->postJson('/api/shorten', ['url' => 'https://example.com', 'alias' => 'plain-time', 'expires_at' => '2036-02-01 00:00:00'])->assertSuccessful();
    $row = Link::where('slug', 'zoned')->toBase()->first();
    expect(substr($row->starts_at, 0, 19))->toBe('2035-12-31 17:00:00')->and(substr($row->expires_at, 0, 19))->toBe('2036-02-01 05:00:00')
        ->and(Link::where('slug', 'plain-time')->sole()->expires_at->toDateTimeString())->toBe('2036-02-01 00:00:00');
    // the CSV import hands its parsed date to the same model
    $link = visited(['expires_at' => LinkImport::parseDate('2036-02-01T00:00+07:00')]);
    expect($link->fresh()->expires_at->toDateTimeString())->toBe('2036-01-31 17:00:00');
});

test('the browser patterns come from PHP files after the first time', function () {
    $folder = storage_path('framework/testing/patterns-'.uniqid());
    $parse = function (?PatternFiles $files) {
        $dd = new DeviceDetector('Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36');
        $files && $dd->setCache($files);
        $dd->parse();

        return [$dd->getDeviceName(), $dd->getClient('name'), $dd->getOs('name'), $dd->getModel()];
    };
    $forget = (fn () => PatternFiles::$lists = [])->bindTo(null, PatternFiles::class);
    try {
        $forget();
        expect($parse(new PatternFiles($folder)))->toBe($parse(null));
        $files = count(File::files($folder));
        expect($files)->toBeGreaterThan(5);
        $forget();
        expect($parse(new PatternFiles($folder)))->toBe($parse(null))->and(count(File::files($folder)))->toBe($files);
        // a broken file is read as missing
        $forget();
        File::put(File::files($folder)[0]->getPathname(), '<?php return [');
        expect($parse(new PatternFiles($folder)))->toBe($parse(null));
        // no folder to write in: slower, not wrong
        $forget();
        expect($parse(new PatternFiles('/proc/none')))->toBe($parse(null));
    } finally {
        File::deleteDirectory($folder);
        $forget();
    }
});
