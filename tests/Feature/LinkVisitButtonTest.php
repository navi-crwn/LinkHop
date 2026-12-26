<?php

use App\Models\Link;
use App\Models\User;

/*
| Every list of the member's links opens the destination straight away (new tab), and the destination line is a link:
| no detour through the detail page to find where a link goes.
*/

test('my links, the dashboard, the QR page and the detail page offer Visit and a clickable destination', function () {
    $user = User::factory()->create();
    $link = Link::create(['user_id' => $user->id, 'slug' => 'visitme', 'target_url' => 'https://example.com/landing?x=1', 'status' => 'active', 'qr_code_path' => 'qrcodes/visitme.png']);
    $href = 'href="https://example.com/landing?x=1" target="_blank" rel="noopener noreferrer nofollow"';

    foreach (['/links', '/dashboard', '/qr-codes', route('links.show', $link)] as $page) {
        $html = $this->actingAs($user)->get($page)->assertOk()->getContent();
        expect($html)->toContain($href);
    }
    $this->actingAs($user)->get('/links')->assertSee('Open destination (not counted)');
});

test('the button says what visitors get when the short link does not open', function (array $attrs, string $block, string $tip) {
    $user = User::factory()->create();
    Link::create(['user_id' => $user->id, 'slug' => 'off-or-over', 'target_url' => 'https://example.com/off', 'status' => 'active', 'qr_code_path' => 'qrcodes/x.png', ...$attrs]);

    foreach (['/links', '/dashboard', '/qr-codes'] as $page) {
        $html = $this->actingAs($user)->get($page)->assertOk()->getContent();
        expect($html)->toContain('data-visitor-block="'.$block.'"')->toContain($tip);
    }
})->with([
    'switched off' => [['status' => 'inactive'], 'inactive', 'Visitors see: Link not found'],
    'expired' => [['expires_at' => now()->subDay()], 'expired', 'Visitors see: this link has ended'],
    'out of clicks' => [['max_clicks' => 5, 'clicks' => 5], 'limit', 'Visitors see: this link has ended'],
    'not started' => [['starts_at' => now()->addDay()], 'scheduled', 'Visitors see: this link is not live yet'],
]);

test('a live link is not greyed and says the click is not counted', function () {
    $user = User::factory()->create();
    Link::create(['user_id' => $user->id, 'slug' => 'live-one', 'target_url' => 'https://example.com/on', 'status' => 'active']);

    $html = $this->actingAs($user)->get('/links')->assertOk()->getContent();
    expect($html)->toContain('data-visitor-block=""')->toContain('not counted as a click')->not->toContain('Visitors see:');
});
