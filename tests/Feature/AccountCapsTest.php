<?php

use App\Models\Comment;
use App\Models\Folder;
use App\Models\Link;
use App\Models\Tag;
use App\Models\User;
use App\Services\QuotaService;
use App\Services\UserDeletion;
use Hop\Auth\Models\ApiToken;
use Illuminate\Support\Facades\DB;

/*
| What an account can have: links that are on, links made in a day, folders, tags, notes on a link. The caps hold on
| every way in, and someone who is over one already keeps everything they have.
*/

function capLinks(User $user, int $n, string $status = 'active', string $prefix = 'cap'): array
{
    return collect(range(1, $n))->map(fn ($i) => Link::create(['user_id' => $user->id, 'slug' => "{$prefix}-{$status}-{$i}", 'target_url' => "https://example.com/{$prefix}-{$status}-{$i}", 'status' => $status]))->all();
}

test('switching links on in bulk stops at the cap and says so', function () {
    config(['limits.user.max_active_links' => 3]);
    $user = User::factory()->create();
    capLinks($user, 2);
    $off = capLinks($user, 3, 'inactive');
    $answer = $this->actingAs($user)->postJson(route('links.bulk'), ['action' => 'activate', 'ids' => array_column($off, 'id')])->assertOk()
        ->assertJson(['updated' => 1, 'locked' => 0, 'over_limit' => 2]);
    expect($answer->json('message'))->toContain('3 links switched on')
        ->and(Link::where('user_id', $user->id)->active()->count())->toBe(3);
});

test('switching a link on in the form stops at the cap, and a link that is on can still be edited', function () {
    config(['limits.user.max_active_links' => 1]);
    $user = User::factory()->create();
    // over the cap already: both stay on
    [$on] = capLinks($user, 2);
    [$off] = capLinks($user, 1, 'inactive');
    $save = fn (Link $link, string $status) => $this->actingAs($user)->put(route('links.update', $link), ['target_url' => 'https://example.com/changed', 'slug' => $link->slug, 'status' => $status]);

    $save($off, 'active')->assertSessionHasErrors('status');
    expect($off->fresh()->status)->toBe('inactive')->and($off->fresh()->target_url)->not->toBe('https://example.com/changed');
    $save($on, 'active')->assertSessionHasNoErrors();
    $save($off, 'inactive')->assertSessionHasNoErrors();
    expect(Link::where('user_id', $user->id)->active()->count())->toBe(2)->and($on->fresh()->target_url)->toBe('https://example.com/changed');
});

test('deleting a link does not give the daily allowance back', function () {
    config(['limits.user.max_links_per_day' => 2]);
    $user = User::factory()->create();
    foreach (['a', 'b'] as $path) {
        $id = $this->actingAs($user)->postJson('/api/shorten-web', ['url' => "https://example.com/{$path}"])->assertCreated()->json('id');
        $this->actingAs($user)->deleteJson("/links/{$id}")->assertOk();
    }
    $this->actingAs($user)->postJson('/api/shorten-web', ['url' => 'https://example.com/c'])->assertStatus(429);
    expect(app(QuotaService::class)->createdToday($user->id))->toBe(2);
    $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('You have reached today');

    $this->travel(1)->days();
    expect(app(QuotaService::class)->checkUserLimits($user->id))->toBeTrue();
});

test('links made before the counter existed count on the day it starts', function () {
    $user = User::factory()->create();
    capLinks($user, 3);
    DB::table('link_day_counts')->delete();
    expect(app(QuotaService::class)->createdToday($user->id))->toBe(3);
    capLinks($user, 1, 'active', 'later');
    expect(app(QuotaService::class)->createdToday($user->id))->toBe(4);
    Link::where('user_id', $user->id)->get()->each->delete();
    expect(app(QuotaService::class)->createdToday($user->id))->toBe(4);
});

test('folders and tags have a cap in the panel and in the API, and what is there stays', function () {
    config(['limits.user.max_folders' => 1, 'limits.user.max_tags' => 1]);
    $user = User::factory()->create(['email_verified_at' => now()]);
    foreach (['One', 'Two'] as $name) {
        Folder::create(['user_id' => $user->id, 'name' => $name]);
        Tag::create(['user_id' => $user->id, 'name' => $name]);
    }
    $this->actingAs($user)->postJson('/folders', ['name' => 'Three'])->assertUnprocessable()->assertJsonValidationErrors(['name' => 'limit of 1 folders']);
    $this->actingAs($user)->postJson('/tags', ['name' => 'Three'])->assertUnprocessable()->assertJsonValidationErrors(['name' => 'limit of 1 tags']);
    expect(Folder::count())->toBe(2)->and(Tag::count())->toBe(2);

    $token = ApiToken::generate($user->id, 'cli')['plain_token'];
    $api = fn (string $folder) => $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/shorten', ['url' => 'https://example.com/'.$folder, 'folder' => $folder]);
    $api('Three')->assertUnprocessable()->assertJsonPath('messages.folder.0', 'Your account has reached its limit of 1 folders. Delete one you no longer use first.');
    $api('Two')->assertCreated();
    expect(Folder::count())->toBe(2);
});

test('notes on a link have a cap, on the link page and in the edit form', function () {
    config(['limits.user.max_comments' => 2]);
    $user = User::factory()->create();
    [$link, $other] = capLinks($user, 2);
    foreach (['a', 'b'] as $body) {
        $this->actingAs($user)->post(route('links.comments.store', $link), ['body' => $body])->assertSessionHasNoErrors();
    }
    $this->actingAs($user)->post(route('links.comments.store', $link), ['body' => 'c'])->assertSessionHasErrors('body');
    $form = ['target_url' => $link->target_url, 'slug' => $link->slug, 'status' => 'active'];
    $this->actingAs($user)->put(route('links.update', $link), $form + ['comment' => 'c'])->assertSessionHasErrors('comment');
    $this->actingAs($user)->put(route('links.update', $link), $form)->assertSessionHasNoErrors();
    $this->actingAs($user)->post(route('links.comments.store', $other), ['body' => 'fine'])->assertSessionHasNoErrors();
    expect(Comment::count())->toBe(3);
});

test('making folders, tags and notes is throttled', function () {
    $user = User::factory()->create();
    [$link] = capLinks($user, 1);
    foreach ([['/folders', 30, 'name'], ['/tags', 30, 'name'], [route('links.comments.store', $link), 20, 'body']] as [$url, $times, $field]) {
        foreach (range(1, $times) as $i) {
            expect($this->actingAs($user)->postJson($url, [$field => "n{$i}"])->status())->toBeLessThan(400);
        }
        $this->actingAs($user)->postJson($url, [$field => 'more'])->assertTooManyRequests();
    }
});

test('the counters go with the account and after a week', function () {
    $user = User::factory()->create();
    capLinks($user, 1);
    DB::table('link_day_counts')->insert(['user_id' => $user->id, 'day' => today()->subDays(9)->toDateString(), 'created' => 4]);
    $this->artisan('privacy:prune')->assertSuccessful();
    expect(DB::table('link_day_counts')->count())->toBe(1);
    app(UserDeletion::class)->delete($user);
    expect(DB::table('link_day_counts')->count())->toBe(0);
});
