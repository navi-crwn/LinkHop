<?php

use App\Models\AbuseFlag;
use App\Models\HopApp;
use App\Models\Link;
use App\Models\User;
use App\Support\DeepLinks;
use App\Support\LinkModeration;
use Hop\Auth\Models\ApiToken;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Hop\Safety\LinkSafety;
use Hop\Safety\Models\DomainBlacklist;

/*
| Every address a link can send someone to is checked when the link is saved and by abuse:scan later
| (Link::destinations), and a finding an admin dismissed keeps the scan away from exactly that and nothing else.
*/

function badHost(string $host = 'turned-bad.example'): void
{
    DomainBlacklist::firstOrCreate(['domain' => $host, 'match_type' => 'exact'], ['category' => 'phishing']);
    app(LinkSafety::class)->forgetBlacklist();
}

/** One way per field to send a visitor to the bad host. */
dataset('ways to a destination', [
    'main' => [['target_url' => 'https://turned-bad.example/x']],
    'routing rule' => [['routing_rules' => [['country' => [], 'language' => [], 'device' => 'mobile', 'os' => 'any', 'browser' => 'any', 'url' => 'https://turned-bad.example/x']]]],
    'A/B variant' => [['ab_variants' => [['url' => 'https://example.com/a', 'weight' => 1], ['url' => 'https://turned-bad.example/x', 'weight' => 1]]]],
    'fallback' => [['fallback_url' => 'https://turned-bad.example/x']],
    'iOS app page' => [['app_links' => ['mode' => 'custom', 'ios' => 'https://turned-bad.example/x']]],
    'page inside an intent' => [['app_links' => ['mode' => 'custom', 'android' => 'intent://turned-bad.example/x#Intent;scheme=https;package=com.example.app;end']]],
    'fallback inside an intent' => [['app_links' => ['mode' => 'custom', 'android' => 'intent://item/1#Intent;scheme=myapp;package=com.example.app;S.browser_fallback_url=https%3A%2F%2Fturned-bad.example%2Fx;end']]],
    'browser scheme' => [['app_links' => ['mode' => 'custom', 'ios' => 'googlechromes://turned-bad.example/x']]],
    'address handed to an app' => [['app_links' => ['mode' => 'custom', 'ios' => 'firefox://open-url?url=https%3A%2F%2Fturned-bad.example%2Fx']]],
]);

test('the scan switches a link off for any address that turned bad later', function (array $field) {
    $owner = User::factory()->create();
    $link = Link::create($field + ['user_id' => $owner->id, 'slug' => 'later', 'target_url' => 'https://example.com', 'status' => 'active']);
    $fine = Link::create(['user_id' => User::factory()->create()->id, 'slug' => 'fine', 'target_url' => 'https://example.com', 'status' => 'active',
        'app_links' => ['mode' => 'custom', 'ios' => 'myapp://item/1', 'android' => 'intent://item/1#Intent;scheme=myapp;package=com.example.app;end']]);
    badHost();
    $this->artisan('abuse:scan', ['--full' => true])->assertSuccessful();

    expect($link->fresh()->status)->toBe('inactive')->and($fine->fresh()->status)->toBe('active')
        ->and(AbuseFlag::where('subject_type', 'link')->where('subject_id', $link->id)->value('summary'))->toBe('/later -> turned-bad.example');
})->with('ways to a destination');

test('the same address is refused when the link is saved, in the form and in the API', function (array $field) {
    badHost();
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $this->actingAs($owner)->post(route('links.store'), $field + ['target_url' => 'https://example.com', 'status' => 'active'])->assertSessionHasErrors();
    $token = ApiToken::generate($owner->id, 'cli')['plain_token'];
    $api = ['url' => $field['target_url'] ?? 'https://example.com'] + array_diff_key($field, ['target_url' => 1]);
    $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/shorten', $api)->assertUnprocessable();
    expect(Link::count())->toBe(0);
})->with('ways to a destination');

