<?php

use App\Models\Link;
use App\Models\User;
use Hop\Ui\Locales;

/*
| "No access" is a real page in the family look with a way back, not the framework's bare "403 | FORBIDDEN" screen.
*/

test('another member\'s link answers the "No access" page with buttons back', function (string $path) {
    $owner = User::factory()->create();
    $link = Link::create(['user_id' => $owner->id, 'slug' => 'not-yours', 'target_url' => 'https://example.com/x', 'status' => 'active']);

    $html = $this->actingAs(User::factory()->create())->get(str_replace('{id}', (string) $link->id, $path))
        ->assertForbidden()->getContent();

    expect($html)->toContain('<title>No access · LinkHop</title>')
        ->toMatch('#<h1[^>]*>\s*No access\s*</h1>#')
        ->toContain('href="'.route('links.index').'"')
        ->toContain('href="'.route('dashboard').'"')
        ->not->toContain('FORBIDDEN')
        ->not->toContain('This action is unauthorized');
})->with(['/links/{id}', '/links/{id}/edit']);

test('the "No access" page is translated', function () {
    $owner = User::factory()->create();
    $link = Link::create(['user_id' => $owner->id, 'slug' => 'not-yours', 'target_url' => 'https://example.com/x', 'status' => 'active']);
    $member = User::factory()->create();

    foreach (Locales::codes() as $lang) {
        $html = $this->actingAs($member)->get('/links/'.$link->id.'?lang='.$lang)->assertForbidden()->getContent();
        expect($html)->toContain(e(trans('No access', [], $lang)))->toContain(e(trans('Back to my links', [], $lang)));
    }
});

test('a member on an admin page gets the same page, and a guest only the way home', function () {
    $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden()->assertSee('No access');

    auth()->logout();
    $html = view('errors.403')->render();
    expect($html)->toContain('href="'.url('/').'"')->not->toContain('href="'.route('links.index').'"');
});
