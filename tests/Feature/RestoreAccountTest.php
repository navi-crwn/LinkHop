<?php

use App\Jobs\ActivateAtHub;
use App\Models\AbuseFlag;
use App\Models\HopApp;
use App\Models\HopAudit;
use App\Models\Link;
use App\Models\RetiredSlug;
use App\Models\User;
use App\Services\HubAccounts;
use App\Support\HopSignature;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
| What Imperium does about an account the scan suspended, and about a link: the hub has to hear of the first, or the other
| apps go on refusing the account; the name of the second stays closed for a while, as after every other way of deleting.
*/

const HUB_ACTIVATE = 'https://hub.example.test/api/hop/accounts/activate';
const IMPERIUM_KEY = 'imperium-secret-that-is-long-enough-1234';

beforeEach(function () {
    config(['hop.hub_url' => 'https://hub.example.test', 'hop-auth.secret' => str_repeat('k', 40), 'hop-auth.app' => 'linkhop']);
    HopApp::factory()->imperium(IMPERIUM_KEY)->create();
    Queue::fake([ActivateAtHub::class]);
});

function fromImperium(string $path, array $body)
{
    $json = json_encode($body);
    $ts = (string) time();
    $nonce = HopSignature::b64(random_bytes(16));
    $signature = HopSignature::b64(hash_hmac('sha256', HopSignature::stringToSign('imperium', $ts, $nonce, 'POST', $path, $json), IMPERIUM_KEY, true));

    return test()->call('POST', $path, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HOP_APP' => 'imperium',
        'HTTP_X_HOP_TIMESTAMP' => $ts, 'HTTP_X_HOP_NONCE' => $nonce, 'HTTP_X_HOP_ACTOR' => '7', 'HTTP_X_HOP_SIGNATURE' => $signature], $json);
}

/** @return array{0: User, 1: AbuseFlag} */
function suspendedByScan(): array
{
    $user = User::factory()->create(['status' => User::STATUS_SUSPENDED]);
    $flag = AbuseFlag::create(['subject_type' => 'user', 'subject_id' => $user->id, 'user_id' => $user->id, 'score' => 100, 'signals' => [],
        'action' => AbuseFlag::ACTION_SUSPENDED, 'status' => AbuseFlag::STATUS_OPEN, 'summary' => 'x']);

    return [$user, $flag];
}

test('restoring an account asks the hub, which tells every app', function () {
    [$user, $flag] = suspendedByScan();
    Link::create(['user_id' => $user->id, 'slug' => 'theirs', 'target_url' => 'https://example.com', 'status' => 'active']);
    Http::fake([HUB_ACTIVATE => function ($request) use ($user) {
        $h = fn (string $name) => $request->header($name)[0];
        $base = HopSignature::stringToSign('linkhop', $h('X-HOP-Timestamp'), $h('X-HOP-Nonce'), 'POST', '/api/hop/accounts/activate', $request->body());
        expect($h('X-HOP-Signature'))->toBe(HopSignature::b64(hash_hmac('sha256', $base, str_repeat('k', 40), true)))
            ->and($h('X-HOP-Actor'))->toBe('7')
            ->and($request->data())->toBe(['sub' => (string) $user->id, 'reason' => 'my mistake', 'source' => 'linkhop:finding-restored']);
        User::whereKey($user->id)->toBase()->update(['status' => User::STATUS_ACTIVE]);

        return Http::response(['ok' => true]);
    }, '*' => Http::response([], 500)]);
    $this->get('/l/theirs')->assertNotFound();

    fromImperium("/api/hop/reports/flag/{$flag->id}/actions", ['action' => 'restore', 'reason' => 'my mistake'])->assertOk()->assertJsonPath('data.status', 'dismissed');
    expect($user->fresh()->isSuspended())->toBeFalse();
    $this->get('/l/theirs')->assertRedirect('https://example.com');
    Http::assertSent(fn ($request) => $request->url() === HUB_ACTIVATE);
    Queue::assertNothingPushed();

    // pressed again: the finding is closed, nobody is asked twice
    fromImperium("/api/hop/reports/flag/{$flag->id}/actions", ['action' => 'restore'])->assertOk();
    expect(Http::recorded(fn ($request) => $request->url() === HUB_ACTIVATE))->toHaveCount(1);
});