test('a message of the WhatsApp rotator is read by the scan too', function () {
    $owner = User::factory()->create();
    $link = Link::create(['user_id' => $owner->id, 'slug' => 'wa', 'target_url' => 'https://wa.me/628111111111', 'status' => 'active', 'wa_mode' => 'round_robin',
        'wa_numbers' => [['id' => 1, 'number' => '628111111111', 'weight' => 1, 'message' => ''], ['id' => 2, 'number' => '628222222222', 'weight' => 1, 'message' => 'Daftar slot gacor maxwin sekarang']]]);
    $this->artisan('abuse:scan', ['--full' => true])->assertSuccessful();
    expect($link->fresh()->status)->toBe('inactive');
});

test('several slightly odd addresses do not add up to one bad link', function () {
    config(['safety.weights.risky_tld' => 35, 'safety.weights.file_host' => 35]);
    $owner = User::factory()->create();
    $link = Link::create(['user_id' => $owner->id, 'slug' => 'odd', 'target_url' => 'https://mediafire.com/a', 'fallback_url' => 'https://example.tk/b', 'status' => 'active']);
    $this->artisan('abuse:scan', ['--full' => true])->assertSuccessful();
    expect($link->fresh()->status)->toBe('active')->and(AbuseFlag::sole()->score)->toBe(35);
});

test('an app address that opens no web page has no destination', function () {
    expect(DeepLinks::webAddresses('myapp://item/1'))->toBe([])->and(DeepLinks::webAddresses('market://details?id=com.example'))->toBe([])
        ->and(DeepLinks::webAddresses('intent://item/1#Intent;scheme=myapp;package=com.example.app;end'))->toBe([]);
});

test('a dismissed finding covers its address and signals, and a new address is looked at again', function () {
    $owner = User::factory()->create();
    $link = Link::create(['user_id' => $owner->id, 'slug' => 'gacor-info', 'target_url' => 'https://example.com', 'status' => 'active']);
    $scan = fn () => $this->artisan('abuse:scan', ['--full' => true])->assertSuccessful();
    $scan();
    expect($link->fresh()->status)->toBe('inactive');
    LinkModeration::lift($link->fresh());
    $scan();
    expect($link->fresh()->status)->toBe('active');

    // the same signals about another address are a new question
    $link->fresh()->update(['target_url' => 'https://example.org/elsewhere']);
    $scan();
    expect($link->fresh()->status)->toBe('inactive');
});

test('a dismissed mild finding does not protect a link from a new signal', function () {
    $owner = User::factory()->create();
    $link = Link::create(['user_id' => $owner->id, 'slug' => 'mild', 'target_url' => 'https://voe.sx/e/abc', 'status' => 'active']);
    $this->artisan('abuse:scan', ['--full' => true]);
    AbuseFlag::sole()->update(['status' => 'dismissed']);
    $this->artisan('abuse:scan', ['--full' => true]);
    expect(AbuseFlag::count())->toBe(1);

    $link->update(['custom_title' => 'Slot gacor maxwin']);
    $this->artisan('abuse:scan', ['--full' => true]);
    expect($link->fresh()->status)->toBe('inactive');
});

test('a block list hit is never dismissed for good, and an old dismissal without details keeps its host', function () {
    $owner = User::factory()->create();
    $old = Link::create(['user_id' => $owner->id, 'slug' => 'gacor-old', 'target_url' => 'https://example.com', 'status' => 'active']);
    AbuseFlag::create(['subject_type' => 'link', 'subject_id' => $old->id, 'score' => 60, 'signals' => ['gambling'], 'action' => 'disabled', 'status' => 'dismissed', 'summary' => '/gacor-old -> example.com']);
    $this->artisan('abuse:scan', ['--full' => true]);
    expect($old->fresh()->status)->toBe('active');
    $old->update(['target_url' => 'https://example.org']);
    $this->artisan('abuse:scan', ['--full' => true]);
    expect($old->fresh()->status)->toBe('inactive');

    $listed = Link::create(['user_id' => User::factory()->create()->id, 'slug' => 'listed', 'target_url' => 'https://turned-bad.example', 'status' => 'active']);
    badHost();
    $this->artisan('abuse:scan', ['--full' => true]);
    LinkModeration::lift($listed->fresh());
    $this->artisan('abuse:scan', ['--full' => true]);
    expect($listed->fresh()->status)->toBe('inactive');
});

