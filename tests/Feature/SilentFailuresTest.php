<?php

use App\Jobs\LogLinkClick;
use App\Jobs\SuspendAtHub;
use App\Models\AbuseFlag;
use App\Models\Link;
use App\Models\LinkClick;
use App\Models\Role;
use App\Models\User;
use App\Services\GeoIpService;
use App\Services\LinkService;
use App\Support\HopSignature;
use App\Support\VisitorHash;
use Hop\Safety\Models\DomainBlacklist;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

const HUB_SUSPEND = 'https://hub.example.test/api/hop/accounts/suspend';

function plainLink(User $user, string $slug, string $url = 'https://example.com'): Link
{
    return Link::create(['user_id' => $user->id, 'slug' => $slug, 'target_url' => $url, 'status' => 'active']);
}

/** An account whose link the scan disables with a score that suspends. */
function offender(): User
{
    DomainBlacklist::firstOrCreate(['domain' => 'evil.test'], ['match_type' => 'exact', 'category' => 'malware']);
    $user = User::factory()->create();
    plainLink($user, 'bad-'.$user->id, 'https://evil.test/x');
    plainLink($user, 'other-'.$user->id);

    return $user;
}

test('a click keeps only the visitor hash of the day, and the export still counts visitors', function () {
    Http::fake(['*' => Http::response([], 500)]); // no country lookup
    $user = User::factory()->create();
    $link = plainLink($user, 'counted');
    foreach ([['203.0.113.7', 0], ['203.0.113.7', 0], ['203.0.113.8', 0]] as [$ip]) {
        (new LogLinkClick($link->id, $ip, null, 'Mozilla/5.0 (X11; Linux x86_64) Firefox/130.0'))->handle(app(GeoIpService::class));
    }
    expect(LinkClick::pluck('ip_address')->filter()->all())->toBe([])
        ->and(LinkClick::pluck('visitor_hash')->unique()->count())->toBe(2)
        ->and(LinkClick::first()->visitor_hash)->not->toBe(VisitorHash::make('203.0.113.7'));

    $csv = $this->actingAs($user)->post(route('settings.export'), ['format' => 'csv'])->assertOk()->streamedContent();
    $rows = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), explode("\n", trim($csv)));
    expect(array_combine($rows[0], $rows[1]))->toMatchArray(['Total Clicks' => '3', 'Unique Visitors (Last 30 Days)' => '2']);
});

test('the queue health page answers 503 when the worker is silent', function () {
    Cache::forget('queue:heartbeat');
    $this->getJson('/health/queue')->assertStatus(503)->assertJsonPath('status', 'stale');
    Cache::put('queue:heartbeat', now()->toDateTimeString(), 300);
    $this->getJson('/health/queue')->assertOk()->assertJsonPath('status', 'ok');
});

test('no scheduled job can be kept away for a day by a run that died', function () {
    $locked = collect(app(Schedule::class)->events())->filter->withoutOverlapping;
    expect($locked)->not->toBeEmpty();
    foreach ($locked as $event) {
        expect($event->expiresAt)->toBeLessThanOrEqual(360, (string) $event->command);
    }
});

test('links stop at once when the account is suspended or the link is switched off, however the name was typed', function () {
    Http::fake(['*' => Http::response([], 500)]); // no country lookup
    $user = User::factory()->create();
    $link = plainLink($user, 'MixedCase');
    $this->get('/l/MixedCase')->assertRedirect();
    // As the hub writes it: no event, and the cached copy still says "active".
    User::whereKey($user->id)->toBase()->update(['status' => User::STATUS_SUSPENDED]);
    $this->get('/l/MixedCase')->assertNotFound();
    User::whereKey($user->id)->toBase()->update(['status' => User::STATUS_ACTIVE]);
    $this->get('/l/MixedCase')->assertRedirect();

    $links = app(LinkService::class);
    expect($links->cacheKey('MIXEDCASE'))->toBe($links->cacheKey($link->slug));
    if (DB::getDriverName() !== 'sqlite') {
        // MySQL and MariaDB: both spellings open the one link, and both stop when it is switched off.
        $this->get('/l/MIXEDCASE')->assertRedirect('https://example.com');
        $link->update(['status' => 'inactive']);
        $this->get('/l/MIXEDCASE')->assertNotFound();

        return;
    }
    // SQLite can hold two names that differ only in case: they never answer for each other.
    plainLink($user, 'mixedcase', 'https://example.org/second');
    $this->get('/l/mixedcase')->assertRedirect('https://example.org/second');
    $this->get('/l/MixedCase')->assertRedirect('https://example.com');
});

