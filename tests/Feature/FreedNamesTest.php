<?php

use App\Models\Link;
use App\Models\RetiredSlug;
use App\Models\User;
use App\Services\UserDeletion;
use App\Support\LinkImport;
use Hop\Auth\Models\ApiToken;

/*
| The name of a deleted link may still be printed or shared somewhere. For 90 days nobody else can take it and send
| those visitors elsewhere; the person who had it can have it back at once.
*/

const HELD = 'A link with this name was removed recently. Choose another name.';

function freedLink(User $user, string $slug): Link
{
    return Link::create(['user_id' => $user->id, 'slug' => $slug, 'target_url' => 'https://example.com/'.$slug, 'status' => 'active']);
}

function apiKeyOf(User $user): array
{
    return ['Authorization' => 'Bearer '.ApiToken::generate($user->id, 'cli')['plain_token']];
}

/** Every way to ask for a name, as another person: all of them have to refuse it. */
function expectHeldForOthers($test, string $slug): void
{
    $other = User::factory()->create();
    $test->withHeaders(apiKeyOf($other))->postJson('/api/shorten', ['url' => 'https://example.com/x', 'alias' => $slug])->assertStatus(422);
    $test->post('/shorten', ['target_url' => 'https://example.com/x', 'slug' => $slug])->assertSessionHasErrors(['slug' => HELD]);
    $test->actingAs($other)->postJson('/links', ['target_url' => 'https://example.com/x', 'slug' => strtoupper($slug), 'status' => 'active'])
        ->assertStatus(422)->assertJsonPath('errors.slug.0', HELD);
    $test->actingAs($other)->put(route('links.update', $link = freedLink($other, 'of-another')), ['target_url' => $link->target_url, 'slug' => $slug, 'status' => 'active'])
        ->assertSessionHasErrors(['slug' => HELD]);
    $test->actingAs($other)->getJson('/links/slug-check?slug='.$slug)->assertJsonPath('available', false)->assertJsonPath('message', HELD);
    $row = ['line' => '2', 'destination' => 'https://example.com/x', 'slug' => $slug, 'tags' => '', 'folder' => '', 'expires_at' => '', 'max_clicks' => ''];
    expect(LinkImport::check($other, [$row])[0])->toMatchArray(['status' => 'error', 'problems' => [HELD]])
        ->and(Link::where('slug', $slug)->exists())->toBeFalse();
}

test('a name freed by deleting the link is held for its owner', function (string $how) {
    $owner = User::factory()->create();
    $link = freedLink($owner, 'my-shop');
    $how === 'api'
        ? $this->withHeaders(apiKeyOf($owner))->deleteJson('/api/links/my-shop')->assertOk()
        : $this->actingAs($owner)->deleteJson(route('links.destroy', $link))->assertOk();
    $this->get('/l/my-shop')->assertNotFound();
    expectHeldForOthers($this, 'my-shop');

    $this->actingAs($owner)->getJson('/links/slug-check?slug=my-shop')->assertJsonPath('available', true);
    $this->actingAs($owner)->postJson('/links', ['target_url' => 'https://example.com/again', 'slug' => 'my-shop', 'status' => 'active'])->assertOk();
    $this->get('/l/my-shop')->assertRedirect('https://example.com/again');
})->with(['dashboard', 'api']);

test('the old name of a renamed link is held for its owner', function () {
    $owner = User::factory()->create();
    $link = freedLink($owner, 'old-name');
    $form = ['target_url' => $link->target_url, 'status' => 'active'];
    $this->actingAs($owner)->put(route('links.update', $link), $form + ['slug' => 'new-name'])->assertSessionHasNoErrors();
    expectHeldForOthers($this, 'old-name');

    $this->actingAs($owner)->put(route('links.update', $link), $form + ['slug' => 'old-name'])->assertSessionHasNoErrors();
    expect($link->fresh()->slug)->toBe('old-name');
});

test('names of a deleted account stay held, and nothing says whose they were', function () {
    $owner = User::factory()->create();
    freedLink($owner, 'live-one');
    $this->actingAs($owner)->deleteJson(route('links.destroy', freedLink($owner, 'gone-one')))->assertOk();
    app(UserDeletion::class)->purge($owner);

    expect(RetiredSlug::orderBy('slug')->get(['slug', 'user_id', 'guest'])->map->only(['slug', 'user_id', 'guest'])->all())
        ->toBe([['slug' => 'gone-one', 'user_id' => null, 'guest' => false], ['slug' => 'live-one', 'user_id' => null, 'guest' => false]]);
    $this->get('/l/live-one')->assertNotFound();
    expectHeldForOthers($this, 'live-one');
});

test('the hold ends after 90 days', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->deleteJson(route('links.destroy', freedLink($owner, 'my-shop')))->assertOk();
    $this->travel(89)->days();
    expect(RetiredSlug::isBlocked('my-shop'))->toBeTrue();
    $this->travel(2)->days();
    $this->flushSession();
    $this->actingAs(User::factory()->create())->postJson('/links', ['target_url' => 'https://example.com', 'slug' => 'my-shop', 'status' => 'active'])->assertOk();
    $this->artisan('links:prune-guest')->assertSuccessful();
    expect(RetiredSlug::count())->toBe(0);
});

test('a name an expired guest link had is refused to everybody and still shows the expired page', function () {
    RetiredSlug::retire('guest-one');
    $this->get('/l/guest-one')->assertStatus(410);
    expectHeldForOthers($this, 'guest-one');
});

test('deleting an account removes all its links, however many', function () {
    $owner = User::factory()->create();
    $rows = array_map(fn ($i) => ['user_id' => $owner->id, 'slug' => 'many-'.$i, 'target_url' => 'https://example.com', 'status' => 'inactive', 'created_at' => now(), 'updated_at' => now()], range(1, 1500));
    foreach (array_chunk($rows, 100) as $chunk) {
        Link::insert($chunk);
    }
    expect(app(UserDeletion::class)->purge($owner)['links'])->toBe(1500)->and(Link::where('user_id', $owner->id)->count())->toBe(0);
});