test('every hourly run also takes older links, the longest-unchecked first, without counting as an edit', function () {
    config(['shortener.rescan.per_run' => 2]);
    $owner = User::factory()->create();
    $made = collect(['one', 'two', 'three'])->map(fn ($slug) => Link::create(['user_id' => $owner->id, 'slug' => $slug, 'target_url' => "https://{$slug}.example", 'status' => 'active']));
    Link::query()->toBase()->update(['created_at' => now()->subDays(30), 'updated_at' => now()->subDays(30)]);
    Link::whereKey($made[0]->id)->toBase()->update(['last_safety_scan_at' => now()->subDays(3)]);
    $asked = [];
    $safety = Mockery::mock(app(LinkSafety::class))->makePartial();
    $safety->shouldReceive('withDomainAge')->andReturnSelf();
    $safety->shouldReceive('assess')->andReturnUsing(function ($url, $text = '', $remote = false) use (&$asked) {
        $asked[] = [$url, $remote];

        return ['score' => 0, 'signals' => []];
    });
    app()->instance(LinkSafety::class, $safety);

    $this->artisan('abuse:scan', ['--since' => '75m'])->assertSuccessful();
    expect($asked)->toBe([['https://two.example', true], ['https://three.example', true]]);
    $this->artisan('abuse:scan', ['--since' => '75m'])->assertSuccessful();
    expect($asked[2] ?? null)->toBe(['https://one.example', true])->and($asked)->toHaveCount(3);
    expect($made[1]->fresh()->updated_at->lt(now()->subDays(29)))->toBeTrue();
});

test('bio pages are left to BioHop when it is installed, and scanned here when it is not', function () {
    $user = User::factory()->create();
    $page = BioPage::create(['user_id' => $user->id, 'slug' => 'biopage', 'title' => 'P', 'theme' => 'default', 'is_published' => true]);
    $block = BioLink::create(['bio_page_id' => $page->id, 'type' => 'link', 'title' => 'B', 'url' => 'https://turned-bad.example', 'is_active' => true, 'order' => 0]);
    badHost();
    $app = HopApp::factory()->create(['slug' => 'biohop', 'status' => 'active']);
    $this->artisan('abuse:scan', ['--full' => true])->assertSuccessful();
    expect($block->fresh()->is_active)->toBeTrue();
    $app->delete();
    $this->artisan('abuse:scan', ['--full' => true])->assertSuccessful();
    expect($block->fresh()->is_active)->toBeFalse();
})->group('bio');

test('"Scan again" checks every address too, and a dismissed finding does not answer for a block list hit', function () {
    $link = Link::create(['user_id' => User::factory()->create()->id, 'slug' => 'again', 'target_url' => 'https://example.com', 'fallback_url' => 'https://turned-bad.example/x', 'status' => 'active']);
    AbuseFlag::create(['subject_type' => 'link', 'subject_id' => $link->id, 'score' => 60, 'signals' => ['phishing', 'blacklisted'], 'action' => 'disabled', 'status' => 'dismissed', 'summary' => '/again -> turned-bad.example']);
    $this->artisan('abuse:scan', ['--link' => $link->id])->assertSuccessful();
    expect($link->fresh()->status)->toBe('active');
    badHost();
    $this->artisan('abuse:scan', ['--link' => $link->id])->assertSuccessful();
    expect($link->fresh()->status)->toBe('inactive');
});

test('lifting a decision lets a held guest link through, and a hold on it stays out of a claim', function () {
    $link = Link::create(['slug' => 'guest', 'target_url' => 'https://example.com', 'status' => 'active', 'safety_status' => 'pending']);
    AbuseFlag::create(['subject_type' => 'link', 'subject_id' => $link->id, 'score' => 0, 'signals' => ['guest_burst'], 'action' => 'flagged', 'status' => 'open']);
    LinkModeration::hold($link);
    expect(AbuseFlag::locks('link', $link->id))->toBeTrue();
    LinkModeration::lift($link->fresh());
    expect($link->fresh()->status)->toBe('active')->and($link->fresh()->safety_status)->toBe('safe');
});
