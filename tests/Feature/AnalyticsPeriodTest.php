<?php

use App\Models\Link;
use App\Models\LinkClick;
use App\Models\User;

/*
| Analytics shows the last 24 hours, 7 days (the default), 30 days or a custom range of days. The log of clicks is kept
| for 30 days (clicks:purge), so nothing offers more. Old ?hours= and ?range=90d bookmarks still work.
*/

function periodClicks(): User
{
    $user = User::factory()->create();
    $link = Link::create(['user_id' => $user->id, 'slug' => 'period', 'target_url' => 'https://example.com/p', 'status' => 'active']);
    foreach ([1, 2, 5, 20, 60, 200] as $daysAgo) {
        LinkClick::create(['link_id' => $link->id, 'clicked_at' => now()->subDays($daysAgo)->subHour(), 'created_at' => now()->subDays($daysAgo)]);
    }

    return $user;
}

test('the period buttons offer 24 hours, 7 and 30 days and a custom range; 7 days is the default', function () {
    $user = periodClicks();

    $page = $this->actingAs($user)->get('/analytics')->assertOk();
    $page->assertSee('7 days')->assertSee('30 days')->assertDontSee('90 days')->assertSee('Custom range')
        ->assertDontSee('6 h')->assertDontSee('72 h');
    expect($page->viewData('range'))->toBe('7d')->and($page->viewData('totalClicks'))->toBe(3);
});

test('each preset counts the clicks of its own period', function (string $range, int $clicks) {
    $user = periodClicks();

    $page = $this->actingAs($user)->get('/analytics?range='.$range)->assertOk();
    expect($page->viewData('range'))->toBe($range)->and($page->viewData('totalClicks'))->toBe($clicks);
})->with([['24h', 0], ['7d', 3], ['30d', 4]]);

test('a custom range counts whole days, in either order, and never reaches into the future', function () {
    $user = periodClicks();
    $from = now()->subDays(21)->toDateString();
    $to = now()->subDays(4)->toDateString();

    $page = $this->actingAs($user)->get("/analytics?range=custom&from={$from}&to={$to}")->assertOk();
    expect($page->viewData('range'))->toBe('custom')->and($page->viewData('totalClicks'))->toBe(2)
        ->and($page->viewData('from'))->toBe($from)->and($page->viewData('to'))->toBe($to);

    $swapped = $this->actingAs($user)->get("/analytics?range=custom&from={$to}&to={$from}")->assertOk();
    expect($swapped->viewData('totalClicks'))->toBe(2);

    $future = $this->actingAs($user)->get('/analytics?range=custom&from='.now()->subDays(3)->toDateString().'&to=2999-01-01')->assertOk();
    expect($future->viewData('to'))->toBe(now()->toDateString())->and($future->viewData('totalClicks'))->toBe(2);
});

test('a custom range without valid dates falls back to 7 days', function (string $query) {
    $user = periodClicks();

    expect($this->actingAs($user)->get('/analytics?'.$query)->assertOk()->viewData('range'))->toBe('7d');
})->with(['range=custom', 'range=custom&from=yesterday&to=x', 'range=custom&from[]=1&to=2026-01-01', 'range=forever']);

test('old ?hours= links still work and are capped at what is kept, like ?range=90d', function () {
    $user = periodClicks();

    expect($this->actingAs($user)->get('/analytics?hours=72')->assertOk()->viewData('totalClicks'))->toBe(2);
    expect($this->actingAs($user)->get('/analytics?hours=720')->assertOk()->viewData('range'))->toBe('30d');
    expect($this->actingAs($user)->get('/analytics?hours=99999999')->assertOk()->viewData('totalClicks'))->toBe(4);
    expect($this->actingAs($user)->get('/analytics?range=90d')->assertOk()->viewData('range'))->toBe('30d');
});

test('a period longer than three days draws one point per day', function () {
    $user = periodClicks();

    $timeline = $this->actingAs($user)->get('/analytics?range=30d')->assertOk()->viewData('timeline');
    expect($timeline)->toHaveCount(31)->and($timeline->sum('total'))->toBe(4);
    expect($timeline[0]['label'])->not->toContain(':');
});

test('a custom range starts no earlier than the log', function () {
    $user = periodClicks();

    $page = $this->actingAs($user)->get('/analytics?range=custom&from='.now()->subDays(300)->toDateString().'&to='.now()->toDateString())->assertOk();
    expect($page->viewData('from'))->toBe(now()->subDays(30)->toDateString())
        ->and($page->getContent())->toContain('min="'.now()->subDays(30)->toDateString().'"')
        ->and($page->getContent())->toContain('kept for 30 days');
});

test('the change against the period before is shown only when that period is still in the log', function () {
    $user = periodClicks();

    // 7 days: the seven before are kept. 30 days: the thirty before are deleted, so "0 before" would be false.
    expect($this->actingAs($user)->get('/analytics?range=7d')->assertOk()->viewData('previousClicks'))->toBe(0)
        ->and($this->actingAs($user)->get('/analytics?range=30d')->assertOk()->viewData('previousClicks'))->toBeNull();
});