describe('the abuse scan and the hub', function () {
    beforeEach(function () {
        config(['hop.hub_url' => 'https://hub.example.test', 'hop-auth.secret' => str_repeat('k', 40), 'hop-auth.app' => 'linkhop']);
        Queue::fake([SuspendAtHub::class]);
    });

    test('the hub is asked to suspend, with a signed request, and writes the status itself', function () {
        $user = offender();
        Http::fake([HUB_SUSPEND => function ($request) use ($user) {
            $h = fn (string $name) => $request->header($name)[0];
            $base = HopSignature::stringToSign('linkhop', $h('X-HOP-Timestamp'), $h('X-HOP-Nonce'), 'POST', '/api/hop/accounts/suspend', $request->body());
            expect($h('X-HOP-Signature'))->toBe(HopSignature::b64(hash_hmac('sha256', $base, str_repeat('k', 40), true)))
                ->and($request->data()['sub'])->toBe((string) $user->id)->and($request->data())->toHaveKeys(['reason', 'source']);
            User::whereKey($user->id)->toBase()->update(['status' => User::STATUS_SUSPENDED]);

            return Http::response(['ok' => true]);
        }, '*' => Http::response([], 500)]);

        $this->artisan('abuse:scan', ['--full' => true])->assertSuccessful();
        expect($user->fresh()->isSuspended())->toBeTrue();
        $this->get('/l/other-'.$user->id)->assertNotFound();
        Http::assertSentCount(1);
        Queue::assertNothingPushed();
    });

    test('a hub that is down, or older, does not stop the scan: suspended here, asked again later', function (mixed $answer) {
        $user = offender();
        Http::fake([HUB_SUSPEND => $answer === 'down' ? Http::failedConnection() : Http::response(...$answer), '*' => Http::response([], 500)]);
        $this->artisan('abuse:scan', ['--full' => true])->assertSuccessful();

        expect($user->fresh()->isSuspended())->toBeTrue();
        Queue::assertPushed(SuspendAtHub::class, fn (SuspendAtHub $job) => $job->userId === $user->id);
    })->with([
        'down' => ['down'],
        'no such route' => [[['message' => 'The route api/hop/accounts/suspend could not be found.'], 404]],
        'app not registered' => [[['ok' => false, 'error' => 'not_configured'], 404]],
        'error' => [[['message' => 'Server Error'], 500]],
    ]);

    test('nobody who holds a role is suspended, whoever notices it', function () {
        $moderator = offender();
        Role::create(['user_id' => $moderator->id, 'role' => 'admin', 'app_slug' => 'biohop']);
        $known = offender();
        Http::fake([HUB_SUSPEND => Http::response(['ok' => false, 'error' => 'protected_account'], 409), '*' => Http::response([], 500)]);

        $this->artisan('abuse:scan', ['--full' => true])->expectsOutputToContain('NOT SUSPENDED, holds a role')->assertSuccessful();
        expect($moderator->fresh()->isSuspended())->toBeFalse()->and($known->fresh()->isSuspended())->toBeFalse()
            ->and(AbuseFlag::where('subject_type', 'user')->count())->toBe(0)
            // the harmful link itself is still switched off, the harmless one is not
            ->and(Link::where('slug', 'bad-'.$moderator->id)->value('status'))->toBe('inactive')
            ->and(Link::where('slug', 'other-'.$moderator->id)->value('status'))->toBe('active');
        Http::assertSentCount(1);
        Queue::assertNothingPushed();
    });

    test('the later try stops when the suspension was lifted, and fails loudly while the hub is away', function () {
        $user = User::factory()->create(['status' => User::STATUS_SUSPENDED]);
        Http::fake([HUB_SUSPEND => Http::sequence()->push([], 503)->push(['ok' => true])]);
        $job = new SuspendAtHub($user->id, 'test');
        expect(fn () => app()->call([$job, 'handle']))->toThrow(RuntimeException::class);
        app()->call([$job, 'handle']);
        $user->update(['status' => User::STATUS_ACTIVE]);
        app()->call([$job, 'handle']);
        Http::assertSentCount(2);
    });
});

test('a refused second file does not leave the preview of the first one standing', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $upload = fn (string $name, string $text) => $this->actingAs($user)->post('/links/import', ['file' => UploadedFile::fake()->createWithContent($name, $text)]);
    $preview = $upload('links.csv', "url\nhttps://example.com/a\n")->headers->get('Location');
    $this->get($preview)->assertSee('links/import/confirm', false);

    foreach (['photo.png' => 'x', 'links.csv' => ''] as $name => $text) {
        $this->get($preview);   // where the person is when they choose the next file
        $upload($name, $text)->assertRedirect(route('links.import'))->assertSessionHasErrors('file');
        $this->get(route('links.import'))->assertOk()->assertDontSee('links/import/confirm', false);
    }
});

test('the export asks the database the same number of questions for many links as for a few', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $export = function () use ($user) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $csv = $this->actingAs($user)->post('/settings/export')->streamedContent();
        DB::disableQueryLog();

        return [count(DB::getQueryLog()), $csv];
    };
    $add = function (int $from, int $to) use ($user) {
        foreach (range($from, $to) as $i) {
            $id = DB::table('links')->insertGetId(['user_id' => $user->id, 'slug' => "exp$i", 'target_url' => 'https://example.com', 'clicks' => 3, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('link_clicks')->insert(array_map(fn ($v) => ['link_id' => $id, 'visitor_hash' => $v, 'clicked_at' => now()], ['a', 'a', "b$i"]));
        }
    };
    $add(1, 3);
    [$few] = $export();
    $add(4, 120);
    [$many, $csv] = $export();

    expect($many)->toBe($few)->and(substr_count($csv, "\n"))->toBe(121);
    foreach (array_slice(explode("\n", trim($csv)), 1) as $line) {
        expect(str_getcsv($line, escape: '')[8])->toBe('2');
    }
});
