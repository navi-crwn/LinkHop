<?php

use App\Models\AbuseFlag;
use App\Models\Folder;
use App\Models\Link;
use App\Models\Tag;
use App\Models\User;

/*
| My links, Select mode: move to a folder, add a tag, switch on or off, besides Delete. Only the member's own links
| change, and a link switched off by moderation stays off.
*/

function bulkSetup(): array
{
    $user = User::factory()->create();
    $links = collect(range(1, 3))->map(fn ($i) => Link::create(['user_id' => $user->id, 'slug' => "bulk-{$i}", 'target_url' => "https://example.com/{$i}", 'status' => 'active']));

    return [$user, $links];
}

test('the select bar offers move, tag, on, off and delete', function () {
    [$user] = bulkSetup();
    Folder::create(['name' => 'Docs', 'user_id' => $user->id]);
    Tag::create(['name' => 'promo', 'user_id' => $user->id]);

    $this->actingAs($user)->get('/links')->assertOk()
        ->assertSee('Move to folder…')->assertSee('Add tag…')->assertSee('Turn on')->assertSee('Turn off')
        ->assertSee('data-bulk-bar', false)->assertSee("bulk('activate')", false);
});

test('move to a folder and add a tag change only the chosen links', function () {
    [$user, $links] = bulkSetup();
    $folder = Folder::create(['name' => 'Docs', 'user_id' => $user->id]);
    $tag = Tag::create(['name' => 'promo', 'user_id' => $user->id]);
    $ids = [$links[0]->id, $links[1]->id];

    $this->actingAs($user)->postJson(route('links.bulk'), ['action' => 'move', 'ids' => $ids, 'folder_id' => $folder->id])
        ->assertOk()->assertJson(['updated' => 2]);
    $this->actingAs($user)->postJson(route('links.bulk'), ['action' => 'tag', 'ids' => $ids, 'tag_id' => $tag->id])
        ->assertOk()->assertJson(['updated' => 2]);
    // Adding the tag again changes nothing.
    $this->actingAs($user)->postJson(route('links.bulk'), ['action' => 'tag', 'ids' => $ids, 'tag_id' => $tag->id])
        ->assertOk()->assertJson(['updated' => 0]);

    expect($links[0]->fresh()->folder_id)->toBe($folder->id)->and($links[2]->fresh()->folder_id)->toBeNull()
        ->and($links[1]->fresh()->tags->pluck('id')->all())->toBe([$tag->id])->and($links[2]->fresh()->tags)->toBeEmpty();
});

test('turn off and on, and a link switched off by moderation stays off', function () {
    [$user, $links] = bulkSetup();
    $ids = $links->pluck('id')->all();

    $this->actingAs($user)->postJson(route('links.bulk'), ['action' => 'deactivate', 'ids' => $ids])->assertOk()->assertJson(['updated' => 3]);
    expect(Link::whereIn('id', $ids)->where('status', 'inactive')->count())->toBe(3);

    AbuseFlag::create(['subject_type' => 'link', 'subject_id' => $links[0]->id, 'action' => AbuseFlag::ACTION_DISABLED, 'status' => 'open', 'score' => 90, 'signals' => []]);
    $this->actingAs($user)->postJson(route('links.bulk'), ['action' => 'activate', 'ids' => $ids])->assertOk()->assertJson(['updated' => 2, 'locked' => 1]);
    expect($links[0]->fresh()->status)->toBe('inactive')->and($links[1]->fresh()->status)->toBe('active');
});

test('another member\'s links, folders and tags are never touched', function () {
    [$user, $links] = bulkSetup();
    $other = User::factory()->create();
    $theirs = Link::create(['user_id' => $other->id, 'slug' => 'theirs', 'target_url' => 'https://example.com/t', 'status' => 'active']);
    $theirFolder = Folder::create(['name' => 'Theirs', 'user_id' => $other->id]);

    $this->actingAs($user)->postJson(route('links.bulk'), ['action' => 'deactivate', 'ids' => [$theirs->id]])->assertOk()->assertJson(['updated' => 0]);
    $this->actingAs($user)->postJson(route('links.bulk'), ['action' => 'move', 'ids' => [$links[0]->id], 'folder_id' => $theirFolder->id])->assertUnprocessable();
    $this->actingAs($user)->postJson(route('links.bulk'), ['action' => 'explode', 'ids' => [$links[0]->id]])->assertUnprocessable();
    expect($theirs->fresh()->status)->toBe('active')->and($links[0]->fresh()->folder_id)->toBeNull();
});
