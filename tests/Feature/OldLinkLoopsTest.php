<?php

use App\Models\Link;
use App\Models\User;

/*
| New links cannot point at one of our short links any more, but older ones still can (LH2-05). They are marked in the
| lists, and links:find-loops lists them or switches them off.
*/

function loopLinks(): array
{
    $user = User::factory()->create();
    $a = Link::create(['user_id' => $user->id, 'slug' => 'loop-a', 'target_url' => public_url('l/loop-b'), 'status' => 'active']);
    $b = Link::create(['user_id' => $user->id, 'slug' => 'loop-b', 'target_url' => strtoupper(public_url('L/LOOP-A')), 'status' => 'active']);
    $ok = Link::create(['user_id' => $user->id, 'slug' => 'fine', 'target_url' => 'https://example.com/l/loop-a', 'status' => 'active']);

    return [$user, $a, $b, $ok];
}

test('old links that point at a short link carry a chip in My links, the dashboard and the link page', function () {
    [$user, $a, $b, $ok] = loopLinks();

    expect($a->pointsAtShortLink())->toBeTrue()->and($b->pointsAtShortLink())->toBeTrue()->and($ok->pointsAtShortLink())->toBeFalse();
    foreach (['/links', '/dashboard'] as $page) {
        $html = $this->actingAs($user)->get($page)->assertOk()->getContent();
        expect(substr_count($html, 'data-loop-chip'))->toBe(2, $page)->and($html)->toContain('Points to a short link');
    }
    $this->actingAs($user)->get(route('links.show', $a))->assertSee('Points to a short link');
    $this->actingAs($user)->get(route('links.show', $ok))->assertDontSee('Points to a short link');
});

test('links:find-loops lists them, and --deactivate switches the active ones off', function () {
    [, $a, $b, $ok] = loopLinks();

    $this->artisan('links:find-loops')->expectsOutputToContain('/l/loop-a')->expectsOutputToContain('2 link(s) point at a short link')->assertSuccessful();
    expect($a->fresh()->status)->toBe('active');

    $this->artisan('links:find-loops --deactivate')->expectsOutputToContain('2 switched off')->assertSuccessful();
    expect($a->fresh()->status)->toBe('inactive')->and($b->fresh()->status)->toBe('inactive')->and($ok->fresh()->status)->toBe('active');
});
