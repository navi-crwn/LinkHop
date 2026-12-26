<?php

use App\Models\User;
use Hop\Bio\Models\BioPage;

/*
| The "Rounded" avatar shape blocked every save (the editor sent 'rounded-sm', the server only takes
| 'rounded'), and a page that stored 'rounded' showed a circle to visitors.
*/

function roundedPage(array $attrs = []): BioPage
{
    return BioPage::create(array_merge(['user_id' => User::factory()->create()->id, 'slug' => 'roundpage', 'title' => 'Round', 'is_published' => true], $attrs));
}

test('the editor saves "rounded"', function () {
    $page = roundedPage();

    $this->actingAs($page->user)->putJson('/bio/roundpage', ['avatar_shape' => 'rounded'])->assertOk();
    expect($page->fresh()->avatar_shape)->toBe('rounded');
})->group('bio');

test('an editor still open from before sends "rounded-sm": accepted and stored as "rounded"', function () {
    $page = roundedPage();

    $this->actingAs($page->user)->putJson('/bio/roundpage', ['avatar_shape' => 'rounded-sm', 'title' => 'Still saves'])->assertOk();
    expect($page->fresh()->avatar_shape)->toBe('rounded')->and($page->fresh()->title)->toBe('Still saves');
})->group('bio');

test('other shapes are still checked', function () {
    $page = roundedPage();

    $this->actingAs($page->user)->putJson('/bio/roundpage', ['avatar_shape' => 'blob'])->assertUnprocessable()->assertJsonValidationErrors('avatar_shape');
})->group('bio');

test('the public page draws a stored "rounded" avatar with rounded corners, not a circle', function () {
    roundedPage(['avatar_shape' => 'rounded', 'avatar_url' => 'avatars/a.jpg']);
    expect($this->get('/b/roundpage')->assertOk()->getContent())->toContain('style="border-radius: 16px;');

    BioPage::where('slug', 'roundpage')->update(['avatar_shape' => 'circle']);
    expect($this->get('/b/roundpage')->getContent())->toContain('style="border-radius: 50%;')->not->toContain('style="border-radius: 16px;');
})->group('bio');

test('the editor sets "rounded", never "rounded-sm"', function () {
    foreach (['profile-tab'] as $tab) {
        $source = file_get_contents(base_path("packages/bio/resources/views/editor/{$tab}.blade.php"));
        expect($source)->toContain("bioPage.avatar_shape = 'rounded'")->not->toContain("bioPage.avatar_shape = 'rounded-sm'");
    }
})->group('bio');
