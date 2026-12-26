<?php

use App\Models\Folder;
use App\Models\Link;
use App\Models\User;

/*
| The plain words from the round 2 wording table: no status codes up front, no operator notes for members, and
| messages that say what to do next.
*/

test('a short link as destination says what to paste instead', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/links', ['target_url' => public_url('l/abc'), 'status' => 'active'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.target_url.0', 'This is already a short link. Paste the final page address instead.');
});

test('the create panel and the edit form name the options in plain words', function () {
    $user = User::factory()->create();
    $link = Link::create(['user_id' => $user->id, 'slug' => 'plain', 'target_url' => 'https://example.com', 'status' => 'active']);

    $panel = $this->actingAs($user)->get('/links')->assertOk()->getContent();
    expect($panel)->toContain('Password &amp; redirect type')->toContain('Open in the app (phones)')->toContain('Send visitors to different pages')
        ->toContain('Normal (recommended)')->toContain('Permanent (search engines remember it)')->not->toContain('302 (');

    $edit = $this->actingAs($user)->get(route('links.edit', $link))->assertOk()->getContent();
    expect($edit)->toContain('Normal (recommended)')->not->toContain('302 · temporary');
});

test('the dashboard only mentions the daily limit when it is close', function () {
    config(['shortener.daily_limit' => 10]);
    $user = User::factory()->create();

    $this->actingAs($user)->get('/dashboard')->assertOk()->assertDontSee('more links today')->assertDontSee('links created today');
});

test('the QR page without links says how to get one', function () {
    $this->actingAs(User::factory()->create())->get('/qr-codes')->assertOk()
        ->assertSee('Create a link first; each link gets its own QR code.');
});

test('members do not see the operator note about email notifications', function () {
    config(['mail.default' => 'log']);

    $this->actingAs(User::factory()->create())->get('/settings')->assertOk()
        ->assertDontSee('once the emailing feature is configured');
});

test('a folder that still has links says how many and how to move them', function () {
    $user = User::factory()->create();
    $folder = Folder::create(['name' => 'Docs', 'user_id' => $user->id]);
    foreach ([1, 2] as $i) {
        Link::create(['user_id' => $user->id, 'folder_id' => $folder->id, 'slug' => "doc-{$i}", 'target_url' => 'https://example.com', 'status' => 'active']);
    }

    $this->actingAs($user)->from('/folders')->delete(route('folders.destroy', $folder))
        ->assertSessionHasErrors(['folder' => 'Move or delete the 2 links in Docs first: select them in My links and use "Move to folder".']);
});
