<?php

use App\Models\Link;
use App\Models\User;
use App\Support\LinkImport;
use Hop\Auth\Models\ApiToken;

// A destination on this site's own /l/ path sends visitors in a circle (every turn also counts a click). The
// fallback, the A/B variants and the routing rules already refused it; the main destination did not.
test('a destination that is one of our own short links is refused everywhere', function (string $address) {
    config(['shortener.public_url' => 'https://hel.ink']);
    $user = User::factory()->create();
    $token = ['Authorization' => 'Bearer '.ApiToken::generate($user->id, 'cli', 100, null, ['link:create'])['plain_token']];

    $this->actingAs($user)->postJson('/links', ['target_url' => $address, 'status' => 'active'])
        ->assertStatus(422)->assertJsonValidationErrors('target_url');
    $this->withHeaders($token)->postJson('/api/shorten', ['url' => $address])->assertStatus(422);
    expect(LinkImport::check($user, [['line' => 2, 'destination' => $address, 'slug' => '', 'tags' => '', 'folder' => '', 'expires_at' => '', 'max_clicks' => '']])[0]['status'])->toBe('error');
    expect(Link::count())->toBe(0);
})->with([
    'another link' => 'https://hel.ink/l/loop-b',
    'www and capitals' => 'https://WWW.hel.ink/L/self-1',
]);

test('other pages of the same site are still fine as a destination', function () {
    config(['shortener.public_url' => 'https://hel.ink']);
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/links', ['target_url' => 'https://hel.ink/about', 'status' => 'active'])->assertOk();
});
