<?php

use App\Models\Folder;
use App\Models\Link;
use App\Models\User;

/*
| My links on a phone: Copy stays visible and the other actions sit in a "⋯" menu with words; the folder, tag and sort
| lists apply as soon as they change, without an Apply button.
*/

test('each row has a ⋯ menu with labelled actions for phones', function () {
    $user = User::factory()->create();
    Link::create(['user_id' => $user->id, 'slug' => 'phone-row', 'target_url' => 'https://example.com/p', 'status' => 'active']);

    $html = $this->actingAs($user)->get('/links')->assertOk()->getContent();
    expect(substr_count($html, 'data-row-menu'))->toBe(1)
        ->and($html)->toContain('aria-label="More actions for /l/phone-row"')
        ->toMatch('#role="menuitem"[^>]*>\s*Open destination \(not counted\)#')
        ->toMatch('#role="menuitem" href="[^"]+/edit" class="option text-ink">Edit</a>#');
});

test('the filters apply on change and there is no Apply button', function () {
    $user = User::factory()->create();
    Folder::create(['name' => 'Docs', 'user_id' => $user->id]);

    $html = $this->actingAs($user)->get('/links')->assertOk()->getContent();
    expect($html)->toContain('<select name="folder" data-autosubmit')
        ->toContain('<select name="tag" data-autosubmit')
        ->toContain('<select name="sort" data-autosubmit')
        ->not->toMatch('#>\s*Apply\s*</button>#');
});

test('the list speaks the chosen language', function () {
    $user = User::factory()->create();

    $html = $this->actingAs($user)->get('/links?lang=id')->assertOk()->getContent();
    expect($html)->toContain('Semua folder')->toContain('Terbaru')->not->toContain('>Newest<');
});
