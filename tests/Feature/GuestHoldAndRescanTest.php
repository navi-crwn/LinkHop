<?php

use App\Console\Commands\AbuseScan;
use App\Models\AbuseFlag;
use App\Models\AbuseReport;
use App\Models\HopApp;
use App\Models\Link;
use App\Models\User;
use App\Services\GuestLinkPolicy;
use App\Support\GuestClaim;
use App\Support\HopSignature;
use Hop\Safety\Models\DomainBlacklist;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/* "Scan again" scans, a link held after a burst waits for a person, and a closed report blocks nothing. */

const SCAN_SECRET = 'imperium-secret-that-is-long-enough-1234';

beforeEach(function () {
    Http::fake(['*' => Http::response('', 404)]);
    HopApp::factory()->imperium(SCAN_SECRET)->create();
});

function asImperium(string $path, string $action)
{
    $json = json_encode(['action' => $action, 'reason' => 'test']);
    [$ts, $nonce] = [(string) time(), HopSignature::b64(random_bytes(16))];
    $sig = HopSignature::b64(hash_hmac('sha256', HopSignature::stringToSign('imperium', $ts, $nonce, 'POST', $path, $json), SCAN_SECRET, true));

    return test()->call('POST', $path, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HOP_APP' => 'imperium',
        'HTTP_X_HOP_TIMESTAMP' => $ts, 'HTTP_X_HOP_NONCE' => $nonce, 'HTTP_X_HOP_ACTOR' => '7', 'HTTP_X_HOP_SIGNATURE' => $sig], $json);
}

function heldLink(): Link
{
    $link = Link::create(['slug' => 'held001', 'target_url' => 'https://example.com/claim', 'status' => 'active']);
    $link->forceFill(['safety_status' => Link::SAFETY_PENDING])->save();
    app(GuestLinkPolicy::class)->flagBurst($link, $link->target_url);

    return $link;
}

test('scan again looks at an old link now, switches a bad one off and leaves the account alone', function () {
    $user = User::factory()->create();
    $bad = Link::create(['user_id' => $user->id, 'slug' => 'oldbad1', 'target_url' => 'https://evil.test/x', 'status' => 'active']);
    $good = Link::create(['user_id' => $user->id, 'slug' => 'oldgood', 'target_url' => 'https://example.com/x', 'status' => 'active']);
    Link::query()->toBase()->update(['updated_at' => now()->subDays(20)]);
    DomainBlacklist::create(['domain' => 'evil.test', 'match_type' => 'exact', 'category' => 'malware']);

    asImperium("/api/hop/content/link/{$bad->id}/actions", 'rescan')->assertOk()->assertJsonPath('data.status', 'disabled');
    asImperium("/api/hop/content/link/{$good->id}/actions", 'rescan')->assertOk()->assertJsonPath('data.id', (string) $good->id);

    expect($bad->fresh()->status)->toBe(Link::STATUS_INACTIVE)
        ->and($good->fresh()->status)->toBe(Link::STATUS_ACTIVE)
        ->and($good->fresh()->last_safety_scan_at)->not->toBeNull()
        ->and($good->fresh()->updated_at->isToday())->toBeFalse()
        ->and(AbuseFlag::where('subject_type', 'link')->pluck('subject_id')->all())->toBe([$bad->id])
        ->and($user->fresh()->isSuspended())->toBeFalse()
        ->and(Cache::get(AbuseScan::LAST_RUN_KEY))->toBeNull();
});

test('scan again says so when it does not scan', function () {
    $off = Link::create(['slug' => 'offlink', 'target_url' => 'https://example.com/x', 'status' => 'inactive']);

    asImperium("/api/hop/content/link/{$off->id}/actions", 'rescan')->assertStatus(422);
    $this->artisan('abuse:scan', ['--link' => $off->id])->assertFailed();
    $this->artisan('abuse:scan', ['--link' => 999999])->assertFailed();
});

test('a link held after a burst stays behind the warning page through every scan', function () {
    $held = heldLink();
    $waiting = Link::create(['slug' => 'waiting', 'target_url' => 'https://example.com/other', 'status' => 'active']);
    $waiting->forceFill(['safety_status' => Link::SAFETY_PENDING])->save();

    $this->artisan('abuse:scan')->assertSuccessful();
    $this->artisan('abuse:scan', ['--full' => true])->assertSuccessful();
    $this->artisan('abuse:scan', ['--link' => $held->id])->assertSuccessful();

    expect($held->fresh()->safety_status)->toBe(Link::SAFETY_PENDING)
        ->and($waiting->fresh()->safety_status)->toBe(Link::SAFETY_SAFE);
    $this->get('/l/held001')->assertSee('Unverified destination');
});

test('an admin lets a held link go, by its finding or by switching the link on', function (string $how) {
    $held = heldLink();
    $path = $how === 'enable' ? "/api/hop/content/link/{$held->id}/actions" : '/api/hop/reports/flag/'.AbuseFlag::sole()->id.'/actions';

    asImperium($path, $how)->assertOk();

    expect($held->fresh()->safety_status)->toBe(Link::SAFETY_SAFE);
    $this->get('/l/held001')->assertRedirect('https://example.com/claim');
})->with(['restore', 'enable']);

test('a guest link can be claimed again once the report about it is closed', function () {
    $token = str_repeat('a', 40);
    $link = Link::create(['slug' => 'claimme', 'target_url' => 'https://example.com/c', 'status' => 'active']);
    $link->forceFill(['claim_token_hash' => GuestClaim::hash($token)])->save();
    $report = AbuseReport::create(['slug' => 'claimme', 'reason' => 'spam', 'status' => 'open', 'url' => 'https://hel.ink/l/claimme']);
    expect(GuestClaim::claimable($token)->count())->toBe(0);

    asImperium("/api/hop/reports/report/{$report->id}/actions", 'investigate')->assertOk();
    expect(GuestClaim::claimable($token)->count())->toBe(0);

    asImperium("/api/hop/reports/report/{$report->id}/actions", 'dismiss')->assertOk();
    expect(GuestClaim::claimable($token)->count())->toBe(1);
});

test('Imperium is told how long guest links are kept', function () {
    $path = '/api/hop/settings';
    [$ts, $nonce] = [(string) time(), HopSignature::b64(random_bytes(16))];
    $sig = HopSignature::b64(hash_hmac('sha256', HopSignature::stringToSign('imperium', $ts, $nonce, 'GET', $path, ''), SCAN_SECRET, true));
    $res = $this->call('GET', $path, [], [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_HOP_APP' => 'imperium',
        'HTTP_X_HOP_TIMESTAMP' => $ts, 'HTTP_X_HOP_NONCE' => $nonce, 'HTTP_X_HOP_ACTOR' => '7', 'HTTP_X_HOP_SIGNATURE' => $sig])->assertOk();

    $facts = collect($res->json('data'))->pluck('value', 'key');
    expect((int) $facts['guest_link_max_days'])->toBe((int) config('shortener.guest_max_days'))->toBeGreaterThan(0)
        ->and((int) $facts['guest_link_idle_days'])->toBe((int) config('shortener.guest_idle_days'))->toBeGreaterThan(0);
});
