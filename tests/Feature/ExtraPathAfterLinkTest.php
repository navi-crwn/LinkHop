<?php

use App\Jobs\LogLinkClick;
use App\Models\Link;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

// Anything added after a short link's address is not that link: hel.ink/l/contoh/contoh1 must never open
// hel.ink/l/contoh, count a click or show an error page. It answers a plain 404, and so do look-alike spellings.

function extraPathLink(): Link
{
    return Link::create([
        'user_id' => User::factory()->create()->id,
        'slug' => 'contoh',
        'target_url' => 'https://example.com/dest',
        'status' => Link::STATUS_ACTIVE,
        'redirect_type' => '302',
    ]);
}

it('opens the link itself, with or without a trailing slash', function () {
    Queue::fake([LogLinkClick::class]);
    extraPathLink();

    $this->get('/l/contoh')->assertRedirect('https://example.com/dest');
    $this->get('/l/contoh/')->assertRedirect('https://example.com/dest');
});

it('answers 404 for any path added after an existing link', function (string $path) {
    Queue::fake([LogLinkClick::class]);
    extraPathLink();

    $response = $this->get($path);

    $response->assertNotFound();
    expect($response->headers->get('Location'))->toBeNull();
    Queue::assertNotPushed(LogLinkClick::class);
})->with([
    '/l/contoh/contoh1',
    '/l/contoh/1/2',
    '/l/contoh/..',
    '/l/contoh%2Fcontoh1',
    '/l/contoh.',
    '/l/contoh..',
    '/l/contoh%20',
    '/l/contoh;x',
]);

it('answers 404 on POST to a path after an existing link', function () {
    extraPathLink();

    $this->post('/l/contoh/contoh1', ['password' => 'x'])->assertNotFound();
});

it('says "Link not found" in the title and the heading for a path after a link', function () {
    extraPathLink();

    $html = $this->get('/l/contoh/contoh1')->assertNotFound()->getContent();

    expect($html)->toMatch('#<title>Link not found#')->toMatch('#<h1[^>]*>\s*Link not found\s*</h1>#')->not->toContain('example.com/dest');
});
