<?php

use App\Models\ActivityLog;
use App\Models\Link;
use App\Models\User;

/*
| An admin who opens a member's link sees whose it is, and every change they save also lands in the owner's activity
| log with the admin's email (LH2-06, round 1 LINKHOP-04). The owner and other members never see the banner.
*/

function adminAndMemberLink(): array
{
    config(['auth.superadmin_email' => 'boss@example.com', 'hop.control_url' => 'http://127.0.0.1:8459/control']);
    $owner = User::factory()->create(['name' => 'User One', 'email' => 'user1@example.test']);
    $admin = User::factory()->create(['email' => 'boss@example.com']);
    $link = Link::create(['user_id' => $owner->id, 'slug' => 'members', 'target_url' => 'https://example.com', 'status' => 'active']);

    return [$owner, $admin, $link];
}

test('the admin sees an owner banner on the link page and the edit form', function () {
    [, $admin, $link] = adminAndMemberLink();

    foreach ([route('links.show', $link), route('links.edit', $link)] as $page) {
        $html = $this->actingAs($admin)->get($page)->assertOk()->getContent();
        expect($html)->toContain('data-owner-banner')
            ->toContain('This link belongs to User One &lt;user1@example.test&gt;')
            ->toContain('href="http://127.0.0.1:8459/control"');
    }
});

test('the owner does not see the banner', function () {
    [$owner, , $link] = adminAndMemberLink();

    $this->actingAs($owner)->get(route('links.show', $link))->assertOk()->assertDontSee('data-owner-banner', false);
    $this->actingAs($owner)->get(route('links.edit', $link))->assertOk()->assertDontSee('data-owner-banner', false);
});

test('an admin edit is written to the owner\'s activity log too, with the admin\'s email', function () {
    [$owner, $admin, $link] = adminAndMemberLink();

    $this->actingAs($admin)->put(route('links.update', $link), ['target_url' => 'https://example.com/changed', 'slug' => 'members', 'status' => 'active'])
        ->assertSessionHasNoErrors();

    $ownerLog = ActivityLog::where('user_id', $owner->id)->where('model_id', $link->id)->get();
    expect($ownerLog)->toHaveCount(1)->and($ownerLog->first()->description)->toContain('by an admin: boss@example.com')
        ->and(ActivityLog::where('user_id', $admin->id)->count())->toBe(1);

    $this->actingAs($admin)->delete(route('links.destroy', $link));
    expect(ActivityLog::where('user_id', $owner->id)->where('action', 'deleted')->value('description'))->toContain('by an admin: boss@example.com');
});

test('the owner\'s own edit is logged once, without the admin note', function () {
    [$owner, , $link] = adminAndMemberLink();

    $this->actingAs($owner)->put(route('links.update', $link), ['target_url' => 'https://example.com/mine', 'slug' => 'members', 'status' => 'active'])
        ->assertSessionHasNoErrors();
    expect(ActivityLog::where('user_id', $owner->id)->count())->toBe(1)
        ->and(ActivityLog::where('user_id', $owner->id)->value('description'))->not->toContain('by an admin');
});
