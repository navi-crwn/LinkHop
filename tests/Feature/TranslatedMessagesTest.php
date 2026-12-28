<?php

use App\Http\Controllers\HandlesSlugs;
use App\Models\Link;
use App\Models\User;
use Hop\Auth\Models\ApiToken;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

// Messages written straight into controllers reached people untranslated: the slug errors were
// Indonesian for everyone, the wrong-password message on a protected link was English for everyone.

test('a wrong password on a protected link is reported in the visitor language', function () {
    $user = User::factory()->create();
    Link::create(['user_id' => $user->id, 'slug' => 'locked1', 'target_url' => 'https://example.com/locked',
        'status' => Link::STATUS_ACTIVE, 'password_hash' => Hash::make('secret12')]);

    $this->post('/l/locked1?lang=id', ['password' => 'wrong'])->assertSessionHasErrors(['password' => 'Kata sandi salah.']);
});

test('slug errors follow the chosen language instead of always being Indonesian', function () {
    $user = User::factory()->create();
    Link::create(['user_id' => $user->id, 'slug' => 'taken1', 'target_url' => 'https://example.com/t', 'status' => Link::STATUS_ACTIVE]);
    $checker = new class
    {
        use HandlesSlugs;

        public function check(string $slug): ?string
        {
            return $this->ensureSlugAvailable($slug);
        }
    };

    app()->setLocale('en');
    try {
        $checker->check('taken1');
        $this->fail('expected a validation error');
    } catch (ValidationException $e) {
        expect($e->errors()['slug'][0])->toBe('This slug is already taken.');
    }
    app()->setLocale('de');
    try {
        $checker->check('taken1');
        $this->fail('expected a validation error');
    } catch (ValidationException $e) {
        expect($e->errors()['slug'][0])->toBe('Dieser Slug ist bereits vergeben.');
    }
});

test('a refused link says why in the visitor language', function (string $lang) {
    $say = fn (string $text) => json_decode((string) file_get_contents(lang_path("{$lang}.json")), true)[$text];
    $user = User::factory()->create();
    config(['shortener.reserved_slugs' => ['staff']]);
    $post = fn (array $data) => $this->actingAs($user)->withUnencryptedCookie('hop_lang', $lang)->post('/links', $data + ['target_url' => 'https://example.com/a']);

    $post(['slug' => 'staff'])->assertSessionHasErrors(['slug' => $say('This slug is reserved.')]);
    $post(['slug' => 'no spaces'])->assertSessionHasErrors(['slug' => $say('Slug can only contain letters, numbers, and hyphens.')]);
    $post(['target_url' => 'https://'])->assertSessionHasErrors(['target_url' => $say('Invalid URL format. Please check the URL format.')]);
    $post(['target_url' => 'http://10.0.0.1/x'])->assertSessionHasErrors(['target_url' => $say('This address points to a private or internal network, which is not allowed.')]);
    $post(['fallback_url' => 'http://10.0.0.1/x', 'expires_at' => now()->addDay()->toDateTimeString()])
        ->assertSessionHasErrors(['fallback_url' => $say('This address points to a private or internal network, which is not allowed.')]);
    expect(Link::count())->toBe(0);
})->with(['en', 'id', 'de', 'ja']);

test('the API answers in English whatever language the caller sends', function () {
    $token = ApiToken::generate(User::factory()->create()->id, 'cli', 100, null, ['link:create'])['plain_token'];
    $errors = $this->withUnencryptedCookie('hop_lang', 'de')
        ->postJson('/api/shorten?lang=de', ['url' => 'https://example.com/a', 'expires_at' => '2001-01-01', 'max_clicks' => 0], ['Authorization' => 'Bearer '.$token, 'Accept-Language' => 'de'])
        ->assertStatus(422)->json();

    expect(json_encode($errors))->toContain('The expiry date has to be in the future.')->not->toContain('Ablauf');
});
