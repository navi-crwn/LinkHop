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
    $this->actingAs($user)->get('/links')->assertSee(__('Visit'));
});