test('a hub that is down, or older: restored here, and asked again later', function (mixed $answer) {
    [$user, $flag] = suspendedByScan();
    Http::fake([HUB_ACTIVATE => $answer === 'down' ? Http::failedConnection() : Http::response(...$answer)]);
    fromImperium("/api/hop/reports/flag/{$flag->id}/actions", ['action' => 'restore'])->assertOk();

    expect($user->fresh()->isSuspended())->toBeFalse()->and($flag->fresh()->status)->toBe(AbuseFlag::STATUS_DISMISSED);
    Queue::assertPushed(ActivateAtHub::class, fn (ActivateAtHub $job) => $job->userId === $user->id);
})->with([
    'down' => ['down'],
    'no such route' => [[['message' => 'The route api/hop/accounts/activate could not be found.'], 404]],
    'error' => [[['message' => 'Server Error'], 500]],
]);

test('a suspension an admin decided is not lifted by restoring a finding', function () {
    [$user, $flag] = suspendedByScan();
    Http::fake([HUB_ACTIVATE => Http::response(['ok' => false, 'error' => 'suspended_by_admin'], 409)]);
    fromImperium("/api/hop/reports/flag/{$flag->id}/actions", ['action' => 'restore'])->assertStatus(409)->assertJsonPath('error', 'suspended_by_admin');

    expect($user->fresh()->isSuspended())->toBeTrue()->and($flag->fresh()->status)->toBe(AbuseFlag::STATUS_OPEN)->and(HopAudit::count())->toBe(0);
    Queue::assertNothingPushed();
});

test('the later try fails loudly while the hub is away, and stops when the account was suspended again', function () {
    $user = User::factory()->create();
    Http::fake([HUB_ACTIVATE => Http::sequence()->push([], 503)->push(['ok' => true])]);
    $job = new ActivateAtHub($user->id, 'test');
    expect(fn () => $job->handle(app(HubAccounts::class)))->toThrow(RuntimeException::class);
    $job->handle(app(HubAccounts::class));
    $user->update(['status' => User::STATUS_SUSPENDED]);
    $job->handle(app(HubAccounts::class));
    Http::assertSentCount(2);
});

test('the name of a link that was deleted from Imperium, by an admin or by the purge is closed to everybody', function (string $how) {
    $owner = User::factory()->create();
    $link = Link::create(['user_id' => $owner->id, 'slug' => 'taken-down', 'target_url' => 'https://example.com', 'status' => $how === 'purge' ? 'inactive' : 'active']);
    match ($how) {
        'imperium' => fromImperium("/api/hop/content/link/{$link->id}/actions", ['action' => 'delete'])->assertOk(),
        'admin' => $this->actingAs(User::factory()->owner()->create())->deleteJson(route('links.destroy', $link))->assertOk(),
        'purge' => (function () use ($link) {
            AbuseFlag::create(['subject_type' => 'link', 'subject_id' => $link->id, 'score' => 60, 'signals' => ['gambling'], 'action' => 'disabled', 'status' => 'open'])
                ->forceFill(['created_at' => now()->subDays(40)])->save();
            $this->artisan('abuse:scan', ['--full' => true, '--purge' => true])->assertSuccessful();
        })(),
    };
    expect(Link::whereKey($link->id)->exists())->toBeFalse()
        ->and(RetiredSlug::isBlocked('taken-down', User::factory()->create()->id))->toBeTrue()
        ->and(RetiredSlug::isBlocked('taken-down', $owner->id))->toBeTrue();
})->with(['imperium', 'admin', 'purge']);
