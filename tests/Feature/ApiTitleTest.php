<?php

use App\Models\Link;
use App\Models\User;
use Hop\Auth\Models\ApiToken;

/*
| POST /api/shorten takes a title. BioHop sends one with every short link it makes; it used to be dropped without a word.
*/

function titleToken(User $user): array
{
    return ['Authorization' => 'Bearer '.ApiToken::generate($user->id, 'biohop', 100, null, null)['plain_token']];
}

test('a title is stored like the one of the link form and comes back in every answer', function () {
    $user = User::factory()->create();
    $slug = $this->withHeaders(titleToken($user))->postJson('/api/shorten', ['url' => 'https://example.com/menu', 'title' => '  Summer menu '])
        ->assertCreated()->assertJsonPath('data.title', 'Summer menu')->json('data.slug');

    expect(Link::firstWhere('slug', $slug)->custom_title)->toBe('Summer menu');
    $this->getJson('/api/links/'.$slug)->assertOk()->assertJsonPath('data.title', 'Summer menu');
    $this->getJson('/api/me/links?search=summer')->assertOk()->assertJsonPath('data.0.title', 'Summer menu');
    // The preview a messenger asks for, as with a title set in the form.
    $this->withHeader('User-Agent', 'WhatsApp/2.23')->get('/l/'.$slug)->assertSee('Summer menu');
});

test('without a title, or with an empty one, nothing changes', function (array $body) {
    $user = User::factory()->create();
    $slug = $this->withHeaders(titleToken($user))->postJson('/api/shorten', ['url' => 'https://example.com/menu'] + $body)
        ->assertCreated()->assertJsonPath('data.title', null)->json('data.slug');
    expect(Link::firstWhere('slug', $slug)->custom_title)->toBeNull();
})->with([[[]], [['title' => null]], [['title' => '']], [['title' => '   ']]]);

test('the limits are those of the link form', function (mixed $title, int $status) {
    $user = User::factory()->create();
    $answer = $this->withHeaders(titleToken($user))->postJson('/api/shorten', ['url' => 'https://example.com/menu', 'title' => $title])->assertStatus($status);
    if ($status === 422) {
        expect(array_key_first($answer->json('messages')))->toBe('title')->and(Link::count())->toBe(0);
    }
    if (is_string($title)) {
        $form = $this->actingAs($user)->postJson('/links', ['target_url' => 'https://example.com/menu', 'custom_title' => $title, 'status' => 'active', 'slug' => 'from-form']);
        expect($form->status() === 422)->toBe($status === 422);
    }
})->with([
    'the longest one' => [str_repeat('é', 255), 201],
    'one letter more' => [str_repeat('é', 256), 422],
    'a list' => [['a'], 422],
    'a note key' => ['https://note.hel.ink/Ab3dEf#k='.str_repeat('Ab3dEf_x', 5).'xyz', 422],
]);

test('a problem with the alias comes under "alias", the name the caller sent', function () {
    $user = User::factory()->create();
    Link::create(['user_id' => User::factory()->create()->id, 'slug' => 'taken-name', 'target_url' => 'https://example.com', 'status' => 'active']);
    foreach (['taken-name' => 'This slug is already taken.', 'login' => 'This slug is reserved.', 'a b' => null] as $alias => $message) {
        $answer = $this->withHeaders(titleToken($user))->postJson('/api/shorten', ['url' => 'https://example.com/menu', 'alias' => $alias])
            ->assertStatus(422)->assertJsonStructure(['messages' => ['alias']])->assertJsonMissingPath('messages.slug');
        if ($message) {
            $answer->assertJsonPath('messages.alias.0', $message)->assertJsonPath('message', $message);
        }
    }
});
