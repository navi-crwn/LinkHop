<?php

use App\Http\Middleware\VerifyHubRequest;
use App\Models\Link;
use App\Models\User;
use Hop\Auth\Models\ApiToken;
use Illuminate\Support\Facades\Schema;

/*
| The API allowance belongs to the account (hop/auth 0.3): every token of a person draws from it, a token an app made
| for itself has its own, and refused requests cost nothing. The daily link quota stays on top.
*/

function limitToken(User $user, ?array $scopes = null, int $own = 100, ?string $service = null): array
{
    return ['Authorization' => 'Bearer '.ApiToken::generate($user->id, 'cli', $own, null, $scopes, $service)['plain_token']];
}

function limitLink(User $user, string $slug): Link
{
    return Link::create(['user_id' => $user->id, 'slug' => $slug, 'target_url' => 'https://example.com/'.$slug, 'status' => 'active']);
}

test('every token route says how much of the allowance is left', function () {
    $user = User::factory()->create();
    limitLink($user, 'one-link');
    $token = limitToken($user);

    $answers = [
        $this->withHeaders($token)->postJson('/api/shorten', ['url' => 'https://example.com'])->assertCreated(),
        $this->withHeaders($token)->postJson('/api/shorten', ['url' => ''])->assertStatus(422),
        $this->withHeaders($token)->getJson('/api/links/one-link')->assertOk(),
        $this->withHeaders($token)->getJson('/api/links/not-there')->assertNotFound(),
        $this->withHeaders($token)->getJson('/api/me/links')->assertOk(),
        $this->withHeaders($token)->deleteJson('/api/links/one-link')->assertOk(),
        $this->withHeaders(limitToken($user, ['bio:read']))->getJson('/api/me/links')->assertForbidden(),
    ];
    foreach ($answers as $answer) {
        $answer->assertHeader('RateLimit-Limit')->assertHeader('RateLimit-Remaining')->assertHeader('RateLimit-Reset')
            ->assertHeader('X-RateLimit-Limit')->assertHeader('X-RateLimit-Remaining')->assertHeader('X-RateLimit-Reset');
    }
    // Three writes so far (created, invalid, deleted); the 403 was not counted.
    $answers[5]->assertHeader('RateLimit-Limit', '30')->assertHeader('RateLimit-Remaining', '27');
});

test('all tokens of an account share one allowance, and a request over it is not carried out', function () {
    config(['hop-auth.api.writes_per_minute' => 2]);
    $user = User::factory()->create();
    limitLink($user, 'kept');

    $this->withHeaders(limitToken($user))->postJson('/api/shorten', ['url' => 'https://example.com/1'])->assertCreated();
    $this->withHeaders(limitToken($user))->postJson('/api/shorten', ['url' => 'https://example.com/2'])->assertCreated();
    foreach ([['postJson', '/api/shorten'], ['deleteJson', '/api/links/kept']] as [$method, $path]) {
        $refused = $this->withHeaders(limitToken($user))->{$method}($path, ['url' => 'https://example.com/3'])->assertStatus(429)
            ->assertHeader('RateLimit-Remaining', '0')->assertJsonStructure(['success', 'error', 'message', 'retry_after']);
        expect((int) $refused->headers->get('Retry-After'))->toBe($refused->json('retry_after'))->toBeGreaterThan(0);
    }
    expect(Link::where('user_id', $user->id)->count())->toBe(3);

    // Reading has its own, larger room, and so have other people.
    $this->withHeaders(limitToken($user))->getJson('/api/me/links')->assertOk();
    $this->withHeaders(limitToken(User::factory()->create()))->postJson('/api/shorten', ['url' => 'https://example.com'])->assertCreated();
});

test('a token with a cap of its own stops there, the old value 100 is no cap', function () {
    $user = User::factory()->create();
    $capped = limitToken($user, null, 1);
    $this->withHeaders($capped)->getJson('/api/me/links')->assertOk();
    $this->withHeaders($capped)->getJson('/api/me/links')->assertStatus(429);
    $this->withHeaders(limitToken($user))->getJson('/api/me/links')->assertOk()->assertHeader('RateLimit-Limit', '60');
});

test('a token BioHop made for itself does not use up the allowance of the person, and no service column is needed', function () {
    config(['hop-auth.api.per_minute' => 1]);
    $user = User::factory()->create();
    expect(Schema::hasColumn('api_tokens', 'service'))->toBeFalse();
    $this->withHeaders(limitToken($user))->getJson('/api/me/links')->assertOk();
    $this->withHeaders(limitToken($user, null, 100, 'biohop'))->getJson('/api/me/links')->assertStatus(429);

    Schema::table('api_tokens', fn ($t) => $t->string('service', 32)->nullable());
    $service = limitToken($user, null, 100, 'biohop');
    $this->withHeaders($service)->getJson('/api/me/links')->assertOk();
    $this->withHeaders($service)->getJson('/api/me/links')->assertStatus(429);
});

test('requests with a bad token are slowed down per address, a valid token from there is not', function () {
    $valid = limitToken(User::factory()->create());
    foreach (range(1, 30) as $i) {
        $this->withHeaders(['Authorization' => 'Bearer hlk_wrong'.$i])->getJson('/api/me/links')->assertUnauthorized();
    }
    $this->withHeaders(['Authorization' => 'Bearer hlk_wrong'])->getJson('/api/me/links')->assertStatus(429)->assertHeader('Retry-After');
    $this->withHeaders($valid)->getJson('/api/me/links')->assertOk();
});

test('the daily link quota still answers in its own words', function () {
    config(['limits.user.max_links_per_day' => 1]);
    $token = limitToken(User::factory()->create());
    $this->withHeaders($token)->postJson('/api/shorten', ['url' => 'https://example.com/1'])->assertCreated();
    $this->withHeaders($token)->postJson('/api/shorten', ['url' => 'https://example.com/2'])->assertStatus(429)
        ->assertJsonPath('error', 'Quota Exceeded')->assertJsonPath('message', 'Daily link quota reached. Please try again tomorrow.')
        ->assertHeader('RateLimit-Remaining', '28');
});

test('the pages about the API take the numbers from the settings', function () {
    config(['hop-auth.api.per_minute' => 71, 'hop-auth.api.per_hour' => 712, 'hop-auth.api.writes_per_minute' => 33, 'hop-auth.api.writes_per_hour' => 334, 'limits.user.max_links_per_day' => 55]);
    foreach (['/api-docs', '/docs'] as $path) {
        $this->actingAs(User::factory()->create())->get($path)->assertOk()
            ->assertSee('71 a minute, 712 an hour')->assertSee('33 a minute, 334 an hour')->assertSee('55 a day');
    }
});

test('the hub may send an event this app does not know, such as revoked tokens', function () {
    $secret = str_repeat('s', 40);
    config(['hop-auth.secret' => $secret]);
    $body = json_encode(['id' => 'evt-1', 'type' => 'api_tokens.revoked', 'event' => 'api_tokens.revoked', 'data' => ['sub' => '1']]);
    $ts = time();
    $this->call('POST', '/hop/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HOP_TIMESTAMP' => (string) $ts,
        'HTTP_X_HOP_SIGNATURE' => VerifyHubRequest::sign($secret, $ts, 'POST', '/hop/events', $body)], $body)->assertSuccessful();
});
