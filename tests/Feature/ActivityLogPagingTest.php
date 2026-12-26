<?php

use App\Models\ActivityLog;
use App\Models\User;

/* Settings, Activity log: 25 entries a page with Back and Next, a type filter, and the date filter kept on every page. */

function activityRows(User $user, int $count, string $action = 'created', ?string $at = null): void
{
    foreach (range(1, $count) as $i) {
        ActivityLog::create(['user_id' => $user->id, 'action' => $action, 'model' => 'Link', 'model_id' => $i, 'description' => "Entry {$action} {$i}"])
            ->forceFill(['created_at' => $at ? now()->parse($at) : now()->subMinutes($i)])->save();
    }
}

it('shows 25 entries a page with Back and Next', function () {
    $user = User::factory()->create();
    activityRows($user, 30);
    $this->actingAs($user);

    $first = $this->get(route('settings', ['tab' => 'activity']))->assertOk();
    expect($first->viewData('activityLogs'))->toHaveCount(25)
        ->and($first->viewData('activityLogs')->hasMorePages())->toBeTrue();
    $html = $first->getContent();
    expect($html)->toContain('rel="next"')->not->toContain('rel="prev"')->toContain('activity_page=2');

    $second = $this->get(route('settings', ['tab' => 'activity', 'activity_page' => 2]));
    expect($second->viewData('activityLogs'))->toHaveCount(5);
    expect($second->getContent())->toContain('rel="prev"')->not->toContain('rel="next"');
});

it('filters by type and keeps the filters in the page links', function () {
    $user = User::factory()->create();
    activityRows($user, 30, 'deleted', '2026-12-20 10:00:00');
    activityRows($user, 4, 'updated', '2026-12-20 11:00:00');
    $this->actingAs($user);

    $response = $this->get(route('settings', ['tab' => 'activity', 'activity_type' => 'deleted', 'activity_from' => '2026-12-19', 'activity_to' => '2026-12-21']));
    expect($response->viewData('activityLogs')->pluck('action')->unique()->all())->toBe(['deleted']);
    preg_match('/href="([^"]*activity_page=2[^"]*)"/', $response->getContent(), $m);
    $next = html_entity_decode($m[1]);
    expect($next)->toContain('activity_type=deleted')->toContain('activity_from=2026-12-19')->toContain('activity_to=2026-12-21')->toEndWith('#activity');
    expect($response->getContent())->toMatch('/<option value="deleted" selected>/');

    expect($this->get(route('settings', ['activity_type' => 'updated']))->viewData('activityLogs'))->toHaveCount(4);
});

it('ignores an unknown type and shows everything', function () {
    $user = User::factory()->create();
    activityRows($user, 3, 'created');
    activityRows($user, 2, 'claimed');
    $this->actingAs($user);

    expect($this->get(route('settings', ['activity_type' => 'drop table']))->viewData('activityLogs'))->toHaveCount(5);
});

it('has the paging words in every language', function () {
    foreach (['en', 'id', 'de', 'es', 'fr', 'ja', 'pt-BR', 'ru', 'zh-CN'] as $lang) {
        $d = json_decode(file_get_contents(base_path("lang/{$lang}.json")), true);
        foreach (['Type', 'Back', 'Next', 'Page :page', 'Activity log pages'] as $key) {
            expect($d[$key] ?? '')->not->toBe('', "{$lang}: {$key}");
        }
    }
});
