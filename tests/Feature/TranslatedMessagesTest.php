<?php

use App\Http\Controllers\HandlesSlugs;
use App\Models\Link;
use App\Models\User;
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
