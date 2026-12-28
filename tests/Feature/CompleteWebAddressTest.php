<?php

use App\Models\Link;
use App\Models\User;
use App\Support\LinkImport;
use App\Support\LinkLimits;
use Hop\Auth\Models\ApiToken;
use Illuminate\Http\UploadedFile;

/*
| "nope" used to become https://nope, a short link that opens nothing. A destination needs a host name with a dot,
| wherever it is typed; IP addresses, localhost and an install's own network keep their rules, and a link that was
| saved with such an address keeps working and can still be edited.
*/

const INCOMPLETE = 'This is not a complete web address. Check that the ending is there, like .com or .id.';

function cwaCsvRow(string $destination): array
{
    return ['line' => '2', 'destination' => $destination, 'slug' => '', 'tags' => '', 'folder' => '', 'expires_at' => '', 'max_clicks' => ''];
}

test('a word is refused as a destination in every form', function (string $typed) {
    $user = User::factory()->create();
    $token = ['Authorization' => 'Bearer '.ApiToken::generate($user->id, 'cli', 100, null, ['link:create'])['plain_token']];
    $url = str_contains($typed, '://') ? $typed : 'https://'.$typed;

    $this->post('/shorten', ['target_url' => $typed])->assertSessionHasErrors(['target_url' => INCOMPLETE]);
    $this->withHeaders($token)->postJson('/api/shorten', ['url' => $url])->assertStatus(422)->assertJsonPath('messages.url.0', INCOMPLETE)->assertJsonPath('message', INCOMPLETE);
    $this->actingAs($user)->postJson('/links', ['target_url' => $typed, 'status' => 'active'])
        ->assertStatus(422)->assertJsonPath('errors.target_url.0', INCOMPLETE);
    $this->actingAs($user)->postJson('/api/shorten-web', ['url' => $typed])->assertStatus(422)->assertJsonPath('message', INCOMPLETE);
    expect(LinkImport::check($user, [cwaCsvRow($typed)])[0])->toMatchArray(['status' => 'error', 'problems' => [INCOMPLETE]])
        ->and(Link::count())->toBe(0);
})->with(['nope', 'nope/page?x=1', 'nope:8080/page', 'https://nope', 'http://NOPE.', 'https://nope#top']);

test('the fallback, the routing rules and the A/B variants follow the same rule, in the form and in the API', function () {
    $user = User::factory()->create();
    $token = ['Authorization' => 'Bearer '.ApiToken::generate($user->id, 'cli', 100, null, ['link:create'])['plain_token']];
    $fields = [
        'fallback_url' => 'https://nope',
        'routing_rules' => [['device' => 'mobile', 'url' => 'nope']],
        'ab_variants' => [['url' => 'https://example.com/a'], ['url' => 'nope']],
    ];

    $form = $this->actingAs($user)->postJson('/links', ['target_url' => 'https://example.com', 'status' => 'active'] + $fields)->assertStatus(422)->json('errors');
    $api = $this->withHeaders($token)->postJson('/api/shorten', ['url' => 'https://example.com'] + $fields)->assertStatus(422)->json('messages');
    foreach ([$form, $api] as $errors) {
        expect($errors['fallback_url'][0])->toBe(INCOMPLETE)
            ->and($errors['routing_rules.0.url'][0])->toContain(INCOMPLETE)
            ->and($errors['ab_variants.1.url'][0])->toContain(INCOMPLETE);
    }
});

test('a preview uploaded before the rule is checked again when it is confirmed', function () {
    $user = User::factory()->create();
    config(['shortener.allow_private_destinations' => true]);
    $file = UploadedFile::fake()->createWithContent('links.csv', "destination\nhttps://nope\nhttps://example.com/ok\n");
    $location = $this->actingAs($user)->post('/links/import', ['file' => $file])->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    config(['shortener.allow_private_destinations' => false]);

    $this->actingAs($user)->post('/links/import/confirm', ['token' => $query['preview']]);
    expect(Link::pluck('target_url')->all())->toBe(['https://example.com/ok']);
});

test('the bio editor gets the reason, and an address that is already a link of the person is still handed back', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/api/bio/shorten', ['url' => 'nope'])->assertStatus(422)->assertJsonPath('errors.url.0', INCOMPLETE);

    Link::create(['user_id' => $user->id, 'slug' => 'older', 'target_url' => 'https://nope', 'status' => 'active']);
    $this->actingAs($user)->postJson('/api/bio/shorten', ['url' => 'nope'])->assertOk()->assertJsonPath('url', 'https://nope');
})->group('bio');

test('complete names, IP addresses and international names are not affected', function (string $url) {
    expect(LinkLimits::hostProblem($url))->toBeNull();
})->with([
    'https://example.com', 'https://example.com./x', 'http://8.8.8.8/x', 'http://134744072/', 'http://0x08080808/', 'https://[2606:4700::1111]:8443/x',
    'https://xn--mnchen-3ya.de', 'https://münchen.de', 'http://localhost:3000', 'intent://x#Intent;package=com.example;end', 'myapp://item/1', '',
]);

test('private addresses and localhost keep their own message', function (string $url) {
    $this->actingAs(User::factory()->create())->postJson('/links', ['target_url' => $url, 'status' => 'active'])->assertStatus(422)
        ->assertJsonMissing(['target_url' => [INCOMPLETE]]);
})->with(['http://localhost', 'http://2130706433', 'http://127.1', 'http://[::1]/']);

test('an install that allows private destinations may use the short names of its network', function () {
    config(['shortener.allow_private_destinations' => true]);
    $this->actingAs(User::factory()->create())->postJson('/links', ['target_url' => 'http://nas/photos', 'status' => 'active'])->assertOk();
});

test('an older link with such an address still opens and can be edited, but not given another one', function () {
    $user = User::factory()->create();
    $link = Link::create(['user_id' => $user->id, 'slug' => 'older', 'target_url' => 'https://nope', 'fallback_url' => 'https://nope/gone', 'status' => 'active',
        'routing_rules' => [['country' => [], 'language' => [], 'device' => 'mobile', 'os' => 'any', 'browser' => 'any', 'url' => 'https://nope/m']],
        'ab_variants' => [['url' => 'https://nope/a', 'weight' => 1], ['url' => 'https://example.com/b', 'weight' => 1]]]);
    $same = ['target_url' => 'https://nope', 'slug' => 'older', 'status' => 'active', 'fallback_url' => 'https://nope/gone',
        'routing_rules' => [['device' => 'mobile', 'url' => 'https://nope/m']], 'ab_variants' => [['url' => 'https://nope/a', 'weight' => 1], ['url' => 'https://example.com/b', 'weight' => 1]]];

    $this->get('/l/older')->assertRedirect();
    $this->actingAs($user)->put(route('links.update', $link), $same + ['custom_title' => 'Renamed'])->assertSessionHasNoErrors();
    expect($link->fresh()->custom_title)->toBe('Renamed')->and($link->fresh()->routing_rules[0]['url'])->toBe('https://nope/m');

    $this->actingAs($user)->put(route('links.update', $link), ['target_url' => 'https://other'] + $same)->assertSessionHasErrors(['target_url' => INCOMPLETE]);
});

test('the reason is given in the language of the page', function () {
    $this->post('/shorten?lang=id', ['target_url' => 'nope'])
        ->assertSessionHasErrors(['target_url' => 'Ini bukan alamat web yang lengkap. Pastikan akhirannya ada, seperti .com atau .id.']);
});
